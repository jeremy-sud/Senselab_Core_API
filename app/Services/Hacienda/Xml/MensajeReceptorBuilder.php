<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml;

use App\Exceptions\BusinessException;
use App\Exceptions\HaciendaException;
use App\Models\ComprobanteRecibidoElectronico;
use App\Models\Empresa;
use App\Services\Hacienda\Xml\Sections\XsdSchemaValidator;
use App\Support\Money\BcMath;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DOMDocument;

/**
 * Constructor XML oficial de MensajeReceptor DGT Costa Rica v4.4 (FASE 67.1 — B-01).
 *
 * Genera documentos XML conformes a `MensajeReceptor_V4.4.xsd` para:
 * - Código `1` → Tipo `05` (Confirmación de Aceptación Total)
 * - Código `2` → Tipo `06` (Confirmación de Aceptación Parcial)
 * - Código `3` → Tipo `07` (Confirmación de Rechazo)
 */
class MensajeReceptorBuilder
{
    public const string NAMESPACE_V44 = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/mensajeReceptor';

    public const int CODIGO_ACEPTADO = 1;
    public const int CODIGO_ACEPTADO_PARCIAL = 2;
    public const int CODIGO_RECHAZADO = 3;

    public function __construct(
        private readonly XsdSchemaValidator $xsdValidator = new XsdSchemaValidator(),
    ) {
    }

    /**
     * Construye y valida contra `MensajeReceptor_V4.4.xsd` el XML de MensajeReceptor.
     *
     * @param array<string, mixed> $opciones
     *
     * @throws BusinessException|HaciendaException
     */
    public function build(
        ComprobanteRecibidoElectronico $comprobante,
        Empresa $receptor,
        int $codigoMensaje,
        string $consecutivoReceptor,
        array $opciones = [],
    ): string {
        if (! in_array($codigoMensaje, [self::CODIGO_ACEPTADO, self::CODIGO_ACEPTADO_PARCIAL, self::CODIGO_RECHAZADO], true)) {
            throw BusinessException::withCode(
                "Código de mensaje receptor inválido: {$codigoMensaje}. Valores permitidos: 1 (Aceptado), 2 (Parcial), 3 (Rechazado).",
                'MENSAJE_RECEPTOR_INVALID_CODE',
                422
            );
        }

        $clave = preg_replace('/\D+/', '', (string) $comprobante->clave_numerica) ?? '';
        if (strlen($clave) !== 50) {
            throw BusinessException::withCode(
                'La clave numérica del comprobante recibido debe tener exactamente 50 dígitos para emitir MensajeReceptor.',
                'MENSAJE_RECEPTOR_INVALID_CLAVE',
                422
            );
        }

        $consecutivo = preg_replace('/\D+/', '', $consecutivoReceptor) ?? '';
        if (strlen($consecutivo) !== 20) {
            throw BusinessException::withCode(
                'El NumeroConsecutivoReceptor debe tener exactamente 20 dígitos.',
                'MENSAJE_RECEPTOR_INVALID_CONSECUTIVO',
                422
            );
        }

        $cedulaEmisor = trim((string) $comprobante->numero_cedula_emisor);
        if ($cedulaEmisor === '' || strlen($cedulaEmisor) > 20) {
            throw BusinessException::withCode(
                'NumeroCedulaEmisor es obligatorio y no debe exceder 20 caracteres.',
                'MENSAJE_RECEPTOR_INVALID_EMISOR',
                422
            );
        }

        $cedulaReceptor = preg_replace('/\D+/', '', (string) ($receptor->num_identificacion_dgt ?? $receptor->cedula_juridica ?? '')) ?? '';
        if (preg_match('/^\d{9,12}$/', $cedulaReceptor) !== 1) {
            throw BusinessException::withCode(
                'La empresa receptora debe tener una cédula DGT numérica de 9 a 12 dígitos.',
                'MENSAJE_RECEPTOR_INVALID_RECEPTOR',
                422
            );
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;

        $root = $doc->createElementNS(self::NAMESPACE_V44, 'MensajeReceptor');
        $doc->appendChild($root);

        $fechaEmision = isset($opciones['fecha_emision_doc']) && $opciones['fecha_emision_doc'] instanceof CarbonInterface
            ? $opciones['fecha_emision_doc']->copy()->setTimezone('America/Costa_Rica')
            : Carbon::now('America/Costa_Rica');

        $this->appendText($doc, $root, 'Clave', $clave);
        $this->appendText($doc, $root, 'NumeroCedulaEmisor', $cedulaEmisor);
        $this->appendText($doc, $root, 'FechaEmisionDoc', $fechaEmision->format('Y-m-d\TH:i:sP'));
        $this->appendText($doc, $root, 'Mensaje', (string) $codigoMensaje);

        $detalle = trim((string) ($opciones['detalle_mensaje'] ?? $comprobante->detalle_mensaje ?? ''));
        if ($detalle !== '') {
            $this->appendText($doc, $root, 'DetalleMensaje', mb_substr($detalle, 0, 160));
        }

        $montoImpuesto = BcMath::decimal($comprobante->monto_impuesto ?? 0, 5);
        if (bccomp($montoImpuesto, '0.00000', 5) > 0) {
            $this->appendText($doc, $root, 'MontoTotalImpuesto', $montoImpuesto);
        }

        $codigoActividad = trim((string) ($opciones['codigo_actividad'] ?? $comprobante->getAttribute('codigo_actividad_receptor') ?? $receptor->codigo_actividad_economica ?? ''));
        if ($codigoActividad !== '') {
            $this->appendText($doc, $root, 'CodigoActividad', mb_substr($codigoActividad, 0, 6));
        }

        $condicionImpuesto = trim((string) ($opciones['condicion_impuesto'] ?? $comprobante->condicion_impuesto ?? ''));
        if ($codigoMensaje !== self::CODIGO_RECHAZADO && in_array($condicionImpuesto, ['01', '02', '03', '04', '05'], true)) {
            $this->appendText($doc, $root, 'CondicionImpuesto', $condicionImpuesto);
        }

        $montoImpuestoAcreditar = $opciones['monto_impuesto_acreditar'] ?? $comprobante->monto_impuesto_acreditable;
        if ($codigoMensaje !== self::CODIGO_RECHAZADO && $montoImpuestoAcreditar !== null) {
            $this->appendText($doc, $root, 'MontoTotalImpuestoAcreditar', BcMath::decimal($montoImpuestoAcreditar, 5));
        }

        $montoGastoAplicable = $opciones['monto_gasto_aplicable'] ?? $comprobante->getAttribute('monto_total_gasto_aplicable');
        if ($codigoMensaje !== self::CODIGO_RECHAZADO && $montoGastoAplicable !== null) {
            $this->appendText($doc, $root, 'MontoTotalDeGastoAplicable', BcMath::decimal($montoGastoAplicable, 5));
        }

        $totalFactura = BcMath::decimal($comprobante->monto_total ?? 0, 5);
        $this->appendText($doc, $root, 'TotalFactura', $totalFactura);
        $this->appendText($doc, $root, 'NumeroCedulaReceptor', $cedulaReceptor);
        $this->appendText($doc, $root, 'NumeroConsecutivoReceptor', $consecutivo);

        // Validación obligatoria contra el XSD oficial DGT v4.4 pre-firma
        $this->xsdValidator->validarContraXsd($doc, 'mensaje_receptor', false);

        $xml = $doc->saveXML();
        if (! is_string($xml) || $xml === '') {
            throw HaciendaException::xmlParseError();
        }

        return $xml;
    }

    /**
     * Calcula la fecha límite legal DGT Costa Rica: 8° día hábil del mes siguiente a la emisión.
     */
    public static function calcularFechaLimiteAceptacion(CarbonInterface $fechaEmision): Carbon
    {
        $cursor = Carbon::parse($fechaEmision->toDateString(), 'America/Costa_Rica')
            ->addMonthNoOverflow()
            ->startOfMonth();

        $businessDays = 0;
        while ($businessDays < 8) {
            if (! $cursor->isWeekend()) {
                $businessDays++;
                if ($businessDays === 8) {
                    break;
                }
            }
            $cursor->addDay();
        }

        return $cursor;
    }

    /**
     * Resuelve el tipo de documento DGT asociado al código de mensaje receptor (`05`, `06`, `07`).
     */
    public static function resolverTipoDocumento(int $codigoMensaje): string
    {
        return match ($codigoMensaje) {
            self::CODIGO_ACEPTADO => '05',
            self::CODIGO_ACEPTADO_PARCIAL => '06',
            self::CODIGO_RECHAZADO => '07',
            default => throw new \InvalidArgumentException("Código de mensaje receptor no soportado: {$codigoMensaje}"),
        };
    }

    /**
     * Genera un NumeroConsecutivoReceptor válido de 20 dígitos (sucursal 3 + terminal 5 + tipo 2 + secuencia 10).
     */
    public static function generarConsecutivoReceptor(
        int $codigoMensaje,
        int $secuencia,
        string $sucursal = '001',
        string $terminal = '00001',
    ): string {
        $tipo = self::resolverTipoDocumento($codigoMensaje);
        $suc = str_pad(preg_replace('/\D+/', '', $sucursal) ?: '1', 3, '0', STR_PAD_LEFT);
        $term = str_pad(preg_replace('/\D+/', '', $terminal) ?: '1', 5, '0', STR_PAD_LEFT);
        $seq = str_pad((string) max(1, $secuencia), 10, '0', STR_PAD_LEFT);

        return substr($suc, -3) . substr($term, -5) . $tipo . substr($seq, -10);
    }

    private function appendText(DOMDocument $doc, \DOMElement $parent, string $name, string $value): void
    {
        $el = $doc->createElementNS(self::NAMESPACE_V44, $name);
        $el->appendChild($doc->createTextNode($value));
        $parent->appendChild($el);
    }
}
