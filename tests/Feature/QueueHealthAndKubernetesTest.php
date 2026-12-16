<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Validación del comando real `php artisan queue:health` y endurecimiento estructural de Kubernetes (FASE 57 — OPS-03).
 */
class QueueHealthAndKubernetesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function queue_health_command_succeeds_and_returns_valid_json_on_configured_connection(): void
    {
        $exitCode = Artisan::call('queue:health', ['--json' => true]);
        $this->assertSame(0, $exitCode);

        $output = trim(Artisan::output());
        $decoded = json_decode($output, true);

        $this->assertIsArray($decoded);
        $this->assertTrue($decoded['backend_ok'] ?? false);
        $this->assertContains($decoded['status'] ?? '', ['healthy', 'sync_mode']);
        $this->assertArrayHasKey('queues', $decoded);
        $this->assertArrayHasKey('hacienda', $decoded['queues']);
        $this->assertArrayHasKey('webhooks', $decoded['queues']);
        $this->assertArrayHasKey('default', $decoded['queues']);
    }

    #[Test]
    public function queue_health_command_fails_when_backend_connection_is_invalid(): void
    {
        config()->set('queue.connections.broken_redis', [
            'driver' => 'redis',
            'connection' => 'nonexistent_redis_connection',
            'queue' => 'default',
        ]);

        $exitCode = Artisan::call('queue:health', [
            '--connection' => 'broken_redis',
            '--json' => true,
        ]);

        $this->assertSame(1, $exitCode);

        $decoded = json_decode(trim(Artisan::output()), true);
        $this->assertIsArray($decoded);
        $this->assertFalse($decoded['backend_ok'] ?? true);
        $this->assertSame('unhealthy', $decoded['status'] ?? null);
    }

    #[Test]
    public function kubernetes_manifests_are_hardened_and_free_of_plaintext_secrets_or_obsolete_fields(): void
    {
        $this->assertFileDoesNotExist(base_path('kubernetes/base/secret.yaml'));
        $this->assertFileExists(base_path('kubernetes/base/external-secret.yaml'));
        $this->assertFileExists(base_path('kubernetes/base/serviceaccount.yaml'));
        $this->assertFileExists(base_path('kubernetes/base/pdb.yaml'));
        $this->assertFileExists(base_path('kubernetes/base/networkpolicy.yaml'));
        $this->assertFileExists(base_path('kubernetes/base/mysql-backup-cronjob.yaml'));

        $deployment = (string) file_get_contents(base_path('kubernetes/base/deployment.yaml'));
        $this->assertStringNotContainsString('nginx:1.25-alpine', $deployment);
        $this->assertStringNotContainsString(':latest', $deployment);
        $this->assertStringContainsString('runAsNonRoot: true', $deployment);
        $this->assertStringContainsString('readOnlyRootFilesystem: true', $deployment);
        $this->assertStringContainsString('allowPrivilegeEscalation: false', $deployment);
        $this->assertStringContainsString('/api/health/live', $deployment);
        $this->assertStringContainsString('/api/health/ready', $deployment);

        $jobs = (string) file_get_contents(base_path('kubernetes/base/jobs.yaml'));
        $this->assertStringContainsString('--queue=hacienda,webhooks,emails,default', $jobs);
        $this->assertStringContainsString('--queue=reports,imports,maintenance', $jobs);
        $this->assertStringContainsString('terminationGracePeriodSeconds: 660', $jobs);
        $this->assertStringContainsString('queue:health', $jobs);
        $this->assertStringContainsString('senselab-core-storage-pvc', $jobs);

        $configMap = (string) file_get_contents(base_path('kubernetes/base/configmap.yaml'));
        $this->assertStringNotContainsString('CACHE_DRIVER:', $configMap);
        $this->assertStringContainsString('CACHE_STORE: "redis"', $configMap);
        $this->assertStringContainsString('APP_URL: "https://api.scisenselab.com"', $configMap);
        $this->assertStringContainsString('HACIENDA_ENVIRONMENT: "production"', $configMap);
        $this->assertStringContainsString('REDIS_QUEUE_HOST:', $configMap);

        $ingress = (string) file_get_contents(base_path('kubernetes/base/ingress.yaml'));
        $this->assertStringNotContainsString('kubernetes.io/ingress.class:', $ingress);
        $this->assertStringContainsString('ingressClassName: nginx', $ingress);
        $this->assertStringContainsString('api.scisenselab.com', $ingress);
        $this->assertStringContainsString('return 403;', $ingress);

        $pvc = (string) file_get_contents(base_path('kubernetes/base/pvc.yaml'));
        $this->assertStringNotContainsString('ReadWriteMany', $pvc);
        $this->assertStringContainsString('ReadWriteOnce', $pvc);

        $prodOverlay = (string) file_get_contents(base_path('kubernetes/overlays/production/kustomization.yaml'));
        $this->assertStringContainsString('DB_HOST=prod-mysql-service', $prodOverlay);
        $this->assertStringContainsString('REDIS_HOST=prod-redis-cache-service', $prodOverlay);
        $this->assertStringContainsString('REDIS_QUEUE_HOST=prod-redis-queue-service', $prodOverlay);
        $this->assertStringContainsString('APP_URL=https://api.scisenselab.com', $prodOverlay);
    }
}
