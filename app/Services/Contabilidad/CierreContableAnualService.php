<?php

declare(strict_types=1);

namespace App\Services\Contabilidad;

use App\Exceptions\BusinessException;
use App\Models\AsientoContable;
use App\Models\Configuracion;
use App\Models\CuentaContable;
use App\Models\DetalleAsiento;
use App\Services\AsientoContableService;
use App\Support\Money\BcMath;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de Cierre Contable Anual automatizado (FASE 67.2).
 *
 * Salda las cuentas nominales (Ingresos, Costos y Gastos) del ejercicio fiscal en `bcmath`,
 * traslada la utilidad o pérdida neta a la cuenta patrimonial de Resultados Acumulados
 * mediante un asiento automático mayorizado y cierra el período fiscal en `configuraciones`.
 */
class CierreContableAnualService
{
    public function __construct(
        private readonly AsientoContableService $asientoService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function ejecutarCierreAnual(
        int $empresaId,
        int $anio,
        ?int $cuentaResultadosAcumuladosId = null,
        bool $cerrarPeriodo = true,
        bool $preview = false,
        ?int $usuarioId = null,
    ): array {
        if ($anio < 2000 || $anio > 2100) {
            throw BusinessException::withCode('El año fiscal debe estar entre 2000 y 2100.', 'CIERRE_ANIO_INVALIDO', 422);
        }

        $fechaInicio = "{$anio}-01-01";
        $fechaCierre = "{$anio}-12-31";

        if (! $preview) {
            $cerradoHasta = Configuracion::obtenerPorClave($empresaId, 'contabilidad.periodo_cerrado_hasta');
            if (is_string($cerradoHasta) && $cerradoHasta !== '' && Carbon::parse($fechaCierre)->lessThanOrEqualTo(Carbon::parse($cerradoHasta))) {
                throw BusinessException::withCode(
                    "El período contable hasta {$cerradoHasta} ya se encuentra cerrado.",
                    'PERIODO_CONTABLE_CERRADO',
                    409
                );
            }
        }

        $cuentaResultados = $this->resolverCuentaResultadosAcumulados($empresaId, $cuentaResultadosAcumuladosId);

        $movimientos = DetalleAsiento::query()
            ->select([
                'detalle_asientos.cuenta_contable_id',
                'cuentas_contables.codigo',
                'cuentas_contables.nombre',
                'tipos_cuentas.nombre as tipo_nombre',
                'tipos_cuentas.naturaleza',
            ])
            ->selectRaw('COALESCE(SUM(detalle_asientos.debe), 0) as suma_debe')
            ->selectRaw('COALESCE(SUM(detalle_asientos.haber), 0) as suma_haber')
            ->join('asientos_contables', 'detalle_asientos.asiento_contable_id', '=', 'asientos_contables.id')
            ->join('cuentas_contables', 'detalle_asientos.cuenta_contable_id', '=', 'cuentas_contables.id')
            ->join('tipos_cuentas', 'cuentas_contables.tipo_cuenta_id', '=', 'tipos_cuentas.id')
            ->where('asientos_contables.empresa_id', $empresaId)
            ->where('asientos_contables.eliminado', false)
            ->whereIn('asientos_contables.estado', ['Mayorizado', 'Confirmado'])
            ->whereDate('asientos_contables.fecha_asiento', '>=', $fechaInicio)
            ->whereDate('asientos_contables.fecha_asiento', '<=', $fechaCierre)
            ->whereIn('tipos_cuentas.nombre', ['Ingresos', 'Ingreso', 'Gastos', 'Gasto', 'Costos', 'Costo'])
            ->groupBy(
                'detalle_asientos.cuenta_contable_id',
                'cuentas_contables.codigo',
                'cuentas_contables.nombre',
                'tipos_cuentas.nombre',
                'tipos_cuentas.naturaleza'
            )
            ->orderBy('cuentas_contables.codigo')
            ->get();

        $totalIngresos = '0.00';
        $totalCostosGastos = '0.00';
        /** @var list<array<string, mixed>> $lineas */
        $lineas = [];

        foreach ($movimientos as $mov) {
            $debe = BcMath::decimal($mov->getAttribute('suma_debe') ?? 0, 2);
            $haber = BcMath::decimal($mov->getAttribute('suma_haber') ?? 0, 2);
            $tipo = strtolower((string) $mov->getAttribute('tipo_nombre'));
            $esIngreso = str_starts_with($tipo, 'ingreso');

            if ($esIngreso) {
                $saldo = bcsub($haber, $debe, 2);
                if (bccomp($saldo, '0.00', 2) === 0) {
                    continue;
                }
                $totalIngresos = bcadd($totalIngresos, $saldo, 2);
                // Para saldar un ingreso (acreedor positivo), debitamos la cuenta
                $lineas[] = [
                    'cuenta_contable_id' => (int) $mov->getAttribute('cuenta_contable_id'),
                    'codigo' => (string) $mov->getAttribute('codigo'),
                    'nombre' => (string) $mov->getAttribute('nombre'),
                    'debe' => bccomp($saldo, '0.00', 2) > 0 ? $saldo : '0.00',
                    'haber' => bccomp($saldo, '0.00', 2) < 0 ? BcMath::abs($saldo, 2) : '0.00',
                    'descripcion' => "Cierre cuenta de ingresos {$anio}",
                ];
            } else {
                $saldo = bcsub($debe, $haber, 2);
                if (bccomp($saldo, '0.00', 2) === 0) {
                    continue;
                }
                $totalCostosGastos = bcadd($totalCostosGastos, $saldo, 2);
                // Para saldar costo/gasto (deudor positivo), acreditamos la cuenta
                $lineas[] = [
                    'cuenta_contable_id' => (int) $mov->getAttribute('cuenta_contable_id'),
                    'codigo' => (string) $mov->getAttribute('codigo'),
                    'nombre' => (string) $mov->getAttribute('nombre'),
                    'debe' => bccomp($saldo, '0.00', 2) < 0 ? BcMath::abs($saldo, 2) : '0.00',
                    'haber' => bccomp($saldo, '0.00', 2) > 0 ? $saldo : '0.00',
                    'descripcion' => "Cierre cuenta de costos/gastos {$anio}",
                ];
            }
        }

        $utilidadNeta = bcsub($totalIngresos, $totalCostosGastos, 2);

        if ($lineas !== [] && bccomp($utilidadNeta, '0.00', 2) !== 0) {
            $lineas[] = [
                'cuenta_contable_id' => (int) $cuentaResultados->id,
                'codigo' => (string) $cuentaResultados->codigo,
                'nombre' => (string) $cuentaResultados->nombre,
                'debe' => bccomp($utilidadNeta, '0.00', 2) < 0 ? BcMath::abs($utilidadNeta, 2) : '0.00',
                'haber' => bccomp($utilidadNeta, '0.00', 2) > 0 ? $utilidadNeta : '0.00',
                'descripcion' => bccomp($utilidadNeta, '0.00', 2) > 0
                    ? "Traslado utilidad neta ejercicio {$anio}"
                    : "Traslado pérdida neta ejercicio {$anio}",
            ];
        }

        $asientoCierre = null;
        $periodoCerradoHasta = null;

        if (! $preview) {
            $asientoCierre = DB::transaction(function () use ($empresaId, $anio, $fechaCierre, $lineas, $cerrarPeriodo, $usuarioId, &$periodoCerradoHasta): ?AsientoContable {
                $asiento = null;

                if ($lineas !== []) {
                    $detallesPayload = array_map(static fn (array $l): array => [
                        'cuenta_contable_id' => $l['cuenta_contable_id'],
                        'debe' => $l['debe'],
                        'haber' => $l['haber'],
                        'descripcion' => $l['descripcion'],
                    ], $lineas);

                    $borrador = $this->asientoService->crear([
                        'empresa_id' => $empresaId,
                        'fecha_asiento' => $fechaCierre,
                        'tipo_asiento' => 'Automático',
                        'origen' => 'CierreAnual',
                        'concepto' => "Asiento de cierre contable anual {$anio}",
                        'usuario_id' => $usuarioId ?? Auth::id(),
                        'detalles' => $detallesPayload,
                    ]);

                    $asiento = $this->asientoService->mayorizar($borrador);
                }

                if ($cerrarPeriodo) {
                    $this->registrarPeriodoCerrado($empresaId, $fechaCierre);
                    $periodoCerradoHasta = $fechaCierre;
                }

                return $asiento;
            });
        }

        return [
            'anio' => $anio,
            'fecha_cierre' => $fechaCierre,
            'preview' => $preview,
            'total_ingresos' => $totalIngresos,
            'total_costos_y_gastos' => $totalCostosGastos,
            'utilidad_neta' => $utilidadNeta,
            'cuenta_resultados_acumulados' => [
                'id' => $cuentaResultados->id,
                'codigo' => $cuentaResultados->codigo,
                'nombre' => $cuentaResultados->nombre,
            ],
            'cuentas_saldadas' => max(0, count($lineas) - (bccomp($utilidadNeta, '0.00', 2) !== 0 ? 1 : 0)),
            'lineas' => $lineas,
            'asiento_id' => $asientoCierre?->id,
            'numero_asiento' => $asientoCierre?->numero_asiento,
            'periodo_cerrado_hasta' => $periodoCerradoHasta,
        ];
    }

    private function resolverCuentaResultadosAcumulados(int $empresaId, ?int $cuentaId): CuentaContable
    {
        if ($cuentaId !== null) {
            /** @var CuentaContable|null $cuenta */
            $cuenta = CuentaContable::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('id', $cuentaId)
                ->where('activo', true)
                ->where('eliminado', false)
                ->where('permite_movimientos', true)
                ->first();

            if ($cuenta === null) {
                throw BusinessException::withCode(
                    'La cuenta de Resultados Acumulados indicada no existe, está inactiva o no permite movimientos.',
                    'CUENTA_RESULTADOS_INVALIDA',
                    422
                );
            }

            return $cuenta;
        }

        /** @var CuentaContable|null $auto */
        $auto = CuentaContable::withoutGlobalScopes()
            ->select('cuentas_contables.*')
            ->join('tipos_cuentas', 'cuentas_contables.tipo_cuenta_id', '=', 'tipos_cuentas.id')
            ->where('cuentas_contables.empresa_id', $empresaId)
            ->where('cuentas_contables.activo', true)
            ->where('cuentas_contables.eliminado', false)
            ->where('cuentas_contables.permite_movimientos', true)
            ->whereIn('tipos_cuentas.nombre', ['Patrimonio', 'Capital'])
            ->orderByRaw("CASE WHEN LOWER(cuentas_contables.nombre) LIKE '%resultado%' OR LOWER(cuentas_contables.nombre) LIKE '%utilidad%' THEN 0 ELSE 1 END")
            ->orderBy('cuentas_contables.codigo')
            ->first();

        if ($auto === null) {
            throw BusinessException::withCode(
                'No se encontró una cuenta de Patrimonio activa con movimientos permitidos para Resultados Acumulados.',
                'CUENTA_RESULTADOS_NO_CONFIGURADA',
                422
            );
        }

        return $auto;
    }

    private function registrarPeriodoCerrado(int $empresaId, string $fechaCierre): void
    {
        $config = Configuracion::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('clave', 'contabilidad.periodo_cerrado_hasta')
            ->first();

        if ($config !== null) {
            $config->update([
                'valor' => $fechaCierre,
                'tipo_dato' => Configuracion::TIPO_STRING,
                'activo' => true,
                'eliminado' => false,
            ]);

            return;
        }

        Configuracion::createForTenant($empresaId, [
            'clave' => 'contabilidad.periodo_cerrado_hasta',
            'valor' => $fechaCierre,
            'tipo_dato' => Configuracion::TIPO_STRING,
            'descripcion' => 'Fecha límite del último cierre contable anual ejecutado',
            'activo' => true,
        ]);
    }
}
