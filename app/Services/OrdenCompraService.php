<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\CompraException;
use App\Exceptions\ContabilidadException;
use App\Models\Almacen;
use App\Models\AsientoContable;
use App\Models\CuentaContable;
use App\Models\CuentaPorPagar;
use App\Models\DetalleEntradaInventario;
use App\Models\DetalleOrdenCompra;
use App\Models\DetalleSalidaInventario;
use App\Models\EntradaInventario;
use App\Models\InventarioProducto;
use App\Models\OrdenCompra;
use App\Models\Producto;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * OrdenCompraService - Servicio de Gestión de Órdenes de Compra B2B & Kardex
 *
 * Endurecido en FASE 50 (DOM-10):
 * - Bloquea secuencia de `numero_orden` por empresa bajo `lockForUpdate()`.
 * - Bloquea `OrdenCompra` e `InventarioProducto` ordenados por `producto_id ASC` en `recibir()`.
 * - Agrupa y suma ítems duplicados por `producto_id` validando `cantidad_recibida > 0` y `<= pendiente` (422).
 * - Restringe `Producto::withoutGlobalScopes()->update()` al mismo `empresa_id`.
 * - Aritmética 100% `bcmath` en `crear()`, `recibir()` y `obtenerKardexProducto()`.
 * - Exige cuenta contable explícita de IVA Crédito Fiscal (no capitaliza IVA en inventario) y mayoriza el asiento (`Mayorizado`).
 * - Inicializa replay de Kardex en `0.0000` y pondera costo promedio por stock entre almacenes.
 */
class OrdenCompraService
{
    private readonly AsientoContableService $asientoContableService;

    public function __construct(?AsientoContableService $asientoContableService = null)
    {
        $this->asientoContableService = $asientoContableService ?? new AsientoContableService();
    }

    /**
     * Listar órdenes de compra con filtros opcionales.
     *
     * @param array<string, mixed> $filtros
     * @param int $perPage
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
     * @return OrdenCompra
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
                $cantidadStr = $this->normalizarDecimal($detalle['cantidad'] ?? 0, 4);
                $precioStr = $this->normalizarDecimal($detalle['precio_unitario'] ?? 0, 4);
                $pctImpuestoStr = $this->normalizarDecimal($detalle['porcentaje_impuesto'] ?? 0, 4);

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

                $subtotalLinea = $this->bcRound(bcmul($cantidadStr, $precioStr, 6), 2);
                $montoImpuesto = $this->bcRound(bcdiv(bcmul($subtotalLinea, $pctImpuestoStr, 6), '100', 6), 2);
                $totalLinea = bcadd($subtotalLinea, $montoImpuesto, 2);

                $montoSubtotal = bcadd($montoSubtotal, $subtotalLinea, 2);
                $montoImpuestos = bcadd($montoImpuestos, $montoImpuesto, 2);

                DetalleOrdenCompra::create([
                    'orden_compra_id' => $orden->id,
                    'producto_id' => $detalle['producto_id'],
                    'numero_linea' => $detalle['numero_linea'] ?? $linea,
                    'cantidad' => $this->bcRound($cantidadStr, 2),
                    'precio_unitario' => $this->bcRound($precioStr, 2),
                    'porcentaje_impuesto' => $this->bcRound($pctImpuestoStr, 2),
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

            return $orden->load(['proveedor', 'detalles.producto']);
        });
    }

    /**
     * Obtener orden de compra por ID con relaciones completas.
     */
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
     * Actualizar una orden de compra existente.
     *
     * @param array<string, mixed> $data
     */
    public function actualizar(OrdenCompra $orden, array $data): OrdenCompra
    {
        $orden->update($data);

        return $orden->load(['proveedor', 'detalles.producto', 'empresa']);
    }

    /**
     * Eliminar una orden de compra (soft delete). Solo permite estado 'borrador'.
     *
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

    /**
     * Aprobar / confirmar una orden de compra para habilitar recepción física.
     */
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

            return $locked->fresh(['proveedor', 'detalles.producto', 'empresa']) ?? $locked;
        });
    }

    /**
     * Cancelar una orden de compra si no tiene recepciones procesadas.
     */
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
     * Recepción física (parcial o total) atómica de una Orden de Compra B2B.
     *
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

            // Cantidades ya recibidas previamente bajo el lock de la orden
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
                    $this->normalizarDecimal($det->cantidad, 4),
                    4
                );
            }

            // Resolver y validar líneas a recibir (agregando producto_id duplicados en items)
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

            // Ordenar por producto_id ASC antes de adquirir locks sobre InventarioProducto (anti-deadlock)
            usort($lineasARecibir, static fn (array $a, array $b): int => $a['producto_id'] <=> $b['producto_id']);

            // 1. Crear cabecera de EntradaInventario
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

            // 2. Registrar detalles, actualizar stock bajo lock y recalcular Costo Promedio Ponderado (4 dec)
            foreach ($lineasARecibir as $linea) {
                $productoId = $linea['producto_id'];
                $cantidadStr = $linea['cantidad_recibida'];
                $costoUnitarioStr = $linea['costo_unitario'];
                $pctImpuestoStr = $linea['porcentaje_impuesto'];

                $subtotalLineaStr = $this->bcRound(bcmul($cantidadStr, $costoUnitarioStr, 6), 2);
                $impuestoLineaStr = $this->bcRound(bcdiv(bcmul($subtotalLineaStr, $pctImpuestoStr, 6), '100', 6), 2);
                $totalLineaStr = bcadd($subtotalLineaStr, $impuestoLineaStr, 2);

                $subtotalRecepcion = bcadd($subtotalRecepcion, $subtotalLineaStr, 2);
                $impuestoRecepcion = bcadd($impuestoRecepcion, $impuestoLineaStr, 2);
                $totalRecepcion = bcadd($totalRecepcion, $totalLineaStr, 2);

                DetalleEntradaInventario::create([
                    'entrada_inventario_id' => $entrada->id,
                    'producto_id' => $productoId,
                    'numero_linea' => $numeroLinea++,
                    'cantidad' => $this->bcRound($cantidadStr, 2),
                    'costo_unitario' => $this->bcRound($costoUnitarioStr, 2),
                    'subtotal' => $subtotalLineaStr,
                    'porcentaje_impuesto' => $this->bcRound($pctImpuestoStr, 2),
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

            // 3. Determinar estado final (parcial o completa) en bcmath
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

            // 4. Generar Cuenta por Pagar (pasivo con proveedor)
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

            // 5. Generar y mayorizar Asiento Contable en partida doble (exige cuenta explícita de IVA)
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
     * Listar órdenes de compra por proveedor.
     *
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
     * Listar órdenes de compra pendientes de recepción.
     *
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
     * Construye el Kardex valorizado cronológico de un producto en bcmath puro
     * iniciando en 0.0000 y ponderando costo promedio por stock entre almacenes.
     *
     * @return array<string, mixed>
     */
    public function obtenerKardexProducto(int $empresaId, int $productoId, ?int $almacenId = null): array
    {
        $producto = Producto::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->findOrFail($productoId);

        $entradasQuery = DetalleEntradaInventario::query()
            ->with(['entradaInventario.almacen'])
            ->where('producto_id', $productoId)
            ->where('eliminado', false)
            ->whereHas('entradaInventario', static function ($q) use ($empresaId, $almacenId): void {
                $q->withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('eliminado', false)
                    ->whereIn('estado', ['Procesada', 'procesada', 'Completada']);
                if ($almacenId !== null) {
                    $q->where('almacen_id', $almacenId);
                }
            });

        $salidasQuery = DetalleSalidaInventario::query()
            ->with(['salidaInventario.almacen'])
            ->where('producto_id', $productoId)
            ->where('eliminado', false)
            ->whereHas('salidaInventario', static function ($q) use ($empresaId, $almacenId): void {
                $q->withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('eliminado', false)
                    ->whereIn('estado', ['Procesada', 'procesada', 'Completada']);
                if ($almacenId !== null) {
                    $q->where('almacen_id', $almacenId);
                }
            });

        $movimientos = [];

        foreach ($entradasQuery->get() as $det) {
            /** @var EntradaInventario|null $entrada */
            $entrada = $det->entradaInventario;
            $cantStr = $this->normalizarDecimal($det->cantidad, 4);
            $costoStr = $this->normalizarDecimal($det->costo_unitario ?? 0, 4);
            $totalStr = $this->normalizarDecimal($det->total_linea ?? bcmul($cantStr, $costoStr, 4), 2);
            $rawFechaEnt = $entrada?->getRawOriginal('fecha_entrada');

            $movimientos[] = [
                'fecha' => $rawFechaEnt !== null ? Carbon::parse((string) $rawFechaEnt)->toISOString() : now()->toISOString(),
                'tipo' => 'ENTRADA',
                'subtipo' => $entrada->tipo_entrada ?? 'Compra',
                'referencia' => $entrada->documento_referencia ?? ('ENT-' . ($entrada->id ?? '')),
                'almacen_id' => $entrada?->almacen_id,
                'cantidad_entrada' => $cantStr,
                'cantidad_salida' => '0.0000',
                'costo_unitario' => $costoStr,
                'total_linea' => $totalStr,
            ];
        }

        foreach ($salidasQuery->get() as $det) {
            $salida = $det->salidaInventario;
            $cantStr = $this->normalizarDecimal($det->cantidad ?? 0, 4);
            $precioStr = $this->normalizarDecimal($det->precio_unitario ?? $det->costo_unitario ?? 0, 4);
            $totalStr = $this->bcRound(bcmul($cantStr, $precioStr, 6), 2);
            $rawFechaSal = $salida?->getRawOriginal('fecha_salida');

            $movimientos[] = [
                'fecha' => $rawFechaSal !== null ? Carbon::parse((string) $rawFechaSal)->toISOString() : now()->toISOString(),
                'tipo' => 'SALIDA',
                'subtipo' => $salida->tipo_salida ?? 'Venta',
                'referencia' => $salida->documento_referencia ?? ('SAL-' . ($salida->id ?? '')),
                'almacen_id' => $salida->almacen_id ?? null,
                'cantidad_entrada' => '0.0000',
                'cantidad_salida' => $cantStr,
                'costo_unitario' => $precioStr,
                'total_linea' => $totalStr,
            ];
        }

        usort($movimientos, static fn (array $a, array $b): int => strcmp((string) $a['fecha'], (string) $b['fecha']));

        // Iniciar replay del Kardex estrictamente en 0.0000 (sin contaminar con precio_compra actual)
        $saldoCantidad = '0.0000';
        $costoPromedioActual = '0.0000';
        $movimientosFormateados = [];

        foreach ($movimientos as $mov) {
            if ($mov['tipo'] === 'ENTRADA') {
                $nuevoStock = bcadd($saldoCantidad, $mov['cantidad_entrada'], 4);
                if (bccomp($nuevoStock, '0.0000', 4) > 0) {
                    $valorPrevio = bcmul($saldoCantidad, $costoPromedioActual, 8);
                    $valorEntrante = bcmul($mov['cantidad_entrada'], $mov['costo_unitario'], 8);
                    $costoPromedioActual = bcdiv(bcadd($valorPrevio, $valorEntrante, 8), $nuevoStock, 4);
                }
                $saldoCantidad = $nuevoStock;
            } else {
                $saldoCantidad = bcsub($saldoCantidad, $mov['cantidad_salida'], 4);
            }

            $saldoValorizado = $this->bcRound(bcmul($saldoCantidad, $costoPromedioActual, 8), 2);

            $movimientosFormateados[] = [
                'fecha' => $mov['fecha'],
                'tipo' => $mov['tipo'],
                'subtipo' => $mov['subtipo'],
                'referencia' => $mov['referencia'],
                'almacen_id' => $mov['almacen_id'],
                'cantidad_entrada' => (float) $this->bcRound($mov['cantidad_entrada'], 2),
                'cantidad_salida' => (float) $this->bcRound($mov['cantidad_salida'], 2),
                'costo_unitario' => (float) $this->bcRound($mov['costo_unitario'], 4),
                'total_linea' => (float) $mov['total_linea'],
                'saldo_cantidad' => (float) $this->bcRound($saldoCantidad, 2),
                'costo_promedio_resultante' => (float) $this->bcRound($costoPromedioActual, 4),
                'saldo_valorizado' => (float) $saldoValorizado,
            ];
        }

        $stockActualDb = InventarioProducto::query()
            ->where('producto_id', $productoId)
            ->where('eliminado', false)
            ->when($almacenId !== null, static fn ($q) => $q->where('almacen_id', $almacenId))
            ->whereHas('almacen', static fn ($q) => $q->withoutGlobalScopes()->where('empresa_id', $empresaId))
            ->get();

        // Ponderar costo promedio por stock real entre almacenes (no promedio simple avg)
        $stockTotalDb = '0.0000';
        $valorTotalDb = '0.00000000';
        foreach ($stockActualDb as $invRow) {
            $s = $this->normalizarDecimal($invRow->stock_actual, 4);
            $c = $this->normalizarDecimal($invRow->costo_promedio, 4);
            $stockTotalDb = bcadd($stockTotalDb, $s, 4);
            $valorTotalDb = bcadd($valorTotalDb, bcmul($s, $c, 8), 8);
        }

        $costoPonderadoResumen = bccomp($stockTotalDb, '0.0000', 4) > 0
            ? bcdiv($valorTotalDb, $stockTotalDb, 4)
            : $costoPromedioActual;

        return [
            'producto' => [
                'id' => $producto->id,
                'codigo' => $producto->codigo,
                'nombre' => $producto->nombre,
                'precio_compra_promedio' => (float) $this->bcRound($this->normalizarDecimal($producto->precio_compra ?? 0, 4), 4),
            ],
            'resumen' => [
                'stock_actual' => (float) $this->bcRound($stockTotalDb, 2),
                'costo_promedio' => (float) $this->bcRound($costoPonderadoResumen, 4),
                'total_movimientos' => count($movimientosFormateados),
            ],
            'movimientos' => $movimientosFormateados,
        ];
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
            $result[(int) $row->getAttribute('producto_id')] = $this->normalizarDecimal($row->getAttribute('total_recibido') ?? 0, 4);
        }

        return $result;
    }

    /**
     * Resuelve y valida líneas a recibir, agregando `producto_id` duplicados para impedir
     * sobre-recepciones fragmentadas y validando cantidades > 0 en bcmath.
     *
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
        ?array $itemsSolicitados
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
                        'costo_unitario' => $this->normalizarDecimal($det->precio_unitario, 4),
                        'porcentaje_impuesto' => $this->normalizarDecimal($det->porcentaje_impuesto ?? 0, 4),
                        'lote' => null,
                        'fecha_vencimiento' => null,
                    ];
                }
            }

            return $lineas;
        }

        // Acumular cantidades solicitadas por producto_id para detectar sobre-recepción con ítems duplicados
        /** @var array<int, numeric-string> $acumuladoSolicitado */
        $acumuladoSolicitado = [];

        foreach ($itemsSolicitados as $item) {
            $productoId = (int) ($item['producto_id'] ?? 0);
            if (! isset($detallesPorProducto[$productoId])) {
                throw ValidationException::withMessages([
                    'items' => "El producto #{$productoId} no pertenece a la orden de compra #{$orden->id}.",
                ]);
            }

            $cantidadRecibida = $this->normalizarDecimal($item['cantidad_recibida'] ?? 0, 4);
            if (bccomp($cantidadRecibida, '0.0000', 4) <= 0) {
                throw ValidationException::withMessages([
                    'items' => "La cantidad recibida para el producto #{$productoId} debe ser mayor a cero.",
                ]);
            }

            $det = $detallesPorProducto[$productoId];
            $costoUnitario = isset($item['costo_unitario'])
                ? $this->normalizarDecimal($item['costo_unitario'], 4)
                : $this->normalizarDecimal($det->precio_unitario, 4);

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
                'porcentaje_impuesto' => $this->normalizarDecimal($det->porcentaje_impuesto ?? 0, 4),
                'lote' => isset($item['lote']) ? (string) $item['lote'] : null,
                'fecha_vencimiento' => isset($item['fecha_vencimiento']) ? (string) $item['fecha_vencimiento'] : null,
            ];
        }

        return $lineas;
    }

    /**
     * Actualiza stock bajo `lockForUpdate()` y recalcula el Costo Promedio Ponderado a 4 decimales en bcmath.
     *
     * @param numeric-string $cantidadEntrante
     * @param numeric-string $costoUnitarioEntrante
     * @return array<string, mixed>
     */
    private function actualizarKardexYCostoPromedio(
        int $empresaId,
        int $almacenId,
        int $productoId,
        string $cantidadEntrante,
        string $costoUnitarioEntrante
    ): array {
        $inventario = InventarioProducto::query()
            ->where('almacen_id', $almacenId)
            ->where('producto_id', $productoId)
            ->lockForUpdate()
            ->first();

        $stockAnterior = $inventario !== null ? $this->normalizarDecimal($inventario->stock_actual, 4) : '0.0000';
        $costoAnterior = $inventario !== null ? $this->normalizarDecimal($inventario->costo_promedio, 4) : '0.0000';

        $nuevoStock = bcadd($stockAnterior, $cantidadEntrante, 4);

        if (bccomp($nuevoStock, '0.0000', 4) > 0) {
            $valorAnterior = bcmul($stockAnterior, $costoAnterior, 8);
            $valorEntrante = bcmul($cantidadEntrante, $costoUnitarioEntrante, 8);
            $nuevoCostoPromedio = bcdiv(bcadd($valorAnterior, $valorEntrante, 8), $nuevoStock, 4);
        } else {
            $nuevoCostoPromedio = $costoUnitarioEntrante;
        }

        $stockFinalStr = $this->bcRound($nuevoStock, 2);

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

        // Sincronizar costo promedio en el catálogo del producto aislado al tenant
        Producto::withoutGlobalScopes()
            ->where('id', $productoId)
            ->where('empresa_id', $empresaId)
            ->update(['precio_compra' => $nuevoCostoPromedio]);

        return [
            'producto_id' => $productoId,
            'almacen_id' => $almacenId,
            'stock_anterior' => (float) $this->bcRound($stockAnterior, 2),
            'cantidad_recibida' => (float) $this->bcRound($cantidadEntrante, 2),
            'stock_actual' => (float) $stockFinalStr,
            'costo_promedio_anterior' => (float) $this->bcRound($costoAnterior, 4),
            'costo_unitario_recepcion' => (float) $this->bcRound($costoUnitarioEntrante, 4),
            'costo_promedio_actual' => (float) $this->bcRound($nuevoCostoPromedio, 4),
        ];
    }

    /**
     * Genera y mayoriza el asiento contable balanceado en partida doble.
     * Exige cuenta contable explícita de IVA cuando existe impuesto (no capitaliza IVA en inventario).
     *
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
        Carbon $fecha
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

    /**
     * Generar número de orden único por empresa bajo lockForUpdate().
     */
    private function generarNumeroOrden(int $empresaId): string
    {
        // Serializar generación de secuencia por inquilino
        DB::table('empresas')->where('id', $empresaId)->lockForUpdate()->first();

        $ultimaOrden = OrdenCompra::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        $numero = $ultimaOrden !== null ? (int) substr((string) $ultimaOrden->numero_orden, -6) + 1 : 1;

        return 'OC-' . str_pad((string) $numero, 6, '0', STR_PAD_LEFT);
    }

    /**
     * @return numeric-string
     */
    private function normalizarDecimal(mixed $valor, int $scale = 4): string
    {
        return \App\Support\Money\BcMath::decimal($valor, $scale);
    }

    /**
     * @param numeric-string $number
     * @return numeric-string
     */
    private function bcRound(string $number, int $precision = 2): string
    {
        return \App\Support\Money\BcMath::round($number, $precision);
    }
}
