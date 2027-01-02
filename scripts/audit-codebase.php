<?php

declare(strict_types=1);

/**
 * Senselab Core API — Unified Multi-Layer Codebase Auditor (FASE 70.0.3 — B-21)
 *
 * Escáner integral de sintaxis, seguridad, compatibilidad MySQL 8.0 estricto,
 * arquitectura multi-tenant (Reglas 1-4) y calidad estática.
 *
 * Uso dentro de Docker:
 *   docker compose exec -T php php scripts/audit-codebase.php
 *   docker compose exec -T php php scripts/audit-codebase.php --full
 *   docker compose exec -T php php scripts/audit-codebase.php --json
 *   docker compose exec -T php php scripts/audit-codebase.php --strict
 */

$root = dirname(__DIR__);
$args = array_slice($argv, 1);
$jsonOutput = in_array('--json', $args, true);
$runFull = in_array('--full', $args, true);
$strictMode = in_array('--strict', $args, true);

/** @var list<array{layer: string, status: string, errors: list<string>, warnings: list<string>, checked: int, duration_ms: int}> $report */
$report = [];

/**
 * @param  callable(): array{errors?: list<string>, warnings?: list<string>, checked?: int}  $fn
 */
$runLayer = static function (string $name, callable $fn) use (&$report): void {
    $start = microtime(true);
    $result = $fn();
    $elapsedMs = (int) round((microtime(true) - $start) * 1000);
    $errors = $result['errors'] ?? [];
    $warnings = $result['warnings'] ?? [];
    $checked = $result['checked'] ?? 0;

    $status = $errors !== [] ? 'FAIL' : ($warnings !== [] ? 'WARN' : 'PASS');
    $report[] = [
        'layer' => $name,
        'status' => $status,
        'errors' => $errors,
        'warnings' => $warnings,
        'checked' => $checked,
        'duration_ms' => $elapsedMs,
    ];
};

/**
 * @param  list<string>  $dirs
 * @param  list<string>  $extensions
 * @return list<string>
 */
$collectFiles = static function (array $dirs, array $extensions) use ($root): array {
    $files = [];
    foreach ($dirs as $dir) {
        $fullDir = $root . '/' . ltrim($dir, '/');
        if (is_file($fullDir)) {
            $files[] = $fullDir;
            continue;
        }
        if (! is_dir($fullDir)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fullDir, FilesystemIterator::SKIP_DOTS));
        /** @var SplFileInfo $file */
        foreach ($it as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $path = $file->getPathname();
            if (
                str_contains($path, '/vendor/')
                || str_contains($path, '/node_modules/')
                || str_contains($path, '/.git/')
                || str_contains($path, '/storage/framework/')
            ) {
                continue;
            }
            if (in_array(strtolower($file->getExtension()), $extensions, true)) {
                $files[] = $path;
            }
        }
    }
    sort($files);

    return $files;
};

// ── Layer 1: PHP Syntax Lint (php -l paralelo) ───────────────────────────────
$runLayer('PHP Syntax (php -l)', static function () use ($collectFiles, $root): array {
    $phpFiles = $collectFiles(['app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'scripts', 'tests'], ['php']);
    $errors = [];
    $maxWorkers = 8;
    $queue = $phpFiles;
    /** @var array<int, array{proc: resource, out: resource, err: resource, file: string}> $running */
    $running = [];

    while ($queue !== [] || $running !== []) {
        while (count($running) < $maxWorkers && $queue !== []) {
            $file = array_shift($queue);
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = proc_open(['php', '-l', $file], $descriptors, $pipes);
            if (! is_resource($proc)) {
                $rel = ltrim(str_replace($root, '', $file), '/');
                $errors[] = "{$rel}: no se pudo iniciar php -l";
                continue;
            }
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $running[] = ['proc' => $proc, 'out' => $pipes[1], 'err' => $pipes[2], 'file' => $file];
        }

        foreach ($running as $idx => $item) {
            $status = proc_get_status($item['proc']);
            if ($status['running']) {
                continue;
            }
            $stdout = (string) stream_get_contents($item['out']);
            $stderr = (string) stream_get_contents($item['err']);
            fclose($item['out']);
            fclose($item['err']);
            $exitCode = proc_close($item['proc']);
            $code = $status['exitcode'] >= 0 ? $status['exitcode'] : $exitCode;
            if ($code !== 0) {
                $rel = ltrim(str_replace($root, '', $item['file']), '/');
                $msg = trim($stderr !== '' ? $stderr : $stdout);
                $errors[] = "{$rel}: " . str_replace("\n", ' | ', $msg);
            }
            unset($running[$idx]);
        }

        if ($running !== []) {
            usleep(5000);
        }
    }

    sort($errors);

    return ['errors' => $errors, 'checked' => count($phpFiles)];
});

// ── Layer 2: JSON & XML/XSD Syntax ───────────────────────────────────────────
$runLayer('JSON & XML/XSD Syntax', static function () use ($collectFiles, $root): array {
    $errors = [];
    $jsonFiles = $collectFiles(['composer.json', 'package.json', 'storage/api-docs', 'docs', 'tests'], ['json']);
    foreach ($jsonFiles as $file) {
        $raw = (string) file_get_contents($file);
        json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $rel = ltrim(str_replace($root, '', $file), '/');
            $errors[] = "JSON inválido en {$rel}: " . json_last_error_msg();
        }
    }

    $xmlFiles = $collectFiles(['phpunit.xml', 'phpunit.mysql.xml', 'phpunit.pgsql.xml', 'phpmd.xml', 'phpmd.baseline.xml', 'resources/schemas'], ['xml', 'xsd']);
    foreach ($xmlFiles as $file) {
        libxml_use_internal_errors(true);
        libxml_clear_errors();
        $dom = new DOMDocument();
        if (! $dom->load($file)) {
            $rel = ltrim(str_replace($root, '', $file), '/');
            $msgs = array_map(static fn (LibXMLError $e): string => trim($e->message) . " (L{$e->line})", libxml_get_errors());
            $errors[] = "XML/XSD inválido en {$rel}: " . implode('; ', $msgs);
        }
        libxml_clear_errors();
    }

    return ['errors' => $errors, 'checked' => count($jsonFiles) + count($xmlFiles)];
});

// ── Layer 3: Blade Template Compilation & Shell Scripts ──────────────────────
$runLayer('Blade & Shell Syntax', static function () use ($collectFiles, $root): array {
    $errors = [];
    $checked = 0;

    // Blade compilation check
    $out = [];
    $code = 0;
    exec('php ' . escapeshellarg($root . '/artisan') . ' view:cache 2>&1', $out, $code);
    exec('php ' . escapeshellarg($root . '/artisan') . ' view:clear 2>&1');
    $checked++;
    if ($code !== 0) {
        $errors[] = 'Blade view:cache falló: ' . trim(implode(' | ', $out));
    }

    // Shell scripts syntax check (if bash is available)
    $bashPath = trim((string) shell_exec('command -v bash 2>/dev/null'));
    $shFiles = $collectFiles(['scripts', 'docker'], ['sh']);
    foreach ($shFiles as $file) {
        $checked++;
        if ($bashPath === '') {
            continue;
        }
        $shOut = [];
        $shCode = 0;
        exec(escapeshellcmd($bashPath) . ' -n ' . escapeshellarg($file) . ' 2>&1', $shOut, $shCode);
        if ($shCode !== 0) {
            $rel = ltrim(str_replace($root, '', $file), '/');
            $errors[] = "Shell syntax error en {$rel}: " . trim(implode(' | ', $shOut));
        }
    }

    return ['errors' => $errors, 'checked' => $checked];
});

// ── Layer 4: MySQL 8.0 Strict-Mode Static Bug Scanner ────────────────────────
$runLayer('MySQL 8.0 Strict & Isolation Guard', static function () use ($collectFiles, $root): array {
    $errors = [];
    $warnings = [];
    $appFiles = $collectFiles(['app'], ['php']);

    foreach ($appFiles as $file) {
        $rel = ltrim(str_replace($root, '', $file), '/');
        $lines = file($file) ?: [];
        foreach ($lines as $idx => $line) {
            $lineNo = $idx + 1;
            $trimmed = ltrim($line);
            if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) {
                continue;
            }
            // Anti-B-13: asignar now() a columna booleana eliminado
            if (preg_match('/(->eliminado\s*=\s*now\s*\(|[\'"]eliminado[\'"]\s*=>\s*now\s*\()/', $line) === 1) {
                $errors[] = "{$rel}:{$lineNo} asigna now() a columna booleana `eliminado` (crash MySQL 8.0 1264 — B-13).";
            }
        }
    }

    // Verificar force="true" en phpunit.mysql.xml y phpunit.pgsql.xml
    foreach (['phpunit.mysql.xml', 'phpunit.pgsql.xml'] as $cfg) {
        $path = $root . '/' . $cfg;
        if (! is_file($path)) {
            continue;
        }
        $content = (string) file_get_contents($path);
        if (preg_match('/name="DB_DATABASE"[^>]*force="true"/', $content) !== 1) {
            $errors[] = "{$cfg}: falta force=\"true\" en DB_DATABASE (riesgo de sobreescribir BD viva en Docker).";
        }
        if (preg_match('/name="DB_CONNECTION"[^>]*force="true"/', $content) !== 1) {
            $errors[] = "{$cfg}: falta force=\"true\" en DB_CONNECTION.";
        }
    }

    return ['errors' => $errors, 'warnings' => $warnings, 'checked' => count($appFiles) + 2];
});

// ── Layer 5: Security, Anti-DoS Cache, Raw SQL & Regla 4 Scanner ─────────────
$runLayer('Security, Cache-Flooding & Regla 4', static function () use ($collectFiles, $root): array {
    $errors = [];
    $warnings = [];
    $files = $collectFiles(['app', 'config', 'routes'], ['php']);

    foreach ($files as $file) {
        $rel = ltrim(str_replace($root, '', $file), '/');
        $content = (string) file_get_contents($file);
        $lines = file($file) ?: [];

        // Anti-B-19: $request->all() en controladores HTTP
        if (str_starts_with($rel, 'app/Http/Controllers/')) {
            foreach ($lines as $idx => $line) {
                if (preg_match('/\$request->all\s*\(\s*\)/', $line) === 1) {
                    $errors[] = sprintf('%s:%d usa $request->all() sin whitelist (riesgo Redis Cache Key Flooding — B-19).', $rel, $idx + 1);
                }
            }
        }

        // Regla 4: debug helpers prohibidos (dd, dump, var_dump, print_r, ray)
        foreach ($lines as $idx => $line) {
            $trimmed = ltrim($line);
            if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) {
                continue;
            }
            if (preg_match('/\b(dd|dump|var_dump|print_r|ray)\s*\(/', $line) === 1) {
                $errors[] = sprintf('%s:%d contiene llamada de depuración prohibida por Regla 4.', $rel, $idx + 1);
            }
            // Interpolación directa de variables en consultas SQL raw
            if (preg_match('/\b(DB::raw|whereRaw|selectRaw|orderByRaw|havingRaw)\s*\(\s*"[^"]*\$[A-Za-z_]/', $line) === 1) {
                $warnings[] = sprintf('%s:%d posible interpolación de variable en SQL raw — verificar parametrización.', $rel, $idx + 1);
            }
            // Secretos en texto plano (Stripe live/test, Google API keys, GitHub PATs)
            if (preg_match('/\b(sk_(?:live|test)_[A-Za-z0-9]{20,}|AIza[0-9A-Za-z\-_]{35}|ghp_[A-Za-z0-9]{36})\b/', $line) === 1) {
                $errors[] = sprintf('%s:%d posible secreto hardcoded detectado.', $rel, $idx + 1);
            }
        }

        // Unbounded ->get() en controladores (aviso informativo para FASE 72.1)
        if (str_starts_with($rel, 'app/Http/Controllers/') && preg_match_all('/->get\s*\(\s*\)/', $content, $m) > 0) {
            $count = count($m[0]);
            $warnings[] = "{$rel}: {$count} llamada(s) ->get() en controlador (revisar paginación/límite en FASE 72.1).";
        }
    }

    return ['errors' => $errors, 'warnings' => $warnings, 'checked' => count($files)];
});

// ── Layer 6: Architecture Invariants (strict_types, Service LOC, Schemas) ────
$runLayer('Architecture Invariants (Reglas 1-3)', static function () use ($collectFiles, $root): array {
    $errors = [];
    $appFiles = $collectFiles(['app'], ['php']);

    foreach ($appFiles as $file) {
        $rel = ltrim(str_replace($root, '', $file), '/');
        $content = (string) file_get_contents($file);
        if (preg_match('/^\s*declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;/m', $content) !== 1) {
            $errors[] = "{$rel}: falta declare(strict_types=1);";
        }
        if (str_starts_with($rel, 'app/Services/')) {
            $loc = count(file($file) ?: []);
            if ($loc > 750) {
                $errors[] = "{$rel}: {$loc} LOC excede el techo arquitectónico de 750 LOC.";
            }
        }
    }

    $models = array_map(
        static fn (string $f): string => basename($f, '.php'),
        glob($root . '/app/Models/*.php') ?: []
    );
    $schemas = [];
    foreach (glob($root . '/app/Http/Schemas/*Schema.php') ?: [] as $sf) {
        $base = preg_replace('/Schema\.php$/', '', basename($sf));
        if (is_string($base)) {
            $schemas[strtolower($base)] = true;
        }
    }
    $schemas['cabys'] = isset($schemas['caby']) || isset($schemas['cabys']);

    foreach ($models as $model) {
        if (! is_file("{$root}/database/factories/{$model}Factory.php")) {
            $errors[] = "Modelo {$model} carece de Factory en database/factories/.";
        }
        if (empty($schemas[strtolower($model)])) {
            $errors[] = "Modelo {$model} carece de #[OA\\Schema] en app/Http/Schemas/.";
        }
    }

    return ['errors' => $errors, 'checked' => count($appFiles) + count($models)];
});

// ── Layer 7 (opcional --full): PHPStan L8, Pint, Version SSOT & Route Cache ──
if ($runFull) {
    $runLayer('PHPStan Level 8 + Pint + Version SSOT + Route Cache', static function () use ($root): array {
        $errors = [];
        $checks = [
            'PHPStan Level 8' => escapeshellarg($root . '/vendor/bin/phpstan') . ' analyse --configuration=' . escapeshellarg($root . '/phpstan.neon') . ' --memory-limit=2G --no-progress',
            'PHPStan Baseline Guard' => 'php ' . escapeshellarg($root . '/scripts/check-phpstan-baseline.php'),
            'Laravel Pint PSR-12' => escapeshellarg($root . '/vendor/bin/pint') . ' --test app/ tests/ database/ config/ routes/ scripts/',
            'Version SSOT Gate' => 'php ' . escapeshellarg($root . '/scripts/check-version-consistency.php'),
            'Route Cache Parity' => 'php ' . escapeshellarg($root . '/artisan') . ' route:cache && php ' . escapeshellarg($root . '/artisan') . ' route:clear',
        ];

        foreach ($checks as $label => $cmd) {
            $out = [];
            $code = 0;
            exec("cd " . escapeshellarg($root) . " && {$cmd} 2>&1", $out, $code);
            if ($code !== 0) {
                $snippet = implode("\n", array_slice($out, -10));
                $errors[] = "{$label} falló:\n{$snippet}";
            }
        }

        return ['errors' => $errors, 'checked' => count($checks)];
    });
}

$totalErrors = 0;
$totalWarnings = 0;
foreach ($report as $item) {
    $totalErrors += count($item['errors']);
    $totalWarnings += count($item['warnings']);
}

if ($jsonOutput) {
    echo json_encode([
        'summary' => [
            'layers' => count($report),
            'errors' => $totalErrors,
            'warnings' => $totalWarnings,
            'passed' => $totalErrors === 0 && (! $strictMode || $totalWarnings === 0),
        ],
        'layers' => $report,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo "\n╔══════════════════════════════════════════════════════════════════════╗\n";
    echo "║         SENSELAB CORE API — UNIFIED CODEBASE AUDIT SCANNER           ║\n";
    echo "╚══════════════════════════════════════════════════════════════════════╝\n\n";

    foreach ($report as $item) {
        $badge = match ($item['status']) {
            'PASS' => '[PASS]',
            'WARN' => '[WARN]',
            default => '[FAIL]',
        };
        printf(
            "%-6s %-48s (%d checked · %d ms)\n",
            $badge,
            $item['layer'],
            $item['checked'],
            $item['duration_ms']
        );
        foreach ($item['errors'] as $err) {
            echo "  ERROR: {$err}\n";
        }
        foreach (array_slice($item['warnings'], 0, 15) as $warn) {
            echo "  WARN:  {$warn}\n";
        }
        if (count($item['warnings']) > 15) {
            $rest = count($item['warnings']) - 15;
            echo "  WARN:  ... y {$rest} advertencia(s) adicional(es) (use --json para ver todo).\n";
        }
    }

    echo "\n────────────────────────────────────────────────────────────────────────\n";
    echo "Resumen: {$totalErrors} error(es) bloqueante(s), {$totalWarnings} advertencia(s).\n";
}

if ($totalErrors > 0 || ($strictMode && $totalWarnings > 0)) {
    exit(1);
}

exit(0);
