<?php

namespace App\Services;

use App\Models\HealthStation;
use App\Models\Vaccine;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use JsonException;
use RuntimeException;
use Symfony\Component\Process\Exception\ExecutableNotFoundException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use UnexpectedValueException;

class DemandForecastService
{
    private const CACHE_KEY = 'demand-forecast.v1';

    public function forecasts(array $filters = [], bool $refresh = false): array
    {
        $payload = $this->cachedForecast($refresh);
        $horizon = in_array((int) ($filters['horizon'] ?? 3), [1, 3, 6], true)
            ? (int) ($filters['horizon'] ?? 3)
            : 3;

        $forecasts = collect($payload['forecasts'] ?? [])
            ->filter(function (array $forecast) use ($filters): bool {
                if (! empty($filters['station_id']) && (int) $forecast['health_station_id'] !== (int) $filters['station_id']) {
                    return false;
                }

                return empty($filters['vaccine_id'])
                    || (int) $forecast['vaccine_id'] === (int) $filters['vaccine_id'];
            })
            ->map(function (array $forecast) use ($horizon): array {
                $forecast['horizon'] = $horizon;
                $forecast['forecast_months'] = array_slice($forecast['forecast_months'], 0, $horizon);
                $forecast['forecast_total'] = round(array_sum(array_column($forecast['forecast_months'], 'forecast_demand')), 2);
                $forecast['projected_shortage_qty'] = max(
                    0,
                    (int) ceil($forecast['forecast_total'] - $forecast['current_unexpired_stock'])
                );
                $forecast['has_projected_shortage'] = $forecast['projected_shortage_qty'] > 0;
                $forecast['recommended_order_qty'] = (int) (
                    $forecast['recommended_order_qty_by_horizon'][(string) $horizon]
                    ?? $forecast['recommended_order_qty']
                );
                $forecast['quarterly_allocation_qty'] = (int) (
                    $forecast['recommended_order_qty_by_horizon']['3']
                    ?? 0
                );

                return $forecast;
            })
            ->values()
            ->all();

        return [
            'forecasts' => $forecasts,
            'generated_at' => $payload['generated_at'] ?? now()->toIso8601String(),
            'engine_status' => $payload['engine_status'] ?? 'fallback',
            'engine_message' => $payload['engine_message'] ?? null,
            'horizon' => $horizon,
        ];
    }

    public function refreshAll(): array
    {
        return $this->cachedForecast(true);
    }

    private function cachedForecast(bool $refresh): array
    {
        if ($refresh) {
            Cache::forget(self::CACHE_KEY);
        }

        return Cache::remember(
            self::CACHE_KEY,
            now()->addMinutes((int) config('forecast.cache_minutes', 360)),
            fn (): array => $this->generateForecast()
        );
    }

    private function generateForecast(): array
    {
        $input = $this->buildInput();
        $seriesByKey = collect($input['series'])->keyBy(
            fn (array $series): string => $series['health_station_id'].'|'.$series['vaccine_id']
        );
        $script = base_path('scripts/forecast_vaccines.py');

        if (! is_file($script)) {
            return $this->fallbackPayload($input, 'Python forecast script is missing.');
        }

        try {
            $process = new Process([(string) config('forecast.python_binary'), $script]);
            $process->setInput(json_encode($input, JSON_THROW_ON_ERROR));
            $process->setTimeout(120);
            $process->mustRun();

            $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            if (
                ! is_array($result)
                || ! is_array($result['forecasts'] ?? null)
                || count($result['forecasts']) !== count($input['series'])
            ) {
                throw new UnexpectedValueException('The Python forecast response did not contain every series.');
            }

            $forecasts = collect($result['forecasts'])
                ->map(function (array $forecast) use ($seriesByKey): array {
                    $key = $forecast['health_station_id'].'|'.$forecast['vaccine_id'];
                    $series = $seriesByKey->get($key);
                    if (! $series) {
                        throw new UnexpectedValueException('The Python forecast response contained an unknown series.');
                    }

                    return array_merge($forecast, [
                        'health_station_name' => $series['health_station_name'],
                        'vaccine_name' => $series['vaccine_name'],
                    ]);
                })
                ->all();

            return [
                'forecasts' => $forecasts,
                'generated_at' => $result['generated_at'] ?? now()->toIso8601String(),
                'engine_status' => 'python',
                'engine_message' => null,
            ];
        } catch (ProcessFailedException|ProcessTimedOutException|ExecutableNotFoundException $exception) {
            Log::warning('Python vaccine forecasting failed; using the PHP fallback.', [
                'exception' => $exception->getMessage(),
            ]);

            return $this->fallbackPayload($input, 'Python forecasting is unavailable; a PHP moving-average fallback is displayed.');
        } catch (JsonException|RuntimeException $exception) {
            Log::warning('Python vaccine forecasting returned an unusable response; using the PHP fallback.', [
                'exception' => $exception->getMessage(),
            ]);

            return $this->fallbackPayload($input, 'Python forecasting returned an invalid response; a PHP moving-average fallback is displayed.');
        }
    }

    private function buildInput(): array
    {
        $stations = HealthStation::query()
            ->where('status', 'ACTIVE')
            ->orderBy('id')
            ->get(['id', 'name', 'created_at']);
        $vaccines = Vaccine::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'created_at']);

        $previousMonth = now()->startOfMonth()->subMonth();
        $historyStart = $previousMonth->copy()->startOfMonth()->subMonths(35);
        $historyEnd = $previousMonth->copy()->endOfMonth();
        $forecastStart = now()->startOfMonth()->addMonth();
        $forecastEnd = $forecastStart->copy()->addMonths(5)->endOfMonth();
        $stationIds = $stations->modelKeys();
        $vaccineIds = $vaccines->modelKeys();
        $series = [];
        $historyByPair = [];
        $earliestRecordByPair = [];

        foreach ($stations as $station) {
            foreach ($vaccines as $vaccine) {
                $key = $station->id.'|'.$vaccine->id;
                $historyByPair[$key] = [];
                for ($offset = 0; $offset < 36; $offset++) {
                    $month = $historyStart->copy()->addMonths($offset)->format('Y-m');
                    $historyByPair[$key][$month] = [
                        'month' => $month,
                        'consumption' => 0.0,
                        'stockout_adjusted_demand' => 0.0,
                    ];
                }
            }
        }

        if ($stationIds !== [] && $vaccineIds !== []) {
            $records = DB::table('immunization_records as records')
                ->join('children', 'children.id', '=', 'records.child_id')
                ->whereIn('children.health_station_id', $stationIds)
                ->whereIn('records.vaccine_id', $vaccineIds)
                ->where('records.status', 'COMPLETED')
                ->where('records.validation_status', 'VALID')
                ->where('records.history_status', 'ADMINISTERED')
                ->where(function ($query) use ($historyStart, $historyEnd): void {
                    $query->where(function ($dayQuery) use ($historyStart, $historyEnd): void {
                        $dayQuery->where(function ($precisionQuery): void {
                            $precisionQuery->where('records.date_precision', 'DAY')
                                ->orWhereNull('records.date_precision');
                        })->whereBetween('records.administered_at', [
                            $historyStart->toDateString(),
                            $historyEnd->toDateString(),
                        ]);
                    })->orWhere(function ($precisionQuery) use ($historyStart, $historyEnd): void {
                        $precisionQuery->whereIn('records.date_precision', ['MONTH', 'YEAR'])
                            ->whereBetween('records.administered_year', [
                                $historyStart->year,
                                $historyEnd->year,
                            ]);
                    });
                })
                ->get([
                    'children.health_station_id',
                    'records.vaccine_id',
                    'records.date_precision',
                    'records.administered_at',
                    'records.administered_month',
                    'records.administered_year',
                ]);

            foreach ($records as $record) {
                $pairKey = $record->health_station_id.'|'.$record->vaccine_id;
                if (! isset($historyByPair[$pairKey])) {
                    continue;
                }

                $precision = strtoupper((string) ($record->date_precision ?: 'DAY'));
                if ($precision === 'YEAR' && $record->administered_year) {
                    $firstMonth = Carbon::create((int) $record->administered_year, 1, 1)->startOfMonth();
                    for ($offset = 0; $offset < 12; $offset++) {
                        $month = $firstMonth->copy()->addMonths($offset);
                        $this->addConsumptionToMonth($historyByPair[$pairKey], $month, 1 / 12);
                    }
                    $this->rememberEarliestRecord($earliestRecordByPair, $pairKey, $firstMonth);

                    continue;
                }

                if ($precision === 'MONTH' && $record->administered_year && $record->administered_month) {
                    $monthNumber = (int) $record->administered_month;
                    if ($monthNumber < 1 || $monthNumber > 12) {
                        continue;
                    }
                    $month = Carbon::create((int) $record->administered_year, $monthNumber, 1)->startOfMonth();
                } elseif ($record->administered_at) {
                    $month = Carbon::parse($record->administered_at)->startOfMonth();
                } else {
                    continue;
                }

                $this->addConsumptionToMonth($historyByPair[$pairKey], $month, 1.0);
                $this->rememberEarliestRecord($earliestRecordByPair, $pairKey, $month);
            }
        }

        $stockByPair = $this->currentUnexpiredStock($stationIds, $vaccineIds);
        $stockoutIntervals = $this->stockoutIntervals($stationIds, $vaccineIds, $historyStart, $historyEnd);
        $missedByPairAndMonth = $this->missedSchedulesDuringStockouts(
            $stationIds,
            $vaccineIds,
            $historyStart,
            $historyEnd,
            $stockoutIntervals
        );
        $pendingByPair = $this->pendingSchedules(
            $stationIds,
            $vaccineIds,
            $forecastStart,
            $forecastEnd
        );

        foreach ($stations as $station) {
            foreach ($vaccines as $vaccine) {
                $key = $station->id.'|'.$vaccine->id;
                foreach ($historyByPair[$key] as $month => &$row) {
                    $row['stockout_adjusted_demand'] = $row['consumption']
                        + ($missedByPairAndMonth[$key.'|'.$month] ?? 0);
                }
                unset($row);

                $sourceMonth = $earliestRecordByPair[$key]
                    ?? Carbon::parse($station->created_at ?? $historyStart)->startOfMonth();
                $sourceMonth = $sourceMonth->copy()->startOfMonth();
                $historyMonthsAvailable = $sourceMonth->gt($historyEnd)
                    ? 0
                    : min(36, $sourceMonth->diffInMonths($historyEnd->copy()->startOfMonth()) + 1);
                $series[] = [
                    'health_station_id' => (int) $station->id,
                    'health_station_name' => $station->name,
                    'vaccine_id' => (int) $vaccine->id,
                    'vaccine_name' => $vaccine->name,
                    'monthly_history' => array_values($historyByPair[$key]),
                    'history_months_available' => (int) $historyMonthsAvailable,
                    'current_unexpired_stock' => (int) ($stockByPair[$key] ?? 0),
                    'forecast_start' => $forecastStart->format('Y-m'),
                    'horizon' => 6,
                    'buffer_rate' => (float) config('forecast.safety_buffer', 0.15),
                    'pending_schedule' => $pendingByPair[$key] ?? [],
                ];
            }
        }

        return [
            'series' => $series,
            'forecast_start' => $forecastStart->format('Y-m'),
            'horizon' => (int) config('forecast.horizon', 6),
            'buffer_rate' => (float) config('forecast.safety_buffer', 0.15),
        ];
    }

    private function addConsumptionToMonth(array &$history, Carbon $month, float $quantity): void
    {
        $key = $month->format('Y-m');
        if (isset($history[$key])) {
            $history[$key]['consumption'] += $quantity;
        }
    }

    private function rememberEarliestRecord(array &$earliest, string $key, Carbon $month): void
    {
        if (! isset($earliest[$key]) || $month->lt($earliest[$key])) {
            $earliest[$key] = $month->copy();
        }
    }

    private function currentUnexpiredStock(array $stationIds, array $vaccineIds): array
    {
        if ($stationIds === [] || $vaccineIds === []) {
            return [];
        }

        $inventoryRows = DB::table('vaccine_inventory')
            ->whereIn('health_station_id', $stationIds)
            ->whereIn('vaccine_id', $vaccineIds)
            ->get(['id', 'health_station_id', 'vaccine_id', 'quantity']);
        $trackedByInventory = [];
        $unexpiredByInventory = [];

        foreach ($inventoryRows as $inventory) {
            $trackedByInventory[$inventory->id] = 0;
            $unexpiredByInventory[$inventory->id] = 0;
        }

        if (Schema::hasTable('vaccine_inventory_batches') && $inventoryRows->isNotEmpty()) {
            $inventoryIds = $inventoryRows->pluck('id')->all();
            $batches = DB::table('vaccine_inventory_batches')
                ->whereIn('vaccine_inventory_id', $inventoryIds)
                ->get(['vaccine_inventory_id', 'remaining_quantity', 'expires_at']);

            foreach ($batches as $batch) {
                $inventoryId = (int) $batch->vaccine_inventory_id;
                $remaining = (int) $batch->remaining_quantity;
                $trackedByInventory[$inventoryId] += $remaining;
                if ($batch->expires_at === null || $batch->expires_at >= today()->toDateString()) {
                    $unexpiredByInventory[$inventoryId] += $remaining;
                }
            }
        }

        $stockByPair = [];
        foreach ($inventoryRows as $inventory) {
            $key = $inventory->health_station_id.'|'.$inventory->vaccine_id;
            $inventoryQuantity = (int) $inventory->quantity;
            $untrackedQuantity = max(0, $inventoryQuantity - $trackedByInventory[$inventory->id]);
            $unexpiredBatchQuantity = min($inventoryQuantity, $unexpiredByInventory[$inventory->id]);
            $stockByPair[$key] = $unexpiredBatchQuantity + $untrackedQuantity;
        }

        return $stockByPair;
    }

    private function stockoutIntervals(
        array $stationIds,
        array $vaccineIds,
        Carbon $historyStart,
        Carbon $historyEnd
    ): array {
        if (
            $stationIds === []
            || $vaccineIds === []
            || ! Schema::hasTable('vaccine_inventory_movements')
        ) {
            return [];
        }

        $inventories = DB::table('vaccine_inventory')
            ->whereIn('health_station_id', $stationIds)
            ->whereIn('vaccine_id', $vaccineIds)
            ->get(['id', 'health_station_id', 'vaccine_id'])
            ->keyBy('id');
        if ($inventories->isEmpty()) {
            return [];
        }

        $movements = DB::table('vaccine_inventory_movements')
            ->whereIn('vaccine_inventory_id', $inventories->keys()->all())
            ->whereIn('movement_type', ['ADMINISTRATION', 'RECEIPT', VaccineInventoryService::REVERSAL])
            ->whereBetween('occurred_at', [
                $historyStart->toDateString(),
                $historyEnd->copy()->endOfDay()->toDateTimeString(),
            ])
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get([
                'id',
                'vaccine_inventory_id',
                'movement_type',
                'inventory_quantity_after',
                'occurred_at',
            ]);

        $eventsByInventory = $movements->groupBy('vaccine_inventory_id');
        $intervalsByPair = [];
        foreach ($inventories as $inventoryId => $inventory) {
            $openInterval = null;
            $pairKey = $inventory->health_station_id.'|'.$inventory->vaccine_id;

            foreach ($eventsByInventory->get($inventoryId, collect()) as $movement) {
                $occurredAt = Carbon::parse($movement->occurred_at);
                if (
                    $movement->movement_type === 'ADMINISTRATION'
                    && (int) $movement->inventory_quantity_after === 0
                    && $openInterval === null
                ) {
                    $openInterval = $occurredAt;
                }

                if (
                    in_array($movement->movement_type, ['RECEIPT', VaccineInventoryService::REVERSAL], true)
                    && (int) $movement->inventory_quantity_after > 0
                    && $openInterval !== null
                ) {
                    $intervalsByPair[$pairKey][] = [
                        'start' => $openInterval,
                        'end' => $occurredAt,
                    ];
                    $openInterval = null;
                }
            }

            if ($openInterval !== null) {
                $intervalsByPair[$pairKey][] = [
                    'start' => $openInterval,
                    'end' => $historyEnd->copy()->endOfDay(),
                ];
            }
        }

        return $intervalsByPair;
    }

    private function missedSchedulesDuringStockouts(
        array $stationIds,
        array $vaccineIds,
        Carbon $historyStart,
        Carbon $historyEnd,
        array $stockoutIntervals
    ): array {
        if ($stockoutIntervals === [] || $stationIds === [] || $vaccineIds === []) {
            return [];
        }

        $missedSchedules = DB::table('vaccination_schedules as schedules')
            ->join('children', 'children.id', '=', 'schedules.child_id')
            ->whereIn('children.health_station_id', $stationIds)
            ->whereNull('children.deleted_at')
            ->whereIn('schedules.vaccine_id', $vaccineIds)
            ->where('schedules.status', 'MISSED')
            ->where('schedules.review_required', false)
            ->whereBetween('schedules.scheduled_date', [
                $historyStart->toDateString(),
                $historyEnd->toDateString(),
            ])
            ->get([
                'children.health_station_id',
                'schedules.vaccine_id',
                'schedules.scheduled_date',
            ]);

        $missedByPairAndMonth = [];
        foreach ($missedSchedules as $schedule) {
            $pairKey = $schedule->health_station_id.'|'.$schedule->vaccine_id;
            $scheduledAt = Carbon::parse($schedule->scheduled_date);
            $scheduledDayStart = $scheduledAt->copy()->startOfDay();
            $scheduledDayEnd = $scheduledAt->copy()->endOfDay();
            foreach ($stockoutIntervals[$pairKey] ?? [] as $interval) {
                if ($scheduledDayEnd->gte($interval['start']) && $scheduledDayStart->lt($interval['end'])) {
                    $key = $pairKey.'|'.$scheduledAt->format('Y-m');
                    $missedByPairAndMonth[$key] = ($missedByPairAndMonth[$key] ?? 0) + 1;
                    break;
                }
            }
        }

        return $missedByPairAndMonth;
    }

    private function pendingSchedules(
        array $stationIds,
        array $vaccineIds,
        Carbon $forecastStart,
        Carbon $forecastEnd
    ): array {
        if ($stationIds === [] || $vaccineIds === []) {
            return [];
        }

        $schedules = DB::table('vaccination_schedules as schedules')
            ->join('children', 'children.id', '=', 'schedules.child_id')
            ->whereIn('children.health_station_id', $stationIds)
            ->whereNull('children.deleted_at')
            ->whereIn('schedules.vaccine_id', $vaccineIds)
            ->where('schedules.status', 'UPCOMING')
            ->where('schedules.review_required', false)
            ->whereBetween('schedules.scheduled_date', [
                $forecastStart->toDateString(),
                $forecastEnd->toDateString(),
            ])
            ->get([
                'children.health_station_id',
                'schedules.vaccine_id',
                'schedules.scheduled_date',
            ]);

        $byPair = [];
        foreach ($schedules as $schedule) {
            $pairKey = $schedule->health_station_id.'|'.$schedule->vaccine_id;
            $month = Carbon::parse($schedule->scheduled_date)->format('Y-m');
            $byPair[$pairKey][$month] = ($byPair[$pairKey][$month] ?? 0) + 1;
        }

        return collect($byPair)->map(function (array $months): array {
            $rows = [];
            foreach ($months as $month => $count) {
                $rows[] = ['month' => $month, 'doses' => $count];
            }

            return $rows;
        })->all();
    }

    private function fallbackPayload(array $input, string $message): array
    {
        $forecasts = [];
        foreach ($input['series'] as $series) {
            $history = $series['monthly_history'];
            $available = (int) $series['history_months_available'];
            $availableHistory = $available > 0
                ? array_slice($history, -$available)
                : [];
            $recent = array_slice($availableHistory, -3);
            $recentValues = array_column($recent, 'stockout_adjusted_demand');
            $baseline = $recentValues === [] ? 0.0 : array_sum($recentValues) / count($recentValues);
            $spread = count($recentValues) > 1 ? $this->standardDeviation($recentValues) : 0.0;
            $pending = collect($series['pending_schedule'])->keyBy('month');
            $forecastMonths = [];
            $forecastStart = Carbon::createFromFormat('Y-m', $series['forecast_start'])->startOfMonth();

            for ($offset = 0; $offset < 6; $offset++) {
                $month = $forecastStart->copy()->addMonths($offset)->format('Y-m');
                $scheduled = (int) ($pending->get($month)['doses'] ?? 0);
                $forecastMonths[] = [
                    'month' => $month,
                    'ml_forecast' => round($baseline, 2),
                    'lower_bound' => round(max(0.0, $baseline - 1.96 * $spread), 2),
                    'upper_bound' => round($baseline + 1.96 * $spread, 2),
                    'scheduled_pending_doses' => $scheduled,
                    'forecast_demand' => round(max($baseline, $scheduled), 2),
                ];
            }

            $currentStock = (int) $series['current_unexpired_stock'];
            $recommendedByHorizon = [];
            foreach ([1, 3, 6] as $horizon) {
                $demand = array_sum(array_column(array_slice($forecastMonths, 0, $horizon), 'forecast_demand'));
                $recommendedByHorizon[(string) $horizon] = max(
                    0,
                    (int) ceil($demand * (1 + (float) $series['buffer_rate']) - $currentStock)
                );
            }

            $actualTotal = array_sum(array_column($availableHistory, 'consumption'));
            $adjustedTotal = array_sum(array_column($availableHistory, 'stockout_adjusted_demand'));
            $forecasts[] = [
                'health_station_id' => $series['health_station_id'],
                'health_station_name' => $series['health_station_name'],
                'vaccine_id' => $series['vaccine_id'],
                'vaccine_name' => $series['vaccine_name'],
                'model_used' => $availableHistory === [] ? 'no_history' : 'php_moving_average',
                'model_note' => null,
                'history_months' => $available,
                'historical_consumption' => round((float) $actualTotal, 2),
                'stockout_adjusted_demand' => round((float) $adjustedTotal, 2),
                'mape' => null,
                'backtest_accuracy' => null,
                'backtest_metric' => null,
                'trend_direction' => 'stable',
                'forecast_months' => $forecastMonths,
                'current_unexpired_stock' => $currentStock,
                'recommended_order_qty_by_horizon' => $recommendedByHorizon,
                'recommended_order_qty' => $recommendedByHorizon['6'],
            ];
        }

        return [
            'forecasts' => $forecasts,
            'generated_at' => now()->toIso8601String(),
            'engine_status' => 'fallback',
            'engine_message' => $message,
        ];
    }

    private function standardDeviation(array $values): float
    {
        $mean = array_sum($values) / count($values);
        $variance = array_sum(array_map(
            fn (float $value): float => ($value - $mean) ** 2,
            $values
        )) / count($values);

        return sqrt($variance);
    }
}
