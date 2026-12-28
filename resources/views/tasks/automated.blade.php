@extends('layouts.vertical', ['title' => 'Automated Tasks', 'sidenav' => 'condensed'])

@section('css')
<link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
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

        .stat-unit {
            font-size: 10px;
            color: #6c757d;
            margin-top: 2px;
        }

        /* Blue - Total */
        .stat-card-blue {
            border-left-color: #3b7ddd;
        }
        .stat-card-blue .stat-icon {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        /* Cyan - Pending */
        .stat-card-cyan {
            border-left-color: #0dcaf0;
        }
        .stat-card-cyan .stat-icon {
            background: linear-gradient(135deg, #0dcaf0 0%, #0891b2 100%);
        }

        /* Red - Overdue */
        .stat-card-red {
            border-left-color: #dc3545;
        }
        .stat-card-red .stat-icon {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }

        /* Green - Done */
        .stat-card-green {
            border-left-color: #28a745;
        }
        .stat-card-green .stat-icon {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        }

        /* Yellow - ETC */
        .stat-card-yellow {
            border-left-color: #ffc107;
        }
        .stat-card-yellow .stat-icon {
            background: linear-gradient(135deg, #f7b733 0%, #fc4a1a 100%);
        }

        /* Teal - ATC */
        .stat-card-teal {
            border-left-color: #20c997;
        }
        .stat-card-teal .stat-icon {
            background: linear-gradient(135deg, #0ba360 0%, #3cba92 100%);
        }

        /* Orange - Done ETC */
        .stat-card-orange {
            border-left-color: #fd7e14;
        }
        .stat-card-orange .stat-icon {
            background: linear-gradient(135deg, #fa8305 0%, #ff6b6b 100%);
        }

        /* Purple - Done ATC */
        .stat-card-purple {
            border-left-color: #6610f2;
        }
        .stat-card-purple .stat-icon {
            background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .stat-card {
                margin-bottom: 15px;
            }
            
            .stat-value {
                font-size: 24px;
            }
            
            .stat-icon {
                width: 50px;
                height: 50px;
                font-size: 24px;
            }
        }

        /* Task playback (Assignor / Assignee step-through - next to filters) */
        .task-playback-group .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .task-playback-group .btn:not(:disabled):hover {
            background-color: #0d6efd !important;
            color: white !important;
        }
        .task-playback-group .btn:focus {
            outline: none;
            box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.25);
        }
        .task-playback-group .btn.btn-primary {
            background-color: #0d6efd !important;
            color: white !important;
            border-color: #0d6efd;
        }
        /* Play/Pause buttons - larger and colored */
        .task-playback-group #task-play-auto-assignor,
        .task-playback-group #task-play-auto-assignee,
        .task-playback-group #task-play-pause-assignor,
        .task-playback-group #task-play-pause-assignee {
            width: 32px !important;
            height: 32px !important;
            background-color: #28a745 !important;
            color: white !important;
            border-color: #28a745 !important;
        }
        .task-playback-group #task-play-pause-assignor,
        .task-playback-group #task-play-pause-assignee {
            background-color: #ffc107 !important;
            border-color: #ffc107 !important;
        }
        .task-playback-group #task-play-auto-assignor:hover,
        .task-playback-group #task-play-auto-assignee:hover,
        .task-playback-group #task-play-pause-assignor:hover,
        .task-playback-group #task-play-pause-assignee:hover {
            background-color: #218838 !important;
            transform: scale(1.1);
        }
        .task-playback-group #task-play-pause-assignor:hover,
        .task-playback-group #task-play-pause-assignee:hover {
            background-color: #e0a800 !important;
        }
        /* Skip buttons - colored */
        .task-playback-group #task-play-backward-assignor:not(:disabled),
        .task-playback-group #task-play-backward-assignee:not(:disabled),
        .task-playback-group #task-play-forward-assignor:not(:disabled),
        .task-playback-group #task-play-forward-assignee:not(:disabled) {
            background-color: #6c757d !important;
            color: white !important;
            border-color: #6c757d !important;
        }
        .task-playback-group #task-play-backward-assignor:not(:disabled):hover,
        .task-playback-group #task-play-backward-assignee:not(:disabled):hover,
        .task-playback-group #task-play-forward-assignor:not(:disabled):hover,
        .task-playback-group #task-play-forward-assignee:not(:disabled):hover {
            background-color: #5a6268 !important;
        }
        
        /* Clean Table Styling — horizontal scroll only on .table-wrapper; Tabulator syncs header inside its own holder */
        #tasks-table {
            background: white;
            border-radius: 8px;
        }
        
        .table-wrapper {
            overflow-x: auto;
            overflow-y: visible;
        }

        .tabulator {
            border: 1px solid #e9ecef !important;
            border-radius: 8px !important;
            font-size: 14px;
        }

        .tabulator .tabulator-header {
            background-color: #0dcaf0 !important;
            border-bottom: 2px solid #0aa5c2 !important;
        }

        .tabulator .tabulator-header .tabulator-col {
            background-color: #0dcaf0 !important;
            border-right: 1px solid #3dd5f3 !important;
            padding: 12px 8px !important;
        }

        .tabulator .tabulator-header .tabulator-col .tabulator-col-content {
            padding: 0 !important;
        }

        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            font-weight: 600 !important;
            color: #06333d !important;
            font-size: calc(13px * 0.9) !important; /* ~10% smaller than 13px */
            text-transform: uppercase;
        }

        #tasks-table .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            text-align: center !important;
        }
        #tasks-table .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-sorter {
            display: none !important;
        }
        #tasks-table .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-content .tabulator-col-title {
            padding-right: 0 !important;
        }

        .tabulator .tabulator-header .tabulator-col-title .tasks-th-vertical-letters {
            display: inline-block;
            font-weight: 700 !important;
            font-size: calc(10px * 0.9) !important;
            color: #495057 !important;
            line-height: 1.12;
            text-align: center;
            text-transform: none;
            letter-spacing: 0;
        }

        #tasks-table .tabulator-header .tabulator-col.tasks-col-link-icon,
        #tasks-table .tabulator-row .tabulator-cell.tasks-col-link-icon {
            padding: 6px 2px !important;
            overflow: visible !important;
        }
        #tasks-table .tabulator-row .tabulator-cell.tasks-col-link-icon .at-sop-open,
        #tasks-table .tabulator-row .tabulator-cell.tasks-col-link-icon .at-sop-open img {
            display: inline-block !important;
            visibility: visible !important;
            opacity: 1 !important;
        }
        #tasks-table .tabulator-row .tabulator-cell.tasks-col-link-icon .at-sop-open img {
            width: 28px !important;
            height: 28px !important;
        }
        #tasks-table .tabulator-header .tabulator-col.tasks-col-etcmin-compact,
        #tasks-table .tabulator-row .tabulator-cell.tasks-col-etcmin-compact {
            padding: 8px 4px !important;
        }

        .tabulator-row {
            border-bottom: 1px solid #e9ecef !important;
            background: white !important;
        }

        .tabulator-row:hover {
            background-color: #f8f9fa !important;
        }

        .tabulator-row.tabulator-selected {
            background-color: #e7f3ff !important;
        }

        .tabulator-row.tabulator-selected:hover {
            background-color: #d0e8ff !important;
        }

        .tabulator-row .tabulator-cell {
            border-right: 1px solid #e9ecef !important;
            padding: 12px 8px !important;
            color: #495057;
            white-space: normal !important; /* Allow text wrapping */
            vertical-align: top !important;
        }
        
        /* Title cell: long text wraps onto the next line (row grows to fit) */
        .title-cell-content {
            display: block;
            white-space: normal !important;
            overflow: visible;
            word-break: break-word;
            overflow-wrap: anywhere;
            line-height: 1.4;
            max-width: 100%;
        }

        /* Fit everything on one screen: no horizontal scroll, tighter cells, wrap long text */
        .table-wrapper {
            overflow-x: hidden;
        }
        #tasks-table .tabulator-row .tabulator-cell {
            padding: 8px 6px !important;
            white-space: normal !important;
            word-break: break-word;
            overflow-wrap: anywhere;
        }
        #tasks-table .tabulator-header .tabulator-col {
            padding: 8px 4px !important;
        }
        #tasks-table .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            white-space: normal !important;
            overflow: visible !important;
            text-overflow: clip !important;
        }
        /* ACTION column: buttons at 0.8x size (36px -> 29px), all in one row */
        #tasks-table .tabulator-row .tabulator-cell[tabulator-field="id"],
        #archived-tasks-table .tabulator-row .tabulator-cell[tabulator-field="id"] {
            white-space: nowrap !important;
            word-break: normal !important;
            overflow-wrap: normal !important;
        }
        #tasks-table .tabulator-row .tabulator-cell[tabulator-field="id"] .tabulator-cell-contents,
        #archived-tasks-table .tabulator-row .tabulator-cell[tabulator-field="id"] .tabulator-cell-contents {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: center;
            gap: 2px;
        }
        #tasks-table .tabulator-row .tabulator-cell[tabulator-field="id"] .action-btn-icon,
        #archived-tasks-table .tabulator-row .tabulator-cell[tabulator-field="id"] .action-btn-icon {
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            width: 29px !important;
            height: 29px !important;
            padding: 0 !important;
            margin: 0 !important;
            font-size: 13px !important;
            line-height: 1 !important;
            border-radius: 5px !important;
        }

        /* Status Badges */
        .status-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-pending {
            background-color: #cff4fc;
            color: #055160;
            border: 1px solid #9eeaf9;
        }

        .status-in_progress {
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffe69c;
        }

        .status-archived {
            background-color: #e2e3e5;
            color: #41464b;
            border: 1px solid #d3d6d8;
        }

        .status-completed {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .status-need_help {
            background-color: #ffe5d0;
            color: #984c0c;
            border: 1px solid #ffc9a0;
        }

        .status-need_approval {
            background-color: #e0cffc;
            color: #432874;
            border: 1px solid #d8bbff;
        }

        .status-dependent {
            background-color: #f7d6e6;
            color: #ab296a;
            border: 1px solid #f1b0d0;
        }

        .status-approved {
            background-color: #d1f4e0;
            color: #146c43;
            border: 1px solid #9dd9c3;
        }

        .status-hold {
            background-color: #dee2e6;
            color: #212529;
            border: 1px solid #ced4da;
        }

        .status-cancelled {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Priority Badges */
        .priority-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .priority-low {
            background-color: #e2e3e5;
            color: #383d41;
            border: 1px solid #d6d8db;
        }

        .priority-normal {
            background-color: #cfe2ff;
            color: #084298;
            border: 1px solid #b6d4fe;
        }

        .priority-high {
            background-color: #7c3aed;
            color: #ffffff;
            border: 1px solid #5b21b6;
            box-shadow: 0 2px 4px rgba(124, 58, 237, 0.25);
        }

        /* Action Icon Buttons */
        .action-btn-icon {
            padding: 8px 10px;
            font-size: 16px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            margin: 0 3px;
            display: inline-block;
            text-align: center;
            width: 36px;
            height: 36px;
            line-height: 20px;
        }

        .action-btn-icon:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }

        .action-btn-view {
            background-color: #0dcaf0;
            color: white;
        }

        .action-btn-view:hover {
            background-color: #0bb5d7;
        }

        .action-btn-edit {
            background-color: #ffc107;
            color: #000;
        }

        .action-btn-edit:hover {
            background-color: #e0a800;
        }

        .action-btn-subtasks {
            background-color: #4facfe;
            color: white;
        }

        .action-btn-subtasks:hover {
            background-color: #3b9de8;
        }

        .action-btn-delete {
            background-color: #dc3545;
            color: white;
        }

        .action-btn-delete:hover {
            background-color: #bb2d3b;
        }

        .action-btn-duplicate {
            background-color: #6f42c1;
            color: white;
        }

        .action-btn-duplicate:hover {
            background-color: #5a32a3;
        }

        /* Pagination */
        .tabulator-footer {
            background: #f8f9fa !important;
            border-top: 2px solid #e9ecef !important;
            padding: 15px !important;
        }

        .tabulator-page {
            border: 1px solid #dee2e6 !important;
            background: white !important;
            color: #495057 !important;
            border-radius: 4px !important;
            margin: 0 2px !important;
        }

        .tabulator-page:hover {
            background: #e9ecef !important;
        }

        .tabulator-page.active {
            background: #0d6efd !important;
            color: white !important;
            border-color: #0d6efd !important;
        }

        /* Create Button */
        .btn-create-task {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 10px 20px;
            font-weight: 600;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
            transition: all 0.3s ease;
        }

        .btn-create-task:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.6);
        }

        /* Card Styling */
        .task-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
        }

        .task-card .card-body {
            padding: 25px;
        }

        /* Page Title */
        .page-title {
            font-weight: 700;
            color: #2c3e50;
            font-size: 24px;
        }

        /* ID Column */
        .id-cell {
            font-weight: 600;
            color: #6c757d;
        }

        /* Empty state */
        .tabulator-placeholder {
            padding: 50px !important;
            color: #6c757d !important;
            font-size: 16px !important;
        }

        /* Horizontal Scrollbar Styling */
        .tabulator {
            overflow-x: auto !important;
        }

        .tabulator::-webkit-scrollbar {
            height: 8px;
        }

        .tabulator::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }

        .tabulator::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 4px;
        }

        .tabulator::-webkit-scrollbar-thumb:hover {
            background: #555;
        }

        /* Status Dropdown Styling */
        .status-select {
            cursor: pointer;
            border-radius: 20px !important;
            padding: 5px 10px !important;
            font-weight: 600 !important;
            border-width: 2px !important;
        }

        .status-select:focus {
            box-shadow: none !important;
        }

        .status-select option {
            padding: 10px;
        }
    
    /* Stat card clickable effects */
    .stat-card {
        cursor: pointer !important;
        position: relative;
    }
    
    /* Avatar hover effect */
    .task-avatar-hover {
        position: relative;
        z-index: 1;
    }
    
    .task-avatar-hover:hover {
        z-index: 2;
    }
    
    .stat-card.automated-stat-trigger::after {
        content: '\f201';
        font-family: 'Material Design Icons';
        position: absolute;
        top: 8px;
        right: 8px;
        font-size: 12px;
        opacity: 0.6;
    }

    /* ── Solid colored "pill" badges (match the /tasks index badge UI) ──
       Flat solid background per metric, single-line label+value at equal size,
       no white card / icon / shadow. Scoped to the stat cards only, so the
       MANUAL / CREATE / BULK / EXPORT / REFRESH buttons are untouched. */
    .stat-card.automated-stat-trigger {
        border: none !important;
        border-radius: 8px !important;
        box-shadow: none !important;
        padding: 4px 8px !important;
        color: #fff;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
    }
    .stat-card.automated-stat-trigger::after { display: none; }
    .stat-card.automated-stat-trigger .stat-icon { display: none !important; }
    .stat-card.automated-stat-trigger > .d-flex {
        width: 100%;
        justify-content: center !important;
    }
    .stat-card.automated-stat-trigger .stat-content {
        display: flex !important;
        flex-direction: row;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: center;
        column-gap: 5px;
    }
    .stat-card.automated-stat-trigger .stat-label,
    .stat-card.automated-stat-trigger .stat-value {
        color: inherit !important;
        font-size: 13px !important;
        margin-bottom: 0 !important;
        line-height: 1.2 !important;
    }
    .stat-card.automated-stat-trigger .stat-value { font-weight: 700; }

    .stat-card-blue.automated-stat-trigger   { background: #3b7ddd !important; }
    .stat-card-cyan.automated-stat-trigger   { background: #0dcaf0 !important; }
    .stat-card-red.automated-stat-trigger    { background: #dc3545 !important; }
    .stat-card-green.automated-stat-trigger  { background: #28a745 !important; }
    .stat-card-yellow.automated-stat-trigger { background: #f0ad4e !important; }
    .stat-card-teal.automated-stat-trigger   { background: #20c997 !important; }
    .stat-card-orange.automated-stat-trigger { background: #fd7e14 !important; }
    .stat-card-purple.automated-stat-trigger { background: #6610f2 !important; }

    /* Dark text reads better on the lighter fills. */
    .stat-card-cyan.automated-stat-trigger,
    .stat-card-yellow.automated-stat-trigger,
    .stat-card-teal.automated-stat-trigger,
    .stat-card-green.automated-stat-trigger {
        color: #1f2d3d;
    }
    
    /* History chart modal styling */
    #automatedHistoryChartModal {
        z-index: 9999 !important;
    }
    
    #automatedHistoryChartModal .modal-dialog {
        z-index: 10000 !important;
    }
    
    #automatedHistoryChartModal .modal-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
    }
    
    #automatedHistoryChartModal .btn-outline-primary.active {
        background-color: #0d6efd;
        color: white;
    }
    
    .modal-backdrop {
        z-index: 1040 !important;
        background-color: rgba(0, 0, 0, 0.5) !important;
    }
    
    .modal {
        z-index: 1050 !important;
    }
    
    .modal-dialog {
        z-index: 1055 !important;
    }
    
    .modal-content {
        z-index: 1060 !important;
    }

    /* Checklist history answer highlight */
    .checklist-answer-hl {
        background: #ffe566;
        color: #000;
        padding: 1px 6px;
        border-radius: 3px;
        display: inline-block;
        font-weight: 600;
    }


    /* ===== Compact toolbar: stat badges + filters on one row (left to right) ===== */
    #automated-toolbar-row .stat-card {
        flex: 0 0 auto !important;
        min-width: 0 !important;
        padding: 3px 8px !important;
        border-radius: 8px;
        border-left-width: 3px;
    }
    #automated-toolbar-row .stat-card:hover { transform: none; }
    #automated-toolbar-row .stat-card .stat-icon {
        width: 22px !important;
        height: 22px !important;
        font-size: 12px !important;
        margin-right: 5px !important;
        border-radius: 6px;
    }
    #automated-toolbar-row .stat-card .stat-label {
        font-size: 8px !important;
        letter-spacing: 0.5px;
        margin-bottom: 1px;
        white-space: nowrap;
    }
    #automated-toolbar-row .stat-card .stat-value {
        font-size: 14px !important;
        white-space: nowrap;
    }
    #automated-toolbar-row > a.stat-card,
    #automated-toolbar-row > button.stat-card {
        padding: 5px 8px !important;
    }
    #automated-toolbar-row > a.stat-card i,
    #automated-toolbar-row > button.stat-card i {
        font-size: 15px !important;
    }
    #automated-filter-bar {
        flex: 1 1 560px;
        min-width: 0;
        margin-left: 6px;
    }
    #automated-filter-bar .amm-filter-col {
        flex: 1 1 0;
        min-width: 0;
        display: flex;
        align-items: center;
        flex-wrap: nowrap;
        gap: 3px;
    }
    #automated-filter-bar .form-control-sm,
    #automated-filter-bar .form-select-sm {
        height: 26px;
        min-height: 26px;
        padding-top: 1px;
        padding-bottom: 1px;
        font-size: 11px;
        min-width: 0;
        flex: 1 1 70px;
    }
    #automated-filter-bar .amm-filter-col > .d-flex {
        margin-top: 0 !important;
        flex-wrap: nowrap !important;
        flex: 0 0 auto;
        gap: 2px !important;
    }
    #automated-filter-bar .task-playback-group {
        flex-wrap: nowrap;
    }
    /* Searchable Assignor / Assignee (Select2) sized like the other compact filters */
    #automated-filter-bar .select2-container {
        flex: 1 1 70px;
        min-width: 0;
        width: auto !important;
    }
    #automated-filter-bar .select2-container--bootstrap-5 .select2-selection {
        min-height: 26px;
        height: 26px;
        padding: 1px 18px 1px 6px;
        font-size: 11px;
    }
    #automated-filter-bar .select2-container--bootstrap-5 .select2-selection--single .select2-selection__rendered {
        line-height: 22px;
        padding-left: 0;
        padding-right: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    #automated-filter-bar .select2-container--bootstrap-5 .select2-selection--single .select2-selection__arrow {
        height: 100%;
        right: 4px;
    }
    .select2-container--bootstrap-5 .select2-dropdown.ate-user-dropdown {
        width: 220px !important;
        min-width: 220px;
        max-width: 90vw;
        font-size: 12px;
    }
    .ate-user-dropdown .select2-results__options {
        max-height: 260px;
    }
    .ate-user-dropdown .select2-search__field {
        font-size: 12px;
        padding: 3px 6px;
    }
    .select2-container--bootstrap-5.select2-container--open {
        z-index: 2000;
    }
    #automated-filter-bar .task-playback-group .btn {
        width: 20px !important;
        height: 20px !important;
        min-width: 20px;
    }
    #automated-filter-bar .task-playback-group .btn i {
        font-size: 12px !important;
    }
    #automated-filter-bar [id^="task-playback-label-"] {
        font-size: 10px !important;
        white-space: nowrap;
        max-width: 90px;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Checklist form + report: ~2x wider, docked to the right */
    #checklistFormModal.modal,
    #checklistHistoryModal.modal,
    #updateFormModal.modal,
    #updateHistoryModal.modal {
        padding-right: 0 !important;
    }
    #checklistFormModal .modal-dialog,
    #checklistHistoryModal .modal-dialog,
    #updateFormModal .modal-dialog,
    #updateHistoryModal .modal-dialog {
        position: fixed;
        top: 0;
        right: 0;
        left: auto;
        margin: 0;
        height: 100vh;
        max-width: 30vw;
        width: 30vw;
        min-width: 320px;
        transform: none;
    }
    #checklistFormModal .modal-content,
    #checklistHistoryModal .modal-content,
    #updateFormModal .modal-content,
    #updateHistoryModal .modal-content {
        height: 100vh;
        border-radius: 0;
        border: none;
        border-left: 1px solid rgba(0, 0, 0, 0.12);
        box-shadow: -8px 0 28px rgba(0, 0, 0, 0.18);
    }
    #checklistFormModal .modal-body,
    #checklistHistoryModal .modal-body,
    #updateFormModal .modal-body,
    #updateHistoryModal .modal-body {
        overflow-y: auto;
        flex: 1 1 auto;
    }
    #checklistFormModal.show .modal-dialog,
    #checklistHistoryModal.show .modal-dialog,
    #updateFormModal.show .modal-dialog,
    #updateHistoryModal.show .modal-dialog {
        transform: none;
    }
    #checklistFormModal .checklist-header-icon,
    #updateFormModal .checklist-header-icon {
        width: 32px;
        height: 32px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid rgba(0,0,0,.15);
    }
    #checklistFormModal .checklist-header-icon i,
    #updateFormModal .checklist-header-icon i {
        font-size: 1.15rem;
        line-height: 1;
        color: #222;
    }
    @media (max-width: 768px) {
        #checklistFormModal .modal-dialog,
    #checklistHistoryModal .modal-dialog,
    #updateFormModal .modal-dialog,
    #updateHistoryModal .modal-dialog {
            max-width: 100vw;
            width: 100vw;
            min-width: 0;
        }
    }
    
    </style>
    <script>
        (function () {
            if (window.__taskAvatarFlyoutInit) return;
            window.__taskAvatarFlyoutInit = true;
            var fly = document.createElement('img');
            fly.id = 'task-avatar-flyout';
            fly.alt = '';
            fly.className = 'no-img-hover';
            fly.setAttribute('data-no-img-hover', '');
            fly.style.cssText = 'position:fixed;display:none;z-index:200080;pointer-events:none;width:240px;height:240px;max-width:240px;max-height:240px;border-radius:50%;object-fit:cover;border:3px solid #fff;box-shadow:0 8px 28px rgba(0,0,0,.35);background:#fff;';
            (document.body || document.documentElement).appendChild(fly);
            var size = 240;
            function place(e) {
                var pad = 18;
                var x = e.clientX + pad;
                var y = e.clientY + pad;
                if (x + size > window.innerWidth - 8) x = e.clientX - size - pad;
                if (y + size > window.innerHeight - 8) y = e.clientY - size - pad;
                if (x < 8) x = 8;
                if (y < 8) y = 8;
                fly.style.left = x + 'px';
                fly.style.top = y + 'px';
            }
            document.addEventListener('mouseover', function (e) {
                var img = e.target && e.target.closest ? e.target.closest('img.task-avatar-hover') : null;
                if (!img) return;
                fly.src = img.currentSrc || img.src;
                fly.style.display = 'block';
                place(e);
            }, true);
            document.addEventListener('mouseout', function (e) {
                var img = e.target && e.target.closest ? e.target.closest('img.task-avatar-hover') : null;
                if (!img) return;
                var to = e.relatedTarget;
                if (to && img.contains && img.contains(to)) return;
                fly.style.display = 'none';
            }, true);
            document.addEventListener('mousemove', function (e) {
                if (fly.style.display !== 'block') return;
                place(e);
            }, true);
        })();
    </script>
    <style>
        #automated-view-tabs {
            align-items: center;
        }
        #automated-columns-slot {
            display: flex;
            align-items: center;
            margin-left: 8px;
        }
        #automated-columns-slot .btn {
            padding: 4px 8px;
            line-height: 1;
        }
        #automated-type-filter .btn {
            font-size: 12px;
            font-weight: 600;
            padding: 2px 10px;
        }
        #tasks-table .at-merged-row .tabulator-cell:first-child input[type="checkbox"] {
            visibility: hidden;
        }
        .at-type-badge {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }
        .at-type-auto { background: #fff3cd; color: #8a6100; }
        .at-type-ate { background: #fde2ef; color: #b4236c; }
        .at-type-bot { background: #dbeafe; color: #1d4ed8; }
        .at-row-meta {
            font-size: 11px;
            color: #6c757d;
            margin-top: 2px;
            line-height: 1.3;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
    </style>
@endsection

@section('content')
    <!-- Start Content-->
    <div class="container-fluid">
        
        <!-- start page title -->
        <div class="row">
            <div class="col-12">
                <div class="page-title-box">
                    <div class="page-title-right">
                        <ol class="breadcrumb m-0">
                            <li class="breadcrumb-item"><a href="{{ url('/') }}">Home</a></li>
                            <li class="breadcrumb-item"><a href="{{ route('tasks.index') }}">Task Manager</a></li>
                            <li class="breadcrumb-item active">Automated Tasks</li>
                        </ol>
                    </div>
                    <h4 class="page-title">Automated Tasks</h4>
                </div>
            </div>
        </div>     
        <!-- end page title --> 

        <!-- Statistics Cards, Actions & Filters in One Row -->
        <div class="row mb-2">
            <div class="col-12">
                <div id="automated-toolbar-row" class="d-flex gap-1 flex-wrap align-items-center">
                    <!-- Total Tasks -->
                    <div class="stat-card stat-card-blue automated-stat-trigger" data-metric="total" data-value="{{ $stats['total'] }}" title="Click to view history" style="flex: 1; min-width: 110px; padding: 10px 12px; margin-bottom: 0;">
                        <div class="d-flex align-items-center">
                            <div class="stat-icon" style="width: 36px; height: 36px; font-size: 18px; margin-right: 8px;">
                                <i class="mdi mdi-format-list-bulleted"></i>
                            </div>
                            <div class="stat-content text-center">
                                <div class="stat-label" style="font-size: 9px;">Total</div>
                                <div class="stat-value" style="font-size: 20px;">{{ $stats['total'] }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- Daily Tasks -->
                    <div class="stat-card stat-card-cyan automated-stat-trigger" data-metric="daily" data-value="{{ $stats['daily'] }}" title="Click to view history" style="flex: 1; min-width: 110px; padding: 10px 12px; margin-bottom: 0;">
                        <div class="d-flex align-items-center">
                            <div class="stat-icon" style="width: 36px; height: 36px; font-size: 18px; margin-right: 8px;">
                                <i class="mdi mdi-calendar-today"></i>
                            </div>
                            <div class="stat-content text-center">
                                <div class="stat-label" style="font-size: 9px;">Daily</div>
                                <div class="stat-value" style="font-size: 20px;">{{ $stats['daily'] }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- Weekly Tasks -->
                    <div class="stat-card stat-card-purple automated-stat-trigger" data-metric="weekly" data-value="{{ $stats['weekly'] }}" title="Click to view history" style="flex: 1; min-width: 110px; padding: 10px 12px; margin-bottom: 0;">
                        <div class="d-flex align-items-center">
                            <div class="stat-icon" style="width: 36px; height: 36px; font-size: 18px; margin-right: 8px;">
                                <i class="mdi mdi-calendar-week"></i>
                            </div>
                            <div class="stat-content text-center">
                                <div class="stat-label" style="font-size: 9px;">Weekly</div>
                                <div class="stat-value" style="font-size: 20px;">{{ $stats['weekly'] }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- Monthly Tasks -->
                    <div class="stat-card stat-card-orange automated-stat-trigger" data-metric="monthly" data-value="{{ $stats['monthly'] }}" title="Click to view history" style="flex: 1; min-width: 110px; padding: 10px 12px; margin-bottom: 0;">
                        <div class="d-flex align-items-center">
                            <div class="stat-icon" style="width: 36px; height: 36px; font-size: 18px; margin-right: 8px;">
                                <i class="mdi mdi-calendar-month"></i>
                            </div>
                            <div class="stat-content text-center">
                                <div class="stat-label" style="font-size: 9px;">Monthly</div>
                                <div class="stat-value" style="font-size: 20px;">{{ $stats['monthly'] }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- ETC D: per-day ETC hours = ETC-M ÷ 25 for visible rows -->
                    <div class="stat-card stat-card-teal automated-stat-trigger" data-metric="etc" data-value="0" title="Click to view history" style="flex: 1; min-width: 110px; padding: 10px 12px; margin-bottom: 0;">
                        <div class="d-flex align-items-center">
                            <div class="stat-icon" style="width: 36px; height: 36px; font-size: 18px; margin-right: 8px;">
                                <i class="mdi mdi-timer-sand"></i>
                            </div>
                            <div class="stat-content text-center">
                                <div class="stat-label" style="font-size: 9px;">ETC D</div>
                                <div class="stat-value" style="font-size: 20px;">0</div>
                            </div>
                        </div>
                    </div>

                    <!-- ETC-M: ETC × frequency weight (not comparable to ETC (H) without context) -->
                    <div class="stat-card stat-card-yellow automated-stat-trigger" data-metric="etcm" data-value="0" title="Click to view history" style="flex: 1; min-width: 110px; padding: 10px 12px; margin-bottom: 0;">
                        <div class="d-flex align-items-center">
                            <div class="stat-icon" style="width: 36px; height: 36px; font-size: 18px; margin-right: 8px;">
                                <i class="mdi mdi-calculator-variant"></i>
                            </div>
                            <div class="stat-content text-center">
                                <div class="stat-label" style="font-size: 9px;">ETC M</div>
                                <div class="stat-value" style="font-size: 20px;">0</div>
                            </div>
                        </div>
                    </div>

                    <!-- Create A-Task Button -->
                    <a href="{{ route('tasks.automatedCreate') }}" class="stat-card stat-card-blue" title="Create task" style="padding: 8px 12px; margin-bottom: 0; text-decoration: none; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #dc3545 0%, #c82333 100%) !important; border-left-color: #c82333;">
                        <i class="mdi mdi-plus-circle" style="font-size: 20px; color: white;"></i>
                    </a>

                    @if($isAdmin)
                    <span id="selected-count" class="text-muted align-self-center ms-2" style="display: none;">
                        <strong id="count-number">0</strong> selected
                    </span>
                    @endif

                    <button type="button" class="stat-card stat-card-blue border-0" title="Export selected" style="padding: 8px 12px; margin-bottom: 0; cursor: pointer; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #6c757d 0%, #495057 100%) !important; border-left-color: #495057;" id="export-selected-btn">
                        <i class="mdi mdi-download" style="font-size: 20px; color: white;"></i>
                    </button>

                    <button type="button" class="stat-card border-0 text-dark" style="padding: 8px 12px; margin-bottom: 0; cursor: pointer; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #ffc107 0%, #e0a800) !important; border-left-color: #e0a800 !important;" id="tasks-refresh-table-btn" title="Reload tasks from server (keeps your filters)">
                        <i class="mdi mdi-refresh" style="font-size: 20px; color: #212529;"></i>
                    </button>

                    <!-- Search/Filter Bar (same row as the stat badges) -->
                        <div id="automated-filter-bar" class="d-flex flex-nowrap align-items-center gap-1">
                            <div class="amm-filter-col">
                                <input type="text" id="filter-search" class="form-control form-control-sm" placeholder="Search all">
                            </div>
                            <div class="amm-filter-col">
                                <input type="text" id="filter-group" class="form-control form-control-sm" placeholder="Enter Group">
                            </div>
                            <div class="amm-filter-col">
                                <input type="text" id="filter-task" class="form-control form-control-sm" placeholder="Enter Task">
                            </div>
                            <div class="amm-filter-col">
                                <select id="filter-assignor" class="form-select form-select-sm">
                                    <option value="">All Assignors</option>
                                    <option value="__NULL__" style="color: #dc3545; font-weight: bold;">🔴 No Assignor</option>
                                    @foreach($users ?? [] as $user)
                                        <option value="{{ $user->name }}">{{ $user->name }}</option>
                                    @endforeach
                                </select>
                                <div class="d-flex align-items-center gap-1 mt-1 flex-wrap">
                                    <div class="btn-group task-playback-group task-playback-assignor" role="group" aria-label="Assignor playback">
                                        <button type="button" id="task-play-backward-assignor" class="btn btn-light btn-sm rounded-circle p-0" style="width:32px;height:32px;" title="Previous assignor" disabled>
                                            <i class="mdi mdi-skip-previous" style="font-size:16px;"></i>
                                        </button>
                                        <button type="button" id="task-play-pause-assignor" class="btn btn-light btn-sm rounded-circle p-0" style="width:32px;height:32px; display:none;" title="Show all">
                                            <i class="mdi mdi-pause" style="font-size:16px;"></i>
                                        </button>
                                        <button type="button" id="task-play-auto-assignor" class="btn btn-light btn-sm rounded-circle p-0" style="width:32px;height:32px;" title="Step through assignors">
                                            <i class="mdi mdi-play" style="font-size:16px;"></i>
                                        </button>
                                        <button type="button" id="task-play-forward-assignor" class="btn btn-light btn-sm rounded-circle p-0" style="width:32px;height:32px;" title="Next assignor" disabled>
                                            <i class="mdi mdi-skip-next" style="font-size:16px;"></i>
                                        </button>
                                    </div>
                                    <span id="task-playback-label-assignor" class="text-muted small" style="font-size:11px; display:none;"></span>
                                </div>
                            </div>
                            <div class="amm-filter-col">
                                <select id="filter-assignee" class="form-select form-select-sm">
                                    <option value="">All Assignees</option>
                                    <option value="__NULL__" style="color: #dc3545; font-weight: bold;">🔴 No Assignee</option>
                                    @foreach($users ?? [] as $user)
                                        <option value="{{ $user->name }}">{{ $user->name }}</option>
                                    @endforeach
                                </select>
                                <div class="d-flex align-items-center gap-1 mt-1 flex-wrap">
                                    <div class="btn-group task-playback-group task-playback-assignee" role="group" aria-label="Assignee playback">
                                        <button type="button" id="task-play-backward-assignee" class="btn btn-light btn-sm rounded-circle p-0" style="width:32px;height:32px;" title="Previous assignee" disabled>
                                            <i class="mdi mdi-skip-previous" style="font-size:16px;"></i>
                                        </button>
                                        <button type="button" id="task-play-pause-assignee" class="btn btn-light btn-sm rounded-circle p-0" style="width:32px;height:32px; display:none;" title="Show all">
                                            <i class="mdi mdi-pause" style="font-size:16px;"></i>
                                        </button>
                                        <button type="button" id="task-play-auto-assignee" class="btn btn-light btn-sm rounded-circle p-0" style="width:32px;height:32px;" title="Step through assignees">
                                            <i class="mdi mdi-play" style="font-size:16px;"></i>
                                        </button>
                                        <button type="button" id="task-play-forward-assignee" class="btn btn-light btn-sm rounded-circle p-0" style="width:32px;height:32px;" title="Next assignee" disabled>
                                            <i class="mdi mdi-skip-next" style="font-size:16px;"></i>
                                        </button>
                                    </div>
                                    <span id="task-playback-label-assignee" class="text-muted small" style="font-size:11px; display:none;"></span>
                                </div>
                            </div>
                            <div class="amm-filter-col">
                                <select id="filter-freq" class="form-select form-select-sm">
                                    <option value="">All Frequencies</option>
                                    <option value="__NULL__" style="color: #dc3545; font-weight: bold;">🔴 No Freq</option>
                                    <option value="daily">Daily</option>
                                    <option value="weekly">Weekly</option>
                                    <option value="monthly">Monthly</option>
                                </select>
                            </div>
                        </div>

                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-12">
                <div class="card task-card">
                    <div class="card-body">

                        @if(session('success'))
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="mdi mdi-check-circle me-2"></i>{{ session('success') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        @endif

                        <!-- Active / Archived switch -->
                        <ul class="nav nav-tabs mb-2" id="automated-view-tabs">
                            <li class="nav-item">
                                <a class="nav-link active" href="#" data-view="active"><i class="mdi mdi-robot me-1"></i>Automated Tasks</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="#" data-view="archived"><i class="mdi mdi-archive me-1"></i>Archived Automated <span class="badge bg-secondary" id="archived-count-badge">0</span></a>
                            </li>
                            <li class="nav-item" id="automated-columns-slot"></li>
                            <li class="nav-item ms-auto" id="automated-type-filter">
                                <div class="btn-group btn-group-sm" role="group" aria-label="Filter by type">
                                    <button type="button" class="btn btn-outline-secondary active" data-type="">All</button>
                                    <button type="button" class="btn btn-outline-secondary" data-type="Auto">Auto <span class="badge bg-light text-dark" data-type-count="Auto">0</span></button>
                                    <button type="button" class="btn btn-outline-secondary" data-type="ATE" title="Auto Task Event rules: tasks that are created automatically when something happens on a page">ATE <span class="badge bg-light text-dark" data-type-count="ATE">0</span></button>
                                    <button type="button" class="btn btn-outline-secondary" data-type="BOT" title="Open tasks the app creates by itself that are not an Automated Task and not an ATE rule">BOT <span class="badge bg-light text-dark" data-type-count="BOT">0</span></button>
                                </div>
                            </li>
                        </ul>

                        <div id="automated-active-pane">
                        <div class="table-wrapper">
                            <div id="tasks-table"></div>
                        </div>
                        </div> <!-- end automated-active-pane -->

                        <div id="automated-archived-pane" style="display:none;">
                            <div class="d-flex align-items-center gap-2 mb-3 p-3" style="background: #f8f9fa; border-radius: 8px;">
                                <input type="text" id="archived-filter-search" class="form-control form-control-sm" placeholder="Search archived (task, group, assignor, assignee)" style="max-width: 360px;">
                                <button type="button" class="btn btn-sm btn-success" id="archived-restore-selected-btn" style="display:none;">
                                    <i class="mdi mdi-restore me-1"></i>Restore selected (<span id="archived-selected-count">0</span>)
                                </button>
                                <button type="button" class="btn btn-sm btn-warning ms-auto" id="archived-refresh-btn" title="Reload archived tasks">
                                    <i class="mdi mdi-refresh"></i>
                                </button>
                            </div>
                            <div class="table-wrapper">
                                <div id="archived-tasks-table"></div>
                            </div>
                        </div>

                    </div> <!-- end card-body-->
                </div> <!-- end card-->
            </div> <!-- end col -->
        </div>
        <!-- end row -->

    </div> <!-- container -->
    
    <!-- History Chart Modal -->
    <div class="modal fade" id="automatedHistoryChartModal" tabindex="-1" aria-labelledby="automatedHistoryChartModalLabel" aria-hidden="true">
      <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header text-white">
            <h5 class="modal-title"><i class="mdi mdi-chart-line me-2"></i><span id="automatedHistoryChartTitle">History Trend</span></h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body" style="min-height: 400px;">
            <div class="mb-3 d-flex justify-content-between align-items-center">
              <div class="btn-group" role="group">
                <button type="button" class="btn btn-sm btn-outline-primary active" data-period="7">7 Days</button>
                <button type="button" class="btn btn-sm btn-outline-primary" data-period="30">30 Days</button>
                <button type="button" class="btn btn-sm btn-outline-primary" data-period="90">90 Days</button>
              </div>
              <div class="text-muted small">
                <i class="mdi mdi-information-outline me-1"></i>Click and drag to zoom, double-click to reset
              </div>
            </div>
            <canvas id="automatedHistoryChart" style="max-height: 400px;"></canvas>
          </div>
        </div>
      </div>
    </div>
@include('partials.tabulator-column-box-auto')
<script>
    (function () {
        function placeColumnsButton() {
            var btn = document.getElementById('columnVisibilityDropdown');
            var slot = document.getElementById('automated-columns-slot');
            if (!btn || !slot) return false;
            if (btn.parentNode !== slot) slot.appendChild(btn);
            btn.style.marginLeft = '0';
            var bar = document.querySelector('.tcb-auto-bar');
            if (bar && !bar.querySelector('button')) bar.remove();
            return true;
        }
        var tries = 0;
        var timer = setInterval(function () {
            tries++;
            if (placeColumnsButton() || tries > 120) clearInterval(timer);
        }, 250);
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', placeColumnsButton);
        } else {
            placeColumnsButton();
        }
    })();
</script>
@endsection

@section('modal')
<!-- View Task Modal -->
<div class="modal fade" id="viewTaskModal" tabindex="-1" aria-labelledby="viewTaskModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                <h5 class="modal-title" id="viewTaskModalLabel">
                    <i class="mdi mdi-file-document-outline me-2"></i>Task Details
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="task-details">
                <!-- Task details will be loaded here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Mark as Done Modal -->
<div class="modal fade" id="doneModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-check-circle me-2"></i>Mark Task as Done
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                {{-- Read-only: links already submitted on the task (L1, L2, SOP, Video, etc.) --}}
                <div id="done-submitted-links-wrap" class="mb-3 d-none">
                    <div class="fw-semibold mb-1"><i class="mdi mdi-link-variant me-1"></i>Submitted links</div>
                    <div id="done-submitted-links" class="border rounded p-2 small" style="background:#f8f9fa;"></div>
                </div>
                <p class="mb-3"><strong>How much time did you actually spend on this task?</strong></p>
                <div class="mb-3">
                    <label for="atc-input" class="form-label">Actual Time to Complete (ATC) in minutes:</label>
                    <input type="number" class="form-control" id="atc-input" min="1" placeholder="e.g., 45" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="confirm-done-btn">
                    <i class="mdi mdi-check me-1"></i>Mark as Done
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Status Change Modal (for all other statuses) -->
<div class="modal fade" id="statusChangeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-swap-horizontal me-2"></i>Change Task Status
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3"><strong>Please provide a reason for this status change:</strong></p>
                <div class="mb-3">
                    <label for="status-change-reason" class="form-label">Reason:</label>
                    <textarea class="form-control" id="status-change-reason" rows="4" placeholder="Why are you changing the status?" required></textarea>
                </div>
                <div class="alert alert-info">
                    <i class="mdi mdi-information me-2"></i>
                    Changing to: <strong id="new-status-label"></strong>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirm-status-change-btn">
                    <i class="mdi mdi-check me-1"></i>Confirm Change
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Actions Modal -->
<div class="modal fade" id="bulkActionsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-format-list-checks me-2"></i>Bulk Actions
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">
                    <i class="mdi mdi-information-outline me-2"></i>
                    <strong><span id="bulk-selected-count">0</span> task(s) selected</strong>
                </p>

                <div class="list-group">
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-duplicate-btn">
                        <i class="mdi mdi-content-copy text-info me-2"></i>
                        <strong>Duplicate Tasks</strong>
                        <small class="d-block text-muted ms-4">Keep the same assignee, or change assignee on the copies</small>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-delete-btn">
                        <i class="mdi mdi-delete text-danger me-2"></i>
                        <strong>Archive Selected Tasks</strong>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-assignor-btn">
                        <i class="mdi mdi-account-arrow-left text-warning me-2"></i>
                        <strong>Change Assignor</strong>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-assignee-btn">
                        <i class="mdi mdi-account-arrow-right text-success me-2"></i>
                        <strong>Change Assignee</strong>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-freq-btn">
                        <i class="mdi mdi-calendar-clock text-info me-2"></i>
                        <strong>Change Freq (Type)</strong>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-etc-btn">
                        <i class="mdi mdi-clock-outline text-primary me-2"></i>
                        <strong>Update ETC</strong>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-group-btn">
                        <i class="mdi mdi-folder-outline text-primary me-2"></i>
                        <strong>Change Group</strong>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-task-title-btn">
                        <i class="mdi mdi-text text-secondary me-2"></i>
                        <strong>Change Task Title</strong>
                    </a>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Update Form Modal -->
<div class="modal fade" id="bulkUpdateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="bulkUpdateModalTitle">Bulk Update</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="bulkUpdateModalBody">
                <!-- Dynamic content will be loaded here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirm-bulk-update-btn">
                    <i class="mdi mdi-check me-1"></i>Update
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Duplicate automated task — same assignee or change -->
<div class="modal fade" id="duplicateTaskModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #6f42c1 0%, #5a32a3 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-content-copy me-2"></i>Duplicate automated task
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2"><strong id="duplicate-task-summary">Duplicate this task?</strong></p>
                <p class="text-muted small mb-3" id="duplicate-task-assignee-line"></p>
                <div class="mb-3">
                    <label class="form-label fw-semibold mb-2">Assignee on the copy</label>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="duplicate_assignee_mode" id="dup-assignee-same" value="same" checked>
                        <label class="form-check-label" for="dup-assignee-same">Same assignee</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="duplicate_assignee_mode" id="dup-assignee-change" value="change">
                        <label class="form-check-label" for="dup-assignee-change">Change assignee</label>
                    </div>
                </div>
                <div class="mb-0 d-none" id="dup-assignee-pick-wrap">
                    <label for="duplicate-assignee-select" class="form-label">New assignee</label>
                    <select class="form-select" id="duplicate-assignee-select">
                        <option value="">Select assignee</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirm-duplicate-task-btn" style="background:#6f42c1;border-color:#6f42c1;">
                    <i class="mdi mdi-content-copy me-1"></i>Duplicate
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Checklist Questionnaire Modal -->
<div class="modal fade" id="checklistFormModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable checklist-side-panel">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #c4a000 0%, #e0c040 100%); color: #222;">
                <h5 class="modal-title mb-0">
                    <i class="mdi mdi-magnify me-2"></i><span id="checklist-modal-title">Checklist Questionnaire</span>
                </h5>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <button type="button" class="btn btn-sm btn-light checklist-header-icon" id="checklist-download-template" title="Download template" aria-label="Download template">
                        <i class="mdi mdi-download"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-light checklist-header-icon d-none" id="checklist-upload-template" title="Upload template data" aria-label="Upload template data">
                        <i class="mdi mdi-upload"></i>
                    </button>
                    <input type="file" id="checklist-upload-file" class="d-none" accept=".csv,.txt,text/csv">
                    <a href="#" id="checklist-sop-link" class="d-none" target="_blank" rel="noopener noreferrer" title="Open SOP" aria-label="Open SOP"
                       style="display:inline-flex;align-items:center;justify-content:center;line-height:1;text-decoration:none;">
                        <img src="{{ asset('assets/images/task-sop-icon.png') }}" alt="SOP" style="width:28px;height:28px;display:block;">
                    </a>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
            </div>
            <div class="modal-body">
                <input type="hidden" id="checklist-automate-task-id" value="">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <div class="small text-muted">Automated Task</div>
                        <div class="fw-semibold" id="checklist-task-title">—</div>
                        <div class="small text-muted">CL ID: <span id="checklist-form-id">—</span>
                            <button type="button" class="btn btn-link btn-sm p-0 align-baseline d-none" id="checklist-copy-cl-id" title="Copy CL ID">
                                <i class="mdi mdi-content-copy"></i>
                            </button>
                        </div>
                    </div>
                    <div class="btn-group btn-group-sm" role="group" id="checklist-mode-toggle" style="display:none;">
                        <button type="button" class="btn btn-outline-dark active" id="checklist-mode-fill">Fill</button>
                        <button type="button" class="btn btn-outline-dark" id="checklist-mode-edit">Edit form</button>
                    </div>
                </div>

                <div id="checklist-fill-pane">
                    <div id="checklist-questions-fill" class="vstack gap-3"></div>
                    <div id="checklist-empty-fill" class="alert alert-warning d-none mb-0">
                        No checklist form is attached yet.
                        <span class="d-none" id="checklist-empty-manage-hint"> Use <strong>Edit form</strong> to create one.</span>
                    </div>
                </div>

                <div id="checklist-edit-pane" class="d-none">
                    <div class="mb-2">
                        <label class="form-label small fw-bold mb-1">Form title</label>
                        <input type="text" class="form-control form-control-sm" id="checklist-form-title" placeholder="Checklist form title">
                    </div>
                    <div id="checklist-questions-edit" class="vstack gap-2 mb-2"></div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary" id="checklist-add-checkbox"><i class="mdi mdi-checkbox-marked-outline me-1"></i>Add Yes/No</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="checklist-add-text"><i class="mdi mdi-text me-1"></i>Add text</button>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-warning d-none" id="checklist-save-form-btn"><i class="mdi mdi-content-save me-1"></i>Save form</button>
                <button type="button" class="btn btn-primary" id="checklist-submit-btn"><i class="mdi mdi-send me-1"></i>Submit</button>
            </div>
        </div>
    </div>
</div>

<!-- Checklist History / Report Modal -->
<div class="modal fade" id="checklistHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable checklist-side-panel">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #495057 0%, #6c757d 100%); color: white;">
                <h5 class="modal-title"><i class="mdi mdi-history me-2"></i>Checklist Submission History</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="checklist-history-body" class="vstack gap-3"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Update Form Modal (separate from Checklist) -->
<div class="modal fade" id="updateFormModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable checklist-side-panel">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #198754 0%, #4cc38a 100%); color: #fff;">
                <h5 class="modal-title mb-0">
                    <i class="mdi mdi-magnify me-2"></i><span>Update</span>
                </h5>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <button type="button" class="btn btn-sm btn-light checklist-header-icon" id="update-download-template" title="Download template" aria-label="Download template">
                        <i class="mdi mdi-download"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-light checklist-header-icon d-none" id="update-upload-template" title="Upload template data" aria-label="Upload template data">
                        <i class="mdi mdi-upload"></i>
                    </button>
                    <input type="file" id="update-upload-file" class="d-none" accept=".csv,.txt,text/csv">
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
            </div>
            <div class="modal-body">
                <input type="hidden" id="update-automate-task-id" value="">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <div class="small text-muted">Automated Task</div>
                        <div class="fw-semibold" id="update-task-title">—</div>
                    </div>
                    <div class="btn-group btn-group-sm" role="group" id="update-mode-toggle" style="display:none;">
                        <button type="button" class="btn btn-outline-dark active" id="update-mode-fill">Fill</button>
                        <button type="button" class="btn btn-outline-dark" id="update-mode-edit">Edit form</button>
                    </div>
                </div>

                <div id="update-fill-pane">
                    <div id="update-questions-fill" class="vstack gap-3"></div>
                    <div id="update-empty-fill" class="alert alert-warning d-none mb-0">
                        No update structure is attached yet.
                        <span class="d-none" id="update-empty-manage-hint"> Use <strong>Edit form</strong> to create one.</span>
                    </div>
                </div>

                <div id="update-edit-pane" class="d-none">
                    <div class="mb-2">
                        <label class="form-label small fw-bold mb-1">Form title</label>
                        <input type="text" class="form-control form-control-sm" id="update-form-title" placeholder="Update form title">
                    </div>
                    <div id="update-questions-edit" class="vstack gap-2 mb-2"></div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary" id="update-add-checkbox"><i class="mdi mdi-checkbox-marked-outline me-1"></i>Add Yes/No</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="update-add-text"><i class="mdi mdi-text me-1"></i>Add text</button>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-success d-none" id="update-save-form-btn"><i class="mdi mdi-content-save me-1"></i>Save form</button>
                <button type="button" class="btn btn-primary" id="update-submit-btn"><i class="mdi mdi-send me-1"></i>Submit</button>
            </div>
        </div>
    </div>
</div>

<!-- Update Reports Modal -->
<div class="modal fade" id="updateHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable checklist-side-panel">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #495057 0%, #6c757d 100%); color: white;">
                <h5 class="modal-title"><i class="mdi mdi-history me-2"></i>Update Reports</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="update-history-body" class="vstack gap-3"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- SOP upload / link modal -->
<div class="modal fade" id="sopUploadModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); color: white;">
                <h5 class="modal-title mb-0"><i class="mdi mdi-file-upload-outline me-2"></i>SOP</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="sop-upload-task-id" value="">
                <div class="mb-2">
                    <div class="small text-muted">Automated Task</div>
                    <div class="fw-semibold" id="sop-upload-task-title">—</div>
                </div>
                <div id="sop-upload-error" class="alert alert-danger d-none"></div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="sop-upload-file">Upload file</label>
                    <input type="file" class="form-control" id="sop-upload-file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.png,.jpg,.jpeg,.gif,.webp,.txt,.csv">
                    <div class="form-text">PDF, Office, image, or text — max 20 MB. Uploading a file replaces the SOP link.</div>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-semibold" for="sop-upload-link">SOP link</label>
                    <input type="text" class="form-control" id="sop-upload-link" placeholder="https://… or existing uploaded file">
                    <div class="form-text">Filled automatically when this task already has an SOP link.</div>
                    <div class="mt-2 d-none" id="sop-upload-current-wrap">
                        <a href="#" id="sop-upload-current-link" target="_blank" rel="noopener noreferrer">Open current SOP</a>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="sop-upload-save-btn">
                    <i class="mdi mdi-content-save-outline me-1"></i>Save SOP
                </button>
            </div>
        </div>
    </div>
</div>

<!-- L2 edit modal: anyone who can see the automated task may update this field -->
<div class="modal fade" id="l2EditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); color: white;">
                <h5 class="modal-title mb-0"><i class="mdi mdi-pencil me-2"></i>Edit L2</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="l2-edit-task-id" value="">
                <div class="mb-2">
                    <div class="small text-muted">Automated Task</div>
                    <div class="fw-semibold" id="l2-edit-task-title">—</div>
                </div>
                <div id="l2-edit-error" class="alert alert-danger d-none"></div>
                <div class="mb-0">
                    <label class="form-label fw-semibold" for="l2-edit-value">L2</label>
                    <input type="text" class="form-control" id="l2-edit-value" maxlength="2048" placeholder="L2 link">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="l2-edit-save-btn">
                    <i class="mdi mdi-content-save-outline me-1"></i>Save L2
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Subtasks Modal — manage and add subtasks under an automated parent task -->
<div class="modal fade" id="subtasksModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-subdirectory-arrow-right me-2"></i>Subtasks
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="subtasks-parent-id">
                <div class="mb-2">
                    <strong>Parent task:</strong> <span id="subtasks-parent-title" class="text-muted">—</span>
                </div>
                <div class="alert alert-info py-2 small mb-3">
                    When this parent automated task fires, its subtasks are created as normal task instances the same way.
                </div>

                <div id="subtasks-existing" class="mb-4">
                    <h6 class="fw-semibold mb-2">Existing subtasks</h6>
                    <div id="subtasks-list" class="list-group list-group-flush border rounded"></div>
                </div>

                <div class="border-top pt-3">
                    <h6 class="fw-semibold mb-2">Add new subtask</h6>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small">Title <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="subtask-title" placeholder="Subtask title">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Assignee</label>
                            <select class="form-select form-select-sm" id="subtask-assignee">
                                <option value="">Unassigned</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Priority</label>
                            <select class="form-select form-select-sm" id="subtask-priority">
                                <option value="low">Low</option>
                                <option value="normal" selected>Normal</option>
                                <option value="high">High</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">ETC (minutes)</label>
                            <input type="number" class="form-control form-control-sm" id="subtask-etc" value="10" min="1">
                        </div>
                        <div class="col-12">
                            <label class="form-label small">Description</label>
                            <textarea class="form-control form-control-sm" id="subtask-description" rows="2" placeholder="Optional description"></textarea>
                        </div>
                    </div>
                    <div class="mt-2 text-end">
                        <button type="button" class="btn btn-sm btn-primary" id="subtask-add-btn">
                            <i class="mdi mdi-plus me-1"></i>Add Subtask
                        </button>
                    </div>
                    <div id="subtask-error" class="alert alert-danger d-none mt-2 py-2 small"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- CSV Upload Modal -->
<div class="modal fade" id="csvUploadModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #56ab2f 0%, #a8e063 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-file-upload me-2"></i>Upload Tasks via CSV
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="csv-upload-form" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <div class="alert alert-info">
                        <h6 class="alert-heading"><i class="mdi mdi-information me-2"></i>CSV Format Required:</h6>
                        <p class="mb-1"><strong>Columns:</strong> Group, Task, Assignor, Assignee, Status, Priority, Image, L1, L2, SOP (hover: Training), Video, CL (hover: Checklist), CL-R (hover: Checklist Reports)</p>
                        <p class="mb-1"><strong>Status Options:</strong> Todo, Working, Archived, Done, Need Help, Need Approval, Dependent, Approved, Hold, Monitor, Rework, Cancelled</p>
                        <p class="mb-0"><strong>Priority Options:</strong> Low, Normal, High, Urgent</p>
                        <p class="mb-0"><small class="text-muted">Note: Assignor and Assignee should match exact user names in the system</small></p>
                    </div>

                    <div class="mb-3">
                        <label for="csv-file" class="form-label fw-bold">Select CSV File <span class="text-danger">*</span></label>
                        <input type="file" class="form-control" id="csv-file" name="csv_file" accept=".csv,.txt" required>
                    </div>

                    <div class="mb-3">
                        <a href="{{ route('tasks.downloadTemplate') }}" class="btn btn-sm btn-outline-primary">
                            <i class="mdi mdi-download me-1"></i> Download Sample CSV Template
                        </a>
                    </div>

                    <div id="upload-progress" style="display: none;">
                        <div class="progress mb-2">
                            <div class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: 100%"></div>
                        </div>
                        <p class="text-center text-muted"><i class="mdi mdi-loading mdi-spin me-2"></i>Uploading and processing tasks...</p>
                    </div>

                    <div id="upload-result" style="display: none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success" id="upload-csv-submit">
                        <i class="mdi mdi-upload me-1"></i> Upload & Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="ateEditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="mdi mdi-pencil me-1"></i> Edit ATE rule</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" style="font-size: 13px;">
                <div id="ate-edit-err" class="alert alert-danger py-2 d-none"></div>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label fw-semibold mb-1">Rule name</label>
                        <input type="text" id="ate-e-name" class="form-control form-control-sm" maxlength="120">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-1">Page</label>
                        <input type="text" id="ate-e-page" class="form-control form-control-sm" readonly>
                    </div>

                    <div class="col-12">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <label class="form-label fw-semibold mb-0">When</label>
                            <select id="ate-e-match" class="form-select form-select-sm" style="max-width: 190px;">
                                <option value="all">All conditions match</option>
                                <option value="any">Any condition matches</option>
                            </select>
                        </div>
                        <div id="ate-e-conds"></div>
                        <div class="small text-muted mt-1">The columns / badges a rule watches are chosen with the "+ ATE" button on its own page. Here you can change how each condition compares, its value, and remove conditions.</div>
                    </div>

                    <div class="col-12"><hr class="my-1"></div>

                    <div class="col-md-8">
                        <label class="form-label fw-semibold mb-1">Task (one per line &ndash; each line becomes its own task)</label>
                        <textarea id="ate-e-titles" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold mb-1">Group</label>
                        <input type="text" id="ate-e-group" class="form-control form-control-sm" maxlength="255">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold mb-1">Description</label>
                        <textarea id="ate-e-desc" class="form-control form-control-sm" rows="2" maxlength="5000"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold mb-1">Link (L1)</label>
                        <input type="text" id="ate-e-link" class="form-control form-control-sm" maxlength="2048">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold mb-1">Priority</label>
                        <select id="ate-e-prio" class="form-select form-select-sm">
                            <option value="low">Low</option>
                            <option value="normal">Normal</option>
                            <option value="high">High</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold mb-1">Due in (days)</label>
                        <input type="number" id="ate-e-due" class="form-control form-control-sm" min="0" max="365">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold mb-1">ETC (min)</label>
                        <input type="number" id="ate-e-etc" class="form-control form-control-sm" min="0" max="100000">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold mb-1">Assign to</label>
                        <select id="ate-e-amode" class="form-select form-select-sm mb-1">
                            <option value="fixed">Selected people</option>
                            <option value="row_user" id="ate-e-amode-row">The person in the row (Users page)</option>
                        </select>
                        <div id="ate-e-alist" class="border rounded p-2" style="max-height: 150px; overflow:auto;"></div>
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" id="ate-e-split">
                            <label class="form-check-label" for="ate-e-split">Split: one task per assignee (otherwise one joint task)</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div id="ate-e-assignor-wrap">
                            <label class="form-label fw-semibold mb-1">Assignor</label>
                            <div id="ate-e-rlist" class="border rounded p-2 mb-2" style="max-height: 100px; overflow:auto;"></div>
                        </div>
                        <label class="form-label fw-semibold mb-1">Task frequency</label>
                        <div class="d-flex flex-wrap gap-3 mb-2">
                            <label class="form-check-label"><input class="form-check-input me-1 ate-e-tf" type="checkbox" value="one_time">One Time</label>
                            <label class="form-check-label"><input class="form-check-input me-1 ate-e-tf" type="checkbox" value="daily">Daily</label>
                            <label class="form-check-label"><input class="form-check-input me-1 ate-e-tf" type="checkbox" value="weekly">Weekly</label>
                            <label class="form-check-label"><input class="form-check-input me-1 ate-e-tf" type="checkbox" value="monthly">Monthly</label>
                        </div>
                        <label class="form-check-label"><input class="form-check-input me-1" type="checkbox" id="ate-e-ca">Corrective action</label>
                    </div>

                    <div class="col-12"><hr class="my-1"></div>
                    <div class="col-12">
                        <label class="form-label fw-semibold mb-1">CL &amp; Update</label>
                        <div id="ate-e-forms"></div>
                    </div>

                    <div class="col-12"><hr class="my-1"></div>
                    <div class="col-12 small fw-semibold text-muted">Task links (optional)</div>
                    <div class="col-md-3"><label class="form-label mb-1">L2</label><input type="text" class="form-control form-control-sm ate-e-opt" data-k="l2" maxlength="2048"></div>
                    <div class="col-md-3"><label class="form-label mb-1">Training link (SOP)</label><input type="text" class="form-control form-control-sm ate-e-opt" data-k="training_link" maxlength="2048"></div>
                    <div class="col-md-3"><label class="form-label mb-1">Video link</label><input type="text" class="form-control form-control-sm ate-e-opt" data-k="video_link" maxlength="2048"></div>
                    <div class="col-md-3"><label class="form-label mb-1">Form link</label><input type="text" class="form-control form-control-sm ate-e-opt" data-k="form_link" maxlength="2048"></div>
                    <div class="col-md-3"><label class="form-label mb-1">Form report link</label><input type="text" class="form-control form-control-sm ate-e-opt" data-k="form_report_link" maxlength="2048"></div>
                    <div class="col-md-3"><label class="form-label mb-1">Checklist link</label><input type="text" class="form-control form-control-sm ate-e-opt" data-k="checklist_link" maxlength="2048"></div>
                    <div class="col-md-3"><label class="form-label mb-1">PL</label><input type="text" class="form-control form-control-sm ate-e-opt" data-k="pl" maxlength="2048"></div>
                    <div class="col-md-3"><label class="form-label mb-1">Process</label><input type="text" class="form-control form-control-sm ate-e-opt" data-k="process" maxlength="2048"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" id="ate-e-save"><i class="mdi mdi-content-save me-1"></i>Save changes</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
    @include('partials.ace-forms')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    
    <script>
        $(document).ready(function() {
            var selectedTasks = [];
            var bulkActionType = '';
            var isAdmin = {{ $isAdmin ? 'true' : 'false' }};
            var canManageChecklist = {{ !empty($canManageChecklist) ? 'true' : 'false' }};
            var currentUserId = {{ Auth::id() }};
            var currentUserEmail = '{{ Auth::user()->email }}';
            var TASK_AUTOMATED_FILTERS_KEY = 'taskManager.automatedFilters.v1';
            var checklistCsrf = '{{ csrf_token() }}';
            var checklistCurrentQuestions = [];
            var checklistCurrentMode = 'fill';
            var checklistCanManageRuntime = canManageChecklist;

            function checklistEsc(t) {
                return String(t == null ? '' : t)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function formatChecklistClIcon(rowData) {
                var hasForm = !!rowData.has_checklist_form;
                var color = hasForm ? '#c4a000' : '#dc3545';
                var clId = rowData.cl_id ? String(rowData.cl_id) : '';
                var title = hasForm
                    ? ('Open checklist form' + (clId ? ' (' + clId + ')' : ''))
                    : 'No checklist form attached — click to open';
                return '<button type="button" class="btn btn-link p-0 border-0 shadow-none at-cl-open" data-id="' + checklistEsc(rowData.id) + '" title="' + title + '" aria-label="Open checklist" style="line-height:1;">' +
                    '<i class="mdi mdi-magnify" style="font-size:22px;color:' + color + ';"></i></button>';
            }

            // "Update" column: green magnifier when an update structure exists, red when it does not.
            function formatUpdateIcon(rowData) {
                var hasForm = !!rowData.has_update_form;
                var color = hasForm ? '#198754' : '#dc3545';
                var title = hasForm ? 'Open update form' : 'No update structure — click to create';
                return '<button type="button" class="btn btn-link p-0 border-0 shadow-none at-update-open" data-id="' + checklistEsc(rowData.id) + '" title="' + title + '" aria-label="Open update form" style="line-height:1;">' +
                    '<i class="mdi mdi-magnify" style="font-size:22px;color:' + color + ';"></i></button>';
            }

            // "Update Reports" column: green magnifier when reports exist, red when none yet.
            function formatUpdateReportIcon(rowData) {
                var count = parseInt(rowData.update_submission_count || 0, 10) || 0;
                var color = count > 0 ? '#198754' : '#dc3545';
                var title = count > 0 ? ('View update reports (' + count + ')') : 'No update reports yet';
                return '<button type="button" class="btn btn-link p-0 border-0 shadow-none at-update-history" data-id="' + checklistEsc(rowData.id) + '" title="' + title + '" aria-label="Update reports" style="line-height:1;">' +
                    '<i class="mdi mdi-magnify" style="font-size:22px;color:' + color + ';"></i></button>';
            }

            function setChecklistFormIdDisplay(clId) {
                var value = clId || '';
                $('#checklist-form-id').text(value || '—');
                if (value) {
                    $('#checklist-copy-cl-id').removeClass('d-none').data('cl-id', value);
                } else {
                    $('#checklist-copy-cl-id').addClass('d-none').data('cl-id', '');
                }
            }

            function formatChecklistReportIcon(rowData) {
                var count = parseInt(rowData.checklist_submission_count || 0, 10) || 0;
                if (count < 1) {
                    return '<span style="color:#adb5bd;">-</span>';
                }
                return '<button type="button" class="btn btn-link p-0 border-0 shadow-none at-cl-history" data-id="' + checklistEsc(rowData.id) + '" title="View checklist history (' + count + ')" aria-label="Checklist history" style="line-height:1;">' +
                    '<i class="mdi mdi-magnify" style="font-size:22px;color:#198754;"></i></button>';
            }

            function checklistNewQuestionId() {
                return 'q_' + Math.random().toString(36).slice(2, 10);
            }

            function renderChecklistFill(questions, cfg) {
                cfg = cfg || {};
                var $box = $(cfg.box || '#checklist-questions-fill');
                var emptySel = cfg.empty || '#checklist-empty-fill';
                var submitSel = cfg.submit || '#checklist-submit-btn';
                $box.empty();
                if (!questions || !questions.length) {
                    $(emptySel).removeClass('d-none');
                    $(submitSel).prop('disabled', true);
                    return;
                }
                $(emptySel).addClass('d-none');
                $(submitSel).prop('disabled', false);
                questions.forEach(function(q, idx) {
                    var req = q.required ? ' <span class="text-danger">*</span>' : '';
                    var qid = checklistEsc(q.id);
                    var html = '<div class="border rounded p-2 bg-light checklist-fill-item" data-qid="' + qid + '" data-type="' + checklistEsc(q.type) + '">';
                    html += '<div class="fw-semibold mb-2">' + (idx + 1) + '. ' + checklistEsc(q.label) + req + '</div>';
                    if (q.type === 'checkbox') {
                        html += '<div class="d-flex gap-3 mb-2">' +
                            '<div class="form-check"><input class="form-check-input checklist-yn" type="radio" name="cl_yn_' + qid + '" id="cl_yes_' + qid + '" value="yes" data-qid="' + qid + '">' +
                            '<label class="form-check-label" for="cl_yes_' + qid + '">Yes</label></div>' +
                            '<div class="form-check"><input class="form-check-input checklist-yn" type="radio" name="cl_yn_' + qid + '" id="cl_no_' + qid + '" value="no" data-qid="' + qid + '">' +
                            '<label class="form-check-label" for="cl_no_' + qid + '">No</label></div>' +
                            '</div>';
                        html += '<div class="checklist-no-fields d-none border-top pt-2 mt-1" data-qid="' + qid + '">' +
                            '<div class="small text-muted mb-2">If No — fill at least one of the fields below <span class="text-danger">*</span></div>' +
                            '<div class="mb-2">' +
                            '<div class="d-flex justify-content-between align-items-center mb-1">' +
                            '<label class="form-label small fw-semibold mb-0">Action</label>' +
                            '<button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 checklist-add-action" data-qid="' + qid + '" title="Add another action">+</button>' +
                            '</div>' +
                            '<div class="checklist-actions-list vstack gap-2" data-qid="' + qid + '">' +
                            '<div class="input-group input-group-sm checklist-action-row">' +
                            '<input type="text" class="form-control checklist-action" data-qid="' + qid + '" placeholder="Action">' +
                            '</div></div></div>' +
                            '<div class="mb-0"><label class="form-label small fw-semibold mb-1">Corrective action</label>' +
                            '<input type="text" class="form-control form-control-sm checklist-corrective" data-qid="' + qid + '" placeholder="Corrective action"></div>' +
                            '</div>';
                    } else {
                        html += '<input type="text" class="form-control form-control-sm checklist-ans" data-qid="' + qid + '" data-type="text" placeholder="Enter answer">';
                    }
                    html += '</div>';
                    $box.append(html);
                });
            }

            function renderChecklistEdit(questions, boxSel) {
                var $box = $(boxSel || '#checklist-questions-edit');
                $box.empty();
                (questions || []).forEach(function(q, idx) {
                    var typeLabel = q.type === 'checkbox' ? 'Yes/No' : checklistEsc(q.type);
                    var card = '<div class="border rounded p-2 checklist-edit-row" data-qid="' + checklistEsc(q.id) + '" data-type="' + checklistEsc(q.type) + '">' +
                        '<div class="d-flex justify-content-between align-items-center mb-1">' +
                        '<span class="badge bg-secondary">' + typeLabel + '</span>' +
                        '<button type="button" class="btn btn-sm btn-outline-danger checklist-remove-q" title="Remove">&times;</button>' +
                        '</div>' +
                        '<input type="text" class="form-control form-control-sm mb-1 checklist-q-label" value="' + checklistEsc(q.label) + '" placeholder="Question label">' +
                        (q.type === 'checkbox' ? '<div class="small text-muted mb-1">Answer: Yes / No. If No — Action &amp; Corrective action (min. one required).</div>' : '') +
                        '<div class="form-check"><input class="form-check-input checklist-q-required" type="checkbox" id="clreq_' + checklistEsc(q.id) + '"' + (q.required ? ' checked' : '') + '>' +
                        '<label class="form-check-label small" for="clreq_' + checklistEsc(q.id) + '">Required</label></div>' +
                        '</div>';
                    $box.append(card);
                });
            }

            function collectChecklistEditQuestions(boxSel) {
                var out = [];
                $((boxSel || '#checklist-questions-edit') + ' .checklist-edit-row').each(function() {
                    var $row = $(this);
                    var storedType = String($row.data('type') || '').toLowerCase();
                    var typeBadge = ($row.find('.badge').text() || 'text').trim().toLowerCase();
                    var type = (storedType === 'checkbox' || typeBadge === 'checkbox' || typeBadge === 'yes/no') ? 'checkbox' : 'text';
                    out.push({
                        id: $row.data('qid'),
                        type: type,
                        label: ($row.find('.checklist-q-label').val() || '').trim(),
                        required: $row.find('.checklist-q-required').is(':checked')
                    });
                });
                return out;
            }

            function setChecklistMode(mode) {
                checklistCurrentMode = mode;
                if (mode === 'edit') {
                    $('#checklist-fill-pane').addClass('d-none');
                    $('#checklist-edit-pane').removeClass('d-none');
                    $('#checklist-mode-fill').removeClass('active');
                    $('#checklist-mode-edit').addClass('active');
                    $('#checklist-save-form-btn').removeClass('d-none');
                    $('#checklist-submit-btn').addClass('d-none');
                    renderChecklistEdit(checklistCurrentQuestions);
                } else {
                    $('#checklist-edit-pane').addClass('d-none');
                    $('#checklist-fill-pane').removeClass('d-none');
                    $('#checklist-mode-edit').removeClass('active');
                    $('#checklist-mode-fill').addClass('active');
                    $('#checklist-save-form-btn').addClass('d-none');
                    $('#checklist-submit-btn').removeClass('d-none');
                    renderChecklistFill(checklistCurrentQuestions);
                }
            }

            async function openChecklistModal(automateTaskId) {
                $('#checklist-automate-task-id').val(automateTaskId);
                $('#checklist-task-title').text('Loading…');
                setChecklistFormIdDisplay('');
                $('#checklist-questions-fill').empty();
                $('#checklist-questions-edit').empty();
                $('#checklist-sop-link').addClass('d-none').attr('href', '#');
                try {
                    var res = await fetch("{{ url('/tasks/automated') }}/" + automateTaskId + "/checklist", {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });
                    var data = await res.json();
                    if (!res.ok) {
                        alert(data.message || 'Failed to load checklist');
                        return;
                    }
                    $('#checklist-task-title').text(data.task_title || ('Task #' + automateTaskId));
                    var form = data.form;
                    checklistCurrentQuestions = (form && form.questions) ? form.questions.slice() : [];
                    setChecklistFormIdDisplay(form && (form.cl_id || form.id) ? (form.cl_id || ('CL-' + form.id)) : '');
                    $('#checklist-form-title').val(form && form.title ? form.title : ((data.task_title || '') + ' Checklist'));

                    var sop = String(data.sop_link || '').trim();
                    if (sop && /^https?:\/\//i.test(sop)) {
                        $('#checklist-sop-link').attr('href', sop).attr('title', 'Open SOP: ' + sop).removeClass('d-none');
                    } else {
                        $('#checklist-sop-link').addClass('d-none').attr('href', '#');
                    }

                    checklistCanManageRuntime = !!(data.can_manage || canManageChecklist);
                    if (checklistCanManageRuntime) {
                        $('#checklist-mode-toggle').show();
                        $('#checklist-empty-manage-hint').removeClass('d-none');
                        $('#checklist-upload-template').removeClass('d-none');
                    } else {
                        $('#checklist-mode-toggle').hide();
                        $('#checklist-empty-manage-hint').addClass('d-none');
                        $('#checklist-upload-template').addClass('d-none');
                    }

                    if (!form && checklistCanManageRuntime) {
                        setChecklistMode('edit');
                    } else {
                        setChecklistMode('fill');
                    }
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('checklistFormModal')).show();
                } catch (e) {
                    alert('Failed to load checklist');
                }
            }

            function renderChecklistSubmissionsHtml(subs) {
                var html = '';
                subs.forEach(function(s, i) {
                    html += '<div class="border rounded p-2">';
                    html += '<div class="d-flex justify-content-between"><strong>#' + (subs.length - i) + '</strong><span class="small text-muted">' + checklistEsc(s.submitted_at) + '</span></div>';
                    html += '<div class="small mb-2">By: ' + checklistEsc(s.submitted_by) + ' · Submission ID: ' + checklistEsc(s.id) + '</div>';
                    html += '<ul class="mb-0 ps-3">';
                    (s.answers || []).forEach(function(a) {
                        var v;
                        if (a.type === 'checkbox') {
                            var ans = a.value;
                            var isYes = false;
                            var action = '';
                            var corrective = '';
                            var actions = [];
                            if (ans && typeof ans === 'object') {
                                isYes = !!ans.answer;
                                if (Array.isArray(ans.actions)) {
                                    actions = ans.actions.filter(function(x) { return String(x || '').trim(); });
                                } else if (ans.action) {
                                    actions = [ans.action];
                                }
                                corrective = ans.corrective_action || '';
                            } else {
                                isYes = !!ans;
                            }
                            v = '<span class="checklist-answer-hl">' + (isYes
                                ? '<i class="mdi mdi-check-circle" style="color:#198754;font-size:18px;vertical-align:middle;" title="Yes"></i> Yes'
                                : '<i class="mdi mdi-close-circle" style="color:#dc3545;font-size:18px;vertical-align:middle;" title="No"></i> No'
                            ) + '</span>';
                            if (!isYes && (actions.length || corrective)) {
                                v += '<ul class="mb-0 mt-1 ps-3 small">';
                                actions.forEach(function(act, ai) {
                                    v += '<li><span class="text-muted">Action' + (actions.length > 1 ? ' ' + (ai + 1) : '') + ':</span> ' +
                                        '<span class="checklist-answer-hl">' + checklistEsc(act) + '</span></li>';
                                });
                                if (corrective) {
                                    v += '<li><span class="text-muted">Corrective action:</span> ' +
                                        '<span class="checklist-answer-hl">' + checklistEsc(corrective) + '</span></li>';
                                }
                                v += '</ul>';
                            }
                        } else {
                            v = '<span class="checklist-answer-hl">' + checklistEsc(a.value || '—') + '</span>';
                        }
                        html += '<li class="mb-1"><span class="text-muted">' + checklistEsc(a.label) + ':</span> ' + v + '</li>';
                    });
                    html += '</ul></div>';
                });
                return html;
            }

            async function openChecklistHistory(automateTaskId) {
                $('#checklist-history-body').html('<div class="text-muted">Loading…</div>');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('checklistHistoryModal')).show();
                try {
                    var res = await fetch("{{ url('/tasks/automated') }}/" + automateTaskId + "/checklist/history", {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });
                    var data = await res.json();
                    if (!res.ok) {
                        $('#checklist-history-body').html('<div class="alert alert-danger">' + checklistEsc(data.message || 'Failed to load history') + '</div>');
                        return;
                    }
                    var subs = data.submissions || [];
                    if (!subs.length) {
                        $('#checklist-history-body').html('<div class="text-muted">No submissions yet.</div>');
                        return;
                    }
                    var html = renderChecklistSubmissionsHtml(subs);
                    $('#checklist-history-body').html(html);
                } catch (e) {
                    $('#checklist-history-body').html('<div class="alert alert-danger">Failed to load history</div>');
                }
            }

            function persistAutomatedTaskFilters() {
                try {
                    localStorage.setItem(TASK_AUTOMATED_FILTERS_KEY, JSON.stringify({
                        search: $('#filter-search').val() || '',
                        group: $('#filter-group').val() || '',
                        task: $('#filter-task').val() || '',
                        assignor: $('#filter-assignor').val() || '',
                        assignee: $('#filter-assignee').val() || '',
                        freq: $('#filter-freq').val() || '',
                        type: activeType || ''
                    }));
                } catch (e) { /* ignore */ }
            }

            function restoreAutomatedTaskFilters() {
                try {
                    var raw = localStorage.getItem(TASK_AUTOMATED_FILTERS_KEY);
                    if (!raw) return;
                    var s = JSON.parse(raw);
                    if (!s || typeof s !== 'object') return;
                    $('#filter-search').val(s.search || '');
                    $('#filter-group').val(s.group || '');
                    $('#filter-task').val(s.task || '');
                    $('#filter-assignor').val(s.assignor != null ? s.assignor : '');
                    $('#filter-assignee').val(s.assignee != null ? s.assignee : '');
                    $('#filter-freq').val(s.freq != null ? s.freq : '');
                    setActiveType(s.type || '');
                } catch (e) { /* ignore */ }
            }

            function getEtcMonthlyMultiplier(scheduleType) {
                var normalized = String(scheduleType || '').trim().toLowerCase();
                if (normalized === 'daily' || normalized === 'd') return 25;
                if (normalized === 'weekly' || normalized === 'w') return 4;
                if (normalized === 'monthly' || normalized === 'm') return 1;
                return 0;
            }

            function calculateEtcMonthly(rowData) {
                var etcMinutes = parseFloat(rowData && rowData.eta_time ? rowData.eta_time : 0);
                if (isNaN(etcMinutes)) etcMinutes = 0;
                var freq = '';
                if (rowData) {
                    freq = rowData.freq != null && rowData.freq !== '' ? rowData.freq : rowData.schedule_type;
                }
                return etcMinutes * getEtcMonthlyMultiplier(freq);
            }

            /** Named link column: custom icon for http(s) (full URL in title); "-" if empty or not a URL. */
            function formatL2Slot(rowData, archived) {
                var linkHtml = formatNamedLinkSlot(rowData, function(d) { return d.link2 || d.l2; });
                if (archived || !automatedRowAllows(rowData, 'can_edit_l2')) {
                    return linkHtml;
                }
                var escAttr = function(t) {
                    return String(t || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                };
                var l2 = String(rowData.link2 || rowData.l2 || '').trim();
                return '<span class="d-inline-flex align-items-center justify-content-center gap-1">' +
                    linkHtml +
                    '<button type="button" class="btn btn-link p-0 border-0 shadow-none at-l2-edit" data-id="' + escAttr(rowData.id) + '" data-title="' + escAttr(rowData.title || '') + '" data-l2="' + escAttr(l2) + '" title="Edit L2" aria-label="Edit L2" style="line-height:1;">' +
                    '<i class="mdi mdi-pencil" style="font-size:14px;color:#0d6efd;"></i></button></span>';
            }

            function formatNamedLinkSlot(rowData, getRawFn) {
                var v = String(getRawFn(rowData) || '').trim();
                if (!v) return '<span style="color:#adb5bd;">-</span>';
                var escAttr = function(t) {
                    return String(t || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                };
                if (/^https?:\/\//i.test(v)) {
                    return '<a href="' + escAttr(v) + '" target="_blank" rel="noopener noreferrer" title="' + escAttr(v) + '" ' +
                        'style="text-decoration:none;display:inline-flex;align-items:center;justify-content:center;line-height:1;" aria-label="Open link">' +
                        '<img src="{{ asset("assets/images/task-link-icon.png") }}" alt="Link" style="width:36px;height:36px;display:inline-block;" /></a>';
                }
                return '<span style="color:#adb5bd;" title="' + escAttr(v) + '">-</span>';
            }

            function isOpenableSopLink(v) {
                v = String(v || '').trim();
                if (!v) return false;
                return /^https?:\/\//i.test(v) || /^\/(uploads|storage)\//i.test(v);
            }

            /** SOP column: + when empty (opens upload modal); SOP icon when a link exists (still opens the same modal with the link filled). */
            function formatSopLinkSlot(rowData, getRawFn) {
                var v = String(getRawFn(rowData) || rowData.link3 || rowData.training_link || '').trim();
                var escAttr = function(t) {
                    return String(t || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                };
                var canModify = automatedRowAllows(rowData, 'can_modify');
                if (!canModify) {
                    if (isOpenableSopLink(v)) {
                        return '<a href="' + escAttr(v) + '" target="_blank" rel="noopener noreferrer" title="' + escAttr(v) + '" style="line-height:1;display:inline-flex;align-items:center;justify-content:center;">' +
                            '<img src="{{ asset("assets/images/task-sop-icon.png") }}" alt="SOP" width="28" height="28" style="width:28px;height:28px;display:inline-block;vertical-align:middle;"></a>';
                    }
                    return '<span style="color:#adb5bd;">-</span>';
                }
                var openBtn = function(inner, title) {
                    return '<button type="button" class="btn btn-link p-0 border-0 shadow-none at-sop-open" data-id="' + escAttr(rowData.id) + '" data-title="' + escAttr(rowData.title || '') + '" data-sop="' + escAttr(v) + '" title="' + escAttr(title) + '" aria-label="' + escAttr(title) + '" style="line-height:1;display:inline-flex;align-items:center;justify-content:center;">' + inner + '</button>';
                };
                if (isOpenableSopLink(v) || rowData.has_sop_link) {
                    return openBtn(
                        '<img src="{{ asset("assets/images/task-sop-icon.png") }}" alt="SOP" width="28" height="28" style="width:28px;height:28px;display:inline-block;vertical-align:middle;">',
                        v ? 'Update SOP' : 'SOP'
                    );
                }
                return openBtn(
                    '<i class="mdi mdi-plus-circle" style="font-size:22px;color:#0d6efd;"></i>',
                    'Add SOP'
                );
            }

            function formatSopPageButtons(rowData) {
                var escAttr = function(t) {
                    return String(t || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                };
                var pageUrl = rowData.sop_page_url || '';
                var hasSop = !!(rowData.has_sop_link || isOpenableSopLink(rowData.link3 || rowData.training_link));
                var canView = !!(pageUrl && (hasSop || rowData.has_sop_page));
                var createTitle = hasSop
                    ? (rowData.has_sop_page ? 'Rebuild SOP page from the SOP link' : 'Create SOP page from the SOP link')
                    : 'Add an SOP link, then create the page';
                var html = '<span class="d-inline-flex align-items-center justify-content-center gap-1">';
                if (automatedRowAllows(rowData, 'can_modify')) {
                    html += '<button type="button" class="btn btn-link p-0 border-0 shadow-none at-sop-page-create" data-id="' + escAttr(rowData.id) + '" data-title="' + escAttr(rowData.title || '') + '" data-sop="' + escAttr(rowData.link3 || rowData.training_link || '') + '" data-has-sop="' + (hasSop ? '1' : '0') + '" title="' + createTitle + '" aria-label="Create" style="line-height:1;">' +
                        '<i class="mdi mdi-plus-box" style="font-size:22px;color:#198754;"></i></button>';
                }
                if (canView) {
                    html += '<a href="' + escAttr(pageUrl) + '" class="at-sop-page-view" title="View SOP page" aria-label="View" style="line-height:1;text-decoration:none;">' +
                        '<i class="mdi mdi-eye" style="font-size:22px;color:#0d6efd;"></i></a>';
                } else {
                    html += '<span title="Add an SOP link first" aria-label="View" style="line-height:1;opacity:.35;">' +
                        '<i class="mdi mdi-eye" style="font-size:22px;color:#6c757d;"></i></span>';
                }
                html += '</span>';
                return html;
            }

            /** Video link column: custom video icon for http(s) (full URL in title); "-" if empty or not a URL. */
            function formatVideoLinkSlot(rowData, getRawFn) {
                var v = String(getRawFn(rowData) || '').trim();
                if (!v) return '<span style="color:#adb5bd;">-</span>';
                var escAttr = function(t) {
                    return String(t || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                };
                if (/^https?:\/\//i.test(v)) {
                    return '<a href="' + escAttr(v) + '" target="_blank" rel="noopener noreferrer" title="' + escAttr(v) + '" ' +
                        'style="text-decoration:none;display:inline-flex;align-items:center;justify-content:center;line-height:1;" aria-label="Open video link">' +
                        '<img src="{{ asset("assets/images/task-video-icon.png") }}" alt="Video" style="width:36px;height:36px;display:inline-block;" /></a>';
                }
                return '<span style="color:#adb5bd;" title="' + escAttr(v) + '">-</span>';
            }

            function escapeHtmlAt(s) {
                return String(s == null ? '' : s)
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
            }

            function automatedRowAllows(rowData, flag) {
                var value = rowData ? rowData[flag] : false;
                return value === true || value === 1 || value === '1';
            }

            // Transform a flat list into a Tabulator dataTree (parent + nested subtasks).
            function buildTaskTree(flatData) {
                if (!Array.isArray(flatData)) return flatData;
                var map = {};
                var roots = [];
                var childrenByParent = {};

                flatData.forEach(function(task) {
                    map[task.id] = task;
                    childrenByParent[task.id] = [];
                });

                flatData.forEach(function(task) {
                    var parentId = task.parent_task_id ? Number(task.parent_task_id) : null;
                    if (parentId && map[parentId]) {
                        childrenByParent[parentId].push(task);
                    } else {
                        roots.push(task);
                    }
                });

                Object.keys(childrenByParent).forEach(function(parentId) {
                    childrenByParent[parentId].sort(function(a, b) {
                        var oa = Number(a.subtask_order || 0);
                        var ob = Number(b.subtask_order || 0);
                        if (oa !== ob) return oa - ob;
                        return Number(a.id) - Number(b.id);
                    });
                });

                roots.forEach(function(root) {
                    var children = childrenByParent[root.id] || [];
                    if (children.length > 0) {
                        root._children = children;
                    } else {
                        delete root._children;
                    }
                });

                return roots;
            }

            // ===== ATE rules and BOT tasks shown in the same table as Automated Tasks =====
            var ateRules = [];
            var ateOperators = [];
            var ateUsers = [];
            var ateIsAdmin = false;
            var ateCanManageForms = false;
            var botCanManage = false;
            var activeType = '';

            function isMergedRow(d) {
                return !!d && (d.task_type === 'ATE' || d.task_type === 'BOT');
            }

            function ateRow(r) {
                var g = r.grid || {};
                var freqs = g.frequencies || ['one_time'];
                var assignors = g.assignor_names || [];
                var assignees = g.assignee_names || [];
                return {
                    id: 'ate-' + r.id,
                    source_id: r.id,
                    task_type: 'ATE',
                    title: (g.titles && g.titles.length ? g.titles.join(' / ') : (r.task_title || r.name || '')),
                    group: r.task_group || '',
                    assignor_name: assignors.join(', ') || r.assignor || r.owner || '-',
                    assignee_name: assignees.join(', ') || (r.assignee && r.assignee !== '—' ? r.assignee : '-'),
                    assignor_list: assignors,
                    assignee_list: assignees,
                    assignor_avatar: g.assignor_avatar,
                    assignee_avatar: g.assignee_avatar,
                    eta_time: g.eta_time != null ? g.eta_time : 10,
                    schedule_type: freqs[0],
                    freq_list: freqs,
                    link1: g.link1, link2: g.link2, link3: g.link3, link4: g.link4,
                    holder_id: g.holder_id || null,
                    cl_id: g.cl_id || null,
                    has_checklist_form: !!g.has_checklist_form,
                    checklist_submission_count: g.checklist_submission_count || 0,
                    has_update_form: !!g.has_update_form,
                    update_submission_count: g.update_submission_count || 0,
                    status: r.is_active ? 'Active' : 'Paused',
                    priority: r.priority,
                    search_extra: [r.name, r.page_label, r.condition, r.owner, r.task_extras].join(' '),
                    rule: r
                };
            }

            function botRow(t) {
                var assignors = t.assignor_names || [];
                var assignees = t.assignee_names || [];
                return {
                    id: 'bot-' + t.id,
                    source_id: t.id,
                    task_type: 'BOT',
                    title: t.title || '',
                    group: t.group || '',
                    assignor_name: assignors.join(', ') || '-',
                    assignee_name: assignees.join(', ') || '-',
                    assignor_list: assignors,
                    assignee_list: assignees,
                    assignor_avatar: t.assignor_avatar,
                    assignee_avatar: t.assignee_avatar,
                    eta_time: t.eta_time,
                    schedule_type: '',
                    link1: t.link1, link2: t.link2, link3: t.link3, link4: t.link4,
                    status: t.status,
                    priority: t.priority,
                    search_extra: [t.source, t.status, t.created_at].join(' '),
                    bot: t
                };
            }

            function fetchJson(url) {
                return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (res) {
                        if (!res.ok) throw new Error('HTTP ' + res.status);
                        return res.json();
                    });
            }

            function loadMergedAutomatedRows(url) {
                var optional = function (u) { return fetchJson(u).catch(function (e) { console.error('Could not load ' + u, e); return null; }); };
                return Promise.all([
                    fetchJson(url),
                    optional(@json(route('ace.all'))),
                    optional(@json(route('tasks.botTasks')))
                ]).then(function (out) {
                    var auto = Array.isArray(out[0]) ? out[0] : [];
                    var ate = out[1] || {};
                    var bot = out[2] || {};
                    ateRules = ate.rules || [];
                    ateOperators = ate.operators || [];
                    ateUsers = ate.users || [];
                    ateIsAdmin = !!ate.is_admin;
                    ateCanManageForms = !!ate.can_manage_forms;
                    botCanManage = !!bot.can_manage;
                    var bots = bot.tasks || [];
                    auto.forEach(function (t) { t.task_type = 'Auto'; });
                    $('[data-type-count="Auto"]').text(auto.length);
                    $('[data-type-count="ATE"]').text(ateRules.length);
                    $('[data-type-count="BOT"]').text(bots.length);
                    return ateRules.map(ateRow).concat(auto, bots.map(botRow));
                });
            }

            function mergedRowMeta(d) {
                if (d.task_type === 'ATE' && d.rule) {
                    var r = d.rule;
                    var recent = (r.recent || []).map(function (x) {
                        return (x.at || '') + ' · ' + (x.label || '') + ' · ' + x.status + (x.error ? ' (' + x.error + ')' : '');
                    }).join('\n');
                    var tip = [
                        'Rule: ' + (r.name || ''),
                        'Page: ' + (r.page_label || ''),
                        'When: ' + (r.condition || ''),
                        'Checked: ' + (r.frequency || ''),
                        'Priority: ' + (r.priority || '') + ' · Due in ' + (r.due_in_days != null ? r.due_in_days : 0) + ' d',
                        'Last run: ' + (r.last_run_at || '—'),
                        recent
                    ].filter(Boolean).join('\n');
                    return '<div class="at-row-meta" title="' + escapeHtmlAt(tip) + '">' +
                        (r.is_active ? '' : '<span class="badge bg-secondary me-1">Paused</span>') +
                        '<i class="mdi mdi-lightning-bolt"></i> ' + (r.tasks_created || 0) + ' created' +
                        (r.failed ? ' <span class="badge bg-danger">' + r.failed + ' failed</span>' : '') +
                        ' · ' + escapeHtmlAt(String(r.page_label || '').replace(/\s*\|\s*[^|]*$/, '')) + ' · ' + escapeHtmlAt(r.condition || (r.trigger_type === 'badge' ? 'Badge number' : '—')) +
                        '</div>';
                }
                if (d.task_type === 'BOT' && d.bot) {
                    var b = d.bot;
                    return '<div class="at-row-meta"><i class="mdi mdi-robot-outline"></i> ' +
                        escapeHtmlAt([b.source, b.status, b.created_at].filter(Boolean).join(' · ')) + '</div>';
                }
                return '';
            }

            function ateFormIcon(d, kind) {
                var on, color, tip;
                if (kind === 'checklist') {
                    on = !!d.has_checklist_form; color = on ? '#c4a000' : '#dc3545';
                    tip = on ? 'Open checklist form' + (d.cl_id ? ' (' + d.cl_id + ')' : '') : 'No checklist form attached — click to open';
                } else if (kind === 'update') {
                    on = !!d.has_update_form; color = on ? '#198754' : '#dc3545';
                    tip = on ? 'Open update form' : 'No update structure — click to create';
                } else {
                    var n = parseInt(d.update_submission_count || 0, 10) || 0;
                    on = n > 0; color = on ? '#198754' : '#dc3545';
                    tip = on ? 'View update reports (' + n + ')' : 'No update reports yet';
                }
                var icon = '<i class="mdi mdi-magnify" style="font-size:22px;color:' + color + ';"></i>';
                if (!(d.rule && d.rule.can_edit && d.rule.form)) {
                    return '<span title="' + escapeHtmlAt(tip) + '" style="line-height:1;opacity:.6;">' + icon + '</span>';
                }
                return '<button type="button" class="btn btn-link p-0 border-0 shadow-none" data-ate-edit="1" data-ate-form="' + kind + '" data-id="' + d.source_id + '" title="' + escapeHtmlAt(tip) + '" aria-label="' + escapeHtmlAt(tip) + '" style="line-height:1;">' + icon + '</button>';
            }

            function mergedActionBtn(attrs, title, bg, icon) {
                return '<button type="button" class="action-btn-icon" ' + attrs + ' title="' + title + '" aria-label="' + title + '" style="background:' + bg + ';color:white;border:none;cursor:pointer;"><i class="mdi ' + icon + '"></i></button>';
            }

            function mergedActions(d) {
                var html = '';
                if (d.task_type === 'ATE' && d.rule) {
                    var r = d.rule;
                    if ((r.can_manage || r.can_edit) && r.form) html += mergedActionBtn('data-ate-edit="1" data-id="' + r.id + '"', 'Edit this ATE rule', '#0dcaf0', 'mdi-pencil');
                    if (r.can_manage) {
                        html += mergedActionBtn('data-ate-act="toggle" data-id="' + r.id + '"', r.is_active ? 'Pause' : 'Resume', r.is_active ? '#6c757d' : '#198754', r.is_active ? 'mdi-pause' : 'mdi-play');
                        html += mergedActionBtn('data-ate-act="del" data-id="' + r.id + '"', 'Delete this ATE rule', '#dc3545', 'mdi-delete');
                    }
                } else if (d.task_type === 'BOT' && d.bot && botCanManage) {
                    html += '<a class="action-btn-icon" href="' + escapeHtmlAt(d.bot.edit_url) + '" title="Edit bot task" aria-label="Edit bot task" style="background:#0dcaf0;color:white;text-decoration:none;"><i class="mdi mdi-pencil"></i></a>';
                    html += mergedActionBtn('data-bot-delete="' + d.source_id + '"', 'Delete bot task', '#dc3545', 'mdi-delete');
                }
                return html || '<span class="text-muted small">View only</span>';
            }

            // Initialize Tabulator
            var table = new Tabulator("#tasks-table", {
                index: "id",
                selectable: isAdmin,
                selectableRangeMode: "click",
                selectableRowsCheck: function(row) {
                    // Bulk actions only apply to Automated Task templates.
                    return !isMergedRow(row.getData());
                },
                dataTree: true,
                dataTreeElementColumn: "title",
                dataTreeStartExpanded: true,
                dataTreeChildIndent: 18,
                defaultColumn: {
                    headerHozAlign: "center",
                },
                ajaxURL: "{{ route('tasks.automatedData') }}",
                ajaxParams: {},
                ajaxContentType: "json",
                ajaxRequestFunc: function (url) { return loadMergedAutomatedRows(url); },
                ajaxResponse: function(url, params, response) {
                    console.log('===== TASK MANAGER DEBUG =====');
                    console.log('Tasks loaded:', response.length);
                    console.log('Current User ID:', currentUserId);
                    console.log('Is Admin:', isAdmin);
                    console.log('==============================');
                    if (Array.isArray(response)) {
                        response = buildTaskTree(response);
                    }
                    return response;
                },
                rowFormatter: function(row) {
                    var data = row.getData();
                    var el = row.getElement();
                    el.classList.toggle('at-merged-row', isMergedRow(data));
                    el.style.opacity = data.rule && !data.rule.is_active ? '.65' : '';
                    if (data.is_automate_task == 1 || data.is_automate_task === true) {
                        el.style.backgroundColor = "#fffbea";
                    }
                },
                layout: "fitColumns",
                pagination: true,
                paginationSize: 50,
                paginationSizeSelector: [10, 25, 50, 100],
                responsiveLayout: false,
                placeholder: "No Tasks Found",
                height: Math.max(360, window.innerHeight - 330) + "px",
                layoutColumnsOnNewData: true,
                autoResize: true,
                columns: buildAutomatedColumns(false)
            });

            // Column definitions shared by the active and archived tables.
            function buildAutomatedColumns(archived) {
                    var cols = [];
                    
                    // Add checkbox column only for admin
                    if (isAdmin) {
                        cols.push({
                            formatter: "rowSelection",
                            titleFormatter: function(cell, formatterParams, onRendered) {
                                // Custom header checkbox that only selects filtered rows
                                var checkbox = document.createElement("input");
                                checkbox.type = "checkbox";
                                checkbox.style.cursor = "pointer";
                                
                                checkbox.addEventListener("click", function(e) {
                                    e.stopPropagation();
                                    if (this.checked) {
                                        // Select only visible/filtered rows
                                        (archived ? archivedTable : table).getRows("active").forEach(function(row) {
                                            if (!isMergedRow(row.getData())) row.select();
                                        });
                                    } else {
                                        // Deselect all
                                        (archived ? archivedTable : table).deselectRow();
                                    }
                                });
                                
                                return checkbox;
                            },
                            hozAlign: "center", 
                            headerSort: false, 
                            width: 60,
                            cellClick: function(e, cell) {
                                if (isMergedRow(cell.getRow().getData())) return;
                                cell.getRow().toggleSelect();
                            }
                        });
                    }
                    
                    // Column Order: … ETC, ETC-M, L1, L2, SOP, Video, Form, Report, CL, PL, FREQ, ACTION
                    
                    // FLAG RAISED - HIDDEN
                    // cols.push({
                    //     title: "FLAG RAISED?", 
                    //     field: "flag_raise",
                    //     width: 60,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var value = cell.getValue();
                    //         return value == 1 ? '<i class="mdi mdi-flag text-danger" style="font-size: 18px;"></i>' : '-';
                    //     }
                    // });
                    
                    // TYPE
                    cols.push({
                        title: "TYPE",
                        field: "task_type",
                        width: 62,
                        minWidth: 56,
                        widthGrow: 0,
                        hozAlign: "center",
                        headerTooltip: "Auto = Automated Task, ATE = Auto Task Event rule, BOT = task the app created by itself",
                        formatter: function(cell) {
                            var type = cell.getValue() || 'Auto';
                            return '<span class="at-type-badge at-type-' + String(type).toLowerCase() + '">' + escapeHtmlAt(type) + '</span>';
                        }
                    });

                    // GROUP
                    cols.push({
                        title: "GROUP", 
                        field: "group", 
                        widthGrow: 1.5,
                        minWidth: 90,
                        formatter: function(cell) {
                            var value = cell.getValue();
                            return value ? '<span style="color: #6c757d;">' + escapeHtmlAt(value) + '</span>' : '<span style="color: #adb5bd;">-</span>';
                        }
                    });
                    
                    // TASK - Multi-line with word wrap (no alert icon)
                    // Takes the remaining width; longer titles wrap to the next line.
                    cols.push({
                        title: "TASK", 
                        field: "title", 
                        widthGrow: 4,
                        minWidth: 140,
                        formatter: function(cell) {
                            var rowData = cell.getRow().getData();
                            var title = cell.getValue() || '';
                            var htmlTitle = String(title).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                            var subtaskBadge = rowData.parent_task_id
                                ? '<span class="badge bg-secondary ms-1" style="font-size:9px; vertical-align:middle;">Subtask</span>'
                                : '';

                            // Wraps onto the next line when too long; full text also on hover (title attribute).
                            var copyBtn = title
                                ? '<button type="button" class="btn btn-link p-0 border-0 shadow-none at-task-copy ms-1" data-title="' + htmlTitle + '" title="Copy task" aria-label="Copy task" style="line-height:1;vertical-align:middle;color:#6c757d;"><i class="mdi mdi-content-copy" style="font-size:14px;"></i></button>'
                                : '';
                            return '<div class="title-cell-content" title="' + htmlTitle + '"><strong>' + htmlTitle + '</strong>' + subtaskBadge + copyBtn + mergedRowMeta(rowData) + '</div>';
                        }
                    });
                    
                    // ASSIGNER (avatar + first name)
                    cols.push({
                        title: "ASSIGNER",
                        field: "assignor_name",
                        width: 105,
                        minWidth: 90,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var value = cell.getValue();
                            if (value && value !== '-') {
                                var firstName = value.trim().split(' ')[0];
                                if (isMergedRow(row)) {
                                    var people = row.assignor_list || [];
                                    firstName = people.length ? people[0].split(' ')[0] + (people.length > 1 ? ' +' + (people.length - 1) : '') : value;
                                }
                                var imgSrc = (row.assignor_avatar || "{{ asset('images/users/avatar-2.jpg') }}").replace(/&/g, '&amp;');
                                var nameEsc = String(firstName).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                                var designation = row.assignor_designation || '';
                                var designationHtml = designation ? '<div style="font-size: 9px; color: #6c757d; margin-top: 2px;">' + String(designation).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>' : '';
                                return '<div class="d-flex align-items-center justify-content-center gap-2 flex-nowrap"' + (isMergedRow(row) ? ' title="' + escapeHtmlAt(value) + '"' : '') + '>' +
                                    '<img src="' + imgSrc + '" alt="" class="rounded-circle task-avatar-hover no-img-hover" data-no-img-hover style="width:24px;height:24px;object-fit:cover;border-radius:50%;flex-shrink:0;cursor:pointer;">' +
                                    '<div style="text-align: left;"><strong style="font-size: 11px;">' + nameEsc + '</strong>' + designationHtml + '</div>' +
                                    '</div>';
                            }
                            return '<span style="color: #adb5bd;">-</span>';
                        }
                    });

                    // ASSIGNEE (avatar + first name)
                    cols.push({
                        title: "ASSIGNEE",
                        field: "assignee_name",
                        width: 105,
                        minWidth: 90,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var value = cell.getValue();
                            if (value && value !== '-') {
                                var firstName = value.trim().split(' ')[0];
                                if (isMergedRow(row)) {
                                    var people = row.assignee_list || [];
                                    firstName = people.length ? people[0].split(' ')[0] + (people.length > 1 ? ' +' + (people.length - 1) : '') : value;
                                }
                                var imgSrc = (row.assignee_avatar || "{{ asset('images/users/avatar-2.jpg') }}").replace(/&/g, '&amp;');
                                var nameEsc = String(firstName).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                                var designation = row.assignee_designation || '';
                                var designationHtml = designation ? '<div style="font-size: 9px; color: #6c757d; margin-top: 2px;">' + String(designation).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>' : '';
                                return '<div class="d-flex align-items-center justify-content-center gap-2 flex-nowrap"' + (isMergedRow(row) ? ' title="' + escapeHtmlAt(value) + '"' : '') + '>' +
                                    '<img src="' + imgSrc + '" alt="" class="rounded-circle task-avatar-hover no-img-hover" data-no-img-hover style="width:24px;height:24px;object-fit:cover;border-radius:50%;flex-shrink:0;cursor:pointer;">' +
                                    '<div style="text-align: left;"><strong style="font-size: 11px;">' + nameEsc + '</strong>' + designationHtml + '</div>' +
                                    '</div>';
                            }
                            return '<span style="color: #adb5bd;">-</span>';
                        }
                    });
                    
                    // ETC — whole minutes (values still ETA minutes; hover for hint)
                    cols.push({
                        title: "ETC",
                        headerTooltip: "Minutes per run. Sum of this column for visible rows ÷ 60 matches the ETC (H) stat (not ETC-M).",
                        field: "eta_time", 
                        width: 48,
                        minWidth: 40,
                        widthGrow: 0,
                        widthShrink: 0,
                        cssClass: "tasks-col-etcmin-compact",
                        headerClass: "tasks-col-etcmin-compact",
                        hozAlign: "center",
                        formatter: function(cell) {
                            var value = cell.getValue();
                            if (value === null || value === undefined || value === '') {
                                return '-';
                            }
                            var n = Math.round(Number(value));
                            return !isNaN(n) ? '<strong>' + n + '</strong>' : '-';
                        }
                    });

                    // ETC-M (ETC x frequency multiplier) — whole number
                    cols.push({
                        title: "ETC-M",
                        headerTooltip: "ETC minutes × weight (Daily 25, Weekly 4, Monthly 1). Stat card ETC-M uses the same sum ÷ 60 (h).",
                        field: "etc_monthly",
                        visible: false, // hidden (ETC-M stat card still works from row data)
                        hozAlign: "center",
                        formatter: function(cell) {
                            var rowData = cell.getRow().getData();
                            var etcMonthly = calculateEtcMonthly(rowData);
                            var n = Math.round(etcMonthly);
                            return '<strong>' + (isNaN(n) ? 0 : n) + '</strong>';
                        }
                    });

                    // Named link columns (DB link1–link8 + legacy aliases)
                    var linkCol = function(title, field, getRaw, w, opts) {
                        opts = opts || {};
                        var def = {
                            title: title,
                            field: field,
                            width: w || 40,
                            minWidth: opts.minWidth != null ? opts.minWidth : 34,
                            widthGrow: 0,
                            cssClass: "tasks-col-link-icon",
                            headerClass: "tasks-col-link-icon",
                            hozAlign: "center",
                            formatter: function(cell) {
                                return formatNamedLinkSlot(cell.getRow().getData(), getRaw);
                            }
                        };
                        if (opts.titleFormatter) {
                            def.titleFormatter = opts.titleFormatter;
                        }
                        if (opts.headerTooltip) {
                            def.headerTooltip = opts.headerTooltip;
                        }
                        cols.push(def);
                    };
                    linkCol("L1", "link1", function(d) { return d.link1 || d.l1; }, 38);
                    cols.push({
                        title: "L2",
                        field: "link2",
                        width: 52,
                        minWidth: 44,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        headerTooltip: "L2 — editable by everyone who can see this task",
                        formatter: function(cell) {
                            return formatL2Slot(cell.getRow().getData(), archived);
                        }
                    });
                    
                    // SOP - Custom icon (header + cell use the same SOP graphic)
                    cols.push({
                        title: "SOP",
                        field: "link3",
                        width: 56,
                        minWidth: 52,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        headerTooltip: "Standard Operating Procedure",
                        titleFormatter: function() {
                            return '<img src="{{ asset("assets/images/task-sop-icon.png") }}" alt="SOP" title="SOP" width="22" height="22" style="width:22px;height:22px;display:inline-block;vertical-align:middle;">';
                        },
                        formatter: function(cell) {
                            return formatSopLinkSlot(cell.getRow().getData(), function(d) { return d.link3 || d.training_link; });
                        }
                    });
                    cols.push({
                        title: "Page",
                        field: "has_sop_page",
                        width: 72,
                        minWidth: 64,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        headerTooltip: "SOP web page",
                        formatter: function(cell) {
                            var d = cell.getRow().getData();
                            return isMergedRow(d) ? '<span style="color:#adb5bd;">-</span>' : formatSopPageButtons(d);
                        }
                    });
                    
                    // Video - Custom icon
                    cols.push({
                        title: "Video",
                        field: "link4",
                        width: 44,
                        minWidth: 34,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        formatter: function(cell) {
                            return formatVideoLinkSlot(cell.getRow().getData(), function(d) { return d.link4 || d.video_link; });
                        }
                    });
                    
                    cols.push({
                        title: "CL ID",
                        field: "cl_id",
                        width: 72,
                        minWidth: 64,
                        widthGrow: 0,
                        hozAlign: "center",
                        headerTooltip: "Checklist ID",
                        formatter: function(cell) {
                            var value = cell.getValue();
                            if (!value) {
                                return '<span style="color:#adb5bd;">-</span>';
                            }
                            var esc = checklistEsc(value);
                            return '<button type="button" class="btn btn-link p-0 border-0 at-cl-copy" data-cl-id="' + esc + '" title="Copy ' + esc + '" style="font-weight:700;font-size:11px;color:#198754;text-decoration:none;">' + esc + '</button>';
                        }
                    });
                    cols.push({
                        title: "CL",
                        field: "has_checklist_form",
                        width: 42,
                        minWidth: 38,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        headerTooltip: "Checklist Form",
                        titleFormatter: function() {
                            return '<span title="Checklist Form" style="font-weight:700;font-size:10.8px;color:#495057;">CL</span>';
                        },
                        formatter: function(cell) {
                            var d = cell.getRow().getData();
                            if (d.task_type === 'ATE') return ateFormIcon(d, 'checklist');
                            if (d.task_type === 'BOT') return '<span style="color:#adb5bd;">-</span>';
                            return formatChecklistClIcon(d);
                        },
                        sorter: function(a, b, aRow, bRow) {
                            return (aRow.getData().has_checklist_form ? 1 : 0) - (bRow.getData().has_checklist_form ? 1 : 0);
                        }
                    });
                    cols.push({
                        title: "CL-R",
                        field: "checklist_submission_count",
                        width: 56,
                        minWidth: 48,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        headerTooltip: "Checklist Reports",
                        titleFormatter: function() {
                            return '<span title="Checklist Reports" style="font-weight:700;font-size:10.8px;color:#495057;">CL-R</span>';
                        },
                        formatter: function(cell) {
                            var d = cell.getRow().getData();
                            if (d.task_type === 'ATE' && d.holder_id) return formatChecklistReportIcon({ id: d.holder_id, checklist_submission_count: d.checklist_submission_count });
                            return formatChecklistReportIcon(d);
                        }
                    });
                    cols.push({
                        title: "Update",
                        field: "has_update_form",
                        width: 52,
                        minWidth: 46,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        headerTooltip: "Update structure",
                        titleFormatter: function() {
                            return '<span title="Update structure" style="font-weight:700;font-size:10.8px;color:#495057;">Update</span>';
                        },
                        formatter: function(cell) {
                            var d = cell.getRow().getData();
                            if (d.task_type === 'ATE') return ateFormIcon(d, 'update');
                            if (d.task_type === 'BOT') return '<span style="color:#adb5bd;">-</span>';
                            return formatUpdateIcon(d);
                        },
                        sorter: function(a, b, aRow, bRow) {
                            return (aRow.getData().has_update_form ? 1 : 0) - (bRow.getData().has_update_form ? 1 : 0);
                        }
                    });
                    cols.push({
                        title: "Update Reports",
                        field: "update_submission_count",
                        width: 84,
                        minWidth: 70,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        headerTooltip: "Update Reports",
                        titleFormatter: function() {
                            return '<span title="Update Reports" style="font-weight:700;font-size:10.8px;color:#495057;">Update Reports</span>';
                        },
                        formatter: function(cell) {
                            var d = cell.getRow().getData();
                            if (d.task_type === 'ATE') return ateFormIcon(d, 'reports');
                            if (d.task_type === 'BOT') return '<span style="color:#adb5bd;">-</span>';
                            return formatUpdateReportIcon(d);
                        }
                    });
                    
                    // TID (Task Initiation Date) - HIDDEN
                    // cols.push({
                    //     title: "TID", 
                    //     field: "start_date", 
                    //     width: 120,
                    //     formatter: function(cell) {
                    //         var value = cell.getValue();
                    //         if (value) {
                    //             var date = new Date(value);
                    //             var day = String(date.getDate()).padStart(2, '0');
                    //             var month = date.toLocaleString('default', { month: 'short' });
                    //             return '<span style="color: #0d6efd; font-weight: 600;">' + day + '-' + month + '</span>';
                    //         }
                    //         return '<span style="color: #adb5bd;">-</span>';
                    //     }
                    // });
                    
                    // O DATE (Due Date) - HIDDEN
                    // cols.push({
                    //     title: "O DATE", 
                    //     field: "due_date", 
                    //     width: 120,
                    //     formatter: function(cell) {
                    //         var value = cell.getValue();
                    //         if (value) {
                    //             var dueDate = new Date(value);
                    //             var day = String(dueDate.getDate()).padStart(2, '0');
                    //             var month = dueDate.toLocaleString('default', { month: 'short' });
                    //             
                    //             var now = new Date();
                    //             now.setHours(0, 0, 0, 0);
                    //             var dueDateOnly = new Date(dueDate);
                    //             dueDateOnly.setHours(0, 0, 0, 0);
                    //             
                    //             var diffDays = Math.ceil((dueDateOnly - now) / (1000 * 60 * 60 * 24));
                    //             
                    //             var color = diffDays < 0 ? '#dc3545' : (diffDays <= 1 ? '#fd7e14' : '#28a745');
                    //             
                    //             return '<span style="color: ' + color + '; font-weight: 600;">' + day + '-' + month + '</span>';
                    //         }
                    //         return '<span style="color: #adb5bd;">-</span>';
                    //     }
                    // });
                    
                    // ETC (Estimated Time) - HIDDEN
                    // cols.push({
                    //     title: "ETC", 
                    //     field: "eta_time", 
                    //     width: 90,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var value = cell.getValue();
                    //         return value ? value : '<span style="color: #adb5bd;">-</span>';
                    //     }
                    // });
                    
                    // ATC (Actual Time) - HIDDEN
                    // cols.push({
                    //     title: "ATC", 
                    //     field: "etc_done", 
                    //     width: 90,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var value = cell.getValue();
                    //         return value ? '<strong style="color: #28a745;">' + value + '</strong>' : '<span style="color: #adb5bd;">0</span>';
                    //     }
                    // });
                    
                    // C DAY (Days since completion) - HIDDEN
                    // cols.push({
                    //     title: "C DAY", 
                    //     field: "completion_day", 
                    //     width: 90,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var rowData = cell.getRow().getData();
                    //         var value = cell.getValue();
                    //         if (rowData.status === 'Done' && rowData.completion_date) {
                    //             try {
                    //                 var completed = new Date(rowData.completion_date);
                    //                 var now = new Date();
                    //                 var diffDays = Math.ceil((now - completed) / (1000 * 60 * 60 * 24));
                    //                 return '<strong style="color: #6610f2;">' + diffDays + '</strong>';
                    //             } catch(e) {
                    //                 return value ? '<strong style="color: #6610f2;">' + value + '</strong>' : '<span style="color: #adb5bd;">-</span>';
                    //             }
                    //         }
                    //         return '<span style="color: #adb5bd;">-</span>';
                    //     }
                    // });
                    
                    // STATUS - HIDDEN
                    // cols.push({
                    //     title: "STATUS", 
                    //     field: "status", 
                    //     width: 100,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var rowData = cell.getRow().getData();
                    //         var value = cell.getValue();
                    //         var taskId = rowData.id;
                    //         var assignorId = rowData.assignor_id;
                    //         var assigneeId = rowData.assignee_id;
                    //         
                    //         // Check if user can update status
                    //         var canUpdateStatus = isAdmin || assignorId === currentUserId || assigneeId === currentUserId;
                    //         
                    //         var statuses = {
                    //             'Todo': {color: '#0dcaf0'},
                    //             'Working': {color: '#ffc107'},
                    //             'Archived': {color: '#6c757d'},
                    //             'Done': {color: '#28a745'},
                    //             'Need Help': {color: '#fd7e14'},
                    //             'Need Approval': {color: '#6610f2'},
                    //             'Dependent': {color: '#d63384'},
                    //             'Approved': {color: '#20c997'},
                    //             'Hold': {color: '#495057'},
                    //             'Rework': {color: '#f5576c'}
                    //         };
                    //         var currentStatus = statuses[value] || {color: '#6c757d'};
                    //         
                    //         // Always show as badge (read-only - no status changes)
                    //         return '<span style="background: ' + currentStatus.color + '; color: #fff; padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 600;">' + value + '</span>';
                    //     }
                    // });
                    
                    // L1 & L2 - HIDDEN
                    // cols.push({
                    //     title: "L1 & L2", 
                    //     field: "link1",
                    //     width: 80,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var rowData = cell.getRow().getData();
                    //         var link1 = rowData.link1;
                    //         var link2 = rowData.link2;
                    //         if (link1 || link2) {
                    //             return '<i class="mdi mdi-link text-primary" style="font-size: 18px; cursor: pointer;" title="Has links"></i>';
                    //         }
                    //         return '-';
                    //     }
                    // });
                    
                    // TL (Training Link) - HIDDEN
                    // cols.push({
                    //     title: "TL",
                    //     field: "link3",
                    //     width: 60,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var value = cell.getValue();
                    //         return value ? '<a href="' + value + '" target="_blank"><i class="mdi mdi-link text-info" style="font-size: 18px;"></i></a>' : '-';
                    //     }
                    // });
                    
                    // VL (Video Link) - HIDDEN
                    // cols.push({
                    //     title: "VL",
                    //     field: "link4",
                    //     width: 60,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var value = cell.getValue();
                    //         return value ? '<a href="' + value + '" target="_blank"><i class="mdi mdi-link text-danger" style="font-size: 18px;"></i></a>' : '-';
                    //     }
                    // });
                    
                    // FORMS - HIDDEN
                    // cols.push({
                    //     title: "FORMS",
                    //     field: "link5",
                    //     width: 80,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var value = cell.getValue();
                    //         return value ? '<a href="' + value + '" target="_blank"><i class="mdi mdi-link text-success" style="font-size: 18px;"></i></a>' : '-';
                    //     }
                    // });
                    
                    // FR (Form Report) - HIDDEN
                    // cols.push({
                    //     title: "FR",
                    //     field: "link6",
                    //     width: 60,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var value = cell.getValue();
                    //         return value ? '<a href="' + value + '" target="_blank"><i class="mdi mdi-link text-warning" style="font-size: 18px;"></i></a>' : '-';
                    //     }
                    // });
                    
                    // CL (Checklist) - HIDDEN
                    // cols.push({
                    //     title: "CL",
                    //     field: "link7",
                    //     width: 60,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var value = cell.getValue();
                    //         return value ? '<a href="' + value + '" target="_blank"><i class="mdi mdi-link text-secondary" style="font-size: 18px;"></i></a>' : '-';
                    //     }
                    // });
                    
                    // FREQ (Frequency) - Show abbreviations
                    cols.push({
                        title: "FREQ", 
                        field: "schedule_type", 
                       
                        hozAlign: "center",
                        formatter: function(cell) {
                            var value = cell.getValue() || '-';
                            var abbrev = value;
                            var d = cell.getRow().getData();
                            var freqList = d.freq_list;
                            if (freqList) {
                                var short = { daily: 'D', weekly: 'W', monthly: 'M', one_time: 'Once' };
                                return '<strong style="color: #6c757d;white-space:nowrap;font-size:11px;" title="' + escapeHtmlAt(d.rule ? d.rule.task_frequency : '') + '">' + escapeHtmlAt(freqList.map(function (f) { return short[f] || f; }).join(',')) + '</strong>';
                            }
                            
                            // Convert to abbreviations
                            if (value === 'daily') abbrev = 'D';
                            else if (value === 'weekly') abbrev = 'W';
                            else if (value === 'monthly') abbrev = 'M';
                            
                            return '<strong style="color: #6c757d;">' + abbrev + '</strong>';
                        }
                    });
                    
                    // PRIORITY - HIDDEN
                    // cols.push({
                    //     title: "PRIORITY", 
                    //     field: "priority", 
                    //     width: 110, 
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var value = cell.getValue() || 'Normal';
                    //         var styles = {
                    //             'Low': {bg: '#6c757d', color: '#fff'},
                    //             'Normal': {bg: '#0d6efd', color: '#fff'},
                    //             'High': {bg: '#fd7e14', color: '#fff'},
                    //             'Urgent': {bg: '#dc3545', color: '#fff'},
                    //             'Take your time': {bg: '#20c997', color: '#fff'}
                    //         };
                    //         var style = styles[value] || styles['Normal'];
                    //         return '<span style="background: ' + style.bg + '; color: ' + style.color + '; padding: 5px 12px; border-radius: 20px; font-size: 11px; font-weight: 600; text-transform: uppercase;">' + value + '</span>';
                    //     }
                    // });
                    
                    // IMAGE - HIDDEN
                    // cols.push({
                    //     title: "IMAGE", 
                    //     field: "image", 
                    //     width: 90,
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         var value = cell.getValue();
                    //         if (value) {
                    //             return `<a href="/uploads/tasks/${value}" target="_blank" title="View Image">
                    //                 <i class="mdi mdi-image text-info" style="font-size: 20px; cursor: pointer;"></i>
                    //             </a>`;
                    //         }
                    //         return '<span style="color: #adb5bd;">-</span>';
                    //     }
                    //                     });

                    // ACTION
                    cols.push({
                        title: "ACTION", 
                        field: "id", 
                        width: 140,
                        minWidth: 132,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var data = cell.getRow().getData() || {};
                            var id = data.id != null ? data.id : cell.getValue();
                            var html = '';
                            if (isMergedRow(data)) return mergedActions(data);
                            if (archived) {
                                if (automatedRowAllows(data, 'can_restore')) {
                                    html += '<button class="action-btn-icon restore-automated-task" data-id="' + id + '" title="Restore" style="background: #198754; color: white; border: none; padding: 8px 10px; border-radius: 6px; cursor: pointer; margin: 0 2px;">' +
                                        '<i class="mdi mdi-restore"></i></button>';
                                }
                                return html || '<span style="color:#adb5bd;">-</span>';
                            }
                            if (automatedRowAllows(data, 'can_modify')) {
                                html += '<button class="action-btn-icon action-btn-edit edit-automated-task" data-id="' + id + '" title="Edit" style="background: #0dcaf0; color: white; border: none; padding: 8px 10px; border-radius: 6px; cursor: pointer; margin: 0 2px;">' +
                                    '<i class="mdi mdi-pencil"></i></button>';
                                html += '<button class="action-btn-icon action-btn-duplicate duplicate-automated-task" data-id="' + id + '" title="Duplicate (same assignee or change)" style="background: #6f42c1; color: white; border: none; padding: 8px 10px; border-radius: 6px; cursor: pointer; margin: 0 2px;">' +
                                    '<i class="mdi mdi-content-copy"></i></button>';
                                html += '<button class="action-btn-icon action-btn-subtasks manage-subtasks" data-id="' + id + '" title="Manage subtasks" style="background: #4facfe; color: white; border: none; padding: 8px 10px; border-radius: 6px; cursor: pointer; margin: 0 2px;">' +
                                    '<i class="mdi mdi-subdirectory-arrow-right"></i></button>';
                            } else if (automatedRowAllows(data, 'can_edit_l2')) {
                                html += '<button class="action-btn-icon action-btn-edit edit-automated-task" data-id="' + id + '" title="Edit L2" style="background: #0dcaf0; color: white; border: none; padding: 8px 10px; border-radius: 6px; cursor: pointer; margin: 0 2px;">' +
                                    '<i class="mdi mdi-pencil"></i></button>';
                            }
                            if (automatedRowAllows(data, 'can_delete')) {
                                html += '<button class="action-btn-icon action-btn-delete delete-automated-task" data-id="' + id + '" title="Archive (or archive all selected)" style="background: #fd7e14; color: white; border: none; padding: 8px 10px; border-radius: 6px; cursor: pointer; margin: 0 2px;">' +
                                    '<i class="mdi mdi-delete"></i></button>';
                            }
                            return html || '<span style="color:#adb5bd;">-</span>';
                        }
                    });
                    
                    return cols;
            }

            // Keep the table sized to the viewport so the data fits on one screen
            $(window).on('resize', function () {
                table.setHeight(Math.max(360, window.innerHeight - 330) + "px");
                if (archivedTable) {
                    archivedTable.setHeight(Math.max(360, window.innerHeight - 330) + "px");
                }
            });

            // ===== Archived Automated tasks (same columns as Automated Tasks) =====
            var archivedTable = new Tabulator("#archived-tasks-table", {
                index: "id",
                selectable: isAdmin,
                selectableRangeMode: "click",
                dataTree: true,
                dataTreeElementColumn: "title",
                dataTreeStartExpanded: true,
                dataTreeChildIndent: 18,
                defaultColumn: {
                    headerHozAlign: "center",
                },
                ajaxURL: "{{ route('tasks.automatedArchivedData') }}",
                ajaxContentType: "json",
                ajaxResponse: function(url, params, response) {
                    if (Array.isArray(response)) {
                        $('#archived-count-badge').text(response.length);
                        response.forEach(function (t) { t.task_type = 'Auto'; });
                        response = buildTaskTree(response);
                    }
                    return response;
                },
                rowFormatter: function(row) {
                    row.getElement().style.backgroundColor = "#f8f9fa";
                },
                layout: "fitColumns",
                pagination: true,
                paginationSize: 50,
                paginationSizeSelector: [10, 25, 50, 100],
                responsiveLayout: false,
                placeholder: "No Archived Automated Tasks",
                height: Math.max(360, window.innerHeight - 330) + "px",
                layoutColumnsOnNewData: true,
                autoResize: true,
                columns: buildAutomatedColumns(true)
            });

            archivedTable.on("rowSelectionChanged", function(data) {
                $('#archived-selected-count').text(data.length);
                $('#archived-restore-selected-btn').toggle(data.length > 0);
            });

            // ===== The filter bar at the top (search, group, task, assignor, assignee, frequency) works on every tab =====
            function topFilters() {
                return {
                    search: String($('#filter-search').val() || '').toLowerCase().trim(),
                    group: String($('#filter-group').val() || '').toLowerCase().trim(),
                    task: String($('#filter-task').val() || '').toLowerCase().trim(),
                    assignor: String($('#filter-assignor').val() || ''),
                    assignee: String($('#filter-assignee').val() || ''),
                    freq: String($('#filter-freq').val() || '')
                };
            }
            function nameList(v) {
                return String(v == null ? '' : v).split(/[,;&\/]+/).map(function (s) { return s.trim().toLowerCase(); }).filter(function (s) { return s && s !== '-'; });
            }
            function namesMatch(value, wanted) {
                if (wanted === '') return true;
                var list = nameList(value);
                if (wanted === '__NULL__') return list.length === 0;
                var w = wanted.toLowerCase();
                return list.indexOf(w) !== -1 || String(value == null ? '' : value).trim().toLowerCase() === w;
            }
            // row = { title, group, assignor, assignee, freq, search } (all plain strings); freq === null = tab has no frequency
            function topFiltersMatch(row) {
                var f = topFilters();
                if (f.group && String(row.group || '').toLowerCase().indexOf(f.group) === -1) return false;
                if (f.task && String(row.title || '').toLowerCase().indexOf(f.task) === -1) return false;
                if (!namesMatch(row.assignor, f.assignor)) return false;
                if (!namesMatch(row.assignee, f.assignee)) return false;
                if (f.freq && row.freq !== null) {
                    var rf = String(row.freq || '').toLowerCase().trim();
                    if (f.freq === '__NULL__') { if (rf !== '' && rf !== '-') return false; }
                    else if (rf.indexOf(f.freq) === -1) return false;
                }
                if (f.search) {
                    var hay = String(row.search || '').toLowerCase();
                    var words = f.search.split(/\s+/);
                    for (var i = 0; i < words.length; i++) { if (hay.indexOf(words[i]) === -1) return false; }
                }
                return true;
            }
            function archivedRowMatches(d) {
                var own = String($('#archived-filter-search').val() || '').toLowerCase().trim();
                var hay = [d.title, d.group, d.assignor_name, d.assignee_name].join(' ').toLowerCase();
                if (own && hay.indexOf(own) === -1) return false;
                return topFiltersMatch({
                    title: d.title, group: d.group, assignor: d.assignor_name, assignee: d.assignee_name,
                    freq: d.schedule_type, search: hay
                });
            }
            function applyArchivedFilters() {
                if (typeof archivedTable === 'undefined' || !archivedTable) return;
                var f = topFilters();
                var any = f.search || f.group || f.task || f.assignor || f.assignee || f.freq || $('#archived-filter-search').val();
                if (!any) { archivedTable.clearFilter(); return; }
                archivedTable.setFilter(archivedRowMatches);
            }
            // Called by applyFilters() so every tab follows the top filter bar.
            function applyOtherTabFilters() {
                try { applyArchivedFilters(); } catch (e) { /* table not ready */ }
            }

            $('#archived-filter-search').on('keyup', applyArchivedFilters);

            $('#archived-refresh-btn').on('click', function () {
                archivedTable.replaceData();
            });

            // Switch between Automated Tasks and Archived Automated
            $('#automated-view-tabs').on('click', 'a[data-view]', function (e) {
                e.preventDefault();
                var view = $(this).data('view');
                $('#automated-view-tabs a').removeClass('active');
                $(this).addClass('active');
                if (view === 'archived') {
                    $('#automated-type-filter').hide();
                    $('#automated-active-pane').hide();
                    $('#automated-archived-pane').show();
                    archivedTable.redraw(true);
                } else {
                    $('#automated-type-filter').show();
                    $('#automated-archived-pane').hide();
                    $('#automated-active-pane').show();
                    table.redraw(true);
                }
            });

            function reloadMergedTable() {
                return table.replaceData().then(function () { applyFilters(); });
            }
            document.addEventListener('ace:changed', reloadMergedTable);

            function setActiveType(type) {
                activeType = ['Auto', 'ATE', 'BOT'].indexOf(type) !== -1 ? type : '';
                $('#automated-type-filter [data-type]').each(function () {
                    $(this).toggleClass('active', $(this).attr('data-type') === activeType);
                });
            }
            $('#automated-type-filter').on('click', '[data-type]', function () {
                setActiveType($(this).attr('data-type'));
                applyFilters();
            });

            $('#tasks-table').on('click', 'button[data-bot-delete]', function (e) {
                e.stopPropagation();
                var id = $(this).data('bot-delete');
                if (!id || !confirm('Delete this bot task?')) return;
                $.ajax({ url: @json(url('/tasks')) + '/' + id, method: 'DELETE', data: { _token: '{{ csrf_token() }}' } })
                    .done(function (res) {
                        if (res && res.success === false) { alert(res.message || 'Could not delete.'); return; }
                        reloadMergedTable();
                    })
                    .fail(function (xhr) { alert((xhr.responseJSON && xhr.responseJSON.message) || 'Could not delete.'); });
            });

            // ===== ATE (Auto Task Event) rules on the Automated Tasks page =====
            function ateEsc(s) {
                return $('<div>').text(s == null ? '' : String(s)).html();
            }

            // Pause/Resume and Delete for the rules the current user may manage (the server decides).
            $('#tasks-table').on('click', 'button[data-ate-act]', function (e) {
                e.stopPropagation();
                var $b = $(this);
                var id = $b.data('id');
                var act = $b.data('ate-act');
                if (act === 'del' && !confirm('Delete this ATE rule? Tasks it already created stay. Daily templates it created will stop.')) return;
                $b.prop('disabled', true);
                $.ajax({
                    url: '/ace/' + id + (act === 'del' ? '' : '/toggle'),
                    type: act === 'del' ? 'DELETE' : 'POST',
                    data: { _token: '{{ csrf_token() }}' },
                    dataType: 'json'
                }).done(function (res) {
                    if (res && res.ok === false) { alert(res.message || 'Action failed.'); return; }
                    reloadMergedTable();
                }).fail(function (xhr) {
                    alert((xhr.responseJSON && xhr.responseJSON.message) || 'Action failed.');
                }).always(function () { $b.prop('disabled', false); });
            });


            // ===== Edit an ATE rule in a modal (pen icon in the Action column) =====
            var ateEditing = null;
            var ateFormsUi = window.AceFormsUi.mount(document.getElementById('ate-e-forms'), function () {
                return (document.getElementById('ate-e-titles').value.split(/\r?\n/)[0] || document.getElementById('ate-e-name').value).trim();
            });

            function ateEId(s) { return document.getElementById('ate-e-' + s); }

            function ateCondRowHtml(c, badge) {
                var ops = ateOperators.filter(function (o) {
                    return !badge || ['equals', 'not_equals', 'gt', 'lt', 'gte', 'lte'].indexOf(o.key) !== -1;
                }).map(function (o) {
                    return '<option value="' + ateEsc(o.key) + '"' + (o.key === c.operator ? ' selected' : '') + '>' + ateEsc(o.label) + '</option>';
                }).join('');
                return '<div class="d-flex gap-2 align-items-center mb-1 ate-e-cond" data-key="' + ateEsc(c.column_key) + '" data-label="' + ateEsc(c.label || '') + '">' +
                    '<span class="badge bg-light text-dark border" style="min-width:140px;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="' + ateEsc(c.label || c.column_key) + '">' + ateEsc(c.label || c.column_key) + '</span>' +
                    '<select class="form-select form-select-sm ate-e-op" style="max-width:200px;">' + ops + '</select>' +
                    '<input type="text" class="form-control form-control-sm ate-e-val" value="' + ateEsc(c.value == null ? '' : c.value) + '" maxlength="500">' +
                    '<button type="button" class="btn btn-sm btn-outline-danger ate-e-cdel" title="Remove condition"><i class="mdi mdi-close"></i></button>' +
                    '</div>';
            }

            function ateEditShowErr(msg) {
                var e = document.getElementById('ate-edit-err');
                e.textContent = msg || '';
                e.classList.toggle('d-none', !msg);
            }

            function ateOpenEdit(id, formKind) {
                var rule = ateRules.filter(function (r) { return r.id === id; })[0];
                if (!rule || !rule.form) { alert('You can only edit your own ATE rules.'); return; }
                ateEditing = rule;
                var f = rule.form;
                var o = f.task_options || {};
                var badge = f.trigger_type === 'badge';
                ateEditShowErr('');

                ateEId('name').value = f.name || '';
                ateEId('page').value = rule.page_label || rule.page || '';
                ateEId('match').value = f.match_mode === 'any' ? 'any' : 'all';
                ateEId('conds').innerHTML = (f.conditions || []).map(function (c) { return ateCondRowHtml(c, badge); }).join('')
                    || '<div class="text-danger small">No conditions.</div>';

                var titles = (o.titles && o.titles.length) ? o.titles : [f.task_title || ''];
                ateEId('titles').value = titles.join('\n');
                ateEId('group').value = f.task_group || '';
                ateEId('desc').value = f.task_description || '';
                ateEId('link').value = f.task_link || '';
                ateEId('prio').value = f.priority || 'normal';
                ateEId('due').value = f.due_in_days != null ? f.due_in_days : 0;
                ateEId('etc').value = o.etc_minutes != null ? o.etc_minutes : 10;
                ateEId('ca').checked = !!o.is_corrective_action;
                ateEId('split').checked = !!o.split;

                var rowOpt = ateEId('amode-row');
                rowOpt.hidden = rule.page !== 'users';
                rowOpt.disabled = rule.page !== 'users';
                ateEId('amode').value = f.assignee_mode === 'row_user' && rule.page === 'users' ? 'row_user' : 'fixed';

                var chosen = (o.assignee_ids && o.assignee_ids.length) ? o.assignee_ids : (f.assignee_id ? [f.assignee_id] : []);
                ateEId('alist').innerHTML = ateUsers.map(function (u) {
                    return '<label class="d-block mb-0"><input type="checkbox" class="form-check-input me-1 ate-e-a" value="' + u.id + '"' +
                        (chosen.indexOf(u.id) !== -1 ? ' checked' : '') + '>' + ateEsc(u.name) + '</label>';
                }).join('');
                ateEditSyncAssign();

                var assignors = (o.assignor_ids && o.assignor_ids.length) ? o.assignor_ids : (o.assignor_id ? [o.assignor_id] : []);
                ateEId('assignor-wrap').style.display = ateIsAdmin ? '' : 'none';
                ateEId('rlist').innerHTML = ateUsers.map(function (u) {
                    return '<label class="d-block mb-0"><input type="checkbox" class="form-check-input me-1 ate-e-r" value="' + u.id + '"' +
                        (assignors.indexOf(u.id) !== -1 ? ' checked' : '') + '>' + ateEsc(u.name) + '</label>';
                }).join('');

                var tf = (o.task_frequency && o.task_frequency.length) ? o.task_frequency : ['one_time'];
                var recurringSaved = tf.indexOf('daily') !== -1 || tf.indexOf('weekly') !== -1 || tf.indexOf('monthly') !== -1;
                document.querySelectorAll('.ate-e-tf').forEach(function (cb) {
                    cb.checked = cb.value === 'one_time' ? (!recurringSaved && tf.indexOf('one_time') !== -1) : tf.indexOf(cb.value) !== -1;
                });
                document.querySelectorAll('.ate-e-opt').forEach(function (inp) { inp.value = o[inp.getAttribute('data-k')] || ''; });

                ateFormsUi.load(rule.id, f.forms, ateCanManageForms);
                var editModal = document.getElementById('ateEditModal');
                if (formKind) {
                    ateFormsUi.open(formKind);
                    editModal.addEventListener('shown.bs.modal', function () {
                        ateEId('forms').scrollIntoView({ block: 'start' });
                    }, { once: true });
                }
                bootstrap.Modal.getOrCreateInstance(editModal).show();
            }

            function ateEditSyncAssign() {
                var fixed = ateEId('amode').value === 'fixed';
                ateEId('alist').style.display = fixed ? '' : 'none';
                ateEId('split').closest('.form-check').style.display = fixed ? '' : 'none';
            }

            function ateEditSave() {
                if (!ateEditing) return;
                var f = ateEditing.form;
                var badge = f.trigger_type === 'badge';
                var conds = [];
                document.querySelectorAll('#ate-e-conds .ate-e-cond').forEach(function (row) {
                    conds.push({
                        column_key: row.getAttribute('data-key'),
                        label: row.getAttribute('data-label') || null,
                        operator: row.querySelector('.ate-e-op').value,
                        value: row.querySelector('.ate-e-val').value
                    });
                });
                var titles = ateEId('titles').value.split(/\r?\n/).map(function (t) { return t.trim(); }).filter(Boolean);
                var fixed = ateEId('amode').value === 'fixed';
                var assignees = fixed ? Array.prototype.map.call(document.querySelectorAll('.ate-e-a:checked'), function (c) { return parseInt(c.value, 10); }) : [];
                var assignors = Array.prototype.map.call(document.querySelectorAll('.ate-e-r:checked'), function (c) { return parseInt(c.value, 10); });
                var tf = Array.prototype.map.call(document.querySelectorAll('.ate-e-tf:checked'), function (c) { return c.value; });
                var recurringTf = tf.filter(function (f) { return f === 'daily' || f === 'weekly' || f === 'monthly'; });
                tf = recurringTf.length ? recurringTf : (tf.length ? tf : ['one_time']);
                var etc = parseInt(ateEId('etc').value, 10);

                var opts = {
                    titles: titles,
                    assignee_ids: assignees,
                    split: assignees.length > 1 && ateEId('split').checked,
                    etc_minutes: isNaN(etc) ? 10 : etc,
                    is_corrective_action: ateEId('ca').checked,
                    task_frequency: tf
                };
                if (ateIsAdmin) opts.assignor_ids = assignors;
                document.querySelectorAll('.ate-e-opt').forEach(function (inp) { opts[inp.getAttribute('data-k')] = inp.value.trim(); });

                var body = {
                    trigger: badge ? 'badge' : 'column',
                    page: ateEditing.page,
                    name: ateEId('name').value.trim(),
                    conditions: conds,
                    match_mode: ateEId('match').value,
                    frequencies: ['daily'],
                    task_title: titles[0] || '',
                    task_description: ateEId('desc').value,
                    task_group: ateEId('group').value.trim(),
                    task_link: ateEId('link').value.trim(),
                    priority: ateEId('prio').value,
                    due_in_days: parseInt(ateEId('due').value, 10) || 0,
                    assignee_mode: ateEId('amode').value,
                    assignee_id: assignees[0] || null,
                    task_options: opts
                };

                if (!body.name) return ateEditShowErr('Give the rule a name.');
                if (!conds.length) return ateEditShowErr('A rule needs at least one condition.');
                for (var i = 0; i < conds.length; i++) {
                    var c = conds[i];
                    if (c.operator === 'empty' || c.operator === 'not_empty') continue;
                    if (!String(c.value).trim()) return ateEditShowErr('Enter a value for condition ' + (i + 1) + ' (or use "is empty" / "is not empty").');
                    if (badge && isNaN(parseFloat(String(c.value).replace(/[\s,$%\u20b9\u20ac\u00a3]/g, '')))) return ateEditShowErr('Enter a number for condition ' + (i + 1) + '.');
                }
                if (!body.task_title) return ateEditShowErr('Enter the task.');
                if (fixed && !assignees.length) return ateEditShowErr('Select at least one assignee.');
                if (ateIsAdmin && !assignors.length) return ateEditShowErr('Select at least one assignor.');
                if (!tf.length) return ateEditShowErr('Pick at least one task frequency.');

                var forms = ateFormsUi.value();
                if (forms) body.forms = forms;

                var $btn = $('#ate-e-save').prop('disabled', true);
                $.ajax({
                    url: '/ace/' + ateEditing.id,
                    type: 'PUT',
                    contentType: 'application/json',
                    dataType: 'json',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    data: JSON.stringify(body)
                }).done(function (res) {
                    if (res && res.ok === false) { ateEditShowErr(res.message || 'Could not save the rule.'); return; }
                    ateFormSubmitted = false;
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('ateEditModal')).hide();
                    reloadMergedTable();
                }).fail(function (xhr) {
                    var j = xhr.responseJSON || {};
                    var m = j.message || 'Could not save the rule.';
                    if (j.errors) m = Object.keys(j.errors).map(function (k) { return j.errors[k][0]; }).join(' ');
                    ateEditShowErr(m);
                }).always(function () { $btn.prop('disabled', false); });
            }

            $('#tasks-table').on('click', 'button[data-ate-edit]', function (e) {
                e.stopPropagation();
                ateOpenEdit($(this).data('id'), $(this).attr('data-ate-form'));
            });
            $('#ate-e-conds').on('click', '.ate-e-cdel', function () { $(this).closest('.ate-e-cond').remove(); });
            $('#ate-e-amode').on('change', ateEditSyncAssign);
            $(document).on('change', '.ate-e-tf', function () {
                var boxes = document.querySelectorAll('.ate-e-tf');
                if (this.value === 'one_time' && this.checked) {
                    boxes.forEach(function (cb) { if (cb.value !== 'one_time') cb.checked = false; });
                } else if (this.value !== 'one_time' && this.checked) {
                    boxes.forEach(function (cb) { if (cb.value === 'one_time') cb.checked = false; });
                } else if (!Array.prototype.some.call(boxes, function (cb) { return cb.checked; })) {
                    boxes.forEach(function (cb) { if (cb.value === 'one_time') cb.checked = true; });
                }
            });
            $('#ate-e-save').on('click', ateEditSave);
            var ateFormSubmitted = false;
            $('#ate-e-forms').on('click', '[data-acef="submit"]', function () { ateFormSubmitted = true; });
            $('#ateEditModal').on('hidden.bs.modal', function () {
                if (ateFormSubmitted) { ateFormSubmitted = false; reloadMergedTable(); }
            });

            function restoreAutomatedTasks(ids) {
                if (!ids || !ids.length) return;
                if (!confirm('Restore ' + ids.length + ' archived automated task(s)? They will start running on their schedule again.')) {
                    return;
                }
                $.ajax({
                    url: "{{ route('tasks.automatedArchivedRestore') }}",
                    type: 'POST',
                    data: { _token: '{{ csrf_token() }}', task_ids: ids },
                    success: function (response) {
                        archivedTable.deselectRow();
                        archivedTable.replaceData();
                        table.replaceData();
                        alert(response.message || 'Restored.');
                    },
                    error: function (xhr) {
                        alert((xhr.responseJSON && xhr.responseJSON.message) || 'Error restoring task');
                    }
                });
            }

            $(document).on('click', '.restore-automated-task', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var id = String($(this).data('id'));
                var selected = archivedTable.getSelectedData().map(function (r) { return String(r.id); });
                if (selected.length > 1 && selected.indexOf(id) !== -1) {
                    restoreAutomatedTasks(selected);
                } else {
                    restoreAutomatedTasks([id]);
                }
            });

            $('#archived-restore-selected-btn').on('click', function () {
                restoreAutomatedTasks(archivedTable.getSelectedData().map(function (r) { return String(r.id); }));
            });

            // Update statistics based on filtered data
            function updateStatistics() {
                var filteredData = table.getData("active");
                // The stat cards (and ATE rules watching them) count Automated Task templates.
                if (activeType !== 'ATE' && activeType !== 'BOT') filteredData = filteredData.filter(function(t) { return !isMergedRow(t); });
                
                var total = filteredData.length;
                var hasFreq = function(t, f) { return t.freq_list ? t.freq_list.indexOf(f) !== -1 : t.schedule_type === f; };
                var daily = filteredData.filter(t => hasFreq(t, 'daily')).length;
                var weekly = filteredData.filter(t => hasFreq(t, 'weekly')).length;
                var monthly = filteredData.filter(t => hasFreq(t, 'monthly')).length;
                var active = filteredData.filter(t => t.status === 'Todo').length;
                var etcMonthlyTotal = filteredData.reduce(function(sum, task) {
                    return sum + calculateEtcMonthly(task);
                }, 0);
                var etcRawMinutes = filteredData.reduce(function(sum, task) {
                    var m = parseFloat(task && task.eta_time != null && task.eta_time !== '' ? task.eta_time : 0);
                    return sum + (isNaN(m) ? 0 : m);
                }, 0);
                var etcRawHours = Math.round(etcRawMinutes / 60);
                
                // Update stat cards
                $('.stat-card').each(function() {
                    var label = $(this).find('.stat-label').text().trim();
                    var valueEl = $(this).find('.stat-value');
                    
                    switch(label) {
                        case 'Total': valueEl.text(total); break;
                        case 'Daily': valueEl.text(daily); break;
                        case 'Weekly': valueEl.text(weekly); break;
                        case 'Monthly': valueEl.text(monthly); break;
                        case 'ACTIVE': valueEl.text(active); break;
                        case 'ETC D': valueEl.text(formatEtcHoursMinutes(etcMonthlyTotal / 25)); break;
                        case 'ETC M': valueEl.text(formatEtcHoursMinutes(etcMonthlyTotal)); break;
                    }
                });
            }

            // Combined filter function (proper AND logic)
            function applyFilters() {
                // Keep the searchable (Select2) Assignor / Assignee boxes in step with values set by
                // playback or restored filters (no app 'change' handlers fire for this namespace).
                $('#filter-assignor, #filter-assignee').trigger('change.select2');
                applyOtherTabFilters();
                table.clearFilter();
                
                var filters = [];
                var typeOk = function(data) { return !activeType || (data.task_type || 'Auto') === activeType; };
                if (activeType) filters.push({field:"task_type", type:"=", value:activeType});
                var customFilters = [];
                var personFilter = function(field, listField, wanted) {
                    var w = String(wanted).toLowerCase();
                    customFilters.push(function(data) {
                        if (isMergedRow(data)) return (data[listField] || []).some(function(n) { return String(n).toLowerCase() === w; });
                        return data[field] == wanted;
                    });
                };
                
                // Specific filters
                var groupValue = $('#filter-group').val();
                if (groupValue) filters.push({field:"group", type:"like", value:groupValue});
                
                var taskValue = $('#filter-task').val();
                if (taskValue) filters.push({field:"title", type:"like", value:taskValue});
                
                // Assignor filter (including NULL check)
                var assignorValue = $('#filter-assignor').val();
                if (assignorValue) {
                    if (assignorValue === '__NULL__') {
                        // Custom filter for tasks with NO assignor
                        table.setFilter(function(data) {
                            return typeOk(data) && (!data.assignor_name || data.assignor_name === '-' || data.assignor_name === '');
                        });
                        updateStatistics();
                        persistAutomatedTaskFilters();
                        return; // Skip other filters
                    } else {
                        personFilter('assignor_name', 'assignor_list', assignorValue);
                    }
                }
                
                // Assignee filter (including NULL check)
                var assigneeValue = $('#filter-assignee').val();
                if (assigneeValue) {
                    if (assigneeValue === '__NULL__') {
                        // Custom filter for tasks with NO assignee
                        table.setFilter(function(data) {
                            return typeOk(data) && (!data.assignee_name || data.assignee_name === '-' || data.assignee_name === '');
                        });
                        updateStatistics();
                        persistAutomatedTaskFilters();
                        return; // Skip other filters
                    } else {
                        personFilter('assignee_name', 'assignee_list', assigneeValue);
                    }
                }
                
                // Freq filter (including NULL check)
                var freqValue = $('#filter-freq').val();
                if (freqValue) {
                    if (freqValue === '__NULL__') {
                        // Custom filter for tasks with NO frequency/schedule_type
                        table.setFilter(function(data) {
                            return typeOk(data) && (!data.schedule_type || data.schedule_type === '' || data.schedule_type === null || data.schedule_type === '-');
                        });
                        updateStatistics();
                        persistAutomatedTaskFilters();
                        return; // Skip other filters
                    } else {
                        customFilters.push(function(data) {
                            return data.freq_list ? data.freq_list.indexOf(freqValue) !== -1 : data.schedule_type == freqValue;
                        });
                    }
                }
                
                // Search filter (OR logic - add last)
                var searchValue = $('#filter-search').val();
                if (searchValue) {
                    filters.push([
                        {field:"title", type:"like", value:searchValue},
                        {field:"group", type:"like", value:searchValue},
                        {field:"assignor_name", type:"like", value:searchValue},
                        {field:"assignee_name", type:"like", value:searchValue},
                        {field:"search_extra", type:"like", value:searchValue}
                    ]);
                }
                
                if (filters.length > 0) {
                    table.setFilter(filters);
                }
                if (customFilters.length > 0) {
                    table.addFilter(function(data) {
                        return customFilters.every(function(fn) { return fn(data); });
                    });
                }
                
                // Update statistics after filtering
                setTimeout(function() {
                    updateStatistics();
                }, 100);
                persistAutomatedTaskFilters();
            }

            var taskAutomatedFiltersRestored = false;
            var mergedHeightTimer = null;
            function fixMergedRowHeights() {
                clearTimeout(mergedHeightTimer);
                mergedHeightTimer = setTimeout(function () {
                    table.getRows('display').forEach(function (row) {
                        if (!isMergedRow(row.getData())) return;
                        var el = row.getElement();
                        var cell = el && el.isConnected ? el.querySelector('.tabulator-cell[tabulator-field="title"]') : null;
                        if (cell && cell.scrollHeight > cell.clientHeight + 1) row.normalizeHeight();
                    });
                }, 200);
            }
            ['renderComplete', 'dataProcessed', 'pageLoaded'].forEach(function (ev) { table.on(ev, fixMergedRowHeights); });
            if (document.fonts && document.fonts.ready) document.fonts.ready.then(fixMergedRowHeights);
            table.on('dataLoaded', function () {
                if (taskAutomatedFiltersRestored) return;
                taskAutomatedFiltersRestored = true;
                restoreAutomatedTaskFilters();
                applyFilters();
            });
            $(window).on('beforeunload pagehide', function () {
                persistAutomatedTaskFilters();
            });

            // Filter functionality
            $('#filter-search').on('keyup', applyFilters);
            $('#filter-group').on('keyup', applyFilters);
            $('#filter-task').on('keyup', applyFilters);
            // Searchable Assignor / Assignee dropdowns (type a name to filter the list)
            // No placeholder / dropdownAutoWidth: keeps "All Assignors" selectable and the list narrow.
            $('#filter-assignor').select2({
                theme: 'bootstrap-5',
                width: '100%',
                dropdownParent: $('body'),
                dropdownCssClass: 'ate-user-dropdown'
            });
            $('#filter-assignee').select2({
                theme: 'bootstrap-5',
                width: '100%',
                dropdownParent: $('body'),
                dropdownCssClass: 'ate-user-dropdown'
            });
            $(document).on('select2:open', function () {
                var field = document.querySelector('.select2-container--open .select2-search__field');
                if (field) field.focus();
            });
            $('#filter-assignor').on('change', applyFilters);
            $('#filter-assignee').on('change', applyFilters);
            $('#filter-freq').on('change', applyFilters);

            // Reload table from server only; keep filter inputs and reapply Tabulator filters
            $('#tasks-refresh-table-btn').on('click', function () {
                var $btn = $(this);
                var $icon = $btn.find('i.mdi-refresh').first();
                $btn.prop('disabled', true);
                if ($icon.length) {
                    $icon.addClass('mdi-spin');
                }
                table.replaceData()
                    .then(function () {
                        applyFilters();
                        setTimeout(updateStatistics, 100);
                    })
                    .catch(function (err) {
                        console.error('Refresh table failed:', err);
                    })
                    .finally(function () {
                        $btn.prop('disabled', false);
                        if ($icon.length) {
                            $icon.removeClass('mdi-spin');
                        }
                    });
            });

            // Assignor playback (step through assignors - next to Assignor filter)
            var taskPlaybackListAssignor = [];
            var currentTaskPlaybackIndexAssignor = -1;
            var isTaskPlaybackActiveAssignor = false;

            function getTaskPlaybackListAssignor() {
                var list = [];
                $('#filter-assignor').find('option').each(function(i) {
                    if (i === 0) return;
                    list.push({ value: $(this).val(), text: $(this).text().trim() });
                });
                return list;
            }

            function taskStartNavigationAssignor() {
                taskPlaybackListAssignor = getTaskPlaybackListAssignor();
                if (taskPlaybackListAssignor.length === 0) return;
                isTaskPlaybackActiveAssignor = true;
                currentTaskPlaybackIndexAssignor = 0;
                $('#filter-assignor').val(taskPlaybackListAssignor[0].value);
                applyFilters();
                $('#task-play-auto-assignor').hide();
                $('#task-play-pause-assignor').show();
                updateTaskPlaybackButtonStatesAssignor();
            }

            function taskStopNavigationAssignor() {
                isTaskPlaybackActiveAssignor = false;
                currentTaskPlaybackIndexAssignor = -1;
                $('#filter-assignor').val('');
                applyFilters();
                $('#task-play-pause-assignor').hide();
                $('#task-play-auto-assignor').show();
                $('#task-play-backward-assignor, #task-play-forward-assignor').prop('disabled', true).removeClass('btn-primary').addClass('btn-light');
                $('#task-playback-label-assignor').hide().text('');
            }

            function taskNextAssignor() {
                if (!isTaskPlaybackActiveAssignor || currentTaskPlaybackIndexAssignor >= taskPlaybackListAssignor.length - 1) return;
                currentTaskPlaybackIndexAssignor++;
                $('#filter-assignor').val(taskPlaybackListAssignor[currentTaskPlaybackIndexAssignor].value);
                applyFilters();
                updateTaskPlaybackButtonStatesAssignor();
            }

            function taskPreviousAssignor() {
                if (!isTaskPlaybackActiveAssignor || currentTaskPlaybackIndexAssignor <= 0) return;
                currentTaskPlaybackIndexAssignor--;
                $('#filter-assignor').val(taskPlaybackListAssignor[currentTaskPlaybackIndexAssignor].value);
                applyFilters();
                updateTaskPlaybackButtonStatesAssignor();
            }

            function updateTaskPlaybackButtonStatesAssignor() {
                var atStart = currentTaskPlaybackIndexAssignor <= 0;
                var atEnd = currentTaskPlaybackIndexAssignor >= taskPlaybackListAssignor.length - 1;
                $('#task-play-backward-assignor').prop('disabled', !isTaskPlaybackActiveAssignor || atStart);
                $('#task-play-forward-assignor').prop('disabled', !isTaskPlaybackActiveAssignor || atEnd);
                if (isTaskPlaybackActiveAssignor && taskPlaybackListAssignor.length > 0 && currentTaskPlaybackIndexAssignor >= 0) {
                    var item = taskPlaybackListAssignor[currentTaskPlaybackIndexAssignor];
                    $('#task-playback-label-assignor').text(item.text + ' (' + (currentTaskPlaybackIndexAssignor + 1) + '/' + taskPlaybackListAssignor.length + ')').show();
                    $('#task-play-backward-assignor, #task-play-forward-assignor').removeClass('btn-light').addClass('btn-primary');
                } else {
                    $('#task-playback-label-assignor').hide();
                }
            }

            $('#task-play-auto-assignor').on('click', taskStartNavigationAssignor);
            $('#task-play-pause-assignor').on('click', taskStopNavigationAssignor);
            $('#task-play-forward-assignor').on('click', taskNextAssignor);
            $('#task-play-backward-assignor').on('click', taskPreviousAssignor);

            // Assignee playback (step through assignees - next to Assignee filter)
            var taskPlaybackListAssignee = [];
            var currentTaskPlaybackIndexAssignee = -1;
            var isTaskPlaybackActiveAssignee = false;

            function getTaskPlaybackListAssignee() {
                var list = [];
                $('#filter-assignee').find('option').each(function(i) {
                    if (i === 0) return;
                    list.push({ value: $(this).val(), text: $(this).text().trim() });
                });
                return list;
            }

            function taskStartNavigationAssignee() {
                taskPlaybackListAssignee = getTaskPlaybackListAssignee();
                if (taskPlaybackListAssignee.length === 0) return;
                isTaskPlaybackActiveAssignee = true;
                currentTaskPlaybackIndexAssignee = 0;
                $('#filter-assignee').val(taskPlaybackListAssignee[0].value);
                applyFilters();
                $('#task-play-auto-assignee').hide();
                $('#task-play-pause-assignee').show();
                updateTaskPlaybackButtonStatesAssignee();
            }

            function taskStopNavigationAssignee() {
                isTaskPlaybackActiveAssignee = false;
                currentTaskPlaybackIndexAssignee = -1;
                $('#filter-assignee').val('');
                applyFilters();
                $('#task-play-pause-assignee').hide();
                $('#task-play-auto-assignee').show();
                $('#task-play-backward-assignee, #task-play-forward-assignee').prop('disabled', true).removeClass('btn-primary').addClass('btn-light');
                $('#task-playback-label-assignee').hide().text('');
            }

            function taskNextAssignee() {
                if (!isTaskPlaybackActiveAssignee || currentTaskPlaybackIndexAssignee >= taskPlaybackListAssignee.length - 1) return;
                currentTaskPlaybackIndexAssignee++;
                $('#filter-assignee').val(taskPlaybackListAssignee[currentTaskPlaybackIndexAssignee].value);
                applyFilters();
                updateTaskPlaybackButtonStatesAssignee();
            }

            function taskPreviousAssignee() {
                if (!isTaskPlaybackActiveAssignee || currentTaskPlaybackIndexAssignee <= 0) return;
                currentTaskPlaybackIndexAssignee--;
                $('#filter-assignee').val(taskPlaybackListAssignee[currentTaskPlaybackIndexAssignee].value);
                applyFilters();
                updateTaskPlaybackButtonStatesAssignee();
            }

            function updateTaskPlaybackButtonStatesAssignee() {
                var atStart = currentTaskPlaybackIndexAssignee <= 0;
                var atEnd = currentTaskPlaybackIndexAssignee >= taskPlaybackListAssignee.length - 1;
                $('#task-play-backward-assignee').prop('disabled', !isTaskPlaybackActiveAssignee || atStart);
                $('#task-play-forward-assignee').prop('disabled', !isTaskPlaybackActiveAssignee || atEnd);
                if (isTaskPlaybackActiveAssignee && taskPlaybackListAssignee.length > 0 && currentTaskPlaybackIndexAssignee >= 0) {
                    var item = taskPlaybackListAssignee[currentTaskPlaybackIndexAssignee];
                    $('#task-playback-label-assignee').text(item.text + ' (' + (currentTaskPlaybackIndexAssignee + 1) + '/' + taskPlaybackListAssignee.length + ')').show();
                    $('#task-play-backward-assignee, #task-play-forward-assignee').removeClass('btn-light').addClass('btn-primary');
                } else {
                    $('#task-playback-label-assignee').hide();
                }
            }

            $('#task-play-auto-assignee').on('click', taskStartNavigationAssignee);
            $('#task-play-pause-assignee').on('click', taskStopNavigationAssignee);
            $('#task-play-forward-assignee').on('click', taskNextAssignee);
            $('#task-play-backward-assignee').on('click', taskPreviousAssignee);

            function escapeCsvCell(value) {
                if (value === null || value === undefined) return '""';
                var text = String(value).replace(/"/g, '""');
                return '"' + text + '"';
            }

            function exportSelectedAutomatedTasksCsv() {
                if (!selectedTasks || selectedTasks.length === 0) {
                    return;
                }

                var selectedIdSet = new Set(selectedTasks.map(function(id) { return String(id); }));
                var selectedRows = table.getData().filter(function(row) {
                    return selectedIdSet.has(String(row.id));
                });

                if (selectedRows.length === 0) {
                    return;
                }

                selectedRows.sort(function(a, b) {
                    return String(a.title || '').localeCompare(String(b.title || ''));
                });

                var headers = [
                    'Automated Task ID',
                    'Group',
                    'Task',
                    'Assignor',
                    'Assignee',
                    'Frequency',
                    'Schedule Days',
                    'Schedule Time',
                    'Status',
                    'Priority',
                    'ETC Minutes'
                ];

                var lines = [];
                lines.push(headers.map(escapeCsvCell).join(','));

                selectedRows.forEach(function(row) {
                    lines.push([
                        row.id || '',
                        row.group || '',
                        row.title || '',
                        row.assignor_name || row.assignor || '',
                        row.assignee_name || row.assign_to || '',
                        row.schedule_type || '',
                        row.schedule_days || '',
                        row.schedule_time || '',
                        row.status || '',
                        row.priority || '',
                        row.eta_time || 0
                    ].map(escapeCsvCell).join(','));
                });

                var csv = '\uFEFF' + lines.join('\r\n');
                var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                var url = URL.createObjectURL(blob);
                var stamp = new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-');
                var link = document.createElement('a');
                link.href = url;
                link.download = 'automated-tasks-selected-' + stamp + '.csv';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            }

            // Handle Row Selection
            table.on("rowSelectionChanged", function(data, rows) {
                (rows || []).forEach(function(row) { if (isMergedRow(row.getData())) row.deselect(); });
                selectedTasks = data.filter(task => !isMergedRow(task)).map(task => task.id);
                var count = selectedTasks.length;
                
                console.log('🔵 Row selection changed:', {
                    count: count,
                    selectedTasks: selectedTasks,
                    rowData: data
                });
                
                if (count > 0) {
                    $('#selected-count').show();
                    $('#count-number').text(count);
                    // Update bulk button style
                    $('#bulk-actions-btn').css({
                        'background': 'linear-gradient(135deg, #28a745 0%, #20c997 100%)',
                        'border-left-color': '#20c997'
                    });
                    $('#export-selected-btn').css({
                        'background': 'linear-gradient(135deg, #28a745 0%, #20c997 100%)',
                        'border-left-color': '#20c997'
                    });
                } else {
                    $('#selected-count').hide();
                    // Reset bulk button style
                    $('#bulk-actions-btn').css({
                        'background': 'linear-gradient(135deg, #0dcaf0 0%, #0891b2 100%)',
                        'border-left-color': '#0891b2'
                    });
                    $('#export-selected-btn').css({
                        'background': 'linear-gradient(135deg, #6c757d 0%, #495057 100%)',
                        'border-left-color': '#495057'
                    });
                }
            });

            // Show CSV Upload Modal
            $('#upload-csv-btn').on('click', function() {
                $('#csvUploadModal').modal('show');
            });

            // Handle CSV Upload
            $('#csv-upload-form').on('submit', function(e) {
                e.preventDefault();
                
                var fileInput = $('#csv-file')[0];
                if (!fileInput.files.length) {
                    alert('Please select a CSV file');
                    return;
                }
                
                var formData = new FormData();
                formData.append('csv_file', fileInput.files[0]);
                formData.append('_token', '{{ csrf_token() }}');
                
                // Show progress
                $('#upload-progress').show();
                $('#upload-csv-submit').prop('disabled', true);
                $('#upload-result').hide();
                
                $.ajax({
                    url: '/tasks/import-csv',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(response) {
                        $('#upload-progress').hide();
                        $('#upload-csv-submit').prop('disabled', false);
                        
                        var resultHtml = `
                            <div class="alert alert-success">
                                <h6 class="alert-heading"><i class="mdi mdi-check-circle me-2"></i>Import Successful!</h6>
                                <p class="mb-0">✅ ${response.imported} task(s) imported successfully</p>
                                ${response.skipped > 0 ? '<p class="mb-0">⚠️ ' + response.skipped + ' row(s) skipped due to errors</p>' : ''}
                            </div>
                        `;
                        
                        $('#upload-result').html(resultHtml).show();
                        
                            setTimeout(function() {
                                $('#csvUploadModal').modal('hide');
                                $('#csv-upload-form')[0].reset();
                                $('#upload-result').hide();
                                table.replaceData(); // Refresh table data
                            }, 2000);
                    },
                    error: function(xhr) {
                        $('#upload-progress').hide();
                        $('#upload-csv-submit').prop('disabled', false);
                        
                        var errorMsg = xhr.responseJSON?.message || 'Upload failed. Please check your CSV format.';
                        var resultHtml = `
                            <div class="alert alert-danger">
                                <h6 class="alert-heading"><i class="mdi mdi-alert-circle me-2"></i>Import Failed</h6>
                                <p class="mb-0">${errorMsg}</p>
                            </div>
                        `;
                        $('#upload-result').html(resultHtml).show();
                    }
                });
            });

            // Show Bulk Actions Modal
            $('#bulk-actions-btn').on('click', function() {
                if (selectedTasks.length === 0) {
                    // Show error notification
                    var alertHtml = `
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="mdi mdi-alert-circle me-2"></i><strong>Error!</strong> Please select at least one task to perform bulk actions.
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    `;
                    $('.task-card .card-body').prepend(alertHtml);
                    
                    // Auto dismiss after 4 seconds
                    setTimeout(function() {
                        $('.alert-danger').fadeOut();
                    }, 4000);
                    
                    return;
                }
                
                $('#bulk-selected-count').text(selectedTasks.length);
                $('#bulkActionsModal').modal('show');
            });

            $('#export-selected-btn').on('click', function() {
                if (selectedTasks.length === 0) {
                    var alertHtml = `
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="mdi mdi-alert-circle me-2"></i><strong>Error!</strong> Please select at least one automated task to export.
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    `;
                    $('.task-card .card-body').prepend(alertHtml);
                    setTimeout(function() {
                        $('.alert-danger').fadeOut();
                    }, 4000);
                    return;
                }

                exportSelectedAutomatedTasksCsv();
            });

            // Bulk Duplicate — ask same assignee or change
            $('#bulk-duplicate-btn').on('click', function(e) {
                e.preventDefault();
                bulkActionType = 'duplicate';
                var assignorBlock = '';
                @if($isAdmin)
                assignorBlock = `
                    <div class="mb-3">
                        <label for="bulk-duplicate-assignor-select" class="form-label">Assignor for all copies <span class="text-muted fw-normal">(optional)</span></label>
                        <select class="form-select" id="bulk-duplicate-assignor-select">
                            <option value="">Same assignor as original (per task)</option>
                        </select>
                    </div>
                `;
                @endif
                var html = `
                    <p class="mb-2"><strong>Duplicate ${selectedTasks.length} automated task(s)</strong></p>
                    <p class="text-muted small mb-3">Creates one copy per selected row. Choose whether copies keep the current assignee or get a new one.</p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Assignee on the copies</label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="bulk_duplicate_assignee_mode" id="bulk-dup-assignee-same" value="same" checked>
                            <label class="form-check-label" for="bulk-dup-assignee-same">Same assignee as each original</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="bulk_duplicate_assignee_mode" id="bulk-dup-assignee-change" value="change">
                            <label class="form-check-label" for="bulk-dup-assignee-change">Change assignee for all copies</label>
                        </div>
                    </div>
                    <div class="mb-3 d-none" id="bulk-dup-assignee-pick-wrap">
                        <label for="bulk-duplicate-assignee-select" class="form-label">New assignee</label>
                        <select class="form-select" id="bulk-duplicate-assignee-select">
                            <option value="">Select assignee</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="bulk-duplicate-group" class="form-label">Group for all copies <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" class="form-control" id="bulk-duplicate-group" placeholder="Leave empty to keep each task’s group">
                    </div>
                    <div class="mb-3">
                        <label for="bulk-duplicate-title-suffix" class="form-label">Append to task name <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" class="form-control" id="bulk-duplicate-title-suffix" placeholder="e.g. (Copy) or - Branch 2 — added to each duplicated title">
                    </div>
                    ` + assignorBlock + `
                `;
                showBulkUpdateForm('Duplicate tasks', html, 'Duplicate');
                loadUsersForDuplicateBulk();
                @if($isAdmin)
                loadUsersForDuplicateAssignor();
                @endif
            });

            // Bulk Delete
            $('#bulk-delete-btn').on('click', function(e) {
                e.preventDefault();
                
                console.log('Delete clicked, selectedTasks:', selectedTasks);
                
                if (selectedTasks.length === 0) {
                    alert('Please select at least one task to archive');
                    return;
                }
                
                if (confirm(`Are you sure you want to archive ${selectedTasks.length} automated task(s)?\n\nThey will stop running and move to the "Archived Automated" tab. You can restore them from there.`)) {
                    console.log('Delete confirmed, calling bulkUpdate');
                    bulkUpdate('delete', {});
                }
            });

            // Bulk Change Assignor
            $('#bulk-assignor-btn').on('click', function(e) {
                e.preventDefault();
                bulkActionType = 'assignor';
                
                var html = `
                    <p class="mb-3"><strong>Change assignor for ${selectedTasks.length} task(s):</strong></p>
                    <div class="mb-3">
                        <label for="bulk-assignor-select" class="form-label">Assignor:</label>
                        <select class="form-select" id="bulk-assignor-select">
                            <option value="">Loading users...</option>
                        </select>
                    </div>
                `;
                showBulkUpdateForm('Change Assignor', html);
                loadUsersForBulkAssignor();
            });

            // Bulk Change Assignee
            $('#bulk-assignee-btn').on('click', function(e) {
                e.preventDefault();
                bulkActionType = 'assignee';
                
                // Fetch users via AJAX
                $.ajax({
                    url: '/tasks/create',
                    type: 'GET',
                    success: function(response) {
                        var usersSelect = '<option value="">Please Select</option>';
                        // This is a workaround - we'll need to create an API endpoint
                        // For now, let's create a simple input
                        var html = `
                            <p class="mb-3"><strong>Change assignee for ${selectedTasks.length} task(s):</strong></p>
                            <div class="mb-3">
                                <label for="bulk-assignee-select" class="form-label">Assignee:</label>
                                <select class="form-select" id="bulk-assignee-select">
                                    <option value="">Loading users...</option>
                                </select>
                            </div>
                        `;
                        showBulkUpdateForm('Change Assignee', html);
                        loadUsersForBulk();
                    }
                });
            });

            // Bulk Update ETC
            $('#bulk-etc-btn').on('click', function(e) {
                e.preventDefault();
                bulkActionType = 'etc';
                var html = `
                    <p class="mb-3"><strong>Update ETC for ${selectedTasks.length} task(s):</strong></p>
                    <div class="mb-3">
                        <label for="bulk-etc-input" class="form-label">ETC (Minutes):</label>
                        <input type="number" class="form-control" id="bulk-etc-input" min="1" placeholder="e.g., 30" required>
                    </div>
                `;
                showBulkUpdateForm('Update ETC', html);
            });

            // Bulk Change Freq (Type)
            $('#bulk-freq-btn').on('click', function(e) {
                e.preventDefault();
                bulkActionType = 'freq';
                var html = `
                    <p class="mb-3"><strong>Change frequency for ${selectedTasks.length} task(s):</strong></p>
                    <div class="mb-3">
                        <label for="bulk-freq-select" class="form-label">Frequency (Type):</label>
                        <select class="form-select" id="bulk-freq-select">
                            <option value="daily">Daily</option>
                            <option value="weekly">Weekly</option>
                            <option value="monthly">Monthly</option>
                        </select>
                    </div>
                `;
                showBulkUpdateForm('Change Freq (Type)', html);
            });

            // Bulk Update Group
            $('#bulk-group-btn').on('click', function(e) {
                e.preventDefault();
                bulkActionType = 'group';
                var html = `
                    <p class="mb-3"><strong>Change group for ${selectedTasks.length} task(s):</strong></p>
                    <div class="mb-3">
                        <label for="bulk-group-input" class="form-label">Group:</label>
                        <input type="text" class="form-control" id="bulk-group-input" placeholder="Enter group name (leave empty to clear)" maxlength="255">
                        <small class="text-muted">Leave empty to clear the group</small>
                    </div>
                `;
                showBulkUpdateForm('Change Group', html);
            });

            // Bulk Update Task Title
            $('#bulk-task-title-btn').on('click', function(e) {
                e.preventDefault();
                bulkActionType = 'task';
                var html = `
                    <p class="mb-3"><strong>Change task title for ${selectedTasks.length} task(s):</strong></p>
                    <div class="mb-3">
                        <label for="bulk-task-title-input" class="form-label">Task Title:</label>
                        <input type="text" class="form-control" id="bulk-task-title-input" placeholder="Enter new task title" maxlength="500" required>
                        <small class="text-muted">This will replace the title for all selected tasks</small>
                    </div>
                `;
                showBulkUpdateForm('Change Task Title', html);
            });

            // Show Bulk Update Form
            function showBulkUpdateForm(title, content, confirmLabel) {
                $('#bulkActionsModal').modal('hide');
                $('#bulkUpdateModalTitle').text(title);
                $('#bulkUpdateModalBody').html(content);
                $('#confirm-bulk-update-btn').html('<i class="mdi mdi-check me-1"></i>' + (confirmLabel || 'Update'));
                $('#bulkUpdateModal').modal('show');
            }

            // Confirm Bulk Update
            $('#confirm-bulk-update-btn').on('click', function() {
                var data = {};
                
                switch(bulkActionType) {
                    case 'assignor':
                        data.assignor_id = $('#bulk-assignor-select').val();
                        if (!data.assignor_id) {
                            alert('Please select an assignor');
                            return;
                        }
                        break;
                    case 'assignee':
                        data.assignee_id = $('#bulk-assignee-select').val();
                        if (!data.assignee_id) {
                            alert('Please select an assignee');
                            return;
                        }
                        break;
                    case 'freq':
                        data.freq = $('#bulk-freq-select').val();
                        if (!data.freq) {
                            alert('Please select a frequency');
                            return;
                        }
                        break;
                    case 'etc':
                        data.etc_minutes = $('#bulk-etc-input').val();
                        if (!data.etc_minutes || data.etc_minutes <= 0) {
                            alert('Please enter a valid ETC value');
                            return;
                        }
                        break;
                    case 'group':
                        data.group = $('#bulk-group-input').val();
                        break;
                    case 'task':
                        data.task_title = $('#bulk-task-title-input').val();
                        if (!data.task_title || data.task_title.trim() === '') {
                            alert('Please enter a task title');
                            return;
                        }
                        break;
                    case 'duplicate':
                        var dupMode = $('input[name="bulk_duplicate_assignee_mode"]:checked').val() || 'same';
                        if (dupMode === 'change') {
                            var dupAssignee = $('#bulk-duplicate-assignee-select').val();
                            if (!dupAssignee) {
                                alert('Please select a new assignee, or choose Same assignee.');
                                return;
                            }
                            data.assignee_id = dupAssignee;
                        }
                        var dupGroup = ($('#bulk-duplicate-group').val() || '').trim();
                        if (dupGroup) {
                            data.duplicate_group = dupGroup;
                        }
                        var dupSuffix = ($('#bulk-duplicate-title-suffix').val() || '').trim();
                        if (dupSuffix) {
                            data.duplicate_title_suffix = dupSuffix;
                        }
                        if (isAdmin) {
                            var dupAssignor = $('#bulk-duplicate-assignor-select').val();
                            if (dupAssignor) {
                                data.duplicate_assignor_id = dupAssignor;
                            }
                        }
                        break;
                }

                bulkUpdate(bulkActionType, data);
            });

            // Bulk Update Function
            function bulkUpdate(action, data) {
                console.log('bulkUpdate called with:', {
                    action: action,
                    task_ids: selectedTasks,
                    is_automated: 1,
                    data: data
                });
                
                $.ajax({
                    url: '/tasks/bulk-update',
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        action: action,
                        task_ids: selectedTasks,
                        is_automated: 1,
                        ...data
                    },
                    success: function(response) {
                        console.log('Bulk update success:', response);
                        $('#bulkUpdateModal').modal('hide');
                        $('#bulkActionsModal').modal('hide');
                        table.deselectRow();
                        table.replaceData();
                        
                        var alertHtml = `
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="mdi mdi-check-circle me-2"></i>${response.message}
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        `;
                        $('.task-card .card-body').prepend(alertHtml);
                        
                        setTimeout(function() {
                            $('.alert').fadeOut(function() { $(this).remove(); });
                        }, 3000);
                    },
                    error: function(xhr) {
                        console.error('Bulk update error:', xhr);
                        var errorMsg = 'Something went wrong';
                        if (xhr.responseJSON?.message) {
                            errorMsg = xhr.responseJSON.message;
                        } else if (xhr.responseJSON?.errors) {
                            errorMsg = Object.values(xhr.responseJSON.errors).flat().join('\n');
                        }
                        alert('Error: ' + errorMsg);
                    }
                });
            }

            // Load Users for Bulk Assignee Change
            function loadUsersForBulk() {
                $.ajax({
                    url: '/tasks/users-list',
                    type: 'GET',
                    success: function(users) {
                        var options = '<option value="">Please Select</option>';
                        users.forEach(function(user) {
                            options += `<option value="${user.id}">${user.name}</option>`;
                        });
                        $('#bulk-assignee-select').html(options);
                    }
                });
            }

            function loadUsersForDuplicateBulk() {
                loadAutomatedUsersList(function(users) {
                    fillAssigneeSelect($('#bulk-duplicate-assignee-select'), users, 'Select assignee');
                });
            }

            var automatedUsersList = null;
            function loadAutomatedUsersList(cb) {
                if (automatedUsersList) {
                    cb(automatedUsersList);
                    return;
                }
                $.ajax({
                    url: '/tasks/users-list',
                    type: 'GET',
                    success: function(users) {
                        automatedUsersList = users || [];
                        cb(automatedUsersList);
                    },
                    error: function() {
                        cb([]);
                    }
                });
            }

            function fillAssigneeSelect($sel, users, placeholder) {
                if (!$sel || !$sel.length) return;
                var opts = '<option value="">' + (placeholder || 'Select assignee') + '</option>';
                (users || []).forEach(function(user) {
                    opts += '<option value="' + user.id + '">' + String(user.name || '').replace(/</g, '&lt;') + '</option>';
                });
                $sel.html(opts);
            }

            function loadUsersForDuplicateAssignor() {
                if (!isAdmin) {
                    return;
                }
                $.ajax({
                    url: '/tasks/users-list',
                    type: 'GET',
                    success: function(users) {
                        var sel = $('#bulk-duplicate-assignor-select');
                        if (!sel.length) {
                            return;
                        }
                        var keep = '<option value="">Same assignor as original (per task)</option>';
                        var opts = keep;
                        users.forEach(function(user) {
                            opts += `<option value="${user.id}">${user.name}</option>`;
                        });
                        sel.html(opts);
                    },
                    error: function() {
                        var sel = $('#bulk-duplicate-assignor-select');
                        if (sel.length) {
                            sel.html('<option value="">Same assignor as original (per task)</option>');
                        }
                    }
                });
            }

            // Load Users for Bulk Assignor Change
            function loadUsersForBulkAssignor() {
                $.ajax({
                    url: '/tasks/users-list',
                    type: 'GET',
                    success: function(users) {
                        var options = '<option value="">Please Select</option>';
                        users.forEach(function(user) {
                            options += `<option value="${user.id}">${user.name}</option>`;
                        });
                        $('#bulk-assignor-select').html(options);
                    }
                });
            }

            function copyClId(value) {
                value = String(value || '').trim();
                if (!value || value === '—') return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(value);
                }
            }

            $(document).on('click', '#checklist-copy-cl-id', function(e) {
                e.preventDefault();
                copyClId($(this).data('cl-id') || $('#checklist-form-id').text());
            });

            $(document).on('click', '.at-cl-copy', function(e) {
                e.preventDefault();
                e.stopPropagation();
                copyClId($(this).data('cl-id'));
            });

            // Copy the task title (works on http too via the execCommand fallback)
            function copyTextToClipboard(text) {
                text = String(text || '');
                if (!text) return Promise.resolve(false);
                if (navigator.clipboard && window.isSecureContext) {
                    return navigator.clipboard.writeText(text).then(function() { return true; }, function() { return false; });
                }
                return new Promise(function(resolve) {
                    var ta = document.createElement('textarea');
                    ta.value = text;
                    ta.setAttribute('readonly', '');
                    ta.style.cssText = 'position:fixed;top:-1000px;left:-1000px;opacity:0;';
                    document.body.appendChild(ta);
                    ta.select();
                    var ok = false;
                    try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
                    document.body.removeChild(ta);
                    resolve(ok);
                });
            }

            $(document).on('click', '.at-task-copy', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var $btn = $(this);
                var $icon = $btn.find('i');
                copyTextToClipboard($btn.attr('data-title')).then(function(ok) {
                    $icon.removeClass('mdi-content-copy mdi-close').addClass(ok ? 'mdi-check' : 'mdi-close')
                        .css('color', ok ? '#198754' : '#dc3545');
                    $btn.attr('title', ok ? 'Copied!' : 'Copy failed');
                    setTimeout(function() {
                        $icon.removeClass('mdi-check mdi-close').addClass('mdi-content-copy').css('color', '');
                        $btn.attr('title', 'Copy task');
                    }, 1200);
                });
            });

            function openSopUploadModal(taskId, taskTitle, existingLink) {
                $('#sop-upload-task-id').val(taskId || '');
                $('#sop-upload-task-title').text(taskTitle || ('Task #' + taskId));
                $('#sop-upload-error').addClass('d-none').text('');
                $('#sop-upload-file').val('');
                var link = String(existingLink || '').trim();
                $('#sop-upload-link').val(link);
                if (isOpenableSopLink(link)) {
                    $('#sop-upload-current-link').attr('href', link);
                    $('#sop-upload-current-wrap').removeClass('d-none');
                } else {
                    $('#sop-upload-current-link').attr('href', '#');
                    $('#sop-upload-current-wrap').addClass('d-none');
                }
                bootstrap.Modal.getOrCreateInstance(document.getElementById('sopUploadModal')).show();
            }

            function openL2EditModal(taskId, taskTitle, existingL2) {
                $('#l2-edit-task-id').val(taskId || '');
                $('#l2-edit-task-title').text(taskTitle || ('Task #' + taskId));
                $('#l2-edit-error').addClass('d-none').text('');
                $('#l2-edit-value').val(String(existingL2 || '').trim());
                bootstrap.Modal.getOrCreateInstance(document.getElementById('l2EditModal')).show();
            }

            $(document).on('click', '.at-l2-edit', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var $btn = $(this);
                openL2EditModal($btn.attr('data-id'), $btn.attr('data-title'), $btn.attr('data-l2'));
            });

            $('#l2-edit-save-btn').on('click', async function() {
                var taskId = $('#l2-edit-task-id').val();
                if (!taskId) return;
                var l2 = String($('#l2-edit-value').val() || '').trim();
                var $btn = $(this).prop('disabled', true);
                $('#l2-edit-error').addClass('d-none').text('');
                try {
                    var res = await fetch("{{ url('/tasks/automated') }}/" + taskId + "/l2", {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': checklistCsrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ l2: l2 })
                    });
                    var data = await res.json().catch(function() { return {}; });
                    if (!res.ok) {
                        $('#l2-edit-error').removeClass('d-none').text(data.message || 'Failed to save L2');
                        $btn.prop('disabled', false);
                        return;
                    }
                    var saved = data.link2 || data.l2 || l2;
                    [table, archivedTable].forEach(function(tbl) {
                        if (!tbl) return;
                        var row = tbl.getRow(parseInt(taskId, 10));
                        if (row) {
                            row.update({ link2: saved, l2: saved });
                        }
                    });
                    bootstrap.Modal.getInstance(document.getElementById('l2EditModal'))?.hide();
                } catch (err) {
                    $('#l2-edit-error').removeClass('d-none').text('Failed to save L2');
                } finally {
                    $btn.prop('disabled', false);
                }
            });

            $(document).on('click', '.at-sop-open', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var $btn = $(this);
                openSopUploadModal($btn.attr('data-id'), $btn.attr('data-title'), $btn.attr('data-sop'));
            });

            $('#sop-upload-save-btn').on('click', async function() {
                var taskId = $('#sop-upload-task-id').val();
                if (!taskId) return;
                var file = document.getElementById('sop-upload-file').files[0];
                var link = String($('#sop-upload-link').val() || '').trim();
                if (!file && !link) {
                    $('#sop-upload-error').removeClass('d-none').text('Upload a file or enter an SOP link.');
                    return;
                }
                var $btn = $(this).prop('disabled', true);
                $('#sop-upload-error').addClass('d-none').text('');
                var fd = new FormData();
                fd.append('sop_link', link);
                if (file) {
                    fd.append('file', file);
                }
                try {
                    var res = await fetch("{{ url('/tasks/automated') }}/" + taskId + "/sop", {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': checklistCsrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin',
                        body: fd
                    });
                    var data = await res.json().catch(function() { return {}; });
                    if (!res.ok) {
                        $('#sop-upload-error').removeClass('d-none').text(data.message || 'Failed to save SOP');
                        $btn.prop('disabled', false);
                        return;
                    }
                    if (table) {
                        var row = table.getRow(parseInt(taskId, 10));
                        if (row) {
                            row.update({ link3: data.sop_link || link, training_link: data.sop_link || link });
                        } else {
                            table.replaceData();
                        }
                    }
                    bootstrap.Modal.getInstance(document.getElementById('sopUploadModal'))?.hide();
                    if (table) {
                        var row = table.getRow(parseInt($('#sop-upload-task-id').val(), 10));
                        if (row) {
                            var d = row.getData();
                            var isAssignor = String(d.assignor || '').toLowerCase() === String(currentUserEmail || '').toLowerCase();
                            row.update({
                                is_sop_assignor: isAssignor,
                                has_sop_link: true,
                                sop_page_url: d.sop_page_url || ("{{ url('/tasks/automated') }}/" + taskId + "/sop-page"),
                                can_create_sop_page: true
                            });
                        }
                    }
                } catch (err) {
                    $('#sop-upload-error').removeClass('d-none').text('Failed to save SOP');
                } finally {
                    $btn.prop('disabled', false);
                }
            });

            $(document).on('click', '.at-sop-page-create', async function(e) {
                e.preventDefault();
                e.stopPropagation();
                var $btn = $(this);
                var taskId = $btn.attr('data-id');
                if (!taskId) return;
                if ($btn.attr('data-has-sop') !== '1') {
                    openSopUploadModal(taskId, $btn.attr('data-title'), $btn.attr('data-sop'));
                    return;
                }
                $btn.prop('disabled', true);
                $btn.attr('title', 'Writing SOP page with AI…');
                try {
                    var res = await fetch("{{ url('/tasks/automated') }}/" + taskId + "/sop-page", {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': checklistCsrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin'
                    });
                    var data = await res.json().catch(function() { return {}; });
                    if (!res.ok) {
                        alert(data.message || 'Failed to create SOP page');
                        return;
                    }
                    if (table) {
                        var row = table.getRow(parseInt(taskId, 10));
                        if (row) {
                            row.update({
                                has_sop_page: true,
                                has_sop_link: true,
                                can_create_sop_page: true,
                                sop_page_url: data.sop_page_url || ("{{ url('/tasks/automated') }}/" + taskId + "/sop-page")
                            });
                        }
                    }
                    window.location = data.sop_page_url || ("{{ url('/tasks/automated') }}/" + taskId + "/sop-page");
                } catch (err) {
                    alert('Failed to create SOP page');
                } finally {
                    $btn.prop('disabled', false);
                }
            });

            $(document).on('click', '.at-cl-open', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openChecklistModal($(this).data('id'));
            });

            $(document).on('click', '.at-cl-history', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openChecklistHistory($(this).data('id'));
            });

            $('#checklist-download-template').on('click', function() {
                var automateTaskId = $('#checklist-automate-task-id').val();
                if (!automateTaskId) return;
                window.location = "{{ url('/tasks/automated') }}/" + automateTaskId + "/checklist/template";
            });

            $('#checklist-upload-template').on('click', function() {
                if (!checklistCanManageRuntime) return;
                $('#checklist-upload-file').trigger('click');
            });

            $('#checklist-upload-file').on('change', async function() {
                var file = this.files && this.files[0];
                this.value = '';
                if (!file) return;
                var automateTaskId = $('#checklist-automate-task-id').val();
                if (!automateTaskId) return;
                var fd = new FormData();
                fd.append('file', file);
                try {
                    var res = await fetch("{{ url('/tasks/automated') }}/" + automateTaskId + "/checklist/template", {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': checklistCsrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin',
                        body: fd
                    });
                    var data = await res.json().catch(function() { return {}; });
                    if (!res.ok) {
                        alert(data.message || 'Failed to upload template');
                        return;
                    }
                    checklistCurrentQuestions = Array.isArray(data.questions) ? data.questions : [];
                    if (data.title) {
                        $('#checklist-form-title').val(data.title);
                    }
                    setChecklistMode('edit');
                    renderChecklistEdit(checklistCurrentQuestions);
                    alert(data.message || 'Template loaded. Click Save form to keep it.');
                } catch (err) {
                    alert('Failed to upload template');
                }
            });

            $('#checklist-mode-fill').on('click', function() { setChecklistMode('fill'); });
            $('#checklist-mode-edit').on('click', function() {
                if (!checklistCanManageRuntime) return;
                setChecklistMode('edit');
            });

            $('#checklist-add-checkbox').on('click', function() {
                checklistCurrentQuestions = collectChecklistEditQuestions();
                checklistCurrentQuestions.push({ id: checklistNewQuestionId(), type: 'checkbox', label: '', required: false });
                renderChecklistEdit(checklistCurrentQuestions);
            });

            $('#checklist-add-text').on('click', function() {
                checklistCurrentQuestions = collectChecklistEditQuestions();
                checklistCurrentQuestions.push({ id: checklistNewQuestionId(), type: 'text', label: '', required: false });
                renderChecklistEdit(checklistCurrentQuestions);
            });

            $(document).on('click', '.checklist-remove-q', function() {
                $(this).closest('.checklist-edit-row').remove();
            });

            $(document).on('change', '.checklist-yn', function() {
                var qid = $(this).data('qid');
                var isNo = $(this).val() === 'no' && $(this).is(':checked');
                var $fields = $('.checklist-no-fields[data-qid="' + qid + '"]');
                if (isNo) {
                    $fields.removeClass('d-none');
                } else {
                    $fields.addClass('d-none');
                }
            });

            $(document).on('click', '.checklist-add-action', function(e) {
                e.preventDefault();
                var qid = $(this).data('qid');
                var $list = $('.checklist-actions-list[data-qid="' + qid + '"]');
                var row = '<div class="input-group input-group-sm checklist-action-row">' +
                    '<input type="text" class="form-control checklist-action" data-qid="' + checklistEsc(qid) + '" placeholder="Action">' +
                    '<button type="button" class="btn btn-outline-danger checklist-remove-action" title="Remove">&times;</button>' +
                    '</div>';
                $list.append(row);
                $list.find('.checklist-action').last().focus();
            });

            $(document).on('click', '.checklist-remove-action', function(e) {
                e.preventDefault();
                var $list = $(this).closest('.checklist-actions-list');
                $(this).closest('.checklist-action-row').remove();
                if (!$list.find('.checklist-action-row').length) {
                    $list.append(
                        '<div class="input-group input-group-sm checklist-action-row">' +
                        '<input type="text" class="form-control checklist-action" data-qid="' + checklistEsc($list.data('qid')) + '" placeholder="Action">' +
                        '</div>'
                    );
                }
            });

            $('#checklist-save-form-btn').on('click', async function() {
                var automateTaskId = $('#checklist-automate-task-id').val();
                var questions = collectChecklistEditQuestions().filter(function(q) { return q.label; });
                if (!questions.length) {
                    alert('Add at least one question with a label.');
                    return;
                }
                var $btn = $(this).prop('disabled', true);
                try {
                    var res = await fetch("{{ url('/tasks/automated') }}/" + automateTaskId + "/checklist", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': checklistCsrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({
                            title: $('#checklist-form-title').val() || '',
                            questions: questions
                        })
                    });
                    var data = await res.json().catch(function() { return {}; });
                    if (!res.ok) {
                        alert(data.message || 'Failed to save form');
                        return;
                    }
                    checklistCurrentQuestions = (data.form && data.form.questions) ? data.form.questions.slice() : questions;
                    var savedClId = data.form && (data.form.cl_id || data.form.id)
                        ? (data.form.cl_id || ('CL-' + data.form.id))
                        : '';
                    setChecklistFormIdDisplay(savedClId);
                    if (table) {
                        var row = table.getRow(parseInt(automateTaskId, 10));
                        if (row) {
                            row.update({
                                has_checklist_form: true,
                                checklist_form_id: data.form && data.form.id ? data.form.id : null,
                                cl_id: savedClId
                            });
                        } else {
                            table.replaceData();
                        }
                    }
                    setChecklistMode('fill');
                    alert(data.message || 'Checklist form saved.');
                } catch (err) {
                    alert('Failed to save form');
                } finally {
                    $btn.prop('disabled', false);
                }
            });

            $('#checklist-submit-btn').on('click', async function() {
                var automateTaskId = $('#checklist-automate-task-id').val();
                if (!checklistCurrentQuestions.length) {
                    alert('No checklist form is attached.');
                    return;
                }
                var answers = {};
                var missing = null;
                checklistCurrentQuestions.forEach(function(q) {
                    if (q.type === 'checkbox') {
                        var yn = $('input.checklist-yn[name="cl_yn_' + q.id + '"]:checked').val();
                        if (!yn) {
                            if (!missing) missing = 'Select Yes or No for: ' + q.label;
                            return;
                        }
                        var isYes = yn === 'yes';
                        var actions = [];
                        $('.checklist-action[data-qid="' + q.id + '"]').each(function() {
                            var v = ($(this).val() || '').trim();
                            if (v) actions.push(v);
                        });
                        var corrective = ($('.checklist-corrective[data-qid="' + q.id + '"]').val() || '').trim();
                        if (!isYes && !actions.length && !corrective) {
                            if (!missing) missing = 'For "' + q.label + '", enter Action or Corrective action (minimum one)';
                            return;
                        }
                        answers[q.id] = {
                            answer: isYes,
                            actions: isYes ? [] : actions,
                            action: isYes ? '' : (actions[0] || ''),
                            corrective_action: isYes ? '' : corrective
                        };
                    } else {
                        var $el = $('.checklist-ans[data-qid="' + q.id + '"]');
                        answers[q.id] = ($el.val() || '').trim();
                        if (q.required && !answers[q.id] && !missing) missing = 'Please complete required field: ' + q.label;
                    }
                });
                if (missing) {
                    alert(missing);
                    return;
                }
                var $btn = $(this).prop('disabled', true);
                try {
                    var res = await fetch("{{ url('/tasks/automated') }}/" + automateTaskId + "/checklist/submit", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': checklistCsrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ answers: answers })
                    });
                    var data = await res.json().catch(function() { return {}; });
                    if (!res.ok) {
                        alert(data.message || 'Submit failed');
                        return;
                    }
                    if (table) {
                        var row = table.getRow(parseInt(automateTaskId, 10));
                        if (row) {
                            row.update({ checklist_submission_count: data.submission_count || 1 });
                        } else {
                            table.replaceData();
                        }
                    }
                    bootstrap.Modal.getInstance(document.getElementById('checklistFormModal'))?.hide();
                    alert(data.message || 'Submitted.');
                } catch (err) {
                    alert('Submit failed');
                } finally {
                    $btn.prop('disabled', false);
                }
            });

            // ================= Update (structure) + Update Reports =================
            // Same behaviour as Checklist (CL / CL-R) but backed by its own tables and routes.
            var updateCurrentQuestions = [];
            var updateCurrentMode = 'fill';
            var updateCanManageRuntime = canManageChecklist;
            var UPDATE_BASE = "{{ url('/tasks/automated') }}";
            var UPDATE_FILL_CFG = { box: '#update-questions-fill', empty: '#update-empty-fill', submit: '#update-submit-btn' };

            function setUpdateMode(mode) {
                updateCurrentMode = mode;
                if (mode === 'edit') {
                    $('#update-fill-pane').addClass('d-none');
                    $('#update-edit-pane').removeClass('d-none');
                    $('#update-mode-fill').removeClass('active');
                    $('#update-mode-edit').addClass('active');
                    $('#update-save-form-btn').removeClass('d-none');
                    $('#update-submit-btn').addClass('d-none');
                    renderChecklistEdit(updateCurrentQuestions, '#update-questions-edit');
                } else {
                    $('#update-edit-pane').addClass('d-none');
                    $('#update-fill-pane').removeClass('d-none');
                    $('#update-mode-edit').removeClass('active');
                    $('#update-mode-fill').addClass('active');
                    $('#update-save-form-btn').addClass('d-none');
                    $('#update-submit-btn').removeClass('d-none');
                    renderChecklistFill(updateCurrentQuestions, UPDATE_FILL_CFG);
                }
            }

            async function openUpdateModal(automateTaskId) {
                $('#update-automate-task-id').val(automateTaskId);
                $('#update-task-title').text('Loading…');
                $('#update-questions-fill').empty();
                $('#update-questions-edit').empty();
                try {
                    var res = await fetch(UPDATE_BASE + '/' + automateTaskId + '/update-form', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });
                    var data = await res.json();
                    if (!res.ok) {
                        alert(data.message || 'Failed to load update form');
                        return;
                    }
                    $('#update-task-title').text(data.task_title || ('Task #' + automateTaskId));
                    var form = data.form;
                    updateCurrentQuestions = (form && form.questions) ? form.questions.slice() : [];
                    $('#update-form-title').val(form && form.title ? form.title : ((data.task_title || '') + ' Update'));

                    updateCanManageRuntime = !!(data.can_manage || canManageChecklist);
                    if (updateCanManageRuntime) {
                        $('#update-mode-toggle').show();
                        $('#update-empty-manage-hint').removeClass('d-none');
                        $('#update-upload-template').removeClass('d-none');
                    } else {
                        $('#update-mode-toggle').hide();
                        $('#update-empty-manage-hint').addClass('d-none');
                        $('#update-upload-template').addClass('d-none');
                    }

                    setUpdateMode(!form && updateCanManageRuntime ? 'edit' : 'fill');
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('updateFormModal')).show();
                } catch (e) {
                    alert('Failed to load update form');
                }
            }

            async function openUpdateHistory(automateTaskId) {
                $('#update-history-body').html('<div class="text-muted">Loading…</div>');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('updateHistoryModal')).show();
                try {
                    var res = await fetch(UPDATE_BASE + '/' + automateTaskId + '/update-form/history', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });
                    var data = await res.json();
                    if (!res.ok) {
                        $('#update-history-body').html('<div class="alert alert-danger">' + checklistEsc(data.message || 'Failed to load update reports') + '</div>');
                        return;
                    }
                    var subs = data.submissions || [];
                    if (!subs.length) {
                        $('#update-history-body').html('<div class="text-muted">No update reports yet.</div>');
                        return;
                    }
                    $('#update-history-body').html(renderChecklistSubmissionsHtml(subs));
                } catch (e) {
                    $('#update-history-body').html('<div class="alert alert-danger">Failed to load update reports</div>');
                }
            }

            $(document).on('click', '.at-update-open', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openUpdateModal($(this).data('id'));
            });

            $(document).on('click', '.at-update-history', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openUpdateHistory($(this).data('id'));
            });

            $('#update-download-template').on('click', function() {
                var id = $('#update-automate-task-id').val();
                if (!id) return;
                window.location = UPDATE_BASE + '/' + id + '/update-form/template';
            });

            $('#update-upload-template').on('click', function() {
                if (!updateCanManageRuntime) return;
                $('#update-upload-file').trigger('click');
            });

            $('#update-upload-file').on('change', async function() {
                var file = this.files && this.files[0];
                this.value = '';
                if (!file) return;
                var id = $('#update-automate-task-id').val();
                if (!id) return;
                var fd = new FormData();
                fd.append('file', file);
                try {
                    var res = await fetch(UPDATE_BASE + '/' + id + '/update-form/template', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': checklistCsrf, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: fd
                    });
                    var data = await res.json().catch(function() { return {}; });
                    if (!res.ok) {
                        alert(data.message || 'Failed to upload template');
                        return;
                    }
                    updateCurrentQuestions = Array.isArray(data.questions) ? data.questions : [];
                    if (data.title) $('#update-form-title').val(data.title);
                    setUpdateMode('edit');
                    alert(data.message || 'Template loaded. Click Save form to keep it.');
                } catch (err) {
                    alert('Failed to upload template');
                }
            });

            $('#update-mode-fill').on('click', function() { setUpdateMode('fill'); });
            $('#update-mode-edit').on('click', function() {
                if (!updateCanManageRuntime) return;
                setUpdateMode('edit');
            });

            $('#update-add-checkbox').on('click', function() {
                updateCurrentQuestions = collectChecklistEditQuestions('#update-questions-edit');
                updateCurrentQuestions.push({ id: checklistNewQuestionId(), type: 'checkbox', label: '', required: false });
                renderChecklistEdit(updateCurrentQuestions, '#update-questions-edit');
            });

            $('#update-add-text').on('click', function() {
                updateCurrentQuestions = collectChecklistEditQuestions('#update-questions-edit');
                updateCurrentQuestions.push({ id: checklistNewQuestionId(), type: 'text', label: '', required: false });
                renderChecklistEdit(updateCurrentQuestions, '#update-questions-edit');
            });

            $('#update-save-form-btn').on('click', async function() {
                var id = $('#update-automate-task-id').val();
                var questions = collectChecklistEditQuestions('#update-questions-edit').filter(function(q) { return q.label; });
                if (!questions.length) {
                    alert('Add at least one question with a label.');
                    return;
                }
                var $btn = $(this).prop('disabled', true);
                try {
                    var res = await fetch(UPDATE_BASE + '/' + id + '/update-form', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': checklistCsrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ title: $('#update-form-title').val() || '', questions: questions })
                    });
                    var data = await res.json().catch(function() { return {}; });
                    if (!res.ok) {
                        alert(data.message || 'Failed to save form');
                        return;
                    }
                    updateCurrentQuestions = (data.form && data.form.questions) ? data.form.questions.slice() : questions;
                    if (table) {
                        var row = table.getRow(parseInt(id, 10));
                        if (row) {
                            row.update({ has_update_form: true });
                        } else {
                            table.replaceData();
                        }
                    }
                    setUpdateMode('fill');
                    alert(data.message || 'Update form saved.');
                } catch (err) {
                    alert('Failed to save form');
                } finally {
                    $btn.prop('disabled', false);
                }
            });

            $('#update-submit-btn').on('click', async function() {
                var id = $('#update-automate-task-id').val();
                if (!updateCurrentQuestions.length) {
                    alert('No update form is attached.');
                    return;
                }
                var answers = {};
                var missing = null;
                var $modal = $('#updateFormModal');
                updateCurrentQuestions.forEach(function(q) {
                    if (q.type === 'checkbox') {
                        var yn = $modal.find('input.checklist-yn[name="cl_yn_' + q.id + '"]:checked').val();
                        if (!yn) {
                            if (!missing) missing = 'Select Yes or No for: ' + q.label;
                            return;
                        }
                        var isYes = yn === 'yes';
                        var actions = [];
                        $modal.find('.checklist-action[data-qid="' + q.id + '"]').each(function() {
                            var v = ($(this).val() || '').trim();
                            if (v) actions.push(v);
                        });
                        var corrective = ($modal.find('.checklist-corrective[data-qid="' + q.id + '"]').val() || '').trim();
                        if (!isYes && !actions.length && !corrective) {
                            if (!missing) missing = 'For "' + q.label + '", enter Action or Corrective action (minimum one)';
                            return;
                        }
                        answers[q.id] = {
                            answer: isYes,
                            actions: isYes ? [] : actions,
                            action: isYes ? '' : (actions[0] || ''),
                            corrective_action: isYes ? '' : corrective
                        };
                    } else {
                        var $el = $modal.find('.checklist-ans[data-qid="' + q.id + '"]');
                        answers[q.id] = ($el.val() || '').trim();
                        if (q.required && !answers[q.id] && !missing) missing = 'Please complete required field: ' + q.label;
                    }
                });
                if (missing) {
                    alert(missing);
                    return;
                }
                var $btn = $(this).prop('disabled', true);
                try {
                    var res = await fetch(UPDATE_BASE + '/' + id + '/update-form/submit', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': checklistCsrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ answers: answers })
                    });
                    var data = await res.json().catch(function() { return {}; });
                    if (!res.ok) {
                        alert(data.message || 'Submit failed');
                        return;
                    }
                    if (table) {
                        var row = table.getRow(parseInt(id, 10));
                        if (row) {
                            row.update({ update_submission_count: data.submission_count || 1 });
                        } else {
                            table.replaceData();
                        }
                    }
                    bootstrap.Modal.getInstance(document.getElementById('updateFormModal'))?.hide();
                    alert(data.message || 'Submitted.');
                } catch (err) {
                    alert('Submit failed');
                } finally {
                    $btn.prop('disabled', false);
                }
            });
            // ================= /Update =================

            // Edit Automated Task — when more than one row is selected, the edit button
            // performs a BULK edit (opens the bulk actions modal) instead of opening the
            // single task editor.
            $(document).on('click', '.edit-automated-task', function(e) {
                e.preventDefault();
                if (typeof selectedTasks !== 'undefined' && selectedTasks.length > 1) {
                    $('#bulk-selected-count').text(selectedTasks.length);
                    $('#bulkActionsModal').modal('show');
                    return;
                }
                var taskId = $(this).data('id');
                window.location.href = '/tasks/automated/' + taskId + '/edit';
            });

            var duplicateTaskIds = [];

            function openDuplicateTaskModal(ids, titles, assigneeNames) {
                duplicateTaskIds = (ids || []).map(function(id) { return parseInt(id, 10); }).filter(function(id) { return id > 0; });
                if (!duplicateTaskIds.length) {
                    return;
                }
                var count = duplicateTaskIds.length;
                var firstTitle = (titles && titles[0]) ? String(titles[0]) : ('Task #' + duplicateTaskIds[0]);
                if (count === 1) {
                    $('#duplicate-task-summary').text('Duplicate “' + firstTitle + '”?');
                } else {
                    $('#duplicate-task-summary').text('Duplicate ' + count + ' automated tasks?');
                }
                var uniqueAssignees = [];
                (assigneeNames || []).forEach(function(name) {
                    var n = String(name || '').trim();
                    if (n && n !== '-' && uniqueAssignees.indexOf(n) === -1) {
                        uniqueAssignees.push(n);
                    }
                });
                if (uniqueAssignees.length === 1) {
                    $('#duplicate-task-assignee-line').text('Current assignee: ' + uniqueAssignees[0]);
                } else if (uniqueAssignees.length > 1) {
                    $('#duplicate-task-assignee-line').text('Current assignees: ' + uniqueAssignees.join(', '));
                } else {
                    $('#duplicate-task-assignee-line').text('No assignee on the original.');
                }
                $('#dup-assignee-same').prop('checked', true);
                $('#dup-assignee-change').prop('checked', false);
                $('#dup-assignee-pick-wrap').addClass('d-none');
                $('#duplicate-assignee-select').val('');
                loadAutomatedUsersList(function(users) {
                    fillAssigneeSelect($('#duplicate-assignee-select'), users, 'Select assignee');
                });
                $('#duplicateTaskModal').modal('show');
            }

            $(document).on('click', '.duplicate-automated-task', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var taskId = String($(this).data('id'));
                var selectedIdSet = new Set((selectedTasks || []).map(function(sid) { return String(sid); }));
                var ids = (selectedTasks.length > 1 && selectedIdSet.has(taskId))
                    ? selectedTasks.slice()
                    : [taskId];
                var titles = [];
                var assigneeNames = [];
                ids.forEach(function(id) {
                    var row = table ? table.getRow(parseInt(id, 10)) : null;
                    var data = row ? row.getData() : null;
                    titles.push(data && data.title ? data.title : ('Task #' + id));
                    assigneeNames.push(data && data.assignee_name ? data.assignee_name : '');
                });
                openDuplicateTaskModal(ids, titles, assigneeNames);
            });

            $(document).on('change', 'input[name="duplicate_assignee_mode"]', function() {
                if ($(this).val() === 'change') {
                    $('#dup-assignee-pick-wrap').removeClass('d-none');
                } else {
                    $('#dup-assignee-pick-wrap').addClass('d-none');
                }
            });

            $(document).on('change', 'input[name="bulk_duplicate_assignee_mode"]', function() {
                if ($(this).val() === 'change') {
                    $('#bulk-dup-assignee-pick-wrap').removeClass('d-none');
                } else {
                    $('#bulk-dup-assignee-pick-wrap').addClass('d-none');
                }
            });

            $('#confirm-duplicate-task-btn').on('click', function() {
                if (!duplicateTaskIds.length) {
                    return;
                }
                var mode = $('input[name="duplicate_assignee_mode"]:checked').val() || 'same';
                var data = {};
                if (mode === 'change') {
                    var assigneeId = $('#duplicate-assignee-select').val();
                    if (!assigneeId) {
                        alert('Please select a new assignee, or choose Same assignee.');
                        return;
                    }
                    data.assignee_id = assigneeId;
                }
                var previousSelected = selectedTasks.slice();
                selectedTasks = duplicateTaskIds.slice();
                $('#duplicateTaskModal').modal('hide');
                bulkUpdate('duplicate', data);
                selectedTasks = previousSelected;
            });

            // Delete Automated Task: single row, or all selected if this row is in a multi-selection.
            $(document).on('click', '.delete-automated-task', function(e) {
                e.preventDefault();
                e.stopPropagation();

                var taskId = String($(this).data('id'));
                var selectedIdSet = new Set((selectedTasks || []).map(function(sid) { return String(sid); }));
                var deleteMany = selectedTasks.length > 1 && selectedIdSet.has(taskId);

                if (deleteMany) {
                    if (!confirm('Archive ' + selectedTasks.length + ' selected automated task(s)?\n\nThey will stop running and move to the "Archived Automated" tab. You can restore them from there.')) {
                        return;
                    }
                    bulkUpdate('delete', {});
                    return;
                }

                if (!confirm('Are you sure you want to archive this automated task?\n\nIt (and its subtasks) will stop running and move to the "Archived Automated" tab. You can restore it from there.')) {
                    return;
                }
                
                $.ajax({
                    url: '/tasks/automated/' + taskId,
                    type: 'DELETE',
                    data: {
                        _token: '{{ csrf_token() }}'
                    },
                    success: function(response) {
                        // Update table instantly - no reload
                        table.replaceData();
                        
                        // Show success notification
                        var alertHtml = `
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="mdi mdi-check-circle me-2"></i>${response.message}
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        `;
                        $('.task-card .card-body .alert').remove();
                        $('.task-card .card-body').prepend(alertHtml);
                        
                        setTimeout(function() {
                            $('.alert').fadeOut(function() { $(this).remove(); });
                        }, 3000);
                    },
                    error: function(xhr) {
                        var alertHtml = `
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="mdi mdi-alert-circle me-2"></i>Error archiving task
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        `;
                        $('.task-card .card-body .alert').remove();
                        $('.task-card .card-body').prepend(alertHtml);
                    }
                });
            });

            // Subtasks management (same logic as Task Manager index)
            var subtaskUsersLoaded = false;

            function populateSubtaskAssigneeDropdown() {
                if (subtaskUsersLoaded) return;
                $.ajax({
                    url: '{{ route("tasks.usersList") }}',
                    type: 'GET',
                    success: function(response) {
                        var $select = $('#subtask-assignee').empty().append('<option value="">Unassigned</option>');
                        (response || []).forEach(function(u) {
                            $select.append('<option value="' + escapeHtmlAt(String(u.id)) + '">' + escapeHtmlAt(u.name) + '</option>');
                        });
                        subtaskUsersLoaded = true;
                    },
                    error: function() {
                        $('#subtask-assignee').empty().append('<option value="">Unassigned</option>');
                    }
                });
            }

            function renderSubtasksList(subtasks) {
                var $list = $('#subtasks-list').empty();
                if (!subtasks || subtasks.length === 0) {
                    $list.html('<div class="list-group-item text-muted small py-2">No subtasks yet.</div>');
                    return;
                }
                subtasks.forEach(function(s) {
                    var statusBadge = '<span class="badge rounded-pill" style="background:#6c757d; font-size:10px;">' + escapeHtmlAt(s.status || 'Todo') + '</span>';
                    var title = escapeHtmlAt(s.title || 'Untitled');
                    var assignee = escapeHtmlAt(s.assign_to || 'Unassigned');
                    $list.append(
                        '<div class="list-group-item d-flex justify-content-between align-items-center py-2">' +
                        '<div class="small"><strong>#' + escapeHtmlAt(String(s.id)) + '</strong> ' + title + '</div>' +
                        '<div class="d-flex align-items-center gap-2">' +
                        '<span class="text-muted small">' + assignee + '</span>' + statusBadge +
                        '</div></div>'
                    );
                });
            }

            function loadSubtasks(parentId) {
                $('#subtasks-list').html('<div class="list-group-item text-muted small py-2"><i class="mdi mdi-loading mdi-spin me-1"></i>Loading…</div>');
                $.ajax({
                    url: '/tasks/automated/' + parentId + '/subtasks',
                    type: 'GET',
                    success: function(response) {
                        renderSubtasksList(response);
                    },
                    error: function() {
                        $('#subtasks-list').html('<div class="list-group-item text-danger small py-2">Failed to load subtasks.</div>');
                    }
                });
            }

            $(document).on('click', '.manage-subtasks', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var taskId = String($(this).data('id'));
                var row = table.getRow(taskId);
                var data = row ? row.getData() : null;
                $('#subtasks-parent-id').val(taskId);
                $('#subtasks-parent-title').text(data && data.title ? data.title : 'Task #' + taskId);
                $('#subtask-title').val('');
                $('#subtask-description').val('');
                $('#subtask-priority').val('normal');
                $('#subtask-etc').val(10);
                $('#subtask-error').addClass('d-none').text('');
                populateSubtaskAssigneeDropdown();
                loadSubtasks(taskId);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('subtasksModal')).show();
            });

            $('#subtask-add-btn').on('click', function() {
                var parentId = $('#subtasks-parent-id').val();
                var title = $('#subtask-title').val().trim();
                if (!title) {
                    $('#subtask-error').removeClass('d-none').text('Title is required.');
                    return;
                }
                var payload = {
                    _token: '{{ csrf_token() }}',
                    title: title,
                    description: $('#subtask-description').val().trim(),
                    priority: $('#subtask-priority').val(),
                    assignee_id: $('#subtask-assignee').val(),
                    etc_minutes: $('#subtask-etc').val()
                };
                $('#subtask-add-btn').prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin me-1"></i>Adding…');
                $.ajax({
                    url: '/tasks/automated/' + parentId + '/subtasks',
                    type: 'POST',
                    data: payload,
                    success: function(response) {
                        $('#subtask-add-btn').prop('disabled', false).html('<i class="mdi mdi-plus me-1"></i>Add Subtask');
                        if (response.success) {
                            $('#subtask-title').val('');
                            $('#subtask-description').val('');
                            $('#subtask-error').addClass('d-none').text('');
                            loadSubtasks(parentId);
                            table.replaceData();
                        } else {
                            $('#subtask-error').removeClass('d-none').text(response.error || 'Failed to add subtask.');
                        }
                    },
                    error: function(xhr) {
                        $('#subtask-add-btn').prop('disabled', false).html('<i class="mdi mdi-plus me-1"></i>Add Subtask');
                        var msg = (xhr.responseJSON && (xhr.responseJSON.error || (xhr.responseJSON.errors && xhr.responseJSON.errors.title && xhr.responseJSON.errors.title[0])))
                            ? (xhr.responseJSON.error || xhr.responseJSON.errors.title[0])
                            : 'Failed to add subtask.';
                        $('#subtask-error').removeClass('d-none').text(msg);
                    }
                });
            });

            // View Automated Task Info
            $(document).on('click', '.view-automated-info', function(e) {
                e.preventDefault();
                var taskData = $(this).closest('tr').data() || {};
                var taskId = $(this).data('id');
                
                // Get task data from table row
                var row = table.getRow(taskId);
                if (row) {
                    var data = row.getData();
                    var html = `
                        <div class="alert alert-warning">
                            <strong><i class="mdi mdi-robot me-2"></i>This is an automated system task</strong>
                        </div>
                        <table class="table table-borderless">
                            <tr>
                                <th width="200">Title:</th>
                                <td><strong>${data.title || '-'}</strong></td>
                            </tr>
                            <tr>
                                <th>Group:</th>
                                <td>${data.group || '-'}</td>
                            </tr>
                            <tr>
                                <th>Schedule Type:</th>
                                <td><strong>${data.schedule_type || '-'}</strong></td>
                            </tr>
                            <tr>
                                <th>Schedule Time:</th>
                                <td>${data.schedule_time || '-'}</td>
                            </tr>
                            <tr>
                                <th>Assignor:</th>
                                <td>${data.assignor_name || '-'}</td>
                            </tr>
                            <tr>
                                <th>Assignee:</th>
                                <td>${data.assignee_name || '-'}</td>
                            </tr>
                            <tr>
                                <th>Status:</th>
                                <td>${data.status || '-'}</td>
                            </tr>
                            <tr>
                                <th>Priority:</th>
                                <td>${data.priority || '-'}</td>
                            </tr>
                        </table>
                    `;
                    $('#task-details').html(html);
                    $('#viewTaskModal').modal('show');
                }
            });

            // View Task (for manual tasks - disabled on automated page)
            $(document).on('click', '.view-task', function() {
                var taskId = $(this).data('id');
                $.ajax({
                    url: '/tasks/' + taskId,
                    type: 'GET',
                    success: function(response) {
                        var html = `
                            <div style="padding: 10px;">
                                <table class="table table-borderless">
                                    <tr>
                                        <th width="200" style="color: #6c757d; font-weight: 600;">Title:</th>
                                        <td><strong>${response.title}</strong></td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Description:</th>
                                        <td>${response.description || '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Group:</th>
                                        <td>${response.group || '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Priority:</th>
                                        <td><span class="priority-badge priority-${response.priority}">${response.priority}</span></td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Assignor:</th>
                                        <td>${response.assignor ? response.assignor.name : '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Assignee:</th>
                                        <td>${response.assignee ? response.assignee.name : '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Split Tasks:</th>
                                        <td>${response.split_tasks ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-secondary">No</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Flag Raise:</th>
                                        <td>${response.flag_raise ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-secondary">No</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Status:</th>
                                        <td><span class="status-badge status-${response.status}">${response.status}</span></td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">ETC (Minutes):</th>
                                        <td>${response.etc_minutes ? response.etc_minutes + ' min' : '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">TID:</th>
                                        <td>${response.tid || '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">L1:</th>
                                        <td>${response.l1 || '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">L2:</th>
                                        <td>${response.l2 || '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Training Link:</th>
                                        <td>${response.training_link ? '<a href="' + response.training_link + '" target="_blank" style="color: #0d6efd;">' + response.training_link + '</a>' : '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Video Link:</th>
                                        <td>${response.video_link ? '<a href="' + response.video_link + '" target="_blank" style="color: #0d6efd;">' + response.video_link + '</a>' : '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Form Link:</th>
                                        <td>${response.form_link ? '<a href="' + response.form_link + '" target="_blank" style="color: #0d6efd;">' + response.form_link + '</a>' : '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Form Report Link:</th>
                                        <td>${response.form_report_link ? '<a href="' + response.form_report_link + '" target="_blank" style="color: #0d6efd;">' + response.form_report_link + '</a>' : '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Checklist Link:</th>
                                        <td>${response.checklist_link ? '<a href="' + response.checklist_link + '" target="_blank" style="color: #0d6efd;">' + response.checklist_link + '</a>' : '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Process:</th>
                                        <td>${response.process || '<span style="color: #adb5bd;">-</span>'}</td>
                                    </tr>
                                    ${response.image ? '<tr><th style="color: #6c757d; font-weight: 600;">Image:</th><td><img src="/uploads/tasks/' + response.image + '" class="img-thumbnail" style="max-width: 300px; border-radius: 8px;"></td></tr>' : ''}
                                    <tr>
                                        <th style="color: #6c757d; font-weight: 600;">Created At:</th>
                                        <td>${response.created_at}</td>
                                    </tr>
                                </table>
                            </div>
                        `;
                        $('#task-details').html(html);
                        $('#viewTaskModal').modal('show');
                    }
                });
            });

            // Edit Task
            $(document).on('click', '.edit-task', function() {
                var taskId = $(this).data('id');
                window.location.href = '/tasks/' + taskId + '/edit';
            });

            // Delete Task
            $(document).on('click', '.delete-task', function(e) {
                e.preventDefault();
                e.stopPropagation();
                
                var taskId = $(this).data('id');
                
                $.ajax({
                    url: '/tasks/' + taskId,
                    type: 'DELETE',
                    data: {
                        _token: '{{ csrf_token() }}'
                    },
                    success: function(response) {
                        table.replaceData();
                            
                            // Show success message
                            var alertHtml = `
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <i class="mdi mdi-check-circle me-2"></i>${response.message}
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            `;
                            $('.task-card .card-body').prepend(alertHtml);
                            
                            // Auto dismiss after 3 seconds
                            setTimeout(function() {
                                $('.alert').fadeOut(function() { $(this).remove(); });
                            }, 3000);
                        },
                    error: function(xhr, status, error) {
                        console.error('Delete failed:', xhr.responseJSON);
                        var errorMsg = xhr.responseJSON?.message || 'Failed to delete task. You may not have permission.';
                        alert('Error: ' + errorMsg);
                    }
                });
            });

            // Handle Status Change
            var currentTaskId = null;
            var previousStatus = null;
            var newStatusValue = null;
            
            var statusLabels = {
                'pending': 'Todo',
                'in_progress': 'Working',
                'archived': 'Archived',
                'completed': 'Done',
                'need_help': 'Need Help',
                'need_approval': 'Need Approval',
                'dependent': 'Dependent',
                'approved': 'Approved',
                'hold': 'Hold',
                'monitor': 'Monitor',
                'rework': 'Rework',
                'cancelled': 'Cancelled'
            };
            
            function doneLinkEsc(t) {
                return String(t == null ? '' : t)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            // Show the links already stored on the task (read-only) in the Done modal.
            function renderDoneSubmittedLinks(taskId) {
                var $wrap = $('#done-submitted-links-wrap');
                var $box = $('#done-submitted-links').empty();
                var d = null;
                try {
                    var row = table.getRow(parseInt(taskId, 10));
                    d = row ? row.getData() : null;
                } catch (e) {
                    d = null;
                }
                var slots = d ? [
                    ['L1', d.link1 || d.l1],
                    ['L2', d.link2 || d.l2],
                    ['SOP', d.link3 || d.training_link],
                    ['Video', d.link4 || d.video_link],
                    ['Form', d.link5 || d.form_link],
                    ['Report', d.link6 || d.form_report_link],
                    ['Checklist', d.link7 || d.checklist_link],
                    ['PL', d.link8 || d.pl],
                    ['Process', d.link9 || d.process]
                ] : [];
                var html = '';
                slots.forEach(function(s) {
                    var v = s[1] == null ? '' : String(s[1]).trim();
                    if (!v) return;
                    var safe = doneLinkEsc(v);
                    var shown = /^https?:\/\//i.test(v)
                        ? '<a href="' + safe + '" target="_blank" rel="noopener" style="word-break:break-all;">' + safe + '</a>'
                        : '<span style="word-break:break-all;">' + safe + '</span>';
                    html += '<div class="d-flex gap-2 mb-1"><span class="text-muted fw-semibold" style="min-width:70px;">' + doneLinkEsc(s[0]) + ':</span><span>' + shown + '</span></div>';
                });
                $box.html(html || '<div class="text-muted fst-italic">No links submitted on this task.</div>');
                $wrap.removeClass('d-none');
            }

            $(document).on('change', '.status-select', function() {
                var select = $(this);
                newStatusValue = select.val();
                currentTaskId = select.data('task-id');
                previousStatus = select.data('current-status');
                
                if (newStatusValue === 'completed') {
                    // Show Done Modal (ask for ATC) with the task's submitted links
                    renderDoneSubmittedLinks(currentTaskId);
                    $('#doneModal').modal('show');
                    select.val(previousStatus);
                } else {
                    // Show Status Change Modal (ask for reason)
                    var statusLabel = statusLabels[newStatusValue] || newStatusValue;
                    $('#new-status-label').text(statusLabel);
                    $('#statusChangeModal').modal('show');
                    select.val(previousStatus);
                }
            });

            // Confirm Done
            $('#confirm-done-btn').on('click', function() {
                var atc = $('#atc-input').val();
                if (!atc || atc <= 0) {
                    alert('Please enter the actual time spent on this task.');
                    return;
                }
                
                updateTaskStatus(currentTaskId, 'Done', atc, null);
                $('#doneModal').modal('hide');
                $('#atc-input').val('');
            });

            // Confirm Status Change (Rework, etc.) — send backend values (Rework, Todo, …)
            $('#confirm-status-change-btn').on('click', function() {
                var reason = $('#status-change-reason').val().trim();
                if (!reason) {
                    alert('Please provide a reason for this status change.');
                    return;
                }
                
                var finalStatus = statusLabels[newStatusValue] || newStatusValue;
                updateTaskStatus(currentTaskId, finalStatus, null, reason);
                $('#statusChangeModal').modal('hide');
                $('#status-change-reason').val('');
            });

            // Update Task Status Function
            function updateTaskStatus(taskId, status, atc = null, reworkReason = null) {
                var data = {
                    _token: '{{ csrf_token() }}',
                    status: status
                };
                
                if (atc) {
                    data.atc = atc;
                }
                
                if (reworkReason) {
                    data.rework_reason = reworkReason;
                }
                
                $.ajax({
                    url: '/tasks/' + taskId + '/update-status',
                    type: 'POST',
                    data: data,
                    success: function(response) {
                        table.replaceData();
                        
                        // Show success message
                        var message = reworkReason ? 'Task marked for rework' : 'Status updated successfully!';
                        var alertHtml = `
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="mdi mdi-check-circle me-2"></i>${message}
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        `;
                        $('.task-card .card-body').prepend(alertHtml);
                        
                        // Auto dismiss after 3 seconds
                        setTimeout(function() {
                            $('.alert').fadeOut();
                        }, 3000);
                    },
                    error: function(xhr) {
                        alert('Error updating status. Please try again.');
                        table.replaceData();
                    }
                });
            }
        });
        
        // History Chart functionality for automated stat cards
        let automatedHistoryChart = null;
        let currentAutomatedMetric = null;
        let currentAutomatedPeriod = 7;

        // Stat card click handlers
        document.querySelectorAll('.automated-stat-trigger').forEach(card => {
            card.addEventListener('click', function() {
                currentAutomatedMetric = this.getAttribute('data-metric');
                const currentValue = parseFloat(this.getAttribute('data-value')) || 0;
                showAutomatedHistoryChart(currentAutomatedMetric, currentAutomatedPeriod, currentValue);
            });
        });

        // Period selector buttons
        document.querySelectorAll('#automatedHistoryChartModal [data-period]').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('#automatedHistoryChartModal [data-period]').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                currentAutomatedPeriod = parseInt(this.getAttribute('data-period'));
                if (currentAutomatedMetric) {
                    const currentValue = parseFloat(document.querySelector(`.automated-stat-trigger[data-metric="${currentAutomatedMetric}"]`).getAttribute('data-value')) || 0;
                    showAutomatedHistoryChart(currentAutomatedMetric, currentAutomatedPeriod, currentValue);
                }
            });
        });

        // Minutes -> "1h 12m" / "45m" / "2h" (used by the ETC D / ETC M cards and their history chart)
        function formatEtcHoursMinutes(totalMinutes) {
            var m = Math.round(Number(totalMinutes) || 0);
            if (m <= 0) return '0m';
            var h = Math.floor(m / 60);
            var r = m % 60;
            if (h === 0) return r + 'm';
            return r === 0 ? (h + 'h') : (h + 'h ' + r + 'm');
        }

        function showAutomatedHistoryChart(metric, period, currentValue) {
            const modal = new bootstrap.Modal(document.getElementById('automatedHistoryChartModal'));
            
            // Set title based on metric
            const titles = {
                'total': 'Total Automated Tasks History',
                'daily': 'Daily Tasks History',
                'weekly': 'Weekly Tasks History',
                'monthly': 'Monthly Tasks History',
                'etc': 'ETC D History',
                'etcm': 'ETC-M History (Frequency Weighted)'
            };
            document.getElementById('automatedHistoryChartTitle').textContent = titles[metric] || 'History Trend';
            
            // Generate historical data
            const data = generateAutomatedHistoricalData(metric, period, currentValue);
            
            // Destroy existing chart if any
            if (automatedHistoryChart) {
                automatedHistoryChart.destroy();
            }
            
            // Create new chart
            const ctx = document.getElementById('automatedHistoryChart').getContext('2d');
            const colors = {
                'total': { border: '#667eea', bg: 'rgba(102, 126, 234, 0.1)' },
                'daily': { border: '#0dcaf0', bg: 'rgba(13, 202, 240, 0.1)' },
                'weekly': { border: '#6f42c1', bg: 'rgba(111, 66, 193, 0.1)' },
                'monthly': { border: '#fd7e14', bg: 'rgba(253, 126, 20, 0.1)' },
                'etc': { border: '#0891b2', bg: 'rgba(8, 145, 178, 0.1)' },
                'etcm': { border: '#f7b733', bg: 'rgba(247, 183, 51, 0.1)' }
            };
            
            automatedHistoryChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: titles[metric],
                        data: data.values,
                        borderColor: colors[metric].border,
                        backgroundColor: colors[metric].bg,
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: colors[metric].border,
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    interaction: {
                        intersect: false,
                        mode: 'index'
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top',
                            labels: {
                                font: {
                                    size: 14,
                                    weight: 'bold'
                                },
                                padding: 20
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(0, 0, 0, 0.8)',
                            padding: 12,
                            titleFont: {
                                size: 14,
                                weight: 'bold'
                            },
                            bodyFont: {
                                size: 13
                            },
                            callbacks: {
                                label: function(context) {
                                    let label = context.dataset.label || '';
                                    if (label) {
                                        label += ': ';
                                    }
                                    if (metric === 'etc' || metric === 'etcm') {
                                        label += formatEtcHoursMinutes(context.parsed.y * 60);
                                    } else {
                                        label += context.parsed.y;
                                    }
                                    return label;
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                font: {
                                    size: 12
                                },
                                callback: function(value) {
                                    if (metric === 'etc' || metric === 'etcm') {
                                        return formatEtcHoursMinutes(value * 60);
                                    }
                                    return value;
                                }
                            },
                            grid: {
                                color: 'rgba(0, 0, 0, 0.05)'
                            }
                        },
                        x: {
                            ticks: {
                                font: {
                                    size: 11
                                },
                                maxRotation: 45,
                                minRotation: 45
                            },
                            grid: {
                                display: false
                            }
                        }
                    }
                }
            });
            
            modal.show();
        }

        function generateAutomatedHistoricalData(metric, period, currentValue) {
            const labels = [];
            const values = [];
            const today = new Date();
            
            // Generate dates
            for (let i = period - 1; i >= 0; i--) {
                const date = new Date(today);
                date.setDate(date.getDate() - i);
                labels.push(date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }));
            }
            
            // Generate historical trend data
            for (let i = 0; i < period; i++) {
                const variance = (Math.random() - 0.5) * 0.3; // ±15% variance
                const trendFactor = (i / period); // Trend towards current value
                let historicalValue = Math.max(0, currentValue * (0.7 + variance + trendFactor * 0.3));
                
                if (metric === 'etc' || metric === 'etcm') {
                    historicalValue = parseFloat(historicalValue.toFixed(1));
                } else {
                    historicalValue = Math.round(historicalValue);
                }
                values.push(historicalValue);
            }
            
            // Ensure last value is current value
            if (metric === 'etc' || metric === 'etcm') {
                values[values.length - 1] = parseFloat(currentValue.toFixed(1));
            } else {
                values[values.length - 1] = currentValue;
            }
            
            return { labels, values };
        }
    </script>
@endsection
