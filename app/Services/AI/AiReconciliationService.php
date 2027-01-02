<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\ComprobanteRecibidoElectronico;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\ExtractoBancarioLinea;
use App\Models\MovimientoBancario;
use App\Support\Money\BcMath;
use Carbon\Carbon;

/**
 * Servicio de Auto-Conciliación IA para Bancos y Categorización Contable de FE Recibidos (FASE 71.3).
 *
 * Combina puntuación determinista multi-criterio con Structured Outputs nativos de Gemini
 * (`responseSchema`) para sugerir cruces bancarios y cuentas contables sin mutar libros
 * automáticamente sin confirmación humana.
 */
class AiReconciliationService
{
    public function __construct(
        private readonly GeminiService $geminiService,
    ) {
    }

    /**
     * Sugerir cruces entre líneas de extracto bancario (`extractos_bancarios_lineas`)
     * y movimientos contables (`movimientos_bancarios`) pendientes de conciliar.
     *
     * @return array<string, mixed>
     */
    public function suggestBankMatches(
        int $empresaId,
        int $cuentaBancariaId,
        int $limit = 30,
        bool $useAi = true,
    ): array {
        $cuenta = CuentaBancaria::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->findOrFail($cuentaBancariaId);

        $limit = max(1, min(100, $limit));

        $lineas = ExtractoBancarioLinea::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('cuenta_bancaria_id', $cuenta->id)
            ->where('conciliado', false)
            ->orderBy('fecha_movimiento')
            ->limit($limit)
            ->get();

        $movimientos = MovimientoBancario::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('cuenta_bancaria_id', $cuenta->id)
            ->where('conciliado', false)
            ->where('eliminado', false)
            ->orderBy('fecha_movimiento')
            ->limit($limit * 3)
            ->get();

        $suggestions = [];
        $usedMovimientoIds = [];
        $aiAssistedCount = 0;

        foreach ($lineas as $linea) {
            $candidates = $this->scoreBankCandidates($linea, $movimientos, $usedMovimientoIds);
            if ($candidates === []) {
                $suggestions[] = [
                    'extracto_linea_id' => (int) $linea->id,
                    'movimiento_bancario_id' => null,
                    'confidence' => 0,
                    'method' => 'unmatched',
                    'reason' => 'No se encontraron movimientos contables compatibles pendientes de conciliar.',
                    'linea' => $this->formatExtractoLinea($linea),
                ];
                continue;
            }

            $best = $candidates[0];
            $method = 'deterministic';
            $reason = $best['reason'];
            $confidence = $best['score'];
            $selectedMovId = $best['movimiento_id'];

            // Cuando el mejor candidato es ambiguo (< 80) o hay empate cercano, consultar Gemini responseSchema
            $isAmbiguous = $confidence < 80
                || (isset($candidates[1]) && ($confidence - $candidates[1]['score']) <= 10);

            if ($isAmbiguous && $useAi && $this->geminiService->isConfigured()) {
                $aiPick = $this->disambiguateBankMatchWithGemini($empresaId, $linea, array_slice($candidates, 0, 5));
                if ($aiPick !== null) {
                    $selectedMovId = $aiPick['movimiento_bancario_id'];
                    $confidence = $aiPick['confidence'];
                    $reason = $aiPick['reason'];
                    $method = 'gemini_structured';
                    $aiAssistedCount++;
                }
            }

            if ($selectedMovId !== null) {
                $usedMovimientoIds[$selectedMovId] = true;
            }

            $suggestions[] = [
                'extracto_linea_id' => (int) $linea->id,
                'movimiento_bancario_id' => $selectedMovId,
                'confidence' => $confidence,
                'method' => $method,
                'reason' => $reason,
                'linea' => $this->formatExtractoLinea($linea),
                'candidates_evaluated' => count($candidates),
            ];
        }

        $matchedCount = count(array_filter($suggestions, static fn (array $s): bool => $s['movimiento_bancario_id'] !== null));

        return [
            'cuenta_bancaria_id' => (int) $cuenta->id,
            'total_lineas_pendientes' => $lineas->count(),
            'total_movimientos_disponibles' => $movimientos->count(),
            'sugerencias_emparejadas' => $matchedCount,
            'asistidas_por_ia' => $aiAssistedCount,
            'sugerencias' => $suggestions,
        ];
    }

    /**
     * Sugerir la categorización contable y condición de impuesto DGT para un Comprobante Recibido FE.
     *
     * @return array<string, mixed>
     */
    public function suggestFeCategorization(
        int $empresaId,
        int $comprobanteRecibidoId,
        bool $useAi = true,
    ): array {
        $comprobante = ComprobanteRecibidoElectronico::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('eliminado', false)
            ->findOrFail($comprobanteRecibidoId);

        $cuentas = CuentaContable::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->where('eliminado', false)
            ->where('permite_movimientos', true)
            ->orderBy('codigo')
            ->limit(60)
            ->get(['id', 'codigo', 'nombre', 'descripcion']);

        $montoImpuesto = BcMath::decimal($comprobante->monto_impuesto ?? '0.00', 2);
        $defaultCondicion = bccomp($montoImpuesto, '0.00', 2) > 0 ? '01' : '05';

        // 1. Heurística determinista contra el catálogo de cuentas del inquilino
        $heuristic = $this->matchAccountHeuristically($comprobante, $cuentas);
        $selectedAccountId = $heuristic['cuenta_contable_id'];
        $confidence = $heuristic['confidence'];
        $condicionImpuesto = $defaultCondicion;
        $rationale = $heuristic['rationale'];
        $method = 'deterministic';

        // 2. Refinar con Gemini Structured Output si hay catálogo disponible y Gemini configurado
        if ($useAi && $cuentas->isNotEmpty() && $this->geminiService->isConfigured()) {
            $aiSuggestion = $this->categorizeFeWithGemini($empresaId, $comprobante, $cuentas, $defaultCondicion);
            if ($aiSuggestion !== null) {
                $validAccountIds = $cuentas->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
                if (in_array($aiSuggestion['cuenta_contable_id'], $validAccountIds, true)) {
                    $selectedAccountId = $aiSuggestion['cuenta_contable_id'];
                    $condicionImpuesto = $aiSuggestion['condicion_impuesto'];
                    $confidence = $aiSuggestion['confidence'];
                    $rationale = $aiSuggestion['rationale'];
                    $method = 'gemini_structured';
                }
            }
        }

        $selectedAccount = $selectedAccountId !== null
            ? $cuentas->firstWhere('id', $selectedAccountId)
            : null;

        return [
            'comprobante_recibido_id' => (int) $comprobante->id,
            'clave_numerica' => (string) ($comprobante->clave_numerica ?? ''),
            'emisor' => (string) ($comprobante->nombre_emisor ?? ''),
            'monto_total' => (string) ($comprobante->monto_total ?? '0.00'),
            'monto_impuesto' => $montoImpuesto,
            'sugerencia' => [
                'cuenta_contable_id' => $selectedAccount ? (int) $selectedAccount->id : null,
                'cuenta_codigo' => $selectedAccount ? (string) $selectedAccount->codigo : null,
                'cuenta_nombre' => $selectedAccount ? (string) $selectedAccount->nombre : null,
                'condicion_impuesto' => $condicionImpuesto,
                'confidence' => $confidence,
                'method' => $method,
                'rationale' => $rationale,
            ],
        ];
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, MovimientoBancario>  $movimientos
     * @param  array<int, bool>  $usedIds
     * @return list<array{movimiento_id: int, score: int, reason: string, movimiento: array<string, mixed>}>
     */
    private function scoreBankCandidates(ExtractoBancarioLinea $linea, $movimientos, array $usedIds): array
    {
        $candidates = [];
        $lineaMonto = (string) $linea->monto;
        $lineaTipo = strtolower(trim((string) $linea->tipo_movimiento));
        $lineaRef = strtolower(trim((string) ($linea->numero_referencia ?? '')));
        $lineaDesc = strtolower(trim((string) $linea->descripcion));
        $lineaFecha = Carbon::parse($linea->fecha_movimiento);

        foreach ($movimientos as $mov) {
            $movId = (int) $mov->id;
            if (isset($usedIds[$movId])) {
                continue;
            }

            $score = 0;
            $reasons = [];
            $movMonto = BcMath::decimal($mov->monto, 2);
            $absDiff = BcMath::abs(bcsub(BcMath::decimal($lineaMonto, 2), $movMonto, 2), 2);

            if (bccomp($absDiff, '0.00', 2) === 0) {
                $score += 55;
                $reasons[] = 'monto exacto';
            } elseif (bccomp($absDiff, '1.00', 2) <= 0) {
                $score += 35;
                $reasons[] = 'monto aproximado (±1)';
            } else {
                continue;
            }

            $movTipo = strtolower(trim((string) $mov->tipo_movimiento));
            if ($movTipo === $lineaTipo) {
                $score += 15;
                $reasons[] = 'mismo tipo';
            }

            $movRef = strtolower(trim((string) ($mov->numero_referencia ?? '')));
            if ($lineaRef !== '' && $movRef !== '' && ($lineaRef === $movRef || str_contains($movRef, $lineaRef) || str_contains($lineaRef, $movRef))) {
                $score += 20;
                $reasons[] = 'referencia coincidente';
            }

            $daysDiff = abs((int) $lineaFecha->diffInDays(Carbon::parse($mov->fecha_movimiento)));
            if ($daysDiff <= 2) {
                $score += 10;
                $reasons[] = "fecha cercana ({$daysDiff}d)";
            } elseif ($daysDiff <= 7) {
                $score += 5;
                $reasons[] = "fecha en rango ({$daysDiff}d)";
            }

            $movDesc = strtolower(trim((string) ($mov->descripcion ?? '')));
            if ($lineaDesc !== '' && $movDesc !== '' && (str_contains($movDesc, $lineaDesc) || str_contains($lineaDesc, $movDesc))) {
                $score = min(100, $score + 5);
                $reasons[] = 'descripción similar';
            }

            $candidates[] = [
                'movimiento_id' => $movId,
                'score' => min(100, $score),
                'reason' => 'Coincidencia por ' . implode(', ', $reasons),
                'movimiento' => [
                    'id' => $movId,
                    'fecha_movimiento' => Carbon::parse($mov->fecha_movimiento)->format('Y-m-d'),
                    'tipo_movimiento' => (string) $mov->tipo_movimiento,
                    'numero_referencia' => (string) ($mov->numero_referencia ?? ''),
                    'descripcion' => (string) ($mov->descripcion ?? ''),
                    'monto' => $movMonto,
                ],
            ];
        }

        usort($candidates, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return $candidates;
    }

    /**
     * @param  list<array{movimiento_id: int, score: int, reason: string, movimiento: array<string, mixed>}>  $candidates
     * @return array{movimiento_bancario_id: int|null, confidence: int, reason: string}|null
     */
    private function disambiguateBankMatchWithGemini(int $empresaId, ExtractoBancarioLinea $linea, array $candidates): ?array
    {
        $prompt = 'Selecciona el movimiento contable que mejor corresponde a la línea del extracto bancario. '
            . 'Si ninguno corresponde con seguridad, devuelve null en movimiento_bancario_id. '
            . 'Línea extracto: ' . json_encode($this->formatExtractoLinea($linea), JSON_UNESCAPED_UNICODE)
            . ' · Candidatos: ' . json_encode(array_column($candidates, 'movimiento'), JSON_UNESCAPED_UNICODE);

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'movimiento_bancario_id' => ['type' => 'INTEGER', 'nullable' => true],
                'confidence' => ['type' => 'INTEGER'],
                'reason' => ['type' => 'STRING'],
            ],
            'required' => ['confidence', 'reason'],
        ];

        $response = $this->geminiService->chat($prompt, [
            'system_prompt' => 'Eres un auditor contable experto en conciliación bancaria para Costa Rica.',
        ], [
            'empresa_id' => $empresaId,
            'module' => 'reconciliation',
            'temperature' => 0.1,
            'max_tokens' => 400,
            'response_schema' => $schema,
        ]);

        if (! ($response['success'] ?? false)) {
            return null;
        }

        $decoded = json_decode(trim((string) ($response['content'] ?? '')), true);
        if (! is_array($decoded)) {
            return null;
        }

        $allowedIds = array_column($candidates, 'movimiento_id');
        $pickedId = isset($decoded['movimiento_bancario_id']) && is_numeric($decoded['movimiento_bancario_id'])
            ? (int) $decoded['movimiento_bancario_id']
            : null;

        if ($pickedId !== null && ! in_array($pickedId, $allowedIds, true)) {
            return null;
        }

        return [
            'movimiento_bancario_id' => $pickedId,
            'confidence' => max(0, min(100, (int) ($decoded['confidence'] ?? 50))),
            'reason' => (string) ($decoded['reason'] ?? 'Sugerencia semántica Gemini.'),
        ];
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, CuentaContable>  $cuentas
     * @return array{cuenta_contable_id: int|null, confidence: int, rationale: string}
     */
    private function matchAccountHeuristically(ComprobanteRecibidoElectronico $comprobante, $cuentas): array
    {
        if ($cuentas->isEmpty()) {
            return [
                'cuenta_contable_id' => null,
                'confidence' => 0,
                'rationale' => 'No existen cuentas contables activas configuradas para esta empresa.',
            ];
        }

        $needle = strtolower(trim(
            (string) ($comprobante->nombre_emisor ?? '') . ' ' . (string) ($comprobante->detalle_mensaje ?? '')
        ));
        $tokens = array_values(array_filter(
            preg_split('/[\s,.;:\-\/]+/', $needle) ?: [],
            static fn (string $t): bool => strlen($t) >= 4
        ));

        $bestId = null;
        $bestHits = 0;

        foreach ($cuentas as $cuenta) {
            $haystack = strtolower((string) $cuenta->nombre . ' ' . (string) ($cuenta->descripcion ?? ''));
            $hits = 0;
            foreach ($tokens as $token) {
                if (str_contains($haystack, $token)) {
                    $hits++;
                }
            }

            if ($hits > $bestHits) {
                $bestHits = $hits;
                $bestId = (int) $cuenta->id;
            }
        }

        if ($bestId !== null) {
            return [
                'cuenta_contable_id' => $bestId,
                'confidence' => min(85, 50 + ($bestHits * 15)),
                'rationale' => 'Coincidencia léxica directa entre el emisor/detalle del comprobante y el catálogo contable.',
            ];
        }

        // Fallback: primera cuenta de gasto (código prefijo 5 o 6) o primera cuenta activa
        /** @var CuentaContable $expenseAccount */
        $expenseAccount = $cuentas->first(static fn (CuentaContable $c): bool => str_starts_with((string) $c->codigo, '5') || str_starts_with((string) $c->codigo, '6'))
            ?? $cuentas->first();

        return [
            'cuenta_contable_id' => (int) $expenseAccount->id,
            'confidence' => 40,
            'rationale' => 'Cuenta de gasto sugerida por defecto; confirmar antes de contabilizar.',
        ];
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, CuentaContable>  $cuentas
     * @return array{cuenta_contable_id: int, condicion_impuesto: string, confidence: int, rationale: string}|null
     */
    private function categorizeFeWithGemini(
        int $empresaId,
        ComprobanteRecibidoElectronico $comprobante,
        $cuentas,
        string $defaultCondicion,
    ): ?array {
        $catalog = $cuentas->map(static fn (CuentaContable $c): array => [
            'id' => (int) $c->id,
            'codigo' => (string) $c->codigo,
            'nombre' => (string) $c->nombre,
        ])->values()->all();

        $prompt = 'Clasifica el comprobante electrónico recibido en la cuenta contable más adecuada del catálogo '
            . 'y determina la condición de impuesto DGT Costa Rica (01=Crédito IVA, 02=Parcial, 03=Bienes capital, 04=Gasto corriente no genera crédito, 05=Proporcionalidad/Exento). '
            . 'Comprobante: ' . json_encode([
                'emisor' => $comprobante->nombre_emisor,
                'tipo_documento' => $comprobante->tipo_documento,
                'detalle' => $comprobante->detalle_mensaje,
                'monto_total' => (string) $comprobante->monto_total,
                'monto_impuesto' => (string) $comprobante->monto_impuesto,
                'moneda' => $comprobante->moneda,
            ], JSON_UNESCAPED_UNICODE)
            . ' · Catálogo cuentas: ' . json_encode($catalog, JSON_UNESCAPED_UNICODE);

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'cuenta_contable_id' => ['type' => 'INTEGER'],
                'condicion_impuesto' => ['type' => 'STRING', 'enum' => ['01', '02', '03', '04', '05']],
                'confidence' => ['type' => 'INTEGER'],
                'rationale' => ['type' => 'STRING'],
            ],
            'required' => ['cuenta_contable_id', 'condicion_impuesto', 'confidence', 'rationale'],
        ];

        $response = $this->geminiService->chat($prompt, [
            'system_prompt' => 'Eres un contador público autorizado (CPA) de Costa Rica experto en NIIF y DGT v4.4.',
        ], [
            'empresa_id' => $empresaId,
            'module' => 'reconciliation',
            'temperature' => 0.1,
            'max_tokens' => 400,
            'response_schema' => $schema,
        ]);

        if (! ($response['success'] ?? false)) {
            return null;
        }

        $decoded = json_decode(trim((string) ($response['content'] ?? '')), true);
        if (! is_array($decoded) || ! isset($decoded['cuenta_contable_id']) || ! is_numeric($decoded['cuenta_contable_id'])) {
            return null;
        }

        $cond = (string) ($decoded['condicion_impuesto'] ?? $defaultCondicion);
        if (! in_array($cond, ['01', '02', '03', '04', '05'], true)) {
            $cond = $defaultCondicion;
        }

        return [
            'cuenta_contable_id' => (int) $decoded['cuenta_contable_id'],
            'condicion_impuesto' => $cond,
            'confidence' => max(0, min(100, (int) ($decoded['confidence'] ?? 75))),
            'rationale' => (string) ($decoded['rationale'] ?? 'Clasificación sugerida por Gemini.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatExtractoLinea(ExtractoBancarioLinea $linea): array
    {
        return [
            'id' => (int) $linea->id,
            'fecha_movimiento' => Carbon::parse($linea->fecha_movimiento)->format('Y-m-d'),
            'tipo_movimiento' => (string) $linea->tipo_movimiento,
            'numero_referencia' => (string) ($linea->numero_referencia ?? ''),
            'descripcion' => (string) $linea->descripcion,
            'monto' => (string) $linea->monto,
        ];
    }
}
