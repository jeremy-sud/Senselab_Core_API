<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\OrdenCompraAprobadaEvent;
use App\Events\OrdenCompraCreadaEvent;
use App\Exceptions\CompraException;
use App\Models\AsientoContable;
use App\Models\CuentaPorPagar;
use App\Models\DetalleOrdenCompra;
use App\Models\EntradaInventario;
use App\Models\OrdenCompra;
use App\Models\OutboxEvent;
use App\Services\Compras\KardexReplayService;
use App\Services\Compras\OrdenCompraReceptionService;
use App\Services\Outbox\OutboxService;
use App\Support\Money\BcMath;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * OrdenCompraService - Fachada de Gestión de Órdenes de Compra B2B & Kardex (FASE 50 / FASE 61.2).
 *
 * Delega recepción física atómica (`OrdenCompraReceptionService`) y reconstrucción de Kardex
 * (`KardexReplayService`) manteniendo compatibilidad total con la firma pública existente.
 */
class OrdenCompraService
{
    private readonly OrdenCompraReceptionService $receptionService;

    private readonly KardexReplayService $kardexReplayService;

    public function __construct(
        ?AsientoContableService $asientoContableService = null,
        ?OrdenCompraReceptionService $receptionService = null,
        ?KardexReplayService $kardexReplayService = null,
    ) {
        $asientoService = $asientoContableService ?? new AsientoContableService();
        $this->receptionService = $receptionService ?? new OrdenCompraReceptionService($asientoService);
        $this->kardexReplayService = $kardexReplayService ?? new KardexReplayService();
    }

    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, OrdenCompra>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = OrdenCompra::with(['empresa', 'proveedor', 'usuario']);

        if (!empty($filtros['empresa_id'])) {
            $query->porEmpresa($filtros['empresa_id']);
        }

        if (!empty($filtros['proveedor_id'])) {
            $query->porProveedor($filtros['proveedor_id']);
        }

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        if (!empty($filtros['pendientes'])) {
            $query->pendientes();
        }

        if (!empty($filtros['activas'])) {
            $query->activas();
        }

        return $query->orderBy('id', 'desc')->paginate($perPage);
    }

    /**
     * Crear una nueva orden de compra con detalles calculados en bcmath.
     *
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>> $detalles
     */
    public function crear(array $data, array $detalles): OrdenCompra
    {
        return DB::transaction(function () use ($data, $detalles): OrdenCompra {
            $empresaId = (int) $data['empresa_id'];
            $data['numero_orden'] = $this->generarNumeroOrden($empresaId);
            $data['subtotal'] = '0.00';
            $data['impuesto_total'] = '0.00';
            $data['total_orden'] = '0.00';

            $orden = OrdenCompra::createWithTenant($data);

            $montoSubtotal = '0.00';
            $montoImpuestos = '0.00';
            $linea = 1;

            foreach ($detalles as $detalle) {
                $cantidadStr = BcMath::decimal($detalle['cantidad'] ?? 0, 4);
                $precioStr = BcMath::decimal($detalle['precio_unitario'] ?? 0, 4);
                $pctImpuestoStr = BcMath::decimal($detalle['porcentaje_impuesto'] ?? 0, 4);

                if (bccomp($cantidadStr, '0.0000', 4) <= 0) {
                    throw ValidationException::withMessages([
                        'detalles' => ['La cantidad ordenada debe ser mayor a cero.'],
                    ]);
                }
                if (bccomp($precioStr, '0.0000', 4) < 0) {
                    throw ValidationException::withMessages([
                        'detalles' => ['El precio unitario no puede ser negativo.'],
                    ]);
                }

                $subtotalLinea = BcMath::round(bcmul($cantidadStr, $precioStr, 6), 2);
                $montoImpuesto = BcMath::round(bcdiv(bcmul($subtotalLinea, $pctImpuestoStr, 6), '100', 6), 2);
                $totalLinea = bcadd($subtotalLinea, $montoImpuesto, 2);

                $montoSubtotal = bcadd($montoSubtotal, $subtotalLinea, 2);
                $montoImpuestos = bcadd($montoImpuestos, $montoImpuesto, 2);

                DetalleOrdenCompra::create([
                    'orden_compra_id' => $orden->id,
                    'producto_id' => $detalle['producto_id'],
                    'numero_linea' => $detalle['numero_linea'] ?? $linea,
                    'cantidad' => BcMath::round($cantidadStr, 2),
                    'precio_unitario' => BcMath::round($precioStr, 2),
                    'porcentaje_impuesto' => BcMath::round($pctImpuestoStr, 2),
                    'monto_impuesto' => $montoImpuesto,
                    'subtotal_linea' => $subtotalLinea,
                    'total_linea' => $totalLinea,
                    'detalle_adicional' => $detalle['detalle_adicional'] ?? null,
                ]);
                $linea++;
            }

            $totalOrden = bcadd($montoSubtotal, $montoImpuestos, 2);

            $orden->update([
                'subtotal' => $montoSubtotal,
                'impuesto_total' => $montoImpuestos,
                'total_orden' => $totalOrden,
            ]);

            $payload = [
                'orden_compra_id' => $orden->id,
                'numero_orden' => $orden->numero_orden,
                'proveedor_id' => $orden->proveedor_id,
                'total_orden' => $totalOrden,
                'estado' => $orden->estado,
            ];
            $empresaIdOc = (int) $orden->empresa_id;
            app(OutboxService::class)->record(
                $empresaIdOc,
                'orden_compra.creada',
                $payload,
                'orden_compra',
                $orden->id,
                OutboxEvent::CHANNEL_WEBHOOK
            );
            DB::afterCommit(static function () use ($empresaIdOc, $payload): void {
                OrdenCompraCreadaEvent::dispatch($empresaIdOc, $payload, true);
            });

            return $orden->load(['proveedor', 'detalles.producto']);
        });
    }

    public function obtener(int $id): OrdenCompra
    {
        $orden = OrdenCompra::with([
            'empresa',
            'proveedor',
            'usuario',
            'detalles.producto',
            'pagos',
            'entradasInventario.detalles',
            'cuentasPorPagar',
        ])->findOrFail($id);

        $orden->setAttribute('saldo_pendiente', $orden->calcularSaldoPendiente());

        return $orden;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(OrdenCompra $orden, array $data): OrdenCompra
    {
        $orden->update($data);

        return $orden->load(['proveedor', 'detalles.producto', 'empresa']);
    }

    /**
     * @throws ValidationException
     */
    public function eliminar(OrdenCompra $orden): bool
    {
        if ($orden->estado !== 'borrador') {
            throw ValidationException::withMessages([
                'orden' => 'Solo se pueden eliminar órdenes en estado borrador',
            ]);
        }

        return DB::transaction(function () use ($orden): bool {
            $orden->detalles()->delete();

            $orden->update([
                'activo' => false,
                'eliminado' => true,
            ]);

            return true;
        });
    }

    public function aprobar(OrdenCompra $orden): OrdenCompra
    {
        return DB::transaction(static function () use ($orden): OrdenCompra {
            /** @var OrdenCompra $locked */
            $locked = OrdenCompra::withoutGlobalScopes()
                ->whereKey($orden->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $estadoActual = strtolower((string) $locked->estado);

            if (in_array($estadoActual, ['confirmada', 'aprobada'], true)) {
                throw CompraException::ordenYaAprobada((int) $locked->id);
            }

            if (! in_array($estadoActual, ['borrador', 'enviada', 'pendiente'], true)) {
                throw CompraException::estadoInvalidoParaAprobar((int) $locked->id, (string) $locked->estado);
            }

            $locked->update(['estado' => 'confirmada']);

            $empresaIdOc = (int) $locked->empresa_id;
            $payload = [
                'orden_compra_id' => $locked->id,
                'numero_orden' => $locked->numero_orden,
                'proveedor_id' => $locked->proveedor_id,
                'estado' => 'confirmada',
            ];
            app(OutboxService::class)->record(
                $empresaIdOc,
                'orden_compra.aprobada',
                $payload,
                'orden_compra',
                $locked->id,
                OutboxEvent::CHANNEL_WEBHOOK
            );
            DB::afterCommit(static function () use ($empresaIdOc, $payload): void {
                OrdenCompraAprobadaEvent::dispatch($empresaIdOc, $payload, true);
            });

            return $locked->fresh(['proveedor', 'detalles.producto', 'empresa']) ?? $locked;
        });
    }

    public function cancelar(OrdenCompra $orden, ?string $motivo = null): OrdenCompra
    {
        return DB::transaction(static function () use ($orden, $motivo): OrdenCompra {
            /** @var OrdenCompra $locked */
            $locked = OrdenCompra::withoutGlobalScopes()
                ->whereKey($orden->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $estadoActual = strtolower((string) $locked->estado);

            if ($estadoActual === 'cancelada') {
                throw CompraException::ordenYaAnulada((int) $locked->id);
            }

            if (in_array($estadoActual, ['recibida_parcial', 'recibida_completa'], true)) {
                throw CompraException::estadoInvalidoParaCancelar((int) $locked->id, (string) $locked->estado);
            }

            $observaciones = trim((string) ($locked->observaciones ?? ''));
            if ($motivo !== null && trim($motivo) !== '') {
                $nota = '[Cancelada]: ' . trim($motivo);
                $observaciones = $observaciones !== '' ? ($observaciones . "\n" . $nota) : $nota;
            }

            $locked->update([
                'estado' => 'cancelada',
                'observaciones' => $observaciones !== '' ? $observaciones : null,
            ]);

            return $locked->fresh(['proveedor', 'detalles.producto']) ?? $locked;
        });
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{
     *     orden: OrdenCompra,
     *     entrada_inventario: EntradaInventario,
     *     cuenta_por_pagar: CuentaPorPagar|null,
     *     asiento_contable: AsientoContable|null,
     *     kardex_updates: list<array<string, mixed>>
     * }
     */
    public function recibir(OrdenCompra $orden, array $payload): array
    {
        return $this->receptionService->recibir($orden, $payload);
    }

    /**
     * @return LengthAwarePaginator<int, OrdenCompra>
     */
    public function porProveedor(int $proveedorId, int $perPage = 15): LengthAwarePaginator
    {
        return OrdenCompra::with(['empresa', 'proveedor', 'usuario'])
            ->where('proveedor_id', $proveedorId)
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * @return LengthAwarePaginator<int, OrdenCompra>
     */
    public function pendientes(int $perPage = 15): LengthAwarePaginator
    {
        return OrdenCompra::with(['empresa', 'proveedor', 'usuario'])
            ->whereIn('estado', ['borrador', 'enviada', 'confirmada', 'aprobada', 'recibida_parcial', 'pendiente', 'Pendiente'])
            ->where('activo', true)
            ->where('eliminado', false)
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenerKardexProducto(int $empresaId, int $productoId, ?int $almacenId = null): array
    {
        return $this->kardexReplayService->obtenerKardexProducto($empresaId, $productoId, $almacenId);
    }

    private function generarNumeroOrden(int $empresaId): string
    {
        DB::table('empresas')->where('id', $empresaId)->lockForUpdate()->first();

        $ultimaOrden = OrdenCompra::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        $numero = $ultimaOrden !== null ? (int) substr((string) $ultimaOrden->numero_orden, -6) + 1 : 1;

        return 'OC-' . str_pad((string) $numero, 6, '0', STR_PAD_LEFT);
    }
}
