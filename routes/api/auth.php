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
use App\Http\Controllers\API\PasskeyController;
use App\Http\Controllers\API\UserSessionController;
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

// FASE 70.3 — Autenticación passwordless con WebAuthn / Passkeys (FIDO2)
Route::post('/auth/passkeys/login/options', [PasskeyController::class, 'loginOptions'])
    ->middleware('throttle:login');
Route::post('/auth/passkeys/login/verify', [PasskeyController::class, 'loginVerify'])
    ->middleware('throttle:login_mfa');

/*
|--------------------------------------------------------------------------
| Rutas Autenticadas de Perfil y Sesiones Multi-Dispositivo
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/user', [AuthController::class, 'me']);
    Route::get('/user/permissions', [AuthController::class, 'permissions']);

    // FASE 70.3 — Autogestión de sesiones multi-dispositivo
    Route::get('/sessions', [UserSessionController::class, 'index']);
    Route::delete('/sessions', [UserSessionController::class, 'destroyOthers']);
    Route::delete('/sessions/{id}', [UserSessionController::class, 'destroy'])->whereNumber('id');
});
