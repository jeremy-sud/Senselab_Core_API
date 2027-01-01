<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo de vida del MFA de un usuario: enrolamiento, confirmación, verificación
 * (código TOTP o código de recuperación) y desactivación.
 */
class MfaService
{
    public const RECOVERY_CODES_COUNT = 10;

    public function __construct(private readonly TotpService $totp)
    {
    }

    public function isEnabled(Usuario $usuario): bool
    {
        return (bool) $usuario->mfa_enabled && !empty($usuario->mfa_secret);
    }

    /**
     * Inicia (o reinicia) el enrolamiento: guarda un secreto pendiente que NO exige MFA
     * hasta que el usuario confirme un código válido.
     *
     * @return array{secret: string, otpauth_url: string, otpauth_uri: string}
     */
    public function beginEnrollment(Usuario $usuario): array
    {
        if ($this->isEnabled($usuario)) {
            throw ValidationException::withMessages([
                'mfa' => ['El doble factor ya está activo. Desactívelo antes de configurarlo de nuevo.'],
            ]);
        }

        $secret = $this->totp->generateSecret();

        $usuario->forceFill([
            'mfa_secret' => $secret,
            'mfa_enabled' => false,
            'mfa_confirmed_at' => null,
            'mfa_recovery_codes' => null,
            'mfa_last_used_step' => null,
        ])->save();

        $provisioningUri = $this->totp->provisioningUri($secret, $usuario->email);

        return [
            'secret' => $secret,
            'otpauth_url' => $provisioningUri,
            'otpauth_uri' => $provisioningUri,
        ];
    }

    /**
     * Confirma el enrolamiento con un código generado por la app autenticadora.
     * El secreto que se valida es siempre el guardado en servidor, nunca uno enviado por el cliente.
     *
     * @return list<string> Códigos de recuperación en claro (única vez que se muestran).
     */
    public function confirmEnrollment(Usuario $usuario, string $code): array
    {
        if ($this->isEnabled($usuario)) {
            throw ValidationException::withMessages([
                'code' => ['El doble factor ya está activo.'],
            ]);
        }

        if (empty($usuario->mfa_secret)) {
            throw ValidationException::withMessages([
                'code' => ['Primero inicie la configuración del doble factor.'],
            ]);
        }

        $step = $this->totp->verify($usuario->mfa_secret, $code);

        if ($step === null) {
            throw ValidationException::withMessages([
                'code' => ['El código de verificación es inválido o expiró.'],
            ]);
        }

        $plainCodes = $this->generateRecoveryCodes();

        $usuario->forceFill([
            'mfa_enabled' => true,
            'mfa_confirmed_at' => now(),
            'mfa_recovery_codes' => array_map([$this, 'hashRecoveryCode'], $plainCodes),
            'mfa_last_used_step' => $step,
        ])->save();

        return $plainCodes;
    }

    /**
     * Verifica un código en el login o antes de operaciones sensibles. Acepta un código
     * TOTP de 6 dígitos o un código de recuperación (de un solo uso).
     */
    public function verifyCode(Usuario $usuario, string $code): bool
    {
        if (!$this->isEnabled($usuario)) {
            return false;
        }

        $code = trim($code);

        if (preg_match('/^\d{' . TotpService::DIGITS . '}$/', $code)) {
            return $this->consumeTotp($usuario, $code);
        }

        return $this->consumeRecoveryCode($usuario, $code);
    }

    /**
     * Desactiva el MFA. Exige la contraseña actual y un código válido para que una sesión
     * robada no pueda quitar el segundo factor.
     */
    public function disable(Usuario $usuario, string $password, string $code): void
    {
        if (!$this->isEnabled($usuario)) {
            throw ValidationException::withMessages([
                'mfa' => ['El doble factor no está activo.'],
            ]);
        }

        if (!Hash::check($password, (string) $usuario->password_hash)) {
            throw ValidationException::withMessages([
                'password' => ['La contraseña es incorrecta.'],
            ]);
        }

        if (!$this->verifyCode($usuario, $code)) {
            throw ValidationException::withMessages([
                'code' => ['El código de verificación es inválido o expiró.'],
            ]);
        }

        $usuario->forceFill([
            'mfa_secret' => null,
            'mfa_enabled' => false,
            'mfa_confirmed_at' => null,
            'mfa_recovery_codes' => null,
            'mfa_last_used_step' => null,
        ])->save();
    }

    /**
     * Acepta el código solo si su intervalo es posterior al último consumido. La
     * actualización condicional es atómica: dos peticiones simultáneas con el mismo
     * código no pueden pasar ambas.
     */
    private function consumeTotp(Usuario $usuario, string $code): bool
    {
        if ($usuario->mfa_secret === null || $usuario->mfa_secret === '') {
            return false;
        }

        $step = $this->totp->verify($usuario->mfa_secret, $code, $usuario->mfa_last_used_step);

        if ($step === null) {
            return false;
        }

        $updated = Usuario::query()
            ->whereKey($usuario->getKey())
            ->where(function ($query) use ($step) {
                $query->whereNull('mfa_last_used_step')
                    ->orWhere('mfa_last_used_step', '<', $step);
            })
            ->update(['mfa_last_used_step' => $step]);

        if ($updated !== 1) {
            return false;
        }

        $usuario->forceFill(['mfa_last_used_step' => $step])->syncOriginal();

        return true;
    }

    private function consumeRecoveryCode(Usuario $usuario, string $code): bool
    {
        $hash = $this->hashRecoveryCode($code);

        return DB::transaction(function () use ($usuario, $hash) {
            $fresh = Usuario::query()->whereKey($usuario->getKey())->lockForUpdate()->first();
            if (! $fresh) {
                return false;
            }
            $stored = $fresh->mfa_recovery_codes ?? [];

            $index = null;
            foreach ($stored as $i => $candidate) {
                if (hash_equals($candidate, $hash)) {
                    $index = $i;
                }
            }

            if ($index === null) {
                return false;
            }

            unset($stored[$index]);
            $fresh->forceFill(['mfa_recovery_codes' => array_values($stored)])->save();
            $usuario->forceFill(['mfa_recovery_codes' => array_values($stored)])->syncOriginal();

            return true;
        });
    }

    /**
     * @return list<string> Códigos con formato XXXXX-XXXXX.
     */
    private function generateRecoveryCodes(): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES_COUNT; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(5)));
            $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5, 5);
        }

        return $codes;
    }

    private function hashRecoveryCode(string $code): string
    {
        return hash('sha256', strtoupper(str_replace(['-', ' '], '', trim($code))));
    }
}
