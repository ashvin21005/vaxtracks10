@extends('layouts.app')
@section('title', 'Vaccine Inventory')
@section('content')
    <div class="page-header operations-heading">
        <div>
            <p class="eyebrow">Supply management</p>
            <h1 class="page-title">Vaccine Inventory</h1>
            <p class="page-subtitle">Track available doses, active batches, expiry dates, and replenishment needs.</p>
        </div>
    </div>

    @php
        $inventoryFilters = [
            'search' => $search !== '' ? $search : null,
            'vaccine' => $vaccine ?: null,
            'station' => $station ?: null,
        ];
    @endphp

    <section class="operations-summary inventory-summary" aria-label="Inventory status filters">
        <a class="operations-metric inventory-kpi {{ $status === 'all' ? 'inventory-kpi--active' : '' }}"
            href="{{ route('inventory.index', array_merge($inventoryFilters, ['status' => 'all'])) }}"
            @if ($status === 'all') aria-current="page" @endif>
            <span>All Entries</span><strong>{{ $summary['types'] }}</strong>
        </a>
        <a class="operations-metric inventory-kpi {{ $status === 'low' ? 'inventory-kpi--active' : '' }}"
            href="{{ route('inventory.index', array_merge($inventoryFilters, ['status' => 'low'])) }}"
            @if ($status === 'low') aria-current="page" @endif>
            <span>Low Stock</span><strong>{{ $summary['low'] }}</strong>
        </a>
        <a class="operations-metric inventory-kpi {{ $status === 'out' ? 'inventory-kpi--active' : '' }}"
            href="{{ route('inventory.index', array_merge($inventoryFilters, ['status' => 'out'])) }}"
            @if ($status === 'out') aria-current="page" @endif>
            <span>Out of Stock</span><strong>{{ $summary['empty'] }}</strong>
        </a>
        <a class="operations-metric inventory-kpi {{ $status === 'expiring' ? 'inventory-kpi--active' : '' }}"
            href="{{ route('inventory.index', array_merge($inventoryFilters, ['status' => 'expiring'])) }}"
            @if ($status === 'expiring') aria-current="page" @endif>
            <span>Expiring Soon · 60 days</span><strong>{{ $summary['expiring'] }}</strong>
        </a>
    </section>

    <section class="panel operations-panel">
        <div class="operations-toolbar">
            <div>
                <h2 class="panel-title">Stock by health station</h2>
                <span class="operations-count">{{ $stocks->total() }} entries</span>
            </div>
            <form method="GET" class="operations-filters">
                <input type="hidden" name="status" value="{{ $status }}">
                <input type="search" name="search" value="{{ $search }}" placeholder="Search vaccine" aria-label="Search inventory">
                <select name="vaccine" aria-label="Filter by vaccine">
                    <option value="">All vaccines</option>
                    @foreach ($vaccines as $option)
                        <option value="{{ $option }}" @selected($vaccine === $option)>{{ $option }}</option>
                    @endforeach
                </select>
                @if (auth()->user()->isCho())
                    <select name="station" aria-label="Filter by health station">
                        <option value="">All health stations</option>
                        @foreach ($stations as $stationOption)
                            <option value="{{ $stationOption->id }}" @selected((string) $station === (string) $stationOption->id)>{{ $stationOption->name }}</option>
                        @endforeach
                    </select>
                @endif
                <button type="submit" class="btn btn-secondary">Filter</button>
            </form>
        </div>

        @if ($stocks->count())
            <div class="table-scroll">
                <table class="data-table operations-table inventory-table">
                    <thead>
                        <tr>
                            <th>Vaccine</th>
                            <th>Health station</th>
                            <th>Available quantity</th>
                            <th>Reorder threshold</th>
                            <th>Stock status</th>
                            <th>Earliest expiry</th>
                            @if (auth()->user()->isCho())
                                <th>Replenish stock</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($stocks as $stock)
                            <tr>
                                <td>{{ $stock->vaccine }}</td>
                                <td>{{ $stock->healthStation?->name ?? '—' }}</td>
                                <td>
                                    <strong>{{ number_format($stock->quantity) }}</strong> doses
                                    <small class="inventory-coverage">~{{ number_format($stock->coverage_months, 1) }} mo. supply</small>
                                </td>
                                <td>{{ number_format($stock->dynamic_reorder_level) }} doses</td>
                                <td>
                                    <span class="status-pill status-{{ $stock->dynamic_stock_status === 'IN STOCK' ? 'good' : ($stock->dynamic_stock_status === 'LOW STOCK' ? 'warning' : 'danger') }}">
                                        {{ $stock->dynamic_stock_status }}
                                    </span>
                                </td>
                                <td>
                                    @if ($stock->earliest_expiry_date)
                                        @if ($stock->is_expiring_soon)
                                            <span class="status-pill status-warning">{{ $stock->earliest_expiry_date->format('M d, Y') }}</span>
                                        @else
                                            {{ $stock->earliest_expiry_date->format('M d, Y') }}
                                        @endif
                                    @elseif ($stock->active_batches_count > 0)
                                        <span class="inventory-muted">No expiry date</span>
                                    @else
                                        <span class="inventory-muted">No active batch</span>
                                    @endif
                                </td>
                                @if (auth()->user()->isCho())
                                    <td>
                                        <form method="POST" action="{{ route('cho.inventory.adjust', $stock) }}" class="stock-adjust-form" data-inventory-quick-add>
                                            @csrf
                                            <input type="hidden" name="action" value="add">
                                            <input type="hidden" name="batch_number" value=""
                                                data-batch-number
                                                                data-vaccine-id="{{ $stock->vaccine_id }}"
                                                data-vaccine-code="{{ $stock->vaccineDefinition?->epi_code ?: $stock->vaccine }}"
                                                data-station-id="{{ $stock->health_station_id }}">
                                            <input type="hidden" name="expires_at" value="{{ $defaultExpiryDate }}">
                                            <input aria-label="Doses to add for {{ $stock->vaccine }} at {{ $stock->healthStation?->name }}"
                                                type="number" name="quantity" min="1" max="100000" value="1" required
                                                data-quick-quantity>
                                            <button class="btn btn-sm btn-secondary" type="submit">+ Add</button>
                                            @if ($stock->recommended_order_qty > 0)
                                                <button class="inventory-recommendation" type="button"
                                                    data-fill-quantity="{{ $stock->recommended_order_qty }}"
                                                    aria-label="Fill recommended quantity of {{ $stock->recommended_order_qty }} doses">
                                                    Rec: +{{ number_format($stock->recommended_order_qty) }}
                                                </button>
                                            @endif
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="table-footer">
                <span>Showing {{ $stocks->firstItem() }}–{{ $stocks->lastItem() }} of {{ $stocks->total() }}</span>
                {{ $stocks->links('pagination::bootstrap-4') }}
            </div>
        @else
            <div class="operations-empty">
                <strong>No inventory entries found</strong>
                <span>@if ($status !== 'all')No entries match this status filter.@elseif (auth()->user()->isCho())Add stock to begin tracking inventory.@else No stock has been recorded for your health station.@endif</span>
            </div>
        @endif
    </section>

    @if (auth()->user()->isCho())
        <div data-inventory-page
            data-thresholds='@json($thresholds)'
            data-existing-batches='@json($existingBatchCodes)'>
            <section class="panel record-form-panel {{ $allocationPrefill ? 'inventory-prefill-highlight' : '' }}"
                id="allocation-form" data-allocation-form>
                <h2 class="panel-title">Add or replenish stock</h2>
                @if ($allocationPrefill)
                    <div class="inventory-prefill-banner" role="status" data-prefill-banner>
                        <span>Prefilled from Demand Forecast — review batch number, expiry date, and quantity before clicking Add stock.</span>
                        <button type="button" aria-label="Dismiss forecast prefill notice" data-dismiss-prefill>Dismiss</button>
                    </div>
                @endif
                <form method="POST" action="{{ route('cho.inventory.store') }}" data-inventory-receipt-form>
                    @csrf
                    <div class="record-form-grid">
                        <label>Vaccine
                            <select name="vaccine" required data-inventory-vaccine>
                                @foreach ($vaccines as $option)
                                    <option value="{{ $option }}"
                                        data-vaccine-code="{{ $vaccineCatalog->firstWhere('name', $option)?->epi_code ?: $option }}"
                                            data-vaccine-id="{{ $vaccineCatalog->firstWhere('name', $option)?->id }}"
                                            @selected($option === old('vaccine', $allocationPrefill['vaccine_name'] ?? $formVaccine?->name))>
                                        {{ $option }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <label>Doses to add
                            <input type="number" name="quantity" min="1" max="100000"
                                value="{{ old('quantity', $allocationPrefill['quantity'] ?? 1) }}" required>
                        </label>
                        <label>Low-stock threshold
                            <input type="number" name="reorder_level" min="0" max="100000"
                                value="{{ old('reorder_level', $formThreshold) }}"
                                required data-inventory-threshold>
                        </label>
                        <label>Health station
                            <select name="health_station_id" required data-inventory-station>
                                <option value="">Select a health station</option>
                                @foreach ($stations as $stationOption)
                                    <option value="{{ $stationOption->id }}"
                                        @selected((int) old('health_station_id', $allocationPrefill['health_station_id'] ?? $formStationId) === (int) $stationOption->id)>
                                        {{ $stationOption->name }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <label>Batch Number
                            <input type="text" name="batch_number" maxlength="120"
                                value="{{ old('batch_number', $allocationPrefill['batch_number'] ?? $suggestedBatchNumber) }}"
                                required data-inventory-batch>
                        </label>
                        <label>Expiry Date
                            <input type="date" name="expires_at" min="{{ today()->toDateString() }}"
                                value="{{ old('expires_at', $defaultExpiryDate) }}" required>
                        </label>
                    </div>
                    <div class="form-actions"><button type="submit" class="btn btn-primary">Add stock</button></div>
                </form>
            </section>
        </div>
    @endif

    <script src="@versionedAsset('js/operations-inventory.js')" defer></script>
@endsection
