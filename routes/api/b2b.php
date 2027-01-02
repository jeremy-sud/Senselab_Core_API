<?php

declare(strict_types=1);

/**
 * Rutas de Integración B2B máquina-a-máquina (`X-API-Key` + `apikey.scope:*` — FASE 69.1).
 *
 * @package routes/api
 */

use App\Http\Controllers\API\B2bIntegrationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth.apikey', 'throttle:120,1'])
    ->prefix('v5/b2b')
    ->group(function (): void {
        Route::get('/clientes', [B2bIntegrationController::class, 'listClientes'])
            ->middleware('apikey.scope:clients:read');
        Route::post('/clientes', [B2bIntegrationController::class, 'storeCliente'])
            ->middleware(['apikey.scope:clients:write', 'idempotency']);

        Route::get('/productos', [B2bIntegrationController::class, 'listProductos'])
            ->middleware('apikey.scope:products:read');

        Route::get('/ventas', [B2bIntegrationController::class, 'listVentas'])
            ->middleware('apikey.scope:sales:read');
        Route::post('/ventas', [B2bIntegrationController::class, 'storeVenta'])
            ->middleware(['apikey.scope:sales:write', 'idempotency']);

        Route::get('/comprobantes', [B2bIntegrationController::class, 'listComprobantes'])
            ->middleware('apikey.scope:invoices:read');
        Route::post('/comprobantes', [B2bIntegrationController::class, 'storeComprobante'])
            ->middleware(['apikey.scope:invoices:write', 'idempotency']);
        Route::get('/comprobantes/{id}/estado', [B2bIntegrationController::class, 'getComprobanteEstado'])
            ->middleware('apikey.scope:invoices:read');

        Route::post('/pagos', [B2bIntegrationController::class, 'storePago'])
            ->middleware(['apikey.scope:payments:write', 'idempotency']);
    });
