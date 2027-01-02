<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\API\VentaCreateDTO;
use App\Exceptions\BusinessException;
use App\Models\ApiKey;
use App\Models\Cliente;
use App\Models\ComprobanteElectronicoFe;
use App\Models\Empresa;
use App\Models\Pago;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Orquestador de integración B2B máquina-a-máquina vía `X-API-Key` (FASE 69.1).
 *
 * Delega 100% de la lógica de negocio a los servicios ERP/FE existentes manteniendo
 * aislamiento estricto multi-inquilino y resolución de actor auditable.
 */
class B2bIntegrationService
{
    public function __construct(
        private readonly ClienteService $clienteService,
        private readonly ProductoService $productoService,
        private readonly VentaService $ventaService,
        private readonly ComprobanteElectronicoService $comprobanteService,
        private readonly PagoService $pagoService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return LengthAwarePaginator<int, Cliente>
     */
    public function listarClientes(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $filtros['empresa_id'] = $empresaId;

        return $this->clienteService->listar($filtros, max(1, min(100, $perPage)));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function crearCliente(int $empresaId, array $validated): Cliente
    {
        unset($validated['empresa_id']);

        return $this->clienteService->crear($validated);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return LengthAwarePaginator<int, Producto>
     */
    public function listarProductos(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $filtros['empresa_id'] = $empresaId;

        return $this->productoService->listar($filtros, max(1, min(100, $perPage)));
    }

    /**
     * @return LengthAwarePaginator<int, Venta>
     */
    public function listarVentas(int $perPage = 15): LengthAwarePaginator
    {
        return $this->ventaService->listar(max(1, min(100, $perPage)));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function crearVenta(ApiKey $apiKey, array $validated): Venta
    {
        $empresaId = (int) $apiKey->empresa_id;
        $actorUserId = isset($validated['usuario_id']) && is_numeric($validated['usuario_id'])
            ? (int) $validated['usuario_id']
            : $this->resolveActorUsuarioId($apiKey);

        /** @var array<int, array<string, mixed>> $detalles */
        $detalles = is_array($validated['detalles'] ?? null) ? $validated['detalles'] : [];

        $dto = new VentaCreateDTO(
            cliente_id: (int) $validated['cliente_id'],
            empresa_id: $empresaId,
            sucursal_id: (int) $validated['sucursal_id'],
            usuario_id: $actorUserId,
            fecha_venta: (string) ($validated['fecha_venta'] ?? now()->format('Y-m-d')),
            tipo_comprobante: (string) ($validated['tipo_comprobante'] ?? 'factura'),
            almacen_id: isset($validated['almacen_id']) && is_numeric($validated['almacen_id']) ? (int) $validated['almacen_id'] : null,
            forma_pago_id: isset($validated['forma_pago_id']) && is_numeric($validated['forma_pago_id']) ? (int) $validated['forma_pago_id'] : null,
            tipo_pago: isset($validated['tipo_pago']) && is_string($validated['tipo_pago']) ? $validated['tipo_pago'] : null,
            estado: isset($validated['estado']) && is_string($validated['estado']) ? $validated['estado'] : 'Completada',
            observaciones: isset($validated['observaciones']) && is_string($validated['observaciones']) ? trim($validated['observaciones']) : null,
            detalles: $detalles,
            plazo_credito_dias: isset($validated['plazo_credito_dias']) && is_numeric($validated['plazo_credito_dias']) ? (int) $validated['plazo_credito_dias'] : null,
            moneda: isset($validated['moneda']) && is_string($validated['moneda']) ? $validated['moneda'] : 'CRC',
            tipo_cambio: isset($validated['tipo_cambio']) ? (string) $validated['tipo_cambio'] : '1.00000',
        );

        $venta = $this->ventaService->crear($dto);
        $venta->load('facturaElectronica');

        return $venta;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return LengthAwarePaginator<int, ComprobanteElectronicoFe>
     */
    public function listarComprobantes(int $empresaId, array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->comprobanteService->listarConFiltros($empresaId, $filtros, max(1, min(100, $perPage)));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function crearComprobante(ApiKey $apiKey, array $validated): ComprobanteElectronicoFe
    {
        $empresa = $apiKey->empresa;
        if (! $empresa instanceof Empresa) {
            throw new BusinessException('Empresa no encontrada para la llave de API autenticada.');
        }

        return $this->comprobanteService->almacenar(
            $validated,
            $empresa,
            (int) $apiKey->empresa_id,
            (int) ($validated['certificado_id'] ?? 0)
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obtenerEstadoComprobante(int $empresaId, int $comprobanteId): ?array
    {
        $comprobante = ComprobanteElectronicoFe::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->find($comprobanteId);

        if (! $comprobante instanceof ComprobanteElectronicoFe) {
            return null;
        }

        return [
            'id' => $comprobante->id,
            'clave' => $comprobante->clave,
            'consecutivo' => $comprobante->consecutivo,
            'tipo_documento' => $comprobante->tipo_documento,
            'estado' => $comprobante->estado,
            'fecha_emision' => $comprobante->fecha_emision->toIso8601String(),
            'total_comprobante' => (string) $comprobante->total_comprobante,
            'mensaje_hacienda' => $comprobante->mensaje_hacienda,
            'ultimo_error' => $comprobante->ultimo_error,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function crearPago(int $empresaId, array $validated): Pago
    {
        if (! empty($validated['cliente_id'])) {
            $existsCliente = Cliente::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('id', (int) $validated['cliente_id'])
                ->exists();
            if (! $existsCliente) {
                throw new BusinessException('El cliente especificado no pertenece a la empresa autenticada.');
            }
        }

        if (! empty($validated['proveedor_id'])) {
            $existsProveedor = Proveedor::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('id', (int) $validated['proveedor_id'])
                ->exists();
            if (! $existsProveedor) {
                throw new BusinessException('El proveedor especificado no pertenece a la empresa autenticada.');
            }
        }

        $validated['empresa_id'] = $empresaId;

        /** @var Pago $pago */
        $pago = $this->pagoService->crear($validated);

        return $pago;
    }

    private function resolveActorUsuarioId(ApiKey $apiKey): int
    {
        if ($apiKey->created_by_usuario_id !== null && (int) $apiKey->created_by_usuario_id > 0) {
            $exists = Usuario::withoutGlobalScopes()
                ->where('empresa_id', $apiKey->empresa_id)
                ->where('id', (int) $apiKey->created_by_usuario_id)
                ->exists();
            if ($exists) {
                return (int) $apiKey->created_by_usuario_id;
            }
        }

        /** @var Usuario|null $fallback */
        $fallback = Usuario::withoutGlobalScopes()
            ->where('empresa_id', $apiKey->empresa_id)
            ->where('activo', true)
            ->orderBy('id')
            ->first(['id']);

        if (! $fallback instanceof Usuario) {
            throw new BusinessException('La empresa no cuenta con un usuario activo para auditar operaciones B2B.');
        }

        return (int) $fallback->id;
    }
}
