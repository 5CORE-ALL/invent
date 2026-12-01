@extends('layouts.vertical', ['title' => 'CRM Dashboard', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'CRM dashboard',
        'sub_title' => 'Follow-up overview',
    ])

    <style>
        .crm-badges { display: flex; flex-wrap: wrap; gap: 0.35rem; margin-bottom: 0.75rem; }
        .crm-badge { display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.2rem 0.75rem; border-radius: 999px; color: #fff; font-size: 0.82rem; line-height: 1.2; white-space: nowrap; background: #6c757d; }
        .crm-badge__label { font-weight: 500; opacity: 0.95; }
        .crm-badge__value { font-weight: 700; font-variant-numeric: tabular-nums; }
        .crm-badge--pending { background: #3b82f6; }
        .crm-badge--overdue { background: #dc3545; }
        .crm-badge--today { background: #f59e0b; }
        .crm-badge--completed { background: #20b99a; }
        .crm-badge--converted { background: #198754; }
        .crm-badge--rate { background: #6f42c1; }
    </style>
    <div class="crm-badges">
        <span class="crm-badge crm-badge--pending"><span class="crm-badge__label">Pending</span><span class="crm-badge__value">{{ $counts['pending'] }}</span></span>
        <span class="crm-badge crm-badge--overdue"><span class="crm-badge__label">Overdue</span><span class="crm-badge__value">{{ $counts['overdue'] }}</span></span>
        <span class="crm-badge crm-badge--today"><span class="crm-badge__label">Due today</span><span class="crm-badge__value">{{ $counts['today'] }}</span></span>
        <span class="crm-badge crm-badge--completed" title="Conversion (completed follow-ups)"><span class="crm-badge__label">Total completed</span><span class="crm-badge__value">{{ $conversion['completed_total'] }}</span></span>
        <span class="crm-badge crm-badge--converted" title="Conversion (completed follow-ups)"><span class="crm-badge__label">Converted</span><span class="crm-badge__value">{{ $conversion['converted'] }}</span></span>
        <span class="crm-badge crm-badge--rate" title="Conversion (completed follow-ups)"><span class="crm-badge__label">Conversion rate</span><span class="crm-badge__value">@if ($conversion['conversion_rate'] !== null){{ $conversion['conversion_rate'] }}%@else—@endif</span></span>
    </div>

    <div class="row">
        <div class="col-lg-6">
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Overdue (sample)</span>
                    <a href="{{ route('crm.follow-ups.index', ['status' => 'pending']) }}" class="btn btn-sm btn-light">All follow-ups</a>
                </div>
                <div class="card-body p-0">
                    <ul class="list-group list-group-flush">
                        @forelse ($lists['overdue'] as $f)
                            <li class="list-group-item">
                                <a href="{{ route('crm.follow-ups.show', $f) }}">{{ $f->title }}</a>
                                <span class="text-muted small"> · {{ $f->customer->name ?? '—' }}</span>
                            </li>
                        @empty
                            <li class="list-group-item text-muted">None</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card mb-3">
                <div class="card-header">Due today (sample)</div>
                <div class="card-body p-0">
                    <ul class="list-group list-group-flush">
                        @forelse ($lists['today'] as $f)
                            <li class="list-group-item">
                                <a href="{{ route('crm.follow-ups.show', $f) }}">{{ $f->title }}</a>
                                <span class="text-muted small"> · {{ $f->customer->name ?? '—' }}</span>
                            </li>
                        @empty
                            <li class="list-group-item text-muted">None</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection
