<?php

declare(strict_types=1);

namespace Tests\Feature\Compliance;

use App\Models\AuditLog;
use App\Models\Empresa;
use App\Models\Notificacion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\AuditService;
use App\Services\Compliance\AuditHashChainService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class AuditHashChainIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_seals_audit_logs_sequentially_per_tenant_and_verifies_integrity_via_cli_and_api(): void
    {
        $empresaA = Empresa::factory()->create();
        $empresaB = Empresa::factory()->create();

        $adminA = $this->createComplianceUser($empresaA);

        $logA1 = $this->createSealedAuditLog($empresaA, $adminA, 'created', ['monto' => 100]);
        $logA2 = $this->createSealedAuditLog($empresaA, $adminA, 'updated', ['monto' => 250]);
        $logB1 = $this->createSealedAuditLog($empresaB, null, 'created', ['monto' => 500]);

        $this->assertGreaterThanOrEqual(1, $logA1->tenant_seq);
        $this->assertNotNull($logA1->entry_hash);
        $this->assertSame(64, strlen((string) $logA1->entry_hash));

        $this->assertSame($logA1->tenant_seq + 1, $logA2->tenant_seq);
        $this->assertSame($logA1->entry_hash, $logA2->previous_hash);

        // Empresa B mantiene su propia cadena independiente desde tenant_seq = 1
        $this->assertSame(1, $logB1->tenant_seq);
        $this->assertSame(AuditHashChainService::GENESIS_HASH, $logB1->previous_hash);

        // Verificación CLI global y por empresa
        $this->artisan('audit:verify-integrity')->assertExitCode(0);
        $this->artisan('audit:verify-integrity', ['--empresa' => $empresaA->id, '--json' => true])->assertExitCode(0);

        // Verificación vía API autenticado
        Sanctum::actingAs($adminA);
        $response = $this->getJson('/api/compliance/audit-integrity');
        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('valid', true)
            ->assertJsonPath('algorithm', 'hmac-sha256')
            ->assertJsonPath('violations_count', 0);
    }

    public function test_blocks_eloquent_mutation_of_sealed_fields_but_allows_archiving(): void
    {
        $empresa = Empresa::factory()->create();
        $log = $this->createSealedAuditLog($empresa, null, 'created', ['estado' => 'Pendiente']);

        // Archivar es permitido
        $log->archive();
        $this->assertTrue((bool) $log->fresh()?->is_archived);

        // Mutar un campo sellado vía Eloquent debe lanzar RuntimeException
        $this->expectException(RuntimeException::class);
        $log->action = 'deleted';
        $log->save();
    }

    public function test_detects_direct_sql_tampering_and_row_deletion(): void
    {
        $empresa = Empresa::factory()->create();
        $log1 = $this->createSealedAuditLog($empresa, null, 'created', ['total' => 1000]);
        $log2 = $this->createSealedAuditLog($empresa, null, 'updated', ['total' => 2000]);
        $log3 = $this->createSealedAuditLog($empresa, null, 'updated', ['total' => 3000]);

        // 1. Alteración directa por SQL en new_values -> HASH_MISMATCH
        DB::table('audit_logs')
            ->where('id', $log2->id)
            ->update(['new_values' => json_encode(['total' => 999999])]);

        $reportTampered = app(AuditHashChainService::class)->verifyChain((int) $empresa->id);
        $this->assertFalse($reportTampered['valid']);
        $this->assertSame('HASH_MISMATCH', $reportTampered['violations'][0]['type']);
        $this->artisan('audit:verify-integrity', ['--empresa' => $empresa->id])->assertExitCode(1);

        // 2. Borrado directo por SQL de una entrada intermedia -> SEQUENCE_GAP + BROKEN_LINK
        DB::table('audit_logs')->where('id', $log2->id)->delete();

        $reportDeleted = app(AuditHashChainService::class)->verifyChain((int) $empresa->id);
        $this->assertFalse($reportDeleted['valid']);
        $types = array_column($reportDeleted['violations'], 'type');
        $this->assertContains('SEQUENCE_GAP', $types);
        $this->assertContains('BROKEN_LINK', $types);
        $this->assertSame(1, $log1->tenant_seq);
        $this->assertSame(3, $log3->tenant_seq);
    }

    public function test_backfill_seals_legacy_unsealed_entries_and_restores_valid_chain(): void
    {
        $empresa = Empresa::factory()->create();

        // Insertar fila legada sin tenant_seq ni entry_hash (como previa a FASE 70.2)
        DB::table('audit_logs')->insert([
            'empresa_id' => $empresa->id,
            'auditable_type' => Empresa::class,
            'auditable_id' => $empresa->id,
            'action' => 'updated',
            'old_values' => json_encode(['nombre' => 'Antes']),
            'new_values' => json_encode(['nombre' => 'Despues']),
            'created_at' => now()->utc()->startOfSecond(),
            'updated_at' => now()->utc()->startOfSecond(),
        ]);

        // Sin backfill falla con UNSEALED_ENTRY
        $this->artisan('audit:verify-integrity', ['--empresa' => $empresa->id])->assertExitCode(1);

        // Con --backfill sella y certifica cadena válida
        $this->artisan('audit:verify-integrity', ['--empresa' => $empresa->id, '--backfill' => true])
            ->assertExitCode(0);
    }

    public function test_critical_audit_event_creates_real_notifications_for_tenant_admins(): void
    {
        Config::set('audit.enabled', true);
        Config::set('audit.events', ['created' => true, 'updated' => true, 'deleted' => true]);
        Config::set('audit.logging.notify_critical_changes', true);
        Config::set('audit.logging.critical_models', [Usuario::class]);

        $empresa = Empresa::factory()->create();
        $admin = $this->createComplianceUser($empresa, 'Administrador');
        $otherTenantEmpresa = Empresa::factory()->create();
        $otherAdmin = $this->createComplianceUser($otherTenantEmpresa, 'Administrador');

        $targetUser = Usuario::factory()->create(['empresa_id' => $empresa->id]);

        AuditService::record('updated', $targetUser, ['activo' => true], ['activo' => false]);

        $notifAdmin = Notificacion::withoutGlobalScopes()
            ->where('empresa_id', $empresa->id)
            ->where('usuario_id', $admin->id)
            ->where('tipo', Notificacion::TIPO_WARNING)
            ->first();

        $this->assertNotNull($notifAdmin, 'Debe persistirse una notificación real para el administrador del tenant.');
        $this->assertStringContainsString('Cambio crítico auditado', (string) $notifAdmin->titulo);
        $this->assertSame(Notificacion::PRIORIDAD_ALTA, $notifAdmin->prioridad);

        // Aislamiento multi-tenant: el admin de otra empresa NO recibe la notificación
        $crossNotif = Notificacion::withoutGlobalScopes()
            ->where('usuario_id', $otherAdmin->id)
            ->exists();
        $this->assertFalse($crossNotif);
    }

    /**
     * @param  array<string, mixed>  $newValues
     */
    private function createSealedAuditLog(Empresa $empresa, ?Usuario $user, string $action, array $newValues): AuditLog
    {
        $log = new AuditLog();
        $log->fill([
            'user_id' => $user?->id,
            'user_email' => $user?->email ?? 'system@senselab.test',
            'user_name' => $user?->nombre ?? 'System',
            'auditable_type' => Empresa::class,
            'auditable_id' => $empresa->id,
            'action' => $action,
            'old_values' => null,
            'new_values' => $newValues,
            'ip_address' => '127.0.0.1',
            'change_reason' => 'Test CNPT hash-chain',
        ]);
        $log->setAttribute('empresa_id', $empresa->id);
        $log->save();

        return $log;
    }

    private function createComplianceUser(Empresa $empresa, string $roleName = 'Compliance Officer'): Usuario
    {
        $user = Usuario::factory()->create([
            'empresa_id' => $empresa->id,
            'activo' => true,
            'eliminado' => false,
        ]);

        $rol = Rol::firstOrCreate(
            ['nombre' => $roleName],
            ['descripcion' => 'Rol de auditoría/compliance', 'activo' => true, 'eliminado' => false]
        );

        foreach (['ver-compliance', 'ver-audit-logs'] as $permName) {
            $permiso = Permiso::firstOrCreate(
                ['slug' => $permName],
                ['nombre' => $permName, 'descripcion' => $permName, 'modulo' => 'compliance']
            );
            $rol->permisos()->syncWithoutDetaching([$permiso->id]);
        }

        $user->roles()->syncWithoutDetaching([$rol->id]);

        return $user;
    }
}
