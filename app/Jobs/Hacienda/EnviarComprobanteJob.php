<?php

declare(strict_types=1);

namespace App\Jobs\Hacienda;

use App\Exceptions\HaciendaException;
use App\Models\ComprobanteElectronicoFe;
use App\Models\Empresa;
use App\Services\Hacienda\ClaveNumericaGenerator;
use App\Services\Hacienda\HaciendaApiClient;
use App\Services\Hacienda\Xml\FirmaDigitalService;
use App\Services\Hacienda\Xml\XmlComprobanteBuilder;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job para enviar comprobante electrónico a Hacienda CR v4.4
 *
 * Garantías de producción:
 * - Cola dedicada 'hacienda' y binding explícito de tenant en try/finally
 * - Cache::lock + SELECT ... FOR UPDATE para evitar envíos duplicados
 * - Validación XSD v4.4 antes de firmar con XAdES-EPES
 * - Almacenamiento aislado de XML en disco privado por empresa
 * - Backoff no bloqueante ante HTTP 429 (sin sleep() síncrono)
 */
class EnviarComprobanteJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 2;

    public int $timeout = 120;

    /** @var array<int, int> */
    public array $backoff = [30, 60, 180];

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

    protected int $certificadoId;

    protected ?int $empresaId;

    public function __construct(int $comprobanteId, int $certificadoId, ?int $empresaId = null)
    {
        $this->comprobanteId = $comprobanteId;
        $this->certificadoId = $certificadoId;
        $this->empresaId = $empresaId;
        $this->onQueue('hacienda');
    }

    public function handle(): void
    {
        $resolvedEmpresaId = $this->resolverEmpresaId();
        if ($resolvedEmpresaId === null) {
            Log::warning('EnviarComprobanteJob: comprobante no encontrado', [
                'comprobante_id' => $this->comprobanteId,
            ]);
            return;
        }

        $empresa = Empresa::find($resolvedEmpresaId);
        $empresa?->makeCurrent();

        try {
            $lock = Cache::lock("fe:send:{$this->comprobanteId}", 120);
            if (!$lock->get()) {
                Log::info('EnviarComprobanteJob: otro worker ya está enviando este comprobante, reprogramando', [
                    'comprobante_id' => $this->comprobanteId,
                    'empresa_id' => $resolvedEmpresaId,
                ]);
                $this->release(15);
                return;
            }

            try {
                Log::info('Iniciando envío de comprobante a Hacienda', [
                    'comprobante_id' => $this->comprobanteId,
                    'empresa_id' => $resolvedEmpresaId,
                    'certificado_id' => $this->certificadoId,
                    'attempt' => $this->attempts(),
                ]);

                /** @var ComprobanteElectronicoFe|null $comprobante */
                $comprobante = DB::transaction(function () use ($resolvedEmpresaId): ?ComprobanteElectronicoFe {
                    $locked = ComprobanteElectronicoFe::withoutGlobalScopes()
                        ->where('id', $this->comprobanteId)
                        ->where('empresa_id', $resolvedEmpresaId)
                        ->lockForUpdate()
                        ->first();

                    if (!$locked || !in_array($locked->estado, ['pendiente', 'error'], true)) {
                        return null;
                    }

                    $locked->update([
                        'estado' => 'enviando',
                        'intentos_envio' => (int) $locked->intentos_envio + 1,
                        'ultimo_intento' => Carbon::now(),
                    ]);

                    return $locked;
                });

                if (!$comprobante) {
                    Log::warning('Comprobante no está en estado válido para envío', [
                        'comprobante_id' => $this->comprobanteId,
                        'empresa_id' => $resolvedEmpresaId,
                    ]);
                    return;
                }

                $comprobante->load([
                    'empresa',
                    'lineasDetalle.impuestos',
                    'lineasDetalle.descuentos',
                    'lineasDetalle.codigosComerciales',
                    'lineasDetalle.detalleSurtido.impuestos',
                    'mediosPago',
                    'informacionReferencia',
                    'otrosCargos',
                ]);

                // 1. Generar clave numérica si no existe
                if (!$comprobante->clave) {
                    $this->generarClave($comprobante);
                }

                // 2. Generar y validar XML v4.4 si no existe
                if (!$comprobante->xml_original) {
                    $this->generarXml($comprobante);
                }

                // 3. Firmar XML con XAdES-EPES si no está firmado
                if (!$comprobante->xml_firmado) {
                    $this->firmarXml($comprobante);
                }

                // 4. Enviar a Hacienda (sin bloquear worker ante 429)
                $retryAfter = $this->enviarAHacienda($comprobante);
                if ($retryAfter !== null) {
                    $comprobante->update(['estado' => 'pendiente']);
                    $this->release($retryAfter);
                    return;
                }

                // 5. Programar job de consulta de estado en cola 'hacienda'
                ConsultarEstadoComprobanteJob::dispatch($this->comprobanteId, (int) $comprobante->empresa_id)
                    ->delay(now()->addSeconds(30));
            } catch (\Throwable $e) {
                Log::error('Error al enviar comprobante a Hacienda', [
                    'comprobante_id' => $this->comprobanteId,
                    'empresa_id' => $resolvedEmpresaId,
                    'error' => $e->getMessage(),
                    'attempt' => $this->attempts(),
                ]);

                ComprobanteElectronicoFe::withoutGlobalScopes()
                    ->where('id', $this->comprobanteId)
                    ->where('empresa_id', $resolvedEmpresaId)
                    ->update([
                        'estado' => 'error',
                        'ultimo_error' => $e->getMessage(),
                    ]);

                throw $e;
            } finally {
                $lock->release();
            }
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

    protected function generarClave(ComprobanteElectronicoFe $comprobante): void
    {
        $empresa = $comprobante->empresa;
        $identificacion = $empresa !== null ? (string) ($empresa->num_identificacion_dgt ?? '') : '';
        if ($identificacion === '') {
            throw HaciendaException::parametroInvalido('La empresa emisora no tiene num_identificacion_dgt configurado.');
        }

        $generator = new ClaveNumericaGenerator();
        $clave = $generator->generar(
            $comprobante->fecha_emision,
            $identificacion,
            $comprobante->consecutivo,
            $comprobante->situacion ?? '1'
        );

        $comprobante->update(['clave' => $clave]);

        Log::info('Clave numérica generada', [
            'comprobante_id' => $this->comprobanteId,
            'clave' => $clave,
        ]);
    }

    protected function generarXml(ComprobanteElectronicoFe $comprobante): void
    {
        $builder = new XmlComprobanteBuilder();
        $xml = $builder->build($comprobante);

        $comprobante->update(['xml_original' => $xml]);

        if (config('hacienda.logging.save_xml', true)) {
            $this->guardarXmlEnDisco($comprobante, 'original', $xml);
        }
    }

    protected function firmarXml(ComprobanteElectronicoFe $comprobante): void
    {
        $firmador = new FirmaDigitalService();
        $xmlFirmado = $firmador->firmar(
            (string) $comprobante->xml_original,
            $this->certificadoId,
            (int) $comprobante->empresa_id
        );

        $comprobante->update(['xml_firmado' => $xmlFirmado]);

        if (config('hacienda.logging.save_xml', true)) {
            $this->guardarXmlEnDisco($comprobante, 'firmado', $xmlFirmado);
        }
    }

    /**
     * Enviar comprobante firmado a Hacienda. Retorna segundos Retry-After si recibió 429, o null si fue recibido.
     */
    protected function enviarAHacienda(ComprobanteElectronicoFe $comprobante): ?int
    {
        $apiClient = new HaciendaApiClient((int) $comprobante->empresa_id);
        $firmador = new FirmaDigitalService();
        $xmlBase64 = $firmador->convertirABase64((string) $comprobante->xml_firmado);

        $empresa = $comprobante->empresa;
        $numeroIdEmisor = $empresa !== null ? (string) ($empresa->num_identificacion_dgt ?? '') : '';
        if ($numeroIdEmisor === '') {
            throw HaciendaException::parametroInvalido('La empresa emisora no tiene num_identificacion_dgt configurado.');
        }

        $emisor = [
            'tipoIdentificacion' => $empresa !== null ? (string) ($empresa->tipo_identificacion ?? '02') : '02',
            'numeroIdentificacion' => $numeroIdEmisor,
        ];

        $receptor = null;
        if ($comprobante->receptor_numero_identificacion) {
            $receptor = [
                'tipoIdentificacion' => (string) ($comprobante->receptor_tipo_identificacion ?? '01'),
                'numeroIdentificacion' => (string) $comprobante->receptor_numero_identificacion,
            ];
        }

        $response = $apiClient->enviarComprobante(
            (string) $comprobante->clave,
            $xmlBase64,
            $comprobante->fecha_emision->toIso8601String(),
            $emisor,
            $receptor
        );

        if (($response['status_code'] ?? null) === 429) {
            return max(1, (int) ($response['retry_after'] ?? 60));
        }

        if ($response['success'] ?? false) {
            $comprobante->update([
                'estado' => 'recibido',
                'fecha_envio' => Carbon::now(),
                'fecha_recibido' => Carbon::now(),
                'ultimo_error' => null,
                'metadata' => array_merge($comprobante->metadata ?? [], [
                    'hacienda_response' => $response,
                ]),
            ]);

            Log::info('Comprobante enviado exitosamente a Hacienda', [
                'comprobante_id' => $this->comprobanteId,
                'empresa_id' => $comprobante->empresa_id,
                'clave' => $comprobante->clave,
                'status_code' => $response['status_code'] ?? 202,
            ]);

            return null;
        }

        throw HaciendaException::apiCommunicationError(
            (string) ($response['error'] ?? 'Error desconocido'),
            $this->attempts()
        );
    }

    /**
     * Guardar XML en ruta relativa aislada por empresa en disco privado
     */
    protected function guardarXmlEnDisco(ComprobanteElectronicoFe $comprobante, string $tipo, string $xml): void
    {
        $disk = (string) config('hacienda.logging.xml_disk', 'private');
        $baseDir = trim((string) config('hacienda.logging.xml_path', 'hacienda'), '/');
        if (str_starts_with($baseDir, '/')) {
            $baseDir = 'hacienda';
        }

        $fecha = $comprobante->fecha_emision->format('Y-m-d');
        $relativePath = "{$baseDir}/{$comprobante->empresa_id}/{$fecha}/{$comprobante->clave}_{$tipo}.xml";

        Storage::disk($disk)->put($relativePath, $xml);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Job de envío de comprobante falló después de todos los intentos', [
            'comprobante_id' => $this->comprobanteId,
            'empresa_id' => $this->empresaId,
            'error' => $exception->getMessage(),
        ]);

        ComprobanteElectronicoFe::withoutGlobalScopes()
            ->where('id', $this->comprobanteId)
            ->update([
                'estado' => 'error',
                'ultimo_error' => 'Fallo después de ' . $this->tries . ' intentos: ' . $exception->getMessage(),
            ]);
    }
}
