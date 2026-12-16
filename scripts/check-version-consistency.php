<?php

declare(strict_types=1);

/**
 * Gate CI / SSOT de Versionado SemVer (v6.0.0 GA — ADR-002):
 *
 * Verifica que la versión canónica definida en el archivo raíz `VERSION` sea SemVer 2.0.0 válida
 * y coincida exactamente con todos los manifiestos de runtime, contratos OpenAPI/TS,
 * contenedores Docker, manifiestos Kubernetes y plantillas de entorno.
 */

$root = dirname(__DIR__);
$errors = [];
$checked = 0;

$semverPattern = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-((?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*))?(?:\+([0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*))?$/';

$versionFile = $root . DIRECTORY_SEPARATOR . 'VERSION';
if (! is_file($versionFile)) {
    fwrite(STDERR, "Version Consistency Gate FAILED:\n  - Falta el archivo raíz VERSION (SSOT).\n");
    exit(1);
}

$expected = trim((string) file_get_contents($versionFile));
if (preg_match($semverPattern, $expected) !== 1) {
    fwrite(STDERR, "Version Consistency Gate FAILED:\n  - VERSION contiene un valor no SemVer 2.0.0: '{$expected}'.\n");
    exit(1);
}

$expectedTag = 'v' . $expected;
$checked++;

/**
 * @param callable(string): void $validator
 */
$checkFile = static function (string $relativePath, callable $validator) use ($root, &$errors, &$checked): void {
    $fullPath = $root . DIRECTORY_SEPARATOR . $relativePath;
    if (! is_file($fullPath)) {
        $errors[] = "Falta archivo esperado: {$relativePath}";

        return;
    }

    $checked++;
    $validator((string) file_get_contents($fullPath));
};

// 1. SSOT programático en PHP
$checkFile('app/Support/AppVersion.php', static function (string $content) use ($expected, &$errors): void {
    if (! preg_match("/public const string CURRENT = '([^']+)';/", $content, $m) || $m[1] !== $expected) {
        $found = $m[1] ?? 'no encontrada';
        $errors[] = "app/Support/AppVersion.php: CURRENT='{$found}' (esperado '{$expected}')";
    }
});

// 2. Manifiestos de paquetes (composer.json & package.json)
foreach (['composer.json', 'package.json'] as $manifest) {
    $checkFile($manifest, static function (string $content) use ($manifest, $expected, &$errors): void {
        $data = json_decode($content, true);
        if (! is_array($data)) {
            $errors[] = "{$manifest}: JSON inválido";

            return;
        }

        $actual = $data['version'] ?? null;
        if ($actual !== $expected) {
            $errors[] = "{$manifest}: version=" . var_export($actual, true) . " (esperado '{$expected}')";
        }
    });
}

// 3. SonarQube
$checkFile('sonar-project.properties', static function (string $content) use ($expected, &$errors): void {
    if (! preg_match('/^sonar\.projectVersion=(.+)$/m', $content, $m) || trim($m[1]) !== $expected) {
        $found = isset($m[1]) ? trim($m[1]) : 'no encontrada';
        $errors[] = "sonar-project.properties: sonar.projectVersion='{$found}' (esperado '{$expected}')";
    }
});

// 4. OpenAPI 3.0 & Contratos TypeScript
$checkFile('storage/api-docs/api-docs.json', static function (string $content) use ($expected, &$errors): void {
    $spec = json_decode($content, true);
    $actual = is_array($spec) ? ($spec['info']['version'] ?? null) : null;
    if ($actual !== $expected) {
        $errors[] = "storage/api-docs/api-docs.json: info.version=" . var_export($actual, true) . " (esperado '{$expected}')";
    }
});

$checkFile('docs/api/senselab-api.types.d.ts', static function (string $content) use ($expected, $expectedTag, &$errors): void {
    if (! str_contains($content, "({$expectedTag})") && ! str_contains($content, " {$expectedTag})")) {
        $errors[] = "docs/api/senselab-api.types.d.ts: cabecera desincronizada (esperado {$expectedTag})";
    }

    $expectedExport = sprintf('export type SenselabApiVersion = %s;', json_encode($expected));
    if (! str_contains($content, $expectedExport)) {
        $errors[] = "docs/api/senselab-api.types.d.ts: falta '{$expectedExport}'";
    }
});

// 5. Plantillas de entorno
foreach (['.env.example', '.env.docker.example', '.env.testing.example'] as $envFile) {
    $checkFile($envFile, static function (string $content) use ($envFile, $expected, &$errors): void {
        if (! preg_match('/^APP_VERSION=(.+)$/m', $content, $m) || trim($m[1], " \t\r\n\"'") !== $expected) {
            $found = isset($m[1]) ? trim($m[1]) : 'ausente';
            $errors[] = "{$envFile}: APP_VERSION='{$found}' (esperado '{$expected}')";
        }
    });
}

// 6. Dockerfiles (LABEL version + OCI org.opencontainers.image.version)
foreach (['Dockerfile', 'Dockerfile.frankenphp'] as $dockerfile) {
    $checkFile($dockerfile, static function (string $content) use ($dockerfile, $expected, &$errors): void {
        if (! preg_match('/^LABEL version="([^"]+)"/m', $content, $m) || $m[1] !== $expected) {
            $found = $m[1] ?? 'ausente';
            $errors[] = "{$dockerfile}: LABEL version=\"{$found}\" (esperado \"{$expected}\")";
        }

        if (! preg_match('/^LABEL org\.opencontainers\.image\.version="([^"]+)"/m', $content, $mOci) || $mOci[1] !== $expected) {
            $foundOci = $mOci[1] ?? 'ausente';
            $errors[] = "{$dockerfile}: LABEL org.opencontainers.image.version=\"{$foundOci}\" (esperado \"{$expected}\")";
        }
    });
}

// 7. Kubernetes Base (kustomization, configmap, deployment, jobs, mysql-backup-cronjob)
$checkFile('kubernetes/base/kustomization.yaml', static function (string $content) use ($expected, &$errors): void {
    if (! preg_match('/app\.kubernetes\.io\/version:\s*"([^"]+)"/', $content, $m) || $m[1] !== $expected) {
        $found = $m[1] ?? 'ausente';
        $errors[] = "kubernetes/base/kustomization.yaml: app.kubernetes.io/version=\"{$found}\" (esperado \"{$expected}\")";
    }
});

$checkFile('kubernetes/base/configmap.yaml', static function (string $content) use ($expected, &$errors): void {
    if (! preg_match('/^\s*APP_VERSION:\s*"([^"]+)"/m', $content, $m) || $m[1] !== $expected) {
        $found = $m[1] ?? 'ausente';
        $errors[] = "kubernetes/base/configmap.yaml: APP_VERSION=\"{$found}\" (esperado \"{$expected}\")";
    }
});

foreach (['kubernetes/base/deployment.yaml', 'kubernetes/base/jobs.yaml', 'kubernetes/base/mysql-backup-cronjob.yaml'] as $k8sFile) {
    $checkFile($k8sFile, static function (string $content) use ($k8sFile, $expectedTag, &$errors): void {
        if (preg_match_all('/^\s*image:\s*(ghcr\.io\/sistemassenselab\/[^\s]+)$/m', $content, $matches)) {
            foreach ($matches[1] as $imageRef) {
                // Se acepta digest inmutable (@sha256:...) o etiqueta SemVer canónica (:vX.Y.Z)
                if (! str_contains($imageRef, '@sha256:') && ! str_ends_with($imageRef, ':' . $expectedTag)) {
                    $errors[] = "{$k8sFile}: imagen '{$imageRef}' no coincide con :{$expectedTag}";
                }
            }
        } else {
            $errors[] = "{$k8sFile}: no se encontraron referencias de imagen ghcr.io/sistemassenselab/*";
        }
    });
}

// 8. Configuración y capa HTTP usando AppVersion SSOT (sin fallbacks heredados)
foreach ([
    'config/app.php',
    'config/tracing.php',
    'config/sentry.php',
    'app/Http/Controllers/Controller.php',
    'app/Http/Controllers/API/SystemInfoController.php',
    'app/Http/Controllers/HealthCheckController.php',
    'app/Http/Middleware/SunsetMonitorMiddleware.php',
    'app/Http/Middleware/ETagMiddleware.php',
] as $phpFile) {
    $checkFile($phpFile, static function (string $content) use ($phpFile, &$errors): void {
        if (! str_contains($content, 'AppVersion::')) {
            $errors[] = "{$phpFile}: debe delegar la versión a App\\Support\\AppVersion (SSOT)";
        }
    });
}

if ($errors !== []) {
    fwrite(STDERR, "Version Consistency Gate FAILED (VERSION = {$expected}):\n");
    foreach ($errors as $error) {
        fwrite(STDERR, "  - {$error}\n");
    }
    exit(1);
}

fwrite(
    STDOUT,
    sprintf(
        "Version Consistency Gate PASSED: %s (%s) verificada en %d archivos SSOT/runtime/infra.\n",
        $expected,
        $expectedTag,
        $checked
    )
);
exit(0);
