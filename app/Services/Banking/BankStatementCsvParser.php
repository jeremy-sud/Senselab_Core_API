<?php

declare(strict_types=1);

namespace App\Services\Banking;

use App\Support\Money\BcMath;
use Carbon\Carbon;

/**
 * Parser y normalizador de extractos bancarios CSV (BNCR, BCR, BAC, SINPE/ACH — FASE 61.4).
 */
class BankStatementCsvParser
{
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

            if ($debitoIdx !== null || $creditoIdx !== null) {
                $debito = $debitoIdx !== null ? BcMath::abs($this->normalizarMonto((string) ($cols[$debitoIdx] ?? '0')), 2) : '0.00';
                $credito = $creditoIdx !== null ? BcMath::abs($this->normalizarMonto((string) ($cols[$creditoIdx] ?? '0')), 2) : '0.00';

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
                $monto = BcMath::abs($signed, 2);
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
     * Normaliza fechas bancarias costarricenses (`d/m/Y H:i:s`, `d/m/Y H:i`, `d/m/Y`, `d-m-Y ...`).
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
     * Normaliza montos CR/UE o US a string decimal exacto (scale 2).
     *
     * @return numeric-string
     */
    public function normalizarMonto(string $raw): string
    {
        $clean = trim(str_replace(['₡', '$', 'CRC', 'USD', "\u{00A0}", ' '], '', $raw));
        if ($clean === '') {
            return '0.00';
        }

        if (preg_match('/^-?\d{1,3}(\.\d{3})+,\d{1,2}$/', $clean) === 1) {
            $clean = str_replace(['.', ','], ['', '.'], $clean);
        } elseif (preg_match('/^-?\d+,\d{1,2}$/', $clean) === 1) {
            $clean = str_replace(',', '.', $clean);
        } else {
            $clean = str_replace(',', '', $clean);
        }

        if (!is_numeric($clean)) {
            return '0.00';
        }

        return bcadd($clean, '0', 2);
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array{fecha: string, referencia: string, descripcion: string, tipo_movimiento: string, monto: numeric-string}>
     */
    public function normalizarLineasExternas(array $items): array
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
            $monto = BcMath::abs($this->normalizarMonto($rawMonto), 2);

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
}
