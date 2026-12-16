<?php

declare(strict_types=1);

namespace App\Jobs\Hacienda;

use App\Models\ComprobanteElectronicoFe;
use App\Models\Empresa;
use App\Services\Hacienda\HaciendaApiClient;
use Carbon\Carbon;
use DateTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Log;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job para consultar estado de comprobante en Hacienda CR v4.4
 *
 * Garantías de producción:
 * - Cola dedicada 'hacienda' y contexto multi-tenant explícito en try/finally
 * - Mapeo exacto de campos oficiales de Hacienda: `ind-estado` y `respuesta-xml` (Base64)
 * - Persistencia en BD ANTES de despachar ProcesarRespuestaHaciendaJob
 * - Polling acotado mediante `consultas_estado_count`, `$this->release($backoff)` y `retryUntil()`
 *   (elimina el bucle infinito de re-dispatch ilimitado)
 */
class ConsultarEstadoComprobanteJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public const MAX_POLL_ATTEMPTS = 12;

    public int $tries = 15;

    public int $maxExceptions = 3;

    public int $timeout = 60;

    /** @var array<int, int> */
    public array $backoff = [30, 60, 120, 300];

    /**
     * Middleware no bloqueante de rate limiting para Hacienda (FASE 51 — PERF-05).
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new RateLimited('hacienda_jobs'))->releaseAfter(2)];
    }

    protected int $comprobanteId;

    protected ?int $empresaId;

    public function __construct(int $comprobanteId, ?int $empresaId = null)
    {
        $this->comprobanteId = $comprobanteId;
        $this->empresaId = $empresaId;
        $this->onQueue('hacienda');
    }

    /**
     * Ventana máxima de reintentos para el polling de estado en Hacienda (24 h)
     */
    public function retryUntil(): DateTime
    {
        return now()->addHours(24);
    }

    public function handle(): void
    {
        $resolvedEmpresaId = $this->resolverEmpresaId();
        if ($resolvedEmpresaId === null) {
            Log::warning('ConsultarEstadoComprobanteJob: comprobante no encontrado', [
                'comprobante_id' => $this->comprobanteId,
            ]);
            return;
        }

        $empresa = Empresa::find($resolvedEmpresaId);
        $empresa?->makeCurrent();

        try {
            Log::info('Consultando estado de comprobante en Hacienda', [
                'comprobante_id' => $this->comprobanteId,
                'empresa_id' => $resolvedEmpresaId,
                'attempt' => $this->attempts(),
            ]);

            $comprobante = ComprobanteElectronicoFe::withoutGlobalScopes()
                ->where('id', $this->comprobanteId)
                ->where('empresa_id', $resolvedEmpresaId)
                ->first();

            if (!$comprobante) {
                return;
            }

            // Solo consultar si está en estados intermedios
            if (!in_array($comprobante->estado, ['recibido', 'procesando'], true)) {
                Log::info('Comprobante no requiere consulta de estado', [
                    'comprobante_id' => $this->comprobanteId,
                    'estado_actual' => $comprobante->estado,
                ]);
                return;
            }

            $apiClient = new HaciendaApiClient((int) $comprobante->empresa_id);
            $response = $apiClient->consultarEstado((string) $comprobante->clave);

            if (!($response['success'] ?? false)) {
                $retryAfter = max(30, (int) ($response['retry_after'] ?? 60));
                Log::warning('Error al consultar estado en Hacienda', [
                    'comprobante_id' => $this->comprobanteId,
                    'clave' => $comprobante->clave,
                    'status_code' => $response['status_code'] ?? null,
                    'error' => $response['error'] ?? 'Error desconocido',
                ]);

                $this->release($retryAfter);
                return;
            }

            /** @var array<string, mixed> $data */
            $data = is_array($response['data'] ?? null) ? $response['data'] : [];

            // Campo oficial del API de Hacienda CR: `ind-estado` (fallback `estado` para mocks legacy)
            $estadoHacienda = strtolower((string) ($data['ind-estado'] ?? $data['estado'] ?? 'procesando'));

            $nuevoEstado = match ($estadoHacienda) {
                'recibido' => 'recibido',
                'procesando' => 'procesando',
                'aceptado' => 'aceptado',
                'rechazado' => 'rechazado',
                'error' => 'error',
                default => 'procesando',
            };

            $nuevoCount = (int) $comprobante->consultas_estado_count + 1;

            $actualizaciones = [
                'estado' => $nuevoEstado,
                'consultas_estado_count' => $nuevoCount,
            ];

            if ($nuevoEstado === 'procesando' && $comprobante->estado !== 'procesando') {
                $actualizaciones['fecha_procesado'] = Carbon::now();
            }

            $esFinal = in_array($nuevoEstado, ['aceptado', 'rechazado', 'error'], true);

            if ($esFinal) {
                // Campo oficial del API de Hacienda CR: `respuesta-xml` viene codificado en Base64
                $xmlDecodificado = null;
                if (!empty($data['respuesta-xml']) && is_string($data['respuesta-xml'])) {
                    $decoded = base64_decode($data['respuesta-xml'], true);
                    $xmlDecodificado = $decoded !== false ? $decoded : $data['respuesta-xml'];
                } elseif (!empty($data['xml_respuesta']) && is_string($data['xml_respuesta'])) {
                    $xmlDecodificado = $data['xml_respuesta'];
                }

                $actualizaciones['fecha_respuesta'] = Carbon::now();
                $actualizaciones['respuesta_hacienda_xml'] = $xmlDecodificado;
                $actualizaciones['mensaje_hacienda'] = isset($data['mensaje']) ? (string) $data['mensaje'] : null;
                $actualizaciones['codigo_respuesta_hacienda'] = isset($data['codigo']) ? (string) $data['codigo'] : null;
            }

            // Persistir SIEMPRE antes de despachar ProcesarRespuestaHaciendaJob
            $comprobante->update($actualizaciones);

            if ($esFinal) {
                ProcesarRespuestaHaciendaJob::dispatch(
                    $this->comprobanteId,
                    $data,
                    (int) $comprobante->empresa_id
                );
                return;
            }

            // Polling acotado: si alcanzó MAX_POLL_ATTEMPTS, cerrar con error explícito (sin bucle infinito)
            if ($nuevoCount >= self::MAX_POLL_ATTEMPTS) {
                $comprobante->update([
                    'estado' => 'error',
                    'ultimo_error' => 'Tiempo máximo de espera de respuesta de Hacienda agotado tras ' . $nuevoCount . ' consultas.',
                ]);

                Log::error('Polling de estado de Hacienda agotado', [
                    'comprobante_id' => $this->comprobanteId,
                    'consultas' => $nuevoCount,
                ]);
                return;
            }

            // Backoff exponencial acotado (30s, 60s, 120s, 240s, 480s, máx 900s) usando release() en el mismo job
            $delaySegundos = min(900, 30 * (2 ** min($nuevoCount - 1, 5)));
            Log::info('Comprobante aún en estado intermedio, liberando job con backoff acotado', [
                'comprobante_id' => $this->comprobanteId,
                'estado' => $nuevoEstado,
                'consulta_num' => $nuevoCount,
                'delay_seconds' => $delaySegundos,
            ]);

            $this->release($delaySegundos);
        } finally {
            Empresa::forgetCurrent();
        }
    }

    protected function resolverEmpresaId(): ?int
    {
        if ($this->empresaId !== null && $this->empresaId > 0) {
            return $this->empresaId;
        }

        $id = ComprobanteElectronicoFe::withoutGlobalScopes()
            ->where('id', $this->comprobanteId)
            ->value('empresa_id');

        return $id !== null ? (int) $id : null;
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Job de consulta de estado falló', [
            'comprobante_id' => $this->comprobanteId,
            'empresa_id' => $this->empresaId,
            'error' => $exception->getMessage(),
        ]);

        ComprobanteElectronicoFe::withoutGlobalScopes()
            ->where('id', $this->comprobanteId)
            ->whereIn('estado', ['recibido', 'procesando'])
            ->update([
                'ultimo_error' => 'Fallo consultando estado en Hacienda: ' . $exception->getMessage(),
            ]);
    }
}
