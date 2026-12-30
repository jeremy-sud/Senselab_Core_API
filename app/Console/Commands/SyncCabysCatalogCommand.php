<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Cabys;
use App\Services\CostaRicaPublicApiService;
use Illuminate\Console\Command;

/**
 * FASE 67.2 — Sincronización incremental del catálogo oficial CAByS desde API del Ministerio de Hacienda CR.
 */
class SyncCabysCatalogCommand extends Command
{
    protected $signature = 'cr:sync-cabys
        {--query= : Término o prefijo a sincronizar desde Hacienda /fe/cabys}
        {--code= : Código CAByS exacto de 13 dígitos}
        {--limit=100 : Máximo de registros por consulta}';

    protected $description = 'Sincroniza incrementalmente el catálogo local CAByS contra la API oficial del Ministerio de Hacienda CR';

    public function handle(CostaRicaPublicApiService $publicApi): int
    {
        $queryOpt = $this->option('query');
        $codeOpt = $this->option('code');
        $limit = max(1, min(500, (int) $this->option('limit')));

        $totalSynced = 0;

        if (is_string($codeOpt) && trim($codeOpt) !== '') {
            $resp = $publicApi->consultarCabys(null, trim($codeOpt), 1, true);
            $count = count(is_array($resp['items'] ?? null) ? $resp['items'] : []);
            $this->info("Código CAByS {$codeOpt}: {$count} registro(s) sincronizado(s).");

            return self::SUCCESS;
        }

        if (is_string($queryOpt) && trim($queryOpt) !== '') {
            $queries = [trim($queryOpt)];
        } else {
            // Prefijos activos en BD local o conjunto base multisectorial CR
            /** @var array<int, string> $localPrefixes */
            $localPrefixes = Cabys::query()
                ->where('eliminado', 0)
                ->selectRaw('SUBSTR(codigo, 1, 2) as prefix')
                ->distinct()
                ->limit(10)
                ->pluck('prefix')
                ->filter(static fn (mixed $v): bool => is_string($v) && strlen($v) === 2)
                ->values()
                ->all();

            $queries = $localPrefixes !== [] ? $localPrefixes : ['01', '21', '43', '62', '83'];
        }

        foreach ($queries as $term) {
            $resp = $publicApi->consultarCabys($term, null, $limit, true);
            $items = is_array($resp['items'] ?? null) ? $resp['items'] : [];
            $totalSynced += count($items);
        }

        $this->info(sprintf(
            'Sincronización CAByS completada: consultas=%d, registros_procesados=%d.',
            count($queries),
            $totalSynced
        ));

        return self::SUCCESS;
    }
}
