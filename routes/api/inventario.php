<?php

/**
 * Rutas de Inventario
 * - Productos, Almacenes, Entradas, Salidas, Stock
 * 
 * @package routes/api
 */

use App\Http\Controllers\API\AlmacenController;
use App\Http\Controllers\API\ProductoController;
use App\Http\Controllers\API\InventarioController;
use App\Http\Controllers\API\EntradaInventarioController;
use App\Http\Controllers\API\DetalleEntradaInventarioController;
use App\Http\Controllers\API\SalidaInventarioController;
use App\Http\Controllers\API\DetalleSalidaInventarioController;
use App\Http\Controllers\InventarioProductoController;
use App\Http\Controllers\API\CategoriaProductoController;
use App\Http\Controllers\API\MarcaController;
use App\Http\Controllers\API\UnidadMedidaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Inventario
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

    // ------------------------------------------------------------------------
    // MÓDULO: ALMACENES
    // ------------------------------------------------------------------------
    Route::get('/almacenes', [AlmacenController::class, 'index'])
        ->middleware('permission:ver-almacenes');
    Route::post('/almacenes', [AlmacenController::class, 'store'])
        ->middleware('permission:crear-almacenes');
    Route::get('/almacenes/{almacen}', [AlmacenController::class, 'show'])
        ->middleware('permission:ver-almacenes');
    Route::put('/almacenes/{almacen}', [AlmacenController::class, 'update'])
        ->middleware('permission:editar-almacenes');
    Route::patch('/almacenes/{almacen}', [AlmacenController::class, 'update'])
        ->middleware('permission:editar-almacenes');
    Route::delete('/almacenes/{almacen}', [AlmacenController::class, 'destroy'])
        ->middleware('permission:eliminar-almacenes');

    // ------------------------------------------------------------------------
    // MÓDULO: PRODUCTOS
    // ------------------------------------------------------------------------
    Route::get('/productos', [ProductoController::class, 'index'])
        ->middleware('permission:ver-productos');
    Route::post('/productos', [ProductoController::class, 'store'])
        ->middleware('permission:crear-productos');
    Route::get('/productos/{producto}', [ProductoController::class, 'show'])
        ->middleware('permission:ver-productos');
    Route::put('/productos/{producto}', [ProductoController::class, 'update'])
        ->middleware('permission:editar-productos');
    Route::patch('/productos/{producto}', [ProductoController::class, 'update'])
        ->middleware('permission:editar-productos');
    Route::delete('/productos/{producto}', [ProductoController::class, 'destroy'])
        ->middleware('permission:eliminar-productos');
    Route::get('/productos/{producto}/stock', [ProductoController::class, 'stock'])
        ->middleware('permission:ver-productos');
    Route::get('/productos/buscar/codigo', [ProductoController::class, 'buscarPorCodigo'])
        ->middleware('permission:ver-productos');

    // ------------------------------------------------------------------------
    // CATÁLOGOS DE INVENTARIO
    // ------------------------------------------------------------------------
    
    // Categorías de Productos
    Route::get('/categorias-productos', [CategoriaProductoController::class, 'index'])
        ->middleware('permission:ver-categorias_producto');
    Route::post('/categorias-productos', [CategoriaProductoController::class, 'store'])
        ->middleware('permission:crear-categorias_producto');
    Route::get('/categorias-productos/{categoriaProducto}', [CategoriaProductoController::class, 'show'])
        ->middleware('permission:ver-categorias_producto');
    Route::put('/categorias-productos/{categoriaProducto}', [CategoriaProductoController::class, 'update'])
        ->middleware('permission:editar-categorias_producto');
    Route::delete('/categorias-productos/{categoriaProducto}', [CategoriaProductoController::class, 'destroy'])
        ->middleware('permission:eliminar-categorias_producto');

    // Marcas (RBAC granular — SEC-13)
    Route::get('/marcas', [MarcaController::class, 'index'])
        ->middleware('permission:ver-catalogos');
    Route::post('/marcas', [MarcaController::class, 'store'])
        ->middleware('permission:crear-catalogos');
    Route::get('/marcas/{marca}', [MarcaController::class, 'show'])
        ->middleware('permission:ver-catalogos');
    Route::put('/marcas/{marca}', [MarcaController::class, 'update'])
        ->middleware('permission:editar-catalogos');
    Route::patch('/marcas/{marca}', [MarcaController::class, 'update'])
        ->middleware('permission:editar-catalogos');
    Route::delete('/marcas/{marca}', [MarcaController::class, 'destroy'])
        ->middleware('permission:eliminar-catalogos');

    // Unidades de Medida (RBAC granular — SEC-13)
    Route::get('/unidades-medida', [UnidadMedidaController::class, 'index'])
        ->middleware('permission:ver-catalogos');
    Route::post('/unidades-medida', [UnidadMedidaController::class, 'store'])
        ->middleware('permission:crear-catalogos');
    Route::get('/unidades-medida/{unidadMedida}', [UnidadMedidaController::class, 'show'])
        ->middleware('permission:ver-catalogos');
    Route::put('/unidades-medida/{unidadMedida}', [UnidadMedidaController::class, 'update'])
        ->middleware('permission:editar-catalogos');
    Route::patch('/unidades-medida/{unidadMedida}', [UnidadMedidaController::class, 'update'])
        ->middleware('permission:editar-catalogos');
    Route::delete('/unidades-medida/{unidadMedida}', [UnidadMedidaController::class, 'destroy'])
        ->middleware('permission:eliminar-catalogos');

    // ------------------------------------------------------------------------
    // MÓDULO: INVENTARIO - Entradas/Salidas (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------

    // Entradas de Inventario
    Route::get('/entradas-inventario/proveedor/{proveedorId}', [EntradaInventarioController::class, 'porProveedor'])
        ->middleware('permission:ver-entrada_inventario');
    Route::get('/entradas-inventario/almacen/{almacenId}', [EntradaInventarioController::class, 'porAlmacen'])
        ->middleware('permission:ver-entrada_inventario');
    Route::get('/entradas-inventario/resumen/por-tipo', [EntradaInventarioController::class, 'resumenPorTipo'])
        ->middleware('permission:ver-entrada_inventario');
    Route::get('/entradas-inventario/pendientes/list', [EntradaInventarioController::class, 'pendientes'])
        ->middleware('permission:ver-entrada_inventario');
    Route::get('/entradas-inventario', [EntradaInventarioController::class, 'index'])
        ->middleware('permission:ver-entrada_inventario');
    Route::post('/entradas-inventario', [EntradaInventarioController::class, 'store'])
        ->middleware('permission:crear-entrada_inventario');
    Route::get('/entradas-inventario/{entradas_inventario}', [EntradaInventarioController::class, 'show'])
        ->middleware('permission:ver-entrada_inventario');
    Route::put('/entradas-inventario/{entradas_inventario}', [EntradaInventarioController::class, 'update'])
        ->middleware('permission:editar-entrada_inventario');
    Route::patch('/entradas-inventario/{entradas_inventario}', [EntradaInventarioController::class, 'update'])
        ->middleware('permission:editar-entrada_inventario');
    Route::delete('/entradas-inventario/{entradas_inventario}', [EntradaInventarioController::class, 'destroy'])
        ->middleware('permission:eliminar-entrada_inventario');
    Route::post('/entradas-inventario/{id}/procesar', [EntradaInventarioController::class, 'procesar'])
        ->middleware('permission:editar-entrada_inventario');
    Route::post('/entradas-inventario/{id}/cancelar', [EntradaInventarioController::class, 'cancelar'])
        ->middleware('permission:editar-entrada_inventario');

    // Detalles de Entradas
    Route::get('/entradas-inventario/{entradaId}/detalles', [DetalleEntradaInventarioController::class, 'index'])
        ->middleware('permission:ver-detalle_entrada_inventario');
    Route::post('/detalles-entradas-inventario', [DetalleEntradaInventarioController::class, 'store'])
        ->middleware('permission:crear-detalle_entrada_inventario');
    Route::get('/detalles-entradas-inventario/{detalles_entradas_inventario}', [DetalleEntradaInventarioController::class, 'show'])
        ->middleware('permission:ver-detalle_entrada_inventario');
    Route::put('/detalles-entradas-inventario/{detalles_entradas_inventario}', [DetalleEntradaInventarioController::class, 'update'])
        ->middleware('permission:editar-detalle_entrada_inventario');
    Route::patch('/detalles-entradas-inventario/{detalles_entradas_inventario}', [DetalleEntradaInventarioController::class, 'update'])
        ->middleware('permission:editar-detalle_entrada_inventario');
    Route::delete('/detalles-entradas-inventario/{detalles_entradas_inventario}', [DetalleEntradaInventarioController::class, 'destroy'])
        ->middleware('permission:eliminar-detalle_entrada_inventario');

    // Salidas de Inventario
    Route::get('/salidas-inventario/cliente/{clienteId}', [SalidaInventarioController::class, 'porCliente'])
        ->middleware('permission:ver-salida_inventario');
    Route::get('/salidas-inventario/almacen/{almacenId}', [SalidaInventarioController::class, 'porAlmacen'])
        ->middleware('permission:ver-salida_inventario');
    Route::get('/salidas-inventario/resumen/por-tipo', [SalidaInventarioController::class, 'resumenPorTipo'])
        ->middleware('permission:ver-salida_inventario');
    Route::get('/salidas-inventario/pendientes/list', [SalidaInventarioController::class, 'pendientes'])
        ->middleware('permission:ver-salida_inventario');
    Route::get('/salidas-inventario', [SalidaInventarioController::class, 'index'])
        ->middleware('permission:ver-salida_inventario');
    Route::post('/salidas-inventario', [SalidaInventarioController::class, 'store'])
        ->middleware('permission:crear-salida_inventario');
    Route::get('/salidas-inventario/{salidas_inventario}', [SalidaInventarioController::class, 'show'])
        ->middleware('permission:ver-salida_inventario');
    Route::put('/salidas-inventario/{salidas_inventario}', [SalidaInventarioController::class, 'update'])
        ->middleware('permission:editar-salida_inventario');
    Route::patch('/salidas-inventario/{salidas_inventario}', [SalidaInventarioController::class, 'update'])
        ->middleware('permission:editar-salida_inventario');
    Route::delete('/salidas-inventario/{salidas_inventario}', [SalidaInventarioController::class, 'destroy'])
        ->middleware('permission:eliminar-salida_inventario');
    Route::post('/salidas-inventario/{id}/procesar', [SalidaInventarioController::class, 'procesar'])
        ->middleware('permission:editar-salida_inventario');
    Route::post('/salidas-inventario/{id}/cancelar', [SalidaInventarioController::class, 'cancelar'])
        ->middleware('permission:editar-salida_inventario');

    // Detalles de Salidas
    Route::get('/salidas-inventario/{salidaId}/detalles', [DetalleSalidaInventarioController::class, 'index'])
        ->middleware('permission:ver-detalle_salida_inventario');
    Route::post('/detalles-salidas-inventario', [DetalleSalidaInventarioController::class, 'store'])
        ->middleware('permission:crear-detalle_salida_inventario');
    Route::get('/detalles-salidas-inventario/{detalles_salidas_inventario}', [DetalleSalidaInventarioController::class, 'show'])
        ->middleware('permission:ver-detalle_salida_inventario');
    Route::put('/detalles-salidas-inventario/{detalles_salidas_inventario}', [DetalleSalidaInventarioController::class, 'update'])
        ->middleware('permission:editar-detalle_salida_inventario');
    Route::patch('/detalles-salidas-inventario/{detalles_salidas_inventario}', [DetalleSalidaInventarioController::class, 'update'])
        ->middleware('permission:editar-detalle_salida_inventario');
    Route::delete('/detalles-salidas-inventario/{detalles_salidas_inventario}', [DetalleSalidaInventarioController::class, 'destroy'])
        ->middleware('permission:eliminar-detalle_salida_inventario');

    // Inventario de Productos (Stock — protegido por permisos RBAC)
    Route::get('/inventario-productos/almacen/{almacenId}', [InventarioProductoController::class, 'porAlmacen'])
        ->middleware('permission:ver-productos');
    Route::get('/inventario-productos/alertas/bajo-stock', [InventarioProductoController::class, 'bajoStockMinimo'])
        ->middleware('permission:ver-productos');
    Route::get('/inventario-productos/alertas/sobre-stock', [InventarioProductoController::class, 'sobreStockMaximo'])
        ->middleware('permission:ver-productos');
    Route::get('/inventario-productos/resumen/por-almacen', [InventarioProductoController::class, 'resumenPorAlmacen'])
        ->middleware('permission:ver-productos');
    Route::get('/inventario-productos', [InventarioProductoController::class, 'index'])
        ->middleware('permission:ver-productos');
    Route::post('/inventario-productos', [InventarioProductoController::class, 'store'])
        ->middleware('permission:crear-productos');
    Route::get('/inventario-productos/{inventarioProducto}', [InventarioProductoController::class, 'show'])
        ->middleware('permission:ver-productos');
    Route::put('/inventario-productos/{inventarioProducto}', [InventarioProductoController::class, 'update'])
        ->middleware('permission:editar-productos');
    Route::patch('/inventario-productos/{inventarioProducto}', [InventarioProductoController::class, 'update'])
        ->middleware('permission:editar-productos');
    Route::delete('/inventario-productos/{inventarioProducto}', [InventarioProductoController::class, 'destroy'])
        ->middleware('permission:eliminar-productos');

    // Kardex valorizado por producto (FASE 26.2)
    Route::get('/inventario/kardex/{productoId}', [\App\Http\Controllers\API\OrdenCompraController::class, 'kardexProducto'])
        ->middleware('permission:ver-productos');

    // Legacy Inventario Controller (RBAC granular — SEC-13)
    Route::prefix('inventario')->group(function () {
        Route::get('/entradas', [InventarioController::class, 'indexEntradas'])
            ->middleware('permission:ver-inventario');
        Route::post('/entradas', [InventarioController::class, 'storeEntrada'])
            ->middleware('permission:crear-inventario');
        Route::get('/entradas/{id}', [InventarioController::class, 'showEntrada'])
            ->middleware('permission:ver-inventario');
        Route::post('/entradas/{id}/cancelar', [InventarioController::class, 'cancelarEntrada'])
            ->middleware('permission:editar-inventario');
        Route::get('/salidas', [InventarioController::class, 'indexSalidas'])
            ->middleware('permission:ver-inventario');
        Route::post('/salidas', [InventarioController::class, 'storeSalida'])
            ->middleware('permission:crear-inventario');
        Route::get('/salidas/{id}', [InventarioController::class, 'showSalida'])
            ->middleware('permission:ver-inventario');
        Route::post('/salidas/{id}/cancelar', [InventarioController::class, 'cancelarSalida'])
            ->middleware('permission:editar-inventario');
    });
});
