<?php

use App\Http\Controllers\API\SystemInfoController;
use App\Http\Controllers\API\UrlShortenerController;
use App\Http\Controllers\Testing\PactProviderStateController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SystemInfoController::class, 'redirectToDocumentation'])->name('web.home');

// Ruta pública para redirigir URLs acortadas
Route::get('/s/{slug}', [UrlShortenerController::class, 'redirect'])->name('url.redirect');

// Provider state handler para Pact PHP — exclusivamente activo en entorno testing (FASE 55)
if (app()->environment('testing')) {
    Route::post('/pact/provider-states', [PactProviderStateController::class, 'handle'])
        ->name('testing.pact.provider-states');
}
