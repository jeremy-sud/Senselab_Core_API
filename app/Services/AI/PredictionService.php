<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Services\AI\Prediction\DemandForecastCalculator;
use App\Services\AI\Prediction\InventoryAlertAnalyzer;

/**
 * Fachada de Predicción de Demanda e Inventario (FASE 61.3).
 *
 * Delega pronósticos estadísticos a `DemandForecastCalculator` y alertas/recomendaciones
 * de reabastecimiento a `InventoryAlertAnalyzer` preservando la API pública intacta.
 */
class PredictionService
{
    private OpenAIService $openAI;

    private int $empresaId = 0;

    private readonly DemandForecastCalculator $demandForecastCalculator;

    private readonly InventoryAlertAnalyzer $inventoryAlertAnalyzer;

    /**
     * Configuración del servicio.
     *
     * @var array<string, mixed>
     */
    private array $config = [
        'forecast_days' => 30,
        'history_months' => 6,
        'min_sales_for_prediction' => 5,
        'safety_stock_days' => 7,
        'cache_ttl' => 3600,
    ];

    public function __construct(
        OpenAIService $openAI,
        ?DemandForecastCalculator $demandForecastCalculator = null,
        ?InventoryAlertAnalyzer $inventoryAlertAnalyzer = null,
    ) {
        $this->openAI = $openAI;
        $this->demandForecastCalculator = $demandForecastCalculator ?? new DemandForecastCalculator();
        $this->inventoryAlertAnalyzer = $inventoryAlertAnalyzer ?? new InventoryAlertAnalyzer();
    }

    public function setEmpresa(int $empresaId): self
    {
        $this->empresaId = $empresaId;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function predictProductDemand(int $productoId, int $days = 30): array
    {
        return $this->demandForecastCalculator->predictProductDemand($this->empresaId, $productoId, $days, $this->config);
    }

    /**
     * @return array<string, mixed>
     */
    public function getLowStockAlerts(int $limit = 20): array
    {
        return $this->inventoryAlertAnalyzer->getLowStockAlerts($this->empresaId, $limit, $this->config);
    }

    /**
     * @return array<string, mixed>
     */
    public function generatePurchaseRecommendations(): array
    {
        return $this->inventoryAlertAnalyzer->generatePurchaseRecommendations($this->empresaId, $this->openAI, $this->config);
    }

    /**
     * @return array<string, mixed>
     */
    public function analyzeSalesTrends(int $months = 6): array
    {
        return $this->demandForecastCalculator->analyzeSalesTrends($this->empresaId, $months, $this->config);
    }

    /**
     * @return array<string, mixed>
     */
    public function predictRevenue(int $days = 30): array
    {
        return $this->demandForecastCalculator->predictRevenue($this->empresaId, $days, $this->config);
    }
}
