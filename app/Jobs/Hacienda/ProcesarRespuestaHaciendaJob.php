<?php

declare(strict_types=1);

namespace App\Jobs\Hacienda;

use App\Events\ComprobanteAceptadoEvent;
use App\Events\ComprobanteRechazadoEvent;
use App\Events\FacturaEmitidaEvent;
use App\Models\OutboxEvent;
use App\Services\Outbox\OutboxService;
use App\Models\ComprobanteElectronicoFe;
use App\Models\Empresa;
use App\Models\Notificacion;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job para procesar respuesta final de Hacienda CR v4.4
 *
 * Realiza:
 * 1. Parsea MensajeHacienda XML de forma segura (LIBXML_NONET | LIBXML_NOCDATA)
 * 2. Actualiza detalles y sincroniza Venta asociada (estado_hacienda)
 * 3. Almacena XML de respuesta en disco privado aislado por empresa
 * 4. Emite FacturaEmitidaEvent (aceptado) o crea Notificacion en BD para administradores (rechazado/error)
 */
class ProcesarRespuestaHaciendaJob implements ShouldQueue, NotTenantAware
{
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 2;

    public int $timeout = 60;

    /** @var array<int, int> */
    public array $backoff = [15, 60, 180];

    protected int $comprobanteId;

    /** @var array<string, mixed> */
    protected array $respuestaData;

    protected ?int $empresaId;

    /**
     * @param array<string, mixed> $respuestaData
     */
    public function __construct(int $comprobanteId, array $respuestaData = [], ?int $empresaId = null)
    {
        $this->comprobanteId = $comprobanteId;
        $this->respuestaData = $respuestaData;
        $this->empresaId = $empresaId;
        $this->onQueue('hacienda');
    }

    public function handle(): void
    {
        $resolvedEmpresaId = $this->resolverEmpresaId();
        if ($resolvedEmpresaId === null) {
            Log::warning('ProcesarRespuestaHaciendaJob: comprobante no encontrado', [
                'comprobante_id' => $this->comprobanteId,
            ]);
            return;
        }

        $empresa = Empresa::find($resolvedEmpresaId);
        $empresa?->makeCurrent();

        try {
            $comprobante = ComprobanteElectronicoFe::withoutGlobalScopes()
                ->with(['empresa', 'venta'])
                ->where('id', $this->comprobanteId)
                ->where('empresa_id', $resolvedEmpresaId)
                ->firstOrFail();

            Log::info('Procesando respuesta de Hacienda', [
                'comprobante_id' => $this->comprobanteId,
                'empresa_id' => $resolvedEmpresaId,
                'estado' => $comprobante->estado,
            ]);

            $xmlRespuesta = $this->resolverXmlRespuesta($comprobante);
            $this->procesarRespuesta($comprobante, $xmlRespuesta);
            $this->guardarXmlRespuesta($comprobante, $xmlRespuesta);
            $this->sincronizarVenta($comprobante);
            $this->despacharEventosYNotificaciones($comprobante);

            Log::info('Respuesta de Hacienda procesada exitosamente', [
                'comprobante_id' => $this->comprobanteId,
                'estado_final' => $comprobante->estado,
            ]);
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

    protected function resolverXmlRespuesta(ComprobanteElectronicoFe $comprobante): ?string
    {
        if (!empty($comprobante->respuesta_hacienda_xml)) {
            return (string) $comprobante->respuesta_hacienda_xml;
        }

        if (!empty($this->respuestaData['respuesta-xml']) && is_string($this->respuestaData['respuesta-xml'])) {
            $decoded = base64_decode($this->respuestaData['respuesta-xml'], true);
            return $decoded !== false ? $decoded : $this->respuestaData['respuesta-xml'];
        }

        if (!empty($this->respuestaData['xml_respuesta']) && is_string($this->respuestaData['xml_respuesta'])) {
            return $this->respuestaData['xml_respuesta'];
        }

        return null;
    }

    protected function procesarRespuesta(ComprobanteElectronicoFe $comprobante, ?string $xmlRespuesta): void
    {
        $estado = strtolower((string) ($this->respuestaData['ind-estado'] ?? $this->respuestaData['estado'] ?? $comprobante->estado));
        $mensaje = (string) ($this->respuestaData['mensaje'] ?? $comprobante->mensaje_hacienda ?? '');
        $codigo = (string) ($this->respuestaData['codigo'] ?? $comprobante->codigo_respuesta_hacienda ?? '');

        $detalles = is_array($this->respuestaData['detalles'] ?? null) ? $this->respuestaData['detalles'] : [];

        if ($xmlRespuesta !== null && $xmlRespuesta !== '') {
            $detallesXml = $this->parsearXmlRespuesta($xmlRespuesta);
            $detalles = array_merge($detalles, $detallesXml);

            if ($mensaje === '' && !empty($detallesXml['detalle_mensaje'])) {
                $mensaje = (string) $detallesXml['detalle_mensaje'];
            }
            if ($codigo === '' && !empty($detallesXml['mensaje_detallado'])) {
                $codigo = (string) $detallesXml['mensaje_detallado'];
            }
        }

        $metadata = $comprobante->metadata ?? [];
        $metadata['respuesta_hacienda'] = [
            'estado' => $estado,
            'mensaje' => $mensaje,
            'codigo' => $codigo,
            'detalles' => $detalles,
            'fecha_procesamiento' => Carbon::now()->toIso8601String(),
        ];

        $updates = ['metadata' => $metadata];
        if ($mensaje !== '' && !$comprobante->mensaje_hacienda) {
            $updates['mensaje_hacienda'] = $mensaje;
        }
        if ($codigo !== '' && !$comprobante->codigo_respuesta_hacienda) {
            $updates['codigo_respuesta_hacienda'] = $codigo;
        }
        if ($xmlRespuesta !== null && !$comprobante->respuesta_hacienda_xml) {
            $updates['respuesta_hacienda_xml'] = $xmlRespuesta;
        }

        $comprobante->update($updates);
    }

    /**
     * Parsear XML de respuesta de Hacienda (MensajeHacienda) con prevención XXE (LIBXML_NONET)
     *
     * @return array<string, mixed>
     */
    protected function parsearXmlRespuesta(string $xmlRespuesta): array
    {
        $detalles = [];

        $previousUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $xml = simplexml_load_string($xmlRespuesta, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if ($xml === false) {
                return $detalles;
            }

            if (isset($xml->Mensaje)) {
                $detalles['mensaje_detallado'] = (string) $xml->Mensaje;
            }
            if (isset($xml->DetalleMensaje)) {
                $detalles['detalle_mensaje'] = (string) $xml->DetalleMensaje;
            }
            if (isset($xml->Clave)) {
                $detalles['clave_confirmada'] = (string) $xml->Clave;
            }
            if (isset($xml->Fecha)) {
                $detalles['fecha_respuesta_hacienda'] = (string) $xml->Fecha;
            }
        } catch (\Throwable $e) {
            Log::warning('Error al parsear XML de respuesta Hacienda', [
                'comprobante_id' => $this->comprobanteId,
                'error' => $e->getMessage(),
            ]);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseErrors);
        }

        return $detalles;
    }

    /**
     * Guardar XML de respuesta en ruta relativa aislada por empresa en disco privado
     */
    protected function guardarXmlRespuesta(ComprobanteElectronicoFe $comprobante, ?string $xmlRespuesta): void
    {
        if (!config('hacienda.logging.save_xml', true) || !$xmlRespuesta) {
            return;
        }

        $disk = (string) config('hacienda.logging.xml_disk', 'private');
        $baseDir = trim((string) config('hacienda.logging.xml_path', 'hacienda'), '/');
        if (str_starts_with($baseDir, '/')) {
            $baseDir = 'hacienda';
        }

        $fecha = $comprobante->fecha_emision->format('Y-m-d');
        $relativePath = "{$baseDir}/{$comprobante->empresa_id}/{$fecha}/{$comprobante->clave}_respuesta.xml";

        Storage::disk($disk)->put($relativePath, $xmlRespuesta);
    }

    /**
     * Sincronizar estado_hacienda de la Venta ERP vinculada
     */
    protected function sincronizarVenta(ComprobanteElectronicoFe $comprobante): void
    {
        if ($comprobante->venta !== null) {
            $comprobante->venta->update([
                'estado_hacienda' => $comprobante->estado,
            ]);
        }
    }

    /**
     * Emitir eventos de dominio y notificaciones persistentes reales (sin placeholders)
     */
    protected function despacharEventosYNotificaciones(ComprobanteElectronicoFe $comprobante): void
    {
        $empresaId = (int) $comprobante->empresa_id;
        $payload = [
            'comprobante_id' => $comprobante->id,
            'clave' => $comprobante->clave,
            'tipo_documento' => $comprobante->tipo_documento,
            'estado' => $comprobante->estado,
            'venta_id' => $comprobante->venta_id,
            'total_comprobante' => (string) $comprobante->total_comprobante,
        ];

        if ($comprobante->estado === 'aceptado') {
            $outbox = app(OutboxService::class);
            $outbox->record($empresaId, 'factura.emitida', $payload, 'comprobante_fe', $comprobante->id, OutboxEvent::CHANNEL_WEBHOOK);
            $outbox->record($empresaId, 'comprobante.aceptado', $payload, 'comprobante_fe', $comprobante->id, OutboxEvent::CHANNEL_WEBHOOK);
            FacturaEmitidaEvent::dispatch($empresaId, $payload, true);
            ComprobanteAceptadoEvent::dispatch($empresaId, $payload, true);

            return;
        }

        if ($comprobante->estado === 'rechazado') {
            $rejectedPayload = array_merge($payload, [
                'mensaje_hacienda' => (string) ($comprobante->mensaje_hacienda ?? ''),
            ]);
            app(OutboxService::class)->record(
                $empresaId,
                'comprobante.rechazado',
                $rejectedPayload,
                'comprobante_fe',
                $comprobante->id,
                OutboxEvent::CHANNEL_WEBHOOK
            );
            ComprobanteRechazadoEvent::dispatch($empresaId, $rejectedPayload, true);
        }

        if (in_array($comprobante->estado, ['rechazado', 'error'], true)) {
            $titulo = $comprobante->estado === 'rechazado'
                ? "Comprobante {$comprobante->consecutivo} rechazado por Hacienda"
                : "Error en comprobante {$comprobante->consecutivo}";
            $mensaje = (string) ($comprobante->mensaje_hacienda ?: $comprobante->ultimo_error ?: 'Revise el detalle de la respuesta de Hacienda.');

            $usuarios = Usuario::withoutGlobalScopes()
                ->where('empresa_id', $comprobante->empresa_id)
                ->where('activo', true)
                ->limit(10)
                ->get(['id']);

            foreach ($usuarios as $usuario) {
                Notificacion::createForTenant((int) $comprobante->empresa_id, [
                    'usuario_id' => $usuario->id,
                    'tipo' => Notificacion::TIPO_ERROR,
                    'titulo' => $titulo,
                    'mensaje' => mb_substr($mensaje, 0, 500),
                    'datos' => [
                        'comprobante_id' => $comprobante->id,
                        'clave' => $comprobante->clave,
                        'estado' => $comprobante->estado,
                    ],
                    'url' => "/facturacion/comprobantes/{$comprobante->id}",
                    'prioridad' => Notificacion::PRIORIDAD_URGENTE,
                    'leida' => false,
                ]);
            }
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Job de procesamiento de respuesta falló', [
            'comprobante_id' => $this->comprobanteId,
            'empresa_id' => $this->empresaId,
            'error' => $exception->getMessage(),
        ]);
    }
}
