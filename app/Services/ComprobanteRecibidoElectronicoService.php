<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Jobs\Hacienda\EnviarMensajeReceptorJob;
use App\Models\ComprobanteRecibidoElectronico;
use App\Models\Empresa;
use App\Models\FeCertificadoDigital;
use App\Services\Hacienda\Xml\FirmaDigitalService;
use App\Services\Hacienda\Xml\MensajeReceptorBuilder;
use App\Services\Hacienda\Xml\Sections\XsdSchemaValidator;
use Carbon\Carbon;
use DOMDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

/** @extends BaseService<ComprobanteRecibidoElectronico> */
class ComprobanteRecibidoElectronicoService extends BaseService
{
    protected string $modelClass = ComprobanteRecibidoElectronico::class;

    protected array $defaultRelations = ['proveedor', 'entradaInventario', 'usuarioConfirmacion'];

    protected string $defaultOrderBy = 'creado_en';
    protected string $defaultOrderDirection = 'desc';

    private readonly MensajeReceptorBuilder $mensajeReceptorBuilder;
    private readonly FirmaDigitalService $firmaDigitalService;
    private readonly XsdSchemaValidator $xsdValidator;

    public function __construct(
        ?MensajeReceptorBuilder $mensajeReceptorBuilder = null,
        ?FirmaDigitalService $firmaDigitalService = null,
        ?XsdSchemaValidator $xsdValidator = null,
    ) {
        $this->xsdValidator = $xsdValidator ?? new XsdSchemaValidator();
        $this->mensajeReceptorBuilder = $mensajeReceptorBuilder ?? new MensajeReceptorBuilder($this->xsdValidator);
        $this->firmaDigitalService = $firmaDigitalService ?? new FirmaDigitalService();
    }

    /**
     * @param Builder<ComprobanteRecibidoElectronico> $query
     * @param array<string, mixed> $filtros
     */
    protected function applyFilters(Builder $query, array $filtros): void
    {
        if (!empty($filtros['empresa_id'])) {
            $query->where('empresa_id', $filtros['empresa_id']);
        }
    }

    /**
     * Asigna valores por defecto para comprobante nuevo (incluye plazo legal DGT 8 días hábiles).
     *
     * @param array<string, mixed> $data
     */
    protected function beforeCreate(array &$data): void
    {
        $data['moneda'] = $data['moneda'] ?? 'CRC';
        $data['estado_validacion'] = $data['estado_validacion'] ?? 'Recibido';
        $data['estado_hacienda'] = $data['estado_hacienda'] ?? 'Pendiente';
        $data['confirmado_usuario'] = $data['confirmado_usuario'] ?? ComprobanteRecibidoElectronico::ESTADO_PENDIENTE;

        if (empty($data['fecha_limite_aceptacion']) && !empty($data['fecha_emision'])) {
            $data['fecha_limite_aceptacion'] = MensajeReceptorBuilder::calcularFechaLimiteAceptacion(
                Carbon::parse((string) $data['fecha_emision'])
            )->toDateString();
        }
    }

    /**
     * No permite modificar comprobantes confirmados.
     *
     * @param ComprobanteRecibidoElectronico $model
     * @param array<string, mixed> $data
     */
    protected function beforeUpdate(Model $model, array &$data): void
    {
        /** @var ComprobanteRecibidoElectronico $model */
        if ((int) $model->getAttribute('confirmado_usuario') === ComprobanteRecibidoElectronico::ESTADO_ACEPTADO) {
            throw new BusinessException('No se puede modificar un comprobante confirmado');
        }
    }

    /**
     * No permite eliminar comprobantes confirmados; aplica soft delete fiscal (HasCustomSoftDeletes).
     */
    public function eliminar(Model $model): bool
    {
        /** @var ComprobanteRecibidoElectronico $model */
        if ((int) $model->getAttribute('confirmado_usuario') === ComprobanteRecibidoElectronico::ESTADO_ACEPTADO) {
            throw new BusinessException('No se puede eliminar un comprobante confirmado');
        }

        $model->delete();

        return true;
    }

    /**
     * Obtiene un comprobante por empresa e ID.
     */
    public function obtenerPorEmpresa(int $empresaId, int $id): ComprobanteRecibidoElectronico
    {
        /** @var ComprobanteRecibidoElectronico */
        return ComprobanteRecibidoElectronico::where('empresa_id', $empresaId)
            ->with($this->getRelationsForDetail())
            ->findOrFail($id);
    }

    public function confirmar(ComprobanteRecibidoElectronico $comprobante, int $usuarioId): ComprobanteRecibidoElectronico
    {
        if ((int) $comprobante->getAttribute('confirmado_usuario') === ComprobanteRecibidoElectronico::ESTADO_ACEPTADO) {
            throw new BusinessException('El comprobante ya fue confirmado');
        }

        $comprobante->update([
            'confirmado_usuario' => ComprobanteRecibidoElectronico::ESTADO_ACEPTADO,
            'estado_validacion' => 'Aceptado',
            'fecha_confirmacion_usuario' => now(),
            'usuario_confirmacion_id' => $usuarioId,
        ]);

        /** @var ComprobanteRecibidoElectronico */
        return $comprobante->fresh(['proveedor', 'usuarioConfirmacion']);
    }

    public function rechazar(ComprobanteRecibidoElectronico $comprobante, int $usuarioId): ComprobanteRecibidoElectronico
    {
        $comprobante->update([
            'confirmado_usuario' => ComprobanteRecibidoElectronico::ESTADO_RECHAZADO,
            'estado_validacion' => 'Rechazado',
            'fecha_confirmacion_usuario' => now(),
            'usuario_confirmacion_id' => $usuarioId,
        ]);

        /** @var ComprobanteRecibidoElectronico */
        return $comprobante->fresh(['proveedor', 'usuarioConfirmacion']);
    }

    /**
     * Construye, valida contra `MensajeReceptor_V4.4.xsd`, firma con XAdES-EPES (si hay certificado)
     * y opcionalmente encola la transmisión del MensajeReceptor (05/06/07) a Hacienda CR (FASE 67.1).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function emitirMensajeReceptor(
        ComprobanteRecibidoElectronico $comprobante,
        int $usuarioId,
        array $payload
    ): array {
        /** @var Empresa $empresa */
        $empresa = Empresa::findOrFail((int) $comprobante->empresa_id);

        $codigoMensaje = (int) $payload['codigo_mensaje'];
        $tipoDocumento = MensajeReceptorBuilder::resolverTipoDocumento($codigoMensaje);

        $consecutivoInput = isset($payload['consecutivo_receptor']) ? (string) $payload['consecutivo_receptor'] : '';
        $consecutivoExistente = (string) ($comprobante->getAttribute('consecutivo_receptor') ?? '');
        $consecutivoReceptor = preg_match('/^\d{20}$/', $consecutivoInput) === 1
            ? $consecutivoInput
            : (preg_match('/^\d{20}$/', $consecutivoExistente) === 1
                ? $consecutivoExistente
                : MensajeReceptorBuilder::generarConsecutivoReceptor($codigoMensaje, (int) $comprobante->id));

        $xmlSinFirma = $this->mensajeReceptorBuilder->build(
            $comprobante,
            $empresa,
            $codigoMensaje,
            $consecutivoReceptor,
            $payload
        );

        $certificado = $this->resolverCertificadoActivo(
            (int) $empresa->id,
            isset($payload['certificado_id']) ? (int) $payload['certificado_id'] : null
        );

        $enviarAHacienda = (bool) ($payload['enviar_a_hacienda'] ?? false);
        $xmlFirmado = null;

        if ($certificado !== null) {
            $xmlFirmado = $this->firmaDigitalService->firmar($xmlSinFirma, (int) $certificado->id, (int) $empresa->id);
            $signedDoc = new DOMDocument('1.0', 'UTF-8');
            $signedDoc->preserveWhiteSpace = true;
            if ($signedDoc->loadXML($xmlFirmado, LIBXML_NONET)) {
                $this->xsdValidator->validarContraXsd($signedDoc, 'mensaje_receptor', true);
            }
        } elseif ($enviarAHacienda) {
            throw BusinessException::withCode(
                'No existe un certificado digital FE activo y válido para firmar el MensajeReceptor antes de enviarlo a Hacienda.',
                'MENSAJE_RECEPTOR_NO_CERTIFICATE',
                422
            );
        }

        $estadoConfirmacion = match ($codigoMensaje) {
            MensajeReceptorBuilder::CODIGO_ACEPTADO => ComprobanteRecibidoElectronico::ESTADO_ACEPTADO,
            MensajeReceptorBuilder::CODIGO_ACEPTADO_PARCIAL => ComprobanteRecibidoElectronico::ESTADO_ACEPTADO_PARCIAL,
            default => ComprobanteRecibidoElectronico::ESTADO_RECHAZADO,
        };

        $estadoValidacion = match ($codigoMensaje) {
            MensajeReceptorBuilder::CODIGO_ACEPTADO => 'Aceptado',
            MensajeReceptorBuilder::CODIGO_ACEPTADO_PARCIAL => 'Aceptado Parcial',
            default => 'Rechazado',
        };

        $fechaLimite = $comprobante->getAttribute('fecha_limite_aceptacion');
        $fechaEmisionRaw = $comprobante->getAttribute('fecha_emision');
        if ($fechaLimite === null && $fechaEmisionRaw instanceof \Carbon\CarbonInterface) {
            $fechaLimite = MensajeReceptorBuilder::calcularFechaLimiteAceptacion($fechaEmisionRaw)->toDateString();
        }

        $comprobante->update([
            'tipo_mensaje_receptor' => $tipoDocumento,
            'consecutivo_receptor' => $consecutivoReceptor,
            'codigo_actividad_receptor' => $payload['codigo_actividad'] ?? $comprobante->getAttribute('codigo_actividad_receptor'),
            'condicion_impuesto' => $payload['condicion_impuesto'] ?? $comprobante->condicion_impuesto,
            'monto_impuesto_acreditable' => $payload['monto_impuesto_acreditar'] ?? $comprobante->monto_impuesto_acreditable,
            'monto_total_gasto_aplicable' => $payload['monto_gasto_aplicable'] ?? $comprobante->getAttribute('monto_total_gasto_aplicable'),
            'detalle_mensaje' => $payload['detalle_mensaje'] ?? $comprobante->detalle_mensaje,
            'xml_mensaje_receptor' => $xmlSinFirma,
            'xml_mensaje_receptor_firmado' => $xmlFirmado,
            'confirmado_usuario' => $estadoConfirmacion,
            'fecha_confirmacion_usuario' => now(),
            'usuario_confirmacion_id' => $usuarioId,
            'estado_validacion' => $estadoValidacion,
            'estado_hacienda' => $enviarAHacienda ? 'Encolado' : ($xmlFirmado !== null ? 'Firmado' : 'Generado'),
            'fecha_limite_aceptacion' => $fechaLimite,
        ]);

        $encolado = false;
        if ($enviarAHacienda && $xmlFirmado !== null) {
            $ambiente = (string) ($certificado->ambiente ?? config('hacienda.environment', 'sandbox'));
            EnviarMensajeReceptorJob::dispatch((int) $comprobante->id, (int) $empresa->id, $ambiente);
            $encolado = true;
        }

        /** @var ComprobanteRecibidoElectronico $fresh */
        $fresh = $comprobante->fresh(['proveedor', 'usuarioConfirmacion']);

        return [
            'comprobante' => $fresh,
            'tipo_documento' => $tipoDocumento,
            'consecutivo_receptor' => $consecutivoReceptor,
            'firmado' => $xmlFirmado !== null,
            'encolado' => $encolado,
            'xml_validado_xsd' => true,
        ];
    }

    /**
     * @return LengthAwarePaginator<int, ComprobanteRecibidoElectronico>
     */
    public function porProveedor(int $empresaId, int $proveedorId): LengthAwarePaginator
    {
        return ComprobanteRecibidoElectronico::where('empresa_id', $empresaId)
            ->where('proveedor_id', $proveedorId)
            ->with(['proveedor', 'entradaInventario'])
            ->orderByDesc('fecha_emision')
            ->paginate(15);
    }

    /**
     * @return Collection<int, ComprobanteRecibidoElectronico>
     */
    public function pendientes(int $empresaId): Collection
    {
        /** @var Collection<int, ComprobanteRecibidoElectronico> */
        return ComprobanteRecibidoElectronico::where('empresa_id', $empresaId)
            ->where('confirmado_usuario', ComprobanteRecibidoElectronico::ESTADO_PENDIENTE)
            ->with(['proveedor'])
            ->orderBy('creado_en')
            ->get();
    }

    /**
     * @return \Illuminate\Support\Collection<int, mixed>
     */
    public function resumenPorEstadoHacienda(int $empresaId): \Illuminate\Support\Collection
    {
        return ComprobanteRecibidoElectronico::where('empresa_id', $empresaId)
            ->selectRaw('estado_validacion, COUNT(*) as total_comprobantes, COALESCE(SUM(monto_total), 0) as monto_total')
            ->groupBy('estado_validacion')
            ->get();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function actualizarRespuestaHacienda(ComprobanteRecibidoElectronico $comprobante, array $data): ComprobanteRecibidoElectronico
    {
        $comprobante->update([
            'xml_respuesta_hacienda' => $data['xml_respuesta_hacienda'],
            'estado_hacienda' => $data['estado_hacienda'],
            'mensaje_hacienda' => $data['mensaje_hacienda'],
            'fecha_respuesta_hacienda' => now(),
        ]);

        return $comprobante;
    }

    private function resolverCertificadoActivo(int $empresaId, ?int $certificadoId): ?FeCertificadoDigital
    {
        $query = FeCertificadoDigital::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->activos()
            ->validos();

        if ($certificadoId !== null) {
            return $query->where('id', $certificadoId)->first();
        }

        return $query->orderByDesc('fecha_vencimiento')->first();
    }
}
