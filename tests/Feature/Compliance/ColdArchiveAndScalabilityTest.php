<?php

declare(strict_types=1);

namespace Tests\Feature\Compliance;

use App\Exceptions\BusinessException;
use App\Models\AuditLog;
use App\Models\AuditoriaActividad;
use App\Models\Empresa;
use App\Models\Usuario;
use App\Models\Webhook;
use App\Models\WebhookLog;
use App\Services\Compliance\ColdArchiveService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Certificación de Archivado Frío Cifrado S3, Retención CNPT y Read/Write Split (FASE 64.2 — ADR-003).
 */
class ColdArchiveAndScalabilityTest extends TestCase
{
    use RefreshDatabase;

    private ColdArchiveService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        config([
            'cold_archive.disk' => 'private',
            'cold_archive.prefix' => 'cold-archives-test',
            'cold_archive.chunk_size' => 100,
        ]);
        $this->service = app(ColdArchiveService::class);
    }

    #[Test]
    public function blocks_pruning_statutory_cnpt_tables_before_five_years_and_allows_non_destructive_archive(): void
    {
        $empresa = Empresa::factory()->create();
        $usuario = Usuario::factory()->create(['empresa_id' => $empresa->id]);

        $auditLog = AuditLog::factory()->create([
            'empresa_id' => $empresa->id,
            'user_id' => $usuario->id,
            'is_archived' => false,
            'created_at' => Carbon::now('UTC')->subDays(400),
        ]);

        // 1. Prohibido purgar audit_logs con < 1,826 días (CNPT 5 años)
        try {
            $this->service->archiveTable('audit_logs', 365, prune: true);
            $this->fail('Debió lanzar CNPT_MIN_RETENTION_VIOLATION al intentar purgar < 1,826 días.');
        } catch (BusinessException $e) {
            $this->assertSame('CNPT_MIN_RETENTION_VIOLATION', $e->getErrorCode());
        }

        // 2. Permitido archivar en frío SIN purgar: cifra en disco, genera manifiesto y marca is_archived = true
        $result = $this->service->archiveTable('audit_logs', 365, prune: false);

        $this->assertSame(1, $result['records_archived']);
        $this->assertSame(0, $result['records_pruned']);
        $this->assertNotNull($result['artifact_path']);
        $this->assertNotNull($result['manifest_path']);
        Storage::disk('private')->assertExists((string) $result['artifact_path']);
        Storage::disk('private')->assertExists((string) $result['manifest_path']);

        // Confirmar que el artefacto en disco está cifrado (no contiene texto plano JSON)
        $rawCiphertext = (string) Storage::disk('private')->get((string) $result['artifact_path']);
        $this->assertStringNotContainsString($auditLog->auditable_type, $rawCiphertext);

        $auditLog->refresh();
        $this->assertTrue((bool) $auditLog->is_archived);
        $this->assertNotNull($auditLog->archived_at);
    }

    #[Test]
    public function archives_prunes_beyond_cnpt_window_verifies_sha256_and_restores_idempotently(): void
    {
        $empresa = Empresa::factory()->create();
        $usuario = Usuario::factory()->create(['empresa_id' => $empresa->id]);

        $oldDate = Carbon::now('UTC')->subDays(2000);

        $oldActividad = AuditoriaActividad::factory()->create([
            'empresa_id' => $empresa->id,
            'usuario_id' => $usuario->id,
            'accion' => 'crear',
            'tabla' => 'ventas',
            'creado_en' => $oldDate,
        ]);
        $recentActividad = AuditoriaActividad::factory()->create([
            'empresa_id' => $empresa->id,
            'usuario_id' => $usuario->id,
            'accion' => 'actualizar',
            'tabla' => 'ventas',
            'creado_en' => Carbon::now('UTC')->subDays(10),
        ]);

        // Archivar y purgar registros > 1,826 días (cumple CNPT)
        $archived = $this->service->archiveTable('auditoria_actividades', 1826, prune: true);

        $this->assertSame(1, $archived['records_archived']);
        $this->assertSame(1, $archived['records_pruned']);
        $this->assertDatabaseMissing('auditoria_actividades', ['id' => $oldActividad->id]);
        $this->assertDatabaseHas('auditoria_actividades', ['id' => $recentActividad->id]);

        // Restauración dry-run verifica SHA-256 sin escribir
        $dryRestore = $this->service->restoreArchive((string) $archived['manifest_path'], dryRun: true);
        $this->assertTrue($dryRestore['verified']);
        $this->assertSame(1, $dryRestore['total_in_archive']);
        $this->assertDatabaseMissing('auditoria_actividades', ['id' => $oldActividad->id]);

        // Restauración real idempotente
        $restored = $this->service->restoreArchive((string) $archived['manifest_path'], dryRun: false);
        $this->assertSame(1, $restored['restored_count']);
        $this->assertSame(0, $restored['skipped_existing_count']);
        $this->assertDatabaseHas('auditoria_actividades', [
            'id' => $oldActividad->id,
            'empresa_id' => $empresa->id,
            'tabla' => 'ventas',
        ]);

        // Segunda ejecución es idempotente (0 duplicados)
        $restoredAgain = $this->service->restoreArchive((string) $archived['manifest_path'], dryRun: false);
        $this->assertSame(0, $restoredAgain['restored_count']);
        $this->assertSame(1, $restoredAgain['skipped_existing_count']);
    }

    #[Test]
    public function archives_prunes_and_restores_webhook_logs_and_detects_tampered_artifacts(): void
    {
        $empresa = Empresa::factory()->create();
        $webhook = Webhook::factory()->create(['empresa_id' => $empresa->id]);

        $oldLog = WebhookLog::factory()->create([
            'empresa_id' => $empresa->id,
            'webhook_id' => $webhook->id,
            'evento' => 'venta.creada',
            'creado_en' => Carbon::now('UTC')->subDays(120),
        ]);

        $archived = $this->service->archiveTable('webhook_logs', 90, prune: true);
        $this->assertSame(1, $archived['records_archived']);
        $this->assertSame(1, $archived['records_pruned']);
        $this->assertDatabaseMissing('webhook_logs', ['id' => $oldLog->id]);

        // Simular manipulación del artefacto cifrado: SHA-256 debe rechazarlo
        Storage::disk('private')->put((string) $archived['artifact_path'], 'tampered-ciphertext');

        try {
            $this->service->restoreArchive((string) $archived['manifest_path']);
            $this->fail('Debió detectar manipulación SHA-256.');
        } catch (BusinessException $e) {
            $this->assertSame('COLD_ARCHIVE_TAMPER_DETECTED', $e->getErrorCode());
        }
    }

    #[Test]
    public function artisan_cold_archive_and_restore_commands_and_read_write_split_config_work(): void
    {
        $this->artisan('compliance:cold-archive', ['--stats' => true])
            ->assertExitCode(0);

        $this->artisan('compliance:cold-archive', ['--table' => 'webhook_logs', '--dry-run' => true])
            ->assertExitCode(0);

        // Verificar configuración nativa Laravel DB_READ_WRITE_SPLIT=true + sticky => true (ADR-003)
        $keys = ['DB_READ_WRITE_SPLIT', 'DB_HOST', 'DB_READ_HOSTS', 'DB_STICKY'];
        $previousEnv = [];
        $previousServer = [];
        foreach ($keys as $key) {
            $previousEnv[$key] = $_ENV[$key] ?? null;
            $previousServer[$key] = $_SERVER[$key] ?? null;
        }

        $overrides = [
            'DB_READ_WRITE_SPLIT' => 'true',
            'DB_HOST' => 'primary.db.internal',
            'DB_READ_HOSTS' => 'replica1.db.internal,replica2.db.internal',
            'DB_STICKY' => 'true',
        ];

        try {
            foreach ($overrides as $key => $value) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }

            /** @var array<string, mixed> $dbConfig */
            $dbConfig = require base_path('config/database.php');
            /** @var array<string, mixed> $mysql */
            $mysql = $dbConfig['connections']['mysql'];

            $this->assertTrue((bool) $mysql['sticky']);
            $this->assertSame(['host' => 'primary.db.internal'], $mysql['write'] ?? null);
            $this->assertSame(
                ['host' => ['replica1.db.internal', 'replica2.db.internal']],
                $mysql['read'] ?? null
            );
        } finally {
            foreach ($keys as $key) {
                $envVal = $previousEnv[$key];
                $serverVal = $previousServer[$key];
                if ($envVal === null && $serverVal === null) {
                    putenv($key);
                    unset($_ENV[$key], $_SERVER[$key]);
                } else {
                    if ($envVal === null) {
                        unset($_ENV[$key]);
                    } else {
                        $_ENV[$key] = $envVal;
                        putenv("{$key}={$envVal}");
                    }
                    if ($serverVal === null) {
                        unset($_SERVER[$key]);
                    } else {
                        $_SERVER[$key] = $serverVal;
                        putenv("{$key}={$serverVal}");
                    }
                }
            }
        }
    }
}
