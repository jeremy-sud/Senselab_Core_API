<?php

/**
 * Rutas de Webhooks
 * FASE 20: Configuración y gestión de webhooks por tenant
 *
 * @package routes/api
 */

use App\Http\Controllers\API\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de Webhooks
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {

    // Eventos disponibles (sin middleware de permiso — informativo)
    Route::get('/webhooks/eventos-disponibles', [WebhookController::class, 'eventosDisponibles'])
        ->middleware('permission:ver-webhooks');

    // Outbox Transaccional — Dead Letter Queue (DLQ) auditable (FASE 68.2)
    Route::get('/webhooks/outbox/dead-letters', [WebhookController::class, 'outboxDeadLetters'])
        ->middleware('permission:ver-webhooks');
    Route::post('/webhooks/outbox/{id}/retry', [WebhookController::class, 'retryOutboxDeadLetter'])
        ->middleware('permission:editar-webhooks');

    // CRUD de Webhooks (RBAC granular por verbo HTTP — SEC-13)
    Route::get('/webhooks', [WebhookController::class, 'index'])
        ->middleware('permission:ver-webhooks');
    Route::post('/webhooks', [WebhookController::class, 'store'])
        ->middleware('permission:crear-webhooks');
    Route::get('/webhooks/{webhook}', [WebhookController::class, 'show'])
        ->middleware('permission:ver-webhooks');
    Route::put('/webhooks/{webhook}', [WebhookController::class, 'update'])
        ->middleware('permission:editar-webhooks');
    Route::patch('/webhooks/{webhook}', [WebhookController::class, 'update'])
        ->middleware('permission:editar-webhooks');
    Route::delete('/webhooks/{webhook}', [WebhookController::class, 'destroy'])
        ->middleware('permission:eliminar-webhooks');

    // Logs de entrega
    Route::get('/webhooks/{webhook}/logs', [WebhookController::class, 'logs'])
        ->middleware('permission:ver-webhooks');

    // Probar conectividad
    Route::post('/webhooks/{webhook}/test', [WebhookController::class, 'test'])
        ->middleware('permission:editar-webhooks');

    // Reactivar webhook auto-pausado por circuit breaker (FASE 68.3)
    Route::post('/webhooks/{webhook}/reactivar', [WebhookController::class, 'reactivar'])
        ->middleware('permission:editar-webhooks');

    // Regenerar secret
    Route::post('/webhooks/{webhook}/regenerar-secret', [WebhookController::class, 'regenerarSecret'])
        ->middleware('permission:editar-webhooks');
});
