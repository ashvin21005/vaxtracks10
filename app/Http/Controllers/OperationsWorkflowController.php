<?php

namespace App\Http\Controllers;

use App\Models\Child;
use App\Models\HealthStation;
use App\Models\ImmunizationRecord;
use App\Models\SmsNotification;
use App\Models\VaccinationSchedule;
use App\Models\Vaccine;
use App\Models\VaccineInventory;
use App\Models\VaccineInventoryBatch;
use App\Services\DemandForecastService;
use App\Services\EpiScheduleService;
use App\Services\SkySmsService;
use App\Services\SmsSettings;
use App\Services\VaccineInventoryService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OperationsWorkflowController extends Controller
{
    public function immunizations(Request $request)
    {
        $recordsQuery = ImmunizationRecord::with(['child.guardian', 'recorder'])->latest('administered_at');
        $this->scopeRecordsToUser($recordsQuery);
        $summaryQuery = clone $recordsQuery;
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $recordsQuery->where(function ($query) use ($search) {
                $query->where('vaccine', 'like', "%{$search}%")
                    ->orWhereHas('child', fn ($children) => $children->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%"));
            });
        }
        $perPage = (int) $request->query('per_page', 15);
        if (! in_array($perPage, [10, 15, 25, 50], true)) {
            $perPage = 15;
        }

        return view('operations.immunizations', [
            'records' => $recordsQuery->paginate($perPage)->withQueryString(),
            'perPage' => $perPage,
            'search' => $search,
            'children' => $this->childrenForCurrentUser()->orderBy('last_name')->get(),
            'vaccines' => $this->vaccineNames(),
            'vaccineIds' => Vaccine::whereIn('name', $this->vaccineNames())->pluck('id', 'name'),
            'summary' => [
                'this_month' => (clone $summaryQuery)->whereMonth('administered_at', now()->month)->whereYear('administered_at', now()->year)->count(),
                'children' => (clone $summaryQuery)->distinct('child_id')->count('child_id'),
                'latest' => (clone $summaryQuery)->max('administered_at'),
            ],
        ]);
    }

    public function createImmunization()
    {
        return redirect()->route('immunizations.index', ['record' => 1]);
    }

    public function storeImmunization(Request $request)
    {
        $data = $request->validate($this->immunizationRules());
        $this->ensureChildIsInScope((int) $data['child_id']);
        $vaccine = Vaccine::where('name', $data['vaccine'])->where('is_active', true)->firstOrFail();

        $child = DB::transaction(function () use ($request, $data, $vaccine) {
            $child = Child::findOrFail($data['child_id']);
            abort_unless($child->health_station_id, 403);
            $validation = app(EpiScheduleService::class)->validationForLiveDose(
                $child,
                $vaccine,
                (int) $data['dose_number'],
                $data['administered_at']
            );
            $record = ImmunizationRecord::create($data + [
                'vaccine_id' => $vaccine->id,
                'recorded_by' => $request->user()->id,
                'validation_status' => $validation['status'],
                'status' => $validation['status'] === 'INVALID' ? 'INVALID' : 'COMPLETED',
            ]);
            $batch = app(VaccineInventoryService::class)->deductDose(
                $child->health_station_id,
                $vaccine,
                $request->user(),
                $record
            );
            if ($batch) {
                $record->update(['batch_number' => $batch->batch_code]);
            }

            return $child;
        });
        app(EpiScheduleService::class)->syncChild($child->fresh());

        return redirect()->route('immunizations.index')->with('success', 'Immunization record saved.');
    }

    public function editImmunization(ImmunizationRecord $record)
    {
        $this->ensureChildIsInScope($record->child_id);
        $vaccines = $this->vaccineNames(false, $record->vaccine);

        return view('operations.record-form', [
            'record' => $record,
            'children' => $this->childrenForCurrentUser()->orderBy('last_name')->get(),
            'vaccines' => $vaccines,
            'vaccineIds' => Vaccine::whereIn('name', $vaccines)->pluck('id', 'name'),
        ]);
    }

    public function updateImmunization(Request $request, ImmunizationRecord $record)
    {
        $this->ensureChildIsInScope($record->child_id);
        $sourceChildId = (int) $record->child_id;
        $data = $request->validate($this->immunizationRules($record));
        $this->ensureChildIsInScope((int) $data['child_id']);
        $vaccine = Vaccine::where('name', $data['vaccine'])->firstOrFail();
        $targetChild = Child::findOrFail($data['child_id']);
        $validation = app(EpiScheduleService::class)->validationForLiveDose(
            $targetChild,
            $vaccine,
            (int) $data['dose_number'],
            $data['administered_at'],
            $record
        );
        DB::transaction(function () use ($record, $data, $vaccine, $targetChild, $request) {
            $oldDose = [(int) $record->child_id, $record->vaccine, (int) $record->dose_number];
            $stockMove = app(VaccineInventoryService::class)->reassignAdministration(
                $record,
                (int) $targetChild->health_station_id,
                $vaccine,
                $request->user()
            );
            if ($stockMove['moved']) {
                $data['batch_number'] = $stockMove['batch']?->batch_code;
            }
            $record->update($data + [
                'vaccine_id' => $vaccine->id,
                'date_precision' => 'DAY',
                'record_type' => 'LIVE',
                'validation_status' => 'VALID',
                'status' => 'COMPLETED',
            ]);

            if ($oldDose !== [(int) $record->child_id, $record->vaccine, (int) $record->dose_number]) {
                VaccinationSchedule::where('child_id', $oldDose[0])
                    ->where('vaccine', $oldDose[1])
                    ->where('dose_number', $oldDose[2])
                    ->update(['status' => 'UPCOMING']);
            }
            VaccinationSchedule::where('child_id', $record->child_id)
                ->where('vaccine', $record->vaccine)
                ->where('dose_number', $record->dose_number)
                ->update(['status' => 'COMPLETED']);
        });
        $record->update([
            'validation_status' => $validation['status'],
            'status' => $validation['status'] === 'INVALID' ? 'INVALID' : 'COMPLETED',
        ]);
        app(EpiScheduleService::class)->syncChild($targetChild->fresh());
        if ($sourceChildId !== $targetChild->id) {
            app(EpiScheduleService::class)->syncChild(Child::findOrFail($sourceChildId));
        }

        return redirect()->route('immunizations.index')->with('success', 'Immunization record updated.');
    }

    public function destroyImmunization(Request $request, ImmunizationRecord $record)
    {
        $this->ensureChildIsInScope($record->child_id);

        $child = $record->child;
        DB::transaction(function () use ($record, $request) {
            app(VaccineInventoryService::class)->reverseAdministration($record, $request->user());
            $record->delete();
        });
        app(EpiScheduleService::class)->syncChild($child);

        return redirect()->route('immunizations.index')->with('success', 'Immunization record deleted.');
    }

    public function schedule(Request $request)
    {
        $query = VaccinationSchedule::with(['child.guardian', 'vaccineDefinition'])
            ->latest('scheduled_date')
            ->orderBy('child_id')
            ->orderBy('vaccine');
        $this->scopeSchedulesToUser($query);
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $vaccine = $request->query('vaccine');
        if ($search !== '') {
            $query->where(function ($schedules) use ($search) {
                $schedules->where('vaccine', 'like', "%{$search}%")
                    ->orWhereHas('child', fn ($children) => $children->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%"));
            });
        }
        if ($vaccine) {
            $query->where('vaccine', $vaccine);
        }
        if ($request->query('date')) {
            $query->whereDate('scheduled_date', $request->query('date'));
        }
        $allSchedules = $query->get();
        $status = match ($status) {
            'UPCOMING' => 'PENDING',
            'DELAYED', 'MISSED' => 'OVERDUE',
            default => $status,
        };
        if (in_array($status, ['PENDING', 'DUE', 'OVERDUE', 'COMPLETED', 'INVALID', 'FOR REVIEW'], true)) {
            $allSchedules = $allSchedules->filter(fn ($schedule) => $schedule->display_status === $status)->values();
        }
        $allVisits = $allSchedules->groupBy(fn ($schedule) => $schedule->child_id.'|'.$schedule->scheduled_date->toDateString())->values();
        $perPage = 15;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $visits = new LengthAwarePaginator(
            $allVisits->forPage($page, $perPage)->values(),
            $allVisits->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('operations.schedule', [
            'visits' => $visits,
            'totalDoses' => $allSchedules->count(),
            'search' => $search,
            'status' => $status,
            'vaccine' => $vaccine,
            'vaccines' => $this->vaccineNames(),
            'children' => $this->childrenForCurrentUser()->orderBy('last_name')->get(),
            'summary' => $this->scheduleSummary(),
        ]);
    }

    public function updateScheduleStatus(Request $request, VaccinationSchedule $schedule)
    {
        $this->ensureChildIsInScope($schedule->child_id);
        $data = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(['UPCOMING', 'MISSED'])],
            'scheduled_date' => ['sometimes', 'required', 'date'],
        ]);
        if ($data === []) {
            throw ValidationException::withMessages(['scheduled_date' => 'Provide a new schedule date or status.']);
        }
        if (isset($data['scheduled_date']) && ! $schedule->generated_by_protocol) {
            $data['due_date'] = $data['scheduled_date'];
        }
        $schedule->update($data);
        if (array_key_exists('scheduled_date', $data)) {
            SmsNotification::where('vaccination_schedule_id', $schedule->id)
                ->where('status', 'PENDING')
                ->update(['scheduled_date' => $data['scheduled_date']]);
        }

        return redirect()->route('schedule.index')->with('success', 'Vaccination schedule updated.');
    }

    public function destroySchedule(Request $request, VaccinationSchedule $schedule)
    {
        $this->ensureChildIsInScope($schedule->child_id);

        DB::transaction(function () use ($schedule) {
            SmsNotification::where('vaccination_schedule_id', $schedule->id)
                ->where('status', 'PENDING')
                ->delete();
            $schedule->delete();
        });

        return redirect()->route('schedule.index')->with('success', 'Scheduled dose removed. Sent reminder history was retained.');
    }

    public function inventory(Request $request, DemandForecastService $forecasts)
    {
        $query = VaccineInventory::with(['healthStation', 'vaccineDefinition'])
            ->withCount(['batches as active_batches_count' => fn ($batches) => $batches
                ->where('remaining_quantity', '>', 0)
                ->where(fn ($expiry) => $expiry->whereNull('expires_at')->orWhereDate('expires_at', '>=', today()))])
            ->withMin(['batches as earliest_expiry' => fn ($batches) => $batches
                ->where('remaining_quantity', '>', 0)
                ->whereNotNull('expires_at')
                ->whereDate('expires_at', '>=', today())], 'expires_at')
            ->orderBy('vaccine');
        $this->scopeInventoryToUser($query, $request->user());

        $allocationPrefill = null;
        if ($request->user()->isCho() && $request->hasAny(['health_station_id', 'vaccine_id', 'quantity', 'doses'])) {
            $request->merge(['quantity' => $request->query('quantity', $request->query('doses'))]);
            $prefill = $request->validate([
                'health_station_id' => ['required', 'integer', Rule::exists('health_stations', 'id')],
                'vaccine_id' => ['required', 'integer', Rule::exists('vaccines', 'id')->where('is_active', true)],
                'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            ]);
            $vaccinePrefill = Vaccine::whereKey($prefill['vaccine_id'])->where('is_active', true)->firstOrFail();
            $allocationPrefill = [
                'health_station_id' => (int) $prefill['health_station_id'],
                'vaccine_name' => $vaccinePrefill->name,
                'quantity' => (int) $prefill['quantity'],
                'batch_number' => $this->suggestBatchCode($vaccinePrefill, (int) $prefill['health_station_id']),
            ];
        }

        $search = trim((string) $request->query('search', ''));
        $vaccine = $request->query('vaccine');
        $station = $request->user()->isCho() ? $request->query('station') : null;
        if ($search !== '') {
            $query->where('vaccine', 'like', "%{$search}%");
        }
        if ($vaccine && $this->vaccineNames()->contains($vaccine)) {
            $query->where('vaccine', $vaccine);
        }
        if ($station !== null && ctype_digit((string) $station)) {
            $query->where('health_station_id', (int) $station);
        }

        $stations = HealthStation::withCount([
            'children as active_children_count' => fn ($children) => $children->where('status', 'ACTIVE'),
        ])->orderBy('name')->get();
        $vaccineCatalog = Vaccine::where('is_active', true)->orderBy('name')->get();
        $thresholds = $this->inventoryThresholds($stations, $vaccineCatalog, $forecasts);
        $stocks = $query->get();
        $expiringCutoff = today()->addDays(60);
        $largestStationPopulation = max(1, (int) $stations->max('active_children_count'));

        foreach ($stocks as $stock) {
            $vaccineDefinition = $stock->vaccineDefinition
                ?? $vaccineCatalog->firstWhere('name', $stock->vaccine);
            $vaccineId = (int) ($vaccineDefinition?->id ?? $stock->vaccine_id ?? 0);
            $pairKey = $this->inventoryPairKey(
                (int) $stock->health_station_id,
                $vaccineId
            );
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
            $earliestExpiryDate = $stock->earliest_expiry !== null
                ? Carbon::parse($stock->earliest_expiry)
                : null;
            $stock->setAttribute('earliest_expiry_date', $earliestExpiryDate);
            $stock->setAttribute('is_expiring_soon', $earliestExpiryDate !== null
                && $earliestExpiryDate->lte($expiringCutoff));
        }

        $summary = [
            'types' => $stocks->count(),
            'low' => $stocks->where('dynamic_stock_status', 'LOW STOCK')->count(),
            'empty' => $stocks->where('dynamic_stock_status', 'OUT OF STOCK')->count(),
            'expiring' => $stocks->where('is_expiring_soon', true)->count(),
        ];
        $status = in_array($request->query('status'), ['all', 'low', 'out', 'expiring'], true)
            ? $request->query('status')
            : 'all';
        $filteredStocks = $stocks->filter(fn (VaccineInventory $stock) => match ($status) {
            'low' => $stock->dynamic_stock_status === 'LOW STOCK',
            'out' => $stock->dynamic_stock_status === 'OUT OF STOCK',
            'expiring' => $stock->is_expiring_soon,
            default => true,
        })->values();
        $perPage = 15;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginatedStocks = new LengthAwarePaginator(
            $filteredStocks->forPage($page, $perPage)->values(),
            $filteredStocks->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        $existingBatchCodes = VaccineInventoryBatch::query()
            ->join('vaccine_inventory', 'vaccine_inventory_batches.vaccine_inventory_id', '=', 'vaccine_inventory.id')
            ->get([
                'vaccine_inventory.health_station_id',
                'vaccine_inventory.vaccine_id',
                'vaccine_inventory_batches.batch_code',
            ])
            ->groupBy(fn ($batch) => $this->inventoryPairKey(
                (int) $batch->health_station_id,
                (int) $batch->vaccine_id
            ))
            ->map(fn ($batches) => $batches->pluck('batch_code')->values());
        $formVaccine = $vaccineCatalog->firstWhere(
            'name',
            old('vaccine', $allocationPrefill['vaccine_name'] ?? null)
        ) ?? $vaccineCatalog->first();
        $formStationId = (int) old(
            'health_station_id',
            $allocationPrefill['health_station_id'] ?? 0
        );
        $formThreshold = $formVaccine
            ? ($thresholds[$this->inventoryPairKey($formStationId, (int) $formVaccine->id)]['threshold'] ?? 20)
            : 20;

        return view('operations.inventory', [
            'stocks' => $paginatedStocks,
            'search' => $search,
            'vaccine' => $vaccine,
            'station' => $station,
            'status' => $status,
            'allocationPrefill' => $allocationPrefill,
            'stations' => $stations,
            'vaccines' => $this->vaccineNames(),
            'vaccineCatalog' => $vaccineCatalog,
            'thresholds' => $thresholds,
            'existingBatchCodes' => $existingBatchCodes,
            'suggestedBatchNumber' => $allocationPrefill['batch_number'] ?? (
                $formVaccine && $formStationId > 0
                    ? $this->suggestBatchCode($formVaccine, $formStationId)
                    : ''
            ),
            'formVaccineId' => $formVaccine?->id,
            'formVaccine' => $formVaccine,
            'formStationId' => $formStationId,
            'formThreshold' => $formThreshold,
            'defaultExpiryDate' => today()->addMonths(9)->toDateString(),
            'summary' => $summary,
        ]);
    }

    public function storeInventory(Request $request)
    {
        abort_unless($request->user()->isCho(), 403);
        $data = $request->validate([
            'vaccine' => ['required', Rule::in($this->vaccineNames()->all())],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'reorder_level' => ['required', 'integer', 'min:0', 'max:100000'],
            'health_station_id' => ['required', 'exists:health_stations,id'],
            'batch_number' => ['required', 'string', 'max:120'],
            'expires_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        $stationId = $data['health_station_id'];
        $vaccine = Vaccine::where('name', $data['vaccine'])->where('is_active', true)->firstOrFail();
        DB::transaction(function () use ($data, $vaccine, $stationId, $request) {
            $stock = VaccineInventory::where('vaccine_id', $vaccine->id)
                ->where('health_station_id', $stationId)
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                $stock = VaccineInventory::create([
                    'health_station_id' => $stationId,
                    'vaccine_id' => $vaccine->id,
                    'vaccine' => $vaccine->name,
                    'quantity' => 0,
                    'reorder_level' => $data['reorder_level'],
                ]);
            }
            app(VaccineInventoryService::class)->receiveStock(
                $stock,
                $data['quantity'],
                $request->user(),
                'CHO inventory replenishment',
                $data['batch_number'],
                $data['expires_at']
            );
        });

        return redirect()->route('inventory.index')->with('success', 'Vaccine stock added or replenished.');
    }

    public function adjustInventory(Request $request, VaccineInventory $stock)
    {
        abort_unless($request->user()->isCho(), 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['add'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'batch_number' => ['nullable', 'string', 'max:120'],
            'expires_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        DB::transaction(function () use ($stock, $data, $request) {
            $locked = VaccineInventory::whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing('vaccineDefinition');
            app(VaccineInventoryService::class)->receiveStock(
                $locked,
                $data['quantity'],
                $request->user(),
                'CHO inventory replenishment',
                $data['batch_number'] ?? $this->suggestBatchCode(
                    $locked->vaccineDefinition,
                    (int) $locked->health_station_id
                ),
                $data['expires_at'] ?? today()->addMonths(9)->toDateString()
            );
        });

        return redirect()->route('inventory.index')->with('success', 'Vaccine stock replenished.');
    }

    public function sms(Request $request, SmsSettings $smsSettings)
    {
        $query = SmsNotification::with(['child.guardian', 'child.healthStation', 'schedule'])
            ->orderBy('scheduled_date', 'asc')
            ->orderBy('id');
        $this->scopeSmsToUser($query);
        $search = trim((string) $request->query('search', ''));
        $status = strtoupper(trim((string) $request->query('status', '')));
        $status = in_array($status, ['PENDING', 'SENT', 'FAILED'], true) ? $status : '';
        $reminder = (string) $request->query('reminder', '');
        $reminder = in_array($reminder, ['7', '3', '1'], true) ? (int) $reminder : null;
        if ($search !== '') {
            $query->where(function ($notifications) use ($search) {
                $notifications->whereHas('child', fn ($children) => $children->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('baby_book_id', 'like', "%{$search}%"))
                    ->orWhereHas('child.guardian', fn ($guardians) => $guardians->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('contact_number', 'like', "%{$search}%"))
                    ->orWhereHas('schedule', fn ($schedules) => $schedules->where('vaccine', 'like', "%{$search}%"));
            });
        }
        $notifications = $query->get();
        $statusCounts = $notifications->countBy(fn (SmsNotification $notification) => strtolower($notification->status));
        $groupedReminders = $notifications
            ->groupBy(fn (SmsNotification $notification) => $this->smsGroupKey($notification))
            ->map(function ($reminders, $key) {
                $orderedReminders = $reminders->sort(function (SmsNotification $first, SmsNotification $second) {
                    return ((int) $second->reminder_days <=> (int) $first->reminder_days)
                        ?: ($first->id <=> $second->id);
                })->values();
                $firstReminder = $orderedReminders->first();
                $scheduledDate = $reminders
                    ->sortBy(fn (SmsNotification $notification) => $notification->scheduled_date->timestamp)
                    ->first()
                    ->scheduled_date;

                return (object) [
                    'key' => $key,
                    'reminders' => $orderedReminders,
                    'child' => $firstReminder->child,
                    'schedule' => $firstReminder->schedule,
                    'scheduled_date' => $scheduledDate,
                    'next_notification' => $this->nextPendingSmsNotification($orderedReminders),
                    'next_send_notification' => $this->nextSendableSmsNotification($orderedReminders),
                ];
            })
            ->sortBy(fn ($group) => $group->scheduled_date->timestamp)
            ->values();

        $requestedTab = (string) $request->query('tab', 'due_soon');
        $tab = in_array($requestedTab, ['due_soon', 'all', 'sent', 'failed'], true)
            ? $requestedTab
            : 'due_soon';
        $dueSoonLimit = today()->addDays(7);
        $filteredReminders = $groupedReminders->filter(function ($group) use ($tab, $dueSoonLimit, $status, $reminder) {
            $matchesCompatibilityFilters = $group->reminders->contains(fn (SmsNotification $notification) => (
                $status === '' || $notification->status === $status
            ) && (
                $reminder === null || (int) $notification->reminder_days === $reminder
            ));

            if (! $matchesCompatibilityFilters) {
                return false;
            }

            return match ($tab) {
                'all' => true,
                'sent' => $group->reminders->isNotEmpty()
                    && $group->reminders->every(fn (SmsNotification $notification) => $notification->status === 'SENT'),
                'failed' => $group->reminders->contains(fn (SmsNotification $notification) => $notification->status === 'FAILED'),
                default => $group->reminders->contains(fn (SmsNotification $notification) => $notification->status === 'PENDING'
                    && $notification->scheduled_date->lte($dueSoonLimit)),
            };
        })->values();
        $perPage = 15;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginatedReminders = new LengthAwarePaginator(
            $filteredReminders->forPage($page, $perPage)->values(),
            $filteredReminders->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('operations.sms', [
            'groupedReminders' => $paginatedReminders,
            'search' => $search,
            'tab' => $tab,
            'status' => $status,
            'reminder' => $reminder,
            'summary' => [
                'sent' => $statusCounts->get('sent', 0),
                'pending' => $statusCounts->get('pending', 0),
                'failed' => $statusCounts->get('failed', 0),
            ],
            'smsSimulated' => ! $smsSettings->apiEnabled(),
            'manualSmsControls' => $smsSettings->manualTestingEnabled(),
            'dailySmsLimit' => $smsSettings->dailyLimit(),
            'smsSentToday' => $smsSettings->sendsToday(),
            'dailyReminderTime' => Carbon::createFromFormat('H:i', (string) config('services.skysms.daily_reminder_time', '08:00'))->format('g:i A'),
        ]);
    }

    public function updateSmsStatus(Request $request, SmsNotification $notification)
    {
        $this->ensureManualSmsControlsEnabled();
        $this->ensureChildIsInScope($notification->child_id);
        $data = $request->validate(['status' => ['required', Rule::in(['SENT', 'PENDING', 'FAILED'])]]);
        $notification->update([
            'status' => $data['status'],
            'sent_at' => $data['status'] === 'SENT' ? now() : null,
            'failure_reason' => $data['status'] === 'FAILED'
                ? ($notification->failure_reason ?: 'Manually marked failed without sending an SMS.')
                : null,
        ]);
        $message = 'Reminder status updated without sending an SMS.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'notification' => $notification->fresh(),
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function sendSms(Request $request, SmsNotification $notification, SkySmsService $skySms)
    {
        $this->ensureManualSmsControlsEnabled();
        $this->ensureChildIsInScope($notification->child_id);
        $notification = $skySms->sendNotification($notification);
        $message = $notification->status === 'SENT'
            ? 'SMS reminder sent.'
            : ($notification->failure_reason ?: 'SMS reminder could not be sent.');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'notification' => $notification,
            ]);
        }

        if ($notification->status === 'SENT') {
            return redirect()->back()->with('success', $message);
        }

        return redirect()->back()->withErrors(['sms' => $message]);
    }

    public function resendSms(Request $request, SmsNotification $notification, SkySmsService $skySms)
    {
        $this->ensureManualSmsControlsEnabled();
        $this->ensureChildIsInScope($notification->child_id);
        $notification = $skySms->resendNotification($notification);
        $message = $notification->status === 'SENT'
            ? 'SMS reminder resent.'
            : ($notification->failure_reason ?: 'SMS reminder could not be resent.');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'notification' => $notification,
            ]);
        }

        if ($notification->status === 'SENT') {
            return redirect()->back()->with('success', $message);
        }

        return redirect()->back()->withErrors(['sms' => $message]);
    }

    public function bulkSendSms(Request $request, SkySmsService $skySms)
    {
        $this->ensureManualSmsControlsEnabled();
        $data = $request->validate([
            'notification_ids' => ['required', 'array', 'min:1', 'max:15'],
            'notification_ids.*' => ['required', 'integer', 'distinct', 'exists:sms_notifications,id'],
        ]);
        $query = SmsNotification::query()
            ->with(['child.guardian', 'child.healthStation', 'schedule'])
            ->whereIn('id', $data['notification_ids']);
        $this->scopeSmsToUser($query);
        $notifications = $query->get();
        abort_unless($notifications->count() === count($data['notification_ids']), 403);

        $results = $notifications->map(fn (SmsNotification $notification) => $skySms->sendNotification($notification));
        $sentCount = $results->where('status', 'SENT')->count();
        $failedCount = $results->where('status', 'FAILED')->count();
        $message = "{$sentCount} SMS sent; {$failedCount} failed.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'sent' => $sentCount,
                'failed' => $failedCount,
                'notifications' => $results->map(
                    fn (SmsNotification $notification) => $notification->only(['id', 'reminder_days', 'status', 'failure_reason'])
                ),
            ]);
        }

        if ($failedCount > 0) {
            return redirect()->back()->withErrors(['sms' => $message]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function bulkUpdateSmsStatus(Request $request)
    {
        $this->ensureManualSmsControlsEnabled();
        $data = $request->validate([
            'notification_ids' => ['required', 'array', 'min:1', 'max:15'],
            'notification_ids.*' => ['required', 'integer', 'distinct', 'exists:sms_notifications,id'],
        ]);

        $updatedNotifications = DB::transaction(function () use ($data) {
            $selectedQuery = SmsNotification::query()->whereIn('id', $data['notification_ids']);
            $this->scopeSmsToUser($selectedQuery);
            $selectedNotifications = $selectedQuery->lockForUpdate()->get();
            abort_unless($selectedNotifications->count() === count($data['notification_ids']), 403);

            $selectedGroups = $selectedNotifications
                ->unique(fn (SmsNotification $notification) => $this->smsGroupKey($notification))
                ->values();
            $pendingQuery = SmsNotification::query()
                ->where('status', 'PENDING')
                ->where(function ($query) use ($selectedGroups) {
                    foreach ($selectedGroups as $group) {
                        $query->orWhere(function ($groupQuery) use ($group) {
                            if ($group->vaccination_schedule_id !== null) {
                                $groupQuery->where('vaccination_schedule_id', $group->vaccination_schedule_id);
                            } else {
                                $groupQuery->whereNull('vaccination_schedule_id')
                                    ->where('child_id', $group->child_id)
                                    ->whereDate('scheduled_date', $group->scheduled_date->toDateString());
                            }
                        });
                    }
                });
            $this->scopeSmsToUser($pendingQuery);
            $pendingByGroup = $pendingQuery->lockForUpdate()
                ->get()
                ->groupBy(fn (SmsNotification $notification) => $this->smsGroupKey($notification));
            $nextNotifications = $selectedGroups->map(fn (SmsNotification $group) => $this->nextPendingSmsNotification(
                $pendingByGroup->get($this->smsGroupKey($group), collect())
            ))->filter()->values();

            if ($nextNotifications->isEmpty()) {
                throw ValidationException::withMessages([
                    'notification_ids' => 'The selected rows have no pending reminders.',
                ]);
            }

            $sentAt = now();

            return $nextNotifications->map(function (SmsNotification $notification) use ($sentAt) {
                $notification->update(['status' => 'SENT', 'sent_at' => $sentAt]);

                return $notification->fresh();
            })->values();
        });
        $message = $updatedNotifications->count().' pending reminder(s) marked as sent.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'notifications' => $updatedNotifications->map(
                    fn (SmsNotification $notification) => $notification->only(['id', 'reminder_days', 'status'])
                ),
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    private function ensureManualSmsControlsEnabled(): void
    {
        abort_unless(
            app(SmsSettings::class)->manualTestingEnabled(),
            403,
            'Manual SMS controls are turned off. Reminders are sent automatically; ask your CHO administrator to enable manual controls in Settings.'
        );
    }

    private function smsGroupKey(SmsNotification $notification): string
    {
        if ($notification->vaccination_schedule_id !== null) {
            return 'schedule:'.$notification->vaccination_schedule_id;
        }

        return $notification->child_id.'|'.$notification->scheduled_date->toDateString();
    }

    private function nextPendingSmsNotification($notifications): ?SmsNotification
    {
        return $notifications
            ->filter(fn (SmsNotification $notification) => $notification->status === 'PENDING')
            ->sort(function (SmsNotification $first, SmsNotification $second) {
                return ((int) $second->reminder_days <=> (int) $first->reminder_days)
                    ?: ($first->id <=> $second->id);
            })
            ->first();
    }

    private function nextSendableSmsNotification($notifications): ?SmsNotification
    {
        return $notifications
            ->filter(fn (SmsNotification $notification) => in_array($notification->status, ['PENDING', 'FAILED'], true))
            ->sort(function (SmsNotification $first, SmsNotification $second) {
                return ((int) $second->reminder_days <=> (int) $first->reminder_days)
                    ?: ($first->id <=> $second->id);
            })
            ->first();
    }

    private function inventoryThresholds($stations, $vaccines, DemandForecastService $forecasts): array
    {
        $forecastByPair = [];
        if (Cache::has('demand-forecast.v1')) {
            $forecastByPair = collect($forecasts->forecasts(['horizon' => 1])['forecasts'])
                ->keyBy(fn (array $row) => $this->inventoryPairKey(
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
                $key = $this->inventoryPairKey((int) $station->id, (int) $vaccine->id);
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

    private function suggestBatchCode(Vaccine $vaccine, int $stationId): string
    {
        $vaccineCode = strtoupper(preg_replace('/[^A-Z0-9]+/i', '_', $vaccine->epi_code ?: $vaccine->name) ?? 'VACCINE');
        $baseCode = sprintf('CHO-TAC-%sQ%d-%s-%d', now()->format('Y'), now()->quarter, trim($vaccineCode, '_'), $stationId);
        $candidate = $baseCode;
        $suffix = 2;

        while (VaccineInventoryBatch::query()
            ->where('batch_code', $candidate)
            ->whereHas('inventory', fn ($inventory) => $inventory
                ->where('health_station_id', $stationId)
                ->where('vaccine_id', $vaccine->id))
            ->exists()) {
            $candidate = $baseCode.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    private function inventoryPairKey(int $stationId, int $vaccineId): string
    {
        return $stationId.':'.$vaccineId;
    }

    private function immunizationRules(?ImmunizationRecord $record = null): array
    {
        $uniqueDose = Rule::unique('immunization_records', 'dose_number')
            ->where(fn ($query) => $query->where('child_id', request('child_id'))->where('vaccine', request('vaccine')));
        if ($record) {
            $uniqueDose->ignore($record->id);
        }

        return [
            'child_id' => ['required', 'exists:children,id'],
            'vaccine' => ['required', Rule::in($this->vaccineNames(false, $record?->vaccine)->all())],
            'dose_number' => ['required', 'integer', 'min:1', 'max:10', $uniqueDose],
            'administered_at' => ['required', 'date', 'before_or_equal:today'],
        ];
    }

    private function childrenForCurrentUser()
    {
        $query = Child::query();
        if (auth()->user()->isBhw()) {
            $query->where('health_station_id', auth()->user()->health_station_id);
        }

        return $query;
    }

    private function ensureChildIsInScope(int $childId): void
    {
        abort_unless($this->childrenForCurrentUser()->whereKey($childId)->exists(), 403);
    }

    private function scopeRecordsToUser($query): void
    {
        if (auth()->user()->isBhw()) {
            $query->whereHas('child', fn ($children) => $children->where('health_station_id', auth()->user()->health_station_id));
        }
    }

    private function scopeSchedulesToUser($query): void
    {
        if (auth()->user()->isBhw()) {
            $query->whereHas('child', fn ($children) => $children->where('health_station_id', auth()->user()->health_station_id));
        }
    }

    private function scopeSmsToUser($query): void
    {
        if (auth()->user()->isBhw()) {
            $query->whereHas('child', fn ($children) => $children->where('health_station_id', auth()->user()->health_station_id));
        }
    }

    private function scopeInventoryToUser($query, $user): void
    {
        if ($user->isBhw()) {
            $query->where('health_station_id', $user->health_station_id ?: -1);
        }
    }

    private function scheduleSummary(): array
    {
        $query = VaccinationSchedule::query();
        $this->scopeSchedulesToUser($query);
        $statuses = $query->with('vaccineDefinition')->get()->countBy(fn ($schedule) => $schedule->display_status);

        return [
            'pending' => $statuses->get('PENDING', 0),
            'due' => $statuses->get('DUE', 0),
            'overdue' => $statuses->get('OVERDUE', 0),
        ];
    }

    private function vaccineNames(bool $includeInactive = false, ?string $currentName = null)
    {
        $query = Vaccine::query()->orderBy('name');
        if (! $includeInactive) {
            $query->where('is_active', true);
        }
        $names = $query->pluck('name');

        if ($currentName && ! $names->contains($currentName)) {
            $names->push($currentName);
        }

        return $names;
    }
}
