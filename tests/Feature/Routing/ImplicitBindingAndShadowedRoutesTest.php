<?php

declare(strict_types=1);

namespace Tests\Feature\Routing;

use App\Models\Cliente;
use App\Models\CodigoActividadEconomica;
use App\Models\Configuracion;
use App\Models\CuentaPorCobrar;
use App\Models\DeduccionLegal;
use App\Models\EntidadEtiqueta;
use App\Models\Etiqueta;
use App\Models\MensajeHacienda;
use App\Models\Rol;
use App\Models\RolUsuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Verifica las 14 correcciones de enrutamiento en vivo, bindings implícitos, rutas
 * des-sombreadas, pureza de solo-lectura en GET y cabeceras RFC 8594 Sunset (FASE 52).
 */
class ImplicitBindingAndShadowedRoutesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function repaired_implicit_model_bindings_return_404_on_missing_and_mutate_real_records(): void
    {
        $this->seed(\Database\Seeders\PermisosSeeder::class);
        $this->seed(\Database\Seeders\RolesSeeder::class);
        $admin = $this->createUsuario([], ['Administrador']);
        $empresa = $admin->empresa;

        // 1. deducciones-legales ({deduccionLegal})
        $this->authenticatedJson('GET', '/api/deducciones-legales/999999', [], $admin)
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 404)
            ->assertJsonStructure(['trace_id']);

        $deduccion = DeduccionLegal::factory()->create([
            'nombre' => 'CCSS F52',
            'activa' => true,
            'eliminado' => false,
        ]);

        $this->authenticatedJson('GET', "/api/deducciones-legales/{$deduccion->id}", [], $admin)
            ->assertOk()
            ->assertJsonPath('data.id', $deduccion->id);

        // 2. mensajes-hacienda ({mensajeHacienda})
        $this->authenticatedJson('GET', '/api/mensajes-hacienda/999999', [], $admin)
            ->assertStatus(404);

        $mensaje = MensajeHacienda::factory()->create([
            'empresa_id' => $empresa->id,
        ]);

        $this->authenticatedJson('GET', "/api/mensajes-hacienda/{$mensaje->id}", [], $admin)
            ->assertOk()
            ->assertJsonPath('data.id', $mensaje->id);

        // 3. codigos-actividad-economica ({codigoActividadEconomica})
        $this->authenticatedJson('GET', '/api/codigos-actividad-economica/999999', [], $admin)
            ->assertStatus(404);

        $codigo = CodigoActividadEconomica::create([
            'codigo' => '722001',
            'descripcion' => 'Desarrollo de Software ERP',
            'categoria' => 'Tecnología',
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->authenticatedJson('GET', "/api/codigos-actividad-economica/{$codigo->id}", [], $admin)
            ->assertOk()
            ->assertJsonPath('data.id', $codigo->id);

        // 4. DELETE /api/usuarios/{usuario}/roles/{rol} revoca realmente el rol en BD
        $operador = $this->createUsuario(['empresa_id' => $empresa->id, 'email' => 'op-f52@test.com'], ['Usuario']);
        $rolUsuario = Rol::where('nombre', 'Usuario')->firstOrFail();

        $this->authenticatedJson('DELETE', "/api/usuarios/{$operador->id}/roles/{$rolUsuario->id}", [], $admin)
            ->assertOk();

        $this->assertDatabaseHas('rol_usuario', [
            'usuario_id' => $operador->id,
            'rol_id' => $rolUsuario->id,
            'eliminado' => 1,
        ]);
    }

    #[Test]
    public function unshadowed_routes_por_vencer_mfa_post_only_readonly_profile_and_rfc8594_sunset(): void
    {
        $this->seed(\Database\Seeders\PermisosSeeder::class);
        $this->seed(\Database\Seeders\RolesSeeder::class);
        $admin = $this->createUsuario([], ['Administrador']);
        $empresa = $admin->empresa;

        // 1. GET /api/entidad-etiquetas/por-entidad ya NO es sombreada por /{entidadEtiqueta}
        $etiqueta = Etiqueta::createForTenant($empresa->id, [
            'nombre' => 'VIP-F52',
            'color' => '#2563eb',
            'activo' => true,
        ]);
        EntidadEtiqueta::create([
            'etiqueta_id' => $etiqueta->id,
            'entidad_tipo' => 'cliente',
            'entidad_id' => 77,
            'activo' => true,
            'eliminado' => false,
        ]);

        $this->authenticatedJson('GET', '/api/entidad-etiquetas/por-entidad?entidad_tipo=cliente&entidad_id=77', [], $admin)
            ->assertOk()
            ->assertJsonPath('success', true);

        // 2. PUT /api/configuraciones/actualizar-multiples ya NO es sombreada por /{configuracion}
        $cfg = Configuracion::createForTenant($empresa->id, [
            'clave' => 'f52.moneda_default',
            'valor' => 'CRC',
            'tipo_dato' => Configuracion::TIPO_STRING,
            'activo' => true,
        ]);

        $this->authenticatedJson('PUT', '/api/configuraciones/actualizar-multiples', [
            'configuraciones' => [
                ['clave' => $cfg->clave, 'valor' => 'USD'],
            ],
        ], $admin)->assertOk();

        $this->assertSame('USD', $cfg->fresh()?->valor);

        // 3. GET /api/cuentas-por-cobrar/por-vencer/list retorna cuentas próximas a vencer (NO vencidas)
        $cliente = Cliente::factory()->create(['empresa_id' => $empresa->id]);
        CuentaPorCobrar::createForTenant($empresa->id, [
            'cliente_id' => $cliente->id,
            'numero_documento' => 'CXC-F52-VENC',
            'fecha_emision' => now()->subDays(20)->toDateString(),
            'fecha_vencimiento' => now()->subDays(5)->toDateString(),
            'monto_original' => '50000.00',
            'monto_pagado' => '0.00',
            'monto_pendiente' => '50000.00',
            'estado' => 'Vencida',
            'activo' => true,
        ]);
        CuentaPorCobrar::createForTenant($empresa->id, [
            'cliente_id' => $cliente->id,
            'numero_documento' => 'CXC-F52-PROX',
            'fecha_emision' => now()->toDateString(),
            'fecha_vencimiento' => now()->addDays(3)->toDateString(),
            'monto_original' => '25000.00',
            'monto_pagado' => '0.00',
            'monto_pendiente' => '25000.00',
            'estado' => 'Pendiente',
            'activo' => true,
        ]);

        $this->authenticatedJson('GET', '/api/cuentas-por-cobrar/por-vencer/list?dias=7', [], $admin)
            ->assertOk()
            ->assertJsonPath('data.cantidad_por_vencer', 1)
            ->assertJsonPath('data.total_por_vencer', 25000);

        // 4. GET /api/v5/tenant/security/mfa-setup bloqueado (solo POST permitido -> 405)
        $this->authenticatedJson('GET', '/api/v5/tenant/security/mfa-setup', [], $admin)
            ->assertStatus(405);

        // 5. GET /api/v5/user/profile ejecuta 0 escrituras SQL (INSERT/UPDATE/DELETE)
        $writeQueries = [];
        DB::listen(static function ($query) use (&$writeQueries): void {
            if (preg_match('/^\s*(insert|update|delete)\b/i', $query->sql) === 1) {
                // Excluir actualización estándar de last_used_at del PersonalAccessToken de Sanctum
                if (! str_contains(strtolower($query->sql), 'personal_access_tokens')) {
                    $writeQueries[] = $query->sql;
                }
            }
        });

        $this->authenticatedJson('GET', '/api/v5/user/profile', [], $admin)
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame([], $writeQueries, 'GET /api/v5/user/profile no debe realizar escrituras en BD.');

        // 6. Ruta accidental /api/auth/v5/user/profile eliminada (404)
        $this->authenticatedJson('GET', '/api/auth/v5/user/profile', [], $admin)
            ->assertStatus(404);

        // 7. Alias deprecados emiten cabeceras RFC 8594 Deprecation + Sunset + Link
        $aliasResp = $this->authenticatedJson('GET', '/api/auth/me', [], $admin);
        $aliasResp->assertOk();
        $this->assertTrue($aliasResp->headers->has('Deprecation'));
        $this->assertTrue($aliasResp->headers->has('Sunset'));
        $this->assertStringContainsString('rel="successor-version"', (string) $aliasResp->headers->get('Link'));

        // 8. Controladores D4 montados: /api/auditoria-actividades, /api/fe-certificados-digitales, /api/notificaciones
        $this->authenticatedJson('GET', '/api/auditoria-actividades', [], $admin)->assertOk();
        $this->authenticatedJson('GET', '/api/fe-certificados-digitales', [], $admin)->assertOk();
        $this->authenticatedJson('GET', '/api/notificaciones', [], $admin)->assertOk();
    }
}
