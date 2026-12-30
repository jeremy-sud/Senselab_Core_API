<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\Hacienda\EnviarComprobanteJob;
use App\Models\ComprobanteElectronicoFe;
use App\Models\FeCertificadoDigital;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * FASE 67.2 — Reenvío automático de comprobantes electrónicos emitidos en contingencia (POS offline / DGT situación 2 o 3).
 */
class ReplayContingencyInvoicesCommand extends Command
{
    protected $signature = 'hacienda:replay-contingency
        {--empresa= : ID de empresa específico a procesar}
        {--limit=50 : Máximo de comprobantes a reencolar por corrida}
        {--dry-run : Listar comprobantes elegibles sin despachar jobs}';

    protected $description = 'Reencola hacia Hacienda CR los comprobantes electrónicos emitidos en contingencia (situación 2 o 3) o pendientes de envío';

    public function handle(): int
    {
        $empresaOption = $this->option('empresa');
        $limit = max(1, min(500, (int) $this->option('limit')));
        $dryRun = (bool) $this->option('dry-run');

        $query = ComprobanteElectronicoFe::withoutGlobalScopes()
            ->whereIn('situacion', ['2', '3'])
            ->whereIn('estado', ['borrador', 'pendiente', 'contingencia', 'error'])
            ->orderBy('fecha_emision')
            ->limit($limit);

        if ($empresaOption !== null && $empresaOption !== '') {
            $query->where('empresa_id', (int) $empresaOption);
        }

        $comprobantes = $query->get();

        if ($comprobantes->isEmpty()) {
            $this->info('No hay comprobantes en contingencia pendientes de reenvío.');

            return self::SUCCESS;
        }

        /** @var array<int, FeCertificadoDigital|null> $certCache */
        $certCache = [];
        $dispatched = 0;
        $skippedNoCert = 0;

        foreach ($comprobantes as $comprobante) {
            $empresaId = (int) $comprobante->empresa_id;

            if (! array_key_exists($empresaId, $certCache)) {
                $certCache[$empresaId] = FeCertificadoDigital::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->activos()
                    ->validos()
                    ->orderByDesc('fecha_vencimiento')
                    ->first();
            }

            $certificado = $certCache[$empresaId];
            if ($certificado === null) {
                $skippedNoCert++;
                Log::warning('hacienda:replay-contingency omitido por falta de certificado FE activo', [
                    'comprobante_id' => $comprobante->id,
                    'empresa_id' => $empresaId,
                    'clave' => $comprobante->clave,
                ]);
                continue;
            }

            if ($dryRun) {
                $this->line(sprintf(
                    '[DRY-RUN] Comprobante #%d (empresa=%d, situacion=%s, estado=%s, clave=%s)',
                    $comprobante->id,
                    $empresaId,
                    (string) $comprobante->situacion,
                    (string) $comprobante->estado,
                    (string) $comprobante->clave
                ));
                $dispatched++;
                continue;
            }

            EnviarComprobanteJob::dispatch((int) $comprobante->id, (int) $certificado->id, $empresaId);

            $metadata = is_array($comprobante->metadata) ? $comprobante->metadata : [];
            $metadata['ultimo_replay_contingencia'] = now()->toIso8601String();
            $comprobante->update([
                'estado' => 'pendiente',
                'metadata' => $metadata,
            ]);

            $dispatched++;
        }

        $this->info(sprintf(
            'Replay contingencia completado: elegibles=%d, %s=%d, omitidos_sin_cert=%d.',
            $comprobantes->count(),
            $dryRun ? 'simulados' : 'encolados',
            $dispatched,
            $skippedNoCert
        ));

        return self::SUCCESS;
    }
}
