<?php

declare(strict_types=1);

namespace App\Jobs\Hacienda;

use App\Models\ComprobanteRecibidoElectronico;
use App\Models\Empresa;
use App\Services\Hacienda\HaciendaApiClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Job asíncrono para transmitir MensajeReceptor v4.4 firmado a Hacienda CR (FASE 67.1 — NotTenantAware).
 */
class EnviarMensajeReceptorJob implements ShouldQueue, NotTenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;
    public int $timeout = 120;
    /** @var array<int, int> */
    public array $backoff = [60, 180, 300, 600, 1200];

    public function __construct(
        public int $comprobanteRecibidoId,
        public int $empresaId,
        public string $ambiente = 'sandbox',
    ) {
        $this->onQueue('hacienda');
    }

    public function handle(): void
    {
        $empresa = Empresa::findOrFail($this->empresaId);
        $empresa->makeCurrent();

        try {
            /** @var ComprobanteRecibidoElectronico|null $comprobante */
            $comprobante = ComprobanteRecibidoElectronico::withoutGlobalScopes()
                ->where('empresa_id', $this->empresaId)
                ->find($this->comprobanteRecibidoId);

            if ($comprobante === null) {
                return;
            }

            $xmlFirmado = (string) ($comprobante->getAttribute('xml_mensaje_receptor_firmado') ?? '');
            $consecutivoReceptor = (string) ($comprobante->getAttribute('consecutivo_receptor') ?? '');
            if ($xmlFirmado === '' || $consecutivoReceptor === '') {
                Log::warning('EnviarMensajeReceptorJob omitido: falta XML firmado o consecutivo receptor', [
                    'comprobante_recibido_id' => $this->comprobanteRecibidoId,
                    'empresa_id' => $this->empresaId,
                ]);

                return;
            }

            $cedulaReceptor = preg_replace('/\D+/', '', (string) ($empresa->num_identificacion_dgt ?? $empresa->cedula_juridica ?? '')) ?? '';
            $tipoIdReceptor = strlen($cedulaReceptor) === 10 ? '02' : '01';
            $cedulaEmisor = preg_replace('/\D+/', '', (string) $comprobante->numero_cedula_emisor) ?? '';
            $tipoIdEmisor = strlen($cedulaEmisor) === 10 ? '02' : '01';

            $client = new HaciendaApiClient($this->empresaId, $this->ambiente);
            $response = $client->enviarMensajeReceptor(
                (string) $comprobante->clave_numerica,
                base64_encode($xmlFirmado),
                now('America/Costa_Rica')->format('Y-m-d\TH:i:sP'),
                ['tipoIdentificacion' => $tipoIdEmisor, 'numeroIdentificacion' => $cedulaEmisor],
                ['tipoIdentificacion' => $tipoIdReceptor, 'numeroIdentificacion' => $cedulaReceptor],
                $consecutivoReceptor
            );

            if (($response['success'] ?? false) === true) {
                $comprobante->update([
                    'estado_hacienda' => 'Enviado',
                    'estado_validacion' => 'Enviado',
                    'fecha_respuesta_hacienda' => now(),
                ]);
            } elseif ((int) ($response['status_code'] ?? 0) === 429) {
                $this->release(max(5, (int) ($response['retry_after'] ?? 60)));
            } else {
                $comprobante->update([
                    'estado_hacienda' => 'Error',
                    'detalle_mensaje' => mb_substr((string) ($response['error'] ?? 'Error al enviar MensajeReceptor'), 0, 160),
                ]);
            }
        } finally {
            Empresa::forgetCurrent();
        }
    }
}
