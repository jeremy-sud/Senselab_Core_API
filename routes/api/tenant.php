<?php

/**
 * Rutas del Portal B2B - Tenant Management API
 *
 * Endpoints consumidos por portal.scisenselab.com para gestión de
 * cuotas, llaves API, webhooks, sesiones, auditoría, dominios, branding y 2FA.
 *
 * @package routes/api
 */

use App\Http\Controllers\API\MfaController;
use App\Http\Controllers\API\PasskeyController;
use App\Http\Controllers\API\PlatformAdminController;
use App\Http\Controllers\API\TenantApiKeyController;
use App\Http\Controllers\API\TenantBillingCardController;
use App\Http\Controllers\API\TenantDomainController;
use App\Http\Controllers\API\TenantPortalController;
use App\Http\Controllers\API\TenantSubscriptionController;
use App\Http\Controllers\API\UserPreferenceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas Protegidas del Portal de Desarrolladores (v5/tenant/*)
|--------------------------------------------------------------------------
| Todas requieren auth:sanctum. Sin closures para compatibilidad con route:cache.
*/

Route::middleware(['auth:sanctum', 'throttle:120,1'])->prefix('v5')->group(function () {

    // -------------------------------------------------------------------------
    // PERFIL, SUSCRIPCIÓN & CUOTAS DE USO (FASE 52: fuera de /api/auth/*)
    // -------------------------------------------------------------------------

    Route::get('/user/profile', [TenantSubscriptionController::class, 'getProfile']);
    Route::get('/user/preferences', [UserPreferenceController::class, 'show']);
    Route::post('/user/preferences', [UserPreferenceController::class, 'update']);
    Route::post('/billing/subscription/upgrade', [TenantSubscriptionController::class, 'upgradeSubscription'])
        ->middleware('permission:editar-configuracion');
    Route::get('/billing/card', [TenantBillingCardController::class, 'show'])
        ->middleware('permission:ver-configuracion');
    Route::post('/billing/card', [TenantBillingCardController::class, 'store'])
        ->middleware('permission:editar-configuracion');
    Route::delete('/billing/card', [TenantBillingCardController::class, 'destroy'])
        ->middleware('permission:editar-configuracion');
    Route::get('/tenant/usage-limits', [TenantSubscriptionController::class, 'getProfile']);
    Route::get('/tenant/billing', [TenantSubscriptionController::class, 'getProfile']);
    Route::post('/tenant/change-plan', [TenantSubscriptionController::class, 'upgradeSubscription'])
        ->middleware('permission:editar-configuracion');

    // -------------------------------------------------------------------------
    // LLAVES DE API
    // -------------------------------------------------------------------------

    Route::get('/tenant/api-keys/scopes', [TenantApiKeyController::class, 'scopes'])
        ->middleware('permission:ver-configuracion');
    Route::get('/tenant/api-keys', [TenantApiKeyController::class, 'index'])
        ->middleware('permission:ver-configuracion');
    Route::post('/tenant/api-keys', [TenantApiKeyController::class, 'store'])
        ->middleware(['permission:editar-configuracion', 'step_up.mfa']);
    Route::post('/tenant/api-keys/{id}/rotate', [TenantApiKeyController::class, 'rotate'])
        ->middleware(['permission:editar-configuracion', 'step_up.mfa']);
    Route::post('/tenant/api-keys/{id}/revoke', [TenantApiKeyController::class, 'revoke'])
        ->middleware('permission:editar-configuracion');

    // -------------------------------------------------------------------------
    // WEBHOOKS (persistencia real vía TenantPortalService + WebhookService — SEC-13)
    // -------------------------------------------------------------------------

    Route::get('/tenant/webhooks', [TenantPortalController::class, 'listWebhooks'])
        ->middleware('permission:ver-webhooks');
    Route::post('/tenant/webhooks', [TenantPortalController::class, 'storeWebhook'])
        ->middleware('permission:crear-webhooks');
    Route::put('/tenant/webhooks/{id}', [TenantPortalController::class, 'updateWebhook'])
        ->middleware('permission:editar-webhooks');
    Route::delete('/tenant/webhooks/{id}', [TenantPortalController::class, 'destroyWebhook'])
        ->middleware('permission:eliminar-webhooks');
    Route::post('/tenant/webhooks/{id}/test', [TenantPortalController::class, 'testWebhook'])
        ->middleware('permission:editar-webhooks');

    // -------------------------------------------------------------------------
    // SESIONES ACTIVAS & SEGURIDAD (SEC-13)
    // -------------------------------------------------------------------------

    Route::get('/tenant/sessions', [TenantPortalController::class, 'listSessions'])
        ->middleware('permission:ver-sesiones_usuarios');
    Route::post('/tenant/sessions/{id}/revoke', [TenantPortalController::class, 'revokeSession'])
        ->middleware('permission:eliminar-sesiones_usuarios');
    Route::get('/tenant/security-logs', [TenantPortalController::class, 'listSecurityLogs'])
        ->middleware('permission:ver-log_acceso_sistema');

    // -------------------------------------------------------------------------
    // MFA / 2FA (autoservicio sobre la propia cuenta del usuario autenticado — POST estricto)
    // -------------------------------------------------------------------------

    Route::post('/tenant/security/mfa-setup', [MfaController::class, 'setup']);
    Route::post('/tenant/security/mfa-confirm', [MfaController::class, 'confirm']);
    Route::post('/tenant/security/mfa-disable', [MfaController::class, 'disable']);

    // FASE 70.3 — Step-Up MFA (< 5 min) y WebAuthn / Passkeys (FIDO2)
    Route::get('/tenant/security/step-up/status', [MfaController::class, 'stepUpStatus']);
    Route::post('/tenant/security/step-up/passkey-options', [MfaController::class, 'stepUpPasskeyOptions']);
    Route::post('/tenant/security/step-up/verify', [MfaController::class, 'stepUpVerify'])
        ->middleware('throttle:login_mfa');

    Route::get('/tenant/security/passkeys', [PasskeyController::class, 'index']);
    Route::post('/tenant/security/passkeys/register/options', [PasskeyController::class, 'registerOptions']);
    Route::post('/tenant/security/passkeys/register/verify', [PasskeyController::class, 'registerVerify']);
    Route::delete('/tenant/security/passkeys/{id}', [PasskeyController::class, 'destroy'])->whereNumber('id');

    // -------------------------------------------------------------------------
    // DOMINIOS PERSONALIZADOS (persistencia real + DNS CNAME + Caddy On-Demand TLS)
    // -------------------------------------------------------------------------

    Route::get('/tenant/domains', [TenantDomainController::class, 'index'])
        ->middleware('permission:ver-configuracion');
    Route::post('/tenant/domains', [TenantDomainController::class, 'store'])
        ->middleware('permission:editar-configuracion');
    Route::delete('/tenant/domains/{id}', [TenantDomainController::class, 'destroy'])
        ->middleware('permission:editar-configuracion');
    Route::post('/tenant/domains/{domain}/verify', [TenantDomainController::class, 'verify'])
        ->middleware('permission:editar-configuracion');

    // -------------------------------------------------------------------------
    // BRANDING CORPORATIVO (lectura abierta a usuarios autenticados del tenant; escritura RBAC)
    // -------------------------------------------------------------------------

    Route::get('/tenant/branding', [TenantPortalController::class, 'getBranding']);
    Route::post('/tenant/branding', [TenantPortalController::class, 'updateBranding'])
        ->middleware('permission:editar-empresas');

    // -------------------------------------------------------------------------
    // FACTURAS & MÉTODOS DE PAGO DEL TENANT
    // -------------------------------------------------------------------------

    Route::get('/tenant/invoices', [TenantPortalController::class, 'listInvoices'])
        ->middleware('permission:ver-ventas');
    Route::get('/tenant/payment-methods', [TenantSubscriptionController::class, 'getPaymentMethods'])
        ->middleware('permission:ver-configuracion');
    Route::post('/tenant/payment-methods', [TenantSubscriptionController::class, 'savePaymentMethod'])
        ->middleware('permission:editar-configuracion');

    // -------------------------------------------------------------------------
    // CONSOLA GLOBAL DE PLATAFORMA (Super Administrador; prefijo /platform evita bloqueos WAF en /admin)
    // -------------------------------------------------------------------------

    Route::get('/platform/users', [PlatformAdminController::class, 'listUsers'])
        ->middleware('permission:ver-usuarios');
    Route::get('/platform/activity', [PlatformAdminController::class, 'listActivity'])
        ->middleware('permission:ver-log_acceso_sistema');
    Route::post('/platform/users/{tenantId}/override', [PlatformAdminController::class, 'overrideTenantPlan'])
        ->middleware('permission:editar-empresas');
});

// ── Verificación B2B máquina-a-máquina mediante X-API-Key ──
Route::get('/v5/api-keys/verify', [TenantApiKeyController::class, 'verify'])
    ->middleware(['auth.apikey', 'throttle:120,1'])
    ->name('api-keys.verify');

// ── Webhook de Stripe (Público, protegido por firma criptográfica Stripe-Signature) ──
Route::post('/v5/billing/stripe-webhook', [TenantSubscriptionController::class, 'handleStripeWebhook']);
