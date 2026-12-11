<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminResetPasswordCommandTest extends TestCase
{
    #[Test]
    public function restablece_contrasena_con_politica_fuerte_y_revoca_tokens_activos(): void
    {
        $admin = $this->createUsuario(['email' => 'founder-cli@scisenselab.com']);
        $admin->createToken('old-session-1');
        $admin->createToken('old-session-2');
        $this->assertSame(2, $admin->tokens()->count());

        putenv('TEST_RESET_ADMIN_PASS=S3nselab!Str0ng#2026');

        try {
            $this->artisan('senselab:admin-reset-password', [
                'email' => 'founder-cli@scisenselab.com',
                '--from-env' => 'TEST_RESET_ADMIN_PASS',
            ])
                ->expectsOutputToContain('Tokens revocados: 2')
                ->assertSuccessful();
        } finally {
            putenv('TEST_RESET_ADMIN_PASS');
        }

        $admin->refresh();
        $this->assertTrue(Hash::check('S3nselab!Str0ng#2026', (string) $admin->password_hash));
        $this->assertSame(0, $admin->tokens()->count());
    }

    #[Test]
    public function rechaza_contrasena_debil_y_mantiene_hash_original(): void
    {
        $admin = $this->createUsuario(['email' => 'weak-cli@scisenselab.com']);
        $originalHash = (string) $admin->password_hash;

        putenv('TEST_WEAK_ADMIN_PASS=short123');

        try {
            $this->artisan('senselab:admin-reset-password', [
                'email' => 'weak-cli@scisenselab.com',
                '--from-env' => 'TEST_WEAK_ADMIN_PASS',
            ])
                ->expectsOutputToContain('al menos 12 caracteres')
                ->assertFailed();
        } finally {
            putenv('TEST_WEAK_ADMIN_PASS');
        }

        $admin->refresh();
        $this->assertSame($originalHash, (string) $admin->password_hash);
    }
}
