<?php

use App\Http\Controllers\API\SystemInfoController;
use App\Http\Controllers\API\UrlShortenerController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SystemInfoController::class, 'redirectToDocumentation'])->name('web.home');

// Ruta pública para redirigir URLs acortadas
Route::get('/s/{slug}', [UrlShortenerController::class, 'redirect'])->name('url.redirect');
