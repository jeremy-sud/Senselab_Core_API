<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\API\VentaCreateDTO;
use App\Events\InventarioBajoEvent;
use App\Events\VentaCreadaEvent;
use App\Exceptions\VentaException;
use App\Jobs\Hacienda\EnviarComprobanteJob;
use App\Models\Almacen;
use App\Models\AsientoContable;
use App\Models\Cliente;
use App\Models\ComprobanteElectronicoFe;
use App\Models\CuentaContable;
use App\Models\CuentaPorCobrar;
use App\Models\DetalleEntradaInventario;
use App\Models\DetalleSalidaInventario;
use App\Models\DetalleVenta;
use App\Models\Empresa;
use App\Models\EntradaInventario;
use App\Models\FeCertificadoDigital;
use App\Models\FeInformacionReferencia;
use App\Models\FeLineaDescuento;
use App\Models\FeLineaDetalle;
use App\Models\FeLineaImpuesto;
use App\Models\FeMedioPago;
use App\Models\InventarioProducto;
use App\Models\Producto;
use App\Models\SalidaInventario;
use App\Models\Sucursal;
use App\Models\Usuario;
use App\Models\Venta;
use App\Services\Hacienda\ClaveNumericaGenerator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * VentaService - Servicio de Gestión de Ventas (Endurecido en FASE 50 — DOM-11).
 *
 * Orquestación atómica dentro de `DB::transaction()`:
 * - Agregación de cantidades por `producto_id`, bloqueo `lockForUpdate()` en orden ascendente
 *   sobre `InventarioProducto` y validación de stock bajo el lock en `bcmath`.
 * - Cálculo exacto de subtotales, descuentos, impuestos y totales en `bcmath`.
 * - Creación atómica de `SalidaInventario`, `CuentaPorCobrar` (ventas a crédito),
 *   `AsientoContable` mayorizado y `ComprobanteElectronicoFe` completo con `FeLineaDetalle`,
 *   `FeLineaImpuesto`, `FeMedioPago` y consecutivo atómico `ConsecutivoFeService`.
 * - Despacho de `EnviarComprobanteJob`, `VentaCreadaEvent` e `InventarioBajoEvent` vía `DB::afterCommit()`.
 * - Anulación idempotente bajo `lockForUpdate()` revirtiendo stock, cancelando CxC, posteando
 *   contra-asiento y emitiendo Nota de Crédito electrónica tipo `03`.
 * - Reporte PDF leyendo columnas reales `estado_venta` y `monto_total_venta`.
 */
class VentaService
{
    private readonly AsientoContableService $asientoContableService;

    private readonly ConsecutivoFeService $consecutivoFeService;

    public function __construct(
        ?AsientoContableService $asientoContableService = null,
        ?ConsecutivoFeService $consecutivoFeService = null
    ) {
        $this->asientoContableService = $asientoContableService ?? new AsientoContableService();
        $this->consecutivoFeService = $consecutivoFeService ?? new ConsecutivoFeService();
    }

    /**
     * Crear una nueva venta con orquestación atómica ERP + Hacienda FE v4.4.
     */
    public function crear(VentaCreateDTO $dto): Venta
    {
        return DB::transaction(function () use ($dto): Venta {
            $empresaId = $dto->getEmpresaId();

            /** @var Empresa $empresa */
            $empresa = Empresa::where('id', $empresaId)->lockForUpdate()->firstOrFail();
            $identificacionDgt = preg_replace('/\D/', '', (string) ($empresa->num_identificacion_dgt ?? '')) ?? '';
            if ($identificacionDgt === '') {
                throw new VentaException(
                    'La empresa no tiene configurado un número de identificación DGT válido para emitir comprobantes electrónicos.',
                    422
                );
            }

            $sucursal = $this->validarSucursal($dto->getSucursalId(), $empresaId);
            $cliente = $this->validarCliente($dto->getClienteId(), $empresaId);
            $this->validarUsuario($dto->getUsuarioId(), $empresaId);

            $almacen = $dto->getAlmacenId() !== null
                ? $this->validarAlmacen($dto->getAlmacenId(), $empresaId)
                : null;

            $detalles = $dto->getDetalles();
            $productos = $this->validarProductos($dto->getProductoIds(), $empresaId);

            // 1. Validar líneas, agregar cantidades por producto_id y bloquear inventario EN ORDEN ASCENDENTE
            /** @var array<int, string> $cantidadesPorProducto */
            $cantidadesPorProducto = [];
            foreach ($detalles as $detalle) {
                $pid = (int) ($detalle['producto_id'] ?? 0);
                $qtyStr = $this->normalizarDecimal($detalle['cantidad'] ?? 0, 4);
                $precioStr = $this->normalizarDecimal($detalle['precio_unitario'] ?? 0, 5);
                $descStr = $this->normalizarDecimal($detalle['descuento'] ?? 0, 5);

                if (bccomp($qtyStr, '0.0000', 4) <= 0) {
                    throw ValidationException::withMessages([
                        'detalles' => ["La cantidad del producto #{$pid} debe ser mayor a cero."],
                    ]);
                }
                if (bccomp($precioStr, '0.00000', 5) < 0 || bccomp($descStr, '0.00000', 5) < 0) {
                    throw ValidationException::withMessages([
                        'detalles' => ["El precio unitario y el descuento del producto #{$pid} no pueden ser negativos."],
                    ]);
                }

                $cantidadesPorProducto[$pid] = bcadd($cantidadesPorProducto[$pid] ?? '0.0000', $qtyStr, 4);
            }
            ksort($cantidadesPorProducto);

            /** @var array<int, InventarioProducto> $inventariosBloqueados */
            $inventariosBloqueados = [];
            if ($almacen !== null) {
                foreach ($cantidadesPorProducto as $productoId => $qtyTotalStr) {
                    $inv = InventarioProducto::query()
                        ->where('almacen_id', $almacen->id)
                        ->where('producto_id', $productoId)
                        ->where('eliminado', false)
                        ->lockForUpdate()
                        ->first();

                    $stockActualStr = $inv !== null ? $this->normalizarDecimal($inv->stock_actual, 4) : '0.0000';
                    if ($inv === null || bccomp($stockActualStr, $qtyTotalStr, 4) < 0) {
                        throw ValidationException::withMessages([
                            'stock' => ["Stock insuficiente para producto ID {$productoId} (disponible: {$stockActualStr}, solicitado: {$qtyTotalStr})"],
                        ]);
                    }
                    $inventariosBloqueados[$productoId] = $inv;
                }
            }

            // 2. Crear registro base de Venta
            $ventaData = $dto->toArray();
            unset($ventaData['empresa_id']);

            $esCredito = $this->esVentaCredito($dto);
            $plazoDias = $dto->plazo_credito_dias ?? ($esCredito ? 30 : 0);
            $ventaData['plazo_credito_dias'] = $plazoDias;
            $ventaData['condicion_pago'] = $esCredito ? 'Credito' : 'Contado';
            $ventaData['condicion_venta_dgt'] = $esCredito ? '02' : '01';
            $ventaData['numero_comprobante'] = $this->generarNumeroComprobante(
                $empresaId,
                (string) $ventaData['tipo_comprobante']
            );

            /** @var Venta $venta */
            $venta = Venta::createForTenant($empresaId, $ventaData);

            // 3. Procesar detalles en bcmath, descontar stock bajo lock y crear SalidaInventario
            $resultadoDetalles = $this->procesarDetallesYStock(
                $venta,
                $detalles,
                $productos,
                $almacen,
                $inventariosBloqueados
            );

            $subtotalBruto = $resultadoDetalles['subtotal'];
            $totalDescuentos = $resultadoDetalles['descuentos'];
            $subtotalNeto = bcsub($subtotalBruto, $totalDescuentos, 2);
            $totalImpuestos = $resultadoDetalles['impuestos'];
            $totalVenta = bcadd($subtotalNeto, $totalImpuestos, 2);
            $productosBajoStock = $resultadoDetalles['bajo_stock'];

            $venta->update([
                'subtotal_bruto_total' => $subtotalBruto,
                'monto_descuento_total' => $totalDescuentos,
                'subtotal_neto_total' => $subtotalNeto,
                'monto_impuesto_total' => $totalImpuestos,
                'monto_total_venta' => $totalVenta,
            ]);

            // 4. Generar CuentaPorCobrar si es venta a crédito
            if ($esCredito && bccomp($totalVenta, '0.00', 2) > 0) {
                $fechaEmisionDate = Carbon::parse($dto->fecha_venta);
                CuentaPorCobrar::createForTenant($empresaId, [
                    'cliente_id' => $cliente->id,
                    'venta_id' => $venta->id,
                    'numero_documento' => $venta->numero_comprobante,
                    'fecha_emision' => $fechaEmisionDate->toDateString(),
                    'fecha_vencimiento' => $fechaEmisionDate->copy()->addDays(max(1, $plazoDias))->toDateString(),
                    'moneda' => $venta->moneda ?? 'CRC',
                    'monto_original' => $totalVenta,
                    'monto_pagado' => '0.00',
                    'monto_pendiente' => $totalVenta,
                    'estado' => 'Pendiente',
                    'observaciones' => "Cuenta por cobrar generada automáticamente por venta {$venta->numero_comprobante}",
                    'activo' => true,
                ]);
            }

            // 5. Generar AsientoContable mayorizado si la empresa tiene catálogo contable configurado
            $this->generarAsientoVenta(
                $venta,
                $subtotalNeto,
                $totalImpuestos,
                $totalVenta,
                $esCredito
            );

            // 6. Generar ComprobanteElectronicoFe completo con líneas, impuestos y medios de pago
            $tipoDoc = strtolower((string) $venta->tipo_comprobante) === 'tiquete' ? '04' : '01';
            $fechaEmision = Carbon::now();
            $consecutivoData = $this->consecutivoFeService->obtenerSiguiente($empresaId, [
                'tipo_comprobante' => $tipoDoc,
                'sucursal_id' => $sucursal->id,
                'auto_crear' => true,
            ]);
            $consecutivo = (string) $consecutivoData['consecutivo_completo'];
            $generadorClave = new ClaveNumericaGenerator();
            $clave = $generadorClave->generar($fechaEmision, $identificacionDgt, $consecutivo, '1');

            $codigoMedioPago = $this->resolverMedioPagoDgt($venta->forma_pago_id);
            $tipoCambioStr = $this->normalizarDecimal($dto->tipo_cambio, 5);

            $comprobante = ComprobanteElectronicoFe::withoutGlobalScopes()->forceCreate([
                'empresa_id' => $empresaId,
                'venta_id' => $venta->id,
                'tipo_documento' => $tipoDoc,
                'clave' => $clave,
                'consecutivo' => $consecutivo,
                'fecha_emision' => $fechaEmision,
                'condicion_venta' => $esCredito ? '02' : '01',
                'plazo_credito' => $esCredito ? max(1, $plazoDias) : null,
                'medio_pago' => $codigoMedioPago,
                'receptor_nombre' => trim(((string) $cliente->nombre) . ' ' . ((string) ($cliente->apellidos ?? ''))),
                'receptor_tipo_identificacion' => $cliente->tipo_identificacion ?? '01',
                'receptor_numero_identificacion' => $cliente->numero_identificacion,
                'receptor_email' => $cliente->email,
                'moneda' => $venta->moneda ?? 'CRC',
                'tipo_cambio' => $tipoCambioStr,
                'total_mercancias_gravadas' => $resultadoDetalles['mercancias_gravadas'],
                'total_mercancias_exentas' => $resultadoDetalles['mercancias_exentas'],
                'total_gravado' => $resultadoDetalles['mercancias_gravadas'],
                'total_exento' => $resultadoDetalles['mercancias_exentas'],
                'total_venta' => $subtotalBruto,
                'total_descuentos' => $totalDescuentos,
                'total_venta_neta' => $subtotalNeto,
                'total_impuesto' => $totalImpuestos,
                'total_comprobante' => $totalVenta,
                'estado' => 'pendiente',
                'situacion' => '1',
            ]);

            foreach ($resultadoDetalles['lineas_fe'] as $lineaFe) {
                $feLinea = FeLineaDetalle::create([
                    'comprobante_id' => $comprobante->id,
                    'numero_linea' => $lineaFe['numero_linea'],
                    'codigo' => $lineaFe['codigo'],
                    'codigo_cabys' => $lineaFe['codigo_cabys'],
                    'cantidad' => $lineaFe['cantidad'],
                    'unidad_medida' => $lineaFe['unidad_medida'],
                    'detalle' => $lineaFe['detalle'],
                    'precio_unitario' => $lineaFe['precio_unitario'],
                    'monto_total' => $lineaFe['monto_total'],
                    'monto_descuento' => $lineaFe['monto_descuento'],
                    'naturaleza_descuento' => bccomp($lineaFe['monto_descuento'], '0.00000', 5) > 0 ? 'Descuento comercial' : null,
                    'subtotal' => $lineaFe['subtotal'],
                    'impuesto_codigo' => bccomp($lineaFe['impuesto_tarifa'], '0.00', 2) > 0 ? '01' : null,
                    'impuesto_codigo_tarifa' => $this->resolverCodigoTarifaIva($lineaFe['impuesto_tarifa']),
                    'impuesto_tarifa' => $lineaFe['impuesto_tarifa'],
                    'impuesto_monto' => $lineaFe['impuesto_monto'],
                    'monto_total_linea' => $lineaFe['monto_total_linea'],
                ]);

                if (bccomp($lineaFe['monto_descuento'], '0.00000', 5) > 0) {
                    FeLineaDescuento::create([
                        'linea_detalle_id' => $feLinea->id,
                        'monto_descuento' => $lineaFe['monto_descuento'],
                        'codigo_descuento' => '07',
                        'naturaleza_descuento' => 'Descuento comercial',
                    ]);
                }

                if (bccomp($lineaFe['impuesto_tarifa'], '0.00', 2) > 0) {
                    FeLineaImpuesto::create([
                        'linea_detalle_id' => $feLinea->id,
                        'codigo' => '01',
                        'codigo_tarifa' => $this->resolverCodigoTarifaIva($lineaFe['impuesto_tarifa']),
                        'tarifa' => $lineaFe['impuesto_tarifa'],
                        'monto' => $lineaFe['impuesto_monto'],
                    ]);
                }
            }

            FeMedioPago::create([
                'comprobante_id' => $comprobante->id,
                'tipo_medio_pago' => $codigoMedioPago,
                'total_medio_pago' => $totalVenta,
            ]);

            // Vincular la clave y consecutivo de vuelta a la Venta
            $venta->update([
                'clave_numerica_hacienda' => $clave,
                'consecutivo_hacienda' => $consecutivo,
                'estado_hacienda' => 'pendiente',
                'fecha_emision_hacienda' => $fechaEmision,
            ]);

            // Buscar certificado activo del tenant para despacho post-commit a Hacienda
            $certificado = FeCertificadoDigital::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('activo', true)
                ->whereNull('deleted_at')
                ->where(static function ($q): void {
                    $q->whereNull('fecha_vencimiento')
                        ->orWhere('fecha_vencimiento', '>', now());
                })
                ->orderByDesc('id')
                ->first();

            $comprobanteId = (int) $comprobante->id;
            $certificadoId = $certificado !== null ? (int) $certificado->id : null;
            $ventaEventPayload = [
                'venta_id' => $venta->id,
                'numero_comprobante' => $venta->numero_comprobante,
                'monto_total' => $venta->monto_total_venta,
                'cliente_id' => $venta->cliente_id,
                'estado' => $venta->estado_venta,
            ];

            DB::afterCommit(static function () use ($empresaId, $comprobanteId, $certificadoId, $ventaEventPayload, $productosBajoStock): void {
                VentaCreadaEvent::dispatch($empresaId, $ventaEventPayload);

                foreach ($productosBajoStock as $alerta) {
                    InventarioBajoEvent::dispatch($empresaId, $alerta);
                }

                if ($certificadoId !== null) {
                    EnviarComprobanteJob::dispatch($comprobanteId, $certificadoId, $empresaId);
                }
            });

            return $venta->load(['cliente', 'detalles.producto', 'empresa', 'sucursal', 'usuario', 'facturaElectronica']);
        });
    }

    /**
     * Obtener venta por ID con relaciones.
     */
    public function obtener(int $ventaId): ?Venta
    {
        return Venta::with([
            'empresa', 'sucursal', 'cliente', 'usuario', 'formaPago', 'detalles.producto',
        ])->find($ventaId);
    }

    /**
     * Listar ventas con paginación.
     *
     * @return LengthAwarePaginator<int, Venta>
     */
    public function listar(int $perPage = 15): LengthAwarePaginator
    {
        return Venta::with(['empresa', 'sucursal', 'cliente'])
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }

    /**
     * Ventas por cliente.
     *
     * @return LengthAwarePaginator<int, Venta>
     */
    public function porCliente(int $clienteId, int $perPage = 15): LengthAwarePaginator
    {
        return Venta::where('cliente_id', $clienteId)
            ->with(['detalles.producto', 'cliente'])
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }

    /**
     * Ventas entre fechas.
     *
     * @return LengthAwarePaginator<int, Venta>
     */
    public function entreFechas(\DateTime $inicio, \DateTime $fin, int $perPage = 15): LengthAwarePaginator
    {
        return Venta::whereBetween('fecha_venta', [
            $inicio->format('Y-m-d'),
            $fin->format('Y-m-d'),
        ])
            ->with('cliente')
            ->orderBy('fecha_venta', 'desc')
            ->paginate($perPage);
    }

    /**
     * Calcular total de ventas en período.
     */
    public function totalEnPeriodo(\DateTime $inicio, \DateTime $fin): float
    {
        return (float) Venta::whereBetween('fecha_venta', [
            $inicio->format('Y-m-d'),
            $fin->format('Y-m-d'),
        ])->sum('monto_total_venta');
    }

    /**
     * Actualizar observaciones de una venta.
     */
    public function actualizarObservaciones(Venta $venta, string $observaciones): Venta
    {
        $venta->update(['observaciones' => $observaciones]);

        return $venta->fresh() ?? $venta;
    }

    /**
     * Cambiar estado de venta.
     */
    public function cambiarEstado(Venta $venta, string $nuevoEstado): Venta
    {
        $estadosValidos = ['pendiente', 'pagada', 'parcial', 'anulada'];

        if (!in_array($nuevoEstado, $estadosValidos, true)) {
            throw VentaException::estadoInvalido($nuevoEstado);
        }

        if ($nuevoEstado === 'anulada') {
            return $this->anular($venta);
        }

        $venta->update(['estado_venta' => $nuevoEstado]);

        return $venta->fresh() ?? $venta;
    }

    /**
     * Anular venta de manera atómica e idempotente bajo `lockForUpdate()`:
     * 1. Revierte salidas de inventario procesadas (restaurando stock en orden ascendente).
     * 2. Cancela cuentas por cobrar pendientes asociadas.
     * 3. Emite contra-asiento contable de reverso.
     * 4. Emite Nota de Crédito electrónica tipo `03` (sin duplicados) y la encola post-commit.
     */
    public function anular(Venta $venta, ?string $motivo = null): Venta
    {
        return DB::transaction(function () use ($venta, $motivo): Venta {
            /** @var Venta $locked */
            $locked = Venta::withoutGlobalScopes()
                ->whereKey($venta->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (strtolower((string) $locked->estado_venta) === 'anulada') {
                return $locked;
            }

            $empresaId = (int) $locked->empresa_id;
            $razon = trim((string) ($motivo ?? "Anulación de venta {$locked->numero_comprobante}"));

            // 1. Revertir inventario si existe SalidaInventario procesada para esta venta
            $salidas = SalidaInventario::withoutGlobalScopes()
                ->with(['detalles'])
                ->where('empresa_id', $empresaId)
                ->where('venta_id', $locked->id)
                ->where('eliminado', false)
                ->whereIn('estado', ['Procesada', 'procesada'])
                ->get();

            foreach ($salidas as $salida) {
                $detallesOrdenados = $salida->detalles
                    ->where('eliminado', false)
                    ->sortBy('producto_id')
                    ->values();

                if ($detallesOrdenados->isEmpty()) {
                    continue;
                }

                $entradaCompensatoria = EntradaInventario::withoutGlobalScopes()->forceCreate([
                    'empresa_id' => $empresaId,
                    'almacen_id' => $salida->almacen_id,
                    'fecha_entrada' => now(),
                    'tipo_entrada' => 'Devolucion',
                    'documento_referencia' => "ANUL-{$locked->numero_comprobante}",
                    'estado' => 'Procesada',
                    'monto_total' => $salida->monto_total ?? '0.00',
                    'observaciones' => $razon,
                    'descripcion' => "Reversión de inventario por anulación de venta #{$locked->id}",
                    'activo' => true,
                    'eliminado' => false,
                ]);

                $numLinea = 1;
                foreach ($detallesOrdenados as $detSal) {
                    $pid = (int) $detSal->producto_id;
                    $qtyStr = $this->normalizarDecimal($detSal->cantidad, 4);
                    $costoStr = $this->normalizarDecimal($detSal->costo_unitario ?? $detSal->precio_unitario ?? 0, 4);
                    $subStr = $this->bcRound(bcmul($qtyStr, $costoStr, 6), 2);

                    DetalleEntradaInventario::create([
                        'entrada_inventario_id' => $entradaCompensatoria->id,
                        'producto_id' => $pid,
                        'numero_linea' => $numLinea++,
                        'cantidad' => $this->bcRound($qtyStr, 2),
                        'costo_unitario' => $this->bcRound($costoStr, 2),
                        'subtotal' => $subStr,
                        'porcentaje_impuesto' => '0.00',
                        'monto_impuesto' => '0.00',
                        'total_linea' => $subStr,
                        'observaciones' => "Anulación venta #{$locked->id}",
                        'activo' => true,
                        'eliminado' => false,
                    ]);

                    $inv = InventarioProducto::query()
                        ->where('almacen_id', $salida->almacen_id)
                        ->where('producto_id', $pid)
                        ->lockForUpdate()
                        ->first();

                    if ($inv !== null) {
                        $nuevoStock = $this->bcRound(bcadd($this->normalizarDecimal($inv->stock_actual, 4), $qtyStr, 4), 2);
                        $inv->update(['stock_actual' => $nuevoStock]);
                    }
                }
            }

            // 2. Cancelar CuentaPorCobrar vinculada si existe
            $cuentasCobrar = CuentaPorCobrar::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('venta_id', $locked->id)
                ->where('eliminado', false)
                ->where('estado', '!=', 'Anulada')
                ->lockForUpdate()
                ->get();

            foreach ($cuentasCobrar as $cxc) {
                $cxc->update([
                    'estado' => 'Anulada',
                    'monto_pendiente' => '0.00',
                    'observaciones' => trim(((string) ($cxc->observaciones ?? '')) . " [Anulada: {$razon}]"),
                ]);
            }

            // 3. Postear contra-asiento contable si existe asiento Mayorizado de la venta
            $asientoOriginal = AsientoContable::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('origen', 'Venta')
                ->where('documento_origen_id', $locked->id)
                ->where('estado', 'Mayorizado')
                ->where('eliminado', false)
                ->first();

            if ($asientoOriginal !== null) {
                $yaReversado = AsientoContable::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('origen', 'reverso')
                    ->where('documento_origen_id', $asientoOriginal->id)
                    ->where('eliminado', false)
                    ->exists();

                if (!$yaReversado) {
                    $this->asientoContableService->reversar($asientoOriginal, $razon);
                }
            }

            // 4. Emitir Nota de Crédito electrónica tipo 03 si existe comprobante original (idempotente)
            $comprobanteOriginal = ComprobanteElectronicoFe::withoutGlobalScopes()
                ->with(['lineasDetalle.impuestos', 'lineasDetalle.descuentos', 'mediosPago'])
                ->where('empresa_id', $empresaId)
                ->where('venta_id', $locked->id)
                ->whereIn('tipo_documento', ['01', '04', '02'])
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            $ncIdParaEnviar = null;
            $certIdParaEnviar = null;

            if ($comprobanteOriginal !== null) {
                $ncExistente = FeInformacionReferencia::where('numero', $comprobanteOriginal->clave)
                    ->whereHas('comprobante', static function ($q) use ($empresaId): void {
                        $q->withoutGlobalScopes()
                            ->where('empresa_id', $empresaId)
                            ->where('tipo_documento', '03')
                            ->whereNull('deleted_at');
                    })
                    ->exists();

                if (!$ncExistente) {
                    $notaCredito = $this->crearNotaCreditoAnulacion($locked, $comprobanteOriginal, $razon);
                    $ncIdParaEnviar = (int) $notaCredito->id;

                    $certificado = FeCertificadoDigital::withoutGlobalScopes()
                        ->where('empresa_id', $empresaId)
                        ->where('activo', true)
                        ->whereNull('deleted_at')
                        ->where(static function ($q): void {
                            $q->whereNull('fecha_vencimiento')
                                ->orWhere('fecha_vencimiento', '>', now());
                        })
                        ->orderByDesc('id')
                        ->first();
                    $certIdParaEnviar = $certificado !== null ? (int) $certificado->id : null;
                }
            }

            $locked->update([
                'estado_venta' => 'anulada',
                'activo' => false,
                'eliminado' => true,
            ]);

            if ($ncIdParaEnviar !== null && $certIdParaEnviar !== null) {
                DB::afterCommit(static function () use ($ncIdParaEnviar, $certIdParaEnviar, $empresaId): void {
                    EnviarComprobanteJob::dispatch($ncIdParaEnviar, $certIdParaEnviar, $empresaId);
                });
            }

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Generar reporte PDF de ventas para un período (Regla 2 & 4 — DomPDF real).
     *
     * @param array<string, mixed> $filtros
     */
    public function generarReportePdf(int $empresaId, array $filtros = []): string
    {
        $query = Venta::withoutGlobalScopes()
            ->with('cliente')
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false);

        if (!empty($filtros['fecha_inicio'])) {
            $query->whereDate('fecha_venta', '>=', (string) $filtros['fecha_inicio']);
        }
        if (!empty($filtros['fecha_fin'])) {
            $query->whereDate('fecha_venta', '<=', (string) $filtros['fecha_fin']);
        }
        if (!empty($filtros['estado'])) {
            $query->where('estado_venta', (string) $filtros['estado']);
        }

        $ventas = $query->orderByDesc('fecha_venta')->limit(500)->get();
        $totalGeneral = '0.00';
        $rowsHtml = '';

        foreach ($ventas as $v) {
            $montoStr = $this->normalizarDecimal($v->monto_total_venta ?? 0, 2);
            $totalGeneral = bcadd($totalGeneral, $montoStr, 2);
            $clienteNombre = e((string) ($v->cliente->nombre ?? 'Consumidor Final'));
            $numero = e((string) ($v->numero_comprobante ?? $v->id));
            $fecha = e((string) $v->fecha_venta);
            $estado = e((string) ($v->estado_venta ?? 'Completada'));
            $montoFmt = number_format((float) $montoStr, 2);
            $rowsHtml .= "<tr><td>{$numero}</td><td>{$fecha}</td><td>{$clienteNombre}</td><td>{$estado}</td><td style='text-align:right'>{$montoFmt}</td></tr>";
        }

        $totalFmt = number_format((float) $totalGeneral, 2);
        $count = $ventas->count();
        $generado = now()->format('Y-m-d H:i:s');
        $html = "<!DOCTYPE html><html><head><meta charset='utf-8'><style>body{font-family:DejaVu Sans,sans-serif;font-size:12px}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{border:1px solid #ddd;padding:6px}th{background:#f4f4f4;text-align:left}</style></head><body><h2>Reporte de Ventas — Senselab ERP</h2><p>Generado: {$generado} | Total registros: {$count} | Total acumulado: {$totalFmt}</p><table><thead><tr><th>Comprobante</th><th>Fecha</th><th>Cliente</th><th>Estado</th><th>Total</th></tr></thead><tbody>{$rowsHtml}</tbody></table></body></html>";

        return \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->output();
    }

    /**
     * ===== MÉTODOS PRIVADOS HELPER =====
     */
    private function generarNumeroComprobante(int $empresaId, string $tipoComprobante): string
    {
        $prefijos = [
            'factura' => 'FAC',
            'tiquete' => 'TIQ',
            'nota_credito' => 'NC',
            'nota_debito' => 'ND',
        ];

        $prefijo = $prefijos[$tipoComprobante] ?? 'DOC';

        $ultimaVenta = Venta::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('tipo_comprobante', $tipoComprobante)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        $numero = $ultimaVenta !== null ? (int) substr((string) $ultimaVenta->numero_comprobante, -8) + 1 : 1;

        return $prefijo . '-' . str_pad((string) $numero, 8, '0', STR_PAD_LEFT);
    }

    private function validarSucursal(int $sucursalId, int $empresaId): Sucursal
    {
        return Sucursal::withoutGlobalScopes()
            ->where('id', $sucursalId)
            ->where('empresa_id', $empresaId)
            ->firstOrFail();
    }

    private function validarCliente(int $clienteId, int $empresaId): Cliente
    {
        return Cliente::withoutGlobalScopes()
            ->where('id', $clienteId)
            ->where('empresa_id', $empresaId)
            ->firstOrFail();
    }

    private function validarUsuario(int $usuarioId, int $empresaId): Usuario
    {
        $usuario = Usuario::withoutGlobalScopes()
            ->where('id', $usuarioId)
            ->where('empresa_id', $empresaId)
            ->first();

        if (!$usuario) {
            throw new AccessDeniedHttpException('Usuario no pertenece a la empresa');
        }

        return $usuario;
    }

    private function validarAlmacen(int $almacenId, int $empresaId): Almacen
    {
        return Almacen::withoutGlobalScopes()
            ->where('id', $almacenId)
            ->where('empresa_id', $empresaId)
            ->firstOrFail();
    }

    /**
     * @param array<int, mixed> $productoIds
     * @return Collection<int, Producto>
     */
    private function validarProductos(array $productoIds, int $empresaId): Collection
    {
        if (empty($productoIds)) {
            throw ValidationException::withMessages([
                'detalles' => ['Debe incluir al menos un producto'],
            ]);
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $productoIds)));
        $productos = Producto::withoutGlobalScopes()
            ->with(['cabys'])
            ->whereIn('id', $uniqueIds)
            ->where('empresa_id', $empresaId)
            ->get()
            ->keyBy('id');

        if ($productos->count() !== count($uniqueIds)) {
            throw new AccessDeniedHttpException('Uno o más productos no pertenecen a empresa');
        }

        return $productos;
    }

    /**
     * Procesar detalles de venta en bcmath, descontar inventario bloqueado y crear `SalidaInventario`.
     *
     * @param array<int, mixed> $detalles
     * @param Collection<int, Producto> $productos
     * @param array<int, InventarioProducto> $inventariosBloqueados
     * @return array{
     *     subtotal: string,
     *     descuentos: string,
     *     impuestos: string,
     *     mercancias_gravadas: string,
     *     mercancias_exentas: string,
     *     lineas_fe: list<array<string, mixed>>,
     *     bajo_stock: list<array<string, mixed>>
     * }
     */
    private function procesarDetallesYStock(
        Venta $venta,
        array $detalles,
        Collection $productos,
        ?Almacen $almacen,
        array $inventariosBloqueados
    ): array {
        $subtotal = '0.00';
        $descuentos = '0.00';
        $impuestos = '0.00';
        $mercanciasGravadas = '0.00';
        $mercanciasExentas = '0.00';
        $lineasFe = [];
        $bajoStock = [];
        $costoTotalSalida = '0.00';

        $salidaInventario = null;
        if ($almacen !== null) {
            $salidaInventario = SalidaInventario::withoutGlobalScopes()->forceCreate([
                'empresa_id' => $venta->empresa_id,
                'almacen_id' => $almacen->id,
                'cliente_id' => $venta->cliente_id,
                'venta_id' => $venta->id,
                'fecha_salida' => $venta->fecha_venta ?? now(),
                'tipo_salida' => 'Venta',
                'documento_referencia' => $venta->numero_comprobante,
                'estado' => 'Procesada',
                'monto_total' => '0.00',
                'observaciones' => "Salida automática por venta {$venta->numero_comprobante}",
                'activo' => true,
                'eliminado' => false,
            ]);
        }

        /** @var array<int, string> $descontadoPorProducto */
        $descontadoPorProducto = [];

        foreach ($detalles as $index => $detalle) {
            $productoId = (int) $detalle['producto_id'];
            /** @var Producto $producto */
            $producto = $productos->get($productoId);

            $cantidadStr = $this->normalizarDecimal($detalle['cantidad'], 3);
            $precioUnitarioStr = $this->normalizarDecimal($detalle['precio_unitario'], 5);
            $montoDescuentoStr = $this->normalizarDecimal($detalle['descuento'] ?? 0, 5);
            $tasaImpuestoStr = $this->normalizarDecimal($detalle['porcentaje_impuesto'] ?? 0, 2);

            $subtotalLinea5 = bcmul($cantidadStr, $precioUnitarioStr, 5);
            $subtotalConDescuento5 = bcsub($subtotalLinea5, $montoDescuentoStr, 5);
            if (bccomp($subtotalConDescuento5, '0.00000', 5) < 0) {
                $subtotalConDescuento5 = '0.00000';
            }

            $impuestoLinea5 = bcdiv(bcmul($subtotalConDescuento5, $tasaImpuestoStr, 7), '100', 5);
            $totalLinea5 = bcadd($subtotalConDescuento5, $impuestoLinea5, 5);

            $subtotalLinea2 = $this->bcRound($subtotalLinea5, 2);
            $montoDescuento2 = $this->bcRound($montoDescuentoStr, 2);
            $subtotalConDescuento2 = $this->bcRound($subtotalConDescuento5, 2);
            $impuestoLinea2 = $this->bcRound($impuestoLinea5, 2);
            $totalLinea2 = bcadd($subtotalConDescuento2, $impuestoLinea2, 2);

            $porcentajeDescuento = bccomp($subtotalLinea5, '0.00000', 5) > 0
                ? $this->bcRound(bcdiv(bcmul($montoDescuentoStr, '100', 7), $subtotalLinea5, 5), 2)
                : '0.00';

            $subtotal = bcadd($subtotal, $subtotalLinea2, 2);
            $descuentos = bcadd($descuentos, $montoDescuento2, 2);
            $impuestos = bcadd($impuestos, $impuestoLinea2, 2);

            if (bccomp($tasaImpuestoStr, '0.00', 2) > 0) {
                $mercanciasGravadas = bcadd($mercanciasGravadas, $subtotalLinea2, 2);
            } else {
                $mercanciasExentas = bcadd($mercanciasExentas, $subtotalLinea2, 2);
            }

            DetalleVenta::create([
                'venta_id' => $venta->id,
                'producto_id' => $producto->id,
                'numero_linea' => $index + 1,
                'cantidad' => $this->bcRound($cantidadStr, 2),
                'precio_unitario' => $this->bcRound($precioUnitarioStr, 2),
                'subtotal_linea' => $subtotalLinea2,
                'porcentaje_descuento' => $porcentajeDescuento,
                'monto_descuento' => $montoDescuento2,
                'subtotal_con_descuento' => $subtotalConDescuento2,
                'tasa_impuesto' => $tasaImpuestoStr,
                'monto_impuesto' => $impuestoLinea2,
                'total_linea' => $totalLinea2,
                'detalle_adicional' => $detalle['descripcion'] ?? null,
            ]);

            $cabysCode = $producto->cabys !== null && preg_match('/^\d{13}$/', (string) $producto->cabys->codigo) === 1
                ? (string) $producto->cabys->codigo
                : '8314100000000';

            $lineasFe[] = [
                'numero_linea' => $index + 1,
                'codigo' => (string) ($producto->codigo ?? ('PROD-' . $producto->id)),
                'codigo_cabys' => $cabysCode,
                'cantidad' => $cantidadStr,
                'unidad_medida' => 'Unid',
                'detalle' => (string) ($detalle['descripcion'] ?? $producto->nombre),
                'precio_unitario' => $precioUnitarioStr,
                'monto_total' => $subtotalLinea5,
                'monto_descuento' => $montoDescuentoStr,
                'subtotal' => $subtotalConDescuento5,
                'impuesto_tarifa' => $tasaImpuestoStr,
                'impuesto_monto' => $impuestoLinea5,
                'monto_total_linea' => $totalLinea5,
            ];

            if ($salidaInventario !== null && isset($inventariosBloqueados[$productoId])) {
                $inv = $inventariosBloqueados[$productoId];
                $costoUnitStr = $this->normalizarDecimal($inv->costo_promedio ?? $producto->precio_compra ?? 0, 4);
                $subCosto2 = $this->bcRound(bcmul($cantidadStr, $costoUnitStr, 6), 2);
                $costoTotalSalida = bcadd($costoTotalSalida, $subCosto2, 2);

                DetalleSalidaInventario::create([
                    'salida_inventario_id' => $salidaInventario->id,
                    'producto_id' => $productoId,
                    'numero_linea' => $index + 1,
                    'cantidad' => $this->bcRound($cantidadStr, 2),
                    'costo_unitario' => $this->bcRound($costoUnitStr, 2),
                    'precio_unitario' => $this->bcRound($precioUnitarioStr, 2),
                    'subtotal' => $subCosto2,
                    'total_linea' => $subCosto2,
                    'activo' => true,
                    'eliminado' => false,
                ]);

                $descontadoPorProducto[$productoId] = bcadd(
                    $descontadoPorProducto[$productoId] ?? '0.0000',
                    $this->normalizarDecimal($cantidadStr, 4),
                    4
                );
            }
        }

        if ($salidaInventario !== null) {
            foreach ($descontadoPorProducto as $productoId => $qtyTotalStr) {
                $inv = $inventariosBloqueados[$productoId];
                $nuevoStock = $this->bcRound(bcsub($this->normalizarDecimal($inv->stock_actual, 4), $qtyTotalStr, 4), 2);
                $inv->update(['stock_actual' => $nuevoStock]);

                /** @var Producto $prod */
                $prod = $productos->get($productoId);
                $stockMin = $this->normalizarDecimal($prod->stock_minimo ?? 0, 2);
                if (bccomp($stockMin, '0.00', 2) > 0 && bccomp($nuevoStock, $stockMin, 2) <= 0) {
                    $bajoStock[] = [
                        'producto_id' => $prod->id,
                        'nombre' => $prod->nombre,
                        'codigo' => $prod->codigo,
                        'stock_actual' => (float) $nuevoStock,
                        'stock_minimo' => (float) $stockMin,
                        'almacen_id' => $almacen->id,
                    ];
                }
            }

            $salidaInventario->update(['monto_total' => $costoTotalSalida]);
        }

        return [
            'subtotal' => $subtotal,
            'descuentos' => $descuentos,
            'impuestos' => $impuestos,
            'mercancias_gravadas' => $mercanciasGravadas,
            'mercancias_exentas' => $mercanciasExentas,
            'lineas_fe' => $lineasFe,
            'bajo_stock' => $bajoStock,
        ];
    }

    /**
     * Genera y mayoriza asiento contable de venta si la empresa posee catálogo de cuentas configurado.
     */
    private function generarAsientoVenta(
        Venta $venta,
        string $subtotalNeto,
        string $impuestos,
        string $totalVenta,
        bool $esCredito
    ): ?AsientoContable {
        if (bccomp($totalVenta, '0.00', 2) <= 0) {
            return null;
        }

        $empresaId = (int) $venta->empresa_id;

        $cuentaDebe = CuentaContable::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->where('activo', true)
            ->where('permite_movimientos', true)
            ->where(static function ($q) use ($esCredito): void {
                if ($esCredito) {
                    $q->where('codigo', 'like', '1.1.02%')
                        ->orWhere('codigo', 'like', '1102%')
                        ->orWhereRaw('LOWER(nombre) LIKE ?', ['%por cobrar%'])
                        ->orWhereRaw('LOWER(nombre) LIKE ?', ['%clientes%']);
                } else {
                    $q->where('codigo', 'like', '1.1.01%')
                        ->orWhere('codigo', 'like', '1101%')
                        ->orWhereRaw('LOWER(nombre) LIKE ?', ['%caja%'])
                        ->orWhereRaw('LOWER(nombre) LIKE ?', ['%banco%']);
                }
            })
            ->first();

        $cuentaIngresos = CuentaContable::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->where('activo', true)
            ->where('permite_movimientos', true)
            ->where(static function ($q): void {
                $q->where('codigo', 'like', '4.1%')
                    ->orWhere('codigo', 'like', '41%')
                    ->orWhereRaw('LOWER(nombre) LIKE ?', ['%ingreso%'])
                    ->orWhereRaw('LOWER(nombre) LIKE ?', ['%ventas%']);
            })
            ->first();

        if ($cuentaDebe === null || $cuentaIngresos === null) {
            return null;
        }

        $detalles = [
            [
                'cuenta_contable_id' => $cuentaDebe->id,
                'debe' => $totalVenta,
                'haber' => '0.00',
                'descripcion' => ($esCredito ? 'Cuenta por cobrar' : 'Cobro') . " venta {$venta->numero_comprobante}",
            ],
        ];

        $tieneIva = bccomp($impuestos, '0.00', 2) > 0;
        if ($tieneIva) {
            $cuentaIvaDebito = CuentaContable::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('eliminado', false)
                ->where('activo', true)
                ->where('permite_movimientos', true)
                ->where(static function ($q): void {
                    $q->where('codigo', 'like', '2.1.05%')
                        ->orWhere('codigo', 'like', '2105%')
                        ->orWhereRaw('LOWER(nombre) LIKE ?', ['%iva%'])
                        ->orWhereRaw('LOWER(nombre) LIKE ?', ['%impuesto%']);
                })
                ->first();

            if ($cuentaIvaDebito === null) {
                return null;
            }

            $detalles[] = [
                'cuenta_contable_id' => $cuentaIngresos->id,
                'debe' => '0.00',
                'haber' => $subtotalNeto,
                'descripcion' => "Ingreso neto venta {$venta->numero_comprobante}",
            ];
            $detalles[] = [
                'cuenta_contable_id' => $cuentaIvaDebito->id,
                'debe' => '0.00',
                'haber' => $impuestos,
                'descripcion' => "IVA débito fiscal venta {$venta->numero_comprobante}",
            ];
        } else {
            $detalles[] = [
                'cuenta_contable_id' => $cuentaIngresos->id,
                'debe' => '0.00',
                'haber' => $totalVenta,
                'descripcion' => "Ingreso venta {$venta->numero_comprobante}",
            ];
        }

        $rawFecha = $venta->getRawOriginal('fecha_venta');
        $fechaStr = $rawFecha !== null ? Carbon::parse((string) $rawFecha)->toDateString() : now()->toDateString();

        $asiento = $this->asientoContableService->crear([
            'empresa_id' => $empresaId,
            'fecha_asiento' => $fechaStr,
            'tipo_asiento' => 'Automático',
            'origen' => 'Venta',
            'documento_origen_id' => $venta->id,
            'concepto' => "Registro contable de venta {$venta->numero_comprobante}",
            'usuario_id' => $venta->usuario_id,
            'activo' => true,
            'detalles' => $detalles,
        ]);

        return $this->asientoContableService->mayorizar($asiento);
    }

    /**
     * Emite Nota de Crédito electrónica tipo `03` referenciando la clave de 50 dígitos original.
     */
    private function crearNotaCreditoAnulacion(
        Venta $venta,
        ComprobanteElectronicoFe $original,
        string $razon
    ): ComprobanteElectronicoFe {
        $empresaId = (int) $venta->empresa_id;
        /** @var Empresa $empresa */
        $empresa = Empresa::findOrFail($empresaId);
        $identificacionDgt = preg_replace('/\D/', '', (string) ($empresa->num_identificacion_dgt ?? '')) ?? '';
        if ($identificacionDgt === '') {
            throw new VentaException('La empresa no tiene identificación DGT configurada para emitir la Nota de Crédito.', 422);
        }

        $fechaEmision = Carbon::now();
        $consecutivoData = $this->consecutivoFeService->obtenerSiguiente($empresaId, [
            'tipo_comprobante' => '03',
            'sucursal_id' => $venta->sucursal_id,
            'auto_crear' => true,
        ]);
        $consecutivo = (string) $consecutivoData['consecutivo_completo'];
        $clave = (new ClaveNumericaGenerator())->generar($fechaEmision, $identificacionDgt, $consecutivo, '1');

        $notaCredito = ComprobanteElectronicoFe::withoutGlobalScopes()->forceCreate([
            'empresa_id' => $empresaId,
            'venta_id' => $venta->id,
            'tipo_documento' => '03',
            'clave' => $clave,
            'consecutivo' => $consecutivo,
            'fecha_emision' => $fechaEmision,
            'condicion_venta' => $original->condicion_venta ?? '01',
            'plazo_credito' => $original->plazo_credito,
            'medio_pago' => $original->medio_pago ?? '01',
            'receptor_nombre' => $original->receptor_nombre,
            'receptor_tipo_identificacion' => $original->receptor_tipo_identificacion,
            'receptor_numero_identificacion' => $original->receptor_numero_identificacion,
            'receptor_email' => $original->receptor_email,
            'moneda' => $original->moneda ?? 'CRC',
            'tipo_cambio' => $original->tipo_cambio ?? '1.00000',
            'total_servicios_gravados' => $original->total_servicios_gravados,
            'total_servicios_exentos' => $original->total_servicios_exentos,
            'total_mercancias_gravadas' => $original->total_mercancias_gravadas,
            'total_mercancias_exentas' => $original->total_mercancias_exentas,
            'total_gravado' => $original->total_gravado,
            'total_exento' => $original->total_exento,
            'total_venta' => $original->total_venta,
            'total_descuentos' => $original->total_descuentos,
            'total_venta_neta' => $original->total_venta_neta,
            'total_impuesto' => $original->total_impuesto,
            'total_comprobante' => $original->total_comprobante,
            'estado' => 'pendiente',
            'situacion' => '1',
        ]);

        foreach ($original->lineasDetalle as $lineaOrig) {
            $nuevaLinea = FeLineaDetalle::create([
                'comprobante_id' => $notaCredito->id,
                'numero_linea' => $lineaOrig->numero_linea,
                'codigo' => $lineaOrig->codigo,
                'codigo_cabys' => $lineaOrig->codigo_cabys,
                'cantidad' => $lineaOrig->cantidad,
                'unidad_medida' => $lineaOrig->unidad_medida,
                'detalle' => $lineaOrig->detalle,
                'precio_unitario' => $lineaOrig->precio_unitario,
                'monto_total' => $lineaOrig->monto_total,
                'monto_descuento' => $lineaOrig->monto_descuento,
                'naturaleza_descuento' => $lineaOrig->naturaleza_descuento,
                'subtotal' => $lineaOrig->subtotal,
                'impuesto_codigo' => $lineaOrig->impuesto_codigo,
                'impuesto_codigo_tarifa' => $lineaOrig->impuesto_codigo_tarifa,
                'impuesto_tarifa' => $lineaOrig->impuesto_tarifa,
                'impuesto_monto' => $lineaOrig->impuesto_monto,
                'monto_total_linea' => $lineaOrig->monto_total_linea,
            ]);

            foreach ($lineaOrig->impuestos as $imp) {
                FeLineaImpuesto::create([
                    'linea_detalle_id' => $nuevaLinea->id,
                    'codigo' => $imp->codigo,
                    'codigo_tarifa' => $imp->codigo_tarifa,
                    'tarifa' => $imp->tarifa,
                    'monto' => $imp->monto,
                ]);
            }
        }

        foreach ($original->mediosPago as $mp) {
            FeMedioPago::create([
                'comprobante_id' => $notaCredito->id,
                'tipo_medio_pago' => $mp->tipo_medio_pago,
                'total_medio_pago' => $mp->total_medio_pago,
            ]);
        }

        FeInformacionReferencia::create([
            'comprobante_id' => $notaCredito->id,
            'tipo_doc' => $original->tipo_documento,
            'numero' => $original->clave,
            'fecha_emision' => $original->fecha_emision,
            'codigo' => '01',
            'razon' => substr($razon, 0, 180),
        ]);

        return $notaCredito;
    }

    private function esVentaCredito(VentaCreateDTO $dto): bool
    {
        if (($dto->plazo_credito_dias ?? 0) > 0) {
            return true;
        }

        $tipo = strtolower(trim((string) ($dto->tipo_pago ?? '')));

        return in_array($tipo, ['credito', 'crédito'], true);
    }

    private function resolverMedioPagoDgt(?int $formaPagoId): string
    {
        if ($formaPagoId === null) {
            return '01';
        }

        $formaPago = \App\Models\FormaPago::find($formaPagoId);
        if ($formaPago === null) {
            return '01';
        }
        $codigo = trim((string) ($formaPago->codigo_dgt ?? '01'));

        return in_array($codigo, ['01', '02', '03', '04', '05', '06', '99'], true) ? $codigo : '01';
    }

    private function resolverCodigoTarifaIva(string $tarifa): string
    {
        return match ($tarifa) {
            '0.00' => '01',
            '1.00' => '02',
            '2.00' => '03',
            '4.00' => '04',
            '8.00' => '07',
            default => '08',
        };
    }

    private function normalizarDecimal(mixed $valor, int $scale = 2): string
    {
        if (is_string($valor) && is_numeric(trim($valor))) {
            return bcadd(trim($valor), '0', $scale);
        }

        return number_format((float) $valor, $scale, '.', '');
    }

    private function bcRound(string $number, int $precision = 2): string
    {
        $neg = str_starts_with($number, '-');
        $abs = $neg ? substr($number, 1) : $number;
        $half = '0.' . str_repeat('0', $precision) . '5';
        $rounded = bcadd($abs, $half, $precision);

        return ($neg && bccomp($rounded, '0.' . str_repeat('0', $precision), $precision) > 0)
            ? '-' . $rounded
            : $rounded;
    }
}
