<?php

/**
 * Rutas de Observabilidad
 * - Health Checks, Métricas, Prometheus
 * 
 * @package routes/api
 */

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

// Metrics endpoint (Prometheus format - restringido a red interna, Bearer token o admin)
Route::get('/metrics', [MetricsController::class, 'index'])
    ->middleware(['metrics.auth', 'throttle:reports'])
    ->name('metrics.prometheus');

Route::get('/metrics/health', [MetricsController::class, 'health'])
    ->middleware('metrics.auth')
    ->name('metrics.health');
