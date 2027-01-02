<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Support\AppVersion;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * Guardián arquitectónico automatizado de las Reglas Antigravity (FASE 53 — API-03 / SEC-13 / SEC-16).
 *
 * Impide cualquier regresión hacia controladores gordos, lógica SQL/transaccional
 * en capa HTTP, traits muertos de cifrado o rutas RBAC con operadores OR-coma / dot-notation.
 */
class AntigravityRulesComplianceTest extends TestCase
{
    #[Test]
    public function controllers_comply_strictly_with_rule_2_service_layer(): void
    {
        $controllersDir = base_path('app/Http/Controllers');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($controllersDir));
        $violations = [];

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relativePath = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
            $code = (string) file_get_contents($file->getPathname());
            $tokens = token_get_all($code);

            // Reconstruir fuente sin comentarios ni docblocks para evitar falsos positivos
            $stripped = '';
            foreach ($tokens as $token) {
                if (is_array($token)) {
                    if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                        $stripped .= str_repeat("\n", substr_count($token[1], "\n"));
                        continue;
                    }
                    $stripped .= $token[1];
                } else {
                    $stripped .= $token;
                }
            }

            $forbiddenPatterns = [
                'Validator::make(' => '/\bValidator::make\s*\(/',
                '$request->validate(' => '/\$[A-Za-z_][A-Za-z0-9_]*->validate\s*\(/',
                'DB::table(' => '/\bDB::table\s*\(/',
                'DB::transaction(' => '/\bDB::transaction\s*\(/',
                'DB::beginTransaction(' => '/\bDB::beginTransaction\s*\(/',
                'Model::create(' => '/::create\s*\(/',
                'Model::forceCreate(' => '/::forceCreate\s*\(/',
                'Model::firstOrCreate(' => '/::firstOrCreate\s*\(/',
                'Model::updateOrCreate(' => '/::updateOrCreate\s*\(/',
                '->save(' => '/->save\s*\(/',
                '->update(' => '/->update\s*\(/',
                '->delete(' => '/->delete\s*\(/',
                '->forceDelete(' => '/->forceDelete\s*\(/',
            ];

            foreach ($forbiddenPatterns as $label => $pattern) {
                if (preg_match_all($pattern, $stripped, $matches, PREG_OFFSET_CAPTURE)) {
                    foreach ($matches[0] as $match) {
                        $line = substr_count(substr($stripped, 0, (int) $match[1]), "\n") + 1;
                        $violations[] = "{$relativePath}:{$line} usa patrón prohibido [{$label}]";
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Se detectaron violaciones a la Regla 2 (Service Layer) en controladores:\n" . implode("\n", $violations)
        );
    }

    #[Test]
    public function routes_enforce_granular_canonical_rbac_without_or_comma_or_api_resource(): void
    {
        $routeFiles = glob(base_path('routes/api/*.php')) ?: [];
        $this->assertNotEmpty($routeFiles);

        $violations = [];
        foreach ($routeFiles as $file) {
            $basename = basename($file);
            $content = (string) file_get_contents($file);

            if (preg_match_all("/permission:[^'\"\]]*,/", $content, $matches)) {
                $violations[] = "{$basename}: contiene middleware permission con lista OR-coma ({$matches[0][0]})";
            }

            if (preg_match_all("/permission:[^'\"\]]*\./", $content, $matches)) {
                $violations[] = "{$basename}: contiene middleware permission con dot-notation heredada ({$matches[0][0]})";
            }

            if (preg_match_all('/Route::apiResource\s*\(/', $content, $matches)) {
                $violations[] = "{$basename}: contiene Route::apiResource sin desglose granular por verbo HTTP";
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Se detectaron violaciones RBAC en routes/api/*.php:\n" . implode("\n", $violations)
        );
    }

    #[Test]
    public function dead_encryption_traits_remain_removed_and_native_encrypted_casts_active(): void
    {
        $this->assertFileDoesNotExist(base_path('app/Traits/EncryptsAttributes.php'));
        $this->assertFileDoesNotExist(base_path('app/Traits/HasEncryptedAttributes.php'));
        $this->assertFileDoesNotExist(base_path('app/Traits/HasSafeErrorHandling.php'));
        $this->assertFileDoesNotExist(base_path('app/Traits/HasAuditableEvents.php'));

        $this->assertSame('encrypted', (new \App\Models\Webhook())->getCasts()['secret'] ?? null);
        $this->assertSame('encrypted', (new \App\Models\CuentaBancaria())->getCasts()['numero_cuenta'] ?? null);
        $this->assertSame('encrypted', (new \App\Models\CuentaBancaria())->getCasts()['iban'] ?? null);
        $this->assertSame('encrypted', (new \App\Models\FeCertificadoDigital())->getCasts()['password_encrypted'] ?? null);
        $this->assertSame('encrypted', (new \App\Models\FeOAuthToken())->getCasts()['access_token'] ?? null);
        $this->assertSame('encrypted', (new \App\Models\FeOAuthToken())->getCasts()['refresh_token'] ?? null);
    }

    #[Test]
    public function phpstan_level_8_is_honest_with_zero_wildcards_and_bounded_baseline(): void
    {
        $bannedWildcards = [
            'Call to an undefined method .*',
            'Access to an undefined property .*',
            'Parameter .* expects',
            '.* on .*\\|null',
            '.* on (int|string|bool|float|array|null|mixed)',
            'is always (true|false)',
            'reportUnmatchedIgnoredErrors: false',
            'phpstan-baseline.neon',
        ];

        foreach (['phpstan.neon', 'phpstan-no-baseline.neon'] as $file) {
            $content = (string) file_get_contents(base_path($file));
            $this->assertMatchesRegularExpression('/^\s*level:\s*8\s*$/m', $content, "{$file} debe mantenerse en nivel 8");
            $this->assertMatchesRegularExpression(
                '/^\s*reportUnmatchedIgnoredErrors:\s*true\s*$/m',
                $content,
                "{$file} debe activar reportUnmatchedIgnoredErrors: true"
            );
            $this->assertDoesNotMatchRegularExpression(
                '/^\s*ignoreErrors:/m',
                $content,
                "{$file} no puede contener ignoreErrors tras la erradicación total del baseline (FASE 60)"
            );

            foreach ($bannedWildcards as $pattern) {
                $this->assertStringNotContainsString(
                    $pattern,
                    $content,
                    "{$file} no puede contener la supresión comodín prohibida: {$pattern}"
                );
            }
        }

        $this->assertFileDoesNotExist(
            base_path('phpstan-baseline.neon'),
            'phpstan-baseline.neon fue erradicado en FASE 60 (techo = 0) y no debe reintroducirse.'
        );
    }

    #[Test]
    public function tests_contain_zero_permissive_tautology_assertions(): void
    {
        $testsDir = base_path('tests');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testsDir));
        $violations = [];

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            if ($file->getBasename() === 'AntigravityRulesComplianceTest.php') {
                continue;
            }

            $relativePath = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
            $content = (string) file_get_contents($file->getPathname());

            if (preg_match('/assertContains\s*\([^;]*status\(\)\s*,\s*\[[^\]]*200[^\]]*(401|403|404|422|500)/', $content)) {
                $violations[] = "{$relativePath}: contiene aserción tautológica assertContains(status, [200, error])";
            }

            if (preg_match('/assertGreaterThanOrEqual\s*\(\s*0\s*,/', $content)) {
                $violations[] = "{$relativePath}: contiene aserción tautológica assertGreaterThanOrEqual(0, ...)";
            }
        }

        $this->assertSame([], $violations, "Tautologías prohibidas detectadas:\n" . implode("\n", $violations));
    }

    #[Test]
    public function v6_ga_runtime_hygiene_license_and_env_example_contracts_hold(): void
    {
        // FASE 57: Sin paquetes/artefactos fantasma ni secretos en texto plano en K8s
        $this->assertFileDoesNotExist(base_path('config/horizon.php'));
        $this->assertFileDoesNotExist(base_path('app/Traits/UseReadReplica.php'));
        $this->assertFileDoesNotExist(base_path('kubernetes/base/secret.yaml'));
        $this->assertFileExists(base_path('config/octane.php'));
        $this->assertFileExists(base_path('public/frankenphp-worker.php'));
        $this->assertFileExists(base_path('docs/architecture/ADR-003-runtime-queues-scalability-v6.md'));

        // .gitignore debe ignorar /vendor
        $gitignore = (string) file_get_contents(base_path('.gitignore'));
        $this->assertMatchesRegularExpression('/^\/vendor\s*$/m', $gitignore);

        // La licencia del código se declara igual en Composer y npm.
        $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
        $package = json_decode((string) file_get_contents(base_path('package.json')), true);
        $this->assertIsArray($composer);
        $this->assertIsArray($package);
        $this->assertSame('Apache-2.0', $composer['license'] ?? null);
        $this->assertSame('Apache-2.0', $package['license'] ?? null);
        $this->assertFileExists(base_path('LICENSE'));
        $this->assertTrue($package['private'] ?? false);

        // .env.example cubre el 100% de variables env() declaradas en config/*.php y sin certificado personal
        $example = (string) file_get_contents(base_path('.env.example'));
        $leakedLegacyPassword = 'Senselab' . '2024!';
        $this->assertStringNotContainsString('010647095827.p12', $example);
        $this->assertStringNotContainsString($leakedLegacyPassword, $example);

        // Ningún documento público ni seeder debe exponer la contraseña heredada ni credenciales reales en README
        foreach ([
            'README.md',
            'ESTADO_ACTUAL_PROYECTO.md',
            'docs/guides/SETUP_AND_API_QUICKSTART.md',
            'docs/guides/TROUBLESHOOTING_AND_FAQ.md',
            'database/seeders/UsuarioAdminSeeder.php',
            'database/seeders/FoundersSeeder.php',
        ] as $guardedFile) {
            $guardedContent = (string) file_get_contents(base_path($guardedFile));
            $this->assertStringNotContainsString(
                $leakedLegacyPassword,
                $guardedContent,
                "{$guardedFile} no debe exponer la contraseña heredada."
            );
        }

        $readmeContent = (string) file_get_contents(base_path('README.md'));
        $this->assertStringNotContainsString(
            'admin@scisenselab.com',
            $readmeContent,
            'README.md no debe exponer el correo administrativo real.'
        );

        $present = [];
        if (preg_match_all('/^\s*#?\s*([A-Z][A-Z0-9_]+)\s*=/m', $example, $mPresent)) {
            foreach ($mPresent[1] as $key) {
                $present[$key] = true;
            }
        }

        $missing = [];
        foreach (glob(base_path('config/*.php')) ?: [] as $configFile) {
            $content = (string) file_get_contents($configFile);
            if (preg_match_all('/\benv\(\s*[\'"]([A-Z0-9_]+)[\'"]/', $content, $mEnv)) {
                foreach ($mEnv[1] as $envKey) {
                    if (! isset($present[$envKey])) {
                        $missing[] = basename($configFile) . ':' . $envKey;
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'Variables env() faltantes en .env.example');
    }

    #[Test]
    public function version_ssot_is_consistent_across_runtime_contracts_and_infrastructure(): void
    {
        $versionFile = base_path('VERSION');
        $this->assertFileExists($versionFile);

        $expected = trim((string) file_get_contents($versionFile));
        $this->assertTrue(AppVersion::isValidSemVer($expected), "VERSION debe cumplir SemVer 2.0.0: '{$expected}'");
        $this->assertSame($expected, AppVersion::CURRENT);

        $composer = json_decode((string) file_get_contents(base_path('composer.json')), true, 512, JSON_THROW_ON_ERROR);
        $package = json_decode((string) file_get_contents(base_path('package.json')), true, 512, JSON_THROW_ON_ERROR);
        $openApi = json_decode((string) file_get_contents(base_path('storage/api-docs/api-docs.json')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($expected, $composer['version'] ?? null);
        $this->assertSame($expected, $package['version'] ?? null);
        $this->assertSame($expected, $openApi['info']['version'] ?? null);

        $tsContracts = (string) file_get_contents(base_path('docs/api/senselab-api.types.d.ts'));
        $this->assertStringContainsString(
            sprintf('export type SenselabApiVersion = %s;', json_encode($expected)),
            $tsContracts
        );

        $sonar = (string) file_get_contents(base_path('sonar-project.properties'));
        $this->assertMatchesRegularExpression('/^sonar\.projectVersion=' . preg_quote($expected, '/') . '$/m', $sonar);

        foreach (['.env.example', '.env.docker.example', '.env.testing.example'] as $envFile) {
            $envContent = (string) file_get_contents(base_path($envFile));
            $this->assertMatchesRegularExpression(
                '/^APP_VERSION=' . preg_quote($expected, '/') . '$/m',
                $envContent,
                "{$envFile} debe declarar APP_VERSION={$expected}"
            );
        }

        foreach (['Dockerfile', 'Dockerfile.frankenphp'] as $dockerfile) {
            $dockerContent = (string) file_get_contents(base_path($dockerfile));
            $this->assertStringContainsString("LABEL version=\"{$expected}\"", $dockerContent);
            $this->assertStringContainsString("LABEL org.opencontainers.image.version=\"{$expected}\"", $dockerContent);
        }

        $kustomization = (string) file_get_contents(base_path('kubernetes/base/kustomization.yaml'));
        $this->assertStringContainsString("app.kubernetes.io/version: \"{$expected}\"", $kustomization);

        $configMap = (string) file_get_contents(base_path('kubernetes/base/configmap.yaml'));
        $this->assertStringContainsString("APP_VERSION: \"{$expected}\"", $configMap);
    }

    #[Test]
    public function all_app_php_files_declare_strict_types(): void
    {
        $appDir = base_path('app');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($appDir));
        $missing = [];

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $content = (string) file_get_contents($file->getPathname());
            if (! preg_match('/^\s*declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;/m', $content)) {
                $missing[] = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
            }
        }

        $this->assertSame(
            [],
            $missing,
            "Archivos en app/ sin declare(strict_types=1);:\n" . implode("\n", $missing)
        );
    }

    #[Test]
    public function all_eloquent_models_have_matching_factories(): void
    {
        $models = array_map(
            static fn (string $file): string => basename($file, '.php'),
            glob(base_path('app/Models/*.php')) ?: []
        );
        $this->assertNotEmpty($models);

        $missing = [];
        foreach ($models as $model) {
            $factoryPath = base_path("database/factories/{$model}Factory.php");
            if (! is_file($factoryPath)) {
                $missing[] = $model;
            }
        }

        $this->assertSame(
            [],
            $missing,
            'Modelos sin Factory correspondiente en database/factories/: ' . implode(', ', $missing)
        );
    }

    #[Test]
    public function all_eloquent_models_have_matching_openapi_schemas(): void
    {
        $models = array_map(
            static fn (string $file): string => basename($file, '.php'),
            glob(base_path('app/Models/*.php')) ?: []
        );
        $this->assertNotEmpty($models);

        $schemasDir = base_path('app/Http/Schemas');
        $existing = [];
        foreach (glob($schemasDir . '/*Schema.php') ?: [] as $schemaFile) {
            $base = preg_replace('/Schema\.php$/', '', basename($schemaFile));
            if (is_string($base)) {
                $existing[strtolower($base)] = true;
            }
            $content = (string) file_get_contents($schemaFile);
            if (preg_match('/schema:\s*[\'"]([^\'"]+)[\'"]/', $content, $m)) {
                $existing[strtolower($m[1])] = true;
            }
        }
        // Alias histórico singularizado
        $existing['cabys'] = isset($existing['caby']) || isset($existing['cabys']);

        $missing = [];
        foreach ($models as $model) {
            if (empty($existing[strtolower($model)])) {
                $missing[] = $model;
            }
        }

        $this->assertSame(
            [],
            $missing,
            'Modelos sin #[OA\Schema] correspondiente en app/Http/Schemas/ (FASE 69.2 KPI 100%): ' . implode(', ', $missing)
        );
    }

    #[Test]
    public function v62_structural_hygiene_namespace_consolidation_and_legacy_removal_hold(): void
    {
        // FASE 62.1 (TD-06): Árbol único de controladores en app/Http/Controllers/API/
        $this->assertDirectoryDoesNotExist(
            base_path('app/Http/Controllers/Api'),
            'No debe coexistir app/Http/Controllers/Api con app/Http/Controllers/API (riesgo case-sensitive).'
        );

        // FASE 63.1 (TD-09): Retiro definitivo del modelo/tabla/factory/resources/requests legados HaciendaComprobante
        $this->assertFileDoesNotExist(base_path('app/Models/HaciendaComprobante.php'));
        $this->assertFileDoesNotExist(base_path('database/factories/HaciendaComprobanteFactory.php'));
        $this->assertDirectoryDoesNotExist(base_path('app/Http/Resources/Api'));
        $this->assertDirectoryDoesNotExist(base_path('app/Http/Requests/Api'));

        // FASE 61 (TD-05): Cero servicios monolíticos > 750 LOC y modelo DataRetentionPolicy < 200 LOC
        $servicesDir = base_path('app/Services');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($servicesDir));
        $oversizedServices = [];

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $lines = count(file($file->getPathname()) ?: []);
            if ($lines > 750) {
                $relativePath = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
                $oversizedServices[] = "{$relativePath} ({$lines} LOC)";
            }
        }

        $this->assertSame(
            [],
            $oversizedServices,
            'Se detectaron servicios monolíticos > 750 LOC (FASE 61 KPI): ' . implode(', ', $oversizedServices)
        );

        $retentionModelLines = count(file(base_path('app/Models/DataRetentionPolicy.php')) ?: []);
        $this->assertLessThan(
            200,
            $retentionModelLines,
            "DataRetentionPolicy debe mantenerse < 200 LOC (actual: {$retentionModelLines})."
        );
    }

    #[Test]
    public function v63_secret_scanning_hygiene_and_vendor_exclusion_hold(): void
    {
        // GitHub Secret Scanning #3: .github/secret_scanning.yml debe excluir vendor/ y node_modules/
        $secretScanningConfig = base_path('.github/secret_scanning.yml');
        $this->assertFileExists($secretScanningConfig);
        $configContent = (string) file_get_contents($secretScanningConfig);
        $this->assertStringContainsString('vendor/**', $configContent);

        // Ningún archivo en app/, config/, routes/ o database/ puede contener llaves secretas Stripe (sk_live_/sk_test_)
        $stripeKeyPattern = '/\bsk_(?:live|test)_[A-Za-z0-9]{20,}\b/';
        $leaks = [];

        foreach (['app', 'config', 'routes', 'database'] as $dir) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir)));
            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $content = (string) file_get_contents($file->getPathname());
                if (preg_match($stripeKeyPattern, $content) === 1) {
                    $leaks[] = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
                }
            }
        }

        $this->assertSame([], $leaks, 'Se detectaron llaves Stripe hardcodeadas en código fuente: ' . implode(', ', $leaks));
    }

    #[Test]
    public function fase70_mysql_strict_cache_flooding_and_isolation_guards_hold(): void
    {
        // 1. Anti-B-13: Ningún archivo en app/ puede asignar now() a la columna booleana `eliminado`
        $appIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app')));
        $eliminadoViolations = [];
        /** @var SplFileInfo $file */
        foreach ($appIterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $lines = file($file->getPathname()) ?: [];
            foreach ($lines as $idx => $line) {
                $trimmed = ltrim($line);
                if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*')) {
                    continue;
                }
                if (preg_match('/(->eliminado\s*=\s*now\s*\(|[\'"]eliminado[\'"]\s*=>\s*now\s*\()/', $line) === 1) {
                    $rel = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
                    $eliminadoViolations[] = "{$rel}:" . ($idx + 1);
                }
            }
        }
        $this->assertSame([], $eliminadoViolations, 'Asignación de now() a columna booleana eliminado detectada (B-13): ' . implode(', ', $eliminadoViolations));

        // 2. Anti-B-19: Ningún controlador HTTP puede usar $request->all() sin whitelist (Redis Cache Key Flooding)
        $ctrlIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app/Http/Controllers')));
        $requestAllViolations = [];
        /** @var SplFileInfo $file */
        foreach ($ctrlIterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $lines = file($file->getPathname()) ?: [];
            foreach ($lines as $idx => $line) {
                if (preg_match('/\$request->all\s*\(\s*\)/', $line) === 1) {
                    $rel = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
                    $requestAllViolations[] = "{$rel}:" . ($idx + 1);
                }
            }
        }
        $this->assertSame([], $requestAllViolations, 'Uso prohibido de $request->all() en controladores (B-19): ' . implode(', ', $requestAllViolations));

        // 3. Anti-BD-Viva: phpunit.mysql.xml y phpunit.pgsql.xml deben declarar force="true" en DB_DATABASE y DB_CONNECTION
        foreach (['phpunit.mysql.xml', 'phpunit.pgsql.xml'] as $phpunitCfg) {
            $xml = (string) file_get_contents(base_path($phpunitCfg));
            $this->assertMatchesRegularExpression('/name="DB_DATABASE"[^>]*force="true"/', $xml, "{$phpunitCfg} debe fijar force=\"true\" en DB_DATABASE.");
            $this->assertMatchesRegularExpression('/name="DB_CONNECTION"[^>]*force="true"/', $xml, "{$phpunitCfg} debe fijar force=\"true\" en DB_CONNECTION.");
        }

        // 4. B-21: Escáner unificado de auditoría y reglas AST Semgrep presentes en el repositorio
        $this->assertFileExists(base_path('scripts/audit-codebase.php'));
        $this->assertFileExists(base_path('.semgrep/senselab-rules.yml'));
    }
}
