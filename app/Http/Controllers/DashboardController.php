<?php

namespace App\Http\Controllers;

use App\Models\Child;
use App\Models\ImmunizationRecord;
use App\Models\SmsNotification;
use App\Models\VaccinationSchedule;
use App\Services\ChoDashboardService;
use App\Services\InventoryThresholdService;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function redirect()
    {
        return redirect()->route(Auth::user()->isCho() ? 'cho.dashboard' : 'bhw.dashboard');
    }

    public function index(InventoryThresholdService $inventoryThresholds)
    {
        $user = Auth::user();
        $childrenQuery = Child::query();
        $scheduleQuery = VaccinationSchedule::query();
        $recordQuery = ImmunizationRecord::query();

        if ($user->isBhw()) {
            $stationId = $user->health_station_id ?: -1;
            $childrenQuery->where('health_station_id', $stationId);
            $scheduleQuery->whereHas('child', fn ($children) => $children->where('health_station_id', $stationId));
            $recordQuery->whereHas('child', fn ($children) => $children->where('health_station_id', $stationId));
        }

        $schedules = (clone $scheduleQuery)->with(['child', 'vaccineDefinition'])->get();
        $pendingSchedules = $schedules->filter(fn ($schedule) => $schedule->display_status === 'PENDING');
        $dueSchedules = $schedules->filter(fn ($schedule) => $schedule->display_status === 'DUE');
        $overdueSchedules = $schedules->filter(fn ($schedule) => $schedule->display_status === 'OVERDUE');
        $invalidSchedules = $schedules->filter(fn ($schedule) => $schedule->display_status === 'INVALID');
        $stats = [
            'total_registered' => (clone $childrenQuery)->count(),
            'upcoming' => $pendingSchedules->count(),
            'delayed' => $dueSchedules->count(),
            'missed' => $overdueSchedules->count(),
            'invalid' => $invalidSchedules->count(),
        ];

        $upcomingVaccinations = $pendingSchedules->sortBy('due_date')->take(6)->values();
        $recentRecords = (clone $recordQuery)->with('child')->latest('administered_at')->limit(8)->get();
        $notifications = [
            'delayed' => $stats['delayed'],
            'missed' => $stats['missed'],
            'reminders' => SmsNotification::query()
                ->when($user->isBhw(), fn ($query) => $query->whereHas('child', fn ($children) => $children->where('health_station_id', $user->health_station_id ?: -1)))
                ->where('status', 'PENDING')->count(),
        ];

        // Station stock, with the same forecast-based low-stock rule as the Vaccine Inventory page.
        $station = $user->healthStation;
        $stationStock = $station
            ? $inventoryThresholds->classifiedStock()
                ->where('health_station_id', $station->id)
                ->sortBy(fn ($stock) => [
                    ['OUT OF STOCK' => 0, 'LOW STOCK' => 1][$stock->dynamic_stock_status] ?? 2,
                    $stock->vaccine,
                ])
                ->values()
            : collect();

        return view('dashboard.index', compact(
            'stats',
            'upcomingVaccinations',
            'recentRecords',
            'notifications',
            'station',
            'stationStock'
        ));
    }

    public function choDashboard(ChoDashboardService $dashboard)
    {
        $summary = $dashboard->summary();
        $stats = $summary['stats'];

        return view('cho.dashboard', $summary + [
            'notifications' => [
                'delayed' => $stats['delayed'],
                'missed' => $stats['missed'],
                'low_stock' => $stats['low_stock'],
            ],
            'coverageTarget' => ChoDashboardService::COVERAGE_TARGET,
        ]);
    }

    public function exportChoSummary(ChoDashboardService $dashboard)
    {
        $summary = $dashboard->summary();
        $stats = $summary['stats'];
        $csv = fn (?string $value) => preg_match('/^[=+\-@\t\r]/', (string) $value) ? "'".$value : $value;

        return response()->streamDownload(function () use ($summary, $stats, $csv) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['VaxTrack CHO Administrative Summary']);
            fputcsv($out, ['City Health Office - Tacloban City', 'DOH National Immunization Program (NIP)', 'Reporting date: '.now()->format('M d, Y')]);
            fputcsv($out, []);
            fputcsv($out, ['Indicator', 'Value']);
            foreach ([
                'Registered children' => $stats['children'],
                'Health stations' => $stats['stations'],
                'Barangays served' => $stats['barangays'],
                'Active BHW accounts' => $stats['bhws'],
                'Pending vaccinations' => $stats['upcoming'],
                'Due vaccinations' => $stats['delayed'],
                'Overdue vaccinations' => $stats['missed'],
                'Low-stock inventory entries' => $stats['low_stock'],
                'Critical shortage alerts (next 3 months)' => $summary['criticalShortages'] ?? 'Forecast not generated',
            ] as $label => $value) {
                fputcsv($out, [$label, $value]);
            }
            fputcsv($out, []);
            fputcsv($out, ['NIP antigen', 'Doses due to date', 'Completed', 'Completion rate (%)', 'DOH target (%)']);
            foreach ($summary['antigenCoverage'] as $row) {
                fputcsv($out, [$row['name'], $row['due'], $row['completed'], $row['rate'] ?? '', ChoDashboardService::COVERAGE_TARGET]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Month', 'Scheduled doses', 'ML projected demand']);
            foreach ($summary['outlook'] as $row) {
                fputcsv($out, [$row['label'], $row['scheduled'], $row['projected'] ?? '']);
            }
            fputcsv($out, []);
            fputcsv($out, ['Low-stock health station', 'Barangays', 'Low-stock items']);
            foreach ($summary['lowStockStations'] as $station) {
                fputcsv($out, [$csv($station->name), $csv($station->barangay_label), $station->low_stock_count]);
            }
            fclose($out);
        }, 'vaxtrack-cho-summary-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
