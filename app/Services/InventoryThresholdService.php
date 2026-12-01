<?php

namespace App\Services;

use App\Models\HealthStation;
use App\Models\Vaccine;
use App\Models\VaccineInventory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Demand-based reorder levels for station stock, shared by Vaccine Inventory and the CHO dashboard
 * so both report the same low-stock entries.
 *
 * Reorder level = next month's forecast demand when a forecast is cached; otherwise a population-based
 * fallback (2-6 doses for birth vaccines, 15-45 for the rest, scaled by the station's active children).
 */
class InventoryThresholdService
{
    public function __construct(private readonly DemandForecastService $forecasts) {}

    public function stationsWithPopulation(): Collection
    {
        return HealthStation::withCount([
            'children as active_children_count' => fn ($children) => $children->where('status', 'ACTIVE'),
        ])->orderBy('name')->get();
    }

    public function thresholds(Collection $stations, Collection $vaccines): array
    {
        $forecastByPair = [];
        if (Cache::has('demand-forecast.v1')) {
            $forecastByPair = collect($this->forecasts->forecasts(['horizon' => 1])['forecasts'])
                ->keyBy(fn (array $row) => $this->pairKey(
                    (int) $row['health_station_id'],
                    (int) $row['vaccine_id']
                ))
                ->all();
        }

        $largestStationPopulation = max(1, (int) $stations->max('active_children_count'));
        $thresholds = [];

        foreach ($stations as $station) {
            $populationRatio = min(1, (int) $station->active_children_count / $largestStationPopulation);
            foreach ($vaccines as $vaccine) {
                $key = $this->pairKey((int) $station->id, (int) $vaccine->id);
                $forecast = $forecastByPair[$key] ?? null;
                $monthlyDemand = (float) ($forecast['forecast_months'][0]['forecast_demand'] ?? 0);

                if ($monthlyDemand > 0) {
                    $threshold = max(1, (int) ceil($monthlyDemand));
                    $recommendedOrder = (int) (
                        $forecast['recommended_order_qty_by_horizon']['6']
                        ?? $forecast['recommended_order_qty']
                        ?? 0
                    );
                } else {
                    $isBirthDose = in_array(strtolower($vaccine->name), ['bcg', 'hepatitis b'], true)
                        || $vaccine->epi_code === 'HEPB_BIRTH';
                    $threshold = $isBirthDose
                        ? 2 + (int) round(4 * $populationRatio)
                        : 15 + (int) round(30 * $populationRatio);
                    $monthlyDemand = (float) $threshold;
                    $recommendedOrder = null;
                }

                $thresholds[$key] = [
                    'threshold' => $threshold,
                    'monthly_demand' => max(0.1, $monthlyDemand),
                    'recommended_order_qty' => $recommendedOrder,
                ];
            }
        }

        return $thresholds;
    }

    /**
     * Sets dynamic_reorder_level, monthly_demand, coverage_months, recommended_order_qty and
     * dynamic_stock_status (IN STOCK / LOW STOCK / OUT OF STOCK) on each stock row.
     */
    public function apply(iterable $stocks, Collection $stations, Collection $vaccineCatalog, array $thresholds): void
    {
        $largestStationPopulation = max(1, (int) $stations->max('active_children_count'));

        foreach ($stocks as $stock) {
            $vaccineDefinition = $stock->vaccineDefinition
                ?? $vaccineCatalog->firstWhere('name', $stock->vaccine);
            $vaccineId = (int) ($vaccineDefinition?->id ?? $stock->vaccine_id ?? 0);
            $pairKey = $this->pairKey((int) $stock->health_station_id, $vaccineId);
            $stationPopulation = (int) ($stations->firstWhere('id', $stock->health_station_id)?->active_children_count ?? 0);
            $populationRatio = min(1, $stationPopulation / $largestStationPopulation);
            $isBirthDose = in_array(strtolower($stock->vaccine), ['bcg', 'hepatitis b'], true)
                || $vaccineDefinition?->epi_code === 'HEPB_BIRTH';
            $fallbackThreshold = $isBirthDose
                ? 2 + (int) round(4 * $populationRatio)
                : 15 + (int) round(30 * $populationRatio);
            $threshold = $thresholds[$pairKey] ?? [
                'threshold' => $fallbackThreshold,
                'monthly_demand' => (float) $fallbackThreshold,
                'recommended_order_qty' => null,
            ];
            $stock->setAttribute('dynamic_reorder_level', $threshold['threshold']);
            $stock->setAttribute('monthly_demand', $threshold['monthly_demand']);
            $stock->setAttribute('coverage_months', round(
                (int) $stock->quantity / max(0.1, $threshold['monthly_demand']),
                1
            ));
            $stock->setAttribute('recommended_order_qty', max(
                0,
                (int) ($threshold['recommended_order_qty'] ?? ($threshold['threshold'] - (int) $stock->quantity))
            ));
            $stock->setAttribute('dynamic_stock_status', (int) $stock->quantity === 0
                ? 'OUT OF STOCK'
                : ((int) $stock->quantity <= $threshold['threshold'] ? 'LOW STOCK' : 'IN STOCK'));
        }
    }

    /** Every stock row with its dynamic status applied (for city-wide summaries). */
    public function classifiedStock(): Collection
    {
        $stations = $this->stationsWithPopulation();
        $catalog = Vaccine::where('is_active', true)->orderBy('name')->get();
        $stocks = VaccineInventory::with('vaccineDefinition')->get();
        $this->apply($stocks, $stations, $catalog, $this->thresholds($stations, $catalog));

        return $stocks;
    }

    public function pairKey(int $stationId, int $vaccineId): string
    {
        return $stationId.':'.$vaccineId;
    }
}
