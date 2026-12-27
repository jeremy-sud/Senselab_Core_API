<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\EncryptionService;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class EncryptionServiceTest extends TestCase
{
    private mixed $originalAppKey;
    private mixed $originalPreviousKeys;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalAppKey = config('app.key');
        $this->originalPreviousKeys = config('app.previous_keys');

        EncryptionService::resetEncrypter();
        Config::set('app.cipher', 'AES-256-CBC');
        Config::set('encryption.cipher', 'AES-256-CBC');
        Config::set('encryption.allowed_ciphers', ['AES-256-CBC', 'AES-256-GCM']);
        Config::set('encryption.enabled', true);
        Config::set('encryption.options.support_key_rotation', true);
        Config::set('encryption.options.external_key', null);
        Config::set('encryption.options.log_decryption_access', false);
        Config::set('encryption.trusted_decryptors.ip_whitelist', ['127.0.0.1', '::1']);
    }

    protected function tearDown(): void
    {
        Config::set('app.key', $this->originalAppKey);
        Config::set('app.previous_keys', $this->originalPreviousKeys);
        Config::set('encryption.options.external_key', null);
        EncryptionService::resetEncrypter();

        parent::tearDown();
    }

    #[Test]
    public function get_active_cipher_normaliza_y_rechaza_cifrados_debiles(): void
    {
        $this->assertSame('AES-256-CBC', EncryptionService::getActiveCipher());
        $this->assertSame('AES-256-CBC', EncryptionService::getActiveCipher('   '));
        $this->assertSame('AES-256-GCM', EncryptionService::getActiveCipher(' aes-256-gcm '));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('AES-128-CBC');
        EncryptionService::getActiveCipher('AES-128-CBC');
    }

    #[Test]
    public function cifra_y_descifra_efectivamente_con_aes_256_gcm_cbc_y_campos_por_algoritmo(): void
    {
        $cbc = EncryptionService::encrypt('valor-cbc', 'AES-256-CBC');
        $gcm = EncryptionService::encrypt('valor-gcm', 'AES-256-GCM');

        $this->assertNotNull($cbc);
        $this->assertNotNull($gcm);

        $cbcDecoded = json_decode((string) base64_decode($cbc, true), true);
        $gcmDecoded = json_decode((string) base64_decode($gcm, true), true);
        $this->assertIsArray($cbcDecoded);
        $this->assertIsArray($gcmDecoded);

        $this->assertSame(16, strlen((string) base64_decode((string) $cbcDecoded['iv'], true)));
        $this->assertSame('', $cbcDecoded['tag']);
        $this->assertSame(64, strlen((string) $cbcDecoded['mac']));

        $this->assertSame(12, strlen((string) base64_decode((string) $gcmDecoded['iv'], true)));
        $this->assertSame(16, strlen((string) base64_decode((string) $gcmDecoded['tag'], true)));
        $this->assertSame('', $gcmDecoded['mac']);

        $this->assertSame('valor-cbc', EncryptionService::decrypt($cbc, 'AES-256-CBC'));
        $this->assertSame('valor-gcm', EncryptionService::decrypt($gcm, 'AES-256-GCM'));

        Config::set('encryption.models.UnitModel', [
            'secret_gcm' => ['enabled' => true, 'algorithm' => 'AES-256-GCM'],
            'secret_default' => ['enabled' => true],
        ]);
        $encrypted = EncryptionService::encryptFields([
            'secret_gcm' => 'dato-1',
            'secret_default' => 'dato-2',
        ], 'UnitModel');

        $fieldPayload = json_decode((string) base64_decode((string) $encrypted['secret_gcm'], true), true);
        $this->assertIsArray($fieldPayload);
        $this->assertSame(16, strlen((string) base64_decode((string) $fieldPayload['tag'], true)));

        $decrypted = EncryptionService::decryptFields($encrypted, 'UnitModel');
        $this->assertSame('dato-1', $decrypted['secret_gcm']);
        $this->assertSame('dato-2', $decrypted['secret_default']);
    }

    #[Test]
    public function soporta_previous_keys_en_array_o_csv_external_key_y_respeta_support_key_rotation(): void
    {
        $rawOldKey = random_bytes(32);
        $rawNewKey = random_bytes(32);
        $rawExternalKey = random_bytes(32);

        $oldKeyStr = 'base64:' . base64_encode($rawOldKey);
        $newKeyStr = 'base64:' . base64_encode($rawNewKey);
        $extKeyStr = 'base64:' . base64_encode($rawExternalKey);

        $historicalCbc = (new Encrypter($rawOldKey, 'AES-256-CBC'))->encrypt('secreto-historico');

        // 1. previous_keys como cadena CSV + cambio de modo CBC -> GCM
        Config::set('app.key', $newKeyStr);
        Config::set('app.previous_keys', " ,{$oldKeyStr},short-invalid-key");
        Config::set('encryption.cipher', 'AES-256-GCM');
        EncryptionService::resetEncrypter();

        $this->assertSame('secreto-historico', EncryptionService::decrypt($historicalCbc));

        // 2. Desactivar support_key_rotation bloquea fallback de clave previa y modo alterno
        Config::set('encryption.options.support_key_rotation', false);
        EncryptionService::resetEncrypter();

        $this->assertNull(EncryptionService::decrypt($historicalCbc));

        // 3. external_key cifra con la clave externa y lee datos previos de app.key cuando rotacion esta activa
        Config::set('encryption.options.support_key_rotation', true);
        Config::set('app.previous_keys', []);
        $withAppKey = (new Encrypter($rawNewKey, 'AES-256-GCM'))->encrypt('secreto-app-key');
        Config::set('encryption.options.external_key', $extKeyStr);
        EncryptionService::resetEncrypter();

        $this->assertSame('secreto-app-key', EncryptionService::decrypt($withAppKey));
        $writtenWithExternal = EncryptionService::encrypt('secreto-externo');
        $this->assertNotNull($writtenWithExternal);
        $this->assertSame(
            'secreto-externo',
            (new Encrypter($rawExternalKey, 'AES-256-GCM'))->decrypt($writtenWithExternal)
        );
    }

    #[Test]
    public function rechaza_clave_incompatible_y_rotate_key_bloquea_cifrado_debil(): void
    {
        Config::set('app.key', 'clave-corta');
        Config::set('encryption.cipher', 'AES-256-GCM');
        EncryptionService::resetEncrypter();

        // encrypt captura RuntimeException de longitud de clave en log y retorna null
        $this->assertNull(EncryptionService::encrypt('dato'));

        Config::set('app.key', $this->originalAppKey);
        Config::set('encryption.cipher', 'AES-128-CBC');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('AES-128-CBC');
        EncryptionService::rotateKey(
            \App\Models\Usuario::class,
            'document_number',
            new Encrypter(random_bytes(32), 'AES-256-CBC')
        );
    }

    #[Test]
    public function estadisticas_y_cache_operan_sin_errores(): void
    {
        Config::set('encryption.models', [
            'ModelA' => [
                'f1' => ['enabled' => true],
                'f2' => ['enabled' => false],
            ],
        ]);

        $stats = EncryptionService::getStatistics();
        $this->assertSame(1, $stats['total_models']);
        $this->assertSame(2, $stats['total_fields']);
        $this->assertSame(1, $stats['encrypted_fields']);

        Config::set('encryption.performance.cache_decrypted', true);
        $this->assertNull(EncryptionService::getFromCache('ModelA', 'f1', 999));
    }
}
