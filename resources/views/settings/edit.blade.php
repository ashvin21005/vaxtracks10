@extends('layouts.app')
@section('title', 'Account Settings')
@section('content')
    <div class="page-header"><div><p class="eyebrow">Your account</p><h1 class="page-title">Account Settings</h1><p class="page-subtitle">Update your contact and sign-in details.</p></div></div>
    <section class="panel record-form-panel"><form method="POST" action="{{ route('settings.update') }}">@csrf @method('PUT')<div class="record-form-grid">
        <label>Name<input name="name" value="{{ old('name', auth()->user()->name) }}" required>@error('name')<small class="field-error">{{ $message }}</small>@enderror</label>
        <label>Username<input name="username" value="{{ old('username', auth()->user()->username) }}" required>@error('username')<small class="field-error">{{ $message }}</small>@enderror</label>
        <label>Email<input type="email" name="email" value="{{ old('email', auth()->user()->email) }}" required>@error('email')<small class="field-error">{{ $message }}</small>@enderror</label>
        <label>Role<input value="{{ auth()->user()->role }}" disabled></label>
        <label>Health station<input value="{{ auth()->user()->healthStation?->name ?? 'City Health Office' }}" disabled></label>
    </div><div class="form-actions"><button class="btn btn-primary" type="submit">Save account</button></div></form></section>

    <section class="panel record-form-panel sms-settings-panel" aria-labelledby="sms-settings-title">
        <div class="sms-settings-panel__header">
            <div>
                <h2 class="panel-title" id="sms-settings-title">SMS Reminder Settings</h2>
                <p class="page-subtitle">Automated 7-, 3- and 1-day reminders run daily at {{ $dailyReminderTime }}.
                    Live SMS sent today: <strong>{{ $smsSentToday }} of {{ $dailySmsLimit }}</strong>.</p>
            </div>
            <span class="status-pill status-{{ $smsApiEnabled ? 'good' : 'neutral' }}">{{ $smsApiEnabled ? 'Live SMS API: ON' : 'Simulation Mode' }}</span>
        </div>

        @if (auth()->user()->isCho())
            <form method="POST" action="{{ route('cho.settings.sms.update') }}" data-sms-settings-form
                data-api-initially-on="{{ $smsApiEnabled ? 'true' : 'false' }}">
                @csrf @method('PUT')
                <div class="vt-setting-row">
                    <div class="vt-setting-row__text">
                        <label for="sms_api_enabled"><strong>Live SMS API Gateway</strong></label>
                        <p>When ON, real SMS reminders are sent to guardians and API credits are deducted. When OFF, reminders run in Credit-Saver Simulation Mode (0 credits used).</p>
                        <label class="vt-setting-inline" for="daily_sms_limit">Daily SMS Credit Limit
                            <input id="daily_sms_limit" type="number" name="daily_sms_limit" min="0" max="10000" step="1"
                                value="{{ old('daily_sms_limit', $dailySmsLimit) }}" required>
                            <span>messages/day</span>
                        </label>
                        @error('daily_sms_limit')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <input type="hidden" name="sms_api_enabled" value="0">
                    <label class="vt-switch">
                        <input id="sms_api_enabled" type="checkbox" name="sms_api_enabled" value="1" role="switch"
                            data-sms-api-switch @checked(old('sms_api_enabled', $smsApiEnabled))>
                        <span class="vt-switch__track" aria-hidden="true"></span>
                    </label>
                </div>
                <div class="vt-setting-row">
                    <div class="vt-setting-row__text">
                        <label for="manual_sms_testing_enabled"><strong>Manual SMS Reminder Controls (Testing Mode)</strong></label>
                        <p>When OFF, manual send/override buttons are hidden in the BHW Monitoring section because reminders run automatically at {{ $dailyReminderTime }}. Turn ON only for testing or manual overrides.</p>
                    </div>
                    <input type="hidden" name="manual_sms_testing_enabled" value="0">
                    <label class="vt-switch">
                        <input id="manual_sms_testing_enabled" type="checkbox" name="manual_sms_testing_enabled" value="1" role="switch"
                            @checked(old('manual_sms_testing_enabled', $manualSmsControls))>
                        <span class="vt-switch__track" aria-hidden="true"></span>
                    </label>
                </div>
                <div class="form-actions"><button class="btn btn-primary" type="submit">Save SMS settings</button></div>
            </form>
        @else
            <dl class="vt-setting-summary">
                <div><dt>Live SMS API Gateway</dt><dd>{{ $smsApiEnabled ? 'ON: real SMS reminders are sent' : 'OFF: Credit-Saver Simulation Mode (0 credits used)' }}</dd></div>
                <div><dt>Manual SMS Reminder Controls</dt><dd>{{ $manualSmsControls ? 'ON: send and override tools are shown in SMS Monitoring' : 'OFF: SMS Monitoring shows the delivery log only; reminders are handled automatically' }}</dd></div>
                <div><dt>Daily SMS Credit Limit</dt><dd>{{ $dailySmsLimit }} messages/day</dd></div>
            </dl>
            <p class="form-preview-note">Only CHO administrators can change these settings.</p>
        @endif
    </section>
    <script src="@versionedAsset('js/settings-sms.js')" defer></script>
@endsection
