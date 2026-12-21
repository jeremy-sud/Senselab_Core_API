<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Proveedor;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * ProveedorService - Servicio de Gestión de Proveedores
 *
 * Encapsula la lógica de negocio para proveedores:
 * - CRUD operations
 * - Búsqueda multi-campo (nombre, nombre_comercial, número, email)
 * - Carga de relaciones (órdenes recientes, cuentas pendientes)
 * - Soft delete
 *
 * Fecha de creación: 12 de febrero de 2026
 * Refactorizado FASE 8 - Service Layer Pattern
 */
class ProveedorService
{
    /**
     * Listar proveedores con filtros opcionales
     *
     * @param array<string, mixed> $filtros
     * @param int $perPage
     * @return LengthAwarePaginator<int, Proveedor>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Proveedor::with('empresa');

        if (!empty($filtros['search'])) {
            $search = $filtros['search'];
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('nombre_comercial', 'like', "%{$search}%")
                    ->orWhere('numero_identificacion', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if (!empty($filtros['empresa_id'])) {
            $query->where('empresa_id', $filtros['empresa_id']);
        }

        if (!empty($filtros['activos'])) {
            $query->where('activo', true);
        }

        return $query->orderBy('id', 'asc')->paginate($perPage);
    }

    /**
     * Crear un nuevo proveedor
     *
     * @param array<string, mixed> $data
     * @return Proveedor
     */
    public function crear(array $data): Proveedor
    {
        $proveedor = Proveedor::createWithTenant($data);

        return $proveedor->load('empresa');
    }

    /**
     * Obtener proveedor por ID con relaciones detalladas
     *
     * Incluye últimas 10 órdenes de compra y cuentas por pagar pendientes.
     *
     * @param int $id
     * @return Proveedor
     */
    public function obtener(int $id): Proveedor
    {
        return Proveedor::with([
            'empresa',
            'ordenesCompra' => function ($query) {
                $query->latest()->limit(10);
            },
            'cuentasPorPagar' => function ($query) {
                $query->where('estado', 'pendiente');
            },
        ])->findOrFail($id);
    }

    /**
     * Actualizar un proveedor existente
     *
     * @param Proveedor $proveedor
     * @param array<string, mixed> $data
     * @return Proveedor
     */
    public function actualizar(Proveedor $proveedor, array $data): Proveedor
    {
        $proveedor->update($data);

        return $proveedor->load('empresa');
    }

    /**
     * Eliminar un proveedor (soft delete)
     *
     * @param Proveedor $proveedor
     * @return bool
     */
    public function eliminar(Proveedor $proveedor): bool
    {
        $proveedor->update([
            'activo' => false,
            'eliminado' => true,
        ]);

        return true;
    }

    /**
     * Calcular saldo pendiente de proveedor
     *
     * @param Proveedor $proveedor
     * @return float
     */
    public function calcularSaldoPendiente(Proveedor $proveedor): float
    {
        $query = $proveedor->cuentasPorPagar()->where('eliminado', false);

        return (float) (
            $query->sum('monto_original') -
            $query->sum('monto_pagado')
        );
    }

    /**
     * Buscar proveedor por número de identificación dentro del tenant actual
     */
    public function buscarPorIdentificacion(string $identificacion): ?Proveedor
    {
        return Proveedor::where('eliminado', false)
            ->where('numero_identificacion', trim($identificacion))
            ->first();
    }

    /**
     * Histórico de órdenes de compra de un proveedor dentro del tenant actual
     *
     * @return LengthAwarePaginator<int, \App\Models\OrdenCompra>
     */
    public function comprasHistorico(Proveedor $proveedor, int $perPage = 15): LengthAwarePaginator
    {
        return \App\Models\OrdenCompra::where('proveedor_id', $proveedor->id)
            ->where('eliminado', false)
            ->orderByDesc('fecha_orden')
            ->paginate($perPage);
    }

    /**
     * Enriquecer datos fiscales de un proveedor consultando la API pública de Hacienda (/fe/ae).
     *
     * @return array<string, mixed>
     */
    public function enriquecerDesdeHacienda(
        Proveedor $proveedor,
        bool $aplicarCambios = false,
        bool $forzarRefresco = false,
        ?CostaRicaPublicApiService $publicApi = null
    ): array {
        $identificacion = (string) $proveedor->numero_identificacion;
        if (trim($identificacion) === '') {
            return [
                'found' => false,
                'status' => 422,
                'message' => 'El proveedor no tiene un número de identificación registrado.',
                'actualizado' => false,
                'hacienda' => null,
            ];
        }

        $api = $publicApi ?? app(CostaRicaPublicApiService::class);
        $consulta = $api->consultarContribuyente($identificacion, $forzarRefresco);

        if (!($consulta['found'] ?? false) || !is_array($consulta['data'] ?? null)) {
            return [
                'found' => false,
                'status' => (int) ($consulta['status'] ?? 404),
                'message' => (string) ($consulta['message'] ?? 'Contribuyente no encontrado en Hacienda'),
                'actualizado' => false,
                'hacienda' => null,
            ];
        }

        $datos = $consulta['data'];
        $actualizado = false;
        /** @var array<string, string> $cambiosAplicados */
        $cambiosAplicados = [];

        if ($aplicarCambios) {
            \Illuminate\Support\Facades\DB::transaction(static function () use ($proveedor, $datos, &$actualizado, &$cambiosAplicados): void {
                $updates = [];
                if (!empty($datos['nombre'])) {
                    $updates['nombre'] = (string) $datos['nombre'];
                }
                if (!empty($datos['tipo_identificacion'])) {
                    $updates['tipo_identificacion'] = (string) $datos['tipo_identificacion'];
                }
                if ($updates !== []) {
                    $proveedor->update($updates);
                    $cambiosAplicados = $updates;
                    $actualizado = true;
                }
            });
            $proveedor->refresh();
        }

        return [
            'found' => true,
            'status' => 200,
            'actualizado' => $actualizado,
            'cambios_aplicados' => $cambiosAplicados,
            'proveedor' => $proveedor->load('empresa'),
            'hacienda' => $datos,
            'fuente' => $consulta['fuente'] ?? 'Ministerio de Hacienda CR (/fe/ae)',
        ];
    }
}
