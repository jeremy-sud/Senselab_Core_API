<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\AsientoContable;
use App\Models\ConciliacionBancaria;
use App\Models\CuentaBancaria;
use App\Models\ExtractoBancarioLinea;
use App\Models\MovimientoBancario;
use App\Services\Banking\BankStatementCsvParser;
use App\Support\Money\BcMath;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de Conciliación Bancaria SINPE / ACH (BNCR, BCR, BAC — FASE 49 / FASE 61.4).
 *
 * Delega el parseo y normalización CSV/fechas/montos a `BankStatementCsvParser` manteniendo
 * 100% compatibilidad de firma pública.
 */
class ConciliacionBancariaService
{
    public function __construct(
        private readonly BankStatementCsvParser $csvParser = new BankStatementCsvParser(),
    ) {
    }

    /**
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

    public function obtener(int $empresaId, int $conciliacionId): ConciliacionBancaria
    {
        return ConciliacionBancaria::withoutGlobalScopes()
            ->with(['cuentaBancaria:id,banco,iban,moneda,saldo_actual', 'usuario:id,nombre,apellidos,email'])
            ->where('empresa_id', $empresaId)
            ->findOrFail($conciliacionId);
    }

    /**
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
     * @return array{banco: string, total_leidas: int, importadas: int, duplicadas: int, lineas: list<ExtractoBancarioLinea>, movimientos: list<ExtractoBancarioLinea>}
     */
    public function importarExtractoCsv(
        int $empresaId,
        int $cuentaBancariaId,
        string $banco,
        string $csvContent,
    ): array {
        $this->obtenerCuentaDelTenant($empresaId, $cuentaBancariaId);
        $bancoNorm = strtoupper(trim($banco));
        $lineas = $this->parsearExtractoCsv($csvContent, $bancoNorm);

        $importadas = [];
        $duplicadas = 0;

        DB::transaction(function () use ($empresaId, $cuentaBancariaId, $bancoNorm, $lineas, &$importadas, &$duplicadas): void {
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
        float $toleranciaMonto = 0.01,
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
                $lineasExtracto = $this->csvParser->normalizarLineasExternas($movimientosExtracto);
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
                        'monto' => BcMath::decimal($row->monto),
                        'extracto_linea_id' => $row->id,
                    ];
                }
            }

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
                            && $this->montosCoinciden(BcMath::decimal($mov->monto), $linea['monto'], $toleranciaStr)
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

            foreach ($indicesPendientes as $idx) {
                $linea = $lineasExtracto[$idx];
                $fechaExtracto = Carbon::parse($linea['fecha']);
                $esCreditoExtracto = $this->esCredito($linea['tipo_movimiento']);
                $matchId = null;

                foreach ($disponibles as $movId => $mov) {
                    if ($this->esCredito((string) $mov->tipo_movimiento) !== $esCreditoExtracto) {
                        continue;
                    }
                    if (! $this->montosCoinciden(BcMath::decimal($mov->monto), $linea['monto'], $toleranciaStr)) {
                        continue;
                    }
                    if (abs($fechaExtracto->diffInDays(Carbon::parse($mov->fecha_movimiento))) <= 2) {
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

            $saldoBancoStr = BcMath::decimal($saldoBanco);
            $saldoLibrosStr = $this->calcularSaldoLibrosHistorico($empresaId, $cuenta, $periodoFin);
            $diferenciaStr = bcsub($saldoBancoStr, $saldoLibrosStr, 2);

            $totalPendientes = count($pendientesExtracto) + count($pendientesLibros);
            $absDiferencia = BcMath::abs($diferenciaStr, 2);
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

    public function conciliarManual(
        int $empresaId,
        int $movimientoId,
        ?int $asientoContableId = null,
        ?string $notas = null,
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
     * @return list<array{fecha: string, referencia: string, descripcion: string, tipo_movimiento: string, monto: numeric-string}>
     */
    public function parsearExtractoCsv(string $csvContent, string $banco = 'SINPE'): array
    {
        return $this->csvParser->parsearExtractoCsv($csvContent, $banco);
    }

    public function normalizarFecha(string $raw): string
    {
        return $this->csvParser->normalizarFecha($raw);
    }

    /**
     * @return numeric-string
     */
    public function normalizarMonto(string $raw): string
    {
        return $this->csvParser->normalizarMonto($raw);
    }

    /**
     * @return numeric-string
     */
    private function calcularSaldoLibrosHistorico(int $empresaId, CuentaBancaria $cuenta, string $periodoFin): string
    {
        $saldoHistorico = BcMath::decimal($cuenta->saldo_actual);

        $movimientosPosteriores = MovimientoBancario::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('cuenta_bancaria_id', $cuenta->id)
            ->where('eliminado', false)
            ->whereDate('fecha_movimiento', '>', $periodoFin)
            ->get(['tipo_movimiento', 'monto']);

        foreach ($movimientosPosteriores as $mov) {
            $monto = BcMath::decimal($mov->monto);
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
     * @param array{fecha: string, referencia: string, descripcion: string, tipo_movimiento: string, monto: string} $linea
     * @return array<string, mixed>
     */
    private function marcarConciliado(
        MovimientoBancario $mov,
        array $linea,
        string $regla,
        int $confianza,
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
        $diff = BcMath::abs(bcsub($a, $b, 2), 2);

        return bccomp($diff, $tolerancia, 2) <= 0;
    }

    private function esCredito(string $tipo): bool
    {
        return in_array(strtolower($tipo), ['deposito', 'transferencia_entrada', 'interes', 'credito'], true);
    }
}
