<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\CostaRicaPublicApiService;
use Illuminate\Console\Command;

class SyncExchangeRateCommand extends Command
{
    protected $signature = 'cr:sync-exchange-rate {--no-refresh : Permite usar caché reciente}';

    protected $description = 'Sincroniza el tipo de cambio oficial USD/EUR desde la API pública de Hacienda/BCCR hacia tipos_cambio_historial';

    public function handle(CostaRicaPublicApiService $service): int
    {
        $refresh = !(bool) $this->option('no-refresh');
        $result = $service->sincronizarTipoCambio($refresh);

        if (!($result['found'] ?? false)) {
            $this->error((string) ($result['message'] ?? 'No se pudo sincronizar el tipo de cambio oficial.'));

            return self::FAILURE;
        }

        $total = (int) ($result['total_sincronizados'] ?? 0);
        $this->info("Tipo de cambio oficial sincronizado correctamente ({$total} moneda(s) actualizadas).");

        return self::SUCCESS;
    }
}
