<?php

/**
 * Rutas de Transporte
 * - Buses, Rutas, Horarios, Tiquetes
 *
 * @package routes/api
 */

use App\Http\Controllers\API\BusUnidadController;
use App\Http\Controllers\API\ModeloBusController;
use App\Http\Controllers\API\RutaController;
use App\Http\Controllers\API\HorarioRutaController;
use App\Http\Controllers\API\TiqueteDetalleController;
use App\Http\Controllers\API\TransportSelfServiceTicketController;
use App\Http\Controllers\API\TransportTripSeatController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Transporte
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

    // ------------------------------------------------------------------------
    // MÓDULO: BUSES/UNIDADES DE TRANSPORTE (RBAC granular por verbo HTTP — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/buses-unidades/disponibles/list', [BusUnidadController::class, 'disponibles'])
        ->middleware('permission:ver-buses');
    Route::get('/buses-unidades/resumen/flota', [BusUnidadController::class, 'resumenFlota'])
        ->middleware('permission:ver-buses');
    Route::get('/buses-unidades/por-modelo/{modeloId}', [BusUnidadController::class, 'porModelo'])
        ->middleware('permission:ver-buses');
    Route::get('/buses-unidades', [BusUnidadController::class, 'index'])
        ->middleware('permission:ver-buses');
    Route::post('/buses-unidades', [BusUnidadController::class, 'store'])
        ->middleware('permission:crear-buses');
    Route::get('/buses-unidades/{buses_unidade}', [BusUnidadController::class, 'show'])
        ->middleware('permission:ver-buses');
    Route::put('/buses-unidades/{buses_unidade}', [BusUnidadController::class, 'update'])
        ->middleware('permission:editar-buses');
    Route::patch('/buses-unidades/{buses_unidade}', [BusUnidadController::class, 'update'])
        ->middleware('permission:editar-buses');
    Route::delete('/buses-unidades/{buses_unidade}', [BusUnidadController::class, 'destroy'])
        ->middleware('permission:eliminar-buses');

    // Modelos de Buses
    Route::get('/modelos-buses', [ModeloBusController::class, 'index'])
        ->middleware('permission:ver-modelo_bus');
    Route::post('/modelos-buses', [ModeloBusController::class, 'store'])
        ->middleware('permission:crear-modelo_bus');
    Route::get('/modelos-buses/{modelos_bus}', [ModeloBusController::class, 'show'])
        ->middleware('permission:ver-modelo_bus');
    Route::put('/modelos-buses/{modelos_bus}', [ModeloBusController::class, 'update'])
        ->middleware('permission:editar-modelo_bus');
    Route::patch('/modelos-buses/{modelos_bus}', [ModeloBusController::class, 'update'])
        ->middleware('permission:editar-modelo_bus');
    Route::delete('/modelos-buses/{modelos_bus}', [ModeloBusController::class, 'destroy'])
        ->middleware('permission:eliminar-modelo_bus');

    // ------------------------------------------------------------------------
    // MÓDULO: RUTAS DE TRANSPORTE (RBAC granular por verbo HTTP — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/rutas/activas/list', [RutaController::class, 'activas'])
        ->middleware('permission:ver-rutas');
    Route::post('/rutas/calcular-tarifa', [RutaController::class, 'calcularTarifa'])
        ->middleware('permission:ver-rutas');
    Route::get('/rutas', [RutaController::class, 'index'])
        ->middleware('permission:ver-rutas');
    Route::post('/rutas', [RutaController::class, 'store'])
        ->middleware('permission:crear-rutas');
    Route::get('/rutas/{ruta}', [RutaController::class, 'show'])
        ->middleware('permission:ver-rutas');
    Route::put('/rutas/{ruta}', [RutaController::class, 'update'])
        ->middleware('permission:editar-rutas');
    Route::patch('/rutas/{ruta}', [RutaController::class, 'update'])
        ->middleware('permission:editar-rutas');
    Route::delete('/rutas/{ruta}', [RutaController::class, 'destroy'])
        ->middleware('permission:eliminar-rutas');
    Route::get('/rutas/{id}/estadisticas', [RutaController::class, 'estadisticas'])
        ->middleware('permission:ver-rutas');
    Route::get('/rutas/{id}/estimar-combustible', [RutaController::class, 'estimarCombustible'])
        ->middleware('permission:ver-rutas');
    Route::get('/rutas/{id}/auditar-tarifa-aresep', [RutaController::class, 'auditarTarifaAresep'])
        ->middleware('permission:ver-rutas');

    // ------------------------------------------------------------------------
    // MÓDULO: HORARIOS DE RUTA (VIAJES PROGRAMADOS — RBAC granular SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/horarios-ruta/proximos/disponibles', [HorarioRutaController::class, 'proximosDisponibles'])
        ->middleware('permission:ver-rutas');
    Route::get('/horarios-ruta', [HorarioRutaController::class, 'index'])
        ->middleware('permission:ver-rutas');
    Route::post('/horarios-ruta', [HorarioRutaController::class, 'store'])
        ->middleware('permission:crear-rutas');
    Route::get('/horarios-ruta/{horarios_rutum}', [HorarioRutaController::class, 'show'])
        ->middleware('permission:ver-rutas');
    Route::put('/horarios-ruta/{horarios_rutum}', [HorarioRutaController::class, 'update'])
        ->middleware('permission:editar-rutas');
    Route::patch('/horarios-ruta/{horarios_rutum}', [HorarioRutaController::class, 'update'])
        ->middleware('permission:editar-rutas');
    Route::delete('/horarios-ruta/{horarios_rutum}', [HorarioRutaController::class, 'destroy'])
        ->middleware('permission:eliminar-rutas');
    Route::post('/horarios-ruta/{id}/iniciar-viaje', [HorarioRutaController::class, 'iniciarViaje'])
        ->middleware('permission:editar-rutas');
    Route::post('/horarios-ruta/{id}/finalizar-viaje', [HorarioRutaController::class, 'finalizarViaje'])
        ->middleware('permission:editar-rutas');
    Route::post('/horarios-ruta/{id}/cancelar', [HorarioRutaController::class, 'cancelar'])
        ->middleware('permission:editar-rutas');
    Route::get('/horarios-ruta/{id}/asientos-disponibles', [HorarioRutaController::class, 'asientosDisponibles'])
        ->middleware('permission:ver-rutas');

    // ------------------------------------------------------------------------
    // MÓDULO: TIQUETES DE TRANSPORTE
    // ------------------------------------------------------------------------
    Route::get('/tiquetes-detalle', [TiqueteDetalleController::class, 'index'])
        ->middleware('permission:ver-rutas');
    Route::post('/tiquetes-detalle', [TiqueteDetalleController::class, 'store'])
        ->middleware(['permission:crear-rutas', 'idempotency']);
    Route::get('/tiquetes-detalle/horario-ruta/{horarioRutaId}', [TiqueteDetalleController::class, 'porHorarioRuta'])
        ->middleware('permission:ver-rutas');
    Route::get('/tiquetes-detalle/mapa-asientos/{horarioRutaId}', [TiqueteDetalleController::class, 'mapaAsientos'])
        ->middleware('permission:ver-rutas');
    Route::get('/tiquetes-detalle/{id}', [TiqueteDetalleController::class, 'show'])
        ->middleware('permission:ver-rutas');
    Route::put('/tiquetes-detalle/{id}', [TiqueteDetalleController::class, 'update'])
        ->middleware('permission:editar-rutas');
    Route::patch('/tiquetes-detalle/{id}', [TiqueteDetalleController::class, 'update'])
        ->middleware('permission:editar-rutas');
    Route::post('/tiquetes-detalle/{id}/cancelar', [TiqueteDetalleController::class, 'cancelar'])
        ->middleware('permission:editar-rutas');
    Route::post('/tiquetes-detalle/{id}/marcar-usado', [TiqueteDetalleController::class, 'marcarUsado'])
        ->middleware('permission:editar-rutas');
});

// ------------------------------------------------------------------------
// MÓDULO: EXPERIENCIA DE RESERVA Y SEATMAP ESTILO TIG (tiguanacaste.com)
// Endpoints públicos de consulta/retención y cambio de boleto
// ------------------------------------------------------------------------
Route::prefix('v1/transport')->middleware(['throttle:120,1'])->group(function () {
    Route::get('/trips/{trip}/seatmap', [TransportTripSeatController::class, 'seatmap']);
    Route::post('/trips/{trip}/hold-seat', [TransportTripSeatController::class, 'holdSeat']);
    Route::post('/trips/{trip}/release-seat', [TransportTripSeatController::class, 'releaseSeat']);

    // Autoservicio TIG: Cambia tu viaje (requiere código de boleto + identificación pasajero)
    Route::post('/tickets/change-trip', [TransportSelfServiceTicketController::class, 'changeTrip']);
});

// Auditoría/reemisión/reembolso de reserva fallida: estrictamente autenticado + RBAC + throttle de pagos
Route::prefix('v1/transport')
    ->middleware(['auth:sanctum', 'permission:editar-rutas', 'throttle:payment_process', 'idempotency'])
    ->group(function () {
        Route::post('/tickets/verify-failed-booking', [TransportSelfServiceTicketController::class, 'verifyFailedBooking']);
    });

// Compatibilidad con rutas autenticadas ERP (RBAC granular — SEC-13)
Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
    Route::get('/horarios-ruta/{trip}/seatmap', [TransportTripSeatController::class, 'seatmap'])
        ->middleware('permission:ver-rutas');
    Route::post('/horarios-ruta/{trip}/hold-seat', [TransportTripSeatController::class, 'holdSeat'])
        ->middleware('permission:editar-rutas');
    Route::post('/horarios-ruta/{trip}/release-seat', [TransportTripSeatController::class, 'releaseSeat'])
        ->middleware('permission:editar-rutas');

    Route::post('/tiquetes/cambiar-viaje', [TransportSelfServiceTicketController::class, 'changeTrip'])
        ->middleware(['permission:editar-rutas', 'idempotency']);
    Route::post('/tiquetes/verificar-reserva-fallida', [TransportSelfServiceTicketController::class, 'verifyFailedBooking'])
        ->middleware(['permission:editar-rutas', 'throttle:payment_process', 'idempotency']);
});
