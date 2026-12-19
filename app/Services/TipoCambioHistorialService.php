<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\TipoCambioHistorial;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class TipoCambioHistorialService
{
    /**
     * @param array<string, mixed> $data
     */
    public function crear(array $data): TipoCambioHistorial
    {
        return DB::transaction(static function () use ($data): TipoCambioHistorial {
            $existe = TipoCambioHistorial::where('fecha', $data['fecha'])
                ->where('moneda_origen', $data['moneda_origen'])
                ->where('moneda_destino', $data['moneda_destino'])
                ->exists();

            if ($existe) {
                throw new BusinessException('Ya existe un tipo de cambio para esta fecha y monedas');
            }

            return TipoCambioHistorial::create($data);
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizar(TipoCambioHistorial $tipoCambio, array $data): TipoCambioHistorial
    {
        return DB::transaction(static function () use ($tipoCambio, $data): TipoCambioHistorial {
            $tipoCambio->update($data);

            return $tipoCambio->fresh() ?? $tipoCambio;
        });
    }

    public function eliminar(TipoCambioHistorial $tipoCambio): bool
    {
        return DB::transaction(static function () use ($tipoCambio): bool {
            return (bool) $tipoCambio->delete();
        });
    }

    public function porFecha(string $fecha, string $monedaOrigen, string $monedaDestino): ?TipoCambioHistorial
    {
        return TipoCambioHistorial::where('fecha', $fecha)
            ->where('moneda_origen', $monedaOrigen)
            ->where('moneda_destino', $monedaDestino)
            ->first();
    }

    public function vigente(string $monedaOrigen = 'USD', string $monedaDestino = 'CRC', ?string $fecha = null): ?TipoCambioHistorial
    {
        $query = TipoCambioHistorial::query()
            ->where('moneda_origen', strtoupper(trim($monedaOrigen)))
            ->where('moneda_destino', strtoupper(trim($monedaDestino)));

        if ($fecha !== null && $fecha !== '') {
            $query->whereDate('fecha', '<=', $fecha);
        }

        return $query->orderByDesc('fecha')->orderByDesc('id')->first();
    }

    /**
     * Convierte un monto utilizando bcmath para precisión financiera exacta.
     *
     * @return array<string, mixed>
     */
    public function convertir(
        string $monto,
        string $monedaOrigen,
        string $monedaDestino,
        string $tipoTasa = 'venta',
        ?string $fecha = null
    ): array {
        $origen = strtoupper(trim($monedaOrigen));
        $destino = strtoupper(trim($monedaDestino));

        if ($origen === $destino) {
            return [
                'monto_original' => round((float) $monto, 2),
                'moneda_origen' => $origen,
                'moneda_destino' => $destino,
                'tasa_aplicada' => 1.0,
                'tipo_tasa' => $tipoTasa,
                'monto_convertido' => round((float) $monto, 2),
                'fecha_tasa' => $fecha ?? now()->toDateString(),
            ];
        }

        $registro = $this->vigente($origen, $destino, $fecha);
        $invertido = false;

        if (!$registro) {
            $registro = $this->vigente($destino, $origen, $fecha);
            $invertido = $registro !== null;
        }

        if (!$registro) {
            throw new BusinessException("No existe tipo de cambio registrado para {$origen}/{$destino}");
        }

        $montoBc = \App\Support\Money\BcMath::decimal($monto, 6);
        $tasaStr = \App\Support\Money\BcMath::decimal(
            $tipoTasa === 'compra' ? $registro->tasa_compra : $registro->tasa_venta,
            6
        );

        if (bccomp($tasaStr, '0', 6) <= 0) {
            throw new BusinessException('La tasa de cambio registrada debe ser mayor a cero');
        }

        $convertidoStr = $invertido
            ? bcdiv($montoBc, $tasaStr, 6)
            : bcmul($montoBc, $tasaStr, 6);

        return [
            'monto_original' => round((float) $monto, 2),
            'moneda_origen' => $origen,
            'moneda_destino' => $destino,
            'tasa_aplicada' => (float) $tasaStr,
            'tipo_tasa' => $tipoTasa,
            'invertido' => $invertido,
            'monto_convertido' => round((float) $convertidoStr, 2),
            'fecha_tasa' => $registro->fecha->toDateString(),
            'fuente' => $registro->fuente,
        ];
    }

    /**
     * @return Collection<int, TipoCambioHistorial>
     */
    public function porMoneda(string $monedaOrigen = 'USD', string $monedaDestino = 'CRC', int $limite = 30): Collection
    {
        return TipoCambioHistorial::query()
            ->where('moneda_origen', strtoupper(trim($monedaOrigen)))
            ->where('moneda_destino', strtoupper(trim($monedaDestino)))
            ->orderByDesc('fecha')
            ->limit(max(1, min(365, $limite)))
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function tendencia(string $monedaOrigen = 'USD', string $monedaDestino = 'CRC', int $dias = 30): array
    {
        $desde = now()->subDays(max(1, min(365, $dias)))->toDateString();

        $registros = TipoCambioHistorial::query()
            ->where('moneda_origen', strtoupper(trim($monedaOrigen)))
            ->where('moneda_destino', strtoupper(trim($monedaDestino)))
            ->whereDate('fecha', '>=', $desde)
            ->orderBy('fecha')
            ->get();

        $primero = $registros->first();
        $ultimo = $registros->last();
        $variacionVenta = ($primero && $ultimo)
            ? round((float) $ultimo->tasa_venta - (float) $primero->tasa_venta, 5)
            : 0.0;

        return [
            'moneda_origen' => strtoupper(trim($monedaOrigen)),
            'moneda_destino' => strtoupper(trim($monedaDestino)),
            'dias' => $dias,
            'total_registros' => $registros->count(),
            'tasa_venta_inicial' => $primero ? (float) $primero->tasa_venta : null,
            'tasa_venta_actual' => $ultimo ? (float) $ultimo->tasa_venta : null,
            'variacion_venta' => $variacionVenta,
            'direccion' => $variacionVenta > 0 ? 'alza' : ($variacionVenta < 0 ? 'baja' : 'estable'),
            'serie' => $registros,
        ];
    }
}
