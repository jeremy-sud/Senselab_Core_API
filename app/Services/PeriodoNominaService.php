<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\NominaProcesadaEvent;
use App\Exceptions\BusinessException;
use App\Models\AsientoContable;
use App\Models\Configuracion;
use App\Models\CuentaContable;
use App\Models\Empleado;
use App\Models\NominaEmpleado;
use App\Models\OutboxEvent;
use App\Models\PagoNomina;
use App\Models\PeriodoNomina;
use App\Models\PlanillaCcss;
use App\Models\Usuario;
use App\Services\Outbox\OutboxService;
use App\Services\Payroll\CostaRicaPayrollCalculatorService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PeriodoNominaService — Motor transaccional de gestión y procesamiento de planilla CR
 * (Endurecido en FASE 56 — DOM-12 / FASE 26.1).
 */
class PeriodoNominaService
{
    /** @var list<string> */
    private const array ESTADOS_INMUTABLES = ['Cerrado', 'Procesado'];

    private readonly CostaRicaPayrollCalculatorService $calculator;
    private readonly AsientoContableService $asientoService;

    public function __construct(
        ?CostaRicaPayrollCalculatorService $calculator = null,
        ?AsientoContableService $asientoService = null
    ) {
        $this->calculator = $calculator ?? new CostaRicaPayrollCalculatorService();
        $this->asientoService = $asientoService ?? new AsientoContableService();
    }

    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, PeriodoNomina>
     */
    public function listar(int $empresaId, array $filtros = []): LengthAwarePaginator
    {
        $query = PeriodoNomina::where('empresa_id', $empresaId)
            ->where('eliminado', 0)
            ->with(['empresa', 'pagosNomina']);

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        if (!empty($filtros['anio'])) {
            $query->whereYear('fecha_inicio', $filtros['anio']);
        }

        if (!empty($filtros['mes'])) {
            $query->whereMonth('fecha_inicio', $filtros['mes']);
        }

        return $query->orderBy('id', 'desc')->paginate(15);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function crear(int $empresaId, array $data): PeriodoNomina
    {
        $data['estado'] = $data['estado'] ?? 'Abierto';
        $data['activo'] = $data['activo'] ?? 1;

        $periodo = PeriodoNomina::createForTenant($empresaId, $data);

        return $periodo->load(['empresa']);
    }

    public function obtener(int $empresaId, int $id): PeriodoNomina
    {
        return PeriodoNomina::where('empresa_id', $empresaId)
            ->where('eliminado', 0)
            ->with(['empresa', 'pagosNomina.empleado', 'pagosNomina.metodoPago'])
            ->findOrFail($id);
    }

    /**
     * No permite modificar períodos en estado 'Cerrado' o 'Procesado'.
     *
     * @param array<string, mixed> $data
     * @throws ValidationException
     */
    public function actualizar(int $empresaId, int $id, array $data): PeriodoNomina
    {
        $periodo = PeriodoNomina::where('empresa_id', $empresaId)
            ->where('eliminado', 0)
            ->findOrFail($id);

        if (in_array((string) $periodo->estado, self::ESTADOS_INMUTABLES, true)) {
            throw ValidationException::withMessages([
                'periodo' => "No se puede modificar un período de nómina en estado '{$periodo->estado}'.",
            ]);
        }

        $periodo->update($data);

        return $periodo->load(['empresa']);
    }

    /**
     * No permite eliminar períodos cerrados, procesados o con pagos/nóminas asociadas.
     *
     * @throws ValidationException
     */
    public function eliminar(int $empresaId, int $id): bool
    {
        $periodo = PeriodoNomina::where('empresa_id', $empresaId)
            ->where('eliminado', 0)
            ->findOrFail($id);

        if (in_array((string) $periodo->estado, self::ESTADOS_INMUTABLES, true)) {
            throw ValidationException::withMessages([
                'periodo' => "No se puede eliminar un período de nómina en estado '{$periodo->estado}'.",
            ]);
        }

        if ($periodo->pagosNomina()->exists()) {
            throw ValidationException::withMessages([
                'periodo' => 'No se puede eliminar un período con pagos de nómina asociados',
            ]);
        }

        $periodo->update(['eliminado' => 1, 'activo' => 0]);

        return true;
    }

    /**
     * Cerrar un período de nómina (Abierto → Cerrado).
     *
     * @throws ValidationException
     */
    public function cerrar(int $empresaId, int $id): PeriodoNomina
    {
        $periodo = PeriodoNomina::where('empresa_id', $empresaId)
            ->where('eliminado', 0)
            ->findOrFail($id);

        if ($periodo->estado !== 'Abierto') {
            throw ValidationException::withMessages([
                'periodo' => 'Solo se pueden cerrar períodos en estado Abierto',
            ]);
        }

        $periodo->update(['estado' => 'Cerrado']);

        return $periodo->load(['empresa']);
    }

    /**
     * Procesa atómicamente un período de nómina bajo `lockForUpdate()`:
     * 1. Calcula nómina regulatoria CR en `bcmath` para cada empleado activo (CCSS, LISR Art. 33/34, horas extra simples/dobles, INS y provisiones).
     * 2. Persiste `NominaEmpleado` y `PagoNomina` (pendiente de pago) aislados al tenant.
     * 3. Genera la `PlanillaCcss` consolidada lista para exportación SICERE.
     * 4. Registra el `AsientoContable` balanceado de planilla (incluyendo INS, Aguinaldo y Vacaciones cuando `contabilizar_provisiones=true`).
     * 5. Actualiza totales del `PeriodoNomina` y lo transiciona a `'Procesado'` (irreversible).
     *
     * @param array<string, mixed> $opciones
     * @throws ValidationException
     * @throws BusinessException
     */
    public function procesar(int $empresaId, int $id, array $opciones = []): PeriodoNomina
    {
        return DB::transaction(function () use ($empresaId, $id, $opciones): PeriodoNomina {
            /** @var PeriodoNomina $periodo */
            $periodo = PeriodoNomina::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('eliminado', 0)
                ->lockForUpdate()
                ->findOrFail($id);

            if ($periodo->estado === 'Procesado') {
                throw ValidationException::withMessages([
                    'periodo' => 'Este período ya ha sido procesado',
                ]);
            }

            $fechaCalculo = Carbon::parse((string) $periodo->fecha_fin);
            $fechaPago = $periodo->fecha_pago
                ? Carbon::parse((string) $periodo->fecha_pago)
                : $fechaCalculo;

            $empleados = Empleado::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('activo', true)
                ->where('eliminado', false)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var array<int, array<string, mixed>> $ajustesPorEmpleado */
            $ajustesPorEmpleado = [];
            if (is_array($opciones['ajustes_empleados'] ?? null)) {
                foreach ($opciones['ajustes_empleados'] as $ajuste) {
                    if (is_array($ajuste) && isset($ajuste['empleado_id'])) {
                        $ajustesPorEmpleado[(int) $ajuste['empleado_id']] = $ajuste;
                    }
                }
            }

            $porcentajeInsGlobal = isset($opciones['porcentaje_ins_riesgos']) && is_numeric($opciones['porcentaje_ins_riesgos'])
                ? (string) $opciones['porcentaje_ins_riesgos']
                : null;
            $contabilizarProvisiones = (bool) ($opciones['contabilizar_provisiones'] ?? false);

            $totalSalarios = '0.00';
            $totalCcssObrera = '0.00';
            $totalCcssPatronal = '0.00';
            $totalInsRiesgos = '0.00';
            $totalProvisionAguinaldo = '0.00';
            $totalProvisionVacaciones = '0.00';
            $totalRenta = '0.00';
            $totalOtras = '0.00';
            $totalDeducciones = '0.00';
            $totalNeto = '0.00';

            foreach ($empleados as $empleado) {
                $existingNomina = NominaEmpleado::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('periodo_nomina_id', $periodo->id)
                    ->where('empleado_id', $empleado->id)
                    ->where('eliminado', false)
                    ->first();

                $ajuste = $ajustesPorEmpleado[(int) $empleado->id] ?? [];
                $horasExtraSimples = $existingNomina !== null ? (string) ($existingNomina->horas_extras ?? '0') : '0';
                $horasExtraDobles = isset($ajuste['horas_extra_dobles']) ? (string) $ajuste['horas_extra_dobles'] : '0';
                $bonificaciones = $existingNomina !== null ? (string) ($existingNomina->bonificaciones ?? '0') : '0';
                $otrasDeducciones = $existingNomina !== null ? (string) ($existingNomina->otras_deducciones ?? '0') : '0';
                $cantidadHijos = isset($ajuste['cantidad_hijos']) ? max(0, (int) $ajuste['cantidad_hijos']) : 0;
                $aplicaConyuge = (bool) ($ajuste['aplica_conyuge'] ?? false);
                $porcentajeIns = isset($ajuste['porcentaje_ins_riesgos']) && is_numeric($ajuste['porcentaje_ins_riesgos'])
                    ? (string) $ajuste['porcentaje_ins_riesgos']
                    : $porcentajeInsGlobal;

                $calculo = $this->calculator->calcularNominaEmpleado(
                    salarioBase: (string) ($empleado->salario ?? '0.00'),
                    fecha: $fechaCalculo,
                    horasExtraSimples: $horasExtraSimples,
                    horasExtraDobles: $horasExtraDobles,
                    bonificaciones: $bonificaciones,
                    otrasDeducciones: $otrasDeducciones,
                    cantidadHijos: $cantidadHijos,
                    aplicaConyuge: $aplicaConyuge,
                    porcentajeInsRiesgos: $porcentajeIns
                );

                $nominaAttrs = [
                    'periodo_nomina_id' => $periodo->id,
                    'empleado_id' => $empleado->id,
                    'salario_bruto' => $calculo['salario_bruto'],
                    'horas_extras' => $calculo['horas_extras_total'],
                    'monto_horas_extras' => $calculo['monto_horas_extras'],
                    'bonificaciones' => $calculo['bonificaciones'],
                    'total_devengado' => $calculo['total_devengado'],
                    'deducciones_ccss' => $calculo['ccss_obrero'],
                    'deducciones_impuesto_renta' => $calculo['impuesto_renta'],
                    'otras_deducciones' => $calculo['otras_deducciones'],
                    'total_deducciones' => $calculo['total_deducciones'],
                    'salario_neto' => $calculo['salario_neto'],
                    'activo' => true,
                    'eliminado' => false,
                ];

                if ($existingNomina instanceof NominaEmpleado) {
                    $existingNomina->update($nominaAttrs);
                } else {
                    NominaEmpleado::createForTenant($empresaId, $nominaAttrs);
                }

                $existingPago = PagoNomina::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('periodo_nomina_id', $periodo->id)
                    ->where('empleado_id', $empleado->id)
                    ->where('eliminado', false)
                    ->first();

                $pagoAttrs = [
                    'empleado_id' => $empleado->id,
                    'periodo_nomina_id' => $periodo->id,
                    'fecha_pago' => $fechaPago->toDateTimeString(),
                    'monto_bruto' => $calculo['total_devengado'],
                    'total_deducciones' => $calculo['total_deducciones'],
                    'monto_neto_pagado' => $calculo['salario_neto'],
                    'estado' => 'pendiente',
                    'observaciones' => "Planilla procesada período {$periodo->nombre_periodo}",
                    'activo' => true,
                    'eliminado' => false,
                ];

                if ($existingPago instanceof PagoNomina) {
                    if ($existingPago->estado !== 'pagado') {
                        $existingPago->update($pagoAttrs);
                    }
                } else {
                    PagoNomina::createForTenant($empresaId, $pagoAttrs);
                }

                /** @var numeric-string $dev */
                $dev = (string) $calculo['total_devengado'];
                /** @var numeric-string $obr */
                $obr = (string) $calculo['ccss_obrero'];
                /** @var numeric-string $pat */
                $pat = (string) $calculo['ccss_patronal'];
                /** @var numeric-string $ins */
                $ins = (string) $calculo['ins_riesgos'];
                /** @var numeric-string $provAg */
                $provAg = (string) $calculo['provision_aguinaldo'];
                /** @var numeric-string $provVac */
                $provVac = (string) $calculo['provision_vacaciones'];
                /** @var numeric-string $ren */
                $ren = (string) $calculo['impuesto_renta'];
                /** @var numeric-string $otr */
                $otr = (string) $calculo['otras_deducciones'];
                /** @var numeric-string $ded */
                $ded = (string) $calculo['total_deducciones'];
                /** @var numeric-string $net */
                $net = (string) $calculo['salario_neto'];

                $totalSalarios = bcadd($totalSalarios, $dev, 2);
                $totalCcssObrera = bcadd($totalCcssObrera, $obr, 2);
                $totalCcssPatronal = bcadd($totalCcssPatronal, $pat, 2);
                $totalInsRiesgos = bcadd($totalInsRiesgos, $ins, 2);
                $totalProvisionAguinaldo = bcadd($totalProvisionAguinaldo, $provAg, 2);
                $totalProvisionVacaciones = bcadd($totalProvisionVacaciones, $provVac, 2);
                $totalRenta = bcadd($totalRenta, $ren, 2);
                $totalOtras = bcadd($totalOtras, $otr, 2);
                $totalDeducciones = bcadd($totalDeducciones, $ded, 2);
                $totalNeto = bcadd($totalNeto, $net, 2);
            }

            // Generar/actualizar Planilla CCSS consolidada para el período
            $periodoCcss = $fechaCalculo->format('Y-m');
            $totalPagarCcss = bcadd($totalCcssObrera, $totalCcssPatronal, 2);

            $planillaCcss = PlanillaCcss::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('periodo_nomina_id', $periodo->id)
                ->where('eliminado', false)
                ->first();

            $planillaAttrs = [
                'periodo_nomina_id' => $periodo->id,
                'periodo' => $periodoCcss,
                'fecha_generacion' => now()->toDateString(),
                'total_empleados' => $empleados->count(),
                'total_salarios' => $totalSalarios,
                'total_cuota_obrera' => $totalCcssObrera,
                'total_cuota_patronal' => $totalCcssPatronal,
                'total_a_pagar' => $totalPagarCcss,
                'estado' => 'borrador',
                'notas' => "Generada automáticamente al procesar período {$periodo->nombre_periodo}",
                'eliminado' => false,
            ];

            if ($planillaCcss instanceof PlanillaCcss) {
                if (! in_array((string) $planillaCcss->estado, ['enviada', 'pagada'], true)) {
                    $planillaCcss->update($planillaAttrs);
                }
            } else {
                PlanillaCcss::createForTenant($empresaId, $planillaAttrs);
            }

            // Generar AsientoContable balanceado de planilla (cuando el tenant dispone de catálogo contable)
            if (bccomp($totalSalarios, '0.00', 2) > 0) {
                $this->generarAsientoPlanillaSiConfigurado(
                    empresaId: $empresaId,
                    periodo: $periodo,
                    fechaAsiento: $fechaCalculo,
                    totalSalarios: $totalSalarios,
                    totalCcssObrera: $totalCcssObrera,
                    totalCcssPatronal: $totalCcssPatronal,
                    totalRenta: $totalRenta,
                    totalOtras: $totalOtras,
                    totalNeto: $totalNeto,
                    totalInsRiesgos: $contabilizarProvisiones ? $totalInsRiesgos : '0.00',
                    totalProvisionAguinaldo: $contabilizarProvisiones ? $totalProvisionAguinaldo : '0.00',
                    totalProvisionVacaciones: $contabilizarProvisiones ? $totalProvisionVacaciones : '0.00'
                );
            }

            $periodo->update([
                'total_salarios' => $totalSalarios,
                'total_deducciones' => $totalDeducciones,
                'total_neto' => $totalNeto,
                'estado' => 'Procesado',
            ]);

            $nominaPayload = [
                'periodo_nomina_id' => $periodo->id,
                'nombre_periodo' => $periodo->nombre_periodo,
                'total_empleados' => $empleados->count(),
                'total_salarios' => $totalSalarios,
                'total_deducciones' => $totalDeducciones,
                'total_neto' => $totalNeto,
            ];
            app(OutboxService::class)->record(
                $empresaId,
                'nomina.procesada',
                $nominaPayload,
                'periodo_nomina',
                $periodo->id,
                OutboxEvent::CHANNEL_WEBHOOK
            );
            DB::afterCommit(static function () use ($empresaId, $nominaPayload): void {
                NominaProcesadaEvent::dispatch($empresaId, $nominaPayload, true);
            });

            $fresh = $periodo->fresh(['empresa', 'pagosNomina']) ?? $periodo;
            $fresh->setAttribute('provisiones_calculadas', [
                'ins_riesgos' => $totalInsRiesgos,
                'provision_aguinaldo' => $totalProvisionAguinaldo,
                'provision_vacaciones' => $totalProvisionVacaciones,
                'contabilizadas' => $contabilizarProvisiones,
            ]);

            return $fresh;
        });
    }

    /**
     * Genera asiento contable balanceado de planilla (Partida Doble exacta en bcmath):
     *   DEBE: Gasto Salarios + Gasto Cargas Patronales CCSS (+ INS + Provisiones Aguinaldo/Vacaciones opcionales)
     *   HABER: Salarios por Pagar + CCSS por Pagar + Renta/Otras Retenciones (+ INS/Provisiones por Pagar opcionales)
     *
     * @param numeric-string $totalSalarios
     * @param numeric-string $totalCcssObrera
     * @param numeric-string $totalCcssPatronal
     * @param numeric-string $totalRenta
     * @param numeric-string $totalOtras
     * @param numeric-string $totalNeto
     * @param numeric-string $totalInsRiesgos
     * @param numeric-string $totalProvisionAguinaldo
     * @param numeric-string $totalProvisionVacaciones
     */
    private function generarAsientoPlanillaSiConfigurado(
        int $empresaId,
        PeriodoNomina $periodo,
        Carbon $fechaAsiento,
        string $totalSalarios,
        string $totalCcssObrera,
        string $totalCcssPatronal,
        string $totalRenta,
        string $totalOtras,
        string $totalNeto,
        string $totalInsRiesgos = '0.00',
        string $totalProvisionAguinaldo = '0.00',
        string $totalProvisionVacaciones = '0.00'
    ): ?AsientoContable {
        $cuentaGasto = $this->resolverCuentaHoja($empresaId, 'cuenta_gasto_planilla', ['51', '52', '5']);
        $cuentaPasivoSalarios = $this->resolverCuentaHoja($empresaId, 'cuenta_pasivo_planilla', ['21', '2']);

        if ($cuentaGasto === null || $cuentaPasivoSalarios === null) {
            return null;
        }

        $cuentaPasivoCcss = $this->resolverCuentaHoja($empresaId, 'cuenta_pasivo_ccss', ['2102', '21']) ?? $cuentaPasivoSalarios;
        $cuentaPasivoRenta = $this->resolverCuentaHoja($empresaId, 'cuenta_pasivo_renta', ['2103', '21']) ?? $cuentaPasivoSalarios;
        $cuentaPasivoProvisiones = $this->resolverCuentaHoja($empresaId, 'cuenta_pasivo_provisiones', ['2104', '21']) ?? $cuentaPasivoSalarios;

        $totalProvisiones = bcadd(bcadd($totalInsRiesgos, $totalProvisionAguinaldo, 2), $totalProvisionVacaciones, 2);
        $totalGasto = bcadd(bcadd($totalSalarios, $totalCcssPatronal, 2), $totalProvisiones, 2);
        $totalCcssPorPagar = bcadd($totalCcssObrera, $totalCcssPatronal, 2);
        $totalRetencionesFiscales = bcadd($totalRenta, $totalOtras, 2);

        $detalles = [
            [
                'cuenta_contable_id' => $cuentaGasto->id,
                'debe' => $totalGasto,
                'haber' => '0.00',
                'descripcion' => "Gasto planilla y cargas patronales — {$periodo->nombre_periodo}",
            ],
            [
                'cuenta_contable_id' => $cuentaPasivoSalarios->id,
                'debe' => '0.00',
                'haber' => $totalNeto,
                'descripcion' => "Salarios netos por pagar — {$periodo->nombre_periodo}",
            ],
        ];

        if (bccomp($totalCcssPorPagar, '0.00', 2) > 0) {
            $detalles[] = [
                'cuenta_contable_id' => $cuentaPasivoCcss->id,
                'debe' => '0.00',
                'haber' => $totalCcssPorPagar,
                'descripcion' => "Cuotas obrera y patronal CCSS por pagar — {$periodo->nombre_periodo}",
            ];
        }

        if (bccomp($totalRetencionesFiscales, '0.00', 2) > 0) {
            $detalles[] = [
                'cuenta_contable_id' => $cuentaPasivoRenta->id,
                'debe' => '0.00',
                'haber' => $totalRetencionesFiscales,
                'descripcion' => "Retenciones impuesto salario y otras deducciones — {$periodo->nombre_periodo}",
            ];
        }

        if (bccomp($totalProvisiones, '0.00', 2) > 0) {
            $detalles[] = [
                'cuenta_contable_id' => $cuentaPasivoProvisiones->id,
                'debe' => '0.00',
                'haber' => $totalProvisiones,
                'descripcion' => "INS Riesgos y provisiones Aguinaldo/Vacaciones — {$periodo->nombre_periodo}",
            ];
        }

        $usuarioId = auth()->id() ?? Usuario::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->orderBy('id')
            ->value('id');

        if ($usuarioId === null) {
            return null;
        }

        return $this->asientoService->crear([
            'empresa_id' => $empresaId,
            'usuario_id' => (int) $usuarioId,
            'fecha_asiento' => $fechaAsiento->toDateString(),
            'concepto' => "Asiento de planilla — {$periodo->nombre_periodo}",
            'detalles' => $detalles,
        ]);
    }

    /**
     * @param list<string> $prefijosFallback
     */
    private function resolverCuentaHoja(int $empresaId, string $claveConfig, array $prefijosFallback): ?CuentaContable
    {
        $configId = Configuracion::obtenerPorClave($empresaId, $claveConfig);
        if (is_numeric($configId) && (int) $configId > 0) {
            $cuenta = CuentaContable::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('id', (int) $configId)
                ->where('permite_movimientos', true)
                ->where('activo', true)
                ->where('eliminado', false)
                ->first();
            if ($cuenta instanceof CuentaContable) {
                return $cuenta;
            }
        }

        foreach ($prefijosFallback as $prefijo) {
            $cuenta = CuentaContable::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('codigo', 'like', $prefijo . '%')
                ->where('permite_movimientos', true)
                ->where('activo', true)
                ->where('eliminado', false)
                ->orderBy('codigo')
                ->first();
            if ($cuenta instanceof CuentaContable) {
                return $cuenta;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function resumen(int $empresaId, int $id): array
    {
        $periodo = PeriodoNomina::where('empresa_id', $empresaId)
            ->where('eliminado', 0)
            ->with(['pagosNomina'])
            ->findOrFail($id);

        $totales = $periodo->pagosNomina()
            ->where('eliminado', 0)
            ->selectRaw('
                COUNT(*) as total_empleados,
                SUM(monto_bruto) as total_bruto,
                SUM(total_deducciones) as total_deducciones,
                SUM(monto_neto_pagado) as total_neto
            ')
            ->first();

        return [
            'periodo' => [
                'id' => $periodo->id,
                'nombre_periodo' => $periodo->nombre_periodo,
                'fecha_inicio' => $periodo->fecha_inicio,
                'fecha_fin' => $periodo->fecha_fin,
                'estado' => $periodo->estado,
            ],
            'resumen' => [
                'total_empleados' => (int) ($totales?->getAttribute('total_empleados') ?? 0),
                'total_bruto' => number_format((float) ($totales?->getAttribute('total_bruto') ?? 0), 2),
                'total_deducciones' => number_format((float) ($totales?->getAttribute('total_deducciones') ?? 0), 2),
                'total_neto' => number_format((float) ($totales?->getAttribute('total_neto') ?? 0), 2),
            ],
        ];
    }

    /**
     * @return Collection<int, PeriodoNomina>
     */
    public function activos(int $empresaId): Collection
    {
        return PeriodoNomina::where('empresa_id', $empresaId)
            ->where('eliminado', 0)
            ->where('activo', 1)
            ->select('id', 'nombre_periodo', 'fecha_inicio', 'fecha_fin', 'estado')
            ->orderBy('fecha_inicio', 'desc')
            ->get();
    }
}
