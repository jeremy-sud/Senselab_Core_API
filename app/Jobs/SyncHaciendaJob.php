<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ComprobanteRecibidoElectronico;
use App\Models\Empresa;
use App\Models\MensajeHacienda;
use App\Services\Hacienda\OAuthTokenManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job para sincronizar con API de Hacienda (Costa Rica) de forma asíncrona
 * Endurecido en FASE 47: binding multi-tenant explícito, num_identificacion_dgt y OAuth por tenant.
 */
class SyncHaciendaJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public int $tries = 5;
    public int $maxExceptions = 3;
    public int $timeout = 120;
    /** @var array<int, int> */
    public array $backoff = [60, 120, 300, 600, 1200];

    /**
     * Middleware no bloqueante de rate limiting para Hacienda (FASE 51 — PERF-05).
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new RateLimited('hacienda_jobs'))->releaseAfter(2)];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public int $empresaId,
        public string $action,
        public array $data = []
    ) {
        $this->onQueue('hacienda');
    }

    public function handle(): void
    {
        $empresa = Empresa::findOrFail($this->empresaId);
        $empresa->makeCurrent();

        try {
            Log::info('SyncHaciendaJob: Iniciando sincronización Hacienda', [
                'empresa_id' => $this->empresaId,
                'action' => $this->action,
            ]);

            $result = match ($this->action) {
                'enviar_factura' => $this->enviarFactura($empresa, $this->data),
                'consultar_estado' => $this->consultarEstado($empresa, $this->data),
                'recibir_comprobante' => $this->recibirComprobante($empresa, $this->data),
                'validar_ced_juridica' => $this->validarCedulaJuridica($this->data),
                default => throw new \InvalidArgumentException("Acción no soportada: {$this->action}"),
            };

            Log::info('SyncHaciendaJob: Sincronización completada', [
                'empresa_id' => $this->empresaId,
                'result' => $result,
            ]);
        } catch (\Throwable $e) {
            Log::error('SyncHaciendaJob: Error en sincronización Hacienda', [
                'empresa_id' => $this->empresaId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            Empresa::forgetCurrent();
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array{success: bool, clave?: string}
     */
    protected function enviarFactura(Empresa $empresa, array $data): array
    {
        $ambiente = (string) config('hacienda.environment', 'sandbox');
        $baseUrl = rtrim((string) config("hacienda.api_urls.{$ambiente}.recepcion", 'https://api-sandbox.comprobanteselectronicos.go.cr/recepcion/v1'), '/');
        $url = "{$baseUrl}/recepcion";

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->getHaciendaToken($empresa),
                'Content-Type' => 'application/json',
            ])->post($url, [
                'clave' => $data['clave'],
                'fecha' => $data['fecha'],
                'emisor' => [
                    'tipoIdentificacion' => (string) ($empresa->tipo_identificacion ?? '02'),
                    'numeroIdentificacion' => (string) $empresa->num_identificacion_dgt,
                ],
                'receptor' => $data['receptor'] ?? null,
                'comprobanteXml' => $data['xml'],
            ]);

            if ($response->successful()) {
                MensajeHacienda::withoutGlobalScopes()->forceCreate([
                    'empresa_id' => $empresa->id,
                    'clave' => $data['clave'],
                    'mensaje' => 'Factura enviada exitosamente',
                    'estado' => 'recibido',
                    'respuesta_hacienda' => $response->json(),
                ]);

                return ['success' => true, 'clave' => (string) $data['clave']];
            }

            throw new \RuntimeException('Error HTTP: ' . $response->status());
        } catch (\Throwable $e) {
            MensajeHacienda::withoutGlobalScopes()->forceCreate([
                'empresa_id' => $empresa->id,
                'clave' => $data['clave'] ?? null,
                'mensaje' => 'Error enviando factura: ' . $e->getMessage(),
                'estado' => 'rechazado',
            ]);
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function consultarEstado(Empresa $empresa, array $data): array
    {
        $ambiente = (string) config('hacienda.environment', 'sandbox');
        $baseUrl = rtrim((string) config("hacienda.api_urls.{$ambiente}.recepcion", 'https://api-sandbox.comprobanteselectronicos.go.cr/recepcion/v1'), '/');

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->getHaciendaToken($empresa),
        ])->get("{$baseUrl}/recepcion/" . $data['clave']);

        return (array) ($response->json() ?? []);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{success: bool}
     */
    protected function recibirComprobante(Empresa $empresa, array $data): array
    {
        ComprobanteRecibidoElectronico::withoutGlobalScopes()->forceCreate([
            'empresa_id' => $empresa->id,
            'clave' => $data['clave'],
            'tipo_comprobante' => $data['tipo_comprobante'],
            'numero_comprobante' => $data['numero_comprobante'],
            'fecha_emision' => $data['fecha_emision'],
            'emisor_identificacion' => $data['emisor_identificacion'],
            'emisor_nombre' => $data['emisor_nombre'],
            'monto_total' => $data['monto_total'],
            'xml' => $data['xml'],
        ]);

        return ['success' => true];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{valid: int|bool, cedula: string}
     */
    protected function validarCedulaJuridica(array $data): array
    {
        $cedula = (string) ($data['cedula'] ?? '');
        $valid = preg_match('/^[0-9]-[0-9]{3}-[0-9]{6}$/', $cedula);

        return ['valid' => $valid, 'cedula' => $cedula];
    }

    protected function getHaciendaToken(Empresa $empresa): string
    {
        $ambiente = (string) config('hacienda.environment', 'sandbox');
        $tokenManager = new OAuthTokenManager((int) $empresa->id, $ambiente);

        return $tokenManager->getValidToken();
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SyncHaciendaJob: Job failed permanently', [
            'empresa_id' => $this->empresaId,
            'action' => $this->action,
            'error' => $exception->getMessage(),
        ]);

        MensajeHacienda::withoutGlobalScopes()->forceCreate([
            'empresa_id' => $this->empresaId,
            'mensaje' => 'Error permanente: ' . $exception->getMessage(),
            'estado' => 'error',
        ]);
    }
}
