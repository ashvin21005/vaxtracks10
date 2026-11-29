<?php

namespace App\Http\Controllers;

use App\Models\HealthStation;
use App\Models\Vaccine;
use App\Services\DemandForecastService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ChoMonitoringController extends Controller
{
    public function forecast(Request $request, DemandForecastService $forecasts)
    {
        $filters = $this->validatedForecastFilters($request);
        $result = $forecasts->forecasts($filters);
        $rows = $result['forecasts'];
        $monthColumns = $rows[0]['forecast_months'] ?? [];
        $chartData = $this->forecastChartData($rows, ! empty($filters['vaccine_id']));
        $summary = [
            'forecast_demand' => array_sum(array_column($rows, 'forecast_total')),
            'current_stock' => array_sum(array_column($rows, 'current_unexpired_stock')),
            'projected_shortages' => count(array_filter($rows, fn (array $row): bool => $row['has_projected_shortage'])),
            'recommended_order' => array_sum(array_column($rows, 'recommended_order_qty')),
        ];
        $stations = HealthStation::query()->where('status', 'ACTIVE')->orderBy('name')->get(['id', 'name']);
        $vaccines = Vaccine::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $stationId = $filters['station_id'] ?? null;
        $vaccineId = $filters['vaccine_id'] ?? null;
        $horizon = $result['horizon'];
        $generatedAt = $result['generated_at'];
        $engineStatus = $result['engine_status'];
        $engineMessage = $result['engine_message'];

        return view('cho.forecast', compact(
            'rows',
            'summary',
            'monthColumns',
            'chartData',
            'stations',
            'vaccines',
            'stationId',
            'vaccineId',
            'horizon',
            'generatedAt',
            'engineStatus',
            'engineMessage'
        ));
    }

    public function exportForecast(Request $request, DemandForecastService $forecasts)
    {
        $filters = $this->validatedForecastFilters($request);
        $rows = $forecasts->forecasts($filters)['forecasts'];
        $monthColumns = $rows[0]['forecast_months'] ?? [];
        $monthLabels = array_map(
            fn (array $month): string => Carbon::createFromFormat('!Y-m', $month['month'])->format('M Y'),
            $monthColumns
        );

        return response()->streamDownload(function () use ($rows, $monthLabels): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, array_merge([
                'Health Station',
                'Vaccine',
                'Model',
                'sMAPE Accuracy (%)',
                'Trend',
            ], $monthLabels, [
                'Unexpired Stock',
                'Projected Shortage',
                'Recommended 6-Month Order',
                'Recommended 3-Month Order',
            ]));

            foreach ($rows as $row) {
                $model = match ($row['model_used']) {
                    'holt_winters' => 'Holt-Winters',
                    'ridge_regression' => 'Ridge Regression',
                    'php_moving_average' => 'PHP moving average',
                    default => 'Schedule baseline',
                };
                $monthDemand = array_map(
                    fn (array $month): int => (int) round($month['forecast_demand']),
                    $row['forecast_months']
                );

                fputcsv($output, array_merge([
                    $this->csvSafe($row['health_station_name']),
                    $this->csvSafe($row['vaccine_name']),
                    $model,
                    $row['backtest_accuracy'],
                    ucfirst($row['trend_direction']),
                ], $monthDemand, [
                    $row['current_unexpired_stock'],
                    $row['projected_shortage_qty'],
                    $row['recommended_order_qty_by_horizon']['6'] ?? $row['recommended_order_qty'],
                    $row['recommended_order_qty_by_horizon']['3'] ?? $row['quarterly_allocation_qty'],
                ]));
            }

            fclose($output);
        }, 'vaxtracks-demand-forecast-'.now()->format('Ymd').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function refreshForecast(Request $request, DemandForecastService $forecasts)
    {
        $filters = $this->validatedForecastFilters($request);
        $forecasts->refreshAll();

        return redirect()
            ->route('cho.forecast', $filters)
            ->with('status', 'The vaccine demand forecast has been refreshed.');
    }

    private function validatedForecastFilters(Request $request): array
    {
        $filters = $request->validate([
            'station_id' => ['nullable', 'integer', Rule::exists('health_stations', 'id')->where('status', 'ACTIVE')],
            'vaccine_id' => ['nullable', 'integer', Rule::exists('vaccines', 'id')->where('is_active', true)],
            'horizon' => ['nullable', Rule::in([1, 3, 6])],
        ]);
        $filters['horizon'] = (int) ($filters['horizon'] ?? 3);

        return $filters;
    }

    private function forecastChartData(array $rows, bool $singleVaccine): array
    {
        if ($rows === []) {
            return ['labels' => [], 'datasets' => []];
        }

        $months = array_column($rows[0]['forecast_months'], 'month');
        $labels = array_map(
            fn (string $month): string => Carbon::createFromFormat('!Y-m', $month)->format('M Y'),
            $months
        );
        $monthlyDemand = array_fill(0, count($months), 0.0);
        $datasets = [];

        if ($singleVaccine) {
            $lower = array_fill(0, count($months), 0.0);
            $upper = array_fill(0, count($months), 0.0);
            foreach ($rows as $row) {
                foreach ($row['forecast_months'] as $index => $month) {
                    $monthlyDemand[$index] += (float) $month['forecast_demand'];
                    $lower[$index] += (float) $month['lower_bound'];
                    $upper[$index] += (float) $month['upper_bound'];
                }
            }

            $datasets[] = [
                'type' => 'line',
                'label' => '95% lower bound',
                'data' => $lower,
                'borderColor' => 'transparent',
                'pointRadius' => 0,
                'fill' => false,
                'order' => 4,
            ];
            $datasets[] = [
                'type' => 'line',
                'label' => '95% confidence interval',
                'data' => $upper,
                'borderColor' => 'transparent',
                'backgroundColor' => 'rgba(15, 118, 110, 0.14)',
                'pointRadius' => 0,
                'fill' => '-1',
                'order' => 4,
            ];
            $datasets[] = [
                'type' => 'bar',
                'label' => $rows[0]['vaccine_name'].' demand',
                'data' => $monthlyDemand,
                'backgroundColor' => 'rgba(15, 118, 110, 0.78)',
                'borderRadius' => 5,
                'maxBarThickness' => 46,
                'order' => 3,
            ];
        } else {
            $palette = [
                '#0F766E',
                '#2563EB',
                '#D97706',
                '#7C3AED',
                '#DB2777',
                '#0891B2',
                '#4D7C0F',
            ];
            $vaccineGroups = [];
            foreach ($rows as $row) {
                $id = (string) $row['vaccine_id'];
                $vaccineGroups[$id] ??= [
                    'label' => $row['vaccine_name'],
                    'data' => array_fill(0, count($months), 0.0),
                ];
                foreach ($row['forecast_months'] as $index => $month) {
                    $demand = (float) $month['forecast_demand'];
                    $vaccineGroups[$id]['data'][$index] += $demand;
                    $monthlyDemand[$index] += $demand;
                }
            }

            foreach (array_values($vaccineGroups) as $index => $group) {
                $datasets[] = [
                    'type' => 'bar',
                    'label' => $group['label'],
                    'data' => $group['data'],
                    'backgroundColor' => $palette[$index % count($palette)],
                    'borderRadius' => 4,
                    'maxBarThickness' => 36,
                    'order' => 3,
                ];
            }
        }

        $cumulative = [];
        $runningDemand = 0.0;
        foreach ($monthlyDemand as $demand) {
            $runningDemand += $demand;
            $cumulative[] = $runningDemand;
        }

        $datasets[] = [
            'type' => 'line',
            'label' => 'Cumulative demand',
            'data' => $cumulative,
            'borderColor' => '#172B2D',
            'backgroundColor' => '#172B2D',
            'pointRadius' => 3,
            'borderWidth' => 2,
            'tension' => 0.25,
            'order' => 1,
        ];
        $datasets[] = [
            'type' => 'line',
            'label' => 'Unexpired stock',
            'data' => array_fill(0, count($months), array_sum(array_column($rows, 'current_unexpired_stock'))),
            'borderColor' => '#DC2626',
            'backgroundColor' => '#DC2626',
            'borderDash' => [7, 5],
            'pointRadius' => 0,
            'borderWidth' => 2,
            'order' => 0,
        ];

        return ['labels' => $labels, 'datasets' => $datasets];
    }

    private function csvSafe(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
