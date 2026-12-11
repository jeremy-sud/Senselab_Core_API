<?php

namespace Tests\Feature;

use App\Models\Cargo;
use App\Models\Empresa;
use App\Models\Rol;
use App\Models\Usuario;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Test: Redirección a Google funciona con origen autorizado
     */
    public function test_redireccion_a_google_funciona(): void
    {
        $response = $this->getJson('/api/auth/google/redirect?redirect_origin=https://app.scisenselab.com');

        $response->assertStatus(302);
        $this->assertStringContainsString('accounts.google.com', (string) $response->headers->get('Location'));
        $this->assertStringContainsString('state=', (string) $response->headers->get('Location'));
    }

    /**
     * Test: Callback de Google crea nuevo usuario y emite código opaco canjeable por sesión
     */
    public function test_callback_de_google_crea_nuevo_usuario_e_inicia_sesion(): void
    {
        Rol::create(['nombre' => 'Administrador', 'activo' => true, 'eliminado' => false]);
        Cargo::create(['nombre' => 'Gerente', 'activo' => true, 'eliminado' => false]);
        Empresa::create([
            'nombre' => 'Test Company',
            'nombre_comercial' => 'Test',
            'razon_social' => 'Test',
            'num_identificacion_dgt' => '3-101-999999',
            'tipo_identificacion' => '02',
            'activo' => true,
        ]);

        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->shouldReceive('getEmail')->andReturn('newuser@google.com');
        $googleUser->shouldReceive('getName')->andReturn('John Doe');
        $googleUser->shouldReceive('getRaw')->andReturn(['email_verified' => true]);

        $provider = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $state = encrypt(['redirect_origin' => 'https://app.scisenselab.com']);

        $response = $this->get('/api/auth/google/callback?state=' . urlencode($state));

        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://app.scisenselab.com', $location);
        $this->assertStringContainsString('oauth_code=', $location);
        $this->assertStringNotContainsString('token=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $exchange = $this->postJson('/api/auth/oauth/exchange', [
            'code' => (string) ($query['oauth_code'] ?? ''),
        ]);
        $exchange->assertOk()->assertJsonStructure(['token', 'user', 'permissions']);

        $this->assertDatabaseHas('usuarios', [
            'email' => 'newuser@google.com',
            'nombre' => 'John',
            'apellidos' => 'Doe',
            'activo' => true,
        ]);
    }

    /**
     * Test: Callback de Google inicia sesión de usuario existente vía código opaco
     */
    public function test_callback_de_google_inicia_sesion_de_usuario_existente(): void
    {
        $empresa = Empresa::create([
            'nombre' => 'Test Company',
            'nombre_comercial' => 'Test',
            'razon_social' => 'Test',
            'num_identificacion_dgt' => '3-101-999999',
            'tipo_identificacion' => '02',
            'activo' => true,
        ]);
        Usuario::create([
            'nombre' => 'Jane',
            'apellidos' => 'Smith',
            'email' => 'existing@google.com',
            'password_hash' => bcrypt('secret'),
            'empresa_id' => $empresa->id,
            'activo' => true,
            'eliminado' => false,
        ]);

        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->shouldReceive('getEmail')->andReturn('existing@google.com');
        $googleUser->shouldReceive('getName')->andReturn('Jane Smith');
        $googleUser->shouldReceive('getRaw')->andReturn(['email_verified' => true]);

        $provider = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $state = encrypt(['redirect_origin' => 'https://app.scisenselab.com']);

        $response = $this->get('/api/auth/google/callback?state=' . urlencode($state));

        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://app.scisenselab.com', $location);
        $this->assertStringContainsString('oauth_code=', $location);
        $this->assertStringNotContainsString('token=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $exchange = $this->postJson('/api/auth/oauth/exchange', [
            'code' => (string) ($query['oauth_code'] ?? ''),
        ]);
        $exchange->assertOk()
            ->assertJsonPath('user.email', 'existing@google.com');
    }
}
