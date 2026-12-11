<?php

namespace Tests\Feature;

use App\Models\Archivo;
use App\Models\AuditoriaActividad;
use App\Models\Caja;
use App\Models\ConsecutivoFe;
use App\Models\CuentaPorCobrar;
use App\Models\DetalleOrdenCompra;
use App\Models\DetalleVenta;
use App\Models\Empresa;
use App\Models\Etiqueta;
use App\Models\MovimientoCajaChica;
use App\Models\NominaEmpleado;
use App\Models\Notificacion;
use App\Models\PagoCuentaCobrar;
use App\Models\RegimenTributario;
use App\Models\Rol;
use App\Models\TipoCambioHistorial;
use App\Models\Usuario;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RbacConsistencyTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function todos_los_permisos_de_rutas_y_base_policies_existen_en_permisos_seeder(): void
    {
        $this->seed(MasterDataSeeder::class);

        $seededSlugs = DB::table('permisos')
            ->where('activo', true)
            ->where('eliminado', false)
            ->pluck('slug')
            ->all();

        $seededSet = array_flip($seededSlugs);
        $missing = [];

        // 1. Verificar 100% de slugs en middleware permission:... de routes/api*
        $routeFiles = array_merge([base_path('routes/api.php')], glob(base_path('routes/api/*.php')) ?: []);
        foreach ($routeFiles as $file) {
            $content = (string) file_get_contents($file);
            if (preg_match_all('/permission:([^\'"]+)/', $content, $matches)) {
                foreach ($matches[1] as $raw) {
                    foreach (preg_split('/[,|]/', $raw) ?: [] as $slug) {
                        $slug = trim($slug);
                        if ($slug !== '' && !isset($seededSet[$slug])) {
                            $missing[] = "{$slug} (" . basename($file) . ')';
                        }
                    }
                }
            }
        }

        // 2. Verificar 100% de subclases de BasePolicy
        foreach (glob(app_path('Policies/*.php')) ?: [] as $file) {
            if (basename($file) === 'BasePolicy.php') {
                continue;
            }
            $content = (string) file_get_contents($file);
            if (preg_match('/protected\s+string\s+\$permission\s*=\s*[\'"]([^\'"]+)[\'"]/', $content, $m)) {
                foreach (['ver', 'crear', 'editar', 'eliminar'] as $action) {
                    $slug = "{$action}-{$m[1]}";
                    if (!isset($seededSet[$slug])) {
                        $missing[] = "{$slug} (" . basename($file) . ')';
                    }
                }
            }
        }

        $this->assertSame([], $missing, 'Permisos faltantes en PermisosSeeder: ' . implode(', ', $missing));
        $this->assertSame(PermisosSeeder::TOTAL_PERMISOS, count($seededSlugs));
    }

    #[Test]
    public function super_administrador_y_administrador_reciben_permisos_segregados_y_pasan_policies(): void
    {
        $this->seed(MasterDataSeeder::class);

        $totalPermisos = DB::table('permisos')->where('activo', true)->where('eliminado', false)->count();
        $platformCount = DB::table('permisos')
            ->where('activo', true)
            ->where('eliminado', false)
            ->whereIn('slug', \Database\Seeders\RolesSeeder::PLATFORM_ONLY_PERMISSIONS)
            ->count();
        $empresa = $this->createEmpresa();

        foreach (['Super Administrador', 'Administrador'] as $roleName) {
            $rol = Rol::where('nombre', $roleName)->firstOrFail();
            $assignedCount = DB::table('roles_permisos')
                ->where('rol_id', $rol->id)
                ->where('activo', true)
                ->count();

            $expectedCount = $roleName === 'Super Administrador'
                ? $totalPermisos
                : ($totalPermisos - $platformCount);

            $this->assertSame($expectedCount, $assignedCount, "Rol {$roleName} no tiene sincronizados los permisos esperados.");

            $user = Usuario::factory()->create(['empresa_id' => $empresa->id]);
            $user->roles()->attach($rol->id, ['activo' => true]);
            $user->clearPermissionCache();

            $modelsToView = [
                RegimenTributario::class,
                Archivo::class,
                DetalleVenta::class,
                DetalleOrdenCompra::class,
                Caja::class,
                Etiqueta::class,
                TipoCambioHistorial::class,
                NominaEmpleado::class,
                MovimientoCajaChica::class,
                PagoCuentaCobrar::class,
                ConsecutivoFe::class,
                AuditoriaActividad::class,
                Notificacion::class,
            ];

            foreach ($modelsToView as $modelClass) {
                $this->assertTrue(
                    Gate::forUser($user)->allows('viewAny', $modelClass),
                    "Rol {$roleName} fue denegado en viewAny para {$modelClass}"
                );
            }

            $this->assertTrue(Gate::forUser($user)->allows('create', RegimenTributario::class));
            $this->assertTrue(Gate::forUser($user)->allows('create', Caja::class));
            $this->assertTrue(Gate::forUser($user)->allows('create', TipoCambioHistorial::class));
            $this->assertTrue(Gate::forUser($user)->allows('create', NominaEmpleado::class));
            $this->assertTrue(Gate::forUser($user)->allows('create', ConsecutivoFe::class));
            $this->assertTrue(Gate::forUser($user)->allows('create', Notificacion::class));
        }
    }

    #[Test]
    public function usuario_sin_permisos_es_denegado_y_pago_antiguo_no_puede_eliminarse(): void
    {
        $this->seed(MasterDataSeeder::class);

        $empresa = $this->createEmpresa();
        $sinPermisos = Usuario::factory()->create(['empresa_id' => $empresa->id]);

        $this->assertFalse(Gate::forUser($sinPermisos)->allows('viewAny', RegimenTributario::class));
        $this->assertFalse(Gate::forUser($sinPermisos)->allows('create', Caja::class));
        $this->assertFalse(Gate::forUser($sinPermisos)->allows('viewAny', AuditoriaActividad::class));

        // Regresión Carbon 3: un pago de hace 45 días NO debe poder eliminarse (límite 30 días)
        $adminRol = Rol::where('nombre', 'Administrador')->firstOrFail();
        $admin = Usuario::factory()->create(['empresa_id' => $empresa->id]);
        $admin->roles()->attach($adminRol->id, ['activo' => true]);
        $admin->clearPermissionCache();

        $cuenta = CuentaPorCobrar::factory()->create(['empresa_id' => $empresa->id]);
        $formaPagoId = \App\Models\FormaPago::query()->value('id');
        $pagoAntiguo = PagoCuentaCobrar::factory()->create([
            'cuenta_por_cobrar_id' => $cuenta->id,
            'forma_pago_id' => $formaPagoId,
            'fecha_pago' => now()->subDays(45),
        ]);

        $this->assertFalse(Gate::forUser($admin)->allows('delete', $pagoAntiguo));
    }
}
