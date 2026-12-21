<?php

declare(strict_types=1);

/**
 * Gate CI (FASE 55 + FASE 60):
 * 1. Verifica que phpstan.neon y phpstan-no-baseline.neon mantengan level: 8,
 *    reportUnmatchedIgnoredErrors: true, 0 supresiones comodín y 0 includes de baseline.
 * 2. Verifica que phpstan-baseline.neon permanezca erradicado (MAX_ALLOWED_BASELINE_ERRORS = 0).
 */

const MAX_ALLOWED_BASELINE_ERRORS = 0;

$root = dirname(__DIR__);
$errors = [];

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

foreach (['phpstan.neon', 'phpstan-no-baseline.neon'] as $configFile) {
    $path = $root . DIRECTORY_SEPARATOR . $configFile;
    if (! is_file($path)) {
        $errors[] = "Falta archivo requerido: {$configFile}";
        continue;
    }

    $content = (string) file_get_contents($path);

    if (! preg_match('/^\s*level:\s*8\s*$/m', $content)) {
        $errors[] = "{$configFile} debe mantener level: 8";
    }

    if (! preg_match('/^\s*reportUnmatchedIgnoredErrors:\s*true\s*$/m', $content)) {
        $errors[] = "{$configFile} debe activar reportUnmatchedIgnoredErrors: true";
    }

    if (preg_match('/^\s*ignoreErrors:/m', $content)) {
        $errors[] = "{$configFile} no debe declarar ignoreErrors (0 supresiones desde FASE 60)";
    }

    foreach ($bannedWildcards as $pattern) {
        if (str_contains($content, $pattern)) {
            $errors[] = "{$configFile} contiene patrón prohibido: {$pattern}";
        }
    }
}

$baselinePath = $root . DIRECTORY_SEPARATOR . 'phpstan-baseline.neon';
$totalDebt = 0;
if (is_file($baselinePath)) {
    $baselineContent = (string) file_get_contents($baselinePath);
    preg_match_all('/count:\s*(\d+)/', $baselineContent, $matches);
    $totalDebt = array_sum(array_map('intval', $matches[1]));
    $errors[] = sprintf(
        'phpstan-baseline.neon fue erradicado en FASE 60 (contiene %d errores; máximo permitido: %d). Elimina el archivo y corrige los tipos.',
        $totalDebt,
        MAX_ALLOWED_BASELINE_ERRORS
    );
}

if ($errors !== []) {
    fwrite(STDERR, "PHPStan Quality Gate FAILED:\n");
    foreach ($errors as $error) {
        fwrite(STDERR, "  - {$error}\n");
    }
    exit(1);
}

fwrite(
    STDOUT,
    sprintf(
        "PHPStan Quality Gate PASSED: level 8 puro (0 baseline, 0 comodines), deuda = %d / %d max.\n",
        $totalDebt,
        MAX_ALLOWED_BASELINE_ERRORS
    )
);
exit(0);
