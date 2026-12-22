@extends('layouts.vertical', ['title' => $title ?? 'Employee Activity'])

@section('css')
<style>
    .act-card { border: 1px solid rgba(0,0,0,.08); border-radius: 12px; background: #fff; }
    .period-stats {
        display: grid;
        gap: .5rem;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        margin-bottom: 1rem;
    }
    @media (min-width: 576px) {
        .period-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (min-width: 992px) {
        .period-stats { grid-template-columns: repeat(5, minmax(0, 1fr)); }
    }
    @media (max-width: 575.98px) {
        .period-stat { padding: .65rem .75rem; }
        .period-stat .value { font-size: 1.1rem; }
        .period-stat .label { font-size: .65rem; }
    }
    .period-stat {
        border-radius: 10px; padding: .85rem 1rem; background: #f8fafc;
        border: 1px solid #e2e8f0; height: 100%; min-width: 0;
    }
    .period-stat .label { font-size: .72rem; text-transform: uppercase; letter-spacing: .03em; color: #64748b; margin-bottom: .15rem; }
    .period-stat .value { font-size: 1.35rem; font-weight: 700; font-variant-numeric: tabular-nums; }
    .period-stat.active .value { color: #16a34a; }
    .period-stat.idle .value { color: #dc2626; }
    .period-stat.break .value { color: #ca8a04; }
    .period-stat.total .value { color: #0f172a; }
    .period-stat.pct .value { color: #2563eb; }
    .period-stat.input .value { color: #7c3aed; }
    .period-stat.input .value.is-empty { color: #94a3b8; font-weight: 500; }
    .act-summary .input strong, .act-summary .input span { color: #7c3aed; }
    .act-summary .input.is-empty strong, .act-summary .input.is-empty span { color: #94a3b8; }
    .day-focus-label { font-size: .78rem; color: #64748b; margin-bottom: .5rem; }
    .act-legend span { display: inline-flex; align-items: center; gap: .3rem; font-size: .72rem; color: #64748b; margin-right: .85rem; }
    .act-legend i { width: 10px; height: 10px; border-radius: 2px; display: inline-block; }
    .act-row-head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: .25rem; }
    .act-day { padding: 0; }
    .act-day-date { font-size: .82rem; font-weight: 600; color: #0f172a; white-space: nowrap; }
    .act-day-date .act-today { font-size: .65rem; font-weight: 600; color: #2563eb; margin-left: .35rem; }
    .act-clock { display: inline-flex; align-items: center; gap: .65rem; font-size: .75rem; font-weight: 500; color: #475569; margin-left: .75rem; }
    .act-clock .lbl { color: #94a3b8; font-weight: 600; font-size: .65rem; text-transform: uppercase; letter-spacing: .03em; margin-right: .15rem; }
    .act-clock .val { font-variant-numeric: tabular-nums; font-weight: 700; color: #0f172a; }
    .act-clock .val.is-live { color: #16a34a; }
    .act-clock .val.is-empty { color: #94a3b8; font-weight: 500; }
    .act-summary { display: flex; flex-wrap: wrap; gap: .85rem; font-size: .78rem; }
    .act-summary .item { white-space: nowrap; }
    .act-summary .item strong { font-weight: 700; }
    .act-summary .worked strong, .act-summary .worked span { color: #16a34a; }
    .act-summary .idle strong, .act-summary .idle span { color: #dc2626; }
    .act-summary .break strong, .act-summary .break span { color: #ca8a04; }
    .act-summary .total strong, .act-summary .total span { color: #0f172a; }
    /* One compact line per day: narrow number columns, the bar takes the remaining width. */
    .act-table-scroll { overflow-x: auto; }
    .act-table { min-width: 966px; }
    .act-cols {
        display: grid;
        /* alert+date | login | logout | active | idle | break | clk/min | key/min | bar */
        grid-template-columns: 110px 70px 70px 46px 38px 46px 58px 58px 56px minmax(280px, 1fr);
        gap: .3rem; align-items: center;
    }
    .act-cols-head {
        padding: .45rem 0; margin-bottom: .15rem;
        border-bottom: 2px solid #e2e8f0;
        font-size: .66rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #64748b;
    }
    .act-cols-head .c-active { color: #16a34a; }
    .act-cols-head .c-idle { color: #dc2626; }
    .act-cols-head .c-break { color: #ca8a04; }
    .act-cols-head .c-input { color: #7c3aed; }
    .act-cols-head .c-axis { position: relative; min-height: 1.1em; font-weight: 600; color: #94a3b8; letter-spacing: 0; }
    .act-cols-head .c-axis span { position: absolute; top: 0; transform: translateX(-50%); }
    .act-cols-head .c-axis span.is-first { transform: none; }
    .act-cols-head .c-axis span.is-last { transform: translateX(-100%); }
    .act-cols-head > div { white-space: nowrap; overflow: hidden; text-overflow: clip; }
    .act-cols-row { padding: .3rem 0; font-size: .76rem; font-variant-numeric: tabular-nums; border-bottom: 1px solid #f1f5f9; }
    .act-cols-row > div { white-space: nowrap; }
    .act-cols-row .c-date { display: flex; align-items: center; gap: .25rem; font-weight: 700; color: #0f172a; min-width: 0; }
    .act-cols-row .c-date .act-today { font-size: .55rem; font-weight: 700; color: #2563eb; text-transform: uppercase; }
    .act-cols-row .c-date .day-alert-tri svg { width: 15px; height: 15px; }
    .act-cols-row .c-note { font-size: .55rem; font-weight: 500; color: #94a3b8; }
    .act-cols-row .c-time { font-weight: 600; color: #0f172a; }
    .act-cols-row .c-time.is-live { color: #16a34a; }
    .act-cols-row .c-time.is-empty, .act-cols-row .c-input.is-empty { color: #94a3b8; font-weight: 500; }
    .act-cols-row .c-active { color: #16a34a; font-weight: 700; }
    .act-cols-row .c-idle { color: #dc2626; font-weight: 700; }
    .act-cols-row .c-break { color: #ca8a04; font-weight: 700; }
    .act-cols-row .c-input { color: #7c3aed; font-weight: 700; }
    .act-cols-head .c-shots { color: #0369a1; }
    .act-cols-row .c-shots { font-weight: 700; color: #0369a1; }
    .act-cols-row .c-shots a { color: inherit; text-decoration: none; }
    .act-cols-row .c-shots a:hover { text-decoration: underline; }
    .act-cols-row .c-shots.is-empty { color: #94a3b8; font-weight: 500; }
    .day-alert-count { min-width: 16px; height: 16px; padding: 0 .25rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: .66rem; font-weight: 700; line-height: 1; color: #fff; background: #dc2626; }
    .day-alert-count.yellow { background: #ca8a04; }
    .day-alert-tri { display: inline-flex; align-items: center; gap: .2rem; line-height: 1; text-decoration: none; filter: drop-shadow(0 1px 1px rgba(127, 29, 29, .25)); }
    .day-alert-tri:hover { transform: scale(1.15); }
    .day-alert-tri.red { animation: fraudTriPulse 1.6s ease-in-out infinite; }
    .day-alert-tri svg { display: block; }
    .late-tri { display: inline-flex; line-height: 1; cursor: help; filter: drop-shadow(0 1px 1px rgba(124, 45, 18, .25)); }
    .late-tri svg { display: block; }
    .act-track { position: relative; height: 22px; background: #fff; border: 1px solid #e2e8f0; border-radius: 2px; overflow: hidden; }
    .act-track-grid {
        position: absolute; inset: 0; z-index: 3; pointer-events: none; /* above the bars, so hours are readable on them */
        /* Hourly lines, with a darker line at every labelled step. Defaults to a 24h day (4h labels);
           a shift window overrides --hour-pct / --step-pct inline. */
        --hour-pct: 4.16667%; --step-pct: 16.6667%;
        background:
            repeating-linear-gradient(90deg, transparent, transparent calc(var(--step-pct) - 1px), rgba(15,23,42,.45) calc(var(--step-pct) - 1px), rgba(15,23,42,.45) var(--step-pct)),
            repeating-linear-gradient(90deg, transparent, transparent calc(var(--hour-pct) - 1px), rgba(15,23,42,.20) calc(var(--hour-pct) - 1px), rgba(15,23,42,.20) var(--hour-pct));
    }
    .low-input-tri { position: absolute; top: 50%; z-index: 4; transform: translate(-50%, -50%); line-height: 0; cursor: help; filter: drop-shadow(0 1px 1px rgba(124, 45, 18, .4)); }
    .act-seg { position: absolute; top: 0; bottom: 0; min-width: 2px; z-index: 1; }
    .act-seg.idle, .act-seg.break { z-index: 2; }
    .act-apps { display: flex; flex-wrap: wrap; gap: .4rem; }
    .act-app-chip { font-size: .72rem; padding: .2rem .55rem; border-radius: 999px; background: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }
    .act-app-chip strong { color: #0f172a; }
    .act-app-chip.warn { background: #fff7ed; border-color: #fdba74; color: #9a3412; }
    .act-app-chip.warn strong { color: #c2410c; }
    .act-app-meta { font-size: .68rem; color: #94a3b8; margin-top: .15rem; }
    .app-split { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 1.25rem; }
    @media (max-width: 768px) { .app-split { grid-template-columns: minmax(0, 1fr); } }
    .app-part-title { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #64748b; margin-bottom: .6rem; }
    .app-pie-wrap { display: flex; align-items: center; gap: 1.25rem; flex-wrap: wrap; }
    .app-pie { width: 190px; height: 190px; border-radius: 50%; position: relative; flex-shrink: 0; }
    .app-pie-hole {
        position: absolute; inset: 28%; border-radius: 50%; background: #fff;
        display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center;
    }
    .app-pie-total { font-size: .95rem; font-weight: 700; color: #0f172a; line-height: 1.1; }
    .app-pie-sub { font-size: .62rem; color: #94a3b8; text-transform: uppercase; letter-spacing: .04em; }
    .app-pie-legend { list-style: none; margin: 0; padding: 0; flex: 1; min-width: 160px; display: flex; flex-direction: column; gap: .3rem; }
    .app-pie-legend li { display: flex; align-items: center; gap: .45rem; font-size: .76rem; color: #334155; }
    .app-pie-legend i { width: 10px; height: 10px; border-radius: 2px; flex-shrink: 0; }
    .app-pie-legend .nm { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .app-pie-legend .pc { color: #64748b; font-variant-numeric: tabular-nums; }
    .app-usage-table tr.sub-row td { background: #f8fafc; color: #475569; font-size: .72rem; padding-top: .15rem; padding-bottom: .15rem; }
    .app-usage-table tr.sub-row .sub-name { padding-left: 1.6rem; }
    .app-usage-table tr.sub-row .sub-arrow { color: #94a3b8; margin-right: .3rem; }
    .app-usage-scroll { max-height: 420px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 8px; }
    .app-usage-table { width: 100%; border-collapse: collapse; font-size: .8rem; font-variant-numeric: tabular-nums; }
    .app-usage-table th { position: sticky; top: 0; background: #f8fafc; padding: .4rem .65rem; font-size: .66rem; text-transform: uppercase; letter-spacing: .04em; color: #64748b; border-bottom: 1px solid #e2e8f0; }
    .app-usage-table td { padding: .4rem .65rem; border-bottom: 1px solid #f1f5f9; color: #0f172a; }
    .app-usage-table tr:last-child td { border-bottom: 0; }
    .app-usage-table tr.warn td { color: #9a3412; background: #fff7ed; }
    .app-usage-table .dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: .5rem; vertical-align: middle; }
    .shot-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: .75rem; }
    .shot-card {
        border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden;
        background: #fff; text-decoration: none; color: inherit;
        transition: box-shadow .15s, border-color .15s;
    }
    .shot-card:hover { border-color: #94a3b8; box-shadow: 0 4px 12px rgba(0,0,0,.08); }
    .shot-card img { width: 100%; height: 120px; object-fit: cover; display: block; background: #f1f5f9; }
    .shot-body { padding: .4rem .5rem .45rem; }
    .shot-time { font-size: .72rem; font-weight: 700; color: #0f172a; }
    .shot-app { font-size: .68rem; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-bottom: .25rem; }
    .shot-bar { height: 4px; border-radius: 999px; background: #e2e8f0; overflow: hidden; }
    .shot-bar > span { display: block; height: 100%; border-radius: 999px; }
    .shot-pct { font-size: .65rem; color: #64748b; margin-top: .15rem; }
    .shot-loader {
        display: flex; align-items: center; justify-content: center; gap: .5rem;
        padding: 1rem; color: #64748b; font-size: .82rem;
    }
    .shot-loader .spinner {
        width: 22px; height: 22px;
        border: 2px solid #e2e8f0; border-top-color: var(--bs-primary, #0d6efd);
        border-radius: 50%; animation: shotSpin .7s linear infinite;
    }
    @keyframes shotSpin { to { transform: rotate(360deg); } }
    .shot-end { padding: .75rem; text-align: center; font-size: .78rem; color: #94a3b8; }
    .act-live-dot { width: 7px; height: 7px; border-radius: 50%; background: #22c55e; display: inline-block; margin-right: .2rem; animation: actPulse 2s infinite; vertical-align: middle; }
    @keyframes actPulse { 0%,100%{opacity:1} 50%{opacity:.35} }
    .shot-open-dot {
        width: 10px; height: 10px; border-radius: 50%; background: #0d9488;
        box-shadow: 0 0 0 3px rgba(13,148,136,.2); display: inline-block;
    }
    .fraud-panel.fp-high { border-color: #fca5a5; background: #fef2f2; }
    .fraud-panel.fp-medium { border-color: #fdba74; background: #fff7ed; }
    .fraud-panel.fp-low { border-color: #fde68a; background: #fffbeb; }
    .fp-badge { font-size: .68rem; font-weight: 700; padding: .15rem .5rem; border-radius: 999px; letter-spacing: .02em; }
    .fp-badge.high { background: #dc2626; color: #fff; }
    .fp-badge.medium { background: #ea580c; color: #fff; }
    .fp-badge.low { background: #ca8a04; color: #fff; }
    .fp-badge.clear { background: #e2e8f0; color: #475569; }
    .fp-list { display: flex; flex-direction: column; gap: .5rem; }
    .fp-item { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; background: #fff; border: 1px solid #e2e8f0; border-left-width: 4px; border-radius: 8px; padding: .55rem .75rem; }
    .fp-item.high { border-left-color: #dc2626; }
    .fp-item.medium { border-left-color: #ea580c; }
    .fp-item.low { border-left-color: #ca8a04; }
    .fp-item-title { font-weight: 600; font-size: .88rem; color: #0f172a; }
    .fp-item-detail { font-size: .8rem; color: #475569; margin-top: .15rem; }
    .fp-item-actions { display: flex; gap: .35rem; flex-shrink: 0; }
    .fp-sev { font-size: .62rem; font-weight: 700; padding: .1rem .4rem; border-radius: 4px; color: #fff; margin-right: .3rem; }
    .fp-sev.high { background: #dc2626; }
    .fp-sev.medium { background: #ea580c; }
    .fp-sev.low { background: #ca8a04; }
</style>
@endsection

@section('content')
@php
    $periodStats = $period;
    $activityDays = $activity_days['days'] ?? [];
    $activityAxis = $activity_days['axis_hours'] ?? ($day['axis_hours'] ?? []);
    $activityAxisInfo = $activity_days['axis'] ?? null;
    $activityAxisTicks = $activityAxisInfo['ticks'] ?? collect($activityAxis)->values()->map(fn ($label, $i) => ['label' => $label, 'pct' => round($i * 100 / max(1, count($activityAxis)), 3)])->all();
    $activityIsShift = !empty($activityAxisInfo['is_shift']);
    $activityRangeLabel = $activity_days['range_label'] ?? \Carbon\Carbon::parse($date)->format('D, M j, Y');
    // Clicks and keystrokes for the whole period: the sum of the days below.
    $periodClicks = (int) collect($activityDays)->sum('click_count');
    $periodKeys = (int) collect($activityDays)->sum('key_count');
    $periodInputTracked = collect($activityDays)->contains(fn ($d) => !empty($d['input_tracked']));
    $periodInputHasActivity = collect($activityDays)->contains(fn ($d) => !empty($d['input_has_activity']));
    $noInputTip = 'Agent sent no click/keyboard data (update the desktop agent and allow Accessibility / Input Monitoring)';
    // Average per active minute across the selected period only.
    $periodActiveMinutes = max(0, (int) ($periodStats['active_seconds'] ?? 0)) / 60;
    $avgClicksPerMin = $periodActiveMinutes > 0 ? $periodClicks / $periodActiveMinutes : 0;
    $avgKeysPerMin = $periodActiveMinutes > 0 ? $periodKeys / $periodActiveMinutes : 0;
@endphp
<div class="container-fluid" id="employeeActivity"
     data-csrf="{{ csrf_token() }}">

    <div class="row mb-3">
        <div class="col-12">
            <div class="act-card p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        @if(\App\Support\AttendanceAccess::canViewSummary())
                        <a href="{{ route('attendance.summary', array_filter(['team' => request('team'), 'executive' => request('executive'), 'range' => $period_key ?? 'custom', 'from' => $from, 'to' => $to, 'timezone' => $timezone, 'day_reset' => $day_reset])) }}" class="small text-muted">← Team Monitoring</a>
                        @else
                        <span class="small text-muted">Team Monitoring · My working hours</span>
                        @endif
                        <h4 class="mb-0 mt-1">
                            @if($day['is_live'])
                                <span class="act-live-dot"></span>
                            @endif
                            {{ $employee->name }}
                            @include('attendance.partials.fraud-alert', ['alert' => $fraud_alert ?? null, 'href' => '#fraudPanel'])
                        </h4>
                        <div class="text-muted small">{{ $employee->email }} · {{ $employee->designation ?? '—' }}</div>
                    </div>
                    <form method="get" class="d-flex flex-wrap align-items-end gap-2" id="filterForm">
                        <div>
                            <label class="form-label small text-muted mb-0">Period</label>
                            <select name="period" class="form-select form-select-sm" id="periodSelect">
                                @foreach($period_options as $opt)
                                <option value="{{ $opt['value'] }}" {{ ($period_key ?? 'today') === $opt['value'] ? 'selected' : '' }}>{{ $opt['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div id="customRangeFields" class="d-flex flex-wrap align-items-end gap-2 {{ ($period_key ?? '') === 'custom' ? '' : 'd-none' }}">
                            <div>
                                <label class="form-label small text-muted mb-0">From</label>
                                <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm">
                            </div>
                            <div>
                                <label class="form-label small text-muted mb-0">To</label>
                                <input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm">
                            </div>
                        </div>
                        <div>
                            <label class="form-label small text-muted mb-0">Day reset</label>
                            <select name="day_reset" class="form-select form-select-sm">
                                @foreach(\App\Services\Attendance\AttendanceTimelineService::dayResetOptions($timezone) as $reset => $label)
                                <option value="{{ $reset }}" {{ $day_reset === $reset ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label small text-muted mb-0">Timezone</label>
                            <select name="timezone" class="form-select form-select-sm">
                                @foreach(\App\Services\Attendance\AttendanceTimelineService::timezoneOptions() as $tz => $label)
                                <option value="{{ $tz }}" {{ $timezone === $tz ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="btnRefresh">
                            <i class="ri-refresh-line"></i> Refresh
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @php
        $fraudReasons = $fraud_detail['reasons'] ?? [];
        $fraudLevel = $fraud_detail['level'] ?? null;
    @endphp
    <div class="row mb-3" id="fraudPanel">
        <div class="col-12">
            <div class="act-card p-3 fraud-panel {{ $fraudLevel ? 'fp-'.$fraudLevel : 'fp-clear' }}"
                 data-checkup-url="{{ route('attendance.checkup', $employee) }}"
                 data-review-base="{{ url('/attendance/flags') }}">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <h6 class="mb-0 d-flex align-items-center gap-2">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.2 23.2 21.6H0.8z" fill="{{ $fraudLevel ? '#dc2626' : '#94a3b8' }}"/><rect x="11" y="8.6" width="2" height="6.4" rx="1" fill="#fff"/><circle cx="12" cy="17.9" r="1.2" fill="#fff"/></svg>
                        Fraud checkup
                        @if($fraudLevel)
                            <span class="fp-badge {{ $fraudLevel }}">{{ strtoupper($fraudLevel) }} RISK · {{ $fraud_detail['count'] }} open</span>
                        @else
                            <span class="fp-badge clear">All clear</span>
                        @endif
                    </h6>
                    <button type="button" class="btn btn-sm btn-outline-danger" id="btnRunCheckup">
                        <i class="ri-shield-check-line"></i> Run checkup now
                    </button>
                </div>
                @if(empty($fraudReasons))
                    <p class="text-muted small mb-0">No open fraud alerts in the last {{ $lookback_days }} days. The checkup re-runs every hour and looks for fake activity (mouse jigglers, auto-clickers), missing screen captures and endless sessions.</p>
                @else
                    <div class="fp-list">
                        @foreach($fraudReasons as $reason)
                        <div class="fp-item {{ $reason['severity'] }}" data-flag-ids="{{ implode(',', $reason['flag_ids']) }}">
                            <div class="fp-item-main">
                                <div class="fp-item-title">
                                    <span class="fp-sev {{ $reason['severity'] }}">{{ strtoupper($reason['severity']) }}</span>
                                    {{ $reason['verdict'] ?? $reason['label'] }}
                                    <span class="text-muted fw-normal small">· {{ implode(', ', $reason['dates']) }}</span>
                                </div>
                                @if(!empty($reason['facts']))
                                <ul class="fp-item-detail mb-1 ps-3">
                                    @foreach($reason['facts'] as $fact)<li>{{ $fact }}</li>@endforeach
                                </ul>
                                @else
                                <div class="fp-item-detail">{{ $reason['detail'] }}</div>
                                @endif
                                @if(!empty($reason['meaning']))<div class="fp-item-detail"><strong>What it means:</strong> {{ $reason['meaning'] }}</div>@endif
                                @if(!empty($reason['check']))<div class="fp-item-detail"><strong>What to check:</strong> {{ $reason['check'] }}</div>@endif
                            </div>
                            @if($can_review_flags)
                            <div class="fp-item-actions">
                                <button type="button" class="btn btn-sm btn-outline-secondary fp-review" data-status="reviewed" title="Looked into it: confirmed / handled">Reviewed</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary fp-review" data-status="dismissed" title="False alarm: hide this alert">Dismiss</button>
                            </div>
                            @endif
                        </div>
                        @endforeach
                    </div>
                    <p class="text-muted small mt-2 mb-0">Alerts from the last {{ $lookback_days }} days. Reviewed or dismissed alerts no longer show the red triangle.</p>
                @endif
            </div>
        </div>
    </div>

    <div class="period-stats">
        <div class="period-stat active">
            <div class="label">Total Active</div>
            <div class="value">{{ $periodStats['active_label'] }}</div>
        </div>
        <div class="period-stat idle">
            <div class="label">Total Idle</div>
            <div class="value">{{ $periodStats['idle_label'] }} <span class="small fw-normal text-muted" title="Number of separate idle episodes">· {{ number_format((int) ($periodStats['idle_count'] ?? 0)) }}x</span></div>
        </div>
        <div class="period-stat pct">
            <div class="label">Active %</div>
            <div class="value">{{ $periodStats['active_percent'] }}%</div>
        </div>
        <div class="period-stat input" title="Average mouse clicks per active minute for {{ $from }} → {{ $to }}">
            <div class="label">Avg CLK</div>
            @if($periodActiveMinutes > 0)
            <div class="value">{{ number_format($avgClicksPerMin, 1) }}</div>
            @else
            <div class="value is-empty" title="{{ $periodInputTracked ? 'No active time in this period' : 'No click data in this period' }}">—</div>
            @endif
        </div>
        <div class="period-stat input" title="Average keystrokes per active minute for {{ $from }} → {{ $to }}">
            <div class="label">Avg Key</div>
            @if($periodActiveMinutes > 0)
            <div class="value">{{ number_format($avgKeysPerMin, 1) }}</div>
            @else
            <div class="value is-empty" title="{{ $periodInputTracked ? 'No active time in this period' : 'No keyboard data in this period' }}">—</div>
            @endif
        </div>
    </div>

    <div class="row g-2 mb-3">
        <div class="col-12">
            <div class="act-card p-3">
                <h6 class="mb-2"><i class="ri-apps-line me-1"></i> Site-wise usage <span class="text-muted fw-normal small">· websites, plus other desktop apps · active hours only (idle and break time are not counted)</span></h6>
                @if(count($desktop_apps) > 0)
                @php
                    $fmtHm = function (int $minutes): string {
                        $minutes = max(0, $minutes);
                        return intdiv($minutes, 60).'h '.($minutes % 60).'m';
                    };
                    $appPalette = ['#2563eb', '#16a34a', '#f59e0b', '#dc2626', '#7c3aed', '#0891b2', '#db2777', '#65a30d', '#ea580c', '#475569'];
                    $appsTotalMin = (int) collect($desktop_apps)->sum('est_minutes');
                    $pieTop = collect($desktop_apps)->sortByDesc('est_minutes')->values();
                    // Pie: the biggest 9 real rows; the "Everything else" remainder row is folded into "Others".
                    $pieNamed = $pieTop->reject(fn ($a) => ($a['kind'] ?? '') === 'other')->values();
                    $pieSlices = $pieNamed->take(9)->map(fn ($a) => ['name' => $a['app'], 'min' => (int) $a['est_minutes']])->all();
                    $otherMin = (int) $pieNamed->slice(9)->sum('est_minutes')
                        + (int) $pieTop->filter(fn ($a) => ($a['kind'] ?? '') === 'other')->sum('est_minutes');
                    if ($otherMin > 0) {
                        $pieSlices[] = ['name' => 'Others', 'min' => $otherMin];
                    }
                    $stops = [];
                    $acc = 0.0;
                    foreach ($pieSlices as $i => &$slice) {
                        $slice['color'] = $appPalette[$i % count($appPalette)];
                        $slice['pct'] = $appsTotalMin > 0 ? ($slice['min'] / $appsTotalMin) * 100 : 0;
                        $from = $acc;
                        $acc += $slice['pct'];
                        $stops[] = $slice['color'].' '.round($from, 3).'% '.round($acc, 3).'%';
                    }
                    unset($slice);
                    $pieGradient = implode(', ', $stops);
                    $appColor = collect($pieSlices)->pluck('color', 'name')->all();
                @endphp
                <div class="app-split">
                    <div class="app-part app-part-pie">
                        <div class="app-part-title">1. Share of time</div>
                        <div class="app-pie-wrap">
                            <div class="app-pie" style="background: conic-gradient({{ $pieGradient }});" role="img" aria-label="Desktop app usage pie chart">
                                <div class="app-pie-hole">
                                    <div class="app-pie-total">{{ $fmtHm($appsTotalMin) }}</div>
                                    <div class="app-pie-sub">active</div>
                                </div>
                            </div>
                            <ul class="app-pie-legend">
                                @foreach($pieSlices as $slice)
                                <li><i style="background: {{ $slice['color'] }}"></i><span class="nm">{{ $slice['name'] }}</span><span class="pc">{{ number_format($slice['pct'], 1) }}%</span></li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                    <div class="app-part app-part-list">
                        <div class="app-part-title">2. Usage per site</div>
                        <div class="app-usage-scroll">
                            <table class="app-usage-table">
                                <thead>
                                    <tr><th>Site</th><th class="text-end">Time</th><th class="text-end">Share</th></tr>
                                </thead>
                                <tbody>
                                    @foreach($pieTop as $app)
                                    @php $share = $appsTotalMin > 0 ? ($app['est_minutes'] / $appsTotalMin) * 100 : 0; @endphp
                                    <tr class="{{ $app['is_unproductive'] ? 'warn' : '' }}" title="{{ $app['top_window'] ? 'Top window: '.$app['top_window'] : '' }}">
                                        <td><i class="dot" style="background: {{ $appColor[$app['app']] ?? '#cbd5e1' }}"></i>{{ $app['app'] }}@if(($app['kind'] ?? 'site') === 'app') <span class="text-muted small">(app)</span>@elseif(($app['kind'] ?? '') === 'page') <span class="text-muted small">(page)</span>@endif</td>
                                        <td class="text-end fw-bold">{{ $fmtHm((int) $app['est_minutes']) }}</td>
                                        <td class="text-end text-muted">{{ number_format($share, 1) }}%</td>
                                    </tr>
                                    @foreach(($app['children'] ?? []) as $child)
                                    @php $childShare = $appsTotalMin > 0 ? ($child['est_minutes'] / $appsTotalMin) * 100 : 0; @endphp
                                    <tr class="sub-row">
                                        <td class="sub-name"><span class="sub-arrow">↳</span>{{ $child['page'] }}@if(($child['kind'] ?? '') === 'app') <span class="text-muted small">(app)</span>@elseif(($child['kind'] ?? '') === 'page') <span class="text-muted small">(page)</span>@endif</td>
                                        <td class="text-end">{{ $fmtHm((int) $child['est_minutes']) }}</td>
                                        <td class="text-end text-muted">{{ number_format($childShare, 1) }}%</td>
                                    </tr>
                                    @endforeach
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                @else
                <p class="text-muted small mb-0">No desktop app activity in this period. Data is collected by the desktop agent while clocked in.</p>
                @endif
            </div>
        </div>
    </div>

    <div class="row mb-3">
        <div class="col-12">
            <div class="act-card p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <h6 class="mb-0">Activity</h6>
                    <div class="act-legend">
                        <span><i style="background:#22c55e"></i> Working</span>
                        <span><i style="background:#ef4444"></i> Idle</span>
                        <span><i style="background:#eab308"></i> Break</span>
                    </div>
                </div>

                <div class="day-focus-label">
                    Timeline for <strong>{{ $activityRangeLabel }}</strong>
                    @if($from !== $to)
                    · {{ count($activityDays) }} days
                    @endif
                    · {{ \App\Services\Attendance\AttendanceTimelineService::dayResetOptions($timezone)[$day_reset] ?? ($day_reset.' to next day') }}
                </div>

                <div class="act-table-scroll">
                <div class="act-table">
                <div class="act-cols act-cols-head">
                    <div>Date</div>
                    <div>Login</div>
                    <div>Logout</div>
                    <div class="c-active">Active</div>
                    <div class="c-idle">Idle</div>
                    <div class="c-break">Break</div>
                    <div class="c-input" title="Average clicks per active minute">Clk/min</div>
                    <div class="c-input" title="Average keystrokes per active minute">Key/min</div>
                    <div class="c-shots" title="Screenshots captured that day (click to open)">Shots</div>
                    <div class="c-axis" title="{{ $activityIsShift ? 'Shift window only (clock-in is not allowed outside the shift)' : 'Timeline (hours)' }}">
                        @foreach($activityAxisTicks as $tick)
                        <span class="{{ $loop->first ? 'is-first' : '' }} {{ ($tick['pct'] ?? 0) > 96 ? 'is-last' : '' }}" style="left: {{ $tick['pct'] }}%">{{ $tick['label'] }}</span>
                        @endforeach
                    </div>
                </div>

                @forelse($activityDays as $activityDay)
                @php
                    $dayStats = $activityDay['stats'];
                    $loginLabel = $activityDay['login_label'] ?? '—';
                    $logoutLabel = $activityDay['logout_label'] ?? '—';
                    $dayActiveMin = max(0, (int) ($dayStats['worked_seconds'] ?? 0)) / 60;
                    $avgClicksCell = '—';
                    $avgKeysCell = '—';
                    if (!empty($activityDay['input_tracked'])) {
                        $clicksCell = number_format((int) ($activityDay['click_count'] ?? 0));
                        $keysCell = number_format((int) ($activityDay['key_count'] ?? 0));
                        if ($dayActiveMin > 0) {
                            $avgClicksCell = number_format(((int) ($activityDay['click_count'] ?? 0)) / $dayActiveMin, 1);
                            $avgKeysCell = number_format(((int) ($activityDay['key_count'] ?? 0)) / $dayActiveMin, 1);
                        }
                        $inputEmpty = false;
                        $inputTip = '';
                    } elseif (!empty($activityDay['input_has_activity']) || $dayActiveMin > 0) {
                        // Agent reported no click/key counts: shown as 0, not as "no data".
                        $clicksCell = '0'; $keysCell = '0'; $avgClicksCell = '0.0'; $avgKeysCell = '0.0';
                        $inputEmpty = false; $inputTip = '';
                    } else {
                        $clicksCell = '—'; $keysCell = '—'; $inputEmpty = true; $inputTip = 'No activity recorded that day';
                    }
                @endphp
                @php
                    $dayAlert = (\App\Support\AttendanceAccess::canSeeFraudAlerts() ? ($day_alerts[$activityDay['date']] ?? null) : null);
                    $triFill = ($dayAlert['tone'] ?? '') === 'red' ? '#dc2626' : '#eab308';
                    $triStroke = ($dayAlert['tone'] ?? '') === 'red' ? '#991b1b' : '#a16207';
                    // "(prev day)" / "(next day)" shortened to PD / ND so the time column can stay narrow.
                    $smallNote = fn (string $label) => preg_replace_callback(
                        '/\s*\((prev|next) day\)/',
                        fn ($m) => ' <small class="c-note" title="'.($m[1] === 'prev' ? 'Previous day' : 'Next day').'">'.($m[1] === 'prev' ? 'PD' : 'ND').'</small>',
                        e($label)
                    );
                    $lateJoin = $activityDay['late_join'] ?? null;
                @endphp
                <div class="act-day">
                    <div class="act-cols act-cols-row">
                        <div class="c-date">
                            @if($dayAlert)
                            <a href="#fraudPanel" class="day-alert-tri {{ $dayAlert['tone'] }}"
                               title="{{ $dayAlert['tooltip'] }}"
                               aria-label="{{ $dayAlert['tooltip'] }}">
                                <svg width="15" height="15" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M12 2.2 23.2 21.6H0.8z" fill="{{ $triFill }}" stroke="{{ $triStroke }}" stroke-width="1.2" stroke-linejoin="round"/>
                                    <rect x="11" y="8.6" width="2" height="6.4" rx="1" fill="#fff"/>
                                    <circle cx="12" cy="17.9" r="1.2" fill="#fff"/>
                                </svg>
                                <span class="day-alert-count {{ $dayAlert['tone'] }}">{{ (int) ($dayAlert['count'] ?? 1) }}</span>
                            </a>
                            @endif
                            @if(!empty($lateJoin['late']))
                            <span class="late-tri" title="{{ $lateJoin['tooltip'] }}" aria-label="{{ $lateJoin['tooltip'] }}">
                                <svg width="15" height="15" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M12 2.2 23.2 21.6H0.8z" fill="#f97316" stroke="#c2410c" stroke-width="1.2" stroke-linejoin="round"/>
                                    <rect x="11" y="8.6" width="2" height="6.4" rx="1" fill="#fff"/>
                                    <circle cx="12" cy="17.9" r="1.2" fill="#fff"/>
                                </svg>
                            </span>
                            @endif
                            @if($activityDay['is_live'])<span class="act-live-dot"></span>@endif
                            <span>{{ $activityDay['date_label'] }}</span>
                            @if(!empty($activityDay['is_today']))<span class="act-today">Today</span>@endif
                        </div>
                        <div class="c-time {{ $loginLabel === '—' ? 'is-empty' : '' }}">{!! $smallNote($loginLabel) !!}</div>
                        <div class="c-time {{ $logoutLabel === 'Live' ? 'is-live' : ($logoutLabel === '—' ? 'is-empty' : '') }}">{!! $smallNote($logoutLabel) !!}</div>
                        <div class="c-active">{{ $dayStats['worked_label'] }}</div>
                        <div class="c-idle">{{ $dayStats['idle_label'] }}</div>
                        <div class="c-break">{{ $dayStats['break_label'] }}</div>
                        <div class="c-input {{ $avgClicksCell === '—' ? 'is-empty' : '' }}" title="{{ $inputTip ?: 'Average clicks per active minute that day' }}">{{ $avgClicksCell }}</div>
                        <div class="c-input {{ $avgKeysCell === '—' ? 'is-empty' : '' }}" title="{{ $inputTip ?: 'Average keystrokes per active minute that day' }}">{{ $avgKeysCell }}</div>
                        @php
                            $shotCount = (int) ($activityDay['screenshot_count'] ?? 0);
                            $shotUrl = url('/attendance/employee/'.$employee->id.'/captures').'?'.http_build_query(['date' => $activityDay['date'], 'timezone' => $timezone, 'day_reset' => $day_reset]);
                        @endphp
                        <div class="c-shots {{ $shotCount === 0 ? 'is-empty' : '' }}">
                            @if($shotCount > 0)
                            <a href="{{ $shotUrl }}" target="_blank" rel="noopener" title="Open {{ $shotCount }} screenshots for {{ $activityDay['date_label'] }}"><i class="ri-camera-line"></i> {{ number_format($shotCount) }}</a>
                            @else
                            <span title="No screenshots captured">0</span>
                            @endif
                        </div>
                        <div class="act-track">
                            <div class="act-track-grid" aria-hidden="true" style="--hour-pct: {{ $activityAxisInfo['hour_pct'] ?? 4.1667 }}%; --step-pct: {{ $activityAxisInfo['step_pct'] ?? 16.6667 }}%;"></div>
                            @foreach($activityDay['segments'] as $seg)
                            @php
                                $color = $seg['color'] ?? ($seg['state'] === 'idle' ? '#ef4444' : ($seg['state'] === 'break' ? '#eab308' : '#22c55e'));
                                $segTip = $activityDay['date_label'].' · '.ucfirst($seg['state']).' · '.$seg['start_label'].' – '.$seg['end_label'];
                                if ($seg['state'] !== 'break') {
                                    if (!empty($seg['input_known'])) {
                                        $segTip .= ' · Clicks/min '.number_format((float) ($seg['clicks_per_min'] ?? 0), 1).' · Keys/min '.number_format((float) ($seg['keys_per_min'] ?? 0), 1);
                                    } else {
                                        $segTip .= ' · Clicks/min 0.0 · Keys/min 0.0';
                                    }
                                    if (!empty($seg['low_input'])) {
                                        $lowTip = 'Low input: only '.number_format((int) $seg['click_count']).' clicks and '.number_format((int) $seg['key_count']).' keys in '.(int) ($seg['span_minutes'] ?? 0).' min of working time ('.$seg['start_label'].' – '.$seg['end_label'].')';
                                        $segTip .= ' · ⚠ '.$lowTip;
                                    }
                                }
                            @endphp
                            <div class="act-seg {{ $seg['state'] }}"
                                 style="left:{{ $seg['start_pct'] }}%;width:{{ max($seg['width_pct'], 0.12) }}%;background-color:{{ $color }}"
                                 title="{{ $segTip }}"></div>
                            @if(!empty($seg['low_input']))
                            <span class="low-input-tri" style="left:{{ $seg['start_pct'] + $seg['width_pct'] / 2 }}%" title="{{ $lowTip }}">
                                <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M12 2.2 23.2 21.6H0.8z" fill="#f97316" stroke="#c2410c" stroke-width="1.4" stroke-linejoin="round"/>
                                    <rect x="11" y="8.6" width="2" height="6.4" rx="1" fill="#fff"/>
                                    <circle cx="12" cy="17.9" r="1.2" fill="#fff"/>
                                </svg>
                            </span>
                            @endif
                            @endforeach
                        </div>
                    </div>
                </div>
                @empty
                <p class="text-muted small mb-0">No activity days in this period.</p>
                @endforelse
                </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row mb-3" id="screenshots">
        <div class="col-12">
            <div class="act-card p-3">
                <a href="{{ url('/attendance/employee/'.$employee->id.'/captures').'?'.http_build_query(['date' => $date, 'timezone' => $timezone, 'day_reset' => $day_reset]) }}"
                   target="_blank" rel="noopener" class="d-inline-flex align-items-center gap-2 text-decoration-none">
                    <span class="shot-open-dot" aria-hidden="true"></span>
                    <span><i class="ri-camera-line me-1"></i> Open all screen captures</span>
                    <span class="text-muted fw-normal small">— {{ \Carbon\Carbon::parse($date)->format('M j, Y') }} (new tab)</span>
                </a>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
<script>
(function() {
    const root = document.getElementById('employeeActivity');
    const csrf = root.dataset.csrf;

    document.getElementById('btnRefresh')?.addEventListener('click', function() {
        location.reload();
    });

    // --- Fraud checkup panel -------------------------------------------------------------
    const fraudPanel = document.querySelector('.fraud-panel');
    const postJson = (url, body) => fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(body || {}),
    });

    document.getElementById('btnRunCheckup')?.addEventListener('click', async function() {
        const btn = this;
        btn.disabled = true;
        const original = btn.innerHTML;
        btn.innerHTML = 'Checking…';
        try {
            const r = await postJson(fraudPanel.dataset.checkupUrl, {});
            if (!r.ok) throw new Error('Checkup failed (' + r.status + ')');
            location.reload();
        } catch (e) {
            btn.disabled = false;
            btn.innerHTML = original;
            alert(e.message || 'Checkup failed');
        }
    });

    fraudPanel?.querySelectorAll('.fp-review').forEach(btn => {
        btn.addEventListener('click', async function() {
            const status = this.dataset.status;
            const item = this.closest('.fp-item');
            const note = window.prompt(status === 'dismissed'
                ? 'Why is this a false alarm? (optional note)'
                : 'What did you find / do? (optional note)', '');
            if (note === null) return;
            const ids = (item.dataset.flagIds || '').split(',').filter(Boolean);
            item.querySelectorAll('button').forEach(b => b.disabled = true);
            try {
                for (const id of ids) {
                    const r = await postJson(fraudPanel.dataset.reviewBase + '/' + id + '/review', { status, review_notes: note || null });
                    if (!r.ok) throw new Error('Could not save review (' + r.status + ')');
                }
                location.reload();
            } catch (e) {
                item.querySelectorAll('button').forEach(b => b.disabled = false);
                alert(e.message || 'Could not save review');
            }
        });
    });

    const periodSelect = document.getElementById('periodSelect');
    const customRangeFields = document.getElementById('customRangeFields');
    const filterForm = document.getElementById('filterForm');

    function toggleCustomRangeFields() {
        const isCustom = periodSelect?.value === 'custom';
        customRangeFields?.classList.toggle('d-none', !isCustom);
        customRangeFields?.classList.toggle('d-flex', isCustom);
    }

    periodSelect?.addEventListener('change', function() {
        toggleCustomRangeFields();
        if (this.value !== 'custom') {
            filterForm?.submit();
        }
    });

    filterForm?.querySelectorAll('select[name="day_reset"], select[name="timezone"]').forEach(el => {
        el.addEventListener('change', () => filterForm?.submit());
    });

    filterForm?.querySelectorAll('input[name="from"], input[name="to"]').forEach(el => {
        el.addEventListener('change', () => {
            if (periodSelect?.value === 'custom') {
                filterForm?.submit();
            }
        });
    });

    toggleCustomRangeFields();
})();
</script>
@endsection
