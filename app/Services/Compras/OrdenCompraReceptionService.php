<?php

declare(strict_types=1);

namespace App\Services\Compras;

use App\Events\OrdenCompraRecibidaEvent;
use App\Exceptions\CompraException;
use App\Exceptions\ContabilidadException;
use App\Models\Almacen;
use App\Models\AsientoContable;
use App\Models\CuentaContable;
use App\Models\CuentaPorPagar;
use App\Models\DetalleEntradaInventario;
use App\Models\DetalleOrdenCompra;
use App\Models\EntradaInventario;
use App\Models\InventarioProducto;
use App\Models\OrdenCompra;
use App\Models\OutboxEvent;
use App\Models\Producto;
use App\Services\AsientoContableService;
use App\Services\Outbox\OutboxService;
use App\Support\Money\BcMath;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Servicio atómico de recepción física de Órdenes de Compra B2B (FASE 61.2).
 *
 * Bloquea OrdenCompra e InventarioProducto en orden determinístico ascendente,
 * recalcula costo promedio ponderado en bcmath, genera CuentaPorPagar y mayoriza el asiento.
 */
class OrdenCompraReceptionService
{
    public function __construct(
        private readonly AsientoContableService $asientoContableService = new AsientoContableService(),
    ) {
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
        $almacenId = (int) $payload['almacen_id'];

        return DB::transaction(function () use ($orden, $payload, $almacenId): array {
            /** @var OrdenCompra $lockedOrden */
            $lockedOrden = OrdenCompra::withoutGlobalScopes()
                ->whereKey($orden->getKey())
                ->where('eliminado', false)
                ->lockForUpdate()
                ->firstOrFail();

            $estadoActual = strtolower((string) $lockedOrden->estado);
            if (! in_array($estadoActual, ['confirmada', 'aprobada', 'enviada', 'recibida_parcial', 'pendiente'], true)) {
                throw CompraException::estadoInvalidoParaRecibir((int) $lockedOrden->id, (string) $lockedOrden->estado);
            }

            $empresaId = (int) $lockedOrden->empresa_id;

            $almacen = Almacen::withoutGlobalScopes()
                ->where('id', $almacenId)
                ->where('empresa_id', $empresaId)
                ->where('eliminado', false)
                ->first();

            if (! $almacen) {
                throw CompraException::almacenNoPerteneceAEmpresa($almacenId);
            }

            $lockedOrden->load(['detalles.producto', 'proveedor']);
            if ($lockedOrden->detalles->isEmpty()) {
                throw CompraException::sinItemsParaRecibir((int) $lockedOrden->id);
            }

            $fechaRecepcion = isset($payload['fecha_recepcion']) && is_string($payload['fecha_recepcion'])
                ? Carbon::parse($payload['fecha_recepcion'])
                : now();
            $documentoRef = isset($payload['documento_referencia']) && is_string($payload['documento_referencia']) && trim($payload['documento_referencia']) !== ''
                ? trim($payload['documento_referencia'])
                : (string) $lockedOrden->numero_orden;
            $diasCredito = (int) ($payload['dias_credito'] ?? 30);
            $generarCxp = (bool) ($payload['generar_cuenta_por_pagar'] ?? true);
            $generarAsiento = (bool) ($payload['generar_asiento_contable'] ?? true);

            $yaRecibidoPorProducto = $this->obtenerCantidadesRecibidasPorProducto((int) $lockedOrden->id);

            /** @var array<int, DetalleOrdenCompra> $detallesPorProducto */
            $detallesPorProducto = [];
            /** @var array<int, numeric-string> $ordenadoPorProducto */
            $ordenadoPorProducto = [];
            foreach ($lockedOrden->detalles as $det) {
                $pid = (int) $det->producto_id;
                $detallesPorProducto[$pid] = $det;
                $ordenadoPorProducto[$pid] = bcadd(
                    $ordenadoPorProducto[$pid] ?? '0.0000',
                    BcMath::decimal($det->cantidad, 4),
                    4
                );
            }

            $lineasARecibir = $this->resolverLineasARecibir(
                $lockedOrden,
                $detallesPorProducto,
                $ordenadoPorProducto,
                $yaRecibidoPorProducto,
                isset($payload['items']) && is_array($payload['items']) ? $payload['items'] : null
            );

            if ($lineasARecibir === []) {
                throw CompraException::sinItemsParaRecibir((int) $lockedOrden->id);
            }

            usort($lineasARecibir, static fn (array $a, array $b): int => $a['producto_id'] <=> $b['producto_id']);

            $entrada = EntradaInventario::withoutGlobalScopes()->forceCreate([
                'empresa_id' => $empresaId,
                'almacen_id' => $almacenId,
                'fecha_entrada' => $fechaRecepcion,
                'tipo_entrada' => 'Compra',
                'orden_compra_id' => $lockedOrden->id,
                'proveedor_id' => $lockedOrden->proveedor_id,
                'documento_referencia' => $documentoRef,
                'estado' => 'Procesada',
                'monto_total' => '0.00',
                'observaciones' => $payload['observaciones'] ?? ("Recepción física de Orden de Compra {$lockedOrden->numero_orden}"),
                'descripcion' => "Ingreso por Compra B2B {$lockedOrden->numero_orden}",
                'activo' => true,
                'eliminado' => false,
            ]);

            $subtotalRecepcion = '0.00';
            $impuestoRecepcion = '0.00';
            $totalRecepcion = '0.00';
            $kardexUpdates = [];
            $numeroLinea = 1;

            foreach ($lineasARecibir as $linea) {
                $productoId = $linea['producto_id'];
                $cantidadStr = $linea['cantidad_recibida'];
                $costoUnitarioStr = $linea['costo_unitario'];
                $pctImpuestoStr = $linea['porcentaje_impuesto'];

                $subtotalLineaStr = BcMath::round(bcmul($cantidadStr, $costoUnitarioStr, 6), 2);
                $impuestoLineaStr = BcMath::round(bcdiv(bcmul($subtotalLineaStr, $pctImpuestoStr, 6), '100', 6), 2);
                $totalLineaStr = bcadd($subtotalLineaStr, $impuestoLineaStr, 2);

                $subtotalRecepcion = bcadd($subtotalRecepcion, $subtotalLineaStr, 2);
                $impuestoRecepcion = bcadd($impuestoRecepcion, $impuestoLineaStr, 2);
                $totalRecepcion = bcadd($totalRecepcion, $totalLineaStr, 2);

                DetalleEntradaInventario::create([
                    'entrada_inventario_id' => $entrada->id,
                    'producto_id' => $productoId,
                    'numero_linea' => $numeroLinea++,
                    'cantidad' => BcMath::round($cantidadStr, 2),
                    'costo_unitario' => BcMath::round($costoUnitarioStr, 2),
                    'subtotal' => $subtotalLineaStr,
                    'porcentaje_impuesto' => BcMath::round($pctImpuestoStr, 2),
                    'monto_impuesto' => $impuestoLineaStr,
                    'total_linea' => $totalLineaStr,
                    'lote' => $linea['lote'],
                    'fecha_vencimiento' => $linea['fecha_vencimiento'],
                    'observaciones' => "OC {$lockedOrden->numero_orden}",
                    'activo' => true,
                    'eliminado' => false,
                ]);

                $kardexUpdates[] = $this->actualizarKardexYCostoPromedio(
                    $empresaId,
                    $almacenId,
                    $productoId,
                    $cantidadStr,
                    $costoUnitarioStr
                );

                $yaRecibidoPorProducto[$productoId] = bcadd($yaRecibidoPorProducto[$productoId] ?? '0.0000', $cantidadStr, 4);
            }

            $entrada->update(['monto_total' => $totalRecepcion]);

            $completa = true;
            foreach ($ordenadoPorProducto as $pid => $ordenadoStr) {
                $acumuladoStr = $yaRecibidoPorProducto[$pid] ?? '0.0000';
                if (bccomp($acumuladoStr, $ordenadoStr, 4) < 0) {
                    $completa = false;
                    break;
                }
            }

            $lockedOrden->update([
                'estado' => $completa ? 'recibida_completa' : 'recibida_parcial',
            ]);

            $cuentaPorPagar = null;
            if ($generarCxp && bccomp($totalRecepcion, '0.00', 2) > 0) {
                $cuentaPorPagar = CuentaPorPagar::createForTenant($empresaId, [
                    'proveedor_id' => $lockedOrden->proveedor_id,
                    'orden_compra_id' => $lockedOrden->id,
                    'numero_documento' => $documentoRef . '-E' . $entrada->id,
                    'fecha_emision' => $fechaRecepcion->toDateString(),
                    'fecha_vencimiento' => $fechaRecepcion->copy()->addDays($diasCredito)->toDateString(),
                    'moneda' => $lockedOrden->moneda ?? 'CRC',
                    'monto_original' => $totalRecepcion,
                    'monto_pagado' => '0.00',
                    'monto_pendiente' => $totalRecepcion,
                    'estado' => 'Pendiente',
                    'observaciones' => "Pasivo generado automáticamente por recepción de OC {$lockedOrden->numero_orden} (Entrada #{$entrada->id})",
                    'activo' => true,
                ]);
            }

            $asientoContable = null;
            if ($generarAsiento && bccomp($totalRecepcion, '0.00', 2) > 0) {
                $asientoContable = $this->generarAsientoRecepcionCompra(
                    $lockedOrden,
                    $entrada,
                    $subtotalRecepcion,
                    $impuestoRecepcion,
                    $totalRecepcion,
                    $fechaRecepcion
                );
            }

            $eventPayload = [
                'orden_compra_id' => $lockedOrden->id,
                'numero_orden' => $lockedOrden->numero_orden,
                'entrada_inventario_id' => $entrada->id,
                'estado' => $lockedOrden->estado,
                'total_recepcion' => $totalRecepcion,
            ];
            app(OutboxService::class)->record(
                $empresaId,
                'orden_compra.recibida',
                $eventPayload,
                'orden_compra',
                $lockedOrden->id,
                OutboxEvent::CHANNEL_WEBHOOK
            );
            DB::afterCommit(static function () use ($empresaId, $eventPayload): void {
                OrdenCompraRecibidaEvent::dispatch($empresaId, $eventPayload, true);
            });

            return [
                'orden' => $lockedOrden->fresh(['proveedor', 'detalles.producto', 'entradasInventario', 'cuentasPorPagar']) ?? $lockedOrden,
                'entrada_inventario' => $entrada->fresh(['almacen', 'proveedor', 'detalles.producto']) ?? $entrada,
                'cuenta_por_pagar' => $cuentaPorPagar,
                'asiento_contable' => $asientoContable,
                'kardex_updates' => $kardexUpdates,
            ];
        });
    }

    /**
     * @return array<int, numeric-string>
     */
    private function obtenerCantidadesRecibidasPorProducto(int $ordenCompraId): array
    {
        $rows = DetalleEntradaInventario::query()
            ->selectRaw('producto_id, SUM(cantidad) as total_recibido')
            ->where('eliminado', false)
            ->whereHas('entradaInventario', static function ($q) use ($ordenCompraId): void {
                $q->withoutGlobalScopes()
                    ->where('orden_compra_id', $ordenCompraId)
                    ->where('eliminado', false)
                    ->whereIn('estado', ['Procesada', 'procesada', 'Completada']);
            })
            ->groupBy('producto_id')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->getAttribute('producto_id')] = BcMath::decimal($row->getAttribute('total_recibido') ?? 0, 4);
        }

        return $result;
    }

    /**
     * @param array<int, DetalleOrdenCompra> $detallesPorProducto
     * @param array<int, numeric-string> $ordenadoPorProducto
     * @param array<int, numeric-string> $yaRecibidoPorProducto
     * @param array<int, array<string, mixed>>|null $itemsSolicitados
     * @return list<array{producto_id: int, cantidad_recibida: numeric-string, costo_unitario: numeric-string, porcentaje_impuesto: numeric-string, lote: string|null, fecha_vencimiento: string|null}>
     */
    private function resolverLineasARecibir(
        OrdenCompra $orden,
        array $detallesPorProducto,
        array $ordenadoPorProducto,
        array $yaRecibidoPorProducto,
        ?array $itemsSolicitados,
    ): array {
        $lineas = [];

        if ($itemsSolicitados === null) {
            foreach ($ordenadoPorProducto as $productoId => $ordenadoStr) {
                $det = $detallesPorProducto[$productoId];
                $pendiente = bcsub($ordenadoStr, $yaRecibidoPorProducto[$productoId] ?? '0.0000', 4);
                if (bccomp($pendiente, '0.0000', 4) > 0) {
                    $lineas[] = [
                        'producto_id' => $productoId,
                        'cantidad_recibida' => $pendiente,
                        'costo_unitario' => BcMath::decimal($det->precio_unitario, 4),
                        'porcentaje_impuesto' => BcMath::decimal($det->porcentaje_impuesto ?? 0, 4),
                        'lote' => null,
                        'fecha_vencimiento' => null,
                    ];
                }
            }

            return $lineas;
        }

        /** @var array<int, numeric-string> $acumuladoSolicitado */
        $acumuladoSolicitado = [];

        foreach ($itemsSolicitados as $item) {
            $productoId = (int) ($item['producto_id'] ?? 0);
            if (! isset($detallesPorProducto[$productoId])) {
                throw ValidationException::withMessages([
                    'items' => "El producto #{$productoId} no pertenece a la orden de compra #{$orden->id}.",
                ]);
            }

            $cantidadRecibida = BcMath::decimal($item['cantidad_recibida'] ?? 0, 4);
            if (bccomp($cantidadRecibida, '0.0000', 4) <= 0) {
                throw ValidationException::withMessages([
                    'items' => "La cantidad recibida para el producto #{$productoId} debe ser mayor a cero.",
                ]);
            }

            $det = $detallesPorProducto[$productoId];
            $costoUnitario = isset($item['costo_unitario'])
                ? BcMath::decimal($item['costo_unitario'], 4)
                : BcMath::decimal($det->precio_unitario, 4);

            if (bccomp($costoUnitario, '0.0000', 4) < 0) {
                throw ValidationException::withMessages([
                    'items' => "El costo unitario para el producto #{$productoId} no puede ser negativo.",
                ]);
            }

            $acumuladoSolicitado[$productoId] = bcadd(
                $acumuladoSolicitado[$productoId] ?? '0.0000',
                $cantidadRecibida,
                4
            );

            $pendiente = bcsub(
                $ordenadoPorProducto[$productoId],
                $yaRecibidoPorProducto[$productoId] ?? '0.0000',
                4
            );
            if (bccomp($pendiente, '0.0000', 4) < 0) {
                $pendiente = '0.0000';
            }

            if (bccomp($acumuladoSolicitado[$productoId], $pendiente, 4) > 0) {
                throw CompraException::cantidadRecibidaExcedeOrdenada(
                    $productoId,
                    (float) $acumuladoSolicitado[$productoId],
                    (float) $pendiente
                );
            }

            $lineas[] = [
                'producto_id' => $productoId,
                'cantidad_recibida' => $cantidadRecibida,
                'costo_unitario' => $costoUnitario,
                'porcentaje_impuesto' => BcMath::decimal($det->porcentaje_impuesto ?? 0, 4),
                'lote' => isset($item['lote']) ? (string) $item['lote'] : null,
                'fecha_vencimiento' => isset($item['fecha_vencimiento']) ? (string) $item['fecha_vencimiento'] : null,
            ];
        }

        return $lineas;
    }

    /**
     * @param numeric-string $cantidadEntrante
     * @param numeric-string $costoUnitarioEntrante
     * @return array<string, mixed>
     */
    private function actualizarKardexYCostoPromedio(
        int $empresaId,
        int $almacenId,
        int $productoId,
        string $cantidadEntrante,
        string $costoUnitarioEntrante,
    ): array {
        $inventario = InventarioProducto::query()
            ->where('almacen_id', $almacenId)
            ->where('producto_id', $productoId)
            ->lockForUpdate()
            ->first();

        $stockAnterior = $inventario !== null ? BcMath::decimal($inventario->stock_actual, 4) : '0.0000';
        $costoAnterior = $inventario !== null ? BcMath::decimal($inventario->costo_promedio, 4) : '0.0000';

        $nuevoStock = bcadd($stockAnterior, $cantidadEntrante, 4);

        if (bccomp($nuevoStock, '0.0000', 4) > 0) {
            $valorAnterior = bcmul($stockAnterior, $costoAnterior, 8);
            $valorEntrante = bcmul($cantidadEntrante, $costoUnitarioEntrante, 8);
            $nuevoCostoPromedio = bcdiv(bcadd($valorAnterior, $valorEntrante, 8), $nuevoStock, 4);
        } else {
            $nuevoCostoPromedio = $costoUnitarioEntrante;
        }

        $stockFinalStr = BcMath::round($nuevoStock, 2);

        if ($inventario !== null) {
            $inventario->update([
                'stock_actual' => $stockFinalStr,
                'costo_promedio' => $nuevoCostoPromedio,
                'activo' => true,
                'eliminado' => false,
            ]);
        } else {
            InventarioProducto::create([
                'almacen_id' => $almacenId,
                'producto_id' => $productoId,
                'stock_actual' => $stockFinalStr,
                'costo_promedio' => $nuevoCostoPromedio,
                'stock_minimo' => '0.00',
                'stock_maximo' => '0.00',
                'activo' => true,
                'eliminado' => false,
            ]);
        }

        Producto::withoutGlobalScopes()
            ->where('id', $productoId)
            ->where('empresa_id', $empresaId)
            ->update(['precio_compra' => $nuevoCostoPromedio]);

        return [
            'producto_id' => $productoId,
            'almacen_id' => $almacenId,
            'stock_anterior' => (float) BcMath::round($stockAnterior, 2),
            'cantidad_recibida' => (float) BcMath::round($cantidadEntrante, 2),
            'stock_actual' => (float) $stockFinalStr,
            'costo_promedio_anterior' => (float) BcMath::round($costoAnterior, 4),
            'costo_unitario_recepcion' => (float) BcMath::round($costoUnitarioEntrante, 4),
            'costo_promedio_actual' => (float) BcMath::round($nuevoCostoPromedio, 4),
        ];
    }

    /**
     * @param numeric-string $subtotal
     * @param numeric-string $impuesto
     * @param numeric-string $total
     */
    private function generarAsientoRecepcionCompra(
        OrdenCompra $orden,
        EntradaInventario $entrada,
        string $subtotal,
        string $impuesto,
        string $total,
        Carbon $fecha,
    ): ?AsientoContable {
        $empresaId = (int) $orden->empresa_id;

        $cuentaInventario = CuentaContable::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->where('activo', true)
            ->where('permite_movimientos', true)
            ->where(static function ($q): void {
                $q->where('codigo', 'like', '1.1.04%')
                    ->orWhere('codigo', 'like', '1104%')
                    ->orWhereRaw('LOWER(nombre) LIKE ?', ['%inventario%']);
            })
            ->first();

        $cuentaCxp = CuentaContable::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->where('activo', true)
            ->where('permite_movimientos', true)
            ->where(static function ($q): void {
                $q->where('codigo', 'like', '2.1.01%')
                    ->orWhere('codigo', 'like', '2101%')
                    ->orWhereRaw('LOWER(nombre) LIKE ?', ['%por pagar%'])
                    ->orWhereRaw('LOWER(nombre) LIKE ?', ['%proveedor%']);
            })
            ->first();

        if (! $cuentaInventario || ! $cuentaCxp) {
            return null;
        }

        $tieneImpuesto = bccomp($impuesto, '0.00', 2) > 0;
        $detallesAsiento = [];

        if ($tieneImpuesto) {
            $cuentaIva = CuentaContable::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('eliminado', false)
                ->where('activo', true)
                ->where('permite_movimientos', true)
                ->where(static function ($q): void {
                    $q->where('codigo', 'like', '1.1.05%')
                        ->orWhere('codigo', 'like', '1105%')
                        ->orWhereRaw('LOWER(nombre) LIKE ?', ['%iva%'])
                        ->orWhereRaw('LOWER(nombre) LIKE ?', ['%impuesto%']);
                })
                ->first();

            if (! $cuentaIva) {
                throw new ContabilidadException(
                    "No existe una cuenta contable de IVA Crédito Fiscal activa para registrar la recepción con impuestos de la OC {$orden->numero_orden}. No se permite capitalizar el IVA al inventario.",
                    422
                );
            }

            $detallesAsiento[] = [
                'cuenta_contable_id' => $cuentaInventario->id,
                'debe' => $subtotal,
                'haber' => '0.00',
                'descripcion' => "Ingreso a inventario por OC {$orden->numero_orden}",
            ];
            $detallesAsiento[] = [
                'cuenta_contable_id' => $cuentaIva->id,
                'debe' => $impuesto,
                'haber' => '0.00',
                'descripcion' => "IVA crédito fiscal OC {$orden->numero_orden}",
            ];
        } else {
            $detallesAsiento[] = [
                'cuenta_contable_id' => $cuentaInventario->id,
                'debe' => $total,
                'haber' => '0.00',
                'descripcion' => "Ingreso a inventario por OC {$orden->numero_orden}",
            ];
        }

        $detallesAsiento[] = [
            'cuenta_contable_id' => $cuentaCxp->id,
            'debe' => '0.00',
            'haber' => $total,
            'descripcion' => "Cuenta por pagar proveedor OC {$orden->numero_orden}",
        ];

        $asiento = $this->asientoContableService->crear([
            'empresa_id' => $empresaId,
            'fecha_asiento' => $fecha->toDateString(),
            'tipo_asiento' => 'Automático',
            'origen' => 'Compra',
            'documento_origen_id' => $entrada->id,
            'concepto' => "Recepción de compra B2B {$orden->numero_orden} (Entrada #{$entrada->id})",
            'usuario_id' => auth('sanctum')->id() ?? $orden->usuario_id,
            'activo' => true,
            'detalles' => $detallesAsiento,
        ]);

        return $this->asientoContableService->mayorizar($asiento);
    }
}
