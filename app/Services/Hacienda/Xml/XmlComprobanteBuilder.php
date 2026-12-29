<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml;

use App\Exceptions\HaciendaException;
use App\Models\ComprobanteElectronicoFe;
use App\Services\Hacienda\Xml\Sections\DetalleLineaSectionBuilder;
use App\Services\Hacienda\Xml\Sections\EmisorReceptorSectionBuilder;
use App\Services\Hacienda\Xml\Sections\InformacionReferenciaSectionBuilder;
use App\Services\Hacienda\Xml\Sections\ResumenFacturaSectionBuilder;
use App\Services\Hacienda\Xml\Sections\XmlNodeFactory;
use App\Services\Hacienda\Xml\Sections\XsdSchemaValidator;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\Log;

/**
 * Constructor orquestador de XML para Comprobantes Electrónicos Hacienda CR v4.4 (FASE 61.1).
 *
 * Delega la construcción de cada sección XML a builders cohesivos bajo
 * `App\Services\Hacienda\Xml\Sections\*` y valida localmente contra los 9 XSD oficiales v4.4.
 *
 * @see MH-DGT-RES-0027-2024 Anexos y Estructuras v4.4
 */
class XmlComprobanteBuilder
{
    public const string VERSION_ESQUEMA = '4.4';

    public const string NAMESPACE_FACTURA = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/facturaElectronica';
    public const string NAMESPACE_NOTA_DEBITO = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/notaDebitoElectronica';
    public const string NAMESPACE_NOTA_CREDITO = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/notaCreditoElectronica';
    public const string NAMESPACE_TIQUETE = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/tiqueteElectronico';
    public const string NAMESPACE_FACTURA_COMPRA = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/facturaElectronicaCompra';
    public const string NAMESPACE_FACTURA_EXPORTACION = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/facturaElectronicaExportacion';
    public const string NAMESPACE_RECIBO_PAGO = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/reciboElectronicoPago';

    public const string DEFAULT_PROVEEDOR_SISTEMAS = '3101000000';

    public function __construct(
        private readonly XsdSchemaValidator $xsdValidator = new XsdSchemaValidator(),
        private readonly EmisorReceptorSectionBuilder $emisorReceptorBuilder = new EmisorReceptorSectionBuilder(),
        private readonly DetalleLineaSectionBuilder $detalleLineaBuilder = new DetalleLineaSectionBuilder(),
        private readonly ResumenFacturaSectionBuilder $resumenFacturaBuilder = new ResumenFacturaSectionBuilder(),
        private readonly InformacionReferenciaSectionBuilder $referenciaBuilder = new InformacionReferenciaSectionBuilder(),
    ) {
    }

    /**
     * Construir y validar XML v4.4 desde modelo ComprobanteElectronicoFe.
     *
     * @throws HaciendaException
     */
    public function build(ComprobanteElectronicoFe $comprobante, bool $validarXsd = true): string
    {
        $comprobante->loadMissing([
            'empresa',
            'lineasDetalle.impuestos',
            'lineasDetalle.descuentos',
            'lineasDetalle.codigosComerciales',
            'lineasDetalle.detalleSurtido.impuestos',
            'mediosPago',
            'informacionReferencia',
            'otrosCargos',
        ]);

        $tipoComprobante = (string) $comprobante->tipo_documento;
        $namespaceActual = $this->obtenerNamespace($tipoComprobante);

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $doc->preserveWhiteSpace = false;

        $nodes = new XmlNodeFactory($doc, $tipoComprobante, $namespaceActual);
        $root = $this->crearElementoRaiz($doc, $tipoComprobante, $namespaceActual);

        // Orden estricto según XSD oficial Hacienda v4.4 (MH-DGT-RES-0027-2024)
        $this->emisorReceptorBuilder->appendHeader($nodes, $root, $comprobante);
        $this->emisorReceptorBuilder->appendPartiesAndSaleTerms($nodes, $root, $comprobante);
        $this->detalleLineaBuilder->append($nodes, $root, $comprobante);

        if ($tipoComprobante !== '10') {
            $this->referenciaBuilder->appendOtrosCargos($nodes, $root, $comprobante);
        }

        $this->resumenFacturaBuilder->append($nodes, $root, $comprobante);
        $this->referenciaBuilder->appendInformacionReferencia($nodes, $root, $comprobante);

        if ($tipoComprobante !== '10') {
            $this->referenciaBuilder->appendOtros($nodes, $root, $comprobante);
        }

        $doc->appendChild($root);

        if ($validarXsd) {
            $this->validarContraXsd($doc, $tipoComprobante, false);
        }

        $xml = $doc->saveXML();
        if ($xml === false) {
            throw HaciendaException::xmlGeneracionError();
        }

        Log::info('XML v4.4 generado exitosamente', [
            'tipo_documento' => $comprobante->tipo_documento,
            'clave' => $comprobante->clave,
            'version' => self::VERSION_ESQUEMA,
            'xsd_validado' => $validarXsd,
            'xml_length' => strlen($xml),
        ]);

        return $xml;
    }

    /**
     * Validar un DOMDocument contra el esquema XSD oficial de Hacienda v4.4.
     *
     * @throws HaciendaException
     */
    public function validarContraXsd(DOMDocument $doc, string $tipoDocumento, bool $requireSignature = false): void
    {
        $this->xsdValidator->validarContraXsd($doc, $tipoDocumento, $requireSignature);
    }

    /**
     * Validar una cadena XML (firmada o sin firmar) contra el XSD oficial v4.4.
     *
     * @throws HaciendaException
     */
    public function validarXmlStringContraXsd(string $xmlContent, string $tipoDocumento, bool $requireSignature = true): void
    {
        $this->xsdValidator->validarXmlStringContraXsd($xmlContent, $tipoDocumento, $requireSignature);
    }

    /**
     * Resolver la ruta absoluta del archivo XSD oficial v4.4.
     */
    public function obtenerRutaXsd(string $tipoDocumento): string
    {
        return $this->xsdValidator->obtenerRutaXsd($tipoDocumento);
    }

    protected function crearElementoRaiz(DOMDocument $doc, string $tipoComprobante, string $namespace): DOMElement
    {
        $nombreRaiz = $this->obtenerNombreRaiz($tipoComprobante);

        $root = $doc->createElementNS($namespace, $nombreRaiz);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ds', XadesEpesSigner::NS_DS);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsd', 'http://www.w3.org/2001/XMLSchema');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xades', XadesEpesSigner::NS_XADES);

        return $root;
    }

    protected function obtenerNamespace(string $tipoComprobante): string
    {
        return match ($tipoComprobante) {
            '01' => self::NAMESPACE_FACTURA,
            '02' => self::NAMESPACE_NOTA_DEBITO,
            '03' => self::NAMESPACE_NOTA_CREDITO,
            '04' => self::NAMESPACE_TIQUETE,
            '08' => self::NAMESPACE_FACTURA_COMPRA,
            '09' => self::NAMESPACE_FACTURA_EXPORTACION,
            '10' => self::NAMESPACE_RECIBO_PAGO,
            default => throw new \InvalidArgumentException("Tipo de comprobante no soportado: {$tipoComprobante}"),
        };
    }

    protected function obtenerNombreRaiz(string $tipoComprobante): string
    {
        return match ($tipoComprobante) {
            '01' => 'FacturaElectronica',
            '02' => 'NotaDebitoElectronica',
            '03' => 'NotaCreditoElectronica',
            '04' => 'TiqueteElectronico',
            '08' => 'FacturaElectronicaCompra',
            '09' => 'FacturaElectronicaExportacion',
            '10' => 'ReciboElectronicoPago',
            default => throw new \InvalidArgumentException("Tipo de comprobante no soportado: {$tipoComprobante}"),
        };
    }
}
