<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\Cliente;
use App\Models\ComprobanteElectronicoFe;
use App\Models\CuentaBancaria;
use App\Models\FormaPago;
use App\Models\MovimientoBancario;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Venta;
use App\Models\Webhook;
use App\Models\WebhookLog;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class B2bScopedApiKeysAndCursorPaginationTest extends TestCase
{
    private function createAdmin(): Usuario
    {
        $this->seedRoles();
        $this->seedPermisos();
        $adminRole = Rol::where('nombre', 'Administrador')->firstOrFail();
        $this->assignAllPermissionsToRole($adminRole);

        return $this->createUsuario([], ['Administrador']);
    }

    #[Test]
    public function b2b_api_keys_enforce_scopes_ip_allowlist_expiration_and_dual_rotation(): void
    {
        $admin = $this->createAdmin();

        // 1. Catálogo oficial de scopes
        $scopesRes = $this->authenticatedJson('GET', '/api/v5/tenant/api-keys/scopes', [], $admin);
        $scopesRes->assertOk()->assertJsonPath('success', true);
        $this->assertContains('invoices:read', $scopesRes->json('data'));
        $this->assertContains('sales:write', $scopesRes->json('data'));

        // 2. Crear API Key con scopes limitados, IP allowlist CIDR y expiración futura
        $createRes = $this->authenticatedJson('POST', '/api/v5/tenant/api-keys', [
            'name' => 'ERP Partner Sync',
            'environment' => 'live',
            'scopes' => ['clients:read', 'clients:write'],
            'expires_at' => now()->addDays(30)->toIso8601String(),
            'allowed_ips' => ['127.0.0.0/8', '203.0.113.0/24'],
        ], $admin);

        $createRes->assertStatus(201)
            ->assertJsonPath('scopes', ['clients:read', 'clients:write'])
            ->assertJsonPath('allowed_ips', ['127.0.0.0/8', '203.0.113.0/24']);

        $keyId = (int) $createRes->json('id');
        $rawTokenV1 = (string) $createRes->json('token');

        // 3. Limpiar guard Sanctum y probar verify + CIDR allowlist + scopes en /api/v5/b2b/*
        Auth::forgetGuards();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->withHeader('X-API-Key', $rawTokenV1)
            ->getJson('/api/v5/api-keys/verify')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'API_KEY_IP_NOT_ALLOWED');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])
            ->withHeader('X-API-Key', $rawTokenV1)
            ->getJson('/api/v5/api-keys/verify')
            ->assertOk()
            ->assertJsonPath('data.scopes', ['clients:read', 'clients:write']);

        // Scope permitido: clients:read -> 200
        $this->withHeader('X-API-Key', $rawTokenV1)
            ->getJson('/api/v5/b2b/clientes')
            ->assertOk()
            ->assertJsonPath('success', true);

        // Scope NO permitido: sales:read -> 403 INSUFFICIENT_API_KEY_SCOPE
        $this->withHeader('X-API-Key', $rawTokenV1)
            ->getJson('/api/v5/b2b/ventas')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'INSUFFICIENT_API_KEY_SCOPE');

        // Crear cliente B2B con Idempotency-Key -> 201 y replay 201 sin duplicar
        $clientPayload = [
            'nombre' => 'Cliente B2B Integración S.A.',
            'apellidos' => 'Corporativo',
            'tipo_identificacion' => '02',
            'numero_identificacion' => '3101999888',
            'email' => 'b2b@cliente.cr',
            'telefono' => '22223333',
            'tipo_cliente' => 'Juridico',
        ];
        $firstCreate = $this->withHeaders([
            'X-API-Key' => $rawTokenV1,
            'Idempotency-Key' => 'b2b-client-001',
        ])->postJson('/api/v5/b2b/clientes', $clientPayload);
        $firstCreate->assertStatus(201)->assertHeader('Idempotency-Replayed', 'false');

        $replayCreate = $this->withHeaders([
            'X-API-Key' => $rawTokenV1,
            'Idempotency-Key' => 'b2b-client-001',
        ])->postJson('/api/v5/b2b/clientes', $clientPayload);
        $replayCreate->assertStatus(201)->assertHeader('Idempotency-Replayed', 'true');
        $this->assertSame(1, Cliente::withoutGlobalScopes()->where('numero_identificacion', '3101999888')->count());

        // 4. Rotación dual sin corte (ventana de gracia 24h)
        $rotateRes = $this->authenticatedJson('POST', "/api/v5/tenant/api-keys/{$keyId}/rotate", [
            'grace_hours' => 24,
        ], $admin);
        $rotateRes->assertStatus(201)
            ->assertJsonPath('rotated_from_id', (string) $keyId);

        $rawTokenV2 = (string) $rotateRes->json('token');
        $this->assertNotSame($rawTokenV1, $rawTokenV2);

        Auth::forgetGuards();

        // Durante la ventana de gracia, AMBAS llaves funcionan
        $this->withHeader('X-API-Key', $rawTokenV1)->getJson('/api/v5/b2b/clientes')->assertOk();
        $this->withHeader('X-API-Key', $rawTokenV2)->getJson('/api/v5/b2b/clientes')->assertOk();

        // Al expirar grace_until en la llave saliente, v1 es rechazada (401) y v2 sigue activa (200)
        ApiKey::withoutGlobalScopes()->whereKey($keyId)->update(['grace_until' => now()->subMinute()]);

        $this->withHeader('X-API-Key', $rawTokenV1)
            ->getJson('/api/v5/b2b/clientes')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'API_KEY_EXPIRED');

        $this->withHeader('X-API-Key', $rawTokenV2)
            ->getJson('/api/v5/b2b/clientes')
            ->assertOk();
    }

    #[Test]
    public function b2b_gateway_can_create_venta_and_pago_with_scoped_api_key(): void
    {
        $admin = $this->createAdmin();
        $sucursal = $this->createSucursal($admin->empresa);
        $cliente = Cliente::factory()->create(['empresa_id' => $admin->empresa_id]);
        $producto = Producto::factory()->create(['empresa_id' => $admin->empresa_id, 'precio_venta' => 5000]);
        $formaPago = FormaPago::factory()->create();

        $keyRes = $this->authenticatedJson('POST', '/api/v5/tenant/api-keys', [
            'name' => 'POS & Payments B2B',
            'environment' => 'live',
            'scopes' => ['sales:write', 'sales:read', 'payments:write', 'products:read'],
        ], $admin);
        $keyRes->assertStatus(201);
        $apiKeyToken = (string) $keyRes->json('token');

        Auth::forgetGuards();

        $this->withHeader('X-API-Key', $apiKeyToken)
            ->getJson('/api/v5/b2b/productos')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $ventaRes = $this->withHeaders([
            'X-API-Key' => $apiKeyToken,
            'Idempotency-Key' => 'b2b-venta-001',
        ])->postJson('/api/v5/b2b/ventas', [
            'sucursal_id' => $sucursal->id,
            'cliente_id' => $cliente->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_venta' => '2027-01-01',
            'tipo_comprobante' => 'factura',
            'detalles' => [
                [
                    'producto_id' => $producto->id,
                    'cantidad' => 2,
                    'precio_unitario' => 5000,
                    'porcentaje_impuesto' => 13,
                ],
            ],
        ]);
        $ventaRes->assertStatus(201)->assertJsonPath('success', true);

        $pagoRes = $this->withHeaders([
            'X-API-Key' => $apiKeyToken,
            'Idempotency-Key' => 'b2b-pago-001',
        ])->postJson('/api/v5/b2b/pagos', [
            'cliente_id' => $cliente->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_pago' => '2027-01-01',
            'monto' => 11300,
            'moneda' => 'CRC',
        ]);
        $pagoRes->assertStatus(201)->assertJsonPath('success', true);
    }

    #[Test]
    public function cursor_pagination_traverses_all_five_high_volume_ledgers_without_duplicates_or_gaps(): void
    {
        $admin = $this->createAdmin();
        $sucursal = $this->createSucursal($admin->empresa);
        $cliente = Cliente::factory()->create(['empresa_id' => $admin->empresa_id]);
        $formaPago = FormaPago::factory()->create();
        $cuentaBancaria = CuentaBancaria::factory()->create(['empresa_id' => $admin->empresa_id]);
        $webhook = Webhook::factory()->for($admin->empresa)->create();

        for ($i = 1; $i <= 5; $i++) {
            AuditLog::factory()->create([
                'empresa_id' => $admin->empresa_id,
                'user_id' => $admin->id,
                'created_at' => now()->subMinutes(10 - $i),
            ]);

            Venta::factory()->create([
                'empresa_id' => $admin->empresa_id,
                'sucursal_id' => $sucursal->id,
                'cliente_id' => $cliente->id,
                'usuario_id' => $admin->id,
                'forma_pago_id' => $formaPago->id,
            ]);

            MovimientoBancario::factory()->create([
                'empresa_id' => $admin->empresa_id,
                'cuenta_bancaria_id' => $cuentaBancaria->id,
                'fecha_movimiento' => now()->subDays(6 - $i)->toDateString(),
                'eliminado' => false,
            ]);

            ComprobanteElectronicoFe::factory()->create([
                'empresa_id' => $admin->empresa_id,
                'fecha_emision' => now()->subMinutes(10 - $i),
            ]);

            WebhookLog::factory()->create([
                'webhook_id' => $webhook->id,
                'empresa_id' => $admin->empresa_id,
                'creado_en' => now()->subMinutes(10 - $i),
            ]);
        }

        $endpoints = [
            '/api/compliance/audit-logs',
            '/api/ventas',
            '/api/movimientos-bancarios',
            '/api/comprobantes',
            "/api/webhooks/{$webhook->id}/logs",
        ];

        foreach ($endpoints as $endpoint) {
            $seenIds = [];
            $cursor = null;
            $pages = 0;

            do {
                $url = $endpoint . '?pagination=cursor&per_page=2' . ($cursor !== null ? '&cursor=' . urlencode($cursor) : '');
                $res = $this->authenticatedJson('GET', $url, [], $admin);
                $res->assertOk()
                    ->assertJsonPath('success', true)
                    ->assertJsonPath('meta.pagination_mode', 'cursor')
                    ->assertJsonPath('meta.per_page', 2);

                /** @var list<array<string, mixed>> $items */
                $items = $res->json('data');
                $this->assertIsArray($items);
                foreach ($items as $item) {
                    $id = (string) ($item['id'] ?? '');
                    $this->assertNotSame('', $id, "Elemento sin id en {$endpoint}");
                    $this->assertNotContains($id, $seenIds, "ID duplicado {$id} al paginar por cursor en {$endpoint}");
                    $seenIds[] = $id;
                }

                $hasMore = (bool) $res->json('meta.has_more');
                $nextCursor = $res->json('meta.next_cursor');
                $cursor = is_string($nextCursor) ? $nextCursor : null;
                $pages++;
            } while ($hasMore && $cursor !== null && $pages < 10);

            $this->assertGreaterThanOrEqual(5, count($seenIds), "Cursor pagination incompleta en {$endpoint}");
            $this->assertGreaterThanOrEqual(3, $pages, "Se esperaban >= 3 páginas cursor de 2 elementos en {$endpoint}");
        }
    }
}
