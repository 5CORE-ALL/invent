@extends('layouts.vertical', ['title' => 'Archived Tasks', 'sidenav' => 'condensed'])

@section('css')
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        /* Statistics Cards */
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
            display: flex;
            align-items: center;
            transition: all 0.3s ease;
            border-left: 4px solid;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.12);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 16px;
            font-size: 28px;
            color: white;
        }

        .stat-content {
            flex: 1;
        }

        .stat-label {
            font-size: 11px;
            font-weight: 600;
            color: #6c757d;
            letter-spacing: 1px;
            margin-bottom: 4px;
        }

        .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #2c3e50;
            line-height: 1;
        }

        /* Red theme for archived tasks */
        .stat-card-red {
            border-left-color: #dc3545;
        }
        .stat-card-red .stat-icon {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }

        .stat-card-orange {
            border-left-color: #fd7e14;
        }
        .stat-card-orange .stat-icon {
            background: linear-gradient(135deg, #fa8305 0%, #ff6b6b 100%);
        }

        .stat-card-purple {
            border-left-color: #6f42c1;
        }
        .stat-card-purple .stat-icon {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .stat-card-pink {
            border-left-color: #e83e8c;
        }

        /* Missed status row - light yellow background */
        .deleted-row-missed,
        .deleted-row-missed .tabulator-cell {
            background-color: #fffde7 !important;
        }
        .deleted-row-missed:hover,
        .deleted-row-missed:hover .tabulator-cell {
            background-color: #fffef2 !important;
        }

        .stat-card-pink .stat-icon {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }

        .stat-card-teal {
            border-left-color: #20c997;
        }
        .stat-card-teal .stat-icon {
            background: linear-gradient(135deg, #20c997 0%, #17a2b8 100%);
        }

        .stat-card-red-missed {
            border-left-color: #dc3545;
        }
        .stat-card-red-missed .stat-icon {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
        }

        .stat-card-etc {
            border-left-color: #0d6efd;
        }
        .stat-card-etc .stat-icon {
            background: linear-gradient(135deg, #4e8cff 0%, #0d6efd 100%);
        }

        .stat-card-atc {
            border-left-color: #198754;
        }
        .stat-card-atc .stat-icon {
            background: linear-gradient(135deg, #34ce57 0%, #198754 100%);
        }

        .stat-card-l30 {
            border-left-color: #6f42c1;
        }
        .stat-card-l30 .stat-icon {
            background: linear-gradient(135deg, #a78bfa 0%, #6f42c1 100%);
        }

        /* Table styling */
        .tabulator {
            border: 1px solid #e9ecef !important;
            border-radius: 8px !important;
            font-size: 14px;
        }

        .tabulator .tabulator-header {
            background-color: #f8f9fa !important;
            border-bottom: 2px solid #e9ecef !important;
        }

        .tabulator .tabulator-header .tabulator-col {
            background-color: #f8f9fa !important;
            border-right: 1px solid #e9ecef !important;
            padding: 12px 8px !important;
        }

        .tabulator .tabulator-header .tabulator-col-title .tasks-th-vertical-letters {
            display: inline-block;
            font-weight: 700 !important;
            font-size: 11px !important;
            color: #495057 !important;
            line-height: 1.15;
            text-align: center;
            text-transform: none;
            letter-spacing: 0;
        }

        #deleted-tasks-table .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            text-align: center !important;
        }
        #deleted-tasks-table .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-sorter {
            display: none !important;
        }
        #deleted-tasks-table .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-content .tabulator-col-title {
            padding-right: 0 !important;
        }
        #deleted-tasks-table .tabulator-cell {
            text-align: center !important;
        }
        #deleted-tasks-table .tabulator-cell .d-flex {
            justify-content: center !important;
        }

        .tabulator-row {
            border-bottom: 1px solid #e9ecef !important;
            background: white !important;
        }

        .tabulator-row:hover {
            background-color: #fff5f5 !important;
        }

        .task-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
        }

        .page-title {
            font-weight: 700;
            color: #2c3e50;
            font-size: 24px;
        }

        /* Priority Badges */
        .priority-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .priority-low {
            background-color: #6c757d;
            color: #fff;
        }

        .priority-normal {
            background-color: #0d6efd;
            color: #fff;
        }

        .priority-high {
            background-color: #fd7e14;
            color: #fff;
        }

        /* Compact stat pills (replaces the big stat cards on this page) */
        .deleted-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 0.35rem;
            margin-bottom: 0.5rem;
        }
        .deleted-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.2rem 0.7rem;
            border-radius: 999px;
            color: #fff;
            font-size: 0.8rem;
            line-height: 1.2;
            white-space: nowrap;
            background: #6c757d;
        }
        .deleted-badge > i { font-size: 0.95rem; line-height: 1; }
        .deleted-badge__label { font-weight: 500; opacity: 0.95; }
        .deleted-badge__value { font-weight: 700; font-variant-numeric: tabular-nums; }
        .deleted-badge__sub { display: none; }
        .deleted-badge__eye {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 0;
            padding: 0 0.2rem;
            margin-left: 0.1rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.9);
            line-height: 1;
            cursor: pointer;
        }
        .deleted-badge__eye i { font-size: 0.95rem; color: #0f766e; }
        .deleted-badge--missed .deleted-badge__eye i { color: #dc3545; }
        .deleted-badge--red { background: #e5484d; }
        .deleted-badge--orange { background: #f59e0b; }
        .deleted-badge--purple { background: #7c5cd6; }
        .deleted-badge--pink { background: #e8589c; }
        .deleted-badge--teal { background: #20b99a; }
        .deleted-badge--missed { background: #dc3545; }
        .deleted-badge--blue { background: #3b82f6; }
        .deleted-badge--green { background: #198754; }
        .deleted-badge--l30 { background: #6f42c1; }

        /* One row of badges: equal flex share, compact, scroll on narrow screens */
        .deleted-page-stats {
            display: flex;
            flex-wrap: nowrap;
            gap: 0.4rem;
            width: 100%;
            margin-bottom: 0.5rem;
            align-items: stretch;
        }
        .deleted-page-stats .stat-card-wrap {
            flex: 1 1 0;
            min-width: 0;
        }
        .deleted-page-stats .stat-card {
            margin-bottom: 0;
            padding: 6px 8px;
            min-height: 100%;
        }
        .deleted-page-stats .stat-icon {
            width: 36px;
            height: 36px;
            min-width: 36px;
            margin-right: 8px;
            font-size: 18px;
            border-radius: 8px;
        }
        .deleted-page-stats .stat-label {
            font-size: 8px;
            letter-spacing: 0.5px;
            line-height: 1.15;
        }
        .deleted-page-stats .stat-value {
            font-size: clamp(14px, 1.5vw, 22px);
            line-height: 1.1;
        }
        .deleted-page-stats #tat-chart-eye-btn,
        .deleted-page-stats #missed-chart-eye-btn {
            padding: 0.2rem !important;
            flex-shrink: 0;
        }
        .deleted-page-stats #tat-chart-eye-btn i,
        .deleted-page-stats #missed-chart-eye-btn i {
            font-size: 1.1rem !important;
        }
        .deleted-page-stats .stat-content .stat-label.mt-1 {
            font-size: 8px !important;
        }

        @media (max-width: 1399.98px) {
            .deleted-page-stats {
                overflow-x: auto;
                overflow-y: hidden;
                -webkit-overflow-scrolling: touch;
                padding-bottom: 6px;
                scrollbar-width: thin;
            }
            .deleted-page-stats .stat-card-wrap {
                flex: 0 0 auto;
                width: min(148px, 22vw);
                min-width: min(148px, 22vw);
            }
        }

        /* Filter bar: label stacked on top of control; full bar stays one row */
        .deleted-filters-bar {
            display: flex;
            flex-wrap: nowrap;
            align-items: flex-end;
            gap: 0.5rem 0.65rem;
            overflow-x: auto;
            overflow-y: hidden;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: thin;
        }
        .deleted-filters-bar .deleted-filter-item {
            display: flex;
            flex-direction: column;
            align-items: stretch;
            gap: 0.2rem;
            flex: 1 1 0;
            min-width: 0;
        }
        .deleted-filters-bar .deleted-filter-item label {
            margin-bottom: 0;
            white-space: nowrap;
            font-size: 11px;
            font-weight: 600;
            color: #495057;
            flex-shrink: 0;
        }
        .deleted-filters-bar .deleted-filter-item .form-control,
        .deleted-filters-bar .deleted-filter-item .form-select {
            min-width: 0;
            flex: 1 1 auto;
        }
        .deleted-filters-bar .deleted-filter-item--priority {
            flex: 0 0 auto;
            min-width: 7rem;
            max-width: 9rem;
        }
        .deleted-filters-bar .deleted-filter-item--date {
            flex: 0 0 auto;
            min-width: 11.5rem;
            max-width: 14rem;
        }
        .deleted-filters-bar .deleted-filter-item--datepick {
            flex: 0 0 auto;
            min-width: 9.5rem;
            max-width: 11rem;
        }
        .deleted-filters-bar .deleted-filter-item--datepick[hidden],
        .deleted-filters-bar .deleted-filter-item--range[hidden] {
            display: none !important;
        }
        .deleted-filters-bar .deleted-filter-item--range {
            flex: 0 0 auto;
            min-width: 9.5rem;
            max-width: 11rem;
        }
        .deleted-playback-group .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            height: 26px;
            padding: 0;
            border-radius: 50%;
        }
        .deleted-playback-group .btn i { font-size: 1rem; line-height: 1; }
        .deleted-playback-group .deleted-play-auto {
            background: #28a745;
            color: #fff;
            border-color: #28a745;
        }
        .deleted-playback-group .deleted-play-pause {
            background: #ffc107;
            color: #212529;
            border-color: #ffc107;
        }
        .deleted-playback-group .btn:disabled {
            opacity: 0.45;
        }
        .deleted-playback-label {
            display: block;
            font-size: 10px;
            font-weight: 700;
            color: #0d6efd;
            white-space: nowrap;
            margin-top: 0.15rem;
        }
        .deleted-playback-label[hidden] { display: none !important; }
        .deleted-filters-bar .deleted-filter-item--back { flex: 0 0 auto; min-width: auto; }
        .deleted-filters-bar .deleted-filter-item--search {
            flex: 1.35 1 8rem;
            min-width: 8rem;
        }
    </style>
@endsection

@section('content')
    <div class="container-fluid">
        
        <!-- Page Title -->
        <div class="row">
            <div class="col-12">
                <div class="page-title-box">
                    <div class="page-title-right">
                        <ol class="breadcrumb m-0">
                            <li class="breadcrumb-item"><a href="{{ url('/') }}">Home</a></li>
                            <li class="breadcrumb-item"><a href="{{ route('tasks.index') }}">Task Manager</a></li>
                            <li class="breadcrumb-item active">Archived Tasks</li>
                        </ol>
                    </div>
                    <h4 class="page-title">
                        Archived Tasks
                        @if(!empty($selectedUserName))
                            <span class="badge bg-info ms-2" style="font-size: 0.75rem; font-weight: 600;">
                                <i class="mdi mdi-account me-1"></i>Filtered: {{ $selectedUserName }}
                                <button type="button" class="btn-close btn-close-white ms-2" style="font-size: 0.6rem;" onclick="clearUserFilter()" title="Clear filter"></button>
                            </span>
                        @endif
                        <i class="mdi mdi-information-outline text-muted ms-1" style="font-size: 16px;" title="Archived tasks are permanently deleted after 90 days." data-bs-toggle="tooltip"></i>
                    </h4>
                </div>
            </div>
        </div>

        <!-- Statistics badges (compact pills, one wrapping row) -->
        <div class="deleted-badges">
            <span class="deleted-badge deleted-badge--red"><i class="mdi mdi-delete-forever"></i><span class="deleted-badge__label">Deleted</span><span class="deleted-badge__value" id="badge-stat-total">{{ $stats['total'] }}</span></span>
            <span class="deleted-badge deleted-badge--orange"><i class="mdi mdi-calendar-month"></i><span class="deleted-badge__label">This month</span><span class="deleted-badge__value" id="badge-stat-month">{{ $stats['this_month'] }}</span></span>
            <span class="deleted-badge deleted-badge--purple"><i class="mdi mdi-calendar-week"></i><span class="deleted-badge__label">This week</span><span class="deleted-badge__value" id="badge-stat-week">{{ $stats['this_week'] }}</span></span>
            <span class="deleted-badge deleted-badge--pink"><i class="mdi mdi-calendar-today"></i><span class="deleted-badge__label">Today</span><span class="deleted-badge__value" id="badge-stat-today">{{ $stats['today'] }}</span></span>
            <span class="deleted-badge deleted-badge--teal" title="Average turnaround, last 30 days (days)"><i class="mdi mdi-clock-outline"></i><span class="deleted-badge__label">TAT 30d</span><span class="deleted-badge__value" id="badge-stat-tat">{{ $stats['tat_avg_30'] !== null ? (int) round((float) $stats['tat_avg_30']) : '-' }}</span><button type="button" class="deleted-badge__eye" id="tat-chart-eye-btn" title="View TAT trend"><i class="mdi mdi-eye"></i></button></span>
            <span class="deleted-badge deleted-badge--missed" title="Missed tasks, last 30 days"><i class="mdi mdi-alert-circle"></i><span class="deleted-badge__label">Missed 30d</span><span class="deleted-badge__value" id="badge-stat-missed">{{ $stats['missed_count_30'] ?? 0 }}</span><button type="button" class="deleted-badge__eye" id="missed-chart-eye-btn" title="View Missed trend"><i class="mdi mdi-eye"></i></button></span>
            <span class="deleted-badge deleted-badge--blue" title="Total ETC hours (sum), updates with filters"><i class="mdi mdi-timer-sand"></i><span class="deleted-badge__label">ETC hrs</span><span class="deleted-badge__value" id="badge-stat-etc">{{ number_format((int) round((float) (($stats['etc_total_minutes'] ?? 0) / 60))) }}</span></span>
            <span class="deleted-badge deleted-badge--green" title="Total ATC hours (sum), updates with filters"><i class="mdi mdi-check-circle-outline"></i><span class="deleted-badge__label">ATC hrs</span><span class="deleted-badge__value" id="badge-stat-atc">{{ number_format((int) round((float) (($stats['atc_total_minutes'] ?? 0) / 60))) }}</span></span>
            <span class="deleted-badge deleted-badge--l30" title="L30 active working hours: {{ $stats['l30_active_who'] ?? '' }}@if(($stats['l30_active_people'] ?? 1) > 1) · {{ $stats['l30_active_people'] }} people @endif · last 30 days"><i class="mdi mdi-briefcase-clock-outline"></i><span class="deleted-badge__label">L30 hrs</span><span class="deleted-badge__value" id="badge-stat-l30-hrs">{{ isset($stats['l30_active_hours']) && $stats['l30_active_hours'] !== null ? number_format((float) $stats['l30_active_hours'], 1) : '-' }}</span><span class="deleted-badge__sub" id="badge-stat-l30-sub">{{ $stats['l30_active_who'] ?? '' }}@if(($stats['l30_active_people'] ?? 1) > 1) · {{ $stats['l30_active_people'] }} people @endif · last 30 days</span></span>
        </div>

        <!-- TAT Line Graph Modal -->
        <div class="modal fade" id="tatChartModal" tabindex="-1" aria-labelledby="tatChartModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="tatChartModalLabel">
                            <i class="mdi mdi-chart-line me-2"></i>TAT – Last 30 Days (Avg days)
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div style="height: 320px;">
                            <canvas id="tat-line-chart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Missed Line Graph Modal -->
        <div class="modal fade" id="missedChartModal" tabindex="-1" aria-labelledby="missedChartModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="missedChartModalLabel">
                            <i class="mdi mdi-chart-line me-2"></i>Missed Tasks – Last 30 Days (Count)
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div style="height: 320px;">
                            <canvas id="missed-line-chart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Archived Tasks Table -->
        <div class="row">
            <div class="col-12">
                <div class="card task-card">
                    <div class="card-body">
                        <!-- Search/Filter Bar (single row: label inline with each control) -->
                        <div class="deleted-filters-bar mb-2 p-2" style="background: #f8f9fa; border-radius: 8px;">
                            <div class="deleted-filter-item deleted-filter-item--back">
                                <a href="{{ route('tasks.index') }}" class="btn btn-primary btn-sm text-nowrap">
                                    <i class="mdi mdi-arrow-left me-1"></i> Back to Tasks
                                </a>
                            </div>
                            <div class="deleted-filter-item deleted-filter-item--search">
                                <label for="filter-search" class="form-label">Search</label>
                                <input type="text" id="filter-search" class="form-control form-control-sm" placeholder="Search all">
                            </div>
                            <div class="deleted-filter-item">
                                <label for="filter-deleted-by" class="form-label">Deleted By</label>
                                <input type="text" id="filter-deleted-by" class="form-control form-control-sm" placeholder="Name">
                            </div>
                            <div class="deleted-filter-item">
                                <label for="filter-assignor" class="form-label">Assignor</label>
                                <div class="d-flex align-items-center gap-1">
                                    <input type="text" id="filter-assignor" class="form-control form-control-sm" placeholder="Name">
                                    <div class="btn-group deleted-playback-group" role="group" aria-label="Assignor playback">
                                        <button type="button" id="deleted-play-backward-assignor" class="btn btn-light btn-sm" title="Previous assignor" disabled>
                                            <i class="mdi mdi-skip-previous"></i>
                                        </button>
                                        <button type="button" id="deleted-play-pause-assignor" class="btn btn-sm deleted-play-pause" style="display:none;" title="Show all assignors">
                                            <i class="mdi mdi-pause"></i>
                                        </button>
                                        <button type="button" id="deleted-play-auto-assignor" class="btn btn-sm deleted-play-auto" title="Step through assignors">
                                            <i class="mdi mdi-play"></i>
                                        </button>
                                        <button type="button" id="deleted-play-forward-assignor" class="btn btn-light btn-sm" title="Next assignor" disabled>
                                            <i class="mdi mdi-skip-next"></i>
                                        </button>
                                    </div>
                                </div>
                                <span id="deleted-playback-label-assignor" class="deleted-playback-label" hidden></span>
                            </div>
                            <div class="deleted-filter-item">
                                <label for="filter-assignee" class="form-label">Assignee</label>
                                <div class="d-flex align-items-center gap-1">
                                    <input type="text" id="filter-assignee" class="form-control form-control-sm" placeholder="Name">
                                    <div class="btn-group deleted-playback-group" role="group" aria-label="Assignee playback">
                                        <button type="button" id="deleted-play-backward-assignee" class="btn btn-light btn-sm" title="Previous assignee" disabled>
                                            <i class="mdi mdi-skip-previous"></i>
                                        </button>
                                        <button type="button" id="deleted-play-pause-assignee" class="btn btn-sm deleted-play-pause" style="display:none;" title="Show all assignees">
                                            <i class="mdi mdi-pause"></i>
                                        </button>
                                        <button type="button" id="deleted-play-auto-assignee" class="btn btn-sm deleted-play-auto" title="Step through assignees">
                                            <i class="mdi mdi-play"></i>
                                        </button>
                                        <button type="button" id="deleted-play-forward-assignee" class="btn btn-light btn-sm" title="Next assignee" disabled>
                                            <i class="mdi mdi-skip-next"></i>
                                        </button>
                                    </div>
                                </div>
                                <span id="deleted-playback-label-assignee" class="deleted-playback-label" hidden></span>
                            </div>
                            <div class="deleted-filter-item deleted-filter-item--priority">
                                <label for="filter-priority" class="form-label">Priority</label>
                                <select id="filter-priority" class="form-select form-select-sm">
                                    <option value="">All</option>
                                    <option value="low">Low</option>
                                    <option value="normal">Normal</option>
                                    <option value="high">High</option>
                                </select>
                            </div>
                            <div class="deleted-filter-item deleted-filter-item--priority">
                                <label for="filter-status" class="form-label">Status</label>
                                <select id="filter-status" class="form-select form-select-sm">
                                    <option value="">All</option>
                                    <option value="done">Done</option>
                                    <option value="missed">Missed</option>
                                </select>
                            </div>
                            <div class="deleted-filter-item deleted-filter-item--date">
                                <label for="filter-date-range" class="form-label">Date</label>
                                <select id="filter-date-range" class="form-select form-select-sm">
                                    <option value="yesterday">Yesterday ({{ $yesterdayLabel }})</option>
                                    <option value="7">Last 7 Days</option>
                                    <option value="30" selected>Last 30 Days</option>
                                    <option value="date">Date Selection</option>
                                    <option value="custom">From – To</option>
                                </select>
                            </div>
                            <div class="deleted-filter-item deleted-filter-item--range" id="filter-from-wrap" hidden>
                                <label for="filter-date-from" class="form-label">From</label>
                                <input type="date" id="filter-date-from" class="form-control form-control-sm" value="{{ \App\Support\TaskBusinessTime::today()->subDays(7)->toDateString() }}" max="{{ \App\Support\TaskBusinessTime::today()->toDateString() }}">
                            </div>
                            <div class="deleted-filter-item deleted-filter-item--range" id="filter-to-wrap" hidden>
                                <label for="filter-date-to" class="form-label">To</label>
                                <input type="date" id="filter-date-to" class="form-control form-control-sm" value="{{ $yesterdayDate }}" max="{{ \App\Support\TaskBusinessTime::today()->toDateString() }}">
                            </div>
                            <div class="deleted-filter-item deleted-filter-item--datepick" id="filter-date-wrap" hidden>
                                <label for="filter-date" class="form-label">Select date</label>
                                <input type="date" id="filter-date" class="form-control form-control-sm" value="{{ $yesterdayDate }}" max="{{ \App\Support\TaskBusinessTime::today()->toDateString() }}">
                            </div>
                        </div>

                        <div id="deleted-tasks-table"></div>
                    </div>
                </div>
            </div>
        </div>

    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    
    <script>
        var tatChartData = @json($tatChartData ?? []);
        var tatLineChart = null;
        var missedChartData = @json($missedChartData ?? []);
        var missedLineChart = null;
        var canReviveArchivedTasks = @json($canReviveArchivedTasks ?? false);

        // Clear user filter and reload page
        function clearUserFilter() {
            $.ajax({
                url: '{{ route("tasks.setSelectedUser") }}',
                method: 'POST',
                data: {
                    user_name: '',
                    _token: '{{ csrf_token() }}'
                },
                success: function() {
                    window.location.reload();
                }
            });
        }

        $(document).ready(function() {
            // TAT badge eye icon: show line graph modal
            $('#tat-chart-eye-btn').on('click', function() {
                $('#tatChartModal').modal('show');
                setTimeout(function() { renderTatLineChart(); }, 300);
            });
            $('#tatChartModal').on('hidden.bs.modal', function() {
                if (tatLineChart) {
                    tatLineChart.destroy();
                    tatLineChart = null;
                }
            });

            // Missed badge eye icon: show line graph modal
            $('#missed-chart-eye-btn').on('click', function() {
                $('#missedChartModal').modal('show');
                setTimeout(function() { renderMissedLineChart(); }, 300);
            });
            $('#missedChartModal').on('hidden.bs.modal', function() {
                if (missedLineChart) {
                    missedLineChart.destroy();
                    missedLineChart = null;
                }
            });

            function renderTatLineChart() {
                var ctx = document.getElementById('tat-line-chart');
                if (!ctx) return;
                if (tatLineChart) {
                    tatLineChart.destroy();
                    tatLineChart = null;
                }
                var labels = tatChartData.map(function(d) { return d.label; });
                var values = tatChartData.map(function(d) { return d.avg != null ? d.avg : null; });
                tatLineChart = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Avg TAT (days)',
                            data: values,
                            borderColor: '#20c997',
                            backgroundColor: 'rgba(32, 201, 151, 0.1)',
                            fill: true,
                            tension: 0.2,
                            spanGaps: true
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: true },
                            tooltip: {
                                callbacks: {
                                    label: function(ctx) {
                                        var v = ctx.raw;
                                        if (v == null) {
                                            return 'No data';
                                        }
                                        var n = Math.round(Number(v));
                                        return (isNaN(n) ? v : n) + ' days';
                                    }
                                }
                            }
                        },
                        scales: {
                            x: { display: true, title: { display: true, text: 'Date' } },
                            y: {
                                beginAtZero: true,
                                title: { display: true, text: 'TAT (days)' },
                                ticks: {
                                    stepSize: 1,
                                    callback: function(val) {
                                        return Math.round(Number(val));
                                    }
                                }
                            }
                        }
                    }
                });
            }

            function renderMissedLineChart() {
                var ctx = document.getElementById('missed-line-chart');
                if (!ctx) return;
                if (missedLineChart) {
                    missedLineChart.destroy();
                    missedLineChart = null;
                }
                var labels = missedChartData.map(function(d) { return d.label; });
                var values = missedChartData.map(function(d) { return d.count || 0; });
                missedLineChart = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Missed Tasks (count)',
                            data: values,
                            borderColor: '#dc3545',
                            backgroundColor: 'rgba(220, 53, 69, 0.1)',
                            fill: true,
                            tension: 0.2,
                            spanGaps: false
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: true },
                            tooltip: {
                                callbacks: {
                                    label: function(ctx) {
                                        var v = ctx.raw;
                                        return v + ' task' + (v != 1 ? 's' : '');
                                    }
                                }
                            }
                        },
                        scales: {
                            x: { display: true, title: { display: true, text: 'Date' } },
                            y: {
                                beginAtZero: true,
                                title: { display: true, text: 'Count' },
                                ticks: { stepSize: 1 }
                            }
                        }
                    }
                });
            }

            function doneWhenRaw(row) {
                var completion = row && row.completion_date ? String(row.completion_date).trim() : '';
                var updated = row && row.updated_at ? String(row.updated_at).trim() : '';
                var clock = completion.match(/[ T](\d{2}):(\d{2})/);
                if (clock && !(clock[1] === '00' && clock[2] === '00')) return completion;
                var updatedClock = updated.match(/[ T](\d{2}):(\d{2})/);
                if (completion && updatedClock && !(updatedClock[1] === '00' && updatedClock[2] === '00')) {
                    return completion.slice(0, 10) + ' ' + updatedClock[1] + ':' + updatedClock[2] + ':00';
                }
                return completion || updated;
            }

            function formatOfficePst(value) {
                if (!value || value === '0000-00-00 00:00:00' || value === '0000-00-00') return '';
                var raw = String(value).trim();
                var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                var wall = raw.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
                var hasZone = /[zZ]$|[+-]\d{2}:?\d{2}$/.test(raw);
                var day, month, hh, mm;
                if (wall && !hasZone) {
                    day = String(parseInt(wall[3], 10));
                    month = months[parseInt(wall[2], 10) - 1] || '';
                    hh = wall[4];
                    mm = wall[5];
                } else {
                    var date = new Date(raw);
                    if (isNaN(date.getTime())) return '';
                    var parts = {};
                    new Intl.DateTimeFormat('en-US', {
                        timeZone: 'America/Los_Angeles',
                        day: 'numeric',
                        month: 'short',
                        hour: '2-digit',
                        minute: '2-digit',
                        hourCycle: 'h23'
                    }).formatToParts(date).forEach(function (part) {
                        if (part.type !== 'literal') parts[part.type] = part.value;
                    });
                    day = String(parseInt(parts.day, 10));
                    month = parts.month || '';
                    hh = parts.hour || '00';
                    mm = parts.minute || '00';
                }
                if (!day || !month) return '';
                return day + ' ' + month + '<br><small style="color: #6c757d;">' + hh + ':' + mm + ' PST</small>';
            }

            function formatDurationHm(minutes) {
                var n = Math.round(Number(minutes));
                if (isNaN(n)) return null;
                var abs = Math.abs(n);
                if (abs < 60) {
                    return {
                        text: abs + ' M',
                        title: abs + (abs === 1 ? ' minute' : ' minutes')
                    };
                }
                var h = Math.floor(abs / 60);
                var m = abs % 60;
                var text = h + ' H' + (m ? ' ' + m + ' M' : '');
                var title = h + (h === 1 ? ' hour' : ' hours');
                if (m) title += ' ' + m + (m === 1 ? ' minute' : ' minutes');
                return { text: text, title: title };
            }

            // Initialize Tabulator
            var table = new Tabulator("#deleted-tasks-table", {
                ajaxURL: "{{ route('tasks.deletedData') }}?range=30",
                ajaxContentType: "json",
                defaultColumn: {
                    headerHozAlign: "center",
                    hozAlign: "center",
                },
                layout: "fitData",
                pagination: true,
                paginationSize: 25,
                paginationSizeSelector: [10, 25, 50, 100],
                responsiveLayout: false,
                placeholder: "No Archived Tasks Found",
                height: "600px",
                layoutColumnsOnNewData: true,
                rowFormatter: function(row) {
                    var data = row.getData();
                    var status = (data.status && String(data.status).trim()) || '';
                    // Missed = deleted without being Done (any status other than Done)
                    if (status.toLowerCase() !== 'done') {
                        var el = row.getElement();
                        if (el) {
                            el.classList.add('deleted-row-missed');
                            el.style.setProperty('background-color', '#fffde7', 'important');
                        }
                    }
                },
                columns: [
                    {
                        title: "GROUP",
                        field: "group",
                        minWidth: 64,
                        formatter: function(cell) {
                            var value = cell.getValue();
                            if (!value) return '<span style="color: #adb5bd;">-</span>';
                            return '<span style="white-space:nowrap;">' + value + '</span>';
                        }
                    },
                    {
                        title: "PRT",
                        headerTooltip: "Priority",
                        field: "priority",
                        minWidth: 44,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var value = cell.getValue() || 'normal';
                            var key = String(value).toLowerCase();
                            var dotColors = {
                                'low': '#9ca3af',
                                'normal': '#fbbf24',
                                'high': '#fd7e14',
                                'urgent': '#fd7e14'
                            };
                            var labelMap = { 'high': 'Urgent', 'urgent': 'Urgent', 'normal': 'Normal', 'low': 'Low' };
                            var color = dotColors[key] || dotColors['normal'];
                            var label = labelMap[key] || (value.charAt(0).toUpperCase() + String(value).slice(1));
                            return '<div style="display: inline-flex; align-items: center; justify-content: center;">' +
                                '<span style="display: inline-block; width: 16px; height: 16px; border-radius: 50%; background: ' + color + '; box-shadow: 0 2px 4px rgba(0,0,0,0.2);" title="' + label + '" aria-label="' + label + '"></span>' +
                                '</div>';
                        }
                    },
                    {
                        title: "TASK", 
                        field: "title", 
                        width: 500,
                        formatter: function(cell) {
                            var title = cell.getValue() || '';
                            return '<div style="word-wrap: break-word; overflow-wrap: break-word; white-space: normal; line-height: 1.4; text-align: center;">' + 
                                   '<strong>' + title + '</strong>' + 
                                   '</div>';
                        }
                    },
                    {
                        title: "LINKS",
                        field: "links",
                        minWidth: 64,
                        hozAlign: "center",
                        headerHozAlign: "center",
                        headerSort: false,
                        formatter: function(cell) {
                            var data = cell.getRow().getData();
                            var links = [
                                { label: 'L1',      url: data.link1 || data.l1 },
                                { label: 'L2',      url: data.link2 || data.l2 },
                                { label: 'SOP',     url: data.link3 || data.training_link },
                                { label: 'Video',   url: data.link4 || data.video_link },
                                { label: 'Form',    url: data.link5 || data.form_link },
                                { label: 'Report',  url: data.link6 || data.form_report_link },
                                { label: 'CL',      url: data.link7 || data.checklist_link },
                                { label: 'PL',      url: data.link8 || data.pl },
                                { label: 'Process', url: data.link9 }
                            ];
                            var html = links.filter(function(l) {
                                    return l.url && String(l.url).trim() !== '' && String(l.url).trim() !== '-';
                                })
                                .map(function(l) {
                                    var safeUrl = String(l.url)
                                        .replace(/&/g, '&amp;')
                                        .replace(/"/g, '&quot;')
                                        .replace(/</g, '&lt;')
                                        .replace(/>/g, '&gt;');
                                    return '<a href="' + safeUrl + '" target="_blank" ' +
                                           'class="badge bg-info text-white text-decoration-none" ' +
                                           'style="font-size: 10px; font-weight: 600; margin-right: 3px;" ' +
                                           'title="' + safeUrl + '" ' +
                                           'onclick="event.stopPropagation();">' + l.label + '</a>';
                                }).join('');
                            return '<div style="white-space:nowrap;">' + (html || '<span style="color: #adb5bd;">-</span>') + '</div>';
                        }
                    },
                    {
                        title: "ASSIGNOR",
                        field: "assignor_name",
                        minWidth: 72,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var value = cell.getValue();
                            if (value && value !== '-') {
                                var firstName = value.trim().split(' ')[0];
                                var imgSrc = (row.assignor_avatar || "{{ asset('images/users/avatar-2.jpg') }}").replace(/&/g, '&amp;');
                                var nameEsc = String(firstName).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                                return '<div style="display:inline-flex; align-items:center; gap:6px; white-space:nowrap;">' +
                                    '<img src="' + imgSrc + '" alt="" class="rounded-circle" style="width:28px;height:28px;object-fit:cover;flex-shrink:0;">' +
                                    '<strong style="font-size: 11px;">' + nameEsc + '</strong>' +
                                    '</div>';
                            }
                            return '<span style="color: #adb5bd;">-</span>';
                        }
                    },
                    {
                        title: "ASSIGNEE",
                        field: "assignee_name",
                        minWidth: 72,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var value = cell.getValue();
                            if (value && value !== '-') {
                                var firstName = value.trim().split(' ')[0];
                                var imgSrc = (row.assignee_avatar || "{{ asset('images/users/avatar-2.jpg') }}").replace(/&/g, '&amp;');
                                var nameEsc = String(firstName).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                                return '<div style="display:inline-flex; align-items:center; gap:6px; white-space:nowrap;">' +
                                    '<img src="' + imgSrc + '" alt="" class="rounded-circle" style="width:28px;height:28px;object-fit:cover;flex-shrink:0;">' +
                                    '<strong style="font-size: 11px;">' + nameEsc + '</strong>' +
                                    '</div>';
                            }
                            return '<span style="color: #adb5bd;">-</span>';
                        }
                    },
                    {
                        title: "ETC",
                        field: "eta_time",
                        minWidth: 48,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var value = cell.getValue();
                            if (value === null || value === undefined || value === '') {
                                return '<span style="color: #adb5bd;">-</span>';
                            }
                            var formatted = formatDurationHm(value);
                            if (!formatted) return '<span style="color: #adb5bd;">-</span>';
                            return '<span title="' + formatted.title + '">' + formatted.text + '</span>';
                        }
                    },
                    {
                        title: "ATC",
                        field: "etc_done",
                        minWidth: 48,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var value = cell.getValue();
                            var formatted = formatDurationHm(value);
                            if (!formatted || Math.round(Number(value)) <= 0) {
                                return '<span style="color: #adb5bd;">0</span>';
                            }
                            return '<strong style="color: #28a745;" title="' + formatted.title + '">' + formatted.text + '</strong>';
                        }
                    },
                    {
                        title: "STATUS",
                        field: "status",
                        minWidth: 160,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var value = (cell.getValue() || '').trim();
                            // Done when deleted as Done; otherwise Missed (deleted without completing)
                            var display = (value.toLowerCase() === 'done') ? 'Done' : 'Missed';
                            if (display === 'Done') {
                                var when = formatOfficePst(doneWhenRaw(cell.getRow().getData() || {}))
                                    .replace(/<br\s*\/?>/gi, ' ')
                                    .replace(/<\/?small[^>]*>/gi, '');
                                return '<span style="font-weight: 600; color: #6c757d;">Done</span>'
                                    + (when ? ' <span style="font-weight: 650; color: #166534; white-space: nowrap;">' + when + '</span>' : '');
                            }
                            return '<span style="font-weight: 600; color: #dc3545;">Missed</span>';
                        }
                    },
                    {
                        title: "TAT",
                        field: "tat",
                        minWidth: 48,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var value = cell.getValue();
                            if (value !== null && value !== undefined && value !== '') {
                                var d = Math.round(Number(value));
                                return '<span style="font-weight: 600;" title="' + (isNaN(d) ? '' : d + (d === 1 ? ' day' : ' days')) + '">' + (isNaN(d) ? '-' : d) + ' D</span>';
                            }
                            return '<span style="color: #adb5bd;">-</span>';
                        }
                    },
                    {
                        title: "BY",
                        headerTooltip: "Archived by",
                        field: "deleted_by_name",
                        minWidth: 48,
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var status = ((row.status || '') + '').trim().toLowerCase();
                            if (status !== 'done') {
                                return '<strong style="color: #dc3545; white-space:nowrap;">AUTO</strong>';
                            }
                            var value = cell.getValue();
                            if (value) {
                                var firstName = value.trim().split(' ')[0];
                                var nameEsc = String(firstName).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                                return '<strong style="color: #212529; white-space:nowrap;">' + nameEsc + '</strong>';
                            }
                            return '<span style="color: #adb5bd;">-</span>';
                        }
                    },
                    {
                        title: "DONE DT",
                        headerTooltip: "Done date",
                        field: "completion_date",
                        minWidth: 72,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var html = formatOfficePst(cell.getValue());
                            return '<div style="display:inline-block; white-space:nowrap; text-align:center; line-height:1.25;">' + (html || '<span style="color: #adb5bd;">-</span>') + '</div>';
                        }
                    },
                    {
                        title: "DT",
                        headerTooltip: "Archived date",
                        field: "deleted_at",
                        minWidth: 72,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var html = formatOfficePst(cell.getValue());
                            return '<div style="display:inline-block; white-space:nowrap; text-align:center; line-height:1.25;">' + (html || '<span style="color: #adb5bd;">-</span>') + '</div>';
                        }
                    },
                    {
                        title: "ACTION",
                        field: "id",
                        minWidth: 52,
                        hozAlign: "center",
                        headerHozAlign: "center",
                        formatter: function(cell) {
                            if (!canReviveArchivedTasks) {
                                return '<span style="color: #adb5bd;">-</span>';
                            }
                            var id = cell.getValue();
                            return '<button type="button" class="btn btn-sm btn-success revive-archived-task" data-id="' + id + '" title="Revive" aria-label="Revive">' +
                                '<i class="mdi mdi-restore" aria-hidden="true"></i></button>';
                        }
                    },
                ],
            });

            // Badge stats follow the current table filters (search, Deleted By, Assignor, Assignee, priority)
            function parseRowDate(val) {
                if (val === null || val === undefined || val === '') return null;
                var t = new Date(val);
                return isNaN(t.getTime()) ? null : t;
            }

            function formatYmd(d) {
                var y = d.getFullYear();
                var m = ('0' + (d.getMonth() + 1)).slice(-2);
                var day = ('0' + d.getDate()).slice(-2);
                return y + '-' + m + '-' + day;
            }

            function startOfWeekMonday(ref) {
                var x = new Date(ref);
                x.setHours(0, 0, 0, 0);
                var dow = x.getDay();
                var diff = dow === 0 ? -6 : 1 - dow;
                x.setDate(x.getDate() + diff);
                return x;
            }

            function endOfWeekSunday(ref) {
                var s = startOfWeekMonday(ref);
                var e = new Date(s);
                e.setDate(s.getDate() + 6);
                e.setHours(23, 59, 59, 999);
                return e;
            }

            function formatEtcAtcHours(totalMinutes) {
                var h = totalMinutes / 60;
                if (!Number.isFinite(h)) {
                    return '0';
                }
                return Math.round(h).toLocaleString(undefined, { maximumFractionDigits: 0 });
            }

            function updateBadgesFromTable() {
                if (!table) return;
                // Must be the string "active" — getData(true) falls through to all rows (boolean !== "active")
                var rows = table.getData('active');
                var now = new Date();
                var month = now.getMonth();
                var year = now.getFullYear();
                var wStart = startOfWeekMonday(now);
                var wEnd = endOfWeekSunday(now);
                var thirtyAgo = new Date(now);
                thirtyAgo.setDate(thirtyAgo.getDate() - 30);

                var total = rows.length;
                var thisMonth = 0;
                var thisWeek = 0;
                var today = 0;
                var tatVals = [];
                var missed30 = 0;
                var tatByDay = {};
                var missedByDay = {};
                var etcSum = 0;
                var atcSum = 0;

                rows.forEach(function(d) {
                    // Match SQL COALESCE(eta_time,0) / COALESCE(etc_done,0) for filtered rows
                    var etcN = Number(d.eta_time);
                    etcSum += Number.isFinite(etcN) ? etcN : 0;
                    var atcN = Number(d.etc_done);
                    atcSum += Number.isFinite(atcN) ? atcN : 0;

                    var del = parseRowDate(d.deleted_at);
                    if (!del) return;

                    if (del.getMonth() === month && del.getFullYear() === year) {
                        thisMonth++;
                    }
                    if (del >= wStart && del <= wEnd) {
                        thisWeek++;
                    }
                    if (del.toDateString() === now.toDateString()) {
                        today++;
                    }

                    if (del >= thirtyAgo) {
                        var st = (d.status && String(d.status).trim()) || '';
                        var isDone = st.toLowerCase() === 'done';
                        var start = parseRowDate(d.start_date);
                        if (start) {
                            var days = Math.abs(del.getTime() - start.getTime()) / 86400000;
                            var rounded = Math.round(days);
                            tatVals.push(rounded);
                            var dk = formatYmd(del);
                            if (!tatByDay[dk]) tatByDay[dk] = [];
                            tatByDay[dk].push(rounded);
                        }
                        if (!isDone) {
                            missed30++;
                            var mk = formatYmd(del);
                            missedByDay[mk] = (missedByDay[mk] || 0) + 1;
                        }
                    }
                });

                var tatAvg = tatVals.length
                    ? Math.round(tatVals.reduce(function(a, b) { return a + b; }, 0) / tatVals.length)
                    : null;

                $('#badge-stat-total').text(total);
                $('#badge-stat-month').text(thisMonth);
                $('#badge-stat-week').text(thisWeek);
                $('#badge-stat-today').text(today);
                $('#badge-stat-tat').text(tatAvg !== null ? tatAvg : '-');
                $('#badge-stat-missed').text(missed30);
                $('#badge-stat-etc').text(formatEtcAtcHours(etcSum));
                $('#badge-stat-atc').text(formatEtcAtcHours(atcSum));

                tatChartData = [];
                missedChartData = [];
                for (var i = 29; i >= 0; i--) {
                    var day = new Date(now);
                    day.setDate(day.getDate() - i);
                    day.setHours(0, 0, 0, 0);
                    var key = formatYmd(day);
                    var label = day.toLocaleDateString(undefined, { day: '2-digit', month: 'short' });
                    var tavg = null;
                    if (tatByDay[key] && tatByDay[key].length) {
                        var sum = tatByDay[key].reduce(function(a, b) { return a + b; }, 0);
                        tavg = Math.round(sum / tatByDay[key].length);
                    }
                    tatChartData.push({ date: key, label: label, avg: tavg });
                    missedChartData.push({ date: key, label: label, count: missedByDay[key] || 0 });
                }
            }

            // ?status=missed&assignee=Name is how the MISSED badge on Task Manager opens this page.
            var urlPreset = new URLSearchParams(window.location.search);
            var missedOnly = urlPreset.get('status') === 'missed';
            if (missedOnly) $('#filter-status').val('missed');
            ['assignee', 'assignor'].forEach(function(key) {
                if (urlPreset.get(key)) $('#filter-' + key).val(urlPreset.get(key));
            });
            $('#filter-status').on('change', function() { missedOnly = false; });

            table.on('dataLoaded', function() {
                setTimeout(function() {
                    applyFilters();
                    updateBadgesFromTable();
                }, 0);
            });
            table.on('dataFiltered', function() {
                setTimeout(updateBadgesFromTable, 0);
            });

            // Apply light yellow background to Missed rows (after data load / redraw)
            function styleMissedRows() {
                table.getRows().forEach(function(row) {
                    var data = row.getData();
                    var status = (data.status && String(data.status).trim()) || '';
                    if (status.toLowerCase() !== 'done') {
                        var el = row.getElement();
                        if (el) {
                            el.classList.add('deleted-row-missed');
                            el.style.setProperty('background-color', '#fffde7', 'important');
                        }
                    }
                });
            }
            table.on('dataLoaded', function() { setTimeout(styleMissedRows, 0); });
            table.on('dataProcessed', function() { setTimeout(styleMissedRows, 0); });
            table.on('renderComplete', styleMissedRows);

            // Filter functionality
            function applyFilters() {
                table.clearFilter();
                var filters = [];
                
                var searchValue = $('#filter-search').val();
                if (searchValue) {
                    filters.push([
                        {field:"title", type:"like", value:searchValue},
                        {field:"group", type:"like", value:searchValue},
                        {field:"assignor_name", type:"like", value:searchValue},
                        {field:"assignee_name", type:"like", value:searchValue},
                        {field:"deleted_by_name", type:"like", value:searchValue}
                    ]);
                }
                
                var deletedByValue = ($('#filter-deleted-by').val() || '').trim().toLowerCase();
                if (deletedByValue) {
                    filters.push({
                        field: function(data) {
                            var status = ((data.status || '') + '').trim().toLowerCase();
                            var shown = status === 'done'
                                ? ((data.deleted_by_name || '') + '')
                                : 'AUTO';
                            return shown.toLowerCase().indexOf(deletedByValue) !== -1;
                        }
                    });
                }
                
                var assignorValue = $('#filter-assignor').val();
                if (assignorValue) {
                    filters.push({field:"assignor_name", type:"like", value:assignorValue});
                }
                
                var assigneeValue = $('#filter-assignee').val();
                if (assigneeValue) {
                    filters.push({field:"assignee_name", type:"like", value:assigneeValue});
                }
                
                var priorityValue = $('#filter-priority').val();
                if (priorityValue) {
                    filters.push({field:"priority", type:"=", value:priorityValue});
                }

                var statusValue = $('#filter-status').val();
                if (statusValue) {
                    filters.push({
                        field: function(data) {
                            var s = ((data.status || '') + '').trim().toLowerCase();
                            if (statusValue === 'done') return s === 'done';
                            // Coming from the MISSED badge: only real misses, not hand-deleted tasks.
                            if (missedOnly) return Number(data.is_missed) === 1;
                            return s !== 'done';
                        }
                    });
                }

                if (filters.length > 0) {
                    table.setFilter(filters);
                }
                // Ensure badges (incl. ETC/ATC) refresh after Tabulator applies filters
                setTimeout(function() {
                    updateBadgesFromTable();
                }, 0);
                refreshL30ActiveHours();
            }

            // L30 Active Working Hours badge: the employee picked in Assignee (else Assignor) -> that person's hours;
            // nobody picked -> the page's default (team / selected user / you).
            var l30Default = { hours: $('#badge-stat-l30-hrs').text(), sub: $('#badge-stat-l30-sub').text() };
            var l30Cache = {};
            var l30Timer = null;
            var l30Req = null;
            function paintL30(hoursText, subText) {
                $('#badge-stat-l30-hrs').text(hoursText);
                $('#badge-stat-l30-sub').text(subText);
                // The sub text (whose hours) is hidden to save space; show it on hover instead.
                $('#badge-stat-l30-sub').closest('.deleted-badge').attr('title', 'L30 active working hours: ' + subText);
            }
            function refreshL30ActiveHours() {
                var name = (($('#filter-assignee').val() || '').trim()) || (($('#filter-assignor').val() || '').trim());
                clearTimeout(l30Timer);
                if (l30Req) { l30Req.abort(); l30Req = null; }
                if (!name) {
                    paintL30(l30Default.hours, l30Default.sub);
                    return;
                }
                var key = name.toLowerCase();
                if (l30Cache[key]) {
                    paintL30(l30Cache[key].hours, l30Cache[key].sub);
                    return;
                }
                l30Timer = setTimeout(function() {
                    paintL30('…', name + ' · last 30 days');
                    l30Req = $.getJSON(@json(route('tasks.deletedL30ActiveHours')), { name: name }).done(function(res) {
                        var hrs = (res && res.hours !== null && res.hours !== undefined)
                            ? Number(res.hours).toLocaleString(undefined, { minimumFractionDigits: 1, maximumFractionDigits: 1 })
                            : '-';
                        var sub = ((res && res.hours !== null && res.hours !== undefined)
                            ? (res.name || name) + ' · last 30 days'
                            : ((res && res.message) || 'Not available'));
                        l30Cache[key] = { hours: hrs, sub: sub };
                        // Only paint if the filter still names the same person.
                        var cur = (($('#filter-assignee').val() || '').trim() || ($('#filter-assignor').val() || '').trim()).toLowerCase();
                        if (cur === key) paintL30(hrs, sub);
                    }).fail(function(_x, status) {
                        if (status === 'abort') return;
                        paintL30('-', 'Could not load hours');
                    });
                }, 350);
            }

            $('#filter-search').on('keyup', applyFilters);
            $('#filter-deleted-by').on('keyup', applyFilters);
            $('#filter-assignor').on('keyup', applyFilters);
            $('#filter-assignee').on('keyup', applyFilters);
            $('#filter-priority').on('change', applyFilters);
            $('#filter-status').on('change', applyFilters);

            var deletedDataBase = @json(route('tasks.deletedData'));
            function deletedDataUrl() {
                var range = $('#filter-date-range').val() || '30';
                var url = deletedDataBase + '?range=' + encodeURIComponent(range);
                if (range === 'date') {
                    url += '&date=' + encodeURIComponent($('#filter-date').val() || @json($yesterdayDate));
                }
                if (range === 'custom') {
                    url += '&from=' + encodeURIComponent($('#filter-date-from').val() || '');
                    url += '&to=' + encodeURIComponent($('#filter-date-to').val() || '');
                }
                return url;
            }
            function reloadDeletedByDate() {
                var range = $('#filter-date-range').val() || '';
                $('#filter-date-wrap').prop('hidden', range !== 'date');
                $('#filter-from-wrap, #filter-to-wrap').prop('hidden', range !== 'custom');
                table.setData(deletedDataUrl());
            }
            $('#filter-date-range').on('change', reloadDeletedByDate);
            $('#filter-date').on('change', function() {
                if (($('#filter-date-range').val() || '') === 'date') {
                    reloadDeletedByDate();
                }
            });
            $('#filter-date-from, #filter-date-to').on('change', function() {
                if (($('#filter-date-range').val() || '') === 'custom') {
                    reloadDeletedByDate();
                }
            });

            function playbackNames(field) {
                var seen = {};
                var list = [];
                (table.getData() || []).forEach(function (row) {
                    var name = String(row[field] || '').trim();
                    if (!name || name === '-') return;
                    var key = name.toLowerCase();
                    if (seen[key]) return;
                    seen[key] = true;
                    list.push(name);
                });
                list.sort(function (a, b) { return a.localeCompare(b); });
                return list;
            }

            function bindUserPlayback(kind, field) {
                var list = [];
                var index = -1;
                var active = false;
                var $play = $('#deleted-play-auto-' + kind);
                var $pause = $('#deleted-play-pause-' + kind);
                var $prev = $('#deleted-play-backward-' + kind);
                var $next = $('#deleted-play-forward-' + kind);
                var $label = $('#deleted-playback-label-' + kind);
                var $input = $('#filter-' + kind);

                function paint() {
                    var atStart = index <= 0;
                    var atEnd = index >= list.length - 1;
                    $prev.prop('disabled', !active || atStart);
                    $next.prop('disabled', !active || atEnd);
                    if (active && list.length && index >= 0) {
                        $label.text(list[index] + ' (' + (index + 1) + '/' + list.length + ')').prop('hidden', false);
                    } else {
                        $label.prop('hidden', true).text('');
                    }
                }
                function show(i) {
                    index = i;
                    $input.val(list[index]);
                    applyFilters();
                    paint();
                }
                function start() {
                    list = playbackNames(field);
                    if (!list.length) return;
                    active = true;
                    $play.hide();
                    $pause.show();
                    show(0);
                }
                function stop() {
                    active = false;
                    index = -1;
                    list = [];
                    $input.val('');
                    applyFilters();
                    $pause.hide();
                    $play.show();
                    paint();
                }
                $play.on('click', start);
                $pause.on('click', stop);
                $next.on('click', function () {
                    if (!active || index >= list.length - 1) return;
                    show(index + 1);
                });
                $prev.on('click', function () {
                    if (!active || index <= 0) return;
                    show(index - 1);
                });
            }
            bindUserPlayback('assignor', 'assignor_name');
            bindUserPlayback('assignee', 'assignee_name');

            // Revive archived task (president access only)
            $(document).on('click', '.revive-archived-task', function() {
                if (!canReviveArchivedTasks) return;
                var id = $(this).data('id');
                if (!id) return;
                if (!confirm('Revive this archived task?')) return;

                $.ajax({
                    url: '/tasks/deleted/' + id + '/revive',
                    type: 'POST',
                    data: { _token: '{{ csrf_token() }}' },
                    success: function(resp) {
                        alert((resp && resp.message) ? resp.message : 'Task revived successfully.');
                        table.replaceData();
                    },
                    error: function(xhr) {
                        var msg = (xhr.responseJSON && xhr.responseJSON.message)
                            ? xhr.responseJSON.message
                            : 'Failed to revive task.';
                        alert(msg);
                    }
                });
            });
        });
    </script>
@endsection
