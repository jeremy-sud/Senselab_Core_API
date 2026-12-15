<?php

declare(strict_types=1);

namespace App\Services\Testing;

use App\Models\Almacen;
use App\Models\CategoriaProducto;
use App\Models\Cliente;
use App\Models\ComprobanteElectronicoFe;
use App\Models\Empresa;
use App\Models\EntradaInventario;
use App\Models\Producto;
use App\Models\RegimenTributario;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\TipoCliente;
use App\Models\UnidadMedida;
use App\Models\Usuario;
use App\Models\Venta;
use Database\Seeders\PermisosSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Servicio exclusivo para entorno `testing` encargado de preparar los Provider States
 * solicitados por Pact PHP durante la verificación de contratos (FASE 55 — FASE 14 / QA-03).
 */
class PactProviderStateService
{
    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function applyState(string $state, string $action = 'setup', array $params = []): array
    {
        if ($action === 'teardown') {
            Empresa::forgetCurrent();

            return ['status' => 'torn_down', 'state' => $state];
        }

        $empresa = $this->ensureBaseTenant();

        return match ($state) {
            'no user with email bad@example.com' => $this->ensureUserAbsent('bad@example.com'),
            'user admin@scisenselab.com exists with password',
            'authenticated user exists' => $this->ensureAdminUser($empresa),
            'cliente with id 1 exists',
            'clientes exist' => $this->ensureCliente($empresa),
            'no cliente with id 9999 exists' => $this->ensureClienteAbsent(9999),
            'producto with id 1 exists with relations',
            'productos exist',
            'productos in categoria 1 exist',
            'empresa context and products exist' => $this->ensureProducto($empresa),
            'almacen and productos exist' => $this->ensureAlmacenYProducto($empresa),
            'venta with id 1 exists with detalles',
            'ventas exist' => $this->ensureVenta($empresa),
            'comprobante 1 is ready for hacienda',
            'comprobante with id 1 exists',
            'comprobantes electronicos exist' => $this->ensureComprobante($empresa),
            'entrada inventario with id 1 exists with detalles',
            'entradas inventario exist' => $this->ensureEntrada($empresa),
            default => ['status' => 'ready', 'state' => $state, 'empresa_id' => $empresa->id],
        };
    }

    private function ensureBaseTenant(): Empresa
    {
        $regimen = RegimenTributario::firstOrCreate(
            ['codigo' => '01'],
            ['nombre' => 'Régimen General', 'descripcion' => 'Régimen General de Tributación']
        );

        $empresa = Empresa::withoutGlobalScopes()->first();
        if (! $empresa instanceof Empresa) {
            $empresa = Empresa::create([
                'nombre' => 'Senselab Pact Provider S.A.',
                'nombre_comercial' => 'Senselab Pact',
                'razon_social' => 'Senselab Pact Provider S.A.',
                'num_identificacion_dgt' => '3-101-990001',
                'tipo_identificacion' => '02',
                'direccion' => 'San José, Costa Rica',
                'provincia' => '1',
                'canton' => '01',
                'distrito' => '01',
                'telefono' => '+506 2222-3333',
                'email' => 'pact@scisenselab.com',
                'moneda_defecto' => 'CRC',
                'regimen_tributario_id' => $regimen->id,
                'activo' => true,
                'eliminado' => false,
            ]);
        }

        return $empresa;
    }

    /**
     * @return array<string, mixed>
     */
    private function ensureUserAbsent(string $email): array
    {
        Usuario::withoutGlobalScopes()->where('email', $email)->delete();

        return ['status' => 'ready', 'removed_email' => $email];
    }

    /**
     * @return array<string, mixed>
     */
    private function ensureAdminUser(Empresa $empresa): array
    {
        (new PermisosSeeder())->run();

        $rol = Rol::firstOrCreate(
            ['nombre' => 'Administrador'],
            ['descripcion' => 'Administrador Pact Provider']
        );
        $rol->permisos()->sync(\App\Models\Permiso::pluck('id')->all());

        $user = Usuario::withoutGlobalScopes()->firstOrCreate(
            ['email' => 'admin@scisenselab.com'],
            [
                'nombre' => 'Admin',
                'apellidos' => 'Pact',
                'password_hash' => Hash::make('Senselab2024!'),
                'empresa_id' => $empresa->id,
                'activo' => true,
                'eliminado' => false,
            ]
        );
        $user->roles()->syncWithoutDetaching([$rol->id]);

        return ['status' => 'ready', 'user_id' => $user->id];
    }

    /**
     * @return array<string, mixed>
     */
    private function ensureCliente(Empresa $empresa): array
    {
        $tipo = TipoCliente::firstOrCreate(
            ['nombre' => 'Regular'],
            ['descripcion' => 'Cliente regular', 'activo' => true, 'eliminado' => false]
        );

        $cliente = Cliente::withoutGlobalScopes()->where('empresa_id', $empresa->id)->first();
        if (! $cliente instanceof Cliente) {
            $cliente = Cliente::createForTenant($empresa->id, [
                'tipo_cliente_id' => $tipo->id,
                'tipo_identificacion' => '01',
                'numero_identificacion' => '1-0111-0111',
                'nombre' => 'Cliente Pact Test',
                'email' => 'cliente-pact@scisenselab.com',
                'activo' => true,
                'eliminado' => false,
            ]);
        }

        return ['status' => 'ready', 'cliente_id' => $cliente->id];
    }

    /**
     * @return array<string, mixed>
     */
    private function ensureClienteAbsent(int $id): array
    {
        Cliente::withoutGlobalScopes()->where('id', $id)->forceDelete();

        return ['status' => 'ready', 'absent_cliente_id' => $id];
    }

    /**
     * @return array<string, mixed>
     */
    private function ensureProducto(Empresa $empresa): array
    {
        $categoria = CategoriaProducto::firstOrCreate(
            ['nombre' => 'General Pact'],
            ['activo' => true, 'eliminado' => false]
        );
        $unidad = UnidadMedida::firstOrCreate(
            ['codigo_dgt' => 'Unn'],
            ['nombre' => 'Unidad', 'activo' => true, 'eliminado' => false]
        );

        $producto = Producto::withoutGlobalScopes()->where('empresa_id', $empresa->id)->first();
        if (! $producto instanceof Producto) {
            $producto = Producto::createForTenant($empresa->id, [
                'categoria_id' => $categoria->id,
                'unidad_medida_id' => $unidad->id,
                'nombre' => 'Producto Pact Test',
                'codigo' => 'PACT-001',
                'tipo' => 'producto',
                'precio_venta' => 2500.00,
                'activo' => true,
                'eliminado' => false,
            ]);
        }

        return ['status' => 'ready', 'producto_id' => $producto->id];
    }

    /**
     * @return array<string, mixed>
     */
    private function ensureAlmacenYProducto(Empresa $empresa): array
    {
        $prod = $this->ensureProducto($empresa);
        $sucursal = Sucursal::withoutGlobalScopes()->where('empresa_id', $empresa->id)->first()
            ?? Sucursal::createForTenant($empresa->id, [
                'nombre' => 'Sucursal Pact',
                'direccion' => 'San José',
                'activo' => true,
                'eliminado' => false,
            ]);

        $almacen = Almacen::withoutGlobalScopes()->where('empresa_id', $empresa->id)->first()
            ?? Almacen::createForTenant($empresa->id, [
                'sucursal_id' => $sucursal->id,
                'nombre' => 'Almacén Pact',
                'activo' => true,
                'eliminado' => false,
            ]);

        return ['status' => 'ready', 'almacen_id' => $almacen->id, 'producto_id' => $prod['producto_id']];
    }

    /**
     * @return array<string, mixed>
     */
    private function ensureVenta(Empresa $empresa): array
    {
        $venta = Venta::withoutGlobalScopes()->where('empresa_id', $empresa->id)->first();
        if (! $venta instanceof Venta) {
            $venta = Venta::factory()->create(['empresa_id' => $empresa->id]);
        }

        return ['status' => 'ready', 'venta_id' => $venta->getKey()];
    }

    /**
     * @return array<string, mixed>
     */
    private function ensureComprobante(Empresa $empresa): array
    {
        $comp = ComprobanteElectronicoFe::withoutGlobalScopes()->where('empresa_id', $empresa->id)->first();
        if (! $comp instanceof ComprobanteElectronicoFe) {
            $comp = ComprobanteElectronicoFe::factory()->create(['empresa_id' => $empresa->id]);
        }

        return ['status' => 'ready', 'comprobante_id' => $comp->getKey()];
    }

    /**
     * @return array<string, mixed>
     */
    private function ensureEntrada(Empresa $empresa): array
    {
        $entrada = EntradaInventario::withoutGlobalScopes()->where('empresa_id', $empresa->id)->first();
        if (! $entrada instanceof EntradaInventario) {
            $entrada = EntradaInventario::factory()->create(['empresa_id' => $empresa->id]);
        }

        return ['status' => 'ready', 'entrada_id' => $entrada->getKey()];
    }
}
