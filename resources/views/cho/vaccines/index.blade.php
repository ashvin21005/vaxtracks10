@extends('layouts.app')
@section('title', 'Vaccine Master List')
@section('content')
    <div class="page-header">
        <div>
            <p class="eyebrow">CHO administration</p>
            <h1 class="page-title">Vaccine master list</h1>
            <p class="page-subtitle">Manage vaccine names and availability for inventory and immunization records.</p>
        </div>
        <a href="{{ route('cho.vaccines.create') }}" class="btn btn-primary">Add vaccine</a>
    </div>

    <section class="panel operations-panel">
        <form method="GET" class="operations-filters vaccine-filters">
            <input type="search" name="search" value="{{ $search }}" placeholder="Search vaccine or target disease..." aria-label="Search vaccines">
            <select name="status" aria-label="Filter by status"><option value="">All statuses</option><option value="ACTIVE" @selected($status === 'ACTIVE')>Active</option><option value="INACTIVE" @selected($status === 'INACTIVE')>Inactive</option></select>
            <button class="btn btn-secondary" type="submit">Filter</button>
        </form>
        <div class="table-scroll">
            <table class="data-table operations-table vaccine-catalog-table">
                <thead>
                    <tr><th>Vaccine</th><th>Description</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    @forelse ($vaccines as $vaccine)
                        @php($info = $vaccine->description_parts)
                        <tr>
                            <td class="vaccine-cell">
                                <div class="vaccine-identity">
                                    <span class="vaccine-icon-badge" aria-hidden="true"><i data-lucide="syringe"></i></span>
                                    <div>
                                        <strong class="vaccine-name">{{ $vaccine->name }}</strong>
                                        @if ($info['clinical_name'])<span class="vaccine-clinical-name">{{ $info['clinical_name'] }}</span>@endif
                                    </div>
                                </div>
                            </td>
                            <td class="vaccine-description">
                                @if ($info['target'] || $info['doses'] || $info['overdue'])
                                    <div class="vaccine-meta">
                                        @if ($info['target'])<span class="vaccine-meta-pill vaccine-meta-pill--target">Target: {{ $info['target'] }}</span>@endif
                                        @if ($info['doses'])<span class="vaccine-meta-pill vaccine-meta-pill--doses">{{ $info['doses'] }}</span>@endif
                                        @if ($info['overdue'])<span class="vaccine-meta-pill vaccine-meta-pill--overdue">Overdue: {{ $info['overdue'] }}</span>@endif
                                    </div>
                                @endif
                                @if ($info['details'])
                                    <dl class="vaccine-schedule">
                                        @foreach ($info['details'] as $detail)
                                            <div>@if ($detail['label'])<dt>{{ $detail['label'] }}:</dt>@endif<dd>{{ $detail['value'] }}</dd></div>
                                        @endforeach
                                    </dl>
                                @endif
                                @if ($info['prose'])
                                    <p class="vaccine-prose">{!! nl2br(e($info['prose'])) !!}</p>
                                @endif
                                @if (! $vaccine->description)
                                    <span class="vaccine-prose vaccine-prose--empty">No description yet.</span>
                                @endif
                            </td>
                            <td><span class="status-pill status-{{ $vaccine->is_active ? 'good' : 'neutral' }}">{{ $vaccine->is_active ? 'ACTIVE' : 'INACTIVE' }}</span></td>
                            <td>
                                <div class="admin-row-actions vaccine-row-actions">
                                    <a href="{{ route('cho.vaccines.edit', $vaccine) }}" class="btn btn-sm btn-secondary">Edit</a>
                                    <form method="POST" action="{{ route('cho.vaccines.destroy', $vaccine) }}" data-confirm-message="Delete this vaccine? Vaccines linked to inventory or health records cannot be deleted.">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4">{{ $search !== '' || $status ? 'No vaccines match these filters.' : 'No vaccines are in the master list.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-footer">
            <span>{{ $vaccines->total() }} vaccines</span>
            {{ $vaccines->links('pagination::bootstrap-4') }}
        </div>
    </section>
@endsection
