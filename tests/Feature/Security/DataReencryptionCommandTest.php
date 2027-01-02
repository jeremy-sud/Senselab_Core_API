<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\ConfiguracionApi;
use App\Models\CuentaBancaria;
use App\Models\Empresa;
use App\Models\FeCertificadoDigital;
use App\Models\FeOAuthToken;
use App\Models\Usuario;
use App\Models\Webhook;
use App\Services\EncryptionService;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DataReencryptionCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $originalKey;

    private mixed $originalPreviousKeys;

    private string $originalCipher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalKey = (string) config('app.key');
        $this->originalPreviousKeys = config('app.previous_keys', []);
        $this->originalCipher = (string) config('app.cipher', 'AES-256-CBC');
    }

    protected function tearDown(): void
    {
        config([
            'app.key' => $this->originalKey,
            'app.previous_keys' => $this->originalPreviousKeys,
            'app.cipher' => $this->originalCipher,
            'encryption.cipher' => $this->originalCipher,
        ]);
        Crypt::swap(new Encrypter($this->decodeKey($this->originalKey), $this->originalCipher));
        EncryptionService::resetEncrypter();

        parent::tearDown();
    }

    public function test_reencrypts_all_six_models_from_previous_key_with_dry_run_idempotency_and_verify(): void
    {
        $oldKeyRaw = random_bytes(32);
        $newKeyRaw = random_bytes(32);
        $oldKeyB64 = 'base64:' . base64_encode($oldKeyRaw);
        $newKeyB64 = 'base64:' . base64_encode($newKeyRaw);

        // 1. Crear registros cifrados con la clave ANTIGUA
        $this->activateKey($oldKeyB64, [], 'AES-256-CBC');

        $empresa = Empresa::factory()->create();

        $usuario = Usuario::factory()->create([
            'empresa_id' => $empresa->id,
            'mfa_secret' => 'JBSWY3DPEHPK3PXP',
            'mfa_enabled' => true,
            'mfa_recovery_codes' => ['AAAAA-11111', 'BBBBB-22222'],
        ]);

        $webhook = Webhook::factory()->create([
            'empresa_id' => $empresa->id,
            'secret' => 'whsec_old_key_secret_123456',
        ]);

        $cuenta = CuentaBancaria::factory()->create([
            'empresa_id' => $empresa->id,
            'numero_cuenta' => '200-01-000-123456-7',
            'iban' => 'CR05015202001026284066',
        ]);

        $certificado = FeCertificadoDigital::factory()->create([
            'empresa_id' => $empresa->id,
            'password_encrypted' => 'P12-SuperSecret-Pin-2027!',
        ]);

        $oauth = FeOAuthToken::factory()->create([
            'empresa_id' => $empresa->id,
            'access_token' => 'hacienda_access_token_xyz',
            'refresh_token' => 'hacienda_refresh_token_abc',
        ]);

        $configEncrypted = ConfiguracionApi::factory()->create([
            'empresa_id' => $empresa->id,
            'clave' => 'stripe_webhook_custom',
            'valor' => 'secret_api_config_value',
            'encriptado' => true,
        ]);

        $configPlain = ConfiguracionApi::factory()->create([
            'empresa_id' => $empresa->id,
            'clave' => 'plain_setting',
            'valor' => 'not-secret-plain-text',
            'encriptado' => false,
        ]);

        $rawWebhookBefore = (string) DB::table('webhooks')->where('id', $webhook->id)->value('secret');

        // 2. Rotar APP_KEY -> newKey manteniendo oldKey en APP_PREVIOUS_KEYS
        $this->activateKey($newKeyB64, [$oldKeyB64], 'AES-256-CBC');

        // 3. Ejecutar --dry-run (no debe modificar BD)
        $this->artisan('security:reencrypt-data', ['--dry-run' => true])
            ->assertExitCode(0);

        $this->assertSame(
            $rawWebhookBefore,
            (string) DB::table('webhooks')->where('id', $webhook->id)->value('secret'),
            '--dry-run no debe alterar los textos cifrados en BD.'
        );

        // 4. Ejecutar re-cifrado real + --verify
        $this->artisan('security:reencrypt-data', ['--verify' => true, '--chunk' => 50])
            ->assertExitCode(0);

        $rawWebhookAfter = (string) DB::table('webhooks')->where('id', $webhook->id)->value('secret');
        $this->assertNotSame($rawWebhookBefore, $rawWebhookAfter);

        // 5. Ejecutar segunda vez sin --force (debe ser 100% idempotente: 0 re-cifrados)
        $this->artisan('security:reencrypt-data', ['--verify' => true])
            ->expectsOutputToContain('0 re-cifrados')
            ->assertExitCode(0);

        // 6. Retirar COMPLETAMENTE APP_PREVIOUS_KEYS y comprobar que todos los modelos descifran exactos
        $this->activateKey($newKeyB64, [], 'AES-256-CBC');

        $this->assertSame('whsec_old_key_secret_123456', $webhook->fresh()?->secret);
        $this->assertSame('200-01-000-123456-7', $cuenta->fresh()?->numero_cuenta);
        $this->assertSame('CR05015202001026284066', $cuenta->fresh()?->iban);
        $this->assertSame('P12-SuperSecret-Pin-2027!', $certificado->fresh()?->password_encrypted);
        $this->assertSame('hacienda_access_token_xyz', $oauth->fresh()?->access_token);
        $this->assertSame('hacienda_refresh_token_abc', $oauth->fresh()?->refresh_token);
        $this->assertSame('secret_api_config_value', $configEncrypted->fresh()?->valor_desencriptado);
        $this->assertSame('not-secret-plain-text', $configPlain->fresh()?->valor_desencriptado);
        $this->assertSame('JBSWY3DPEHPK3PXP', $usuario->fresh()?->mfa_secret);
        $this->assertSame(['AAAAA-11111', 'BBBBB-22222'], $usuario->fresh()?->mfa_recovery_codes);
    }

    public function test_migrates_cipher_from_aes_256_cbc_to_aes_256_gcm_and_rejects_aes_128(): void
    {
        $keyB64 = 'base64:' . base64_encode(random_bytes(32));
        $this->activateKey($keyB64, [], 'AES-256-CBC');

        $empresa = Empresa::factory()->create();
        $webhook = Webhook::factory()->create([
            'empresa_id' => $empresa->id,
            'secret' => 'whsec_cbc_to_gcm_secret',
        ]);

        // Prohibir AES-128-* fail-fast
        $this->artisan('security:reencrypt-data', ['--cipher' => 'AES-128-CBC'])
            ->assertExitCode(1);

        // Migrar solo modelo webhook a AES-256-GCM con verificación
        $this->artisan('security:reencrypt-data', [
            '--model' => ['webhook'],
            '--cipher' => 'AES-256-GCM',
            '--verify' => true,
        ])->assertExitCode(0);

        // Cambiar el encrypter activo a AES-256-GCM y verificar lectura transparente
        $this->activateKey($keyB64, [], 'AES-256-GCM');
        $this->assertSame('whsec_cbc_to_gcm_secret', $webhook->fresh()?->secret);
    }

    public function test_fails_cleanly_on_invalid_model_or_unreadable_ciphertext(): void
    {
        $this->artisan('security:reencrypt-data', ['--model' => ['modelo_inexistente']])
            ->assertExitCode(1);

        $empresa = Empresa::factory()->create();
        $webhook = Webhook::factory()->create(['empresa_id' => $empresa->id]);

        DB::table('webhooks')->where('id', $webhook->id)->update(['secret' => 'corrupted-not-valid-payload']);

        $this->artisan('security:reencrypt-data', ['--model' => ['webhook']])
            ->assertExitCode(1);
    }

    /**
     * @param  list<string>  $previousKeys
     */
    private function activateKey(string $keyB64, array $previousKeys, string $cipher): void
    {
        config([
            'app.key' => $keyB64,
            'app.previous_keys' => $previousKeys,
            'app.cipher' => $cipher,
            'encryption.cipher' => $cipher,
        ]);

        $encrypter = new Encrypter($this->decodeKey($keyB64), $cipher);
        if ($previousKeys !== []) {
            $encrypter->previousKeys(array_map([$this, 'decodeKey'], $previousKeys));
        }

        Crypt::swap($encrypter);
        EncryptionService::resetEncrypter();
    }

    private function decodeKey(string $rawKey): string
    {
        if (str_starts_with($rawKey, 'base64:')) {
            $decoded = base64_decode(substr($rawKey, 7), true);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        return $rawKey;
    }
}
