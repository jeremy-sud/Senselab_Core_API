<?php

/**
 * Rutas de Nómina y Recursos Humanos
 * - Empleados, Períodos de Nómina, Pagos, Deducciones
 *
 * @package routes/api
 */

use App\Http\Controllers\API\CargoController;
use App\Http\Controllers\API\EmpleadoController;
use App\Http\Controllers\API\PeriodoNominaController;
use App\Http\Controllers\API\PagoNominaController;
use App\Http\Controllers\API\NominaEmpleadoController;
use App\Http\Controllers\API\DeduccionLegalController;
use App\Http\Controllers\API\PlanillaCcssController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Nómina
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

    // ------------------------------------------------------------------------
    // MÓDULO: EMPLEADOS
    // ------------------------------------------------------------------------
    Route::get('/empleados', [EmpleadoController::class, 'index'])
        ->middleware('permission:ver-empleados');
    Route::post('/empleados', [EmpleadoController::class, 'store'])
        ->middleware('permission:crear-empleados');
    Route::get('/empleados/{empleado}', [EmpleadoController::class, 'show'])
        ->middleware('permission:ver-empleados');
    Route::put('/empleados/{empleado}', [EmpleadoController::class, 'update'])
        ->middleware('permission:editar-empleados');
    Route::patch('/empleados/{empleado}', [EmpleadoController::class, 'update'])
        ->middleware('permission:editar-empleados');
    Route::delete('/empleados/{empleado}', [EmpleadoController::class, 'destroy'])
        ->middleware('permission:eliminar-empleados');
    Route::get('/empleados/activos/list', [EmpleadoController::class, 'activos'])
        ->middleware('permission:ver-empleados');
    Route::get('/empleados/sucursal/{sucursalId}', [EmpleadoController::class, 'porSucursal'])
        ->middleware('permission:ver-empleados');
    Route::get('/empleados/cargo/{cargoId}', [EmpleadoController::class, 'porCargo'])
        ->middleware('permission:ver-empleados');

    // ------------------------------------------------------------------------
    // MÓDULO: PERÍODOS DE NÓMINA (RBAC granular por verbo HTTP — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/periodos-nomina/activos/list', [PeriodoNominaController::class, 'activos'])
        ->middleware('permission:ver-nomina');
    Route::get('/periodos-nomina', [PeriodoNominaController::class, 'index'])
        ->middleware('permission:ver-nomina');
    Route::post('/periodos-nomina', [PeriodoNominaController::class, 'store'])
        ->middleware('permission:crear-nomina');
    Route::get('/periodos-nomina/{periodoNomina}', [PeriodoNominaController::class, 'show'])
        ->middleware('permission:ver-nomina');
    Route::put('/periodos-nomina/{periodoNomina}', [PeriodoNominaController::class, 'update'])
        ->middleware('permission:editar-nomina');
    Route::patch('/periodos-nomina/{periodoNomina}', [PeriodoNominaController::class, 'update'])
        ->middleware('permission:editar-nomina');
    Route::delete('/periodos-nomina/{periodoNomina}', [PeriodoNominaController::class, 'destroy'])
        ->middleware('permission:eliminar-nomina');
    Route::post('/periodos-nomina/{id}/cerrar', [PeriodoNominaController::class, 'cerrar'])
        ->middleware('permission:editar-nomina');
    Route::post('/periodos-nomina/{id}/procesar', [PeriodoNominaController::class, 'procesar'])
        ->middleware(['permission:editar-nomina', 'step_up.mfa']);
    Route::get('/periodos-nomina/{id}/resumen', [PeriodoNominaController::class, 'resumen'])
        ->middleware('permission:ver-nomina');

    // ------------------------------------------------------------------------
    // MÓDULO: PAGOS DE NÓMINA (RBAC granular por verbo HTTP — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/pagos-nomina/empleado/{empleadoId}', [PagoNominaController::class, 'porEmpleado'])
        ->middleware('permission:ver-nomina');
    Route::get('/pagos-nomina/resumen/por-metodo-pago', [PagoNominaController::class, 'resumenPorMetodoPago'])
        ->middleware('permission:ver-nomina');
    Route::get('/pagos-nomina/totales/por-periodo', [PagoNominaController::class, 'totalesPorPeriodo'])
        ->middleware('permission:ver-nomina');
    Route::get('/pagos-nomina', [PagoNominaController::class, 'index'])
        ->middleware('permission:ver-nomina');
    Route::post('/pagos-nomina', [PagoNominaController::class, 'store'])
        ->middleware('permission:crear-nomina');
    Route::get('/pagos-nomina/{pagoNomina}', [PagoNominaController::class, 'show'])
        ->middleware('permission:ver-nomina');
    Route::put('/pagos-nomina/{pagoNomina}', [PagoNominaController::class, 'update'])
        ->middleware('permission:editar-nomina');
    Route::patch('/pagos-nomina/{pagoNomina}', [PagoNominaController::class, 'update'])
        ->middleware('permission:editar-nomina');
    Route::delete('/pagos-nomina/{pagoNomina}', [PagoNominaController::class, 'destroy'])
        ->middleware('permission:eliminar-nomina');
    Route::post('/pagos-nomina/{id}/marcar-pagado', [PagoNominaController::class, 'marcarPagado'])
        ->middleware(['permission:editar-nomina', 'throttle:payment_process']);

    // ------------------------------------------------------------------------
    // MÓDULO: NÓMINA DE EMPLEADOS (RBAC granular por verbo HTTP — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/nomina-empleados/periodo/{periodoId}', [NominaEmpleadoController::class, 'porPeriodo'])
        ->middleware('permission:ver-nomina');
    Route::get('/nomina-empleados/empleado/{empleadoId}', [NominaEmpleadoController::class, 'porEmpleado'])
        ->middleware('permission:ver-nomina');
    Route::get('/nomina-empleados/resumen/periodo/{periodoId}', [NominaEmpleadoController::class, 'resumenPorPeriodo'])
        ->middleware('permission:ver-nomina');
    Route::post('/nomina-empleados/{empleado}/calcular-aguinaldo', [NominaEmpleadoController::class, 'calcularAguinaldo'])
        ->middleware(['permission:ver-nomina', 'throttle:60,1']);
    Route::post('/nomina-empleados/{empleado}/calcular-vacaciones', [NominaEmpleadoController::class, 'calcularVacaciones'])
        ->middleware(['permission:ver-nomina', 'throttle:60,1']);
    Route::post('/nomina-empleados/{empleado}/calcular-liquidacion', [NominaEmpleadoController::class, 'calcularLiquidacion'])
        ->middleware(['permission:ver-nomina', 'throttle:60,1']);
    Route::get('/nomina-empleados/{nominaEmpleado}/colilla-pdf', [NominaEmpleadoController::class, 'colillaPdf'])
        ->middleware(['permission:ver-nomina', 'throttle:reports']);
    Route::get('/nomina-empleados', [NominaEmpleadoController::class, 'index'])
        ->middleware('permission:ver-nomina');
    Route::post('/nomina-empleados', [NominaEmpleadoController::class, 'store'])
        ->middleware('permission:crear-nomina');
    Route::get('/nomina-empleados/{nominaEmpleado}', [NominaEmpleadoController::class, 'show'])
        ->middleware('permission:ver-nomina');
    Route::put('/nomina-empleados/{nominaEmpleado}', [NominaEmpleadoController::class, 'update'])
        ->middleware('permission:editar-nomina');
    Route::patch('/nomina-empleados/{nominaEmpleado}', [NominaEmpleadoController::class, 'update'])
        ->middleware('permission:editar-nomina');
    Route::delete('/nomina-empleados/{nominaEmpleado}', [NominaEmpleadoController::class, 'destroy'])
        ->middleware('permission:eliminar-nomina');

    // ------------------------------------------------------------------------
    // MÓDULO: DEDUCCIONES LEGALES (CCSS, etc.)
    // ------------------------------------------------------------------------
    Route::get('/deducciones-legales', [DeduccionLegalController::class, 'index'])
        ->middleware('permission:ver-deduccion_legal');
    Route::post('/deducciones-legales', [DeduccionLegalController::class, 'store'])
        ->middleware('permission:crear-deduccion_legal');
    Route::get('/deducciones-legales/{deduccionLegal}', [DeduccionLegalController::class, 'show'])
        ->middleware('permission:ver-deduccion_legal');
    Route::put('/deducciones-legales/{deduccionLegal}', [DeduccionLegalController::class, 'update'])
        ->middleware('permission:editar-deduccion_legal');
    Route::patch('/deducciones-legales/{deduccionLegal}', [DeduccionLegalController::class, 'update'])
        ->middleware('permission:editar-deduccion_legal');
    Route::delete('/deducciones-legales/{deduccionLegal}', [DeduccionLegalController::class, 'destroy'])
        ->middleware('permission:eliminar-deduccion_legal');

    // Planillas CCSS
    Route::get('/planillas-ccss/declaracion-d152', [PlanillaCcssController::class, 'declaracionD152'])
        ->middleware(['permission:ver-planilla_ccss', 'throttle:reports']);
    Route::get('/planillas-ccss', [PlanillaCcssController::class, 'index'])
        ->middleware('permission:ver-planilla_ccss');
    Route::post('/planillas-ccss', [PlanillaCcssController::class, 'store'])
        ->middleware('permission:crear-planilla_ccss');
    Route::get('/planillas-ccss/{planillaCcss}/sicere', [PlanillaCcssController::class, 'exportarSicere'])
        ->middleware('permission:ver-planilla_ccss');
    Route::get('/planillas-ccss/{planillaCcss}', [PlanillaCcssController::class, 'show'])
        ->middleware('permission:ver-planilla_ccss');
    Route::put('/planillas-ccss/{planillaCcss}', [PlanillaCcssController::class, 'update'])
        ->middleware('permission:editar-planilla_ccss');
    Route::patch('/planillas-ccss/{planillaCcss}', [PlanillaCcssController::class, 'update'])
        ->middleware('permission:editar-planilla_ccss');
    Route::delete('/planillas-ccss/{planillaCcss}', [PlanillaCcssController::class, 'destroy'])
        ->middleware('permission:eliminar-planilla_ccss');

    // ------------------------------------------------------------------------
    // MÓDULO: CARGOS
    // ------------------------------------------------------------------------
    Route::get('/cargos', [CargoController::class, 'index'])
        ->middleware('permission:ver-cargo');
    Route::post('/cargos', [CargoController::class, 'store'])
        ->middleware('permission:crear-cargo');
    Route::get('/cargos/{cargo}', [CargoController::class, 'show'])
        ->middleware('permission:ver-cargo');
    Route::put('/cargos/{cargo}', [CargoController::class, 'update'])
        ->middleware('permission:editar-cargo');
    Route::patch('/cargos/{cargo}', [CargoController::class, 'update'])
        ->middleware('permission:editar-cargo');
    Route::delete('/cargos/{cargo}', [CargoController::class, 'destroy'])
        ->middleware('permission:eliminar-cargo');
});
