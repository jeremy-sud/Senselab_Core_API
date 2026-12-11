<?php

namespace App\Services;

use App\Exceptions\CompraException;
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
 * Encapsula la lógica de negocio para órdenes de compra:
 * - CRUD operations con transacciones
 * - Generación automática de número de orden y cálculo de totales
 * - Flujo de aprobación, cancelación y recepción física (parcial o total)
 * - Actualización de Kardex (`inventario_productos`) con Costo Promedio Ponderado
 * - Generación automática de `CuentaPorPagar` y `AsientoContable` en partida doble
 *
 * FASE 8 + FASE 26.2 (Compras B2B & Kardex)
 */
class OrdenCompraService
{
    private readonly AsientoContableService $asientoContableService;

    public function __construct(?AsientoContableService $asientoContableService = null)
    {
        $this->asientoContableService = $asientoContableService ?? new AsientoContableService();
    }

    /**
     * Listar órdenes de compra con filtros opcionales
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
     * Crear una nueva orden de compra con detalles
     *
     * Genera número de orden automáticamente y calcula totales.
     *
     * @param array<string, mixed> $data
     * @param array<int, array<string, mixed>> $detalles
     * @return OrdenCompra
     */
    public function crear(array $data, array $detalles): OrdenCompra
    {
        return DB::transaction(function () use ($data, $detalles) {
            $data['numero_orden'] = $this->generarNumeroOrden($data['empresa_id']);
            $data['subtotal'] = $data['subtotal'] ?? 0;
            $data['impuesto_total'] = $data['impuesto_total'] ?? 0;
            $data['total_orden'] = $data['total_orden'] ?? 0;

            $orden = OrdenCompra::createWithTenant($data);

            $montoSubtotal = 0.0;
            $montoImpuestos = 0.0;
            $linea = 1;

            foreach ($detalles as $detalle) {
                $cantidad = (float) $detalle['cantidad'];
                $precioUnitario = (float) $detalle['precio_unitario'];
                $porcentajeImpuesto = (float) ($detalle['porcentaje_impuesto'] ?? 0);

                $subtotalLinea = round($cantidad * $precioUnitario, 2);
                $montoImpuesto = round($subtotalLinea * ($porcentajeImpuesto / 100), 2);
                $totalLinea = round($subtotalLinea + $montoImpuesto, 2);

                $montoSubtotal += $subtotalLinea;
                $montoImpuestos += $montoImpuesto;

                DetalleOrdenCompra::create([
                    'orden_compra_id' => $orden->id,
                    'producto_id' => $detalle['producto_id'],
                    'numero_linea' => $detalle['numero_linea'] ?? $linea,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $precioUnitario,
                    'porcentaje_impuesto' => $porcentajeImpuesto,
                    'monto_impuesto' => $montoImpuesto,
                    'subtotal_linea' => $subtotalLinea,
                    'total_linea' => $totalLinea,
                    'detalle_adicional' => $detalle['detalle_adicional'] ?? null,
                ]);
                $linea++;
            }

            $orden->update([
                'subtotal' => round($montoSubtotal, 2),
                'impuesto_total' => round($montoImpuestos, 2),
                'total_orden' => round($montoSubtotal + $montoImpuestos, 2),
            ]);

            return $orden->load(['proveedor', 'detalles.producto']);
        });
    }

    /**
     * Obtener orden de compra por ID con relaciones completas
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

        $orden->saldo_pendiente = $orden->calcularSaldoPendiente();

        return $orden;
    }

    /**
     * Actualizar una orden de compra existente
     *
     * @param array<string, mixed> $data
     */
    public function actualizar(OrdenCompra $orden, array $data): OrdenCompra
    {
        $orden->update($data);

        return $orden->load(['proveedor', 'detalles.producto', 'empresa']);
    }

    /**
     * Eliminar una orden de compra (soft delete)
     *
     * Solo permite eliminar órdenes en estado 'borrador'.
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

        return DB::transaction(function () use ($orden) {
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
        $estadoActual = strtolower((string) $orden->estado);

        if (in_array($estadoActual, ['confirmada', 'aprobada'], true)) {
            throw CompraException::ordenYaAprobada((int) $orden->id);
        }

        if (! in_array($estadoActual, ['borrador', 'enviada', 'pendiente'], true)) {
            throw CompraException::estadoInvalidoParaAprobar((int) $orden->id, (string) $orden->estado);
        }

        $orden->update(['estado' => 'confirmada']);

        return $orden->fresh(['proveedor', 'detalles.producto', 'empresa']) ?? $orden;
    }

    /**
     * Cancelar una orden de compra si no tiene recepciones procesadas.
     */
    public function cancelar(OrdenCompra $orden, ?string $motivo = null): OrdenCompra
    {
        $estadoActual = strtolower((string) $orden->estado);

        if ($estadoActual === 'cancelada') {
            throw CompraException::ordenYaAnulada((int) $orden->id);
        }

        if (in_array($estadoActual, ['recibida_parcial', 'recibida_completa'], true)) {
            throw CompraException::estadoInvalidoParaCancelar((int) $orden->id, (string) $orden->estado);
        }

        $observaciones = trim((string) ($orden->observaciones ?? ''));
        if ($motivo !== null && trim($motivo) !== '') {
            $nota = '[Cancelada]: ' . trim($motivo);
            $observaciones = $observaciones !== '' ? ($observaciones . "\n" . $nota) : $nota;
        }

        $orden->update([
            'estado' => 'cancelada',
            'observaciones' => $observaciones !== '' ? $observaciones : null,
        ]);

        return $orden->fresh(['proveedor', 'detalles.producto']) ?? $orden;
    }

    /**
     * Recepción física (parcial o total) de una Orden de Compra B2B.
     *
     * Ejecuta atómicamente:
     * 1. Registro de `EntradaInventario` + `DetalleEntradaInventario`.
     * 2. Actualización de `InventarioProducto` (Kardex) con Costo Promedio Ponderado exacto y `Producto::precio_compra`.
     * 3. Actualización del estado de la orden (`recibida_parcial` o `recibida_completa`).
     * 4. Generación automática de `CuentaPorPagar` (opcional, por defecto activa).
     * 5. Generación automática de `AsientoContable` en partida doble (si existen cuentas contables configuradas).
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
        $estadoActual = strtolower((string) $orden->estado);
        if (! in_array($estadoActual, ['confirmada', 'aprobada', 'enviada', 'recibida_parcial', 'pendiente'], true)) {
            throw CompraException::estadoInvalidoParaRecibir((int) $orden->id, (string) $orden->estado);
        }

        $empresaId = (int) $orden->empresa_id;
        $almacenId = (int) $payload['almacen_id'];

        $almacen = Almacen::withoutGlobalScopes()
            ->where('id', $almacenId)
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->first();

        if (! $almacen) {
            throw CompraException::almacenNoPerteneceAEmpresa($almacenId);
        }

        $orden->load(['detalles.producto', 'proveedor']);
        if ($orden->detalles->isEmpty()) {
            throw CompraException::sinItemsParaRecibir((int) $orden->id);
        }

        return DB::transaction(function () use ($orden, $payload, $empresaId, $almacenId): array {
            $fechaRecepcion = isset($payload['fecha_recepcion']) && is_string($payload['fecha_recepcion'])
                ? Carbon::parse($payload['fecha_recepcion'])
                : now();
            $documentoRef = isset($payload['documento_referencia']) && is_string($payload['documento_referencia']) && trim($payload['documento_referencia']) !== ''
                ? trim($payload['documento_referencia'])
                : $orden->numero_orden;
            $diasCredito = (int) ($payload['dias_credito'] ?? 30);
            $generarCxp = (bool) ($payload['generar_cuenta_por_pagar'] ?? true);
            $generarAsiento = (bool) ($payload['generar_asiento_contable'] ?? true);

            // Calcular cantidades ya recibidas previamente para esta orden
            $yaRecibidoPorProducto = $this->obtenerCantidadesRecibidasPorProducto((int) $orden->id);

            /** @var array<int, DetalleOrdenCompra> $detallesPorProducto */
            $detallesPorProducto = [];
            foreach ($orden->detalles as $det) {
                $detallesPorProducto[(int) $det->producto_id] = $det;
            }

            // Construir lista de líneas a recibir (parcial explícita o 100% pendiente)
            $lineasARecibir = $this->resolverLineasARecibir(
                $orden,
                $detallesPorProducto,
                $yaRecibidoPorProducto,
                isset($payload['items']) && is_array($payload['items']) ? $payload['items'] : null
            );

            if ($lineasARecibir === []) {
                throw CompraException::sinItemsParaRecibir((int) $orden->id);
            }

            // 1. Crear cabecera de EntradaInventario
            $entrada = EntradaInventario::withoutGlobalScopes()->forceCreate([
                'empresa_id' => $empresaId,
                'almacen_id' => $almacenId,
                'fecha_entrada' => $fechaRecepcion,
                'tipo_entrada' => 'Compra',
                'orden_compra_id' => $orden->id,
                'proveedor_id' => $orden->proveedor_id,
                'documento_referencia' => $documentoRef,
                'estado' => 'Procesada',
                'monto_total' => 0,
                'observaciones' => $payload['observaciones'] ?? ("Recepción física de Orden de Compra {$orden->numero_orden}"),
                'descripcion' => "Ingreso por Compra B2B {$orden->numero_orden}",
                'activo' => true,
                'eliminado' => false,
            ]);

            $subtotalRecepcion = '0.00';
            $impuestoRecepcion = '0.00';
            $totalRecepcion = '0.00';
            $kardexUpdates = [];
            $numeroLinea = 1;

            // 2. Registrar detalles, actualizar stock y recalcular Costo Promedio Ponderado
            foreach ($lineasARecibir as $linea) {
                $productoId = (int) $linea['producto_id'];
                $cantidadStr = number_format((float) $linea['cantidad_recibida'], 4, '.', '');
                $costoUnitarioStr = number_format((float) $linea['costo_unitario'], 4, '.', '');
                $pctImpuestoStr = number_format((float) $linea['porcentaje_impuesto'], 4, '.', '');

                $subtotalLineaStr = bcmul($cantidadStr, $costoUnitarioStr, 4);
                $impuestoLineaStr = bcdiv(bcmul($subtotalLineaStr, $pctImpuestoStr, 4), '100', 4);
                $totalLineaStr = bcadd($subtotalLineaStr, $impuestoLineaStr, 4);

                $subtotalRecepcion = bcadd($subtotalRecepcion, $subtotalLineaStr, 4);
                $impuestoRecepcion = bcadd($impuestoRecepcion, $impuestoLineaStr, 4);
                $totalRecepcion = bcadd($totalRecepcion, $totalLineaStr, 4);

                DetalleEntradaInventario::create([
                    'entrada_inventario_id' => $entrada->id,
                    'producto_id' => $productoId,
                    'numero_linea' => $numeroLinea++,
                    'cantidad' => round((float) $cantidadStr, 2),
                    'costo_unitario' => round((float) $costoUnitarioStr, 2),
                    'subtotal' => round((float) $subtotalLineaStr, 2),
                    'porcentaje_impuesto' => round((float) $pctImpuestoStr, 2),
                    'monto_impuesto' => round((float) $impuestoLineaStr, 2),
                    'total_linea' => round((float) $totalLineaStr, 2),
                    'lote' => $linea['lote'],
                    'fecha_vencimiento' => $linea['fecha_vencimiento'],
                    'observaciones' => "OC {$orden->numero_orden}",
                    'activo' => true,
                    'eliminado' => false,
                ]);

                $kardexUpdates[] = $this->actualizarKardexYCostoPromedio(
                    $almacenId,
                    $productoId,
                    $cantidadStr,
                    $costoUnitarioStr
                );

                $yaRecibidoPorProducto[$productoId] = ($yaRecibidoPorProducto[$productoId] ?? 0.0) + (float) $cantidadStr;
            }

            $totalRecepcionFloat = round((float) $totalRecepcion, 2);
            $subtotalRecepcionFloat = round((float) $subtotalRecepcion, 2);
            $impuestoRecepcionFloat = round((float) $impuestoRecepcion, 2);

            $entrada->update(['monto_total' => $totalRecepcionFloat]);

            // 3. Determinar si la orden quedó recibida parcial o completamente
            $completa = true;
            foreach ($orden->detalles as $det) {
                $ordenado = (float) $det->cantidad;
                $acumulado = (float) ($yaRecibidoPorProducto[(int) $det->producto_id] ?? 0.0);
                if ($acumulado + 0.0001 < $ordenado) {
                    $completa = false;
                    break;
                }
            }

            $orden->update([
                'estado' => $completa ? 'recibida_completa' : 'recibida_parcial',
            ]);

            // 4. Generar Cuenta por Pagar (pasivo con proveedor)
            $cuentaPorPagar = null;
            if ($generarCxp && $totalRecepcionFloat > 0) {
                $cuentaPorPagar = CuentaPorPagar::create([
                    'empresa_id' => $empresaId,
                    'proveedor_id' => $orden->proveedor_id,
                    'orden_compra_id' => $orden->id,
                    'numero_documento' => $documentoRef . '-E' . $entrada->id,
                    'fecha_emision' => $fechaRecepcion->toDateString(),
                    'fecha_vencimiento' => $fechaRecepcion->copy()->addDays($diasCredito)->toDateString(),
                    'moneda' => $orden->moneda ?? 'CRC',
                    'monto_original' => $totalRecepcionFloat,
                    'monto_pagado' => 0.00,
                    'monto_pendiente' => $totalRecepcionFloat,
                    'estado' => 'Pendiente',
                    'observaciones' => "Pasivo generado automáticamente por recepción de OC {$orden->numero_orden} (Entrada #{$entrada->id})",
                    'activo' => true,
                    'eliminado' => false,
                ]);
            }

            // 5. Generar Asiento Contable en partida doble si existen cuentas configuradas
            $asientoContable = null;
            if ($generarAsiento && $totalRecepcionFloat > 0) {
                $asientoContable = $this->generarAsientoRecepcionCompra(
                    $orden,
                    $entrada,
                    $subtotalRecepcionFloat,
                    $impuestoRecepcionFloat,
                    $totalRecepcionFloat,
                    $fechaRecepcion
                );
            }

            return [
                'orden' => $orden->fresh(['proveedor', 'detalles.producto', 'entradasInventario', 'cuentasPorPagar']) ?? $orden,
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
     * Construye el Kardex valorizado cronológico de un producto (entradas + salidas + saldo).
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
            ->whereHas('entradaInventario', function ($q) use ($empresaId, $almacenId): void {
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
            ->whereHas('salidaInventario', function ($q) use ($empresaId, $almacenId): void {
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
            $movimientos[] = [
                'fecha' => $entrada?->fecha_entrada?->toISOString() ?? now()->toISOString(),
                'tipo' => 'ENTRADA',
                'subtipo' => $entrada->tipo_entrada ?? 'Compra',
                'referencia' => $entrada->documento_referencia ?? ('ENT-' . ($entrada->id ?? '')),
                'almacen_id' => $entrada?->almacen_id,
                'cantidad_entrada' => (float) $det->cantidad,
                'cantidad_salida' => 0.0,
                'costo_unitario' => (float) $det->costo_unitario,
                'total_linea' => (float) $det->total_linea,
            ];
        }

        foreach ($salidasQuery->get() as $det) {
            $salida = $det->salidaInventario;
            $cantidad = (float) ($det->cantidad ?? 0);
            $precioUnitario = (float) ($det->precio_unitario ?? $det->costo_unitario ?? $producto->precio_compra ?? 0);
            $movimientos[] = [
                'fecha' => $salida && $salida->fecha_salida ? Carbon::parse($salida->fecha_salida)->toISOString() : now()->toISOString(),
                'tipo' => 'SALIDA',
                'subtipo' => $salida->tipo_salida ?? 'Venta',
                'referencia' => $salida->documento_referencia ?? ('SAL-' . ($salida->id ?? '')),
                'almacen_id' => $salida->almacen_id ?? null,
                'cantidad_entrada' => 0.0,
                'cantidad_salida' => $cantidad,
                'costo_unitario' => $precioUnitario,
                'total_linea' => round($cantidad * $precioUnitario, 2),
            ];
        }

        usort($movimientos, static fn (array $a, array $b): int => strcmp((string) $a['fecha'], (string) $b['fecha']));

        $saldoCantidad = 0.0;
        $costoPromedioActual = (float) ($producto->precio_compra ?? 0);
        foreach ($movimientos as &$mov) {
            if ($mov['tipo'] === 'ENTRADA') {
                $nuevoStock = $saldoCantidad + $mov['cantidad_entrada'];
                if ($nuevoStock > 0) {
                    $costoPromedioActual = round(
                        (($saldoCantidad * $costoPromedioActual) + ($mov['cantidad_entrada'] * $mov['costo_unitario'])) / $nuevoStock,
                        2
                    );
                }
                $saldoCantidad = round($nuevoStock, 2);
            } else {
                $saldoCantidad = round($saldoCantidad - $mov['cantidad_salida'], 2);
            }
            $mov['saldo_cantidad'] = $saldoCantidad;
            $mov['costo_promedio_resultante'] = $costoPromedioActual;
            $mov['saldo_valorizado'] = round($saldoCantidad * $costoPromedioActual, 2);
        }
        unset($mov);

        $stockActualDb = InventarioProducto::query()
            ->where('producto_id', $productoId)
            ->where('eliminado', false)
            ->when($almacenId !== null, static fn ($q) => $q->where('almacen_id', $almacenId))
            ->whereHas('almacen', static fn ($q) => $q->withoutGlobalScopes()->where('empresa_id', $empresaId))
            ->get();

        return [
            'producto' => [
                'id' => $producto->id,
                'codigo' => $producto->codigo,
                'nombre' => $producto->nombre,
                'precio_compra_promedio' => (float) $producto->precio_compra,
            ],
            'resumen' => [
                'stock_actual' => round((float) $stockActualDb->sum('stock_actual'), 2),
                'costo_promedio' => $stockActualDb->isNotEmpty()
                    ? round((float) $stockActualDb->avg('costo_promedio'), 2)
                    : $costoPromedioActual,
                'total_movimientos' => count($movimientos),
            ],
            'movimientos' => $movimientos,
        ];
    }

    /**
     * @return array<int, float>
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
            $result[(int) $row->getAttribute('producto_id')] = (float) $row->getAttribute('total_recibido');
        }

        return $result;
    }

    /**
     * @param array<int, DetalleOrdenCompra> $detallesPorProducto
     * @param array<int, float> $yaRecibidoPorProducto
     * @param array<int, array<string, mixed>>|null $itemsSolicitados
     * @return list<array{producto_id: int, cantidad_recibida: float, costo_unitario: float, porcentaje_impuesto: float, lote: string|null, fecha_vencimiento: string|null}>
     */
    private function resolverLineasARecibir(
        OrdenCompra $orden,
        array $detallesPorProducto,
        array $yaRecibidoPorProducto,
        ?array $itemsSolicitados
    ): array {
        $lineas = [];

        if ($itemsSolicitados === null) {
            foreach ($orden->detalles as $det) {
                $productoId = (int) $det->producto_id;
                $pendiente = round((float) $det->cantidad - ($yaRecibidoPorProducto[$productoId] ?? 0.0), 4);
                if ($pendiente > 0.0001) {
                    $lineas[] = [
                        'producto_id' => $productoId,
                        'cantidad_recibida' => $pendiente,
                        'costo_unitario' => (float) $det->precio_unitario,
                        'porcentaje_impuesto' => (float) ($det->porcentaje_impuesto ?? 0),
                        'lote' => null,
                        'fecha_vencimiento' => null,
                    ];
                }
            }

            return $lineas;
        }

        foreach ($itemsSolicitados as $item) {
            $productoId = (int) $item['producto_id'];
            if (! isset($detallesPorProducto[$productoId])) {
                throw ValidationException::withMessages([
                    'items' => "El producto #{$productoId} no pertenece a la orden de compra #{$orden->id}.",
                ]);
            }

            $det = $detallesPorProducto[$productoId];
            $pendiente = round((float) $det->cantidad - ($yaRecibidoPorProducto[$productoId] ?? 0.0), 4);
            $cantidadRecibida = (float) $item['cantidad_recibida'];

            if ($cantidadRecibida > $pendiente + 0.0001) {
                throw CompraException::cantidadRecibidaExcedeOrdenada($productoId, $cantidadRecibida, max($pendiente, 0.0));
            }

            $lineas[] = [
                'producto_id' => $productoId,
                'cantidad_recibida' => $cantidadRecibida,
                'costo_unitario' => isset($item['costo_unitario']) ? (float) $item['costo_unitario'] : (float) $det->precio_unitario,
                'porcentaje_impuesto' => (float) ($det->porcentaje_impuesto ?? 0),
                'lote' => isset($item['lote']) ? (string) $item['lote'] : null,
                'fecha_vencimiento' => isset($item['fecha_vencimiento']) ? (string) $item['fecha_vencimiento'] : null,
            ];
        }

        return $lineas;
    }

    /**
     * Actualiza stock y recalcula el Costo Promedio Ponderado exacto con bcmath.
     *
     * @return array<string, mixed>
     */
    private function actualizarKardexYCostoPromedio(
        int $almacenId,
        int $productoId,
        string $cantidadEntrante,
        string $costoUnitarioEntrante
    ): array {
        $inventario = InventarioProducto::query()
            ->where('almacen_id', $almacenId)
            ->where('producto_id', $productoId)
            ->first();

        $stockAnterior = $inventario ? number_format((float) $inventario->stock_actual, 4, '.', '') : '0.0000';
        $costoAnterior = $inventario ? number_format((float) $inventario->costo_promedio, 4, '.', '') : '0.0000';

        $nuevoStock = bcadd($stockAnterior, $cantidadEntrante, 4);

        if (bccomp($nuevoStock, '0', 4) > 0) {
            $valorAnterior = bcmul($stockAnterior, $costoAnterior, 6);
            $valorEntrante = bcmul($cantidadEntrante, $costoUnitarioEntrante, 6);
            $nuevoCostoPromedio = bcdiv(bcadd($valorAnterior, $valorEntrante, 6), $nuevoStock, 4);
        } else {
            $nuevoCostoPromedio = $costoUnitarioEntrante;
        }

        $stockFinal = round((float) $nuevoStock, 2);
        $costoPromedioFinal = round((float) $nuevoCostoPromedio, 2);

        if ($inventario) {
            $inventario->update([
                'stock_actual' => $stockFinal,
                'costo_promedio' => $costoPromedioFinal,
                'activo' => true,
                'eliminado' => false,
            ]);
        } else {
            InventarioProducto::create([
                'almacen_id' => $almacenId,
                'producto_id' => $productoId,
                'stock_actual' => $stockFinal,
                'costo_promedio' => $costoPromedioFinal,
                'stock_minimo' => 0,
                'stock_maximo' => 0,
                'activo' => true,
                'eliminado' => false,
            ]);
        }

        // Sincronizar costo promedio en el catálogo del producto
        Producto::withoutGlobalScopes()
            ->where('id', $productoId)
            ->update(['precio_compra' => $costoPromedioFinal]);

        return [
            'producto_id' => $productoId,
            'almacen_id' => $almacenId,
            'stock_anterior' => round((float) $stockAnterior, 2),
            'cantidad_recibida' => round((float) $cantidadEntrante, 2),
            'stock_actual' => $stockFinal,
            'costo_promedio_anterior' => round((float) $costoAnterior, 2),
            'costo_unitario_recepcion' => round((float) $costoUnitarioEntrante, 2),
            'costo_promedio_actual' => $costoPromedioFinal,
        ];
    }

    /**
     * Genera asiento contable balanceado en partida doble si la empresa tiene catálogo configurado.
     */
    private function generarAsientoRecepcionCompra(
        OrdenCompra $orden,
        EntradaInventario $entrada,
        float $subtotal,
        float $impuesto,
        float $total,
        Carbon $fecha
    ): ?AsientoContable {
        $empresaId = (int) $orden->empresa_id;

        $cuentaInventario = CuentaContable::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->where('activo', true)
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

        $cuentaIva = null;
        if ($impuesto > 0) {
            $cuentaIva = CuentaContable::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('eliminado', false)
                ->where('activo', true)
                ->where(static function ($q): void {
                    $q->where('codigo', 'like', '1.1.05%')
                        ->orWhere('codigo', 'like', '1105%')
                        ->orWhereRaw('LOWER(nombre) LIKE ?', ['%iva%'])
                        ->orWhereRaw('LOWER(nombre) LIKE ?', ['%impuesto%']);
                })
                ->first();
        }

        $detallesAsiento = [];
        if ($impuesto > 0 && $cuentaIva) {
            $detallesAsiento[] = [
                'cuenta_contable_id' => $cuentaInventario->id,
                'debe' => $subtotal,
                'haber' => 0.00,
                'descripcion' => "Ingreso a inventario por OC {$orden->numero_orden}",
            ];
            $detallesAsiento[] = [
                'cuenta_contable_id' => $cuentaIva->id,
                'debe' => $impuesto,
                'haber' => 0.00,
                'descripcion' => "IVA crédito fiscal OC {$orden->numero_orden}",
            ];
        } else {
            // Si no existe cuenta de IVA separada, imputar el total al inventario manteniendo balance exacto
            $detallesAsiento[] = [
                'cuenta_contable_id' => $cuentaInventario->id,
                'debe' => $total,
                'haber' => 0.00,
                'descripcion' => "Ingreso a inventario (total) por OC {$orden->numero_orden}",
            ];
        }

        $detallesAsiento[] = [
            'cuenta_contable_id' => $cuentaCxp->id,
            'debe' => 0.00,
            'haber' => $total,
            'descripcion' => "Cuenta por pagar proveedor OC {$orden->numero_orden}",
        ];

        return $this->asientoContableService->crear([
            'empresa_id' => $empresaId,
            'fecha_asiento' => $fecha->toDateString(),
            'tipo_asiento' => 'Automático',
            'origen' => 'Compra',
            'documento_origen_id' => $entrada->id,
            'concepto' => "Recepción de compra B2B {$orden->numero_orden} (Entrada #{$entrada->id})",
            'estado' => 'Confirmado',
            'usuario_id' => auth('sanctum')->id() ?? $orden->usuario_id,
            'activo' => true,
            'eliminado' => false,
            'detalles' => $detallesAsiento,
        ]);
    }

    /**
     * Generar número de orden único por empresa
     */
    private function generarNumeroOrden(int $empresaId): string
    {
        $ultimaOrden = OrdenCompra::where('empresa_id', $empresaId)
            ->orderBy('id', 'desc')
            ->first();

        $numero = $ultimaOrden ? (int) substr($ultimaOrden->numero_orden, -6) + 1 : 1;

        return 'OC-' . str_pad((string) $numero, 6, '0', STR_PAD_LEFT);
    }
}
