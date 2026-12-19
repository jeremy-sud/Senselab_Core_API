<?php

declare(strict_types=1);

namespace App\Services\Hacienda;

use App\Exceptions\BusinessException;
use App\Exceptions\HaciendaException;
use App\Models\ComprobanteElectronicoFe;
use App\Services\Hacienda\Xml\FirmaDigitalService;
use App\Services\Hacienda\Xml\XmlComprobanteBuilder;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Servicio de orquestación del flujo Hacienda CR v4.4 sobre la tabla canónica `comprobantes_electronicos_fe`.
 *
 * Consolida generación XML v4.4 (validada con XSD), firma XAdES-EPES, envío al API de recepción
 * y consulta/sincronización de estado eliminando la duplicación legacy con `hacienda_comprobantes`.
 */
class HaciendaWorkflowService
{
    public function __construct(
        protected XmlComprobanteBuilder $xmlBuilder,
        protected FirmaDigitalService $firmaService,
    ) {
    }

    /**
     * Preparar un comprobante existente para el flujo Hacienda (genera clave 506 si falta).
     *
     * @return array{comprobante: ComprobanteElectronicoFe, created: bool}
     */
    public function preparar(int $comprobanteId, ?string $tipo = null): array
    {
        $comprobante = ComprobanteElectronicoFe::with('empresa')->findOrFail($comprobanteId);

        $created = false;
        $updates = [];

        if ($tipo !== null && $tipo !== '' && $comprobante->tipo_documento !== $tipo && $comprobante->estado === 'pendiente') {
            $updates['tipo_documento'] = $tipo;
        }

        if (!$comprobante->clave) {
            $empresa = $comprobante->empresa;
            $identificacion = $empresa !== null ? (string) ($empresa->num_identificacion_dgt ?? '') : '';
            if ($identificacion === '') {
                throw HaciendaException::parametroInvalido('La empresa emisora no tiene num_identificacion_dgt configurado.');
            }

            $updates['clave'] = (new ClaveNumericaGenerator())->generar(
                $comprobante->fecha_emision ?? Carbon::now(),
                $identificacion,
                (string) $comprobante->consecutivo,
                (string) ($comprobante->situacion ?? '1')
            );
            $created = true;
        }

        if ($updates !== []) {
            $comprobante->update($updates);
            $comprobante->refresh();
        }

        return [
            'comprobante' => $comprobante,
            'created' => $created,
        ];
    }

    /**
     * Construir y validar XML v4.4 contra el esquema XSD oficial y persistirlo en `xml_original`.
     *
     * @return array{comprobante: ComprobanteElectronicoFe, xml: string}
     */
    public function generarXml(ComprobanteElectronicoFe $comprobante): array
    {
        $xml = $this->xmlBuilder->build($comprobante);
        $comprobante->update(['xml_original' => $xml]);

        return [
            'comprobante' => $comprobante->fresh() ?? $comprobante,
            'xml' => $xml,
        ];
    }

    /**
     * Firmar digitalmente con XAdES-EPES el XML generado y persistirlo en `xml_firmado`.
     */
    public function firmar(ComprobanteElectronicoFe $comprobante, int $certificadoId): ComprobanteElectronicoFe
    {
        if (!$comprobante->xml_original) {
            throw new BusinessException('El comprobante no tiene XML generado. Llame primero a generar-xml.', 422);
        }

        $xmlFirmado = $this->firmaService->firmar(
            (string) $comprobante->xml_original,
            $certificadoId,
            (int) $comprobante->empresa_id
        );

        $comprobante->update([
            'xml_firmado' => $xmlFirmado,
            'ultimo_error' => null,
        ]);

        return $comprobante->fresh() ?? $comprobante;
    }

    /**
     * Enviar el comprobante firmado al API de recepción del Ministerio de Hacienda.
     *
     * @return array{comprobante: ComprobanteElectronicoFe, respuesta: array<string, mixed>}
     */
    public function enviar(ComprobanteElectronicoFe $comprobante): array
    {
        if (!$comprobante->xml_firmado) {
            throw new BusinessException('El comprobante no está listo para envío. Debe estar firmado.', 422);
        }

        $comprobante->loadMissing('empresa');
        $empresa = $comprobante->empresa;
        $identificacionEmisor = $empresa !== null ? (string) ($empresa->num_identificacion_dgt ?? '') : '';
        if ($identificacionEmisor === '') {
            throw HaciendaException::parametroInvalido('La empresa emisora no tiene num_identificacion_dgt configurado.');
        }

        $apiClient = new HaciendaApiClient((int) $comprobante->empresa_id);

        $resultado = $apiClient->enviarComprobante(
            (string) $comprobante->clave,
            $this->firmaService->convertirABase64((string) $comprobante->xml_firmado),
            $comprobante->fecha_emision->toIso8601String(),
            [
                'tipoIdentificacion' => $empresa !== null ? (string) ($empresa->tipo_identificacion ?? '02') : '02',
                'numeroIdentificacion' => $identificacionEmisor,
            ],
            $comprobante->receptor_numero_identificacion ? [
                'tipoIdentificacion' => (string) ($comprobante->receptor_tipo_identificacion ?? '01'),
                'numeroIdentificacion' => (string) $comprobante->receptor_numero_identificacion,
            ] : null
        );

        if ($resultado['success'] ?? false) {
            $comprobante->update([
                'estado' => 'recibido',
                'fecha_envio' => Carbon::now(),
                'fecha_recibido' => Carbon::now(),
                'intentos_envio' => (int) $comprobante->intentos_envio + 1,
                'ultimo_intento' => Carbon::now(),
                'ultimo_error' => null,
            ]);
        } else {
            $comprobante->update([
                'estado' => 'error',
                'intentos_envio' => (int) $comprobante->intentos_envio + 1,
                'ultimo_intento' => Carbon::now(),
                'ultimo_error' => (string) ($resultado['error'] ?? 'Error desconocido'),
            ]);
        }

        return [
            'comprobante' => $comprobante->fresh() ?? $comprobante,
            'respuesta' => $resultado,
        ];
    }

    /**
     * Consultar el estado actual del comprobante en Hacienda y sincronizarlo en `comprobantes_electronicos_fe`.
     *
     * @return array{comprobante: ComprobanteElectronicoFe, data: array<string, mixed>}
     */
    public function consultarEstado(ComprobanteElectronicoFe $comprobante): array
    {
        $apiClient = new HaciendaApiClient((int) $comprobante->empresa_id);
        $status = $apiClient->consultarEstado((string) $comprobante->clave);

        if (!($status['success'] ?? false)) {
            throw new BusinessException((string) ($status['error'] ?? 'No se pudo obtener el estado en Hacienda'), 422);
        }

        /** @var array<string, mixed> $data */
        $data = is_array($status['data'] ?? null) ? $status['data'] : [];
        $haciendaEstado = strtolower((string) ($data['ind-estado'] ?? $data['estado'] ?? ''));

        if ($haciendaEstado !== '') {
            $nuevoEstado = match ($haciendaEstado) {
                'aceptado' => 'aceptado',
                'rechazado' => 'rechazado',
                'recibido' => 'recibido',
                'procesando' => 'procesando',
                'error' => 'error',
                default => $comprobante->estado,
            };

            $updates = [
                'estado' => $nuevoEstado,
                'consultas_estado_count' => (int) $comprobante->consultas_estado_count + 1,
            ];

            if (in_array($nuevoEstado, ['aceptado', 'rechazado', 'error'], true)) {
                $updates['fecha_respuesta'] = Carbon::now();
                if (!empty($data['respuesta-xml']) && is_string($data['respuesta-xml'])) {
                    $decoded = base64_decode($data['respuesta-xml'], true);
                    $updates['respuesta_hacienda_xml'] = $decoded !== false ? $decoded : $data['respuesta-xml'];
                }
            }

            $comprobante->update($updates);
        }

        return [
            'comprobante' => $comprobante->fresh() ?? $comprobante,
            'data' => $data,
        ];
    }

    /**
     * Obtener estadísticas de comprobantes del tenant actual.
     *
     * @return array<string, int>
     */
    public function estadisticas(): array
    {
        return [
            'total' => ComprobanteElectronicoFe::count(),
            'pendiente' => ComprobanteElectronicoFe::where('estado', 'pendiente')->count(),
            'enviando' => ComprobanteElectronicoFe::where('estado', 'enviando')->count(),
            'recibido' => ComprobanteElectronicoFe::where('estado', 'recibido')->count(),
            'procesando' => ComprobanteElectronicoFe::where('estado', 'procesando')->count(),
            'aceptado' => ComprobanteElectronicoFe::where('estado', 'aceptado')->count(),
            'rechazado' => ComprobanteElectronicoFe::where('estado', 'rechazado')->count(),
            'error' => ComprobanteElectronicoFe::where('estado', 'error')->count(),
        ];
    }

    /**
     * Listar comprobantes del tenant actual con filtros y paginación.
     *
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, ComprobanteElectronicoFe>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ComprobanteElectronicoFe::with('empresa');

        if (!empty($filtros['estado'])) {
            $query->where('estado', (string) $filtros['estado']);
        }

        if (!empty($filtros['tipo'])) {
            $query->where('tipo_documento', (string) $filtros['tipo']);
        }

        if (!empty($filtros['clave'])) {
            $query->where('clave', (string) $filtros['clave']);
        }

        return $query->orderByDesc('fecha_emision')->paginate(min(max($perPage, 1), 100));
    }

    /**
     * Obtener un comprobante del tenant actual por ID.
     */
    public function obtener(int $id): ComprobanteElectronicoFe
    {
        return ComprobanteElectronicoFe::with('empresa')->findOrFail($id);
    }
}
