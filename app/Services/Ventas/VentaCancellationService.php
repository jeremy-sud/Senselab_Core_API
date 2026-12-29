<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Jobs\Hacienda\EnviarComprobanteJob;
use App\Models\CuentaPorCobrar;
use App\Models\DetalleEntradaInventario;
use App\Models\EntradaInventario;
use App\Models\InventarioProducto;
use App\Models\SalidaInventario;
use App\Models\Venta;
use App\Support\Money\BcMath;
use Illuminate\Support\Facades\DB;

/**
 * Servicio atómico e idempotente de anulación de ventas (FASE 61.2).
 *
 * Revierte salidas de inventario, cancela CxC pendientes, postea contra-asiento contable
 * y emite Nota de Crédito electrónica tipo `03` encolada post-commit.
 */
class VentaCancellationService
{
    public function __construct(
        private readonly VentaAccountingRecorder $accountingRecorder = new VentaAccountingRecorder(),
        private readonly VentaElectronicInvoiceOrchestrator $electronicInvoiceOrchestrator = new VentaElectronicInvoiceOrchestrator(),
    ) {
    }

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

            $this->revertirSalidasInventario($locked, $empresaId, $razon);
            $this->cancelarCuentasPorCobrar($locked, $empresaId, $razon);
            $this->accountingRecorder->reversarAsientoVenta($locked, $razon);

            $notaCreditoResult = $this->electronicInvoiceOrchestrator->emitirNotaCreditoAnulacionSiCorresponde($locked, $razon);
            $ncIdParaEnviar = $notaCreditoResult['nc_id'];
            $certIdParaEnviar = $notaCreditoResult['cert_id'];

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

    private function revertirSalidasInventario(Venta $locked, int $empresaId, string $razon): void
    {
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
                $qtyStr = BcMath::decimal($detSal->cantidad, 4);
                $costoStr = BcMath::decimal($detSal->costo_unitario ?? $detSal->precio_unitario ?? 0, 4);
                $subStr = BcMath::round(bcmul($qtyStr, $costoStr, 6), 2);

                DetalleEntradaInventario::create([
                    'entrada_inventario_id' => $entradaCompensatoria->id,
                    'producto_id' => $pid,
                    'numero_linea' => $numLinea++,
                    'cantidad' => BcMath::round($qtyStr, 2),
                    'costo_unitario' => BcMath::round($costoStr, 2),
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
                    $nuevoStock = BcMath::round(bcadd(BcMath::decimal($inv->stock_actual, 4), $qtyStr, 4), 2);
                    $inv->update(['stock_actual' => $nuevoStock]);
                }
            }
        }
    }

    private function cancelarCuentasPorCobrar(Venta $locked, int $empresaId, string $razon): void
    {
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
    }
}
