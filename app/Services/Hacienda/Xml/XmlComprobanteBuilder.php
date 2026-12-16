<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml;

use App\Exceptions\HaciendaException;
use App\Models\ComprobanteElectronicoFe;
use App\Models\FeLineaDetalle;
use App\Models\FeLineaImpuesto;
use App\Models\FeSurtidoImpuesto;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\Log;

/**
 * Constructor de XML para Comprobantes Electrónicos Hacienda CR v4.4
 *
 * Genera XMLs estrictamente conformes a los esquemas XSD oficiales v4.4
 * (Resolución MH-DGT-RES-0027-2024) y los valida localmente contra dichos
 * esquemas mediante DOMDocument::schemaValidate() antes de entregarlos.
 *
 * Soporta los 7 tipos de comprobantes electrónicos v4.4:
 * - 01: Factura Electrónica (FE)
 * - 02: Nota de Débito Electrónica (ND)
 * - 03: Nota de Crédito Electrónica (NC)
 * - 04: Tiquete Electrónico (TE)
 * - 08: Factura Electrónica de Compra (FEC)
 * - 09: Factura Electrónica de Exportación (FEE)
 * - 10: Recibo Electrónico de Pago (REP)
 *
 * @see MH-DGT-RES-0027-2024 Anexos y Estructuras v4.4
 */
class XmlComprobanteBuilder
{
    /**
     * Versión del esquema XML
     */
    public const VERSION_ESQUEMA = '4.4';

    /**
     * Namespaces XML v4.4 oficiales (CDN Hacienda CR)
     */
    public const NAMESPACE_FACTURA = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/facturaElectronica';
    public const NAMESPACE_NOTA_DEBITO = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/notaDebitoElectronica';
    public const NAMESPACE_NOTA_CREDITO = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/notaCreditoElectronica';
    public const NAMESPACE_TIQUETE = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/tiqueteElectronico';
    public const NAMESPACE_FACTURA_COMPRA = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/facturaElectronicaCompra';
    public const NAMESPACE_FACTURA_EXPORTACION = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/facturaElectronicaExportacion';
    public const NAMESPACE_RECIBO_PAGO = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/v4.4/reciboElectronicoPago';

    /**
     * Cédula de proveedor de sistemas por defecto si no se configura
     */
    public const DEFAULT_PROVEEDOR_SISTEMAS = '3101000000';

    /**
     * Códigos oficiales de NombreInstitucion en ExoneracionType v4.4
     *
     * @var array<int, string>
     */
    protected const INSTITUCIONES_EXONERACION_VALIDAS = [
        '01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12', '99',
    ];

    /**
     * Mapeo de nombres legados de instituciones de exoneración al código oficial v4.4
     *
     * @var array<string, string>
     */
    protected const MAPA_INSTITUCIONES_EXONERACION = [
        'ministerio de hacienda' => '01',
        'ministerio de relaciones exteriores y culto' => '02',
        'ministerio de agricultura y ganaderia' => '03',
        'ministerio de agricultura y ganadería' => '03',
        'ministerio de economia, industria y comercio' => '04',
        'ministerio de economía, industria y comercio' => '04',
        'cruz roja costarricense' => '05',
        'benemerito cuerpo de bomberos de costa rica' => '06',
        'benemérito cuerpo de bomberos de costa rica' => '06',
        'asociacion obras del espiritu santo' => '07',
        'federacion cruzada nacional de proteccion al anciano' => '08',
        'escuela de agricultura de la region tropical humeda' => '09',
        'instituto centroamericano de administracion de empresas' => '10',
        'junta de proteccion social' => '11',
        'autoridad reguladora de los servicios publicos' => '12',
    ];

    /**
     * Documento XML en construcción
     */
    protected DOMDocument $doc;

    /**
     * Tipo de comprobante actual ('01','02','03','04','08','09','10')
     */
    protected string $tipoComprobante = '01';

    /**
     * Namespace XML activo del comprobante actual (elementFormDefault="qualified")
     */
    protected string $namespaceActual = self::NAMESPACE_FACTURA;

    /**
     * Construir y validar XML v4.4 desde modelo ComprobanteElectronicoFe
     *
     * @param ComprobanteElectronicoFe $comprobante Modelo del comprobante
     * @param bool $validarXsd Ejecutar validación estricta contra el XSD oficial v4.4 (default: true)
     * @return string XML generado y validado
     * @throws HaciendaException
     */
    public function build(ComprobanteElectronicoFe $comprobante, bool $validarXsd = true): string
    {
        // Asegurar carga completa de todas las relaciones v4.4 sin N+1 ni datos faltantes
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

        $this->tipoComprobante = (string) $comprobante->tipo_documento;
        $this->namespaceActual = $this->obtenerNamespace();

        $this->doc = new DOMDocument('1.0', 'UTF-8');
        $this->doc->formatOutput = true;
        $this->doc->preserveWhiteSpace = false;

        $root = $this->crearElementoRaiz();

        // Orden estricto según XSD oficial Hacienda v4.4 (MH-DGT-RES-0027-2024):
        // 1. Clave
        $this->agregarClave($root, $comprobante);
        // 2. ProveedorSistemas (posición #2 inmediatamente tras Clave)
        $this->agregarProveedorSistemas($root, $comprobante);
        // 3. CodigoActividadEmisor (no aplica a REP '10')
        if ($this->tipoComprobante !== '10') {
            $this->agregarCodigoActividadEmisor($root, $comprobante);
        }
        // 4. CodigoActividadReceptor (aplica a FE '01', ND '02', NC '03', FEC '08')
        if (in_array($this->tipoComprobante, ['01', '02', '03', '08'], true)) {
            $this->agregarCodigoActividadReceptor($root, $comprobante);
        }
        // 5. NumeroConsecutivo
        $this->agregarNumeroConsecutivo($root, $comprobante);
        // 6. FechaEmision
        $this->agregarFechaEmision($root, $comprobante);
        // 7. Emisor
        $this->agregarEmisor($root, $comprobante);
        // 8. Receptor
        $this->agregarReceptor($root, $comprobante);
        // 9. CondicionVenta
        $this->agregarCondicionVenta($root, $comprobante);
        // 10. CondicionVentaOtros y PlazoCredito (no aplican a REP '10')
        if ($this->tipoComprobante !== '10') {
            $this->agregarCondicionVentaOtros($root, $comprobante);
            $this->agregarPlazoCredito($root, $comprobante);
        }
        // 11. DetalleServicio
        $this->agregarDetalleServicio($root, $comprobante);
        // 12. OtrosCargos (no aplica a REP '10')
        if ($this->tipoComprobante !== '10') {
            $this->agregarOtrosCargos($root, $comprobante);
        }
        // 13. ResumenFactura (incluye TotalDesgloseImpuesto y MedioPago)
        $this->agregarResumenFactura($root, $comprobante);
        // 14. InformacionReferencia (obligatorio en FEC '08' y REP '10', opcional en resto)
        $this->agregarInformacionReferencia($root, $comprobante);
        // 15. Otros (no aplica a REP '10')
        if ($this->tipoComprobante !== '10') {
            $this->agregarOtros($root, $comprobante);
        }

        $this->doc->appendChild($root);

        if ($validarXsd) {
            $this->validarContraXsd($this->doc, $this->tipoComprobante, false);
        }

        $xml = $this->doc->saveXML();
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
     * Validar un DOMDocument contra el esquema XSD oficial de Hacienda v4.4
     *
     * @param DOMDocument $doc Documento XML
     * @param string $tipoDocumento Código de tipo ('01','02','03','04','08','09','10','mensaje_receptor','mensaje_hacienda')
     * @param bool $requireSignature True exige <ds:Signature> presente (XML firmado); false tolera únicamente su ausencia pre-firma
     * @throws HaciendaException Si el XML viola el esquema XSD oficial
     */
    public function validarContraXsd(DOMDocument $doc, string $tipoDocumento, bool $requireSignature = false): void
    {
        $xsdPath = $this->obtenerRutaXsd($tipoDocumento);

        if (!is_file($xsdPath)) {
            throw HaciendaException::xmlSchemaValidationFailed($tipoDocumento, [
                "Esquema XSD no encontrado en {$xsdPath}",
            ]);
        }

        // Pre-firma: los esquemas v4.4 exigen <ds:Signature> al final de la secuencia raíz.
        // Validamos sobre un clon en memoria con un nodo <ds:Signature> mínimo estructuralmente válido
        // para garantizar 0 errores reales en toda la estructura del comprobante sin heurísticas de texto.
        $targetDoc = $doc;
        if (!$requireSignature && $doc->documentElement !== null) {
            $hasSignature = $doc->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#', 'Signature')->length > 0;
            if (!$hasSignature) {
                $targetDoc = clone $doc;
                $stubSig = $this->crearStubSignatureParaValidacionXsd($targetDoc);
                $targetDoc->documentElement?->appendChild($stubSig);
            }
        }

        $previousUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $valid = @$targetDoc->schemaValidate($xsdPath);
        $rawErrors = libxml_get_errors();

        libxml_clear_errors();
        libxml_use_internal_errors($previousUseErrors);

        if ($valid) {
            return;
        }

        $errores = array_map(
            static fn (\LibXMLError $error): string => "L{$error->line}: " . trim($error->message),
            $rawErrors
        );

        throw HaciendaException::xmlSchemaValidationFailed($tipoDocumento, $errores);
    }

    /**
     * Crear un nodo <ds:Signature> estructuralmente válido únicamente sobre un clon en memoria
     * para validar documentos pre-firma contra los XSD oficiales v4.4 (que exigen ds:Signature minOccurs=1).
     */
    protected function crearStubSignatureParaValidacionXsd(DOMDocument $targetDoc): DOMElement
    {
        $nsDs = 'http://www.w3.org/2000/09/xmldsig#';
        $sig = $targetDoc->createElementNS($nsDs, 'ds:Signature');

        $signedInfo = $targetDoc->createElementNS($nsDs, 'ds:SignedInfo');

        $c14n = $targetDoc->createElementNS($nsDs, 'ds:CanonicalizationMethod');
        $c14n->setAttribute('Algorithm', 'http://www.w3.org/2001/10/xml-exc-c14n#');
        $signedInfo->appendChild($c14n);

        $sigMethod = $targetDoc->createElementNS($nsDs, 'ds:SignatureMethod');
        $sigMethod->setAttribute('Algorithm', 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256');
        $signedInfo->appendChild($sigMethod);

        $ref = $targetDoc->createElementNS($nsDs, 'ds:Reference');
        $ref->setAttribute('URI', '');
        $digestMethod = $targetDoc->createElementNS($nsDs, 'ds:DigestMethod');
        $digestMethod->setAttribute('Algorithm', 'http://www.w3.org/2001/04/xmlenc#sha256');
        $ref->appendChild($digestMethod);
        $digestValue = $targetDoc->createElementNS($nsDs, 'ds:DigestValue');
        $digestValue->appendChild($targetDoc->createTextNode(base64_encode(str_repeat("\0", 32))));
        $ref->appendChild($digestValue);
        $signedInfo->appendChild($ref);

        $sig->appendChild($signedInfo);

        $sigVal = $targetDoc->createElementNS($nsDs, 'ds:SignatureValue');
        $sigVal->appendChild($targetDoc->createTextNode(base64_encode(str_repeat("\0", 32))));
        $sig->appendChild($sigVal);

        return $sig;
    }

    /**
     * Validar una cadena XML (firmada o sin firmar) contra el XSD oficial v4.4
     *
     * @throws HaciendaException
     */
    public function validarXmlStringContraXsd(string $xmlContent, string $tipoDocumento, bool $requireSignature = true): void
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previousUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $loaded = $dom->loadXML($xmlContent, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previousUseErrors);

        if (!$loaded) {
            throw HaciendaException::xmlParseError();
        }

        $this->validarContraXsd($dom, $tipoDocumento, $requireSignature);
    }

    /**
     * Resolver la ruta absoluta del archivo XSD oficial v4.4
     */
    public function obtenerRutaXsd(string $tipoDocumento): string
    {
        $baseDir = rtrim((string) config('hacienda.schemas_path', resource_path('schemas/hacienda/v4.4')), '/');

        $archivo = match ($tipoDocumento) {
            '01' => 'FacturaElectronica_V4.4.xsd',
            '02' => 'NotaDebitoElectronica_V4.4.xsd',
            '03' => 'NotaCreditoElectronica_V4.4.xsd',
            '04' => 'TiqueteElectronico_V4.4.xsd',
            '08' => 'FacturaElectronicaCompra_V4.4.xsd',
            '09' => 'FacturaElectronicaExportacion_V4.4.xsd',
            '10' => 'ReciboElectronicoPago_V4.4.xsd',
            'mensaje_receptor' => 'MensajeReceptor_V4.4.xsd',
            'mensaje_hacienda' => 'MensajeHacienda_V4.4.xsd',
            default => throw new \InvalidArgumentException("Tipo de comprobante no soportado para XSD v4.4: {$tipoDocumento}"),
        };

        return "{$baseDir}/{$archivo}";
    }

    /**
     * Crear elemento raíz según tipo de comprobante
     */
    protected function crearElementoRaiz(): DOMElement
    {
        $namespace = $this->obtenerNamespace();
        $nombreRaiz = $this->obtenerNombreRaiz();

        $root = $this->doc->createElementNS($namespace, $nombreRaiz);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ds', 'http://www.w3.org/2000/09/xmldsig#');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsd', 'http://www.w3.org/2001/XMLSchema');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xades', 'http://uri.etsi.org/01903/v1.3.2#');

        return $root;
    }

    /**
     * Obtener namespace oficial v4.4 según tipo de comprobante
     */
    protected function obtenerNamespace(): string
    {
        return match ($this->tipoComprobante) {
            '01' => self::NAMESPACE_FACTURA,
            '02' => self::NAMESPACE_NOTA_DEBITO,
            '03' => self::NAMESPACE_NOTA_CREDITO,
            '04' => self::NAMESPACE_TIQUETE,
            '08' => self::NAMESPACE_FACTURA_COMPRA,
            '09' => self::NAMESPACE_FACTURA_EXPORTACION,
            '10' => self::NAMESPACE_RECIBO_PAGO,
            default => throw new \InvalidArgumentException("Tipo de comprobante no soportado: {$this->tipoComprobante}"),
        };
    }

    /**
     * Obtener nombre del elemento raíz según tipo de comprobante
     */
    protected function obtenerNombreRaiz(): string
    {
        return match ($this->tipoComprobante) {
            '01' => 'FacturaElectronica',
            '02' => 'NotaDebitoElectronica',
            '03' => 'NotaCreditoElectronica',
            '04' => 'TiqueteElectronico',
            '08' => 'FacturaElectronicaCompra',
            '09' => 'FacturaElectronicaExportacion',
            '10' => 'ReciboElectronicoPago',
            default => throw new \InvalidArgumentException("Tipo de comprobante no soportado: {$this->tipoComprobante}"),
        };
    }

    /**
     * Crear un DOMElement calificado en el namespace activo del comprobante (elementFormDefault="qualified")
     */
    protected function crearElemento(string $tag): DOMElement
    {
        return $this->doc->createElementNS($this->namespaceActual, $tag);
    }

    /**
     * Crear un DOMElement con nodo de texto seguro (sin riesgo de doble escape)
     */
    protected function crearElementoTexto(string $tag, string $valor): DOMElement
    {
        $el = $this->crearElemento($tag);
        $el->appendChild($this->doc->createTextNode($valor));

        return $el;
    }

    /**
     * Agregar clave numérica (50 dígitos)
     */
    protected function agregarClave(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $parent->appendChild($this->crearElementoTexto('Clave', (string) $comprobante->clave));
    }

    /**
     * Agregar ProveedorSistemas (posición #2 obligatoria en v4.4, máx. 20 caracteres)
     */
    protected function agregarProveedorSistemas(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $empresa = $comprobante->empresa;
        $proveedorSistemas = (string) (
            ($empresa !== null ? $empresa->proveedor_sistemas : null)
            ?? ($comprobante->metadata['proveedor_sistemas'] ?? null)
            ?? config('hacienda.proveedor_sistemas_cedula', config('hacienda.proveedor_sistemas', self::DEFAULT_PROVEEDOR_SISTEMAS))
        );

        $proveedorSistemas = mb_substr(trim($proveedorSistemas), 0, 20);
        if ($proveedorSistemas === '') {
            $proveedorSistemas = self::DEFAULT_PROVEEDOR_SISTEMAS;
        }

        $parent->appendChild($this->crearElementoTexto('ProveedorSistemas', $proveedorSistemas));
    }

    /**
     * Agregar código de actividad económica del emisor (6 dígitos)
     */
    protected function agregarCodigoActividadEmisor(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $empresa = $comprobante->empresa;
        $codigoActividad = (string) (
            ($comprobante->metadata['codigo_actividad'] ?? null)
            ?? ($empresa !== null ? $empresa->actividad_economica_principal : null)
            ?? ($empresa !== null ? ($empresa->metadata['codigo_actividad'] ?? null) : null)
            ?? '000000'
        );

        $codigoActividad = str_pad(mb_substr(preg_replace('/\D/', '', $codigoActividad) ?? '', 0, 6), 6, '0', STR_PAD_LEFT);
        $parent->appendChild($this->crearElementoTexto('CodigoActividadEmisor', $codigoActividad));
    }

    /**
     * Agregar CodigoActividadReceptor (opcional en FE/ND/NC, obligatorio en FEC '08')
     */
    protected function agregarCodigoActividadReceptor(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $codigo = $comprobante->codigo_actividad_receptor;

        if (!$codigo && $this->tipoComprobante === '08') {
            $empresa = $comprobante->empresa;
            $codigo = ($empresa !== null ? $empresa->actividad_economica_principal : null) ?? '000000';
        }

        if ($codigo) {
            $normalizado = str_pad(mb_substr(preg_replace('/\D/', '', (string) $codigo) ?? '', 0, 6), 6, '0', STR_PAD_LEFT);
            $parent->appendChild($this->crearElementoTexto('CodigoActividadReceptor', $normalizado));
        }
    }

    /**
     * Agregar número consecutivo (20 dígitos)
     */
    protected function agregarNumeroConsecutivo(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $parent->appendChild($this->crearElementoTexto('NumeroConsecutivo', (string) $comprobante->consecutivo));
    }

    /**
     * Agregar fecha de emisión (ISO 8601)
     */
    protected function agregarFechaEmision(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $fecha = $this->formatearFechaIso8601($comprobante->fecha_emision);
        $parent->appendChild($this->crearElementoTexto('FechaEmision', $fecha));
    }

    /**
     * Agregar información del emisor conforme al tipo de comprobante v4.4
     */
    protected function agregarEmisor(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $empresa = $comprobante->empresa;
        if ($empresa === null) {
            throw HaciendaException::parametroInvalido('El comprobante no tiene empresa emisora asociada.');
        }

        $emisor = $this->crearElemento('Emisor');

        // Nombre (razón social, máx. 100 chars)
        $emisor->appendChild($this->crearElementoTexto('Nombre', mb_substr((string) $empresa->razon_social, 0, 100)));

        // Identificación
        $identificacion = $this->crearElemento('Identificacion');
        $identificacion->appendChild($this->crearElementoTexto('Tipo', (string) ($empresa->tipo_identificacion ?? '02')));
        $numeroId = preg_replace('/\D/', '', (string) $empresa->num_identificacion_dgt) ?? (string) $empresa->num_identificacion_dgt;
        $identificacion->appendChild($this->crearElementoTexto('Numero', mb_substr($numeroId, 0, 20)));
        $emisor->appendChild($identificacion);

        // En REP ('10'), EmisorType solo permite: Nombre, Identificacion, CorreoElectronico
        if ($this->tipoComprobante === '10') {
            $this->agregarCorreosEmisor($emisor, (string) ($empresa->email ?? ''));
            $parent->appendChild($emisor);
            return;
        }

        // Registrofiscal8707 (case exacto del XSD oficial v4.4)
        if ($empresa->registro_fiscal_8707) {
            $emisor->appendChild($this->crearElementoTexto('Registrofiscal8707', mb_substr((string) $empresa->registro_fiscal_8707, 0, 12)));
        }

        // NombreComercial
        if ($empresa->nombre_comercial) {
            $emisor->appendChild($this->crearElementoTexto('NombreComercial', mb_substr((string) $empresa->nombre_comercial, 0, 80)));
        }

        // Ubicación
        $ubicacion = $this->crearElemento('Ubicacion');
        $ubicacion->appendChild($this->crearElementoTexto('Provincia', $this->normalizarProvincia($empresa->provincia)));
        $ubicacion->appendChild($this->crearElementoTexto('Canton', $this->normalizarDosDigitos($empresa->canton)));
        $ubicacion->appendChild($this->crearElementoTexto('Distrito', $this->normalizarDosDigitos($empresa->distrito)));

        // Barrio v4.4: minLength=5, maxLength=50 (opcional)
        if ($empresa->barrio && mb_strlen(trim((string) $empresa->barrio)) >= 5) {
            $ubicacion->appendChild($this->crearElementoTexto('Barrio', mb_substr(trim((string) $empresa->barrio), 0, 50)));
        }

        $ubicacion->appendChild($this->crearElementoTexto('OtrasSenas', mb_substr((string) ($empresa->direccion ?: 'San José, Costa Rica'), 0, 250)));
        $emisor->appendChild($ubicacion);

        // OtrasSenasExtranjero en Emisor solo existe en FEC ('08')
        if ($this->tipoComprobante === '08' && $comprobante->emisor_otras_senas_extranjero) {
            $emisor->appendChild($this->crearElementoTexto('OtrasSenasExtranjero', mb_substr((string) $comprobante->emisor_otras_senas_extranjero, 0, 300)));
        }

        // Teléfono
        if ($empresa->telefono) {
            $digitosTel = preg_replace('/\D/', '', (string) $empresa->telefono) ?? '';
            if (strlen($digitosTel) >= 3) {
                $telefono = $this->crearElemento('Telefono');
                $telefono->appendChild($this->crearElementoTexto('CodigoPais', '506'));
                $telefono->appendChild($this->crearElementoTexto('NumTelefono', mb_substr($digitosTel, 0, 20)));
                $emisor->appendChild($telefono);
            }
        }

        // CorreoElectronico {1,4} (obligatorio en FE/ND/NC/TE/FEE/REP; opcional en FEC)
        $this->agregarCorreosEmisor($emisor, (string) ($empresa->email ?? ''));

        $parent->appendChild($emisor);
    }

    /**
     * Agregar 1..4 correos electrónicos del emisor
     */
    protected function agregarCorreosEmisor(DOMElement $emisor, string $rawEmail): void
    {
        $emails = array_values(array_filter(array_map(
            static fn (string $e): string => trim($e),
            preg_split('/[;,]\s*/', $rawEmail) ?: []
        )));

        $emails = array_slice($emails, 0, 4);

        if ($emails === [] && $this->tipoComprobante !== '08') {
            $emails = ['facturacion@senselab.cr'];
        }

        foreach ($emails as $email) {
            $emisor->appendChild($this->crearElementoTexto('CorreoElectronico', mb_substr($email, 0, 160)));
        }
    }

    /**
     * Agregar información del receptor conforme al tipo de comprobante v4.4
     */
    protected function agregarReceptor(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        // En tiquete ('04') y FEE ('09') el receptor es opcional si no se suministra
        if (in_array($this->tipoComprobante, ['04', '09'], true) && !$comprobante->receptor_numero_identificacion && !$comprobante->receptor_nombre) {
            return;
        }

        if (!$comprobante->receptor_numero_identificacion && !$comprobante->receptor_nombre) {
            return;
        }

        $receptor = $this->crearElemento('Receptor');

        // Nombre (requerido en ReceptorType)
        $nombreReceptor = (string) ($comprobante->receptor_nombre ?: 'Cliente');
        $receptor->appendChild($this->crearElementoTexto('Nombre', mb_substr($nombreReceptor, 0, 100)));

        // Identificación
        if ($comprobante->receptor_numero_identificacion) {
            $identificacion = $this->crearElemento('Identificacion');
            $identificacion->appendChild($this->crearElementoTexto('Tipo', (string) ($comprobante->receptor_tipo_identificacion ?? '01')));
            $identificacion->appendChild($this->crearElementoTexto('Numero', mb_substr((string) $comprobante->receptor_numero_identificacion, 0, 20)));
            $receptor->appendChild($identificacion);
        }

        // En REP ('10'), ReceptorType solo permite: Nombre, Identificacion, CorreoElectronico
        if ($this->tipoComprobante === '10') {
            if ($comprobante->receptor_email) {
                $receptor->appendChild($this->crearElementoTexto('CorreoElectronico', mb_substr((string) $comprobante->receptor_email, 0, 160)));
            }
            $parent->appendChild($receptor);
            return;
        }

        // NombreComercial
        if ($comprobante->receptor_nombre_comercial) {
            $receptor->appendChild($this->crearElementoTexto('NombreComercial', mb_substr((string) $comprobante->receptor_nombre_comercial, 0, 80)));
        }

        // Ubicación (no existe en FEE '09')
        if ($this->tipoComprobante !== '09' && $comprobante->receptor_provincia) {
            $ubicacion = $this->crearElemento('Ubicacion');
            $ubicacion->appendChild($this->crearElementoTexto('Provincia', $this->normalizarProvincia($comprobante->receptor_provincia)));
            $ubicacion->appendChild($this->crearElementoTexto('Canton', $this->normalizarDosDigitos($comprobante->receptor_canton)));
            $ubicacion->appendChild($this->crearElementoTexto('Distrito', $this->normalizarDosDigitos($comprobante->receptor_distrito)));

            if ($comprobante->receptor_barrio && mb_strlen(trim((string) $comprobante->receptor_barrio)) >= 5) {
                $ubicacion->appendChild($this->crearElementoTexto('Barrio', mb_substr(trim((string) $comprobante->receptor_barrio), 0, 50)));
            }

            $ubicacion->appendChild($this->crearElementoTexto('OtrasSenas', mb_substr((string) ($comprobante->receptor_otras_senas ?: 'No indicado'), 0, 250)));
            $receptor->appendChild($ubicacion);
        }

        // OtrasSenasExtranjero (existe en FE/ND/NC/TE/FEE; no existe en FEC '08')
        if ($this->tipoComprobante !== '08' && $comprobante->receptor_otras_senas_extranjero) {
            $receptor->appendChild($this->crearElementoTexto('OtrasSenasExtranjero', mb_substr((string) $comprobante->receptor_otras_senas_extranjero, 0, 300)));
        }

        // Teléfono
        if ($comprobante->receptor_telefono_numero) {
            $digitosTel = preg_replace('/\D/', '', (string) $comprobante->receptor_telefono_numero) ?? '';
            if (strlen($digitosTel) >= 3) {
                $telefono = $this->crearElemento('Telefono');
                $telefono->appendChild($this->crearElementoTexto('CodigoPais', (string) ($comprobante->receptor_telefono_codigo_pais ?? '506')));
                $telefono->appendChild($this->crearElementoTexto('NumTelefono', mb_substr($digitosTel, 0, 20)));
                $receptor->appendChild($telefono);
            }
        }

        // Correo electrónico
        if ($comprobante->receptor_email) {
            $receptor->appendChild($this->crearElementoTexto('CorreoElectronico', mb_substr((string) $comprobante->receptor_email, 0, 160)));
        }

        $parent->appendChild($receptor);
    }

    /**
     * Agregar condición de venta
     */
    protected function agregarCondicionVenta(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $condicion = (string) ($comprobante->condicion_venta ?: '01');

        // En REP ('10'), XSD solo permite '09' (pago estado) u '11' (pago venta a crédito en IVA 90d)
        if ($this->tipoComprobante === '10' && !in_array($condicion, ['09', '11'], true)) {
            $condicion = '11';
        }

        $parent->appendChild($this->crearElementoTexto('CondicionVenta', $condicion));
    }

    /**
     * Agregar CondicionVentaOtros (cuando CondicionVenta = '99')
     */
    protected function agregarCondicionVentaOtros(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        if ($comprobante->condicion_venta === '99' && $comprobante->condicion_venta_otros) {
            $parent->appendChild($this->crearElementoTexto('CondicionVentaOtros', mb_substr((string) $comprobante->condicion_venta_otros, 0, 100)));
        }
    }

    /**
     * Agregar plazo de crédito
     */
    protected function agregarPlazoCredito(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        if (in_array($comprobante->condicion_venta, ['02', '08', '10'], true) && $comprobante->plazo_credito) {
            $parent->appendChild($this->crearElementoTexto('PlazoCredito', (string) (int) $comprobante->plazo_credito));
        }
    }

    /**
     * Agregar DetalleServicio conforme al tipo de comprobante v4.4
     */
    protected function agregarDetalleServicio(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        if ($comprobante->lineasDetalle->isEmpty()) {
            return;
        }

        $detalleServicio = $this->crearElemento('DetalleServicio');

        foreach ($comprobante->lineasDetalle as $linea) {
            if ($this->tipoComprobante === '10') {
                $detalleServicio->appendChild($this->construirLineaDetalleRep($linea));
                continue;
            }

            $lineaDetalle = $this->crearElemento('LineaDetalle');

            // NumeroLinea
            $lineaDetalle->appendChild($this->crearElementoTexto('NumeroLinea', (string) (int) $linea->numero_linea));

            // PartidaArancelaria (aplica a ND '02', NC '03' y FEE '09')
            if (in_array($this->tipoComprobante, ['02', '03', '09'], true) && $linea->partida_arancelaria) {
                $lineaDetalle->appendChild($this->crearElementoTexto('PartidaArancelaria', mb_substr((string) $linea->partida_arancelaria, 0, 12)));
            }

            // CodigoCABYS (obligatorio, exactamente 13 caracteres)
            $cabys = $this->resolverCodigoCabys($linea);
            $lineaDetalle->appendChild($this->crearElementoTexto('CodigoCABYS', $cabys));

            // CodigoComercial {0,5}
            $this->agregarCodigosComerciales($lineaDetalle, $linea);

            // Cantidad (XSD v4.4: totalDigits=16, fractionDigits=3)
            $lineaDetalle->appendChild($this->crearElementoTexto('Cantidad', $this->formatearCantidad($linea->cantidad)));

            // UnidadMedida
            $lineaDetalle->appendChild($this->crearElementoTexto('UnidadMedida', (string) ($linea->unidad_medida ?: 'Unid')));

            // TipoTransaccion (no existe en Tiquete '04')
            if ($this->tipoComprobante !== '04' && $linea->tipo_transaccion) {
                $lineaDetalle->appendChild($this->crearElementoTexto('TipoTransaccion', (string) $linea->tipo_transaccion));
            }

            // UnidadMedidaComercial
            if ($linea->unidad_medida_comercial) {
                $lineaDetalle->appendChild($this->crearElementoTexto('UnidadMedidaComercial', mb_substr((string) $linea->unidad_medida_comercial, 0, 20)));
            }

            // Detalle (descripción, máx. 200 chars)
            $lineaDetalle->appendChild($this->crearElementoTexto('Detalle', mb_substr((string) $linea->detalle, 0, 200)));

            // NumeroVINoSerie
            if ($linea->numero_vin_serie) {
                $lineaDetalle->appendChild($this->crearElementoTexto('NumeroVINoSerie', mb_substr((string) $linea->numero_vin_serie, 0, 17)));
            }

            // RegistroMedicamento y FormaFarmaceutica
            if ($linea->registro_medicamento) {
                $lineaDetalle->appendChild($this->crearElementoTexto('RegistroMedicamento', mb_substr((string) $linea->registro_medicamento, 0, 100)));
            }
            if ($linea->forma_farmaceutica) {
                $lineaDetalle->appendChild($this->crearElementoTexto('FormaFarmaceutica', (string) $linea->forma_farmaceutica));
            }

            // DetalleSurtido (no existe en FEC '08')
            if ($this->tipoComprobante !== '08') {
                $this->agregarDetalleSurtido($lineaDetalle, $linea);
            }

            // PrecioUnitario
            $lineaDetalle->appendChild($this->crearElementoTexto('PrecioUnitario', $this->formatearDecimal($linea->precio_unitario)));

            // MontoTotal
            $lineaDetalle->appendChild($this->crearElementoTexto('MontoTotal', $this->formatearDecimal($linea->monto_total)));

            // Descuento {0,5}
            $this->agregarDescuentosLinea($lineaDetalle, $linea);

            // SubTotal
            $lineaDetalle->appendChild($this->crearElementoTexto('SubTotal', $this->formatearDecimal($linea->subtotal)));

            // IVACobradoFabrica (existe en FE/ND/NC/TE; no en FEC '08' ni FEE '09')
            if (in_array($this->tipoComprobante, ['01', '02', '03', '04'], true) && $linea->iva_cobrado_fabrica) {
                $lineaDetalle->appendChild($this->crearElementoTexto('IVACobradoFabrica', (string) $linea->iva_cobrado_fabrica));
            }

            // BaseImponible (obligatorio en FE/ND/NC/TE/FEC; no existe en FEE '09')
            if ($this->tipoComprobante !== '09') {
                $baseExplicita = $this->aDecimalBc($linea->base_imponible);
                $baseImponible = bccomp($baseExplicita, '0', 5) > 0
                    ? $baseExplicita
                    : $this->calcularBaseImponibleBc($linea);
                $lineaDetalle->appendChild($this->crearElementoTexto('BaseImponible', $this->formatearDecimal($baseImponible)));
            }

            // Impuesto {1,1000} (obligatorio en FE/ND/NC/TE/FEC/FEE)
            $this->agregarImpuestosLinea($lineaDetalle, $linea, true);

            // ImpuestoAsumidoEmisorFabrica (obligatorio en FE/ND/NC/TE; no existe en FEC '08' ni FEE '09')
            if (in_array($this->tipoComprobante, ['01', '02', '03', '04'], true)) {
                $impAsumido = $this->formatearDecimal($linea->impuesto_asumido_emisor_fabrica ?? '0');
                $lineaDetalle->appendChild($this->crearElementoTexto('ImpuestoAsumidoEmisorFabrica', $impAsumido));
            }

            // ImpuestoNeto (obligatorio en FE/ND/NC/TE/FEC; no existe en FEE '09')
            if ($this->tipoComprobante !== '09') {
                $impuestoNetoTotal = $this->calcularImpuestoNetoLineaBc($linea);
                $lineaDetalle->appendChild($this->crearElementoTexto('ImpuestoNeto', $this->formatearDecimal($impuestoNetoTotal)));
            }

            // MontoTotalLinea
            $lineaDetalle->appendChild($this->crearElementoTexto('MontoTotalLinea', $this->formatearDecimal($linea->monto_total_linea)));

            $detalleServicio->appendChild($lineaDetalle);
        }

        $parent->appendChild($detalleServicio);
    }

    /**
     * Construir LineaDetalle específica para Recibo Electrónico de Pago (tipo '10')
     *
     * Secuencia exacta en ReciboElectronicoPago_V4.4.xsd:
     * NumeroLinea, Detalle, MontoTotal, SubTotal, Impuesto [0..1000], ImpuestoNeto, MontoTotalLinea
     */
    protected function construirLineaDetalleRep(FeLineaDetalle $linea): DOMElement
    {
        $lineaDetalle = $this->crearElemento('LineaDetalle');
        $lineaDetalle->appendChild($this->crearElementoTexto('NumeroLinea', (string) (int) $linea->numero_linea));
        $lineaDetalle->appendChild($this->crearElementoTexto('Detalle', mb_substr((string) $linea->detalle, 0, 200)));
        $lineaDetalle->appendChild($this->crearElementoTexto('MontoTotal', $this->formatearDecimal($linea->monto_total)));
        $lineaDetalle->appendChild($this->crearElementoTexto('SubTotal', $this->formatearDecimal($linea->subtotal)));

        // Impuesto es [0..1000] en REP
        $this->agregarImpuestosLinea($lineaDetalle, $linea, false);

        $impuestoNetoTotal = $this->calcularImpuestoNetoLineaBc($linea);
        $lineaDetalle->appendChild($this->crearElementoTexto('ImpuestoNeto', $this->formatearDecimal($impuestoNetoTotal)));
        $lineaDetalle->appendChild($this->crearElementoTexto('MontoTotalLinea', $this->formatearDecimal($linea->monto_total_linea)));

        return $lineaDetalle;
    }

    /**
     * Resolver CodigoCABYS de 13 dígitos para la línea
     */
    protected function resolverCodigoCabys(FeLineaDetalle $linea): string
    {
        $candidato = trim((string) ($linea->codigo_cabys ?? ''));
        if (strlen($candidato) === 13) {
            return $candidato;
        }

        $legacyCodigo = trim((string) ($linea->codigo ?? ''));
        if (strlen($legacyCodigo) === 13 && ctype_digit($legacyCodigo)) {
            return $legacyCodigo;
        }

        $soloDigitos = preg_replace('/\D/', '', $candidato !== '' ? $candidato : $legacyCodigo) ?? '';
        if ($soloDigitos !== '') {
            return str_pad(substr($soloDigitos, 0, 13), 13, '0', STR_PAD_RIGHT);
        }

        return '0000000000000';
    }

    /**
     * Agregar descuentos de una línea (soporta tabla normalizada y campo legacy)
     */
    protected function agregarDescuentosLinea(DOMElement $lineaDetalle, FeLineaDetalle $linea): void
    {
        if ($linea->descuentos->isNotEmpty()) {
            foreach ($linea->descuentos->sortBy('orden')->take(5) as $descuento) {
                $descuentoElement = $this->crearElemento('Descuento');
                $descuentoElement->appendChild($this->crearElementoTexto('MontoDescuento', $this->formatearDecimal($descuento->monto_descuento)));
                $descuentoElement->appendChild($this->crearElementoTexto('CodigoDescuento', (string) ($descuento->codigo_descuento ?: '07')));

                if ($descuento->codigo_descuento === '99' && $descuento->codigo_descuento_otro) {
                    $descuentoElement->appendChild($this->crearElementoTexto('CodigoDescuentoOTRO', mb_substr((string) $descuento->codigo_descuento_otro, 0, 100)));
                }

                if ($descuento->naturaleza_descuento) {
                    $descuentoElement->appendChild($this->crearElementoTexto('NaturalezaDescuento', mb_substr((string) $descuento->naturaleza_descuento, 0, 80)));
                }

                $lineaDetalle->appendChild($descuentoElement);
            }
            return;
        }

        if (bccomp($this->aDecimalBc($linea->monto_descuento), '0', 5) > 0) {
            $descuentoElement = $this->crearElemento('Descuento');
            $descuentoElement->appendChild($this->crearElementoTexto('MontoDescuento', $this->formatearDecimal($linea->monto_descuento)));
            $codigoDesc = (string) ($linea->codigo_descuento ?: '07');
            $descuentoElement->appendChild($this->crearElementoTexto('CodigoDescuento', $codigoDesc));

            if ($codigoDesc === '99' && $linea->codigo_descuento_otro) {
                $descuentoElement->appendChild($this->crearElementoTexto('CodigoDescuentoOTRO', mb_substr((string) $linea->codigo_descuento_otro, 0, 100)));
            }

            if ($linea->naturaleza_descuento) {
                $descuentoElement->appendChild($this->crearElementoTexto('NaturalezaDescuento', mb_substr((string) $linea->naturaleza_descuento, 0, 80)));
            }

            $lineaDetalle->appendChild($descuentoElement);
        }
    }

    /**
     * Agregar impuestos de una línea (soporta tabla normalizada, campo legacy y fallback exento 0%)
     */
    protected function agregarImpuestosLinea(DOMElement $lineaDetalle, FeLineaDetalle $linea, bool $obligatorio): void
    {
        if ($linea->impuestos->isNotEmpty()) {
            foreach ($linea->impuestos as $impuesto) {
                $this->agregarImpuestoElement($lineaDetalle, $impuesto);
            }
            return;
        }

        if (bccomp($this->aDecimalBc($linea->impuesto_monto), '0', 5) > 0 || $linea->impuesto_codigo !== null) {
            $impuestoElement = $this->crearElemento('Impuesto');
            $codigo = (string) ($linea->impuesto_codigo ?: '01');
            $impuestoElement->appendChild($this->crearElementoTexto('Codigo', $codigo));

            if ($linea->impuesto_codigo_tarifa) {
                $impuestoElement->appendChild($this->crearElementoTexto('CodigoTarifaIVA', (string) $linea->impuesto_codigo_tarifa));
            }

            $rawTarifa = $linea->getRawOriginal('impuesto_tarifa');
            if ($rawTarifa !== null && $rawTarifa !== '') {
                $impuestoElement->appendChild($this->crearElementoTexto('Tarifa', $this->formatearTarifa($rawTarifa)));
            }

            if ($linea->factor_calculo_iva !== null && bccomp($this->aDecimalBc($linea->factor_calculo_iva), '0', 4) > 0) {
                $impuestoElement->appendChild($this->crearElementoTexto('FactorCalculoIVA', $this->formatearDecimalConEscala($linea->factor_calculo_iva, 4)));
            }

            $impuestoElement->appendChild($this->crearElementoTexto('Monto', $this->formatearDecimal($linea->impuesto_monto ?? '0')));

            if (in_array($this->tipoComprobante, ['02', '03', '09'], true) && bccomp($this->aDecimalBc($linea->monto_exportacion), '0', 5) > 0) {
                $impuestoElement->appendChild($this->crearElementoTexto('MontoExportacion', $this->formatearDecimal($linea->monto_exportacion)));
            }

            if ($this->tipoComprobante !== '09' && $this->tipoComprobante !== '10' && bccomp($this->aDecimalBc($linea->exoneracion_monto), '0', 5) > 0) {
                $this->agregarExoneracionLegacy($impuestoElement, $linea);
            }

            $lineaDetalle->appendChild($impuestoElement);
            return;
        }

        if ($obligatorio) {
            // XSD v4.4 exige al menos 1 nodo <Impuesto> (Tarifa 0% Exento: Codigo=01, CodigoTarifaIVA=01)
            $impuestoExento = $this->crearElemento('Impuesto');
            $impuestoExento->appendChild($this->crearElementoTexto('Codigo', '01'));
            $impuestoExento->appendChild($this->crearElementoTexto('CodigoTarifaIVA', '01'));
            $impuestoExento->appendChild($this->crearElementoTexto('Tarifa', '0.00'));
            $impuestoExento->appendChild($this->crearElementoTexto('Monto', '0.00000'));
            $lineaDetalle->appendChild($impuestoExento);
        }
    }

    /**
     * Agregar un elemento Impuesto desde el modelo normalizado
     */
    protected function agregarImpuestoElement(DOMElement $parent, FeLineaImpuesto $impuesto): void
    {
        $impuestoElement = $this->crearElemento('Impuesto');
        $impuestoElement->appendChild($this->crearElementoTexto('Codigo', (string) $impuesto->codigo));

        if ($impuesto->codigo === '99' && $impuesto->codigo_impuesto_otro) {
            $impuestoElement->appendChild($this->crearElementoTexto('CodigoImpuestoOTRO', mb_substr((string) $impuesto->codigo_impuesto_otro, 0, 100)));
        }

        if ($impuesto->codigo_tarifa_iva) {
            $impuestoElement->appendChild($this->crearElementoTexto('CodigoTarifaIVA', (string) $impuesto->codigo_tarifa_iva));
        }

        if ($impuesto->tarifa !== null) {
            $impuestoElement->appendChild($this->crearElementoTexto('Tarifa', $this->formatearTarifa($impuesto->tarifa)));
        }

        if ($impuesto->factor_calculo_iva !== null && bccomp($this->aDecimalBc($impuesto->factor_calculo_iva), '0', 4) > 0) {
            $impuestoElement->appendChild($this->crearElementoTexto('FactorCalculoIVA', $this->formatearDecimalConEscala($impuesto->factor_calculo_iva, 4)));
        }

        // DatosImpuestoEspecifico (no existe en REP '10')
        if ($this->tipoComprobante !== '10' && $impuesto->tiene_impuesto_especifico) {
            $datosEspecifico = $this->crearElemento('DatosImpuestoEspecifico');

            if ($impuesto->cantidad_unidad_medida !== null) {
                $datosEspecifico->appendChild($this->crearElementoTexto('CantidadUnidadMedida', $this->formatearDecimalConEscala($impuesto->cantidad_unidad_medida, 2)));
            }
            if ($impuesto->porcentaje !== null) {
                $datosEspecifico->appendChild($this->crearElementoTexto('Porcentaje', $this->formatearDecimalConEscala($impuesto->porcentaje, 2)));
            }
            if ($impuesto->proporcion !== null) {
                $datosEspecifico->appendChild($this->crearElementoTexto('Proporcion', $this->formatearDecimal($impuesto->proporcion)));
            }
            if ($impuesto->volumen_unidad_consumo !== null) {
                $datosEspecifico->appendChild($this->crearElementoTexto('VolumenUnidadConsumo', $this->formatearDecimalConEscala($impuesto->volumen_unidad_consumo, 2)));
            }
            if ($impuesto->impuesto_unidad !== null) {
                $datosEspecifico->appendChild($this->crearElementoTexto('ImpuestoUnidad', $this->formatearDecimal($impuesto->impuesto_unidad)));
            }

            $impuestoElement->appendChild($datosEspecifico);
        }

        $impuestoElement->appendChild($this->crearElementoTexto('Monto', $this->formatearDecimal($impuesto->monto)));

        if (in_array($this->tipoComprobante, ['02', '03', '09'], true) && bccomp($this->aDecimalBc($impuesto->monto_exportacion), '0', 5) > 0) {
            $impuestoElement->appendChild($this->crearElementoTexto('MontoExportacion', $this->formatearDecimal($impuesto->monto_exportacion)));
        }

        // Exoneración (existe en FE/ND/NC/TE/FEC; no en FEE '09' ni REP '10')
        if (!in_array($this->tipoComprobante, ['09', '10'], true) && $impuesto->tiene_exoneracion) {
            $this->agregarExoneracionElement(
                $impuestoElement,
                (string) ($impuesto->exoneracion_tipo_documento ?? '01'),
                $impuesto->exoneracion_tipo_documento_otro,
                (string) ($impuesto->exoneracion_numero_documento ?? ''),
                $impuesto->exoneracion_articulo,
                $impuesto->exoneracion_inciso,
                (string) ($impuesto->exoneracion_nombre_institucion ?? '01'),
                $impuesto->exoneracion_nombre_institucion_otros,
                $impuesto->exoneracion_fecha_emision,
                $impuesto->exoneracion_tarifa_exonerada ?? $impuesto->exoneracion_porcentaje ?? $impuesto->tarifa ?? 0,
                $impuesto->exoneracion_monto ?? 0
            );
        }

        $parent->appendChild($impuestoElement);
    }

    /**
     * Agregar exoneración desde campos legacy en FeLineaDetalle
     */
    protected function agregarExoneracionLegacy(DOMElement $impuestoElement, FeLineaDetalle $linea): void
    {
        $this->agregarExoneracionElement(
            $impuestoElement,
            (string) ($linea->exoneracion_tipo_documento ?? '01'),
            $linea->exoneracion_tipo_documento_otro,
            (string) ($linea->exoneracion_numero_documento ?? ''),
            $linea->exoneracion_articulo,
            $linea->exoneracion_inciso,
            (string) ($linea->exoneracion_nombre_institucion ?? '01'),
            $linea->exoneracion_nombre_institucion_otros,
            $linea->exoneracion_fecha_emision,
            $linea->exoneracion_tarifa_exonerada ?? $linea->exoneracion_porcentaje ?? $linea->impuesto_tarifa ?? 0,
            $linea->exoneracion_monto ?? 0
        );
    }

    /**
     * Construir nodo <Exoneracion> estrictamente conforme a ExoneracionType v4.4
     */
    protected function agregarExoneracionElement(
        DOMElement $impuestoElement,
        string $tipoDoc,
        ?string $tipoDocOtro,
        string $numeroDoc,
        mixed $articulo,
        mixed $inciso,
        string $nombreInstitucionRaw,
        ?string $nombreInstitucionOtrosRaw,
        mixed $fechaEmision,
        mixed $tarifaExonerada,
        mixed $montoExoneracion
    ): void {
        $exoneracion = $this->crearElemento('Exoneracion');

        $exoneracion->appendChild($this->crearElementoTexto('TipoDocumentoEX1', $tipoDoc));

        if ($tipoDoc === '99' && $tipoDocOtro) {
            $exoneracion->appendChild($this->crearElementoTexto('TipoDocumentoOTRO', mb_substr($tipoDocOtro, 0, 100)));
        }

        $exoneracion->appendChild($this->crearElementoTexto('NumeroDocumento', mb_substr($numeroDoc, 0, 40)));

        if ($articulo !== null && (string) $articulo !== '') {
            $exoneracion->appendChild($this->crearElementoTexto('Articulo', (string) $articulo));
        }

        if ($inciso !== null && (string) $inciso !== '') {
            $exoneracion->appendChild($this->crearElementoTexto('Inciso', (string) $inciso));
        }

        [$codigoInstitucion, $institucionOtros] = $this->normalizarInstitucionExoneracion(
            $nombreInstitucionRaw,
            $nombreInstitucionOtrosRaw
        );
        $exoneracion->appendChild($this->crearElementoTexto('NombreInstitucion', $codigoInstitucion));

        if ($codigoInstitucion === '99' && $institucionOtros !== null && $institucionOtros !== '') {
            $exoneracion->appendChild($this->crearElementoTexto('NombreInstitucionOtros', mb_substr($institucionOtros, 0, 160)));
        }

        $fechaIso = $this->formatearFechaIso8601($fechaEmision);
        $exoneracion->appendChild($this->crearElementoTexto('FechaEmisionEX', $fechaIso));

        // Etiqueta exacta XSD v4.4: TarifaExonerada (PascalCase, totalDigits=4, fractionDigits=2)
        $exoneracion->appendChild($this->crearElementoTexto('TarifaExonerada', $this->formatearTarifa($tarifaExonerada)));
        $exoneracion->appendChild($this->crearElementoTexto('MontoExoneracion', $this->formatearDecimal($montoExoneracion)));

        $impuestoElement->appendChild($exoneracion);
    }

    /**
     * Normalizar NombreInstitucion al enum oficial de 2 dígitos v4.4 ('01'..'12','99')
     *
     * @return array{0: string, 1: ?string}
     */
    protected function normalizarInstitucionExoneracion(string $raw, ?string $otros): array
    {
        $trimmed = trim($raw);
        if (in_array($trimmed, self::INSTITUCIONES_EXONERACION_VALIDAS, true)) {
            return [$trimmed, $otros];
        }

        $lower = mb_strtolower($trimmed);
        if (isset(self::MAPA_INSTITUCIONES_EXONERACION[$lower])) {
            return [self::MAPA_INSTITUCIONES_EXONERACION[$lower], $otros];
        }

        return ['99', $otros ?: ($trimmed !== '' ? $trimmed : 'Otra institución')];
    }

    /**
     * Calcular ImpuestoNeto de una línea en aritmética exacta bcmath escala 5
     */
    protected function calcularImpuestoNetoLineaBc(FeLineaDetalle $linea): string
    {
        if ($linea->impuestos->isNotEmpty()) {
            $neto = '0.00000';
            foreach ($linea->impuestos as $impuesto) {
                $monto = $this->aDecimalBc($impuesto->monto);
                $exoneracion = $this->aDecimalBc($impuesto->exoneracion_monto);
                $impNeto = bcsub($monto, $exoneracion, 5);
                if (bccomp($impNeto, '0', 5) < 0) {
                    $impNeto = '0.00000';
                }
                $neto = bcadd($neto, $impNeto, 5);
            }
            return $neto;
        }

        $rawImpuestoNeto = $linea->getRawOriginal('impuesto_neto');
        if ($rawImpuestoNeto !== null && $rawImpuestoNeto !== '') {
            return $this->aDecimalBc($rawImpuestoNeto);
        }

        $monto = $this->aDecimalBc($linea->impuesto_monto);
        $exoneracion = $this->aDecimalBc($linea->exoneracion_monto);
        $neto = bcsub($monto, $exoneracion, 5);

        return bccomp($neto, '0', 5) < 0 ? '0.00000' : $neto;
    }

    /**
     * Calcular BaseImponible = Subtotal + ImpSelectivoConsumo(02) + ImpCemento(12) en bcmath escala 5
     */
    protected function calcularBaseImponibleBc(FeLineaDetalle $linea): string
    {
        $base = $this->aDecimalBc($linea->subtotal);

        if ($linea->impuestos->isNotEmpty()) {
            foreach ($linea->impuestos as $impuesto) {
                if (in_array($impuesto->codigo, ['02', '12'], true)) {
                    $base = bcadd($base, $this->aDecimalBc($impuesto->monto), 5);
                }
            }
        }

        return $base;
    }

    /**
     * Agregar ResumenFactura v4.4 adaptado exactamente al esquema XSD del tipo de comprobante
     */
    protected function agregarResumenFactura(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $resumen = $this->crearElemento('ResumenFactura');

        // CodigoTipoMoneda
        $codigoTipoMoneda = $this->crearElemento('CodigoTipoMoneda');
        $codigoTipoMoneda->appendChild($this->crearElementoTexto('CodigoMoneda', (string) ($comprobante->moneda ?: 'CRC')));
        $codigoTipoMoneda->appendChild($this->crearElementoTexto('TipoCambio', $this->formatearDecimal($comprobante->tipo_cambio ?? '1')));
        $resumen->appendChild($codigoTipoMoneda);

        // En REP ('10'), ResumenFactura solo tiene: CodigoTipoMoneda, TotalVenta, TotalVentaNeta,
        // TotalDesgloseImpuesto, TotalImpuesto, MedioPago, TotalComprobante
        if ($this->tipoComprobante === '10') {
            $resumen->appendChild($this->crearElementoTexto('TotalVenta', $this->formatearDecimal($comprobante->total_venta)));
            $resumen->appendChild($this->crearElementoTexto('TotalVentaNeta', $this->formatearDecimal($comprobante->total_venta_neta)));
            $this->agregarTotalDesgloseImpuesto($resumen, $comprobante);
            $resumen->appendChild($this->crearElementoTexto('TotalImpuesto', $this->formatearDecimal($comprobante->total_impuesto)));
            $this->agregarMedioPagoEnResumen($resumen, $comprobante);
            $resumen->appendChild($this->crearElementoTexto('TotalComprobante', $this->formatearDecimal($comprobante->total_comprobante)));
            $parent->appendChild($resumen);
            return;
        }

        $esExportacion = $this->tipoComprobante === '09';
        $esCompra = $this->tipoComprobante === '08';

        if (bccomp($this->aDecimalBc($comprobante->total_servicios_gravados), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalServGravados', $this->formatearDecimal($comprobante->total_servicios_gravados)));
        }

        if (bccomp($this->aDecimalBc($comprobante->total_servicios_exentos), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalServExentos', $this->formatearDecimal($comprobante->total_servicios_exentos)));
        }

        if (!$esExportacion && bccomp($this->aDecimalBc($comprobante->total_servicios_exonerados), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalServExonerado', $this->formatearDecimal($comprobante->total_servicios_exonerados)));
        }

        if (!$esExportacion && bccomp($this->aDecimalBc($comprobante->total_servicios_no_sujeto), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalServNoSujeto', $this->formatearDecimal($comprobante->total_servicios_no_sujeto)));
        }

        if (bccomp($this->aDecimalBc($comprobante->total_mercancias_gravadas), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalMercanciasGravadas', $this->formatearDecimal($comprobante->total_mercancias_gravadas)));
        }

        if (bccomp($this->aDecimalBc($comprobante->total_mercancias_exentas), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalMercanciasExentas', $this->formatearDecimal($comprobante->total_mercancias_exentas)));
        }

        if (!$esExportacion && bccomp($this->aDecimalBc($comprobante->total_mercancias_exoneradas), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalMercExonerada', $this->formatearDecimal($comprobante->total_mercancias_exoneradas)));
        }

        if (!$esExportacion && bccomp($this->aDecimalBc($comprobante->total_mercancias_no_sujeta), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalMercNoSujeta', $this->formatearDecimal($comprobante->total_mercancias_no_sujeta)));
        }

        $resumen->appendChild($this->crearElementoTexto('TotalGravado', $this->formatearDecimal($comprobante->total_gravado)));
        $resumen->appendChild($this->crearElementoTexto('TotalExento', $this->formatearDecimal($comprobante->total_exento)));

        if (!$esExportacion && bccomp($this->aDecimalBc($comprobante->total_exonerado), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalExonerado', $this->formatearDecimal($comprobante->total_exonerado)));
        }

        if (!$esExportacion && bccomp($this->aDecimalBc($comprobante->total_no_sujeto), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalNoSujeto', $this->formatearDecimal($comprobante->total_no_sujeto)));
        }

        $resumen->appendChild($this->crearElementoTexto('TotalVenta', $this->formatearDecimal($comprobante->total_venta)));

        if (bccomp($this->aDecimalBc($comprobante->total_descuentos), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalDescuentos', $this->formatearDecimal($comprobante->total_descuentos)));
        }

        $resumen->appendChild($this->crearElementoTexto('TotalVentaNeta', $this->formatearDecimal($comprobante->total_venta_neta)));

        // TotalDesgloseImpuesto (agrupado por Codigo + CodigoTarifaIVA, neto tras exoneraciones)
        $this->agregarTotalDesgloseImpuesto($resumen, $comprobante);

        $resumen->appendChild($this->crearElementoTexto('TotalImpuesto', $this->formatearDecimal($comprobante->total_impuesto)));

        if (bccomp($this->aDecimalBc($comprobante->total_imp_asum_emisor_fabrica), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalImpAsumEmisorFabrica', $this->formatearDecimal($comprobante->total_imp_asum_emisor_fabrica)));
        }

        // TotalIVADevuelto solo existe en FE ('01'), ND ('02'), NC ('03'), TE ('04')
        if (!$esExportacion && !$esCompra && bccomp($this->aDecimalBc($comprobante->total_iva_devuelto), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalIVADevuelto', $this->formatearDecimal($comprobante->total_iva_devuelto)));
        }

        if (bccomp($this->aDecimalBc($comprobante->total_otros_cargos), '0', 5) > 0) {
            $resumen->appendChild($this->crearElementoTexto('TotalOtrosCargos', $this->formatearDecimal($comprobante->total_otros_cargos)));
        }

        $this->agregarMedioPagoEnResumen($resumen, $comprobante);

        $resumen->appendChild($this->crearElementoTexto('TotalComprobante', $this->formatearDecimal($comprobante->total_comprobante)));

        $parent->appendChild($resumen);
    }

    /**
     * MedioPago en ResumenFactura {0..4} ({1..4} en REP '10')
     */
    protected function agregarMedioPagoEnResumen(DOMElement $resumen, ComprobanteElectronicoFe $comprobante): void
    {
        if ($comprobante->mediosPago->isNotEmpty()) {
            foreach ($comprobante->mediosPago->take(4) as $medio) {
                $medioPago = $this->crearElemento('MedioPago');
                $medioPago->appendChild($this->crearElementoTexto('TipoMedioPago', (string) $medio->tipo_medio_pago));

                if ($medio->tipo_medio_pago === '99' && $medio->medio_pago_otros) {
                    $medioPago->appendChild($this->crearElementoTexto('MedioPagoOtros', mb_substr((string) $medio->medio_pago_otros, 0, 100)));
                }

                $medioPago->appendChild($this->crearElementoTexto('TotalMedioPago', $this->formatearDecimal($medio->total_medio_pago)));
                $resumen->appendChild($medioPago);
            }
            return;
        }

        $medioPago = $this->crearElemento('MedioPago');
        $medioPago->appendChild($this->crearElementoTexto('TipoMedioPago', (string) ($comprobante->medio_pago ?: '01')));
        $medioPago->appendChild($this->crearElementoTexto('TotalMedioPago', $this->formatearDecimal($comprobante->total_comprobante)));
        $resumen->appendChild($medioPago);
    }

    /**
     * Agregar TotalDesgloseImpuesto (v4.4) en bcmath escala 5 con etiqueta oficial <TotalMontoImpuesto>
     * restando exoneracion_monto para reportar el impuesto neto efectivamente cobrado.
     */
    protected function agregarTotalDesgloseImpuesto(DOMElement $resumen, ComprobanteElectronicoFe $comprobante): void
    {
        /** @var array<string, array{codigo: string, codigo_tarifa: string, monto: string}> $impuestosAgrupados */
        $impuestosAgrupados = [];

        foreach ($comprobante->lineasDetalle as $linea) {
            if ($linea->impuestos->isNotEmpty()) {
                foreach ($linea->impuestos as $impuesto) {
                    $codigo = (string) ($impuesto->codigo ?: '01');
                    $codigoTarifa = (string) ($impuesto->codigo_tarifa_iva ?? '');
                    $key = $codigo . '|' . $codigoTarifa;

                    $montoBruto = $this->aDecimalBc($impuesto->monto);
                    $montoExo = $this->aDecimalBc($impuesto->exoneracion_monto);
                    $montoNeto = bcsub($montoBruto, $montoExo, 5);
                    if (bccomp($montoNeto, '0', 5) < 0) {
                        $montoNeto = '0.00000';
                    }

                    if (!isset($impuestosAgrupados[$key])) {
                        $impuestosAgrupados[$key] = [
                            'codigo' => $codigo,
                            'codigo_tarifa' => $codigoTarifa,
                            'monto' => '0.00000',
                        ];
                    }

                    $impuestosAgrupados[$key]['monto'] = bcadd($impuestosAgrupados[$key]['monto'], $montoNeto, 5);
                }
            } elseif (bccomp($this->aDecimalBc($linea->impuesto_monto), '0', 5) > 0) {
                $codigo = (string) ($linea->impuesto_codigo ?: '01');
                $codigoTarifa = (string) ($linea->impuesto_codigo_tarifa ?? '');
                $key = $codigo . '|' . $codigoTarifa;

                $montoBruto = $this->aDecimalBc($linea->impuesto_monto);
                $montoExo = $this->aDecimalBc($linea->exoneracion_monto);
                $montoNeto = bcsub($montoBruto, $montoExo, 5);
                if (bccomp($montoNeto, '0', 5) < 0) {
                    $montoNeto = '0.00000';
                }

                if (!isset($impuestosAgrupados[$key])) {
                    $impuestosAgrupados[$key] = [
                        'codigo' => $codigo,
                        'codigo_tarifa' => $codigoTarifa,
                        'monto' => '0.00000',
                    ];
                }

                $impuestosAgrupados[$key]['monto'] = bcadd($impuestosAgrupados[$key]['monto'], $montoNeto, 5);
            }
        }

        foreach ($impuestosAgrupados as $grupo) {
            $desglose = $this->crearElemento('TotalDesgloseImpuesto');
            $desglose->appendChild($this->crearElementoTexto('Codigo', $grupo['codigo']));

            if ($grupo['codigo_tarifa'] !== '') {
                $desglose->appendChild($this->crearElementoTexto('CodigoTarifaIVA', $grupo['codigo_tarifa']));
            }

            // Etiqueta oficial XSD v4.4: TotalMontoImpuesto (neto de exoneraciones)
            $desglose->appendChild($this->crearElementoTexto('TotalMontoImpuesto', $this->formatearDecimal($grupo['monto'])));
            $resumen->appendChild($desglose);
        }
    }

    /**
     * Agregar InformacionReferencia conforme al XSD v4.4 (<TipoDocIR>, <FechaEmisionIR>)
     */
    protected function agregarInformacionReferencia(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        if ($comprobante->informacionReferencia->isNotEmpty()) {
            foreach ($comprobante->informacionReferencia->take(10) as $ref) {
                $infoRefElement = $this->crearElemento('InformacionReferencia');
                $infoRefElement->appendChild($this->crearElementoTexto('TipoDocIR', (string) $ref->tipo_doc));

                if ($ref->tipo_doc === '99' && $ref->tipo_doc_otro) {
                    $infoRefElement->appendChild($this->crearElementoTexto('TipoDocRefOTRO', mb_substr((string) $ref->tipo_doc_otro, 0, 100)));
                }

                $infoRefElement->appendChild($this->crearElementoTexto('Numero', mb_substr((string) $ref->numero, 0, 50)));
                $infoRefElement->appendChild($this->crearElementoTexto('FechaEmisionIR', $this->formatearFechaIso8601($ref->fecha_emision)));
                $infoRefElement->appendChild($this->crearElementoTexto('Codigo', (string) $ref->codigo));

                if ($ref->codigo === '99' && $ref->codigo_referencia_otro) {
                    $infoRefElement->appendChild($this->crearElementoTexto('CodigoReferenciaOTRO', mb_substr((string) $ref->codigo_referencia_otro, 0, 100)));
                }

                if ($ref->razon) {
                    $infoRefElement->appendChild($this->crearElementoTexto('Razon', mb_substr((string) $ref->razon, 0, 180)));
                }

                $parent->appendChild($infoRefElement);
            }
            return;
        }

        // Fallback: metadata['documento_referencia'] (soportado para NC, ND, FEC, REP)
        if (!isset($comprobante->metadata['documento_referencia']) || !is_array($comprobante->metadata['documento_referencia'])) {
            return;
        }

        $infoRef = $comprobante->metadata['documento_referencia'];
        $informacionReferencia = $this->crearElemento('InformacionReferencia');

        $tipoDocValue = (string) ($infoRef['tipo_documento'] ?? $infoRef['tipo_doc'] ?? '01');
        $informacionReferencia->appendChild($this->crearElementoTexto('TipoDocIR', $tipoDocValue));

        if ($tipoDocValue === '99' && !empty($infoRef['tipo_documento_otro'])) {
            $informacionReferencia->appendChild($this->crearElementoTexto('TipoDocRefOTRO', mb_substr((string) $infoRef['tipo_documento_otro'], 0, 100)));
        }

        $informacionReferencia->appendChild($this->crearElementoTexto('Numero', mb_substr((string) ($infoRef['numero'] ?? ''), 0, 50)));
        $informacionReferencia->appendChild($this->crearElementoTexto('FechaEmisionIR', $this->formatearFechaIso8601($infoRef['fecha_emision'] ?? now())));

        $codigoValue = (string) ($infoRef['codigo'] ?? '01');
        $informacionReferencia->appendChild($this->crearElementoTexto('Codigo', $codigoValue));

        if ($codigoValue === '99' && !empty($infoRef['codigo_referencia_otro'])) {
            $informacionReferencia->appendChild($this->crearElementoTexto('CodigoReferenciaOTRO', mb_substr((string) $infoRef['codigo_referencia_otro'], 0, 100)));
        }

        if (!empty($infoRef['razon'])) {
            $informacionReferencia->appendChild($this->crearElementoTexto('Razon', mb_substr((string) $infoRef['razon'], 0, 180)));
        }

        $parent->appendChild($informacionReferencia);
    }

    /**
     * Agregar OtrosCargos {0..15}
     */
    protected function agregarOtrosCargos(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        if ($comprobante->otrosCargos->isEmpty()) {
            return;
        }

        foreach ($comprobante->otrosCargos->take(15) as $cargo) {
            $otrosCargos = $this->crearElemento('OtrosCargos');
            $otrosCargos->appendChild($this->crearElementoTexto('TipoDocumentoOC', (string) $cargo->tipo_documento_oc));

            if ($cargo->tipo_documento_oc === '99' && $cargo->tipo_documento_otros) {
                $otrosCargos->appendChild($this->crearElementoTexto('TipoDocumentoOTROS', mb_substr((string) $cargo->tipo_documento_otros, 0, 100)));
            }

            if ($cargo->tercero_numero_identificacion) {
                $identificacionTercero = $this->crearElemento('IdentificacionTercero');
                $identificacionTercero->appendChild($this->crearElementoTexto('Tipo', (string) ($cargo->tercero_tipo_identificacion ?? '01')));
                $identificacionTercero->appendChild($this->crearElementoTexto('Numero', mb_substr((string) $cargo->tercero_numero_identificacion, 0, 20)));
                $otrosCargos->appendChild($identificacionTercero);

                if ($cargo->nombre_tercero) {
                    $otrosCargos->appendChild($this->crearElementoTexto('NombreTercero', mb_substr((string) $cargo->nombre_tercero, 0, 100)));
                }
            }

            $otrosCargos->appendChild($this->crearElementoTexto('Detalle', mb_substr((string) $cargo->detalle, 0, 160)));

            if ($cargo->porcentaje_oc !== null && bccomp($this->aDecimalBc($cargo->porcentaje_oc), '0', 5) > 0) {
                $otrosCargos->appendChild($this->crearElementoTexto('PorcentajeOC', $this->formatearDecimal($cargo->porcentaje_oc)));
            }

            $otrosCargos->appendChild($this->crearElementoTexto('MontoCargo', $this->formatearDecimal($cargo->monto_cargo)));
            $parent->appendChild($otrosCargos);
        }
    }

    /**
     * Agregar sección Otros (OtroTexto y OtroContenido)
     */
    protected function agregarOtros(DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $metadata = $comprobante->metadata ?? [];
        $tieneOtroTexto = !empty($metadata['otros']) && is_array($metadata['otros']);
        $tieneOtroContenido = !empty($metadata['otros_contenido']) && is_array($metadata['otros_contenido']);

        if (!$tieneOtroTexto && !$tieneOtroContenido) {
            return;
        }

        $otros = $this->crearElemento('Otros');

        if ($tieneOtroTexto) {
            foreach ($metadata['otros'] as $otro) {
                $otros->appendChild($this->crearElementoTexto('OtroTexto', mb_substr((string) $otro, 0, 500)));
            }
        }

        if ($tieneOtroContenido) {
            foreach ($metadata['otros_contenido'] as $contenido) {
                $otros->appendChild($this->crearElementoTexto('OtroContenido', mb_substr((string) $contenido, 0, 500)));
            }
        }

        $parent->appendChild($otros);
    }

    /**
     * Agregar CodigoComercial {0..5}
     */
    protected function agregarCodigosComerciales(DOMElement $lineaDetalle, FeLineaDetalle $linea): void
    {
        if ($linea->codigosComerciales->isNotEmpty()) {
            foreach ($linea->codigosComerciales->sortBy('orden')->take(5) as $codigoComercial) {
                $elemento = $this->crearElemento('CodigoComercial');
                $elemento->appendChild($this->crearElementoTexto('Tipo', (string) $codigoComercial->tipo));
                $elemento->appendChild($this->crearElementoTexto('Codigo', mb_substr((string) $codigoComercial->codigo, 0, 20)));
                $lineaDetalle->appendChild($elemento);
            }
            return;
        }

        if ($linea->codigo) {
            $elemento = $this->crearElemento('CodigoComercial');
            $elemento->appendChild($this->crearElementoTexto('Tipo', (string) ($linea->codigo_tipo ?? '04')));
            $elemento->appendChild($this->crearElementoTexto('Codigo', mb_substr((string) $linea->codigo, 0, 20)));
            $lineaDetalle->appendChild($elemento);
        }
    }

    /**
     * Agregar DetalleSurtido conforme exactamente al XSD v4.4 (LineaDetalleSurtido {1..20})
     */
    protected function agregarDetalleSurtido(DOMElement $lineaDetalle, FeLineaDetalle $linea): void
    {
        if ($linea->detalleSurtido->isEmpty()) {
            return;
        }

        $detalleSurtidoElement = $this->crearElemento('DetalleSurtido');

        foreach ($linea->detalleSurtido->sortBy('numero_linea_surtido')->take(20) as $surtido) {
            $lineaSurtido = $this->crearElemento('LineaDetalleSurtido');

            $cabysSurtido = str_pad(
                substr(preg_replace('/\D/', '', (string) $surtido->codigo_cabys_surtido) ?? '', 0, 13),
                13,
                '0',
                STR_PAD_RIGHT
            );
            $lineaSurtido->appendChild($this->crearElementoTexto('CodigoCABYSSurtido', $cabysSurtido));
            $lineaSurtido->appendChild($this->crearElementoTexto('CantidadSurtido', $this->formatearCantidad($surtido->cantidad_surtido)));
            $lineaSurtido->appendChild($this->crearElementoTexto('UnidadMedidaSurtido', (string) ($surtido->unidad_medida_surtido ?: 'Unid')));
            $lineaSurtido->appendChild($this->crearElementoTexto('DetalleSurtido', mb_substr((string) $surtido->detalle_surtido, 0, 200)));
            $lineaSurtido->appendChild($this->crearElementoTexto('PrecioUnitarioSurtido', $this->formatearDecimal($surtido->precio_unitario_surtido)));
            $lineaSurtido->appendChild($this->crearElementoTexto('MontoTotalSurtido', $this->formatearDecimal($surtido->monto_total_surtido)));

            if (bccomp($this->aDecimalBc($surtido->monto_descuento_surtido), '0', 5) > 0) {
                $descSurtido = $this->crearElemento('DescuentoSurtido');
                $descSurtido->appendChild($this->crearElementoTexto('MontoDescuentoSurtido', $this->formatearDecimal($surtido->monto_descuento_surtido)));
                $descSurtido->appendChild($this->crearElementoTexto('CodigoDescuentoSurtido', '07'));
                $lineaSurtido->appendChild($descSurtido);
            }

            $lineaSurtido->appendChild($this->crearElementoTexto('SubTotalSurtido', $this->formatearDecimal($surtido->subtotal_surtido)));

            // BaseImponibleSurtido (obligatorio en FE/ND/NC/TE; omitido en FEE '09')
            if ($this->tipoComprobante !== '09') {
                $lineaSurtido->appendChild($this->crearElementoTexto('BaseImponibleSurtido', $this->formatearDecimal($surtido->subtotal_surtido)));
            }

            // ImpuestoSurtido {1..1000}
            if ($surtido->impuestos->isNotEmpty()) {
                foreach ($surtido->impuestos as $impuesto) {
                    $this->agregarImpuestoSurtidoElement($lineaSurtido, $impuesto);
                }
            } else {
                $impuestoExento = $this->crearElemento('ImpuestoSurtido');
                $impuestoExento->appendChild($this->crearElementoTexto('CodigoImpuestoSurtido', '01'));
                $impuestoExento->appendChild($this->crearElementoTexto('CodigoTarifaIVASurtido', '01'));
                $impuestoExento->appendChild($this->crearElementoTexto('TarifaSurtido', '0.00'));
                $impuestoExento->appendChild($this->crearElementoTexto('MontoImpuestoSurtido', '0.00000'));
                $lineaSurtido->appendChild($impuestoExento);
            }

            $detalleSurtidoElement->appendChild($lineaSurtido);
        }

        $lineaDetalle->appendChild($detalleSurtidoElement);
    }

    /**
     * Agregar un elemento ImpuestoSurtido con etiquetas exactas del XSD v4.4
     */
    protected function agregarImpuestoSurtidoElement(DOMElement $parent, FeSurtidoImpuesto $impuesto): void
    {
        $impuestoElement = $this->crearElemento('ImpuestoSurtido');
        $impuestoElement->appendChild($this->crearElementoTexto('CodigoImpuestoSurtido', (string) $impuesto->codigo));

        if ($impuesto->codigo_tarifa_iva) {
            $impuestoElement->appendChild($this->crearElementoTexto('CodigoTarifaIVASurtido', (string) $impuesto->codigo_tarifa_iva));
        }

        if ($impuesto->tarifa !== null) {
            $impuestoElement->appendChild($this->crearElementoTexto('TarifaSurtido', $this->formatearTarifa($impuesto->tarifa)));
        }

        $impuestoElement->appendChild($this->crearElementoTexto('MontoImpuestoSurtido', $this->formatearDecimal($impuesto->monto)));
        $parent->appendChild($impuestoElement);
    }

    /**
     * Normalizar valor numérico a string decimal bcmath con la escala indicada
     */
    protected function aDecimalBc(float|string|int|null $valor, int $escala = 5): string
    {
        if ($valor === null || $valor === '') {
            return '0.' . str_repeat('0', $escala);
        }

        if (is_int($valor)) {
            return $valor . '.' . str_repeat('0', $escala);
        }

        if (is_float($valor)) {
            return number_format($valor, $escala, '.', '');
        }

        $limpio = trim($valor);
        if (!is_numeric($limpio)) {
            return '0.' . str_repeat('0', $escala);
        }

        return bcadd($limpio, '0', $escala);
    }

    /**
     * Formatear decimal monetario para XML (DecimalDineroType: 5 decimales vía bcmath)
     */
    protected function formatearDecimal(float|string|int|null $valor): string
    {
        return $this->formatearDecimalConEscala($valor, 5);
    }

    /**
     * Formatear cantidad para XML (fractionDigits=3)
     */
    protected function formatearCantidad(float|string|int|null $valor): string
    {
        return $this->formatearDecimalConEscala($valor, 3);
    }

    /**
     * Formatear tarifa porcentual para XML (totalDigits=4, fractionDigits=2)
     */
    protected function formatearTarifa(float|string|int|null $valor): string
    {
        return $this->formatearDecimalConEscala($valor, 2);
    }

    /**
     * Formatear decimal con escala exacta usando bcmath (redondeo mitad hacia arriba)
     */
    protected function formatearDecimalConEscala(float|string|int|null $valor, int $escala): string
    {
        $raw = $this->aDecimalBc($valor, $escala + 1);
        if (bccomp($raw, '0', $escala + 1) < 0) {
            $raw = '0.' . str_repeat('0', $escala + 1);
        }

        $factor = '0.' . str_repeat('0', $escala) . '5';
        $rounded = bcadd($raw, $factor, $escala + 1);

        return bcadd($rounded, '0', $escala);
    }

    /**
     * Formatear fecha a xs:dateTime ISO 8601 con zona horaria Costa Rica
     */
    protected function formatearFechaIso8601(mixed $fecha): string
    {
        if ($fecha instanceof \DateTimeInterface) {
            return $fecha->format('Y-m-d\TH:i:sP');
        }

        if (is_string($fecha) && trim($fecha) !== '') {
            try {
                return Carbon::parse($fecha, 'America/Costa_Rica')->format('Y-m-d\TH:i:sP');
            } catch (\Throwable) {
                return Carbon::now('America/Costa_Rica')->format('Y-m-d\TH:i:sP');
            }
        }

        return Carbon::now('America/Costa_Rica')->format('Y-m-d\TH:i:sP');
    }

    /**
     * Normalizar Provincia (1 dígito 1..7)
     */
    protected function normalizarProvincia(mixed $provincia): string
    {
        $d = preg_replace('/\D/', '', (string) ($provincia ?? '1')) ?? '1';
        $d = ltrim($d, '0');

        return ($d !== '' && strlen($d) === 1) ? $d : '1';
    }

    /**
     * Normalizar Cantón / Distrito (exactamente 2 dígitos)
     */
    protected function normalizarDosDigitos(mixed $valor): string
    {
        $d = preg_replace('/\D/', '', (string) ($valor ?? '01')) ?? '01';
        if ($d === '' || (int) $d < 1) {
            return '01';
        }

        return str_pad(substr($d, 0, 2), 2, '0', STR_PAD_LEFT);
    }
}
