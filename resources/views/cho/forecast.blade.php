@extends('layouts.app')
@section('title', 'Demand Forecast')
@section('content')
    <div class="page-header forecast-header">
        <div>
            <p class="eyebrow">CHO planning</p>
            <h1 class="page-title">Vaccine Demand Forecast</h1>
            <p class="page-subtitle">Monthly station-level planning estimates from verified dose history and upcoming schedules. Not a clinical or epidemiological prediction.</p>
        </div>
        <div class="forecast-header__actions">
            <a class="btn btn-secondary" href="{{ route('cho.forecast.export', ['station_id' => $stationId, 'vaccine_id' => $vaccineId, 'horizon' => $horizon]) }}">Export CSV</a>
            <form method="POST" action="{{ route('cho.forecast.generate') }}">
                @csrf
                <input type="hidden" name="station_id" value="{{ $stationId }}">
                <input type="hidden" name="vaccine_id" value="{{ $vaccineId }}">
                <input type="hidden" name="horizon" value="{{ $horizon }}">
                <button class="btn btn-primary" type="submit">Refresh forecasts</button>
            </form>
        </div>
    </div>

    @if (session('status'))
        <div class="vt-callout" role="status">{{ session('status') }}</div>
    @endif
    @if ($engineStatus !== 'python')
        <div class="risk-alert vt-callout" role="alert">
            <i data-lucide="triangle-alert" aria-hidden="true"></i>
            <div><strong>Fallback forecasting is active</strong><span>{{ $engineMessage }}</span></div>
        </div>
    @endif

    <form method="GET" action="{{ route('cho.forecast') }}" class="operations-filters forecast-filters">
        <select name="station_id" aria-label="Filter by health station">
            <option value="">All health stations</option>
            @foreach ($stations as $station)
                <option value="{{ $station->id }}" @selected((string) $stationId === (string) $station->id)>{{ $station->name }}</option>
            @endforeach
        </select>
        <select name="vaccine_id" aria-label="Filter by vaccine">
            <option value="">All vaccines</option>
            @foreach ($vaccines as $vaccine)
                <option value="{{ $vaccine->id }}" @selected((string) $vaccineId === (string) $vaccine->id)>{{ $vaccine->name }}</option>
            @endforeach
        </select>
        <select name="horizon" aria-label="Forecast horizon">
            <option value="1" @selected($horizon === 1)>1 month</option>
            <option value="3" @selected($horizon === 3)>3 months</option>
            <option value="6" @selected($horizon === 6)>6 months</option>
        </select>
        <button class="btn btn-primary" type="submit">Apply filters</button>
    </form>

    <section class="forecast-kpis" aria-label="Forecast summary">
        <div class="forecast-kpi">
            <span>Forecast demand <small>{{ $horizon }} mo.</small></span>
            <strong>{{ number_format($summary['forecast_demand'], 0) }}</strong>
        </div>
        <div class="forecast-kpi">
            <span>Unexpired stock</span>
            <strong>{{ number_format($summary['current_stock']) }}</strong>
        </div>
        <div class="forecast-kpi {{ $summary['projected_shortages'] > 0 ? 'forecast-kpi--shortage' : '' }}">
            <span>Projected shortages</span>
            <strong>{{ number_format($summary['projected_shortages']) }}</strong>
        </div>
        <div class="forecast-kpi forecast-kpi--order">
            <span>Recommended order <small>incl. 15% buffer</small></span>
            <strong>{{ number_format($summary['recommended_order']) }}</strong>
        </div>
    </section>

    <section class="panel forecast-chart-panel">
        <div class="panel-header">
            <div>
                <h2 class="panel-title">Monthly Projected Demand vs. Unexpired Stock</h2>
                <p class="form-preview-note">Bars show monthly demand; the cumulative line and dashed stock line show when total demand may exceed available doses.</p>
            </div>
        </div>
        @if ($rows === [])
            <div class="vt-chart-placeholder">No forecast data is available for this filter.</div>
        @else
            <div class="forecast-chart-wrap">
                <canvas id="forecast-demand-chart" role="img" aria-label="Monthly projected demand, cumulative demand, and unexpired stock"></canvas>
                <p class="forecast-chart-fallback" data-forecast-chart-fallback hidden>Chart unavailable. Forecast values remain available in the table below.</p>
            </div>
        @endif
    </section>

    <section class="panel operations-panel forecast-table-panel">
        <div class="panel-header">
            <div>
                <h2 class="panel-title">Station and vaccine forecasts</h2>
                <p class="form-preview-note">Generated {{ \Illuminate\Support\Carbon::parse($generatedAt)->format('M j, Y g:i A') }}. Recommendations subtract current unexpired stock and include a 15% buffer.</p>
            </div>
        </div>
        @if ($rows === [])
            <x-vt-empty-state title="No forecasts match the selected filters." icon="chart-no-axes-combined" />
        @else
            <div class="forecast-table-scroll">
                <table class="data-table forecast-table">
                    <thead>
                        <tr>
                            <th>Health station</th>
                            <th>Vaccine</th>
                            <th>Confidence &amp; trend</th>
                            @foreach ($monthColumns as $month)
                                <th>{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $month['month'])->format('M Y') }}</th>
                            @endforeach
                            <th>Stock status</th>
                            <th>Recommended allocation</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php
                                $accuracy = $row['backtest_accuracy'];
                                $confidenceTone = $accuracy === null ? 'unscored' : ($accuracy >= 85 ? 'high' : ($accuracy >= 75 ? 'moderate' : 'low'));
                                $modelName = match ($row['model_used']) {
                                    'holt_winters' => 'Holt-Winters',
                                    'ridge_regression' => 'Ridge Regression',
                                    'php_moving_average' => 'PHP moving average',
                                    default => 'Schedule baseline',
                                };
                                $sixMonthOrder = (int) ($row['recommended_order_qty_by_horizon']['6'] ?? $row['recommended_order_qty']);
                                $threeMonthOrder = (int) ($row['recommended_order_qty_by_horizon']['3'] ?? $row['quarterly_allocation_qty']);
                                $runningDemand = 0;
                            @endphp
                            <tr>
                                <td class="forecast-station-cell">{{ $row['health_station_name'] }}</td>
                                <td><strong>{{ $row['vaccine_name'] }}</strong></td>
                                <td>
                                    @if ($accuracy === null)
                                        <span class="forecast-confidence forecast-confidence--unscored">Not scored</span>
                                    @else
                                        <span class="forecast-confidence forecast-confidence--{{ $confidenceTone }}">
                                            {{ ucfirst($confidenceTone) }} confidence · {{ number_format($accuracy, 1) }}%
                                        </span>
                                    @endif
                                    <span class="forecast-trend">
                                        @if ($row['trend_direction'] === 'rising')
                                            <span aria-hidden="true">↗</span> Rising
                                        @elseif ($row['trend_direction'] === 'declining')
                                            <span aria-hidden="true">↘</span> Declining
                                        @else
                                            <span aria-hidden="true">→</span> Stable
                                        @endif
                                    </span>
                                    <details class="forecast-diagnostics">
                                        <summary aria-label="Show technical diagnostics">?</summary>
                                        <div class="forecast-diagnostics__content">
                                            <strong>Model:</strong> {{ $modelName }}<br>
                                            <strong>MAPE:</strong> {{ $row['mape'] === null ? 'Unavailable' : number_format($row['mape'], 1).'%' }}<br>
                                            <strong>sMAPE accuracy:</strong> {{ $accuracy === null ? 'Unavailable' : number_format($accuracy, 1).'%' }}<br>
                                            <strong>History:</strong> {{ $row['history_months'] }} mo.<br>
                                            <strong>Administered / adjusted:</strong> {{ number_format($row['historical_consumption'], 0) }} / {{ number_format($row['stockout_adjusted_demand'], 0) }}
                                            @if ($row['model_note'])
                                                <br><strong>Note:</strong> {{ $row['model_note'] }}
                                            @endif
                                        </div>
                                    </details>
                                </td>
                                @foreach ($row['forecast_months'] as $month)
                                    @php($runningDemand += (float) $month['forecast_demand'])
                                    <td
                                        class="forecast-month-cell {{ $runningDemand > $row['current_unexpired_stock'] ? 'forecast-month-cell--shortage' : '' }}"
                                        title="Statistical: {{ number_format($month['ml_forecast'], 1) }} | Scheduled: {{ number_format($month['scheduled_pending_doses']) }} | 95% CI: {{ number_format($month['lower_bound'], 1) }}–{{ number_format($month['upper_bound'], 1) }}"
                                        aria-label="{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $month['month'])->format('M Y') }} demand {{ number_format($month['forecast_demand'], 0) }} doses. Statistical {{ number_format($month['ml_forecast'], 1) }}, scheduled {{ number_format($month['scheduled_pending_doses']) }}, 95% interval {{ number_format($month['lower_bound'], 1) }} to {{ number_format($month['upper_bound'], 1) }}."
                                    >{{ number_format($month['forecast_demand'], 0) }}</td>
                                @endforeach
                                <td class="forecast-stock-cell">
                                    <strong>{{ number_format($row['current_unexpired_stock']) }} available</strong>
                                    @if ($row['has_projected_shortage'])
                                        <span class="forecast-status-pill forecast-status-pill--shortage">Short {{ number_format($row['projected_shortage_qty']) }}</span>
                                    @else
                                        <span class="forecast-status-pill forecast-status-pill--surplus">Surplus +{{ number_format(max(0, $row['current_unexpired_stock'] - (int) ceil($row['forecast_total']))) }}</span>
                                    @endif
                                </td>
                                <td class="forecast-order-cell">
                                    <strong>{{ number_format($sixMonthOrder) }} doses</strong>
                                    <span>3-mo Q1: {{ number_format($threeMonthOrder) }} doses</span>
                                </td>
                                <td>
                                    @if ($row['has_projected_shortage'] || $sixMonthOrder > 0)
                                        <a
                                            class="btn btn-sm btn-secondary forecast-allocation-link"
                                            href="{{ route('inventory.index', ['health_station_id' => $row['health_station_id'], 'vaccine_id' => $row['vaccine_id'], 'quantity' => $sixMonthOrder]) }}#allocation-form"
                                        >Create Allocation</a>
                                    @else
                                        <span class="forecast-no-action">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <details class="forecast-footnote">
            <summary>About stockout-adjusted demand</summary>
            <p>Missed scheduled doses are added only when movement history shows stock reaching zero after administration and before a receipt. The current schema does not record a stockout reason against missed doses, so this adjustment is an estimate.</p>
        </details>
    </section>
@endsection

@push('scripts')
    @if ($rows !== [])
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
        <script>
            (() => {
                const canvas = document.getElementById('forecast-demand-chart');
                if (!canvas) return;
                if (!window.Chart) {
                    document.querySelector('[data-forecast-chart-fallback]')?.removeAttribute('hidden');
                    canvas.hidden = true;
                    return;
                }

                const chartData = @json($chartData);
                const border = getComputedStyle(document.documentElement).getPropertyValue('--vt-border').trim() || '#dce4e8';
                const muted = getComputedStyle(document.documentElement).getPropertyValue('--vt-text-muted').trim() || '#647276';

                new Chart(canvas, {
                    data: chartData,
                    options: {
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: {
                                    usePointStyle: true,
                                    filter: (item) => item.text !== '95% lower bound'
                                }
                            },
                            tooltip: {
                                callbacks: {
                                    label: (context) => `${context.dataset.label}: ${Math.round(context.parsed.y).toLocaleString()} doses`
                                }
                            }
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { color: muted } },
                            y: {
                                beginAtZero: true,
                                title: { display: true, text: 'Doses', color: muted },
                                ticks: { color: muted, precision: 0 },
                                grid: { color: border }
                            }
                        }
                    }
                });
            })();
        </script>
    @endif
@endpush
