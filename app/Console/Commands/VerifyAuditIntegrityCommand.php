<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Compliance\AuditHashChainService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Comando CLI `audit:verify-integrity` (FASE 70.2 — Cadena Criptográfica CNPT).
 *
 * Verifica la cadena HMAC-SHA256 de `audit_logs` por inquilino, detectando alteraciones,
 * borrados o brechas de secuencia. Retorna código 0 si la integridad es válida y 1 si
 * se detecta cualquier violación.
 */
class VerifyAuditIntegrityCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'audit:verify-integrity
        {--empresa= : Verificar únicamente la cadena de una empresa_id específica}
        {--backfill : Sellar registros legados sin entry_hash antes de verificar}
        {--json : Emitir reporte estructurado en formato JSON}';

    /**
     * @var string
     */
    protected $description = 'Verifica la integridad criptográfica (HMAC-SHA256 hash-chain CNPT) de audit_logs';

    public function handle(AuditHashChainService $service): int
    {
        $empresaOption = $this->option('empresa');
        $empresaId = is_numeric($empresaOption) ? (int) $empresaOption : null;
        $json = (bool) $this->option('json');
        $backfill = (bool) $this->option('backfill');

        $backfillResult = null;
        if ($backfill) {
            $backfillResult = $service->backfillUnsealed($empresaId);
        }

        $report = $service->verifyChain($empresaId);

        if (! $report['valid']) {
            Log::channel((string) config('audit.logging.channel', 'audit'))->critical(
                'Integridad criptográfica de audit_logs comprometida',
                [
                    'empresa_id' => $empresaId,
                    'violations_count' => $report['violations_count'],
                    'sample_violations' => array_slice($report['violations'], 0, 10),
                ]
            );
        }

        if ($json) {
            $payload = $report;
            if ($backfillResult !== null) {
                $payload['backfill'] = $backfillResult;
            }
            $this->line((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $report['valid'] ? self::SUCCESS : self::FAILURE;
        }

        if ($backfillResult !== null) {
            $this->info(sprintf(
                'Backfill completado: %d registro(s) legado(s) sellado(s) en %d partición(es).',
                $backfillResult['sealed'],
                $backfillResult['tenants']
            ));
        }

        $rows = [];
        foreach ($report['tenants'] as $tenantLabel => $summary) {
            $rows[] = [
                $tenantLabel,
                $summary['checked'],
                $summary['head_seq'],
                $summary['head_hash'] !== null ? substr($summary['head_hash'], 0, 16) . '...' : '—',
                $summary['violations'],
                $summary['valid'] ? 'VALID' : 'TAMPERED',
            ];
        }

        if ($rows !== []) {
            $this->table(['Empresa', 'Registros', 'Último Seq', 'Head Hash', 'Violaciones', 'Estado'], $rows);
        }

        if (! $report['valid']) {
            foreach ($report['violations'] as $violation) {
                $this->error(sprintf('[%s] %s', $violation['type'], $violation['message']));
            }

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Integridad CNPT verificada (%s): %d registro(s) válidos en %d partición(es), 0 violaciones.',
            $report['algorithm'],
            $report['total_checked'],
            $report['tenants_checked']
        ));

        return self::SUCCESS;
    }
}
