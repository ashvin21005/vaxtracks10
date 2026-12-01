<?php

namespace App\Http\Controllers;

use App\Services\SmsSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class AccountSettingsController extends Controller
{
    public function edit(SmsSettings $smsSettings)
    {
        return view('settings.edit', [
            'smsApiEnabled' => $smsSettings->apiEnabled(),
            'manualSmsControls' => $smsSettings->manualTestingEnabled(),
            'dailySmsLimit' => $smsSettings->dailyLimit(),
            'smsSentToday' => $smsSettings->sendsToday(),
            'dailyReminderTime' => Carbon::createFromFormat('H:i', (string) config('services.skysms.daily_reminder_time', '08:00'))->format('g:i A'),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'regex:/^[A-Za-z0-9._-]+$/', 'max:60', Rule::unique('users')->ignore($user->id)],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($user->id)],
        ]);
        $user->update($data);

        return redirect()->route('settings.edit')->with('success', 'Account details updated.');
    }
}
