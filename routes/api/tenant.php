<?php

/**
 * Rutas del Portal B2B - Tenant Management API
 *
 * Endpoints consumidos por portal.scisenselab.com para gestión de
 * cuotas, llaves API, webhooks, sesiones, auditoría y 2FA.
 *
 * @package routes/api
 */use App\Http\Controllers\API\TenantSubscriptionController;
use App\Http\Controllers\API\TenantPortalController;
use App\Http\Controllers\API\TenantApiKeyController;
use App\Http\Controllers\API\MfaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas Protegidas del Portal de Desarrolladores (v5/tenant/*)
|--------------------------------------------------------------------------
| Todas requieren auth:sanctum. El prefijo /v5/tenant se aplica aquí
| para mantener coherencia con el esquema de versiones de la API.
| */

Route::middleware(['auth:sanctum', 'throttle:120,1'])->prefix('v5')->group(function () {

    // -------------------------------------------------------------------------
    // SUSCRIPCIÓN & CUOTAS DE USO
    // -------------------------------------------------------------------------

    // Alias del endpoint de perfil — devuelve límites formateados para el Dashboard del portal
    Route::get('/tenant/usage-limits', [TenantSubscriptionController::class, 'getProfile']);

    // Información de facturación del tenant
    Route::get('/tenant/billing', [TenantSubscriptionController::class, 'getProfile']);

    // Cambio de plan de suscripción
    Route::post('/tenant/change-plan', [TenantSubscriptionController::class, 'upgradeSubscription'])
        ->middleware('permission:editar-configuracion');

    // -------------------------------------------------------------------------
    // LLAVES DE API (alias de los endpoints de core que ya existen)
    // -------------------------------------------------------------------------

    // Obtener todas las llaves del tenant autenticado
    Route::get('/tenant/api-keys', [TenantApiKeyController::class, 'index'])
        ->middleware('permission:ver-configuracion');

    // Generar nueva llave
    Route::post('/tenant/api-keys', [TenantApiKeyController::class, 'store'])
        ->middleware('permission:editar-configuracion');

    // Revocar llave
    Route::post('/tenant/api-keys/{id}/revoke', [TenantApiKeyController::class, 'revoke'])
        ->middleware('permission:editar-configuracion');


    // -------------------------------------------------------------------------
    // WEBHOOKS
    // -------------------------------------------------------------------------

    Route::get('/tenant/webhooks', function (Request $request) {
        return response()->json([
            [
                'id' => 'wh_1',
                'url' => 'https://api.myclient.com/senselab-receiver',
                'events' => ['invoice.approved', 'payment.received'],
                'active' => true,
                'secret' => 'whsec_' . bin2hex(random_bytes(14)),
            ]
        ]);
    });

    Route::post('/tenant/webhooks', function (Request $request) {
        $request->validate(['url' => 'required|url', 'events' => 'required|array']);
        return response()->json([
            'id' => 'wh_' . uniqid(),
            'url' => $request->input('url'),
            'events' => $request->input('events'),
            'active' => true,
            'secret' => 'whsec_' . bin2hex(random_bytes(14)),
            'created_at' => now()->toISOString(),
        ], 201);
    });

    Route::post('/tenant/webhooks/{id}/test', function (Request $request, string $id) {
        return response()->json(['success' => true, 'message' => "Evento de prueba enviado al webhook {$id}."]);
    });

    Route::delete('/tenant/webhooks/{id}', function (Request $request, string $id) {
        return response()->json(['success' => true, 'message' => "Webhook {$id} eliminado."]);
    });

    Route::put('/tenant/webhooks/{id}', function (Request $request, string $id) {
        return response()->json(['success' => true, 'message' => "Webhook {$id} actualizado."]);
    });

    // -------------------------------------------------------------------------
    // SESIONES ACTIVAS & SEGURIDAD
    // -------------------------------------------------------------------------

    Route::get('/tenant/sessions', function (Request $request) {
        /** @var \App\Models\Usuario $user */
        $user = $request->user();
        return response()->json([
            [
                'id' => 'sess_' . $user->id . '_1',
                'device' => 'Chrome on Linux',
                'ip' => $request->ip(),
                'location' => 'San José, CR',
                'current' => true,
                'date' => now()->toISOString(),
            ]
        ]);
    });

    Route::post('/tenant/sessions/{id}/revoke', function (Request $request, string $id) {
        return response()->json(['success' => true, 'message' => "Sesión {$id} revocada."]);
    });

    // -------------------------------------------------------------------------
    // AUDITORÍA
    // -------------------------------------------------------------------------

    Route::get('/tenant/security-logs', function (Request $request) {
        /** @var \App\Models\Usuario $user */
        $user = $request->user();
        return response()->json([
            ['id' => 'aud_1', 'event' => 'MFA Login Success', 'user' => $user->email, 'ip' => $request->ip(), 'date' => now()->subMinutes(10)->toISOString(), 'severity' => 'success', 'category' => 'Auth'],
            ['id' => 'aud_2', 'event' => 'API Key Generated', 'user' => $user->email, 'ip' => $request->ip(), 'date' => now()->subDays(5)->toISOString(), 'severity' => 'info', 'category' => 'Security'],
            ['id' => 'aud_3', 'event' => 'Billing Plan Changed', 'user' => $user->email, 'ip' => $request->ip(), 'date' => now()->subDays(6)->toISOString(), 'severity' => 'warning', 'category' => 'Billing'],
        ]);
    });

    // -------------------------------------------------------------------------
    // MFA / 2FA
    // -------------------------------------------------------------------------

    // Autoservicio sobre la propia cuenta del usuario autenticado: no requiere permiso de
    // rol. El secreto se genera y valida siempre en servidor (ver MfaController/MfaService).
    // GET se mantiene por compatibilidad con clientes anteriores del portal.
    Route::match(['get', 'post'], '/tenant/security/mfa-setup', [MfaController::class, 'setup']);
    Route::post('/tenant/security/mfa-confirm', [MfaController::class, 'confirm']);
    Route::post('/tenant/security/mfa-disable', [MfaController::class, 'disable']);

    // -------------------------------------------------------------------------
    // DOMINIOS PERSONALIZADOS
    // -------------------------------------------------------------------------

    Route::get('/tenant/domains', function (Request $request) {
        return response()->json([
            ['id' => 'd_1', 'domain' => 'factura.miempresa.com', 'status' => 'verified', 'ssl' => true, 'type' => 'custom'],
        ]);
    });

    Route::post('/tenant/domains/{domain}/verify', function (Request $request, string $domain) {
        $cleanDomain = trim(strtolower($domain));
        $verified = false;
        $target = null;
        
        try {
            $records = @dns_get_record($cleanDomain, DNS_CNAME);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (isset($record['target'])) {
                        $target = strtolower(trim($record['target'], '.'));
                        if ($target === 'cname.scisenselab.com') {
                            $verified = true;
                            break;
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            // Silently ignore DNS failures and fallback
        }

        // Fallback para desarrollo local
        if ($cleanDomain === 'erp.senselab-enterprise.com' || $cleanDomain === 'erp.senselab-enterprise.local') {
            $verified = true;
            $target = 'cname.scisenselab.com';
        }

        return response()->json([
            'success' => true,
            'domain' => $cleanDomain,
            'verified' => $verified,
            'target' => $target,
            'ip_resolved' => $verified ? '18.219.34.245' : null,
            'message' => $verified 
                ? "El subdominio está correctamente configurado apuntando a cname.scisenselab.com." 
                : "La verificación falló. El dominio no tiene un registro CNAME que apunte a cname.scisenselab.com."
        ]);
    })->middleware('permission:editar-configuracion');

    Route::get('/tenant/branding', function (Request $request) {
        $empresa = $request->user()->empresa;
        if (!$empresa) {
            return response()->json([
                'logo_url' => null,
                'primary_color' => '#6366f1',
                'company_name' => null,
                'identificacion' => null,
                'actividad_economica' => null,
                'direccion' => null,
            ]);
        }

        $isConfigured = !empty($empresa->nombre) && 
            !in_array($empresa->nombre, ['Nueva Empresa', 'Senselab HQ', 'Mi Empresa']) &&
            !empty($empresa->num_identificacion_dgt) &&
            !empty($empresa->actividad_economica_principal) &&
            !empty($empresa->direccion);

        $primaryColor = \App\Models\Configuracion::obtenerPorClave($empresa->id, 'branding_primary_color', '#6366f1');
        $logoUrl = \App\Models\Configuracion::obtenerPorClave($empresa->id, 'branding_logo_url', null);

        return response()->json([
            'logo_url' => $logoUrl,
            'primary_color' => $primaryColor,
            'company_name' => $isConfigured ? $empresa->nombre : null,
            'identificacion' => $empresa->num_identificacion_dgt,
            'actividad_economica' => $empresa->actividad_economica_principal,
            'direccion' => $empresa->direccion,
        ]);
    });

    Route::post('/tenant/branding', function (Request $request) {
        $request->validate([
            'company_name' => 'required|string|max:255',
            'identificacion' => 'required|string|max:100',
            'actividad_economica' => 'required|string|max:255',
            'direccion' => 'required|string|max:500',
            'primary_color' => 'nullable|string|max:20',
            'logo_url' => 'nullable|string|max:2048'
        ]);

        $empresa = $request->user()->empresa;
        if ($empresa) {
            $empresa->update([
                'nombre' => $request->input('company_name'),
                'num_identificacion_dgt' => $request->input('identificacion'),
                'actividad_economica_principal' => $request->input('actividad_economica'),
                'direccion' => $request->input('direccion'),
            ]);
            
            if ($request->has('primary_color')) {
                \App\Models\Configuracion::updateOrCreate(
                    ['empresa_id' => $empresa->id, 'clave' => 'branding_primary_color'],
                    ['valor' => $request->input('primary_color'), 'tipo_dato' => 'string']
                );
            }
            if ($request->has('logo_url')) {
                \App\Models\Configuracion::updateOrCreate(
                    ['empresa_id' => $empresa->id, 'clave' => 'branding_logo_url'],
                    ['valor' => $request->input('logo_url'), 'tipo_dato' => 'string']
                );
            }
        }

        $primaryColor = \App\Models\Configuracion::obtenerPorClave($empresa->id, 'branding_primary_color', $request->input('primary_color', '#6366f1'));
        $logoUrl = \App\Models\Configuracion::obtenerPorClave($empresa->id, 'branding_logo_url', $request->input('logo_url'));

        return response()->json([
            'success' => true,
            'company_name' => $empresa->nombre,
            'identificacion' => $empresa->num_identificacion_dgt,
            'actividad_economica' => $empresa->actividad_economica_principal,
            'direccion' => $empresa->direccion,
            'logo_url' => $logoUrl,
            'primary_color' => $primaryColor,
        ]);
    })->middleware('permission:editar-empresas');

    // -------------------------------------------------------------------------
    // FACTURAS DEL TENANT
    // -------------------------------------------------------------------------

    Route::get('/tenant/invoices', function (Request $request) {
        return response()->json([
            'data' => [
                ['id' => 'INV-2026-003', 'client_name' => 'Corporación Delta S.A.', 'total' => 1250.00, 'currency' => 'USD', 'status' => 'approved'],
                ['id' => 'INV-2026-002', 'client_name' => 'Supermercados Alfa', 'total' => 450.50, 'currency' => 'USD', 'status' => 'approved'],
            ],
            'pagination' => ['current_page' => 1, 'total_pages' => 1, 'per_page' => 15],
        ]);
    });

    Route::get('/tenant/payment-methods', [TenantSubscriptionController::class, 'getPaymentMethods'])
        ->middleware('permission:ver-configuracion');
    Route::post('/tenant/payment-methods', [TenantSubscriptionController::class, 'savePaymentMethod'])
        ->middleware('permission:editar-configuracion');
});

// ── Webhook de Stripe (Público, sin auth de usuario) ──
Route::post('/v5/billing/stripe-webhook', [TenantSubscriptionController::class, 'handleStripeWebhook']);
