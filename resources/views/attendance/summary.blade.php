@extends('layouts.vertical', ['title' => $title ?? 'Team Monitoring'])

@section('css')
<style>
    .es-card { border: 1px solid rgba(0,0,0,.08); border-radius: 12px; background: #fff; }
    .es-toolbar {
        display: flex;
        flex-wrap: nowrap;
        align-items: flex-end;
        gap: .5rem;
        width: 100%;
        overflow-x: auto;
        padding-bottom: 2px;
    }
    .es-toolbar > div, .es-toolbar #customRangeFields > div { flex: 0 0 auto; }
    .es-toolbar .form-select, .es-toolbar .form-control { min-height: 34px; font-size: .85rem; width: auto; min-width: 118px; }
    .es-toolbar .es-field-exec .form-select { min-width: 150px; max-width: 180px; }
    /* Range and Day reset are 50% of their previous width (118-130px -> 59-65px, 170-210px -> 85-105px). */
    .es-toolbar .es-field-range .form-select { min-width: 59px; max-width: 65px; padding-left: .4rem; padding-right: 1.4rem; background-position: right .35rem center; }
    .es-toolbar .es-field-reset .form-select { min-width: 85px; max-width: 105px; padding-left: .4rem; padding-right: 1.4rem; background-position: right .35rem center; }
    /* Timezone is 50% of its previous width (140-170px -> 70-85px). */
    .es-toolbar .es-field-tz .form-select { min-width: 70px; max-width: 85px; padding-left: .4rem; padding-right: 1.4rem; background-position: right .35rem center; }
    .es-toolbar input[type=date] { min-width: 138px; }
    .es-toolbar .btn { flex: 0 0 auto; white-space: nowrap; }
    .es-ss { position: relative; min-width: 168px; }
    select.es-ss-native,
    .es-toolbar select.es-ss-native.form-select {
        display: none !important;`
    }
    .es-ss-btn {
        min-height: 34px; font-size: .85rem; width: 168px; max-width: 200px;
        text-align: left; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    }
    .es-ss-panel {
        position: absolute; left: 0; top: calc(100% + 4px); z-index: 1080;
        background: #1f2937; color: #fff; border: 1px solid #374151; border-radius: 8px;
        box-shadow: 0 12px 32px rgba(0,0,0,.28);
        min-width: 260px; max-width: 320px; padding: .5rem;
        display: none;
    }
    .es-ss.is-open .es-ss-panel,
    .es-ss-panel.is-open { display: block; }
    .es-ss-q {
        margin-bottom: .45rem; background: #111827; border-color: #4b5563; color: #fff;
    }
    .es-ss-q::placeholder { color: #9ca3af; }
    .es-ss-list { max-height: 280px; overflow: auto; }
    .es-ss-item {
        appearance: none; display: block; width: 100%; text-align: left;
        border: 0; background: transparent; border-radius: 6px;
        padding: .4rem .55rem; font-size: .82rem; color: #f9fafb; cursor: pointer;
    }
    .es-ss-item:hover { background: #374151; }
    .es-ss-item.is-on { background: #eab308; color: #111827; font-weight: 700; }
    .es-ss-empty { padding: .5rem; font-size: .78rem; color: #9ca3af; }
    .es-kpi {
        border-radius: 10px; padding: .85rem 1rem; color: #fff; height: 100%;
        display: flex; flex-direction: column; justify-content: center;
        align-items: center; text-align: center;
    }
    /* One line, left to right: width fits the content and every badge gets the widest badge's size. */
    .es-kpi-row {
        display: grid; grid-auto-flow: column; grid-auto-columns: 1fr;
        gap: .5rem; width: max-content; max-width: 100%; overflow-x: auto;
    }
    .es-kpi-row .es-kpi { white-space: nowrap; }
    .es-kpi .val { font-size: 1.35rem; font-weight: 700; line-height: 1.2; font-variant-numeric: tabular-nums; }
    .es-kpi .lbl { font-size: .72rem; opacity: .92; margin-top: .15rem; }
    .es-kpi.blue { background: linear-gradient(135deg, #3b82f6, #2563eb); }
    .es-kpi.green { background: linear-gradient(135deg, #22c55e, #16a34a); }
    .es-kpi.orange { background: linear-gradient(135deg, #f97316, #ea580c); }
    .es-kpi.teal { background: linear-gradient(135deg, #14b8a6, #0d9488); }
    .es-kpi.red { background: linear-gradient(135deg, #ef4444, #dc2626); }
    .es-kpi.gray { background: #f8fafc; color: #0f172a; border: 1px solid #e2e8f0; }
    .es-kpi.gray .lbl { color: #64748b; }
    .es-table { font-size: .82rem; margin-bottom: 0; table-layout: fixed; width: 100%; min-width: 1400px; }
    .es-table.has-alert-col { min-width: 1840px; }
    .es-table thead th.es-join-col { width: 150px !important; }
    .es-avatar-col { text-align: center; }
    .es-avatar {
        width: 36px; height: 36px; border-radius: 50%; object-fit: cover;
        display: inline-block; vertical-align: middle;
        border: 1px solid #e2e8f0; background: #f1f5f9;
    }
    .es-table thead th {
        font-size: .7rem; text-transform: uppercase; letter-spacing: .03em;
        color: #64748b; font-weight: 600; white-space: nowrap; vertical-align: middle;
        background: #f8fafc;
    }
    .es-table thead th.es-sort {
        cursor: pointer; user-select: none; padding-right: 1.1rem; position: relative;
    }
    .es-table thead th.es-sort:hover { color: #0f172a; background: #f1f5f9; }
    .es-table thead th.es-sort::after {
        content: '↕'; position: absolute; right: .35rem; top: 50%; transform: translateY(-50%);
        font-size: .62rem; color: #cbd5e1; font-weight: 700;
    }
    .es-table thead th.es-sort.is-asc::after { content: '↑'; color: #2563eb; }
    .es-table thead th.es-sort.is-desc::after { content: '↓'; color: #2563eb; }
    .es-table thead th.es-th-idle {
        background: #dc2626;
        color: #fff;
    }
    .es-table thead th.es-th-idle:hover { background: #b91c1c; color: #fff; }
    .es-table thead th.es-th-idle::after { color: rgba(255,255,255,.7); }
    .es-table thead th.es-th-idle.is-asc::after,
    .es-table thead th.es-th-idle.is-desc::after { color: #fff; }
    .es-table tbody td { vertical-align: middle; }
    .es-table tbody tr.es-selectable { cursor: pointer; }
    .es-table tbody tr.es-selected { background: #eff6ff; }
    .es-table tbody tr.es-selected:hover { background: #dbeafe; }
    .es-name { font-weight: 600; color: #0f172a; }
    .es-tm-col,
    .es-ts-col { text-align: center; width: 3.2rem; }
    .es-table thead th.es-tm-col,
    .es-table thead th.es-ts-col {
        background: #e8f1fc;
        color: #0f172a;
        font-weight: 800;
        letter-spacing: 0.02em;
        text-transform: none;
    }
    .task-summary-tm-badge {
        flex-shrink: 0;
        width: 1.4rem;
        height: 1.4rem;
        padding: 0;
        margin: 0;
        border: none;
        border-radius: 7px;
        background: linear-gradient(135deg, #b45309, #f59e0b);
        color: #fff;
        text-decoration: none;
        font-size: 0.6rem;
        font-weight: 800;
        letter-spacing: 0.06em;
        line-height: 1;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        vertical-align: middle;
        box-shadow: 0 1px 3px rgba(245, 158, 11, 0.45), inset 0 -1px 0 rgba(0, 0, 0, 0.08);
        transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
    }
    .task-summary-tm-badge:hover {
        transform: translateY(-1px);
        box-shadow: 0 3px 8px rgba(245, 158, 11, 0.5), inset 0 -1px 0 rgba(0, 0, 0, 0.08);
        background: linear-gradient(135deg, #92400e, #b45309);
        color: #fff;
        text-decoration: none;
    }
    .task-summary-tm-badge:focus-visible {
        outline: 2px solid #b45309;
        outline-offset: 2px;
    }
    .task-summary-tm-badge.task-summary-tm-badge-director {
        background: linear-gradient(135deg, #4338ca, #6366f1);
        box-shadow: 0 1px 3px rgba(99, 102, 241, 0.45), inset 0 -1px 0 rgba(0, 0, 0, 0.08);
    }
    .task-summary-tm-badge.task-summary-tm-badge-director:hover {
        background: linear-gradient(135deg, #3730a3, #4f46e5);
    }
    .task-summary-tm-badge.task-summary-tm-badge-mgr {
        background: linear-gradient(135deg, #0e7490, #06b6d4);
        box-shadow: 0 1px 3px rgba(6, 182, 212, 0.45), inset 0 -1px 0 rgba(0, 0, 0, 0.08);
    }
    .task-summary-tm-badge.task-summary-tm-badge-mgr:hover {
        background: linear-gradient(135deg, #155e75, #0e7490);
    }
    .task-summary-tm-badge.task-summary-tm-badge-exec {
        background: linear-gradient(135deg, #b45309, #f59e0b);
        box-shadow: 0 1px 3px rgba(245, 158, 11, 0.45), inset 0 -1px 0 rgba(0, 0, 0, 0.08);
    }
    .task-summary-tm-badge.task-summary-tm-badge-exec:hover {
        background: linear-gradient(135deg, #92400e, #b45309);
    }
    .es-time-col { text-align: center; }
    .es-time-btn {
        appearance: none; border: 0; background: #f0fdfa; color: #0d9488;
        width: 32px; height: 32px; border-radius: 8px; cursor: pointer;
        display: inline-flex; align-items: center; justify-content: center;
        border: 1px solid #ccfbf1; text-decoration: none;
    }
    .es-time-btn:hover { background: #ccfbf1; color: #0f766e; }
    .es-time-btn i { font-size: 1rem; line-height: 1; }
    .es-time-btn .task-magnify-icon {
        width: 18px;
        height: 18px;
        object-fit: contain;
        display: block;
        pointer-events: none;
    }
    .tl-modal-legend { display: flex; flex-wrap: wrap; gap: .75rem; font-size: .72rem; color: #64748b; }
    .tl-modal-legend span { display: inline-flex; align-items: center; gap: .3rem; }
    .tl-modal-legend i { width: 10px; height: 10px; border-radius: 2px; display: inline-block; }
    .tl-modal-axis { display: flex; justify-content: space-between; font-size: .62rem; color: #94a3b8; margin-bottom: 2px; }
    .tl-modal-day { padding: .55rem 0; border-bottom: 1px solid #f1f5f9; }
    .tl-modal-day:last-child { border-bottom: 0; }
    .tl-modal-day-head { display: flex; justify-content: space-between; gap: .75rem; align-items: center; margin-bottom: .2rem; flex-wrap: wrap; }
    .tl-modal-date { font-size: .82rem; font-weight: 600; color: #0f172a; }
    .tl-modal-date .is-today { font-size: .65rem; color: #2563eb; margin-left: .35rem; }
    .tl-modal-clock { font-size: .72rem; color: #64748b; margin-left: .65rem; }
    .tl-modal-stats { display: flex; flex-wrap: wrap; gap: .7rem; font-size: .75rem; }
    .tl-modal-stats strong { font-weight: 700; }
    .tl-modal-track { position: relative; height: 18px; background: #fff; border: 1px solid #e2e8f0; border-radius: 2px; overflow: hidden; }
    .tl-modal-track-grid {
        position: absolute; inset: 0; pointer-events: none;
        background: repeating-linear-gradient(90deg, transparent, transparent calc(16.666% - 1px), rgba(148,163,184,.14) calc(16.666% - 1px), rgba(148,163,184,.14) 16.666%);
    }
    .tl-modal-seg { position: absolute; top: 0; bottom: 0; min-width: 2px; z-index: 1; }
    .tl-modal-seg.idle, .tl-modal-seg.break { z-index: 2; }
    .tl-modal-empty { padding: 2rem; text-align: center; color: #94a3b8; }
    .es-span { font-size: .78rem; color: #475569; white-space: nowrap; }
    .es-span-updated { font-size: .68rem; color: #94a3b8; }
    .es-span-absent { color: #b91c1c; font-weight: 600; }
    .es-live-dot { width: 7px; height: 7px; border-radius: 50%; background: #22c55e; display: inline-block; }
    .es-live-col { text-align: center; }
    .es-live-status {
        width: 12px; height: 12px; border-radius: 50%; display: inline-block;
        box-shadow: 0 0 0 3px rgba(0,0,0,.04);
    }
    .es-live-status.working { background: #22c55e; box-shadow: 0 0 0 3px rgba(34,197,94,.18); }
    .es-live-status.idle { background: #eab308; box-shadow: 0 0 0 3px rgba(234,179,8,.2); }
    .es-live-status.break { background: #f97316; box-shadow: 0 0 0 3px rgba(249,115,22,.22); }
    .es-live-status.absent { background: #ef4444; box-shadow: 0 0 0 3px rgba(239,68,68,.18); }
    .es-live-btn {
        appearance: none; border: 0; background: transparent; padding: 8px;
        cursor: pointer; border-radius: 999px; line-height: 0;
    }
    .es-live-btn:hover .es-live-status { transform: scale(1.2); }
    .es-live-btn:hover .es-live-status.working { box-shadow: 0 0 0 5px rgba(34,197,94,.28); }
    .es-live-btn:hover .es-live-status.idle { box-shadow: 0 0 0 5px rgba(234,179,8,.3); }
    .es-live-btn:hover .es-live-status.break { box-shadow: 0 0 0 5px rgba(249,115,22,.3); }
    .es-live-btn:hover .es-live-status.absent { box-shadow: 0 0 0 5px rgba(239,68,68,.28); }
    .es-shot-col { text-align: center; overflow: visible; }
    .es-shot-row {
        display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
    }
    .es-shot-dot {
        width: 10px; height: 10px; border-radius: 50%;
        background: #0d9488; box-shadow: 0 0 0 3px rgba(13,148,136,.2);
        flex: 0 0 auto; display: inline-block; text-decoration: none;
        transition: transform .15s ease, box-shadow .15s ease;
    }
    .es-shot-dot:hover {
        transform: scale(1.35);
        box-shadow: 0 0 0 5px rgba(13,148,136,.32);
    }
    .es-shot-thumb {
        display: inline-block; width: 72px; height: 44px; border-radius: 6px;
        overflow: hidden; border: 1px solid #e2e8f0; background: #f1f5f9;
        vertical-align: middle;
        transform: scale(0.8);
        transform-origin: center center;
        transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease;
    }
    .es-shot-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .es-shot-thumb:hover {
        transform: scale(2);
        border-color: #94a3b8;
        position: relative;
        z-index: 30;
        box-shadow: 0 8px 20px rgba(15, 23, 42, .2);
    }
    .es-table tbody tr:has(.es-shot-thumb:hover) { position: relative; z-index: 25; }
    .table-responsive:has(.es-shot-thumb:hover) { overflow: visible; }
    .es-shot-time { font-size: .65rem; color: #94a3b8; margin-top: .15rem; }
    .es-pill {
        display: inline-block; min-width: 52px; text-align: center;
        padding: .2rem .55rem; border-radius: 6px; font-weight: 700;
        font-variant-numeric: tabular-nums; font-size: .78rem;
    }
    .es-pill.blue { background: transparent; color: #1d4ed8; padding-left: 0; padding-right: 0; }
    .es-pill.teal { background: #ccfbf1; color: #0f766e; }
    .es-pill.red { color: #dc2626; font-weight: 600; }
    .es-pill.blue-text { color: #2563eb; font-weight: 700; }
    /* Late joining: banner (target time in California + IST) and the Joining column. */
    .es-join-banner { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .9rem; margin-top: .6rem; font-size: .8rem; color: #334155; }
    .es-join-banner .es-join-chip { display: inline-flex; align-items: center; gap: .35rem; padding: .25rem .6rem; border-radius: 8px; background: #eff6ff; border: 1px solid #bfdbfe; color: #1e3a8a; white-space: nowrap; }
    .es-join-banner .es-join-chip b { font-weight: 700; }
    .es-join-banner .es-join-chip.ist { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
    .es-join-banner .es-join-chip.now { background: #f8fafc; border-color: #e2e8f0; color: #475569; }
    .es-join-late-btn { display: inline-flex; align-items: center; gap: .35rem; padding: .25rem .7rem; border-radius: 999px; border: 1px solid #fecaca; background: #fef2f2; color: #b91c1c; font-weight: 700; cursor: pointer; }
    .es-join-late-btn.is-zero { border-color: #bbf7d0; background: #f0fdf4; color: #15803d; }
    .es-join-late-btn.is-active { background: #dc2626; border-color: #b91c1c; color: #fff; }
    .es-join-cell { line-height: 1.25; white-space: normal; font-size: .78rem; }
    .es-join-cell .t { white-space: nowrap; }
    .es-join-cell .t { color: #0f172a; font-weight: 600; }
    .es-join-cell .t small { color: #64748b; font-weight: 600; }
    .es-join-cell .t.ist { color: #166534; }
    .es-join-late { display: inline-block; max-width: 100%; white-space: normal; line-height: 1.3; margin-top: .1rem; padding: 0 .45rem; border-radius: 999px; background: #dc2626; color: #fff; font-size: .68rem; font-weight: 700; }
    .es-join-ok { display: inline-block; margin-top: .1rem; color: #15803d; font-size: .68rem; font-weight: 700; }
    .es-join-muted { color: #94a3b8; font-size: .72rem; }
    .es-table .es-late-col { width: 60px; min-width: 60px; text-align: center; font-weight: 700; font-variant-numeric: tabular-nums; }
    .es-table .es-late-col.has-late { color: #c2410c; }
    .es-table .es-alert-col { width: 90px; min-width: 90px; max-width: 90px; overflow: hidden; }
    .es-alert-cell { display: flex; align-items: center; justify-content: flex-start; flex-wrap: wrap; gap: .25rem .4rem; max-width: 100%; }
    .es-alert-badge { display: inline-block; max-width: 100%; padding: .1rem .55rem; border-radius: 999px; background: #dc2626; color: #fff; font-size: .68rem; font-weight: 700; line-height: 1.35; white-space: normal; text-align: center; }
    tr.es-late-row .es-name { color: #b91c1c; }
    .es-table thead th.es-input-col { min-width: 96px; padding-left: .4rem; }
    .es-input-col { min-width: 84px; text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .es-live-toggles {
        display: inline-flex; align-items: center; flex-wrap: wrap; gap: .35rem;
    }
    .es-live-toggle {
        appearance: none; font: inherit; line-height: 1.2;
        font-size: .75rem; font-weight: 600; border-radius: 999px;
        padding: .15rem .65rem; cursor: pointer; user-select: none;
        border: 1px solid transparent; background: #f8fafc; color: #64748b;
    }
    .es-live-toggle.is-live { color: #15803d; background: #f0fdf4; border-color: #bbf7d0; }
    .es-live-toggle.is-absent { color: #b91c1c; background: #fef2f2; border-color: #fecaca; }
    .es-live-toggle.is-idle { color: #a16207; background: #fefce8; border-color: #fde68a; }
    .es-live-toggle.is-all { color: #334155; background: #f1f5f9; border-color: #cbd5e1; }
    .es-live-toggle:hover { filter: brightness(.97); }
    .es-live-toggle.is-live.is-active { background: #22c55e; border-color: #16a34a; color: #fff; }
    .es-live-toggle.is-absent.is-active { background: #ef4444; border-color: #dc2626; color: #fff; }
    .es-live-toggle.is-idle.is-active { background: #eab308; border-color: #ca8a04; color: #fff; }
    .es-live-toggle.is-all.is-active { background: #334155; border-color: #1e293b; color: #fff; }
    .es-table-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        width: 100%;
        margin-bottom: 1rem;
    }
    .es-table-toolbar-left {
        display: flex;
        align-items: center;
        gap: .5rem;
        flex: 1;
        min-width: 0;
        flex-wrap: wrap;
    }
    /* Status is 50% of its previous width (160-200px -> 80-100px). */
    .es-status-filter {
        width: auto;
        min-width: 80px;
        max-width: 100px;
        height: 34px;
        font-size: .85rem;
        padding-left: .4rem;
        padding-right: 1.4rem;
        background-position: right .35rem center;
    }
    .es-status-filter.has-alerts {
        max-width: 132px;
    }
    /* Single line, left to right. Every item is only as wide as its content; badges share one size. */
    .es-topbar {
        display: flex; flex-wrap: nowrap; align-items: flex-end; gap: .5rem;
        overflow-x: auto; padding-bottom: 4px; margin-bottom: 1rem;
    }
    .es-topbar > * { flex: 0 0 auto; }
    .es-topbar #filterForm { display: contents; }
    .es-topbar .es-search { width: 95px; min-height: 34px; font-size: .85rem; padding-left: .4rem; padding-right: .4rem; }
    .es-topbar .es-kpi-row { overflow: visible; max-width: none; }
    /* Every badge, pill, dropdown, input and button in the bar is exactly --es-h tall. */
    .es-topbar { --es-h: 40px; }
    .es-topbar .es-kpi { height: var(--es-h); padding: .15rem .8rem; }
    .es-topbar .es-kpi .val { font-size: 1rem; line-height: 1.1; }
    .es-topbar .es-kpi .lbl { font-size: .62rem; line-height: 1.1; margin-top: 0; }
    .es-topbar .es-field-team-summary .es-live-toggles { flex-wrap: nowrap; height: var(--es-h); }
    .es-topbar .es-live-toggle { min-width: 76px; text-align: center; height: var(--es-h); white-space: nowrap; display: inline-flex; align-items: center; justify-content: center; gap: .25rem; }
    .es-topbar .form-select,
    .es-topbar .form-control,
    .es-topbar .btn,
    .es-topbar .es-search,
    .es-topbar .es-status-filter { height: var(--es-h); min-height: var(--es-h); }
    .es-topbar .btn { display: inline-flex; align-items: center; justify-content: center; }
    .es-header-actions { display: flex; align-items: center; gap: .75rem; flex-wrap: wrap; }
</style>
@endsection

@section('content')
<div class="container-fluid" id="employeeSummary"
     data-refresh-url="{{ route('attendance.summary.data') }}"
     data-kpi-deferred="{{ !empty($kpi_deferred) ? '1' : '0' }}"
     data-avatar-fallback="{{ asset('images/users/avatar-2.jpg') }}">

    <div class="row mb-3">
        <div class="col-12">
            <div class="es-card p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        <h4 class="mb-0">Team Monitoring</h4>
                    </div>
                    <div class="es-header-actions">
                        @if(\App\Support\AttendanceAccess::isPresident())
                        <a href="{{ route('attendance.live.team', array_filter(['team' => $team, 'timezone' => $timezone, 'executive' => $executive ?? null])) }}"
                           target="_blank" rel="noopener noreferrer"
                           class="btn btn-sm btn-danger">
                            <i class="ri-vidicon-line me-1"></i> Team Monitor Video
                        </a>
                        <a href="{{ route('attendance.monitor', array_filter(['date' => $to, 'team' => $team, 'timezone' => $timezone, 'day_reset' => $day_reset, 'executive' => $executive ?? null])) }}"
                           class="btn btn-sm btn-outline-primary">
                            <i class="ri-time-line me-1"></i> Team Timeline
                        </a>
                        @endif
                    </div>
                </div>
                @if(!empty($joining))
                <div class="es-join-banner" id="joinBanner">
                    <span class="es-join-chip" title="Employees must log in by this time (California time, follows daylight saving)">
                        Joining time <b id="joinTargetPt">{{ $joining['target_pt'] }}</b> {{ $joining['tz_label'] }}
                    </span>
                    <span class="es-join-chip ist" title="Same moment in India time">
                        = <b id="joinTargetIst">{{ $joining['target_ist'] }}</b> IST
                    </span>
                    <span class="es-join-chip" title="Logging in after this time is marked late">
                        {{ (int) ($joining['grace_minutes'] ?? 0) }} min grace · late after <b id="joinLateAfterPt">{{ $joining['late_after_pt'] ?? '' }}</b> PT / <b id="joinLateAfterIst">{{ $joining['late_after_ist'] ?? '' }}</b> IST
                    </span>
                    <span class="es-join-chip now" title="Current time">
                        Now <b id="joinNowPt">{{ $joining['now_pt'] }}</b> PT · <b id="joinNowIst">{{ $joining['now_ist'] }}</b> IST
                    </span>
                    <span class="es-join-chip now" id="joinDayChip">
                        Checked day <b id="joinDay">{{ \Carbon\Carbon::parse($joining['date'])->format('D, M j') }}</b>
                        <span id="joinWeekend" @if(empty($joining['weekend'])) hidden @endif>(weekend, not checked)</span>
                    </span>
                    <button type="button" class="es-join-late-btn {{ (int) ($joining['late_count'] ?? 0) === 0 ? 'is-zero' : '' }}" id="joinLateBtn" title="Show only employees who joined late (or have not joined yet)">
                        Late joining <span id="joinLateCount">{{ (int) ($joining['late_count'] ?? 0) }}</span>
                    </button>
                </div>
                @endif
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="es-card p-3">
                @php
                    $liveToggleCounts = collect($rows)->countBy(fn ($row) => $row['live_status'] ?? 'absent');
                    $allToggleCount = count($rows);
                @endphp
                {{-- One line, left to right: KPI badges, live-status pills, filters, search and status. --}}
                <div class="es-topbar">
                <div class="es-kpi-row" id="kpiRow">
                    <div class="es-kpi orange"><div class="val" id="kpiManual">{{ $totals['manual_entry'] }}</div><div class="lbl">Manual Entry · L30</div></div>
                    <div class="es-kpi gray"><div class="val" id="kpiEmployees">{{ $totals['employees_worked'] }}</div><div class="lbl">Employees Worked · L30</div></div>
                </div>
                <div class="es-field-team-summary">
                    <label class="form-label small text-muted mb-0" title="Team Summary"><i class="ri-group-line"></i></label>
                    <div class="es-live-toggles" id="liveToggles" role="group" aria-label="Live status filter">
                        <button type="button" class="es-live-toggle is-live" data-live-filter="working" title="Show live executives">
                            Live <span id="liveCount">{{ (int) ($liveToggleCounts['working'] ?? 0) }}</span>
                        </button>
                        <button type="button" class="es-live-toggle is-absent" data-live-filter="absent" title="Show absent executives">
                            Absent <span id="absentCount">{{ (int) ($liveToggleCounts['absent'] ?? 0) }}</span>
                        </button>
                        <button type="button" class="es-live-toggle is-idle" data-live-filter="idle" title="Show idle executives">
                            Idle <span id="idleCount">{{ (int) ($liveToggleCounts['idle'] ?? 0) }}</span>
                        </button>
                        <button type="button" class="es-live-toggle is-all is-active" data-live-filter="all" title="Show all executives">
                            ALL <span id="allCount">{{ (int) $allToggleCount }}</span>
                        </button>
                    </div>
                </div>

                <form method="get" class="es-toolbar" id="filterForm">
                    <div class="es-field-range">
                        <label class="form-label small text-muted mb-0">Range</label>
                        <select name="range" class="form-select form-select-sm" id="rangeSelect">
                            <option value="l30" {{ ($range_key ?? 'l30') === 'l30' ? 'selected' : '' }}>L30 Days</option>
                            <option value="today" {{ ($range_key ?? '') === 'today' ? 'selected' : '' }}>Today</option>
                            <option value="week" {{ ($range_key ?? '') === 'week' ? 'selected' : '' }}>This week</option>
                            <option value="month" {{ ($range_key ?? '') === 'month' ? 'selected' : '' }}>This month</option>
                            <option value="prev_month" {{ ($range_key ?? '') === 'prev_month' ? 'selected' : '' }}>Previous month</option>
                            <option value="custom" {{ ($range_key ?? '') === 'custom' ? 'selected' : '' }}>Custom</option>
                        </select>
                    </div>
                    <div id="customRangeFields" class="d-flex align-items-end gap-2 {{ ($range_key ?? '') === 'custom' ? '' : 'd-none' }}">
                        <div>
                            <label class="form-label small text-muted mb-0">Start Date</label>
                            <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm">
                        </div>
                        <div>
                            <label class="form-label small text-muted mb-0">End Date</label>
                            <input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="es-field-reset">
                        <label class="form-label small text-muted mb-0">Day reset</label>
                        <select name="day_reset" class="form-select form-select-sm">
                            @foreach(\App\Services\Attendance\AttendanceTimelineService::dayResetOptions($timezone) as $reset => $label)
                            <option value="{{ $reset }}" {{ $day_reset === $reset ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="es-field-tz">
                        <label class="form-label small text-muted mb-0">Timezone</label>
                        <select name="timezone" class="form-select form-select-sm">
                            @foreach(\App\Services\Attendance\AttendanceTimelineService::timezoneOptions() as $tz => $label)
                            <option value="{{ $tz }}" {{ $timezone === $tz ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary" title="Refresh" aria-label="Refresh">
                        <i class="ri-refresh-line"></i>
                    </button>
                </form>

                <input type="search" class="form-control form-control-sm es-search" id="employeeSearch" placeholder="Search employees...">
                <select class="form-select form-select-sm es-status-filter{{ \App\Support\AttendanceAccess::canSeeFraudAlerts() ? ' has-alerts' : '' }}" id="statusFilter" aria-label="Status filter">
                    <option value="all">Status: All</option>
                    <option value="logged">Status: Logged</option>
                    <option value="not_logged">Status: Not logged</option>
                    <option value="late">Status: Late joining</option>
                    @if(\App\Support\AttendanceAccess::canSeeFraudAlerts())
                    <option value="alerts">Status: Alerts</option>
                    @endif
                </select>
                </div>

                @php
                    $canSeeAlerts = \App\Support\AttendanceAccess::canSeeFraudAlerts();
                    $canSeeTaskSummary = \App\Support\TaskSummaryAccess::allows();
                @endphp
                @include('attendance.partials.fraud-alert', ['alert' => null])
                <div class="table-responsive">
                    <table class="table table-hover es-table{{ $canSeeAlerts ? ' has-alert-col' : '' }}" id="summaryTable">
                        <thead>
                            <tr>
                                <th class="es-avatar-col" style="width:5%">Image</th>
                                <th class="es-sort is-asc" data-sort="name" data-type="text" style="width:13%" aria-sort="ascending">Employee</th>
                                <th class="es-sort es-late-col" data-sort="lateCount" data-type="num" style="width:60px" title="Late logins in the period: first login more than 60 min after the person's own shift start (Shift Timings). Absent days are not counted; weekends are skipped.">Late</th>
                                @if($canSeeAlerts)
                                <th class="es-sort es-alert-col" data-sort="alertScore" data-type="num" style="width:90px" title="Red triangle: open fraud-check alerts in the last 30 days">Alert</th>
                                @endif
                                <th class="es-tm-col" style="width:4%" title="TM — open Task Manager for this employee as assignee (new tab)">TM</th>
                                @if($canSeeTaskSummary)
                                <th class="es-ts-col" style="width:4%" title="TS — open Task Summary for this employee (new tab)">TS</th>
                                @endif
                                <th class="es-time-col" style="width:5%">Time</th>
                                <th class="es-sort es-live-col" data-sort="live" data-type="num" style="width:6%">Live</th>
                                <th class="es-sort es-shot-col" data-sort="lastImage" data-type="num" style="width:9%">Last Image</th>
                                <th class="es-sort es-join-col" data-sort="join" data-type="num" style="width:9%" title="First login of the checked day, in California (PT) and India (IST) time. Red = after the joining time.">Joining PT / IST</th>
                                <th class="es-sort" data-sort="span" data-type="num" style="width:12%">Activity</th>
                                <th class="es-sort" data-sort="wtCurrent" data-type="num" style="width:9%" title="Current month so far: Login time − Idle">WT Current</th>
                                <th class="es-sort" data-sort="including" data-type="num" style="width:9%" title="Work time for {{ $from }} → {{ $to }}, rounded to the nearest hour">L30</th>
                                <th class="es-sort" data-sort="manual" data-type="num" style="width:10%">Manual</th>
                                <th class="es-sort es-input-col" data-sort="clicks" data-type="num" style="width:7%" title="Average mouse clicks per active minute for {{ $from }} → {{ $to }}">CLK/MIN</th>
                                <th class="es-sort es-input-col" data-sort="keys" data-type="num" style="width:7%" title="Average keystrokes per active minute for {{ $from }} → {{ $to }}">KEY/MIN</th>
                                <th class="es-sort" data-sort="worked" data-type="num" style="width:11%">L30 T</th>
                                <th class="es-sort es-th-idle" data-sort="idle" data-type="num" style="width:9%">Idle L30</th>
                                <th class="es-sort es-th-idle" data-sort="idleCount" data-type="num" style="width:7%" title="Separate idle episodes for {{ $from }} → {{ $to }}">Idle Count</th>
                            </tr>
                        </thead>
                        <tbody id="summaryBody">
                            @foreach($rows as $row)
                            <tr class="es-selectable {{ (int) ($executive ?? 0) === (int) $row['user_id'] ? 'es-selected' : '' }}{{ !empty($row['join_late']) ? ' es-late-row' : '' }}"
                                data-user-id="{{ $row['user_id'] }}"
                                data-late="{{ !empty($row['join_late']) ? '1' : '0' }}"
                                data-join="{{ !empty($row['join_late']) ? (int) ($row['join_late_minutes'] ?? 0) : -1 }}"
                                data-name="{{ strtolower($row['name']) }}"
                                data-display-name="{{ $row['name'] }}"
                                data-email="{{ strtolower($row['email']) }}"
                                data-has-worked="{{ !empty($row['has_worked']) ? '1' : '0' }}"
                                data-span="{{ (int) ($row['activity_start_minutes'] ?? -1) }}"
                                data-worked="{{ (int) ($row['worked_seconds'] ?? 0) }}"
                                data-meeting="{{ (int) ($row['meeting_seconds'] ?? 0) }}"
                                data-manual="{{ (int) ($row['manual_seconds'] ?? 0) }}"
                                data-clicks="{{ !empty($row['input_tracked']) ? (isset($row['clicks_per_min']) ? (int) $row['clicks_per_min'] : -1) : (!empty($row['input_has_activity']) ? 0 : -1) }}"
                                data-keys="{{ !empty($row['input_tracked']) ? (isset($row['keys_per_min']) ? (int) $row['keys_per_min'] : -1) : (!empty($row['input_has_activity']) ? 0 : -1) }}"
                                data-idle="{{ (int) ($row['idle_seconds'] ?? 0) }}"
                                data-idle-count="{{ (int) ($row['idle_count'] ?? 0) }}"
                                data-wt-current="{{ (int) ($row['wt_current_seconds'] ?? 0) }}"
                                data-including="{{ (int) ($row['work_time_seconds'] ?? $row['including_idle_seconds'] ?? 0) }}"
                                data-live="{{ (int) ($row['live_sort'] ?? 3) }}"
                                data-live-status="{{ $row['live_status'] ?? 'absent' }}"
                                data-last-image="{{ (int) ($row['last_image_sort'] ?? 0) }}"
                                data-late-count="{{ !empty($row['has_shift']) ? (int) ($row['late_count'] ?? 0) : -1 }}"
                                data-alert-score="{{ (int) ($row['fraud_alert']['count'] ?? 0) }}"
                                data-has-alert="{{ !empty($row['fraud_alert']) ? '1' : '0' }}">
                                <td class="es-avatar-col">
                                    <img src="{{ $row['avatar_url'] }}" alt="" class="es-avatar" loading="lazy"
                                         onerror="this.onerror=null;this.src='{{ asset('images/users/avatar-2.jpg') }}';">
                                </td>
                                <td>
                                    <div class="es-name">{{ $row['name'] }}</div>
                                </td>
                                @if(!empty($row['has_shift']))
                                <td class="es-late-col {{ ((int) ($row['late_count'] ?? 0)) > 0 ? 'has-late' : '' }}" title="{{ $row['late_tooltip'] ?? '' }}">{{ (int) ($row['late_count'] ?? 0) }}</td>
                                @else
                                <td class="es-late-col text-muted" title="No shift timing set (Attendance > Shift Timings)">—</td>
                                @endif
                                @if($canSeeAlerts)
                                <td class="es-alert-col">
                                    <div class="es-alert-cell">
                                        @include('attendance.partials.fraud-alert', ['alert' => $row['fraud_alert'] ?? null, 'href' => $row['detail_url'] ?? '#'])
                                    </div>
                                </td>
                                @endif
                                <td class="es-tm-col">
                                    @php
                                        $tmLevel = strtolower((string) ($row['org_level'] ?? ''));
                                        $tmBadgeMod = $tmLevel === 'director'
                                            ? 'task-summary-tm-badge-director'
                                            : ($tmLevel === 'mgr'
                                                ? 'task-summary-tm-badge-mgr'
                                                : 'task-summary-tm-badge-exec');
                                        $tmUrl = $row['tm_url'] ?? route('tasks.index', array_filter([
                                            'assignee' => $row['name'],
                                            'user_id' => (int) ($row['user_id'] ?? 0),
                                        ]));
                                    @endphp
                                    <a href="{{ $tmUrl }}"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="task-summary-tm-badge {{ $tmBadgeMod }}"
                                       title="Open Task Manager for {{ e($row['name']) }} (assignee filter)"
                                       aria-label="Open Task Manager for {{ e($row['name']) }} as assignee">TM</a>
                                </td>
                                @if($canSeeTaskSummary)
                                <td class="es-ts-col">
                                    @php
                                        $tsUrl = $row['ts_url'] ?? route('tasks.summary', array_filter([
                                            'member' => $row['name'],
                                            'user_id' => (int) ($row['user_id'] ?? 0),
                                        ]));
                                    @endphp
                                    <a href="{{ $tsUrl }}"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="task-summary-tm-badge {{ $tmBadgeMod }}"
                                       title="Open Task Summary for {{ e($row['name']) }}"
                                       aria-label="Open Task Summary for {{ e($row['name']) }}">TS</a>
                                </td>
                                @endif
                                <td class="es-time-col">
                                    <a href="{{ $row['timeline_url'] }}" target="_blank" rel="noopener"
                                        class="es-time-btn" title="Open timeline in a new tab">
                                        <img src="{{ asset('assets/images/task-magnify-icon.png') }}" alt="" class="task-magnify-icon" aria-hidden="true">
                                    </a>
                                </td>
                                <td class="es-live-col">
                                    <button type="button" class="es-live-btn"
                                        data-live-url="{{ $row['live_url'] }}"
                                        data-name="{{ $row['name'] }}"
                                        title="Watch live screen and record — {{ $row['live_label'] ?? 'Absent' }}">
                                        <span class="es-live-status {{ $row['live_status'] ?? 'absent' }}"></span>
                                    </button>
                                </td>
                                <td class="es-shot-col">
                                    <div class="es-shot-row">
                                        @if(!empty($row['last_image_thumb']))
                                        <a href="{{ $row['last_image_url'] }}" target="_blank" rel="noopener" class="es-shot-thumb"
                                           title="{{ $row['last_image_label'] }}"
                                           data-shot-api="{{ $row['screenshots_api'] ?? '' }}"
                                           data-shot-id="{{ $row['last_image_id'] ?? '' }}"
                                           data-shot-name="{{ $row['name'] }}"
                                           data-shot-label="{{ $row['last_image_label'] }}">
                                            <img src="{{ $row['last_image_thumb'] }}" alt="" loading="lazy">
                                        </a>
                                        @else
                                        <span class="text-muted">—</span>
                                        @endif
                                        @if(!empty($row['captures_url']))
                                        <a href="{{ $row['captures_url'] }}" target="_blank" rel="noopener" class="es-shot-dot" title="Open all screen captures in a new tab"></a>
                                        @endif
                                    </div>
                                    @if(!empty($row['last_image_time']))
                                    <div class="es-shot-time">{{ $row['last_image_time'] }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if(!empty($row['join_pt']))
                                    <div class="es-join-cell">
                                        <div class="t">{{ $row['join_pt'] }} <small>PT</small></div>
                                        <div class="t ist">{{ $row['join_ist'] }} <small>IST</small></div>
                                        @if(!empty($row['join_late']))
                                        <span class="es-join-late">{{ $row['join_label'] }}</span>
                                        @elseif(($row['join_status'] ?? '') === 'on_time')
                                        <span class="es-join-ok">On time</span>
                                        @endif
                                    </div>
                                    @elseif(!empty($row['join_late']))
                                    <div class="es-join-cell"><span class="es-join-late">{{ $row['join_label'] }}</span></div>
                                    @else
                                    <span class="es-join-muted">{{ ($row['join_label'] ?? '—') !== '—' ? $row['join_label'] : '—' }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if(($row['live_status'] ?? 'absent') === 'absent')
                                    <div class="es-span es-span-absent">Absent</div>
                                    @if(($row['activity_span'] ?? '—') !== '—')
                                    <div class="es-span-updated" title="{{ $row['activity_updated'] ?? '' }}">{{ $row['activity_span'] }}</div>
                                    @endif
                                    @else
                                    <div class="es-span">
                                        @if($row['activity_is_live'])<span class="es-live-dot me-1"></span>@endif
                                        {{ $row['activity_span'] }}
                                    </div>
                                    @if($row['activity_updated'])
                                    <div class="es-span-updated">{{ $row['activity_updated'] }}</div>
                                    @endif
                                    @endif
                                </td>
                                <td><span class="es-pill blue-text">{{ $row['wt_current_clock'] ?? '00:00' }}</span></td>
                                <td><span class="es-pill blue-text" title="{{ $row['work_time_exact_clock'] ?? '' }}">{{ $row['work_time_clock'] ?? $row['including_idle_clock'] }}</span></td>
                                <td>{{ $row['manual_clock'] }}</td>
                                @if(!empty($row['input_tracked']) && isset($row['clicks_per_min'], $row['keys_per_min']))
                                <td class="es-input-col" title="{{ number_format((int) ($row['click_count'] ?? 0)) }} clicks · {{ number_format((int) $row['clicks_per_min']) }} per active minute">{{ number_format((int) $row['clicks_per_min']) }}</td>
                                <td class="es-input-col" title="{{ number_format((int) ($row['key_count'] ?? 0)) }} keystrokes · {{ number_format((int) $row['keys_per_min']) }} per active minute">{{ number_format((int) $row['keys_per_min']) }}</td>
                                @elseif(!empty($row['input_tracked']))
                                <td class="es-input-col text-muted" title="No active time in this period">—</td>
                                <td class="es-input-col text-muted" title="No active time in this period">—</td>
                                @elseif(!empty($row['input_has_activity']))
                                <td class="es-input-col text-muted" title="Agent sent no click/keyboard data (update the desktop agent and allow Accessibility / Input Monitoring)">0</td>
                                <td class="es-input-col text-muted" title="Agent sent no click/keyboard data (update the desktop agent and allow Accessibility / Input Monitoring)">0</td>
                                @else
                                <td class="es-input-col text-muted" title="No activity recorded in this period">—</td>
                                <td class="es-input-col text-muted" title="No activity recorded in this period">—</td>
                                @endif
                                <td><span class="es-pill blue">{{ $row['worked_clock'] }}</span></td>
                                <td><span class="es-pill red">{{ $row['idle_clock'] }}</span></td>
                                <td><span class="es-pill red">{{ number_format((int) ($row['idle_count'] ?? 0)) }}</span></td>
                            </tr>
                            @endforeach
                            @if(count($rows) === 0)
                            <tr class="es-empty-row">
                                <td colspan="{{ ($canSeeAlerts ? 19 : 18) - ($canSeeTaskSummary ? 0 : 1) }}" class="text-center text-muted py-4">No employees match the current filters.</td>
                            </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="timelineModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="timelineModalTitle">Timeline</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div class="small text-muted" id="timelineModalRange"></div>
                    <div class="tl-modal-legend">
                        <span><i style="background:#22c55e"></i> Working</span>
                        <span><i style="background:#ef4444"></i> Idle</span>
                        <span><i style="background:#eab308"></i> Break</span>
                    </div>
                </div>
                <div id="timelineModalBody"><div class="tl-modal-empty">Loading…</div></div>
            </div>
            <div class="modal-footer py-2">
                <a href="#" class="btn btn-sm btn-outline-primary" id="timelineFullLink" target="_blank">Open full page</a>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="shotModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="shotModalTitle">Screenshots</h5>
                <span class="small text-muted ms-2" id="shotCounter"></span>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0 shot-viewer" id="shotScroll">
                <button type="button" class="shot-nav shot-nav-prev" id="shotPrev" title="Previous (older) screenshot" aria-label="Previous screenshot">&#8249;</button>
                <div class="shot-stage" id="shotStage"></div>
                <button type="button" class="shot-nav shot-nav-next" id="shotNext" title="Next (newer) screenshot" aria-label="Next screenshot">&#8250;</button>
            </div>
        </div>
    </div>
</div>
<style>
    .shot-viewer { position: relative; background: #0f172a; min-height: 18rem; max-height: calc(100vh - 7rem); overflow: hidden; }
    .shot-stage { width: 100%; max-height: calc(100vh - 7rem); overflow: hidden; }
    .shot-card { margin: 0; padding: .85rem 3.4rem 1.1rem; }
    .shot-cap { color: #cbd5e1; font-size: .8rem; margin-bottom: .45rem; }
    .shot-card img { width: 100%; max-height: calc(100vh - 11rem); object-fit: contain; display: block; border-radius: 4px; background: #020617; }
    .shot-stage .shot-msg { color: #94a3b8; padding: 3rem 1rem; text-align: center; }
    .shot-nav {
        position: absolute; top: 50%; transform: translateY(-50%); z-index: 2;
        width: 44px; height: 44px; border: 0; border-radius: 50%;
        background: rgba(255,255,255,.16); color: #fff; font-size: 1.8rem; line-height: 1;
        display: flex; align-items: center; justify-content: center; cursor: pointer;
    }
    .shot-nav:hover:not(:disabled) { background: rgba(255,255,255,.3); }
    .shot-nav:disabled { opacity: .28; cursor: default; }
    .shot-nav-prev { left: 10px; }
    .shot-nav-next { right: 10px; }
</style>
<script>
(function () {
    function initSearchSelect(root) {
        if (!root || root.dataset.ssReady) return;
        const select = root.querySelector('select');
        const btn = root.querySelector('[data-ss-btn]');
        const panel = root.querySelector('[data-ss-panel]');
        const q = panel && panel.querySelector('.es-ss-q');
        const list = panel && panel.querySelector('.es-ss-list');
        if (!select || !btn || !panel || !q || !list) return;
        root.dataset.ssReady = '1';

        const items = Array.from(list.querySelectorAll('.es-ss-item'));
        let empty = list.querySelector('.es-ss-empty');
        if (!empty) {
            empty = document.createElement('div');
            empty.className = 'es-ss-empty';
            empty.textContent = 'No match';
            empty.hidden = true;
            list.appendChild(empty);
        }

        const syncBtn = () => {
            btn.textContent = select.selectedOptions[0]?.textContent?.trim() || 'Select';
            items.forEach(item => {
                item.classList.toggle('is-on', String(item.dataset.ssVal) === String(select.value));
            });
        };

        function filterList() {
            const needle = (q.value || '').trim().toLowerCase();
            let shown = 0;
            items.forEach(item => {
                const ok = !needle || (item.textContent || '').toLowerCase().includes(needle);
                item.hidden = !ok;
                if (ok) shown++;
            });
            empty.hidden = shown > 0;
        }

        function placePanel() {
            const r = btn.getBoundingClientRect();
            panel.style.position = 'fixed';
            panel.style.left = Math.max(8, Math.min(r.left, window.innerWidth - 280)) + 'px';
            panel.style.top = (r.bottom + 4) + 'px';
            panel.style.minWidth = Math.max(260, r.width) + 'px';
            panel.style.zIndex = '2000';
        }

        function closePanel() {
            root.classList.remove('is-open');
            panel.classList.remove('is-open');
        }

        function openPanel() {
            document.querySelectorAll('[data-ss]').forEach(el => {
                el.classList.remove('is-open');
                const p = el._esPanel || el.querySelector('[data-ss-panel]');
                if (p) p.classList.remove('is-open');
            });
            q.value = '';
            filterList();
            if (panel.parentNode !== document.body) {
                document.body.appendChild(panel);
            }
            root._esPanel = panel;
            root.classList.add('is-open');
            panel.classList.add('is-open');
            placePanel();
            q.focus();
        }

        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (panel.classList.contains('is-open')) closePanel();
            else openPanel();
        });

        items.forEach(item => {
            item.addEventListener('mousedown', function (ev) {
                ev.preventDefault();
                select.value = item.dataset.ssVal;
                syncBtn();
                closePanel();
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });

        q.addEventListener('input', filterList);
        q.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closePanel();
            if (e.key === 'Enter') {
                e.preventDefault();
                const first = items.find(it => !it.hidden);
                if (first) first.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
            }
        });
        q.addEventListener('click', function (e) { e.stopPropagation(); });
        select.addEventListener('change', syncBtn);
        document.addEventListener('click', function (e) {
            if (!root.contains(e.target) && !panel.contains(e.target)) closePanel();
        });
        window.addEventListener('resize', function () {
            if (panel.classList.contains('is-open')) placePanel();
        });
        window.addEventListener('scroll', function () {
            if (panel.classList.contains('is-open')) placePanel();
        }, true);
        select._esSyncBtn = syncBtn;
    }

    document.querySelectorAll('[data-ss]').forEach(initSearchSelect);
})();
</script>
@endsection

@section('script')
<script>
(function() {
    const root = document.getElementById('employeeSummary');
    const filterForm = document.getElementById('filterForm');
    const rangeSelect = document.getElementById('rangeSelect');
    const customRangeFields = document.getElementById('customRangeFields');
    const searchInput = document.getElementById('employeeSearch');
    const statusFilter = document.getElementById('statusFilter');
    const liveToggles = document.getElementById('liveToggles');
    const executiveSelect = document.getElementById('executiveSelect');
    let sortKey = 'name';
    let sortDir = 'asc';
    let kpiOnlyRefresh = false;

    function currentStatus() {
        return statusFilter?.value || 'all';
    }

    function currentLiveFilter() {
        return liveToggles?.querySelector('.es-live-toggle.is-active')?.dataset.liveFilter || 'all';
    }

    function applyRowFilters() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const status = currentStatus();
        const liveFilter = currentLiveFilter();
        document.querySelectorAll('#summaryBody tr').forEach(tr => {
            const name = tr.dataset.name || '';
            const email = tr.dataset.email || '';
            const hasWorked = tr.dataset.hasWorked === '1';
            const liveStatus = tr.dataset.liveStatus || 'absent';
            const matchesSearch = !q || name.includes(q) || email.includes(q);
            const matchesStatus = status === 'all'
                || (status === 'logged' && hasWorked)
                || (status === 'not_logged' && !hasWorked)
                || (status === 'alerts' && tr.dataset.hasAlert === '1')
                || (status === 'late' && tr.dataset.late === '1');
            const matchesLive = liveFilter === 'all' || liveStatus === liveFilter;
            tr.style.display = (matchesSearch && matchesStatus && matchesLive) ? '' : 'none';
        });
        syncLiveToggles();
    }

    function sortValue(tr, key) {
        const raw = tr.dataset[key];
        if (key === 'name') {
            return (raw || '').toString();
        }
        const n = Number(raw);
        return Number.isFinite(n) ? n : 0;
    }

    function applySort() {
        const body = document.getElementById('summaryBody');
        if (!body) return;
        const rows = Array.from(body.querySelectorAll('tr'));
        rows.sort((a, b) => {
            const av = sortValue(a, sortKey);
            const bv = sortValue(b, sortKey);
            let cmp = 0;
            if (typeof av === 'string' || typeof bv === 'string') {
                cmp = String(av).localeCompare(String(bv), undefined, { sensitivity: 'base' });
            } else {
                cmp = av - bv;
            }
            if (cmp === 0) {
                cmp = sortValue(a, 'name').toString().localeCompare(sortValue(b, 'name').toString(), undefined, { sensitivity: 'base' });
            }
            return sortDir === 'asc' ? cmp : -cmp;
        });
        rows.forEach(tr => body.appendChild(tr));
        document.querySelectorAll('#summaryTable thead th.es-sort').forEach(th => {
            const active = th.dataset.sort === sortKey;
            th.classList.toggle('is-asc', active && sortDir === 'asc');
            th.classList.toggle('is-desc', active && sortDir === 'desc');
            th.setAttribute('aria-sort', active ? (sortDir === 'asc' ? 'ascending' : 'descending') : 'none');
        });
    }

    document.querySelectorAll('#summaryTable thead th.es-sort').forEach(th => {
        th.addEventListener('click', function() {
            const key = this.dataset.sort;
            if (sortKey === key) {
                sortDir = sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                sortKey = key;
                sortDir = this.dataset.type === 'text' ? 'asc' : 'desc';
            }
            applySort();
        });
    });

    function syncLiveToggles() {
        const active = currentLiveFilter();
        liveToggles?.querySelectorAll('.es-live-toggle').forEach(btn => {
            const on = btn.dataset.liveFilter === active;
            btn.classList.toggle('is-active', on);
            btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    function setLiveFilter(value) {
        liveToggles?.querySelectorAll('.es-live-toggle').forEach(btn => {
            btn.classList.toggle('is-active', btn.dataset.liveFilter === String(value || 'all'));
        });
        applyRowFilters();
    }

    function paintLiveCounts(rows) {
        const counts = { working: 0, absent: 0, idle: 0 };
        (rows || []).forEach(row => {
            const key = row.live_status || 'absent';
            if (key === 'working' || key === 'absent' || key === 'idle') counts[key]++;
        });
        const liveEl = document.getElementById('liveCount');
        const absentEl = document.getElementById('absentCount');
        const idleEl = document.getElementById('idleCount');
        const allEl = document.getElementById('allCount');
        if (liveEl) liveEl.textContent = counts.working;
        if (absentEl) absentEl.textContent = counts.absent;
        if (idleEl) idleEl.textContent = counts.idle;
        if (allEl) allEl.textContent = (rows || []).length;
    }

    function toggleCustomRange() {
        const isCustom = rangeSelect?.value === 'custom';
        customRangeFields?.classList.toggle('d-none', !isCustom);
        customRangeFields?.classList.toggle('d-flex', isCustom);
    }

    rangeSelect?.addEventListener('change', function() {
        toggleCustomRange();
        if (this.value !== 'custom') {
            filterForm?.submit();
        }
    });

    filterForm?.querySelectorAll('select:not(#rangeSelect), input[type=date]').forEach(el => {
        el.addEventListener('change', () => filterForm?.submit());
    });

    function highlightExecutive(userId) {
        const id = String(userId || 0);
        document.querySelectorAll('#summaryBody tr').forEach(tr => {
            tr.classList.toggle('es-selected', id !== '0' && tr.dataset.userId === id);
        });
    }

    function paintKpis(totals) {
        if (!totals) return;
        document.getElementById('kpiManual').textContent = totals.manual_entry;
        document.getElementById('kpiEmployees').textContent = totals.employees_worked;
        highlightExecutive(executiveSelect?.value || 0);
    }

    function syncExecutiveUrl() {
        const url = new URL(window.location.href);
        const id = executiveSelect?.value || '0';
        if (!id || id === '0') url.searchParams.delete('executive');
        else url.searchParams.set('executive', id);
        window.history.replaceState({}, '', url);
    }

    async function selectExecutive(userId, { refreshTable = true } = {}) {
        if (executiveSelect) {
            executiveSelect.value = String(userId || 0);
            if (typeof executiveSelect._esSyncBtn === 'function') {
                executiveSelect._esSyncBtn();
            }
        }
        setLiveFilter('all');
        highlightExecutive(userId);
        syncExecutiveUrl();
        kpiOnlyRefresh = !refreshTable;
        await refreshData();
        kpiOnlyRefresh = false;
    }

    toggleCustomRange();

    // The page was drawn without the L30 badges (another range is open): fetch just those now.
    if (root?.dataset.kpiDeferred === '1') {
        kpiOnlyRefresh = true;
        refreshData().finally(function () { kpiOnlyRefresh = false; });
    }

    searchInput?.addEventListener('input', applyRowFilters);
    statusFilter?.addEventListener('change', applyRowFilters);

    liveToggles?.addEventListener('click', function(e) {
        const btn = e.target.closest('.es-live-toggle');
        if (!btn) return;
        setLiveFilter(btn.dataset.liveFilter || 'all');
    });

    function formatClockSeconds(seconds) {
        const total = Math.max(0, Number(seconds) || 0);
        const h = Math.floor(total / 3600);
        const m = Math.floor((total % 3600) / 60);
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
    }

    function escapeAttr(value) {
        return String(value || '').replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    // Red triangle beside the name when the fraud checkup has open alerts (same markup as the
    // server-rendered partial attendance/partials/fraud-alert.blade.php).
    const canSeeAlerts = @json(\App\Support\AttendanceAccess::canSeeFraudAlerts());
    const canSeeTaskSummary = @json(\App\Support\TaskSummaryAccess::allows());

    // Alert column: the fraud-check red triangle only (late joining is shown in the Joining column).
    function lateCell(row) {
        if (!row.has_shift) return '<td class="es-late-col text-muted" title="No shift timing set (Attendance > Shift Timings)">—</td>';
        const n = Number(row.late_count) || 0;
        return '<td class="es-late-col' + (n > 0 ? ' has-late' : '') + '" title="' + escapeAttr(row.late_tooltip || '') + '">' + n + '</td>';
    }

    function alertCell(row) {
        if (!canSeeAlerts) return '';
        return '<td class="es-alert-col"><div class="es-alert-cell">' + fraudTriangle(row) + '</div></td>';
    }

    function fraudTriangle(row) {
        const a = row.fraud_alert;
        if (!a || !canSeeAlerts) return '';
        return '<a href="' + escapeAttr(row.detail_url || '#') + '" target="_blank" rel="noopener noreferrer" class="fraud-tri ' + escapeAttr(a.level) + '"'
            + ' title="' + escapeAttr(a.tooltip) + '" aria-label="Fraud check: ' + escapeAttr(a.count) + ' open alert(s), ' + escapeAttr(a.level) + ' risk">'
            + '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true">'
            + '<path d="M12 2.2 23.2 21.6H0.8z" fill="#dc2626" stroke="#991b1b" stroke-width="1.2" stroke-linejoin="round"/>'
            + '<rect x="11" y="8.6" width="2" height="6.4" rx="1" fill="#fff"/><circle cx="12" cy="17.9" r="1.2" fill="#fff"/></svg>'
            + '<span class="fraud-tri-count">' + escapeAttr(Number(a.count) || 0) + '</span></a>';
    }

    function avatarCell(row) {
        const fallback = root?.dataset.avatarFallback || '';
        const src = row.avatar_url || fallback;
        return '<img src="' + escapeAttr(src) + '" alt="" class="es-avatar" loading="lazy" onerror="this.onerror=null;this.src=\'' + escapeAttr(fallback) + '\';">';
    }

    function lastImageCell(row) {
        const thumb = row.last_image_thumb
            ? '<a href="' + escapeAttr(row.last_image_url) + '" target="_blank" rel="noopener" class="es-shot-thumb" title="' +
                escapeAttr(row.last_image_label) + '" data-shot-api="' + escapeAttr(row.screenshots_api || '') +
                '" data-shot-id="' + escapeAttr(row.last_image_id || '') +
                '" data-shot-name="' + escapeAttr(row.name || '') +
                '" data-shot-label="' + escapeAttr(row.last_image_label || '') + '"><img src="' + escapeAttr(row.last_image_thumb) +
                '" alt="" loading="lazy"></a>'
            : '<span class="text-muted">—</span>';
        const dot = row.captures_url
            ? '<a href="' + escapeAttr(row.captures_url) + '" target="_blank" rel="noopener" class="es-shot-dot" title="Open all screen captures in a new tab"></a>'
            : '';
        const time = row.last_image_time ? '<div class="es-shot-time">' + escapeAttr(row.last_image_time) + '</div>' : '';
        return '<div class="es-shot-row">' + thumb + dot + '</div>' + time;
    }

    function tmBadgeClass(level) {
        const l = String(level || '').toLowerCase();
        if (l === 'director') return 'task-summary-tm-badge-director';
        if (l === 'mgr') return 'task-summary-tm-badge-mgr';
        return 'task-summary-tm-badge-exec';
    }

    function tmCell(row) {
        let href = row.tm_url || '';
        if (!href) {
            const params = new URLSearchParams();
            if (row.name) params.set('assignee', row.name);
            if (row.user_id) params.set('user_id', String(row.user_id));
            href = '{{ route('tasks.index') }}' + (params.toString() ? '?' + params.toString() : '');
        }
        const name = row.name || 'employee';
        return '<a href="' + escapeAttr(href) + '" target="_blank" rel="noopener noreferrer" class="task-summary-tm-badge ' +
            tmBadgeClass(row.org_level) + '" title="Open Task Manager for ' + escapeAttr(name) +
            ' (assignee filter)" aria-label="Open Task Manager for ' + escapeAttr(name) + ' as assignee">TM</a>';
    }

    function tsCell(row) {
        let href = row.ts_url || '';
        if (!href) {
            const params = new URLSearchParams();
            if (row.name) params.set('member', row.name);
            if (row.user_id) params.set('user_id', String(row.user_id));
            href = '{{ route('tasks.summary') }}' + (params.toString() ? '?' + params.toString() : '');
        }
        const name = row.name || 'employee';
        return '<a href="' + escapeAttr(href) + '" target="_blank" rel="noopener noreferrer" class="task-summary-tm-badge ' +
            tmBadgeClass(row.org_level) + '" title="Open Task Summary for ' + escapeAttr(name) +
            '" aria-label="Open Task Summary for ' + escapeAttr(name) + '">TS</a>';
    }

    function activityCell(row) {
        const span = row.activity_span || '—';
        if ((row.live_status || 'absent') === 'absent') {
            const last = span !== '—'
                ? `<div class="es-span-updated" title="${escapeAttr(row.activity_updated || '')}">${span}</div>`
                : '';
            return `<div class="es-span es-span-absent">Absent</div>${last}`;
        }
        return `<div class="es-span">${row.activity_is_live ? '<span class="es-live-dot me-1"></span>' : ''}${span}</div>`
            + (row.activity_updated ? `<div class="es-span-updated">${row.activity_updated}</div>` : '');
    }

    function inputCells(row) {
        if (!row.input_tracked) {
            const noData = !!row.input_has_activity;
            const t = noData
                ? 'Agent sent no click/keyboard data (update the desktop agent and allow Accessibility / Input Monitoring)'
                : 'No activity recorded in this period';
            const v = noData ? '0' : '—';
            return '<td class="es-input-col text-muted" title="' + t + '">' + v + '</td><td class="es-input-col text-muted" title="' + t + '">' + v + '</td>';
        }
        if (row.clicks_per_min == null || row.keys_per_min == null) {
            const t = 'No active time in this period';
            return '<td class="es-input-col text-muted" title="' + t + '">—</td><td class="es-input-col text-muted" title="' + t + '">—</td>';
        }
        const fmt = n => Number(n || 0).toLocaleString();
        const clicks = fmt(row.clicks_per_min);
        const keys = fmt(row.keys_per_min);
        return '<td class="es-input-col" title="' + fmt(row.click_count) + ' clicks · ' + clicks + ' per active minute">' + clicks + '</td>'
            + '<td class="es-input-col" title="' + fmt(row.key_count) + ' keystrokes · ' + keys + ' per active minute">' + keys + '</td>';
    }

    // First login of the checked day in California and India time, red "Late" when after the joining time.
    function joinCell(row) {
        const label = escapeAttr(row.join_label || '');
        if (row.join_pt) {
            const tag = row.join_late
                ? '<span class="es-join-late">' + label + '</span>'
                : (row.join_status === 'on_time' ? '<span class="es-join-ok">On time</span>' : '');
            return '<div class="es-join-cell"><div class="t">' + escapeAttr(row.join_pt) + ' <small>PT</small></div>'
                + '<div class="t ist">' + escapeAttr(row.join_ist) + ' <small>IST</small></div>' + tag + '</div>';
        }
        if (row.join_late) return '<div class="es-join-cell"><span class="es-join-late">' + label + '</span></div>';
        return '<span class="es-join-muted">' + (label || '—') + '</span>';
    }

    function paintJoining(j) {
        if (!j) return;
        const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
        set('joinTargetPt', j.target_pt);
        set('joinTargetIst', j.target_ist);
        set('joinLateAfterPt', j.late_after_pt);
        set('joinLateAfterIst', j.late_after_ist);
        set('joinNowPt', j.now_pt);
        set('joinNowIst', j.now_ist);
        set('joinLateCount', Number(j.late_count || 0));
        const d = new Date(String(j.date) + 'T12:00:00');
        if (!isNaN(d)) set('joinDay', d.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' }));
        const wk = document.getElementById('joinWeekend');
        if (wk) wk.hidden = !j.weekend;
        document.getElementById('joinLateBtn')?.classList.toggle('is-zero', Number(j.late_count || 0) === 0);
    }

    // The "Now" chips tick every 30 seconds without reloading the table.
    function tickJoinClock() {
        const fmt = tz => new Date().toLocaleTimeString('en-US', { timeZone: tz, hour: 'numeric', minute: '2-digit' });
        const pt = document.getElementById('joinNowPt');
        const ist = document.getElementById('joinNowIst');
        if (pt) pt.textContent = fmt('America/Los_Angeles');
        if (ist) ist.textContent = fmt('Asia/Kolkata');
    }
    setInterval(tickJoinClock, 30000);

    document.getElementById('joinLateBtn')?.addEventListener('click', function () {
        const on = statusFilter && statusFilter.value === 'late';
        if (statusFilter) statusFilter.value = on ? 'all' : 'late';
        this.classList.toggle('is-active', !on);
        applyRowFilters();
    });

    function renderRows(rows) {
        const body = document.getElementById('summaryBody');
        if (!body) return;
        const selectedId = String(executiveSelect?.value || 0);
        if (!rows.length) {
            body.innerHTML = '<tr class="es-empty-row"><td colspan="' + ((canSeeAlerts ? 19 : 18) - (canSeeTaskSummary ? 0 : 1)) + '" class="text-center text-muted py-4">No employees match the current filters.</td></tr>';
            return;
        }
        body.innerHTML = rows.map(row => `
            <tr class="es-selectable${selectedId !== '0' && String(row.user_id) === selectedId ? ' es-selected' : ''}${row.join_late ? ' es-late-row' : ''}" data-user-id="${row.user_id || ''}" data-late="${row.join_late ? '1' : '0'}" data-join="${row.join_late ? (row.join_late_minutes || 0) : -1}" data-name="${(row.name || '').toLowerCase()}" data-display-name="${escapeAttr(row.name || '')}" data-email="${(row.email || '').toLowerCase()}" data-has-worked="${row.has_worked ? '1' : '0'}" data-span="${row.activity_start_minutes ?? -1}" data-worked="${row.worked_seconds || 0}" data-meeting="${row.meeting_seconds || 0}" data-manual="${row.manual_seconds || 0}" data-clicks="${row.input_tracked ? (row.clicks_per_min ?? -1) : (row.input_has_activity ? 0 : -1)}" data-keys="${row.input_tracked ? (row.keys_per_min ?? -1) : (row.input_has_activity ? 0 : -1)}" data-idle="${row.idle_seconds || 0}" data-idle-count="${row.idle_count || 0}" data-wt-current="${row.wt_current_seconds || 0}" data-including="${row.work_time_seconds ?? row.including_idle_seconds ?? 0}" data-live="${row.live_sort ?? 3}" data-live-status="${escapeAttr(row.live_status || 'absent')}" data-last-image="${row.last_image_sort || 0}" data-late-count="${row.has_shift ? (row.late_count || 0) : -1}" data-alert-score="${row.fraud_alert ? (Number(row.fraud_alert.count) || 0) : 0}" data-has-alert="${row.fraud_alert ? '1' : '0'}">
                <td class="es-avatar-col">${avatarCell(row)}</td>
                <td>
                    <div class="es-name">${row.name}</div>
                </td>
                ${lateCell(row)}
                ${alertCell(row)}
                <td class="es-tm-col">${tmCell(row)}</td>
                ${canSeeTaskSummary ? '<td class="es-ts-col">' + tsCell(row) + '</td>' : ''}
                <td class="es-time-col"><a href="${escapeAttr(row.timeline_url || '#')}" target="_blank" rel="noopener" class="es-time-btn" title="Open timeline in a new tab"><img src="{{ asset('assets/images/task-magnify-icon.png') }}" alt="" class="task-magnify-icon" aria-hidden="true"></a></td>
                <td class="es-live-col"><button type="button" class="es-live-btn" data-live-url="${escapeAttr(row.live_url || '')}" data-name="${escapeAttr(row.name || '')}" title="Watch live screen and record — ${escapeAttr(row.live_label || 'Absent')}"><span class="es-live-status ${row.live_status || 'absent'}"></span></button></td>
                <td class="es-shot-col">${lastImageCell(row)}</td>
                <td>${joinCell(row)}</td>
                <td>${activityCell(row)}</td>
                <td><span class="es-pill blue-text">${row.wt_current_clock || '00:00'}</span></td>
                <td><span class="es-pill blue-text" title="${escapeAttr(row.work_time_exact_clock || formatClockSeconds(row.work_time_seconds ?? row.including_idle_seconds ?? 0))}">${row.work_time_clock || row.including_idle_clock || '0'}</span></td>
                <td>${row.manual_clock}</td>
                ${inputCells(row)}
                <td><span class="es-pill blue">${row.worked_clock}</span></td>
                <td><span class="es-pill red">${row.idle_clock}</span></td>
                <td><span class="es-pill red">${Number(row.idle_count || 0).toLocaleString()}</span></td>
            </tr>
        `).join('');
        applySort();
        applyRowFilters();
    }

    async function refreshData() {
        const params = new URLSearchParams(new FormData(filterForm));
        if (kpiOnlyRefresh) {
            params.set('kpi_only', '1');
        }
        try {
            const r = await fetch(root.dataset.refreshUrl + '?' + params.toString(), {
                headers: { Accept: 'application/json' },
            });
            if (!r.ok) return;
            const data = await r.json();
            paintKpis(data.l30_totals || data.totals);
            if (!kpiOnlyRefresh) {
                paintJoining(data.joining);
                const nextRows = Array.isArray(data.rows) ? data.rows : [];
                if (nextRows.length || !document.querySelector('#summaryBody tr:not(.es-empty-row)')) {
                    renderRows(nextRows);
                    paintLiveCounts(nextRows);
                }
            }
        } catch (_) {}
    }

    function openLiveWatch(url, name) {
        if (!url) return;
        // Always open the live video in a new browser tab (not a popup window / modal).
        window.open(url, '_blank');
    }

    function showTimelineModal() {
        const el = document.getElementById('timelineModal');
        if (!el) return;
        if (window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(el).show();
            return;
        }
        if (window.jQuery) {
            window.jQuery(el).modal('show');
        }
    }

    function renderTimelineModal(data) {
        const title = document.getElementById('timelineModalTitle');
        const range = document.getElementById('timelineModalRange');
        const body = document.getElementById('timelineModalBody');
        const full = document.getElementById('timelineFullLink');
        if (title) title.textContent = (data.name || 'Employee') + ' — Timeline';
        if (range) range.textContent = data.range_label || '';
        if (full) {
            full.href = data.full_url || '#';
            full.classList.toggle('d-none', !data.full_url);
        }
        const days = data.days || [];
        const axis = data.axis_hours || [];
        if (!days.length) {
            body.innerHTML = '<div class="tl-modal-empty">No activity in this period.</div>';
            return;
        }
        const axisHtml = '<div class="tl-modal-axis">' + axis.map(h => '<span>' + escapeAttr(h) + '</span>').join('') + '</div>';
        body.innerHTML = days.map(day => {
            const stats = day.stats || {};
            const segs = (day.segments || []).map(seg => {
                const color = seg.color || (seg.state === 'idle' ? '#ef4444' : (seg.state === 'break' ? '#eab308' : '#22c55e'));
                const width = Math.max(Number(seg.width_pct) || 0, 0.12);
                return '<div class="tl-modal-seg ' + escapeAttr(seg.state || '') + '" style="left:' + (seg.start_pct || 0) + '%;width:' + width + '%;background-color:' + color + '" title="' +
                    escapeAttr((day.date_label || '') + ' · ' + (seg.state || '') + ' · ' + (seg.start_label || '') + ' – ' + (seg.end_label || '')) + '"></div>';
            }).join('');
            return '<div class="tl-modal-day">' +
                '<div class="tl-modal-day-head">' +
                    '<div class="tl-modal-date">' + (day.is_live ? '<span class="es-live-dot me-1"></span>' : '') +
                        escapeAttr(day.date_label || '') +
                        (day.is_today ? '<span class="is-today">Today</span>' : '') +
                        '<span class="tl-modal-clock">In ' + escapeAttr(day.login_label || '—') +
                        ' · Out ' + escapeAttr(day.logout_label || '—') + '</span>' +
                    '</div>' +
                    '<div class="tl-modal-stats">' +
                        '<span><strong>' + escapeAttr(stats.worked_label || '0m') + '</strong> Active</span>' +
                        '<span><strong>' + escapeAttr(stats.idle_label || '0m') + '</strong> Idle</span>' +
                        '<span><strong>' + escapeAttr(stats.break_label || '0m') + '</strong> Break</span>' +
                        '<span><strong>' + escapeAttr(stats.total_label || '0m') + '</strong> Total</span>' +
                    '</div>' +
                '</div>' +
                axisHtml +
                '<div class="tl-modal-track"><div class="tl-modal-track-grid"></div>' + segs + '</div>' +
            '</div>';
        }).join('');
    }

    async function openTimeline(apiUrl, name) {
        if (!apiUrl) return;
        const params = new URLSearchParams(new FormData(filterForm));
        params.set('period', 'custom');
        document.getElementById('timelineModalTitle').textContent = (name || 'Employee') + ' — Timeline';
        document.getElementById('timelineModalRange').textContent = '';
        document.getElementById('timelineModalBody').innerHTML = '<div class="tl-modal-empty">Loading…</div>';
        showTimelineModal();
        try {
            const r = await fetch(apiUrl + '?' + params.toString(), { headers: { Accept: 'application/json' } });
            if (!r.ok) throw new Error('Failed');
            renderTimelineModal(await r.json());
        } catch (_) {
            document.getElementById('timelineModalBody').innerHTML = '<div class="tl-modal-empty">Could not load timeline.</div>';
        }
    }

    // ---- Screenshot viewer: one image at a time, newest first. Left = older, right = newer. ----
    const shotEl = document.getElementById('shotModal');
    const shotState = { api: '', shots: [], page: 0, hasMore: false, loading: false, token: 0, name: '', focusId: '', index: 0 };

    function showShotModal() {
        if (window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(shotEl).show();
        } else if (window.jQuery && window.jQuery.fn.modal) {
            window.jQuery(shotEl).modal('show');
        }
    }

    function shotCard(s) {
        const bits = [s.captured_label, s.app].filter(Boolean);
        if (s.active_percent !== undefined && s.active_percent !== null && s.active_percent !== '') {
            bits.push('Active ' + s.active_percent + '%');
        }
        const src = s.image_url || s.thumb_url || '';
        const id = String(s.id || '');
        return '<figure class="shot-card" id="shot-card-' + escapeAttr(id) + '">'
            + '<figcaption class="shot-cap">' + escapeAttr(bits.join(' — ') || 'Screenshot') + '</figcaption>'
            + '<a href="' + escapeAttr(src) + '" target="_blank" rel="noopener">'
            + '<img src="' + escapeAttr(src) + '" alt="">'
            + '</a></figure>';
    }

    function updateShotNav() {
        const prev = document.getElementById('shotPrev');
        const next = document.getElementById('shotNext');
        const last = Math.max(0, shotState.shots.length - 1);
        if (prev) prev.disabled = shotState.shots.length === 0 || (shotState.index >= last && !shotState.hasMore);
        if (next) next.disabled = shotState.shots.length === 0 || shotState.index <= 0;
    }

    function updateShotCounter() {
        const el = document.getElementById('shotCounter');
        if (!el) return;
        if (!shotState.shots.length && shotState.loading) {
            el.textContent = 'Loading…';
            updateShotNav();
            return;
        }
        if (!shotState.shots.length) {
            el.textContent = '';
            updateShotNav();
            return;
        }
        el.textContent = (shotState.index + 1) + ' / ' + shotState.shots.length + (shotState.hasMore ? '+' : '');
        updateShotNav();
    }

    function renderCurrentShot() {
        const stage = document.getElementById('shotStage');
        if (!stage) return;
        const shot = shotState.shots[shotState.index];
        if (!shot) {
            stage.innerHTML = '<div class="shot-msg">' + (shotState.loading ? 'Loading screenshots…' : 'No screenshots found.') + '</div>';
            updateShotCounter();
            return;
        }
        shotState.focusId = String(shot.id || '');
        stage.innerHTML = shotCard(shot);
        updateShotCounter();
    }

    function focusShotIndex() {
        const id = String(shotState.focusId || '');
        if (!id) {
            shotState.index = 0;
            return;
        }
        const found = shotState.shots.findIndex(s => String(s.id) === id);
        shotState.index = found >= 0 ? found : 0;
    }

    async function goShot(delta) {
        if (!shotState.shots.length) return;
        const nextIndex = shotState.index + delta;
        if (nextIndex < 0) return;
        if (nextIndex >= shotState.shots.length) {
            if (!shotState.hasMore || shotState.loading) return;
            return;
        }
        shotState.index = nextIndex;
        renderCurrentShot();
    }

    async function fetchShotPage(page) {
        const sep = shotState.api.indexOf('?') === -1 ? '?' : '&';
        const r = await fetch(shotState.api + sep + 'page=' + page, { headers: { Accept: 'application/json' } });
        if (!r.ok) throw new Error('Failed');
        return r.json();
    }

    async function loadAllShots(token) {
        const stage = document.getElementById('shotStage');
        stage.innerHTML = '<div class="shot-msg">Loading screenshots…</div>';
        shotState.shots = [];
        shotState.page = 0;
        shotState.hasMore = true;
        shotState.loading = true;
        shotState.index = 0;
        updateShotCounter();
        let focused = false;
        let guard = 0;
        while (shotState.hasMore && token === shotState.token && guard < 40) {
            guard++;
            let data;
            try {
                data = await fetchShotPage(shotState.page + 1);
            } catch (_) {
                shotState.hasMore = false;
                break;
            }
            if (token !== shotState.token) return;
            const known = new Set(shotState.shots.map(s => String(s.id)));
            const more = (data.screenshots || []).filter(s => !known.has(String(s.id)));
            shotState.page = data.page || shotState.page + 1;
            shotState.hasMore = !!data.has_more && more.length > 0;
            if (!more.length) break;
            shotState.shots = shotState.shots.concat(more);
            if (!focused) {
                focusShotIndex();
                if (shotState.shots[shotState.index] && String(shotState.shots[shotState.index].id) === String(shotState.focusId || shotState.shots[0].id)) {
                    focused = true;
                    renderCurrentShot();
                }
            } else {
                updateShotCounter();
            }
        }
        if (token !== shotState.token) return;
        shotState.loading = false;
        if (!shotState.shots.length) {
            stage.innerHTML = '<div class="shot-msg">No screenshots found.</div>';
        } else {
            if (!focused) focusShotIndex();
            renderCurrentShot();
        }
        updateShotCounter();
    }

    function openShotViewer(link) {
        const thumbImg = link.querySelector('img');
        shotState.token++;
        const token = shotState.token;
        shotState.api = link.dataset.shotApi || '';
        shotState.name = link.dataset.shotName || '';
        shotState.focusId = String(link.dataset.shotId || '');
        document.getElementById('shotModalTitle').textContent = (shotState.name || 'Employee') + ' — Screenshots';
        showShotModal();
        if (!shotState.api) {
            const stage = document.getElementById('shotStage');
            const one = {
                id: shotState.focusId,
                image_url: link.getAttribute('href'),
                thumb_url: thumbImg ? thumbImg.getAttribute('src') : '',
                captured_label: link.dataset.shotLabel || '',
            };
            shotState.shots = [one];
            shotState.hasMore = false;
            shotState.loading = false;
            shotState.index = 0;
            renderCurrentShot();
            return;
        }
        loadAllShots(token);
    }

    document.getElementById('shotPrev')?.addEventListener('click', function() { goShot(1); });
    document.getElementById('shotNext')?.addEventListener('click', function() { goShot(-1); });
    document.addEventListener('keydown', function(e) {
        if (!shotEl || !shotEl.classList.contains('show')) return;
        if (e.key === 'ArrowLeft') {
            e.preventDefault();
            goShot(1);
        } else if (e.key === 'ArrowRight') {
            e.preventDefault();
            goShot(-1);
        }
    });

    document.getElementById('summaryBody')?.addEventListener('click', function(e) {
        const thumb = e.target.closest('.es-shot-thumb');
        if (thumb && !e.metaKey && !e.ctrlKey && !e.shiftKey && e.button === 0) {
            e.preventDefault();
            openShotViewer(thumb);
            return;
        }
        const btn = e.target.closest('.es-live-btn');
        if (btn) {
            openLiveWatch(btn.dataset.liveUrl, btn.dataset.name || 'Employee');
            return;
        }
    });
})();
</script>
@endsection
