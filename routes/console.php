<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('forecast:generate')
    ->weeklyOn(1, '02:00')
    ->withoutOverlapping();

// Automated daily SMS reminders (time shown to BHWs on SMS Monitoring).
Schedule::command('sms:send-due')
    ->dailyAt(config('services.skysms.daily_reminder_time', '08:00'))
    ->timezone('Asia/Manila')
    ->withoutOverlapping();
