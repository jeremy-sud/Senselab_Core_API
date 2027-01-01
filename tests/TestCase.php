<?php

namespace Tests;

use App\Models\Empresa;
use App\Models\FormaPago;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\Usuario;
use Database\Seeders\PermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    private static int $uniqueCounter = 1;

    /**
     * Setup the test environment.
     */
    protected function setUp(): void
    {
        $this->assertIsolatedTestDatabase();

        parent::setUp();

        // Sembrar datos esenciales para evitar errores de foreign key
        $this->seedEssentialData();

        // Limpiar cache de Redis antes de cada test para evitar conflictos
        // con datos de tests anteriores
        if (config('cache.default') === 'redis') {
            \Illuminate\Support\Facades\Cache::flush();
        }
    }

    /**
     * Guardrail crítico: impide ejecutar RefreshDatabase contra una base de datos viva/producción.
     */
    private function assertIsolatedTestDatabase(): void
    {
        $connection = (string) (getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? 'testing'));
        $database = (string) (getenv('DB_DATABASE') ?: ($_ENV['DB_DATABASE'] ?? ':memory:'));

        if ($connection === 'testing' || ($connection === 'sqlite' && $database === ':memory:')) {
            return;
        }

        $isSafeName = str_ends_with($database, '_testing')
            || str_ends_with($database, '_test')
            || str_ends_with($database, '_verify');

        if (! $isSafeName) {
            throw new \RuntimeException(sprintf(
                'ABORTADO POR SEGURIDAD: PHPUnit intentó ejecutarse contra la base de datos no aislada "%s" (conexión "%s"). '
                . 'Usa únicamente "testing" (SQLite :memory:) o una BD cuyo nombre termine en "_testing", "_test" o "_verify".',
                $database,
                $connection
            ));
        }
    }

    /**
     * Sembrar datos esenciales para tests
     */
    protected function seedEssentialData(): void
    {
        if (\App\Models\RegimenTributario::count() === 0) {
            \App\Models\RegimenTributario::create([
                'codigo' => '01',
                'nombre' => 'Régimen General',
                'descripcion' => 'Régimen General de Tributación',
            ]);
            \App\Models\RegimenTributario::create([
                'codigo' => '02',
                'nombre' => 'Régimen Simplificado',
                'descripcion' => 'Régimen Simplificado de Tributación',
            ]);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('parametros_planilla') && \App\Models\ParametroPlanilla::count() === 0) {
            (new \Database\Seeders\ParametrosPlanillaCrSeeder())->run();
        }
    }

    /**
     * Crea una empresa de prueba
     *
     * @param array<string, mixed> $attributes
     */
    protected function createEmpresa(array $attributes = []): Empresa
    {
        $regimen = \App\Models\RegimenTributario::firstOrCreate(
            ['codigo' => '01'],
            [
                'nombre' => 'Régimen General',
                'descripcion' => 'Régimen General de Tributación',
            ]
        );

        $seq = self::$uniqueCounter++;
        $suffix = str_pad((string) ($seq % 999999), 6, '0', STR_PAD_LEFT);

        return Empresa::create(array_merge([
            'nombre' => 'Empresa Test',
            'nombre_comercial' => 'Test Corp',
            'razon_social' => 'Empresa Test S.A.',
            'num_identificacion_dgt' => '3-101-' . $suffix,
            'tipo_identificacion' => '02',
            'direccion' => 'San José, Costa Rica',
            'provincia' => '1',
            'canton' => '01',
            'distrito' => '01',
            'telefono' => '+506 2222-3333',
            'email' => 'test-' . $seq . '-' . uniqid('', true) . '@empresa.com',
            'moneda_defecto' => 'CRC',
            'regimen_tributario_id' => $regimen->id,
            'activo' => true,
            'eliminado' => false,
        ], $attributes));
    }

    /**
     * Crea una sucursal de prueba
     *
     * @param array<string, mixed> $attributes
     */
    protected function createSucursal(?Empresa $empresa = null, array $attributes = []): Sucursal
    {
        if (!$empresa) {
            $empresa = Empresa::first() ?? $this->createEmpresa();
        }

        $merged = array_merge([
            'empresa_id' => $empresa->id,
            'nombre' => 'Sucursal Principal',
            'direccion' => 'San José, Costa Rica',
            'telefono' => '+506 2222-3333',
            'email' => 'sucursal@empresa.com',
            'activo' => true,
            'eliminado' => false,
        ], $attributes);

        return Sucursal::createForTenant((int) $merged['empresa_id'], $merged);
    }

    /**
     * Crea o retorna una forma de pago de prueba
     */
    protected function getFormaPago(): FormaPago
    {
        return FormaPago::firstOrCreate(
            ['codigo_dgt' => '01'],
            [
                'nombre' => 'Efectivo',
                'descripcion' => 'Pago en efectivo',
                'activo' => true,
                'eliminado' => false,
            ]
        );
    }

    /**
     * Crea un usuario de prueba con roles y permisos opcionales
     *
     * @param array<string, mixed> $attributes
     * @param array<int, string> $roles
     */
    protected function createUsuario(array $attributes = [], array $roles = []): Usuario
    {
        $empresa = Empresa::first() ?? $this->createEmpresa();
        $seq = self::$uniqueCounter++;

        $usuario = Usuario::create(array_merge([
            'nombre' => 'Usuario',
            'apellidos' => 'Test',
            'email' => 'test-' . $seq . '-' . substr(md5(uniqid('', true)), 0, 6) . '@test.com',
            'password_hash' => bcrypt('password123'),
            'empresa_id' => $empresa->id,
            'activo' => true,
            'eliminado' => false,
        ], $attributes));

        if (!empty($roles)) {
            foreach ($roles as $roleName) {
                $rol = Rol::where('nombre', $roleName)->first();
                if ($rol) {
                    $usuario->roles()->attach($rol->id);
                }
            }
            if (method_exists($usuario, 'clearPermissionCache')) {
                $usuario->clearPermissionCache();
            }
        }

        return $usuario;
    }

    /**
     * Crea un usuario administrador con todos los permisos
     *
     * @param array<string, mixed> $attributes
     */
    protected function createAdminUsuario(array $attributes = []): Usuario
    {
        return $this->createUsuario($attributes, ['Administrador']);
    }

    /**
     * Crea un usuario Super Administrador con permisos globales de plataforma.
     *
     * @param array<string, mixed> $attributes
     */
    protected function createSuperAdminUsuario(array $attributes = []): Usuario
    {
        return $this->createUsuario($attributes, ['Super Administrador']);
    }

    /**
     * Autentica un usuario y retorna el token
     */
    protected function actingAsUsuario(?Usuario $usuario = null): string
    {
        if (!$usuario) {
            $usuario = $this->createAdminUsuario();
        }

        return $usuario->createToken('test-token')->plainTextToken;
    }

    /**
     * Helper para hacer peticiones autenticadas
     *
     * @param array<string, mixed> $data
     * @param array<string, string> $extraHeaders
     */
    protected function authenticatedJson(
        string $method,
        string $uri,
        array $data = [],
        ?Usuario $usuario = null,
        array $extraHeaders = []
    ): \Illuminate\Testing\TestResponse {
        \Illuminate\Support\Facades\Auth::forgetGuards();
        Empresa::forgetCurrent();
        $token = $this->actingAsUsuario($usuario);

        $response = $this->withHeaders(array_merge([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ], $extraHeaders))->json($method, $uri, $data);

        // Evitar que el header Authorization de la petición previa contamine fixtures Eloquent creados posteriormente
        $this->app->make('request')->headers->remove('Authorization');
        foreach (array_keys($extraHeaders) as $headerName) {
            $this->app->make('request')->headers->remove($headerName);
        }
        \Illuminate\Support\Facades\Auth::forgetGuards();
        Empresa::forgetCurrent();

        return $response;
    }

    /**
     * Crea roles básicos para testing
     */
    protected function seedRoles(): void
    {
        $roles = [
            ['nombre' => 'Super Administrador', 'descripcion' => 'Acceso total absoluto al sistema'],
            ['nombre' => 'Administrador', 'descripcion' => 'Acceso operativo dentro de su empresa'],
            ['nombre' => 'Gerente', 'descripcion' => 'Acceso a gestión y reportes'],
            ['nombre' => 'Vendedor', 'descripcion' => 'Acceso a ventas y clientes'],
            ['nombre' => 'Bodeguero', 'descripcion' => 'Acceso a inventario'],
        ];

        foreach ($roles as $rol) {
            Rol::firstOrCreate(['nombre' => $rol['nombre']], $rol);
        }
    }

    /**
     * Delega estrictamente en el catálogo canónico de PermisosSeeder (FASE 55 — QA-03).
     */
    protected function seedPermisos(): void
    {
        (new PermisosSeeder())->run();

        foreach (['Super Administrador', 'Administrador'] as $roleName) {
            $rol = Rol::where('nombre', $roleName)->first();
            if ($rol) {
                $this->assignAllPermissionsToRole($rol);
            }
        }
    }

    /**
     * Asigna todos los permisos a un rol
     */
    protected function assignAllPermissionsToRole(Rol $rol): void
    {
        $permisos = Permiso::all()->pluck('id')->toArray();
        if (method_exists($rol, 'syncPermissions')) {
            $rol->syncPermissions($permisos);
        } else {
            $syncData = [];
            foreach ($permisos as $permisoId) {
                $syncData[$permisoId] = ['activo' => true];
            }
            $rol->permisos()->sync($syncData);
        }
    }

    /**
     * Crea o retorna una categoría de producto
     */
    protected function getCategoriaProducto(?Empresa $empresa = null): \App\Models\CategoriaProducto
    {
        return \App\Models\CategoriaProducto::firstOrCreate(
            ['nombre' => 'Categoría Test'],
            ['activo' => true, 'eliminado' => false]
        );
    }

    /**
     * Crea o retorna una unidad de medida
     */
    protected function getUnidadMedida(): \App\Models\UnidadMedida
    {
        return \App\Models\UnidadMedida::firstOrCreate(
            ['codigo_dgt' => 'Unn'],
            ['nombre' => 'Unidad', 'activo' => true, 'eliminado' => false]
        );
    }

    /**
     * Crea un producto de prueba con todos los campos requeridos
     *
     * @param array<string, mixed> $attributes
     */
    protected function createProducto(array $attributes = [], ?Empresa $empresa = null): \App\Models\Producto
    {
        if (!$empresa) {
            $empresa = Empresa::first() ?? $this->createEmpresa();
        }

        $categoria = $this->getCategoriaProducto($empresa);
        $unidad = $this->getUnidadMedida();

        $uniqueId = uniqid('', true);
        $shortId = substr(md5($uniqueId), 0, 8);

        $merged = array_merge([
            'empresa_id' => $empresa->id,
            'categoria_id' => $categoria->id,
            'unidad_medida_id' => $unidad->id,
            'nombre' => 'Producto Test ' . $shortId,
            'codigo' => 'PROD' . strtoupper($shortId),
            'tipo' => 'producto',
            'precio_venta' => 1000.00,
            'activo' => true,
            'eliminado' => false,
        ], $attributes);

        return \App\Models\Producto::createForTenant((int) $merged['empresa_id'], $merged);
    }
}
