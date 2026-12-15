<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\MultiTenancyException;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Usuario;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Suite Exhaustiva de Aislamiento Multi-Tenant (FASE 55 — QA-03 / Regla 1).
 *
 * Verifica:
 * - Aislamiento HTTP CRUD real (GET, show, POST, PUT, DELETE)
 * - Fail-closed sin contexto de inquilino en modo HTTP
 * - Resolución de cabecera X-Senselab-Tenant-Id
 * - Aislamiento Eloquent + protección mass-assignment + bloqueo de mutación cross-tenant
 *   para el 100% de los modelos con trait BelongsToTenant (63+ modelos vía DataProvider).
 */
#[CoversClass(BelongsToTenant::class)]
#[Group('multitenancy')]
#[Group('security')]
class MultiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresaA;
    private Empresa $empresaB;
    private Usuario $usuarioA;
    private Usuario $usuarioB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();

        $this->empresaA = $this->createEmpresa([
            'nombre' => 'Empresa A',
            'num_identificacion_dgt' => '3-101-100001',
            'email' => 'empresa-a@test.com',
        ]);

        $this->empresaB = $this->createEmpresa([
            'nombre' => 'Empresa B',
            'num_identificacion_dgt' => '3-101-100002',
            'email' => 'empresa-b@test.com',
        ]);

        $this->usuarioA = $this->createUsuario([
            'empresa_id' => $this->empresaA->id,
            'email' => 'admin-a@test.com',
        ], ['Administrador']);

        $this->usuarioB = $this->createUsuario([
            'empresa_id' => $this->empresaB->id,
            'email' => 'admin-b@test.com',
        ], ['Administrador']);
    }

    /**
     * Descubre dinámicamente todos los modelos en app/Models que utilizan BelongsToTenant.
     *
     * @return array<string, array{0: class-string<Model>}>
     */
    public static function allTenantModelsProvider(): array
    {
        $modelsDir = dirname(__DIR__, 2) . '/app/Models';
        $files = glob($modelsDir . '/*.php') ?: [];
        sort($files);

        $cases = [];
        foreach ($files as $file) {
            $shortName = basename($file, '.php');
            /** @var class-string<Model> $fqcn */
            $fqcn = 'App\\Models\\' . $shortName;
            if (!class_exists($fqcn) || !is_subclass_of($fqcn, Model::class)) {
                continue;
            }

            $traits = class_uses_recursive($fqcn);
            if (in_array(BelongsToTenant::class, $traits, true)) {
                $cases[$shortName] = [$fqcn];
            }
        }

        return $cases;
    }

    #[Test]
    public function test_catalogo_belongs_to_tenant_tiene_cobertura_completa(): void
    {
        $models = self::allTenantModelsProvider();
        $this->assertGreaterThanOrEqual(
            62,
            count($models),
            'Deben verificarse al menos 62 modelos BelongsToTenant activos.'
        );
    }

    /**
     * @param class-string<Model> $modelClass
     */
    #[Test]
    #[DataProvider('allTenantModelsProvider')]
    public function test_modelo_belongs_to_tenant_garantiza_aislamiento_estricto(string $modelClass): void
    {
        // 1. Regla 1: empresa_id nunca puede estar en $fillable
        /** @var Model $instance */
        $instance = new $modelClass();
        $this->assertNotContains(
            'empresa_id',
            $instance->getFillable(),
            "{$modelClass} no debe exponer empresa_id en \$fillable."
        );

        // 2. Crear un registro aislado para Empresa A y otro para Empresa B
        Auth::forgetGuards();
        Empresa::forgetCurrent();

        /** @var Model $recordA */
        $recordA = $modelClass::factory()->create(['empresa_id' => $this->empresaA->id]);
        /** @var Model $recordB */
        $recordB = $modelClass::factory()->create(['empresa_id' => $this->empresaB->id]);

        $this->assertSame($this->empresaA->id, (int) $recordA->getAttribute('empresa_id'));
        $this->assertSame($this->empresaB->id, (int) $recordB->getAttribute('empresa_id'));

        // 3. Autenticado como Tenant A: solo ve registros de Tenant A y jamás encuentra el de Tenant B
        $this->actingAs($this->usuarioA, 'sanctum');
        $visibleForA = $modelClass::all();
        $idsA = $visibleForA->modelKeys();

        $this->assertContains($recordA->getKey(), $idsA, "{$modelClass}: Tenant A debe ver su propio registro.");
        $this->assertNotContains($recordB->getKey(), $idsA, "{$modelClass}: Tenant A NO puede ver registros de Tenant B.");
        $this->assertTrue(
            $visibleForA->every(fn (Model $m): bool => (int) $m->getAttribute('empresa_id') === $this->empresaA->id),
            "{$modelClass}: Todos los registros visibles para Tenant A deben pertenecer a Tenant A."
        );
        $this->assertNull(
            $modelClass::find($recordB->getKey()),
            "{$modelClass}: find() por ID ajeno debe retornar null bajo scope Tenant A."
        );

        // 4. Autenticado como Tenant B: espejo exacto
        $this->actingAs($this->usuarioB, 'sanctum');
        $visibleForB = $modelClass::all();
        $idsB = $visibleForB->modelKeys();

        $this->assertContains($recordB->getKey(), $idsB, "{$modelClass}: Tenant B debe ver su propio registro.");
        $this->assertNotContains($recordA->getKey(), $idsB, "{$modelClass}: Tenant B NO puede ver registros de Tenant A.");
        $this->assertNull(
            $modelClass::find($recordA->getKey()),
            "{$modelClass}: find() por ID ajeno debe retornar null bajo scope Tenant B."
        );

        // 5. Mutación cross-tenant de empresa_id prohibida a nivel de modelo
        $mutated = false;
        try {
            $recordA->setAttribute('empresa_id', $this->empresaB->id);
            $recordA->save();
            $mutated = true;
        } catch (MultiTenancyException) {
            $mutated = false;
        }
        $this->assertFalse($mutated, "{$modelClass}: Mutar empresa_id cross-tenant debe lanzar MultiTenancyException.");

        Auth::forgetGuards();
        Empresa::forgetCurrent();
    }

    // ── Productos (HTTP CRUD Isolation) ────────────────────────

    #[Test]
    public function test_usuario_solo_ve_productos_de_su_empresa(): void
    {
        $productoA = $this->createProducto(['nombre' => 'Producto Empresa A'], $this->empresaA);
        $productoB = $this->createProducto(['nombre' => 'Producto Empresa B'], $this->empresaB);

        $response = $this->authenticatedJson('GET', '/api/productos', [], $this->usuarioA);

        $response->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('id')->toArray();

        $this->assertContains($productoA->id, $ids);
        $this->assertNotContains($productoB->id, $ids);
    }

    #[Test]
    public function test_usuario_no_puede_ver_producto_de_otra_empresa(): void
    {
        $productoB = $this->createProducto(['nombre' => 'Producto Empresa B'], $this->empresaB);

        $response = $this->authenticatedJson('GET', "/api/productos/{$productoB->id}", [], $this->usuarioA);

        $response->assertStatus(404);
    }

    #[Test]
    public function test_producto_asigna_empresa_id_automaticamente(): void
    {
        $response = $this->authenticatedJson('POST', '/api/productos', [
            'nombre' => 'Auto Tenant Producto',
            'codigo' => 'ATP-' . strtoupper(substr(md5(uniqid('', true)), 0, 8)),
            'tipo' => 'producto',
            'precio_venta' => 500.00,
            'categoria_id' => $this->getCategoriaProducto()->id,
            'unidad_medida_id' => $this->getUnidadMedida()->id,
        ], $this->usuarioA);

        $response->assertStatus(201);

        $producto = Producto::withoutGlobalScopes()->find($response->json('data.id'));
        $this->assertNotNull($producto);
        $this->assertSame($this->empresaA->id, (int) $producto->empresa_id);
    }

    // ── Sucursales ──────────────────────────────────────────────

    #[Test]
    public function test_usuario_solo_ve_sucursales_de_su_empresa(): void
    {
        $sucursalA = $this->createSucursal($this->empresaA, ['nombre' => 'Sucursal Empresa A']);
        $sucursalB = $this->createSucursal($this->empresaB, ['nombre' => 'Sucursal Empresa B']);

        $response = $this->authenticatedJson('GET', '/api/sucursales', [], $this->usuarioA);

        $response->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('id')->toArray();

        $this->assertContains($sucursalA->id, $ids);
        $this->assertNotContains($sucursalB->id, $ids);
    }

    // ── Modelo con scope global ────────────────────────────────

    #[Test]
    public function test_global_scope_filtra_queries_eloquent(): void
    {
        $this->createProducto(['nombre' => 'Prod A1'], $this->empresaA);
        $this->createProducto(['nombre' => 'Prod A2'], $this->empresaA);
        $this->createProducto(['nombre' => 'Prod B1'], $this->empresaB);

        $this->actingAs($this->usuarioA, 'sanctum');

        $productos = Producto::all();
        $this->assertSame(2, $productos->count());
        $this->assertTrue($productos->every(fn (Producto $p): bool => (int) $p->empresa_id === $this->empresaA->id));
    }

    #[Test]
    public function test_without_global_scopes_retorna_todos_los_registros(): void
    {
        $this->createProducto(['nombre' => 'Prod A'], $this->empresaA);
        $this->createProducto(['nombre' => 'Prod B'], $this->empresaB);

        $total = Producto::withoutGlobalScopes()->count();
        $this->assertSame(2, $total);
    }

    // ── Aislamiento en operaciones de escritura ────────────────

    #[Test]
    public function test_no_puede_actualizar_recurso_de_otra_empresa(): void
    {
        $productoB = $this->createProducto(['nombre' => 'Producto B'], $this->empresaB);

        $response = $this->authenticatedJson(
            'PUT',
            "/api/productos/{$productoB->id}",
            ['nombre' => 'Hackeado'],
            $this->usuarioA
        );

        $response->assertStatus(404);

        $productoB->refresh();
        $this->assertSame('Producto B', $productoB->nombre);
    }

    #[Test]
    public function test_no_puede_eliminar_recurso_de_otra_empresa(): void
    {
        $productoB = $this->createProducto(['nombre' => 'Producto B Intocable'], $this->empresaB);

        $response = $this->authenticatedJson('DELETE', "/api/productos/{$productoB->id}", [], $this->usuarioA);

        $response->assertStatus(404);
        $this->assertTrue(Producto::withoutGlobalScopes()->where('id', $productoB->id)->exists());
    }

    // ── Edge cases (Fail-Closed real) ──────────────────────────

    #[Test]
    public function test_sin_inquilino_en_modo_fail_closed_no_expone_datos(): void
    {
        $this->createProducto(['nombre' => 'Producto Secreto A'], $this->empresaA);
        $this->createProducto(['nombre' => 'Producto Secreto B'], $this->empresaB);

        Auth::forgetGuards();
        Empresa::forgetCurrent();
        config()->set('multitenancy.fail_closed_in_console', true);

        try {
            $this->assertSame(0, Producto::count());
        } finally {
            config()->set('multitenancy.fail_closed_in_console', false);
        }
    }

    #[Test]
    public function test_header_subdomain_tenant_finder_resolves_prefixed_tenant_id(): void
    {
        $finder = new \App\Multitenancy\TenantFinder\HeaderSubdomainTenantFinder();

        $request = \Illuminate\Http\Request::create('/api/productos', 'GET');
        $request->headers->set('X-Senselab-Tenant-Id', 'sl_tenant_' . str_pad((string) $this->empresaA->id, 6, '0', STR_PAD_LEFT));

        $resolvedTenant = $finder->findForRequest($request);

        $this->assertNotNull($resolvedTenant);
        $this->assertSame($this->empresaA->id, (int) $resolvedTenant->id);
    }
}
