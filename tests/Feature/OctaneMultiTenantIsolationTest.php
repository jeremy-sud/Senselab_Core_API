<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Listeners\Octane\ResetSenselabRequestState;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Services\AI\AnomalyDetectionService;
use App\Services\AI\ChatbotService;
use App\Services\SentryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Laravel\Octane\Contracts\OperationTerminated;
use Laravel\Octane\Events\RequestTerminated;
use Laravel\Octane\Events\TaskTerminated;
use Laravel\Octane\Events\TickTerminated;
use Laravel\Octane\Listeners\FlushAuthenticationState;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Certificación de aislamiento multi-tenant y limpieza de estado para Laravel Octane + FrankenPHP (FASE 57 — PERF-01).
 */
class OctaneMultiTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function octane_config_enforces_frankenphp_and_state_cleanup_listeners(): void
    {
        $this->assertSame('frankenphp', config('octane.server'));

        $requestTerminated = config('octane.listeners.' . RequestTerminated::class, []);
        $this->assertContains(FlushAuthenticationState::class, $requestTerminated);
        $this->assertContains(ResetSenselabRequestState::class, $requestTerminated);

        $this->assertContains(ResetSenselabRequestState::class, config('octane.listeners.' . TaskTerminated::class, []));
        $this->assertContains(ResetSenselabRequestState::class, config('octane.listeners.' . TickTerminated::class, []));
        $this->assertContains(ResetSenselabRequestState::class, config('octane.listeners.' . OperationTerminated::class, []));

        $flush = config('octane.flush', []);
        $this->assertContains(AnomalyDetectionService::class, $flush);
        $this->assertContains(ChatbotService::class, $flush);

        // Verificar que worker script exista para pods con readOnlyRootFilesystem
        $this->assertFileExists(public_path('frankenphp-worker.php'));
    }

    #[Test]
    public function logging_channels_do_not_use_process_static_uid_processor(): void
    {
        $loggingConfig = (string) file_get_contents(config_path('logging.php'));
        $this->assertStringNotContainsString('UidProcessor', $loggingConfig);
    }

    #[Test]
    public function reset_listener_clears_tenant_logs_context_sentry_and_stateful_ai_services(): void
    {
        $empresaA = Empresa::factory()->create(['nombre' => 'Tenant Octane A']);
        $empresaA->makeCurrent();

        Log::shareContext(['trace_id' => 'trace-tenant-a', 'tenant_id' => $empresaA->id]);
        Context::add('tenant_marker', 'tenant-a');
        SentryService::setUserContext(999, 'tenant-a@example.com', 'Tenant A');
        SentryService::addContext('tenant', ['empresa_id' => $empresaA->id]);

        $chatbot = app(ChatbotService::class);
        $chatbot->setEmpresa((int) $empresaA->id);
        $this->app->instance(ChatbotService::class, $chatbot);

        $this->assertSame($empresaA->id, Empresa::current()?->id);
        $this->assertNotEmpty(Log::sharedContext());
        $this->assertSame('tenant-a', Context::get('tenant_marker'));

        $event = new RequestTerminated(
            $this->app,
            $this->app,
            Request::create('/api/clientes', 'GET'),
            new Response('ok', 200)
        );

        (new ResetSenselabRequestState())->handle($event);

        $this->assertNull(Empresa::current());
        $this->assertFalse(Empresa::checkCurrent());
        $this->assertSame([], Log::sharedContext());
        $this->assertNull(Context::get('tenant_marker'));

        // Verificar que Sentry scope quedó limpio (sin user ni context previo)
        $sentryUser = 'not-checked';
        \Sentry\SentrySdk::getCurrentHub()->configureScope(static function (\Sentry\State\Scope $scope) use (&$sentryUser): void {
            $sentryUser = $scope->getUser();
        });
        $this->assertNull($sentryUser);

        // Verificar que la instancia previa con estado de ChatbotService fue descartada
        $freshChatbot = app(ChatbotService::class);
        $this->assertNotSame($chatbot, $freshChatbot);
    }

    #[Test]
    public function alternating_tenant_requests_across_octane_cycles_have_zero_cross_tenant_bleed(): void
    {
        $this->seedRoles();
        $this->seedPermisos();

        $empresaA = Empresa::factory()->create(['nombre' => 'Octane Empresa A']);
        $empresaB = Empresa::factory()->create(['nombre' => 'Octane Empresa B']);

        $adminA = $this->createAdminUsuario(['empresa_id' => $empresaA->id]);
        $adminB = $this->createAdminUsuario(['empresa_id' => $empresaB->id]);

        $clienteA = Cliente::factory()->create([
            'empresa_id' => $empresaA->id,
            'nombre' => 'Cliente Exclusivo Octane A',
        ]);

        $clienteB = Cliente::factory()->create([
            'empresa_id' => $empresaB->id,
            'nombre' => 'Cliente Exclusivo Octane B',
        ]);

        $listener = new ResetSenselabRequestState();
        $flushAuth = new FlushAuthenticationState();

        for ($cycle = 0; $cycle < 20; $cycle++) {
            $isTenantA = ($cycle % 2) === 0;
            $actor = $isTenantA ? $adminA : $adminB;
            $expectedCliente = $isTenantA ? $clienteA : $clienteB;
            $forbiddenCliente = $isTenantA ? $clienteB : $clienteA;

            $response = $this->authenticatedJson('GET', '/api/clientes', [], $actor);
            $response->assertStatus(200);

            $payload = json_encode($response->json()) ?: '';
            $this->assertStringContainsString($expectedCliente->nombre, $payload);
            $this->assertStringNotContainsString($forbiddenCliente->nombre, $payload);

            // Simular terminación de request en worker persistente de Octane
            $event = new RequestTerminated(
                $this->app,
                $this->app,
                Request::create('/api/clientes', 'GET'),
                $response->baseResponse
            );
            $flushAuth->handle($event);
            $listener->handle($event);

            $this->assertNull(Empresa::current());
            $this->assertSame([], Log::sharedContext());
        }
    }
}
