<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Fuente única de verdad (SSOT) para el versionado SemVer de Senselab Core API.
 *
 * Sincronizada con el archivo raíz `VERSION`, `composer.json`, `package.json`,
 * `storage/api-docs/api-docs.json`, `Dockerfiles` y manifiestos Kubernetes mediante
 * `scripts/check-version-consistency.php` y `AntigravityRulesComplianceTest`.
 *
 * Compatible con `php artisan config:cache` y con workers persistentes FrankenPHP/Octane.
 */
final class AppVersion
{
    public const string CURRENT = '6.0.0';

    public const string HEADER_NAME = 'X-API-Version';

    public const string CANONICAL_PREFIX = '/api';

    public const string PACKAGE_SLUG = 'senselab-core-api';

    private const string SEMVER_PATTERN = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-((?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*))?(?:\+([0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*))?$/';

    /**
     * Versión SemVer activa en tiempo de ejecución (`config('app.version')` o `CURRENT`).
     */
    public static function current(): string
    {
        if (function_exists('config')) {
            try {
                $configured = config('app.version');
                if (is_string($configured)) {
                    $trimmed = trim($configured);
                    if ($trimmed !== '') {
                        return ltrim($trimmed, 'vV');
                    }
                }
            } catch (\Throwable) {
                // Fallback seguro fuera del contenedor de aplicación (CLI aislado / bootstrap)
            }
        }

        return self::CURRENT;
    }

    /**
     * Etiqueta Git / contenedor canónica con prefijo `v` (ej. `v6.0.0`).
     */
    public static function tag(): string
    {
        return 'v' . self::current();
    }

    /**
     * Versión mayor SemVer (ej. `6`).
     */
    public static function major(): string
    {
        return explode('.', self::current())[0];
    }

    /**
     * Línea mayor.menor SemVer (ej. `6.0`).
     */
    public static function minorLine(): string
    {
        $parts = explode('.', self::current());

        return $parts[0] . '.' . ($parts[1] ?? '0');
    }

    /**
     * Identificador canónico de release para Sentry (ej. `senselab-core-api@6.0.0`).
     */
    public static function sentryRelease(): string
    {
        return self::PACKAGE_SLUG . '@' . self::current();
    }

    /**
     * Cabecera `User-Agent` estandarizada para llamadas salientes (webhooks e integraciones CR).
     */
    public static function userAgent(bool $includeUrl = false): string
    {
        if ($includeUrl) {
            return 'SenselabCoreAPI/' . self::current() . ' (+https://api.scisenselab.com)';
        }

        return 'Senselab_Core_API/' . self::current();
    }

    /**
     * Valida estrictamente el formato Semantic Versioning 2.0.0 (`MAJOR.MINOR.PATCH`).
     */
    public static function isValidSemVer(string $version): bool
    {
        return preg_match(self::SEMVER_PATTERN, trim($version)) === 1;
    }
}
