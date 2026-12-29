<?php

declare(strict_types=1);

namespace App\Services\Tax;

use App\Models\OrdenCompra;
use App\Models\Venta;
use App\Services\TaxReportingService;
use App\Support\Money\BcMath;
use Carbon\Carbon;

/**
 * Calculador y exportador CSV de Declaración Anual D-151 (DGT-R-071-2019 — FASE 61.2).
 */
class DeclaracionD151Exporter
{
    /** @var list<string> */
    private const array D151_SERVICE_CODES = ['SP', 'A', 'M', 'I'];

    public function __construct(
        private readonly TaxCurrencyConverter $converter = new TaxCurrencyConverter(),
    ) {
    }

    /**
     * @param list<array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, monto_neto: string|float|int, monto_impuesto?: string|float|int, monto_total?: string|float|int}> $operacionesEspecificas
     * @return array<string, mixed>
     */
    public function generarD151(
        int $empresaId,
        int $anio,
        float $umbralColones = TaxReportingService::D151_DEFAULT_THRESHOLD_CRC,
        array $operacionesEspecificas = [],
    ): array {
        $inicio = Carbon::createFromDate($anio, 1, 1)->startOfYear()->toDateString();
        $fin = Carbon::createFromDate($anio, 12, 31)->endOfYear()->toDateString();
        $umbralGeneralStr = number_format($umbralColones, 2, '.', '');
        $umbralServiciosStr = number_format(TaxReportingService::D151_SERVICES_THRESHOLD_CRC, 2, '.', '');

        /** @var array<string, array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, cantidad_documentos: int, monto_neto: numeric-string, monto_impuesto: numeric-string, monto_total: numeric-string}> $clientesAgg */
        $clientesAgg = [];

        Venta::withoutGlobalScopes()
            ->with(['cliente'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereBetween('fecha_venta', [$inicio, $fin])
            ->whereNotIn('estado_venta', ['Anulada', 'anulada', 'Cancelada', 'cancelada'])
            ->whereNotNull('cliente_id')
            ->whereDoesntHave('comprobantesElectronicos', static function ($q): void {
                $q->where('estado', 'aceptado');
            })
            ->where(static function ($q): void {
                $q->whereNull('clave_numerica_hacienda')
                    ->orWhere('clave_numerica_hacienda', '')
                    ->orWhereRaw('LOWER(COALESCE(estado_hacienda, \'\')) != ?', ['aceptado']);
            })
            ->orderBy('id')
            ->chunkById(500, function ($ventas) use ($inicio, &$clientesAgg): void {
                foreach ($ventas as $venta) {
                    $cliente = $venta->cliente;
                    if (! $cliente) {
                        continue;
                    }

                    $identificacion = trim((string) ($cliente->numero_identificacion ?? ''));
                    $key = $identificacion !== '' ? ('C:' . $identificacion) : ('CID:' . $cliente->id);

                    if (! isset($clientesAgg[$key])) {
                        $clientesAgg[$key] = [
                            'codigo_operacion' => 'V',
                            'tipo_identificacion' => (string) ($cliente->tipo_identificacion ?? '01'),
                            'numero_identificacion' => $identificacion !== '' ? $identificacion : (string) $cliente->id,
                            'nombre' => trim(((string) $cliente->nombre) . ' ' . ((string) ($cliente->apellidos ?? ''))),
                            'cantidad_documentos' => 0,
                            'monto_neto' => '0.00',
                            'monto_impuesto' => '0.00',
                            'monto_total' => '0.00',
                        ];
                    }

                    $esNc = $this->converter->esNotaCredito((string) ($venta->tipo_comprobante ?? ''));
                    $rawFechaVenta = $venta->getRawOriginal('fecha_venta');
                    $fechaStr = $rawFechaVenta !== null ? Carbon::parse((string) $rawFechaVenta)->toDateString() : $inicio;
                    $tc = $this->converter->resolverTipoCambio((string) ($venta->moneda ?? 'CRC'), '1.00000', $fechaStr);

                    $neto = $this->converter->convertirACrc($venta->subtotal_neto_total ?? $venta->subtotal_bruto_total ?? 0, $tc);
                    $iva = $this->converter->convertirACrc($venta->monto_impuesto_total ?? 0, $tc);
                    $total = $this->converter->convertirACrc($venta->monto_total_venta ?? 0, $tc);

                    $clientesAgg[$key]['cantidad_documentos']++;
                    $clientesAgg[$key]['monto_neto'] = $esNc
                        ? bcsub($clientesAgg[$key]['monto_neto'], $neto, 2)
                        : bcadd($clientesAgg[$key]['monto_neto'], $neto, 2);
                    $clientesAgg[$key]['monto_impuesto'] = $esNc
                        ? bcsub($clientesAgg[$key]['monto_impuesto'], $iva, 2)
                        : bcadd($clientesAgg[$key]['monto_impuesto'], $iva, 2);
                    $clientesAgg[$key]['monto_total'] = $esNc
                        ? bcsub($clientesAgg[$key]['monto_total'], $total, 2)
                        : bcadd($clientesAgg[$key]['monto_total'], $total, 2);
                }
            });

        /** @var array<string, array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, cantidad_documentos: int, monto_neto: numeric-string, monto_impuesto: numeric-string, monto_total: numeric-string}> $proveedoresAgg */
        $proveedoresAgg = [];

        OrdenCompra::withoutGlobalScopes()
            ->with(['proveedor'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereBetween('fecha_orden', [$inicio, $fin])
            ->whereIn('estado', ['recibida_completa', 'recibida_parcial', 'recibida'])
            ->orderBy('id')
            ->chunkById(500, function ($ordenes) use ($inicio, &$proveedoresAgg): void {
                foreach ($ordenes as $orden) {
                    $prov = $orden->proveedor;
                    if (! $prov) {
                        continue;
                    }
                    $cedula = trim((string) ($prov->numero_identificacion ?? ''));
                    $key = 'P:' . ($cedula !== '' ? $cedula : ('PID-' . $prov->id));

                    if (! isset($proveedoresAgg[$key])) {
                        $proveedoresAgg[$key] = [
                            'codigo_operacion' => 'C',
                            'tipo_identificacion' => (string) ($prov->tipo_identificacion ?? '02'),
                            'numero_identificacion' => $cedula !== '' ? $cedula : (string) $prov->id,
                            'nombre' => (string) $prov->nombre,
                            'cantidad_documentos' => 0,
                            'monto_neto' => '0.00',
                            'monto_impuesto' => '0.00',
                            'monto_total' => '0.00',
                        ];
                    }

                    $rawFechaOrden = $orden->getRawOriginal('fecha_orden');
                    $fechaStr = $rawFechaOrden !== null ? Carbon::parse((string) $rawFechaOrden)->toDateString() : $inicio;
                    $tc = $this->converter->resolverTipoCambio((string) ($orden->moneda ?? 'CRC'), '1.00000', $fechaStr);

                    $proveedoresAgg[$key]['cantidad_documentos']++;
                    $proveedoresAgg[$key]['monto_neto'] = bcadd($proveedoresAgg[$key]['monto_neto'], $this->converter->convertirACrc($orden->subtotal, $tc), 2);
                    $proveedoresAgg[$key]['monto_impuesto'] = bcadd($proveedoresAgg[$key]['monto_impuesto'], $this->converter->convertirACrc($orden->impuesto_total, $tc), 2);
                    $proveedoresAgg[$key]['monto_total'] = bcadd($proveedoresAgg[$key]['monto_total'], $this->converter->convertirACrc($orden->total_orden, $tc), 2);
                }
            });

        /** @var array<string, array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, cantidad_documentos: int, monto_neto: numeric-string, monto_impuesto: numeric-string, monto_total: numeric-string}> $serviciosAgg */
        $serviciosAgg = [];
        foreach ($operacionesEspecificas as $op) {
            $codigoOp = strtoupper(trim($op['codigo_operacion']));
            $cedula = trim($op['numero_identificacion']);
            $key = $codigoOp . ':' . $cedula;

            if (! isset($serviciosAgg[$key])) {
                $serviciosAgg[$key] = [
                    'codigo_operacion' => $codigoOp,
                    'tipo_identificacion' => $op['tipo_identificacion'],
                    'numero_identificacion' => $cedula,
                    'nombre' => trim($op['nombre']),
                    'cantidad_documentos' => 0,
                    'monto_neto' => '0.00',
                    'monto_impuesto' => '0.00',
                    'monto_total' => '0.00',
                ];
            }

            $neto = BcMath::decimal($op['monto_neto']);
            $iva = BcMath::decimal($op['monto_impuesto'] ?? 0);
            $total = isset($op['monto_total']) ? BcMath::decimal($op['monto_total']) : bcadd($neto, $iva, 2);

            $serviciosAgg[$key]['cantidad_documentos']++;
            $serviciosAgg[$key]['monto_neto'] = bcadd($serviciosAgg[$key]['monto_neto'], $neto, 2);
            $serviciosAgg[$key]['monto_impuesto'] = bcadd($serviciosAgg[$key]['monto_impuesto'], $iva, 2);
            $serviciosAgg[$key]['monto_total'] = bcadd($serviciosAgg[$key]['monto_total'], $total, 2);
        }

        $clientesReportables = $this->filtrarYOrdenarTerceros($clientesAgg, $umbralGeneralStr, $umbralServiciosStr);
        $proveedoresReportables = $this->filtrarYOrdenarTerceros($proveedoresAgg, $umbralGeneralStr, $umbralServiciosStr);
        $serviciosReportables = $this->filtrarYOrdenarTerceros($serviciosAgg, $umbralGeneralStr, $umbralServiciosStr);

        $totalVentasReportables = $this->sumarNetoReportable($clientesReportables);
        $totalComprasReportables = $this->sumarNetoReportable($proveedoresReportables);
        $totalServiciosReportables = $this->sumarNetoReportable($serviciosReportables);

        return [
            'formulario' => 'D-151',
            'descripcion' => 'Declaración Anual de Clientes, Proveedores y Gastos Específicos (DGT Costa Rica — DGT-R-071-2019)',
            'empresa_id' => $empresaId,
            'periodo_fiscal' => (string) $anio,
            'fecha_inicio' => $inicio,
            'fecha_fin' => $fin,
            'umbral_colones' => $umbralColones,
            'umbral_servicios_colones' => TaxReportingService::D151_SERVICES_THRESHOLD_CRC,
            'resumen' => [
                'clientes_reportables' => count($clientesReportables),
                'proveedores_reportables' => count($proveedoresReportables),
                'servicios_reportables' => count($serviciosReportables),
                'total_terceros_reportables' => count($clientesReportables) + count($proveedoresReportables) + count($serviciosReportables),
                'monto_ventas_reportables' => (float) $totalVentasReportables,
                'monto_compras_reportables' => (float) $totalComprasReportables,
                'monto_servicios_reportables' => (float) $totalServiciosReportables,
            ],
            'clientes' => $clientesReportables,
            'proveedores' => $proveedoresReportables,
            'servicios_especificos' => $serviciosReportables,
        ];
    }

    /**
     * Convierte un reporte D-151 en CSV listo para exportación contable / DGT con
     * neutralización estricta contra inyección de fórmulas Excel/Calc (=, +, -, @, \t, \r).
     *
     * @param array<string, mixed> $reporteD151
     */
    public function exportarD151Csv(array $reporteD151): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, [
            'codigo_operacion',
            'tipo_identificacion',
            'numero_identificacion',
            'nombre',
            'cantidad_documentos',
            'monto_neto',
            'monto_impuesto',
            'monto_total',
        ]);

        $clientes = is_array($reporteD151['clientes'] ?? null) ? $reporteD151['clientes'] : [];
        $proveedores = is_array($reporteD151['proveedores'] ?? null) ? $reporteD151['proveedores'] : [];
        $servicios = is_array($reporteD151['servicios_especificos'] ?? null) ? $reporteD151['servicios_especificos'] : [];

        foreach (array_merge($clientes, $proveedores, $servicios) as $row) {
            fputcsv($handle, [
                $this->converter->sanitizeCsvCell((string) ($row['codigo_operacion'] ?? '')),
                $this->converter->sanitizeCsvCell((string) ($row['tipo_identificacion'] ?? '')),
                $this->converter->sanitizeCsvCell((string) ($row['numero_identificacion'] ?? '')),
                $this->converter->sanitizeCsvCell((string) ($row['nombre'] ?? '')),
                (int) ($row['cantidad_documentos'] ?? 0),
                BcMath::decimal($row['monto_neto'] ?? 0),
                BcMath::decimal($row['monto_impuesto'] ?? 0),
                BcMath::decimal($row['monto_total'] ?? 0),
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return is_string($csv) ? $csv : '';
    }

    /**
     * @param array<string, array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, cantidad_documentos: int, monto_neto: numeric-string, monto_impuesto: numeric-string, monto_total: numeric-string}> $rows
     * @param numeric-string $umbralGeneralStr
     * @param numeric-string $umbralServiciosStr
     * @return list<array<string, mixed>>
     */
    private function filtrarYOrdenarTerceros(array $rows, string $umbralGeneralStr, string $umbralServiciosStr): array
    {
        $filtered = [];
        foreach ($rows as $row) {
            $esServicio = in_array(strtoupper($row['codigo_operacion']), self::D151_SERVICE_CODES, true);
            $umbralAplicable = $esServicio ? $umbralServiciosStr : $umbralGeneralStr;

            if (bccomp($row['monto_neto'], $umbralAplicable, 2) >= 0) {
                $filtered[] = [
                    'codigo_operacion' => $row['codigo_operacion'],
                    'tipo_identificacion' => $row['tipo_identificacion'],
                    'numero_identificacion' => $row['numero_identificacion'],
                    'nombre' => $row['nombre'],
                    'cantidad_documentos' => $row['cantidad_documentos'],
                    'monto_neto' => (float) $row['monto_neto'],
                    'monto_impuesto' => (float) $row['monto_impuesto'],
                    'monto_total' => (float) $row['monto_total'],
                ];
            }
        }

        usort($filtered, static fn (array $a, array $b): int => $b['monto_neto'] <=> $a['monto_neto']);

        return $filtered;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return numeric-string
     */
    private function sumarNetoReportable(array $rows): string
    {
        $total = '0.00';
        foreach ($rows as $row) {
            $total = bcadd($total, BcMath::decimal($row['monto_neto']), 2);
        }

        return $total;
    }
}
