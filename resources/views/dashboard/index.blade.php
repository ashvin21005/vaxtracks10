@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
    @php
        $fmt = fn ($value) => number_format((int) $value);
        $initials = fn ($child) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($child->first_name, 0, 1).\Illuminate\Support\Str::substr($child->last_name, 0, 1));
        $lowStockCount = $stationStock->whereIn('dynamic_stock_status', ['LOW STOCK', 'OUT OF STOCK'])->count();
    @endphp
    <div class="dashboard-hero">
        <div>
            <p class="eyebrow">Operational view</p>
            <h1 class="page-title">Immunization dashboard</h1>
            <p class="cho-dashboard-meta">
                <span>{{ $station?->name ?? 'No health station assigned' }}</span>
                <span aria-hidden="true">·</span>
                <span>BHW Workspace</span>
                <span aria-hidden="true">·</span>
                <span>{{ now()->format('M d, Y') }}</span>
            </p>
        </div>
        <div class="hero-actions">
            <a href="{{ route('patients.create') }}" class="qa-btn qa-primary">+ Register Child</a>
            <a href="{{ route('inventory.index') }}" class="qa-btn">Vaccine Inventory</a>
        </div>
    </div>

    <div class="stat-grid vt-dashboard-kpis">
        <x-vt-kpi-card label="Total Registered Children" :value="$fmt($stats['total_registered'])" icon="baby" tone="blue" :href="route('patients.index')" />
        <x-vt-kpi-card label="Pending Vaccinations" :value="$fmt($stats['upcoming'])" icon="calendar-check" tone="green" :href="route('schedule.index', ['status' => 'PENDING'])" />
        <x-vt-kpi-card label="Due Vaccinations" :value="$fmt($stats['delayed'])" icon="clock-3" tone="amber" :href="route('schedule.index', ['status' => 'DUE'])" />
        <x-vt-kpi-card label="Overdue Vaccinations" :value="$fmt($stats['missed'])" icon="calendar-x-2" tone="red" :href="route('schedule.index', ['status' => 'OVERDUE'])" />
    </div>

    <div class="panel-grid panel-grid-2">
        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title">Upcoming Vaccinations</h2>
                <span class="mini-tag success">Live</span>
            </div>
            @if (count($upcomingVaccinations))
                <x-vt-table><table class="data-table">
                    <thead>
                        <tr><th>Child</th><th>Vaccine</th><th>Due Date</th><th><span class="sr-only">Open</span></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($upcomingVaccinations as $row)
                            @php($profileUrl = route('patients.show', $row->child))
                            <tr class="clickable-row" data-row-href="{{ $profileUrl }}">
                                <td><a class="vt-person-link" href="{{ $profileUrl }}"><span class="vt-table-avatar" aria-hidden="true">{{ $initials($row->child) }}</span>{{ $row->child->full_name }}</a></td>
                                <td>{{ $row->vaccine }} · Dose {{ $row->dose_number }}</td>
                                <td>{{ $row->scheduled_date->format('M d, Y') }}</td>
                                <td class="row-cue" aria-hidden="true">View →</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></x-vt-table>
            @else
                <x-vt-empty-state title="No upcoming vaccinations." icon="calendar-check-2" />
            @endif
        </div>

        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title">Follow-up notifications</h2>
                <span class="mini-tag neutral">This station</span>
            </div>
            <div class="spark-grid">
                <div>
                    <span class="spark-label">Due doses</span>
                    <strong>{{ $fmt($notifications['delayed']) }}</strong>
                </div>
                <div>
                    <span class="spark-label">Overdue doses</span>
                    <strong>{{ $fmt($notifications['missed']) }}</strong>
                </div>
                <div>
                    <span class="spark-label">Pending reminders</span>
                    <strong>{{ $fmt($notifications['reminders']) }}</strong>
                </div>
                <div>
                    <span class="spark-label">Registered children</span>
                    <strong>{{ $fmt($stats['total_registered']) }}</strong>
                </div>
            </div>
            <a href="{{ route('sms.index') }}" class="btn btn-secondary">View SMS monitoring</a>
        </div>
    </div>

    <div class="bhw-dashboard-grid">
        <section class="panel bhw-stock-panel">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">Station Vaccine Stock Status</h2>
                    <p class="vt-card__hint">
                        @if ($lowStockCount)
                            {{ $lowStockCount }} {{ $lowStockCount === 1 ? 'vaccine is' : 'vaccines are' }} at or below the reorder level
                        @else
                            All vaccines are above their reorder level
                        @endif
                    </p>
                </div>
                <a href="{{ route('inventory.index') }}">View Inventory →</a>
            </div>
            @if ($stationStock->isNotEmpty())
                <x-vt-table><table class="data-table bhw-stock-table">
                    <thead><tr><th>Vaccine</th><th>On hand</th><th>Reorder level</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($stationStock as $stock)
                            @php($isLow = in_array($stock->dynamic_stock_status, ['LOW STOCK', 'OUT OF STOCK'], true))
                            @php($stockUrl = route('inventory.index', ['vaccine' => $stock->vaccine] + ($isLow ? ['status' => $stock->dynamic_stock_status === 'OUT OF STOCK' ? 'out' : 'low'] : [])))
                            <tr class="clickable-row {{ $isLow ? 'is-low' : '' }}" data-row-href="{{ $stockUrl }}">
                                <td><a class="link-strong" href="{{ $stockUrl }}">{{ $stock->vaccine }}</a></td>
                                <td class="bhw-stock-table__num">{{ $fmt($stock->quantity) }}</td>
                                <td class="bhw-stock-table__num">{{ $fmt($stock->dynamic_reorder_level) }}</td>
                                <td>
                                    @if ($stock->dynamic_stock_status === 'OUT OF STOCK')
                                        <x-vt-badge tone="danger">Out of Stock</x-vt-badge>
                                    @elseif ($stock->dynamic_stock_status === 'LOW STOCK')
                                        <x-vt-badge tone="warning">Low Stock</x-vt-badge>
                                    @else
                                        <x-vt-badge tone="success">In Stock</x-vt-badge>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></x-vt-table>
            @else
                <x-vt-empty-state title="No vaccine stock is recorded for your station yet." icon="package" />
            @endif
        </section>

        <section class="panel">
            <div class="panel-header"><h2 class="panel-title">Quick Actions</h2></div>
            <div class="cho-actions">
                <a class="cho-action" href="{{ route('immunizations.index') }}">
                    <span class="cho-action__icon" aria-hidden="true"><i data-lucide="syringe"></i></span>
                    <span class="cho-action__text"><strong>Immunization history</strong><small>Review recorded doses</small></span>
                    <i data-lucide="chevron-right" aria-hidden="true"></i>
                </a>
                <a class="cho-action" href="{{ route('schedule.index') }}">
                    <span class="cho-action__icon" aria-hidden="true"><i data-lucide="calendar-days"></i></span>
                    <span class="cho-action__text"><strong>Vaccination schedule</strong><small>See upcoming and overdue doses</small></span>
                    <i data-lucide="chevron-right" aria-hidden="true"></i>
                </a>
                <a class="cho-action" href="{{ route('inventory.index') }}">
                    <span class="cho-action__icon" aria-hidden="true"><i data-lucide="boxes"></i></span>
                    <span class="cho-action__text"><strong>Vaccine inventory</strong><small>Check available stock</small></span>
                    <i data-lucide="chevron-right" aria-hidden="true"></i>
                </a>
            </div>
        </section>
    </div>

    <div class="panel panel-full">
        <h2 class="panel-title">Recent Immunization Records</h2>
        @if (count($recentRecords))
            <x-vt-table><table class="data-table">
                <thead>
                    <tr><th>Child</th><th>Vaccine</th><th>Date Administered</th><th>Status</th><th><span class="sr-only">Open</span></th></tr>
                </thead>
                <tbody>
                    @foreach ($recentRecords as $row)
                        @php($recordUrl = route('patients.show', $row->child).'#immunization-history')
                        <tr class="clickable-row" data-row-href="{{ $recordUrl }}">
                            <td><a class="vt-person-link" href="{{ $recordUrl }}"><span class="vt-table-avatar" aria-hidden="true">{{ $initials($row->child) }}</span>{{ $row->child->full_name }}</a></td>
                            <td>{{ $row->vaccine }} · Dose {{ $row->dose_number }}</td>
                            <td>{{ $row->administration_date_label }}</td>
                            <td><span class="badge badge-green">{{ $row->status }}</span></td>
                            <td class="row-cue" aria-hidden="true">View →</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></x-vt-table>
        @else
            <x-vt-empty-state title="No recent records." icon="clipboard-list" />
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            document.querySelectorAll('[data-row-href]').forEach((row) => {
                row.addEventListener('click', (event) => {
                    if (event.target.closest('a, button')) return;
                    window.location.assign(row.dataset.rowHref);
                });
            });
        })();
    </script>
@endpush
