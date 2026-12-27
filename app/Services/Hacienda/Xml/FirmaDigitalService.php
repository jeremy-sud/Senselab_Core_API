<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml;

use App\Exceptions\HaciendaException;
use App\Models\FeCertificadoDigital;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;

/**
 * Servicio de Firma Digital XAdES-EPES para Comprobantes Electrónicos
 *
 * Implementa firma digital XML según estándar XAdES-EPES requerido por Hacienda CR v4.4.
 * Usa certificados digitales en formato .p12 (PKCS#12) con soporte real para certificados
 * legacy RC2-40-CBC bajo OpenSSL 3.x mediante `proc_open` seguro con pipe descriptor.
 *
 * @see XadesEpesSigner Para la implementación de firma XAdES-EPES
 * @see MH-DGT-RES-0027-2024 Anexo 2 - Mecanismo de seguridad
 */
class FirmaDigitalService
{
    /**
     * Algoritmos de firma y hash por defecto (MH-DGT-RES-0027-2024, retrocompatibles)
     */
    public const SIGNATURE_ALGORITHM = XadesSignatureProfile::SIGNATURE_RSA_SHA256;
    public const DIGEST_ALGORITHM = XadesSignatureProfile::DIGEST_SHA256;

    /**
     * Perfil criptográfico explícito opcional (null = resuelve dinámicamente desde config/hacienda.php)
     */
    protected ?XadesSignatureProfile $signatureProfile = null;

    /**
     * Certificado digital a utilizar
     */
    protected ?FeCertificadoDigital $certificado = null;

    /**
     * Datos del certificado parseado
     *
     * @var array<string, mixed>|null
     */
    protected ?array $certData = null;

    /**
     * Clave privada extraída (PEM string)
     */
    protected ?string $privateKey = null;

    /**
     * Instancia del firmador XAdES-EPES
     */
    protected ?XadesEpesSigner $xadesSigner = null;

    public function __construct(?XadesSignatureProfile $signatureProfile = null)
    {
        $this->signatureProfile = $signatureProfile;
    }

    /**
     * Obtener el perfil criptográfico activo para firma XAdES-EPES.
     */
    public function getSignatureProfile(): XadesSignatureProfile
    {
        return $this->signatureProfile ?? XadesSignatureProfile::fromConfig();
    }

    /**
     * Firmar XML de comprobante electrónico usando XAdES-EPES
     *
     * @param string $xmlString XML sin firmar (versión 4.4)
     * @param int $certificadoId ID del certificado a usar
     * @param int|null $empresaId ID del tenant propietario del certificado (aislamiento explícito)
     * @return string XML firmado con XAdES-EPES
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
     * Firmar XML usando método legacy (XMLDSig básico)
     *
     * @deprecated Use firmar() para XAdES-EPES v4.4 completo
     * @param string $xmlString XML sin firmar
     * @param int $certificadoId ID del certificado a usar
     * @param int|null $empresaId ID del tenant propietario
     * @return string XML firmado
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
     * Cargar y validar certificado digital con verificación explícita de tenant
     *
     * @param int $certificadoId ID del certificado
     * @param int|null $empresaId ID de la empresa propietaria (recomendado en Jobs/Services)
     * @throws HaciendaException
     */
    protected function cargarCertificado(int $certificadoId, ?int $empresaId = null): void
    {
        if ($empresaId !== null) {
            $this->certificado = FeCertificadoDigital::withoutGlobalScopes()
                ->where('id', $certificadoId)
                ->where('empresa_id', $empresaId)
                ->first();
        } else {
            $this->certificado = FeCertificadoDigital::find($certificadoId);
        }

        if (!$this->certificado) {
            throw HaciendaException::certificadoNoEncontrado($certificadoId);
        }

        if (!$this->certificado->activo) {
            throw HaciendaException::certificadoInactivo();
        }

        if ($this->certificado->vencido) {
            throw HaciendaException::certificadoVencido(
                $this->certificado->fecha_vencimiento?->format('d/m/Y') ?? 'desconocida'
            );
        }

        if ($this->certificado->proximo_vencer) {
            Log::warning('Certificado digital próximo a vencer', [
                'certificado_id' => $certificadoId,
                'fecha_vencimiento' => $this->certificado->fecha_vencimiento?->format('d/m/Y'),
                'dias_restantes' => $this->certificado->dias_restantes,
            ]);
        }

        if (!Storage::exists($this->certificado->ruta_archivo)) {
            throw HaciendaException::certificadoArchivoNoEncontrado(
                $this->certificado->ruta_archivo
            );
        }

        $this->leerCertificadoP12();
    }

    /**
     * Leer y parsear certificado .p12 (con soporte OpenSSL 3 -legacy)
     *
     * @throws HaciendaException
     */
    protected function leerCertificadoP12(): void
    {
        if ($this->certificado === null) {
            throw HaciendaException::pkcs12Error();
        }

        $rutaCompleta = Storage::path($this->certificado->ruta_archivo);

        if (!file_exists($rutaCompleta)) {
            throw HaciendaException::certificadoArchivoNoEncontrado($rutaCompleta);
        }

        $p12Content = file_get_contents($rutaCompleta);
        if ($p12Content === false) {
            throw HaciendaException::certificadoLecturaError();
        }

        $password = $this->desencriptarPassword();

        $certs = [];
        $success = @openssl_pkcs12_read($p12Content, $certs, $password);

        // Si falla (ej. RC2-40-CBC bajo OpenSSL 3.x), intentar extracción con `openssl pkcs12 -legacy`
        if (!$success) {
            Log::warning('openssl_pkcs12_read falló, intentando conversión legacy→modern', [
                'certificado_id' => $this->certificado->id,
                'openssl_error' => openssl_error_string(),
            ]);

            $convertedP12 = $this->convertirP12Legacy($rutaCompleta, $password);
            if ($convertedP12 !== null) {
                $certs = [];
                $success = @openssl_pkcs12_read($convertedP12, $certs, $password);
            }
        }

        if (!$success) {
            throw HaciendaException::certificadoPasswordError(
                'Error al leer el certificado .p12. Verifica que la contraseña sea correcta. ' .
                'Error OpenSSL: ' . (openssl_error_string() ?: 'sin detalle')
            );
        }

        if (!isset($certs['pkey']) || !isset($certs['cert'])) {
            throw HaciendaException::certificadoParseError(
                'El certificado .p12 no contiene la clave privada o el certificado público'
            );
        }

        $this->certData = $certs;
        $this->privateKey = (string) $certs['pkey'];

        $this->validarInformacionCertificado((string) $certs['cert']);

        Log::debug('Certificado .p12 cargado correctamente', [
            'certificado_id' => $this->certificado?->id,
            'tiene_clave_privada' => isset($certs['pkey']),
            'tiene_certificado' => isset($certs['cert']),
            'tiene_cadena' => isset($certs['extracerts']),
        ]);
    }

    /**
     * Validar información del certificado X.509
     *
     * @param string $certPem Certificado en formato PEM
     * @throws HaciendaException
     */
    protected function validarInformacionCertificado(string $certPem): void
    {
        if ($this->certificado === null) {
            throw HaciendaException::pkcs12Error();
        }

        $certData = openssl_x509_parse($certPem);

        if ($certData === false) {
            throw HaciendaException::certificadoParseError('Error al parsear el certificado X.509');
        }

        $validFrom = Carbon::createFromTimestamp((int) $certData['validFrom_time_t']);
        $validTo = Carbon::createFromTimestamp((int) $certData['validTo_time_t']);
        $now = Carbon::now();

        if ($now->isBefore($validFrom)) {
            throw HaciendaException::certificadoParseError(
                'El certificado aún no es válido. Será válido desde: ' . $validFrom->format('d/m/Y H:i:s')
            );
        }

        if ($now->isAfter($validTo)) {
            throw HaciendaException::certificadoVencido($validTo->format('d/m/Y H:i:s'));
        }

        $actualizaciones = [];
        $serial = (string) ($certData['serialNumber'] ?? '');
        $emisor = (string) ($certData['issuer']['CN'] ?? $certData['issuer']['O'] ?? 'Desconocido');
        $sujeto = (string) ($certData['subject']['CN'] ?? $certData['subject']['O'] ?? 'Desconocido');

        if (!$this->certificado->numero_serie || $this->certificado->numero_serie !== $serial) {
            $actualizaciones['numero_serie'] = $serial;
        }

        if (!$this->certificado->emisor || $this->certificado->emisor !== $emisor) {
            $actualizaciones['emisor'] = $emisor;
        }

        if (!$this->certificado->sujeto || $this->certificado->sujeto !== $sujeto) {
            $actualizaciones['sujeto'] = $sujeto;
        }

        if (!$this->certificado->fecha_emision || $this->certificado->fecha_emision->ne($validFrom)) {
            $actualizaciones['fecha_emision'] = $validFrom;
        }

        if (!$this->certificado->fecha_vencimiento || $this->certificado->fecha_vencimiento->ne($validTo)) {
            $actualizaciones['fecha_vencimiento'] = $validTo;
        }

        if ($actualizaciones !== []) {
            $this->certificado->update($actualizaciones);

            Log::info('Información del certificado actualizada en BD', [
                'certificado_id' => $this->certificado->id,
                'campos_actualizados' => array_keys($actualizaciones),
            ]);
        }
    }

    /**
     * Convertir certificado .p12 legacy (RC2-40-CBC / 3DES) a PKCS#12 moderno AES-256
     * usando `openssl pkcs12 -legacy` por `proc_open` con contraseña entregada vía pipe fd:3
     * (nunca expuesta en argumentos CLI ni /proc).
     *
     * @param string $rutaP12 Ruta absoluta al archivo .p12 original
     * @param string $password Contraseña del certificado
     * @return string|null Contenido binario del .p12 moderno, o null si falla
     */
    protected function convertirP12Legacy(string $rutaP12, string $password): ?string
    {
        if (!file_exists($rutaP12) || !is_readable($rutaP12)) {
            Log::error('Archivo .p12 no encontrado o no es legible', ['ruta' => $rutaP12]);
            return null;
        }

        try {
            $cmd = [
                'openssl',
                'pkcs12',
                '-legacy',
                '-in',
                $rutaP12,
                '-nodes',
                '-passin',
                'fd:3',
            ];

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
                3 => ['pipe', 'r'],
            ];

            $process = @proc_open($cmd, $descriptors, $pipes);
            if (!is_resource($process)) {
                Log::error('No se pudo iniciar proceso openssl pkcs12 -legacy');
                return null;
            }

            fclose($pipes[0]);
            fwrite($pipes[3], $password . "\n");
            fclose($pipes[3]);

            $pemOutput = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);

            $exitCode = proc_close($process);

            if ($exitCode !== 0 || !is_string($pemOutput) || $pemOutput === '') {
                Log::error('Conversión openssl pkcs12 -legacy falló', [
                    'exit_code' => $exitCode,
                    'stderr' => is_string($stderr) ? trim($stderr) : '',
                ]);
                return null;
            }

            // Extraer certificado principal y clave privada del bundle PEM
            if (!preg_match('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pemOutput, $certMatch)) {
                Log::error('Bundle PEM extraído no contiene bloque CERTIFICATE');
                return null;
            }

            if (!preg_match('/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?-----END [A-Z ]*PRIVATE KEY-----/s', $pemOutput, $keyMatch)) {
                Log::error('Bundle PEM extraído no contiene bloque PRIVATE KEY');
                return null;
            }

            $certPem = $certMatch[0];
            $pkeyPem = $keyMatch[0];

            $newP12 = '';
            $exportSuccess = openssl_pkcs12_export(
                $certPem,
                $newP12,
                $pkeyPem,
                $password,
                [
                    'friendly_name' => 'Certificado Digital Hacienda',
                    'encrypting_algorithm' => OPENSSL_CIPHER_AES_256_CBC,
                ]
            );

            if (!$exportSuccess) {
                Log::error('No se pudo re-exportar certificado moderno AES-256', [
                    'error' => openssl_error_string(),
                ]);
                return null;
            }

            return $newP12;
        } catch (\Throwable $e) {
            Log::error('Error durante conversión de certificado legacy', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Desencriptar password del certificado usando exclusivamente Laravel Crypt (AES-256)
     *
     * @return string Password desencriptado
     * @throws HaciendaException
     */
    protected function desencriptarPassword(): string
    {
        if (!$this->certificado) {
            throw HaciendaException::certificadoPasswordError(
                'El certificado no tiene contraseña configurada'
            );
        }

        try {
            // El cast nativo 'encrypted' en FeCertificadoDigital descifra automáticamente al leer el atributo.
            $password = (string) ($this->certificado->password_encrypted ?? '');
            if ($password === '') {
                throw HaciendaException::certificadoPasswordError(
                    'El certificado no tiene contraseña configurada'
                );
            }

            return $password;
        } catch (DecryptException) {
            throw HaciendaException::certificadoPasswordError(
                'No se pudo desencriptar la contraseña del certificado (debe estar cifrada con Crypt).'
            );
        }
    }

    /**
     * Verificar firma digital y digests referenciados de un XML firmado XAdES-EPES
     *
     * Valida:
     * 1. Presencia de `<ds:Signature>`
     * 2. Integridad criptográfica de TODAS las referencias (`$objDSig->validateReference()`):
     *    documento completo (enveloped), `ds:KeyInfo` y `xades:SignedProperties`.
     * 3. Firma RSA-SHA256 sobre `<ds:SignedInfo>` contra el certificado X.509 embebido (o provisto).
     *
     * @param string $xmlFirmado XML con firma digital
     * @param string|null $certificadoPem Certificado PEM explícito opcional; si es null, se extrae de `<ds:X509Certificate>`
     * @return bool True solo si TODAS las referencias y la firma RSA son válidas
     * @throws HaciendaException Si el XML es inválido o no contiene nodo de firma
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

        // Paso 1 (Crítico): Verificar digests de TODAS las referencias (documento, KeyInfo, SignedProperties)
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

        // Paso 2: Resolver certificado público (parámetro explícito > certData cargado > <ds:X509Certificate> embebido)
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

        // Paso 3: Verificar firma RSA-SHA256 sobre ds:SignedInfo (1 = válida, 0 = inválida, -1 = error)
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
     * Valida que los algoritmos declarados en `<ds:SignedInfo>` (`SignatureMethod` y
     * todos los `DigestMethod` de referencias) pertenezcan a las listas blancas permitidas.
     */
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

    /**
     * Extraer PEM del nodo `<ds:X509Certificate>` de un documento ya parseado
     */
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

    /**
     * Extraer certificado de un XML firmado
     *
     * @param string $xmlFirmado XML con firma
     * @return array<string, mixed>|null Datos del certificado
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
            'valido_desde' => isset($certData['validFrom_time_t']) ?
                Carbon::createFromTimestamp((int) $certData['validFrom_time_t'])->toDateTimeString() : null,
            'valido_hasta' => isset($certData['validTo_time_t']) ?
                Carbon::createFromTimestamp((int) $certData['validTo_time_t'])->toDateTimeString() : null,
        ];
    }

    /**
     * Limpiar clave privada y datos del certificado de memoria tras firmar
     */
    protected function limpiarMaterialCriptografico(): void
    {
        $this->privateKey = null;
        $this->certData = null;
    }

    /**
     * Convertir XML firmado a Base64 para envío a Hacienda
     */
    public function convertirABase64(string $xmlFirmado): string
    {
        return base64_encode($xmlFirmado);
    }

    /**
     * Obtener información del certificado actualmente cargado
     *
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
}
