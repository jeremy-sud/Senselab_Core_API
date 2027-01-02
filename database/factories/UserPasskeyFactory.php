<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\UserPasskey;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserPasskey>
 */
class UserPasskeyFactory extends Factory
{
    protected $model = UserPasskey::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $credentialId = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $pem = $this->generateSampleEcPublicKeyPem();

        return [
            'empresa_id' => Empresa::factory(),
            'usuario_id' => Usuario::factory(),
            'name' => $this->faker->randomElement(['MacBook Touch ID', 'YubiKey 5 NFC', 'Pixel Passkey', 'Windows Hello']),
            'credential_id' => $credentialId,
            'credential_id_hash' => UserPasskey::hashCredentialId($credentialId),
            'public_key_pem' => $pem,
            'cose_algorithm' => -7,
            'sign_count' => 0,
            'aaguid' => '00000000-0000-0000-0000-000000000000',
            'transports' => ['internal', 'hybrid'],
            'backup_eligible' => true,
            'backup_state' => false,
            'last_used_at' => null,
        ];
    }

    private function generateSampleEcPublicKeyPem(): string
    {
        $key = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);

        if ($key === false) {
            return '';
        }

        $details = openssl_pkey_get_details($key);

        return is_array($details) && isset($details['key']) && is_string($details['key'])
            ? $details['key']
            : '';
    }
}
