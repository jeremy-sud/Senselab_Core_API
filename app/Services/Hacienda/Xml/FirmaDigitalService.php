<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml;

use App\Exceptions\HaciendaException;
use App\Models\FeCertificadoDigital;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Log;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

/**
 * Servicio de Firma Digital XAdES-EPES para Comprobantes Electrónicos (FASE 47 / FASE 61.4).
 *
 * Delega la carga, conversión legacy RC2-40 (`proc_open fd:3`) y validación de certificados
 * PKCS#12 a `Pkcs12CertificateLoader`, preservando la firma y verificación criptográfica XMLDSig/XAdES.
 *
 * @see XadesEpesSigner
 * @see MH-DGT-RES-0027-2024 Anexo 2 - Mecanismo de seguridad
 */
class FirmaDigitalService
{
    public const string SIGNATURE_ALGORITHM = XadesSignatureProfile::SIGNATURE_RSA_SHA256;
    public const string DIGEST_ALGORITHM = XadesSignatureProfile::DIGEST_SHA256;

    protected ?XadesSignatureProfile $signatureProfile = null;

    protected ?FeCertificadoDigital $certificado = null;

    /** @var array<string, mixed>|null */
    protected ?array $certData = null;

    protected ?string $privateKey = null;

    protected ?XadesEpesSigner $xadesSigner = null;

    private readonly Pkcs12CertificateLoader $certificateLoader;

    public function __construct(
        ?XadesSignatureProfile $signatureProfile = null,
        ?Pkcs12CertificateLoader $certificateLoader = null,
    ) {
        $this->signatureProfile = $signatureProfile;
        $this->certificateLoader = $certificateLoader ?? new Pkcs12CertificateLoader();
    }

    public function getSignatureProfile(): XadesSignatureProfile
    {
        return $this->signatureProfile ?? XadesSignatureProfile::fromConfig();
    }

    /**
     * Firmar XML de comprobante electrónico usando XAdES-EPES.
     *
     * @throws HaciendaException
     */
    public function firmar(string $xmlString, int $certificadoId, ?int $empresaId = null): string
    {
        try {
            $this->cargarCertificado($certificadoId, $empresaId);

            $profile = $this->getSignatureProfile();
            $policyUrl = (string) config('hacienda.xades.policy_url', XadesEpesSigner::DEFAULT_POLICY_URL);
            $this->xadesSigner = new XadesEpesSigner($profile);

            if (!$this->certData || !isset($this->certData['cert']) || $this->privateKey === null) {
                throw HaciendaException::pkcs12Error();
            }

            $xmlFirmado = $this->xadesSigner->sign($xmlString, $this->privateKey, (string) $this->certData['cert']);

            Log::info('XML firmado con XAdES-EPES exitosamente', [
                'certificado_id' => $certificadoId,
                'empresa_id' => $this->certificado?->empresa_id,
                'certificado_sujeto' => $this->certificado?->sujeto,
                'crypto_profile' => $profile->name,
                'signature_method' => $profile->signatureMethodUri,
                'policy_url' => $policyUrl,
                'xml_length' => strlen($xmlFirmado),
            ]);

            return $xmlFirmado;
        } finally {
            $this->limpiarMaterialCriptografico();
        }
    }

    /**
     * Firmar XML usando método legacy (XMLDSig básico).
     *
     * @deprecated Use firmar() para XAdES-EPES v4.4 completo
     * @throws HaciendaException
     */
    public function firmarLegacy(string $xmlString, int $certificadoId, ?int $empresaId = null): string
    {
        try {
            $this->cargarCertificado($certificadoId, $empresaId);

            $doc = new DOMDocument();
            $doc->preserveWhiteSpace = false;
            $doc->formatOutput = true;

            if (!$doc->loadXML($xmlString, LIBXML_NONET) || $doc->documentElement === null) {
                throw HaciendaException::xmlParseError();
            }

            $profile = $this->getSignatureProfile();
            $objDSig = new XMLSecurityDSig();
            $objDSig->setCanonicalMethod($profile->canonicalizationMethodUri);
            $objDSig->addReference(
                $doc,
                $profile->digestMethodUri,
                [$profile->envelopedTransformUri],
                ['force_uri' => true]
            );

            $objKey = new XMLSecurityKey($profile->signatureMethodUri, ['type' => 'private']);
            if ($this->privateKey === null || !$this->certData || !isset($this->certData['cert'])) {
                throw HaciendaException::pkcs12Error();
            }

            $objKey->loadKey($this->privateKey);
            $objDSig->sign($objKey);
            $objDSig->add509Cert((string) $this->certData['cert']);
            $objDSig->appendSignature($doc->documentElement);

            $xmlFirmado = $doc->saveXML();
            if ($xmlFirmado === false) {
                throw HaciendaException::xmlGeneracionError();
            }

            Log::info('XML firmado con método legacy (sin XAdES-EPES completo)', [
                'certificado_id' => $certificadoId,
                'xml_length' => strlen($xmlFirmado),
            ]);

            return $xmlFirmado;
        } finally {
            $this->limpiarMaterialCriptografico();
        }
    }

    /**
     * Verificar firma digital y digests referenciados de un XML firmado XAdES-EPES.
     *
     * @throws HaciendaException
     */
    public function verificarFirma(string $xmlFirmado, ?string $certificadoPem = null): bool
    {
        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = true;

        $previousUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $loaded = $doc->loadXML($xmlFirmado, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previousUseErrors);

        if (!$loaded) {
            throw HaciendaException::xmlParseError();
        }

        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('ds', XadesEpesSigner::NS_DS);

        $signatureNodes = $xpath->query('//ds:Signature');
        if ($signatureNodes === false || $signatureNodes->length === 0) {
            throw HaciendaException::xmlSinFirma();
        }

        $signatureNode = $signatureNodes->item(0);
        if (!$signatureNode instanceof DOMElement) {
            throw HaciendaException::xmlFirmaInvalida();
        }

        if (!$this->validarAlgoritmosPermitidos($xpath, $signatureNode)) {
            return false;
        }

        $objDSig = new XMLSecurityDSig();
        $objDSig->idKeys = ['Id', 'ID'];
        $objDSig->idNS = [];
        $objDSig->sigNode = $signatureNode;
        $objDSig->canonicalizeSignedInfo();

        try {
            $referencesValid = $objDSig->validateReference();
        } catch (\Throwable $e) {
            Log::warning('Verificación de referencias XMLDSig falló (documento alterado o digest inválido)', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if ($referencesValid !== true) {
            return false;
        }

        $certPem = $certificadoPem
            ?? (is_array($this->certData) && isset($this->certData['cert']) ? (string) $this->certData['cert'] : null)
            ?? $this->extraerCertificadoPemDesdeDom($xpath);

        if ($certPem === null) {
            throw HaciendaException::xmlClavePublicaNoEncontrada();
        }

        $objKey = $objDSig->locateKey();
        if (!$objKey) {
            throw HaciendaException::xmlClavePublicaNoEncontrada();
        }

        $objKey->loadKey($certPem, false, true);

        $resultado = $objDSig->verify($objKey);
        $valido = ($resultado === 1);

        Log::info('Verificación de firma XML XAdES-EPES', [
            'valido' => $valido,
            'referencias_validas' => true,
            'codigo_verificacion' => $resultado,
        ]);

        return $valido;
    }

    /**
     * Extraer certificado de un XML firmado.
     *
     * @return array<string, mixed>|null
     */
    public function extraerCertificado(string $xmlFirmado): ?array
    {
        $doc = new DOMDocument();
        $previousUseErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $loaded = $doc->loadXML($xmlFirmado, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previousUseErrors);

        if (!$loaded) {
            return null;
        }

        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('ds', XadesEpesSigner::NS_DS);

        $certPem = $this->extraerCertificadoPemDesdeDom($xpath);
        if ($certPem === null) {
            return null;
        }

        $certData = openssl_x509_parse($certPem);
        if ($certData === false) {
            return null;
        }

        return [
            'numero_serie' => $certData['serialNumber'] ?? null,
            'emisor' => $certData['issuer']['CN'] ?? $certData['issuer']['O'] ?? null,
            'sujeto' => $certData['subject']['CN'] ?? $certData['subject']['O'] ?? null,
            'valido_desde' => isset($certData['validFrom_time_t'])
                ? Carbon::createFromTimestamp((int) $certData['validFrom_time_t'])->toDateTimeString()
                : null,
            'valido_hasta' => isset($certData['validTo_time_t'])
                ? Carbon::createFromTimestamp((int) $certData['validTo_time_t'])->toDateTimeString()
                : null,
        ];
    }

    public function convertirABase64(string $xmlFirmado): string
    {
        return base64_encode($xmlFirmado);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getInformacionCertificado(): ?array
    {
        if (!$this->certificado) {
            return null;
        }

        return [
            'id' => $this->certificado->id,
            'nombre' => $this->certificado->nombre,
            'numero_serie' => $this->certificado->numero_serie,
            'emisor' => $this->certificado->emisor,
            'sujeto' => $this->certificado->sujeto,
            'fecha_emision' => $this->certificado->fecha_emision?->format('d/m/Y'),
            'fecha_vencimiento' => $this->certificado->fecha_vencimiento?->format('d/m/Y'),
            'dias_restantes' => $this->certificado->dias_restantes,
            'activo' => $this->certificado->activo,
            'valido' => $this->certificado->valido,
            'proximo_vencer' => $this->certificado->proximo_vencer,
            'vencido' => $this->certificado->vencido,
            'ambiente' => $this->certificado->ambiente,
        ];
    }

    protected function cargarCertificado(int $certificadoId, ?int $empresaId = null): void
    {
        $loaded = $this->certificateLoader->load($certificadoId, $empresaId);
        $this->certificado = $loaded['certificado'];
        $this->certData = $loaded['certData'];
        $this->privateKey = $loaded['privateKey'];
    }

    protected function validarAlgoritmosPermitidos(DOMXPath $xpath, DOMElement $signatureNode): bool
    {
        return $this->validarSignatureMethodPermitido($xpath, $signatureNode)
            && $this->validarDigestMethodsPermitidos($xpath, $signatureNode);
    }

    /**
     * @return list<string>
     */
    private function resolveAllowedSignatureMethods(): array
    {
        $allowed = XadesSignatureProfile::allowedSignatureMethodsFromConfig();

        if ($this->signatureProfile === null) {
            return $allowed;
        }

        return array_values(array_unique([...$allowed, $this->signatureProfile->signatureMethodUri]));
    }

    /**
     * @return list<string>
     */
    private function resolveAllowedDigestMethods(): array
    {
        $allowed = XadesSignatureProfile::allowedDigestMethodsFromConfig();

        if ($this->signatureProfile === null) {
            return $allowed;
        }

        return array_values(array_unique([...$allowed, $this->signatureProfile->digestMethodUri]));
    }

    private function validarSignatureMethodPermitido(DOMXPath $xpath, DOMElement $signatureNode): bool
    {
        $sigMethodNodes = $xpath->query('./ds:SignedInfo/ds:SignatureMethod', $signatureNode);
        if ($sigMethodNodes === false || $sigMethodNodes->length !== 1) {
            Log::warning('Verificación XMLDSig rechazada: ds:SignatureMethod ausente o ambiguo');

            return false;
        }

        $allowedSignatures = $this->resolveAllowedSignatureMethods();
        $sigMethodNode = $sigMethodNodes->item(0);
        $sigAlgorithm = $sigMethodNode instanceof DOMElement ? trim($sigMethodNode->getAttribute('Algorithm')) : '';

        if ($sigAlgorithm !== '' && in_array($sigAlgorithm, $allowedSignatures, true)) {
            return true;
        }

        Log::warning('Verificación XMLDSig rechazada: SignatureMethod no autorizado', [
            'algorithm' => $sigAlgorithm,
            'allowed' => $allowedSignatures,
        ]);

        return false;
    }

    private function validarDigestMethodsPermitidos(DOMXPath $xpath, DOMElement $signatureNode): bool
    {
        $digestMethodNodes = $xpath->query('./ds:SignedInfo/ds:Reference/ds:DigestMethod', $signatureNode);
        if ($digestMethodNodes === false || $digestMethodNodes->length === 0) {
            Log::warning('Verificación XMLDSig rechazada: sin nodos ds:DigestMethod en referencias');

            return false;
        }

        $allowedDigests = $this->resolveAllowedDigestMethods();

        foreach ($digestMethodNodes as $digestNode) {
            $digestAlgorithm = $digestNode instanceof DOMElement ? trim($digestNode->getAttribute('Algorithm')) : '';
            if ($digestAlgorithm === '' || !in_array($digestAlgorithm, $allowedDigests, true)) {
                Log::warning('Verificación XMLDSig rechazada: DigestMethod no autorizado', [
                    'algorithm' => $digestAlgorithm,
                    'allowed' => $allowedDigests,
                ]);

                return false;
            }
        }

        return true;
    }

    protected function extraerCertificadoPemDesdeDom(DOMXPath $xpath): ?string
    {
        $certNodes = $xpath->query('//ds:Signature//ds:X509Certificate');
        if ($certNodes === false || $certNodes->length === 0) {
            return null;
        }

        $firstCertNode = $certNodes->item(0);
        $raw = preg_replace('/\s+/', '', $firstCertNode !== null ? (string) ($firstCertNode->nodeValue ?? '') : '');
        if ($raw === null || $raw === '') {
            return null;
        }

        return "-----BEGIN CERTIFICATE-----\n" .
            chunk_split($raw, 64, "\n") .
            "-----END CERTIFICATE-----\n";
    }

    protected function limpiarMaterialCriptografico(): void
    {
        $this->privateKey = null;
        $this->certData = null;
    }
}
