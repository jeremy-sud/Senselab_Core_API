<?php

declare(strict_types=1);

namespace Tests\Feature\AI;

use App\Models\ComprobanteRecibidoElectronico;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\Empresa;
use App\Models\ExtractoBancarioLinea;
use App\Models\MovimientoBancario;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Subscription;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private Usuario $user;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'gemini.api_key' => 'test-gemini-reconciliation',
            'gemini.enterprise_zero_retention' => true,
        ]);

        $this->empresa = Empresa::factory()->create([
            'activo' => true,
            'ai_data_processing_consent' => true,
        ]);
        $this->user = $this->createReconciliationUser($this->empresa);
    }

    public function test_suggests_bank_matches_deterministically_and_with_gemini_disambiguation(): void
    {
        $cuenta = CuentaBancaria::factory()->create(['empresa_id' => $this->empresa->id]);

        $movExacto = MovimientoBancario::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cuenta_bancaria_id' => $cuenta->id,
            'fecha_movimiento' => '2027-01-01',
            'tipo_movimiento' => 'deposito',
            'numero_referencia' => 'SINPE-998877',
            'descripcion' => 'Pago factura cliente ACME',
            'monto' => '150000.00',
            'conciliado' => false,
            'eliminado' => false,
        ]);

        $movAmbiguo1 = MovimientoBancario::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cuenta_bancaria_id' => $cuenta->id,
            'fecha_movimiento' => '2027-01-01',
            'tipo_movimiento' => 'retiro',
            'numero_referencia' => null,
            'descripcion' => 'Pago servicio internet oficina',
            'monto' => '45000.00',
            'conciliado' => false,
            'eliminado' => false,
        ]);

        $movAmbiguo2 = MovimientoBancario::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cuenta_bancaria_id' => $cuenta->id,
            'fecha_movimiento' => '2027-01-01',
            'tipo_movimiento' => 'retiro',
            'numero_referencia' => null,
            'descripcion' => 'Compra suministros limpieza',
            'monto' => '45000.00',
            'conciliado' => false,
            'eliminado' => false,
        ]);

        $lineaExacta = ExtractoBancarioLinea::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cuenta_bancaria_id' => $cuenta->id,
            'fecha_movimiento' => '2027-01-01',
            'tipo_movimiento' => 'deposito',
            'numero_referencia' => 'SINPE-998877',
            'descripcion' => 'Transferencia SINPE ACME',
            'monto' => '150000.00',
            'conciliado' => false,
        ]);

        $lineaAmbigua = ExtractoBancarioLinea::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cuenta_bancaria_id' => $cuenta->id,
            'fecha_movimiento' => '2027-01-01',
            'tipo_movimiento' => 'retiro',
            'numero_referencia' => null,
            'descripcion' => 'KOLBI FIBRA OPTICA',
            'monto' => '45000.00',
            'conciliado' => false,
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => json_encode([
                                    'movimiento_bancario_id' => $movAmbiguo1->id,
                                    'confidence' => 91,
                                    'reason' => 'KOLBI FIBRA OPTICA corresponde a servicio de internet oficina.',
                                ])],
                            ],
                        ],
                    ],
                ],
                'usageMetadata' => ['promptTokenCount' => 180, 'candidatesTokenCount' => 45, 'totalTokenCount' => 225],
            ], 200),
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/ai/reconciliation/bank-suggestions', [
            'cuenta_bancaria_id' => $cuenta->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.sugerencias_emparejadas', 2)
            ->assertJsonPath('data.asistidas_por_ia', 1);

        $sugerencias = collect((array) $response->json('data.sugerencias'))->keyBy('extracto_linea_id');
        $this->assertSame($movExacto->id, $sugerencias[$lineaExacta->id]['movimiento_bancario_id']);
        $this->assertSame('deterministic', $sugerencias[$lineaExacta->id]['method']);
        $this->assertSame($movAmbiguo1->id, $sugerencias[$lineaAmbigua->id]['movimiento_bancario_id']);
        $this->assertSame('gemini_structured', $sugerencias[$lineaAmbigua->id]['method']);
        $this->assertNotEquals($movAmbiguo2->id, $sugerencias[$lineaAmbigua->id]['movimiento_bancario_id']);

        // Verificar que NO mutó el estado de conciliación sin confirmación humana
        $this->assertFalse((bool) $lineaExacta->fresh()?->conciliado);
        $this->assertFalse((bool) $movExacto->fresh()?->conciliado);
    }

    public function test_suggests_accounting_categorization_for_received_fe_using_gemini_structured_output(): void
    {
        $cuentaSoftware = CuentaContable::factory()->create([
            'empresa_id' => $this->empresa->id,
            'codigo' => '5101-01',
            'nombre' => 'Gastos de Licencias y Software SaaS',
            'permite_movimientos' => true,
            'activo' => true,
            'eliminado' => false,
        ]);

        $comprobante = ComprobanteRecibidoElectronico::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre_emisor' => 'Cloud Infraestructura CR S.A.',
            'detalle_mensaje' => 'Suscripción mensual servidores cloud',
            'monto_total' => '113000.00',
            'monto_impuesto' => '13000.00',
            'moneda' => 'CRC',
            'eliminado' => false,
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => json_encode([
                                    'cuenta_contable_id' => $cuentaSoftware->id,
                                    'condicion_impuesto' => '01',
                                    'confidence' => 94,
                                    'rationale' => 'Servicio de suscripción cloud deducible con crédito pleno de IVA (01).',
                                ])],
                            ],
                        ],
                    ],
                ],
                'usageMetadata' => ['promptTokenCount' => 150, 'candidatesTokenCount' => 50, 'totalTokenCount' => 200],
            ], 200),
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->postJson("/api/ai/reconciliation/fe-categorize/{$comprobante->id}");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.sugerencia.cuenta_contable_id', $cuentaSoftware->id)
            ->assertJsonPath('data.sugerencia.cuenta_codigo', '5101-01')
            ->assertJsonPath('data.sugerencia.condicion_impuesto', '01')
            ->assertJsonPath('data.sugerencia.method', 'gemini_structured');
    }

    private function createReconciliationUser(Empresa $empresa): Usuario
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
            ['nombre' => 'Contador IA'],
            ['descripcion' => 'Rol conciliación IA', 'activo' => true, 'eliminado' => false]
        );

        $perm = Permiso::firstOrCreate(
            ['slug' => 'ver-ia'],
            ['nombre' => 'ver-ia', 'descripcion' => 'ver-ia', 'modulo' => 'ia']
        );
        $rol->permisos()->syncWithoutDetaching([$perm->id]);
        $user->roles()->syncWithoutDetaching([$rol->id]);

        return $user;
    }
}
