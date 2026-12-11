<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\ConciliacionBancaria;
use App\Models\CuentaBancaria;
use App\Models\MovimientoBancario;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de Conciliación Bancaria SINPE / ACH (BNCR, BCR, BAC — FASE 26.4).
 *
 * Implementa importación deduplicada de extractos CSV bancarios costarricenses y
 * algoritmo de coincidencia 1:1 por comprobante SINPE/ACH + monto exacto y ventana de fecha.
 */
class ConciliacionBancariaService
{
    /**
     * Lista historial de conciliaciones bancarias de la empresa.
     *
     * @return LengthAwarePaginator<int, ConciliacionBancaria>
     */
    public function listar(int $empresaId, ?int $cuentaBancariaId = null, int $perPage = 15): LengthAwarePaginator
    {
        return ConciliacionBancaria::withoutGlobalScopes()
            ->with(['cuentaBancaria:id,banco,iban,moneda,saldo_actual'])
            ->where('empresa_id', $empresaId)
            ->when($cuentaBancariaId !== null, static fn ($q) => $q->where('cuenta_bancaria_id', $cuentaBancariaId))
            ->orderByDesc('created_at')
            ->paginate(min(max($perPage, 1), 100));
    }

    /**
     * Obtiene una conciliación específica verificando aislamiento por empresa.
     */
    public function obtener(int $empresaId, int $conciliacionId): ConciliacionBancaria
    {
        return ConciliacionBancaria::withoutGlobalScopes()
            ->with(['cuentaBancaria:id,banco,iban,moneda,saldo_actual', 'usuario:id,nombre,apellidos,email'])
            ->where('empresa_id', $empresaId)
            ->findOrFail($conciliacionId);
    }

    /**
     * Lista movimientos bancarios pendientes de conciliar para una cuenta del tenant.
     *
     * @return list<MovimientoBancario>
     */
    public function pendientes(int $empresaId, int $cuentaBancariaId): array
    {
        $this->obtenerCuentaDelTenant($empresaId, $cuentaBancariaId);

        return array_values(MovimientoBancario::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('cuenta_bancaria_id', $cuentaBancariaId)
            ->where('eliminado', false)
            ->where('conciliado', false)
            ->orderByDesc('fecha_movimiento')
            ->get()
            ->all());
    }

    /**
     * Importa líneas desde un extracto CSV (BNCR, BCR, BAC o genérico SINPE/ACH)
     * hacia `movimientos_bancarios` evitando duplicados por referencia + fecha + monto.
     *
     * @return array{banco: string, total_leidas: int, importadas: int, duplicadas: int, movimientos: list<MovimientoBancario>}
     */
    public function importarExtractoCsv(
        int $empresaId,
        int $cuentaBancariaId,
        string $banco,
        string $csvContent
    ): array {
        $this->obtenerCuentaDelTenant($empresaId, $cuentaBancariaId);
        $lineas = $this->parsearExtractoCsv($csvContent, strtoupper($banco));

        $importadas = [];
        $duplicadas = 0;

        DB::transaction(function () use ($empresaId, $cuentaBancariaId, $lineas, &$importadas, &$duplicadas): void {
            foreach ($lineas as $linea) {
                $existe = MovimientoBancario::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('cuenta_bancaria_id', $cuentaBancariaId)
                    ->where('eliminado', false)
                    ->whereDate('fecha_movimiento', $linea['fecha'])
                    ->where('monto', $linea['monto'])
                    ->when($linea['referencia'] !== '', static fn ($q) => $q->where('numero_referencia', $linea['referencia']))
                    ->exists();

                if ($existe) {
                    $duplicadas++;
                    continue;
                }

                $importadas[] = MovimientoBancario::withoutGlobalScopes()->forceCreate([
                    'empresa_id' => $empresaId,
                    'cuenta_bancaria_id' => $cuentaBancariaId,
                    'fecha_movimiento' => $linea['fecha'],
                    'fecha_valor' => $linea['fecha'],
                    'tipo_movimiento' => $linea['tipo_movimiento'],
                    'numero_referencia' => $linea['referencia'] !== '' ? substr($linea['referencia'], 0, 50) : null,
                    'descripcion' => substr($linea['descripcion'], 0, 255),
                    'monto' => $linea['monto'],
                    'conciliado' => false,
                    'eliminado' => false,
                ]);
            }
        });

        return [
            'banco' => strtoupper($banco),
            'total_leidas' => count($lineas),
            'importadas' => count($importadas),
            'duplicadas' => $duplicadas,
            'movimientos' => $importadas,
        ];
    }

    /**
     * Ejecuta el algoritmo de conciliación 1:1 (SINPE / ACH) comparando las líneas del
     * extracto bancario contra los movimientos registrados en libros (`movimientos_bancarios`).
     *
     * @param list<array<string, mixed>>|null $movimientosExtracto
     * @return array<string, mixed>
     */
    public function ejecutarConciliacion(
        int $empresaId,
        int $cuentaBancariaId,
        string $banco,
        ?string $csvContent,
        ?array $movimientosExtracto,
        float $saldoBanco,
        string $periodoInicio,
        string $periodoFin,
        ?int $usuarioId = null,
        float $toleranciaMonto = 0.01
    ): array {
        $cuenta = $this->obtenerCuentaDelTenant($empresaId, $cuentaBancariaId);
        $bancoNorm = strtoupper(trim($banco));

        $lineasExtracto = $movimientosExtracto !== null
            ? $this->normalizarLineasExternas($movimientosExtracto)
            : $this->parsearExtractoCsv((string) $csvContent, $bancoNorm);

        $ventanaInicio = Carbon::parse($periodoInicio)->subDays(3)->toDateString();
        $ventanaFin = Carbon::parse($periodoFin)->addDays(3)->toDateString();

        return DB::transaction(function () use (
            $empresaId,
            $cuenta,
            $bancoNorm,
            $lineasExtracto,
            $saldoBanco,
            $periodoInicio,
            $periodoFin,
            $ventanaInicio,
            $ventanaFin,
            $usuarioId,
            $toleranciaMonto
        ): array {
            $candidatosLibros = MovimientoBancario::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('cuenta_bancaria_id', $cuenta->id)
                ->where('eliminado', false)
                ->where('conciliado', false)
                ->whereBetween('fecha_movimiento', [$ventanaInicio, $ventanaFin])
                ->orderBy('fecha_movimiento')
                ->get();

            /** @var array<int, MovimientoBancario> $disponibles */
            $disponibles = [];
            foreach ($candidatosLibros as $mov) {
                $disponibles[(int) $mov->id] = $mov;
            }

            $emparejados = [];
            $pendientesExtracto = [];
            $indicesPendientes = [];

            // PASADA 1: Match 1:1 exacto por comprobante/referencia SINPE-ACH + monto
            foreach ($lineasExtracto as $idx => $linea) {
                $refExtracto = $this->normalizarReferencia($linea['referencia']);
                $matchId = null;

                if ($refExtracto !== '') {
                    foreach ($disponibles as $movId => $mov) {
                        $refLibro = $this->normalizarReferencia((string) ($mov->numero_referencia ?? ''));
                        if ($refLibro !== '' && $refLibro === $refExtracto && $this->montosCoinciden((float) $mov->monto, $linea['monto'], $toleranciaMonto)) {
                            $matchId = $movId;
                            break;
                        }
                    }
                }

                if ($matchId !== null) {
                    $mov = $disponibles[$matchId];
                    unset($disponibles[$matchId]);
                    $emparejados[] = $this->marcarConciliado($mov, $linea, 'exact_reference_amount', 100);
                } else {
                    $indicesPendientes[] = $idx;
                }
            }

            // PASADA 2: Match 1:1 por monto exacto + dirección (crédito/débito) + ventana de ±2 días
            foreach ($indicesPendientes as $idx) {
                $linea = $lineasExtracto[$idx];
                $fechaExtracto = Carbon::parse($linea['fecha']);
                $esCreditoExtracto = $this->esCredito($linea['tipo_movimiento']);
                $matchId = null;

                foreach ($disponibles as $movId => $mov) {
                    $esCreditoLibro = $this->esCredito((string) $mov->tipo_movimiento);
                    if ($esCreditoLibro !== $esCreditoExtracto) {
                        continue;
                    }
                    if (! $this->montosCoinciden((float) $mov->monto, $linea['monto'], $toleranciaMonto)) {
                        continue;
                    }
                    $diffDias = abs($fechaExtracto->diffInDays(Carbon::parse($mov->fecha_movimiento)));
                    if ($diffDias <= 2) {
                        $matchId = $movId;
                        break;
                    }
                }

                if ($matchId !== null) {
                    $mov = $disponibles[$matchId];
                    unset($disponibles[$matchId]);
                    $emparejados[] = $this->marcarConciliado($mov, $linea, 'amount_date_window', 85);
                } else {
                    $pendientesExtracto[] = $linea;
                }
            }

            $pendientesLibros = array_values(array_map(static function (MovimientoBancario $mov): array {
                return [
                    'movimiento_id' => $mov->id,
                    'fecha' => $mov->fecha_movimiento->toDateString(),
                    'referencia' => $mov->numero_referencia,
                    'descripcion' => $mov->descripcion,
                    'tipo_movimiento' => $mov->tipo_movimiento,
                    'monto' => (float) $mov->monto,
                ];
            }, $disponibles));

            $saldoBancoStr = number_format($saldoBanco, 2, '.', '');
            $saldoLibrosStr = number_format((float) $cuenta->saldo_actual, 2, '.', '');
            $diferenciaStr = bcsub($saldoBancoStr, $saldoLibrosStr, 2);

            $totalPendientes = count($pendientesExtracto) + count($pendientesLibros);
            $estado = ($totalPendientes === 0 && abs((float) $diferenciaStr) <= $toleranciaMonto)
                ? 'conciliada'
                : 'con_diferencias';

            $resumenMatching = [
                'emparejados' => $emparejados,
                'no_encontrados_en_libros' => $pendientesExtracto,
                'no_encontrados_en_banco' => $pendientesLibros,
            ];

            $conciliacion = ConciliacionBancaria::withoutGlobalScopes()->forceCreate([
                'empresa_id' => $empresaId,
                'cuenta_bancaria_id' => $cuenta->id,
                'usuario_id' => $usuarioId,
                'banco' => $bancoNorm,
                'periodo_inicio' => $periodoInicio,
                'periodo_fin' => $periodoFin,
                'saldo_banco' => (float) $saldoBancoStr,
                'saldo_libros' => (float) $saldoLibrosStr,
                'diferencia' => (float) $diferenciaStr,
                'total_extracto' => count($lineasExtracto),
                'total_conciliados' => count($emparejados),
                'total_pendientes' => $totalPendientes,
                'estado' => $estado,
                'resumen_matching' => $resumenMatching,
            ]);

            return [
                'conciliacion' => $conciliacion->fresh(['cuentaBancaria:id,banco,iban,moneda,saldo_actual']) ?? $conciliacion,
                'estadisticas' => [
                    'total_extracto' => count($lineasExtracto),
                    'total_conciliados' => count($emparejados),
                    'pendientes_extracto' => count($pendientesExtracto),
                    'pendientes_libros' => count($pendientesLibros),
                    'saldo_banco' => (float) $saldoBancoStr,
                    'saldo_libros' => (float) $saldoLibrosStr,
                    'diferencia' => (float) $diferenciaStr,
                    'estado' => $estado,
                ],
                'detalle' => $resumenMatching,
            ];
        });
    }

    /**
     * Marca manualmente un movimiento bancario del tenant como conciliado.
     */
    public function conciliarManual(
        int $empresaId,
        int $movimientoId,
        ?int $asientoContableId = null,
        ?string $notas = null
    ): MovimientoBancario {
        $movimiento = MovimientoBancario::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->findOrFail($movimientoId);

        $payload = [
            'conciliado' => true,
            'fecha_conciliacion' => now()->toDateString(),
        ];

        if ($asientoContableId !== null) {
            $payload['asiento_contable_id'] = $asientoContableId;
        }
        if ($notas !== null && trim($notas) !== '') {
            $payload['notas'] = trim($notas);
        }

        $movimiento->update($payload);

        return $movimiento->fresh() ?? $movimiento;
    }

    /**
     * Parsea extractos CSV de BNCR, BCR, BAC o formato estándar SINPE/ACH.
     *
     * @return list<array{fecha: string, referencia: string, descripcion: string, tipo_movimiento: string, monto: float}>
     */
    public function parsearExtractoCsv(string $csvContent, string $banco = 'SINPE'): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($csvContent));
        if (! is_array($lines) || $lines === []) {
            return [];
        }

        $firstLine = (string) $lines[0];
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $headers = array_map(
            static fn (string $h): string => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $h))),
            str_getcsv($firstLine, $delimiter)
        );

        $fechaIdx = $this->findColumnIndex($headers, ['fecha', 'fecha_movimiento', 'date', 'fec_movimiento']);
        $refIdx = $this->findColumnIndex($headers, ['referencia', 'comprobante', 'numero_referencia', 'documento', 'num_documento', 'sinpe']);
        $descIdx = $this->findColumnIndex($headers, ['descripcion', 'detalle', 'concepto', 'description']);
        $debitoIdx = $this->findColumnIndex($headers, ['debito', 'retiro', 'egreso', 'cargo', 'debit']);
        $creditoIdx = $this->findColumnIndex($headers, ['credito', 'deposito', 'ingreso', 'abono', 'credit']);
        $montoIdx = $this->findColumnIndex($headers, ['monto', 'amount', 'importe', 'valor']);

        $parsed = [];
        for ($i = 1; $i < count($lines); $i++) {
            $rawLine = trim((string) $lines[$i]);
            if ($rawLine === '') {
                continue;
            }

            $cols = str_getcsv($rawLine, $delimiter);
            $fechaRaw = $fechaIdx !== null ? trim((string) ($cols[$fechaIdx] ?? '')) : '';
            if ($fechaRaw === '') {
                continue;
            }

            $fecha = $this->normalizarFecha($fechaRaw);
            $referencia = $refIdx !== null ? trim((string) ($cols[$refIdx] ?? '')) : '';
            $descripcion = $descIdx !== null ? trim((string) ($cols[$descIdx] ?? '')) : "Movimiento {$banco}";

            $monto = 0.0;
            $tipoMovimiento = 'transferencia_entrada';

            if ($debitoIdx !== null || $creditoIdx !== null) {
                $debito = $debitoIdx !== null ? $this->normalizarMonto((string) ($cols[$debitoIdx] ?? '0')) : 0.0;
                $credito = $creditoIdx !== null ? $this->normalizarMonto((string) ($cols[$creditoIdx] ?? '0')) : 0.0;

                if ($credito > 0) {
                    $monto = $credito;
                    $tipoMovimiento = 'transferencia_entrada';
                } elseif ($debito > 0) {
                    $monto = $debito;
                    $tipoMovimiento = str_contains(strtolower($descripcion), 'comision') ? 'comision' : 'transferencia_salida';
                } else {
                    continue;
                }
            } elseif ($montoIdx !== null) {
                $signed = $this->normalizarMonto((string) ($cols[$montoIdx] ?? '0'));
                if (abs($signed) < 0.001) {
                    continue;
                }
                $monto = abs($signed);
                $tipoMovimiento = $signed >= 0 ? 'transferencia_entrada' : 'transferencia_salida';
            } else {
                continue;
            }

            $parsed[] = [
                'fecha' => $fecha,
                'referencia' => $referencia,
                'descripcion' => $descripcion !== '' ? $descripcion : "Movimiento {$banco}",
                'tipo_movimiento' => $tipoMovimiento,
                'monto' => round($monto, 2),
            ];
        }

        return $parsed;
    }

    private function obtenerCuentaDelTenant(int $empresaId, int $cuentaBancariaId): CuentaBancaria
    {
        $cuenta = CuentaBancaria::withoutGlobalScopes()
            ->where('id', $cuentaBancariaId)
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->first();

        if (! $cuenta) {
            throw new ContabilidadException("La cuenta bancaria #{$cuentaBancariaId} no existe o no pertenece a la empresa activa.", 404);
        }

        return $cuenta;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array{fecha: string, referencia: string, descripcion: string, tipo_movimiento: string, monto: float}>
     */
    private function normalizarLineasExternas(array $items): array
    {
        $result = [];
        foreach ($items as $item) {
            $tipo = (string) ($item['tipo_movimiento'] ?? ($item['tipo'] ?? 'transferencia_entrada'));
            if (strtolower($tipo) === 'credito') {
                $tipo = 'transferencia_entrada';
            } elseif (strtolower($tipo) === 'debito') {
                $tipo = 'transferencia_salida';
            }

            $result[] = [
                'fecha' => $this->normalizarFecha((string) ($item['fecha'] ?? now()->toDateString())),
                'referencia' => trim((string) ($item['referencia'] ?? '')),
                'descripcion' => trim((string) ($item['descripcion'] ?? 'Movimiento bancario')),
                'tipo_movimiento' => $tipo,
                'monto' => round(abs((float) ($item['monto'] ?? 0)), 2),
            ];
        }

        return $result;
    }

    /**
     * @param array{fecha: string, referencia: string, descripcion: string, tipo_movimiento: string, monto: float} $linea
     * @return array<string, mixed>
     */
    private function marcarConciliado(
        MovimientoBancario $mov,
        array $linea,
        string $regla,
        int $confianza
    ): array {
        $mov->update([
            'conciliado' => true,
            'fecha_conciliacion' => now()->toDateString(),
            'notas' => trim(((string) ($mov->notas ?? '')) . " [Conciliado 1:1 {$regla} ref:{$linea['referencia']}]"),
        ]);

        return [
            'movimiento_id' => $mov->id,
            'referencia_banco' => $linea['referencia'],
            'referencia_libro' => $mov->numero_referencia,
            'fecha_banco' => $linea['fecha'],
            'fecha_libro' => $mov->fecha_movimiento->toDateString(),
            'monto' => (float) $mov->monto,
            'regla' => $regla,
            'confianza' => $confianza,
        ];
    }

    private function normalizarReferencia(string $ref): string
    {
        $clean = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', trim($ref)));

        return ltrim($clean, '0');
    }

    private function montosCoinciden(float $a, float $b, float $tolerancia): bool
    {
        return abs($a - $b) <= $tolerancia;
    }

    private function esCredito(string $tipo): bool
    {
        return in_array(strtolower($tipo), ['deposito', 'transferencia_entrada', 'interes', 'credito'], true);
    }

    /**
     * @param list<string> $headers
     * @param list<string> $candidates
     */
    private function findColumnIndex(array $headers, array $candidates): ?int
    {
        foreach ($headers as $idx => $header) {
            foreach ($candidates as $candidate) {
                if ($header === $candidate || str_contains($header, $candidate)) {
                    return $idx;
                }
            }
        }

        return null;
    }

    private function normalizarFecha(string $raw): string
    {
        $clean = trim($raw);
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $clean, $m) === 1) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }
        if (preg_match('#^(\d{2})-(\d{2})-(\d{4})$#', $clean, $m) === 1) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return Carbon::parse($clean)->toDateString();
    }

    private function normalizarMonto(string $raw): float
    {
        $clean = trim(str_replace(['₡', '$', 'CRC', 'USD', ' '], '', $raw));
        if ($clean === '') {
            return 0.0;
        }
        // Formato europeo/CR con coma decimal y punto de miles: 1.250,50
        if (preg_match('/^\-?\d{1,3}(\.\d{3})+,\d{1,2}$/', $clean) === 1) {
            $clean = str_replace(['.', ','], ['', '.'], $clean);
        } else {
            $clean = str_replace(',', '', $clean);
        }

        return (float) $clean;
    }
}
