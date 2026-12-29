<?php

/**
 * Rutas de Observabilidad
 * - Health Checks, Métricas, Prometheus
 *
 * @package routes/api
 */

use App\Http\Controllers\API\DeprecationObservabilityController;
use App\Http\Controllers\API\QueueObservabilityController;
use App\Http\Controllers\HealthCheckController;
use App\Http\Controllers\MetricsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Observabilidad (Health Check y Métricas)
|--------------------------------------------------------------------------
| Estas rutas NO requieren autenticación para permitir que los balanceadores
| de carga y sistemas de monitoreo puedan verificar el estado del servicio.
*/

Route::prefix('health')->group(function () {
    // Health check base endpoint
    Route::get('/', [HealthCheckController::class, 'readiness'])
        ->name('health.index');
    // Liveness probe - ¿Está el servicio vivo?
    Route::get('/live', [HealthCheckController::class, 'liveness'])
        ->name('health.liveness');

    // Readiness probe - ¿Está listo para recibir tráfico?
    Route::get('/ready', [HealthCheckController::class, 'readiness'])
        ->name('health.readiness');

    // Métricas rápidas (protegido contra acceso externo público)
    Route::get('/metrics', [HealthCheckController::class, 'metrics'])
        ->middleware('metrics.auth')
        ->name('health.metrics');

    // Detalles del sistema (requiere autenticación)
    Route::get('/details', [HealthCheckController::class, 'details'])
        ->middleware('auth:sanctum')
        ->name('health.details');
});

// Metrics endpoint (Prometheus format - restringido a red interna, Bearer token o admin; sin throttle:reports para scraping cada 15s)
Route::get('/metrics', [MetricsController::class, 'index'])
    ->middleware('metrics.auth')
    ->name('metrics.prometheus');

Route::get('/metrics/health', [MetricsController::class, 'health'])
    ->middleware('metrics.auth')
    ->name('metrics.health');

// Observabilidad de Colas Asíncronas del Ecosistema (FASE 28)
Route::middleware(['auth:sanctum', 'throttle:60,1'])->prefix('observabilidad/colas')->group(function () {
    Route::get('/', [QueueObservabilityController::class, 'index'])
        ->middleware('permission:ver-configuracion')
        ->name('observabilidad.colas.index');
    Route::post('/reintentar', [QueueObservabilityController::class, 'retry'])
        ->middleware('permission:editar-configuracion')
        ->name('observabilidad.colas.retry');
    Route::delete('/fallidos/{uuid}', [QueueObservabilityController::class, 'forget'])
        ->middleware('permission:editar-configuracion')
        ->name('observabilidad.colas.forget');
});

// Telemetría Pre-Sunset de Alias Deprecados (ADR-002 / FASE 62.3)
Route::middleware(['auth:sanctum', 'throttle:60,1'])->prefix('observabilidad/deprecations')->group(function () {
    Route::get('/', [DeprecationObservabilityController::class, 'index'])
        ->middleware('permission:ver-configuracion')
        ->name('observabilidad.deprecations.index');
});
