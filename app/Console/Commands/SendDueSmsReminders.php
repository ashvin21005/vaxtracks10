<?php

namespace App\Console\Commands;

use App\Models\SmsNotification;
use App\Services\SkySmsService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Daily automated reminders: sends each 7d / 3d / 1d stage on its own day
 * (scheduled vaccination date minus the stage's days) for doses that are still pending.
 * Stages whose day has already passed are left PENDING for BHWs to handle in SMS Monitoring,
 * so a guardian never receives several catch-up texts at once.
 * With SMS_SIMULATE=true the reminders are recorded as sent without calling the gateway.
 */
class SendDueSmsReminders extends Command
{
    protected $signature = 'sms:send-due {--date= : Run as if today were this date (YYYY-MM-DD)}';

    protected $description = 'Send the 7-, 3- and 1-day SMS reminders that fall due today';

    public function handle(SkySmsService $sms): int
    {
        $today = $this->option('date') ? Carbon::parse((string) $this->option('date'))->startOfDay() : today();

        $due = SmsNotification::query()
            ->where('status', 'PENDING')
            ->whereIn('reminder_days', [7, 3, 1])
            ->whereHas('schedule', fn ($schedules) => $schedules
                ->where('status', 'UPCOMING')
                ->where('review_required', false))
            ->whereHas('child')
            ->with(['child.guardian', 'child.healthStation', 'schedule'])
            ->get()
            ->filter(fn (SmsNotification $reminder) => $reminder->scheduled_date
                ->copy()->subDays((int) $reminder->reminder_days)->isSameDay($today));

        $results = $due->map(fn (SmsNotification $reminder) => $sms->sendNotification($reminder));
        $mode = $sms->isSimulating() ? ' (SMS_SIMULATE on: recorded without texting)' : '';

        $this->info(sprintf(
            '%s: %d due, %d sent, %d failed%s.',
            $today->toDateString(),
            $due->count(),
            $results->where('status', 'SENT')->count(),
            $results->where('status', 'FAILED')->count(),
            $mode
        ));

        return self::SUCCESS;
    }
}
