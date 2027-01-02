<?php

/**
 * Rutas de Contabilidad
 * - Cuentas Contables, Asientos, Presupuestos, Tipos de Cambio
 *
 * @package routes/api
 */

use App\Http\Controllers\API\CuentaContableController;
use App\Http\Controllers\API\TipoCuentaController;
use App\Http\Controllers\API\AsientoContableController;
use App\Http\Controllers\API\ConciliacionBancariaController;
use App\Http\Controllers\API\DetalleAsientoController;
use App\Http\Controllers\API\PresupuestoController;
use App\Http\Controllers\API\DetallePresupuestoController;
use App\Http\Controllers\API\TipoCambioHistorialController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Contabilidad
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

    // ------------------------------------------------------------------------
    // MÓDULO: CUENTAS CONTABLES (RBAC granular por verbo HTTP — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/cuentas-contables/arbol/completo', [CuentaContableController::class, 'arbol'])
        ->middleware('permission:ver-cuentas_contables');
    Route::get('/cuentas-contables/tipo/{tipoCuentaId}', [CuentaContableController::class, 'porTipo'])
        ->middleware('permission:ver-cuentas_contables');
    Route::get('/cuentas-contables/codigo/{codigo}', [CuentaContableController::class, 'porCodigo'])
        ->middleware('permission:ver-cuentas_contables');
    Route::get('/cuentas-contables/naturaleza/{naturaleza}', [CuentaContableController::class, 'porNaturaleza'])
        ->middleware('permission:ver-cuentas_contables');
    Route::get('/cuentas-contables/movimientos/list', [CuentaContableController::class, 'paraMovimientos'])
        ->middleware('permission:ver-cuentas_contables');
    Route::get('/cuentas-contables', [CuentaContableController::class, 'index'])
        ->middleware('permission:ver-cuentas_contables');
    Route::post('/cuentas-contables', [CuentaContableController::class, 'store'])
        ->middleware('permission:crear-cuentas_contables');
    Route::get('/cuentas-contables/{cuentas_contable}', [CuentaContableController::class, 'show'])
        ->middleware('permission:ver-cuentas_contables');
    Route::put('/cuentas-contables/{cuentas_contable}', [CuentaContableController::class, 'update'])
        ->middleware('permission:editar-cuentas_contables');
    Route::patch('/cuentas-contables/{cuentas_contable}', [CuentaContableController::class, 'update'])
        ->middleware('permission:editar-cuentas_contables');
    Route::delete('/cuentas-contables/{cuentas_contable}', [CuentaContableController::class, 'destroy'])
        ->middleware('permission:eliminar-cuentas_contables');

    // Tipos de Cuentas Contables
    Route::get('/tipos-cuentas/naturaleza/{naturaleza}', [TipoCuentaController::class, 'porNaturaleza'])
        ->middleware('permission:ver-tipo_cuenta');
    Route::get('/tipos-cuentas/activos/list', [TipoCuentaController::class, 'activos'])
        ->middleware('permission:ver-tipo_cuenta');
    Route::get('/tipos-cuentas', [TipoCuentaController::class, 'index'])
        ->middleware('permission:ver-tipo_cuenta');
    Route::post('/tipos-cuentas', [TipoCuentaController::class, 'store'])
        ->middleware('permission:crear-tipo_cuenta');
    Route::get('/tipos-cuentas/{tipos_cuenta}', [TipoCuentaController::class, 'show'])
        ->middleware('permission:ver-tipo_cuenta');
    Route::put('/tipos-cuentas/{tipos_cuenta}', [TipoCuentaController::class, 'update'])
        ->middleware('permission:editar-tipo_cuenta');
    Route::patch('/tipos-cuentas/{tipos_cuenta}', [TipoCuentaController::class, 'update'])
        ->middleware('permission:editar-tipo_cuenta');
    Route::delete('/tipos-cuentas/{tipos_cuenta}', [TipoCuentaController::class, 'destroy'])
        ->middleware('permission:eliminar-tipo_cuenta');

    // ------------------------------------------------------------------------
    // MÓDULO: ASIENTOS CONTABLES (RBAC granular por verbo HTTP — SEC-13)
    // ------------------------------------------------------------------------
    Route::post('/asientos-contables/cierre-anual', [AsientoContableController::class, 'cierreAnual'])
        ->middleware(['permission:editar-asientos_contables', 'throttle:30,1']);
    Route::post('/asientos-contables/revaluacion-cambiaria', [AsientoContableController::class, 'revaluacionCambiaria'])
        ->middleware(['permission:editar-asientos_contables', 'throttle:30,1']);
    Route::get('/asientos-contables', [AsientoContableController::class, 'index'])
        ->middleware('permission:ver-asientos_contables');
    Route::post('/asientos-contables', [AsientoContableController::class, 'store'])
        ->middleware(['permission:crear-asientos_contables', 'idempotency']);
    Route::get('/asientos-contables/{asientos_contable}', [AsientoContableController::class, 'show'])
        ->middleware('permission:ver-asientos_contables');
    Route::put('/asientos-contables/{asientos_contable}', [AsientoContableController::class, 'update'])
        ->middleware('permission:editar-asientos_contables');
    Route::patch('/asientos-contables/{asientos_contable}', [AsientoContableController::class, 'update'])
        ->middleware('permission:editar-asientos_contables');
    Route::delete('/asientos-contables/{asientos_contable}', [AsientoContableController::class, 'destroy'])
        ->middleware('permission:eliminar-asientos_contables');
    Route::post('/asientos-contables/{id}/mayorizar', [AsientoContableController::class, 'mayorizar'])
        ->middleware('permission:editar-asientos_contables');
    Route::post('/asientos-contables/{id}/reversar', [AsientoContableController::class, 'reversar'])
        ->middleware(['permission:editar-asientos_contables', 'step_up.mfa']);
    Route::get('/asientos-contables/{id}/validar', [AsientoContableController::class, 'validar'])
        ->middleware('permission:ver-asientos_contables');

    // Detalle de Asientos Contables
    Route::get('/detalle-asientos', [DetalleAsientoController::class, 'index'])
        ->middleware('permission:ver-asientos_contables');
    Route::get('/detalle-asientos/{id}', [DetalleAsientoController::class, 'show'])
        ->middleware('permission:ver-asientos_contables');
    Route::get('/detalle-asientos/cuenta/{cuentaContableId}', [DetalleAsientoController::class, 'porCuenta'])
        ->middleware('permission:ver-asientos_contables');
    Route::get('/detalle-asientos/reportes/libro-mayor', [DetalleAsientoController::class, 'libroMayor'])
        ->middleware(['permission:ver-asientos_contables', 'throttle:reports']);
    Route::get('/detalle-asientos/reportes/balance-comprobacion', [DetalleAsientoController::class, 'balanceComprobacion'])
        ->middleware(['permission:ver-asientos_contables', 'throttle:reports']);

    // ------------------------------------------------------------------------
    // MÓDULO: PRESUPUESTOS FINANCIEROS (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/presupuestos/activos/list', [PresupuestoController::class, 'activos'])
        ->middleware('permission:ver-presupuesto');
    Route::get('/presupuestos', [PresupuestoController::class, 'index'])
        ->middleware('permission:ver-presupuesto');
    Route::post('/presupuestos', [PresupuestoController::class, 'store'])
        ->middleware('permission:crear-presupuesto');
    Route::get('/presupuestos/{presupuesto}', [PresupuestoController::class, 'show'])
        ->middleware('permission:ver-presupuesto');
    Route::put('/presupuestos/{presupuesto}', [PresupuestoController::class, 'update'])
        ->middleware('permission:editar-presupuesto');
    Route::patch('/presupuestos/{presupuesto}', [PresupuestoController::class, 'update'])
        ->middleware('permission:editar-presupuesto');
    Route::delete('/presupuestos/{presupuesto}', [PresupuestoController::class, 'destroy'])
        ->middleware('permission:eliminar-presupuesto');
    Route::post('/presupuestos/{id}/activar', [PresupuestoController::class, 'activar'])
        ->middleware('permission:editar-presupuesto');
    Route::post('/presupuestos/{id}/finalizar', [PresupuestoController::class, 'finalizar'])
        ->middleware('permission:editar-presupuesto');
    Route::get('/presupuestos/{id}/resumen', [PresupuestoController::class, 'resumen'])
        ->middleware('permission:ver-presupuesto');

    // Detalle de Presupuestos
    Route::get('/presupuestos/{presupuestoId}/detalles', [DetallePresupuestoController::class, 'index'])
        ->middleware('permission:ver-detalle_presupuesto');
    Route::post('/detalles-presupuestos', [DetallePresupuestoController::class, 'store'])
        ->middleware('permission:crear-detalle_presupuesto');
    Route::get('/detalles-presupuestos/{id}', [DetallePresupuestoController::class, 'show'])
        ->middleware('permission:ver-detalle_presupuesto');
    Route::put('/detalles-presupuestos/{id}', [DetallePresupuestoController::class, 'update'])
        ->middleware('permission:editar-detalle_presupuesto');
    Route::delete('/detalles-presupuestos/{id}', [DetallePresupuestoController::class, 'destroy'])
        ->middleware('permission:eliminar-detalle_presupuesto');

    // ------------------------------------------------------------------------
    // MÓDULO: TIPOS DE CAMBIO
    // ------------------------------------------------------------------------
    Route::get('/tipos-cambio-historial', [TipoCambioHistorialController::class, 'index'])
        ->middleware('permission:ver-tipos_cambio');
    Route::post('/tipos-cambio-historial', [TipoCambioHistorialController::class, 'store'])
        ->middleware('permission:crear-tipos_cambio');
    Route::get('/tipos-cambio-historial/{tipoCambioHistorial}', [TipoCambioHistorialController::class, 'show'])
        ->middleware('permission:ver-tipos_cambio');
    Route::put('/tipos-cambio-historial/{tipoCambioHistorial}', [TipoCambioHistorialController::class, 'update'])
        ->middleware('permission:editar-tipos_cambio');
    Route::patch('/tipos-cambio-historial/{tipoCambioHistorial}', [TipoCambioHistorialController::class, 'update'])
        ->middleware('permission:editar-tipos_cambio');
    Route::delete('/tipos-cambio-historial/{tipoCambioHistorial}', [TipoCambioHistorialController::class, 'destroy'])
        ->middleware('permission:eliminar-tipos_cambio');
    Route::get('/tipos-cambio/vigente', [TipoCambioHistorialController::class, 'vigente'])
        ->middleware('permission:ver-tipos_cambio');
    Route::post('/tipos-cambio/convertir', [TipoCambioHistorialController::class, 'convertir'])
        ->middleware('permission:ver-tipos_cambio');
    Route::get('/tipos-cambio/moneda', [TipoCambioHistorialController::class, 'porMoneda'])
        ->middleware('permission:ver-tipos_cambio');
    Route::get('/tipos-cambio/fecha/{fecha}', [TipoCambioHistorialController::class, 'porFecha'])
        ->middleware('permission:ver-tipos_cambio');
    Route::get('/tipos-cambio/tendencia', [TipoCambioHistorialController::class, 'tendencia'])
        ->middleware('permission:ver-tipos_cambio');

    // ------------------------------------------------------------------------
    // MÓDULO: CONCILIACIÓN BANCARIA SINPE / ACH (FASE 26.4 — BNCR / BCR / BAC)
    // ------------------------------------------------------------------------
    Route::prefix('conciliaciones')->group(function () {
        Route::get('/', [ConciliacionBancariaController::class, 'index'])
            ->middleware('permission:ver-asientos_contables');
        Route::get('/cuenta/{cuentaBancariaId}/pendientes', [ConciliacionBancariaController::class, 'pendientes'])
            ->middleware('permission:ver-asientos_contables');
        Route::post('/importar-extracto', [ConciliacionBancariaController::class, 'importarExtracto'])
            ->middleware('permission:crear-asientos_contables');
        Route::post('/ejecutar', [ConciliacionBancariaController::class, 'ejecutar'])
            ->middleware('permission:crear-asientos_contables');
        Route::post('/movimientos/{movimientoId}/conciliar', [ConciliacionBancariaController::class, 'conciliarManual'])
            ->middleware('permission:editar-asientos_contables');
        Route::get('/{id}', [ConciliacionBancariaController::class, 'show'])
            ->middleware('permission:ver-asientos_contables');
    });
});
