<?php

/**
 * Rutas de Compras y Proveedores
 * - Proveedores, Órdenes de Compra, Cuentas por Pagar
 *
 * @package routes/api
 */

use App\Http\Controllers\API\ProveedorController;
use App\Http\Controllers\API\OrdenCompraController;
use App\Http\Controllers\API\DetalleOrdenCompraController;
use App\Http\Controllers\API\CuentaPorPagarController;
use App\Http\Controllers\API\PagoCuentaPagarController;
use App\Http\Controllers\API\PagoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Compras y Proveedores
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

    // ------------------------------------------------------------------------
    // MÓDULO: PROVEEDORES
    // ------------------------------------------------------------------------
    Route::get('/proveedores', [ProveedorController::class, 'index'])
        ->middleware('permission:ver-proveedores');
    Route::post('/proveedores', [ProveedorController::class, 'store'])
        ->middleware('permission:crear-proveedores');
    Route::get('/proveedores/{proveedor}', [ProveedorController::class, 'show'])
        ->middleware('permission:ver-proveedores');
    Route::put('/proveedores/{proveedor}', [ProveedorController::class, 'update'])
        ->middleware('permission:editar-proveedores');
    Route::patch('/proveedores/{proveedor}', [ProveedorController::class, 'update'])
        ->middleware('permission:editar-proveedores');
    Route::delete('/proveedores/{proveedor}', [ProveedorController::class, 'destroy'])
        ->middleware('permission:eliminar-proveedores');
    Route::get('/proveedores/{proveedor}/compras-historico', [ProveedorController::class, 'comprasHistorico'])
        ->middleware('permission:ver-proveedores');
    Route::post('/proveedores/{proveedor}/enriquecer-hacienda', [ProveedorController::class, 'enriquecerDesdeHacienda'])
        ->middleware('permission:editar-proveedores');
    Route::get('/proveedores/buscar/identificacion', [ProveedorController::class, 'buscarPorIdentificacion'])
        ->middleware('permission:ver-proveedores');

    // ------------------------------------------------------------------------
    // MÓDULO: ÓRDENES DE COMPRA (FASE 26.2 — B2B & Kardex — RBAC granular SEC-13)
    // Rutas estáticas antes del recurso para evitar colisión con {ordenCompra}
    // ------------------------------------------------------------------------
    Route::get('/ordenes-compra/proveedor/{proveedorId}', [OrdenCompraController::class, 'porProveedor'])
        ->middleware('permission:ver-ordenes_compra');
    Route::get('/ordenes-compra/pendientes/list', [OrdenCompraController::class, 'pendientes'])
        ->middleware('permission:ver-ordenes_compra');
    Route::get('/ordenes-compra', [OrdenCompraController::class, 'index'])
        ->middleware('permission:ver-ordenes_compra');
    Route::post('/ordenes-compra', [OrdenCompraController::class, 'store'])
        ->middleware(['permission:crear-ordenes_compra', 'idempotency']);
    Route::get('/ordenes-compra/{ordenCompra}', [OrdenCompraController::class, 'show'])
        ->middleware('permission:ver-ordenes_compra');
    Route::put('/ordenes-compra/{ordenCompra}', [OrdenCompraController::class, 'update'])
        ->middleware('permission:editar-ordenes_compra');
    Route::patch('/ordenes-compra/{ordenCompra}', [OrdenCompraController::class, 'update'])
        ->middleware('permission:editar-ordenes_compra');
    Route::delete('/ordenes-compra/{ordenCompra}', [OrdenCompraController::class, 'destroy'])
        ->middleware('permission:eliminar-ordenes_compra');
    Route::post('/ordenes-compra/{ordenCompra}/aprobar', [OrdenCompraController::class, 'aprobar'])
        ->middleware('permission:editar-ordenes_compra');
    Route::post('/ordenes-compra/{ordenCompra}/recibir', [OrdenCompraController::class, 'recibir'])
        ->middleware('permission:editar-ordenes_compra');
    Route::post('/ordenes-compra/{ordenCompra}/cancelar', [OrdenCompraController::class, 'cancelar'])
        ->middleware('permission:editar-ordenes_compra');

    // Detalles de Órdenes de Compra (RBAC granular — SEC-13)
    Route::get('/ordenes-compra/{ordenCompraId}/detalles', [DetalleOrdenCompraController::class, 'index'])
        ->middleware('permission:ver-detalle_ordenes_compra');
    Route::post('/detalles-orden-compra', [DetalleOrdenCompraController::class, 'store'])
        ->middleware('permission:crear-detalle_ordenes_compra');
    Route::get('/detalles-orden-compra/{id}', [DetalleOrdenCompraController::class, 'show'])
        ->middleware('permission:ver-detalle_ordenes_compra');
    Route::put('/detalles-orden-compra/{id}', [DetalleOrdenCompraController::class, 'update'])
        ->middleware('permission:editar-detalle_ordenes_compra');
    Route::delete('/detalles-orden-compra/{id}', [DetalleOrdenCompraController::class, 'destroy'])
        ->middleware('permission:eliminar-detalle_ordenes_compra');

    // ------------------------------------------------------------------------
    // MÓDULO: CUENTAS POR PAGAR (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/cuentas-por-pagar/vencidas/list', [CuentaPorPagarController::class, 'vencidas'])
        ->middleware('permission:ver-cuentas_por_pagar');
    Route::get('/cuentas-por-pagar/resumen/general', [CuentaPorPagarController::class, 'resumen'])
        ->middleware('permission:ver-cuentas_por_pagar');
    Route::get('/cuentas-por-pagar/proveedor/{proveedorId}', [CuentaPorPagarController::class, 'porProveedor'])
        ->middleware('permission:ver-cuentas_por_pagar');
    Route::get('/cuentas-por-pagar/por-vencer/list', [CuentaPorPagarController::class, 'porVencer'])
        ->middleware('permission:ver-cuentas_por_pagar');
    Route::get('/cuentas-por-pagar', [CuentaPorPagarController::class, 'index'])
        ->middleware('permission:ver-cuentas_por_pagar');
    Route::post('/cuentas-por-pagar', [CuentaPorPagarController::class, 'store'])
        ->middleware('permission:crear-cuentas_por_pagar');
    Route::get('/cuentas-por-pagar/{cuentas_por_pagar}', [CuentaPorPagarController::class, 'show'])
        ->middleware('permission:ver-cuentas_por_pagar');
    Route::put('/cuentas-por-pagar/{cuentas_por_pagar}', [CuentaPorPagarController::class, 'update'])
        ->middleware('permission:editar-cuentas_por_pagar');
    Route::patch('/cuentas-por-pagar/{cuentas_por_pagar}', [CuentaPorPagarController::class, 'update'])
        ->middleware('permission:editar-cuentas_por_pagar');
    Route::delete('/cuentas-por-pagar/{cuentas_por_pagar}', [CuentaPorPagarController::class, 'destroy'])
        ->middleware('permission:eliminar-cuentas_por_pagar');

    // Pagos de Cuentas por Pagar (RBAC granular — SEC-13)
    Route::get('/pagos-cuentas-pagar/cuenta/{cuentaId}', [PagoCuentaPagarController::class, 'porCuenta'])
        ->middleware('permission:ver-pagos_cuentas_pagar');
    Route::get('/pagos-cuentas-pagar/forma-pago/{formaPagoId}', [PagoCuentaPagarController::class, 'porFormaPago'])
        ->middleware('permission:ver-pagos_cuentas_pagar');
    Route::get('/pagos-cuentas-pagar/resumen/por-fecha', [PagoCuentaPagarController::class, 'resumenPorFecha'])
        ->middleware('permission:ver-pagos_cuentas_pagar');
    Route::get('/pagos-cuentas-pagar', [PagoCuentaPagarController::class, 'index'])
        ->middleware('permission:ver-pagos_cuentas_pagar');
    Route::post('/pagos-cuentas-pagar', [PagoCuentaPagarController::class, 'store'])
        ->middleware(['permission:crear-pagos_cuentas_pagar', 'idempotency']);
    Route::get('/pagos-cuentas-pagar/{pagoCuentaPagar}', [PagoCuentaPagarController::class, 'show'])
        ->middleware('permission:ver-pagos_cuentas_pagar');
    Route::put('/pagos-cuentas-pagar/{pagoCuentaPagar}', [PagoCuentaPagarController::class, 'update'])
        ->middleware('permission:editar-pagos_cuentas_pagar');
    Route::patch('/pagos-cuentas-pagar/{pagoCuentaPagar}', [PagoCuentaPagarController::class, 'update'])
        ->middleware('permission:editar-pagos_cuentas_pagar');
    Route::delete('/pagos-cuentas-pagar/{pagoCuentaPagar}', [PagoCuentaPagarController::class, 'destroy'])
        ->middleware('permission:eliminar-pagos_cuentas_pagar');

    // ------------------------------------------------------------------------
    // MÓDULO: PAGOS GENERAL (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/pagos/resumen/por-forma-pago', [PagoController::class, 'resumenPorFormaPago'])
        ->middleware('permission:ver-pago');
    Route::get('/pagos', [PagoController::class, 'index'])
        ->middleware('permission:ver-pago');
    Route::post('/pagos', [PagoController::class, 'store'])
        ->middleware(['permission:crear-pago', 'idempotency']);
    Route::get('/pagos/{pago}', [PagoController::class, 'show'])
        ->middleware('permission:ver-pago');
    Route::put('/pagos/{pago}', [PagoController::class, 'update'])
        ->middleware('permission:editar-pago');
    Route::patch('/pagos/{pago}', [PagoController::class, 'update'])
        ->middleware('permission:editar-pago');
    Route::delete('/pagos/{pago}', [PagoController::class, 'destroy'])
        ->middleware('permission:eliminar-pago');
});
