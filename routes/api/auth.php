<?php

/**
 * Rutas de Autenticación y Perfil de Usuario
 * 
 * @package routes/api
 */

use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\GoogleAuthController;
use App\Http\Controllers\API\AppleAuthController;
use App\Http\Controllers\API\MfaController;
use App\Http\Controllers\API\TenantSubscriptionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas Públicas de Autenticación
|--------------------------------------------------------------------------
*/

// Login con rate limiting estricto (5 intentos por minuto)
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');

// Segundo paso del login para usuarios con doble factor (limitador propio; además cada
// desafío se invalida tras 5 códigos incorrectos).
Route::post('/login/mfa', [MfaController::class, 'challenge'])
    ->middleware('throttle:login_mfa');

// Google OAuth
Route::get('/google/redirect', [GoogleAuthController::class, 'redirectToGoogle'])
    ->middleware('throttle:oauth');
Route::get('/google/callback', [GoogleAuthController::class, 'handleCallback'])
    ->middleware('throttle:oauth');

// Apple OAuth (el callback es POST por política de Apple form_post)
Route::get('/apple/redirect', [AppleAuthController::class, 'redirectToApple'])
    ->middleware('throttle:oauth');
Route::post('/apple/callback', [AppleAuthController::class, 'handleCallback'])
    ->middleware('throttle:oauth');

// Intercambio seguro de código opaco OAuth (TTL 60s, uso único) por sesión o desafío MFA
Route::post('/oauth/exchange', [AuthController::class, 'exchangeOAuthCode'])
    ->middleware('throttle:login');

/*
|--------------------------------------------------------------------------
| Rutas Autenticadas de Perfil
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/user', [AuthController::class, 'me']);
    Route::get('/user/permissions', [AuthController::class, 'permissions']);

    // Endpoints v5 - Suscripciones y Monitoreo de Límites SaaS (Hito 3)
    Route::get('/v5/user/profile', [TenantSubscriptionController::class, 'getProfile']);
    Route::post('/v5/billing/subscription/upgrade', [TenantSubscriptionController::class, 'upgradeSubscription'])
        ->middleware('permission:editar-configuracion');
});
