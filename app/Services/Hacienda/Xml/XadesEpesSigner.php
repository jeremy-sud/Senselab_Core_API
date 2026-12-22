<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml;

use App\Exceptions\HaciendaException;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Log;
use OpenSSLAsymmetricKey;

/**
 * Firmador XAdES-EPES para Comprobantes Electrónicos Hacienda CR v4.4
 *
 * Implementa firma XAdES-EPES según ETSI TS 101 903 v1.3.2+
 * Requerido por Ministerio de Hacienda de Costa Rica (MH-DGT-RES-0027-2024).
 *
 * Características:
 * - Firma XMLDSig con perfil XAdES-EPES (Explicit Policy Electronic Signature)
 * - Empaquetado ENVELOPED
 * - Algoritmos: RSA-SHA256, SHA-256
 * - Canonicalización: Exclusive C14N in-tree sobre nodos adjuntos al documento
 * - Referencias firmadas: Documento (URI=""), KeyInfo (#keyinfo-...) y SignedProperties (#xades-...)
 * - SignaturePolicyIdentifier oficial MH-DGT-RES-0027-2024 (SHA-256 binario 32B en Base64)
 *
 * @see MH-DGT-RES-0027-2024 Anexo 2 "Mecanismo de seguridad para la autenticación e integridad"
 */
class XadesEpesSigner
{
    // ========================================================================
    // NAMESPACES
    // ========================================================================

    /** @var string Namespace XMLDSig */
    public const NS_DS = XadesSignatureProfile::NS_DS;

    /** @var string Namespace XAdES v1.3.2 */
    public const NS_XADES = XadesSignatureProfile::NS_XADES;

    // ========================================================================
    // ALGORITMOS (constantes retrocompatibles respaldadas por XadesSignatureProfile)
    // ========================================================================

    /** @var string Algoritmo de firma RSA-SHA256 */
    public const ALGO_RSA_SHA256 = XadesSignatureProfile::SIGNATURE_RSA_SHA256;

    /** @var string Algoritmo de digest SHA256 */
    public const ALGO_SHA256 = XadesSignatureProfile::DIGEST_SHA256;

    /** @var string Algoritmo de canonicalización Exclusive C14N */
    public const ALGO_C14N = XadesSignatureProfile::C14N_EXC;

    /** @var string Transform enveloped signature */
    public const ALGO_ENVELOPED = XadesSignatureProfile::TRANSFORM_ENVELOPED;

    /** @var string Transform XPath */
    public const ALGO_XPATH = XadesSignatureProfile::TRANSFORM_XPATH;

    // ========================================================================
    // POLÍTICA DE FIRMA v4.4 (MH-DGT-RES-0027-2024 Anexo 2)
    // ========================================================================

    /** @var string URL oficial de la política de firma v4.4 */
    public const DEFAULT_POLICY_URL = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/Resoluci%C3%B3n_General_sobre_disposiciones_t%C3%A9cnicas_comprobantes_electr%C3%B3nicos_para_efectos_tributarios.pdf';

    /** @var string Hash SHA-256 binario (32 bytes en Base64, 44 chars) de la Resolución MH-DGT-RES-0027-2024 */
    public const DEFAULT_POLICY_HASH = 'DWxin1xWOeI8OuWQXazh4VjLWAaCLAA954em7DMh0h8=';

    // ========================================================================
    // PROPIEDADES
    // ========================================================================

    /** @var DOMDocument Documento XML a firmar */
    protected DOMDocument $doc;

    /** @var string Clave privada en formato PEM */
    protected string $privateKey = '';

    /** @var string Certificado X.509 en formato PEM */
    protected string $certificate = '';

    /** @var array<string, mixed> Información parseada del certificado */
    protected array $certInfo = [];

    /** @var string ID único de la firma */
    protected string $signatureId = '';

    /** @var string ID único del nodo ds:KeyInfo */
    protected string $keyInfoId = '';

    /** @var string Timestamp único de firma capturado una sola vez en sign() */
    protected string $signingTime = '';

    /** @var string URL de la política de firma */
    protected string $policyUrl;

    /** @var string Hash de la política de firma */
    protected string $policyHash;

    /** @var XadesSignatureProfile Perfil criptográfico activo */
    protected XadesSignatureProfile $profile;

    /**
     * Constructor
     */
    public function __construct(?XadesSignatureProfile $profile = null)
    {
        $this->policyUrl = (string) config('hacienda.xades.policy_url', self::DEFAULT_POLICY_URL);
        $this->policyHash = (string) config('hacienda.xades.policy_hash', self::DEFAULT_POLICY_HASH);
        $this->profile = $profile ?? XadesSignatureProfile::fromConfig();
    }

    /**
     * Firmar documento XML con XAdES-EPES
     *
     * @param string $xml XML sin firmar
     * @param string $privateKey Clave privada en formato PEM
     * @param string $certificate Certificado X.509 en formato PEM
     * @return string XML firmado
     * @throws HaciendaException
     */
    public function sign(string $xml, string $privateKey, string $certificate): string
    {
        $this->privateKey = $privateKey;
        $this->certificate = $certificate;

        try {
            // Parsear y validar certificado X.509
            $certInfo = openssl_x509_parse($certificate);
            if ($certInfo === false) {
                throw HaciendaException::certificadoParseError('No se pudo parsear el certificado X.509');
            }
            $this->certInfo = $certInfo;

            // Validar clave privada antes de operar
            $pkeyResource = openssl_pkey_get_private($privateKey);
            if ($pkeyResource === false) {
                throw HaciendaException::firmaError('Clave privada PEM inválida: ' . (openssl_error_string() ?: 'Error desconocido'));
            }

            if (!openssl_x509_check_private_key($certificate, $pkeyResource)) {
                throw HaciendaException::firmaError('La clave privada no corresponde al certificado X.509');
            }

            // Capturar timestamp y IDs UNA SOLA VEZ para garantizar determinismo entre digest y XML final
            $this->signingTime = Carbon::now('America/Costa_Rica')->toIso8601String();
            $this->signatureId = 'id-' . $this->generateUuid();
            $this->keyInfoId = 'keyinfo-' . $this->signatureId;

            // Cargar documento XML de forma segura (sin red externa / XXE)
            $this->doc = new DOMDocument('1.0', 'UTF-8');
            $this->doc->preserveWhiteSpace = true;
            $this->doc->formatOutput = false;

            $previousUseErrors = libxml_use_internal_errors(true);
            libxml_clear_errors();
            $loaded = $this->doc->loadXML($xml, LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseErrors);

            if (!$loaded || $this->doc->documentElement === null) {
                throw HaciendaException::xmlParseError();
            }

            // 1. Calcular digest del documento antes de adjuntar ds:Signature (equivalente a enveloped-signature + exc-c14n)
            $docDigest = $this->calculateDocumentDigest();

            // 2. Construir el árbol completo de ds:Signature (con placeholders de digest y firma)
            $signature = $this->doc->createElementNS(self::NS_DS, 'ds:Signature');
            $signature->setAttribute('Id', $this->signatureId);
            $signature->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xades', self::NS_XADES);

            [$signedInfo, $keyInfoDigestNode, $signedPropsDigestNode] = $this->createSignedInfo($docDigest);
            $signature->appendChild($signedInfo);

            $signatureValue = $this->doc->createElementNS(self::NS_DS, 'ds:SignatureValue', '');
            $signatureValue->setAttribute('Id', 'value-' . $this->signatureId);
            $signature->appendChild($signatureValue);

            $keyInfo = $this->createKeyInfo();
            $signature->appendChild($keyInfo);

            // Crear SignedProperties UNA SOLA VEZ y adjuntarlo dentro de ds:Object
            $signedProperties = $this->createSignedProperties();
            $object = $this->createXadesObject($signedProperties);
            $signature->appendChild($object);

            // 3. Adjuntar ds:Signature al documento ANTES de canonicalizar KeyInfo, SignedProperties y SignedInfo
            $this->doc->documentElement->appendChild($signature);

            // 4. Calcular digests C14N IN-TREE sobre los nodos ya adjuntos al DOM definitivo
            $keyInfoC14n = $keyInfo->C14N(true, false);
            $keyInfoDigestNode->nodeValue = $this->computeDigest($keyInfoC14n);

            $signedPropsC14n = $signedProperties->C14N(true, false);
            $signedPropsDigestNode->nodeValue = $this->computeDigest($signedPropsC14n);

            // 5. Canonicalizar ds:SignedInfo IN-TREE y firmar con el perfil criptográfico activo
            $signedInfoC14n = $signedInfo->C14N(true, false);
            $signatureValue->nodeValue = $this->computeSignature($signedInfoC14n, $pkeyResource);

            $xmlFirmado = $this->doc->saveXML();
            if ($xmlFirmado === false) {
                throw HaciendaException::xmlGeneracionError();
            }

            Log::debug('XAdES-EPES: XML firmado exitosamente', [
                'signature_id' => $this->signatureId,
                'crypto_profile' => $this->profile->name,
                'signature_method' => $this->profile->signatureMethodUri,
                'digest_method' => $this->profile->digestMethodUri,
                'cert_subject' => $this->certInfo['subject']['CN'] ?? 'N/A',
                'xml_length' => strlen($xmlFirmado),
            ]);

            return $xmlFirmado;
        } finally {
            // Limpiar material criptográfico sensible de memoria
            $this->privateKey = '';
            $this->certificate = '';
            $this->certInfo = [];
            $this->signingTime = '';
        }
    }

    /**
     * Crear ds:SignedInfo con las 3 referencias obligatorias (Documento, KeyInfo, SignedProperties)
     *
     * @return array{0: DOMElement, 1: DOMElement, 2: DOMElement} [signedInfo, keyInfoDigestNode, signedPropsDigestNode]
     */
    protected function createSignedInfo(string $docDigest): array
    {
        $signedInfo = $this->doc->createElementNS(self::NS_DS, 'ds:SignedInfo');

        // CanonicalizationMethod
        $c14nMethod = $this->doc->createElementNS(self::NS_DS, 'ds:CanonicalizationMethod');
        $c14nMethod->setAttribute('Algorithm', $this->profile->canonicalizationMethodUri);
        $signedInfo->appendChild($c14nMethod);

        // SignatureMethod
        $sigMethod = $this->doc->createElementNS(self::NS_DS, 'ds:SignatureMethod');
        $sigMethod->setAttribute('Algorithm', $this->profile->signatureMethodUri);
        $signedInfo->appendChild($sigMethod);

        // Reference 1: Documento principal (enveloped-signature + exc-c14n)
        $refDoc = $this->createDocumentReference($docDigest);
        $signedInfo->appendChild($refDoc);

        // Reference 2: KeyInfo (#keyinfo-...)
        [$refKeyInfo, $keyInfoDigestNode] = $this->createKeyInfoReference();
        $signedInfo->appendChild($refKeyInfo);

        // Reference 3: SignedProperties (#xades-...)
        [$refProps, $signedPropsDigestNode] = $this->createSignedPropertiesReference();
        $signedInfo->appendChild($refProps);

        return [$signedInfo, $keyInfoDigestNode, $signedPropsDigestNode];
    }

    /**
     * Crear referencia al documento principal
     */
    protected function createDocumentReference(string $docDigest): DOMElement
    {
        $reference = $this->doc->createElementNS(self::NS_DS, 'ds:Reference');
        $reference->setAttribute('Id', 'r-id-1');
        $reference->setAttribute('URI', '');

        $transforms = $this->doc->createElementNS(self::NS_DS, 'ds:Transforms');

        $transformEnveloped = $this->doc->createElementNS(self::NS_DS, 'ds:Transform');
        $transformEnveloped->setAttribute('Algorithm', $this->profile->envelopedTransformUri);
        $transforms->appendChild($transformEnveloped);

        $transformC14n = $this->doc->createElementNS(self::NS_DS, 'ds:Transform');
        $transformC14n->setAttribute('Algorithm', $this->profile->canonicalizationMethodUri);
        $transforms->appendChild($transformC14n);

        $reference->appendChild($transforms);

        $digestMethod = $this->doc->createElementNS(self::NS_DS, 'ds:DigestMethod');
        $digestMethod->setAttribute('Algorithm', $this->profile->digestMethodUri);
        $reference->appendChild($digestMethod);

        $digestValue = $this->doc->createElementNS(self::NS_DS, 'ds:DigestValue', $docDigest);
        $reference->appendChild($digestValue);

        return $reference;
    }

    /**
     * Crear referencia a ds:KeyInfo
     *
     * @return array{0: DOMElement, 1: DOMElement}
     */
    protected function createKeyInfoReference(): array
    {
        $reference = $this->doc->createElementNS(self::NS_DS, 'ds:Reference');
        $reference->setAttribute('URI', '#' . $this->keyInfoId);

        $transforms = $this->doc->createElementNS(self::NS_DS, 'ds:Transforms');
        $transform = $this->doc->createElementNS(self::NS_DS, 'ds:Transform');
        $transform->setAttribute('Algorithm', $this->profile->canonicalizationMethodUri);
        $transforms->appendChild($transform);
        $reference->appendChild($transforms);

        $digestMethod = $this->doc->createElementNS(self::NS_DS, 'ds:DigestMethod');
        $digestMethod->setAttribute('Algorithm', $this->profile->digestMethodUri);
        $reference->appendChild($digestMethod);

        $digestValue = $this->doc->createElementNS(self::NS_DS, 'ds:DigestValue', '');
        $reference->appendChild($digestValue);

        return [$reference, $digestValue];
    }

    /**
     * Crear referencia a xades:SignedProperties
     *
     * @return array{0: DOMElement, 1: DOMElement}
     */
    protected function createSignedPropertiesReference(): array
    {
        $reference = $this->doc->createElementNS(self::NS_DS, 'ds:Reference');
        $reference->setAttribute('Type', $this->profile->signedPropertiesTypeUri);
        $reference->setAttribute('URI', '#xades-' . $this->signatureId);

        $transforms = $this->doc->createElementNS(self::NS_DS, 'ds:Transforms');
        $transform = $this->doc->createElementNS(self::NS_DS, 'ds:Transform');
        $transform->setAttribute('Algorithm', $this->profile->canonicalizationMethodUri);
        $transforms->appendChild($transform);
        $reference->appendChild($transforms);

        $digestMethod = $this->doc->createElementNS(self::NS_DS, 'ds:DigestMethod');
        $digestMethod->setAttribute('Algorithm', $this->profile->digestMethodUri);
        $reference->appendChild($digestMethod);

        $digestValue = $this->doc->createElementNS(self::NS_DS, 'ds:DigestValue', '');
        $reference->appendChild($digestValue);

        return [$reference, $digestValue];
    }

    /**
     * Crear ds:KeyInfo con atributo Id para firma referenciada
     */
    protected function createKeyInfo(): DOMElement
    {
        $keyInfo = $this->doc->createElementNS(self::NS_DS, 'ds:KeyInfo');
        $keyInfo->setAttribute('Id', $this->keyInfoId);

        $x509Data = $this->doc->createElementNS(self::NS_DS, 'ds:X509Data');
        $certClean = $this->cleanCertificate($this->certificate);

        $x509Cert = $this->doc->createElementNS(self::NS_DS, 'ds:X509Certificate');
        $x509Cert->appendChild($this->doc->createTextNode($certClean));
        $x509Data->appendChild($x509Cert);

        $keyInfo->appendChild($x509Data);

        return $keyInfo;
    }

    /**
     * Crear ds:Object con xades:QualifyingProperties reutilizando el mismo nodo SignedProperties
     */
    protected function createXadesObject(DOMElement $signedProperties): DOMElement
    {
        $object = $this->doc->createElementNS(self::NS_DS, 'ds:Object');

        $qualifyingProps = $this->doc->createElementNS(self::NS_XADES, 'xades:QualifyingProperties');
        $qualifyingProps->setAttribute('Target', '#' . $this->signatureId);
        $qualifyingProps->appendChild($signedProperties);

        $object->appendChild($qualifyingProps);

        return $object;
    }

    /**
     * Crear xades:SignedProperties (instanciado una única vez por firma)
     */
    protected function createSignedProperties(): DOMElement
    {
        $signedProps = $this->doc->createElementNS(self::NS_XADES, 'xades:SignedProperties');
        $signedProps->setAttribute('Id', 'xades-' . $this->signatureId);

        $sigProps = $this->createSignedSignatureProperties();
        $signedProps->appendChild($sigProps);

        $dataProps = $this->createSignedDataObjectProperties();
        $signedProps->appendChild($dataProps);

        return $signedProps;
    }

    /**
     * Crear xades:SignedSignatureProperties
     */
    protected function createSignedSignatureProperties(): DOMElement
    {
        $props = $this->doc->createElementNS(self::NS_XADES, 'xades:SignedSignatureProperties');

        // SigningTime (capturado una sola vez en sign())
        $signingTime = $this->doc->createElementNS(self::NS_XADES, 'xades:SigningTime');
        $signingTime->appendChild($this->doc->createTextNode($this->signingTime));
        $props->appendChild($signingTime);

        // SigningCertificate
        $signingCert = $this->createSigningCertificate();
        $props->appendChild($signingCert);

        // SignaturePolicyIdentifier (OBLIGATORIO para XAdES-EPES)
        $policyId = $this->createSignaturePolicyIdentifier();
        $props->appendChild($policyId);

        return $props;
    }

    /**
     * Crear xades:SigningCertificate
     */
    protected function createSigningCertificate(): DOMElement
    {
        $signingCert = $this->doc->createElementNS(self::NS_XADES, 'xades:SigningCertificate');
        $cert = $this->doc->createElementNS(self::NS_XADES, 'xades:Cert');

        // CertDigest
        $certDigest = $this->doc->createElementNS(self::NS_XADES, 'xades:CertDigest');

        $digestMethod = $this->doc->createElementNS(self::NS_DS, 'ds:DigestMethod');
        $digestMethod->setAttribute('Algorithm', $this->profile->digestMethodUri);
        $certDigest->appendChild($digestMethod);

        $certDer = $this->getCertificateDer();
        $digest = $this->computeDigest($certDer);
        $digestValue = $this->doc->createElementNS(self::NS_DS, 'ds:DigestValue');
        $digestValue->appendChild($this->doc->createTextNode($digest));
        $certDigest->appendChild($digestValue);

        $cert->appendChild($certDigest);

        // IssuerSerial
        $issuerSerial = $this->doc->createElementNS(self::NS_XADES, 'xades:IssuerSerial');

        $issuerName = $this->buildIssuerDN();
        $x509IssuerName = $this->doc->createElementNS(self::NS_DS, 'ds:X509IssuerName');
        $x509IssuerName->appendChild($this->doc->createTextNode($issuerName));
        $issuerSerial->appendChild($x509IssuerName);

        $serialDecimal = $this->extractSerialNumberDecimal();
        $x509Serial = $this->doc->createElementNS(self::NS_DS, 'ds:X509SerialNumber');
        $x509Serial->appendChild($this->doc->createTextNode($serialDecimal));
        $issuerSerial->appendChild($x509Serial);

        $cert->appendChild($issuerSerial);
        $signingCert->appendChild($cert);

        return $signingCert;
    }

    /**
     * Extraer el número de serie X.509 como entero decimal de precisión arbitraria (soporta 128-160 bits)
     */
    protected function extractSerialNumberDecimal(): string
    {
        $serialHex = $this->certInfo['serialNumberHex'] ?? null;
        if (is_string($serialHex) && $serialHex !== '') {
            $cleanHex = ltrim($serialHex, '0xX');
            if ($cleanHex !== '' && ctype_xdigit($cleanHex)) {
                return $this->hexToDecimal($cleanHex);
            }
        }

        $serial = (string) ($this->certInfo['serialNumber'] ?? '0');
        if (str_starts_with(strtolower($serial), '0x')) {
            $cleanHex = substr($serial, 2);
            if ($cleanHex !== '' && ctype_xdigit($cleanHex)) {
                return $this->hexToDecimal($cleanHex);
            }
        }

        if (ctype_digit($serial)) {
            return $serial;
        }

        if ($serial !== '' && ctype_xdigit($serial)) {
            return $this->hexToDecimal($serial);
        }

        return '0';
    }

    /**
     * Convertir hexadecimal arbitrariamente largo a decimal exacto (sin pérdida de precisión float)
     */
    protected function hexToDecimal(string $hex): string
    {
        $hex = ltrim(strtolower($hex), '0');
        if ($hex === '') {
            return '0';
        }

        if (function_exists('gmp_init') && function_exists('gmp_strval')) {
            return gmp_strval(gmp_init($hex, 16), 10);
        }

        $dec = '0';
        $len = strlen($hex);
        for ($i = 0; $i < $len; $i++) {
            $dec = bcadd(bcmul($dec, '16', 0), (string) hexdec($hex[$i]), 0);
        }

        return $dec;
    }

    /**
     * Crear xades:SignaturePolicyIdentifier (obligatorio XAdES-EPES)
     */
    protected function createSignaturePolicyIdentifier(): DOMElement
    {
        $policyId = $this->doc->createElementNS(self::NS_XADES, 'xades:SignaturePolicyIdentifier');
        $sigPolicyId = $this->doc->createElementNS(self::NS_XADES, 'xades:SignaturePolicyId');

        // SigPolicyId
        $sigPolicyIdInner = $this->doc->createElementNS(self::NS_XADES, 'xades:SigPolicyId');
        $identifier = $this->doc->createElementNS(self::NS_XADES, 'xades:Identifier');
        $identifier->appendChild($this->doc->createTextNode($this->policyUrl));
        $sigPolicyIdInner->appendChild($identifier);
        $sigPolicyId->appendChild($sigPolicyIdInner);

        // SigPolicyHash
        $sigPolicyHash = $this->doc->createElementNS(self::NS_XADES, 'xades:SigPolicyHash');

        $digestMethod = $this->doc->createElementNS(self::NS_DS, 'ds:DigestMethod');
        $digestMethod->setAttribute('Algorithm', $this->profile->policyDigestMethodUri);
        $sigPolicyHash->appendChild($digestMethod);

        $digestValue = $this->doc->createElementNS(self::NS_DS, 'ds:DigestValue');
        $digestValue->appendChild($this->doc->createTextNode($this->policyHash));
        $sigPolicyHash->appendChild($digestValue);

        $sigPolicyId->appendChild($sigPolicyHash);
        $policyId->appendChild($sigPolicyId);

        return $policyId;
    }

    /**
     * Crear xades:SignedDataObjectProperties
     */
    protected function createSignedDataObjectProperties(): DOMElement
    {
        $props = $this->doc->createElementNS(self::NS_XADES, 'xades:SignedDataObjectProperties');

        $dataFormat = $this->doc->createElementNS(self::NS_XADES, 'xades:DataObjectFormat');
        $dataFormat->setAttribute('ObjectReference', '#r-id-1');

        $mimeType = $this->doc->createElementNS(self::NS_XADES, 'xades:MimeType');
        $mimeType->appendChild($this->doc->createTextNode('text/xml'));
        $dataFormat->appendChild($mimeType);

        $encoding = $this->doc->createElementNS(self::NS_XADES, 'xades:Encoding');
        $encoding->appendChild($this->doc->createTextNode('UTF-8'));
        $dataFormat->appendChild($encoding);

        $props->appendChild($dataFormat);

        return $props;
    }

    /**
     * Calcular digest del documento (excluyendo cualquier ds:Signature existente)
     */
    protected function calculateDocumentDigest(): string
    {
        $docClone = clone $this->doc;

        $xpath = new DOMXPath($docClone);
        $xpath->registerNamespace('ds', self::NS_DS);
        $signatures = $xpath->query('//ds:Signature');
        if ($signatures !== false) {
            foreach ($signatures as $sig) {
                if ($sig instanceof \DOMNode) {
                    $sig->parentNode?->removeChild($sig);
                }
            }
        }

        $c14n = $docClone->C14N(true, false);

        return $this->computeDigest($c14n);
    }

    /**
     * Calcular digest binario en Base64 según el algoritmo del perfil criptográfico activo.
     */
    protected function computeDigest(string $data): string
    {
        return base64_encode(hash($this->profile->phpHashAlgorithm, $data, true));
    }

    /**
     * Firmar el bloque ds:SignedInfo canonicalizado usando el perfil criptográfico activo.
     *
     * Punto de extensión único para incorporar algoritmos futuros (ej. ML-DSA) sin alterar
     * la construcción del árbol XML.
     *
     * @throws HaciendaException
     */
    protected function computeSignature(string $signedInfoC14n, OpenSSLAsymmetricKey $privateKey): string
    {
        $rawSignature = '';
        $signed = openssl_sign(
            $signedInfoC14n,
            $rawSignature,
            $privateKey,
            $this->profile->opensslSignatureAlgorithm
        );

        if (!$signed) {
            throw HaciendaException::firmaError(openssl_error_string() ?: 'Error desconocido al firmar SignedInfo');
        }

        return base64_encode($rawSignature);
    }

    /**
     * Obtener certificado en formato DER (binario)
     */
    protected function getCertificateDer(): string
    {
        $certClean = $this->cleanCertificate($this->certificate);

        return (string) base64_decode($certClean, true);
    }

    /**
     * Limpiar certificado (quitar headers PEM y saltos de línea)
     */
    protected function cleanCertificate(string $cert): string
    {
        return str_replace(
            ['-----BEGIN CERTIFICATE-----', '-----END CERTIFICATE-----', "\n", "\r", ' '],
            '',
            $cert
        );
    }

    /**
     * Construir DN (Distinguished Name) del emisor del certificado según RFC 4514
     */
    protected function buildIssuerDN(): string
    {
        /** @var array<string, mixed> $issuer */
        $issuer = is_array($this->certInfo['issuer'] ?? null) ? $this->certInfo['issuer'] : [];

        $parts = [];

        if (isset($issuer['CN'])) {
            $cn = is_array($issuer['CN']) ? (string) ($issuer['CN'][0] ?? '') : (string) $issuer['CN'];
            $parts[] = 'CN=' . $this->escapeRdn($cn);
        }
        if (isset($issuer['OU'])) {
            $ou = is_array($issuer['OU']) ? (string) ($issuer['OU'][0] ?? '') : (string) $issuer['OU'];
            $parts[] = 'OU=' . $this->escapeRdn($ou);
        }
        if (isset($issuer['O'])) {
            $o = is_array($issuer['O']) ? (string) ($issuer['O'][0] ?? '') : (string) $issuer['O'];
            $parts[] = 'O=' . $this->escapeRdn($o);
        }
        if (isset($issuer['C'])) {
            $c = is_array($issuer['C']) ? (string) ($issuer['C'][0] ?? '') : (string) $issuer['C'];
            $parts[] = 'C=' . $this->escapeRdn($c);
        }
        if (isset($issuer['serialNumber'])) {
            $sn = is_array($issuer['serialNumber']) ? (string) ($issuer['serialNumber'][0] ?? '') : (string) $issuer['serialNumber'];
            $parts[] = '2.5.4.5=#' . bin2hex($sn);
        }

        return implode(',', $parts);
    }

    /**
     * Escapar valor RDN según RFC 4514 en una sola pasada (sin doble escape de \)
     */
    protected function escapeRdn(string $value): string
    {
        $escaped = strtr($value, [
            '\\' => '\\\\',
            ',' => '\\,',
            '+' => '\\+',
            '"' => '\\"',
            '<' => '\\<',
            '>' => '\\>',
            ';' => '\\;',
            '=' => '\\=',
        ]);

        if (str_starts_with($escaped, ' ') || str_starts_with($escaped, '#')) {
            $escaped = '\\' . $escaped;
        }

        if (str_ends_with($escaped, ' ') && !str_ends_with($escaped, '\\ ')) {
            $escaped = substr($escaped, 0, -1) . '\\ ';
        }

        return $escaped;
    }

    /**
     * Generar UUID v4
     */
    protected function generateUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);

        return vsprintf('%s%s%s%s%s%s%s%s', str_split(bin2hex($data), 4));
    }

    /**
     * Establecer URL de política de firma personalizada
     */
    public function setPolicyUrl(string $url): self
    {
        $this->policyUrl = $url;

        return $this;
    }

    /**
     * Establecer hash de política de firma personalizado
     */
    public function setPolicyHash(string $hash): self
    {
        $this->policyHash = $hash;

        return $this;
    }

    /**
     * Obtener el perfil criptográfico activo
     */
    public function getProfile(): XadesSignatureProfile
    {
        return $this->profile;
    }

    /**
     * Establecer explícitamente un perfil criptográfico XAdES-EPES
     */
    public function withProfile(XadesSignatureProfile $profile): self
    {
        $this->profile = $profile;

        return $this;
    }
}
