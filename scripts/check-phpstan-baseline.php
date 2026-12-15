<?php

declare(strict_types=1);

/**
 * Gate CI (FASE 55 — QA-01):
 * 1. Verifica que phpstan.neon y phpstan-no-baseline.neon mantengan level: 8,
 *    reportUnmatchedIgnoredErrors: true y 0 supresiones comodín.
 * 2. Verifica que la deuda legada en phpstan-baseline.neon nunca crezca por encima del techo.
 */

const MAX_ALLOWED_BASELINE_ERRORS = 3216;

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

    foreach ($bannedWildcards as $pattern) {
        if (str_contains($content, $pattern)) {
            $errors[] = "{$configFile} contiene supresión comodín prohibida: {$pattern}";
        }
    }
}

$baselinePath = $root . DIRECTORY_SEPARATOR . 'phpstan-baseline.neon';
if (! is_file($baselinePath)) {
    $errors[] = 'Falta phpstan-baseline.neon';
    $totalDebt = -1;
} else {
    $baselineContent = (string) file_get_contents($baselinePath);
    preg_match_all('/count:\s*(\d+)/', $baselineContent, $matches);
    $totalDebt = array_sum(array_map('intval', $matches[1]));

    if ($totalDebt > MAX_ALLOWED_BASELINE_ERRORS) {
        $errors[] = sprintf(
            'La deuda en phpstan-baseline.neon aumentó a %d errores (máximo permitido: %d). Corrige los nuevos errores en lugar de añadirlos al baseline.',
            $totalDebt,
            MAX_ALLOWED_BASELINE_ERRORS
        );
    }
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
        "PHPStan Quality Gate PASSED: level 8 honesto (0 comodines), baseline = %d / %d max.\n",
        $totalDebt,
        MAX_ALLOWED_BASELINE_ERRORS
    )
);
exit(0);
