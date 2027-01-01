<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Auth\MfaService;
use App\Services\Auth\TotpService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MfaAuthTest extends TestCase
{
    private const PASSWORD = 'password123';

    private TotpService $totp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->totp = new TotpService();
    }

    /**
     * Deja a un usuario con MFA activo sin pasar por la API y devuelve su secreto.
     * No fija mfa_last_used_step, de modo que el código vigente sigue siendo utilizable.
     */
    private function usuarioConMfa(): array
    {
        $usuario = $this->createUsuario(['email' => 'mfa@test.com']);
        $secret = $this->totp->generateSecret();

        $usuario->forceFill([
            'mfa_secret' => $secret,
            'mfa_enabled' => true,
            'mfa_confirmed_at' => now(),
            'mfa_recovery_codes' => [],
        ])->save();

        return [$usuario->fresh(), $secret];
    }

    private function loginPaso1(string $email = 'mfa@test.com')
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => self::PASSWORD]);
    }

    private function loginPaso2(string $mfaToken, string $code)
    {
        return $this->postJson('/api/login/mfa', ['mfa_token' => $mfaToken, 'code' => $code]);
    }

    private function headersCon(string $token): array
    {
        return ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'];
    }

    // ---------------------------------------------------------------------
    // Login en dos pasos
    // ---------------------------------------------------------------------

    public function test_con_mfa_activo_el_login_no_emite_token(): void
    {
        [$usuario] = $this->usuarioConMfa();

        $response = $this->loginPaso1();

        $response->assertOk()
            ->assertJson(['success' => true, 'mfa_required' => true])
            ->assertJsonMissingPath('token')
            ->assertJsonMissingPath('user')
            ->assertJsonMissingPath('permissions');

        $this->assertSame(64, strlen($response->json('mfa_token')));
        $this->assertSame(0, $usuario->tokens()->count(), 'No debe existir ningún token antes del segundo factor.');
    }

    public function test_login_mfa_con_codigo_correcto_emite_la_sesion(): void
    {
        [$usuario, $secret] = $this->usuarioConMfa();

        $mfaToken = $this->loginPaso1()->json('mfa_token');
        $response = $this->loginPaso2($mfaToken, $this->totp->codeAt($secret, time()));

        $response->assertOk()
            ->assertJsonStructure(['success', 'message', 'user' => ['id', 'email', 'mfa_enabled'], 'token', 'permissions'])
            ->assertJsonPath('user.mfa_enabled', true);

        $this->withHeaders($this->headersCon($response->json('token')))
            ->getJson('/api/user')
            ->assertOk();
    }

    public function test_un_codigo_incorrecto_es_rechazado_y_no_emite_token(): void
    {
        [$usuario, $secret] = $this->usuarioConMfa();
        $mfaToken = $this->loginPaso1()->json('mfa_token');

        $wrong = $this->totp->codeAt($secret, time()) === '000000' ? '111111' : '000000';

        $this->loginPaso2($mfaToken, $wrong)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);

        $this->assertSame(0, $usuario->tokens()->count());
    }

    public function test_un_mismo_codigo_no_puede_usarse_dos_veces(): void
    {
        [$usuario, $secret] = $this->usuarioConMfa();
        $code = $this->totp->codeAt($secret, time());

        $this->loginPaso2($this->loginPaso1()->json('mfa_token'), $code)->assertOk();

        // Un atacante que observó el código intenta reutilizarlo dentro de su ventana de validez.
        $this->loginPaso2($this->loginPaso1()->json('mfa_token'), $code)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    public function test_el_desafio_se_invalida_tras_cinco_codigos_incorrectos(): void
    {
        [$usuario, $secret] = $this->usuarioConMfa();
        $mfaToken = $this->loginPaso1()->json('mfa_token');
        $valid = $this->totp->codeAt($secret, time());
        $wrong = $valid === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->loginPaso2($mfaToken, $wrong)->assertStatus(422)->assertJsonValidationErrors(['code']);
        }

        // Ni siquiera el código correcto sirve ya: hay que volver a iniciar sesión.
        $this->loginPaso2($mfaToken, $valid)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['mfa_token']);

        $this->assertSame(0, $usuario->tokens()->count());
    }

    public function test_el_desafio_es_de_un_solo_uso(): void
    {
        [$usuario, $secret] = $this->usuarioConMfa();
        $mfaToken = $this->loginPaso1()->json('mfa_token');

        $this->loginPaso2($mfaToken, $this->totp->codeAt($secret, time()))->assertOk();

        // Mismo desafío con el código del siguiente intervalo (válido en tiempo, pero ya consumido el desafío).
        $this->loginPaso2($mfaToken, $this->totp->codeAt($secret, time() + 30))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['mfa_token']);
    }

    public function test_un_token_de_desafio_inventado_es_rechazado(): void
    {
        $this->loginPaso2(str_repeat('a', 64), '123456')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['mfa_token']);
    }

    public function test_el_paso_2_valida_el_formato_de_la_peticion(): void
    {
        $this->postJson('/api/login/mfa', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['mfa_token', 'code']);
    }

    public function test_un_usuario_sin_mfa_sigue_entrando_directamente(): void
    {
        $this->createUsuario(['email' => 'plain@test.com']);

        $this->loginPaso1('plain@test.com')
            ->assertOk()
            ->assertJsonStructure(['success', 'user', 'token', 'permissions'])
            ->assertJsonMissing(['mfa_required' => true]);
    }

    public function test_un_usuario_inactivo_no_puede_completar_un_desafio_vigente(): void
    {
        [$usuario, $secret] = $this->usuarioConMfa();
        $mfaToken = $this->loginPaso1()->json('mfa_token');

        $usuario->forceFill(['activo' => false])->save();

        $this->loginPaso2($mfaToken, $this->totp->codeAt($secret, time()))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['mfa_token']);
    }

    // ---------------------------------------------------------------------
    // Enrolamiento, confirmación y desactivación
    // ---------------------------------------------------------------------

    public function test_setup_genera_un_secreto_pendiente_que_no_activa_el_mfa(): void
    {
        $usuario = $this->createUsuario(['email' => 'setup@test.com']);

        $response = $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-setup', [], $usuario);

        $response->assertOk()->assertJsonStructure(['secret', 'otpauth_url', 'otpauth_uri']);
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $response->json('secret'));
        $this->assertStringStartsWith('otpauth://totp/Senselab:', $response->json('otpauth_url'));
        $this->assertSame($response->json('otpauth_url'), $response->json('otpauth_uri'));
        $this->assertStringNotContainsString('qrserver', $response->json('otpauth_url'));

        $this->assertFalse((bool) $usuario->fresh()->mfa_enabled);
        // Aún no exige segundo factor.
        $this->loginPaso1('setup@test.com')->assertOk()->assertJsonStructure(['token']);
    }

    public function test_setup_rechaza_get_y_exige_post_estricto(): void
    {
        $usuario = $this->createUsuario();

        $this->authenticatedJson('GET', '/api/v5/tenant/security/mfa-setup', [], $usuario)
            ->assertStatus(405);
    }

    public function test_los_endpoints_mfa_exigen_autenticacion(): void
    {
        $this->postJson('/api/v5/tenant/security/mfa-setup')->assertStatus(401);
        $this->postJson('/api/v5/tenant/security/mfa-confirm', ['code' => '123456'])->assertStatus(401);
        $this->postJson('/api/v5/tenant/security/mfa-disable', ['password' => 'x', 'code' => '123456'])->assertStatus(401);
    }

    public function test_confirm_con_codigo_correcto_activa_el_mfa_y_entrega_codigos_de_recuperacion(): void
    {
        $usuario = $this->createUsuario(['email' => 'confirm@test.com']);
        $secret = $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-setup', [], $usuario)->json('secret');

        $response = $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-confirm', [
            'code' => $this->totp->codeAt($secret, time()),
        ], $usuario);

        $response->assertOk()->assertJson(['success' => true]);
        $codes = $response->json('recovery_codes');
        $this->assertCount(MfaService::RECOVERY_CODES_COUNT, $codes);
        $this->assertCount(MfaService::RECOVERY_CODES_COUNT, array_unique($codes));
        $this->assertMatchesRegularExpression('/^[0-9A-F]{5}-[0-9A-F]{5}$/', $codes[0]);

        $this->assertTrue((bool) $usuario->fresh()->mfa_enabled);
        $this->loginPaso1('confirm@test.com')->assertOk()->assertJson(['mfa_required' => true]);
    }

    public function test_confirm_acepta_el_nombre_de_campo_token_de_clientes_anteriores(): void
    {
        $usuario = $this->createUsuario();
        $secret = $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-setup', [], $usuario)->json('secret');

        $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-confirm', [
            'token' => $this->totp->codeAt($secret, time()),
        ], $usuario)->assertOk();

        $this->assertTrue((bool) $usuario->fresh()->mfa_enabled);
    }

    public function test_confirm_rechaza_un_codigo_incorrecto(): void
    {
        $usuario = $this->createUsuario();
        $secret = $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-setup', [], $usuario)->json('secret');
        $valid = $this->totp->codeAt($secret, time());
        $wrong = $valid === '000000' ? '111111' : '000000';

        $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-confirm', ['code' => $wrong], $usuario)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);

        $this->assertFalse((bool) $usuario->fresh()->mfa_enabled);
    }

    public function test_confirm_ignora_un_secreto_enviado_por_el_cliente(): void
    {
        $usuario = $this->createUsuario();
        $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-setup', [], $usuario);

        // El atacante elige su propio secreto y calcula el código con él.
        $secretoDelAtacante = $this->totp->generateSecret();

        $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-confirm', [
            'code' => $this->totp->codeAt($secretoDelAtacante, time()),
            'secret' => $secretoDelAtacante,
        ], $usuario)->assertStatus(422);

        $this->assertFalse((bool) $usuario->fresh()->mfa_enabled);
    }

    public function test_confirm_sin_haber_iniciado_la_configuracion_falla(): void
    {
        $usuario = $this->createUsuario();

        $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-confirm', ['code' => '123456'], $usuario)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    public function test_setup_falla_si_el_mfa_ya_esta_activo(): void
    {
        [$usuario] = $this->usuarioConMfa();

        $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-setup', [], $usuario)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['mfa']);
    }

    public function test_un_codigo_de_recuperacion_sirve_una_sola_vez(): void
    {
        $usuario = $this->createUsuario(['email' => 'recovery@test.com']);
        $secret = $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-setup', [], $usuario)->json('secret');
        $recovery = $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-confirm', [
            'code' => $this->totp->codeAt($secret, time()),
        ], $usuario)->json('recovery_codes')[0];

        $this->loginPaso2($this->loginPaso1('recovery@test.com')->json('mfa_token'), $recovery)
            ->assertOk()
            ->assertJsonStructure(['token']);

        $this->loginPaso2($this->loginPaso1('recovery@test.com')->json('mfa_token'), $recovery)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    public function test_el_codigo_de_recuperacion_tolera_minusculas_y_sin_guion(): void
    {
        $usuario = $this->createUsuario(['email' => 'recovery2@test.com']);
        $secret = $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-setup', [], $usuario)->json('secret');
        $recovery = $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-confirm', [
            'code' => $this->totp->codeAt($secret, time()),
        ], $usuario)->json('recovery_codes')[1];

        $this->loginPaso2(
            $this->loginPaso1('recovery2@test.com')->json('mfa_token'),
            strtolower(str_replace('-', '', $recovery))
        )->assertOk();
    }

    public function test_disable_exige_contrasena_y_codigo_correctos(): void
    {
        [$usuario, $secret] = $this->usuarioConMfa();
        $code = $this->totp->codeAt($secret, time());

        $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-disable', [
            'password' => 'incorrecta',
            'code' => $code,
        ], $usuario)->assertStatus(422)->assertJsonValidationErrors(['password']);

        $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-disable', [
            'password' => self::PASSWORD,
            'code' => '000000' === $code ? '111111' : '000000',
        ], $usuario)->assertStatus(422)->assertJsonValidationErrors(['code']);

        $this->assertTrue((bool) $usuario->fresh()->mfa_enabled, 'Un intento fallido no debe desactivar el MFA.');

        $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-disable', [
            'password' => self::PASSWORD,
            'code' => $code,
        ], $usuario)->assertOk()->assertJson(['success' => true]);

        $fresh = $usuario->fresh();
        $this->assertFalse((bool) $fresh->mfa_enabled);
        $this->assertNull($fresh->mfa_secret);
        $this->loginPaso1()->assertOk()->assertJsonStructure(['token']);
    }

    public function test_disable_falla_si_el_mfa_no_esta_activo(): void
    {
        $usuario = $this->createUsuario();

        $this->authenticatedJson('POST', '/api/v5/tenant/security/mfa-disable', [
            'password' => self::PASSWORD,
            'code' => '123456',
        ], $usuario)->assertStatus(422)->assertJsonValidationErrors(['mfa']);
    }

    // ---------------------------------------------------------------------
    // Los secretos no se filtran
    // ---------------------------------------------------------------------

    public function test_el_secreto_se_guarda_cifrado_y_no_aparece_en_las_respuestas(): void
    {
        [$usuario, $secret] = $this->usuarioConMfa();

        $raw = DB::table('usuarios')->where('id', $usuario->id)->value('mfa_secret');
        $this->assertNotSame($secret, $raw, 'El secreto no debe almacenarse en claro.');
        $this->assertStringNotContainsString($secret, (string) $raw);

        $body = $this->authenticatedJson('GET', '/api/user', [], $usuario)->assertOk()->getContent();
        $this->assertStringNotContainsString($secret, $body);
        $this->assertStringNotContainsString('mfa_secret', $body);
        $this->assertStringNotContainsString('mfa_recovery_codes', $body);
    }

    // ---------------------------------------------------------------------
    // Permisos en las rutas sensibles de tenant
    // ---------------------------------------------------------------------

    /**
     * @return array<string, array{string, string}>
     */
    public static function rutasProtegidas(): array
    {
        return [
            'cambiar plan' => ['POST', '/api/v5/tenant/change-plan'],
            'cambiar plan (ruta alterna)' => ['POST', '/api/v5/billing/subscription/upgrade'],
            'listar llaves api' => ['GET', '/api/v5/tenant/api-keys'],
            'crear llave api' => ['POST', '/api/v5/tenant/api-keys'],
            'revocar llave api' => ['POST', '/api/v5/tenant/api-keys/1/revoke'],
            'ver metodos de pago' => ['GET', '/api/v5/tenant/payment-methods'],
            'guardar metodo de pago' => ['POST', '/api/v5/tenant/payment-methods'],
            'ver tarjeta vinculada' => ['GET', '/api/v5/billing/card'],
            'guardar tarjeta vinculada' => ['POST', '/api/v5/billing/card'],
            'eliminar tarjeta vinculada' => ['DELETE', '/api/v5/billing/card'],
            'verificar dominio' => ['POST', '/api/v5/tenant/domains/ejemplo.com/verify'],
            'editar datos de la empresa' => ['POST', '/api/v5/tenant/branding'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rutasProtegidas')]
    public function test_un_usuario_sin_permisos_recibe_403_en_rutas_sensibles(string $method, string $uri): void
    {
        $usuario = $this->createUsuario();

        $this->authenticatedJson($method, $uri, [], $usuario)->assertStatus(403);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rutasProtegidas')]
    public function test_un_administrador_con_permisos_no_es_bloqueado_en_rutas_sensibles(string $method, string $uri): void
    {
        $this->seedRoles();
        $this->seedPermisos();
        $this->assignAllPermissionsToRole(Rol::where('nombre', 'Administrador')->first());
        $admin = $this->createUsuario([], ['Administrador']);

        $status = $this->authenticatedJson($method, $uri, [], $admin)->getStatusCode();

        // Puede ser 422/404/etc. según el payload vacío; lo que no puede ser es 401/403.
        $this->assertNotContains($status, [401, 403], "El administrador fue bloqueado en {$method} {$uri}");
    }

    public function test_las_rutas_de_consulta_del_dashboard_siguen_abiertas_a_cualquier_usuario_autenticado(): void
    {
        $usuario = $this->createUsuario();

        $this->assertNotContains(
            $this->authenticatedJson('GET', '/api/v5/tenant/usage-limits', [], $usuario)->getStatusCode(),
            [401, 403]
        );
        $this->assertNotContains(
            $this->authenticatedJson('GET', '/api/v5/tenant/branding', [], $usuario)->getStatusCode(),
            [401, 403]
        );
    }
}
