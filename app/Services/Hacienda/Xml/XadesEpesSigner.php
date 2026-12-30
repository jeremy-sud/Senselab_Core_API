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
 * Firmador XAdES-EPES para Comprobantes Electrónicos Hacienda CR v4.4 (FASE 47 / FASE 61.4).
 *
 * Delega utilidades X.509/RFC 4514 a `XadesCertificateHelper` y construcción de nodos
 * `ds:KeyInfo`/`xades:SignedProperties` a `XadesSignedPropertiesBuilder`.
 *
 * @see MH-DGT-RES-0027-2024 Anexo 2 "Mecanismo de seguridad para la autenticación e integridad"
 */
class XadesEpesSigner
{
    public const string NS_DS = XadesSignatureProfile::NS_DS;
    public const string NS_XADES = XadesSignatureProfile::NS_XADES;

    public const string ALGO_RSA_SHA256 = XadesSignatureProfile::SIGNATURE_RSA_SHA256;
    public const string ALGO_SHA256 = XadesSignatureProfile::DIGEST_SHA256;
    public const string ALGO_C14N = XadesSignatureProfile::C14N_EXC;
    public const string ALGO_ENVELOPED = XadesSignatureProfile::TRANSFORM_ENVELOPED;
    public const string ALGO_XPATH = XadesSignatureProfile::TRANSFORM_XPATH;

    public const string DEFAULT_POLICY_URL = 'https://cdn.comprobanteselectronicos.go.cr/xml-schemas/Resoluci%C3%B3n_General_sobre_disposiciones_t%C3%A9cnicas_comprobantes_electr%C3%B3nicos_para_efectos_tributarios.pdf';
    public const string DEFAULT_POLICY_HASH = 'DWxin1xWOeI8OuWQXazh4VjLWAaCLAA954em7DMh0h8=';

    protected DOMDocument $doc;

    protected string $privateKey = '';

    protected string $certificate = '';

    /** @var array<string, mixed> */
    protected array $certInfo = [];

    protected string $signatureId = '';

    protected string $keyInfoId = '';

    protected string $signingTime = '';

    protected string $policyUrl;

    protected string $policyHash;

    protected XadesSignatureProfile $profile;

    private readonly XadesCertificateHelper $certHelper;

    private readonly XadesSignedPropertiesBuilder $propertiesBuilder;

    public function __construct(
        ?XadesSignatureProfile $profile = null,
        ?XadesCertificateHelper $certHelper = null,
        ?XadesSignedPropertiesBuilder $propertiesBuilder = null,
    ) {
        $this->policyUrl = (string) config('hacienda.xades.policy_url', self::DEFAULT_POLICY_URL);
        $this->policyHash = (string) config('hacienda.xades.policy_hash', self::DEFAULT_POLICY_HASH);
        $this->profile = $profile ?? XadesSignatureProfile::fromConfig();
        $this->certHelper = $certHelper ?? new XadesCertificateHelper();
        $this->propertiesBuilder = $propertiesBuilder ?? new XadesSignedPropertiesBuilder($this->certHelper);
    }

    /**
     * Firmar documento XML con XAdES-EPES.
     *
     * @throws HaciendaException
     */
    public function sign(string $xml, string $privateKey, string $certificate): string
    {
        $this->privateKey = $privateKey;
        $this->certificate = $certificate;

        try {
            $certInfo = openssl_x509_parse($certificate);
            if ($certInfo === false) {
                throw HaciendaException::certificadoParseError('No se pudo parsear el certificado X.509');
            }
            $this->certInfo = $certInfo;

            $pkeyResource = openssl_pkey_get_private($privateKey);
            if ($pkeyResource === false) {
                throw HaciendaException::firmaError('Clave privada PEM inválida: ' . (openssl_error_string() ?: 'Error desconocido'));
            }

            if (!openssl_x509_check_private_key($certificate, $pkeyResource)) {
                throw HaciendaException::firmaError('La clave privada no corresponde al certificado X.509');
            }

            $this->signingTime = Carbon::now('America/Costa_Rica')->toIso8601String();
            $this->signatureId = 'id-' . $this->certHelper->generateUuid();
            $this->keyInfoId = 'keyinfo-' . $this->signatureId;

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

            $docDigest = $this->calculateDocumentDigest();

            $signature = $this->doc->createElementNS(self::NS_DS, 'ds:Signature');
            $signature->setAttribute('Id', $this->signatureId);
            $signature->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xades', self::NS_XADES);

            [$signedInfo, $keyInfoDigestNode, $signedPropsDigestNode] = $this->createSignedInfo($docDigest);
            $signature->appendChild($signedInfo);

            $signatureValue = $this->doc->createElementNS(self::NS_DS, 'ds:SignatureValue', '');
            $signatureValue->setAttribute('Id', 'value-' . $this->signatureId);
            $signature->appendChild($signatureValue);

            $keyInfo = $this->propertiesBuilder->createKeyInfo($this->doc, $this->keyInfoId, $this->certificate);
            $signature->appendChild($keyInfo);

            $signedProperties = $this->propertiesBuilder->createSignedProperties(
                $this->doc,
                $this->signatureId,
                $this->signingTime,
                $this->certificate,
                $this->certInfo,
                $this->profile,
                $this->policyUrl,
                $this->policyHash,
                fn (string $data): string => $this->computeDigest($data)
            );
            $object = $this->propertiesBuilder->createXadesObject($this->doc, $this->signatureId, $signedProperties);
            $signature->appendChild($object);

            $this->doc->documentElement->appendChild($signature);

            $keyInfoC14n = $keyInfo->C14N(true, false);
            $keyInfoDigestNode->nodeValue = $this->computeDigest($keyInfoC14n);

            $signedPropsC14n = $signedProperties->C14N(true, false);
            $signedPropsDigestNode->nodeValue = $this->computeDigest($signedPropsC14n);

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
            $this->privateKey = '';
            $this->certificate = '';
            $this->certInfo = [];
            $this->signingTime = '';
        }
    }

    public function setPolicyUrl(string $url): self
    {
        $this->policyUrl = $url;

        return $this;
    }

    public function setPolicyHash(string $hash): self
    {
        $this->policyHash = $hash;

        return $this;
    }

    public function getProfile(): XadesSignatureProfile
    {
        return $this->profile;
    }

    public function withProfile(XadesSignatureProfile $profile): self
    {
        $this->profile = $profile;

        return $this;
    }

    /**
     * @return array{0: DOMElement, 1: DOMElement, 2: DOMElement}
     */
    protected function createSignedInfo(string $docDigest): array
    {
        $signedInfo = $this->doc->createElementNS(self::NS_DS, 'ds:SignedInfo');

        $c14nMethod = $this->doc->createElementNS(self::NS_DS, 'ds:CanonicalizationMethod');
        $c14nMethod->setAttribute('Algorithm', $this->profile->canonicalizationMethodUri);
        $signedInfo->appendChild($c14nMethod);

        $sigMethod = $this->doc->createElementNS(self::NS_DS, 'ds:SignatureMethod');
        $sigMethod->setAttribute('Algorithm', $this->profile->signatureMethodUri);
        $signedInfo->appendChild($sigMethod);

        $signedInfo->appendChild($this->createDocumentReference($docDigest));

        [$refKeyInfo, $keyInfoDigestNode] = $this->createKeyInfoReference();
        $signedInfo->appendChild($refKeyInfo);

        [$refProps, $signedPropsDigestNode] = $this->createSignedPropertiesReference();
        $signedInfo->appendChild($refProps);

        return [$signedInfo, $keyInfoDigestNode, $signedPropsDigestNode];
    }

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

    protected function computeDigest(string $data): string
    {
        return base64_encode(hash($this->profile->phpHashAlgorithm, $data, true));
    }

    /**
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
}
