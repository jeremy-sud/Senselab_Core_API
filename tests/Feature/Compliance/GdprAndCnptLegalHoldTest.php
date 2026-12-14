<?php

declare(strict_types=1);

namespace Tests\Feature\Compliance;

use App\Exceptions\BusinessException;
use App\Http\Middleware\LogRequest;
use App\Http\Middleware\RequestMetricsMiddleware;
use App\Jobs\ExecuteApprovedGdprRequestsJob;
use App\Models\AuditLog;
use App\Models\DataRetentionPolicy;
use App\Models\Empresa;
use App\Models\GdprDeletionRequest;
use App\Models\Notificacion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Venta;
use App\Observers\AuditObserver;
use App\Support\Compliance\StatutoryRetentionRegistry;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Suite integral FASE 54:
 * - SEC-07 / SEC-18 / DOM-16: Legal Hold CNPT (5 años / 1,826 días), allowlist anti-SQLi en DataRetentionPolicy,
 *   aislamiento multi-tenant de AuditLog / GdprDeletionRequest / DataRetentionPolicy y ejecución real de GDPR.
 * - SEC-20 / PERF-11 / DT-8 / DT-11: Health details con Sanctum sin fuga de hosts, /api/metrics sin 429 con
 *   métricas reales de colas/latencias, redacción de query params, AuditObserver y Sentry/Tracing limpios.
 */
class GdprAndCnptLegalHoldTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresaA;
    private Empresa $empresaB;
    private Usuario $superAdminA;
    private Usuario $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);

        $this->empresaA = Empresa::factory()->create(['nombre' => 'Empresa Legal A']);
        $this->empresaB = Empresa::factory()->create(['nombre' => 'Empresa Legal B']);
        $this->empresaA->makeCurrent();

        $superRol = Rol::where('nombre', 'Super Administrador')->firstOrFail();
        $tenantAdminRol = Rol::where('nombre', 'Administrador')->firstOrFail();

        $this->superAdminA = Usuario::factory()->create([
            'empresa_id' => $this->empresaA->id,
            'nombre' => 'Super',
            'apellidos' => 'Compliance',
            'activo' => true,
            'eliminado' => false,
        ]);
        $this->superAdminA->roles()->sync([$superRol->id]);
        $this->superAdminA->clearPermissionCache();

        $this->adminB = Usuario::factory()->create([
            'empresa_id' => $this->empresaB->id,
            'nombre' => 'Admin',
            'apellidos' => 'Tenant B',
            'activo' => true,
            'eliminado' => false,
        ]);
        $this->adminB->roles()->sync([$tenantAdminRol->id]);
        $this->adminB->clearPermissionCache();
    }

    #[Test]
    public function cnpt_blocks_hard_delete_and_sub_five_year_retention_on_statutory_tables(): void
    {
        $statutoryTables = ['comprobantes_electronicos_fe', 'ventas', 'asientos_contables', 'audit_logs'];

        foreach ($statutoryTables as $table) {
            // 1. hard_delete SIEMPRE prohibido incluso con >= 1,826 días
            try {
                DataRetentionPolicy::create([
                    'name' => "Hard delete {$table} " . uniqid(),
                    'table_name' => $table,
                    'retention_days' => 2000,
                    'action_on_expiry' => 'hard_delete',
                    'enabled' => true,
                ]);
                $this->fail("Debió bloquear hard_delete sobre tabla fiscal {$table}");
            } catch (BusinessException $e) {
                $this->assertSame('CNPT_HARD_DELETE_FORBIDDEN', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatusCode());
            }

            // 2. Retención menor a 1,826 días (5 años CNPT) SIEMPRE prohibida
            try {
                DataRetentionPolicy::create([
                    'name' => "Short retention {$table} " . uniqid(),
                    'table_name' => $table,
                    'retention_days' => 365,
                    'action_on_expiry' => 'archive',
                    'enabled' => true,
                ]);
                $this->fail("Debió bloquear retention_days < 1826 sobre tabla fiscal {$table}");
            } catch (BusinessException $e) {
                $this->assertSame('CNPT_MIN_RETENTION_VIOLATION', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatusCode());
            }
        }
    }

    #[Test]
    public function data_retention_policy_rejects_sqli_tables_columns_and_operators(): void
    {
        // 1. Tabla fuera de allowlist (ej. usuarios o SQLi)
        try {
            DataRetentionPolicy::create([
                'name' => 'Disallowed table ' . uniqid(),
                'table_name' => 'usuarios',
                'retention_days' => 30,
                'action_on_expiry' => 'soft_delete',
                'enabled' => true,
            ]);
            $this->fail('Debió rechazar tabla fuera de allowlist');
        } catch (BusinessException $e) {
            $this->assertSame('RETENTION_TABLE_NOT_ALLOWED', $e->getErrorCode());
        }

        // 2. Operador SQL inválido
        try {
            DataRetentionPolicy::create([
                'name' => 'Bad operator ' . uniqid(),
                'table_name' => 'notificaciones',
                'retention_days' => 30,
                'action_on_expiry' => 'hard_delete',
                'conditions' => [
                    ['field' => 'leida', 'operator' => 'UNION SELECT', 'value' => 1],
                ],
                'enabled' => true,
            ]);
            $this->fail('Debió rechazar operador SQL no permitido');
        } catch (BusinessException $e) {
            $this->assertSame('INVALID_RETENTION_OPERATOR', $e->getErrorCode());
        }

        // 3. Nombre de columna malicioso
        try {
            DataRetentionPolicy::create([
                'name' => 'Bad column ' . uniqid(),
                'table_name' => 'notificaciones',
                'retention_days' => 30,
                'action_on_expiry' => 'hard_delete',
                'conditions' => [
                    ['field' => 'id; DROP TABLE ventas;--', 'operator' => '=', 'value' => 1],
                ],
                'enabled' => true,
            ]);
            $this->fail('Debió rechazar columna SQLi');
        } catch (BusinessException $e) {
            $this->assertSame('INVALID_RETENTION_COLUMN', $e->getErrorCode());
        }
    }

    #[Test]
    public function data_retention_policy_executes_real_encrypted_archive_and_csprng_anonymization(): void
    {
        Storage::fake('local');
        Storage::fake('private');

        // 1. Archivado cifrado real sobre audit_logs vencidos (> 1,826 días)
        $oldAudit = new AuditLog();
        $oldAudit->fill([
            'user_id' => $this->superAdminA->id,
            'user_email' => $this->superAdminA->email,
            'user_name' => 'Super Compliance',
            'auditable_type' => Venta::class,
            'auditable_id' => 999,
            'action' => 'created',
            'created_at' => now()->subDays(1900),
        ]);
        $oldAudit->setAttribute('empresa_id', $this->empresaA->id);
        $oldAudit->save();

        $archivePolicy = DataRetentionPolicy::create([
            'name' => 'Archive Audit Logs CNPT ' . uniqid(),
            'table_name' => 'audit_logs',
            'retention_days' => StatutoryRetentionRegistry::MIN_STATUTORY_RETENTION_DAYS,
            'action_on_expiry' => 'archive',
            'archive_location' => 'cnpt-audit',
            'enabled' => true,
        ]);

        $archiveResult = $archivePolicy->execute();
        $this->assertTrue((bool) $archiveResult['success']);
        $this->assertSame(1, $archiveResult['affected']);
        $this->assertArrayHasKey('archive_path', $archiveResult);

        $disk = (string) $archiveResult['archive_disk'];
        $path = (string) $archiveResult['archive_path'];
        Storage::disk($disk)->assertExists($path);
        $rawEncrypted = (string) Storage::disk($disk)->get($path);
        $this->assertStringNotContainsString($this->superAdminA->email, $rawEncrypted);

        $decrypted = json_decode(Crypt::decryptString($rawEncrypted), true);
        $this->assertIsArray($decrypted);
        $this->assertSame(1, $decrypted['record_count']);
        $this->assertTrue((bool) $oldAudit->fresh()->is_archived);

        // 2. Anonimización CSPRNG real (sin MD5(id)) sobre tabla operativa permitida
        $notif = Notificacion::create([
            'usuario_id' => $this->superAdminA->id,
            'tipo' => 'sistema',
            'titulo' => 'Dato sensible temporal',
            'mensaje' => 'Mensaje PII antiguo',
            'leida' => true,
        ]);
        DB::table('notificaciones')->where('id', $notif->id)->update([
            'creado_en' => now()->subDays(90),
        ]);

        $anonPolicy = DataRetentionPolicy::create([
            'name' => 'Anon Notif ' . uniqid(),
            'table_name' => 'notificaciones',
            'retention_days' => 30,
            'action_on_expiry' => 'anonymize',
            'anonymize_columns' => ['titulo', 'mensaje'],
            'enabled' => true,
        ]);

        $anonResult = $anonPolicy->execute();
        $this->assertTrue((bool) $anonResult['success']);
        $this->assertSame(1, $anonResult['affected']);

        $freshNotif = DB::table('notificaciones')->where('id', $notif->id)->first();
        $this->assertNotNull($freshNotif);
        $this->assertMatchesRegularExpression('/^anon_[0-9a-f]{16}$/', (string) $freshNotif->titulo);
        $this->assertNotSame('anon_' . substr(md5((string) $notif->id), 0, 8), (string) $freshNotif->titulo);
    }

    #[Test]
    public function audit_logs_and_gdpr_requests_are_strictly_isolated_by_tenant(): void
    {
        // Crear registros para Tenant A
        $this->empresaA->makeCurrent();
        $logA = new AuditLog();
        $logA->fill([
            'user_id' => $this->superAdminA->id,
            'user_email' => $this->superAdminA->email,
            'user_name' => 'Super A',
            'auditable_type' => Usuario::class,
            'auditable_id' => $this->superAdminA->id,
            'action' => 'updated',
        ]);
        $logA->setAttribute('empresa_id', $this->empresaA->id);
        $logA->save();

        $reqA = new GdprDeletionRequest();
        $reqA->fill([
            'user_id' => $this->superAdminA->id,
            'email' => $this->superAdminA->email,
            'request_type' => 'data',
            'status' => 'pending',
            'verified_identity' => true,
        ]);
        $reqA->setAttribute('empresa_id', $this->empresaA->id);
        $reqA->save();

        // Crear registros para Tenant B
        $this->empresaB->makeCurrent();
        $logB = new AuditLog();
        $logB->fill([
            'user_id' => $this->adminB->id,
            'user_email' => $this->adminB->email,
            'user_name' => 'Admin B',
            'auditable_type' => Usuario::class,
            'auditable_id' => $this->adminB->id,
            'action' => 'updated',
        ]);
        $logB->setAttribute('empresa_id', $this->empresaB->id);
        $logB->save();

        // Verificar aislamiento Eloquent BelongsToTenant en Tenant B
        $this->assertSame([$logB->id], AuditLog::pluck('id')->all());
        $this->assertSame([], GdprDeletionRequest::pluck('id')->all());

        // Verificar que empresa_id NO es mass-assignable (Regla 1)
        $this->assertNotContains('empresa_id', (new AuditLog())->getFillable());
        $this->assertNotContains('empresa_id', (new GdprDeletionRequest())->getFillable());
        $this->assertNotContains('empresa_id', (new DataRetentionPolicy())->getFillable());

        // Admin de Tenant B no puede aprobar solicitud GDPR de Tenant A (403 o 404)
        $permApprove = Permiso::where('slug', 'aprobar-gdpr')->firstOrFail();
        $roleB = $this->adminB->roles()->firstOrFail();
        $roleB->permisos()->syncWithoutDetaching([$permApprove->id => ['activo' => true]]);
        $this->adminB->clearPermissionCache();

        Sanctum::actingAs($this->adminB);
        $response = $this->postJson("/api/gdpr/requests/{$reqA->id}/approve");
        $this->assertContains($response->getStatusCode(), [403, 404]);
        $this->assertSame('pending', $reqA->fresh()->status);
    }

    #[Test]
    public function execute_approved_gdpr_requests_job_erases_pii_and_preserves_statutory_records_under_cnpt_hold(): void
    {
        $this->empresaA->makeCurrent();

        $subjectUser = Usuario::factory()->create([
            'empresa_id' => $this->empresaA->id,
            'nombre' => 'Carlos',
            'apellidos' => 'Solicitante GDPR',
            'email' => 'carlos.gdpr@example.cr',
            'telefono' => '8888-1111',
            'activo' => true,
            'eliminado' => false,
        ]);

        // Datos no estatutarios (deben eliminarse)
        $notif = Notificacion::create([
            'usuario_id' => $subjectUser->id,
            'tipo' => 'alerta',
            'titulo' => 'Bienvenida',
            'mensaje' => 'Hola Carlos',
            'leida' => false,
        ]);

        // Registro estatutario de auditoría (DEBE preservarse bajo Legal Hold CNPT)
        $statutoryAudit = new AuditLog();
        $statutoryAudit->fill([
            'user_id' => $subjectUser->id,
            'user_email' => $subjectUser->email,
            'user_name' => 'Carlos Solicitante',
            'auditable_type' => Venta::class,
            'auditable_id' => 777,
            'action' => 'created',
        ]);
        $statutoryAudit->setAttribute('empresa_id', $this->empresaA->id);
        $statutoryAudit->save();

        // Solicitud GDPR aprobada y vencida hoy
        $request = new GdprDeletionRequest();
        $request->fill([
            'user_id' => $subjectUser->id,
            'email' => $subjectUser->email,
            'request_type' => 'all',
            'scope' => ['personal_data', 'invoices'],
            'status' => 'approved',
            'verified_identity' => true,
            'approved_at' => now()->subDays(31),
            'approved_by' => $this->superAdminA->id,
            'delete_after' => now()->subMinute(),
        ]);
        $request->setAttribute('empresa_id', $this->empresaA->id);
        $request->save();

        (new ExecuteApprovedGdprRequestsJob())->handle();

        // 1. Solicitud completada con aviso formal GDPR Art. 17(3)(b) CNPT
        $freshReq = GdprDeletionRequest::withoutGlobalScopes()->findOrFail($request->id);
        $this->assertSame('completed', $freshReq->status);
        $this->assertNotNull($freshReq->completed_at);
        $this->assertArrayHasKey('legal_hold', $freshReq->data_summary ?? []);
        $this->assertSame(1826, $freshReq->data_summary['legal_hold']['retention_days']);
        $this->assertStringContainsString('17(3)(b)', (string) $freshReq->data_summary['legal_hold']['legal_basis']);

        // 2. PII no estatutaria anonimizada / borrada
        $freshUser = Usuario::withoutGlobalScopes()->findOrFail($subjectUser->id);
        $this->assertStringEndsWith('@redacted.local', (string) $freshUser->email);
        $this->assertSame('Usuario Anonimizado', $freshUser->nombre);
        $this->assertTrue((bool) $freshUser->eliminado);
        $this->assertFalse((bool) $freshUser->activo);
        $this->assertDatabaseMissing('notificaciones', ['id' => $notif->id]);

        // 3. Registro estatutario preservado intacto
        $this->assertDatabaseHas('audit_logs', ['id' => $statutoryAudit->id]);
    }

    #[Test]
    public function health_details_metrics_scraping_log_redaction_and_observability_work_end_to_end(): void
    {
        // 1. GET /api/health/ready ejecuta SELECT 1 real -> 200 cuando backends requeridos están disponibles
        config(['cache.default' => 'array', 'queue.default' => 'sync']);
        $this->getJson('/api/health/ready')
            ->assertOk()
            ->assertJsonPath('status', 'ready')
            ->assertJsonPath('checks.database', 'ok');

        // 1b. GET /api/health/ready devuelve 503 si Redis es crítico (CACHE_STORE=redis) e inalcanzable
        config([
            'cache.default' => 'redis',
            'database.redis.cache.host' => '127.0.0.1',
            'database.redis.cache.port' => 1,
        ]);
        \Illuminate\Support\Facades\Redis::purge('cache');
        $this->getJson('/api/health/ready')
            ->assertStatus(503)
            ->assertJsonPath('status', 'not_ready');
        config(['cache.default' => 'array', 'queue.default' => 'sync']);

        // 2. GET /api/health/details con Sanctum SuperAdmin -> 200 y SIN fuga de hosts internos
        Sanctum::actingAs($this->superAdminA);
        $details = $this->getJson('/api/health/details');
        $details->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonMissingPath('database.host')
            ->assertJsonMissingPath('cache.redis_host');

        // Usuario sin permiso ver-sistema-detalles -> 403
        Sanctum::actingAs($this->adminB);
        $this->getJson('/api/health/details')->assertStatus(403);

        // 3. GET /api/metrics sin throttle:reports -> soporta 8 scrapes seguidos sin 429 y expone métricas reales
        Sanctum::actingAs($this->superAdminA);
        $lastBody = '';
        for ($i = 0; $i < 8; $i++) {
            $resp = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('/api/metrics');
            $this->assertSame(200, $resp->getStatusCode(), "Scrape #{$i} de /api/metrics no debió recibir 429");
            $lastBody = (string) $resp->getContent();
        }
        $this->assertStringContainsString('http_requests_total', $lastBody);
        $this->assertStringContainsString('http_request_duration_avg_ms', $lastBody);
        $this->assertStringContainsString('queue_pending_jobs', $lastBody);
        $this->assertStringContainsString('queue_failed_jobs_total', $lastBody);
        $this->assertStringNotContainsString('database_query_count', $lastBody);

        // 4. RequestMetricsMiddleware normaliza ruta sin explosión de cardinalidad
        $middleware = new RequestMetricsMiddleware();
        $req1 = Request::create('/api/clientes/101', 'GET');
        $req2 = Request::create('/api/clientes/202', 'GET');
        $middleware->handle($req1, static fn () => new Response('ok', 200));
        $middleware->handle($req2, static fn () => new Response('ok', 200));
        $snapshot = RequestMetricsMiddleware::getMetricsSnapshot();
        $this->assertArrayHasKey('GET:unmatched', $snapshot['endpoints']);
        $this->assertArrayNotHasKey('GET:api/clientes/101', $snapshot['endpoints']);

        // 5. LogRequest::redactQueryParams redacta parámetros sensibles
        $redacted = LogRequest::redactQueryParams([
            'token' => 'eyJhbGciOiJIUzI1NiJ9',
            'code' => '123456',
            'api_key' => 'sl_live_secret',
            'password' => 'SuperSecret!',
            'email' => 'cliente@cr.com',
            'page' => '2',
            'search' => 'correo@ocultar.cr',
        ]);
        $this->assertSame('[REDACTED]', $redacted['token']);
        $this->assertSame('[REDACTED]', $redacted['code']);
        $this->assertSame('[REDACTED]', $redacted['api_key']);
        $this->assertSame('[REDACTED]', $redacted['password']);
        $this->assertSame('[REDACTED]', $redacted['email']);
        $this->assertSame('[REDACTED_EMAIL]', $redacted['search']);
        $this->assertSame('2', $redacted['page']);

        // 6. AuditObserver usa auth('sanctum'), $user->nombre, empresa_id y retención CNPT
        $this->empresaA->makeCurrent();
        Sanctum::actingAs($this->superAdminA);
        $observer = new AuditObserver();
        $dummyVenta = new Venta();
        $dummyVenta->forceFill([
            'id' => 555,
            'empresa_id' => $this->empresaA->id,
            'numero_comprobante' => 'FE-555',
            'iban' => 'CR05015202001026284066',
        ]);
        $observer->created($dummyVenta);

        $createdAudit = AuditLog::withoutGlobalScopes()
            ->where('auditable_type', Venta::class)
            ->where('auditable_id', 555)
            ->latest('id')
            ->first();
        $this->assertNotNull($createdAudit);
        $this->assertSame($this->empresaA->id, (int) $createdAudit->empresa_id);
        $this->assertSame('Super Compliance', $createdAudit->user_name);
        $this->assertSame('***MASKED***', $createdAudit->new_values['iban'] ?? null);
        $this->assertNotNull($createdAudit->retention_expires_at);
        $this->assertGreaterThanOrEqual(1825, (int) now()->diffInDays($createdAudit->retention_expires_at));

        // 7. config/sentry.php tiene 'enabled' y config/tracing.php sin claves fantasma OTel
        $sentryCfg = require base_path('config/sentry.php');
        $this->assertArrayHasKey('enabled', $sentryCfg);
        $tracingCfg = require base_path('config/tracing.php');
        $this->assertArrayNotHasKey('exporters', $tracingCfg);
        $this->assertArrayNotHasKey('auto_instrument', $tracingCfg);
    }
}
