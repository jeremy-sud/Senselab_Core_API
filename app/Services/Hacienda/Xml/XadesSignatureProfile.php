<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml;

use App\Exceptions\HaciendaException;

/**
 * Perfil criptográfico inmutable y tipado para firma digital XAdES-EPES (Hacienda CR v4.4+).
 *
 * Centraliza las URIs XMLDSig/XAdES y parámetros de digest/firma para desacoplar la
 * construcción del árbol XML de algoritmos concretos (actualmente RSA-SHA256 + SHA-256
 * según MH-DGT-RES-0027-2024) y facilitar la incorporación futura de perfiles más fuertes
 * o post-cuánticos (ej. ML-DSA) sin alterar XadesEpesSigner.
 */
final readonly class XadesSignatureProfile
{
    public const NS_DS = 'http://www.w3.org/2000/09/xmldsig#';
    public const NS_XADES = 'http://uri.etsi.org/01903/v1.3.2#';

    public const SIGNATURE_RSA_SHA256 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';
    public const SIGNATURE_RSA_SHA384 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha384';
    public const SIGNATURE_RSA_SHA512 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha512';

    public const DIGEST_SHA256 = 'http://www.w3.org/2001/04/xmlenc#sha256';
    public const DIGEST_SHA384 = 'http://www.w3.org/2001/04/xmldsig-more#sha384';
    public const DIGEST_SHA512 = 'http://www.w3.org/2001/04/xmlenc#sha512';

    public const C14N_EXC = 'http://www.w3.org/2001/10/xml-exc-c14n#';
    public const TRANSFORM_ENVELOPED = 'http://www.w3.org/2000/09/xmldsig#enveloped-signature';
    public const TRANSFORM_XPATH = 'http://www.w3.org/TR/1999/REC-xpath-19991116';
    public const TYPE_SIGNED_PROPERTIES = 'http://uri.etsi.org/01903#SignedProperties';

    public const DEFAULT_PROFILE = 'hacienda_v44_rsa_sha256';

    /** @var list<string> */
    private const FORBIDDEN_URI_FRAGMENTS = [
        '#sha1',
        '#rsa-sha1',
        '#dsa-sha1',
        '#hmac-sha1',
        '#md5',
        '#ripemd160',
    ];

    /** @var list<string> */
    private const FORBIDDEN_HASH_ALGORITHMS = [
        'md5',
        'sha1',
        'ripemd160',
    ];

    /**
     * @throws HaciendaException
     */
    public function __construct(
        public string $name,
        public string $signatureMethodUri,
        public string $digestMethodUri,
        public string $policyDigestMethodUri,
        public string $canonicalizationMethodUri,
        public string $envelopedTransformUri,
        public string $signedPropertiesTypeUri,
        public string $phpHashAlgorithm,
        public int|string $opensslSignatureAlgorithm,
    ) {
        $this->assertValid();
    }

    /**
     * Perfil obligatorio por defecto para Hacienda Costa Rica v4.4 (MH-DGT-RES-0027-2024).
     */
    public static function haciendaV44Default(): self
    {
        return new self(
            name: self::DEFAULT_PROFILE,
            signatureMethodUri: self::SIGNATURE_RSA_SHA256,
            digestMethodUri: self::DIGEST_SHA256,
            policyDigestMethodUri: self::DIGEST_SHA256,
            canonicalizationMethodUri: self::C14N_EXC,
            envelopedTransformUri: self::TRANSFORM_ENVELOPED,
            signedPropertiesTypeUri: self::TYPE_SIGNED_PROPERTIES,
            phpHashAlgorithm: 'sha256',
            opensslSignatureAlgorithm: OPENSSL_ALGO_SHA256,
        );
    }

    /**
     * Resuelve el perfil criptográfico activo desde `config/hacienda.php` (`hacienda.xades`).
     *
     * @throws HaciendaException
     */
    public static function fromConfig(?string $profileName = null): self
    {
        $resolvedName = $profileName !== null && trim($profileName) !== ''
            ? trim($profileName)
            : trim((string) config('hacienda.xades.crypto_profile', self::DEFAULT_PROFILE));

        if ($resolvedName === '') {
            $resolvedName = self::DEFAULT_PROFILE;
        }

        $profiles = config('hacienda.xades.profiles');

        if (! is_array($profiles) || ! array_key_exists($resolvedName, $profiles)) {
            if ($resolvedName === self::DEFAULT_PROFILE && (! is_array($profiles) || $profiles === [])) {
                return self::haciendaV44Default();
            }

            throw HaciendaException::parametroInvalido(
                "Perfil criptográfico XAdES-EPES no registrado en hacienda.xades.profiles: '{$resolvedName}'."
            );
        }

        $entry = $profiles[$resolvedName];
        if (! is_array($entry)) {
            throw HaciendaException::parametroInvalido(
                "Configuración inválida para el perfil criptográfico XAdES-EPES '{$resolvedName}'."
            );
        }

        return new self(
            name: $resolvedName,
            signatureMethodUri: self::requireString($entry, 'signature_method', self::SIGNATURE_RSA_SHA256),
            digestMethodUri: self::requireString($entry, 'digest_method', self::DIGEST_SHA256),
            policyDigestMethodUri: self::requireString($entry, 'policy_digest_method', self::DIGEST_SHA256),
            canonicalizationMethodUri: self::requireString($entry, 'canonicalization_method', self::C14N_EXC),
            envelopedTransformUri: self::requireString($entry, 'enveloped_transform', self::TRANSFORM_ENVELOPED),
            signedPropertiesTypeUri: self::requireString($entry, 'signed_properties_type', self::TYPE_SIGNED_PROPERTIES),
            phpHashAlgorithm: self::requireString($entry, 'hash_algorithm', 'sha256'),
            opensslSignatureAlgorithm: self::resolveOpenSslAlgorithm($entry['openssl_algorithm'] ?? 'sha256'),
        );
    }

    /**
     * Lista blanca efectiva de URIs `ds:SignatureMethod` permitidas en verificación.
     *
     * @return list<string>
     */
    public static function allowedSignatureMethodsFromConfig(): array
    {
        $defaults = [
            self::SIGNATURE_RSA_SHA256,
            self::SIGNATURE_RSA_SHA384,
            self::SIGNATURE_RSA_SHA512,
        ];

        $configured = config('hacienda.xades.allowed_signature_methods', $defaults);
        if (! is_array($configured)) {
            return $defaults;
        }

        return self::filterAllowedUris($configured, $defaults);
    }

    /**
     * Lista blanca efectiva de URIs `ds:DigestMethod` permitidas en verificación.
     *
     * @return list<string>
     */
    public static function allowedDigestMethodsFromConfig(): array
    {
        $defaults = [
            self::DIGEST_SHA256,
            self::DIGEST_SHA384,
            self::DIGEST_SHA512,
        ];

        $configured = config('hacienda.xades.allowed_digest_methods', $defaults);
        if (! is_array($configured)) {
            return $defaults;
        }

        return self::filterAllowedUris($configured, $defaults);
    }

    /**
     * Determina si una URI XMLDSig/XAdES corresponde a un algoritmo débil o deprecado.
     */
    public static function isWeakAlgorithmUri(string $uri): bool
    {
        $lower = strtolower(trim($uri));
        if ($lower === '') {
            return true;
        }

        foreach (self::FORBIDDEN_URI_FRAGMENTS as $fragment) {
            if (str_contains($lower, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws HaciendaException
     */
    private function assertValid(): void
    {
        $requiredStrings = [
            'name' => $this->name,
            'signature_method' => $this->signatureMethodUri,
            'digest_method' => $this->digestMethodUri,
            'policy_digest_method' => $this->policyDigestMethodUri,
            'canonicalization_method' => $this->canonicalizationMethodUri,
            'enveloped_transform' => $this->envelopedTransformUri,
            'signed_properties_type' => $this->signedPropertiesTypeUri,
            'hash_algorithm' => $this->phpHashAlgorithm,
        ];

        foreach ($requiredStrings as $field => $value) {
            if (trim($value) === '') {
                throw HaciendaException::parametroInvalido(
                    "El parámetro '{$field}' del perfil XAdES-EPES no puede estar vacío."
                );
            }
        }

        foreach ([
            'signature_method' => $this->signatureMethodUri,
            'digest_method' => $this->digestMethodUri,
            'policy_digest_method' => $this->policyDigestMethodUri,
        ] as $field => $uri) {
            if (self::isWeakAlgorithmUri($uri)) {
                throw HaciendaException::parametroInvalido(
                    "Algoritmo criptográfico débil o prohibido en '{$field}': '{$uri}'."
                );
            }
        }

        $normalizedHash = strtolower(trim($this->phpHashAlgorithm));
        if (in_array($normalizedHash, self::FORBIDDEN_HASH_ALGORITHMS, true)) {
            throw HaciendaException::parametroInvalido(
                "Algoritmo de digest débil o prohibido en perfil XAdES-EPES: '{$this->phpHashAlgorithm}'."
            );
        }

        if (! in_array($normalizedHash, hash_algos(), true)) {
            throw HaciendaException::parametroInvalido(
                "Algoritmo de digest no soportado por el runtime PHP: '{$this->phpHashAlgorithm}'."
            );
        }

        if (is_int($this->opensslSignatureAlgorithm)) {
            if (in_array($this->opensslSignatureAlgorithm, [OPENSSL_ALGO_SHA1, OPENSSL_ALGO_MD5], true)) {
                throw HaciendaException::parametroInvalido(
                    'Algoritmo de firma OpenSSL débil o prohibido (SHA-1/MD5).'
                );
            }
        } else {
            $normalizedOpenSsl = strtolower(trim($this->opensslSignatureAlgorithm));
            if ($normalizedOpenSsl === '' || in_array($normalizedOpenSsl, self::FORBIDDEN_HASH_ALGORITHMS, true)) {
                throw HaciendaException::parametroInvalido(
                    "Algoritmo de firma OpenSSL inválido o prohibido: '{$this->opensslSignatureAlgorithm}'."
                );
            }
        }
    }

    /**
     * @param array<mixed, mixed> $entry
     */
    private static function requireString(array $entry, string $key, string $default): string
    {
        $value = $entry[$key] ?? $default;

        return is_string($value) ? trim($value) : $default;
    }

    private static function resolveOpenSslAlgorithm(mixed $raw): int|string
    {
        if (is_int($raw)) {
            return $raw;
        }

        if (! is_string($raw)) {
            return OPENSSL_ALGO_SHA256;
        }

        $trimmed = trim($raw);

        return match (strtolower($trimmed)) {
            'sha256' => OPENSSL_ALGO_SHA256,
            'sha384' => OPENSSL_ALGO_SHA384,
            'sha512' => OPENSSL_ALGO_SHA512,
            default => $trimmed,
        };
    }

    /**
     * @param array<mixed, mixed> $configured
     * @param list<string> $fallback
     * @return list<string>
     */
    private static function filterAllowedUris(array $configured, array $fallback): array
    {
        $filtered = [];

        foreach ($configured as $uri) {
            if (! is_string($uri)) {
                continue;
            }

            $trimmed = trim($uri);
            if ($trimmed === '' || self::isWeakAlgorithmUri($trimmed)) {
                continue;
            }

            $filtered[] = $trimmed;
        }

        $unique = array_values(array_unique($filtered));

        return $unique !== [] ? $unique : $fallback;
    }
}
