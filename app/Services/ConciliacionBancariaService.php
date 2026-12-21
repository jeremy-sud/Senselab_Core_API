<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\AsientoContable;
use App\Models\ConciliacionBancaria;
use App\Models\CuentaBancaria;
use App\Models\ExtractoBancarioLinea;
use App\Models\MovimientoBancario;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de Conciliación Bancaria SINPE / ACH (BNCR, BCR, BAC — Endurecido en FASE 49 / DOM-08).
 *
 * - Separa las líneas del extracto bancario CSV en `extractos_bancarios_lineas` con hash único
 *   `(cuenta_bancaria_id, fecha, tipo, monto, ref_50, line_seq)` (elimina la auto-conciliación).
 * - Normaliza montos CR/UE sin punto de miles (`"1250,50"` -> `'1250.50'`) y fechas `d/m/Y H:i:s`
 *   antes de delegar en `Carbon::parse()`.
 * - Exige coincidencia de dirección (`credito`/`debito`) tanto en Pase 1 como en Pase 2.
 * - Ejecuta comparaciones con tolerancia en `bcmath` y bajo `lockForUpdate()`.
 * - Calcula saldo en libros histórico a `periodo_fin` y valida ownership multi-tenant de asientos.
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
     * hacia `extractos_bancarios_lineas` (separado de `movimientos_bancarios` para evitar auto-conciliación).
     *
     * @return array{banco: string, total_leidas: int, importadas: int, duplicadas: int, lineas: list<ExtractoBancarioLinea>, movimientos: list<ExtractoBancarioLinea>}
     */
    public function importarExtractoCsv(
        int $empresaId,
        int $cuentaBancariaId,
        string $banco,
        string $csvContent
    ): array {
        $this->obtenerCuentaDelTenant($empresaId, $cuentaBancariaId);
        $bancoNorm = strtoupper(trim($banco));
        $lineas = $this->parsearExtractoCsv($csvContent, $bancoNorm);

        $importadas = [];
        $duplicadas = 0;

        DB::transaction(function () use ($empresaId, $cuentaBancariaId, $bancoNorm, $lineas, &$importadas, &$duplicadas): void {
            // Bloquear la cuenta bancaria para serializar importaciones concurrentes
            CuentaBancaria::withoutGlobalScopes()
                ->where('id', $cuentaBancariaId)
                ->where('empresa_id', $empresaId)
                ->lockForUpdate()
                ->first();

            /** @var array<string, int> $secuenciasEnLote */
            $secuenciasEnLote = [];

            foreach ($lineas as $linea) {
                $ref50 = $linea['referencia'] !== '' ? substr($linea['referencia'], 0, 50) : null;
                $baseKey = implode('|', [
                    (string) $cuentaBancariaId,
                    $linea['fecha'],
                    strtolower($linea['tipo_movimiento']),
                    $linea['monto'],
                    (string) ($ref50 ?? ''),
                ]);
                $lineSeq = ($secuenciasEnLote[$baseKey] ?? 0) + 1;
                $secuenciasEnLote[$baseKey] = $lineSeq;

                $dedupeHash = ExtractoBancarioLinea::generarHashDeduplicacion(
                    $cuentaBancariaId,
                    $linea['fecha'],
                    $linea['tipo_movimiento'],
                    $linea['monto'],
                    $ref50,
                    $lineSeq
                );

                $existe = ExtractoBancarioLinea::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('cuenta_bancaria_id', $cuentaBancariaId)
                    ->where('dedupe_hash', $dedupeHash)
                    ->exists();

                if ($existe) {
                    $duplicadas++;
                    continue;
                }

                /** @var ExtractoBancarioLinea $creada */
                $creada = ExtractoBancarioLinea::createForTenant($empresaId, [
                    'cuenta_bancaria_id' => $cuentaBancariaId,
                    'banco' => $bancoNorm,
                    'fecha_movimiento' => $linea['fecha'],
                    'tipo_movimiento' => $linea['tipo_movimiento'],
                    'numero_referencia' => $ref50,
                    'descripcion' => substr($linea['descripcion'], 0, 255),
                    'monto' => $linea['monto'],
                    'line_seq' => $lineSeq,
                    'dedupe_hash' => $dedupeHash,
                    'conciliado' => false,
                ]);

                $importadas[] = $creada;
            }
        });

        return [
            'banco' => $bancoNorm,
            'total_leidas' => count($lineas),
            'importadas' => count($importadas),
            'duplicadas' => $duplicadas,
            'lineas' => $importadas,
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
        $bancoNorm = strtoupper(trim($banco));
        $ventanaInicio = Carbon::parse($periodoInicio)->subDays(3)->toDateString();
        $ventanaFin = Carbon::parse($periodoFin)->addDays(3)->toDateString();
        $toleranciaStr = number_format(abs($toleranciaMonto), 2, '.', '');

        return DB::transaction(function () use (
            $empresaId,
            $cuentaBancariaId,
            $bancoNorm,
            $csvContent,
            $movimientosExtracto,
            $saldoBanco,
            $periodoInicio,
            $periodoFin,
            $ventanaInicio,
            $ventanaFin,
            $usuarioId,
            $toleranciaStr
        ): array {
            $cuenta = $this->obtenerCuentaDelTenant($empresaId, $cuentaBancariaId, forUpdate: true);

            $lineasExtracto = [];
            if ($movimientosExtracto !== null) {
                $lineasExtracto = $this->normalizarLineasExternas($movimientosExtracto);
            } elseif ($csvContent !== null && trim($csvContent) !== '') {
                $lineasExtracto = $this->parsearExtractoCsv($csvContent, $bancoNorm);
            } else {
                $lineasDb = ExtractoBancarioLinea::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('cuenta_bancaria_id', $cuenta->id)
                    ->where('conciliado', false)
                    ->whereBetween('fecha_movimiento', [$periodoInicio, $periodoFin])
                    ->orderBy('fecha_movimiento')
                    ->lockForUpdate()
                    ->get();

                foreach ($lineasDb as $row) {
                    $lineasExtracto[] = [
                        'fecha' => $row->fecha_movimiento->toDateString(),
                        'referencia' => (string) ($row->numero_referencia ?? ''),
                        'descripcion' => (string) $row->descripcion,
                        'tipo_movimiento' => (string) $row->tipo_movimiento,
                        'monto' => $this->normalizarDecimal($row->monto),
                        'extracto_linea_id' => $row->id,
                    ];
                }
            }

            // Adquirir lockForUpdate() sobre los candidatos de libros en ventana
            $candidatosLibros = MovimientoBancario::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('cuenta_bancaria_id', $cuenta->id)
                ->where('eliminado', false)
                ->where('conciliado', false)
                ->whereBetween('fecha_movimiento', [$ventanaInicio, $ventanaFin])
                ->orderBy('fecha_movimiento')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var array<int, MovimientoBancario> $disponibles */
            $disponibles = [];
            foreach ($candidatosLibros as $mov) {
                $disponibles[(int) $mov->id] = $mov;
            }

            $emparejados = [];
            $pendientesExtracto = [];
            $indicesPendientes = [];
            /** @var list<array{extracto_linea_id: int, movimiento_id: int}> $extractoConciliadoMap */
            $extractoConciliadoMap = [];

            // PASADA 1: Match 1:1 exacto por referencia SINPE/ACH + dirección (crédito/débito) + monto (bcmath)
            foreach ($lineasExtracto as $idx => $linea) {
                $refExtracto = $this->normalizarReferencia($linea['referencia']);
                $esCreditoExtracto = $this->esCredito($linea['tipo_movimiento']);
                $matchId = null;

                if ($refExtracto !== '') {
                    foreach ($disponibles as $movId => $mov) {
                        if ($this->esCredito((string) $mov->tipo_movimiento) !== $esCreditoExtracto) {
                            continue;
                        }
                        $refLibro = $this->normalizarReferencia((string) ($mov->numero_referencia ?? ''));
                        if (
                            $refLibro !== ''
                            && $refLibro === $refExtracto
                            && $this->montosCoinciden($this->normalizarDecimal($mov->monto), $linea['monto'], $toleranciaStr)
                        ) {
                            $matchId = $movId;
                            break;
                        }
                    }
                }

                if ($matchId !== null) {
                    $mov = $disponibles[$matchId];
                    unset($disponibles[$matchId]);
                    $emparejados[] = $this->marcarConciliado($mov, $linea, 'exact_reference_amount', 100);
                    if (!empty($linea['extracto_linea_id'])) {
                        $extractoConciliadoMap[] = [
                            'extracto_linea_id' => (int) $linea['extracto_linea_id'],
                            'movimiento_id' => (int) $mov->id,
                        ];
                    }
                } else {
                    $indicesPendientes[] = $idx;
                }
            }

            // PASADA 2: Match 1:1 por monto (bcmath) + dirección (crédito/débito) + ventana de ±2 días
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
                    if (! $this->montosCoinciden($this->normalizarDecimal($mov->monto), $linea['monto'], $toleranciaStr)) {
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
                    if (!empty($linea['extracto_linea_id'])) {
                        $extractoConciliadoMap[] = [
                            'extracto_linea_id' => (int) $linea['extracto_linea_id'],
                            'movimiento_id' => (int) $mov->id,
                        ];
                    }
                } else {
                    $pendientesExtracto[] = [
                        'fecha' => $linea['fecha'],
                        'referencia' => $linea['referencia'],
                        'descripcion' => $linea['descripcion'],
                        'tipo_movimiento' => $linea['tipo_movimiento'],
                        'monto' => (float) $linea['monto'],
                    ];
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

            // Calcular saldo en libros histórico exacto a la fecha de corte `periodo_fin`
            $saldoBancoStr = $this->normalizarDecimal($saldoBanco);
            $saldoLibrosStr = $this->calcularSaldoLibrosHistorico($empresaId, $cuenta, $periodoFin);
            $diferenciaStr = bcsub($saldoBancoStr, $saldoLibrosStr, 2);

            $totalPendientes = count($pendientesExtracto) + count($pendientesLibros);
            $absDiferencia = \App\Support\Money\BcMath::abs($diferenciaStr, 2);
            $estado = ($totalPendientes === 0 && bccomp($absDiferencia, $toleranciaStr, 2) <= 0)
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
                'saldo_banco' => $saldoBancoStr,
                'saldo_libros' => $saldoLibrosStr,
                'diferencia' => $diferenciaStr,
                'total_extracto' => count($lineasExtracto),
                'total_conciliados' => count($emparejados),
                'total_pendientes' => $totalPendientes,
                'estado' => $estado,
                'resumen_matching' => $resumenMatching,
            ]);

            foreach ($extractoConciliadoMap as $pair) {
                ExtractoBancarioLinea::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->whereKey($pair['extracto_linea_id'])
                    ->update([
                        'conciliado' => true,
                        'fecha_conciliacion' => now()->toDateString(),
                        'conciliacion_bancaria_id' => $conciliacion->id,
                        'movimiento_bancario_id' => $pair['movimiento_id'],
                    ]);
            }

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
     * Marca manualmente un movimiento bancario del tenant como conciliado,
     * validando aislamiento multi-tenant sobre el asiento contable vinculado.
     */
    public function conciliarManual(
        int $empresaId,
        int $movimientoId,
        ?int $asientoContableId = null,
        ?string $notas = null
    ): MovimientoBancario {
        return DB::transaction(function () use ($empresaId, $movimientoId, $asientoContableId, $notas): MovimientoBancario {
            /** @var MovimientoBancario $movimiento */
            $movimiento = MovimientoBancario::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('eliminado', false)
                ->lockForUpdate()
                ->findOrFail($movimientoId);

            $payload = [
                'conciliado' => true,
                'fecha_conciliacion' => now()->toDateString(),
            ];

            if ($asientoContableId !== null) {
                // Verificar pertenencia del asiento al mismo inquilino (previene IDOR contable)
                AsientoContable::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('eliminado', false)
                    ->findOrFail($asientoContableId);

                $payload['asiento_contable_id'] = $asientoContableId;
            }
            if ($notas !== null && trim($notas) !== '') {
                $payload['notas'] = trim($notas);
            }

            $movimiento->update($payload);

            return $movimiento->fresh() ?? $movimiento;
        });
    }

    /**
     * Parsea extractos CSV de BNCR, BCR, BAC o formato estándar SINPE/ACH.
     *
     * @return list<array{fecha: string, referencia: string, descripcion: string, tipo_movimiento: string, monto: numeric-string}>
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
            static fn (?string $h): string => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))),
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

            $monto = '0.00';
            $tipoMovimiento = 'transferencia_entrada';

            if ($debitoIdx !== null || $creditoIdx !== null) {
                $debito = $debitoIdx !== null ? \App\Support\Money\BcMath::abs($this->normalizarMonto((string) ($cols[$debitoIdx] ?? '0')), 2) : '0.00';
                $credito = $creditoIdx !== null ? \App\Support\Money\BcMath::abs($this->normalizarMonto((string) ($cols[$creditoIdx] ?? '0')), 2) : '0.00';

                if (bccomp($credito, '0.00', 2) > 0) {
                    $monto = $credito;
                    $tipoMovimiento = 'transferencia_entrada';
                } elseif (bccomp($debito, '0.00', 2) > 0) {
                    $monto = $debito;
                    $tipoMovimiento = str_contains(strtolower($descripcion), 'comision') ? 'comision' : 'transferencia_salida';
                } else {
                    continue;
                }
            } elseif ($montoIdx !== null) {
                $signed = $this->normalizarMonto((string) ($cols[$montoIdx] ?? '0'));
                if (bccomp($signed, '0.00', 2) === 0) {
                    continue;
                }
                $esNegativo = str_starts_with($signed, '-');
                $monto = \App\Support\Money\BcMath::abs($signed, 2);
                $tipoMovimiento = $esNegativo ? 'transferencia_salida' : 'transferencia_entrada';
            } else {
                continue;
            }

            $parsed[] = [
                'fecha' => $fecha,
                'referencia' => $referencia,
                'descripcion' => $descripcion !== '' ? $descripcion : "Movimiento {$banco}",
                'tipo_movimiento' => $tipoMovimiento,
                'monto' => $monto,
            ];
        }

        return $parsed;
    }

    /**
     * Normaliza fechas bancarias costarricenses (`d/m/Y H:i:s`, `d/m/Y H:i`, `d/m/Y`, `d-m-Y ...`)
     * antes de recurrir a `Carbon::parse()` (evita inversión mes/día en formatos latinos).
     */
    public function normalizarFecha(string $raw): string
    {
        $clean = trim($raw);

        $formatosLatinos = [
            'd/m/Y H:i:s',
            'd/m/Y H:i',
            'd/m/Y',
            'd-m-Y H:i:s',
            'd-m-Y H:i',
            'd-m-Y',
        ];

        foreach ($formatosLatinos as $fmt) {
            try {
                $dt = Carbon::createFromFormat('!' . $fmt, $clean);
                if ($dt !== null && $dt->format($fmt) === $clean) {
                    return $dt->toDateString();
                }
            } catch (\Throwable) {
                // Continuar con siguiente formato
            }
        }

        if (preg_match('#^(\d{2})[/-](\d{2})[/-](\d{4})(?:\s+\d{2}:\d{2}(?::\d{2})?)?$#', $clean, $m) === 1) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return Carbon::parse($clean)->toDateString();
    }

    /**
     * Normaliza montos en formato costarricense/europeo o US a string decimal exacto (scale 2).
     * Reconoce `"1250,50"` -> `'1250.50'`, `"1.250,50"` -> `'1250.50'`, `"1,250.50"` -> `'1250.50'`.
     *
     * @return numeric-string
     */
    public function normalizarMonto(string $raw): string
    {
        $clean = trim(str_replace(['₡', '$', 'CRC', 'USD', "\u{00A0}", ' '], '', $raw));
        if ($clean === '') {
            return '0.00';
        }

        // Formato europeo/CR con punto de miles y coma decimal: 1.250,50 o -1.250,50
        if (preg_match('/^-?\d{1,3}(\.\d{3})+,\d{1,2}$/', $clean) === 1) {
            $clean = str_replace(['.', ','], ['', '.'], $clean);
        } elseif (preg_match('/^-?\d+,\d{1,2}$/', $clean) === 1) {
            // Formato CR/europeo sin punto de miles: 1250,50 o -1250,50
            $clean = str_replace(',', '.', $clean);
        } else {
            // Formato US/estándar: 1,250.50 o 250000.00
            $clean = str_replace(',', '', $clean);
        }

        if (!is_numeric($clean)) {
            return '0.00';
        }

        return bcadd($clean, '0', 2);
    }

    /**
     * Calcula el saldo en libros histórico a la fecha `periodoFin` revirtiendo
     * los movimientos registrados posteriormente a esa fecha de corte.
     *
     * @return numeric-string
     */
    private function calcularSaldoLibrosHistorico(int $empresaId, CuentaBancaria $cuenta, string $periodoFin): string
    {
        $saldoActual = $this->normalizarDecimal($cuenta->saldo_actual);

        $movimientosPosteriores = MovimientoBancario::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('cuenta_bancaria_id', $cuenta->id)
            ->where('eliminado', false)
            ->whereDate('fecha_movimiento', '>', $periodoFin)
            ->get(['tipo_movimiento', 'monto']);

        $saldoHistorico = $saldoActual;
        foreach ($movimientosPosteriores as $mov) {
            $monto = $this->normalizarDecimal($mov->monto);
            if ($this->esCredito((string) $mov->tipo_movimiento)) {
                $saldoHistorico = bcsub($saldoHistorico, $monto, 2);
            } else {
                $saldoHistorico = bcadd($saldoHistorico, $monto, 2);
            }
        }

        return $saldoHistorico;
    }

    private function obtenerCuentaDelTenant(int $empresaId, int $cuentaBancariaId, bool $forUpdate = false): CuentaBancaria
    {
        $query = CuentaBancaria::withoutGlobalScopes()
            ->where('id', $cuentaBancariaId)
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        $cuenta = $query->first();

        if (! $cuenta) {
            throw new ContabilidadException("La cuenta bancaria #{$cuentaBancariaId} no existe o no pertenece a la empresa activa.", 404);
        }

        return $cuenta;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array{fecha: string, referencia: string, descripcion: string, tipo_movimiento: string, monto: numeric-string}>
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

            $rawMonto = isset($item['monto']) ? (string) $item['monto'] : '0';
            $monto = \App\Support\Money\BcMath::abs($this->normalizarMonto($rawMonto), 2);

            $result[] = [
                'fecha' => $this->normalizarFecha((string) ($item['fecha'] ?? now()->toDateString())),
                'referencia' => trim((string) ($item['referencia'] ?? '')),
                'descripcion' => trim((string) ($item['descripcion'] ?? 'Movimiento bancario')),
                'tipo_movimiento' => $tipo,
                'monto' => $monto,
            ];
        }

        return $result;
    }

    /**
     * @param array{fecha: string, referencia: string, descripcion: string, tipo_movimiento: string, monto: string} $linea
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

    /**
     * @param numeric-string $a
     * @param numeric-string $b
     * @param numeric-string $tolerancia
     */
    private function montosCoinciden(string $a, string $b, string $tolerancia): bool
    {
        $diff = \App\Support\Money\BcMath::abs(bcsub($a, $b, 2), 2);

        return bccomp($diff, $tolerancia, 2) <= 0;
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

    /**
     * @return numeric-string
     */
    private function normalizarDecimal(mixed $valor): string
    {
        return \App\Support\Money\BcMath::decimal($valor, 2);
    }
}
