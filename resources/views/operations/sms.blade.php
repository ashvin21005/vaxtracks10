@extends('layouts.app')
@section('title', 'SMS Monitoring')
@section('content')
    @php
        $stageLabels = [7 => '7-Day Advance Reminder', 3 => '3-Day Follow-Up Reminder', 1 => '1-Day Final Reminder'];
        $statusLabels = ['SENT' => 'Sent', 'PENDING' => 'Scheduled', 'FAILED' => 'Undelivered', 'MISSING' => 'Not created'];
        $statusClasses = ['SENT' => 'good', 'PENDING' => 'warning', 'FAILED' => 'danger', 'MISSING' => 'neutral'];
        $nextSendTooltip = 'Sends the next scheduled reminder (7-day, then 3-day, then 1-day) to the guardian by SMS.'
            .($smsSimulated ? ' SMS simulation is on: it is recorded as sent without texting.' : '');
    @endphp
    <div class="page-header operations-heading">
        <div>
            <p class="eyebrow">Guardian outreach</p>
            <h1 class="page-title">SMS Monitoring</h1>
            <p class="page-subtitle">Reminder queue and delivery status for scheduled vaccinations.</p>
            <p class="sms-automation-status" title="Reminders that fall due each day are sent automatically at {{ $dailyReminderTime }}, Philippine time.">
                <span class="sms-automation-status__dot" aria-hidden="true"></span>
                Automated Daily Reminders: <strong>Active ({{ $dailyReminderTime }})</strong>
                @if ($smsSimulated)
                    <span class="sms-automation-status__note">· Live SMS API: OFF (Simulation Mode)</span>
                @else
                    <span class="sms-automation-status__live">· Live SMS API: ON ({{ $smsSentToday }}/{{ $dailySmsLimit }} sent today)</span>
                @endif
                @if ($manualSmsControls)
                    <span class="sms-automation-status__manual">· Manual Testing Controls: ON</span>
                @else
                    <span>· Manual Controls: Hidden (Auto-only)</span>
                @endif
            </p>
        </div>
    </div>
    @if ($errors->has('sms'))
        <div class="alert-error" role="alert">{{ $errors->first('sms') }}</div>
    @endif
    <section class="operations-summary" data-live-region="summary">
        <a class="operations-metric" href="{{ route('sms.index', ['tab' => 'sent', 'search' => $search !== '' ? $search : null, 'status' => 'SENT', 'reminder' => $reminder]) }}" aria-label="Filter reminders: Sent">
            <span>Sent</span><strong data-sms-count="sent">{{ $summary['sent'] }}</strong>
        </a>
        <a class="operations-metric" href="{{ route('sms.index', ['tab' => 'all', 'search' => $search !== '' ? $search : null, 'status' => 'PENDING', 'reminder' => $reminder]) }}" aria-label="Filter reminders: Scheduled">
            <span>Scheduled</span><strong data-sms-count="pending">{{ $summary['pending'] }}</strong>
        </a>
        <a class="operations-metric" href="{{ route('sms.index', ['tab' => 'failed', 'search' => $search !== '' ? $search : null, 'status' => 'FAILED', 'reminder' => $reminder]) }}" aria-label="Filter reminders: Undelivered">
            <span>Undelivered</span><strong data-sms-count="failed">{{ $summary['failed'] }}</strong>
        </a>
    </section>
    <section class="panel operations-panel">
        <div class="sms-queue-header">
            <div class="sms-queue-header__row">
                <div>
                    <h2 class="panel-title">Reminder queue</h2>
                    <span class="operations-count" data-live-region="count">{{ number_format($groupedReminders->total()) }} scheduled doses</span>
                </div>
                <nav class="sms-queue-tabs" aria-label="Reminder workflow" data-live-region="tabs">
                    @foreach (['due_soon' => 'Due Soon — Next 7 Days', 'all' => 'All Scheduled', 'sent' => 'Sent', 'failed' => 'Undelivered'] as $tabName => $label)
                        <a class="btn btn-sm {{ $tab === $tabName ? 'btn-primary' : 'btn-secondary' }}"
                            href="{{ route('sms.index', ['tab' => $tabName, 'search' => $search !== '' ? $search : null, 'status' => $status ?: null, 'reminder' => $reminder]) }}"
                            @if ($tab === $tabName) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            </div>
            <form method="GET" class="sms-queue-search" role="search" data-live-search>
                <input type="hidden" name="tab" value="{{ $tab }}">
                <div class="sms-queue-search__field">
                    <input class="sms-queue-search__input" type="search" name="search" value="{{ $search }}" placeholder="Search child, guardian, or phone..." aria-label="Search SMS reminders" autocomplete="off" data-live-search-input>
                    <span class="sms-queue-search__spinner" aria-hidden="true" hidden data-live-search-spinner></span>
                </div>
                <select class="sms-queue-search__status" name="status" aria-label="Filter SMS status">
                    <option value="">All statuses</option>
                    @foreach (['PENDING', 'SENT', 'FAILED'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ $statusLabels[$option] }}</option>
                    @endforeach
                </select>
                <select class="sms-queue-search__stage" name="reminder" aria-label="Filter reminder stage">
                    <option value="">All stages</option>
                    @foreach ([7, 3, 1] as $days)
                        <option value="{{ $days }}" @selected($reminder === $days)>{{ $stageLabels[$days] }}</option>
                    @endforeach
                </select>
                <button class="sms-queue-search__submit" type="submit">Search</button>
            </form>
        </div>
        @if ($manualSmsControls)
        <div class="operations-toolbar">
            <p class="operations-count" data-sms-feedback role="status" aria-live="polite"></p>
            <form id="sms-bulk-send-form" method="POST" action="{{ route('sms.bulk-send') }}" data-sms-bulk-send-form>
                @csrf
                <button class="btn btn-secondary" type="submit" data-sms-bulk-send-button
                    title="Select rows, then send each one's next scheduled reminder by SMS (up to 15 at a time).">Send Next Reminder</button>
            </form>
        </div>
        @endif
        <div data-live-region="results" aria-live="polite">
        @if ($groupedReminders->count())
            <div class="table-scroll">
                <table class="data-table operations-table sms-table">
                    <thead>
                        <tr>
                            @if ($manualSmsControls)<th scope="col"><span class="sr-only">Select</span></th>@endif
                            <th scope="col">Patient &amp; Guardian</th>
                            <th scope="col">Vaccine &amp; Dose</th>
                            <th scope="col">Scheduled Date</th>
                            <th scope="col">Reminder Stages</th>
                            @if ($manualSmsControls)<th scope="col">Action</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groupedReminders as $group)
                            @php
                                $daysUntil = (int) today()->diffInDays($group->scheduled_date, false);
                                $actionNotification = $group->next_send_notification ?? $group->reminders->first();
                                $stagePayload = collect([7, 3, 1])->map(function ($days) use ($group, $stageLabels) {
                                    $stage = $group->reminders->firstWhere('reminder_days', $days);

                                    return [
                                        'days' => $days,
                                        'label' => $stageLabels[$days],
                                        'id' => $stage?->id,
                                        'status' => $stage?->status ?? 'MISSING',
                                        'reminder_date' => $group->scheduled_date->copy()->subDays($days)->format('M d, Y'),
                                        'sent_at' => $stage?->sent_at?->toIso8601String(),
                                        'failure_reason' => $stage?->failure_reason,
                                        'send_url' => $stage ? route('sms.send', $stage) : null,
                                        'resend_url' => $stage ? route('sms.resend', $stage) : null,
                                        'update_url' => $stage ? route('sms.update', $stage) : null,
                                    ];
                                })->values();
                                $rowPayload = [
                                    'child' => $group->child->full_name,
                                    'baby_book_id' => $group->child->baby_book_id,
                                    'guardian' => $group->child->guardian?->full_name ?? '—',
                                    'phone' => $group->child->guardian?->contact_number ?? '—',
                                    'vaccine' => $group->schedule?->vaccine ?? '—',
                                    'dose' => $group->schedule ? 'Dose '.$group->schedule->dose_number : 'Dose —',
                                    'scheduled_date' => $group->scheduled_date->format('M d, Y'),
                                    'stages' => $stagePayload,
                                ];
                            @endphp
                            <tr data-sms-row="{{ $group->key }}">
                                @if ($manualSmsControls)
                                <td>
                                    <input type="checkbox" name="notification_ids[]" form="sms-bulk-send-form"
                                        value="{{ $group->next_send_notification?->id }}"
                                        aria-label="Select {{ $group->child->full_name }} reminder"
                                        data-sms-bulk-checkbox
                                        @disabled(! $group->next_send_notification)>
                                </td>
                                @endif
                                <td>
                                    <a href="{{ route('patients.show', $group->child) }}">{{ $group->child->full_name }}</a>
                                    <small>{{ $group->child->baby_book_id }}</small>
                                    <div>{{ $group->child->guardian?->full_name ?? '—' }}</div>
                                    <small>{{ $group->child->guardian?->contact_number ?? '—' }}</small>
                                </td>
                                <td>
                                    <strong>{{ $group->schedule?->vaccine ?? '—' }}</strong>
                                    <div>{{ $group->schedule ? 'Dose '.$group->schedule->dose_number : 'Dose —' }}</div>
                                </td>
                                <td>
                                    {{ $group->scheduled_date->format('M d, Y') }}
                                    <small>
                                        @if ($daysUntil < 0)
                                            Overdue
                                        @elseif ($daysUntil === 0)
                                            Today
                                        @else
                                            In {{ $daysUntil }} {{ $daysUntil === 1 ? 'day' : 'days' }}
                                        @endif
                                    </small>
                                </td>
                                <td>
                                    <div class="sms-stage-pills">
                                        @foreach ([7, 3, 1] as $days)
                                            @php
                                                $stageNotification = $group->reminders->firstWhere('reminder_days', $days);
                                                $stageStatus = $stageNotification?->status ?? 'MISSING';
                                            @endphp
                                            <span class="status-pill status-{{ $statusClasses[$stageStatus] }}"
                                                title="{{ $stageLabels[$days] }}{{ $stageNotification?->failure_reason ? ': '.$stageNotification->failure_reason : '' }}"
                                                data-status-pill
                                                data-status="{{ $stageStatus }}"
                                                data-reminder-days="{{ $days }}"
                                                data-stage-label="{{ $stageLabels[$days] }}"
                                                data-notification-id="{{ $stageNotification?->id }}"
                                                data-send-url="{{ $stageNotification ? route('sms.send', $stageNotification) : '' }}"
                                                data-resend-url="{{ $stageNotification ? route('sms.resend', $stageNotification) : '' }}">{{ $days }}d: {{ $statusLabels[$stageStatus] }}</span>
                                        @endforeach
                                    </div>
                                </td>
                                @if ($manualSmsControls)
                                <td>
                                    <div class="sms-row-actions">
                                        <form method="POST" action="{{ $group->next_send_notification?->status === 'FAILED' ? route('sms.resend', $actionNotification) : route('sms.send', $actionNotification) }}" data-sms-send-form data-sms-next-form>
                                            @csrf
                                            <button class="btn btn-sm btn-primary" type="submit" title="{{ $nextSendTooltip }}" @disabled(! $group->next_send_notification)>
                                                {{ $group->next_send_notification?->status === 'FAILED' ? 'Retry Next SMS' : 'Send Next SMS' }}
                                            </button>
                                        </form>
                                        <button class="btn btn-sm btn-secondary" type="button" data-sms-manage
                                            data-sms-group="{{ json_encode($rowPayload) }}">Manage Reminders</button>
                                    </div>
                                </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="table-footer">
                <span>Showing {{ $groupedReminders->firstItem() }}–{{ $groupedReminders->lastItem() }} of {{ $groupedReminders->total() }}</span>
                {{ $groupedReminders->links('pagination::bootstrap-4') }}
            </div>
        @else
            <div class="operations-empty"><strong>No reminders found</strong><span>Create a vaccination schedule to queue 7-, 3-, and 1-day reminders.</span></div>
        @endif
        </div>
    </section>
    <p class="form-preview-note">Reminders that fall due each day are sent automatically at {{ $dailyReminderTime }}.@if ($manualSmsControls) Use "Send Next SMS" or "Manage Reminders" to send, record, or correct a stage yourself.@endif</p>

    @if ($manualSmsControls)

    <dialog class="workflow-dialog sms-manage-dialog" data-sms-manage-dialog aria-labelledby="sms-manage-title">
        <div class="workflow-dialog__header">
            <div>
                <p class="eyebrow">SMS reminders</p>
                <h2 class="panel-title" id="sms-manage-title">Manage Vaccination Reminders</h2>
            </div>
            <button type="button" class="btn btn-sm btn-secondary" data-dialog-close aria-label="Close">✕</button>
        </div>
        <dl class="sms-context-card">
            <div><dt>Child</dt><dd><strong data-sms-ctx="child"></strong><small data-sms-ctx="baby_book_id"></small></dd></div>
            <div><dt>Guardian</dt><dd><strong data-sms-ctx="guardian"></strong><small data-sms-ctx="phone"></small></dd></div>
            <div><dt>Vaccine</dt><dd><strong data-sms-ctx="vaccine"></strong><small data-sms-ctx="dose"></small></dd></div>
            <div><dt>Vaccination date</dt><dd><strong data-sms-ctx="scheduled_date"></strong></dd></div>
        </dl>
        <p class="operations-count" data-sms-modal-feedback role="status" aria-live="polite"></p>
        <div class="sms-stage-cards" data-sms-stage-cards></div>
        <div class="workflow-dialog__actions sms-manage-dialog__footer">
            <button type="button" class="btn btn-sm sms-link-button" data-sms-record-all
                title="For guardians reached in person or by phone: records every stage that isn't sent yet, without sending SMS.">Record All Remaining (No SMS)</button>
            <button type="button" class="btn btn-secondary" data-dialog-close>Close</button>
        </div>
    </dialog>
    <template data-sms-stage-template>
        <article class="sms-stage-card">
            <header>
                <div>
                    <strong data-stage-title></strong>
                    <small data-stage-date></small>
                </div>
                <span class="status-pill" data-stage-badge></span>
            </header>
            <p class="sms-stage-card__meta" data-stage-meta></p>
            <div class="sms-stage-card__actions">
                <button type="button" class="btn btn-sm btn-primary" data-stage-action="send">Send SMS Now</button>
                <button type="button" class="btn btn-sm btn-secondary" data-stage-action="record"
                    title="Use when the guardian was reminded in person or by phone. No SMS credits are used.">Record Without SMS</button>
                <button type="button" class="btn btn-sm btn-secondary" data-stage-action="failed">Mark Undelivered</button>
                <button type="button" class="btn btn-sm btn-secondary" data-stage-action="reset">Reset</button>
            </div>
        </article>
    </template>
    <script src="@versionedAsset('js/operations-sms.js')" defer></script>
    @endif
    <script src="@versionedAsset('js/sms-live-search.js')" defer></script>
@endsection
