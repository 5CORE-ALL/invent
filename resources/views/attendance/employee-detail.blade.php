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
        .period-stats { grid-template-columns: repeat(7, minmax(0, 1fr)); }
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
    .act-day { padding: .65rem 0; border-bottom: 1px solid #f1f5f9; }
    .act-day:last-child { border-bottom: 0; padding-bottom: 0; }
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
    @media (max-width: 768px) {
        .act-row-head { flex-direction: column; align-items: flex-start; }
    }
    .act-axis-times { display: flex; justify-content: space-between; font-size: .62rem; color: #94a3b8; margin-bottom: 1px; line-height: 1; }
    .act-track-row { display: flex; align-items: center; gap: .4rem; }
    .act-track-row .act-track { flex: 1; min-width: 0; }
    .day-alert-slot { min-width: 40px; height: 20px; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: flex-start; }
    .day-alert-count { min-width: 16px; height: 16px; padding: 0 .25rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: .66rem; font-weight: 700; line-height: 1; color: #fff; background: #dc2626; }
    .day-alert-count.yellow { background: #ca8a04; }
    .day-alert-tri { display: inline-flex; align-items: center; gap: .2rem; line-height: 1; text-decoration: none; filter: drop-shadow(0 1px 1px rgba(127, 29, 29, .25)); }
    .day-alert-tri:hover { transform: scale(1.15); }
    .day-alert-tri.red { animation: fraudTriPulse 1.6s ease-in-out infinite; }
    .day-alert-tri svg { display: block; }
    .act-track { position: relative; height: 22px; background: #fff; border: 1px solid #e2e8f0; border-radius: 2px; overflow: hidden; }
    .act-track-grid {
        position: absolute; inset: 0; z-index: 0; pointer-events: none;
        background: repeating-linear-gradient(90deg, transparent, transparent calc(16.666% - 1px), rgba(148,163,184,.14) calc(16.666% - 1px), rgba(148,163,184,.14) 16.666%);
    }
    .act-seg { position: absolute; top: 0; bottom: 0; min-width: 2px; z-index: 1; }
    .act-seg.idle, .act-seg.break { z-index: 2; }
    .act-apps { display: flex; flex-wrap: wrap; gap: .4rem; }
    .act-app-chip { font-size: .72rem; padding: .2rem .55rem; border-radius: 999px; background: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }
    .act-app-chip strong { color: #0f172a; }
    .act-app-chip.warn { background: #fff7ed; border-color: #fdba74; color: #9a3412; }
    .act-app-chip.warn strong { color: #c2410c; }
    .act-app-meta { font-size: .68rem; color: #94a3b8; margin-top: .15rem; }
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
    $activityRangeLabel = $activity_days['range_label'] ?? \Carbon\Carbon::parse($date)->format('D, M j, Y');
    // Clicks and keystrokes for the whole period: the sum of the days below.
    $periodClicks = (int) collect($activityDays)->sum('click_count');
    $periodKeys = (int) collect($activityDays)->sum('key_count');
    $periodInputTracked = collect($activityDays)->contains(fn ($d) => !empty($d['input_tracked']));
    $periodInputHasActivity = collect($activityDays)->contains(fn ($d) => !empty($d['input_has_activity']));
    $noInputTip = 'Agent sent no click/keyboard data (update the desktop agent and allow Accessibility / Input Monitoring)';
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
                                    {{ $reason['label'] }}
                                    <span class="text-muted fw-normal small">· {{ implode(', ', $reason['dates']) }}</span>
                                </div>
                                <div class="fp-item-detail">{{ $reason['detail'] }}</div>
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
        <div class="period-stat break">
            <div class="label">Total Break</div>
            <div class="value">{{ $periodStats['break_label'] }}</div>
        </div>
        <div class="period-stat total">
            <div class="label">Total Time</div>
            <div class="value">{{ $periodStats['total_label'] }}</div>
        </div>
        <div class="period-stat pct">
            <div class="label">Active %</div>
            <div class="value">{{ $periodStats['active_percent'] }}%</div>
        </div>
        <div class="period-stat input" title="Mouse clicks for {{ $from }} → {{ $to }}">
            <div class="label">Clicks</div>
            @if($periodInputTracked)
            <div class="value">{{ number_format($periodClicks) }}</div>
            @elseif($periodInputHasActivity)
            <div class="value is-empty" title="{{ $noInputTip }}">0</div>
            @else
            <div class="value is-empty" title="No activity recorded in this period">—</div>
            @endif
        </div>
        <div class="period-stat input" title="Keystrokes for {{ $from }} → {{ $to }}">
            <div class="label">Keyboard</div>
            @if($periodInputTracked)
            <div class="value">{{ number_format($periodKeys) }}</div>
            @elseif($periodInputHasActivity)
            <div class="value is-empty" title="{{ $noInputTip }}">0</div>
            @else
            <div class="value is-empty" title="No activity recorded in this period">—</div>
            @endif
        </div>
    </div>

    <div class="row g-2 mb-3">
        <div class="col-12">
            <div class="act-card p-3">
                <h6 class="mb-2"><i class="ri-apps-line me-1"></i> Desktop apps</h6>
                @if(count($desktop_apps) > 0)
                <div class="act-apps">
                    @foreach($desktop_apps as $app)
                    <span class="act-app-chip {{ $app['is_unproductive'] ? 'warn' : '' }}" title="{{ $app['top_window'] ? 'Top window: '.$app['top_window'] : '' }}">
                        <strong>{{ $app['app'] }}</strong>
                        · {{ $app['est_minutes'] }}m
                        · {{ $app['hits'] }} samples
                    </span>
                    @endforeach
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
                    · {{ $day_reset }} to next day
                </div>

                <div class="act-axis-times mb-1">
                    @foreach($activityAxis as $hour)
                    <span>{{ $hour }}</span>
                    @endforeach
                </div>

                @forelse($activityDays as $activityDay)
                @php $dayStats = $activityDay['stats']; @endphp
                <div class="act-day">
                    <div class="act-row-head">
                        <div class="act-day-date">
                            @if($activityDay['is_live'])<span class="act-live-dot"></span>@endif
                            {{ $activityDay['date_label'] }}
                            @if(!empty($activityDay['is_today']))<span class="act-today">Today</span>@endif
                            <span class="act-clock">
                                <span><span class="lbl">In</span><span class="val {{ ($activityDay['login_label'] ?? '—') === '—' ? 'is-empty' : '' }}">{{ $activityDay['login_label'] ?? '—' }}</span></span>
                                <span><span class="lbl">Out</span><span class="val {{ ($activityDay['logout_label'] ?? '') === 'Live' ? 'is-live' : (($activityDay['logout_label'] ?? '—') === '—' ? 'is-empty' : '') }}">{{ $activityDay['logout_label'] ?? '—' }}</span></span>
                            </span>
                        </div>
                        <div class="act-summary">
                            <span class="item worked"><strong>{{ $dayStats['worked_label'] }}</strong> <span>Active</span></span>
                            <span class="item idle"><strong>{{ $dayStats['idle_label'] }}</strong> <span>Idle</span></span>
                            <span class="item break"><strong>{{ $dayStats['break_label'] }}</strong> <span>Break</span></span>
                            <span class="item total"><strong>{{ $dayStats['total_label'] }}</strong> <span>Total</span></span>
                            @if(!empty($activityDay['input_tracked']))
                            <span class="item input" title="Mouse clicks that day"><strong>{{ number_format((int) ($activityDay['click_count'] ?? 0)) }}</strong> <span>Clicks</span></span>
                            <span class="item input" title="Keystrokes that day"><strong>{{ number_format((int) ($activityDay['key_count'] ?? 0)) }}</strong> <span>Keys</span></span>
                            @elseif(!empty($activityDay['input_has_activity']))
                            <span class="item input is-empty" title="{{ $noInputTip }}"><strong>0</strong> <span>Clicks</span></span>
                            <span class="item input is-empty" title="{{ $noInputTip }}"><strong>0</strong> <span>Keys</span></span>
                            @else
                            <span class="item input is-empty" title="No activity recorded that day"><strong>—</strong> <span>Clicks</span></span>
                            <span class="item input is-empty" title="No activity recorded that day"><strong>—</strong> <span>Keys</span></span>
                            @endif
                        </div>
                    </div>
                    @php
                        $dayAlert = (\App\Support\AttendanceAccess::canSeeFraudAlerts() ? ($day_alerts[$activityDay['date']] ?? null) : null);
                        $triFill = ($dayAlert['tone'] ?? '') === 'red' ? '#dc2626' : '#eab308';
                        $triStroke = ($dayAlert['tone'] ?? '') === 'red' ? '#991b1b' : '#a16207';
                    @endphp
                    <div class="act-track-row">
                        @if(\App\Support\AttendanceAccess::canSeeFraudAlerts())
                        <span class="day-alert-slot">
                            @if($dayAlert)
                            <a href="#fraudPanel" class="day-alert-tri {{ $dayAlert['tone'] }}"
                               title="{{ $dayAlert['tooltip'] }}"
                               aria-label="{{ $dayAlert['tooltip'] }}">
                                <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M12 2.2 23.2 21.6H0.8z" fill="{{ $triFill }}" stroke="{{ $triStroke }}" stroke-width="1.2" stroke-linejoin="round"/>
                                    <rect x="11" y="8.6" width="2" height="6.4" rx="1" fill="#fff"/>
                                    <circle cx="12" cy="17.9" r="1.2" fill="#fff"/>
                                </svg>
                                <span class="day-alert-count {{ $dayAlert['tone'] }}">{{ (int) ($dayAlert['count'] ?? 1) }}</span>
                            </a>
                            @endif
                        </span>
                        @endif
                        <div class="act-track">
                            <div class="act-track-grid" aria-hidden="true"></div>
                            @foreach($activityDay['segments'] as $seg)
                            @php
                                $color = $seg['color'] ?? ($seg['state'] === 'idle' ? '#ef4444' : ($seg['state'] === 'break' ? '#eab308' : '#22c55e'));
                            @endphp
                            <div class="act-seg {{ $seg['state'] }}"
                                 style="left:{{ $seg['start_pct'] }}%;width:{{ max($seg['width_pct'], 0.12) }}%;background-color:{{ $color }}"
                                 title="{{ $activityDay['date_label'] }} · {{ ucfirst($seg['state']) }} · {{ $seg['start_label'] }} – {{ $seg['end_label'] }}"></div>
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
