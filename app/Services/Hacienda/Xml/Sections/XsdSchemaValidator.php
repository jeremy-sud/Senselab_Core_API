<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml\Sections;

use App\Exceptions\HaciendaException;
use App\Services\Hacienda\Xml\XadesEpesSigner;
use App\Services\Hacienda\Xml\XadesSignatureProfile;
use DOMDocument;
use DOMElement;

/**
 * Validador estricto contra los 9 esquemas XSD oficiales de Hacienda CR v4.4.
 */
class XsdSchemaValidator
{
    /**
     * Validar un DOMDocument contra el esquema XSD oficial de Hacienda v4.4.
     *
     * @param string $tipoDocumento Código ('01','02','03','04','08','09','10','mensaje_receptor','mensaje_hacienda')
     * @param bool $requireSignature True exige <ds:Signature> presente; false tolera únicamente su ausencia pre-firma
     * @throws HaciendaException
     */
    public function validarContraXsd(DOMDocument $doc, string $tipoDocumento, bool $requireSignature = false): void
    {
        $xsdPath = $this->obtenerRutaXsd($tipoDocumento);

        if (!is_file($xsdPath)) {
            throw HaciendaException::xmlSchemaValidationFailed($tipoDocumento, [
                "Esquema XSD no encontrado en {$xsdPath}",
            ]);
        }

        $targetDoc = $doc;
        if (!$requireSignature && $doc->documentElement !== null) {
            $hasSignature = $doc->getElementsByTagNameNS(XadesEpesSigner::NS_DS, 'Signature')->length > 0;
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
     * Validar una cadena XML (firmada o sin firmar) contra el XSD oficial v4.4.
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
     * Resolver la ruta absoluta del archivo XSD oficial v4.4.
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
     * Crear un nodo <ds:Signature> estructuralmente válido únicamente sobre un clon en memoria
     * para validar documentos pre-firma contra los XSD oficiales v4.4 (que exigen ds:Signature minOccurs=1).
     */
    protected function crearStubSignatureParaValidacionXsd(DOMDocument $targetDoc): DOMElement
    {
        $profile = XadesSignatureProfile::fromConfig();
        $nsDs = XadesEpesSigner::NS_DS;
        $sig = $targetDoc->createElementNS($nsDs, 'ds:Signature');

        $signedInfo = $targetDoc->createElementNS($nsDs, 'ds:SignedInfo');

        $c14n = $targetDoc->createElementNS($nsDs, 'ds:CanonicalizationMethod');
        $c14n->setAttribute('Algorithm', $profile->canonicalizationMethodUri);
        $signedInfo->appendChild($c14n);

        $sigMethod = $targetDoc->createElementNS($nsDs, 'ds:SignatureMethod');
        $sigMethod->setAttribute('Algorithm', $profile->signatureMethodUri);
        $signedInfo->appendChild($sigMethod);

        $ref = $targetDoc->createElementNS($nsDs, 'ds:Reference');
        $ref->setAttribute('URI', '');
        $digestMethod = $targetDoc->createElementNS($nsDs, 'ds:DigestMethod');
        $digestMethod->setAttribute('Algorithm', $profile->digestMethodUri);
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
}
