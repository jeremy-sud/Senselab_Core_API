<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ComprobanteRecibidoElectronico;
use App\Models\DeclaracionTributaria;
use App\Models\OrdenCompra;
use App\Models\Venta;
use Carbon\Carbon;

/**
 * Motor de Reportes Fiscales para la Dirección General de Tributación (DGT — Costa Rica).
 *
 * FASE 26.3:
 * - Declaración Jurada del Impuesto al Valor Agregado (D-104) mensual con desglose por tarifa Ley 9635.
 * - Declaración Anual Resumen de Clientes, Proveedores y Gastos Específicos (D-151, umbral ₡2,500,000).
 * - Resumen tributario anual consolidado y exportación CSV lista para ATV / TRIBU-CR.
 */
class TaxReportingService
{
    public const float D151_DEFAULT_THRESHOLD_CRC = 2500000.00;

    /**
     * Genera la consolidación mensual D-104 (IVA Débito Fiscal vs IVA Crédito Fiscal).
     *
     * @return array<string, mixed>
     */
    public function generarD104(
        int $empresaId,
        int $anio,
        int $mes,
        bool $guardarBorrador = false,
        bool $incluirOrdenesCompra = true
    ): array {
        $inicio = Carbon::create($anio, $mes, 1)->startOfMonth();
        $fin = $inicio->copy()->endOfMonth();
        $periodoFiscal = sprintf('%04d-%02d', $anio, $mes);

        // 1. VENTAS EMITIDAS (IVA Débito Fiscal)
        $ventas = Venta::withoutGlobalScopes()
            ->with(['detalles'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereBetween('fecha_venta', [$inicio->toDateString(), $fin->toDateString()])
            ->whereNotIn('estado_venta', ['Anulada', 'anulada', 'Cancelada', 'cancelada'])
            ->get();

        $ventasGravadasBase = '0.00';
        $ventasExentasBase = '0.00';
        $debitoFiscalBruto = '0.00';
        $notasCreditoBase = '0.00';
        $notasCreditoIva = '0.00';
        $cantidadFacturas = 0;
        $cantidadNotasCredito = 0;

        /** @var array<string, array{tarifa: float, base_imponible: string, impuesto: string}> $desgloseTarifas */
        $desgloseTarifas = [];

        foreach ($ventas as $venta) {
            $esNotaCredito = $this->esNotaCredito((string) ($venta->tipo_comprobante ?? ''));
            $signo = $esNotaCredito ? -1 : 1;

            if ($esNotaCredito) {
                $cantidadNotasCredito++;
            } else {
                $cantidadFacturas++;
            }

            $detalles = $venta->detalles;
            if ($detalles->isNotEmpty()) {
                foreach ($detalles as $det) {
                    $baseLinea = number_format((float) ($det->subtotal_con_descuento ?? $det->subtotal_linea ?? 0), 2, '.', '');
                    $impuestoLinea = number_format((float) ($det->monto_impuesto ?? 0), 2, '.', '');
                    $tasa = round((float) ($det->tasa_impuesto ?? 0), 2);
                    $tasaKey = number_format($tasa, 2, '.', '');

                    if ($esNotaCredito) {
                        $notasCreditoBase = bcadd($notasCreditoBase, $baseLinea, 2);
                        $notasCreditoIva = bcadd($notasCreditoIva, $impuestoLinea, 2);
                    } else {
                        if (bccomp($impuestoLinea, '0.00', 2) > 0) {
                            $ventasGravadasBase = bcadd($ventasGravadasBase, $baseLinea, 2);
                        } else {
                            $ventasExentasBase = bcadd($ventasExentasBase, $baseLinea, 2);
                        }
                        $debitoFiscalBruto = bcadd($debitoFiscalBruto, $impuestoLinea, 2);
                    }

                    if (! isset($desgloseTarifas[$tasaKey])) {
                        $desgloseTarifas[$tasaKey] = [
                            'tarifa' => $tasa,
                            'base_imponible' => '0.00',
                            'impuesto' => '0.00',
                        ];
                    }

                    $desgloseTarifas[$tasaKey]['base_imponible'] = $signo > 0
                        ? bcadd($desgloseTarifas[$tasaKey]['base_imponible'], $baseLinea, 2)
                        : bcsub($desgloseTarifas[$tasaKey]['base_imponible'], $baseLinea, 2);
                    $desgloseTarifas[$tasaKey]['impuesto'] = $signo > 0
                        ? bcadd($desgloseTarifas[$tasaKey]['impuesto'], $impuestoLinea, 2)
                        : bcsub($desgloseTarifas[$tasaKey]['impuesto'], $impuestoLinea, 2);
                }
            } else {
                $baseVenta = number_format((float) ($venta->subtotal_neto_total ?? $venta->subtotal_bruto_total ?? 0), 2, '.', '');
                $ivaVenta = number_format((float) ($venta->monto_impuesto_total ?? 0), 2, '.', '');

                if ($esNotaCredito) {
                    $notasCreditoBase = bcadd($notasCreditoBase, $baseVenta, 2);
                    $notasCreditoIva = bcadd($notasCreditoIva, $ivaVenta, 2);
                } else {
                    if (bccomp($ivaVenta, '0.00', 2) > 0) {
                        $ventasGravadasBase = bcadd($ventasGravadasBase, $baseVenta, 2);
                    } else {
                        $ventasExentasBase = bcadd($ventasExentasBase, $baseVenta, 2);
                    }
                    $debitoFiscalBruto = bcadd($debitoFiscalBruto, $ivaVenta, 2);
                }
            }
        }

        $debitoFiscalNeto = bcsub($debitoFiscalBruto, $notasCreditoIva, 2);
        if (bccomp($debitoFiscalNeto, '0.00', 2) < 0) {
            $debitoFiscalNeto = '0.00';
        }
        $baseImponibleNetaVentas = bcsub(bcadd($ventasGravadasBase, $ventasExentasBase, 2), $notasCreditoBase, 2);

        // 2. COMPRAS / COMPROBANTES RECIBIDOS (IVA Crédito Fiscal)
        $comprobantesRecibidos = ComprobanteRecibidoElectronico::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereBetween('fecha_emision', [$inicio->toDateString(), $fin->toDateString()])
            ->where(static function ($q): void {
                $q->whereIn('mensaje_hacienda', ['Aceptado', 'Aceptado Parcial', 'aceptado'])
                    ->orWhereIn('estado_validacion', ['Aceptado', 'aceptado', 'Aprobado']);
            })
            ->get();

        $creditoComprobantesBase = '0.00';
        $creditoComprobantesIva = '0.00';
        $cantidadComprobantes = 0;

        foreach ($comprobantesRecibidos as $comp) {
            $esNcRecibida = $this->esNotaCredito((string) ($comp->tipo_documento ?? ''));
            $iva = number_format((float) ($comp->monto_impuesto ?? 0), 2, '.', '');
            $total = number_format((float) ($comp->monto_total ?? 0), 2, '.', '');
            $base = bcsub($total, $iva, 2);

            if ($esNcRecibida) {
                $creditoComprobantesBase = bcsub($creditoComprobantesBase, $base, 2);
                $creditoComprobantesIva = bcsub($creditoComprobantesIva, $iva, 2);
            } else {
                $creditoComprobantesBase = bcadd($creditoComprobantesBase, $base, 2);
                $creditoComprobantesIva = bcadd($creditoComprobantesIva, $iva, 2);
            }
            $cantidadComprobantes++;
        }

        $creditoOrdenesBase = '0.00';
        $creditoOrdenesIva = '0.00';
        $cantidadOrdenes = 0;

        if ($incluirOrdenesCompra) {
            $ordenes = OrdenCompra::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('eliminado', false)
                ->whereBetween('fecha_orden', [$inicio->toDateString(), $fin->toDateString()])
                ->whereIn('estado', ['recibida_completa', 'recibida_parcial', 'recibida', 'confirmada', 'aprobada'])
                ->get();

            foreach ($ordenes as $orden) {
                $creditoOrdenesBase = bcadd($creditoOrdenesBase, number_format((float) $orden->subtotal, 2, '.', ''), 2);
                $creditoOrdenesIva = bcadd($creditoOrdenesIva, number_format((float) $orden->impuesto_total, 2, '.', ''), 2);
                $cantidadOrdenes++;
            }
        }

        $creditoFiscalTotal = bcadd($creditoComprobantesIva, $creditoOrdenesIva, 2);
        if (bccomp($creditoFiscalTotal, '0.00', 2) < 0) {
            $creditoFiscalTotal = '0.00';
        }
        $baseComprasTotal = bcadd($creditoComprobantesBase, $creditoOrdenesBase, 2);

        // 3. LIQUIDACIÓN FINAL D-104
        $diferencia = bcsub($debitoFiscalNeto, $creditoFiscalTotal, 2);
        $montoAPagar = bccomp($diferencia, '0.00', 2) > 0 ? $diferencia : '0.00';
        $saldoAFavor = bccomp($diferencia, '0.00', 2) < 0 ? ltrim($diferencia, '-') : '0.00';

        // Formatear desglose por tarifas
        ksort($desgloseTarifas);
        $tarifasResumen = array_values(array_map(static function (array $row): array {
            return [
                'tarifa_porcentaje' => $row['tarifa'],
                'base_imponible' => (float) $row['base_imponible'],
                'impuesto_generado' => (float) $row['impuesto'],
            ];
        }, $desgloseTarifas));

        // 4. Persistencia opcional de borrador en declaraciones_tributarias
        $declaracionId = null;
        if ($guardarBorrador) {
            $existingDeclaracion = DeclaracionTributaria::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('tipo_declaracion', 'D104')
                ->where('periodo_fiscal', $periodoFiscal)
                ->first();

            $declaracionPayload = [
                'fecha_inicio_periodo' => $inicio->toDateString(),
                'fecha_fin_periodo' => $fin->toDateString(),
                'monto_base_imponible' => (float) $baseImponibleNetaVentas,
                'monto_impuesto' => (float) $debitoFiscalNeto,
                'monto_debitos' => (float) $debitoFiscalNeto,
                'monto_creditos' => (float) $creditoFiscalTotal,
                'monto_a_pagar' => (float) $montoAPagar,
                'monto_a_favor' => (float) $saldoAFavor,
                'estado' => 'borrador',
                'notas' => "Consolidado automáticamente por TaxReportingService (D-104 {$periodoFiscal})",
                'eliminado' => false,
            ];

            if ($existingDeclaracion) {
                $existingDeclaracion->update($declaracionPayload);
                $declaracion = $existingDeclaracion;
            } else {
                $declaracion = DeclaracionTributaria::withoutGlobalScopes()->forceCreate(array_merge($declaracionPayload, [
                    'empresa_id' => $empresaId,
                    'tipo_declaracion' => 'D104',
                    'periodo_fiscal' => $periodoFiscal,
                ]));
            }
            $declaracionId = $declaracion->id;
        }

        return [
            'formulario' => 'D-104',
            'descripcion' => 'Declaración Jurada del Impuesto al Valor Agregado (IVA — DGT Costa Rica)',
            'empresa_id' => $empresaId,
            'periodo_fiscal' => $periodoFiscal,
            'fecha_inicio' => $inicio->toDateString(),
            'fecha_fin' => $fin->toDateString(),
            'fecha_limite_presentacion' => $fin->copy()->addMonthNoOverflow()->day(15)->toDateString(),
            'debito_fiscal' => [
                'ventas_gravadas_base' => (float) $ventasGravadasBase,
                'ventas_exentas_base' => (float) $ventasExentasBase,
                'notas_credito_base' => (float) $notasCreditoBase,
                'base_imponible_neta' => (float) $baseImponibleNetaVentas,
                'iva_bruto' => (float) $debitoFiscalBruto,
                'iva_notas_credito' => (float) $notasCreditoIva,
                'iva_debito_neto' => (float) $debitoFiscalNeto,
                'cantidad_facturas' => $cantidadFacturas,
                'cantidad_notas_credito' => $cantidadNotasCredito,
                'desglose_por_tarifa' => $tarifasResumen,
            ],
            'credito_fiscal' => [
                'base_compras_total' => (float) $baseComprasTotal,
                'iva_credito_total' => (float) $creditoFiscalTotal,
                'fuentes' => [
                    'comprobantes_recibidos_fe' => [
                        'cantidad' => $cantidadComprobantes,
                        'base' => (float) $creditoComprobantesBase,
                        'iva' => (float) $creditoComprobantesIva,
                    ],
                    'ordenes_compra_b2b' => [
                        'incluido' => $incluirOrdenesCompra,
                        'cantidad' => $cantidadOrdenes,
                        'base' => (float) $creditoOrdenesBase,
                        'iva' => (float) $creditoOrdenesIva,
                    ],
                ],
            ],
            'liquidacion' => [
                'iva_debito_fiscal' => (float) $debitoFiscalNeto,
                'iva_credito_fiscal' => (float) $creditoFiscalTotal,
                'monto_a_pagar' => (float) $montoAPagar,
                'saldo_a_favor' => (float) $saldoAFavor,
            ],
            'declaracion_borrador_id' => $declaracionId,
        ];
    }

    /**
     * Genera la Declaración Anual D-151 (operaciones con terceros >= umbral ₡2,500,000).
     *
     * @return array<string, mixed>
     */
    public function generarD151(
        int $empresaId,
        int $anio,
        float $umbralColones = self::D151_DEFAULT_THRESHOLD_CRC
    ): array {
        $inicio = Carbon::create($anio, 1, 1)->startOfYear()->toDateString();
        $fin = Carbon::create($anio, 12, 31)->endOfYear()->toDateString();
        $umbralStr = number_format($umbralColones, 2, '.', '');

        // 1. VENTAS ANUALES POR CLIENTE (Código operación DGT: 'V')
        $ventas = Venta::withoutGlobalScopes()
            ->with(['cliente'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereBetween('fecha_venta', [$inicio, $fin])
            ->whereNotIn('estado_venta', ['Anulada', 'anulada', 'Cancelada', 'cancelada'])
            ->whereNotNull('cliente_id')
            ->get();

        /** @var array<string, array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, cantidad_documentos: int, monto_neto: string, monto_impuesto: string, monto_total: string}> $clientesAgg */
        $clientesAgg = [];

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

            $esNc = $this->esNotaCredito((string) ($venta->tipo_comprobante ?? ''));
            $neto = number_format((float) ($venta->subtotal_neto_total ?? $venta->subtotal_bruto_total ?? 0), 2, '.', '');
            $iva = number_format((float) ($venta->monto_impuesto_total ?? 0), 2, '.', '');
            $total = number_format((float) ($venta->monto_total_venta ?? 0), 2, '.', '');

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

        // 2. COMPRAS ANUALES POR PROVEEDOR (Código operación DGT: 'C')
        /** @var array<string, array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, cantidad_documentos: int, monto_neto: string, monto_impuesto: string, monto_total: string}> $proveedoresAgg */
        $proveedoresAgg = [];

        $comprobantes = ComprobanteRecibidoElectronico::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereBetween('fecha_emision', [$inicio, $fin])
            ->where(static function ($q): void {
                $q->whereIn('mensaje_hacienda', ['Aceptado', 'Aceptado Parcial', 'aceptado'])
                    ->orWhereIn('estado_validacion', ['Aceptado', 'aceptado', 'Aprobado']);
            })
            ->get();

        foreach ($comprobantes as $comp) {
            $cedula = trim((string) ($comp->numero_cedula_emisor ?? ''));
            $key = 'P:' . ($cedula !== '' ? $cedula : ('ID-' . $comp->id));

            if (! isset($proveedoresAgg[$key])) {
                $proveedoresAgg[$key] = [
                    'codigo_operacion' => 'C',
                    'tipo_identificacion' => strlen(preg_replace('/\D/', '', $cedula) ?? '') === 10 ? '02' : '01',
                    'numero_identificacion' => $cedula,
                    'nombre' => (string) ($comp->nombre_emisor ?? 'Proveedor'),
                    'cantidad_documentos' => 0,
                    'monto_neto' => '0.00',
                    'monto_impuesto' => '0.00',
                    'monto_total' => '0.00',
                ];
            }

            $esNc = $this->esNotaCredito((string) ($comp->tipo_documento ?? ''));
            $iva = number_format((float) ($comp->monto_impuesto ?? 0), 2, '.', '');
            $total = number_format((float) ($comp->monto_total ?? 0), 2, '.', '');
            $neto = bcsub($total, $iva, 2);

            $proveedoresAgg[$key]['cantidad_documentos']++;
            $proveedoresAgg[$key]['monto_neto'] = $esNc
                ? bcsub($proveedoresAgg[$key]['monto_neto'], $neto, 2)
                : bcadd($proveedoresAgg[$key]['monto_neto'], $neto, 2);
            $proveedoresAgg[$key]['monto_impuesto'] = $esNc
                ? bcsub($proveedoresAgg[$key]['monto_impuesto'], $iva, 2)
                : bcadd($proveedoresAgg[$key]['monto_impuesto'], $iva, 2);
            $proveedoresAgg[$key]['monto_total'] = $esNc
                ? bcsub($proveedoresAgg[$key]['monto_total'], $total, 2)
                : bcadd($proveedoresAgg[$key]['monto_total'], $total, 2);
        }

        $ordenes = OrdenCompra::withoutGlobalScopes()
            ->with(['proveedor'])
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->whereBetween('fecha_orden', [$inicio, $fin])
            ->whereIn('estado', ['recibida_completa', 'recibida_parcial', 'recibida'])
            ->get();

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

            $proveedoresAgg[$key]['cantidad_documentos']++;
            $proveedoresAgg[$key]['monto_neto'] = bcadd($proveedoresAgg[$key]['monto_neto'], number_format((float) $orden->subtotal, 2, '.', ''), 2);
            $proveedoresAgg[$key]['monto_impuesto'] = bcadd($proveedoresAgg[$key]['monto_impuesto'], number_format((float) $orden->impuesto_total, 2, '.', ''), 2);
            $proveedoresAgg[$key]['monto_total'] = bcadd($proveedoresAgg[$key]['monto_total'], number_format((float) $orden->total_orden, 2, '.', ''), 2);
        }

        // 3. Filtrar por umbral DGT (>= ₡2,500,000.00 sobre monto neto acumulado anual)
        $clientesReportables = $this->filtrarYOrdenarTerceros($clientesAgg, $umbralStr);
        $proveedoresReportables = $this->filtrarYOrdenarTerceros($proveedoresAgg, $umbralStr);

        $totalVentasReportables = array_sum(array_column($clientesReportables, 'monto_neto'));
        $totalComprasReportables = array_sum(array_column($proveedoresReportables, 'monto_neto'));

        return [
            'formulario' => 'D-151',
            'descripcion' => 'Declaración Anual de Clientes, Proveedores y Gastos Específicos (DGT Costa Rica)',
            'empresa_id' => $empresaId,
            'periodo_fiscal' => (string) $anio,
            'fecha_inicio' => $inicio,
            'fecha_fin' => $fin,
            'umbral_colones' => $umbralColones,
            'resumen' => [
                'clientes_reportables' => count($clientesReportables),
                'proveedores_reportables' => count($proveedoresReportables),
                'total_terceros_reportables' => count($clientesReportables) + count($proveedoresReportables),
                'monto_ventas_reportables' => round($totalVentasReportables, 2),
                'monto_compras_reportables' => round($totalComprasReportables, 2),
            ],
            'clientes' => $clientesReportables,
            'proveedores' => $proveedoresReportables,
        ];
    }

    /**
     * Convierte un reporte D-151 en CSV listo para exportación contable / DGT.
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

        foreach (array_merge($clientes, $proveedores) as $row) {
            fputcsv($handle, [
                $row['codigo_operacion'],
                $row['tipo_identificacion'],
                $row['numero_identificacion'],
                $row['nombre'],
                $row['cantidad_documentos'],
                number_format((float) $row['monto_neto'], 2, '.', ''),
                number_format((float) $row['monto_impuesto'], 2, '.', ''),
                number_format((float) $row['monto_total'], 2, '.', ''),
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return is_string($csv) ? $csv : '';
    }

    /**
     * Genera el tablero tributario anual consolidado (12 meses D-104 + resumen D-151).
     *
     * @return array<string, mixed>
     */
    public function resumenAnualTributario(int $empresaId, int $anio): array
    {
        $meses = [];
        $totalDebito = '0.00';
        $totalCredito = '0.00';
        $totalAPagar = '0.00';

        for ($mes = 1; $mes <= 12; $mes++) {
            $d104 = $this->generarD104($empresaId, $anio, $mes, false, true);
            $liq = $d104['liquidacion'];

            $totalDebito = bcadd($totalDebito, number_format((float) $liq['iva_debito_fiscal'], 2, '.', ''), 2);
            $totalCredito = bcadd($totalCredito, number_format((float) $liq['iva_credito_fiscal'], 2, '.', ''), 2);
            $totalAPagar = bcadd($totalAPagar, number_format((float) $liq['monto_a_pagar'], 2, '.', ''), 2);

            $meses[] = [
                'mes' => $mes,
                'periodo_fiscal' => $d104['periodo_fiscal'],
                'iva_debito_fiscal' => $liq['iva_debito_fiscal'],
                'iva_credito_fiscal' => $liq['iva_credito_fiscal'],
                'monto_a_pagar' => $liq['monto_a_pagar'],
                'saldo_a_favor' => $liq['saldo_a_favor'],
            ];
        }

        $d151 = $this->generarD151($empresaId, $anio);

        return [
            'empresa_id' => $empresaId,
            'anio' => $anio,
            'd104_anual' => [
                'total_iva_debito' => (float) $totalDebito,
                'total_iva_credito' => (float) $totalCredito,
                'total_monto_a_pagar' => (float) $totalAPagar,
                'meses' => $meses,
            ],
            'd151_resumen' => $d151['resumen'],
        ];
    }

    private function esNotaCredito(string $tipo): bool
    {
        $norm = strtolower(trim($tipo));

        return in_array($norm, ['03', 'nc', 'nota_credito', 'nota de credito', 'nota de crédito'], true);
    }

    /**
     * @param array<string, array{codigo_operacion: string, tipo_identificacion: string, numero_identificacion: string, nombre: string, cantidad_documentos: int, monto_neto: string, monto_impuesto: string, monto_total: string}> $rows
     * @return list<array<string, mixed>>
     */
    private function filtrarYOrdenarTerceros(array $rows, string $umbralStr): array
    {
        $filtered = [];
        foreach ($rows as $row) {
            if (bccomp($row['monto_neto'], $umbralStr, 2) >= 0) {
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
}
