<?php

declare(strict_types=1);

/**
 * Herramienta de liberación SemVer para Senselab Core API.
 *
 * Actualiza atómicamente la versión SemVer (MAJOR.MINOR.PATCH) en el archivo raíz `VERSION`,
 * `App\Support\AppVersion`, manifiestos de paquetes, Dockerfiles, Kubernetes, SonarQube
 * y plantillas `.env*.example`.
 *
 * Uso:
 *   php scripts/bump-version.php 6.0.1
 *   php scripts/bump-version.php 6.1.0 --dry-run
 */

$args = array_slice($argv, 1);
$dryRun = in_array('--dry-run', $args, true);
$positional = array_values(array_filter($args, static fn (string $a): bool => ! str_starts_with($a, '--')));

if ($positional === []) {
    fwrite(STDERR, "Uso: php scripts/bump-version.php <MAJOR.MINOR.PATCH> [--dry-run]\n");
    exit(1);
}

$newVersion = ltrim(trim($positional[0]), 'vV');
$semverPattern = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-((?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*))?(?:\+([0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*))?$/';

if (preg_match($semverPattern, $newVersion) !== 1) {
    fwrite(STDERR, "Error: '{$newVersion}' no cumple Semantic Versioning 2.0.0 (ej. 6.0.1 o 6.1.0).\n");
    exit(1);
}

$root = dirname(__DIR__);
$newTag = 'v' . $newVersion;
$updated = [];

/**
 * @param callable(string): string $mutator
 */
$updateFile = static function (string $relativePath, callable $mutator) use ($root, $dryRun, &$updated): void {
    $fullPath = $root . DIRECTORY_SEPARATOR . $relativePath;
    if (! is_file($fullPath)) {
        fwrite(STDERR, "Error: no existe {$relativePath}\n");
        exit(1);
    }

    $original = (string) file_get_contents($fullPath);
    $next = $mutator($original);

    if ($next !== $original) {
        if (! $dryRun) {
            file_put_contents($fullPath, $next);
        }
        $updated[] = $relativePath;
    }
};

$updateFile('VERSION', static fn (): string => $newVersion . "\n");

$updateFile('app/Support/AppVersion.php', static fn (string $c): string => (string) preg_replace(
    "/public const string CURRENT = '[^']+';/",
    "public const string CURRENT = '{$newVersion}';",
    $c,
    1
));

foreach (['composer.json', 'package.json'] as $manifest) {
    $updateFile($manifest, static fn (string $c): string => (string) preg_replace(
        '/("version"\s*:\s*)"[^"]+"/',
        '$1"' . $newVersion . '"',
        $c,
        1
    ));
}

$updateFile('sonar-project.properties', static fn (string $c): string => (string) preg_replace(
    '/^sonar\.projectVersion=.+$/m',
    'sonar.projectVersion=' . $newVersion,
    $c,
    1
));

foreach (['.env.example', '.env.docker.example', '.env.testing.example'] as $envFile) {
    $updateFile($envFile, static fn (string $c): string => (string) preg_replace(
        '/^APP_VERSION=.+$/m',
        'APP_VERSION=' . $newVersion,
        $c,
        1
    ));
}

foreach (['Dockerfile', 'Dockerfile.frankenphp'] as $dockerfile) {
    $updateFile($dockerfile, static function (string $c) use ($newVersion): string {
        $c = (string) preg_replace('/^LABEL version="[^"]+"/m', 'LABEL version="' . $newVersion . '"', $c, 1);

        return (string) preg_replace(
            '/^LABEL org\.opencontainers\.image\.version="[^"]+"/m',
            'LABEL org.opencontainers.image.version="' . $newVersion . '"',
            $c,
            1
        );
    });
}

$updateFile('kubernetes/base/kustomization.yaml', static fn (string $c): string => (string) preg_replace(
    '/(app\.kubernetes\.io\/version:\s*)"[^"]+"/',
    '$1"' . $newVersion . '"',
    $c,
    1
));

$updateFile('kubernetes/base/configmap.yaml', static fn (string $c): string => (string) preg_replace(
    '/^(\s*APP_VERSION:\s*)"[^"]+"/m',
    '$1"' . $newVersion . '"',
    $c,
    1
));

foreach (['kubernetes/base/deployment.yaml', 'kubernetes/base/jobs.yaml', 'kubernetes/base/mysql-backup-cronjob.yaml'] as $k8sFile) {
    $updateFile($k8sFile, static fn (string $c): string => (string) preg_replace(
        '/(image:\s*ghcr\.io\/sistemassenselab\/[a-z0-9\-]+):v[0-9]+\.[0-9]+\.[0-9]+(?:-[0-9A-Za-z.\-]+)?/',
        '$1:' . $newTag,
        $c
    ));
}

$mode = $dryRun ? '[DRY-RUN] ' : '';
fwrite(STDOUT, "{$mode}Versión sincronizada a {$newVersion} ({$newTag}). Archivos modificados: " . count($updated) . "\n");
foreach ($updated as $file) {
    fwrite(STDOUT, "  - {$file}\n");
}

fwrite(STDOUT, "\nSiguientes pasos obligatorios:\n");
fwrite(STDOUT, "  1. docker compose exec -T php php artisan l5-swagger:generate && pnpm run contracts:generate\n");
fwrite(STDOUT, "  2. docker compose exec -T php php scripts/check-version-consistency.php\n");
fwrite(STDOUT, "  3. Actualizar CHANGELOG.md con la sección [{$newVersion}]\n");
fwrite(STDOUT, "  4. Crear tag anotado al liberar en main: git tag -a {$newTag} -m \"Release {$newTag}\"\n");
exit(0);
