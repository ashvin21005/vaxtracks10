<?php

namespace App\Services;

use App\Models\Child;
use App\Models\HealthStation;
use App\Models\User;
use App\Models\Vaccine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the CHO Administrative Dashboard and its CSV export.
 * Schedule statuses are aggregated in SQL (grouped by vaccine, status and due date) instead of
 * loading every schedule row, which keeps the page fast and within PHP's memory limit.
 */
class ChoDashboardService
{
    public const COVERAGE_TARGET = 95;

    private const FORECAST_CACHE_KEY = 'demand-forecast.v1';

    public function __construct(
        private readonly DemandForecastService $forecasts,
        private readonly InventoryThresholdService $inventoryThresholds,
    ) {}

    public function summary(): array
    {
        $scheduleGroups = $this->scheduleGroups();
        $statusCounts = $this->statusCounts($scheduleGroups);
        $stationBarangays = HealthStation::with('barangays')->get();
        $forecastCached = Cache::has(self::FORECAST_CACHE_KEY);
        // Same demand-based rule as the Vaccine Inventory page, so the counts match when drilling down.
        $lowStock = $this->inventoryThresholds->classifiedStock()->where('dynamic_stock_status', 'LOW STOCK');
        $lowStockByStation = $lowStock->countBy('health_station_id');

        return [
            'stats' => [
                'children' => Child::count(),
                'stations' => $stationBarangays->count(),
                'active_stations' => $stationBarangays->where('status', 'ACTIVE')->count(),
                'barangays' => $stationBarangays->flatMap(fn ($station) => $station->barangays->isNotEmpty()
                    ? $station->barangays->pluck('official_name')
                    : collect([$station->barangay]))->filter()->unique()->count(),
                'bhws' => User::where('role', 'BHW')->where('account_status', 'ACTIVE')->count(),
                'upcoming' => $statusCounts['PENDING'] ?? 0,
                'delayed' => $statusCounts['DUE'] ?? 0,
                'missed' => $statusCounts['OVERDUE'] ?? 0,
                'low_stock' => $lowStock->count(),
            ],
            'antigenCoverage' => $this->antigenCoverage($scheduleGroups),
            'outlook' => $this->outlook($forecastCached),
            'lowStockStations' => $stationBarangays
                ->filter(fn ($station) => ($lowStockByStation[$station->id] ?? 0) > 0)
                ->each(fn ($station) => $station->setAttribute('low_stock_count', $lowStockByStation[$station->id]))
                ->sortByDesc('low_stock_count')
                ->take(5)
                ->values(),
            'criticalShortages' => $forecastCached
                ? collect($this->forecasts->forecasts(['horizon' => 3])['forecasts'])->where('has_projected_shortage', true)->count()
                : null,
            'forecastCached' => $forecastCached,
        ];
    }

    /** Schedules of non-archived children, counted per vaccine, status and due date. */
    private function scheduleGroups(): Collection
    {
        return DB::table('vaccination_schedules as s')
            ->join('children as c', 'c.id', '=', 's.child_id')
            ->leftJoin('vaccines as v', 'v.id', '=', 's.vaccine_id')
            ->whereNull('c.deleted_at')
            ->selectRaw('s.vaccine_id, v.epi_code, s.status, COALESCE(s.due_date, s.scheduled_date) as due_on, COUNT(*) as total')
            ->groupBy('s.vaccine_id', 'v.epi_code', 's.status', DB::raw('COALESCE(s.due_date, s.scheduled_date)'))
            ->get();
    }

    /** Same rules as VaccinationSchedule::display_status, applied to grouped rows. */
    private function statusCounts(Collection $groups): array
    {
        $today = today();
        $counts = [];
        foreach ($groups as $group) {
            $status = match ($group->status) {
                'REVIEW' => 'FOR REVIEW',
                'COMPLETED', 'INVALID' => $group->status,
                'MISSED' => 'OVERDUE',
                default => null,
            };
            if ($status === null) {
                $due = Carbon::parse($group->due_on);
                $graceDays = (int) config("immunization.epi.{$group->epi_code}.overdue_days", 0);
                $status = $due->gt($today) ? 'PENDING' : ($due->copy()->addDays($graceDays)->gte($today) ? 'DUE' : 'OVERDUE');
            }
            $counts[$status] = ($counts[$status] ?? 0) + (int) $group->total;
        }

        return $counts;
    }

    /**
     * Per NIP antigen: share of doses already due (due date on or before today) that are completed.
     * Doses under clinical review or recorded as invalid are left out of the calculation.
     */
    private function antigenCoverage(Collection $groups): Collection
    {
        $today = today()->toDateString();
        $byVaccine = $groups
            ->filter(fn ($group) => $group->vaccine_id && in_array($group->status, ['COMPLETED', 'UPCOMING', 'MISSED'], true)
                && substr((string) $group->due_on, 0, 10) <= $today)
            ->groupBy('vaccine_id');

        return Vaccine::whereNotNull('epi_code')->where('is_active', true)->get()
            ->sortBy(fn (Vaccine $vaccine) => array_search($vaccine->epi_code, array_keys(config('immunization.epi', [])), true))
            ->map(function (Vaccine $vaccine) use ($byVaccine) {
                $rows = $byVaccine->get($vaccine->id, collect());
                $due = (int) $rows->sum('total');
                $completed = (int) $rows->where('status', 'COMPLETED')->sum('total');

                return [
                    'vaccine_id' => $vaccine->id,
                    'name' => $vaccine->name,
                    'due' => $due,
                    'completed' => $completed,
                    'rate' => $due > 0 ? round($completed / $due * 100, 1) : null,
                ];
            })
            ->values();
    }

    /** Next six forecast months: scheduled doses vs. the ML projection summed across stations. */
    private function outlook(bool $forecastCached): Collection
    {
        $start = now()->startOfMonth()->addMonth();
        $end = $start->copy()->addMonths(5)->endOfMonth();
        $months = collect(range(0, 5))->mapWithKeys(fn ($offset) => [
            $start->copy()->addMonths($offset)->format('Y-m') => ['scheduled' => 0, 'projected' => null],
        ])->all();

        DB::table('vaccination_schedules as s')
            ->join('children as c', 'c.id', '=', 's.child_id')
            ->whereNull('c.deleted_at')
            ->where('s.status', 'UPCOMING')
            ->where('s.review_required', false)
            ->whereBetween('s.scheduled_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('s.scheduled_date as day, COUNT(*) as total')
            ->groupBy('s.scheduled_date')
            ->get()
            ->each(function ($row) use (&$months) {
                $month = substr((string) $row->day, 0, 7);
                if (isset($months[$month])) {
                    $months[$month]['scheduled'] += (int) $row->total;
                }
            });

        if ($forecastCached) {
            foreach (Cache::get(self::FORECAST_CACHE_KEY)['forecasts'] ?? [] as $forecast) {
                foreach ($forecast['forecast_months'] ?? [] as $month) {
                    if (array_key_exists($month['month'], $months)) {
                        $months[$month['month']]['projected'] = ($months[$month['month']]['projected'] ?? 0) + (float) $month['ml_forecast'];
                    }
                }
            }
        }

        return collect($months)->map(fn ($values, $month) => [
            'month' => $month,
            'label' => Carbon::createFromFormat('!Y-m', $month)->format('M Y'),
            'scheduled' => $values['scheduled'],
            'projected' => $values['projected'] === null ? null : (int) round($values['projected']),
        ])->values();
    }
}
