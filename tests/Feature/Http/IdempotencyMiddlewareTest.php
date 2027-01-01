<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Models\ApiIdempotencyKey;
use App\Models\Cliente;
use App\Models\FormaPago;
use App\Models\Pago;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IdempotencyMiddlewareTest extends TestCase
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
    public function idempotency_key_replays_exact_response_without_duplicating_financial_records(): void
    {
        $admin = $this->createAdmin();
        $cliente = Cliente::factory()->create(['empresa_id' => $admin->empresa_id]);
        $formaPago = FormaPago::factory()->create();

        $payload = [
            'cliente_id' => $cliente->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_pago' => '2027-01-01',
            'monto' => 15000.50,
            'moneda' => 'CRC',
            'referencia' => 'SINPE-IDEM-001',
        ];

        $headers = ['Idempotency-Key' => 'pay-idem-2027-001'];

        $first = $this->authenticatedJson('POST', '/api/pagos', $payload, $admin, $headers);
        $first->assertStatus(201)
            ->assertHeader('Idempotency-Key', 'pay-idem-2027-001')
            ->assertHeader('Idempotency-Replayed', 'false');

        // Mismos valores en distinto orden de llaves JSON: debe producir el mismo hash canonizado y hacer replay
        $reorderedPayload = [
            'referencia' => 'SINPE-IDEM-001',
            'moneda' => 'CRC',
            'monto' => 15000.50,
            'fecha_pago' => '2027-01-01',
            'forma_pago_id' => $formaPago->id,
            'cliente_id' => $cliente->id,
        ];

        $second = $this->authenticatedJson('POST', '/api/pagos', $reorderedPayload, $admin, $headers);
        $second->assertStatus(201)
            ->assertHeader('Idempotency-Key', 'pay-idem-2027-001')
            ->assertHeader('Idempotency-Replayed', 'true');

        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertSame(1, Pago::withoutGlobalScopes()->where('empresa_id', $admin->empresa_id)->count());
    }

    #[Test]
    public function idempotency_key_returns_409_when_reused_with_different_payload(): void
    {
        $admin = $this->createAdmin();
        $cliente = Cliente::factory()->create(['empresa_id' => $admin->empresa_id]);
        $formaPago = FormaPago::factory()->create();

        $basePayload = [
            'cliente_id' => $cliente->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_pago' => '2027-01-01',
            'monto' => 10000.00,
            'moneda' => 'CRC',
        ];

        $headers = ['Idempotency-Key' => 'pay-mismatch-001'];

        $this->authenticatedJson('POST', '/api/pagos', $basePayload, $admin, $headers)
            ->assertStatus(201);

        $modifiedPayload = array_merge($basePayload, ['monto' => 25000.00]);

        $conflict = $this->authenticatedJson('POST', '/api/pagos', $modifiedPayload, $admin, $headers);
        $conflict->assertStatus(409)
            ->assertJsonPath('error_code', 'IDEMPOTENCY_PAYLOAD_MISMATCH');

        $this->assertSame(1, Pago::withoutGlobalScopes()->where('empresa_id', $admin->empresa_id)->count());
    }

    #[Test]
    public function idempotency_key_returns_409_when_concurrent_lock_is_held_and_422_for_invalid_format(): void
    {
        $admin = $this->createAdmin();
        $cliente = Cliente::factory()->create(['empresa_id' => $admin->empresa_id]);
        $formaPago = FormaPago::factory()->create();

        $payload = [
            'cliente_id' => $cliente->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_pago' => '2027-01-01',
            'monto' => 5000.00,
            'moneda' => 'CRC',
        ];

        // Llave con espacios/caracteres inválidos -> 422
        $this->authenticatedJson('POST', '/api/pagos', $payload, $admin, [
            'Idempotency-Key' => 'invalid key with spaces!@#',
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'INVALID_IDEMPOTENCY_KEY');

        // Simular lock concurrente tomado por otro worker
        $key = 'concurrent-lock-001';
        $routeHash = hash('sha256', 'POST|/api/pagos');
        $lockKey = sprintf('idempotency:%d:%s:%s', $admin->empresa_id, $routeHash, hash('sha256', $key));
        $lock = Cache::lock($lockKey, 30);
        $this->assertTrue($lock->get());

        try {
            $this->authenticatedJson('POST', '/api/pagos', $payload, $admin, [
                'Idempotency-Key' => $key,
            ])->assertStatus(409)
                ->assertJsonPath('error_code', 'IDEMPOTENCY_IN_PROGRESS')
                ->assertHeader('Retry-After', '2');
        } finally {
            $lock->release();
        }
    }

    #[Test]
    public function idempotency_keys_are_isolated_per_tenant_and_pruned_when_expired(): void
    {
        $adminA = $this->createAdmin();
        $empresaB = $this->createEmpresa();
        $adminB = $this->createUsuario(['empresa_id' => $empresaB->id], ['Administrador']);

        $clienteA = Cliente::factory()->create(['empresa_id' => $adminA->empresa_id]);
        $clienteB = Cliente::factory()->create(['empresa_id' => $adminB->empresa_id]);
        $formaPago = FormaPago::factory()->create();

        $sharedKey = 'shared-key-cross-tenant-001';

        $resA = $this->authenticatedJson('POST', '/api/pagos', [
            'cliente_id' => $clienteA->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_pago' => '2027-01-01',
            'monto' => 1111.00,
            'moneda' => 'CRC',
        ], $adminA, ['Idempotency-Key' => $sharedKey]);
        $resA->assertStatus(201)->assertHeader('Idempotency-Replayed', 'false');

        \Illuminate\Support\Facades\Auth::forgetGuards();

        $resB = $this->authenticatedJson('POST', '/api/pagos', [
            'cliente_id' => $clienteB->id,
            'forma_pago_id' => $formaPago->id,
            'fecha_pago' => '2027-01-01',
            'monto' => 2222.00,
            'moneda' => 'CRC',
        ], $adminB, ['Idempotency-Key' => $sharedKey]);
        $resB->assertStatus(201)->assertHeader('Idempotency-Replayed', 'false');

        $this->assertSame(2, ApiIdempotencyKey::withoutGlobalScopes()->count());

        // Marcar llave de A como vencida y purgar con `idempotency:prune`
        ApiIdempotencyKey::withoutGlobalScopes()
            ->where('empresa_id', $adminA->empresa_id)
            ->update(['expires_at' => now()->subMinute()]);

        $this->artisan('idempotency:prune')->assertExitCode(0);

        $this->assertSame(1, ApiIdempotencyKey::withoutGlobalScopes()->count());
        $this->assertDatabaseHas('api_idempotency_keys', ['empresa_id' => $adminB->empresa_id]);
    }
}
