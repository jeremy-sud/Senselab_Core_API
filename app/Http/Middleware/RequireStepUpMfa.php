<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Usuario;
use App\Services\Auth\StepUpAuthService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `RequireStepUpMfa` (`step_up.mfa` — FASE 70.3).
 *
 * Exige re-validación reciente de segundo factor (< 5 min vía TOTP o Passkey)
 * antes de operaciones críticas (certificados .p12, reversión contable,
 * procesamiento de nómina y emisión/rotación de API Keys B2B).
 */
class RequireStepUpMfa
{
    public function __construct(
        private readonly StepUpAuthService $stepUpService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('security.step_up.enabled', true)) {
            return $next($request);
        }

        $usuario = $request->user();
        if (! $usuario instanceof Usuario) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
                'code' => 401,
            ], 401);
        }

        $methods = $this->stepUpService->availableMethods($usuario);
        $requireEnrollment = (bool) config('security.step_up.require_enrollment', false);

        if ($methods === []) {
            if (! $requireEnrollment) {
                return $next($request);
            }

            return response()->json([
                'success' => false,
                'message' => 'Esta operación crítica requiere activar 2FA (TOTP) o registrar una Passkey antes de continuar.',
                'error_code' => 'MFA_ENROLLMENT_REQUIRED',
                'step_up_required' => true,
                'enrollment_required' => true,
                'code' => 403,
            ], 403);
        }

        if ($this->stepUpService->isVerified($usuario)) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Se requiere verificación Step-Up MFA reciente (< ' . $this->stepUpService->ttlSeconds() . 's) para ejecutar esta operación crítica.',
            'error_code' => 'STEP_UP_MFA_REQUIRED',
            'step_up_required' => true,
            'methods' => $methods,
            'ttl_seconds' => $this->stepUpService->ttlSeconds(),
            'verify_endpoint' => '/api/v5/tenant/security/step-up/verify',
            'code' => 403,
        ], 403);
    }
}
