<?php

namespace App\Http\Controllers;

use App\Services\SmsSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SystemSettingsController extends Controller
{
    public function updateSms(Request $request, SmsSettings $settings)
    {
        $data = $request->validate([
            'sms_api_enabled' => ['required', 'boolean'],
            'manual_sms_testing_enabled' => ['required', 'boolean'],
            'daily_sms_limit' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);

        $before = [
            SmsSettings::API_ENABLED => $settings->apiEnabled(),
            SmsSettings::MANUAL_TESTING => $settings->manualTestingEnabled(),
            SmsSettings::DAILY_LIMIT => $settings->dailyLimit(),
        ];
        $after = [
            SmsSettings::API_ENABLED => (bool) $data['sms_api_enabled'],
            SmsSettings::MANUAL_TESTING => (bool) $data['manual_sms_testing_enabled'],
            SmsSettings::DAILY_LIMIT => (int) $data['daily_sms_limit'],
        ];
        $settings->update($after, $request->user());
        Log::info('SMS settings updated.', ['user_id' => $request->user()->id, 'before' => $before, 'after' => $after]);

        return redirect()->route('settings.edit')->with('success', $after[SmsSettings::API_ENABLED]
            ? 'SMS settings saved. Live SMS API is ON: real reminders will be sent and credits used.'
            : 'SMS settings saved. Credit-Saver Simulation Mode is on: no SMS credits will be used.');
    }
}
