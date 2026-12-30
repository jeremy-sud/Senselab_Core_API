<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\AsientoContable;
use App\Models\CuentaContable;
use App\Models\Venta;
use App\Services\AsientoContableService;
use Carbon\Carbon;

/**
 * Generador y reversor de asientos contables automáticos para ventas (FASE 61.2).
 */
class VentaAccountingRecorder
{
    public function __construct(
        private readonly AsientoContableService $asientoContableService = new AsientoContableService(),
    ) {
    }

    /**
     * Genera y mayoriza asiento contable de venta si la empresa posee catálogo de cuentas configurado.
     *
     * @param numeric-string $subtotalNeto
     * @param numeric-string $impuestos
     * @param numeric-string $totalVenta
     */
    public function generarAsientoVenta(
        Venta $venta,
        string $subtotalNeto,
        string $impuestos,
        string $totalVenta,
        bool $esCredito,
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
     * Postea contra-asiento contable de reverso de forma idempotente para una venta anulada.
     */
    public function reversarAsientoVenta(Venta $venta, string $razon): void
    {
        $empresaId = (int) $venta->empresa_id;

        $asientoOriginal = AsientoContable::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('origen', 'Venta')
            ->where('documento_origen_id', $venta->id)
            ->where('estado', 'Mayorizado')
            ->where('eliminado', false)
            ->first();

        if ($asientoOriginal === null) {
            return;
        }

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
}
