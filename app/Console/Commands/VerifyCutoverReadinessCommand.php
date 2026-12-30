<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Listeners\Octane\ResetSenselabRequestState;
use App\Services\EncryptionService;
use App\Support\AppVersion;
use Illuminate\Console\Command;
use Laravel\Octane\Events\RequestTerminated;
use OpenTelemetry\Contrib\Otlp\SpanExporter as OtlpSpanExporter;
use OpenTelemetry\SDK\Trace\TracerProvider;

/**
 * Verificador pre-vuelo para el cutover productivo a FrankenPHP/Octane y rotación D6 (FASE 65.2).
 */
class VerifyCutoverReadinessCommand extends Command
{
    protected $signature = 'ops:verify-cutover-readiness
        {--json : Emitir el reporte de pre-condiciones en formato JSON estructurado}';

    protected $description = 'Verifica pre-condiciones técnicas para cutover productivo FrankenPHP/Octane, OTel OTLP y rotación D6.';

    public function handle(): int
    {
        $checks = [
            'php_extensions' => $this->checkPhpExtensions(),
            'octane_config' => $this->checkOctaneConfiguration(),
            'logging_no_uid_processor' => $this->checkNoStaticUidProcessor(),
            'cipher_aes256' => $this->checkSecureCipher(),
            'version_ssot' => $this->checkVersionSsot(),
            'frankenphp_dockerfile' => $this->checkFrankenphpDockerfile(),
            'opentelemetry_sdk' => $this->checkOpenTelemetrySdk(),
            'd6_previous_keys_support' => $this->checkPreviousKeysSupport(),
        ];

        $allPassed = true;
        foreach ($checks as $check) {
            if (! $check['passed']) {
                $allPassed = false;
                break;
            }
        }

        $payload = [
            'ready' => $allPassed,
            'version' => AppVersion::current(),
            'environment' => (string) config('app.env', 'production'),
            'checks' => $checks,
        ];

        if ((bool) $this->option('json')) {
            $this->line(json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $allPassed ? self::SUCCESS : self::FAILURE;
        }

        $rows = [];
        foreach ($checks as $name => $check) {
            $rows[] = [$name, $check['passed'] ? 'PASS' : 'FAIL', $check['detail']];
        }

        $this->table(['Check', 'Estado', 'Detalle'], $rows);

        if ($allPassed) {
            $this->info('Pre-condiciones de cutover FrankenPHP/Octane y rotación D6 verificadas (READY).');

            return self::SUCCESS;
        }

        $this->error('Faltan pre-condiciones críticas antes de ejecutar el cutover productivo.');

        return self::FAILURE;
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function checkPhpExtensions(): array
    {
        $required = ['bcmath', 'openssl', 'pdo_mysql', 'mbstring', 'dom', 'simplexml', 'libxml', 'zlib'];
        $missing = array_values(array_filter($required, static fn (string $ext): bool => ! extension_loaded($ext)));

        return [
            'passed' => $missing === [],
            'detail' => $missing === []
                ? 'Extensiones obligatorias cargadas (' . implode(', ', $required) . ')'
                : 'Faltan extensiones: ' . implode(', ', $missing),
        ];
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function checkOctaneConfiguration(): array
    {
        $server = (string) config('octane.server', '');
        /** @var array<string, mixed> $listeners */
        $listeners = (array) config('octane.listeners', []);
        $terminatedListeners = is_array($listeners[RequestTerminated::class] ?? null)
            ? $listeners[RequestTerminated::class]
            : [];

        $hasResetListener = in_array(ResetSenselabRequestState::class, $terminatedListeners, true);
        $passed = $server === 'frankenphp' && $hasResetListener;

        return [
            'passed' => $passed,
            'detail' => $passed
                ? 'OCTANE_SERVER=frankenphp + ResetSenselabRequestState activo en RequestTerminated'
                : "Configuración Octane incompleta (server='{$server}', reset_listener=" . ($hasResetListener ? 'yes' : 'no') . ')',
        ];
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function checkNoStaticUidProcessor(): array
    {
        $loggingRaw = is_file(config_path('logging.php'))
            ? (string) file_get_contents(config_path('logging.php'))
            : '';
        $hasUidProcessor = str_contains($loggingRaw, 'UidProcessor');

        return [
            'passed' => ! $hasUidProcessor,
            'detail' => ! $hasUidProcessor
                ? 'Sin Monolog UidProcessor estático en config/logging.php'
                : 'Se detectó UidProcessor en config/logging.php (riesgo de correlación estática en Octane)',
        ];
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function checkSecureCipher(): array
    {
        $cipher = (string) config('app.cipher', '');
        try {
            EncryptionService::assertSecureCipher($cipher);

            return [
                'passed' => true,
                'detail' => "Cipher validado: {$cipher}",
            ];
        } catch (\Throwable $e) {
            return [
                'passed' => false,
                'detail' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function checkVersionSsot(): array
    {
        $versionPath = base_path('VERSION');
        if (! is_file($versionPath)) {
            return ['passed' => false, 'detail' => 'Falta archivo raíz VERSION'];
        }

        $fileVersion = trim((string) file_get_contents($versionPath));
        $passed = AppVersion::isValidSemVer($fileVersion) && $fileVersion === AppVersion::CURRENT;

        return [
            'passed' => $passed,
            'detail' => $passed
                ? "VERSION ({$fileVersion}) sincronizada con AppVersion::CURRENT"
                : "Desajuste VERSION='{$fileVersion}' vs AppVersion::CURRENT='" . AppVersion::CURRENT . "'",
        ];
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function checkFrankenphpDockerfile(): array
    {
        $path = base_path('Dockerfile.frankenphp');
        if (! is_file($path)) {
            return ['passed' => false, 'detail' => 'Falta Dockerfile.frankenphp'];
        }

        $content = (string) file_get_contents($path);
        $hasNonRoot = str_contains($content, 'USER laravel');
        $hasOctaneCmd = str_contains($content, 'octane:frankenphp');
        $passed = $hasNonRoot && $hasOctaneCmd;

        return [
            'passed' => $passed,
            'detail' => $passed
                ? 'Dockerfile.frankenphp hardened (USER laravel + octane:frankenphp)'
                : 'Dockerfile.frankenphp carece de USER laravel o octane:frankenphp',
        ];
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function checkOpenTelemetrySdk(): array
    {
        $passed = class_exists(TracerProvider::class) && class_exists(OtlpSpanExporter::class);

        return [
            'passed' => $passed,
            'detail' => $passed
                ? 'open-telemetry/sdk + exporter-otlp (HTTP JSON) disponibles'
                : 'Faltan paquetes open-telemetry/sdk u open-telemetry/exporter-otlp',
        ];
    }

    /**
     * @return array{passed: bool, detail: string}
     */
    private function checkPreviousKeysSupport(): array
    {
        $previousKeys = config('app.previous_keys', []);
        $count = is_array($previousKeys) ? count($previousKeys) : 0;

        return [
            'passed' => is_array($previousKeys),
            'detail' => "Soporte Laravel APP_PREVIOUS_KEYS operativo (llaves previas configuradas: {$count})",
        ];
    }
}
