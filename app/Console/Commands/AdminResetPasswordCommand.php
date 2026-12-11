<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Usuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Comando seguro CLI para restablecer contraseñas administrativas sin exponer
 * credenciales en migraciones, seeders ni logs de CI/CD.
 */
class AdminResetPasswordCommand extends Command
{
    protected $signature = 'senselab:admin-reset-password
                            {email : Correo electrónico del usuario administrador}
                            {--from-env= : Nombre de la variable de entorno con la nueva contraseña (evita pasar secretos en argv)}';

    protected $description = 'Restablece de forma segura la contraseña de un usuario y revoca sus sesiones activas.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Debe proporcionar un correo electrónico válido.');

            return self::FAILURE;
        }

        /** @var Usuario|null $usuario */
        $usuario = Usuario::query()->where('email', $email)->first();
        if (! $usuario) {
            $this->error("No se encontró ningún usuario registrado con el correo: {$email}");

            return self::FAILURE;
        }

        $envVarOption = $this->option('from-env');
        $password = null;

        if (is_string($envVarOption) && trim($envVarOption) !== '') {
            $envName = trim($envVarOption);
            $rawEnvValue = getenv($envName);
            $password = is_string($rawEnvValue) && $rawEnvValue !== '' ? $rawEnvValue : null;

            if ($password === null) {
                $this->error("La variable de entorno '{$envName}' no está definida o está vacía.");

                return self::FAILURE;
            }
        } else {
            $firstInput = (string) $this->secret('Ingrese la nueva contraseña (mínimo 12 caracteres con mayúscula, minúscula, número y símbolo)');
            $confirmation = (string) $this->secret('Confirme la nueva contraseña');

            if (! hash_equals($firstInput, $confirmation)) {
                $this->error('Las contraseñas ingresadas no coinciden.');

                return self::FAILURE;
            }

            $password = $firstInput;
        }

        if (! $this->meetsPasswordPolicy($password)) {
            $this->error('La contraseña debe tener al menos 12 caracteres e incluir mayúsculas, minúsculas, dígitos y símbolos.');

            return self::FAILURE;
        }

        $usuario->forceFill([
            'password_hash' => Hash::make($password),
            'activo' => true,
            'eliminado' => false,
        ])->save();

        // Revocar todos los tokens Sanctum existentes tras rotación de credenciales
        $revokedTokens = $usuario->tokens()->delete();
        $usuario->clearPermissionCache();

        Log::warning('[Security CLI] Contraseña restablecida mediante senselab:admin-reset-password', [
            'usuario_id' => $usuario->id,
            'email' => $usuario->email,
            'revoked_tokens' => $revokedTokens,
        ]);

        $this->info("Contraseña actualizada correctamente para {$usuario->email}. Tokens revocados: {$revokedTokens}.");

        return self::SUCCESS;
    }

    private function meetsPasswordPolicy(string $password): bool
    {
        return strlen($password) >= 12
            && preg_match('/[A-Z]/', $password) === 1
            && preg_match('/[a-z]/', $password) === 1
            && preg_match('/[0-9]/', $password) === 1
            && preg_match('/[^A-Za-z0-9]/', $password) === 1;
    }
}
