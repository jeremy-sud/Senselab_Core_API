<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\API\ReportFilterDTO;
use App\Models\CuentaContable;
use App\Models\DetalleAsiento;
use App\Models\Pago;
use App\Models\PagoCuentaCobrar;
use App\Models\PagoCuentaPagar;
use App\Models\Venta;
use App\Support\Cache\TenantCacheVersion;
use App\Support\Money\BcMath;
use Illuminate\Support\Facades\Cache;

class ReportingService
{
    /**
     * Genera Estado de Resultados (P&L).
     *
     * @return array<string, mixed>
     */
    public function estadoResultados(ReportFilterDTO $filtro): array
    {
        $cacheKey = $this->cacheKey('estado_resultados', $filtro);

        /** @var array<string, mixed> */
        return Cache::remember($cacheKey, $this->cacheTtl('estado_resultados'), function () use ($filtro): array {
            $consolidado = $this->consolidarEstadoResultados($filtro);
            $ingresos = $consolidado['total_ingresos'];
            $costos = $consolidado['total_costos'];
            $gastos = $consolidado['total_gastos'];
            $utilidadBruta = bcsub($ingresos, $costos, 2);
            $utilidadNeta = bcsub($utilidadBruta, $gastos, 2);

            $resultado = [
                'tipo_reporte' => 'estado_resultados',
                'periodo' => ['inicio' => $filtro->fechaInicio, 'fin' => $filtro->fechaFin],
                'moneda' => $filtro->moneda,
                'ingresos' => $consolidado['ingresos'],
                'costos_venta' => $consolidado['costos_venta'],
                'gastos_operativos' => $consolidado['gastos_operativos'],
                'totales' => [
                    'total_ingresos' => $ingresos,
                    'total_costos' => $costos,
                    'utilidad_bruta' => $utilidadBruta,
                    'total_gastos' => $gastos,
                    'utilidad_neta' => $utilidadNeta,
                ],
            ];

            if ($filtro->periodoComparacion !== null) {
                $resultado['comparacion'] = $this->generarComparacion($filtro, 'estado_resultados');
            }

            return $resultado;
        });
    }

    /**
     * Genera Balance General histórico exacto a `fechaFin` en bcmath (FASE 66.1).
     *
     * @return array<string, mixed>
     */
    public function balanceGeneral(ReportFilterDTO $filtro): array
    {
        $cacheKey = $this->cacheKey('balance_general', $filtro);

        /** @var array<string, mixed> */
        return Cache::remember($cacheKey, $this->cacheTtl('balance_general'), function () use ($filtro): array {
            $saldosPorCuenta = $this->calcularSaldosHistoricosPorCuenta($filtro);
            $usarHistorico = $saldosPorCuenta !== [];

            $activos = $this->saldosPorNaturaleza($filtro, ['Activo%'], 'deudora', $saldosPorCuenta, $usarHistorico);
            $pasivos = $this->saldosPorNaturaleza($filtro, ['Pasivo%'], 'acreedora', $saldosPorCuenta, $usarHistorico);
            $capital = $this->saldosPorNaturaleza($filtro, ['Patrimonio%'], 'acreedora', $saldosPorCuenta, $usarHistorico);

            $totalActivos = '0.00';
            foreach ($activos as $row) {
                $totalActivos = bcadd($totalActivos, BcMath::decimal($row['saldo'] ?? '0.00', 2), 2);
            }

            $totalPasivos = '0.00';
            foreach ($pasivos as $row) {
                $totalPasivos = bcadd($totalPasivos, BcMath::decimal($row['saldo'] ?? '0.00', 2), 2);
            }

            $totalCapital = '0.00';
            foreach ($capital as $row) {
                $totalCapital = bcadd($totalCapital, BcMath::decimal($row['saldo'] ?? '0.00', 2), 2);
            }

            $resultadoPeriodo = $usarHistorico ? $this->calcularResultadoAcumuladoHasta($filtro) : '0.00';
            if (bccomp($resultadoPeriodo, '0.00', 2) !== 0) {
                $capital[] = [
                    'id' => null,
                    'codigo' => 'RESULTADO',
                    'nombre' => 'Resultado del Período (No Cerrado)',
                    'saldo' => $resultadoPeriodo,
                ];
                $totalCapital = bcadd($totalCapital, $resultadoPeriodo, 2);
            }

            return [
                'tipo_reporte' => 'balance_general',
                'fecha_corte' => $filtro->fechaFin,
                'moneda' => $filtro->moneda,
                'activos' => $activos,
                'pasivos' => $pasivos,
                'capital' => $capital,
                'totales' => [
                    'total_activos' => $totalActivos,
                    'total_pasivos' => $totalPasivos,
                    'total_capital' => $totalCapital,
                    'resultado_periodo' => $resultadoPeriodo,
                    'diferencia' => bcsub($totalActivos, bcadd($totalPasivos, $totalCapital, 2), 2),
                ],
            ];
        });
    }

    /**
     * Genera Flujo de Caja sin doble conteo y excluyendo ventas anuladas/eliminadas (FASE 66.1).
     *
     * @return array<string, mixed>
     */
    public function flujoCaja(ReportFilterDTO $filtro): array
    {
        $cacheKey = $this->cacheKey('flujo_caja', $filtro);

        /** @var array<string, mixed> */
        return Cache::remember($cacheKey, $this->cacheTtl('flujo_caja'), function () use ($filtro): array {
            // Ingresos: pagos directos de clientes (excluyendo los vinculados a CxC para evitar doble conteo)
            $ingresosPagos = BcMath::decimal(
                Pago::where('empresa_id', $filtro->empresaId)
                    ->where('eliminado', false)
                    ->whereBetween('fecha_pago', [$filtro->fechaInicio, $filtro->fechaFin])
                    ->whereNotNull('cliente_id')
                    ->whereNull('cuenta_por_cobrar_id')
                    ->where('estado', 'completado')
                    ->when($filtro->moneda !== 'CRC', fn ($q) => $q->where('moneda', $filtro->moneda))
                    ->sum('monto'),
                2
            );

            // Ventas de contado activas (excluyendo anuladas/eliminadas)
            $ventasEfectivo = BcMath::decimal(
                Venta::where('empresa_id', $filtro->empresaId)
                    ->where('eliminado', false)
                    ->whereNotIn('estado_venta', ['Anulada', 'anulada', 'Cancelada', 'cancelada'])
                    ->whereBetween('fecha_venta', [$filtro->fechaInicio, $filtro->fechaFin])
                    ->where('condicion_pago', 'contado')
                    ->when($filtro->sucursalId, fn ($q) => $q->where('sucursal_id', $filtro->sucursalId))
                    ->sum('monto_total_venta'),
                2
            );

            // Egresos: pagos directos a proveedores (excluyendo los vinculados a CxP para evitar doble conteo)
            $egresosPagos = BcMath::decimal(
                Pago::where('empresa_id', $filtro->empresaId)
                    ->where('eliminado', false)
                    ->whereBetween('fecha_pago', [$filtro->fechaInicio, $filtro->fechaFin])
                    ->whereNotNull('proveedor_id')
                    ->whereNull('cuenta_por_pagar_id')
                    ->where('estado', 'completado')
                    ->when($filtro->moneda !== 'CRC', fn ($q) => $q->where('moneda', $filtro->moneda))
                    ->sum('monto'),
                2
            );

            // Cobros efectivos registrados en pagos_cuentas_cobrar por fecha_pago
            $cobrosCxC = BcMath::decimal(
                PagoCuentaCobrar::join('cuentas_por_cobrar', 'pagos_cuentas_cobrar.cuenta_por_cobrar_id', '=', 'cuentas_por_cobrar.id')
                    ->where('cuentas_por_cobrar.empresa_id', $filtro->empresaId)
                    ->where('cuentas_por_cobrar.eliminado', false)
                    ->where('pagos_cuentas_cobrar.eliminado', false)
                    ->whereBetween('pagos_cuentas_cobrar.fecha_pago', [$filtro->fechaInicio, $filtro->fechaFin])
                    ->when($filtro->moneda !== 'CRC', fn ($q) => $q->where('pagos_cuentas_cobrar.moneda', $filtro->moneda))
                    ->sum('pagos_cuentas_cobrar.monto_pago'),
                2
            );

            // Pagos efectivos registrados en pagos_cuentas_pagar por fecha_pago
            $pagosCxP = BcMath::decimal(
                PagoCuentaPagar::join('cuentas_por_pagar', 'pagos_cuentas_pagar.cuenta_por_pagar_id', '=', 'cuentas_por_pagar.id')
                    ->where('cuentas_por_pagar.empresa_id', $filtro->empresaId)
                    ->where('cuentas_por_pagar.eliminado', false)
                    ->where('pagos_cuentas_pagar.eliminado', false)
                    ->whereBetween('pagos_cuentas_pagar.fecha_pago', [$filtro->fechaInicio, $filtro->fechaFin])
                    ->when($filtro->moneda !== 'CRC', fn ($q) => $q->where('pagos_cuentas_pagar.moneda', $filtro->moneda))
                    ->sum('pagos_cuentas_pagar.monto_pago'),
                2
            );

            $totalIngresos = bcadd(bcadd($ingresosPagos, $ventasEfectivo, 2), $cobrosCxC, 2);
            $totalEgresos = bcadd($egresosPagos, $pagosCxP, 2);
            $flujoNeto = bcsub($totalIngresos, $totalEgresos, 2);

            return [
                'tipo_reporte' => 'flujo_caja',
                'periodo' => ['inicio' => $filtro->fechaInicio, 'fin' => $filtro->fechaFin],
                'moneda' => $filtro->moneda,
                'actividades_operativas' => [
                    'cobros_clientes' => $ingresosPagos,
                    'ventas_contado' => $ventasEfectivo,
                    'cobros_cuentas_cobrar' => $cobrosCxC,
                    'pagos_proveedores' => '-' . $egresosPagos,
                    'pagos_cuentas_pagar' => '-' . $pagosCxP,
                ],
                'totales' => [
                    'total_ingresos' => $totalIngresos,
                    'total_egresos' => $totalEgresos,
                    'flujo_neto' => $flujoNeto,
                ],
            ];
        });
    }

    /**
     * Genera reporte según tipo solicitado.
     *
     * @return array<string, mixed>
     */
    public function generar(ReportFilterDTO $filtro): array
    {
        return match ($filtro->tipoReporte) {
            'estado_resultados' => $this->estadoResultados($filtro),
            'balance_general' => $this->balanceGeneral($filtro),
            'flujo_caja' => $this->flujoCaja($filtro),
            default => throw new \InvalidArgumentException("Tipo de reporte no soportado: {$filtro->tipoReporte}"),
        };
    }

    /**
     * Invalida cache de reportes para un tenant.
     */
    public function invalidarCache(int $empresaId): void
    {
        TenantCacheVersion::bump($empresaId, 'reportes');
    }

    // ─── Helpers ──────────────────────────────────────────────────

    /**
     * Calcula saldos acumulados (debe/haber) por cuenta desde asientos mayorizados hasta `fechaFin`.
     *
     * @return array<int, array{debe: numeric-string, haber: numeric-string}>
     */
    private function calcularSaldosHistoricosPorCuenta(ReportFilterDTO $filtro): array
    {
        $rows = DetalleAsiento::join('asientos_contables', 'detalle_asientos.asiento_contable_id', '=', 'asientos_contables.id')
            ->where('asientos_contables.empresa_id', $filtro->empresaId)
            ->where('asientos_contables.eliminado', false)
            ->where('detalle_asientos.eliminado', false)
            ->whereIn('asientos_contables.estado', ['Mayorizado', 'Confirmado'])
            ->whereDate('asientos_contables.fecha_asiento', '<=', $filtro->fechaFin)
            ->groupBy('detalle_asientos.cuenta_contable_id')
            ->selectRaw(
                'detalle_asientos.cuenta_contable_id, '
                . 'COALESCE(SUM(detalle_asientos.debe), 0) as total_debe, '
                . 'COALESCE(SUM(detalle_asientos.haber), 0) as total_haber'
            )
            ->get();

        $saldos = [];
        foreach ($rows as $row) {
            $cuentaId = (int) $row->getAttribute('cuenta_contable_id');
            $saldos[$cuentaId] = [
                'debe' => BcMath::decimal($row->getAttribute('total_debe') ?? 0, 2),
                'haber' => BcMath::decimal($row->getAttribute('total_haber') ?? 0, 2),
            ];
        }

        return $saldos;
    }

    /**
     * Resultado neto acumulado de cuentas de resultados (Ingresos - Costos - Gastos) hasta `fechaFin`.
     *
     * @return numeric-string
     */
    private function calcularResultadoAcumuladoHasta(ReportFilterDTO $filtro): string
    {
        $rows = DetalleAsiento::join('asientos_contables', 'detalle_asientos.asiento_contable_id', '=', 'asientos_contables.id')
            ->join('cuentas_contables', 'detalle_asientos.cuenta_contable_id', '=', 'cuentas_contables.id')
            ->join('tipos_cuentas', 'cuentas_contables.tipo_cuenta_id', '=', 'tipos_cuentas.id')
            ->where('asientos_contables.empresa_id', $filtro->empresaId)
            ->where('asientos_contables.eliminado', false)
            ->where('detalle_asientos.eliminado', false)
            ->whereIn('asientos_contables.estado', ['Mayorizado', 'Confirmado'])
            ->whereDate('asientos_contables.fecha_asiento', '<=', $filtro->fechaFin)
            ->where(static function ($q): void {
                $q->where('tipos_cuentas.nombre', 'like', 'Ingreso%')
                    ->orWhere('tipos_cuentas.nombre', 'like', 'Costo%')
                    ->orWhere('tipos_cuentas.nombre', 'like', 'Gasto%');
            })
            ->groupBy('tipos_cuentas.nombre')
            ->selectRaw(
                'tipos_cuentas.nombre as tipo_nombre, '
                . 'COALESCE(SUM(detalle_asientos.debe), 0) as total_debe, '
                . 'COALESCE(SUM(detalle_asientos.haber), 0) as total_haber'
            )
            ->get();

        $resultado = '0.00';
        foreach ($rows as $row) {
            $tipo = (string) ($row->getAttribute('tipo_nombre') ?? '');
            $debe = BcMath::decimal($row->getAttribute('total_debe') ?? 0, 2);
            $haber = BcMath::decimal($row->getAttribute('total_haber') ?? 0, 2);

            if (stripos($tipo, 'Ingreso') === 0) {
                $resultado = bcadd($resultado, bcsub($haber, $debe, 2), 2);
            } else {
                $resultado = bcsub($resultado, bcsub($debe, $haber, 2), 2);
            }
        }

        return $resultado;
    }

    /**
     * Saldos acumulados por naturaleza de cuenta (para balance general).
     *
     * @param string[] $nombrePatterns
     * @param array<int, array{debe: numeric-string, haber: numeric-string}> $saldosHistoricos
     * @return array<int, array<string, mixed>>
     */
    private function saldosPorNaturaleza(
        ReportFilterDTO $filtro,
        array $nombrePatterns,
        string $naturaleza,
        array $saldosHistoricos,
        bool $usarHistorico,
    ): array {
        $cuentas = CuentaContable::join('tipos_cuentas', 'cuentas_contables.tipo_cuenta_id', '=', 'tipos_cuentas.id')
            ->where('cuentas_contables.empresa_id', $filtro->empresaId)
            ->where('cuentas_contables.eliminado', false)
            ->where(static function ($q) use ($nombrePatterns): void {
                foreach ($nombrePatterns as $patron) {
                    $q->orWhere('tipos_cuentas.nombre', 'like', $patron);
                }
            })
            ->where('cuentas_contables.activo', true)
            ->where('cuentas_contables.permite_movimientos', true)
            ->select('cuentas_contables.id', 'cuentas_contables.codigo', 'cuentas_contables.nombre', 'cuentas_contables.saldo_actual')
            ->orderBy('cuentas_contables.codigo')
            ->get();

        $result = [];
        foreach ($cuentas as $cuenta) {
            $id = (int) $cuenta->getAttribute('id');
            if ($usarHistorico) {
                $mov = $saldosHistoricos[$id] ?? ['debe' => '0.00', 'haber' => '0.00'];
                $saldo = $naturaleza === 'deudora'
                    ? bcsub($mov['debe'], $mov['haber'], 2)
                    : bcsub($mov['haber'], $mov['debe'], 2);
            } else {
                $saldo = BcMath::decimal($cuenta->getAttribute('saldo_actual') ?? 0, 2);
            }

            $result[] = [
                'id' => $id,
                'codigo' => (string) $cuenta->getAttribute('codigo'),
                'nombre' => (string) $cuenta->getAttribute('nombre'),
                'saldo' => $saldo,
            ];
        }

        return $result;
    }

    /**
     * Genera datos de comparación con período anterior.
     *
     * @return array<string, mixed>
     */
    private function generarComparacion(ReportFilterDTO $filtro, string $tipo): array
    {
        $periodoAnterior = $this->calcularPeriodoAnterior($filtro);

        $filtroAnterior = new ReportFilterDTO(
            empresaId: $filtro->empresaId,
            tipoReporte: $filtro->tipoReporte,
            fechaInicio: $periodoAnterior['inicio'],
            fechaFin: $periodoAnterior['fin'],
            sucursalId: $filtro->sucursalId,
            moneda: $filtro->moneda,
        );

        $datosAnteriores = match ($tipo) {
            'estado_resultados' => (function () use ($filtroAnterior): array {
                $prev = $this->consolidarEstadoResultados($filtroAnterior);

                return [
                    'ingresos' => $prev['total_ingresos'],
                    'gastos' => $prev['total_gastos'],
                    'costos' => $prev['total_costos'],
                ];
            })(),
            default => [],
        };

        return [
            'periodo_anterior' => $periodoAnterior,
            'datos' => $datosAnteriores,
        ];
    }

    /**
     * FASE 57 (PERF-09): Consolida todo el P&L (ingresos, costos y gastos) en una sola consulta SQL
     * agrupada por cuenta + tipo, evitando 6 JOINs redundantes de 4 tablas y sumando en bcmath.
     *
     * @return array{
     *     ingresos: array<int, array<string, mixed>>,
     *     costos_venta: array<int, array<string, mixed>>,
     *     gastos_operativos: array<int, array<string, mixed>>,
     *     total_ingresos: numeric-string,
     *     total_costos: numeric-string,
     *     total_gastos: numeric-string
     * }
     */
    private function consolidarEstadoResultados(ReportFilterDTO $filtro): array
    {
        $rows = DetalleAsiento::join('asientos_contables', 'detalle_asientos.asiento_contable_id', '=', 'asientos_contables.id')
            ->join('cuentas_contables', 'detalle_asientos.cuenta_contable_id', '=', 'cuentas_contables.id')
            ->join('tipos_cuentas', 'cuentas_contables.tipo_cuenta_id', '=', 'tipos_cuentas.id')
            ->where('asientos_contables.empresa_id', $filtro->empresaId)
            ->where('asientos_contables.eliminado', false)
            ->where('detalle_asientos.eliminado', false)
            ->whereBetween('asientos_contables.fecha_asiento', [$filtro->fechaInicio, $filtro->fechaFin])
            ->whereIn('asientos_contables.estado', ['Mayorizado', 'Confirmado'])
            ->where(static function ($q): void {
                $q->where('tipos_cuentas.nombre', 'like', 'Ingreso%')
                    ->orWhere('tipos_cuentas.nombre', 'like', 'Costo%')
                    ->orWhere('tipos_cuentas.nombre', 'like', 'Gasto%');
            })
            ->groupBy('cuentas_contables.id', 'cuentas_contables.codigo', 'cuentas_contables.nombre', 'tipos_cuentas.nombre')
            ->selectRaw(
                'cuentas_contables.id, cuentas_contables.codigo, cuentas_contables.nombre, '
                . 'tipos_cuentas.nombre as tipo_nombre, '
                . 'COALESCE(SUM(detalle_asientos.debe), 0) as total_debe, '
                . 'COALESCE(SUM(detalle_asientos.haber), 0) as total_haber'
            )
            ->orderBy('cuentas_contables.codigo')
            ->get();

        $ingresosDesglose = [];
        $costosDesglose = [];
        $gastosDesglose = [];
        $ingresos = '0.00';
        $costos = '0.00';
        $gastos = '0.00';

        foreach ($rows as $row) {
            $tipoNombre = (string) ($row->getAttribute('tipo_nombre') ?? '');
            $debe = BcMath::decimal($row->getAttribute('total_debe') ?? 0, 2);
            $haber = BcMath::decimal($row->getAttribute('total_haber') ?? 0, 2);

            if (stripos($tipoNombre, 'Ingreso') === 0) {
                $monto = bcsub($haber, $debe, 2);
                $ingresos = bcadd($ingresos, $monto, 2);
                $ingresosDesglose[] = [
                    'id' => $row->getAttribute('id'),
                    'codigo' => $row->getAttribute('codigo'),
                    'nombre' => $row->getAttribute('nombre'),
                    'monto' => $monto,
                ];
            } elseif (stripos($tipoNombre, 'Costo') === 0) {
                $monto = bcsub($debe, $haber, 2);
                $costos = bcadd($costos, $monto, 2);
                $costosDesglose[] = [
                    'id' => $row->getAttribute('id'),
                    'codigo' => $row->getAttribute('codigo'),
                    'nombre' => $row->getAttribute('nombre'),
                    'monto' => $monto,
                ];
            } elseif (stripos($tipoNombre, 'Gasto') === 0) {
                $monto = bcsub($debe, $haber, 2);
                $gastos = bcadd($gastos, $monto, 2);
                $gastosDesglose[] = [
                    'id' => $row->getAttribute('id'),
                    'codigo' => $row->getAttribute('codigo'),
                    'nombre' => $row->getAttribute('nombre'),
                    'monto' => $monto,
                ];
            }
        }

        return [
            'ingresos' => $ingresosDesglose,
            'costos_venta' => $costosDesglose,
            'gastos_operativos' => $gastosDesglose,
            'total_ingresos' => $ingresos,
            'total_costos' => $costos,
            'total_gastos' => $gastos,
        ];
    }

    /**
     * Calcula período anterior según tipo de comparación.
     *
     * @return array{inicio: string, fin: string}
     */
    private function calcularPeriodoAnterior(ReportFilterDTO $filtro): array
    {
        $inicio = \Carbon\Carbon::parse($filtro->fechaInicio);
        $fin = \Carbon\Carbon::parse($filtro->fechaFin);

        return match ($filtro->periodoComparacion) {
            'mes' => [
                'inicio' => $inicio->subMonth()->toDateString(),
                'fin' => $fin->subMonth()->toDateString(),
            ],
            'trimestre' => [
                'inicio' => $inicio->subMonths(3)->toDateString(),
                'fin' => $fin->subMonths(3)->toDateString(),
            ],
            'anio' => [
                'inicio' => $inicio->subYear()->toDateString(),
                'fin' => $fin->subYear()->toDateString(),
            ],
            default => [
                'inicio' => $inicio->subMonth()->toDateString(),
                'fin' => $fin->subMonth()->toDateString(),
            ],
        };
    }

    private function cacheKey(string $tipo, ReportFilterDTO $filtro): string
    {
        $version = TenantCacheVersion::version($filtro->empresaId, 'reportes');
        $parts = [
            "reporte:{$filtro->empresaId}:v{$version}:{$tipo}",
            $filtro->fechaInicio,
            $filtro->fechaFin,
            $filtro->sucursalId ?? 'all',
            $filtro->moneda,
        ];

        return implode(':', $parts);
    }

    private function cacheTtl(string $tipo): int
    {
        /** @var array<string, int> $ttls */
        $ttls = config('cache.report_ttl', []);

        return $ttls[$tipo] ?? 3600; // 1 hora por defecto
    }
}
