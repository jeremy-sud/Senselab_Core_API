<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\DTOs\API\ReportFilterDTO;
use App\Jobs\CleanCacheJob;
use App\Jobs\DeliverWebhookJob;
use App\Jobs\DispatchScheduledReportsJob;
use App\Jobs\GeneratePdfReportJob;
use App\Jobs\Hacienda\ConsultarEstadoComprobanteJob;
use App\Jobs\Hacienda\EnviarComprobanteJob;
use App\Jobs\Hacienda\ProcesarRespuestaHaciendaJob;
use App\Jobs\ProcessImportJob;
use App\Jobs\SendEmailJob;
use App\Jobs\SendSingleScheduledReportJob;
use App\Jobs\SyncHaciendaJob;
use App\Listeners\DispatchWebhookListener;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\ReporteProgramado;
use App\Services\DashboardService;
use App\Services\PermissionService;
use App\Services\ReportExportService;
use App\Services\ReportingService;
use App\Support\Cache\TenantCacheVersion;
use App\Traits\HasCacheableQueries;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Multitenancy\Jobs\NotTenantAware;
use Tests\TestCase;

class QueuesCacheAndRateLimitTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function all_jobs_and_webhook_listener_are_spatie_compatible_with_safe_queue_config(): void
    {
        $this->assertTrue((bool) config('multitenancy.queues_are_tenant_aware_by_default'));
        $this->assertSame(660, config('queue.connections.redis.retry_after'));
        $this->assertTrue((bool) config('queue.connections.redis.after_commit'));
        $this->assertSame(660, config('queue.connections.database.retry_after'));
        $this->assertTrue((bool) config('queue.connections.database.after_commit'));
        $this->assertSame('queue', config('queue.connections.redis.connection'));

        $classes = [
            CleanCacheJob::class,
            DeliverWebhookJob::class,
            DispatchScheduledReportsJob::class,
            SendSingleScheduledReportJob::class,
            GeneratePdfReportJob::class,
            ProcessImportJob::class,
            SendEmailJob::class,
            SyncHaciendaJob::class,
            EnviarComprobanteJob::class,
            ConsultarEstadoComprobanteJob::class,
            ProcesarRespuestaHaciendaJob::class,
            DispatchWebhookListener::class,
        ];

        foreach ($classes as $class) {
            $this->assertTrue(
                is_subclass_of($class, ShouldQueue::class),
                "{$class} debe implementar ShouldQueue."
            );
            $this->assertTrue(
                is_subclass_of($class, NotTenantAware::class),
                "{$class} debe implementar NotTenantAware para evitar CurrentTenantCouldNotBeDeterminedInTenantAwareJob."
            );
        }

        // Verificar fan-out de DispatchScheduledReportsJob y ejecución sin currentTenant activo
        Empresa::forgetCurrent();
        $empresa = $this->createEmpresa();
        $usuario = $this->createUsuario(['empresa_id' => $empresa->id]);

        ReporteProgramado::createForTenant($empresa->id, [
            'usuario_id' => $usuario->id,
            'nombre' => 'Estado Mensual Fan-Out',
            'tipo_reporte' => 'estado_resultados',
            'frecuencia' => 'diario',
            'formato' => 'csv',
            'destinatarios' => ['gerencia@test.com'],
            'proxima_ejecucion' => now()->subMinute(),
            'activo' => true,
        ]);

        Queue::fake();
        (new DispatchScheduledReportsJob())->handle();
        Queue::assertPushed(SendSingleScheduledReportJob::class, 1);

        // Verificar streaming CSV idempotente en ProcessImportJob sin currentTenant previo
        Storage::fake('private');
        config(['filesystems.exports_disk' => 'private']);
        $csv = "codigo,nombre,precio_compra,precio_venta\nSKU-51,Producto Stream,1000.0000,1500.00\nSKU-51,Producto Stream Actualizado,1100.0000,1650.00\n";
        Storage::disk('private')->put('imports/test_51.csv', $csv);

        (new ProcessImportJob('imports/test_51.csv', 'productos', $empresa->id, null, 'private'))->handle();

        $productos = Producto::withoutGlobalScopes()->where('empresa_id', $empresa->id)->where('codigo', 'SKU-51')->get();
        $this->assertCount(1, $productos);
        $this->assertSame('Producto Stream Actualizado', $productos->first()?->nombre);
        $this->assertFalse(Storage::disk('private')->exists('imports/test_51.csv'));
    }

    #[Test]
    public function zero_cache_flush_in_app_and_tenant_cache_isolation_for_apikey_and_observers(): void
    {
        // 1. Escaneo estático por tokens PHP (excluyendo comentarios): 0 llamadas ejecutables a Cache::flush() en app/
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        $matches = [];
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $content = file_get_contents($file->getPathname()) ?: '';
                $codeOnly = '';
                foreach (token_get_all($content) as $token) {
                    if (is_array($token)) {
                        if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                            continue;
                        }
                        $codeOnly .= $token[1];
                    } else {
                        $codeOnly .= $token;
                    }
                }
                if (preg_match('/Cache\s*::\s*flush\s*\(/', $codeOnly) === 1) {
                    $matches[] = $file->getPathname();
                }
            }
        }
        $this->assertSame([], $matches, 'No debe existir ninguna llamada ejecutable a Cache::flush() en app/.');

        // 2. HasCacheableQueries: jamás contamina tenant_0:* cuando no hay tenant, y aísla API-key tenants
        $probe = new class
        {
            use HasCacheableQueries;

            /** @var array<int, string> */
            protected array $cacheTags = ['probe'];

            public function resolvedTenant(): ?int
            {
                return $this->getTenantId();
            }

            public function keyFor(string $method, array $params = []): string
            {
                return $this->getCacheKey($method, $params);
            }

            public function rememberValue(string $key, callable $cb): mixed
            {
                return $this->cacheQuery($key, $cb);
            }

            public function invalidate(): void
            {
                $this->flushCache();
            }
        };

        $empresaA = $this->createEmpresa(['email' => 'cache-a@test.com']);
        $empresaB = $this->createEmpresa(['email' => 'cache-b@test.com']);

        // Sin usuario ni currentTenant -> bypass total (sin tenant_0:*)
        Empresa::forgetCurrent();
        $this->assertNull($probe->resolvedTenant());
        $noTenantKey = $probe->keyFor('index', ['page' => 1]);
        $this->assertStringStartsWith('nocache:', $noTenantKey);
        $calls = 0;
        $probe->rememberValue($noTenantKey, static function () use (&$calls): string {
            $calls++;
            return 'first';
        });
        $probe->rememberValue($noTenantKey, static function () use (&$calls): string {
            $calls++;
            return 'second';
        });
        $this->assertSame(2, $calls, 'Sin tenant no debe almacenar en caché compartida.');

        // Con currentTenant (flujo auth.apikey) -> Tenant A y Tenant B jamás colisionan
        $empresaA->makeCurrent();
        $keyA = $probe->keyFor('index', ['b' => 2, 'a' => 1]);
        $keyASameOrder = $probe->keyFor('index', ['a' => 1, 'b' => 2]);
        $this->assertSame($keyA, $keyASameOrder, 'ksort() debe normalizar orden de parámetros.');
        $this->assertStringStartsWith("tenant_{$empresaA->id}:", $keyA);
        $valA = $probe->rememberValue($keyA, static fn (): string => 'data-tenant-A');

        $empresaB->makeCurrent();
        $keyB = $probe->keyFor('index', ['a' => 1, 'b' => 2]);
        $this->assertNotSame($keyA, $keyB);
        $valB = $probe->rememberValue($keyB, static fn (): string => 'data-tenant-B');
        $this->assertSame('data-tenant-A', $valA);
        $this->assertSame('data-tenant-B', $valB);

        // Invalidar Tenant B solo cambia clave de Tenant B, preservando versión de Tenant A
        $versionABefore = TenantCacheVersion::version($empresaA->id, 'probe');
        $probe->invalidate();
        $this->assertSame($versionABefore, TenantCacheVersion::version($empresaA->id, 'probe'));
        $this->assertNotSame($keyB, $probe->keyFor('index', ['a' => 1, 'b' => 2]));
        Empresa::forgetCurrent();

        // 3. ReportingService & DashboardService invalidación versionada + PermissionService sin flush
        Cache::put('sentinel:session_alive', 'ok', 600);
        (new PermissionService())->clearAllPermissionCache();
        (new CleanCacheJob('all'))->handle();
        $this->assertSame('ok', Cache::get('sentinel:session_alive'), 'Invalidación versionada no debe destruir claves ajenas.');

        $reporting = new ReportingService();
        $vRepBefore = TenantCacheVersion::version($empresaA->id, 'reportes');
        $reporting->invalidarCache($empresaA->id);
        $this->assertSame($vRepBefore + 1, TenantCacheVersion::version($empresaA->id, 'reportes'));

        $dashboard = new DashboardService();
        $vDashBefore = TenantCacheVersion::version($empresaA->id, 'dashboard');
        $dashboard->invalidarCache($empresaA->id);
        $this->assertSame($vDashBefore + 1, TenantCacheVersion::version($empresaA->id, 'dashboard'));
    }

    #[Test]
    public function report_export_service_generates_unique_tenant_isolated_uuid_paths(): void
    {
        Storage::fake('private');
        config(['filesystems.exports_disk' => 'private']);

        $exportService = new ReportExportService();
        $payload = [
            'tipo_reporte' => 'estado_resultados',
            'periodo' => ['inicio' => '2026-01-01', 'fin' => '2026-01-31'],
            'moneda' => 'CRC',
            'ingresos' => [],
        ];

        $pathA1 = $exportService->exportarCsv($payload, 'estado_resultados', 101);
        $pathA2 = $exportService->exportarCsv($payload, 'estado_resultados', 101);
        $pathB1 = $exportService->exportarCsv($payload, 'estado_resultados', 202);

        $this->assertNotSame($pathA1, $pathA2, 'Dos exportaciones concurrentes en el mismo segundo no deben colisionar.');
        $this->assertStringStartsWith('exports/empresa_101/', $pathA1);
        $this->assertStringStartsWith('exports/empresa_202/', $pathB1);
        $this->assertTrue(Storage::disk('private')->exists($pathA1));
        $this->assertTrue(Storage::disk('private')->exists($pathA2));
        $this->assertTrue(Storage::disk('private')->exists($pathB1));
    }

    #[Test]
    public function etag_304_preserves_security_headers_and_post_auth_throttle_uses_authenticated_limit(): void
    {
        $this->seedRoles();
        $this->seedPermisos();
        $admin = $this->createAdminUsuario();

        // 1. Primera solicitud autenticada GET a /api/me -> obtiene ETag + X-RateLimit-Limit >= 60 (NO guest 30!)
        $first = $this->authenticatedJson('GET', '/api/me', [], $admin);
        $first->assertOk();

        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->assertStringContainsString('Authorization', (string) $first->headers->get('Vary'));
        $this->assertStringContainsString('X-Empresa-Id', (string) $first->headers->get('Vary'));

        $rateLimitHeader = $first->headers->get('X-RateLimit-Limit');
        $this->assertNotNull($rateLimitHeader);
        $this->assertGreaterThanOrEqual(60, (int) $rateLimitHeader, 'Usuario autenticado no debe caer en bucket guest de 30 req/min.');

        // 2. Segunda solicitud con If-None-Match -> 304 Not Modified CONSERVA SecurityHeaders y Vary
        $second = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->tokenFor($admin),
            'If-None-Match' => (string) $etag,
            'Accept' => 'application/json',
        ])->get('/api/me');

        $second->assertStatus(304);
        $this->assertTrue($second->headers->has('X-Frame-Options'), '304 Not Modified debe preservar X-Frame-Options.');
        $this->assertTrue($second->headers->has('Content-Security-Policy'), '304 Not Modified debe preservar CSP.');
        $this->assertTrue($second->headers->has('X-Content-Type-Options'), '304 Not Modified debe preservar X-Content-Type-Options.');
        $this->assertStringContainsString('Authorization', (string) $second->headers->get('Vary'));

        // 3. Comandos dev bloqueados fuera de local (ej. production / staging)
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            $this->artisan('models:fix-timestamps')->assertExitCode(1);
            $this->artisan('security:install', ['--force' => true])->assertExitCode(1);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    private function tokenFor(\App\Models\Usuario $usuario): string
    {
        return $usuario->createToken('fase51-test')->plainTextToken;
    }
}
