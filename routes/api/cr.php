<?php

/**
 * Rutas de Integraciones Públicas de Costa Rica (Hacienda y RECOPE)
 * - Contribuyentes (/fe/ae), Exoneraciones (/fe/ex), Tipo de Cambio (/indicadores/tc),
 *   CAByS en vivo (/fe/cabys), Agropecuario/Pesca y Precios de Combustible RECOPE.
 *
 * @package routes/api
 */

use App\Http\Controllers\API\CostaRicaPublicApiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:60,1'])
    ->prefix('cr')
    ->group(function () {
        Route::get('/contribuyentes/{identificacion}', [CostaRicaPublicApiController::class, 'contribuyente'])
            ->middleware('permission:ver-catalogos');

        Route::get('/exoneraciones/{autorizacion}', [CostaRicaPublicApiController::class, 'exoneracion'])
            ->middleware('permission:ver-catalogos');

        Route::get('/tipo-cambio', [CostaRicaPublicApiController::class, 'tipoCambio'])
            ->middleware('permission:ver-tipos_cambio');

        Route::post('/tipo-cambio/sincronizar', [CostaRicaPublicApiController::class, 'sincronizarTipoCambio'])
            ->middleware('permission:editar-tipos_cambio');

        Route::get('/cabys/consultar', [CostaRicaPublicApiController::class, 'consultarCabys'])
            ->middleware('permission:ver-catalogos');

        Route::get('/combustibles/precios', [CostaRicaPublicApiController::class, 'preciosCombustible'])
            ->middleware('permission:ver-catalogos');

        Route::get('/regimen-especial/{tipo}/{identificacion}', [CostaRicaPublicApiController::class, 'regimenEspecial'])
            ->middleware('permission:ver-catalogos');
    });
