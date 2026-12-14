<?php

/**
 * Rutas de Catálogos del Sistema
 * - CAByS, Tipos de Impuesto, Zonas Geográficas, Tipos de Cliente
 * 
 * @package routes/api
 */

use App\Http\Controllers\API\TipoImpuestoController;
use App\Http\Controllers\API\TasaImpuestoController;
use App\Http\Controllers\API\TipoClienteController;
use App\Http\Controllers\API\ZonaGeograficaController;
use App\Http\Controllers\API\CodigoActividadEconomicaController;
use App\Http\Controllers\API\EtiquetaController;
use App\Http\Controllers\EntidadEtiquetaController;
use App\Http\Controllers\API\CabyController;
use App\Http\Controllers\API\RegimenTributarioController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Catálogos del Sistema
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

    // ------------------------------------------------------------------------
    // CATÁLOGO: CABYS - Códigos de Bienes y Servicios Costa Rica
    // Nota: El controlador es CabyController (sin 's')
    // ------------------------------------------------------------------------
    Route::get('/cabys', [CabyController::class, 'index'])
        ->middleware('permission:ver-catalogos');
    Route::get('/cabys/buscar', [CabyController::class, 'buscar'])
        ->middleware('permission:ver-catalogos');
    Route::get('/cabys/categoria/{categoriaId}', [CabyController::class, 'porCategoria'])
        ->middleware('permission:ver-catalogos');
    Route::get('/cabys/{codigo}', [CabyController::class, 'show'])
        ->middleware('permission:ver-catalogos');

    // ------------------------------------------------------------------------
    // CATÁLOGO: TIPOS DE IMPUESTO Y TASAS
    // ------------------------------------------------------------------------
    Route::get('/tipos-impuesto', [TipoImpuestoController::class, 'index'])
        ->middleware('permission:ver-catalogos');
    Route::post('/tipos-impuesto', [TipoImpuestoController::class, 'store'])
        ->middleware('permission:crear-catalogos');
    Route::get('/tipos-impuesto/{tipoImpuesto}', [TipoImpuestoController::class, 'show'])
        ->middleware('permission:ver-catalogos');
    Route::put('/tipos-impuesto/{tipoImpuesto}', [TipoImpuestoController::class, 'update'])
        ->middleware('permission:editar-catalogos');
    Route::patch('/tipos-impuesto/{tipoImpuesto}', [TipoImpuestoController::class, 'update'])
        ->middleware('permission:editar-catalogos');
    Route::delete('/tipos-impuesto/{tipoImpuesto}', [TipoImpuestoController::class, 'destroy'])
        ->middleware('permission:eliminar-catalogos');
    Route::get('/tipos-impuesto/activos/list', [TipoImpuestoController::class, 'activos'])
        ->middleware('permission:ver-catalogos');

    // Tasas de Impuesto (RBAC granular — SEC-13)
    Route::get('/tasas-impuesto', [TasaImpuestoController::class, 'index'])
        ->middleware('permission:ver-catalogos');
    Route::post('/tasas-impuesto', [TasaImpuestoController::class, 'store'])
        ->middleware('permission:crear-catalogos');
    Route::get('/tasas-impuesto/{tasaImpuesto}', [TasaImpuestoController::class, 'show'])
        ->middleware('permission:ver-catalogos');
    Route::put('/tasas-impuesto/{tasaImpuesto}', [TasaImpuestoController::class, 'update'])
        ->middleware('permission:editar-catalogos');
    Route::patch('/tasas-impuesto/{tasaImpuesto}', [TasaImpuestoController::class, 'update'])
        ->middleware('permission:editar-catalogos');
    Route::delete('/tasas-impuesto/{tasaImpuesto}', [TasaImpuestoController::class, 'destroy'])
        ->middleware('permission:eliminar-catalogos');

    // ------------------------------------------------------------------------
    // CATÁLOGO: TIPOS DE CLIENTE (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/tipos-clientes', [TipoClienteController::class, 'index'])
        ->middleware('permission:ver-tipos-clientes');
    Route::post('/tipos-clientes', [TipoClienteController::class, 'store'])
        ->middleware('permission:crear-tipos-clientes');
    Route::get('/tipos-clientes/{tipoCliente}', [TipoClienteController::class, 'show'])
        ->middleware('permission:ver-tipos-clientes');
    Route::put('/tipos-clientes/{tipoCliente}', [TipoClienteController::class, 'update'])
        ->middleware('permission:editar-tipos-clientes');
    Route::patch('/tipos-clientes/{tipoCliente}', [TipoClienteController::class, 'update'])
        ->middleware('permission:editar-tipos-clientes');
    Route::delete('/tipos-clientes/{tipoCliente}', [TipoClienteController::class, 'destroy'])
        ->middleware('permission:eliminar-tipos-clientes');

    // ------------------------------------------------------------------------
    // CATÁLOGO: ZONAS GEOGRÁFICAS (RBAC granular — SEC-13)
    // ------------------------------------------------------------------------
    Route::get('/zonas-geograficas', [ZonaGeograficaController::class, 'index'])
        ->middleware('permission:ver-zona-geografica');
    Route::post('/zonas-geograficas', [ZonaGeograficaController::class, 'store'])
        ->middleware('permission:crear-zona-geografica');
    Route::get('/zonas-geograficas/{zonaGeografica}', [ZonaGeograficaController::class, 'show'])
        ->middleware('permission:ver-zona-geografica');
    Route::put('/zonas-geograficas/{zonaGeografica}', [ZonaGeograficaController::class, 'update'])
        ->middleware('permission:editar-zona-geografica');
    Route::patch('/zonas-geograficas/{zonaGeografica}', [ZonaGeograficaController::class, 'update'])
        ->middleware('permission:editar-zona-geografica');
    Route::delete('/zonas-geograficas/{zonaGeografica}', [ZonaGeograficaController::class, 'destroy'])
        ->middleware('permission:eliminar-zona-geografica');

    // ------------------------------------------------------------------------
    // CATÁLOGO: CÓDIGOS DE ACTIVIDAD ECONÓMICA Y REGÍMENES TRIBUTARIOS
    // ------------------------------------------------------------------------
    Route::get('/codigos-actividad-economica', [CodigoActividadEconomicaController::class, 'index'])
        ->middleware('permission:ver-codigo_actividad_economica');
    Route::post('/codigos-actividad-economica', [CodigoActividadEconomicaController::class, 'store'])
        ->middleware('permission:crear-codigo_actividad_economica');
    Route::get('/codigos-actividad-economica/{codigoActividadEconomica}', [CodigoActividadEconomicaController::class, 'show'])
        ->middleware('permission:ver-codigo_actividad_economica');
    Route::put('/codigos-actividad-economica/{codigoActividadEconomica}', [CodigoActividadEconomicaController::class, 'update'])
        ->middleware('permission:editar-codigo_actividad_economica');
    Route::patch('/codigos-actividad-economica/{codigoActividadEconomica}', [CodigoActividadEconomicaController::class, 'update'])
        ->middleware('permission:editar-codigo_actividad_economica');
    Route::delete('/codigos-actividad-economica/{codigoActividadEconomica}', [CodigoActividadEconomicaController::class, 'destroy'])
        ->middleware('permission:eliminar-codigo_actividad_economica');

    Route::get('/regimenes-tributarios', [RegimenTributarioController::class, 'index'])
        ->middleware('permission:ver-regimenes_tributarios');
    Route::post('/regimenes-tributarios', [RegimenTributarioController::class, 'store'])
        ->middleware('permission:crear-regimenes_tributarios');
    Route::get('/regimenes-tributarios/{regimenTributario}', [RegimenTributarioController::class, 'show'])
        ->middleware('permission:ver-regimenes_tributarios');
    Route::put('/regimenes-tributarios/{regimenTributario}', [RegimenTributarioController::class, 'update'])
        ->middleware('permission:editar-regimenes_tributarios');
    Route::patch('/regimenes-tributarios/{regimenTributario}', [RegimenTributarioController::class, 'update'])
        ->middleware('permission:editar-regimenes_tributarios');
    Route::delete('/regimenes-tributarios/{regimenTributario}', [RegimenTributarioController::class, 'destroy'])
        ->middleware('permission:eliminar-regimenes_tributarios');

    // ------------------------------------------------------------------------
    // CATÁLOGO: ETIQUETAS (Sistema de Tags)
    // ------------------------------------------------------------------------
    Route::get('/etiquetas', [EtiquetaController::class, 'index'])
        ->middleware('permission:ver-etiquetas');
    Route::post('/etiquetas', [EtiquetaController::class, 'store'])
        ->middleware('permission:crear-etiquetas');
    Route::get('/etiquetas/todas/list', [EtiquetaController::class, 'todas'])
        ->middleware('permission:ver-etiquetas');
    Route::get('/etiquetas/estadisticas/uso', [EtiquetaController::class, 'estadisticas'])
        ->middleware('permission:ver-etiquetas');
    Route::get('/etiquetas/buscar', [EtiquetaController::class, 'buscar'])
        ->middleware('permission:ver-etiquetas');
    Route::get('/etiquetas/{etiqueta}', [EtiquetaController::class, 'show'])
        ->middleware('permission:ver-etiquetas');
    Route::put('/etiquetas/{etiqueta}', [EtiquetaController::class, 'update'])
        ->middleware('permission:editar-etiquetas');
    Route::patch('/etiquetas/{etiqueta}', [EtiquetaController::class, 'update'])
        ->middleware('permission:editar-etiquetas');
    Route::delete('/etiquetas/{etiqueta}', [EtiquetaController::class, 'destroy'])
        ->middleware('permission:eliminar-etiquetas');

    // Entidades-Etiquetas (Relación Polimórfica — rutas estáticas ANTES de {entidadEtiqueta})
    Route::get('/entidad-etiquetas', [EntidadEtiquetaController::class, 'index'])
        ->middleware('permission:ver-etiquetas');
    Route::post('/entidad-etiquetas', [EntidadEtiquetaController::class, 'store'])
        ->middleware('permission:crear-etiquetas');
    Route::get('/entidad-etiquetas/por-entidad', [EntidadEtiquetaController::class, 'porEntidad'])
        ->middleware('permission:ver-etiquetas');
    Route::get('/entidad-etiquetas/por-etiqueta/{etiquetaId}', [EntidadEtiquetaController::class, 'porEtiqueta'])
        ->middleware('permission:ver-etiquetas');
    Route::post('/entidad-etiquetas/asignar-multiples', [EntidadEtiquetaController::class, 'asignarMultiples'])
        ->middleware('permission:crear-etiquetas');
    Route::post('/entidad-etiquetas/remover-multiples', [EntidadEtiquetaController::class, 'removerMultiples'])
        ->middleware('permission:eliminar-etiquetas');
    Route::post('/entidad-etiquetas/sincronizar', [EntidadEtiquetaController::class, 'sincronizar'])
        ->middleware('permission:editar-etiquetas');
    Route::get('/entidad-etiquetas/{entidadEtiqueta}', [EntidadEtiquetaController::class, 'show'])
        ->middleware('permission:ver-etiquetas');
    Route::put('/entidad-etiquetas/{entidadEtiqueta}', [EntidadEtiquetaController::class, 'update'])
        ->middleware('permission:editar-etiquetas');
    Route::patch('/entidad-etiquetas/{entidadEtiqueta}', [EntidadEtiquetaController::class, 'update'])
        ->middleware('permission:editar-etiquetas');
    Route::delete('/entidad-etiquetas/{entidadEtiqueta}', [EntidadEtiquetaController::class, 'destroy'])
        ->middleware('permission:eliminar-etiquetas');
});
