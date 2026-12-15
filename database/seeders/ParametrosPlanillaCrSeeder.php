<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ParametroPlanilla;
use Illuminate\Database\Seeder;

/**
 * Siembra los parámetros regulatorios vigentes de Planilla, CCSS, INS,
 * Impuesto al Salario (Art. 33–34 LISR) y prestaciones laborales de Costa Rica.
 *
 * Totalmente idempotente y versionado por `vigente_desde` (FASE 56 — DOM-12 / FASE 26.1).
 */
class ParametrosPlanillaCrSeeder extends Seeder
{
    public function run(): void
    {
        $vigencia = '2025-01-01';

        /** @var list<array<string, mixed>> $parametros */
        $parametros = [
            // ── CCSS Cuota Obrera (10.67% total) ────────────────────────────────
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_OBRERO,
                'clave' => 'sem_obrero',
                'nombre' => 'CCSS Seguro de Enfermedad y Maternidad (SEM) Obrero',
                'porcentaje' => '5.5000',
                'orden' => 1,
                'descripcion' => 'Aporte obrero SEM vigente CCSS Costa Rica',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_OBRERO,
                'clave' => 'ivm_obrero',
                'nombre' => 'CCSS Invalidez, Vejez y Muerte (IVM) Obrero',
                'porcentaje' => '4.1700',
                'orden' => 2,
                'descripcion' => 'Aporte obrero IVM vigente tras ajuste trienal CCSS',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_OBRERO,
                'clave' => 'bp_obrero',
                'nombre' => 'Banco Popular (Aporte Obrero Obligatorio)',
                'porcentaje' => '1.0000',
                'orden' => 3,
                'descripcion' => 'Ley Orgánica Banco Popular (1.00% obrero)',
            ],

            // ── CCSS Cuota Patronal + Otras Instituciones + LPT (26.67% total) ──
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_PATRONAL,
                'clave' => 'sem_patronal',
                'nombre' => 'CCSS SEM Patronal',
                'porcentaje' => '9.2500',
                'orden' => 1,
                'descripcion' => 'Seguro de Enfermedad y Maternidad patronal',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_PATRONAL,
                'clave' => 'ivm_patronal',
                'nombre' => 'CCSS IVM Patronal',
                'porcentaje' => '5.4200',
                'orden' => 2,
                'descripcion' => 'Invalidez, Vejez y Muerte patronal vigente',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_PATRONAL,
                'clave' => 'bp_patronal',
                'nombre' => 'Cuota Patronal Banco Popular',
                'porcentaje' => '0.2500',
                'orden' => 3,
                'descripcion' => 'Aporte patronal Banco Popular (0.25%)',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_PATRONAL,
                'clave' => 'fodesaf',
                'nombre' => 'Asignaciones Familiares (FODESAF)',
                'porcentaje' => '5.0000',
                'orden' => 4,
                'descripcion' => 'Fondo de Desarrollo Social y Asignaciones Familiares',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_PATRONAL,
                'clave' => 'imas',
                'nombre' => 'Instituto Mixto de Ayuda Social (IMAS)',
                'porcentaje' => '0.5000',
                'orden' => 5,
                'descripcion' => 'Aporte patronal IMAS',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_PATRONAL,
                'clave' => 'ina',
                'nombre' => 'Instituto Nacional de Aprendizaje (INA)',
                'porcentaje' => '1.5000',
                'orden' => 6,
                'descripcion' => 'Aporte patronal INA',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_PATRONAL,
                'clave' => 'bp_lpt',
                'nombre' => 'Aporte Patronal Banco Popular (LPT)',
                'porcentaje' => '0.2500',
                'orden' => 7,
                'descripcion' => 'Ley de Protección al Trabajador — Banco Popular',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_PATRONAL,
                'clave' => 'fcl_lpt',
                'nombre' => 'Fondo de Capitalización Laboral (FCL)',
                'porcentaje' => '1.5000',
                'orden' => 8,
                'descripcion' => 'Ley de Protección al Trabajador — FCL',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_PATRONAL,
                'clave' => 'opc_lpt',
                'nombre' => 'Fondo de Pensiones Complementarias (OPC)',
                'porcentaje' => '2.0000',
                'orden' => 9,
                'descripcion' => 'Ley de Protección al Trabajador — Pensión Complementaria',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_CCSS_PATRONAL,
                'clave' => 'ins_lpt',
                'nombre' => 'Aporte Patronal INS (LPT)',
                'porcentaje' => '1.0000',
                'orden' => 10,
                'descripcion' => 'Ley de Protección al Trabajador — INS',
            ],

            // ── INS Riesgos del Trabajo ────────────────────────────────────────
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_INS_RIESGOS,
                'clave' => 'riesgos_trabajo_estandar',
                'nombre' => 'INS Póliza de Riesgos del Trabajo (Tasa Estándar Oficina)',
                'porcentaje' => '1.0000',
                'orden' => 1,
                'descripcion' => 'Tasa base configurable según clase de riesgo de la actividad económica',
            ],

            // ── Tramos Progresivos Impuesto al Salario (Art. 33 LISR — DGT CR) ─
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_LISR_TRAMO,
                'clave' => 'tramo_1_exento',
                'nombre' => 'Tramo 1 — Exento (hasta ₡922,000)',
                'porcentaje' => '0.0000',
                'monto_desde' => '0.00',
                'monto_hasta' => '922000.00',
                'orden' => 1,
                'descripcion' => 'Art. 33 LISR tramo exento mensual',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_LISR_TRAMO,
                'clave' => 'tramo_2_10pct',
                'nombre' => 'Tramo 2 — 10% (₡922,000 a ₡1,352,000)',
                'porcentaje' => '10.0000',
                'monto_desde' => '922000.00',
                'monto_hasta' => '1352000.00',
                'orden' => 2,
                'descripcion' => 'Art. 33 LISR sobre exceso de ₡922,000 hasta ₡1,352,000',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_LISR_TRAMO,
                'clave' => 'tramo_3_15pct',
                'nombre' => 'Tramo 3 — 15% (₡1,352,000 a ₡2,373,000)',
                'porcentaje' => '15.0000',
                'monto_desde' => '1352000.00',
                'monto_hasta' => '2373000.00',
                'orden' => 3,
                'descripcion' => 'Art. 33 LISR sobre exceso de ₡1,352,000 hasta ₡2,373,000',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_LISR_TRAMO,
                'clave' => 'tramo_4_20pct',
                'nombre' => 'Tramo 4 — 20% (₡2,373,000 a ₡4,745,000)',
                'porcentaje' => '20.0000',
                'monto_desde' => '2373000.00',
                'monto_hasta' => '4745000.00',
                'orden' => 4,
                'descripcion' => 'Art. 33 LISR sobre exceso de ₡2,373,000 hasta ₡4,745,000',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_LISR_TRAMO,
                'clave' => 'tramo_5_25pct',
                'nombre' => 'Tramo 5 — 25% (exceso de ₡4,745,000)',
                'porcentaje' => '25.0000',
                'monto_desde' => '4745000.00',
                'monto_hasta' => null,
                'orden' => 5,
                'descripcion' => 'Art. 33 LISR sobre exceso de ₡4,745,000',
            ],

            // ── Créditos Fiscales Familiares Mensuales (Art. 34 LISR) ──────────
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_LISR_CREDITO,
                'clave' => 'credito_hijo',
                'nombre' => 'Crédito Fiscal Mensual por Hijo (Art. 34 LISR)',
                'monto_fijo' => '1720.00',
                'orden' => 1,
                'descripcion' => 'Crédito fiscal mensual aplicable por cada hijo dependiente',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_LISR_CREDITO,
                'clave' => 'credito_conyuge',
                'nombre' => 'Crédito Fiscal Mensual por Cónyuge (Art. 34 LISR)',
                'monto_fijo' => '2600.00',
                'orden' => 2,
                'descripcion' => 'Crédito fiscal mensual aplicable por cónyuge',
            ],

            // ── Provisiones y Factores Laborales (Código de Trabajo CR) ────────
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_PRESTACION,
                'clave' => 'aguinaldo_provision',
                'nombre' => 'Provisión Mensual de Aguinaldo (1/12 — Ley 2412)',
                'porcentaje' => '8.3333',
                'orden' => 1,
                'descripcion' => 'Exento de cargas sociales CCSS e Impuesto al Salario',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_PRESTACION,
                'clave' => 'vacaciones_provision',
                'nombre' => 'Provisión Mensual de Vacaciones (Art. 153 CT)',
                'porcentaje' => '4.1667',
                'orden' => 2,
                'descripcion' => '2 semanas por cada 50 semanas continuas (1 día/mes)',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_PRESTACION,
                'clave' => 'hora_extra_simple',
                'nombre' => 'Factor Hora Extra Ordinaria (Art. 139 CT)',
                'porcentaje' => '150.0000',
                'orden' => 3,
                'descripcion' => 'Tiempo y medio (1.5x) del salario ordinario por hora',
            ],
            [
                'vigente_desde' => $vigencia,
                'tipo' => ParametroPlanilla::TIPO_PRESTACION,
                'clave' => 'hora_extra_doble',
                'nombre' => 'Factor Hora Extra Feriado/Descanso (Art. 148 CT)',
                'porcentaje' => '200.0000',
                'orden' => 4,
                'descripcion' => 'Pago doble (2.0x) en días feriados de pago obligatorio o descanso',
            ],

            // ── Tabla de Auxilio de Cesantía (Art. 29 CT — Tope 8 años) ────────
            ['vigente_desde' => $vigencia, 'tipo' => ParametroPlanilla::TIPO_CESANTIA_TRAMO, 'clave' => 'cesantia_anio_1', 'nombre' => 'Cesantía Año 1', 'monto_desde' => '12.00', 'monto_hasta' => '23.99', 'monto_fijo' => '19.50', 'orden' => 1, 'descripcion' => '19.5 días por año trabajado'],
            ['vigente_desde' => $vigencia, 'tipo' => ParametroPlanilla::TIPO_CESANTIA_TRAMO, 'clave' => 'cesantia_anio_2', 'nombre' => 'Cesantía Año 2', 'monto_desde' => '24.00', 'monto_hasta' => '35.99', 'monto_fijo' => '20.00', 'orden' => 2, 'descripcion' => '20.0 días por año trabajado'],
            ['vigente_desde' => $vigencia, 'tipo' => ParametroPlanilla::TIPO_CESANTIA_TRAMO, 'clave' => 'cesantia_anio_3', 'nombre' => 'Cesantía Año 3', 'monto_desde' => '36.00', 'monto_hasta' => '47.99', 'monto_fijo' => '20.50', 'orden' => 3, 'descripcion' => '20.5 días por año trabajado'],
            ['vigente_desde' => $vigencia, 'tipo' => ParametroPlanilla::TIPO_CESANTIA_TRAMO, 'clave' => 'cesantia_anio_4', 'nombre' => 'Cesantía Año 4', 'monto_desde' => '48.00', 'monto_hasta' => '59.99', 'monto_fijo' => '21.00', 'orden' => 4, 'descripcion' => '21.0 días por año trabajado'],
            ['vigente_desde' => $vigencia, 'tipo' => ParametroPlanilla::TIPO_CESANTIA_TRAMO, 'clave' => 'cesantia_anio_5', 'nombre' => 'Cesantía Año 5', 'monto_desde' => '60.00', 'monto_hasta' => '71.99', 'monto_fijo' => '21.24', 'orden' => 5, 'descripcion' => '21.24 días por año trabajado'],
            ['vigente_desde' => $vigencia, 'tipo' => ParametroPlanilla::TIPO_CESANTIA_TRAMO, 'clave' => 'cesantia_anio_6', 'nombre' => 'Cesantía Año 6', 'monto_desde' => '72.00', 'monto_hasta' => '83.99', 'monto_fijo' => '21.50', 'orden' => 6, 'descripcion' => '21.5 días por año trabajado'],
            ['vigente_desde' => $vigencia, 'tipo' => ParametroPlanilla::TIPO_CESANTIA_TRAMO, 'clave' => 'cesantia_anio_7_plus', 'nombre' => 'Cesantía Año 7 a 8 (Tope Legal)', 'monto_desde' => '84.00', 'monto_hasta' => null, 'monto_fijo' => '22.00', 'orden' => 7, 'descripcion' => '22.0 días por año trabajado (máximo 8 años)'],
        ];

        foreach ($parametros as $item) {
            $values = [
                'vigente_hasta' => $item['vigente_hasta'] ?? null,
                'nombre' => $item['nombre'],
                'porcentaje' => $item['porcentaje'] ?? null,
                'monto_desde' => $item['monto_desde'] ?? null,
                'monto_hasta' => $item['monto_hasta'] ?? null,
                'monto_fijo' => $item['monto_fijo'] ?? null,
                'orden' => $item['orden'],
                'descripcion' => $item['descripcion'] ?? null,
                'activo' => true,
            ];

            $existing = ParametroPlanilla::query()
                ->whereDate('vigente_desde', (string) $item['vigente_desde'])
                ->where('tipo', (string) $item['tipo'])
                ->where('clave', (string) $item['clave'])
                ->first();

            if ($existing !== null) {
                $existing->update($values);
            } else {
                ParametroPlanilla::create(array_merge([
                    'vigente_desde' => $item['vigente_desde'],
                    'tipo' => $item['tipo'],
                    'clave' => $item['clave'],
                ], $values));
            }
        }
    }
}
