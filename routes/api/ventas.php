<?php

/**
 * Rutas de Ventas y Clientes
 * - Ventas, Clientes, Cuentas por Cobrar, Pagos
 *
 * @package routes/api
 */

use App\Http\Controllers\API\VentaController;
use App\Http\Controllers\API\DetalleVentaController;
use App\Http\Controllers\API\ClienteController;
use App\Http\Controllers\API\CuentaPorCobrarController;
use App\Http\Controllers\API\PagoCuentaCobrarController;
use App\Http\Controllers\API\FormaPagoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Ventas y Clientes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

    // ------------------------------------------------------------------------
    // MÓDULO: CLIENTES
    // ------------------------------------------------------------------------
    Route::get('/clientes', [ClienteController::class, 'index'])
        ->middleware('permission:ver-clientes');
    Route::post('/clientes', [ClienteController::class, 'store'])
        ->middleware('permission:crear-clientes');
    Route::get('/clientes/{cliente}', [ClienteController::class, 'show'])
        ->middleware('permission:ver-clientes');
    Route::put('/clientes/{cliente}', [ClienteController::class, 'update'])
        ->middleware('permission:editar-clientes');
    Route::patch('/clientes/{cliente}', [ClienteController::class, 'update'])
        ->middleware('permission:editar-clientes');
    Route::delete('/clientes/{cliente}', [ClienteController::class, 'destroy'])
        ->middleware('permission:eliminar-clientes');
    Route::get('/clientes/{cliente}/saldo', [ClienteController::class, 'saldo'])
        ->middleware('permission:ver-clientes');
    Route::post('/clientes/{cliente}/enriquecer-hacienda', [ClienteController::class, 'enriquecerDesdeHacienda'])
        ->middleware('permission:editar-clientes');
    Route::get('/clientes/buscar/identificacion', [ClienteController::class, 'buscarPorIdentificacion'])
        ->middleware('permission:ver-clientes');

    // ------------------------------------------------------------------------
    // MÓDULO: VENTAS
    // Rate Limiting: 60 requests/minuto para operaciones de escritura
    // ------------------------------------------------------------------------
    Route::get('/ventas', [VentaController::class, 'index'])
        ->middleware('permission:ver-ventas');
    Route::post('/ventas', [VentaController::class, 'store'])
        ->middleware(['permission:crear-ventas', 'throttle:60,1', 'enforce.limits:invoice', 'idempotency']);
    Route::post('/ventas/reportes/pdf', [VentaController::class, 'generatePdfReport'])
        ->middleware(['permission:ver-ventas', 'throttle:reports']);
    Route::get('/ventas/{venta}', [VentaController::class, 'show'])
        ->middleware('permission:ver-ventas');
    Route::put('/ventas/{venta}', [VentaController::class, 'update'])
        ->middleware(['permission:editar-ventas', 'throttle:60,1']);
    Route::patch('/ventas/{venta}', [VentaController::class, 'update'])
        ->middleware(['permission:editar-ventas', 'throttle:60,1']);
    Route::delete('/ventas/{venta}', [VentaController::class, 'destroy'])
        ->middleware(['permission:eliminar-ventas', 'throttle:60,1']);

    // Detalles de Ventas (RBAC granular — SEC-13)
    Route::get('/detalle-ventas', [DetalleVentaController::class, 'index'])
        ->middleware('permission:ver-detalle_ventas');
    Route::post('/detalle-ventas', [DetalleVentaController::class, 'store'])
        ->middleware('permission:crear-detalle_ventas');
    Route::get('/detalle-ventas/{detalleVenta}', [DetalleVentaController::class, 'show'])
        ->middleware('permission:ver-detalle_ventas');
    Route::put('/detalle-ventas/{detalleVenta}', [DetalleVentaController::class, 'update'])
        ->middleware('permission:editar-detalle_ventas');
    Route::patch('/detalle-ventas/{detalleVenta}', [DetalleVentaController::class, 'update'])
        ->middleware('permission:editar-detalle_ventas');
    Route::delete('/detalle-ventas/{detalleVenta}', [DetalleVentaController::class, 'destroy'])
        ->middleware('permission:eliminar-detalle_ventas');

    // ------------------------------------------------------------------------
    // MÓDULO: CUENTAS POR COBRAR (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/cuentas-por-cobrar/cliente/{clienteId}', [CuentaPorCobrarController::class, 'porCliente'])
        ->middleware('permission:ver-cuentas_por_cobrar');
    Route::get('/cuentas-por-cobrar/vencidas/list', [CuentaPorCobrarController::class, 'vencidas'])
        ->middleware('permission:ver-cuentas_por_cobrar');
    Route::get('/cuentas-por-cobrar/por-vencer/list', [CuentaPorCobrarController::class, 'porVencer'])
        ->middleware('permission:ver-cuentas_por_cobrar');
    Route::get('/cuentas-por-cobrar/resumen/por-estado', [CuentaPorCobrarController::class, 'resumen'])
        ->middleware('permission:ver-cuentas_por_cobrar');
    Route::get('/cuentas-por-cobrar', [CuentaPorCobrarController::class, 'index'])
        ->middleware('permission:ver-cuentas_por_cobrar');
    Route::post('/cuentas-por-cobrar', [CuentaPorCobrarController::class, 'store'])
        ->middleware('permission:crear-cuentas_por_cobrar');
    Route::get('/cuentas-por-cobrar/{cuentaPorCobrar}', [CuentaPorCobrarController::class, 'show'])
        ->middleware('permission:ver-cuentas_por_cobrar');
    Route::put('/cuentas-por-cobrar/{cuentaPorCobrar}', [CuentaPorCobrarController::class, 'update'])
        ->middleware('permission:editar-cuentas_por_cobrar');
    Route::patch('/cuentas-por-cobrar/{cuentaPorCobrar}', [CuentaPorCobrarController::class, 'update'])
        ->middleware('permission:editar-cuentas_por_cobrar');
    Route::delete('/cuentas-por-cobrar/{cuentaPorCobrar}', [CuentaPorCobrarController::class, 'destroy'])
        ->middleware('permission:eliminar-cuentas_por_cobrar');

    // Pagos de Cuentas por Cobrar (RBAC granular — SEC-13)
    Route::get('/pagos-cuentas-cobrar/cuenta/{cuentaId}', [PagoCuentaCobrarController::class, 'porCuenta'])
        ->middleware('permission:ver-pagos_cuentas_cobrar');
    Route::get('/pagos-cuentas-cobrar', [PagoCuentaCobrarController::class, 'index'])
        ->middleware('permission:ver-pagos_cuentas_cobrar');
    Route::post('/pagos-cuentas-cobrar', [PagoCuentaCobrarController::class, 'store'])
        ->middleware(['permission:crear-pagos_cuentas_cobrar', 'idempotency']);
    Route::get('/pagos-cuentas-cobrar/{pagoCuentaCobrar}', [PagoCuentaCobrarController::class, 'show'])
        ->middleware('permission:ver-pagos_cuentas_cobrar');
    Route::put('/pagos-cuentas-cobrar/{pagoCuentaCobrar}', [PagoCuentaCobrarController::class, 'update'])
        ->middleware('permission:editar-pagos_cuentas_cobrar');
    Route::patch('/pagos-cuentas-cobrar/{pagoCuentaCobrar}', [PagoCuentaCobrarController::class, 'update'])
        ->middleware('permission:editar-pagos_cuentas_cobrar');
    Route::delete('/pagos-cuentas-cobrar/{pagoCuentaCobrar}', [PagoCuentaCobrarController::class, 'destroy'])
        ->middleware('permission:eliminar-pagos_cuentas_cobrar');

    // ------------------------------------------------------------------------
    // CATÁLOGO: Formas de Pago (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/formas-pago', [FormaPagoController::class, 'index'])
        ->middleware('permission:ver-catalogos');
    Route::post('/formas-pago', [FormaPagoController::class, 'store'])
        ->middleware('permission:crear-catalogos');
    Route::get('/formas-pago/{formaPago}', [FormaPagoController::class, 'show'])
        ->middleware('permission:ver-catalogos');
    Route::put('/formas-pago/{formaPago}', [FormaPagoController::class, 'update'])
        ->middleware('permission:editar-catalogos');
    Route::patch('/formas-pago/{formaPago}', [FormaPagoController::class, 'update'])
        ->middleware('permission:editar-catalogos');
    Route::delete('/formas-pago/{formaPago}', [FormaPagoController::class, 'destroy'])
        ->middleware('permission:eliminar-catalogos');
});
