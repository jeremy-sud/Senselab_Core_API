<?php

declare(strict_types=1);

/**
 * Configuración de Seguridad Zero-Trust (FASE 70.3):
 * - Step-Up MFA (< 5 min) para operaciones críticas
 * - WebAuthn / Passkeys FIDO2 (ES256 / RS256)
 * - Gestión de sesiones multi-dispositivo
 */
return [
    'step_up' => [
        'enabled' => (bool) env('STEP_UP_MFA_ENABLED', true),
        'ttl_seconds' => max(60, (int) env('STEP_UP_MFA_TTL_SECONDS', 300)),
        // Si es true, los usuarios sin MFA/Passkey reciben 403 MFA_ENROLLMENT_REQUIRED en rutas críticas.
        // Si es false (por defecto), se exige Step-Up estricto a todo usuario que ya tenga MFA o Passkeys activos.
        'require_enrollment' => (bool) env('STEP_UP_MFA_REQUIRE_ENROLLMENT', false),
    ],

    'webauthn' => [
        'rp_id' => env('WEBAUTHN_RP_ID', null),
        'rp_name' => env('WEBAUTHN_RP_NAME', 'Senselab ERP'),
        'allowed_origins' => array_values(array_filter(
            array_map('trim', explode(',', (string) env('WEBAUTHN_ALLOWED_ORIGINS', '')))
        )),
        'challenge_ttl_seconds' => max(60, (int) env('WEBAUTHN_CHALLENGE_TTL_SECONDS', 300)),
        'user_verification' => env('WEBAUTHN_USER_VERIFICATION', 'preferred'),
    ],

    'sessions' => [
        'max_active_per_user' => max(1, (int) env('AUTH_MAX_ACTIVE_SESSIONS', 10)),
    ],
];
