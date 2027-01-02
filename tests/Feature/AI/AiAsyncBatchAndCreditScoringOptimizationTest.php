<?php

declare(strict_types=1);

namespace Tests\Feature\AI;

use App\Jobs\ProcessAiBatchJob;
use App\Models\AiBatchJob;
use App\Models\Cabys;
use App\Models\Cliente;
use App\Models\DetalleVenta;
use App\Models\Empresa;
use App\Models\Notificacion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Subscription;
use App\Models\Usuario;
use App\Models\Venta;
use App\Services\AI\CreditScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiAsyncBatchAndCreditScoringOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create([
            'activo' => true,
            'ai_data_processing_consent' => true,
        ]);
        $this->admin = $this->createAiAdmin($this->empresa);
    }

    public function test_cabys_batch_async_dispatches_on_ai_queue_blocks_ssrf_webhook_and_supports_tenant_isolated_polling(): void
    {
        Cabys::create([
            'codigo' => '2316100000100',
            'descripcion' => 'Arroz blanco grano largo',
            'impuesto_iva_predeterminado' => 1.00,
            'activo' => true,
        ]);

        Sanctum::actingAs($this->admin);

        // 1. Bloquear webhook SSRF interno (127.0.0.1 / metadata AWS)
        $this->postJson('/api/ai/cabys/batch', [
            'async' => true,
            'webhook_url' => 'http://169.254.169.254/latest/meta-data/',
            'products' => [
                ['id' => 'p1', 'description' => 'Arroz blanco grano largo'],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors(['webhook_url']);

        // 2. Encolar lote async=true -> 202 Accepted en cola `ai`
        Queue::fake();
        $queuedRes = $this->postJson('/api/ai/cabys/batch', [
            'async' => true,
            'products' => [
                ['id' => 'p1', 'description' => 'Arroz blanco grano largo'],
            ],
        ]);

        $queuedRes->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('async', true)
            ->assertJsonPath('status', AiBatchJob::STATUS_QUEUED);

        $jobUuid = (string) $queuedRes->json('job_uuid');
        Queue::assertPushedOn('ai', ProcessAiBatchJob::class);

        // 3. Ejecutar el job y verificar polling `GET /api/ai/jobs/{jobUuid}`
        $batchJob = AiBatchJob::withoutGlobalScopes()->where('job_uuid', $jobUuid)->firstOrFail();
        (new ProcessAiBatchJob((int) $batchJob->id, (int) $this->empresa->id))->handle(
            app(\App\Services\AI\OCRService::class),
            app(\App\Services\AI\CabysClassifierService::class),
            app(\App\Services\Http\SafeWebhookHttpClient::class),
        );

        $pollRes = $this->getJson("/api/ai/jobs/{$jobUuid}");
        $pollRes->assertOk()
            ->assertJsonPath('data.status', AiBatchJob::STATUS_COMPLETED)
            ->assertJsonPath('data.processed_items', 1)
            ->assertJsonPath('data.failed_items', 0);

        // 4. Aislamiento multi-tenant: otra empresa recibe 404 al consultar ese jobUuid
        $otherEmpresa = Empresa::factory()->create(['activo' => true, 'ai_data_processing_consent' => true]);
        $otherAdmin = $this->createAiAdmin($otherEmpresa);
        Sanctum::actingAs($otherAdmin);

        $this->getJson("/api/ai/jobs/{$jobUuid}")->assertStatus(404);
    }

    public function test_credit_scoring_calculate_all_scores_executes_4_batched_queries_instead_of_5n(): void
    {
        // Crear 15 clientes activos (antes: 1 + 15*5 = 76 queries; ahora: 4 queries exactas)
        $clientes = Cliente::factory()->count(15)->create([
            'empresa_id' => $this->empresa->id,
            'activo' => true,
            'eliminado' => false,
        ]);

        foreach ($clientes->take(5) as $cliente) {
            Venta::factory()->create([
                'empresa_id' => $this->empresa->id,
                'cliente_id' => $cliente->id,
                'monto_total_venta' => 75000,
                'fecha_venta' => now()->subDays(10),
                'eliminado' => false,
            ]);
        }

        $service = app(CreditScoringService::class)->setEmpresa((int) $this->empresa->id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $service->calculateAllScores(50);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertTrue($result['success']);
        $this->assertSame(15, $result['total_clientes']);
        $this->assertCount(
            4,
            $queries,
            sprintf('calculateAllScores() debe ejecutar exactamente 4 queries SQL en lote (ejecutó %d).', count($queries))
        );
    }

    public function test_nightly_anomalies_command_notifies_tenant_admins_when_anomalies_exist(): void
    {
        // Crear venta + detalle con descuento excesivo (> 30%) para disparar detección de anomalía real
        $venta = Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'subtotal_bruto_total' => 100000,
            'monto_descuento_total' => 55000,
            'subtotal_neto_total' => 45000,
            'monto_total_venta' => 50850,
            'fecha_venta' => now()->subDay(),
            'eliminado' => false,
        ]);

        DetalleVenta::factory()->create([
            'venta_id' => $venta->id,
            'cantidad' => 1,
            'precio_unitario' => 100000,
            'monto_descuento' => 55000,
            'subtotal_linea' => 45000,
        ]);

        $this->artisan('ai:detect-anomalies', [
            '--empresa' => $this->empresa->id,
            '--days' => 7,
        ])->assertExitCode(0);

        $alert = Notificacion::withoutGlobalScopes()
            ->where('empresa_id', $this->empresa->id)
            ->where('usuario_id', $this->admin->id)
            ->first();

        $this->assertNotNull($alert, 'El comando nocturno debe generar notificación real cuando se detectan anomalías.');
        $this->assertSame('ai_nightly_anomalies', $alert->datos['source'] ?? null);
    }

    private function createAiAdmin(Empresa $empresa): Usuario
    {
        $user = Usuario::factory()->create([
            'empresa_id' => $empresa->id,
            'activo' => true,
            'eliminado' => false,
        ]);

        Subscription::createWithTenant([
            'tenant_id' => 'sl_tenant_' . str_pad((string) $empresa->id, 6, '0', STR_PAD_LEFT),
            'empresa_id' => $empresa->id,
            'usuario_id' => $user->id,
            'plan' => 'enterprise',
            'status' => 'active',
            'max_users' => 999999,
            'max_invoices_month' => 999999,
            'max_ai_queries_month' => 999999,
            'current_period_end' => now()->addYear(),
        ]);

        $rol = Rol::firstOrCreate(
            ['nombre' => 'Administrador'],
            ['descripcion' => 'Admin ERP', 'activo' => true, 'eliminado' => false]
        );

        foreach (['ver-ia', 'crear-ia'] as $slug) {
            $perm = Permiso::firstOrCreate(
                ['slug' => $slug],
                ['nombre' => $slug, 'descripcion' => $slug, 'modulo' => 'ia']
            );
            $rol->permisos()->syncWithoutDetaching([$perm->id]);
        }

        $user->roles()->syncWithoutDetaching([$rol->id]);

        return $user;
    }
}
