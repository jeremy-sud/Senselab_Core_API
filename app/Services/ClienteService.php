<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\ClienteCreadoEvent;
use App\Models\OutboxEvent;
use App\Services\Outbox\OutboxService;
use Illuminate\Support\Facades\DB;
use App\Models\Cliente;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Servicio para gestionar Clientes
 *
 * Encapsula la lógica de negocio para clientes
 */
class ClienteService
{
    /**
     * Listar clientes con filtros y paginación
     *
     * @param array<string, mixed> $filtros
     * @param int $perPage
     * @return LengthAwarePaginator<int, Cliente>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Cliente::with('empresa');

        if (!empty($filtros['search'])) {
            $search = $filtros['search'];
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('apellidos', 'like', "%{$search}%")
                    ->orWhere('nombre_comercial', 'like', "%{$search}%")
                    ->orWhere('numero_identificacion', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if (!empty($filtros['empresa_id'])) {
            $query->where('empresa_id', $filtros['empresa_id']);
        }

        if (!empty($filtros['tipo_identificacion'])) {
            $query->porTipoIdentificacion($filtros['tipo_identificacion']);
        }

        if (!empty($filtros['activos'])) {
            $query->activos();
        }

        return $query->orderBy('id', 'asc')->paginate($perPage);
    }

    /**
     * Crear un nuevo cliente
     *
     * @param array<string, mixed> $data
     * @return Cliente
     */
    public function crear(array $data): Cliente
    {
        return DB::transaction(static function () use ($data): Cliente {
            $cliente = Cliente::create($data);
            $cliente->load('empresa');

            $empresaId = (int) $cliente->empresa_id;
            $payload = [
                'cliente_id' => $cliente->id,
                'nombre' => $cliente->nombre,
                'numero_identificacion' => $cliente->numero_identificacion,
                'email' => $cliente->email,
            ];

            app(OutboxService::class)->record(
                $empresaId,
                'cliente.creado',
                $payload,
                'cliente',
                $cliente->id,
                OutboxEvent::CHANNEL_WEBHOOK
            );

            DB::afterCommit(static function () use ($empresaId, $payload): void {
                ClienteCreadoEvent::dispatch($empresaId, $payload, true);
            });

            return $cliente;
        });
    }

    /**
     * Obtener cliente por ID con relaciones
     *
     * @param int $id
     * @return Cliente
     */
    public function obtener(int $id): Cliente
    {
        return Cliente::with([
            'empresa',
            'ventas' => function ($query) {
                $query->latest()->limit(10);
            },
            'cuentasPorCobrar' => function ($query) {
                $query->where('estado', 'pendiente');
            }
        ])->findOrFail($id);
    }

    /**
     * Actualizar un cliente existente
     *
     * @param Cliente $cliente
     * @param array<string, mixed> $data
     * @return Cliente
     */
    public function actualizar(Cliente $cliente, array $data): Cliente
    {
        $cliente->update($data);
        $cliente->load('empresa');
        return $cliente;
    }

    /**
     * Eliminar un cliente (soft delete)
     *
     * @param Cliente $cliente
     * @return bool
     */
    public function eliminar(Cliente $cliente): bool
    {
        $cliente->update([
            'activo' => false,
            'eliminado' => true,
        ]);
        return true;
    }

    /**
     * Calcular saldo pendiente de cliente
     *
     * @param Cliente $cliente
     * @return float
     */
    public function calcularSaldoPendiente(Cliente $cliente): float
    {
        $query = $cliente->cuentasPorCobrar()->where('eliminado', false);

        return (float) (
            $query->sum('monto_original') -
            $query->sum('monto_pagado')
        );
    }

    /**
     * Buscar cliente activo por número de identificación dentro del tenant actual
     */
    public function buscarPorIdentificacion(string $identificacion): ?Cliente
    {
        return Cliente::where('eliminado', false)
            ->where('numero_identificacion', trim($identificacion))
            ->first();
    }

    /**
     * Enriquecer datos fiscales de un cliente consultando la API pública de Hacienda (/fe/ae).
     *
     * @return array<string, mixed>
     */
    public function enriquecerDesdeHacienda(
        Cliente $cliente,
        bool $aplicarCambios = false,
        bool $forzarRefresco = false,
        ?CostaRicaPublicApiService $publicApi = null
    ): array {
        $identificacion = (string) $cliente->numero_identificacion;
        if (trim($identificacion) === '') {
            return [
                'found' => false,
                'status' => 422,
                'message' => 'El cliente no tiene un número de identificación registrado.',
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
            \Illuminate\Support\Facades\DB::transaction(static function () use ($cliente, $datos, &$actualizado, &$cambiosAplicados): void {
                $updates = [];
                if (!empty($datos['nombre'])) {
                    $updates['nombre'] = (string) $datos['nombre'];
                }
                if (!empty($datos['tipo_identificacion'])) {
                    $updates['tipo_identificacion'] = (string) $datos['tipo_identificacion'];
                }
                if ($updates !== []) {
                    $cliente->update($updates);
                    $cambiosAplicados = $updates;
                    $actualizado = true;
                }
            });
            $cliente->refresh();
        }

        return [
            'found' => true,
            'status' => 200,
            'actualizado' => $actualizado,
            'cambios_aplicados' => $cambiosAplicados,
            'cliente' => $cliente->load('empresa'),
            'hacienda' => $datos,
            'fuente' => $consulta['fuente'] ?? 'Ministerio de Hacienda CR (/fe/ae)',
        ];
    }
}
