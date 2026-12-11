<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AsientoBloqueoTemporal;
use App\Models\BusUnidad;
use App\Models\HorarioRuta;
use App\Models\ModeloBus;
use App\Models\Rol;
use App\Models\Ruta;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class QueueObservabilityTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedPermisos();
        $role = Rol::where('nombre', 'Administrador')->first();
        if ($role) {
            $this->assignAllPermissionsToRole($role);
        }

        $this->admin = $this->createUsuario([], ['Administrador']);
    }

    #[Test]
    public function consulta_estado_de_colas_y_elimina_job_fallido(): void
    {
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'redis',
            'queue' => 'webhooks',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\DeliverWebhookJob']),
            'exception' => "RuntimeException: Connection timed out\n#0 /var/www/html/app/Jobs/DeliverWebhookJob.php",
            'failed_at' => now(),
        ]);

        $res = $this->authenticatedJson('GET', '/api/observabilidad/colas', [], $this->admin);
        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'degraded')
            ->assertJsonPath('data.failed_jobs_count', 1)
            ->assertJsonPath('data.recent_failed_jobs.0.uuid', $uuid)
            ->assertJsonPath('data.recent_failed_jobs.0.queue', 'webhooks')
            ->assertJsonPath('data.recent_failed_jobs.0.job', 'App\\Jobs\\DeliverWebhookJob')
            ->assertJsonStructure([
                'data' => [
                    'queues' => ['hacienda', 'webhooks', 'emails', 'reports', 'imports', 'maintenance', 'default'],
                ],
            ]);

        // Descartar el job fallido por UUID
        $this->authenticatedJson('DELETE', "/api/observabilidad/colas/fallidos/{$uuid}", [], $this->admin)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuid]);

        // Intentar descartar inexistente → 404
        $this->authenticatedJson('DELETE', "/api/observabilidad/colas/fallidos/{$uuid}", [], $this->admin)
            ->assertStatus(404);
    }

    #[Test]
    public function exige_permisos_rbac_en_observabilidad_de_colas(): void
    {
        $sinPermisos = $this->createUsuario(['empresa_id' => $this->admin->empresa_id]);

        $this->authenticatedJson('GET', '/api/observabilidad/colas', [], $sinPermisos)
            ->assertStatus(403);

        $this->authenticatedJson('POST', '/api/observabilidad/colas/reintentar', ['all' => true], $sinPermisos)
            ->assertStatus(403);
    }

    #[Test]
    public function comando_libera_bloqueos_de_asientos_expirados_sin_tocar_activos(): void
    {
        $empresa = $this->admin->empresa;

        $modelo = ModeloBus::create([
            'nombre' => 'Marcopolo G7',
            'marca' => 'Marcopolo',
            'capacidad_pasajeros' => 44,
            'activo' => true,
            'eliminado' => false,
        ]);

        $bus = BusUnidad::createWithTenant([
            'empresa_id' => $empresa->id,
            'modelo_bus_id' => $modelo->id,
            'placa' => 'BUS-2801',
            'capacidad_asientos' => 44,
            'estado' => 'activo',
            'activo' => true,
            'eliminado' => false,
        ]);

        $ruta = Ruta::createWithTenant([
            'empresa_id' => $empresa->id,
            'nombre' => 'San José - Liberia',
            'codigo' => 'SJ-LIB',
            'origen' => 'San José',
            'destino' => 'Liberia',
            'tarifa_base' => 5500.00,
            'activo' => true,
            'eliminado' => false,
        ]);

        $horario = HorarioRuta::createWithTenant([
            'empresa_id' => $empresa->id,
            'ruta_id' => $ruta->id,
            'bus_unidad_id' => $bus->id,
            'fecha_salida' => now()->addDay()->toDateString(),
            'hora_salida' => '08:00:00',
            'estado' => 'Programado',
            'activo' => true,
            'eliminado' => false,
        ]);

        $expirado = AsientoBloqueoTemporal::createWithTenant([
            'empresa_id' => $empresa->id,
            'horario_ruta_id' => $horario->id,
            'asiento_numero' => '1',
            'session_id' => 'sess-expired',
            'token_bloqueo' => 'tok-exp-' . Str::random(8),
            'estado' => 'bloqueado',
            'expira_en' => now()->subMinutes(5),
        ]);

        $vigente = AsientoBloqueoTemporal::createWithTenant([
            'empresa_id' => $empresa->id,
            'horario_ruta_id' => $horario->id,
            'asiento_numero' => '2',
            'session_id' => 'sess-active',
            'token_bloqueo' => 'tok-act-' . Str::random(8),
            'estado' => 'bloqueado',
            'expira_en' => now()->addMinutes(10),
        ]);

        $this->artisan('transport:release-expired-holds')
            ->assertExitCode(0);

        $this->assertEquals('expirado', $expirado->fresh()->estado);
        $this->assertEquals('bloqueado', $vigente->fresh()->estado);
    }
}
