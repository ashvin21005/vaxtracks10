<?php

namespace App\Console\Commands;

use App\Models\Child;
use App\Models\ImmunizationRecord;
use App\Models\SmsNotification;
use App\Models\User;
use App\Models\VaccinationSchedule;
use App\Services\EpiScheduleService;
use App\Services\ImmunizationRecordingService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * For every pending schedule on or before the cutoff, across all health stations:
 *  1. marks its 7d / 3d / 1d SMS reminders SENT without calling any gateway (0 API credits), then
 *  2. runs the BHW "Confirm vaccinated" workflow (immunization record + FEFO stock deduction + schedule sync).
 * Schedules after the cutoff are left as they are. Safe to run more than once.
 */
class CompleteCutoffSchedulesAndSms extends Command
{
    protected $signature = 'schedule:complete-cutoff
        {--cutoff=2026-12-03 : Last scheduled date (inclusive) to complete}
        {--dry-run : Show what would change without writing anything}';

    protected $description = 'Mark 7d/3d/1d reminders sent and confirm vaccinated for pending schedules on or before the cutoff';

    private const NOTE = 'Overwritten to sent (cutoff <= %s, 0 API credits used)';

    /** @var array<string, int> */
    private array $stats = [
        'confirmed' => 0,
        'records_created' => 0,
        'records_existing' => 0,
        'doses_deducted' => 0,
        'recorded_without_stock' => 0,
        'sms_7' => 0,
        'sms_3' => 0,
        'sms_1' => 0,
        'skipped' => 0,
    ];

    public function handle(EpiScheduleService $schedules, ImmunizationRecordingService $recorder): int
    {
        $this->stats = array_map(fn () => 0, $this->stats);
        $cutoff = Carbon::parse((string) $this->option('cutoff'))->toDateString();
        $dryRun = (bool) $this->option('dry-run');

        $this->info(($dryRun ? '[DRY RUN] ' : '')."Completing pending schedules with scheduled_date <= {$cutoff} across all health stations.");
        if (! $dryRun && ! config('services.skysms.simulate')) {
            $this->warn('SMS_SIMULATE is off. This command never calls the SMS gateway either way; it only updates reminder records.');
        }

        $childIds = $this->eligible($cutoff)->distinct()->pluck('vaccination_schedules.child_id');
        $stationCount = Child::whereIn('id', $childIds)->distinct()->count('health_station_id');
        $this->line("Found {$this->eligible($cutoff)->count()} pending schedules for {$childIds->count()} children at {$stationCount} health stations.");

        if ($dryRun) {
            $this->summary($cutoff, $this->eligible($cutoff)->count());

            return self::SUCCESS;
        }

        $recorders = $this->recordersByStation();
        $bar = $this->output->createProgressBar($childIds->count());

        foreach ($childIds as $childId) {
            // Confirm one dose at a time in schedule order, re-syncing after each, exactly as a BHW
            // clicking "Confirm vaccinated" would: a confirmed dose can move the next dose's date.
            for ($guard = 0; $guard < 40; $guard++) {
                $schedule = $this->eligible($cutoff)
                    ->where('vaccination_schedules.child_id', $childId)
                    ->orderBy('vaccination_schedules.scheduled_date')
                    ->orderBy('vaccination_schedules.dose_number')
                    ->orderBy('vaccination_schedules.id')
                    ->select('vaccination_schedules.*')
                    ->with(['child', 'vaccineDefinition'])
                    ->first();
                if (! $schedule) {
                    break;
                }

                try {
                    $this->completeSchedule($schedule, $cutoff, $recorders, $recorder, $schedules);
                } catch (Throwable $exception) {
                    $this->stats['skipped']++;
                    Log::warning('schedule:complete-cutoff skipped a schedule.', [
                        'vaccination_schedule_id' => $schedule->id,
                        'exception' => $exception->getMessage(),
                    ]);
                    $this->newLine();
                    $this->warn("Skipped schedule #{$schedule->id}: {$exception->getMessage()}");
                    break;
                }
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine(2);

        // Reminders still PENDING on any other schedule on or before the cutoff (e.g. completed earlier).
        $this->markPendingRemindersSent($cutoff);

        $this->summary($cutoff, $this->eligible($cutoff)->count());

        return self::SUCCESS;
    }

    private function completeSchedule(
        VaccinationSchedule $schedule,
        string $cutoff,
        array $recorders,
        ImmunizationRecordingService $recorder,
        EpiScheduleService $schedules
    ): void {
        $child = $schedule->child;
        $vaccine = $schedule->vaccineDefinition;
        $user = $recorders[$child->health_station_id] ?? $recorders['fallback'] ?? null;
        if (! $vaccine || ! $user) {
            throw new \RuntimeException(! $vaccine ? 'Schedule has no vaccine.' : 'No BHW or CHO user is available to record the dose.');
        }
        $administeredAt = $schedule->scheduled_date->toDateString();

        DB::transaction(function () use ($schedule, $cutoff, $child, $vaccine, $user, $administeredAt, $recorder) {
            // 1. SMS stages first: completing a dose deletes its PENDING reminders.
            $this->overwriteStagesToSent($schedule, $cutoff, true);

            // 2. "Confirm vaccinated", unless this dose was already recorded.
            $exists = ImmunizationRecord::query()
                ->where('child_id', $child->id)
                ->where('vaccine_id', $vaccine->id)
                ->where('dose_number', $schedule->dose_number)
                ->exists();
            if ($exists) {
                $this->stats['records_existing']++;

                return;
            }

            $result = $recorder->recordLiveDose($child, $vaccine, (int) $schedule->dose_number, $administeredAt, $user, allowWithoutStock: true);
            $this->stats['records_created']++;
            $this->stats[$result['deducted'] ? 'doses_deducted' : 'recorded_without_stock']++;
        });

        $schedules->syncChild($child->fresh());
        $this->stats['confirmed']++;
    }

    /**
     * Sets the 7d, 3d and 1d reminders of a schedule to SENT. Existing PENDING rows are updated in place,
     * the way "Mark Next Sent" / "Mark Sent (No SMS)" leave them; missing stages are created as SENT when
     * $createMissing is true. SENT and FAILED rows are left untouched.
     */
    private function overwriteStagesToSent(VaccinationSchedule $schedule, string $cutoff, bool $createMissing): void
    {
        $sentAt = $schedule->scheduled_date->copy()->startOfDay();
        if ($sentAt->isFuture()) {
            $sentAt = now();
        }

        foreach ([7, 3, 1] as $days) {
            $reminder = SmsNotification::query()
                ->where('vaccination_schedule_id', $schedule->id)
                ->where('reminder_days', $days)
                ->first();

            if ($reminder && $reminder->status !== 'PENDING') {
                continue;
            }
            if (! $reminder && ! $createMissing) {
                continue;
            }

            $reminder ??= new SmsNotification([
                'vaccination_schedule_id' => $schedule->id,
                'child_id' => $schedule->child_id,
                'reminder_days' => $days,
            ]);
            $reminder->fill([
                'scheduled_date' => $schedule->scheduled_date,
                'status' => 'SENT',
                'sent_at' => $sentAt,
                'failure_reason' => null,
            ])->save();
            $this->stats['sms_'.$days]++;

            Log::info(sprintf(self::NOTE, $cutoff), ['sms_notification_id' => $reminder->id, 'reminder_days' => $days]);
        }
    }

    private function markPendingRemindersSent(string $cutoff): void
    {
        VaccinationSchedule::query()
            ->whereDate('scheduled_date', '<=', $cutoff)
            ->whereHas('child')
            ->whereIn('id', SmsNotification::query()->where('status', 'PENDING')->whereNotNull('vaccination_schedule_id')->select('vaccination_schedule_id'))
            ->get()
            ->each(fn (VaccinationSchedule $schedule) => DB::transaction(fn () => $this->overwriteStagesToSent($schedule, $cutoff, false)));
    }

    /** Pending schedules the "Confirm vaccinated" button is shown for, on or before the cutoff. */
    private function eligible(string $cutoff): Builder
    {
        return VaccinationSchedule::query()
            ->join('children', 'children.id', '=', 'vaccination_schedules.child_id')
            ->whereNull('children.deleted_at')
            ->whereNotNull('children.health_station_id')
            ->where('vaccination_schedules.status', 'UPCOMING')
            ->where('vaccination_schedules.generated_by_protocol', true)
            ->where('vaccination_schedules.review_required', false)
            ->whereNotNull('vaccination_schedules.vaccine_id')
            ->whereDate('vaccination_schedules.scheduled_date', '<=', $cutoff);
    }

    /** @return array<int|string, User> an active BHW per station, plus a CHO admin fallback */
    private function recordersByStation(): array
    {
        $recorders = User::query()
            ->where('role', 'BHW')
            ->where('account_status', 'ACTIVE')
            ->whereNotNull('health_station_id')
            ->orderBy('id')
            ->get()
            ->unique('health_station_id')
            ->keyBy('health_station_id')
            ->all();
        $recorders['fallback'] = User::query()->whereIn('role', ['CHO_ADMIN', 'CHO'])->where('account_status', 'ACTIVE')->orderBy('id')->first();

        return $recorders;
    }

    private function summary(string $cutoff, int $stillPending): void
    {
        $this->table(['Result', 'Count'], [
            ['Schedules confirmed vaccinated', $this->stats['confirmed']],
            ['Immunization records created', $this->stats['records_created']],
            ['  of which deducted from stock (FEFO)', $this->stats['doses_deducted']],
            ['  of which recorded with no stock available', $this->stats['recorded_without_stock']],
            ['Existing records reused (no new record)', $this->stats['records_existing']],
            ['7d SMS stages marked SENT', $this->stats['sms_7']],
            ['3d SMS stages marked SENT', $this->stats['sms_3']],
            ['1d SMS stages marked SENT', $this->stats['sms_1']],
            ['Schedules skipped (see log)', $this->stats['skipped']],
            ["Pending schedules still <= {$cutoff}", $stillPending],
        ]);
        $this->line('SMS gateway calls: 0. Schedules after '.$cutoff.' were not touched by this command.');
    }
}
