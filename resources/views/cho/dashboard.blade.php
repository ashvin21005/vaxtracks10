@extends('layouts.app')
@section('title', 'CHO Dashboard')
@section('content')
    @php
        $fmt = fn ($value) => number_format((int) $value);
        $outlookMax = max(1, (int) $outlook->max('scheduled'), (int) $outlook->max('projected'));
        $hasProjection = $outlook->contains(fn ($month) => $month['projected'] !== null);
    @endphp
    <div class="page-header cho-dashboard-header">
        <div>
            <p class="eyebrow">City-wide monitoring</p>
            <h1 class="page-title">CHO Administrative Dashboard</h1>
            <p class="cho-dashboard-meta">
                <span>City Health Office — Tacloban City</span>
                <span aria-hidden="true">·</span>
                <span>DOH National Immunization Program (NIP)</span>
                <span aria-hidden="true">·</span>
                <span>Reporting Date: {{ now()->format('M d, Y') }}</span>
            </p>
        </div>
        <div class="header-actions">
            <a class="btn btn-secondary" href="{{ route('cho.dashboard.export') }}"><i data-lucide="file-down" aria-hidden="true"></i>Export Summary</a>
            <button class="btn btn-secondary" type="button" data-print-dashboard><i data-lucide="printer" aria-hidden="true"></i>Print</button>
            <a class="btn btn-secondary" href="{{ route('cho.stations.index') }}">Health stations</a>
            <a class="btn btn-primary" href="{{ route('cho.bhws.create') }}">Add BHW</a>
        </div>
    </div>

    <div class="stat-grid vt-dashboard-kpis">
        <x-vt-kpi-card label="Registered Children" :value="$fmt($stats['children'])" icon="baby" tone="blue"
            :subtitle="'Active registry across '.$fmt($stats['stations']).' stations'" :href="route('cho.stations.index')" />
        <x-vt-kpi-card label="Health Stations" :value="$fmt($stats['stations'])" icon="building-2" tone="green"
            :subtitle="$fmt($stats['active_stations']).' active in Tacloban City'" :href="route('cho.stations.index')" />
        <x-vt-kpi-card label="Barangays Served" :value="$fmt($stats['barangays'])" icon="map-pin" tone="amber"
            subtitle="Mapped to health stations" :href="route('cho.stations.index')" />
        <x-vt-kpi-card label="Active BHW Accounts" :value="$fmt($stats['bhws'])" icon="users" tone="violet"
            subtitle="Assigned to health stations" :href="route('cho.bhws.index')" />
    </div>

    @if ($notifications['delayed'] || $notifications['missed'] || $notifications['low_stock'])
        <div class="risk-alert vt-callout cho-followup" role="status">
            <i data-lucide="triangle-alert" aria-hidden="true"></i>
            <div>
                <strong>City-wide follow-up</strong>
                <span>
                    <a href="{{ route('cho.stations.index') }}">{{ $fmt($notifications['delayed']) }} due doses</a> ·
                    <a href="{{ route('cho.stations.index') }}">{{ $fmt($notifications['missed']) }} overdue doses</a> ·
                    <a href="{{ route('inventory.index', ['status' => 'low']) }}">{{ $fmt($notifications['low_stock']) }} low-stock items</a>
                </span>
            </div>
            <button class="vt-callout__dismiss" type="button" data-dismiss aria-label="Dismiss follow-up alert"><i data-lucide="x" aria-hidden="true"></i></button>
        </div>
    @endif

    <div class="stat-grid vt-dashboard-kpis">
        <x-vt-kpi-card label="Pending Vaccinations" :value="$fmt($stats['upcoming'])" icon="calendar-check" tone="green"
            subtitle="Scheduled, not yet due" :href="route('cho.forecast')" />
        <x-vt-kpi-card label="Due Vaccinations" :value="$fmt($stats['delayed'])" icon="clock-3" tone="amber"
            subtitle="Within the grace period" :href="route('cho.stations.index')" />
        <x-vt-kpi-card label="Overdue Vaccinations" :value="$fmt($stats['missed'])" icon="calendar-x-2" tone="red"
            subtitle="Past the grace period: follow up" :href="route('cho.stations.index')" />
        <x-vt-kpi-card label="Low-Stock Inventory Entries" :value="$fmt($stats['low_stock'])" icon="package-x" tone="red"
            subtitle="At or below forecast-based reorder level" :href="route('inventory.index', ['status' => 'low'])" />
    </div>

    <div class="vt-dashboard-charts">
        <x-vt-card class="vt-chart-card">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">NIP Antigen Coverage vs. {{ $coverageTarget }}% DOH Target</h2>
                    <p class="vt-card__hint">Doses completed out of doses due to date, city-wide. Select an antigen to open its forecast.</p>
                </div>
            </div>
            @if ($antigenCoverage->whereNotNull('rate')->isNotEmpty())
                <div class="nip-coverage" role="list">
                    @foreach ($antigenCoverage as $antigen)
                        @php($rate = $antigen['rate'])
                        @php($tone = $rate === null ? 'none' : ($rate >= $coverageTarget ? 'good' : ($rate >= 80 ? 'warning' : 'danger')))
                        <a class="nip-coverage__row" role="listitem" href="{{ route('cho.forecast', ['vaccine_id' => $antigen['vaccine_id']]) }}"
                            title="{{ $antigen['name'] }}: {{ $fmt($antigen['completed']) }} of {{ $fmt($antigen['due']) }} doses due to date completed">
                            <span class="nip-coverage__name">{{ $antigen['name'] }}</span>
                            <span class="nip-coverage__track">
                                <span class="nip-coverage__fill nip-coverage__fill--{{ $tone }}" style="width: {{ min(100, $rate ?? 0) }}%"></span>
                                <span class="nip-coverage__target" style="left: {{ $coverageTarget }}%" aria-hidden="true"></span>
                            </span>
                            <span class="nip-coverage__value">{{ $rate === null ? '—' : number_format($rate, 1).'%' }}</span>
                        </a>
                    @endforeach
                </div>
                <p class="nip-coverage__legend"><span class="nip-coverage__legend-target" aria-hidden="true"></span>Dashed line: {{ $coverageTarget }}% DOH coverage target</p>
            @else
                <div class="vt-chart-placeholder"><i data-lucide="chart-column" aria-hidden="true"></i><span>No doses have fallen due yet.</span></div>
            @endif
        </x-vt-card>

        <x-vt-card class="vt-chart-card">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title"><a class="outlook-title-link" href="{{ route('cho.forecast') }}">6-Month Immunization &amp; Demand Outlook →</a></h2>
                    <p class="vt-card__hint">Scheduled doses vs. ML projected demand, all {{ $fmt($stats['stations']) }} stations</p>
                </div>
            </div>
            <div class="outlook-chart" role="list" aria-label="Scheduled doses and projected demand by month">
                @foreach ($outlook as $month)
                    <a class="outlook-chart__month" role="listitem" href="{{ route('cho.forecast', ['horizon' => 6]) }}"
                        title="{{ $month['label'] }}: {{ $fmt($month['scheduled']) }} scheduled{{ $month['projected'] !== null ? ', '.$fmt($month['projected']).' projected' : '' }}">
                        <span class="outlook-chart__bars">
                            <span class="outlook-chart__bar outlook-chart__bar--scheduled" style="height: {{ round($month['scheduled'] / $outlookMax * 100, 1) }}%">
                                <span class="outlook-chart__value">{{ $fmt($month['scheduled']) }}</span>
                            </span>
                            @if ($month['projected'] !== null)
                                <span class="outlook-chart__bar outlook-chart__bar--projected" style="height: {{ round($month['projected'] / $outlookMax * 100, 1) }}%">
                                    <span class="outlook-chart__value">{{ $fmt($month['projected']) }}</span>
                                </span>
                            @endif
                        </span>
                        <span class="outlook-chart__label">{{ \Illuminate\Support\Str::before($month['label'], ' ') }}</span>
                    </a>
                @endforeach
            </div>
            <p class="outlook-chart__legend">
                <span><i class="outlook-swatch outlook-swatch--scheduled" aria-hidden="true"></i>Scheduled doses</span>
                <span><i class="outlook-swatch outlook-swatch--projected" aria-hidden="true"></i>ML projected demand</span>
                <span>{{ $outlook->first()['label'] }} – {{ $outlook->last()['label'] }}</span>
            </p>
            @unless ($hasProjection)
                <p class="vt-card__hint">The ML projection appears once the forecast has been generated. <a href="{{ route('cho.forecast') }}">Open Demand Forecast</a></p>
            @endunless
        </x-vt-card>
    </div>

    <div class="panel-grid panel-grid-2">
        <section class="panel">
            <div class="panel-header"><h2 class="panel-title">Low-stock health stations</h2><a href="{{ route('inventory.index', ['status' => 'low']) }}">Inventory →</a></div>
            @if ($lowStockStations->isNotEmpty())
                <x-vt-table>
                    <table class="data-table cho-lowstock-table">
                        <thead><tr><th>Station</th><th>Barangays</th><th>Low-stock items</th></tr></thead>
                        <tbody>
                            @foreach ($lowStockStations as $station)
                                @php($restockUrl = route('inventory.index', ['station' => $station->id, 'status' => 'low']))
                                <tr class="clickable-row" data-row-href="{{ $restockUrl }}">
                                    <td><a class="link-strong" href="{{ $restockUrl }}">{{ $station->name }}</a></td>
                                    <td>{{ $station->barangay_label }}</td>
                                    <td><span class="cho-restock"><x-vt-badge tone="warning">{{ $fmt($station->low_stock_count) }}</x-vt-badge><span class="cho-restock__cue">Restock →</span></span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-vt-table>
            @else
                <x-vt-empty-state title="No low-stock items are recorded." icon="package-check" />
            @endif
        </section>
        <section class="panel">
            <div class="panel-header"><h2 class="panel-title">CHO monitoring</h2></div>
            <div class="cho-actions">
                <a class="cho-action" href="{{ route('cho.forecast') }}">
                    <span class="cho-action__icon" aria-hidden="true"><i data-lucide="chart-column"></i></span>
                    <span class="cho-action__text"><strong>Vaccine demand forecast</strong><small>Historical use, available stock, and planning estimates</small></span>
                    <i data-lucide="chevron-right" aria-hidden="true"></i>
                </a>
                <a class="cho-action" href="{{ route('cho.bhws.index') }}">
                    <span class="cho-action__icon" aria-hidden="true"><i data-lucide="users"></i></span>
                    <span class="cho-action__text"><strong>BHW management</strong><small>Accounts and station assignments</small></span>
                    <i data-lucide="chevron-right" aria-hidden="true"></i>
                </a>
                <a class="cho-action cho-action--alert" href="{{ route('cho.forecast', ['horizon' => 3]) }}">
                    <span class="cho-action__icon" aria-hidden="true"><i data-lucide="siren"></i></span>
                    <span class="cho-action__text">
                        <strong>Critical shortage alerts</strong>
                        <small>
                            @if ($criticalShortages === null)
                                Generate the demand forecast to check for projected shortages
                            @else
                                Station-vaccine pairs projected to run short in the next 3 months
                            @endif
                        </small>
                    </span>
                    <span class="cho-action__count {{ ($criticalShortages ?? 0) > 0 ? 'is-alert' : '' }}">{{ $criticalShortages === null ? '—' : $fmt($criticalShortages) }}</span>
                    <i data-lucide="chevron-right" aria-hidden="true"></i>
                </a>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            document.querySelector('[data-print-dashboard]')?.addEventListener('click', () => window.print());
            document.querySelectorAll('[data-row-href]').forEach((row) => {
                row.addEventListener('click', (event) => {
                    if (event.target.closest('a, button')) return;
                    window.location.assign(row.dataset.rowHref);
                });
            });
        })();
    </script>
@endpush
