@extends('layouts.vertical', ['title' => 'Task Manager', 'sidenav' => 'condensed'])

@section('css')
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>


    <style>
        /* ========================================
           MOBILE OPTIMIZED STYLES
           ======================================== */
        @media (max-width: 767.98px) {
            /* Statistics Cards - Mobile Grid Layout */
            .stats-row {
                display: grid !important;
                grid-template-columns: repeat(2, 1fr);
                gap: 12px;
                padding: 15px;
                margin-bottom: 15px !important;
            }
            
            .stats-row > div {
                width: 100%;
            }
            
            .stat-card {
                padding: 18px 15px !important;
                margin-bottom: 0 !important;
                border-radius: 16px !important;
                flex-direction: column !important;
                text-align: center !important;
                height: auto !important;
                min-height: 135px;
                justify-content: center !important;
                box-shadow: 0 4px 12px rgba(0,0,0,0.08) !important;
                border-left: 0 !important;
                border-top: 4px solid !important;
                background: white !important;
                position: relative;
                overflow: hidden;
            }
            
            .stat-card::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                opacity: 0.05;
                pointer-events: none;
            }
            
            .stat-card-blue::before {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            }
            
            .stat-card-cyan::before {
                background: linear-gradient(135deg, #0dcaf0 0%, #0891b2 100%);
            }
            
            .stat-card-red::before {
                background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            }
            
            .stat-card-green::before {
                background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            }
            
            .stat-card-yellow::before {
                background: linear-gradient(135deg, #f7b733 0%, #fc4a1a 100%);
            }
            
            .stat-card:hover {
                transform: none !important;
            }
            
            .stat-card:active {
                transform: scale(0.98) !important;
            }
            
            .stat-icon {
                width: 55px !important;
                height: 55px !important;
                font-size: 13px !important;
                margin: 0 auto 10px auto !important;
                border-radius: 14px !important;
                display: flex !important;
                align-items: center !important;
                justify-content: center !important;
                box-shadow: 0 4px 8px rgba(0,0,0,0.15) !important;
            }
            
            .stat-content {
                text-align: center !important;
                width: 100%;
                position: relative;
                z-index: 1;
            }
            
            .stat-label {
                font-size: 9px !important;
                margin-bottom: 4px !important;
                font-weight: 600 !important;
                letter-spacing: 0.3px !important;
            }
            
            .stat-value {
                font-size: 18px !important;
                margin-bottom: 2px !important;
                font-weight: 700 !important;
                line-height: 1.2 !important;
            }
            
            .stat-unit {
                font-size: 8px !important;
                font-weight: 600 !important;
                color: #8094ae !important;
                margin-top: 2px !important;
            }
            
            /* Hide desktop table on mobile */
            #tasks-table {
                display: none !important;
            }
            
            /* Show mobile card view */
            #mobile-tasks-view {
                display: block !important;
            }
            
            /* Mobile Filters - Better Layout */
            .filter-section {
                padding: 15px !important;
            }
            
            .filter-section .row {
                margin: 0 !important;
            }
            
            .filter-section .row > div {
                padding: 0 !important;
                margin-bottom: 12px !important;
            }
            
            .filter-section .form-label {
                font-size: 12px !important;
                font-weight: 600 !important;
                color: #667eea !important;
                margin-bottom: 6px !important;
            }
            
            .filter-section .form-select,
            .filter-section .form-control {
                font-size: 15px !important;
                padding: 12px 15px !important;
                border-radius: 10px !important;
                border: 2px solid #e3e6f0 !important;
                min-height: 48px !important;
            }
            
            .filter-section .form-select:focus,
            .filter-section .form-control:focus {
                border-color: #667eea !important;
                box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1) !important;
            }
            
            /* Mobile Search Box */
            #filter-search {
                font-size: 16px !important;
                padding: 14px 20px !important;
                border-radius: 25px !important;
                border: 2px solid #667eea !important;
                background: #f8f9fa !important;
            }
            
            #filter-search::placeholder {
                color: #adb5bd !important;
            }
            
            /* Quick Filter Chips */
            .mobile-quick-filters {
                display: flex;
                gap: 8px;
                overflow-x: auto;
                padding: 10px 15px;
                margin-bottom: 15px;
                -webkit-overflow-scrolling: touch;
                scrollbar-width: none;
            }
            
            .mobile-quick-filters::-webkit-scrollbar {
                display: none;
            }
            
            .quick-filter-chip {
                flex: 0 0 auto;
                padding: 8px 16px;
                border-radius: 20px;
                background: white;
                border: 2px solid #e3e6f0;
                font-size: 13px;
                font-weight: 600;
                color: #495057;
                white-space: nowrap;
                box-shadow: 0 2px 4px rgba(0,0,0,0.08);
            }
            
            .quick-filter-chip.active {
                background: #667eea;
                color: white;
                border-color: #667eea;
                box-shadow: 0 4px 8px rgba(102,126,234,0.3);
            }
            
            /* Mobile Action Buttons - Ultra Compact */
            .mobile-action-buttons {
                display: flex;
                gap: 6px;
                padding: 8px 12px;
                margin-bottom: 8px;
                overflow-x: auto;
                overflow-y: visible;
                -webkit-overflow-scrolling: touch;
                scrollbar-width: none;
            }

            .mobile-action-buttons .dropdown {
                position: static;
            }

            .mobile-action-buttons .dropdown-menu {
                z-index: 1080;
            }
            
            .mobile-action-buttons::-webkit-scrollbar {
                display: none;
            }
            
            .mobile-action-btn {
                flex: 0 0 auto;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 8px 14px;
                border-radius: 20px;
                border: none;
                text-decoration: none;
                color: white;
                font-weight: 500;
                font-size: 13px;
                white-space: nowrap;
                box-shadow: 0 1px 3px rgba(0,0,0,0.1);
                transition: transform 0.1s;
            }
            
            .mobile-action-btn:active {
                transform: scale(0.95);
            }
            
            .mobile-action-btn i {
                font-size: 16px;
            }
            
            .mobile-action-btn span {
                font-size: 13px;
            }
            
            .mobile-action-btn.btn-primary {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            }
            
            .mobile-action-btn.btn-success {
                background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            }
            
            .mobile-action-btn.btn-warning {
                background: linear-gradient(135deg, #f7b733 0%, #fc4a1a 100%);
                color: white;
            }
            
            .mobile-action-btn.btn-secondary {
                background: linear-gradient(135deg, #4a5568 0%, #6b7280 100%);
            }
            
            .mobile-action-btn.btn-info {
                background: linear-gradient(135deg, #0dcaf0 0%, #0891b2 100%);
            }

            .mobile-action-btn.btn-outline-secondary {
                background: #f8f9fa;
                color: #495057;
                border: 1px solid #ced4da;
            }
            .mobile-action-btn.btn-outline-secondary.active {
                background: #0d6efd;
                color: #fff;
                border-color: #0d6efd;
            }
            
            /* Selected count badge on mobile */
            #selected-count-mobile {
                display: none;
                background: #667eea;
                color: white;
                padding: 8px 15px;
                border-radius: 20px;
                font-size: 13px;
                text-align: center;
                margin: 0 15px 10px 15px;
            }
            
            /* Hide page title box on mobile (we have mobile header) */
            .page-title-box {
                display: none !important;
            }
            
            /* Card with action buttons */
            .task-card {
                border-radius: 0 !important;
                box-shadow: none !important;
                margin-bottom: 0 !important;
                border: none !important;
            }
            
            .task-card .card-body {
                padding: 0 !important;
                background: #f8f9fa !important;
            }
            
            /* Mobile page sections */
            .mobile-section-header {
                background: linear-gradient(90deg, rgba(102,126,234,0.1) 0%, rgba(118,75,162,0.1) 100%);
                padding: 8px 15px;
                margin: 0 -15px 10px -15px;
            }
            
            /* Improve filter section mobile */
            .filter-section {
                background: white !important;
                border-radius: 16px !important;
                margin: 0 15px 15px 15px !important;
                box-shadow: 0 2px 8px rgba(0,0,0,0.08) !important;
            }
            
            /* Content background */
            @media (max-width: 767.98px) {
                .content-page .content {
                    background: #f0f2f5 !important;
                }
            }
            
            /* Card adjustments */
            .card {
                border-radius: 12px !important;
                margin-bottom: 15px !important;
            }
            
            .card-header {
                padding: 12px 15px !important;
            }
            
            .card-body {
                padding: 15px !important;
            }
        }

        /* Assignor / assignee filter: Select2 aligned with form-select-sm */
        .filter-section .task-filter-user-select + .select2-container--bootstrap-5 .select2-selection {
            min-height: calc(1.5em + 0.5rem + 2px);
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
            border-radius: 0.25rem;
        }
        .filter-section .select2-container--bootstrap-5 .select2-selection--single .select2-selection__rendered {
            line-height: 1.5;
            padding-left: 0;
        }
        .filter-section .select2-container--bootstrap-5 .select2-selection--single .select2-selection__arrow {
            height: 100%;
        }
        .select2-container--bootstrap-5.select2-container--open {
            z-index: 1060;
        }

        /* Desktop: single-line toolbar (actions + filters) */
        @media (min-width: 768px) {
            .task-toolbar-wrap {
                display: flex;
                flex-wrap: nowrap;
                align-items: center;
                gap: 4px;
                padding: 4px 6px;
                margin-bottom: 0.5rem;
                background: #f8f9fa;
                border-radius: 8px;
                overflow: visible;
                position: relative;
                z-index: 20;
            }
            .task-toolbar-actions {
                display: flex;
                align-items: center;
                gap: 2px;
                flex: 0 0 auto;
                white-space: nowrap;
                position: relative;
                z-index: 30;
            }
            .task-toolbar-actions .btn-group {
                position: relative;
            }
            .task-toolbar-actions .btn-group.show,
            .task-toolbar-actions .btn-group .dropdown-menu.show {
                z-index: 1080;
            }
            .task-toolbar-actions .dropdown-menu {
                z-index: 1080;
            }
            .task-toolbar-actions .btn {
                padding: 0.2rem 0.4rem;
                font-size: 12px;
                line-height: 1.2;
            }
            .task-toolbar-actions .btn-group > .btn {
                padding: 0.2rem 0.45rem;
            }
            .task-toolbar-actions .task-playback-group .btn {
                width: 26px !important;
                height: 26px !important;
            }
            .task-toolbar-actions .task-playback-group .btn i {
                font-size: 14px !important;
            }
            .task-magnify-icon {
                width: 16px;
                height: 16px;
                object-fit: contain;
                display: inline-block;
                vertical-align: middle;
            }
            .task-toolbar-actions #filter-duplicates-btn {
                display: inline-flex;
                align-items: center;
                gap: 3px;
                white-space: nowrap;
            }
            .task-toolbar-actions #filter-duplicates-btn.active {
                background-color: #0d6efd !important;
                border-color: #0d6efd !important;
                color: #fff !important;
            }
            .task-toolbar-wrap .task-toolbar-filters {
                display: flex !important;
                flex: 1 1 auto;
                flex-wrap: nowrap;
                align-items: center;
                gap: 4px;
                min-width: 0;
                margin: 0 !important;
                padding: 0 !important;
                background: transparent !important;
                overflow-x: auto;
                overflow-y: visible;
            }
            .task-toolbar-wrap .task-toolbar-filters > .toolbar-field {
                flex: 1 1 0;
                min-width: 0;
                width: auto !important;
                max-width: none !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .task-toolbar-wrap .toolbar-field-search {
                flex: 1.3 1 72px;
                min-width: 64px;
            }
            .task-toolbar-wrap .toolbar-field-ca {
                flex: 0 0 58px;
                min-width: 52px;
                max-width: 68px;
            }
            .task-toolbar-wrap .toolbar-field-overdue {
                flex: 0 0 88px;
                min-width: 78px;
                max-width: 104px;
            }
            .task-toolbar-wrap .toolbar-field-group,
            .task-toolbar-wrap .toolbar-field-task {
                flex: 1 1 58px;
                min-width: 50px;
            }
            .task-toolbar-wrap .toolbar-field-select {
                flex: 1 1 68px;
                min-width: 62px;
            }
            .task-toolbar-wrap .form-control-sm,
            .task-toolbar-wrap .form-select-sm {
                font-size: 11px;
                padding: 0.15rem 0.3rem;
                min-height: 26px;
                height: 26px;
            }
            .task-toolbar-wrap .task-filter-user-select + .select2-container--bootstrap-5 {
                min-width: 0 !important;
                width: 100% !important;
            }
            .task-toolbar-wrap .task-filter-user-select + .select2-container--bootstrap-5 .select2-selection {
                min-height: 26px !important;
                padding: 0 0.3rem !important;
                font-size: 11px !important;
            }
            .task-toolbar-wrap .select2-container--bootstrap-5 .select2-selection--single .select2-selection__rendered {
                line-height: 24px !important;
                font-size: 11px !important;
            }
            .task-toolbar-wrap .select2-container--bootstrap-5 .select2-selection--single .select2-selection__arrow {
                height: 24px !important;
            }
            .task-toolbar-meta {
                flex: 0 0 auto;
                font-size: 11px;
                white-space: nowrap;
                color: #6c757d;
            }
        }

        @media (max-width: 767.98px) {
            .task-toolbar-wrap .task-toolbar-filters {
                background: #f8f9fa;
                border-radius: 8px;
            }
        }

        /* Filter bar: equal column widths on desktop, aligned row */
        .filter-section.filter-section-eq {
            align-items: center;
        }
        @media (min-width: 768px) {
            .filter-section-eq > .col-12 {
                flex: 1 1 0;
                min-width: 0;
                max-width: none;
                width: auto;
            }
        }
        
        /* Mobile Task Cards */
        #mobile-tasks-view {
            display: none; /* Hidden on desktop */
        }
        
        .mobile-task-card {
            background: white;
            border-radius: 12px;
            padding: 15px;
            margin-bottom: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            border-left: 4px solid;
            transition: all 0.3s ease;
        }
        
        .mobile-task-card:active {
            transform: scale(0.98);
        }
        
        .mobile-task-card.status-pending {
            border-left-color: #0dcaf0;
        }
        
        .mobile-task-card.status-inprogress {
            border-left-color: #ffc107;
        }
        
        .mobile-task-card.status-done {
            border-left-color: #28a745;
        }
        
        .mobile-task-card.status-overdue {
            border-left-color: #dc3545;
        }

        .mobile-task-card.mobile-task-card-auto {
            background: #fffbea;
            border-left-color: #ffc107;
        }
        .mobile-task-card.mobile-task-card-ate {
            background: #ffe4ef;
            border-left-color: #ec4899;
        }
        
        .mobile-task-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 10px;
        }
        
        .mobile-task-title {
            font-size: 15px;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
            line-height: 1.4;
        }
        
        .mobile-task-meta {
            display: flex;
            flex-wrap: nowrap;
            gap: 8px;
            margin-bottom: 10px;
            align-items: center;
        }
        
        .mobile-task-badge {
            font-size: 11px;
            padding: 4px 10px;
            border-radius: 12px;
            font-weight: 600;
            text-shadow: none;
            white-space: nowrap;
        }
        
        /* Better badge colors with good contrast */
        .badge.bg-info {
            background-color: #0dcaf0 !important;
            color: #000 !important; /* Dark text for light blue */
        }
        
        .badge.bg-warning {
            background-color: #ffc107 !important;
            color: #000 !important; /* Dark text for yellow */
        }
        
        .badge.bg-success {
            background-color: #198754 !important; /* Darker green */
            color: #fff !important;
        }
        
        .badge.bg-primary {
            background-color: #0d6efd !important;
            color: #fff !important;
        }
        
        .badge.bg-danger {
            background-color: #dc3545 !important;
            color: #fff !important;
        }
        
        .badge.bg-secondary {
            background-color: #6c757d !important;
            color: #fff !important;
        }
        
        .badge.bg-dark {
            background-color: #212529 !important;
            color: #fff !important;
        }
        
        .mobile-task-info {
            font-size: 13px;
            color: #6c757d;
            margin-bottom: 8px;
        }
        
        .mobile-task-info i {
            margin-right: 5px;
            font-size: 14px;
        }
        
        .mobile-task-actions {
            display: flex;
            gap: 8px;
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid #f0f0f0;
        }
        
        .mobile-task-actions .btn {
            flex: 1;
            font-size: 13px;
            padding: 8px 12px;
            border-radius: 8px;
        }
        
        /* Priority badges with STRONG contrast */
        /* Urgent (stored as `high`) uses orange so it pops above normal/low and signals action. */
        .mobile-priority-high {
            background: #fd7e14 !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            box-shadow: 0 2px 4px rgba(253, 126, 20, 0.4);
        }
        
        .mobile-priority-medium {
            background: #fd7e14 !important;
            color: #ffffff !important;
            font-weight: 600 !important;
            box-shadow: 0 2px 4px rgba(253, 126, 20, 0.3);
        }
        
        .mobile-priority-normal {
            background: #0d6efd !important;
            color: #ffffff !important;
            font-weight: 600 !important;
            box-shadow: 0 2px 4px rgba(13, 110, 253, 0.3);
        }
        
        .mobile-priority-low {
            background: #198754 !important;
            color: #ffffff !important;
            font-weight: 600 !important;
            box-shadow: 0 2px 4px rgba(25, 135, 84, 0.3);
        }
        
        /* Pull to refresh hint */
        .pull-to-refresh-hint {
            text-align: center;
            padding: 10px;
            color: #6c757d;
            font-size: 12px;
        }
        
        /* Loading spinner for mobile */
        .mobile-loading {
            text-align: center;
            padding: 40px 20px;
        }
        
        .mobile-loading-spinner {
            width: 40px;
            height: 40px;
            border: 4px solid #f3f3f3;
            border-top-color: #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 15px;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Empty state for mobile */
        .mobile-empty-state {
            text-align: center;
            padding: 60px 20px;
        }
        
        .mobile-empty-state i {
            font-size: 64px;
            color: #e0e0e0;
            margin-bottom: 20px;
        }
        
        .mobile-empty-state h5 {
            color: #6c757d;
            margin-bottom: 10px;
        }
        
        .mobile-empty-state p {
            color: #adb5bd;
            font-size: 14px;
        }
        
        /* Statistics Cards - slim compact row (desktop) */
        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 8px 10px;
            margin-bottom: 0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06), 0 1px 2px rgba(0, 0, 0, 0.04);
            display: flex;
            align-items: center;
            transition: all 0.2s ease;
            border-left: 3px solid !important;
            border-right: none !important;
            border-top: none !important;
            border-bottom: none !important;
            min-height: 0;
            position: relative;
            overflow: hidden;
            width: 100%;
            height: 100%;
        }

        .stat-card:hover {
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1), 0 2px 4px rgba(0, 0, 0, 0.06);
            transform: translateY(-1px);
        }

        .stat-icon {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 8px;
            font-size: 16px;
            color: white;
            flex-shrink: 0;
        }

        /* Hide the icon square on all task stat cards. */
        .stat-card .stat-icon {
            display: none !important;
        }

        .stat-content {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 0;
        }

        /* Keep all stat cards in one line; no scrolling - uniform widths */
        .stats-row.flex-nowrap {
            overflow-x: hidden;
            overflow-y: hidden;
            gap: 0;
            margin-left: -10px;
            margin-right: -10px;
        }
        .stats-row.flex-nowrap > .col {
            min-width: 0;
            flex: 1 1 0;
            padding-left: 10px;
            padding-right: 10px;
            display: flex;
        }
        
        /* Ensure all stat cards have consistent styling and equal height */
        .stats-row.flex-nowrap > .col > .stat-card {
            width: 100%;
            border-left: 3px solid !important;
            border-right: none !important;
            border-top: none !important;
            border-bottom: none !important;
        }

        .stat-label {
            font-size: 8px;
            font-weight: 600;
            color: #6c757d;
            letter-spacing: 0.35px;
            margin-bottom: 1px;
            text-transform: uppercase;
            line-height: 1.15;
        }

        .stat-value {
            font-size: 17px;
            font-weight: 700;
            color: #2c3e50;
            line-height: 1.15;
            margin-bottom: 0;
        }

        .stat-unit {
            font-size: 8px;
            color: #6c757d;
            margin-top: 1px;
            line-height: 1.2;
            font-weight: 500;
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

        /* Select user - icon before TOTAL */

        /* R&R - Roles & Responsibilities (separate badge card, custom icon) */
        .stat-card-rr {
            border-left-color: #0d9488;
        }
        .stat-card-rr .stat-icon {
            background: transparent;
        }
        .stat-card-rr .stat-icon.stat-icon-img {
            width: 42px;
            height: 42px;
            min-width: 42px;
            min-height: 42px;
            padding: 4px;
            border-radius: 8px;
        }
        .stat-card-rr .stat-icon-image {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }
        .stat-icon-img {
            padding: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .stat-icon-image {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        /* Teal - ATC */
        .stat-card-teal {
            border-left-color: #20c997;
        }
        .stat-card-teal .stat-icon {
            background: linear-gradient(135deg, #0ba360 0%, #3cba92 100%);
        }

        /* Performance average score (distinct from stat-card-purple / Done ATC) */
        .stat-card-perf-score {
            border-left-color: #5b21b6;
        }
        .stat-card-perf-score .stat-icon {
            background: linear-gradient(135deg, #7c3aed 0%, #a855f7 100%);
        }

        /* Red Missed */
        .stat-card-red-missed {
            border-left-color: #dc3545;
        }
        .stat-card-red-missed .stat-icon {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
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

        /* ── Solid colored "pill" badges (match the forecast summary badge UI) ──
           Flat solid background per card, centered compact label+value, no white
           card / left-accent / shadow. */
        .stats-row .stat-card,
        .stats-row.flex-nowrap > .col > .stat-card {
            border: none !important;
            border-radius: 8px;
            box-shadow: none;
            justify-content: center;
            text-align: center;
            padding: 6px 8px;
            color: #fff;
        }
        .stats-row .stat-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.18);
        }
        .stats-row .stat-content {
            flex-direction: row;
            flex-wrap: nowrap;
            align-items: baseline;
            justify-content: center;
            column-gap: 5px;
            row-gap: 0;
            white-space: nowrap;
        }
        .stats-row .stat-card .stat-label,
        .stats-row .stat-card .stat-value,
        .stats-row .stat-card .stat-unit {
            color: inherit !important;
        }
        .stats-row .stat-card .stat-label {
            font-size: 13px;
            opacity: 0.95;
            margin-bottom: 0;
            white-space: nowrap;
        }
        .stats-row .stat-card .stat-value {
            font-size: 13px;
            white-space: nowrap;
        }
        /* Keep label + value on the same line. */
        .stats-row .stat-card .stat-unit {
            flex-basis: 100%;
            font-size: 8px;
        }

        /* Solid backgrounds per metric colour. */
        .stats-row .stat-card-blue        { background: #3b7ddd !important; }
        .stats-row .stat-card-cyan        { background: #0dcaf0 !important; }
        .stats-row .stat-card-red         { background: #dc3545 !important; }
        .stats-row .stat-card-green       { background: #28a745 !important; }
        .stats-row .stat-card-yellow      { background: #f0ad4e !important; }
        .stats-row .stat-card-teal        { background: #20c997 !important; }
        .stats-row .stat-card-perf-score  { background: #7c3aed !important; }
        .stats-row .stat-card-red-missed  { background: #dc3545 !important; }
        .stats-row .stat-card-orange      { background: #fd7e14 !important; }
        .stats-row .stat-card-purple      { background: #6610f2 !important; }
        .stats-row .stat-card-ca          { background: #ffffff !important; border: 1px solid #dc3545; }
        .stats-row .stat-card-ca .stat-label,
        .stats-row .stat-card-ca .stat-value {
            color: #b71c1c !important;
        }
        .stat-card-ca {
            border-left-color: #dc3545;
            cursor: pointer;
        }
        .stats-row .stat-card-red.filter-overdue-active {
            outline: 2px solid #fff;
            outline-offset: 2px;
            box-shadow: 0 0 0 3px #dc3545;
        }
        .task-stat-trigger[data-metric="overdue"] {
            user-select: none;
            -webkit-user-select: none;
        }
        .stat-card-ca .stat-icon {
            background: transparent;
        }
        .stat-card-ca .stat-icon.stat-icon-img {
            width: 42px;
            height: 42px;
            min-width: 42px;
            min-height: 42px;
            padding: 0;
            border-radius: 50%;
            overflow: hidden;
        }

        /* Lighter fills read better with dark text (mirrors the forecast badges). */
        .stats-row .stat-card-cyan,
        .stats-row .stat-card-yellow,
        .stats-row .stat-card-teal,
        .stats-row .stat-card-green {
            color: #1f2d3d;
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
            .stat-card-rr .stat-icon.stat-icon-img {
                width: 48px;
                height: 48px;
                min-width: 48px;
                min-height: 48px;
            }
        }
        
        /* Clean table shell — horizontal scroll lives on .table-wrapper (Tabulator syncs header in .tabulator-tableholder) */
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
            background-color: #f8f9fa !important;
            border-bottom: 2px solid #e9ecef !important;
        }

        .tabulator .tabulator-header .tabulator-col {
            background-color: #f8f9fa !important;
            border-right: 1px solid #e9ecef !important;
            padding: 12px 8px !important;
        }

        .tabulator .tabulator-header .tabulator-col .tabulator-col-content {
            padding: 0 !important;
        }

        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            font-weight: 600 !important;
            color: #495057 !important;
            font-size: calc(13px * 0.9) !important; /* ~10% smaller than 13px */
            text-transform: uppercase;
        }

        /* ETC / ATC: stacked letters in header (override row uppercase for these) */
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

        /* Center header titles without overriding .tabulator-col-content display (breaks column sync) */
        #tasks-table .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            text-align: center !important;
        }
        /* Sort triangle only (.tabulator-arrow is border-drawn); hide sorter box, keep title + column sort */
        #tasks-table .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-sorter {
            display: none !important;
        }
        #tasks-table .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-content .tabulator-col-title {
            padding-right: 0 !important;
        }

        /* Autofit-style narrow cols (see widthGrow:0 + cssClass on column defs) */
        #tasks-table .tabulator-header .tabulator-col.tasks-col-time-compact,
        #tasks-table .tabulator-row .tabulator-cell.tasks-col-time-compact {
            padding: 8px 3px !important;
        }
        #tasks-table .tabulator-header .tabulator-col.tasks-col-link-icon,
        #tasks-table .tabulator-row .tabulator-cell.tasks-col-link-icon {
            padding: 6px 2px !important;
        }
        #tasks-table .tabulator-header .tabulator-col.tasks-col-priority-compact,
        #tasks-table .tabulator-row .tabulator-cell.tasks-col-priority-compact {
            padding: 6px 2px !important;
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
        
        /* Automated task rows - alternating yellow/light-yellow background */
        #tasks-table .tabulator-row.automated-task {
            background-color: #fffbea !important;
        }

        #tasks-table .tabulator-row.automated-task.alt,
        #tasks-table .tabulator-row.automated-task.tabulator-row-even {
            background-color: #fff7cc !important;
        }

        #tasks-table .tabulator-row.automated-task .tabulator-cell {
            background-color: #fffbea !important;
        }

        #tasks-table .tabulator-row.automated-task.alt .tabulator-cell,
        #tasks-table .tabulator-row.automated-task.tabulator-row-even .tabulator-cell {
            background-color: #fff7cc !important;
        }
        
        #tasks-table .tabulator-row.automated-task:hover {
            background-color: #fef3c7 !important;
        }

        #tasks-table .tabulator-row.automated-task:hover .tabulator-cell {
            background-color: #fef3c7 !important;
        }

        /* Auto-deleted missed tasks are view-only: no checkbox. */
        #tasks-table .tabulator-row.missed-archived input[type="checkbox"] {
            display: none;
        }

        /* Tasks created by an ATE (Auto Task Event) rule - light pink */
        #tasks-table .tabulator-row.ate-task,
        #tasks-table .tabulator-row.ate-task .tabulator-cell {
            background-color: #ffe4ef !important;
        }

        #tasks-table .tabulator-row.ate-task.tabulator-row-even,
        #tasks-table .tabulator-row.ate-task.tabulator-row-even .tabulator-cell {
            background-color: #ffd9e8 !important;
        }

        #tasks-table .tabulator-row.ate-task:hover,
        #tasks-table .tabulator-row.ate-task:hover .tabulator-cell {
            background-color: #ffc9de !important;
        }

        .tabulator-row .tabulator-cell {
            border-right: 1px solid #e9ecef !important;
            padding: 12px 8px !important;
            color: #495057;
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

        .status-monitor {
            background-color: #ccfbf1;
            color: #115e59;
            border: 1px solid #5eead4;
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
            background-color: #198754;
            color: #ffffff;
            border: 1px solid #146c43;
            box-shadow: 0 2px 4px rgba(25, 135, 84, 0.3);
        }

        .priority-normal {
            background-color: #0d6efd;
            color: #ffffff;
            border: 1px solid #0a58ca;
            box-shadow: 0 2px 4px rgba(13, 110, 253, 0.3);
        }

        .priority-medium {
            background-color: #fd7e14;
            color: #ffffff;
            border: 1px solid #ca6510;
            box-shadow: 0 2px 4px rgba(253, 126, 20, 0.3);
        }

        /* Urgent (stored as `high`) — orange background so urgent tasks stand out. */
        .priority-high {
            background-color: #fd7e14;
            color: #ffffff;
            border: 1px solid #ca6510;
            box-shadow: 0 2px 4px rgba(253, 126, 20, 0.4);
        }

        /* Action Icon Buttons (view / edit / delete — 25% smaller than previous 16px/36px) */
        .action-btn-icon {
            padding: 6px 8px;
            font-size: 12px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            margin: 0 3px;
            display: inline-block;
            text-align: center;
            width: 27px;
            height: 27px;
            line-height: 15px;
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

        .action-btn-delete {
            background-color: #dc3545;
            color: white;
        }

        .action-btn-delete:hover {
            background-color: #bb2d3b;
        }

        .action-btn-subtasks {
            background-color: #4facfe;
            color: white;
        }

        .action-btn-subtasks:hover {
            background-color: #3b9de8;
        }

        .action-btn-links {
            background-color: #20c997;
            color: white;
        }

        .action-btn-links:hover {
            background-color: #1aa179;
        }

        .action-btn-automate {
            background-color: #fd7e14;
            color: white;
        }

        .action-btn-automate:hover {
            background-color: #e96b02;
        }

        #convertAutomatedModal .ca-freq-btn,
        #convertAutomatedModal .ca-day-btn,
        #convertAutomatedModal .ca-date-btn {
            border: none;
            font-weight: 600;
            border-radius: 4px;
            padding: 0;
            background: #e9ecef;
            color: #495057;
        }
        #convertAutomatedModal .ca-freq-btn { width: 40px; height: 32px; font-size: 11px; }
        #convertAutomatedModal .ca-day-btn { width: 35px; height: 32px; font-size: 10px; }
        #convertAutomatedModal .ca-date-btn { width: 30px; height: 28px; font-size: 10px; }
        #convertAutomatedModal .ca-freq-btn.active,
        #convertAutomatedModal .ca-day-btn.active,
        #convertAutomatedModal .ca-date-btn.active {
            background: #fd7e14;
            color: #fff;
        }

        .action-btn-delete-disabled {
            background-color: #e9ecef !important;
            color: #adb5bd !important;
            opacity: 0.5 !important;
            cursor: not-allowed !important;
            pointer-events: none;
        }

        /* The disabled button ignores the mouse, so the wrapper carries the hover tooltip. */
        .action-btn-lock-wrap {
            display: inline-flex;
            cursor: not-allowed;
        }

        .action-btn-delete-disabled:hover {
            transform: none !important;
            box-shadow: none !important;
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
            padding: 12px 14px 14px;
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
            white-space: nowrap !important;
        }

        .status-select:focus {
            box-shadow: none !important;
        }

        /* Status dropdown inside the Add / Edit Task side panel (full width, readable size) */
        #tf_status.status-select {
            width: 100%;
            font-size: 12px !important;
            border: none !important;
            padding: 6px 12px !important;
        }

        .status-select option {
            padding: 10px;
        }

        .task-status-wrap {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            max-width: 100%;
        }
        .task-status-wrap .status-select {
            width: auto;
            min-width: 78px;
            flex: 0 0 auto;
        }
        .task-done-when {
            font-size: 11px;
            font-weight: 650;
            color: #166534;
            white-space: nowrap;
            line-height: 1.15;
        }

        /* Task playback (Assignor / Assignee step-through - above filters) */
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
    
    /* Stat card clickable effects */
    .stat-card {
        cursor: pointer;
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
    
    .stat-card::after {
        content: '\f201';
        font-family: 'Material Design Icons';
        position: absolute;
        top: 8px;
        right: 8px;
        font-size: 14px;
        opacity: 0.6;
    }
    
    /* History chart modal styling */
    #taskHistoryChartModal {
        z-index: 9999 !important;
    }
    
    #taskHistoryChartModal .modal-dialog {
        z-index: 10000 !important;
    }
    
    #taskHistoryChartModal .modal-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
    }
    
    #taskHistoryChartModal .btn-outline-primary.active {
        background-color: #0d6efd;
        color: white;
    }

    /* Full-width, top-aligned chart modals */
    .modal-chart-wide {
        max-width: 100% !important;
        width: 100% !important;
        margin: 0 !important;
    }
    .modal-chart-wide .modal-content {
        border-radius: 0;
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

    /* Today Deleted modal — yellow row when deletion was made by the automated system */
    .task-auto-del-dot {
        display: inline-block;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: #dc3545;
        cursor: help;
        vertical-align: middle;
        box-shadow: 0 0 0 2px rgba(220, 53, 69, 0.2);
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .task-auto-del-dot:hover {
        transform: scale(1.2);
        box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.35);
    }
    .task-auto-del-hit {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 28px;
        cursor: help;
        vertical-align: middle;
    }
    #task-auto-del-float-tip {
        position: fixed;
        z-index: 99999;
        padding: 8px 12px;
        background: rgba(33, 37, 41, 0.96);
        color: #fff;
        font-size: 12px;
        line-height: 1.45;
        border-radius: 8px;
        max-width: 320px;
        pointer-events: none;
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.25);
        display: none;
        white-space: normal;
        text-align: left;
    }

    #todayDeletedModal .today-deleted-row-auto > td {
        background-color: #fff3cd !important; /* Bootstrap "warning" subtle yellow */
        border-left: 3px solid #ffc107;
    }
    #todayDeletedModal .today-deleted-row-auto:hover > td {
        background-color: #ffeeba !important;
    }
    #todayDeletedModal .today-deleted-row-auto > td:first-child {
        border-left: 4px solid #ffc107 !important;
    }

    /* Today Deleted modal — green row when an automated task was completed (Done) and auto-archived */
    #todayDeletedModal .today-deleted-row-done > td {
        background-color: #d1e7dd !important; /* Bootstrap "success" subtle green */
        border-left: 3px solid #198754;
    }
    #todayDeletedModal .today-deleted-row-done:hover > td {
        background-color: #badbcc !important;
    }
    #todayDeletedModal .today-deleted-row-done > td:first-child {
        border-left: 4px solid #198754 !important;
    }

    #tf_screenshot_paste {
        border: 1px dashed #667eea;
        background: #f8f9ff;
        cursor: text;
        font-size: 11px;
        color: #5b6abf;
        line-height: 1.4;
    }
    #tf_screenshot_paste:focus {
        outline: 2px solid #667eea;
        background: #eef2ff;
    }
    .tf-ss-thumb {
        position: relative;
        width: 72px;
        height: 72px;
        border-radius: 6px;
        overflow: hidden;
        border: 1px solid #dee2e6;
        background: #fff;
    }
    .tf-ss-thumb img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .tf-ss-thumb .tf-ss-remove {
        position: absolute;
        top: 2px;
        right: 2px;
        width: 18px;
        height: 18px;
        line-height: 16px;
        padding: 0;
        border: 0;
        border-radius: 50%;
        background: #dc3545;
        color: #fff;
        font-size: 12px;
        cursor: pointer;
    }

    /* ============================================================
       MOBILE REDESIGN (phones, <768px). Kept last so it overrides the
       earlier mobile rules above. Desktop is untouched.
       ============================================================ */
    @media (max-width: 767.98px) {
        html, body { overflow-x: clip; max-width: 100%; }

        /* Shared topbar: it was stacking on top of the fixed mobile header and
           overflowing the screen. Turn it into a swipeable shortcut strip that
           sits directly below the mobile header. */
        .navbar-custom {
            position: static !important;
            margin-top: 56px;
            height: auto !important;
            min-height: 0 !important;
            padding: 0 !important;
            background: #fff;
            border-bottom: 1px solid #e9ecef;
            box-shadow: none !important;
        }
        .navbar-custom .topbar {
            display: flex !important;
            flex-wrap: nowrap !important;
            align-items: center;
            gap: 10px;
            height: auto !important;
            padding: 8px 12px !important;
            overflow-x: auto;
            overflow-y: hidden;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
        }
        .navbar-custom .topbar::-webkit-scrollbar { display: none; }
        .navbar-custom .topbar > *,
        .navbar-custom .topbar-brand-row,
        .navbar-custom .topbar-menu { flex: 0 0 auto; flex-wrap: nowrap !important; }
        .navbar-custom .topbar-brand-row { gap: 8px !important; }
        .navbar-custom .button-toggle-menu,
        .navbar-custom .logo-topbar { display: none !important; }
        .navbar-custom .topbar-menu { margin: 0; padding: 0; gap: 8px !important; }

        /* Content now starts right under the strip (no 71px spacer) */
        body .content-page .content { padding-top: 6px !important; }

        /* Edge-to-edge: the theme stacks ~32px of padding per side on phones */
        body .content-page { padding-left: 0 !important; padding-right: 0 !important; }
        body .content-page .container-fluid { padding-left: 0 !important; padding-right: 0 !important; }
        body .content-page .container-fluid > .row { margin-left: 0 !important; margin-right: 0 !important; }
        body .content-page .container-fluid > .row > .col-12 { padding-left: 0 !important; padding-right: 0 !important; }

        /* Mobile header already shows the page title */
        .row:has(> .col-12 > .page-title-box) { display: none !important; }

        /* Global floating buttons cover the list on phones: keep them behind one launcher */
        body:not(.tasks-fabs-open) #penaltyFab,
        body:not(.tasks-fabs-open) #salaryFab,
        body:not(.tasks-fabs-open) #kpiFab,
        body:not(.tasks-fabs-open) #mrqFab { display: none !important; }
        .mobile-fab-launcher {
            position: fixed;
            right: 12px;
            bottom: calc(80px + env(safe-area-inset-bottom, 0px));
            z-index: 1041;
            width: 46px;
            height: 46px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 0;
            border-radius: 50%;
            background: #2c3e50;
            color: #fff;
            font-size: 22px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
        }
        body.tasks-fabs-open .mobile-fab-launcher { background: #dc3545; }

        /* ---- Stats: swipeable pill strip ---- */
        .stats-row.mobile-stats-strip {
            display: flex !important;
            flex-wrap: nowrap !important;
            gap: 8px;
            margin: 0 !important;
            padding: 8px 12px 4px !important;
            overflow-x: auto;
            overflow-y: hidden;
            scroll-snap-type: x proximity;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
        }
        .stats-row.mobile-stats-strip::-webkit-scrollbar { display: none; }
        .stats-row.mobile-stats-strip > .col {
            flex: 0 0 auto !important;
            width: auto !important;
            max-width: none !important;
            padding: 0 !important;
            scroll-snap-align: start;
        }
        .stats-row.mobile-stats-strip .stat-card {
            min-width: 88px;
            min-height: 0 !important;
            height: auto !important;
            padding: 8px 14px !important;
            margin: 0 !important;
            border-radius: 12px !important;
            border-top: 0 !important;
            flex-direction: column !important;
            align-items: center !important;
            justify-content: center !important;
            text-align: center !important;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.14) !important;
        }
        .stats-row.mobile-stats-strip .stat-card::before { display: none; }
        .stats-row.mobile-stats-strip .stat-card-ca { border: 1.5px solid #dc3545 !important; }
        .stats-row.mobile-stats-strip .stat-content {
            flex-direction: column !important;
            align-items: center !important;
            gap: 0 !important;
        }
        .stats-row.mobile-stats-strip .stat-label {
            font-size: 10px !important;
            letter-spacing: 0.4px !important;
            white-space: nowrap;
            margin: 0 !important;
        }
        .stats-row.mobile-stats-strip .stat-value {
            font-size: 20px !important;
            line-height: 1.15 !important;
            margin: 0 !important;
        }

        /* ---- Action buttons ---- */
        .task-magnify-icon { width: 16px; height: 16px; object-fit: contain; display: inline-block; vertical-align: middle; }
        .mobile-action-buttons { padding: 8px 12px 6px; margin-bottom: 0; }
        .mobile-action-btn { min-height: 38px; }
        .mobile-action-btn.btn-add-task {
            background: linear-gradient(135deg, #ff7a45 0%, #ee0979 100%);
            font-weight: 700;
        }

        /* ---- Quick filter chips ---- */
        .mobile-quick-filters { padding: 6px 12px 10px; margin-bottom: 0; }

        /* ---- Search + collapsible filters ---- */
        .task-toolbar-wrap { padding: 0; }
        .filter-section.task-toolbar-filters {
            --bs-gutter-x: 0;
            --bs-gutter-y: 0;
            display: grid !important;
            grid-template-columns: 1fr 1fr;
            gap: 10px !important;
            margin: 0 12px 12px !important;
            padding: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            border-radius: 16px !important;
        }
        .filter-section.task-toolbar-filters.mobile-filters-open {
            padding: 12px !important;
            background: #fff !important;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08) !important;
        }
        .filter-section.task-toolbar-filters > .toolbar-field {
            width: auto !important;
            max-width: none !important;
            margin: 0 !important;
            padding: 0 !important;
            min-width: 0;
        }
        .filter-section.task-toolbar-filters > .toolbar-field:not(.toolbar-field-search) { display: none; }
        .filter-section.task-toolbar-filters.mobile-filters-open > .toolbar-field:not(.toolbar-field-search) { display: block; }
        .filter-section.task-toolbar-filters > .toolbar-field-search { grid-column: 1 / -1; position: relative; }
        .filter-section.task-toolbar-filters > .toolbar-field:has(#filter-assignor),
        .filter-section.task-toolbar-filters > .toolbar-field:has(#filter-assignee),
        .filter-section.task-toolbar-filters > .toolbar-field:last-child { grid-column: 1 / -1; }

        .task-toolbar-filters .form-select,
        .task-toolbar-filters .form-control {
            font-size: 14px !important;
            min-height: 44px !important;
            height: auto;
            padding: 8px 12px !important;
            border-radius: 10px !important;
        }
        .task-toolbar-filters #filter-search {
            font-size: 15px !important;
            min-height: 46px !important;
            padding: 10px 56px 10px 18px !important;
            border-radius: 24px !important;
            background: #fff !important;
            box-shadow: 0 2px 8px rgba(102, 126, 234, 0.12);
        }
        .filter-section.task-toolbar-filters .task-filter-user-select + .select2-container--bootstrap-5 {
            width: 100% !important;
        }
        .filter-section.task-toolbar-filters .task-filter-user-select + .select2-container--bootstrap-5 .select2-selection {
            min-height: 44px !important;
            padding: 8px 12px !important;
            font-size: 14px !important;
            border: 2px solid #e3e6f0 !important;
            border-radius: 10px !important;
        }
        .mobile-filter-toggle {
            position: absolute;
            right: 6px;
            top: 50%;
            transform: translateY(-50%);
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 0;
            border-radius: 50%;
            background: #eef0ff;
            color: #667eea;
            font-size: 20px;
            padding: 0;
        }
        .mobile-filter-toggle.has-active,
        .mobile-filters-open .mobile-filter-toggle { background: #667eea; color: #fff; }
        .mobile-filter-badge {
            position: absolute;
            top: -4px;
            right: -4px;
            min-width: 18px;
            height: 18px;
            padding: 0 5px;
            border-radius: 9px;
            background: #dc3545;
            color: #fff;
            font-size: 10px;
            font-weight: 700;
            line-height: 18px;
            text-align: center;
        }
        .mobile-filter-badge[hidden] { display: none; }

        /* ---- Task cards ---- */
        .pull-to-refresh-hint { padding: 4px; }
        .mobile-results-count {
            padding: 0 16px 6px;
            font-size: 12px;
            font-weight: 600;
            color: #6c757d;
            letter-spacing: 0.3px;
        }
        #mobile-tasks-container { padding: 0 12px calc(96px + env(safe-area-inset-bottom, 0px)); }
        .mobile-task-card { padding: 14px; margin-bottom: 10px; overflow-wrap: anywhere; }
        .mobile-task-meta { flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
        .mobile-task-info {
            display: flex;
            flex-wrap: wrap;
            gap: 4px 14px;
            margin-bottom: 4px;
            font-size: 12.5px;
        }
        .mobile-task-info > div { display: flex; align-items: center; margin: 0; white-space: nowrap; }
        .mobile-task-actions .btn { min-height: 40px; padding: 8px 6px; }
    }

    /* ============================================================
       MINIMAL APP-STYLE LOOK (phones only) - same language as the
       mobile Create Task screen: slim app bar + bottom tab bar,
       quiet chips, flat cards, soft tinted actions.
       ============================================================ */
    @media (max-width: 767.98px) {
        /* Only the app bar on top; navigation lives in the bottom tab bar + menu */
        .navbar-custom { display: none !important; }
        body .content-page .content { padding-top: 62px !important; background: #f6f7fb !important; }

        /* Stats: smaller pills */
        .stats-row.mobile-stats-strip { padding: 4px 16px 2px !important; gap: 8px; scroll-padding-left: 16px; }
        .stats-row.mobile-stats-strip .stat-card {
            min-width: 74px;
            padding: 6px 12px !important;
            border-radius: 12px !important;
            box-shadow: none !important;
        }
        .stats-row.mobile-stats-strip .stat-label { font-size: 9px !important; }
        .stats-row.mobile-stats-strip .stat-value { font-size: 17px !important; }

        /* Actions: quiet outlined chips, one solid primary */
        .mobile-action-buttons { padding: 10px 16px 4px; gap: 8px; }
        .mobile-action-btn,
        .mobile-action-btn.btn-primary,
        .mobile-action-btn.btn-success,
        .mobile-action-btn.btn-warning,
        .mobile-action-btn.btn-outline-secondary {
            min-height: 36px;
            padding: 6px 14px;
            background: #fff !important;
            color: #374151 !important;
            border: 1px solid #e5e7eb !important;
            box-shadow: none;
            font-weight: 600;
        }
        .mobile-action-btn i { color: #667eea; }
        .mobile-action-btn.btn-add-task {
            background: #667eea !important;
            color: #fff !important;
            border-color: #667eea !important;
        }
        .mobile-action-btn.btn-add-task i { color: #fff; }

        /* Quick filter chips */
        .mobile-quick-filters { padding: 6px 16px 10px; }
        .quick-filter-chip { padding: 6px 14px; font-size: 13px; border-width: 1px; box-shadow: none; }
        .quick-filter-chip.active { box-shadow: none; }

        /* Search + filter panel */
        .filter-section.task-toolbar-filters { margin: 0 16px 12px !important; }
        .task-toolbar-filters #filter-search {
            border: 1px solid #e5e7eb !important;
            box-shadow: none;
        }
        .task-toolbar-filters #filter-search:focus { border-color: #667eea !important; }

        /* List chrome */
        .pull-to-refresh-hint { display: none; }
        .mobile-results-count { padding: 0 20px 6px; font-weight: 600; font-size: 12px; color: #8a94a6; text-transform: uppercase; letter-spacing: 0.6px; }
        #mobile-tasks-container { padding-left: 16px; padding-right: 16px; }

        /* Cards: flat, hairline border, thin status accent */
        .mobile-task-card {
            border: 1px solid #eceef3;
            border-left-width: 4px;
            border-radius: 16px;
            box-shadow: none;
            padding: 14px 14px 10px;
        }
        .mobile-task-card.mobile-task-card-auto {
            background: #fffbea;
            border-left-color: #ffc107;
        }
        .mobile-task-card.mobile-task-card-ate {
            background: #ffe4ef;
            border-left-color: #ec4899;
        }
        .mobile-task-title { font-size: 15px; font-weight: 600; color: #1f2937; }
        .mobile-task-badge { font-size: 10.5px; padding: 3px 9px; }
        .mobile-task-info { color: #8a94a6; }
        .mobile-task-actions { border-top: 0; margin-top: 6px; padding-top: 4px; gap: 6px; }

        /* Soft tinted actions instead of 4 outlined boxes */
        .mobile-task-actions .btn,
        .mobile-task-actions .btn:hover,
        .mobile-task-actions .btn:active,
        .mobile-task-actions .btn:focus {
            border: 0;
            border-radius: 10px;
            min-height: 38px;
            font-size: 12.5px;
            font-weight: 600;
            background: #f3f4f6;
            color: #4b5563;
            box-shadow: none;
        }
        .mobile-task-actions .btn-outline-primary,
        .mobile-task-actions .btn-outline-primary:hover,
        .mobile-task-actions .btn-outline-primary:active { background: #eef0ff; color: #4f5fd6; }
        .mobile-task-actions .btn-outline-success,
        .mobile-task-actions .btn-outline-success:hover,
        .mobile-task-actions .btn-outline-success:active { background: #e8f7ee; color: #157347; }
        .mobile-task-actions .btn-outline-danger,
        .mobile-task-actions .btn-outline-danger:hover,
        .mobile-task-actions .btn-outline-danger:active { background: #fdecec; color: #b02a37; }

        /* Quick-actions launcher: lighter */
        .mobile-fab-launcher { width: 42px; height: 42px; font-size: 20px; opacity: 0.92; }
    }

    /* ---- Header section (stats + actions + filter tabs): even more minimal ---- */
    @media (max-width: 767.98px) {
        /* Stats: small outlined cards, colored numbers - no filled pills */
        .stats-row.mobile-stats-strip { gap: 8px; padding: 8px 16px 4px !important; scroll-padding-left: 16px; }
        .stats-row.mobile-stats-strip .stat-card,
        .stats-row.mobile-stats-strip .stat-card.stat-card-ca {
            min-width: 68px;
            padding: 7px 12px 6px !important;
            background: #fff !important;
            border: 1px solid #d5dae6 !important;
            border-radius: 12px !important;
            box-shadow: none !important;
            align-items: center !important;
            text-align: center !important;
        }
        .stats-row.mobile-stats-strip .stat-content { align-items: center !important; }
        .stats-row.mobile-stats-strip .stat-card .stat-label {
            color: #9aa3b2 !important;
            font-size: 8.5px !important;
            font-weight: 600 !important;
            letter-spacing: 0.5px !important;
            line-height: 1.2 !important;
        }
        .stats-row.mobile-stats-strip .stat-card .stat-value {
            font-size: 15px !important;
            font-weight: 700 !important;
            line-height: 1.25 !important;
            color: #1f2937 !important;
        }
        .stats-row.mobile-stats-strip .stat-card:active { background: #f6f7fb !important; }
        /* the desktop rule `.stats-row.flex-nowrap > .col > .stat-card { border: none }` is more specific, so match it */
        .stats-row.mobile-stats-strip.flex-nowrap > .col > .stat-card {
            border: 1px solid #d5dae6 !important;
            border-radius: 12px !important;
        }
        .stats-row.mobile-stats-strip .stat-card-blue .stat-value       { color: #3b7ddd !important; }
        .stats-row.mobile-stats-strip .stat-card-ca .stat-value         { color: #b71c1c !important; }
        .stats-row.mobile-stats-strip .stat-card-red .stat-value,
        .stats-row.mobile-stats-strip .stat-card-red-missed .stat-value { color: #dc3545 !important; }
        .stats-row.mobile-stats-strip .stat-card-yellow .stat-value     { color: #d9902a !important; }
        .stats-row.mobile-stats-strip .stat-card-orange .stat-value     { color: #e8590c !important; }
        .stats-row.mobile-stats-strip .stat-card-teal .stat-value       { color: #0f9d75 !important; }
        .stats-row.mobile-stats-strip .stat-card-cyan .stat-value       { color: #0891b2 !important; }
        .stats-row.mobile-stats-strip .stat-card-perf-score .stat-value { color: #7c3aed !important; }

        /* Actions row (+ Task / CSV / Multi / Refresh / Duplicate): hidden on phones.
           Add task = bottom tab bar "Create"; refresh = pull down. Desktop is unchanged. */
        .mobile-action-buttons { display: none !important; }
        .mobile-action-buttons { padding: 12px 20px 6px; gap: 10px; align-items: center; }
        .mobile-action-btn,
        .mobile-action-btn.btn-primary,
        .mobile-action-btn.btn-success,
        .mobile-action-btn.btn-warning,
        .mobile-action-btn.btn-outline-secondary {
            width: 38px;
            height: 38px;
            min-height: 0;
            padding: 0;
            justify-content: center;
            border-radius: 50%;
            background: #fff !important;
            border: 1px solid #e5e7eb !important;
        }
        .mobile-action-btn span { display: none; }
        .mobile-action-btn i { font-size: 19px; }
        .mobile-action-btn .task-magnify-icon { width: 18px; height: 18px; }
        .mobile-action-btn.dropdown-toggle::after { display: none; }
        .mobile-action-btn.btn-add-task {
            width: auto;
            height: 38px;
            padding: 0 18px 0 14px;
            border-radius: 19px;
            gap: 4px;
            margin-right: 2px;
        }
        .mobile-action-btn.btn-add-task span { display: inline; font-size: 14px; }
        .mobile-action-btn.btn-add-task i { font-size: 20px; }

        /* Quick filters: text tabs with an underline, no chips */
        .mobile-quick-filters { gap: 20px; padding: 4px 20px 0; margin-bottom: 8px; border-bottom: 1px solid #eceef3; }
        .quick-filter-chip,
        .quick-filter-chip.active {
            padding: 8px 0 9px;
            background: transparent !important;
            border: 0 !important;
            border-bottom: 2px solid transparent !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            font-size: 13.5px;
            font-weight: 600;
            color: #8a94a6 !important;
        }
        .quick-filter-chip i { display: none; }
        .quick-filter-chip.active { color: #667eea !important; border-bottom-color: #667eea !important; }
        /* keep a hint of colour on the warning filters */
        .quick-filter-chip[data-filter="overdue"],
        .quick-filter-chip[data-filter="no_assignee"],
        .quick-filter-chip[data-filter="no_assignor"] { color: #dc3545 !important; }
        .quick-filter-chip[data-filter="high"] { color: #d9792a !important; }
        .quick-filter-chip[data-filter="overdue"].active { border-bottom-color: #dc3545 !important; }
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
@endsection

@section('content')
    <!-- Start Content-->
    <div class="container-fluid">
        
        <!-- start page title -->
        <div class="row mb-2">
            <div class="col-12">
                <div class="page-title-box d-flex align-items-center justify-content-between py-1">
                    <div class="d-flex align-items-center gap-3">
                        <h4 class="page-title mb-0">Task Manager</h4>
                        <img src="{{ asset('assets/images/task-training-video-icon.png') }}"
                            alt="Training Video"
                            id="training-video-icon"
                            data-link="{{ $trainingVideoLink ?? '' }}"
                            data-can-edit="{{ !empty($canEditTrainingVideo) ? '1' : '0' }}"
                            title="Training Video"
                            style="width:38px;height:38px;object-fit:contain;cursor:pointer;border-radius:8px;transition:transform 0.15s ease;"
                            onmouseover="this.style.transform='scale(1.1)'"
                            onmouseout="this.style.transform='scale(1)'">
                    </div>
                    <div class="page-title-right">
                        <ol class="breadcrumb m-0">
                            <li class="breadcrumb-item"><a href="{{ url('/') }}">Home</a></li>
                            <li class="breadcrumb-item active">Task Manager</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>     
        <!-- end page title -->

        <!-- Statistics Cards - one line on desktop, swipeable pill strip on mobile -->
        <div class="row mb-2 stats-row mobile-stats-strip d-flex align-items-stretch flex-nowrap" style="flex-wrap: nowrap !important;">
            <!-- Total Tasks -->
            <div class="col">
                <div class="stat-card stat-card-blue task-stat-trigger" data-metric="total" data-value="{{ $stats['total'] }}" title="Click to view history">
                    <div class="stat-icon">
                        <i class="mdi mdi-format-list-bulleted"></i>
                    </div>
                    <div class="stat-content text-center">
                        <div class="stat-label">Pending</div>
                        <div class="stat-value">{{ $stats['total'] }}</div>
                    </div>
                </div>
            </div>

            <!-- Corrective Action -->
            <div class="col">
                <div class="stat-card stat-card-ca" id="stat-ca-card" data-metric="ca" data-value="{{ $stats['ca'] ?? 0 }}" title="Corrective Action count — click to filter">
                    <div class="stat-icon stat-icon-img">
                        <img src="{{ asset('assets/images/task-ca-icon.png') }}" alt="Corrective Action" class="stat-icon-image">
                    </div>
                    <div class="stat-content text-center">
                        <div class="stat-label">CA</div>
                        <div class="stat-value">{{ $stats['ca'] ?? 0 }}</div>
                    </div>
                </div>
            </div>

            <!-- Overdue Tasks -->
            <div class="col">
                <div class="stat-card stat-card-red task-stat-trigger" data-metric="overdue" data-value="{{ $stats['overdue'] }}" title="Click to filter overdue tasks. Double-click to view history.">
                    <div class="stat-icon">
                        <i class="mdi mdi-alert-circle"></i>
                    </div>
                    <div class="stat-content text-center">
                        <div class="stat-label">OVERDUE</div>
                        <div class="stat-value">{{ $stats['overdue'] }}</div>
                    </div>
                </div>
            </div>

            <!-- Avg Overdue: average days past due across the overdue tasks in view -->
            <div class="col">
                <div class="stat-card stat-card-orange" id="stat-avg-overdue-card" data-metric="avg_overdue" data-value="0" title="Average days overdue across the overdue tasks currently listed">
                    <div class="stat-icon">
                        <i class="mdi mdi-calendar-alert"></i>
                    </div>
                    <div class="stat-content text-center">
                        <div class="stat-label">AVG OVERDUE</div>
                        <div class="stat-value">-</div>
                    </div>
                </div>
            </div>

            <!-- Total ETC -->
            <div class="col">
                <div class="stat-card stat-card-yellow task-stat-trigger" data-metric="etc" data-value="{{ (int) round(($stats['etc_last_30'] ?? 0) / 60) }}" title="Click to view history">
                    <div class="stat-icon">
                        <i class="mdi mdi-briefcase-clock"></i>
                    </div>
                    <div class="stat-content text-center">
                        <div class="stat-label">ETC L30 D</div>
                        <div class="stat-value">{{ (int) round(($stats['etc_last_30'] ?? 0) / 60) }}h</div>
                    </div>
                </div>
            </div>

            <!-- Total ATC -->
            <div class="col">
                <div class="stat-card stat-card-teal task-stat-trigger" data-metric="atc" data-value="{{ (int) round(($stats['atc_last_30'] ?? 0) / 60) }}" title="Click to view history">
                    <div class="stat-icon">
                        <i class="mdi mdi-timer"></i>
                    </div>
                    <div class="stat-content text-center">
                        <div class="stat-label">ATC L30</div>
                        <div class="stat-value">{{ (int) round(($stats['atc_last_30'] ?? 0) / 60) }}h</div>
                    </div>
                </div>
            </div>

            <!-- TAT Badge -->
            <div class="col">
                <div class="stat-card stat-card-teal task-stat-trigger" data-metric="tat" data-value="{{ isset($stats['tat_avg_30']) && $stats['tat_avg_30'] !== null ? number_format((float) $stats['tat_avg_30'], 1, '.', '') : 0 }}" title="Click to view history">
                    <div class="stat-icon">
                        <i class="mdi mdi-clock-outline"></i>
                    </div>
                    <div class="stat-content text-center">
                        <div class="stat-label">TAT</div>
                        <div class="stat-value">{{ isset($stats['tat_avg_30']) && $stats['tat_avg_30'] !== null ? number_format((float) $stats['tat_avg_30'], 1, '.', '') : '-' }}</div>
                    </div>
                </div>
            </div>

            <!-- Performance: average review score (5-point scale) -->
            <div class="col">
                <div class="stat-card stat-card-perf-score task-stat-trigger" data-metric="score" data-value="{{ isset($stats['average_score']) && $stats['average_score'] !== null ? $stats['average_score'] : 0 }}" title="Click to view history">
                    <div class="stat-icon">
                        <i class="mdi mdi-chart-areaspline"></i>
                    </div>
                    <div class="stat-content text-center">
                        <div class="stat-label">AVG SCORE</div>
                        <div class="stat-value">{{ isset($stats['average_score']) && $stats['average_score'] !== null ? number_format($stats['average_score'], 2) : '-' }}</div>
                    </div>
                </div>
            </div>

            <!-- Missed Badge -->
            <div class="col">
                <div class="stat-card stat-card-red-missed task-stat-trigger" data-metric="missed" data-value="{{ $stats['missed_count_30'] ?? 0 }}" title="Click to see the missed tasks">
                    <div class="stat-icon">
                        <i class="mdi mdi-alert-circle"></i>
                    </div>
                    <div class="stat-content text-center">
                        <div class="stat-label">MISSED</div>
                        <div class="stat-value">{{ $stats['missed_count_30'] ?? 0 }}</div>
                    </div>
                </div>
            </div>

            <!-- Pending ETC Badge -->
            <div class="col">
                <div class="stat-card stat-card-cyan task-stat-trigger" data-metric="pending_etc" data-value="0" title="Click to view history">
                    <div class="stat-icon">
                        <i class="mdi mdi-clock-alert-outline"></i>
                    </div>
                    <div class="stat-content text-center">
                        <div class="stat-label">PENDING ETC</div>
                        <div class="stat-value">0h</div>
                    </div>
                </div>
            </div>

        </div>

        <div class="row">
            <div class="col-12">
                <div class="card task-card">
                    <div class="card-body">
                        <div class="row mb-2">
                            <div class="col-sm-12">
                                <!-- Mobile Action Buttons -->
                                <div class="d-md-none mobile-action-buttons">
                                    <button type="button" class="mobile-action-btn btn-add-task" id="add-task-btn-mobile" title="Add a new task">
                                        <i class="mdi mdi-plus"></i>
                                        <span>Task</span>
                                    </button>

                                    <div class="dropdown d-inline-block">
                                        <button type="button" class="mobile-action-btn btn-success dropdown-toggle" id="csv-actions-btn-mobile" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="CSV: upload, template, export">
                                            <i class="mdi mdi-file-delimited"></i>
                                        </button>
                                        <ul class="dropdown-menu">
                                            <li>
                                                <a class="dropdown-item csv-upload-action" href="#">
                                                    <i class="mdi mdi-upload me-2"></i>Upload CSV
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item" href="{{ route('tasks.downloadTemplate') }}">
                                                    <i class="mdi mdi-download me-2"></i>Download Template
                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <a class="dropdown-item csv-export-action" href="#">
                                                    <i class="mdi mdi-export me-2"></i>Export Selected<span class="export-count"></span>
                                                </a>
                                            </li>
                                        </ul>
                                    </div>

                                    <button type="button" class="mobile-action-btn btn-primary" id="bulk-task-btn-mobile" title="Add multiple tasks" aria-label="Add multiple tasks">
                                        <i class="mdi mdi-plus-box-multiple-outline"></i>
                                        <span>Multi</span>
                                    </button>

                                    <button type="button" class="mobile-action-btn btn-warning text-dark" id="tasks-refresh-table-btn-mobile" title="Reload tasks (keeps filters)">
                                        <i class="mdi mdi-refresh"></i>
                                        <span>Refresh</span>
                                    </button>

                                    <button type="button" class="mobile-action-btn btn-outline-secondary" id="filter-duplicates-btn-mobile" title="Show duplicate tasks (same title, assignor, and assignee) from the current filtered list">
                                        <img src="{{ asset('assets/images/task-magnify-icon.png') }}" alt="" class="task-magnify-icon" aria-hidden="true">
                                        <span>Duplicate</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        @if(session('success'))
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="mdi mdi-check-circle me-2"></i>{{ session('success') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        @endif
                        @if(session('warning'))
                            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                                <i class="mdi mdi-alert-circle me-2"></i>{{ session('warning') }}
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        @endif

                        <!-- Mobile Quick Filters (Only on mobile) -->
                        <div class="mobile-quick-filters d-md-none">
                            <div class="quick-filter-chip active" data-filter="all">
                                <i class="mdi mdi-view-list"></i> All
                            </div>
                            <div class="quick-filter-chip" data-filter="Todo">
                                <i class="mdi mdi-clock-outline"></i> Todo
                            </div>
                            <div class="quick-filter-chip" data-filter="Done">
                                <i class="mdi mdi-check-circle"></i> Done
                            </div>
                            <div class="quick-filter-chip" data-filter="no_assignee" style="background: #fff5f5; border-color: #dc3545; color: #dc3545;">
                                <i class="mdi mdi-account-off"></i> No Assignee
                            </div>
                            <div class="quick-filter-chip" data-filter="no_assignor" style="background: #fff5f5; border-color: #dc3545; color: #dc3545;">
                                <i class="mdi mdi-account-cancel"></i> No Assignor
                            </div>
                            <div class="quick-filter-chip" data-filter="Need Help">
                                <i class="mdi mdi-help-circle"></i> Need Help
                            </div>
                            <div class="quick-filter-chip" data-filter="high" style="background: #fff3e6; border-color: #fd7e14; color: #b35400;">
                                <i class="mdi mdi-alert"></i> Urgent
                            </div>
                            <div class="quick-filter-chip" data-filter="overdue" style="background: #fff5f5; border-color: #dc3545; color: #dc3545;">
                                <i class="mdi mdi-alert-circle"></i> Overdue
                            </div>
                        </div>

                        <!-- Toolbar + Filters (desktop: one line) -->
                        <div class="task-toolbar-wrap">
                            <div class="task-toolbar-actions d-none d-md-flex">
                                <div class="btn-group" role="group">
                                    <button type="button" class="btn btn-success dropdown-toggle" id="csv-actions-btn" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Upload Tasks: download the Excel template and pick names from the Assignee dropdown. Do not type names. Email is not needed.">
                                        <i class="mdi mdi-file-delimited"></i>
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li>
                                            <a class="dropdown-item csv-upload-action" href="#">
                                                <i class="mdi mdi-upload me-2"></i>Upload CSV
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item" href="{{ route('tasks.downloadTemplate') }}">
                                                <i class="mdi mdi-download me-2"></i>Download Template
                                            </a>
                                        </li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <a class="dropdown-item csv-export-action" href="#">
                                                <i class="mdi mdi-export me-2"></i>Export Selected<span class="export-count"></span>
                                            </a>
                                        </li>
                                    </ul>
                                </div>

                                <button type="button" class="btn btn-primary" id="bulk-task-btn">+ Multi</button>

                                <button type="button" class="btn btn-warning text-dark" id="tasks-refresh-table-btn" title="Reload tasks from server (keeps your filters)">
                                    <i class="mdi mdi-refresh"></i>
                                </button>

                                <button type="button" class="btn btn-outline-secondary" id="filter-duplicates-btn" title="Show duplicate tasks (same title, assignor, and assignee) from the current filtered list">
                                    <img src="{{ asset('assets/images/task-magnify-icon.png') }}" alt="" class="task-magnify-icon" aria-hidden="true"> Duplicate
                                </button>

                                <div class="btn-group task-playback-group task-playback-assignor" role="group" aria-label="Assignor playback">
                                    <button type="button" id="task-play-backward-assignor" class="btn btn-light btn-sm rounded-circle p-0" title="Previous assignor" disabled>
                                        <i class="mdi mdi-skip-previous"></i>
                                    </button>
                                    <button type="button" id="task-play-pause-assignor" class="btn btn-light btn-sm rounded-circle p-0" style="display:none;" title="Show all">
                                        <i class="mdi mdi-pause"></i>
                                    </button>
                                    <button type="button" id="task-play-auto-assignor" class="btn btn-light btn-sm rounded-circle p-0" title="Step through assignors">
                                        <i class="mdi mdi-play"></i>
                                    </button>
                                    <button type="button" id="task-play-forward-assignor" class="btn btn-light btn-sm rounded-circle p-0" title="Next assignor" disabled>
                                        <i class="mdi mdi-skip-next"></i>
                                    </button>
                                </div>

                                <div class="btn-group task-playback-group task-playback-assignee" role="group" aria-label="Assignee playback">
                                    <button type="button" id="task-play-backward-assignee" class="btn btn-light btn-sm rounded-circle p-0" title="Previous assignee" disabled>
                                        <i class="mdi mdi-skip-previous"></i>
                                    </button>
                                    <button type="button" id="task-play-pause-assignee" class="btn btn-light btn-sm rounded-circle p-0" style="display:none;" title="Show all">
                                        <i class="mdi mdi-pause"></i>
                                    </button>
                                    <button type="button" id="task-play-auto-assignee" class="btn btn-light btn-sm rounded-circle p-0" title="Step through assignees">
                                        <i class="mdi mdi-play"></i>
                                    </button>
                                    <button type="button" id="task-play-forward-assignee" class="btn btn-light btn-sm rounded-circle p-0" title="Next assignee" disabled>
                                        <i class="mdi mdi-skip-next"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="row g-2 mb-2 py-2 px-2 filter-section filter-section-eq align-items-center task-toolbar-filters" id="task-toolbar-filters">
                            <div class="col-12 mb-2 toolbar-field toolbar-field-search">
                                <input type="text" id="filter-search" class="form-control form-control-sm" placeholder="Search" autocomplete="off" onkeydown="if(event.key === 'Enter') { event.preventDefault(); return false; }">
                                <button type="button" class="mobile-filter-toggle d-md-none" id="mobile-filter-toggle" aria-expanded="false" aria-controls="task-toolbar-filters" title="Show / hide filters">
                                    <i class="mdi mdi-tune-variant"></i>
                                    <span class="mobile-filter-badge" id="mobile-filter-badge" hidden>0</span>
                                </button>
                            </div>
                            <div class="col-12 mb-2 toolbar-field toolbar-field-ca">
                                <select id="filter-ca" class="form-select form-select-sm" title="Corrective Action">
                                    <option value="">All</option>
                                    <option value="1">Yes</option>
                                    <option value="0">No</option>
                                </select>
                            </div>
                            <div class="col-12 mb-2 toolbar-field toolbar-field-overdue">
                                <select id="filter-overdue" class="form-select form-select-sm" title="Overdue">
                                    <option value="">Overdue All</option>
                                    <option value="1">Overdue</option>
                                    <option value="0">Not Overdue</option>
                                </select>
                            </div>
                            <div class="col-12 mb-2 toolbar-field toolbar-field-group">
                                <input type="text" id="filter-group" class="form-control form-control-sm" placeholder="Group" autocomplete="off" onkeydown="if(event.key === 'Enter') { event.preventDefault(); return false; }">
                            </div>
                            <div class="col-12 mb-2 toolbar-field toolbar-field-task">
                                <input type="text" id="filter-task" class="form-control form-control-sm" placeholder="Task" autocomplete="off" onkeydown="if(event.key === 'Enter') { event.preventDefault(); return false; }">
                            </div>
                            <div class="col-12 mb-2 toolbar-field toolbar-field-select">
                                <select id="filter-assignor" class="form-select form-select-sm task-filter-user-select" title="Search by name or email">
                                    <option value=""></option>
                                    <option value="__NULL__" data-email="">No assignor</option>
                                    @foreach(($users ?? collect()) as $u)
                                        <option value="{{ $u->name }}" data-email="{{ $u->email }}">{{ $u->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 mb-2 toolbar-field toolbar-field-select">
                                <select id="filter-assignee" class="form-select form-select-sm task-filter-user-select" title="Search by name or email">
                                    <option value=""></option>
                                    <option value="__NULL__" data-email="">No assignee</option>
                                    @foreach(($users ?? collect()) as $u)
                                        <option value="{{ $u->name }}" data-email="{{ $u->email }}" data-user-id="{{ $u->id }}">{{ $u->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 mb-2 toolbar-field toolbar-field-select">
                                <select id="filter-task-type" class="form-select form-select-sm">
                                    <option value="">All Tasks</option>
                                    <option value="automated">Automated</option>
                                    <option value="normal">Normal</option>
                                </select>
                            </div>
                            <div class="col-12 mb-2 toolbar-field toolbar-field-select">
                                <select id="filter-status" class="form-select form-select-sm">
                                    <option value="">Status All</option>
                                    <option value="Todo">Todo</option>
                                    <option value="Working">Working</option>
                                    <option value="Done">Done</option>
                                    <option value="Partial">Partial</option>
                                    <option value="Need Help">Need Help</option>
                                    <option value="Need Approval">Need Approval</option>
                                    <option value="Dependent">Dependent</option>
                                    <option value="Approved">Approved</option>
                                    <option value="Hold">Hold</option>
                                    <option value="Monitor">Monitor</option>
                                    <option value="Rework">Rework</option>
                                    <option value="Not Possible">Not Possible</option>
                                    <option value="Cancelled">Cancelled</option>
                                    <option value="Missed" style="color: #dc3545; font-weight: 600;">Missed</option>
                                </select>
                            </div>
                            
                            <div class="col-12 mb-2 toolbar-field toolbar-field-select">
                                <select id="filter-priority" class="form-select form-select-sm">
                                    <option value="">Priority All</option>
                                    <option value="low">Low</option>
                                    <option value="normal">Normal</option>
                                    <option value="high">Urgent</option>
                                </select>
                            </div>
                            </div>

                            <div class="task-toolbar-meta d-none d-md-block">
                                <span id="selected-count" class="text-muted" style="display: none;">
                                    <strong id="count-number">0</strong> selected
                                    <button type="button" class="btn btn-sm btn-success ms-2" id="selected-mark-done-btn" title="Mark all selected tasks as Done">
                                        <i class="mdi mdi-check"></i> Mark Done
                                    </button>
                                </span>
                            </div>
                        </div>

                        <div id="tasks-content">
                                <div class="table-wrapper">
                                    <div id="tasks-table"></div>
                                </div>

                                <!-- Mobile Tasks View -->
                                <div id="mobile-tasks-view">
                                    <div class="pull-to-refresh-hint d-md-none">
                                        <i class="mdi mdi-chevron-down"></i> Pull down to refresh
                                    </div>
                                    <div class="mobile-results-count d-md-none" id="mobile-results-count" aria-live="polite"></div>
                                    
                                    <div id="mobile-tasks-container">
                                        <!-- Tasks will be loaded here via JavaScript -->
                                        <div class="mobile-loading">
                                            <div class="mobile-loading-spinner"></div>
                                            <p>Loading tasks...</p>
                                        </div>
                                    </div>
                                </div>
                        </div>

                    </div> <!-- end card-body-->
                </div> <!-- end card-->
            </div> <!-- end col -->
        </div>
        <!-- end row -->

    </div> <!-- container -->

    <!-- Mobile: one launcher that reveals the global floating buttons (Penalty / Salary / KPI / Meeting) -->
    <button type="button" class="mobile-fab-launcher d-md-none" id="mobile-fab-launcher" aria-expanded="false" title="Quick actions">
        <i class="mdi mdi-dots-grid"></i>
    </button>
    
    <!-- History Chart Modal -->
    <div class="modal fade" id="taskHistoryChartModal" tabindex="-1" aria-labelledby="taskHistoryChartModalLabel" aria-hidden="true">
      <div class="modal-dialog modal-chart-wide">
        <div class="modal-content">
          <div class="modal-header text-white">
            <h5 class="modal-title"><i class="mdi mdi-chart-line me-2"></i><span id="taskHistoryChartTitle">History Trend</span></h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body" style="min-height: 200px;">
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
            <div style="height: 200px;">
              <canvas id="taskHistoryChart"></canvas>
            </div>
          </div>
        </div>
      </div>
    </div>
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
            <div class="modal-footer d-flex flex-wrap gap-2 justify-content-between">
                <button type="button" class="btn btn-outline-danger" id="view-task-rework-btn" style="display: none;" title="Send back to assignee for rework">
                    <i class="mdi mdi-undo-variant me-1"></i>Rework
                </button>
                <button type="button" class="btn btn-secondary ms-auto" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Task Info Modal (Full Text) -->
<div class="modal fade" id="taskInfoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-text-box me-2"></i>Task Details
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <h6 class="text-primary mb-3">Task Title:</h6>
                <p id="task-info-title" class="mb-4" style="font-size: 15px; line-height: 1.6;"></p>
                
                <h6 class="text-primary mb-3">Description:</h6>
                <p id="task-info-description" style="font-size: 14px; line-height: 1.6; white-space: pre-wrap; overflow-wrap: anywhere;"></p>

                <div id="task-info-reason-wrap" class="mt-4" style="display: none;">
                    <h6 class="text-primary mb-3">Note / reason:</h6>
                    <p id="task-info-reason" style="font-size: 14px; line-height: 1.6; white-space: pre-wrap; overflow-wrap: anywhere;"></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Mark as Done Modal -->
<style>
    #doneModal .modal-dialog { max-width: 480px; }
    #doneModal .modal-content { border: 0; border-radius: 16px; overflow: hidden; box-shadow: 0 24px 60px rgba(15, 23, 42, .28); }
    #doneModal .modal-header { padding: 12px 16px; border-bottom: 1px solid rgba(148, 163, 184, .25); background: linear-gradient(120deg, rgba(16, 185, 129, .14), rgba(99, 102, 241, .10)); }
    #doneModal .modal-title { display: flex; align-items: center; gap: 10px; font-size: 15px; font-weight: 700; }
    #doneModal .dm-icon { width: 28px; height: 28px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center; color: #fff; background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 4px 10px rgba(16, 185, 129, .35); font-size: 16px; }
    #doneModal.is-partial .dm-icon { background: linear-gradient(135deg, #fbbf24, #f59e0b); box-shadow: 0 4px 10px rgba(245, 158, 11, .35); }
    #doneModal .btn-close { font-size: 11px; }
    #doneModal .modal-body { padding: 12px 16px; }
    #doneModal .alert { padding: 6px 10px; font-size: 12px; border-radius: 10px; margin-bottom: 10px !important; }
    #doneModal .dm-label { display: block; font-size: 12px; font-weight: 600; margin: 0 0 4px; }
    #doneModal .dm-label small { font-weight: 400; opacity: .65; }
    #doneModal .form-control { font-size: 13px; padding: 6px 10px; border-radius: 9px; border-color: rgba(148, 163, 184, .45); min-height: 32px; }
    #doneModal .form-control:focus { border-color: #10b981; box-shadow: 0 0 0 3px rgba(16, 185, 129, .15); }
    #doneModal .form-control.is-invalid { border-color: #ef4444; background-image: none; padding-right: 10px; }
    #doneModal textarea.form-control { resize: vertical; }
    #doneModal .invalid-feedback { display: block; font-size: 11px; margin-top: 2px; }
    #doneModal .dm-card { border: 1px solid rgba(148, 163, 184, .3); border-radius: 12px; padding: 8px 10px; background: rgba(148, 163, 184, .07); }
    #doneModal.is-partial #done-fully-wrap { border-color: rgba(245, 158, 11, .55); background: rgba(245, 158, 11, .07); }
    #doneModal .dm-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
    #doneModal .dm-seg-sm label { padding: 1px 10px !important; font-size: 11px !important; }
    #doneModal .dm-seg { position: relative; display: inline-flex; padding: 2px; border-radius: 9px; background: rgba(148, 163, 184, .2); flex: 0 0 auto; }
    #doneModal .dm-seg input { position: absolute; opacity: 0; pointer-events: none; }
    #doneModal .dm-seg label { margin: 0; padding: 3px 14px; border-radius: 7px; font-size: 12px; font-weight: 700; cursor: pointer; transition: all .15s; user-select: none; }
    #doneModal .dm-seg input:checked + label.dm-yes { background: #10b981; color: #fff; box-shadow: 0 2px 6px rgba(16, 185, 129, .35); }
    #doneModal .dm-seg input:checked + label.dm-no { background: #f59e0b; color: #fff; box-shadow: 0 2px 6px rgba(245, 158, 11, .35); }
    #doneModal .dm-seg input:focus-visible + label { outline: 2px solid #6366f1; outline-offset: 1px; }
    #doneModal .dm-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    #doneModal .dm-grid-main { display: grid; grid-template-columns: 160px 1fr; gap: 8px; }
    #doneModal .dm-field { position: relative; }
    #doneModal .dm-field > i { position: absolute; left: 9px; top: 50%; transform: translateY(-50%); font-size: 15px; opacity: .5; pointer-events: none; }
    #doneModal .dm-field > .form-control { padding-left: 30px; }
    #doneModal .dm-unit { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); font-size: 11px; font-weight: 600; opacity: .55; pointer-events: none; }
    #doneModal #task-done-atc { padding-right: 36px; -moz-appearance: textfield; }
    #doneModal #task-done-atc::-webkit-outer-spin-button, #doneModal #task-done-atc::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    #doneModal .modal-footer { padding: 10px 16px; border-top: 1px solid rgba(148, 163, 184, .25); gap: 8px; }
    #doneModal .modal-footer > * { margin: 0; }
    #doneModal .dm-cancel { border: 0; background: rgba(148, 163, 184, .18); color: inherit; font-size: 13px; font-weight: 600; padding: 6px 14px; border-radius: 9px; }
    #doneModal #confirm-done-btn { border: 0; color: #fff; font-size: 13px; font-weight: 700; padding: 6px 16px; border-radius: 9px; background: linear-gradient(135deg, #10b981, #059669) !important; box-shadow: 0 6px 14px rgba(16, 185, 129, .3); }
    #doneModal.is-partial #confirm-done-btn { background: linear-gradient(135deg, #fbbf24, #f59e0b) !important; box-shadow: 0 6px 14px rgba(245, 158, 11, .3); }
    #doneModal .done-cl-item { border: 1px solid rgba(148, 163, 184, .3) !important; border-radius: 10px !important; padding: 7px 10px !important; background: rgba(148, 163, 184, .07) !important; font-size: 12.5px; }
    #doneModal .done-cl-item > .fw-semibold { margin-bottom: 4px !important; }
    #doneModal .done-cl-item .form-check { margin-bottom: 0; min-height: 0; }
    #doneModal .done-cl-item > .d-flex { margin-bottom: 0 !important; }
    #doneModal .done-cl-no-fields { padding-top: 6px !important; margin-top: 6px !important; }
    #doneModal .done-cl-no-fields .small { font-size: 11px; }
    @media (max-width: 480px) { #doneModal .dm-grid, #doneModal .dm-grid-main { grid-template-columns: 1fr; } }
</style>
<div class="modal fade" id="doneModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" id="done-modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <span class="dm-icon"><i class="mdi mdi-check"></i></span><span id="done-modal-title-text">Mark Task as Done</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="done-modal-errors" class="alert alert-danger d-none" role="alert"></div>
                <div id="done-bulk-hint" class="alert alert-info d-none" role="status"></div>
                <div id="done-modal-loading" class="text-muted small mb-2 d-none"><i class="mdi mdi-loading mdi-spin me-1"></i>Loading…</div>

                {{-- Checklist first when linked to automated task form --}}
                <div id="done-checklist-pane" class="d-none mb-2">
                    <div class="d-flex align-items-baseline gap-2 mb-1">
                        <span class="dm-label mb-0 text-nowrap"><i class="mdi mdi-checkbox-marked-outline me-1"></i>Checklist</span>
                        <span class="text-muted text-truncate" id="done-checklist-form-meta" style="font-size:11px;">—</span>
                    </div>
                    <div id="done-checklist-questions" class="vstack gap-2"></div>
                </div>

                {{-- Report only when a checklist exists (filled from checklist answers on submit) --}}
                <div id="done-report-pane" class="d-none">
                    <div class="mb-2">
                        <label for="task-done-report" class="dm-label">Report <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="task-done-report" rows="3" placeholder="Describe what was completed, outcomes, or notes for the assignor."></textarea>
                        <div class="invalid-feedback d-none" id="task-done-report-feedback">Please enter a report.</div>
                    </div>
                </div>

                <div class="dm-card mb-2" id="done-fully-wrap">
                    <div class="dm-row">
                        <span class="dm-label mb-0">Was it completed fully? <span class="text-danger">*</span></span>
                        <div class="dm-seg" role="radiogroup" aria-label="Was it completed fully?">
                            <input type="radio" name="task-done-fully" id="task-done-fully-yes" value="yes">
                            <label class="dm-yes" for="task-done-fully-yes">Yes</label>
                            <input type="radio" name="task-done-fully" id="task-done-fully-no" value="no">
                            <label class="dm-no" for="task-done-fully-no">No</label>
                        </div>
                    </div>
                    <div id="done-partial-fields" class="d-none mt-2">
                        <div class="dm-grid">
                            <div>
                                <label for="task-done-partial-reason" class="dm-label">Reason <span class="text-danger">*</span></label>
                                <textarea class="form-control" id="task-done-partial-reason" rows="2" maxlength="5000" placeholder="Why not fully completed?"></textarea>
                            </div>
                            <div>
                                <label for="task-done-partial-steps" class="dm-label">Steps Taken To Resolve <span class="text-danger">*</span></label>
                                <textarea class="form-control" id="task-done-partial-steps" rows="2" maxlength="5000" placeholder="Steps taken to resolve"></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="dm-grid-main">
                    <div>
                        <label for="task-done-atc" class="dm-label" title="Actual time to complete, in minutes">Actual time (ATC) <span class="text-danger">*</span></label>
                        <div class="dm-field">
                            <i class="mdi mdi-timer-outline"></i>
                            <input type="number" class="form-control" id="task-done-atc" min="1" max="9999999999" placeholder="e.g. 45" autocomplete="off" required aria-label="Actual time to complete in minutes">
                            <span class="dm-unit">min</span>
                        </div>
                    </div>
                    <div>
                        <label for="task-done-reference-link" class="dm-label">Reference link <small>(optional)</small></label>
                        <div class="dm-field">
                            <i class="mdi mdi-link-variant"></i>
                            <input type="text" class="form-control" id="task-done-reference-link" placeholder="https:// doc, sheet or ticket" autocomplete="off">
                        </div>
                    </div>
                </div>
                <div class="invalid-feedback d-none" id="task-done-atc-feedback">Please enter ATC in minutes (1–9999999999).</div>
                <div class="mt-2">
                    <label for="task-done-remarks" class="dm-label">Remarks / Details <small>(optional)</small></label>
                    <textarea class="form-control" id="task-done-remarks" rows="2" maxlength="5000" placeholder="Any remarks or details"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn dm-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn" id="confirm-done-btn">
                    <i class="mdi mdi-check me-1"></i><span id="confirm-done-btn-label">Submit &amp; mark Done</span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Fired-task checklist (same form as the automated template) -->
<div class="modal fade" id="firedChecklistModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #c4a000 0%, #e0c040 100%); color: #222;">
                <h5 class="modal-title mb-0">
                    <i class="mdi mdi-magnify me-2"></i>Checklist Questionnaire
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="fired-checklist-automate-task-id" value="">
                <div class="mb-3">
                    <div class="small text-muted">Task</div>
                    <div class="fw-semibold" id="fired-checklist-task-title">—</div>
                    <div class="small text-muted">CL ID: <span id="fired-checklist-cl-id">—</span>
                        <button type="button" class="btn btn-link btn-sm p-0 align-baseline d-none" id="fired-checklist-copy-cl-id" title="Copy CL ID">
                            <i class="mdi mdi-content-copy"></i>
                        </button>
                    </div>
                </div>
                <div id="fired-checklist-saved-note" class="alert alert-success py-2 small d-none mb-3" role="status">
                    <i class="mdi mdi-checkbox-marked-circle-outline me-1"></i>These are the boxes ticked when the task was marked Done. They stay visible for the assignor.
                </div>
                <div id="fired-checklist-loading" class="text-muted small mb-3 d-none"><i class="mdi mdi-loading mdi-spin me-1"></i>Loading…</div>
                <div id="fired-checklist-error" class="alert alert-danger d-none mb-3"></div>
                <div id="fired-checklist-questions" class="vstack gap-3"></div>
                <div id="fired-checklist-empty" class="alert alert-warning d-none mb-0">No checklist form is attached yet.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="fired-checklist-submit-btn" disabled>
                    <i class="mdi mdi-send me-1"></i>Submit
                </button>
            </div>
        </div>
    </div>
</div>

<!-- CL Report modal — read-only view of all CL form data (opened from the green dot in the Report column) -->
<style>
    #doneNoteViewModal .modal-body, #clReportModal .modal-body, #taskLinksModal .modal-body { overflow-wrap: anywhere; }
</style>
<div class="modal fade" id="clReportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #198754 0%, #28a745 100%); color: #fff;">
                <h5 class="modal-title mb-0"><i class="mdi mdi-clipboard-check-outline me-2"></i>CL Report</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <div class="small text-muted">Task</div>
                    <div class="fw-semibold" id="cl-report-task-title">—</div>
                    <div class="small text-muted">
                        CL ID: <span id="cl-report-cl-id">—</span>
                        <span class="mx-1">·</span>Form: <span id="cl-report-form-title">—</span>
                        <span class="mx-1">·</span>Status: <span id="cl-report-status">—</span>
                    </div>
                </div>
                <div id="cl-report-loading" class="text-muted small mb-3 d-none"><i class="mdi mdi-loading mdi-spin me-1"></i>Loading…</div>
                <div id="cl-report-error" class="alert alert-danger d-none mb-3"></div>
                <div id="cl-report-note" class="alert py-2 small d-none mb-3" role="status"></div>
                <div id="cl-report-questions" class="vstack gap-3"></div>
                <div id="cl-report-extra" class="mt-3 d-none">
                    <h6 class="text-success mb-2"><i class="mdi mdi-text-box-check-outline me-1"></i>Completion report</h6>
                    <div id="cl-report-text" class="p-3 rounded border" style="background:#f8f9fa;white-space:pre-wrap;overflow-wrap:anywhere;font-size:14px;line-height:1.6;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Task Links Modal — read-only list of the links on a task (opened from the ACTION column link button) -->
<div class="modal fade" id="taskLinksModal" tabindex="-1" aria-labelledby="taskLinksModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #20c997 0%, #0dcaf0 100%); color: white;">
                <h5 class="modal-title" id="taskLinksModalLabel">
                    <i class="mdi mdi-link-variant me-2"></i>Submitted links
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-1">Task</div>
                <div id="task-links-title" class="fw-semibold mb-3" style="white-space: pre-wrap; overflow-wrap: anywhere;"></div>
                <div id="task-links-list" class="border rounded p-2 small" style="background:#f8f9fa;"></div>
                <div id="task-links-ref-wrap" class="mt-3 d-none">
                    <div class="fw-semibold mb-1"><i class="mdi mdi-link-variant me-1"></i>Reference link (submitted on Done)</div>
                    <a id="task-links-ref" href="#" target="_blank" rel="noopener" style="word-break:break-all;"></a>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Done Note View Modal — read-only display of the completion report
     submitted via the "Mark Task as Done" flow. Triggered by the eye
     icon in the DONE NOTE column of the Task Manager grid. The modal
     surfaces the current task status (so the user can confirm it is
     "Done"), assignee identity, ATC, completion timestamp, the report
     body, and any optional reference link — all without offering any
     editing affordances. -->
<style>
    #doneNoteViewModal .modal-dialog { max-width: 520px; }
    #doneNoteViewModal .modal-content { border: 0; border-radius: 16px; overflow: hidden; box-shadow: 0 24px 60px rgba(15, 23, 42, .28); }
    #doneNoteViewModal .modal-header { padding: 12px 16px; gap: 10px; border-bottom: 1px solid rgba(148, 163, 184, .25); background: linear-gradient(120deg, rgba(16, 185, 129, .14), rgba(99, 102, 241, .10)); }
    #doneNoteViewModal .modal-title { display: flex; align-items: center; gap: 10px; font-size: 15px; font-weight: 700; margin-right: auto; }
    #doneNoteViewModal .dn-icon { width: 28px; height: 28px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center; color: #fff; background: linear-gradient(135deg, #10b981, #059669); font-size: 16px; }
    #doneNoteViewModal .btn-close { margin: 0; font-size: 11px; }
    #doneNoteViewModal .modal-body { padding: 12px 16px 16px; }
    #doneNoteViewModal .dn-task { font-size: 14px; font-weight: 700; line-height: 1.4; white-space: pre-wrap; margin-bottom: 8px; }
    #doneNoteViewModal .dn-stats { display: grid; grid-template-columns: 1.4fr 1fr 1fr; gap: 6px; margin-bottom: 10px; }
    #doneNoteViewModal .dn-stat { min-width: 0; padding: 5px 10px; border-radius: 10px; background: rgba(148, 163, 184, .12); }
    #doneNoteViewModal .dn-k { display: block; font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; opacity: .6; }
    #doneNoteViewModal .dn-v { display: block; font-size: 13px; font-weight: 600; }
    #doneNoteViewModal .dn-head { font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; opacity: .65; margin: 0 0 4px; }
    #doneNoteViewModal .dn-box { border: 1px solid rgba(148, 163, 184, .3); border-radius: 12px; padding: 8px 10px; background: rgba(148, 163, 184, .07); font-size: 13px; line-height: 1.5; }
    #doneNoteViewModal #done-note-report { white-space: pre-wrap; max-height: 260px; overflow-y: auto; }
    #doneNoteViewModal .dn-part + .dn-part { margin-top: 8px; }
    #doneNoteViewModal .dn-part-title { display: block; font-size: 11px; font-weight: 700; color: #b45309; }
    #doneNoteViewModal #done-note-links { font-size: 12px; }
    #doneNoteViewModal #done-note-links > div:last-child { margin-bottom: 0 !important; }
</style>
<div class="modal fade" id="doneNoteViewModal" tabindex="-1" aria-labelledby="doneNoteViewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="doneNoteViewModalLabel">
                    <span class="dn-icon"><i class="mdi mdi-clipboard-check-outline"></i></span>Done Note
                </h5>
                <span id="done-note-status-cell"></span>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="dn-task" id="done-note-task-title"></div>
                <div class="dn-stats">
                    <div class="dn-stat" id="done-note-assignee-row"><span class="dn-k">Submitted by</span><span class="dn-v" id="done-note-assignee"></span></div>
                    <div class="dn-stat" id="done-note-atc-row"><span class="dn-k">ATC</span><span class="dn-v" id="done-note-atc"></span></div>
                    <div class="dn-stat" id="done-note-completion-row"><span class="dn-k" id="done-note-completion-label">Completed at</span><span class="dn-v" id="done-note-completion-at"></span></div>
                    <div class="dn-stat done-note-count-row" style="display:none;"><span class="dn-k">Open Count</span><span class="dn-v" id="done-note-open-count"></span></div>
                    <div class="dn-stat done-note-count-row" style="display:none;"><span class="dn-k">Close Count</span><span class="dn-v" id="done-note-close-count"></span></div>
                    <div class="dn-stat done-note-count-row" style="display:none;" title="Open Count − Close Count"><span class="dn-k">Difference</span><span class="dn-v" id="done-note-count-diff"></span></div>
                </div>
                <div id="done-note-checklist-wrap" class="mb-2" style="display: none;">
                    <div class="dn-head" title="Boxes stay ticked the way they were submitted."><i class="mdi mdi-checkbox-marked-outline me-1"></i>Checklist ticks</div>
                    <div id="done-note-checklist" class="vstack gap-2"></div>
                </div>
                <div class="dn-head"><i class="mdi mdi-text-box-check-outline me-1"></i>Completion report</div>
                <div id="done-note-report" class="dn-box"></div>
                <div id="done-note-ref-wrap" class="mt-2" style="display: none;">
                    <div class="dn-head"><i class="mdi mdi-link-variant me-1"></i>Reference link</div>
                    <div class="dn-box"><a id="done-note-ref-link" href="#" target="_blank" rel="noopener" style="word-break: break-all;"></a></div>
                </div>
                <div id="done-note-links-wrap" class="mt-2" style="display: none;">
                    <div class="dn-head"><i class="mdi mdi-link-variant me-1"></i>Submitted links</div>
                    <div id="done-note-links" class="dn-box"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Subtasks Modal — manage and add subtasks under a parent task -->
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
                        <div class="col-md-4">
                            <label class="form-label small">TID</label>
                            <input type="date" class="form-control form-control-sm" id="subtask-tid">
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
                <button type="button" class="btn btn-primary" id="confirm-status-change-btn">
                    <i class="mdi mdi-check me-1"></i>Confirm Change
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Convert normal task to automated (recurring) task -->
<div class="modal fade" id="convertAutomatedModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #fd7e14 0%, #e96b02 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-robot me-2"></i>Convert to Automated Task
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="ca-task-id" value="">
                <p class="mb-3 small text-muted">
                    <strong id="ca-task-title"></strong><br>
                    A recurring automated task will be created from this task using its title, description, assignor, assignee, priority and links.
                </p>
                <div class="mb-3">
                    <label class="form-label fw-bold" style="font-size: 13px;">Frequency <span class="text-danger">*</span></label>
                    <div class="d-flex gap-2 align-items-center">
                        <button type="button" class="btn ca-freq-btn active" data-schedule="daily">D</button>
                        <button type="button" class="btn ca-freq-btn" data-schedule="weekly">W</button>
                        <button type="button" class="btn ca-freq-btn" data-schedule="monthly">M</button>
                        <span class="small text-muted ms-2" id="ca-freq-label">Every day</span>
                    </div>
                </div>
                <div class="mb-3 d-none" id="ca-weekly-options">
                    <label class="form-label fw-bold" style="font-size: 13px;">Days of week</label>
                    <div class="d-flex gap-1">
                        <button type="button" class="btn ca-day-btn" data-day="Sun">S</button>
                        <button type="button" class="btn ca-day-btn active" data-day="Mon">M</button>
                        <button type="button" class="btn ca-day-btn" data-day="Tue">T</button>
                        <button type="button" class="btn ca-day-btn" data-day="Wed">W</button>
                        <button type="button" class="btn ca-day-btn" data-day="Thu">T</button>
                        <button type="button" class="btn ca-day-btn" data-day="Fri">F</button>
                        <button type="button" class="btn ca-day-btn" data-day="Sat">S</button>
                    </div>
                </div>
                <div class="mb-3 d-none" id="ca-monthly-options">
                    <label class="form-label fw-bold" style="font-size: 13px;">Dates of month</label>
                    <div class="d-flex gap-1 flex-wrap">
                        @for($i = 1; $i <= 31; $i++)
                            <button type="button" class="btn ca-date-btn" data-date="{{ $i }}">{{ $i }}</button>
                        @endfor
                        <button type="button" class="btn ca-date-btn" data-date="EOM" style="width:42px;font-size:9px;">EOM</button>
                    </div>
                </div>
                <div class="mb-3 d-none" id="ca-time-wrap">
                    <label for="ca-schedule-time" class="form-label fw-bold" style="font-size: 13px;">Time <span class="text-danger">*</span></label>
                    <input type="time" class="form-control form-control-sm" id="ca-schedule-time" value="12:00" style="max-width: 160px;">
                </div>
                <div class="alert alert-warning small py-2 mb-2">
                    <i class="mdi mdi-information me-1"></i>
                    This task becomes today's instance of the automated task if it is still open, and a new one will be created on each scheduled run.
                </div>
                <div class="alert alert-danger small py-2 mb-0 d-none" id="ca-error"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="ca-confirm-btn" style="background:#fd7e14;border-color:#fd7e14;">
                    <i class="mdi mdi-check me-1"></i>Convert
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Add-assignee status modal — Dependent / Need Help / Need Approval -->
<div class="modal fade" id="addAssigneeStatusModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" id="add-assignee-status-header" style="background: linear-gradient(135deg, #d63384 0%, #ab296a 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-account-arrow-right me-2"></i><span id="add-assignee-status-title">Mark as Dependent</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3 text-muted" id="add-assignee-status-help">Choose an assignee to add to this task.</p>
                <div class="mb-3">
                    <label for="add-assignee-status-assignee-id" class="form-label fw-bold">
                        Assignee <span class="text-danger" id="add-assignee-required-mark">*</span>
                    </label>
                    <select class="form-select" id="add-assignee-status-assignee-id">
                        <option value="">— Select assignee to add —</option>
                        @foreach($users ?? [] as $u)
                            <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Selected person will be added alongside existing assignees.</div>
                </div>
                <div class="mb-3" id="add-assignee-task-required-wrap">
                    <label for="add-assignee-status-reason" class="form-label fw-bold">Task Required <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="add-assignee-status-reason" placeholder="What is required from this person?">
                </div>
                <div class="alert alert-info mb-0">
                    <i class="mdi mdi-information me-2"></i>
                    Changing to: <strong id="add-assignee-status-label">Dependent</strong>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirm-add-assignee-status-btn" style="background:#d63384;border-color:#d63384;">
                    <i class="mdi mdi-check me-1"></i>Confirm
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Today Deleted Modal — recover tasks deleted today (incl. auto-expired daily auto-tasks) -->
<!-- Training Video View Modal (80% of screen) -->
<div class="modal fade" id="trainingVideoModal" tabindex="-1" aria-labelledby="trainingVideoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:80vw;width:80vw;">
        <div class="modal-content" style="height:80vh;">
            <div class="modal-header" style="background: linear-gradient(135deg, #56ab2f 0%, #a8e063 100%); color: white;">
                <h5 class="modal-title" id="trainingVideoModalLabel">
                    <i class="mdi mdi-school me-2"></i>Training Video
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0" style="background:#000;">
                <div id="training-video-frame-wrap" style="width:100%;height:100%;"></div>
                <div id="training-video-empty" class="d-none d-flex flex-column align-items-center justify-content-center text-center text-white h-100 p-4">
                    <i class="mdi mdi-video-off-outline" style="font-size:48px;opacity:0.6;"></i>
                    <p class="mt-3 mb-0">No training video link has been set yet.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Training Video Edit Link Modal (editor only) -->
<div class="modal fade" id="trainingVideoEditModal" tabindex="-1" aria-labelledby="trainingVideoEditModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #56ab2f 0%, #a8e063 100%); color: white;">
                <h5 class="modal-title" id="trainingVideoEditModalLabel">
                    <i class="mdi mdi-pencil me-2"></i>Edit Training Video Link
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="training-video-link-input" class="form-label">Video URL</label>
                <input type="url" class="form-control" id="training-video-link-input" placeholder="https://www.youtube.com/watch?v=...">
                <div class="form-text">Paste a YouTube, Vimeo, or direct video URL. Leave empty to remove.</div>
                <div class="invalid-feedback" id="training-video-link-feedback">Please enter a valid URL.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="training-video-save-btn">
                    <i class="mdi mdi-content-save me-1"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="todayDeletedModal" tabindex="-1" aria-labelledby="todayDeletedModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                <h5 class="modal-title" id="todayDeletedModalLabel">
                    <i class="mdi mdi-undo-variant me-2"></i>Today Deleted Tasks
                    <small class="ms-2 opacity-75" style="font-size: 0.75rem;">Recover anything that was deleted by mistake today</small>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                    <div class="text-muted small">
                        <i class="mdi mdi-information-outline"></i>
                        Only today's deletions are shown ({{ $taskBusinessTzLabel ?? 'California (PT)' }}). After midnight office time, use Deleted/Archive.
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="small text-muted d-inline-flex align-items-center">
                            <span style="display:inline-block; width:14px; height:14px; background:#fff3cd; border-left:3px solid #ffc107; margin-right:4px;"></span>
                            = Auto-deleted (missed)
                        </span>
                        <span class="small text-muted d-inline-flex align-items-center">
                            <span style="display:inline-block; width:14px; height:14px; background:#d1e7dd; border-left:3px solid #198754; margin-right:4px;"></span>
                            = Completed (Done)
                        </span>

                        <!-- Bulk revert: Selected (becomes active when at least 1 row is checked) -->
                        <button type="button" class="btn btn-sm btn-success" id="today-deleted-revert-selected-btn" disabled>
                            <i class="mdi mdi-undo-variant me-1"></i> Revert Selected (<span id="today-deleted-selected-count">0</span>)
                        </button>

                        <!-- Bulk revert: by category -->
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-warning text-dark dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="mdi mdi-undo-variant me-1"></i> Bulk Revert
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li>
                                    <a class="dropdown-item" href="#" data-bulk-mode="auto">
                                        <i class="mdi mdi-robot text-warning me-1"></i>
                                        Revert <strong>Auto-Expired</strong> (<span class="today-deleted-auto-num">0</span>)
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="#" data-bulk-mode="manual">
                                        <i class="mdi mdi-account me-1"></i>
                                        Revert <strong>Manual</strong> (<span class="today-deleted-manual-num">0</span>)
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="dropdown-item text-danger" href="#" data-bulk-mode="all">
                                        <i class="mdi mdi-undo me-1"></i>
                                        Revert <strong>ALL</strong> (<span class="today-deleted-total-num">0</span>)
                                    </a>
                                </li>
                            </ul>
                        </div>

                        <button type="button" class="btn btn-sm btn-outline-primary" id="today-deleted-refresh-btn">
                            <i class="mdi mdi-refresh me-1"></i> Refresh
                        </button>
                    </div>
                </div>

                <div id="today-deleted-loading" class="text-center py-4" style="display:none;">
                    <i class="mdi mdi-loading mdi-spin" style="font-size: 32px; color: #667eea;"></i>
                    <div class="text-muted mt-2">Loading today's deletions...</div>
                </div>

                <div id="today-deleted-empty" class="text-center py-4" style="display:none;">
                    <i class="mdi mdi-emoticon-happy-outline" style="font-size: 48px; color: #28a745;"></i>
                    <div class="text-muted mt-2">Nothing deleted today. Nothing to recover.</div>
                </div>

                <div id="today-deleted-table-wrap" style="display:none;">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 32px;">
                                        <input type="checkbox" id="today-deleted-select-all" class="form-check-input" title="Select all visible">
                                    </th>
                                    <th style="width: 90px;">Deleted At</th>
                                    <th>Title</th>
                                    <th style="width: 100px;">Type</th>
                                    <th style="width: 130px;">Assignor</th>
                                    <th style="width: 130px;">Assignee</th>
                                    <th style="width: 130px;">Deleted By</th>
                                    <th style="width: 100px;">Status</th>
                                    <th style="width: 110px;" class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody id="today-deleted-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <span class="me-auto text-muted small">
                    <strong><span id="today-deleted-count">0</span></strong> task(s) deleted today
                    <span id="today-deleted-breakdown" class="ms-1"></span>
                    <span id="today-deleted-truncated" class="ms-2 text-warning" style="display:none;">
                        <i class="mdi mdi-alert-circle-outline"></i>
                        Showing first <span id="today-deleted-returned">0</span> rows. Revert what you need then click Refresh to load more.
                    </span>
                </span>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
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
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-done-btn">
                        <i class="mdi mdi-check-circle text-success me-2"></i>
                        <strong>Mark Selected as Done</strong>
                        <small class="d-block text-muted">Complete all selected tasks with the same ATC</small>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-status-btn">
                        <i class="mdi mdi-swap-horizontal text-info me-2"></i>
                        <strong>Change Status</strong>
                        <small class="d-block text-muted">Set one status on all selected tasks</small>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-duplicate-btn">
                        <i class="mdi mdi-content-copy text-primary me-2"></i>
                        <strong>Duplicate</strong>
                        <small class="d-block text-muted">Create a new Todo copy of each selected task</small>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-delete-btn">
                        <i class="mdi mdi-delete text-danger me-2"></i>
                        <strong>Delete Selected Tasks</strong>
                        <small class="d-block text-muted">{{ !empty($canDeleteOthersTasks) ? 'You can delete any selected task' : 'You can only delete tasks you assigned. You can also delete corrective action tasks assigned to you' }}{{ empty($canDeleteCorrectiveTasks) ? '. Other CA tasks can only be deleted by the assignee or president@5core.com' : '' }}</small>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-assign-assignee-btn">
                        <i class="mdi mdi-account-plus text-success me-2"></i>
                        <strong>Assign Assignee</strong>
                        <small class="d-block text-muted">Add assignee to tasks that have none</small>
                    </a>
                    @if(!empty($canDeleteAnyTask))
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-assign-assignor-btn">
                        <i class="mdi mdi-account-star text-primary me-2"></i>
                        <strong>Assign Assignor</strong>
                        <small class="d-block text-muted">Add assignor to tasks that have none</small>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-priority-btn">
                        <i class="mdi mdi-flag text-warning me-2"></i>
                        <strong>Change Priority</strong>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-tid-btn">
                        <i class="mdi mdi-calendar text-info me-2"></i>
                        <strong>Change TID Date</strong>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-group-btn">
                        <i class="mdi mdi-folder-outline text-primary me-2"></i>
                        <strong>Change Group</strong>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-task-title-btn">
                        <i class="mdi mdi-text text-secondary me-2"></i>
                        <strong>Change Task Title</strong>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-assignee-btn">
                        <i class="mdi mdi-account-arrow-right text-success me-2"></i>
                        <strong>Change Assignee</strong>
                    </a>
                    <a href="#" class="list-group-item list-group-item-action" id="bulk-etc-btn">
                        <i class="mdi mdi-clock-outline text-primary me-2"></i>
                        <strong>Update ETC</strong>
                    </a>
                    @endif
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
                <button type="button" class="btn btn-primary" id="confirm-bulk-update-btn">
                    <i class="mdi mdi-check me-1"></i>Update
                </button>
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
                    <i class="mdi mdi-file-upload me-2"></i>Upload Tasks via Sheet
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="csv-upload-form" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <div class="alert alert-info">
                        <h6 class="alert-heading"><i class="mdi mdi-information me-2"></i>Sheet Format:</h6>
                        <p class="mb-1"><strong>Required:</strong> Task, Assignee</p>
                        <p class="mb-1"><strong>Optional:</strong> Assignor, Group, Priority, Status, Description, ETC Minutes, Start Date, L1, L2, Training, Video, Form, Form Report, Checklist, PL, Process, Corrective Action</p>
                        <p class="mb-1"><strong>Status Options:</strong> Todo, Working, Done, Partial, Need Help, Need Approval, Dependent, Approved, Hold, Monitor, Rework, Not Possible, Cancelled</p>
                        <p class="mb-1"><strong>Priority Options:</strong> Low, Normal, Urgent</p>
                        <p class="mb-0"><small class="text-muted">Download the <strong>Excel</strong> template. Click Assignee and choose the person from the dropdown. Use Assignee 2 / Assignee 3 for more people. Do not type a different name.</small></p>
                    </div>

                    <div class="mb-3">
                        <label for="csv-file" class="form-label fw-bold">Select CSV or Excel File <span class="text-danger">*</span></label>
                        <input type="file" class="form-control" id="csv-file" name="csv_file" accept=".csv,.txt,.xlsx,.xls,.xlsm,.ods" required>
                    </div>

                    <div class="mb-3">
                        <a href="{{ route('tasks.downloadTemplate') }}" class="btn btn-sm btn-outline-primary">
                            <i class="mdi mdi-download me-1"></i> Download Sample Template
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
                    <button type="submit" class="btn btn-success" id="upload-csv-submit">
                        <i class="mdi mdi-upload me-1"></i> Upload & Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Multiple Task Create Modal -->
<div class="modal fade" id="bulkTaskModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-plus-box-multiple me-2"></i>Create Multiple Tasks
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form action="{{ route('tasks.bulkStore') }}" method="POST" id="bulk-task-form">
                @csrf
                <div class="modal-body">
                    <div class="alert alert-info mb-3">
                        <i class="mdi mdi-information me-2"></i>
                        Enter one task title per line. All tasks will use the same assignee, priority, group, date, and link below.
                    </div>
                    <div class="mb-3">
                        <label for="bulk-task-titles" class="form-label fw-bold">Task titles <span class="text-danger">*</span></label>
                        <textarea class="form-control font-monospace" id="bulk-task-titles" name="titles" rows="8" placeholder="Task one&#10;Task two&#10;Task three" required></textarea>
                        <small class="text-muted">One task per line. Empty lines are ignored.</small>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="bulk-task-priority" class="form-label">Priority</label>
                            <select class="form-select" id="bulk-task-priority" name="priority" required>
                                <option value="low">Low</option>
                                <option value="normal" selected>Normal</option>
                                <option value="high">Urgent</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="bulk-task-assignee" class="form-label">Assign to <span class="text-danger">*</span></label>
                            <select class="form-select" id="bulk-task-assignee" name="assignee_id" required>
                                <option value="">— Select assignee —</option>
                                @foreach($users ?? [] as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="bulk-task-group" class="form-label">Group</label>
                            <input type="text" class="form-control" id="bulk-task-group" name="group" placeholder="Optional group name">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="bulk-task-link1" class="form-label">Link (L1)</label>
                            <input type="url" class="form-control" id="bulk-task-link1" name="link1" placeholder="https://example.com">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label for="bulk-task-tid" class="form-label">TID / Start date</label>
                            <input type="datetime-local" class="form-control" id="bulk-task-tid" name="tid" value="{{ now()->format('Y-m-d\TH:i') }}">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="bulk-task-etc" class="form-label">ETC (min)</label>
                            <input type="number" class="form-control" id="bulk-task-etc" name="etc_minutes" value="10" min="1" placeholder="10">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="mdi mdi-plus-box-multiple me-1"></i> Create tasks
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bulk Assign Assignee Modal -->
<div class="modal fade" id="bulkAssigneeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-account-plus me-2"></i>Assign Assignee to Selected Tasks
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p><strong>Select user(s) to assign to <span id="bulk-assignee-count">0</span> selected task(s):</strong></p>
                <div class="mb-3">
                    <label class="form-label">Select Assignee(s):</label>
                    <div style="max-height: 300px; overflow-y: auto; border: 1px solid #dee2e6; padding: 10px; border-radius: 8px;">
                        @foreach($users ?? [] as $user)
                            <div class="form-check mb-2">
                                <input class="form-check-input bulk-assignee-checkbox" 
                                       type="checkbox" 
                                       value="{{ $user->email }}" 
                                       id="bulk_assignee_{{ $user->id }}">
                                <label class="form-check-label" for="bulk_assignee_{{ $user->id }}">
                                    {{ $user->name }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <small class="text-muted">Select one or more users to assign to all selected tasks</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-success" id="confirm-bulk-assignee-btn">
                    <i class="mdi mdi-check me-1"></i>Assign to Tasks
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Assign Assignor Modal (Admin Only) -->
<div class="modal fade" id="bulkAssignorModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                <h5 class="modal-title">
                    <i class="mdi mdi-account-star me-2"></i>Assign Assignor to Selected Tasks
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p><strong>Select assignor for <span id="bulk-assignor-count">0</span> selected task(s):</strong></p>
                <div class="mb-3">
                    <label class="form-label">Select Assignor:</label>
                    <select class="form-select" id="bulk-assignor-select">
                        <option value="">Select User</option>
                        @foreach($users ?? [] as $user)
                            <option value="{{ $user->email }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted">This user will be set as the creator of all selected tasks</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" id="confirm-bulk-assignor-btn">
                    <i class="mdi mdi-check me-1"></i>Assign as Assignor
                </button>
            </div>
        </div>
    </div>
</div>

<!-- TAT Line Graph Modal -->
<div class="modal fade" id="tatChartModal" tabindex="-1" aria-labelledby="tatChartModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-chart-wide">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="tatChartModalLabel">
                    <i class="mdi mdi-chart-line me-2"></i>TAT – Last 30 Days (Avg days)
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div style="height: 160px;">
                    <canvas id="tat-line-chart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Missed Line Graph Modal -->
<div class="modal fade" id="missedChartModal" tabindex="-1" aria-labelledby="missedChartModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-chart-wide">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="missedChartModalLabel">
                    <i class="mdi mdi-chart-line me-2"></i>Missed Tasks – Last 30 Days (Count)
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div style="height: 160px;">
                    <canvas id="missed-line-chart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Shared Add / Edit Task side panel (offcanvas) — replaces the separate create/edit pages -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="taskFormOffcanvas" aria-labelledby="taskFormOffcanvasLabel"
     style="width: 440px; max-width: 92vw;">
    <div class="offcanvas-header" style="background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); color:#fff; padding: 12px 16px;">
        <h5 class="offcanvas-title mb-0" id="taskFormOffcanvasLabel">
            <i class="mdi mdi-pencil me-1" id="task-form-title-icon"></i>
            <span id="task-form-title">Edit Task</span>
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body" style="padding: 15px;">
        <div id="task-form-alert"></div>

        <div id="task-form-assignee-note" class="alert alert-info py-2 px-2 mb-2" style="font-size: 11px; display: none;">
            <i class="mdi mdi-information-outline me-1"></i>
            Group, task title, description, date and assignee are locked for you —
            but you can attach reference / SOP / proof links below.
        </div>

        <form id="task-form" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="_method" id="tf_method" value="">
            <input type="hidden" id="tf_task_id" value="">

            <div class="mb-2">
                <label for="tf_group" class="form-label fw-bold" style="font-size: 12px;">Group</label>
                <input type="text" class="form-control form-control-sm tf-lockable" id="tf_group" name="group" placeholder="Group">
            </div>
            <div class="mb-2">
                <label for="tf_title" class="form-label fw-bold" style="font-size: 12px;">Task <span class="text-danger">*</span></label>
                <input type="text" class="form-control form-control-sm tf-lockable" id="tf_title" name="title" placeholder="Enter Task">
            </div>
            {{-- Status: edit mode only, for users who may change it (admin / assignor / assignee).
                 Uses the same .status-select handler as the table column (Done / Rework /
                 Dependent / Need Help / Need Approval open their own modal). --}}
            <div class="mb-2" id="tf-status-wrap" style="display: none;">
                <label for="tf_status" class="form-label fw-bold" style="font-size: 12px;">Status</label>
                <div class="d-flex align-items-center gap-2">
                    <select class="form-select form-select-sm status-select" id="tf_status" data-task-id="" data-current-status=""></select>
                    <span id="tf-done-when" class="task-done-when" style="display: none;"></span>
                </div>
            </div>
            <div class="mb-2">
                <label for="tf_description" class="form-label fw-bold" style="font-size: 12px;">Description</label>
                <textarea class="form-control form-control-sm tf-lockable" id="tf_description" name="description" rows="3" placeholder="Add details, steps or context for this task (optional)" style="resize: vertical;"></textarea>
            </div>

            <div class="mb-2 tf-image-wrap">
                <label class="form-label fw-bold mb-1" style="font-size: 12px;">
                    <i class="mdi mdi-monitor-screenshot me-1"></i>Screenshots
                </label>
                <div id="tf_screenshot_list" class="d-flex flex-wrap gap-2 mb-2"></div>
                <div id="tf_screenshot_paste" class="rounded px-2 py-2 text-center mb-1" tabindex="0" contenteditable="true">
                    Click here, then <strong>Ctrl+V</strong> / <strong>Cmd+V</strong> to paste.
                    You can add multiple screenshots.
                </div>
                <input type="file" class="form-control form-control-sm" id="tf_screenshots" accept="image/*" multiple>
                <div class="form-text mb-0" style="font-size:10px;">Win+Shift+S or Cmd+Shift+4, then paste. Or choose files. Max 12.</div>
            </div>

            <div class="mb-2">
                <label for="tf_assignee_id" class="form-label fw-bold" style="font-size: 12px;">Assignee <span class="text-danger">*</span></label>
                <select class="form-select form-select-sm tf-lockable tf-select2" id="tf_assignee_id" name="assignee_ids[]" multiple>
                    @foreach($users as $user)
                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="mb-2" id="tf-split-wrap">
                <label for="tf_split_tasks" class="d-flex align-items-center gap-2 mb-0 border rounded px-2 tf-lockable" style="min-height: 31px; cursor: pointer;">
                    <input type="checkbox" class="form-check-input m-0 tf-lockable" id="tf_split_tasks" name="split_tasks" value="1">
                    <span style="font-size: 12px;">Split task</span>
                </label>
                <div class="form-text mb-0" style="font-size:10px;">Select more than one person. Each one gets their own copy of this task.</div>
            </div>
            <div class="mb-2">
                <label for="tf_etc_minutes" class="form-label fw-bold" style="font-size: 12px;">ETC (Min) <span class="text-danger">*</span></label>
                <input type="number" class="form-control form-control-sm tf-lockable" id="tf_etc_minutes" name="etc_minutes" placeholder="10" min="1">
            </div>
            <div class="mb-2">
                <label class="form-label fw-bold" style="font-size: 12px;">Corrective Action</label>
                <label for="tf_is_corrective_action" class="d-flex align-items-center gap-2 mb-0 border rounded px-2 tf-lockable" style="min-height: 31px; cursor: pointer;">
                    <input type="checkbox" class="form-check-input m-0 tf-lockable" id="tf_is_corrective_action" name="is_corrective_action" value="1">
                    <img src="{{ asset('assets/images/task-ca-icon.png') }}" alt="Corrective Action" style="width: 24px; height: 24px; object-fit: contain;">
                    <span style="font-size: 12px;">CA</span>
                </label>
            </div>

            <div class="mb-2">
                <button type="button" class="btn btn-sm btn-outline-secondary w-100" id="tf-toggle-more" style="font-size: 11px;">
                    <i class="mdi mdi-chevron-down" id="tf-toggle-icon"></i> More Fields
                </button>
            </div>

            <div id="tf-more-fields" style="display: none;">
                <div class="mb-2">
                    <label for="tf_priority" class="form-label fw-bold" style="font-size: 12px;">Priority <span class="text-danger">*</span></label>
                    <select class="form-select form-select-sm tf-lockable" id="tf_priority" name="priority">
                        <option value="normal">Normal</option>
                        <option value="high">Urgent</option>
                        <option value="low">Low</option>
                    </select>
                </div>
                <div class="mb-2">
                    <label for="tf_assignor_id" class="form-label fw-bold" style="font-size: 12px;">Assignor <span class="text-danger">*</span></label>
                    {{-- Always a dropdown: when editing, the task's assignor (or president) may reassign it.
                         When adding, only the president may pick someone else (JS locks it otherwise). --}}
                    <select class="form-select form-select-sm tf-select2" id="tf_assignor_id" name="assignor_id">
                        <option value="">Please Select</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label for="tf_tid" class="form-label fw-bold" style="font-size: 12px;">TID</label>
                    <input type="datetime-local" class="form-control form-control-sm" id="tf_tid" name="tid" readonly tabindex="-1" style="pointer-events: none; background-color: #e9ecef;">
                </div>
                <div class="row">
                    <div class="col-6 mb-2">
                        <label for="tf_l1" class="form-label fw-bold" style="font-size: 12px;">L1</label>
                        <input type="text" class="form-control form-control-sm" id="tf_l1" name="l1" placeholder="L1">
                    </div>
                    <div class="col-6 mb-2">
                        <label for="tf_l2" class="form-label fw-bold" style="font-size: 12px;">L2</label>
                        <input type="text" class="form-control form-control-sm" id="tf_l2" name="l2" placeholder="L2">
                    </div>
                </div>
                <div class="mb-2">
                    <label for="tf_training_link" class="form-label fw-bold" style="font-size: 12px;">Training</label>
                    <input type="text" class="form-control form-control-sm" id="tf_training_link" name="training_link" placeholder="Training Link">
                </div>
                <div class="mb-2">
                    <label for="tf_video_link" class="form-label fw-bold" style="font-size: 12px;">Video</label>
                    <input type="text" class="form-control form-control-sm" id="tf_video_link" name="video_link" placeholder="Video Link">
                </div>
                <div class="mb-2">
                    <label for="tf_form_report_link" class="form-label fw-bold" style="font-size: 12px;">Report</label>
                    <input type="text" class="form-control form-control-sm" id="tf_form_report_link" name="form_report_link" placeholder="Report Link">
                </div>
                <div class="mb-2">
                    <label for="tf_checklist_link" class="form-label fw-bold" style="font-size: 12px;">Checklist</label>
                    <input type="text" class="form-control form-control-sm" id="tf_checklist_link" name="checklist_link" placeholder="Checklist">
                </div>
            </div>

            <div class="mt-3">
                <button type="submit" class="btn btn-sm btn-success w-100" id="tf-submit-btn">
                    <i class="mdi mdi-check-circle me-1"></i> <span id="tf-submit-label">Save Task</span>
                </button>
            </div>
        </form>

        <div id="task-form-convert-wrap" style="display: none;">
            <button type="button" id="tf-convert-btn" class="btn btn-sm w-100 mt-2" data-id=""
                    style="background:#fd7e14;border-color:#fd7e14;color:#fff;">
                <i class="mdi mdi-robot me-1"></i> Convert to Automated
            </button>
        </div>

        <div id="task-form-delete-wrap" style="display: none;">
            <button type="button" id="tf-delete-btn" class="btn btn-sm btn-outline-danger w-100 mt-2" data-id="">
                <i class="mdi mdi-delete me-1"></i> Delete Task
            </button>
        </div>
    </div>
</div>


@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>
        var tatChartData = @json($tatChartData ?? []);
        var tatLineChart = null;
        var missedChartData = @json($missedChartData ?? []);
        var missedLineChart = null;
        /** From performance reviews (not recalculated from task filters) */
        var performanceAverageScore = @json($stats['average_score'] ?? null);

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
            var selectedTasks = [];
            var bulkActionType = '';
            var isAdmin = {{ $isAdmin ? 'true' : 'false' }};
            var canDeleteAnyTask = {{ isset($canDeleteAnyTask) && $canDeleteAnyTask ? 'true' : 'false' }};
            var canDeleteOthersTasks = {{ !empty($canDeleteOthersTasks) ? 'true' : 'false' }};
            var canDeleteCorrectiveTasks = {{ !empty($canDeleteCorrectiveTasks) ? 'true' : 'false' }};
            var currentUserId = {{ Auth::id() }};
            var canChangeTaskAssignorOnAdd = {{ !empty($canChangeTaskAssignor) ? 'true' : 'false' }};
            var currentUserEmail = {!! json_encode(Auth::user()->email) !!};
            var currentUserName = {!! json_encode(Auth::user()->name) !!};
            var suppressAssignFilterApply = false;
            /** Set from session (e.g. Task Summary dot); OR filter assignor/assignee; cleared when assignee dropdown changes away from this name */
            var taskManagerSessionUserFocus = @json(trim((string) ($selectedUserName ?? '')));
            var taskBusinessToday = @json($taskBusinessToday ?? '');
            // Auto-deleted missed tasks are listed on /tasks/deleted, not in this table.
            // They are kept here only for the MISSED badge count.
            var autoDeletedRows = [];
            var sundayWorkKeys = @json(array_keys(\App\Support\AutomatedTaskSundayRule::exemptUsers()));
            // Overdue uses the California calendar date (not the business timezone's date).
            var taskOverdueToday = @json($taskOverdueToday ?? ($taskBusinessToday ?? ''));
            /** Groups (Sourcing / Purchase) that get a longer overdue window, and how many days */
            var taskLongOverdueGroups = @json(\App\Support\TaskBusinessTime::longOverdueGroups());
            var taskLongOverdueDays = {{ (int) \App\Support\TaskBusinessTime::longOverdueDays() }};
            var taskOverdueRulesByUser = @json(\App\Support\TaskOverdueRules::mapByUserId());
            var taskOverdueRulesByEmail = @json(\App\Support\TaskOverdueRules::mapByEmail());
            var taskBusinessTzShort = @json($taskBusinessTzShort ?? 'PT');
            var taskBusinessTzLabel = @json($taskBusinessTzLabel ?? 'California (PT)');

            function currentUserIsAssigneeOnTask(rowData) {
                if (!rowData) return false;
                if (rowData.assignee_ids && rowData.assignee_ids.length) {
                    for (var i = 0; i < rowData.assignee_ids.length; i++) {
                        if (parseInt(rowData.assignee_ids[i], 10) === currentUserId) {
                            return true;
                        }
                    }
                }
                if (rowData.assignee_id && parseInt(rowData.assignee_id, 10) === currentUserId) {
                    return true;
                }
                if (currentUserEmail && rowData.assignee_email) {
                    var parts = String(rowData.assignee_email).split(',').map(function (e) {
                        return e.trim().toLowerCase();
                    });
                    var me = String(currentUserEmail).trim().toLowerCase();
                    return parts.indexOf(me) !== -1;
                }
                return false;
            }

            function taskIsCorrectiveAction(rowData) {
                if (!rowData) return false;
                var v = rowData.is_corrective_action;
                return v === true || v === 1 || v === '1';
            }

            function currentUserIsAssignorOnTask(rowData) {
                if (!rowData) return false;
                var assignorId = rowData.assignor_id != null ? parseInt(rowData.assignor_id, 10) : NaN;
                if (!isNaN(assignorId) && assignorId === currentUserId) return true;
                var stored = String(rowData.assignor_email || rowData.assignor || '').trim().toLowerCase();
                if (!stored) return false;
                var meEmail = String(currentUserEmail || '').trim().toLowerCase();
                if (meEmail && stored === meEmail) return true;
                var meName = String(currentUserName || '').trim().toLowerCase();
                if (meName && stored === meName) return true;
                var meFirst = meName.split(/\s+/)[0] || '';
                return meFirst !== '' && stored.indexOf(' ') === -1 && stored === meFirst;
            }

            // Normal task -> automated task: assignor / president, not already automated, not a subtask, not ATE.
            function canConvertTaskToAutomated(rowData) {
                if (!rowData) return false;
                if (rowData.is_automate_task == 1 || rowData.is_automate_task === true || rowData.is_automate_task === '1') return false;
                if (rowData.automate_task_id) return false;
                if (rowData.is_ate_task == 1 || rowData.is_ate_task === true || String(rowData.is_ate_task) === '1') return false;
                if (rowData.parent_task_id && parseInt(rowData.parent_task_id, 10) > 0) return false;
                return canDeleteAnyTask || currentUserIsAssignorOnTask(rowData);
            }

            function userCanDeleteTaskRow(rowData) {
                if (!rowData) return false;
                if (canDeleteOthersTasks) return true;
                if (taskIsCorrectiveAction(rowData)) {
                    return currentUserIsAssigneeOnTask(rowData);
                }
                return currentUserIsAssignorOnTask(rowData);
            }

            function taskScreenshotNames(data) {
                var names = [];
                if (data && Array.isArray(data.screenshots)) {
                    names = data.screenshots.slice();
                }
                if (data && data.image && names.indexOf(data.image) === -1) {
                    names.unshift(data.image);
                }
                return names.filter(function(name) { return !!name; });
            }

            function taskScreenshotsViewHtml(data) {
                var names = taskScreenshotNames(data);
                if (!names.length) return '';
                var thumbs = names.map(function(name) {
                    var url = '/uploads/tasks/' + escapeHtml(name);
                    return '<a href="' + url + '" target="_blank" rel="noopener" class="me-1 mb-1 d-inline-block">' +
                        '<img src="' + url + '" class="img-thumbnail" style="max-width:140px;max-height:140px;object-fit:cover;cursor:zoom-in;">' +
                        '</a>';
                }).join('');
                return '<tr><th style="color:#6c757d;font-weight:600;vertical-align:top;">Screenshots:</th><td>' + thumbs + '</td></tr>';
            }

            var TASK_INDEX_FILTERS_KEY = 'taskManager.indexFilters.v1';

            function persistTaskIndexFilters() {
                // Do not cache toolbar filters. Restoring them made the page
                // reopen on a previous user and delayed "show all" after clear.
            }

            function restoreTaskIndexFilters() {
                try {
                    localStorage.removeItem(TASK_INDEX_FILTERS_KEY);
                    localStorage.removeItem('taskManager.indexFilters.v2');
                } catch (e) { /* ignore */ }
            }

            function taskFilterUserMatcher(params, data) {
                var term = $.trim(params.term || '');
                if (term === '') {
                    return data;
                }
                if (data.children && data.children.length > 0) {
                    var children = [];
                    $.each(data.children, function (_i, child) {
                        var childMatch = taskFilterUserMatcher(params, child);
                        if (childMatch != null) {
                            children.push(childMatch);
                        }
                    });
                    if (!children.length) {
                        return null;
                    }
                    return {
                        text: data.text,
                        children: children,
                        disabled: data.disabled,
                        title: data.title,
                        element: data.element
                    };
                }
                var needle = term.toLowerCase();
                var text = String(data.text || '').toLowerCase();
                var email = data.element && data.element.getAttribute
                    ? String(data.element.getAttribute('data-email') || '').toLowerCase()
                    : '';
                if (text.indexOf(needle) > -1 || (email && email.indexOf(needle) > -1)) {
                    return data;
                }
                return null;
            }

            $('#filter-assignor').select2({
                theme: 'bootstrap-5',
                width: '100%',
                allowClear: true,
                placeholder: 'Assignor',
                matcher: taskFilterUserMatcher
            });
            $('#filter-assignee').select2({
                theme: 'bootstrap-5',
                width: '100%',
                allowClear: true,
                placeholder: 'Assignee',
                matcher: taskFilterUserMatcher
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
                var tatNumeric = values.filter(function(v) { return v != null && !isNaN(v); });
                var tatMin = tatNumeric.length ? Math.min.apply(null, tatNumeric) : 0;
                var tatMax = tatNumeric.length ? Math.max.apply(null, tatNumeric) : 1;
                if (tatMin === tatMax) { tatMax = tatMin + 1; }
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
                                beginAtZero: false,
                                min: tatMin,
                                max: tatMax,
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
                var missedNumeric = values.filter(function(v) { return v != null && !isNaN(v); });
                var missedMin = missedNumeric.length ? Math.min.apply(null, missedNumeric) : 0;
                var missedMax = missedNumeric.length ? Math.max.apply(null, missedNumeric) : 1;
                if (missedMin === missedMax) { missedMax = missedMin + 1; }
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
                                beginAtZero: false,
                                min: missedMin,
                                max: missedMax,
                                title: { display: true, text: 'Count' },
                                ticks: { stepSize: 1 }
                            }
                        }
                    }
                });
            }
            
            /** Parse start_date / TID; label e.g. "3rd Apr", title "DD/MM/YYYY" for tooltip. */
            function addDaysYmd(ymd, days) {
                var p = String(ymd).split('-').map(Number);
                if (p.length < 3 || isNaN(p[0]) || isNaN(p[1]) || isNaN(p[2])) {
                    return ymd;
                }
                var d = new Date(p[0], p[1] - 1, p[2] + days);
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            }

            // Whole days from ymd `a` to ymd `b` (b - a), DST-safe.
            function diffDaysYmd(a, b) {
                var pa = String(a).split('-').map(Number);
                var pb = String(b).split('-').map(Number);
                if (pa.length < 3 || pb.length < 3 || pa.concat(pb).some(isNaN)) {
                    return 0;
                }
                return Math.round((Date.UTC(pb[0], pb[1] - 1, pb[2]) - Date.UTC(pa[0], pa[1] - 1, pa[2])) / 86400000);
            }

            // Round type badge shown before the task title (table + mobile cards):
            // ATE = created by an Auto Task Event rule; D / W / M = daily / weekly / monthly automated task.
            function taskTypeBadgeHtml(rowData) {
                if (!rowData) return '';
                var label = '', title = '', bg = '';
                if (rowData.is_ate_task == 1 || rowData.is_ate_task === true || String(rowData.is_ate_task) === '1') {
                    label = 'ATE'; title = 'Auto Task Event'; bg = '#ec4899';
                } else if (isAutomatedTask(rowData)) {
                    var freq = String(rowData.schedule_type || '').toLowerCase();
                    if (freq === 'daily') { label = 'D'; title = 'Daily'; bg = '#0d6efd'; }
                    else if (freq === 'weekly') { label = 'W'; title = 'Weekly'; bg = '#6f42c1'; }
                    else if (freq === 'monthly') { label = 'M'; title = 'Monthly'; bg = '#0f766e'; }
                }
                if (!label) return '';
                return '<span class="task-type-badge" data-full="' + title + '" data-bg="' + bg + '" style="display:inline-flex;align-items:center;justify-content:center;cursor:default;' +
                    'width:24px;height:24px;border-radius:50%;background:' + bg + ';color:#fff;font-weight:700;' +
                    'font-size:' + (label.length > 1 ? '8px' : '11px') + ';line-height:1;margin-right:6px;vertical-align:middle;flex-shrink:0;">' +
                    label + '</span>';
            }

            // Hover (or tap) on a type badge shows the full name (Daily / Weekly / Monthly / Auto Task Event).
            // A fixed-position bubble is used because Tabulator cells clip anything that overflows them.
            var $taskTypeTip = null;
            var taskTypeTipTimer = null;
            function hideTaskTypeTip() {
                clearTimeout(taskTypeTipTimer);
                if ($taskTypeTip) { $taskTypeTip.remove(); $taskTypeTip = null; }
            }
            function showTaskTypeTip(el) {
                hideTaskTypeTip();
                var full = el.getAttribute('data-full');
                if (!full) return;
                var rect = el.getBoundingClientRect();
                $taskTypeTip = $('<div/>').text(full).css({
                    position: 'fixed', zIndex: 20000, pointerEvents: 'none',
                    background: el.getAttribute('data-bg') || '#333', color: '#fff',
                    fontSize: '12px', fontWeight: 700, padding: '4px 10px', borderRadius: '12px',
                    whiteSpace: 'nowrap', boxShadow: '0 2px 8px rgba(0,0,0,.25)',
                    left: Math.max(4, rect.left) + 'px', top: (rect.bottom + 6) + 'px'
                }).appendTo('body');
            }
            $(document).on('mouseenter', '.task-type-badge', function() { showTaskTypeTip(this); });
            $(document).on('mouseleave', '.task-type-badge', hideTaskTypeTip);
            $(document).on('click', '.task-type-badge', function(e) {
                e.stopPropagation();
                showTaskTypeTip(this);
                taskTypeTipTimer = setTimeout(hideTaskTypeTip, 1800);
            });
            $(window).on('scroll resize', hideTaskTypeTip);

            function isWeeklyOrMonthlyAutoTask(rowData) {
                if (!rowData) {
                    return false;
                }
                var isAuto = rowData.is_automate_task == 1 || rowData.is_automate_task === true || rowData.is_automate_task === '1';
                var freq = String(rowData.schedule_type || '').toLowerCase();
                return isAuto && (freq === 'weekly' || freq === 'monthly');
            }

            function createdBusinessDate(rowData) {
                if (!rowData) {
                    return null;
                }
                var created = rowData.created_at ? String(rowData.created_at).slice(0, 10) : '';
                if (/^\d{4}-\d{2}-\d{2}$/.test(created)) {
                    return created;
                }
                return rowData.tid_business_date || null;
            }

            function taskAssigneeIds(rowData) {
                var ids = [];
                if (rowData && rowData.assignee_ids && rowData.assignee_ids.length) {
                    ids = rowData.assignee_ids.slice();
                } else if (rowData && rowData.assignee_id) {
                    ids = [rowData.assignee_id];
                }
                return ids;
            }

            function taskAssigneeEmails(rowData) {
                var raw = rowData && (rowData.assignee_email || rowData.assign_to)
                    ? String(rowData.assignee_email || rowData.assign_to)
                    : '';
                if (!raw) return [];
                return raw.split(',').map(function (email) {
                    return email.trim().toLowerCase();
                }).filter(Boolean);
            }

            function overdueRuleMatch(rowData) {
                var ids = taskAssigneeIds(rowData);
                var emails = taskAssigneeEmails(rowData);
                var rules = [];
                var unruled = false;
                var saw = false;
                if (ids.length) {
                    ids.forEach(function (id) {
                        saw = true;
                        var rule = taskOverdueRulesByUser[String(id)];
                        if (rule) rules.push(rule);
                        else unruled = true;
                    });
                } else if (emails.length) {
                    emails.forEach(function (email) {
                        saw = true;
                        var rule = taskOverdueRulesByEmail[email];
                        if (rule) rules.push(rule);
                        else unruled = true;
                    });
                }
                if (!saw || !rules.length) return null;
                var best = rules[0];
                rules.forEach(function (rule) {
                    if (Number(rule.days) < Number(best.days)) best = rule;
                });
                return { best: best, unruled: unruled };
            }

            function executiveRuleAnchorYmd(rowData) {
                if (isWeeklyOrMonthlyAutoTask(rowData)) {
                    return createdBusinessDate(rowData);
                }
                var bd = rowData.tid_business_date || (rowData.start_date ? String(rowData.start_date).slice(0, 10) : '');
                return /^\d{4}-\d{2}-\d{2}$/.test(bd) ? bd : null;
            }

            function isOverdueByAllowedDays(rowData, days) {
                var anchor = executiveRuleAnchorYmd(rowData);
                if (!anchor || !taskOverdueToday) return false;
                return taskOverdueToday >= addDaysYmd(anchor, Number(days) || 0);
            }

            function safeOverdueColor(color) {
                return /^#[0-9A-Fa-f]{6}$/.test(String(color || '')) ? String(color) : '#dc3545';
            }

            function overdueDateColor(rowData) {
                if (!isOverdueByBusinessTid(rowData)) return '#0d6efd';
                var match = overdueRuleMatch(rowData);
                if (match && isOverdueByAllowedDays(rowData, match.best.days)) {
                    return safeOverdueColor(match.best.color);
                }
                return '#dc3545';
            }

            function overdueIconTitle(rowData) {
                var base = rowData && rowData.status === 'Done'
                    ? 'Overdue - Done, waiting for the assignor to check and delete'
                    : 'Overdue';
                var match = overdueRuleMatch(rowData);
                if (match && match.best && match.best.name) {
                    base += ' — ' + match.best.name + ' (' + match.best.days + ' days allowed)';
                }
                return base;
            }

            function isOverdueByDefaultTiming(rowData) {
                // Sourcing / Purchase group: overdue 15 days after TID (created date for weekly/monthly auto).
                var grpName = String(rowData.group || '').trim().toLowerCase();
                if (grpName && taskLongOverdueGroups.indexOf(grpName) !== -1) {
                    var longAnchor = isWeeklyOrMonthlyAutoTask(rowData)
                        ? createdBusinessDate(rowData)
                        : (rowData.tid_business_date || (rowData.start_date ? String(rowData.start_date).slice(0, 10) : null));
                    if (!longAnchor || !/^\d{4}-\d{2}-\d{2}$/.test(longAnchor)) {
                        return false;
                    }
                    return taskOverdueToday >= addDaysYmd(longAnchor, taskLongOverdueDays);
                }

                // Weekly/monthly automated tasks: overdue 6 days after created_at.
                if (isWeeklyOrMonthlyAutoTask(rowData)) {
                    var created = createdBusinessDate(rowData);
                    if (!created) {
                        return false;
                    }
                    return taskOverdueToday >= addDaysYmd(created, 6);
                }
                var bd = rowData.tid_business_date;
                if (!bd) {
                    return false;
                }
                // Daily automated tasks: overdue the day after TID. Everything else: TID + 1 day grace.
                var isAutoRow = rowData.is_automate_task == 1 || rowData.is_automate_task === true || rowData.is_automate_task === '1';
                if (isAutoRow && String(rowData.schedule_type || '').toLowerCase() === 'daily') {
                    return taskOverdueToday > bd;
                }
                return taskOverdueToday > addDaysYmd(bd, 1);
            }

            // Red alert triangle beside the task name: every task counted as MISSED, plus every
            // overdue one (including Done tasks the assignor has not yet checked and deleted).
            function missedAlertHtml(rowData, size) {
                var missed = taskCountsAsMissed(rowData);
                if (!missed && !isOverdueByBusinessTid(rowData)) {
                    return '';
                }
                var label = missed ? 'Missed' : 'Overdue';
                return '<i class="mdi mdi-alert task-missed-alert" title="' + label + '" aria-label="' + label + '" style="color:#dc3545;font-size:' + size + 'px;margin-right:4px;vertical-align:middle;"></i>';
            }

            function isOverdueByBusinessTid(rowData) {
                // A Done task still in the list = the assignor has not checked and deleted it,
                // so it is overdue by the same timing as any other task (it counts against the assignor).
                // Auto-deleted missed rows are counted under MISSED only.
                if (!rowData || rowData.status === 'Archived' || rowData.missed_archived) {
                    return false;
                }
                if (!taskOverdueToday) {
                    return false;
                }
                var match = overdueRuleMatch(rowData);
                if (match) {
                    var byRule = isOverdueByAllowedDays(rowData, match.best.days);
                    if (!match.unruled) return byRule;
                    return byRule || isOverdueByDefaultTiming(rowData);
                }
                return isOverdueByDefaultTiming(rowData);
            }

            // First California date the TID turns red (or the rule color).
            function turnsRedOnYmd(rowData) {
                if (!rowData) return null;
                var dates = [];
                var match = overdueRuleMatch(rowData);
                if (match) {
                    var anchor = executiveRuleAnchorYmd(rowData);
                    if (anchor) dates.push(addDaysYmd(anchor, Number(match.best.days) || 0));
                    if (!match.unruled) return dates[0] || null;
                }
                var grpName = String(rowData.group || '').trim().toLowerCase();
                if (grpName && taskLongOverdueGroups.indexOf(grpName) !== -1) {
                    var longAnchor = isWeeklyOrMonthlyAutoTask(rowData)
                        ? createdBusinessDate(rowData)
                        : (rowData.tid_business_date || (rowData.start_date ? String(rowData.start_date).slice(0, 10) : null));
                    if (longAnchor && /^\d{4}-\d{2}-\d{2}$/.test(longAnchor)) {
                        dates.push(addDaysYmd(longAnchor, taskLongOverdueDays));
                    }
                } else if (isWeeklyOrMonthlyAutoTask(rowData)) {
                    var created = createdBusinessDate(rowData);
                    if (created) dates.push(addDaysYmd(created, 6));
                } else if (rowData.tid_business_date) {
                    var isAutoRow = rowData.is_automate_task == 1 || rowData.is_automate_task === true || rowData.is_automate_task === '1';
                    var extra = (isAutoRow && String(rowData.schedule_type || '').toLowerCase() === 'daily') ? 1 : 2;
                    dates.push(addDaysYmd(rowData.tid_business_date, extra));
                }
                if (!dates.length) return null;
                dates.sort();
                return dates[0];
            }

            // Days a task has been overdue: 1 on the first day it turns red, +1 each day after.
            function overdueDaysForRow(rowData) {
                if (!isOverdueByBusinessTid(rowData)) return 0;
                var redOn = turnsRedOnYmd(rowData);
                if (!redOn || !taskOverdueToday) return 1;
                return Math.max(1, diffDaysYmd(redOn, taskOverdueToday) + 1);
            }

            // Yellow triangle for the 24 hours before the date turns red.
            function isWithin24HoursOfTurningRed(rowData) {
                if (!rowData || rowData.status === 'Archived' || !taskOverdueToday) return false;
                if (isOverdueByBusinessTid(rowData)) return false;
                var redOn = turnsRedOnYmd(rowData);
                if (!redOn) return false;
                return taskOverdueToday === addDaysYmd(redOn, -1);
            }

            function tidAlertHtml(rowData, size) {
                size = size || 12;
                if (isOverdueByBusinessTid(rowData)) {
                    return '<i class="mdi mdi-alert" title="' + escAttr(overdueIconTitle(rowData)) + '" style="color:' + overdueDateColor(rowData) + ';font-size:' + size + 'px;margin-right:2px;vertical-align:middle;"></i>';
                }
                if (isWithin24HoursOfTurningRed(rowData)) {
                    return '<i class="mdi mdi-alert" title="Turns red within 24 hours" style="color:#eab308;font-size:' + size + 'px;margin-right:2px;vertical-align:middle;"></i>';
                }
                return '';
            }

            // Missed applies to every task, not only rows already stamped status "Missed".
            // Weekly/monthly automated tasks: created date + 6 days.
            // Daily automated and normal tasks: the TID day has passed.
            function isSundayOffTaskRow(rowData) {
                if (!rowData) {
                    return false;
                }
                var start = String(rowData.start_date || rowData.tid_business_date || '');
                var ymd = start.slice(0, 10);
                if (!/^\d{4}-\d{2}-\d{2}$/.test(ymd)) {
                    return false;
                }
                var day = new Date(ymd + 'T12:00:00');
                if (isNaN(day.getTime()) || day.getDay() !== 0) {
                    return false;
                }
                var keys = String(rowData.assignee_email || rowData.assign_to || rowData.assignee_name || '')
                    .toLowerCase()
                    .split(/[,;]+/)
                    .map(function (part) { return part.trim(); })
                    .filter(Boolean);
                for (var i = 0; i < keys.length; i++) {
                    if (sundayWorkKeys.indexOf(keys[i]) !== -1) {
                        return false;
                    }
                }
                return true;
            }

            function taskCountsAsMissed(rowData) {
                if (!rowData) {
                    return false;
                }
                // Sunday is off for everyone except China users, Candy and Sruthi.
                if (isSundayOffTaskRow(rowData)) {
                    return false;
                }
                var status = String(rowData.status || '').trim();
                if (status === 'Done' || status === 'Archived') {
                    return false;
                }
                if (status === 'Missed') {
                    return true;
                }
                var missedFlag = rowData.is_missed;
                if (missedFlag == 1 || missedFlag === true) {
                    return true;
                }
                if (isWeeklyOrMonthlyAutoTask(rowData)) {
                    return isOverdueByBusinessTid(rowData);
                }
                if (!taskBusinessToday) {
                    return false;
                }
                var bd = rowData.tid_business_date;
                if (!bd && rowData.start_date) {
                    var sliced = String(rowData.start_date).slice(0, 10);
                    if (/^\d{4}-\d{2}-\d{2}$/.test(sliced)) {
                        bd = sliced;
                    }
                }
                if (!bd) {
                    return false;
                }
                return taskBusinessToday > bd;
            }

            function rowMatchesMissedFilter(data) {
                if (taskCountsAsMissed(data)) {
                    return true;
                }
                var kids = data && data._children;
                if (!kids || !kids.length) {
                    return false;
                }
                for (var i = 0; i < kids.length; i++) {
                    if (rowMatchesMissedFilter(kids[i])) {
                        return true;
                    }
                }
                return false;
            }

            function formatTidFromBusinessDate(ymd) {
                if (!ymd) {
                    return null;
                }
                return formatTidCellParts(ymd + ' 12:00:00');
            }

            function escAttr(s) {
                return String(s == null ? '' : s)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function autoDeleteHoverText(row) {
                if (!row || !row.auto_delete_at_human) {
                    return '';
                }
                return String(row.auto_delete_at_human).replace(/\s*\(pending\)\s*$/i, '').trim();
            }

            var autoDelFloatTipEl = null;
            function showAutoDelFloatTip(text, clientX, clientY) {
                if (!text) {
                    return;
                }
                if (!autoDelFloatTipEl) {
                    autoDelFloatTipEl = document.createElement('div');
                    autoDelFloatTipEl.id = 'task-auto-del-float-tip';
                    document.body.appendChild(autoDelFloatTipEl);
                }
                autoDelFloatTipEl.textContent = text;
                autoDelFloatTipEl.style.display = 'block';
                autoDelFloatTipEl.style.left = Math.min(clientX + 14, window.innerWidth - 340) + 'px';
                autoDelFloatTipEl.style.top = Math.min(clientY + 14, window.innerHeight - 80) + 'px';
            }
            function hideAutoDelFloatTip() {
                if (autoDelFloatTipEl) {
                    autoDelFloatTipEl.style.display = 'none';
                }
            }

            $(document).on('mouseenter mousemove', '#tasks-table .task-auto-del-hit', function (e) {
                var text = this.getAttribute('data-tip') || '';
                showAutoDelFloatTip(text, e.clientX, e.clientY);
            });
            $(document).on('mouseleave', '#tasks-table .task-auto-del-hit', hideAutoDelFloatTip);

            function taskCountValue(v) {
                if (v === null || v === undefined || v === '') return null;
                var n = Number(v);
                return isNaN(n) ? null : n;
            }
            function taskCounts(row) {
                var open = taskCountValue(row && row.open_count);
                var close = taskCountValue(row && row.close_count);
                var diff = (open !== null && close !== null) ? Math.round((open - close) * 100) / 100 : null;
                return { open: open, close: close, diff: diff };
            }
            function formatTaskCount(n, signed) {
                if (n === null) return '<span style="color:#adb5bd;">-</span>';
                var text = n.toLocaleString('en-US', { maximumFractionDigits: 2 });
                if (!signed) return text;
                var color = n > 0 ? '#198754' : (n < 0 ? '#dc3545' : 'inherit');
                return '<strong style="color:' + color + ';">' + text + '</strong>';
            }
            function taskCountRowsHtml(row) {
                var c = taskCounts(row);
                if (c.open === null && c.close === null) return '';
                var th = '<tr><th width="200" style="color: #6c757d; font-weight: 600;">';
                return th + 'Open Count:</th><td>' + formatTaskCount(c.open) + '</td></tr>' +
                    th + 'Close Count:</th><td>' + formatTaskCount(c.close) + '</td></tr>' +
                    th + 'Difference:</th><td title="Open Count − Close Count">' + formatTaskCount(c.diff, true) + '</td></tr>';
            }

            function formatDoneWhen(raw) {
                if (!raw || raw === '0000-00-00' || raw === '0000-00-00 00:00:00') return '';
                var s = String(raw).trim();
                var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                var wall = s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
                var hasZone = /[zZ]$|[+-]\d{2}:?\d{2}$/.test(s);
                var day, month, hh, mm;
                if (wall && !hasZone) {
                    day = parseInt(wall[3], 10);
                    month = months[parseInt(wall[2], 10) - 1] || '';
                    hh = wall[4];
                    mm = wall[5];
                } else {
                    var date = new Date(s);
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
                    day = parseInt(parts.day, 10);
                    month = parts.month || '';
                    hh = parts.hour;
                    mm = parts.minute;
                }
                if (!day || !month) return '';
                if (hh == null || hh === '' || (hh === '00' && mm === '00')) return day + ' ' + month;
                var hour = parseInt(hh, 10);
                var ampm = hour >= 12 ? 'PM' : 'AM';
                var h12 = hour % 12;
                if (h12 === 0) h12 = 12;
                return day + ' ' + month + ', ' + h12 + ':' + mm + ' ' + ampm;
            }

            function doneWhenSource(row) {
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

            function doneWhenHtml(row) {
                if (row && row.status === 'Partial' && String(row.report || '').indexOf('Completed fully: No') !== -1) {
                    return '<button type="button" class="btn btn-link p-0 border-0 shadow-none view-done-note" data-id="' + row.id + '" title="View reason and steps taken to resolve" aria-label="View reason and steps taken to resolve" style="line-height:1;color:#b45309;"><i class="mdi mdi-eye-outline" style="font-size:16px;"></i></button>';
                }
                if (!row || row.status !== 'Done') return '';
                var stamp = formatDoneWhen(doneWhenSource(row));
                if (!stamp) return '';
                return '<span class="task-done-when">' + stamp + '</span>';
            }

            function formatTidCellParts(value) {
                if (!value) {
                    return null;
                }
                var parts = String(value).trim().split(/[- T]/);
                var year = parseInt(parts[0], 10);
                var month = parseInt(parts[1], 10);
                var day = parseInt(parts[2], 10);
                if (isNaN(year) || isNaN(month) || isNaN(day) || month < 1 || month > 12) {
                    return null;
                }
                var mon = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                var j = day % 10;
                var k = day % 100;
                var ord = (j === 1 && k !== 11) ? day + 'st' : (j === 2 && k !== 12) ? day + 'nd' : (j === 3 && k !== 13) ? day + 'rd' : day + 'th';
                var label = ord + ' ' + mon[month - 1];
                var title = String(day).padStart(2, '0') + '/' + String(month).padStart(2, '0') + '/' + year;
                return { year: year, month: month, day: day, label: label, title: title };
            }

            // ==========================================
            // MOBILE TASK CARDS RENDERER
            // ==========================================
            function renderMobileTasks(tasks) {
                console.log('📱 renderMobileTasks called with', tasks.length, 'tasks');
                const container = $('#mobile-tasks-container');
                $('#mobile-results-count').text(tasks && tasks.length ? tasks.length + (tasks.length === 1 ? ' task' : ' tasks') : '');
                
                if (!container.length) {
                    console.error('❌ mobile-tasks-container not found!');
                    return;
                }
                
                if (!tasks || tasks.length === 0) {
                    console.log('No tasks to render');
                    container.html(`
                        <div class="mobile-empty-state">
                            <i class="mdi mdi-clipboard-text-outline"></i>
                            <h5>No Tasks Found</h5>
                            <p>Create your first task or adjust filters</p>
                        </div>
                    `);
                    return;
                }
                
                console.log('✓ Rendering', tasks.length, 'mobile task cards...');
                let html = '';
                
                try {
                    tasks.forEach(task => {
                    // OVERDUE BASED ON completion_day
                    let isOverdue = false;
                    let statusText = task.status;
                    
                    if (task.status !== 'Archived' && task.start_date && task.due_date) {
                        const startDate = new Date(task.start_date);
                        const dueDate = new Date(task.due_date);
                        const expectedDays = Math.ceil((dueDate - startDate) / (1000 * 60 * 60 * 24));
                        
                        if (task.completion_date && task.completion_date !== '0000-00-00' && task.completion_day) {
                            const actualDays = parseInt(task.completion_day);
                            isOverdue = actualDays > expectedDays;
                            if (isOverdue) {
                                statusText = `OVERDUE (${actualDays}/${expectedDays}d)`;
                            }
                        } else {
                            const now = new Date();
                            if (now > dueDate) {
                                isOverdue = true;
                                const daysLate = Math.ceil((now - dueDate) / (1000 * 60 * 60 * 24));
                                statusText = `OVERDUE ${daysLate}d`;
                            }
                        }
                    }
                    
                    const statusClass = isOverdue ? 'status-overdue' : `status-${task.status.toLowerCase().replace(' ', '')}`;
                    const priorityClass = `mobile-priority-${task.priority.toLowerCase()}`;
                    // Stored value is still `high` (no DB migration), but the UI label was renamed
                    // to "Urgent". Show that consistently on the mobile card badge.
                    const priorityLabel = String(task.priority || '').toLowerCase() === 'high'
                        ? 'Urgent'
                        : task.priority;
                    
                    // Status badge color - RED if overdue!
                    let statusBadge = isOverdue ? 'bg-danger text-white' : '';
                    
                    if (!isOverdue) {
                        switch(task.status) {
                        case 'Todo':
                            statusBadge = 'bg-primary text-white';
                            break;
                        case 'Working':
                            statusBadge = 'bg-warning text-dark';
                            break;
                        case 'Done':
                            statusBadge = 'bg-success text-white';
                            break;
                        case 'Partial':
                            statusBadge = 'bg-warning text-dark';
                            break;
                        case 'Need Help':
                            statusBadge = 'bg-danger text-white';
                            break;
                        case 'Need Approval':
                            statusBadge = 'bg-info text-white';
                            break;
                        case 'Approved':
                            statusBadge = 'bg-success text-white';
                            break;
                        case 'Hold':
                            statusBadge = 'bg-secondary text-white';
                            break;
                        case 'Monitor':
                            statusBadge = 'bg-info text-dark';
                            break;
                        case 'Not Possible':
                            statusBadge = 'bg-dark text-white';
                            break;
                        case 'Cancelled':
                            statusBadge = 'bg-dark text-white';
                            break;
                        case 'Missed':
                            statusBadge = 'bg-danger text-white';
                            break;
                        case 'Archived':
                            statusBadge = 'bg-secondary text-white';
                            break;
                        default:
                            statusBadge = 'bg-secondary text-white';
                        }
                    }
                    
                    const overdueAlert = missedAlertHtml(task, 16) || tidAlertHtml(task, 16);

                    var mobileCardKind = (task.is_ate_task == 1 || task.is_ate_task === true || String(task.is_ate_task) === '1')
                        ? ' mobile-task-card-ate'
                        : (isAutomatedTask(task) ? ' mobile-task-card-auto' : '');
                    html += `
                        <div class="mobile-task-card ${statusClass}${mobileCardKind}">
                            <div class="mobile-task-header">
                                <div style="flex: 1;">
                                    <div class="mobile-task-title">${overdueAlert}${taskTypeBadgeHtml(task)}${task.title || 'No Title'}</div>
                                    <div class="mobile-task-meta">
                                        <span class="badge ${statusBadge} mobile-task-badge">${statusText}</span>
                                        ${task.status === 'Done' && formatDoneWhen(doneWhenSource(task)) ? '<span class="task-done-when">' + formatDoneWhen(doneWhenSource(task)) + '</span>' : ''}
                                        <span class="badge ${priorityClass} mobile-task-badge">${priorityLabel}</span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mobile-task-info">
                                <div><i class="mdi mdi-account-circle"></i> ${(task.assignee_name && task.assignee_name !== '-') ? String(task.assignee_name).split(',').map(function(n) { return n.trim().split(/\s+/)[0]; }).filter(Boolean).join(', ') : 'Unassigned'}</div>
                                ${(() => {
                                    var rawEtc = task.eta_time != null && task.eta_time !== '' ? task.eta_time : task.etc_minutes;
                                    var etcN = rawEtc != null && rawEtc !== '' ? Math.round(Number(rawEtc)) : NaN;
                                    var atcN = task.etc_done != null && task.etc_done !== '' ? Math.round(Number(task.etc_done)) : NaN;
                                    var parts = [];
                                    if (!isNaN(etcN)) {
                                        parts.push('<div><i class="mdi mdi-clock-outline"></i> ETC ' + etcN + ' min</div>');
                                    }
                                    if (task.status === 'Done' || (!isNaN(atcN) && atcN > 0)) {
                                        parts.push('<div><i class="mdi mdi-check-circle-outline"></i> ATC ' + (isNaN(atcN) ? 0 : atcN) + ' min</div>');
                                    }
                                    var tc = taskCounts(task);
                                    if (tc.open !== null || tc.close !== null) {
                                        parts.push('<div><i class="mdi mdi-counter"></i> Open ' + formatTaskCount(tc.open) + ' · Close ' + formatTaskCount(tc.close) + ' · Diff ' + formatTaskCount(tc.diff, true) + '</div>');
                                    }
                                    return parts.join('');
                                })()}
                                ${(() => {
                                    var tp = task.tid_business_date
                                        ? formatTidFromBusinessDate(task.tid_business_date)
                                        : formatTidCellParts(task.start_date || task.tid);
                                    return tp ? '<div><i class="mdi mdi-calendar"></i> ' + tp.label + ' <span class="text-muted">(' + taskBusinessTzShort + ')</span></div>' : '';
                                })()}
                                ${task.auto_delete_at_human ? (function() {
                                    var t = autoDeleteHoverText(task);
                                    return '<div><span class="task-auto-del-hit" data-tip="' + escAttr(t) + '"><span class="task-auto-del-dot"></span></span> <span class="text-muted small">Auto-del</span></div>';
                                })() : ''}
                            </div>
                            
                            <div class="mobile-task-actions${task.missed_archived ? ' d-none' : ''}">
                                <button class="btn btn-sm btn-outline-primary" onclick="viewTask(${task.id})">
                                    <i class="mdi mdi-eye"></i> View
                                </button>
                                ${task.status !== 'Done' ? `
                                    <button class="btn btn-sm btn-outline-success" onclick="markAsDone(${task.id})">
                                        <i class="mdi mdi-check"></i> Done
                                    </button>
                                ` : ''}
                                ${(() => {
                                    var st = task.status || '';
                                    var aid = task.assignor_id != null ? parseInt(task.assignor_id, 10) : NaN;
                                    var canRework = isAdmin || canDeleteAnyTask || (!isNaN(aid) && aid === currentUserId);
                                    if (!canRework || st === 'Rework' || st === 'Archived') return '';
                                    return '<button type="button" class="btn btn-sm btn-outline-danger" onclick="openReworkFromMobile(' + task.id + ')"><i class="mdi mdi-undo-variant"></i> Rework</button>';
                                })()}
                                ${(() => {
                                    var aidEdit = task.assignor_id != null ? parseInt(task.assignor_id, 10) : NaN;
                                    var isOwnerEdit = canDeleteAnyTask || (!isNaN(aidEdit) && aidEdit === currentUserId);
                                    // Everyone who is not the assignor/president gets the links-only editor.
                                    var isAssigneeOnlyEdit = !isOwnerEdit;
                                    if (isAssigneeOnlyEdit) {
                                        return '<button class="btn btn-sm btn-outline-secondary" title="Add reference / proof links" onclick="editTask(' + task.id + ')"><i class="mdi mdi-link-variant-plus"></i> Links</button>';
                                    }
                                    return '<button class="btn btn-sm btn-outline-secondary" onclick="editTask(' + task.id + ')"><i class="mdi mdi-pencil"></i></button>';
                                })()}
                            </div>
                        </div>
                    `;
                    });
                    
                    console.log('✓ Generated HTML for', tasks.length, 'cards');
                    console.log('HTML length:', html.length, 'characters');
                    
                    container.html(html);
                    console.log('✅ Mobile tasks rendered successfully!');
                    
                } catch (error) {
                    console.error('❌ Error rendering mobile tasks:', error);
                    console.error('Error stack:', error.stack);
                    container.html(`
                        <div class="alert alert-danger m-3 text-center">
                            <i class="mdi mdi-alert-circle" style="font-size: 48px;"></i>
                            <h5 class="mt-2">Error Loading Task Cards</h5>
                            <p><strong>${error.message}</strong></p>
                            <p class="small text-muted">${error.stack ? error.stack.split('\n')[0] : ''}</p>
                            <hr>
                            <button class="btn btn-danger btn-sm" onclick="console.log(this.error)">
                                <i class="mdi mdi-bug"></i> Show Error Details
                            </button>
                            <button class="btn btn-primary btn-sm" onclick="location.reload()">
                                <i class="mdi mdi-refresh"></i> Reload Page
                            </button>
                            <hr>
                            <small class="text-muted">
                                Open Console (F12) for full error details<br>
                                Or contact support with screenshot
                            </small>
                        </div>
                    `);
                }
            }
            
            // Helper functions for mobile actions
            window.viewTask = function(id) {
                const task = table.searchData('id', '=', id)[0];
                if (task) {
                    // Trigger existing view modal
                    $(`button[data-task-id="${id}"]`).first().click();
                }
            };

            window.openReworkFromMobile = function (id) {
                openReworkModalForTask(id);
            };
            
            window.markAsDone = function(id) {
                openDoneModalForTasks(collectDoneTargetTaskIds(id));
            };
            
            window.editTask = function(id) {
                var taskId = String(id);
                var selectedIdSet = new Set(selectedTasks.map(function(sid) { return String(sid); }));
                if (selectedTasks.length > 1 && selectedIdSet.has(taskId)) {
                    openBulkActionsModal();
                    return;
                }
                var row = table.getRow(taskId);
                openTaskPanel('edit', row ? row.getData() : { id: taskId });
            };
            
            // Pull to refresh for mobile
            if (window.innerWidth < 768) {
                let startY = 0;
                let pullDistance = 0;
                
                document.addEventListener('touchstart', function(e) {
                    if (window.scrollY === 0) {
                        startY = e.touches[0].clientY;
                    }
                });
                
                document.addEventListener('touchmove', function(e) {
                    if (startY > 0) {
                        pullDistance = e.touches[0].clientY - startY;
                        if (pullDistance > 80 && window.scrollY === 0) {
                            $('.pull-to-refresh-hint').html('<i class="mdi mdi-loading mdi-spin"></i> Release to refresh');
                        }
                    }
                });
                
                document.addEventListener('touchend', function(e) {
                    if (pullDistance > 80 && window.scrollY === 0) {
                        $('.pull-to-refresh-hint').html('<i class="mdi mdi-loading mdi-spin"></i> Refreshing...');
                        table.replaceData();
                        setTimeout(() => {
                            $('.pull-to-refresh-hint').html('<i class="mdi mdi-chevron-down"></i> Pull down to refresh');
                        }, 1000);
                    }
                    startY = 0;
                    pullDistance = 0;
                });
            }

            /** Rows on the current pagination page (Tabulator's getRows("visible") is scroll viewport only, not full page). */
            function getTaskTableRowsOnCurrentPage(tbl) {
                if (!tbl || typeof tbl.getRows !== 'function') {
                    return [];
                }
                var activeRows = tbl.getRows('active');
                var page = tbl.getPage();
                var size = tbl.getPageSize();
                if (page === false || page < 1 || !size || size < 1) {
                    return activeRows;
                }
                var start = (page - 1) * size;
                return activeRows.slice(start, Math.min(start + size, activeRows.length));
            }

            // Header "select all" skips the view-only missed rows.
            function getSelectableTaskRowsOnCurrentPage(tbl) {
                return getTaskTableRowsOnCurrentPage(tbl).filter(function (r) {
                    return !r.getData().missed_archived;
                });
            }

            function taskHasChecklist(rowData) {
                var hasForm = !!(rowData.has_checklist_form && (rowData.checklist_auto_id || rowData.automate_task_id));
                if (!hasForm && rowData.automate_task_id && /^CL-\d+$/i.test(String(rowData.cl_id || rowData.link7 || ''))) {
                    hasForm = true;
                }
                return hasForm;
            }

            function formatTaskClSlot(rowData) {
                var hasForm = taskHasChecklist(rowData);
                var escAttr = function(t) {
                    return String(t || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                };
                if (hasForm) {
                    var clId = rowData.cl_id ? String(rowData.cl_id) : '';
                    var isDoneTask = rowData.status === 'Done' || rowData.status === 'Archived';
                    var title = (isDoneTask ? 'View submitted checklist ticks' : 'Open checklist form') + (clId ? ' (' + clId + ')' : '');
                    var iconColor = isDoneTask ? '#198754' : '#c4a000';
                    return '<button type="button" class="btn btn-link p-0 border-0 shadow-none task-cl-open" data-task-id="' + escAttr(rowData.id) + '" data-task-status="' + escAttr(rowData.status || '') + '" data-automate-task-id="' + escAttr(rowData.checklist_auto_id || rowData.automate_task_id) + '" data-task-title="' + escAttr(rowData.title || '') + '" data-cl-id="' + escAttr(clId) + '" title="' + escAttr(title) + '" aria-label="Open checklist" style="line-height:1;">' +
                        '<i class="mdi ' + (isDoneTask ? 'mdi-checkbox-marked-circle-outline' : 'mdi-magnify') + '" style="font-size:22px;color:' + iconColor + ';"></i></button>';
                }
                return formatNamedLinkSlot(rowData, function(d) { return d.link7 || d.checklist_link; });
            }

            /** Named link column: custom icon for http(s) (full URL in title); "-" if empty or not a URL. */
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

            /** SOP link column: custom SOP icon for http(s) (full URL in title); "-" if empty or not a URL. */
            function formatSopLinkSlot(rowData, getRawFn) {
                var v = String(getRawFn(rowData) || '').trim();
                if (!v) return '<span style="color:#adb5bd;">-</span>';
                var escAttr = function(t) {
                    return String(t || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                };
                if (/^https?:\/\//i.test(v)) {
                    return '<a href="' + escAttr(v) + '" target="_blank" rel="noopener noreferrer" title="' + escAttr(v) + '" ' +
                        'style="text-decoration:none;display:inline-flex;align-items:center;justify-content:center;line-height:1;" aria-label="Open SOP link">' +
                        '<img src="{{ asset("assets/images/task-sop-icon.png") }}" alt="SOP" style="width:36px;height:36px;display:inline-block;" /></a>';
                }
                return '<span style="color:#adb5bd;" title="' + escAttr(v) + '">-</span>';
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

            // Initialize Tabulator
            var table = new Tabulator("#tasks-table", {
                selectable: true, // All users can select rows for bulk actions
                dataTree: true,
                dataTreeElementColumn: "title",
                dataTreeStartExpanded: true,
                dataTreeChildIndent: 18,
                defaultColumn: {
                    headerHozAlign: "center",
                },
                ajaxURL: "{{ route('tasks.data', ['include_missed' => 1]) }}",
                ajaxConfig: {
                    method: "GET",
                    headers: {
                        "Cache-Control": "no-cache",
                        "Pragma": "no-cache"
                    }
                },
                ajaxContentType: "json",
                ajaxResponse: function(url, params, response) {
                    if (Array.isArray(response)) {
                        response = response.map(normalizeTaskAutomateFlag);
                        autoDeletedRows = response.filter(function (t) { return t.missed_archived; });
                        response = response.filter(function (t) { return !t.missed_archived; });
                    }

                    // Build parent/child tree so subtasks appear nested under their main task.
                    response = buildTaskTree(response);

                    // Render mobile view with error handling
                    if (window.innerWidth < 768) {
                        try {
                            renderMobileTasks(response);
                        } catch (error) {
                            console.error('❌ Mobile render failed:', error);
                            $('#mobile-tasks-container').html(`
                                <div class="alert alert-danger m-3">
                                    <h5><i class="mdi mdi-alert-circle"></i> Error Loading Tasks</h5>
                                    <p><strong>${error.message}</strong></p>
                                    <small>Check console (F12) for details</small>
                                    <hr>
                                    <button class="btn btn-primary btn-sm mt-2" onclick="location.reload()">
                                        <i class="mdi mdi-refresh"></i> Retry
                                    </button>
                                </div>
                            `);
                        }
                    }
                    
                    return response;
                },
                ajaxError: function(xhr, textStatus, errorThrown) {
                    console.error('❌ Failed to load tasks:', textStatus, errorThrown);
                    if (window.innerWidth < 768) {
                        $('#mobile-tasks-container').html(`
                            <div class="alert alert-danger m-3">
                                <h5><i class="mdi mdi-wifi-off"></i> Failed to Load Tasks</h5>
                                <p><strong>Error:</strong> ${textStatus}</p>
                                <p>${errorThrown || 'Network error or server issue'}</p>
                                <button class="btn btn-primary mt-2" onclick="table.replaceData()">
                                    <i class="mdi mdi-refresh"></i> Retry Loading
                                </button>
                            </div>
                        `);
                    }
                    return false;
                },
                rowFormatter: function(row) {
                    var data = row.getData();
                    
                    let isOverdue = isOverdueByBusinessTid(data);
                    
                    // Reset dynamic classes before applying current state
                    row.getElement().classList.remove('automated-task', 'alt', 'overdue-task', 'ate-task');
                    row.getElement().style.backgroundColor = "";
                    row.getElement().style.borderLeft = "";
                    row.getElement().classList.toggle('missed-archived', !!data.missed_archived);

                    // Apply styling:
                    // - Automated tasks: always yellow (even if overdue)
                    // - Non-automated overdue tasks: red highlight
                    // Do not scan other rows here — that is O(n²) on every filter/redraw.
                    if (data.is_ate_task == 1 || data.is_ate_task === true || String(data.is_ate_task) === '1') {
                        // Created by an ATE (Auto Task Event) rule: light pink, even if overdue.
                        row.getElement().classList.add('ate-task');
                        row.getElement().style.borderLeft = "4px solid #ec4899";
                    } else if (isAutomatedTask(data)) {
                        row.getElement().classList.add('automated-task');
                        row.getElement().style.borderLeft = "4px solid #ffc107";
                    } else if (isOverdue) {
                        row.getElement().style.backgroundColor = "#ffe5e5";
                        row.getElement().style.borderLeft = "4px solid #dc3545";
                        row.getElement().classList.add('overdue-task');
                    } else {
                        // Keep default styling for non-automated rows
                    }
                },
                layout: "fitColumns",
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [25, 50, 100, 200, 500],
                paginationCounter: "rows",
                langs: { default: { pagination: { page_size: "Rows" } } },
                responsiveLayout: false,
                placeholder: "No Tasks Found",
                height: "calc(100vh - 220px)",
                layoutColumnsOnNewData: false,
                autoResize: true,
                columns: (function() {
                    var cols = [];

                    // Add checkbox column — header selects all rows on the current pagination page (not scroll viewport, not all pages)
                    cols.push({
                        formatter: "rowSelection", 
                        titleFormatter: function(cell, formatterParams, onRendered) {
                            const checkbox = document.createElement("input");
                            checkbox.type = "checkbox";
                            checkbox.style.margin = "0";
                            checkbox.style.cursor = "pointer";
                            
                            checkbox.addEventListener("click", function(e) {
                                e.stopPropagation();
                                const tbl = cell.getTable();
                                const pageRows = getSelectableTaskRowsOnCurrentPage(tbl);
                                
                                if (checkbox.checked) {
                                    pageRows.forEach(row => row.select());
                                } else {
                                    pageRows.forEach(row => row.deselect());
                                }
                            });
                            
                            return checkbox;
                        },
                        hozAlign: "center", 
                        headerSort: false, 
                        width: 60,
                        cellClick: function(e, cell) {
                            if (cell.getRow().getData().missed_archived) return;
                            cell.getRow().toggleSelect();
                        }
                    });
                    
                    // Hidden column for TID sort (matches TID column display; ignores automated vs normal)
                    cols.push({
                        title: "",
                        field: "tid_business_date",
                        width: 1,
                        minWidth: 1,
                        visible: false,
                        sorter: function (a, b, aRow, bRow) {
                            function tidSortKey(val, row) {
                                if (val) {
                                    return String(val).slice(0, 10);
                                }
                                var sd = row.getData().start_date;
                                return sd ? String(sd).slice(0, 10) : '9999-99-99';
                            }
                            return tidSortKey(a, aRow).localeCompare(tidSortKey(b, bRow));
                        }
                    });

                    // Hidden column (row styling only; not used for sort order)
                    cols.push({
                        title: "",
                        field: "is_automate_task",
                        width: 1,
                        minWidth: 1,
                        visible: false,
                        sorter: "number"
                    });
                    
                    // Column Order: CA, GROUP, TASK, ASSIGNOR, ASSIGNEE, TID, ETC, ATC, L1, L2, SOP, Video, Form, Report, CL, PL, STATUS, DONE NOTE, P (Priority), IMAGE, ACTION
                    // Note: "Report" (link6) = form report link; "DONE NOTE" = completion report submitted via Mark Done modal (read-only).

                    cols.push({
                        title: "CA",
                        field: "is_corrective_action",
                        width: 44,
                        minWidth: 40,
                        widthGrow: 0,
                        hozAlign: "center",
                        headerTooltip: "Corrective Action",
                        formatter: function(cell) {
                            var v = cell.getValue();
                            if (v === true || v === 1 || v === '1') {
                                return '<img src="{{ asset("assets/images/task-ca-icon.png") }}" alt="Corrective Action" title="Corrective Action" style="width:28px;height:28px;object-fit:contain;display:inline-block;">';
                            }
                            return '<span style="color:#adb5bd;">-</span>';
                        }
                    });
                    
                    // GROUP
                    cols.push({
                        title: "GROUP", 
                        field: "group", 
                        widthGrow: 1,
                        minWidth: 80,
                        hozAlign: "left",
                        formatter: function(cell) {
                            var value = cell.getValue();
                            return value ? '<span style="color: #6c757d;">' + value + '</span>' : '<span style="color: #adb5bd;">-</span>';
                        }
                    });
                    
                    // TASK (2 lines with proper wrapping)
                    cols.push({
                        title: "TASK", 
                        field: "title", 
                        widthGrow: 3,
                        minWidth: 200,
                        hozAlign: "left",
                        formatter: function(cell) {
                            var rowData = cell.getRow().getData();
                            var title = cell.getValue() || '';

                            // Remove [Auto: DD-MMM-YY] suffix from automated task titles
                            title = title.replace(/\s*\[Auto:\s*\d{1,2}-[A-Za-z]{3}-\d{2}\]\s*$/i, '');

                            var htmlTitle = String(title).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                            // Highlight badge counts in red (Missing Mapping / MISMATCH auto tasks)
                            htmlTitle = htmlTitle.replace(
                                /(Missing Mapping:\s*)([\d,]+)/i,
                                '$1<span style="color:#a71d2a;font-weight:700;">$2</span>'
                            );
                            htmlTitle = htmlTitle.replace(
                                /(\(MISMATCH:\s*)([\d,]+)(\))/i,
                                '$1<span style="color:#a71d2a;font-weight:700;">$2</span>$3'
                            );
                            var subtaskBadge = rowData.parent_task_id
                                ? '<span class="badge bg-secondary ms-1" style="font-size:9px; vertical-align:middle;">Subtask</span>'
                                : '';

                            // Round type badge: ATE / D / W / M
                            var typeBadge = taskTypeBadgeHtml(rowData);

                            // Show full text with auto wrapping (no line limit)
                            return '<div style="word-wrap: break-word; overflow-wrap: break-word; white-space: normal; line-height: 1.4; text-align: left;">' +
                                   missedAlertHtml(rowData, 16) + typeBadge + '<strong style="font-size: 13px;">' + htmlTitle + '</strong>' + subtaskBadge +
                                   '</div>';
                        }
                    });

                    // CHAT (task discussion with the assignor / assignee)
                    var taskChatIcon = function(size) {
                        return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" aria-hidden="true" style="display:block;">' +
                            '<circle cx="12" cy="12" r="12" fill="#12806a"/>' +
                            '<path d="M12 6.3c-3.2 0-5.8 2.3-5.8 5.1 0 1.2.4 2.2 1.1 3.1l-.6 2.6 2.7-1.1c.8.4 1.7.6 2.6.6 3.2 0 5.8-2.3 5.8-5.2S15.2 6.3 12 6.3z" fill="#fff"/>' +
                            '</svg>';
                    };
                    cols.push({
                        title: '<span title="Task chat" style="display:inline-flex;justify-content:center;width:100%;">' + taskChatIcon(20) + '</span>',
                        field: "task_chat",
                        width: 52,
                        hozAlign: "center",
                        headerHozAlign: "center",
                        headerSort: false,
                        formatter: function(cell) {
                            var id = cell.getRow().getData().id;
                            if (cell.getRow().getData().missed_archived) return '';
                            return '<button type="button" class="btn btn-link p-0 task-chat-btn" data-id="' + id + '" title="Open task chat" style="line-height:0;">' + taskChatIcon(20) + '</button>';
                        },
                        cellClick: function(e, cell) {
                            e.stopPropagation();
                            if (cell.getRow().getData().missed_archived) return;
                            window.openTaskChat(cell.getRow().getData().id);
                        }
                    });
                    
                    // ASSIGNOR (avatar + first name)
                    cols.push({
                        title: "ASSIGNOR",
                        field: "assignor_name",
                        width: 120,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var value = cell.getValue();
                            if (value && value !== '-') {
                                var firstName = value.trim().split(' ')[0];
                                var imgSrc = (row.assignor_avatar || "{{ asset('images/users/avatar-2.jpg') }}").replace(/&/g, '&amp;');
                                var nameEsc = String(firstName).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                                var designation = row.assignor_designation || '';
                                var designationAttr = designation ? ' title="' + String(designation).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '"' : '';
                                return '<div class="d-flex align-items-center justify-content-center gap-2 flex-nowrap"' + designationAttr + '>' +
                                    '<img src="' + imgSrc + '" alt="" class="rounded-circle task-avatar-hover no-img-hover" data-no-img-hover style="width:19px;height:19px;object-fit:cover;border-radius:50%;flex-shrink:0;cursor:pointer;">' +
                                    '<div style="text-align: left;"><strong style="font-size: 11px;">' + nameEsc + '</strong></div>' +
                                    '</div>';
                            }
                            return '<span style="color: #adb5bd;">-</span>';
                        }
                    });

                    // ASSIGNEE (avatar + first name(s))
                    cols.push({
                        title: "ASSIGNEE",
                        field: "assignee_name",
                        width: 120,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var value = cell.getValue();
                            if (value && value !== '-') {
                                var firstNamesArr = String(value).split(',').map(function(name) {
                                    return name.trim().split(/\s+/)[0];
                                }).filter(Boolean);
                                var imgSrc = (row.assignee_avatar || "{{ asset('images/users/avatar-2.jpg') }}").replace(/&/g, '&amp;');
                                // 2+ assignees stack on separate lines (<br>); a single one stays inline.
                                var nameSep = firstNamesArr.length > 1 ? '<br>' : ', ';
                                var nameEsc = firstNamesArr.map(function(n) {
                                    return String(n).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                                }).join(nameSep);
                                var designation = row.assignee_designation || '';
                                var designationAttr = designation ? ' title="' + String(designation).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '"' : '';
                                return '<div class="d-flex align-items-center justify-content-center gap-2 flex-nowrap"' + designationAttr + '>' +
                                    '<img src="' + imgSrc + '" alt="" class="rounded-circle task-avatar-hover no-img-hover" data-no-img-hover style="width:19px;height:19px;object-fit:cover;border-radius:50%;flex-shrink:0;cursor:pointer;">' +
                                    '<div style="text-align: left;"><strong style="font-size: 11px; line-height: 1.4;">' + nameEsc + '</strong></div>' +
                                    '</div>';
                            }
                            return '<span style="color: #adb5bd;">-</span>';
                        },
                        tooltip: function(cell) {
                            var row = cell.getRow().getData();
                            return row.assignee_designation || '';
                        }
                    });
                    
                    // TID (Task Initiation Date) — display e.g. "3rd Apr"; title shows DD/MM/YYYY
                    cols.push({
                        title: "TID", 
                        field: "start_date", 
                        width: 88,
                        hozAlign: "center",
                        headerTooltip: "TID (Task Initiation Date)",
                        formatter: function(cell) {
                            var rowData = cell.getRow().getData();
                            var value = cell.getValue();
                            
                            if (value || rowData.tid_business_date) {
                                var fp = rowData.tid_business_date
                                    ? formatTidFromBusinessDate(rowData.tid_business_date)
                                    : formatTidCellParts(value);
                                if (!fp) {
                                    return '<span style="color: #adb5bd;">-</span>';
                                }
                                var label = fp.label;
                                var titleFull = fp.title + ' (' + taskBusinessTzShort + ')';
                                var textColor = overdueDateColor(rowData);
                                return tidAlertHtml(rowData, 12) + '<span style="color: ' + textColor + '; font-weight: 600; font-size: 11px;" title="' + titleFull + '">' + label + '</span>';
                            }
                            return '<span style="color: #adb5bd;">-</span>';
                        }
                    });

                    // Img — screenshot thumbnail (first one; badge shows the count when several)
                    cols.push({
                        title: "Img",
                        field: "image",
                        width: 56,
                        minWidth: 50,
                        widthGrow: 0,
                        hozAlign: "center",
                        headerSort: false,
                        headerTooltip: "Screenshots",
                        formatter: function(cell) {
                            var names = taskScreenshotNames(cell.getRow().getData());
                            if (!names.length) {
                                return '<span style="color: #adb5bd;">-</span>';
                            }
                            var url = '/uploads/tasks/' + encodeURIComponent(names[0]);
                            var badge = names.length > 1
                                ? '<span style="position:absolute;top:-4px;right:-4px;background:#0d6efd;color:#fff;border-radius:8px;font-size:9px;line-height:1;padding:2px 4px;">' + names.length + '</span>'
                                : '';
                            return '<a href="' + url + '" target="_blank" rel="noopener" title="' + names.length + ' screenshot(s) - click to open" style="position:relative;display:inline-block;">' +
                                '<img src="' + url + '" alt="Screenshot" loading="lazy" style="width:32px;height:32px;object-fit:cover;border-radius:4px;border:1px solid #dee2e6;display:block;">' +
                                badge + '</a>';
                        }
                    });

                    // ETC (Estimated Time) — whole minutes
                    cols.push({
                        title: "ETC",
                        field: "eta_time", 
                        width: 52,
                        minWidth: 46,
                        widthGrow: 0,
                        cssClass: "tasks-col-time-compact",
                        headerClass: "tasks-col-time-compact",
                        hozAlign: "center",
                        formatter: function(cell) {
                            var value = cell.getValue();
                            if (value !== null && value !== undefined && value !== '') {
                                var n = Math.round(Number(value));
                                if (!isNaN(n)) {
                                    return '<span style="font-size: 11px;" title="' + n + ' min">' + n + '</span>';
                                }
                            }
                            return '<span style="color: #adb5bd;">-</span>';
                        }
                    });
                    
                    // ATC (Actual Time) — whole minutes
                    cols.push({
                        title: "ATC",
                        field: "etc_done",
                        width: 52,
                        minWidth: 46,
                        widthGrow: 0,
                        cssClass: "tasks-col-time-compact",
                        headerClass: "tasks-col-time-compact",
                        hozAlign: "center",
                        formatter: function(cell) {
                            var value = cell.getValue();
                            if (value !== null && value !== undefined && value !== '') {
                                var n = Math.round(Number(value));
                                if (!isNaN(n) && n > 0) {
                                    return '<strong style="color: #28a745; font-size: 11px;" title="' + n + ' min">' + n + '</strong>';
                                }
                            }
                            return '<span style="color: #adb5bd;">0</span>';
                        }
                    });

                    [
                        ['OPEN<br>COUNT', 'open_count', 'open', 'Open Count: count when the task was created'],
                        ['CLOSE<br>COUNT', 'close_count', 'close', 'Close Count: count when the task was completed'],
                        ['DIFF', 'count_difference', 'diff', 'Difference: Open Count − Close Count']
                    ].forEach(function (def) {
                        cols.push({
                            title: def[0],
                            titleFormatter: function () { return '<div style="line-height:1.1;font-size:10px;text-align:center;">' + def[0] + '</div>'; },
                            field: def[1],
                            headerTooltip: def[3],
                            width: 70,
                            minWidth: 60,
                            widthGrow: 0,
                            hozAlign: 'center',
                            sorter: function (a, b, aRow, bRow) {
                                var x = taskCounts(aRow.getData())[def[2]], y = taskCounts(bRow.getData())[def[2]];
                                if (x === y) return 0;
                                if (x === null) return -1;
                                if (y === null) return 1;
                                return x - y;
                            },
                            formatter: function (cell) {
                                var n = taskCounts(cell.getRow().getData())[def[2]];
                                return '<span style="font-size:11px;">' + formatTaskCount(n, def[2] === 'diff') + '</span>';
                            }
                        });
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
                    linkCol("L2", "link2", function(d) { return d.link2 || d.l2; }, 38);
                    
                    // SOP - Custom icon
                    cols.push({
                        title: '<img src="{{ asset("assets/images/task-sop-icon.png") }}" alt="SOP" style="width:22px;height:22px;display:inline-block;vertical-align:middle;" />',
                        field: "link3",
                        width: 48,
                        minWidth: 40,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        headerTooltip: "Standard Operating Procedure",
                        formatter: function(cell) {
                            return formatSopLinkSlot(cell.getRow().getData(), function(d) { return d.link3 || d.training_link; });
                        }
                    });
                    
                    // Video - Custom icon
                    cols.push({
                        title: '<img src="{{ asset("assets/images/task-video-icon.png") }}" alt="Video" style="width:22px;height:22px;display:inline-block;vertical-align:middle;" />',
                        field: "link4",
                        width: 44,
                        minWidth: 34,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        headerTooltip: "Video",
                        formatter: function(cell) {
                            return formatVideoLinkSlot(cell.getRow().getData(), function(d) { return d.link4 || d.video_link; });
                        }
                    });
                    
                    cols.push({
                        title: "CL",
                        field: "link7",
                        width: 38,
                        minWidth: 34,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        headerTooltip: "Checklist",
                        titleFormatter: function() {
                            return '<span title="Checklist" style="font-weight:700;font-size:10.8px;color:#495057;">CL</span>';
                        },
                        formatter: function(cell) {
                            return formatTaskClSlot(cell.getRow().getData());
                        }
                    });
                    // Report: tasks that carry a CL show a green dot that opens the CL form data;
                    // otherwise (or in addition) the plain report link icon is shown.
                    cols.push({
                        title: "Report",
                        field: "link6",
                        width: 50,
                        minWidth: 44,
                        widthGrow: 0,
                        cssClass: "tasks-col-link-icon",
                        headerClass: "tasks-col-link-icon",
                        hozAlign: "center",
                        headerTooltip: "Form report / CL report",
                        formatter: function(cell) {
                            var d = cell.getRow().getData();
                            var linkHtml = formatNamedLinkSlot(d, function(x) { return x.link6 || x.form_report_link; });
                            if (!taskHasChecklist(d)) {
                                return linkHtml;
                            }
                            var esc = function(t) {
                                return String(t || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                            };
                            var clId = d.cl_id ? String(d.cl_id) : '';
                            var dot = '<button type="button" class="btn btn-link p-0 border-0 shadow-none task-cl-report-open" ' +
                                'data-task-id="' + esc(d.id) + '" data-task-title="' + esc(d.title || '') + '" data-cl-id="' + esc(clId) + '" ' +
                                'title="View CL report' + (clId ? ' (' + esc(clId) + ')' : '') + '" aria-label="View CL report" style="line-height:1;">' +
                                '<span style="display:inline-block;width:16px;height:16px;border-radius:50%;background:#28a745;box-shadow:0 2px 4px rgba(0,0,0,0.25);"></span></button>';
                            var hasLink = linkHtml.indexOf('<a ') !== -1;
                            return '<div style="display:flex;align-items:center;justify-content:center;gap:4px;">' + dot +
                                (hasLink ? '<span style="transform:scale(0.6);transform-origin:center;display:inline-flex;margin:-8px -6px;">' + linkHtml + '</span>' : '') + '</div>';
                        }
                    });
                    
                    // STATUS
                    cols.push({
                        title: "STATUS", 
                        field: "status", 
                        width: 228,
                        hozAlign: "center",
                        cellClick: function(e, cell) {
                            e.stopPropagation();
                            if (e.target && e.target.closest && e.target.closest('.view-done-note')) {
                                e.preventDefault();
                                renderDoneNoteModal(cell.getRow().getData());
                            }
                        },
                        formatter: function(cell) {
                            var rowData = cell.getRow().getData();
                            var value = cell.getValue();
                            var taskId = rowData.id;
                            var assignorId = rowData.assignor_id;
                            
                            // Status badge always uses status color (not red for overdue)
                            var displayText = value;
                            
                            // Check if user can update status
                            var canUpdateStatus = !rowData.missed_archived
                                && (isAdmin || assignorId === currentUserId || currentUserIsAssigneeOnTask(rowData));
                            
                            var statuses = {
                                'Todo': {bg: '#0dcaf0', text: '#000'},
                                'Working': {bg: '#ffc107', text: '#000'},
                                'Archived': {bg: '#6c757d', text: '#fff'},
                                'Done': {bg: '#28a745', text: '#fff'},
                                'Partial': {bg: '#f59e0b', text: '#000'},
                                'Need Help': {bg: '#fd7e14', text: '#000'},
                                'Need Approval': {bg: '#6610f2', text: '#fff'},
                                'Dependent': {bg: '#d63384', text: '#fff'},
                                'Approved': {bg: '#20c997', text: '#000'},
                                'Hold': {bg: '#495057', text: '#fff'},
                                'Monitor': {bg: '#0f766e', text: '#fff'},
                                'Rework': {bg: '#f5576c', text: '#fff'},
                                'Not Possible': {bg: '#343a40', text: '#fff'},
                                'Missed': {bg: '#dc3545', text: '#fff'}
                            };
                            var currentStatus = statuses[value] || {bg: '#6c757d', text: '#fff'};
                            
                            var doneWhen = doneWhenHtml(rowData);
                            if (!canUpdateStatus) {
                                return '<span class="task-status-wrap"><span style="background: ' + currentStatus.bg + '; color: ' + currentStatus.text + '; padding: 4.8px 9.6px; border-radius: 16px; font-size: 8.8px; font-weight: 700; display: inline-block; white-space: nowrap;">' + displayText + '</span>' + doneWhen + '</span>';
                            }
                            
                            return `
                                <span class="task-status-wrap">
                                <select class="form-select form-select-sm status-select" 
                                        data-task-id="${taskId}" 
                                        data-current-status="${value}"
                                        style="background: ${currentStatus.bg}; color: ${currentStatus.text}; border: none; font-weight: 700; font-size: 8.8px; border-radius: 16px; padding: 4.8px 9.6px; white-space: nowrap;">
                                    <option value="Todo" ${value === 'Todo' ? 'selected' : ''}>Todo</option>
                                    <option value="Working" ${value === 'Working' ? 'selected' : ''}>Working</option>
                                    ${value === 'Archived' ? '<option value="Archived" selected>Archived</option>' : ''}
                                    <option value="Done" ${value === 'Done' ? 'selected' : ''}>Done</option>
                                    <option value="Partial" ${value === 'Partial' ? 'selected' : ''}>Partial</option>
                                    <option value="Need Help" ${value === 'Need Help' ? 'selected' : ''}>Need Help</option>
                                    <option value="Need Approval" ${value === 'Need Approval' ? 'selected' : ''}>Need Approval</option>
                                    <option value="Dependent" ${value === 'Dependent' ? 'selected' : ''}>Dependent</option>
                                    <option value="Approved" ${value === 'Approved' ? 'selected' : ''}>Approved</option>
                                    <option value="Hold" ${value === 'Hold' ? 'selected' : ''}>Hold</option>
                                    <option value="Monitor" ${value === 'Monitor' ? 'selected' : ''}>Monitor</option>
                                    <option value="Rework" ${value === 'Rework' ? 'selected' : ''}>Rework</option>
                                    <option value="Not Possible" ${value === 'Not Possible' ? 'selected' : ''}>Not Possible</option>
                                    ${value === 'Missed' ? '<option value="Missed" selected>Missed</option>' : ''}
                                </select>
                                ${doneWhen}
                                </span>
                            `;
                        }
                    });

                    
                    // DONE NOTE — read-only completion report submitted via the
                    // "Mark Task as Done" modal. The cell renders a compact
                    // view (eye) icon button only; clicking it opens the
                    // #doneNoteViewModal which shows the full report, the
                    // status badge (e.g. green "Done" pill), the assignee
                    // who submitted, ATC, completion timestamp, and the
                    // optional reference link. The cell is never editable
                    // — the only way to change the value remains the Mark
                    // as Done modal at submission time.
                    cols.push({
                        title: "DONE NOTE",
                        visible: false,
                        titleFormatter: function() {
                            return '<span style="font-weight:700;font-size:11px;color:#495057;">DONE NOTE</span>';
                        },
                        headerTooltip: "Completion report submitted when the task was marked Done. Click the eye to view (read-only).",
                        field: "report",
                        width: 92,
                        minWidth: 72,
                        widthGrow: 0,
                        hozAlign: "center",
                        headerSort: false,
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var raw = cell.getValue();
                            var text = (raw == null) ? '' : String(raw).trim();
                            var refLink = (row.reference_link == null) ? '' : String(row.reference_link).trim();
                            if (!text && !refLink) {
                                return '<span style="color: #adb5bd;">-</span>';
                            }
                            // Small read-only eye button. The click handler
                            // (`.view-done-note`) wires it to the modal.
                            var taskId = row.id != null ? String(row.id) : '';
                            return '<button type="button" class="btn btn-sm btn-outline-success view-done-note" data-id="' + taskId + '" title="View completion report" style="padding: 2px 10px; line-height: 1; border-radius: 14px;">' +
                                   '<i class="mdi mdi-eye-outline" style="font-size: 14px; vertical-align: middle;"></i></button>';
                        }
                    });

                    // P = Priority (colored dots; hover header for full name)
                    cols.push({
                        title: "P",
                        titleFormatter: function() {
                            return '<span title="Priority" style="font-weight:700;font-size:calc(13px * 0.9);color:#495057;">P</span>';
                        },
                        headerTooltip: "Priority",
                        field: "priority", 
                        width: 44,
                        minWidth: 40,
                        widthGrow: 0,
                        cssClass: "tasks-col-priority-compact",
                        headerClass: "tasks-col-priority-compact",
                        hozAlign: "center",
                        formatter: function(cell) {
                            var value = cell.getValue() || 'normal';
                            var key = String(value).toLowerCase();
                            var dotColors = {
                                'low': '#9ca3af',        // Gray
                                'normal': '#fbbf24',     // Yellow
                                'high': '#fd7e14',       // Orange (Urgent — renamed from High)
                                'urgent': '#fd7e14'      // Orange (alias)
                            };
                            // "high" is the stored value; surface it as "URGENT" in the tooltip
                            // so it matches the renamed UI label everywhere else.
                            var labelMap = { 'high': 'URGENT' };
                            var color = dotColors[key] || dotColors['normal'];
                            var label = labelMap[key] || String(value).toUpperCase();
                            return '<div style="display: flex; align-items: center; justify-content: center;">' +
                                   '<span style="display: inline-block; width: 16px; height: 16px; border-radius: 50%; background: ' + color + '; box-shadow: 0 2px 4px rgba(0,0,0,0.2);" title="' + label + '"></span>' +
                                   '</div>';
                        },
                        // Custom sorter so Urgent (stored as `high`) ranks above Normal/Low when this
                        // column is sorted desc — needed by the "Urgent on top" ordering below.
                        sorter: function (a, b) {
                            var rank = { high: 2, urgent: 2, normal: 1, low: 0 };
                            var ra = rank[String(a || '').toLowerCase()];
                            var rb = rank[String(b || '').toLowerCase()];
                            if (ra === undefined) ra = 1;
                            if (rb === undefined) rb = 1;
                            return ra - rb;
                        }
                    });
                    
                    // ACTION
                    cols.push({
                        title: "ACTION", 
                        field: "id", 
                        width: 176,
                        hozAlign: "center",
                        formatter: function(cell) {
                            var rowData = cell.getRow().getData();
                            var id = rowData.id;
                            var st = rowData.status || '';
                            if (rowData.missed_archived) {
                                var missedHtml = '<span style="font-size:11px;color:#842029;" title="Auto-deleted because it was missed.">Auto-deleted</span>';
                                if (userCanDeleteTaskRow(rowData)) {
                                    missedHtml += `
                                        <button class="action-btn-icon action-btn-delete delete-task" data-id="${id}" title="Delete this missed task">
                                            <i class="mdi mdi-delete"></i>
                                        </button>
                                    `;
                                }
                                return '<div style="white-space: nowrap;">' + missedHtml + '</div>';
                            }
                            
                            // Full edit (title, group, date, assignee, etc): assignor + senior override.
                            // Delete of someone else's task: president@5core.com or Ritu only.
                            // Assignees get an "Add Links" mode of the same edit page so they can attach
                            // proof / SOP / reference links to make review easier.
                            var isAssignor = currentUserIsAssignorOnTask(rowData);
                            // Everyone else (not assignor/president) gets the links-only editor.
                            var isAssigneeOnly = !(canDeleteAnyTask || isAssignor);
                            var canEdit = true;
                            var canDelete = userCanDeleteTaskRow(rowData);
                            var wouldDeleteWithoutCa = canDeleteOthersTasks || isAssignor;
                            var canView = isAdmin || isAssignor || currentUserIsAssigneeOnTask(rowData);
                            var canReworkQuick = (isAdmin || canDeleteAnyTask || isAssignor) && st !== 'Rework' && st !== 'Archived';
                            
                            var buttons = '';
                            
                            if (canEdit) {
                                if (isAssigneeOnly) {
                                    buttons += `
                                        <button class="action-btn-icon action-btn-edit edit-task" data-id="${id}" title="Add reference / proof links">
                                            <i class="mdi mdi-link-variant-plus"></i>
                                        </button>
                                    `;
                                } else {
                                    buttons += `
                                        <button class="action-btn-icon action-btn-edit edit-task" data-id="${id}" title="Edit">
                                            <i class="mdi mdi-pencil"></i>
                                        </button>
                                    `;
                                }
                            }

                            if (canDelete) {
                                buttons += `
                                    <button class="action-btn-icon action-btn-delete delete-task" data-id="${id}" title="Delete (or delete all selected)">
                                        <i class="mdi mdi-delete"></i>
                                    </button>
                                `;
                            } else if (wouldDeleteWithoutCa && taskIsCorrectiveAction(rowData)) {
                                buttons += `
                                    <span class="action-btn-lock-wrap" title="Corrective action tasks can only be deleted by the assignee or president@5core.com">
                                        <button type="button" class="action-btn-icon action-btn-delete-disabled" disabled tabindex="-1">
                                            <i class="mdi mdi-lock-outline"></i>
                                        </button>
                                    </span>
                                `;
                            }

                            if (canConvertTaskToAutomated(rowData)) {
                                buttons += `
                                    <button class="action-btn-icon action-btn-automate convert-to-automated" data-id="${id}" title="Convert to automated task">
                                        <i class="mdi mdi-robot"></i>
                                    </button>
                                `;
                            }

                            buttons += `
                                <button class="action-btn-icon action-btn-subtasks manage-subtasks" data-id="${id}" title="Manage subtasks">
                                    <i class="mdi mdi-subdirectory-arrow-right"></i>
                                </button>
                                <button class="action-btn-icon action-btn-links view-task-links" data-id="${id}" title="View submitted links">
                                    <i class="mdi mdi-link-variant"></i>
                                </button>
                            `;

                            return '<div style="white-space: nowrap;">' + buttons + '</div>';
                        }
                    });
                    
                    return cols;
                })(),
            });

            function getTaskTableScrollEl() {
                return document.querySelector('#tasks-table .tabulator-tableholder');
            }

            function getTaskTableScrollTop() {
                var el = getTaskTableScrollEl();
                return el ? el.scrollTop : 0;
            }

            function setTaskTableScrollTop(top) {
                var el = getTaskTableScrollEl();
                if (el) {
                    el.scrollTop = top;
                }
            }

            function findTaskTableRow(id) {
                var keys = [id, String(id), parseInt(id, 10)];
                for (var i = 0; i < keys.length; i++) {
                    if (keys[i] === '' || keys[i] == null || (typeof keys[i] === 'number' && isNaN(keys[i]))) {
                        continue;
                    }
                    try {
                        var row = table.getRow(keys[i]);
                        if (row) return row;
                    } catch (e) { /* try next key */ }
                }
                return null;
            }

            function removeDeletedTaskRows(ids) {
                var idList = (ids || []).map(function (id) { return String(id); }).filter(Boolean);
                if (!idList.length) return;
                var scrollTop = getTaskTableScrollTop();
                var wasBusy = !!window.__tasksBulkBusy;
                window.__tasksBulkBusy = true; // one selection refresh at the end, not one per row
                try { table.blockRedraw(); } catch (e) { /* older Tabulator */ }
                try {
                    idList.forEach(function (id) {
                        var row = findTaskTableRow(id);
                        if (row) {
                            try { row.delete(); } catch (e) { /* already removed */ }
                        }
                    });
                } finally {
                    try { table.restoreRedraw(); } catch (e) { /* ignore */ }
                    window.__tasksBulkBusy = wasBusy;
                }
                var removedSet = new Set(idList);
                selectedTasks = (selectedTasks || []).filter(function (sid) {
                    return !removedSet.has(String(sid));
                });
                if (!wasBusy && typeof applyTaskSelectionState === 'function') {
                    applyTaskSelectionState();
                }
                var restore = function () {
                    setTaskTableScrollTop(scrollTop);
                };
                restore();
                requestAnimationFrame(restore);
                setTimeout(function () {
                    restore();
                    if (typeof updateStatistics === 'function') {
                        updateStatistics();
                    }
                    if (typeof refreshTodayDeletedBadge === 'function') {
                        refreshTodayDeletedBadge();
                    }
                    if (typeof syncTaskTableHeaderSelectAllCheckbox === 'function') {
                        syncTaskTableHeaderSelectAllCheckbox();
                    }
                }, 0);
            }

            // Update statistics based on filtered data
            function updateStatistics() {
                var activeData = table.getData("active");
                // Auto-deleted missed rows only count towards the MISSED badge.
                var filteredData = activeData.filter(function (t) { return !t.missed_archived; });
                
                var stats = {
                    total: filteredData.length,
                    pending: filteredData.filter(t => t.status === 'Todo').length,
                    done: filteredData.filter(t => t.status === 'Done').length,
                    atc_total: filteredData.reduce((sum, t) => sum + (parseInt(t.etc_done) || 0), 0),
                    done_etc: filteredData.filter(t => t.status === 'Done').reduce((sum, t) => sum + (parseInt(t.eta_time) || 0), 0),
                    done_atc: filteredData.filter(t => t.status === 'Done').reduce((sum, t) => sum + (parseInt(t.etc_done) || 0), 0),
                    pending_etc: filteredData.filter(t => !['Done', 'Archived'].includes(t.status)).reduce((sum, t) => sum + (parseInt(t.eta_time) || 0), 0),
                    ca: filteredData.filter(function(t) {
                        return t.is_corrective_action === true || t.is_corrective_action === 1 || t.is_corrective_action === '1';
                    }).length
                };
                
                // Overdue: normal/daily = TID + 1 day; weekly/monthly auto = created_at + 6 days.
                stats.overdue = filteredData.filter(function(t) {
                    return isOverdueByBusinessTid(t);
                }).length;

                // Avg Overdue: mean days overdue across the overdue rows (same rows as OVERDUE).
                var overdueDaysTotal = 0;
                filteredData.forEach(function(t) {
                    overdueDaysTotal += overdueDaysForRow(t);
                });
                stats.avg_overdue = stats.overdue > 0
                    ? Math.round((overdueDaysTotal / stats.overdue) * 10) / 10
                    : null;
                
                // TAT calculation: Average days from start_date to completion_date for Done tasks completed in last 30 days
                var thirtyDaysAgo = new Date();
                thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 30);
                thirtyDaysAgo.setHours(0, 0, 0, 0); // Set to start of day
                
                var last30DoneTasks = filteredData.filter(function(t) {
                    if (t.status !== 'Done' || !t.start_date) return false;
                    
                    // Get completion date (prefer completion_date, fallback to updated_at)
                    var completionDate = null;
                    if (t.completion_date && t.completion_date !== '0000-00-00' && t.completion_date !== null) {
                        completionDate = new Date(t.completion_date);
                    } else if (t.updated_at) {
                        completionDate = new Date(t.updated_at);
                    }
                    
                    if (!completionDate || isNaN(completionDate.getTime())) return false;
                    completionDate.setHours(0, 0, 0, 0);
                    
                    return completionDate >= thirtyDaysAgo;
                });

                // ETC 30D / ATC 30D badges are fetched from deleted_tasks via AJAX.
                
                var tatValues = [];
                last30DoneTasks.forEach(function(t) {
                    var start = new Date(t.start_date);
                    if (isNaN(start.getTime())) return;
                    start.setHours(0, 0, 0, 0);
                    
                    var completion = null;
                    if (t.completion_date && t.completion_date !== '0000-00-00' && t.completion_date !== null) {
                        completion = new Date(t.completion_date);
                    } else if (t.updated_at) {
                        completion = new Date(t.updated_at);
                    } else {
                        completion = start; // Fallback to start date
                    }
                    
                    if (isNaN(completion.getTime())) return;
                    completion.setHours(0, 0, 0, 0);
                    
                    var days = Math.abs(completion.getTime() - start.getTime()) / (1000 * 60 * 60 * 24);
                    tatValues.push(days);
                });
                
                stats.tat_avg_30 = tatValues.length > 0
                    ? Math.round((tatValues.reduce((a, b) => a + b, 0) / tatValues.length) * 10) / 10
                    : null;
                
                var missedCount = 0;
                (function countMissed(rows) {
                    (rows || []).forEach(function (t) {
                        if (taskCountsAsMissed(t)) {
                            missedCount += 1;
                        }
                        if (t._children && t._children.length) {
                            countMissed(t._children);
                        }
                    });
                })(activeData);
                var picked = assignorAssigneeFilterValues();
                var nameMatches = function (name, wanted) {
                    return !wanted || String(name || '').toLowerCase().indexOf(wanted.toLowerCase()) !== -1;
                };
                missedCount += autoDeletedRows.filter(function (t) {
                    return taskCountsAsMissed(t)
                        && nameMatches(t.assignee_name, picked.assignee)
                        && nameMatches(t.assignor_name, picked.assignor)
                        && nameMatches(t.group, String($('#filter-group').val() || ''))
                        && nameMatches(t.title, String($('#filter-task').val() || ''));
                }).length;
                stats.missed_count_30 = missedCount;
                
                // Update stat cards (find by stat-value divs in each card)
                $('.stat-card').each(function() {
                    var label = $(this).find('.stat-label').text().trim();
                    var valueEl = $(this).find('.stat-value');
                    
                    switch(label) {
                        case 'Pending':
                            valueEl.text(stats.total);
                            $(this).attr('data-value', stats.total);
                            break;
                        case 'PENDING':
                            valueEl.text(stats.pending);
                            $(this).attr('data-value', stats.pending);
                            break;
                        case 'CA':
                            valueEl.text(stats.ca);
                            $(this).attr('data-value', stats.ca);
                            break;
                        case 'OVERDUE':
                            valueEl.text(stats.overdue);
                            $(this).attr('data-value', stats.overdue);
                            break;
                        case 'AVG OVERDUE':
                            valueEl.text(stats.avg_overdue !== null ? stats.avg_overdue.toFixed(1) + 'd' : '-');
                            $(this).attr('data-value', stats.avg_overdue !== null ? stats.avg_overdue.toFixed(1) : 0);
                            break;
                        case 'DONE':
                            valueEl.text(stats.done);
                            $(this).attr('data-value', stats.done);
                            break;
                        case 'ETC L30 D':
                            break;
                        case 'R&R':
                            valueEl.text(stats.rr != null ? Math.round(stats.rr / 60) : (stats.etc_rr != null ? Math.round(stats.etc_rr / 60) : '-'));
                            break;
                        case 'ATC L30':
                            break;
                        case 'DONE ETC':
                            valueEl.text(Math.round(stats.done_etc / 60));
                            break;
                        case 'DONE ATC':
                            valueEl.text(Math.round(stats.done_atc / 60));
                            break;
                        case 'TAT':
                            valueEl.text(stats.tat_avg_30 !== null ? Number(stats.tat_avg_30).toFixed(1) : '-');
                            $(this).attr('data-value', stats.tat_avg_30 !== null ? Number(stats.tat_avg_30).toFixed(1) : 0);
                            break;
                        case 'AVG SCORE':
                            if (performanceAverageScore !== null && performanceAverageScore !== undefined && performanceAverageScore !== '') {
                                var n = typeof performanceAverageScore === 'number' ? performanceAverageScore : parseFloat(performanceAverageScore);
                                valueEl.text(isNaN(n) ? '-' : n.toFixed(2));
                            } else {
                                valueEl.text('-');
                            }
                            break;
                        case 'MISSED':
                            valueEl.text(stats.missed_count_30);
                            $(this).attr('data-value', stats.missed_count_30);
                            break;
                        case 'PENDING ETC':
                            var pendingEtcHours = Math.round((stats.pending_etc || 0) / 60);
                            valueEl.text(pendingEtcHours + 'h');
                            $(this).attr('data-value', pendingEtcHours);
                            break;
                    }
                });
                refreshDeletedBadgeStats();
            }

            function refreshDeletedBadgeStats() {
                $.ajax({
                    url: '{{ route("tasks.deletedBadgeStats") }}',
                    method: 'GET',
                    dataType: 'json',
                    data: {
                        assignor: $('#filter-assignor').val() || '',
                        assignee: $('#filter-assignee').val() || ''
                    },
                    success: function(resp) {
                        var etcHours = Number(resp && resp.etc_hours != null ? resp.etc_hours : 0);
                        var atcHours = Number(resp && resp.atc_hours != null ? resp.atc_hours : 0);
                        if (isNaN(etcHours)) etcHours = 0;
                        if (isNaN(atcHours)) atcHours = 0;

                        $('.stat-card').each(function() {
                            var label = $(this).find('.stat-label').text().trim();
                            var valueEl = $(this).find('.stat-value');
                            if (label === 'ETC L30 D') {
                                valueEl.text(Math.round(etcHours) + 'h');
                            } else if (label === 'ATC L30') {
                                valueEl.text(Math.round(atcHours) + 'h');
                            }
                        });
                    }
                });
            }

            function getTaskSortForCurrentFilters() {
                return [
                    {column: "priority", dir: "desc"},
                    {column: "tid_business_date", dir: "asc"},
                    {column: "start_date", dir: "asc"}
                ];
            }

            function applyTaskOrdering() {
                try {
                    table.setSort(getTaskSortForCurrentFilters());
                } catch (e) {
                    console.warn('applyTaskOrdering failed:', e);
                }
            }

            var duplicateFilterActive = false;

            function flattenVisibleTasks(rows) {
                var out = [];
                (rows || []).forEach(function (t) {
                    if (!t) return;
                    out.push(t);
                    if (t._children && t._children.length) {
                        out = out.concat(flattenVisibleTasks(t._children));
                    }
                });
                return out;
            }

            function normalizeDuplicateTitle(title) {
                return String(title || '')
                    .replace(/\s*\[Auto:\s*\d{1,2}-[A-Za-z]{3}-\d{2}\]\s*$/i, '')
                    .replace(/\s+/g, ' ')
                    .trim()
                    .toLowerCase();
            }

            function normalizeDuplicatePerson(value) {
                return String(value || '')
                    .replace(/\s+/g, ' ')
                    .trim()
                    .toLowerCase();
            }

            function duplicateAssignorKey(task) {
                var email = normalizeDuplicatePerson(task.assignor_email || task.assignor || '');
                if (email && email !== '-') {
                    return 'e:' + email;
                }
                if (task.assignor_id) {
                    return 'id:' + String(task.assignor_id);
                }
                var name = normalizeDuplicatePerson(task.assignor_name || '');
                return name && name !== '-' ? 'n:' + name : 'none';
            }

            function duplicateAssigneeKey(task) {
                var emailsRaw = String(task.assignee_email || task.assign_to || '').trim();
                if (emailsRaw && emailsRaw !== '-') {
                    var emails = emailsRaw.split(',').map(function (e) {
                        return normalizeDuplicatePerson(e);
                    }).filter(function (e) { return e && e !== '-'; }).sort();
                    if (emails.length) {
                        return 'e:' + emails.join(',');
                    }
                }
                var ids = Array.isArray(task.assignee_ids) ? task.assignee_ids.slice() : [];
                if (task.assignee_id && !ids.length) {
                    ids = [task.assignee_id];
                }
                ids = ids.map(function (id) { return parseInt(id, 10); }).filter(function (id) { return id > 0; }).sort(function (a, b) { return a - b; });
                if (ids.length) {
                    return 'id:' + ids.join(',');
                }
                var name = normalizeDuplicatePerson(task.assignee_name || '');
                return name && name !== '-' ? 'n:' + name : 'none';
            }

            function duplicateGroupKey(task) {
                return [
                    normalizeDuplicateTitle(task && task.title),
                    duplicateAssignorKey(task || {}),
                    duplicateAssigneeKey(task || {})
                ].join('|');
            }

            function syncDuplicateFilterButtons() {
                $('#filter-duplicates-btn, #filter-duplicates-btn-mobile').toggleClass('active', duplicateFilterActive);
            }

            function applyDuplicateTitleFilter() {
                if (!duplicateFilterActive) {
                    return;
                }
                var visible = flattenVisibleTasks(table.getData('active')).filter(function (t) { return !t.missed_archived; });
                var counts = {};
                visible.forEach(function (t) {
                    var key = duplicateGroupKey(t);
                    if (!key || key.indexOf('|') === 0) return;
                    counts[key] = (counts[key] || 0) + 1;
                });
                var dupIds = {};
                visible.forEach(function (t) {
                    var key = duplicateGroupKey(t);
                    if (key && key.indexOf('|') !== 0 && counts[key] > 1 && t.id != null) {
                        dupIds[String(t.id)] = true;
                    }
                });
                table.addFilter(function (data) {
                    return !!(data && data.id != null && dupIds[String(data.id)]);
                });
            }

            function isAutomatedTask(rowData) {
                var v = rowData && rowData.is_automate_task;
                return v == 1 || v === true || String(v) === '1';
            }

            function normalizeTaskAutomateFlag(task) {
                if (!task || typeof task !== 'object') {
                    return task;
                }
                task.is_automate_task = isAutomatedTask(task) ? 1 : 0;
                task.is_corrective_action = taskIsCorrectiveAction(task) ? 1 : 0;
                return task;
            }

            function appendTaskTypeFilter(filters) {
                var taskTypeValue = $('#filter-task-type').val();
                if (taskTypeValue === 'automated') {
                    filters.push({field: 'is_automate_task', type: '=', value: 1});
                } else if (taskTypeValue === 'normal') {
                    filters.push({field: 'is_automate_task', type: '=', value: 0});
                }
            }

            function appendOverdueFilter(filters) {
                var overdueValue = $('#filter-overdue').val();
                if (overdueValue === '1') {
                    filters.push(function (data) {
                        return isOverdueByBusinessTid(data);
                    });
                } else if (overdueValue === '0') {
                    filters.push(function (data) {
                        return !isOverdueByBusinessTid(data);
                    });
                }
            }

            function syncOverdueFilterUi() {
                var overdueOn = $('#filter-overdue').val() === '1';
                $('.task-stat-trigger[data-metric="overdue"]').toggleClass('filter-overdue-active', overdueOn);
                $('.quick-filter-chip[data-filter="overdue"]').toggleClass('active', overdueOn);
            }

            function debounceFn(fn, wait) {
                var timer = null;
                function wrapped() {
                    var ctx = this;
                    var args = arguments;
                    clearTimeout(timer);
                    timer = setTimeout(function () {
                        fn.apply(ctx, args);
                    }, wait);
                }
                wrapped.cancel = function () {
                    clearTimeout(timer);
                };
                return wrapped;
            }

            function taskFilterFieldValue(data, field) {
                if (!data || !field) {
                    return '';
                }
                var value = data[field];
                return value == null ? '' : value;
            }

            function taskMatchesOneFilter(data, filter) {
                if (typeof filter === 'function') {
                    return !!filter(data);
                }
                if (!filter || typeof filter !== 'object') {
                    return true;
                }
                var raw = taskFilterFieldValue(data, filter.field);
                var type = filter.type || '=';
                var expected = filter.value;
                if (type === 'like') {
                    return String(raw).toLowerCase().indexOf(String(expected == null ? '' : expected).toLowerCase()) !== -1;
                }
                return raw == expected || String(raw) === String(expected == null ? '' : expected);
            }

            function taskMatchesFilterEntry(data, filter) {
                if (Array.isArray(filter)) {
                    return filter.some(function (entry) {
                        return taskMatchesOneFilter(data, entry);
                    });
                }
                return taskMatchesOneFilter(data, filter);
            }

            function replaceTableFilters(filters) {
                // setFilter replaces the previous filter. Do not re-sort or reload.
                // Tabulator 6 ignores a function placed inside the filters array, which
                // made Missed / Overdue / empty-assignor filters show every row.
                if (filters && filters.length) {
                    var needsCustom = filters.some(function (filter) {
                        return typeof filter === 'function';
                    });
                    if (!needsCustom) {
                        table.setFilter(filters);
                        return;
                    }
                    table.setFilter(function (data) {
                        return filters.every(function (filter) {
                            return taskMatchesFilterEntry(data, filter);
                        });
                    });
                } else {
                    table.setFilter(function () { return true; });
                }
            }

            function assignorAssigneeFilterValues() {
                return {
                    assignor: String($('#filter-assignor').val() || '').trim(),
                    assignee: String($('#filter-assignee').val() || '').trim()
                };
            }

            function urlHasUserTaskScope() {
                var params = new URLSearchParams(window.location.search);
                return parseInt(params.get('user_id') || '0', 10) > 0
                    || !!(params.get('assignee') || '').trim();
            }

            function clearUrlUserTaskScope() {
                if (!urlHasUserTaskScope()) {
                    return false;
                }
                var url = new URL(window.location.href);
                url.searchParams.delete('user_id');
                url.searchParams.delete('assignee');
                window.history.replaceState({}, '', url.pathname + (url.search || '') + (url.hash || ''));
                return true;
            }

            function clearTaskManagerSessionUserFocus() {
                if (!taskManagerSessionUserFocus) {
                    return;
                }
                taskManagerSessionUserFocus = '';
                $.ajax({
                    url: '{{ route("tasks.setSelectedUser") }}',
                    method: 'POST',
                    data: { _token: '{{ csrf_token() }}', user_name: '' }
                });
            }

            var persistFiltersDebounced = debounceFn(persistTaskIndexFilters, 400);
            var filterSideEffectsTimer = null;
            function scheduleFilterSideEffects() {
                clearTimeout(filterSideEffectsTimer);
                filterSideEffectsTimer = setTimeout(function () {
                    updateStatistics();
                    if (window.innerWidth < 768) {
                        renderMobileTasks(table.getData('active'));
                    }
                    syncTaskTableHeaderSelectAllCheckbox();
                }, 0);
            }

            function applyFilters() {
                var filters = [];
                var vals = assignorAssigneeFilterValues();
                if (!vals.assignor && !vals.assignee) {
                    clearTaskManagerSessionUserFocus();
                    clearUrlUserTaskScope();
                } else if (taskManagerSessionUserFocus) {
                    var focusName = String(taskManagerSessionUserFocus).trim();
                    if (vals.assignor || vals.assignee !== focusName) {
                        clearTaskManagerSessionUserFocus();
                    }
                }
                var focusActive = !!(taskManagerSessionUserFocus && String(taskManagerSessionUserFocus).trim());

                var caValue = $('#filter-ca').val();
                if (caValue === '1' || caValue === '0') {
                    filters.push({field: 'is_corrective_action', type: '=', value: caValue === '1' ? 1 : 0});
                }

                var groupValue = $('#filter-group').val();
                if (groupValue) {
                    filters.push({field:"group", type:"like", value:groupValue});
                }

                var taskValue = $('#filter-task').val();
                if (taskValue) {
                    filters.push({field:"title", type:"like", value:taskValue});
                }

                var assignorValue = vals.assignor;
                if (!focusActive && assignorValue) {
                    if (assignorValue === '__NULL__') {
                        filters.push(function (data) {
                            return !data.assignor_name || data.assignor_name === '-' || data.assignor_name === '';
                        });
                    } else {
                        filters.push({field:"assignor_name", type:"like", value:assignorValue});
                    }
                }

                var assigneeValue = vals.assignee;
                if (!focusActive && assigneeValue) {
                    if (assigneeValue === '__NULL__') {
                        filters.push({field:"assignee_name", type:"=", value:"-"});
                    } else {
                        filters.push({field: "assignee_name", type: "like", value: assigneeValue});
                    }
                }

                appendTaskTypeFilter(filters);
                appendOverdueFilter(filters);

                var statusValue = $('#filter-status').val();
                if (statusValue === 'Missed') {
                    filters.push(rowMatchesMissedFilter);
                } else if (statusValue) {
                    filters.push({field:"status", type:"like", value:statusValue});
                }

                var priorityValue = $('#filter-priority').val();
                if (priorityValue) {
                    filters.push({field:"priority", type:"=", value:priorityValue});
                }

                var searchValue = $('#filter-search').val();
                if (searchValue) {
                    filters.push([
                        {field:"title", type:"like", value:searchValue},
                        {field:"group", type:"like", value:searchValue},
                        {field:"assignor_name", type:"like", value:searchValue},
                        {field:"assignee_name", type:"like", value:searchValue}
                    ]);
                }

                if (focusActive) {
                    // The focused user is shown in the Assignee dropdown, so match on assignee only
                    // (previously this also matched the assignor, showing tasks the user only assigned).
                    filters.push({field:"assignee_name", type:"like", value:String(taskManagerSessionUserFocus).trim()});
                }

                replaceTableFilters(filters);
                applyDuplicateTitleFilter();
                persistFiltersDebounced();
                syncOverdueFilterUi();
                scheduleFilterSideEffects();
            }

            function applyUrlAssigneePreset() {
                var params = new URLSearchParams(window.location.search);
                var name = (params.get('assignee') || '').trim();
                var userId = parseInt(params.get('user_id') || '0', 10);
                if (!name && !(userId > 0)) {
                    return false;
                }
                if (!name && userId > 0) {
                    var $byId = $('#filter-assignee option[data-user-id="' + userId + '"]').first();
                    if ($byId.length) {
                        name = String($byId.val() || '').trim();
                    }
                }
                var $sel = $('#filter-assignee');
                if (name && !$sel.find('option').filter(function () { return String($(this).val()) === name; }).length) {
                    $sel.append($('<option>', { value: name, text: name, 'data-user-id': userId || '' }));
                }
                $('#filter-search').val('');
                $('#filter-ca').val('');
                $('#filter-overdue').val('');
                $('#filter-group').val('');
                $('#filter-task').val('');
                $('#filter-status').val('');
                $('#filter-priority').val('');
                $('#filter-task-type').val('');
                taskManagerSessionUserFocus = '';
                suppressAssignFilterApply = true;
                $('#filter-assignor').val('').trigger('change');
                if (name) {
                    $sel.val(name).trigger('change');
                }
                suppressAssignFilterApply = false;
                return true;
            }

            // ?search=... (e.g. the TM button on /inactive-listings): all tasks matching the text, any assignee.
            function urlSearchPreset() {
                return (new URLSearchParams(window.location.search).get('search') || '').trim();
            }

            function applyUrlSearchPreset() {
                var text = urlSearchPreset();
                if (!text) {
                    return false;
                }
                $('#filter-ca').val('');
                $('#filter-overdue').val('');
                $('#filter-group').val('');
                $('#filter-task').val('');
                $('#filter-status').val('');
                $('#filter-priority').val('');
                $('#filter-task-type').val('');
                taskManagerSessionUserFocus = '';
                suppressAssignFilterApply = true;
                $('#filter-assignor').val('').trigger('change');
                $('#filter-assignee').val('').trigger('change');
                suppressAssignFilterApply = false;
                $('#filter-search').val(text);
                return true;
            }

            // ?review_done=1 (from the attendance app): Done tasks the signed-in user assigned and has not cleared.
            function urlReviewDone() {
                return new URLSearchParams(window.location.search).get('review_done') === '1';
            }

            function applyUrlReviewDonePreset() {
                if (!urlReviewDone()) {
                    return false;
                }
                $('#filter-search, #filter-ca, #filter-overdue, #filter-group, #filter-task, #filter-priority, #filter-task-type').val('');
                taskManagerSessionUserFocus = '';
                var me = String(currentUserName || '').trim();
                var $assignor = $('#filter-assignor');
                if (me && !$assignor.find('option').filter(function () { return String($(this).val()) === me; }).length) {
                    $assignor.append($('<option>', { value: me, text: me }));
                }
                suppressAssignFilterApply = true;
                $('#filter-assignee').val('').trigger('change');
                $assignor.val(me).trigger('change');
                suppressAssignFilterApply = false;
                $('#filter-status').val('Done');
                return true;
            }

            if (!String(taskManagerSessionUserFocus || '').trim() && !urlHasUserTaskScope() && !urlSearchPreset() && !urlReviewDone()) {
                taskManagerSessionUserFocus = String(currentUserName || '').trim();
            }

            var taskIndexFiltersRestored = false;
            table.on('dataLoaded', function () {
                if (taskIndexFiltersRestored) return;
                taskIndexFiltersRestored = true;
                restoreTaskIndexFilters();
                if (!applyUrlReviewDonePreset() && !applyUrlAssigneePreset() && !applyUrlSearchPreset() && taskManagerSessionUserFocus) {
                    suppressAssignFilterApply = true;
                    $('#filter-assignor').val('').trigger('change');
                    $('#filter-assignee').val(taskManagerSessionUserFocus).trigger('change');
                    suppressAssignFilterApply = false;
                }
                applyFilters();
            });
            $(window).on('beforeunload pagehide', function () {
                persistTaskIndexFilters();
            });

            // Filter functionality - prevent form submission on Enter key
            $('#filter-search, #filter-group, #filter-task').on('keydown', function(e) {
                if (e.key === 'Enter' || e.keyCode === 13) {
                    e.preventDefault();
                    e.stopPropagation();
                    e.stopImmediatePropagation();
                    return false;
                }
            });
            
            var applyFiltersDebounced = debounceFn(applyFilters, 160);
            $('#filter-search, #filter-group, #filter-task').on('input', function() {
                if (!String($(this).val() || '').trim()) {
                    applyFiltersDebounced.cancel();
                    applyFilters();
                    return;
                }
                applyFiltersDebounced();
            });
            $('#filter-assignor, #filter-assignee').on('change', function () {
                if (suppressAssignFilterApply) return;
                applyFilters();
            });
            $('#filter-status, #filter-task-type').on('change', applyFilters);
            $('#filter-priority').on('change', applyFilters);
            $('#filter-ca').on('change', applyFilters);
            $('#filter-overdue').on('change', applyFilters);

            $('#filter-duplicates-btn, #filter-duplicates-btn-mobile').on('click', function () {
                duplicateFilterActive = !duplicateFilterActive;
                syncDuplicateFilterButtons();
                applyFilters();
            });

            // Reload table from server only; keep filter inputs and reapply Tabulator filters
            $('#tasks-refresh-table-btn, #tasks-refresh-table-btn-mobile').on('click', function () {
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

            // ============================================================
            // Today Deleted — show today's deletions and let user revert
            // ============================================================
            function escapeHtml(s) {
                return String(s == null ? '' : s)
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
            }

            // Escape a report for display, but render any auto-generated [MISSED] marker
            // in red so missed checklist reports are visually highlighted.
            function formatReportWithMissedMarker(report) {
                var text = String(report == null ? '' : report);
                var escaped = escapeHtml(text);
                var marker = escapeHtml('[MISSED]');
                if (escaped.indexOf(marker) === 0) {
                    escaped = '<span style="color:#dc3545; font-weight:bold;">MISSED</span>' + escaped.substring(marker.length);
                }
                return escaped;
            }

            // Done Note body: partial reason / steps and remarks get their own labelled blocks.
            function formatDoneNoteReport(report) {
                var text = String(report == null ? '' : report);
                var partial = text.match(/^([\s\S]*?)Completed fully: No\nReason: ([\s\S]*?)\nSteps Taken To Resolve: ([\s\S]*)$/);
                if (partial) text = partial[1];
                var remarks = text.match(/(^|\n)Remarks \/ Details: ([\s\S]*)$/);
                if (remarks) text = text.slice(0, remarks.index);
                var part = function (title, body) {
                    return '<div class="dn-part"><span class="dn-part-title">' + title + '</span>' + escapeHtml(body.trim()) + '</div>';
                };
                var html = text.trim() ? '<div class="dn-part">' + formatReportWithMissedMarker(text.trim()) + '</div>' : '';
                if (partial) html += part('Reason', partial[2]) + part('Steps Taken To Resolve', partial[3]);
                if (remarks) html += part('Remarks / Details', remarks[2]);
                return html;
            }

            // Transform a flat list of tasks into a Tabulator dataTree where each parent
            // task is followed by its subtasks. Subtasks have their own IDs and behave
            // like normal tasks.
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

            function renderTodayDeletedRow(row) {
                var title = escapeHtml(row.title || '(no title)');
                var typeBadge = row.is_auto_expired
                    ? '<span class="badge bg-warning text-dark" title="Auto-deleted by nightly daily-auto cleanup">Auto-Expired</span>'
                    : (row.task_type === 'automate_task'
                        ? '<span class="badge bg-info">Auto</span>'
                        : '<span class="badge bg-light text-dark">Manual</span>');
                var assignor = escapeHtml(row.assignor_name || row.assignor || '-');
                var assignee = escapeHtml(row.assignee_name || row.assign_to || '-');
                var deletedBy = row.is_auto_expired
                    ? '<span class="text-warning"><i class="mdi mdi-robot"></i> System</span>'
                    : escapeHtml(row.deleted_by_name || row.deleted_by_email || '-');
                var status = escapeHtml(row.status || '-');
                var time = escapeHtml(row.deleted_at_human || '');

                // Row color rules:
                //   yellow = auto-expired (system@auto cleanup of missed daily auto-tasks)
                //   green  = completed automated tasks auto-archived on Done
                //   white  = manually deleted tasks
                var rowClass = '';
                if (row.is_auto_expired) {
                    rowClass = ' class="today-deleted-row-auto"';
                } else if (String(row.status || '').toLowerCase() === 'done') {
                    rowClass = ' class="today-deleted-row-done"';
                }

                return ''
                    + '<tr data-id="' + row.id + '" data-mode="' + (row.is_auto_expired ? 'auto' : 'manual') + '"' + rowClass + '>'
                    + '  <td><input type="checkbox" class="form-check-input today-deleted-row-chk" data-id="' + row.id + '"></td>'
                    + '  <td><span class="text-muted small">' + time + '</span></td>'
                    + '  <td>' + title + '</td>'
                    + '  <td>' + typeBadge + '</td>'
                    + '  <td><span class="small">' + assignor + '</span></td>'
                    + '  <td><span class="small">' + assignee + '</span></td>'
                    + '  <td><span class="small">' + deletedBy + '</span></td>'
                    + '  <td><span class="badge bg-secondary">' + status + '</span></td>'
                    + '  <td class="text-end">'
                    + '    <button type="button" class="btn btn-sm btn-success today-deleted-revert-btn" data-id="' + row.id + '">'
                    + '      <i class="mdi mdi-undo"></i> Revert'
                    + '    </button>'
                    + '  </td>'
                    + '</tr>';
            }

            function formatBadgeNumber(n) {
                if (typeof n !== 'number' || !isFinite(n)) return '0';
                if (n >= 1000) {
                    return (n / 1000).toFixed(n % 1000 === 0 ? 0 : 1) + 'k';
                }
                return String(n);
            }

            function loadTodayDeleted() {
                var $loading = $('#today-deleted-loading');
                var $empty = $('#today-deleted-empty');
                var $wrap = $('#today-deleted-table-wrap');
                var $tbody = $('#today-deleted-tbody');
                var $count = $('#today-deleted-count');
                var $badge = $('#today-deleted-badge');
                var $breakdown = $('#today-deleted-breakdown');
                var $trunc = $('#today-deleted-truncated');
                var $returned = $('#today-deleted-returned');

                $loading.show();
                $empty.hide();
                $wrap.hide();
                $tbody.empty();
                $breakdown.text('');
                $trunc.hide();

                return $.ajax({
                    url: '{{ route('tasks.todayDeleted.data') }}',
                    method: 'GET',
                    dataType: 'json'
                }).done(function (resp) {
                    var data = (resp && resp.data) ? resp.data : [];
                    var total = (resp && typeof resp.count === 'number') ? resp.count : data.length;
                    var auto = (resp && typeof resp.auto_count === 'number') ? resp.auto_count : 0;
                    var manual = (resp && typeof resp.manual_count === 'number') ? resp.manual_count : Math.max(0, total - auto);

                    // Footer count uses TRUE total (not the limited rows fetched).
                    $count.text(total.toLocaleString());
                    if (auto > 0 || manual > 0) {
                        $breakdown.html('(<span class="text-warning">' + auto.toLocaleString() + ' auto</span>, '
                            + manual.toLocaleString() + ' manual)');
                    }
                    if (resp && resp.truncated) {
                        $returned.text((resp.returned || data.length).toLocaleString());
                        $trunc.show();
                    }

                    // Update bulk-revert dropdown counters
                    $('.today-deleted-auto-num').text(auto.toLocaleString());
                    $('.today-deleted-manual-num').text(manual.toLocaleString());
                    $('.today-deleted-total-num').text(total.toLocaleString());
                    // Reset selection state
                    $('#today-deleted-select-all').prop('checked', false).prop('indeterminate', false);
                    updateTodayDeletedSelection();

                    // Badge uses TRUE total, abbreviated if it's huge.
                    if (total > 0) {
                        $badge.text(formatBadgeNumber(total)).attr('title', total.toLocaleString() + ' deleted today').show();
                    } else {
                        $badge.hide();
                    }

                    if (data.length === 0) {
                        $empty.show();
                    } else {
                        var html = data.map(renderTodayDeletedRow).join('');
                        $tbody.html(html);
                        $wrap.show();
                    }
                }).fail(function () {
                    $tbody.html('<tr><td colspan="9" class="text-center text-danger py-3"><i class="mdi mdi-alert"></i> Failed to load today\'s deletions.</td></tr>');
                    $wrap.show();
                }).always(function () {
                    $loading.hide();
                });
            }

            // Refresh the badge count quietly on page load and every 60s so users notice deletions.
            function refreshTodayDeletedBadge() {
                $.ajax({
                    url: '{{ route('tasks.todayDeleted.data') }}',
                    method: 'GET',
                    data: { limit: 1 }, // tiny payload, count is computed server-side without the row cap
                    dataType: 'json'
                }).done(function (resp) {
                    var n = (resp && typeof resp.count === 'number') ? resp.count : 0;
                    var $badge = $('#today-deleted-badge');
                    if (n > 0) {
                        $badge.text(formatBadgeNumber(n)).attr('title', n.toLocaleString() + ' deleted today').show();
                    } else {
                        $badge.hide();
                    }
                });
            }
            @if(!empty($canShowTaskMaintenanceButtons))
            refreshTodayDeletedBadge();
            setInterval(refreshTodayDeletedBadge, 60000);
            $('#todayDeletedModal').on('show.bs.modal', loadTodayDeleted);
            @endif
            $('#today-deleted-refresh-btn').on('click', loadTodayDeleted);

            // ---- Selection: per-row + select-all ----
            function updateTodayDeletedSelection() {
                var $checked = $('#today-deleted-tbody .today-deleted-row-chk:checked');
                var $all = $('#today-deleted-tbody .today-deleted-row-chk');
                var n = $checked.length;
                $('#today-deleted-selected-count').text(n);
                $('#today-deleted-revert-selected-btn').prop('disabled', n === 0);

                var $selAll = $('#today-deleted-select-all');
                if (n === 0) {
                    $selAll.prop('checked', false).prop('indeterminate', false);
                } else if (n === $all.length) {
                    $selAll.prop('checked', true).prop('indeterminate', false);
                } else {
                    $selAll.prop('checked', false).prop('indeterminate', true);
                }
            }

            $(document).on('change', '#today-deleted-select-all', function () {
                var checked = $(this).is(':checked');
                $('#today-deleted-tbody .today-deleted-row-chk').prop('checked', checked);
                updateTodayDeletedSelection();
            });

            $(document).on('change', '#today-deleted-tbody .today-deleted-row-chk', updateTodayDeletedSelection);

            // ---- Shared bulk-revert AJAX runner ----
            function runBulkRevert(payload, confirmMsg, $triggerBtn) {
                if (!confirm(confirmMsg)) {
                    return;
                }
                var originalHtml = $triggerBtn ? $triggerBtn.html() : null;
                if ($triggerBtn) {
                    $triggerBtn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin me-1"></i> Reverting...');
                }
                var data = $.extend({ _token: '{{ csrf_token() }}' }, payload);
                $.ajax({
                    url: '{{ route('tasks.todayDeleted.bulkRevert') }}',
                    method: 'POST',
                    data: data,
                    traditional: true,
                    dataType: 'json'
                }).done(function (resp) {
                    alert((resp && resp.message) ? resp.message : 'Bulk revert finished.');
                    loadTodayDeleted();
                    if (typeof table !== 'undefined' && table && typeof table.replaceData === 'function') {
                        table.replaceData().then(function () {
                            if (typeof applyFilters === 'function') { applyFilters(); }
                            if (typeof updateStatistics === 'function') { setTimeout(updateStatistics, 100); }
                        });
                    }
                }).fail(function (xhr) {
                    var msg = 'Bulk revert failed.';
                    try {
                        var r = xhr.responseJSON;
                        if (r && r.message) { msg = r.message; }
                    } catch (e) {}
                    alert(msg);
                }).always(function () {
                    if ($triggerBtn && originalHtml !== null) {
                        $triggerBtn.prop('disabled', false).html(originalHtml);
                    }
                });
            }

            // ---- Bulk: by category from dropdown ----
            $(document).on('click', '[data-bulk-mode]', function (e) {
                e.preventDefault();
                var mode = $(this).data('bulk-mode');
                var label = mode === 'auto' ? 'auto-expired' : (mode === 'manual' ? 'manual' : 'ALL');
                var num = mode === 'auto'
                    ? $('.today-deleted-auto-num').first().text()
                    : (mode === 'manual'
                        ? $('.today-deleted-manual-num').first().text()
                        : $('.today-deleted-total-num').first().text());
                var msg = 'Revert ' + num + ' ' + label + ' deleted task(s) from today?\n\n'
                    + 'They will be restored to the active Tasks list with status Todo and is_missed cleared.';
                runBulkRevert({ mode: mode }, msg, null);
            });

            // ---- Bulk: revert checked rows ----
            $(document).on('click', '#today-deleted-revert-selected-btn', function () {
                var ids = $('#today-deleted-tbody .today-deleted-row-chk:checked').map(function () {
                    return $(this).data('id');
                }).get();
                if (ids.length === 0) return;
                var $btn = $(this);
                runBulkRevert(
                    { ids: ids },
                    'Revert ' + ids.length + ' selected task(s)?',
                    $btn
                );
            });

            $(document).on('click', '.today-deleted-revert-btn', function () {
                var $btn = $(this);
                var id = $btn.data('id');
                if (!id) return;
                if (!confirm('Revert this task back to active?\n\nThe task will return to your Tasks list with status Todo and is_missed cleared.')) {
                    return;
                }
                $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i>');
                $.ajax({
                    url: '/tasks/today-deleted/' + id + '/revert',
                    method: 'POST',
                    data: { _token: '{{ csrf_token() }}' },
                    dataType: 'json'
                }).done(function (resp) {
                    if (resp && resp.success) {
                        $btn.closest('tr').fadeOut(200, function () { $(this).remove(); });
                        // Update count + badge + reload main task table so the revived task shows up.
                        var $count = $('#today-deleted-count');
                        var raw = String($count.text()).replace(/[^0-9]/g, '');
                        var newCount = Math.max(0, (parseInt(raw, 10) || 1) - 1);
                        $count.text(newCount.toLocaleString());
                        var $badge = $('#today-deleted-badge');
                        if (newCount > 0) {
                            $badge.text(formatBadgeNumber(newCount)).attr('title', newCount.toLocaleString() + ' deleted today').show();
                        } else {
                            $badge.hide();
                            $('#today-deleted-table-wrap').hide();
                            $('#today-deleted-empty').show();
                        }
                        if (typeof table !== 'undefined' && table && typeof table.replaceData === 'function') {
                            table.replaceData().then(function () {
                                if (typeof applyFilters === 'function') { applyFilters(); }
                                if (typeof updateStatistics === 'function') { setTimeout(updateStatistics, 100); }
                            });
                        }
                    } else {
                        alert((resp && resp.message) ? resp.message : 'Revert failed.');
                        $btn.prop('disabled', false).html('<i class="mdi mdi-undo"></i> Revert');
                    }
                }).fail(function (xhr) {
                    var msg = 'Revert failed.';
                    try {
                        var r = xhr.responseJSON;
                        if (r && r.message) { msg = r.message; }
                    } catch (e) {}
                    alert(msg);
                    $btn.prop('disabled', false).html('<i class="mdi mdi-undo"></i> Revert');
                });
            });

            // Assignor playback (step through assignors - next to Bulk button)
            var taskPlaybackListAssignor = [];
            var currentTaskPlaybackIndexAssignor = -1;
            var isTaskPlaybackActiveAssignor = false;

            function getTaskPlaybackListAssignor() {
                var list = [];
                $('#filter-assignor').find('option').each(function() {
                    var v = $(this).val();
                    if (v === '' || v === undefined || v === null) return;
                    list.push({ value: v, text: $(this).text().trim() });
                });
                return list;
            }

            function taskStartNavigationAssignor() {
                taskPlaybackListAssignor = getTaskPlaybackListAssignor();
                if (taskPlaybackListAssignor.length === 0) return;
                isTaskPlaybackActiveAssignor = true;
                currentTaskPlaybackIndexAssignor = 0;
                suppressAssignFilterApply = true;
                $('#filter-assignor').val(taskPlaybackListAssignor[0].value).trigger('change');
                suppressAssignFilterApply = false;
                applyFilters();
                $('#task-play-auto-assignor').hide();
                $('#task-play-pause-assignor').show();
                updateTaskPlaybackButtonStatesAssignor();
            }

            function taskStopNavigationAssignor() {
                isTaskPlaybackActiveAssignor = false;
                currentTaskPlaybackIndexAssignor = -1;
                suppressAssignFilterApply = true;
                $('#filter-assignor').val('').trigger('change');
                suppressAssignFilterApply = false;
                applyFilters();
                $('#task-play-pause-assignor').hide();
                $('#task-play-auto-assignor').show();
                $('#task-play-backward-assignor, #task-play-forward-assignor').prop('disabled', true).removeClass('btn-primary').addClass('btn-light');
                $('#task-playback-label-assignor').hide().text('');
            }

            function taskNextAssignor() {
                if (!isTaskPlaybackActiveAssignor || currentTaskPlaybackIndexAssignor >= taskPlaybackListAssignor.length - 1) return;
                currentTaskPlaybackIndexAssignor++;
                suppressAssignFilterApply = true;
                $('#filter-assignor').val(taskPlaybackListAssignor[currentTaskPlaybackIndexAssignor].value).trigger('change');
                suppressAssignFilterApply = false;
                applyFilters();
                updateTaskPlaybackButtonStatesAssignor();
            }

            function taskPreviousAssignor() {
                if (!isTaskPlaybackActiveAssignor || currentTaskPlaybackIndexAssignor <= 0) return;
                currentTaskPlaybackIndexAssignor--;
                suppressAssignFilterApply = true;
                $('#filter-assignor').val(taskPlaybackListAssignor[currentTaskPlaybackIndexAssignor].value).trigger('change');
                suppressAssignFilterApply = false;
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

            // Assignee playback (step through assignees - above Assignee filter)
            var taskPlaybackListAssignee = [];
            var currentTaskPlaybackIndexAssignee = -1;
            var isTaskPlaybackActiveAssignee = false;

            function getTaskPlaybackListAssignee() {
                var list = [];
                $('#filter-assignee').find('option').each(function() {
                    var v = $(this).val();
                    if (v === '' || v === undefined || v === null) return;
                    list.push({ value: v, text: $(this).text().trim() });
                });
                return list;
            }

            function taskStartNavigationAssignee() {
                taskPlaybackListAssignee = getTaskPlaybackListAssignee();
                if (taskPlaybackListAssignee.length === 0) return;
                isTaskPlaybackActiveAssignee = true;
                currentTaskPlaybackIndexAssignee = 0;
                suppressAssignFilterApply = true;
                $('#filter-assignee').val(taskPlaybackListAssignee[0].value).trigger('change');
                suppressAssignFilterApply = false;
                applyFilters();
                $('#task-play-auto-assignee').hide();
                $('#task-play-pause-assignee').show();
                updateTaskPlaybackButtonStatesAssignee();
            }

            function taskStopNavigationAssignee() {
                isTaskPlaybackActiveAssignee = false;
                currentTaskPlaybackIndexAssignee = -1;
                suppressAssignFilterApply = true;
                $('#filter-assignee').val('').trigger('change');
                suppressAssignFilterApply = false;
                applyFilters();
                $('#task-play-pause-assignee').hide();
                $('#task-play-auto-assignee').show();
                $('#task-play-backward-assignee, #task-play-forward-assignee').prop('disabled', true).removeClass('btn-primary').addClass('btn-light');
                $('#task-playback-label-assignee').hide().text('');
            }

            function taskNextAssignee() {
                if (!isTaskPlaybackActiveAssignee || currentTaskPlaybackIndexAssignee >= taskPlaybackListAssignee.length - 1) return;
                currentTaskPlaybackIndexAssignee++;
                suppressAssignFilterApply = true;
                $('#filter-assignee').val(taskPlaybackListAssignee[currentTaskPlaybackIndexAssignee].value).trigger('change');
                suppressAssignFilterApply = false;
                applyFilters();
                updateTaskPlaybackButtonStatesAssignee();
            }

            function taskPreviousAssignee() {
                if (!isTaskPlaybackActiveAssignee || currentTaskPlaybackIndexAssignee <= 0) return;
                currentTaskPlaybackIndexAssignee--;
                suppressAssignFilterApply = true;
                $('#filter-assignee').val(taskPlaybackListAssignee[currentTaskPlaybackIndexAssignee].value).trigger('change');
                suppressAssignFilterApply = false;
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
            
            // Prevent any form submission in filter section
            $('.filter-section').on('submit', function(e) {
                e.preventDefault();
                e.stopPropagation();
                return false;
            });
            
            // Global prevention for Enter key in filter inputs
            $(document).on('keydown', '#filter-search, #filter-group, #filter-task', function(e) {
                if (e.key === 'Enter' || e.keyCode === 13) {
                    e.preventDefault();
                    e.stopPropagation();
                    e.stopImmediatePropagation();
                    return false;
                }
            });
            
            // ==========================================
            // MOBILE ACTION BUTTONS
            // ==========================================
            // ==========================================
            // MOBILE QUICK FILTER CHIPS
            // ==========================================
            // Mobile: "+ Task" opens the same task form the topbar button opens.
            $('#add-task-btn-mobile').on('click', function () {
                var topbarBtn = document.getElementById('open-task-form-btn');
                if (topbarBtn) topbarBtn.click();
            });

            // Mobile: launcher toggles the global floating buttons.
            $('#mobile-fab-launcher').on('click', function () {
                var open = document.body.classList.toggle('tasks-fabs-open');
                $(this).attr('aria-expanded', open ? 'true' : 'false');
                $(this).find('i').toggleClass('mdi-dots-grid', !open).toggleClass('mdi-close', open);
            });

            // Mobile: collapsible filter panel + active-filter count badge.
            var mobileFilterIds = ['#filter-ca', '#filter-overdue', '#filter-group', '#filter-task',
                '#filter-assignor', '#filter-assignee', '#filter-task-type', '#filter-status', '#filter-priority'];
            function updateMobileFilterBadge() {
                var n = 0;
                mobileFilterIds.forEach(function (sel) {
                    var v = $(sel).val();
                    if (v !== null && v !== undefined && String(v).trim() !== '') n++;
                });
                $('#mobile-filter-toggle').toggleClass('has-active', n > 0);
                $('#mobile-filter-badge').text(n).prop('hidden', n === 0);
            }
            $('#mobile-filter-toggle').on('click', function () {
                var open = $('#task-toolbar-filters').toggleClass('mobile-filters-open').hasClass('mobile-filters-open');
                $(this).attr('aria-expanded', open ? 'true' : 'false');
            });
            $('#task-toolbar-filters').on('input change', updateMobileFilterBadge);
            $(document).on('click', '.quick-filter-chip', function () { setTimeout(updateMobileFilterBadge, 80); });
            updateMobileFilterBadge();

            $('.quick-filter-chip').on('click', function() {
                const filterType = $(this).data('filter');

                if (filterType === 'overdue') {
                    $('#filter-overdue').val($('#filter-overdue').val() === '1' ? '' : '1');
                    applyFilters();
                    if (navigator.vibrate) {
                        navigator.vibrate(10);
                    }
                    return;
                }
                
                // Update active state (Overdue stacks independently)
                $('.quick-filter-chip').not('[data-filter="overdue"]').removeClass('active');
                $(this).addClass('active');
                
                console.log('Quick filter:', filterType);
                
                // Apply filter
                console.log('🔍 Quick filter clicked:', filterType);

                suppressAssignFilterApply = true;
                switch(filterType) {
                    case 'all':
                        $('#filter-status').val('');
                        $('#filter-priority').val('');
                        $('#filter-task-type').val('');
                        $('#filter-overdue').val('');
                        $('#filter-assignor').val('');
                        $('#filter-assignee').val('');
                        console.log('✓ Showing all tasks');
                        break;
                    case 'Todo':
                        $('#filter-status').val('Todo');
                        $('#filter-priority').val('');
                        $('#filter-assignor').val('');
                        $('#filter-assignee').val('');
                        console.log('✓ Filtering: Todo');
                        break;
                    case 'Done':
                        $('#filter-status').val('Done');
                        $('#filter-priority').val('');
                        $('#filter-assignor').val('');
                        $('#filter-assignee').val('');
                        console.log('✓ Filtering: Done');
                        break;
                    case 'no_assignee':
                        $('#filter-status').val('');
                        $('#filter-priority').val('');
                        $('#filter-assignor').val('');
                        $('#filter-assignee').val('__NULL__');
                        console.log('✓ Filtering: No Assignee');
                        break;
                    case 'no_assignor':
                        $('#filter-status').val('');
                        $('#filter-priority').val('');
                        $('#filter-assignor').val('__NULL__');
                        $('#filter-assignee').val('');
                        console.log('✓ Filtering: No Assignor');
                        break;
                    case 'Need Help':
                        $('#filter-status').val('Need Help');
                        $('#filter-priority').val('');
                        $('#filter-assignor').val('');
                        $('#filter-assignee').val('');
                        console.log('✓ Filtering: Need Help');
                        break;
                    case 'high':
                        $('#filter-status').val('');
                        $('#filter-priority').val('high');
                        $('#filter-assignor').val('');
                        $('#filter-assignee').val('');
                        console.log('✓ Filtering: Urgent Priority');
                        break;
                }
                $('#filter-assignor, #filter-assignee').trigger('change');
                suppressAssignFilterApply = false;

                applyFilters();
                
                // Haptic feedback if available
                if (navigator.vibrate) {
                    navigator.vibrate(10);
                }
            });

            function escapeCsvCell(value) {
                if (value === null || value === undefined) return '""';
                var text = String(value).replace(/"/g, '""');
                return '"' + text + '"';
            }

            function exportSelectedTasksCsv() {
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
                    return String(a.start_date || '').localeCompare(String(b.start_date || ''));
                });

                var headers = [
                    'Task ID',
                    'Group',
                    'Task',
                    'Assignor',
                    'Assignee',
                    'Start Date',
                    'Due Date',
                    'Status',
                    'Priority',
                    'ETC Minutes',
                    'ATC Minutes',
                    'Open Count',
                    'Close Count',
                    'Difference'
                ];

                var lines = [];
                lines.push(headers.map(escapeCsvCell).join(','));

                selectedRows.forEach(function(row) {
                    var tc = taskCounts(row);
                    lines.push([
                        row.id || '',
                        row.group || '',
                        row.title || '',
                        row.assignor_name || row.assignor || '',
                        row.assignee_name || row.assign_to || '',
                        row.start_date || '',
                        row.due_date || '',
                        row.status || '',
                        row.priority || '',
                        row.eta_time || 0,
                        row.etc_done || 0,
                        tc.open === null ? '' : tc.open,
                        tc.close === null ? '' : tc.close,
                        tc.diff === null ? '' : tc.diff
                    ].map(escapeCsvCell).join(','));
                });

                var csv = '\uFEFF' + lines.join('\r\n');
                var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                var url = URL.createObjectURL(blob);
                var stamp = new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-');
                var link = document.createElement('a');
                link.href = url;
                link.download = 'tasks-selected-' + stamp + '.csv';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            }

            function syncTaskTableHeaderSelectAllCheckbox() {
                var headerCb = document.querySelector('#tasks-table .tabulator-headers .tabulator-col:first-child input[type="checkbox"]');
                if (!headerCb || !table) {
                    return;
                }
                var pageRows = getSelectableTaskRowsOnCurrentPage(table);
                if (pageRows.length === 0) {
                    headerCb.checked = false;
                    headerCb.indeterminate = false;
                    return;
                }
                var selectedOnPage = pageRows.filter(function (r) { return r.isSelected(); }).length;
                headerCb.checked = selectedOnPage === pageRows.length;
                headerCb.indeterminate = selectedOnPage > 0 && selectedOnPage < pageRows.length;
            }

            // Bulk actions: all selected rows that still pass the current filter (can span multiple pages if user selected per page)
            function applyTaskSelectionState() {
                const activeRowIds = new Set(table.getRows('active').map(r => r.getData().id));
                const selectedRowIds = table.getSelectedRows().map(r => r.getData().id);
                selectedTasks = selectedRowIds.filter(id => activeRowIds.has(id));
                
                var count = selectedTasks.length;
                
                if (count > 0) {
                    $('#selected-count').show();
                    $('#count-number').text(count);
                    $('.export-count').text(' (' + count + ')');
                    $('#csv-actions-btn, #csv-actions-btn-mobile').addClass('border border-2 border-white');
                } else {
                    $('#selected-count').hide();
                    $('.export-count').text('');
                    $('#csv-actions-btn, #csv-actions-btn-mobile').removeClass('border border-2 border-white');
                }
                syncTaskTableHeaderSelectAllCheckbox();
            }

            // Bulk delete removes/deselects hundreds of rows; recomputing the selection on every single
            // row event froze the page, so the handler is skipped while it runs and applied once after.
            table.on("rowSelectionChanged", function(data, rows) {
                if (window.__tasksBulkBusy) return;
                applyTaskSelectionState();
            });

            table.on('pageLoaded', syncTaskTableHeaderSelectAllCheckbox);
            table.on('dataFiltered', syncTaskTableHeaderSelectAllCheckbox);


            $('.csv-upload-action').on('click', function(e) {
                e.preventDefault();
                $('#csvUploadModal').modal('show');
            });

            $('#bulk-task-btn, #bulk-task-btn-mobile').on('click', function() {
                $('#bulkTaskModal').modal('show');
            });

            // Handle CSV Upload
            $('#csv-upload-form').on('submit', function(e) {
                e.preventDefault();
                
                var fileInput = $('#csv-file')[0];
                if (!fileInput.files.length) {
                    alert('Please select a CSV or Excel file');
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
                        
                        var errors = Array.isArray(response.errors) ? response.errors : [];
                        var warnings = Array.isArray(response.warnings) ? response.warnings : [];
                        var resultHtml = `
                            <div class="alert ${response.imported > 0 ? 'alert-success' : 'alert-warning'}">
                                <h6 class="alert-heading"><i class="mdi mdi-check-circle me-2"></i>${response.message || 'Import complete'}</h6>
                                <p class="mb-0">${response.imported || 0} task(s) created and assigned</p>
                                ${response.skipped > 0 ? '<p class="mb-0">⚠️ ' + response.skipped + ' row(s) skipped</p>' : ''}
                                ${errors.length ? '<ul class="mb-0 mt-2">' + errors.map(function(item) { return '<li>' + item + '</li>'; }).join('') + '</ul>' : ''}
                                ${warnings.length ? '<div class="small mt-2">' + warnings.join('<br>') + '</div>' : ''}
                            </div>
                        `;
                        
                        $('#upload-result').html(resultHtml).show();
                        
                            setTimeout(function() {
                                $('#csvUploadModal').modal('hide');
                                $('#csv-upload-form')[0].reset();
                                $('#upload-result').hide();
                                table.replaceData(); // Refresh table data
                            }, response.imported > 0 ? 2000 : 4000);
                    },
                    error: function(xhr) {
                        $('#upload-progress').hide();
                        $('#upload-csv-submit').prop('disabled', false);
                        
                        var errorMsg = xhr.responseJSON?.message || 'Upload failed. Please check your sheet format.';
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

            function openBulkActionsModal() {
                $('#bulk-selected-count').text(selectedTasks.length);
                $('#bulk-assignee-count').text(selectedTasks.length);
                $('#bulk-assignor-count').text(selectedTasks.length);
                $('#bulkActionsModal').modal('show');
            }

            $('.csv-export-action').on('click', function(e) {
                e.preventDefault();
                if (selectedTasks.length === 0) {
                    var alertHtml = `
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="mdi mdi-alert-circle me-2"></i><strong>Error!</strong> Please select at least one task to export.
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    `;
                    $('.task-card .card-body').prepend(alertHtml);
                    setTimeout(function() {
                        $('.alert-danger').fadeOut();
                    }, 4000);
                    return;
                }

                exportSelectedTasksCsv();
            });
            
            // Bulk Assign Assignee
            $('#bulk-assign-assignee-btn').on('click', function(e) {
                e.preventDefault();
                $('#bulkActionsModal').modal('hide');
                $('#bulkAssigneeModal').modal('show');
            });
            
            $('#confirm-bulk-assignee-btn').on('click', function() {
                console.log('🔍 Bulk Assignee Confirm clicked');
                console.log('Looking for checkboxes with class: .bulk-assignee-checkbox');
                console.log('Total checkboxes found:', $('.bulk-assignee-checkbox').length);
                console.log('Checked checkboxes:', $('.bulk-assignee-checkbox:checked').length);
                
                // Debug: Show all checkbox values
                $('.bulk-assignee-checkbox').each(function(i) {
                    console.log(`Checkbox ${i}: checked=${$(this).is(':checked')}, value="${$(this).val()}"`);
                });
                
                const selectedEmails = [];
                $('.bulk-assignee-checkbox:checked').each(function() {
                    const val = $(this).val();
                    console.log('✓ Checked box has value:', val);
                    if (val) {
                        selectedEmails.push(val);
                    }
                });
                
                console.log('✅ Collected emails array:', selectedEmails);
                
                if (selectedEmails.length === 0) {
                    alert('❌ No assignees selected!\n\n' +
                          'Checkboxes found: ' + $('.bulk-assignee-checkbox').length + '\n' +
                          'Checkboxes checked: ' + $('.bulk-assignee-checkbox:checked').length + '\n\n' +
                          'Please click the checkbox squares (☐) next to user names!');
                    return;
                }
                
                const assigneeEmails = selectedEmails.join(', ');
                console.log('✅ Final email string to send:', assigneeEmails);
                console.log('✅ Bulk assigning to tasks:', selectedTasks);
                
                if (selectedTasks.length === 0) {
                    alert('❌ No tasks selected!');
                    return;
                }
                
                console.log('📤 Calling bulkUpdate with:', {action: 'assign_assignee', assignee: assigneeEmails});
                bulkUpdate('assign_assignee', { assignee: assigneeEmails });
                $('#bulkAssigneeModal').modal('hide');
                
                // Clear selections
                $('.bulk-assignee-checkbox').prop('checked', false);
            });
            
            // Bulk Assign Assignor (Admin only)
            $('#bulk-assign-assignor-btn').on('click', function(e) {
                e.preventDefault();
                $('#bulkActionsModal').modal('hide');
                $('#bulkAssignorModal').modal('show');
            });
            
            $('#confirm-bulk-assignor-btn').on('click', function() {
                const assignorEmail = $('#bulk-assignor-select').val();
                
                if (!assignorEmail) {
                    alert('Please select an assignor');
                    return;
                }
                
                console.log('Bulk assigning assignor:', assignorEmail, 'to tasks:', selectedTasks);
                
                bulkUpdate('assign_assignor', { assignor: assignorEmail });
                $('#bulkAssignorModal').modal('hide');
            });

            function openDoneModalForSelectedTasks() {
                var ids = collectIncompleteTaskIdsFrom(selectedTasks);
                if (!ids.length) {
                    alert('Select at least one task that is not already Done.');
                    return false;
                }
                openDoneModalForTasks(ids);
                return true;
            }

            $('#bulk-done-btn').on('click', function(e) {
                e.preventDefault();
                if (openDoneModalForSelectedTasks()) {
                    $('#bulkActionsModal').modal('hide');
                }
            });

            $('#selected-mark-done-btn').on('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openDoneModalForSelectedTasks();
            });

            // Bulk Delete (no confirmation). Runs in small batches with a progress panel so the page stays usable.
            $('#bulk-delete-btn').on('click', function(e) {
                e.preventDefault();
                bulkDeleteInBackground();
            });

            function bulkDeleteInBackground() {
                if (window.__tasksBulkDeleting) {
                    alert('A bulk delete is already in progress. Please wait for it to finish.');
                    return;
                }
                var ids = (selectedTasks || []).slice();
                if (!ids.length) return;

                window.__tasksBulkDeleting = true;
                $('#bulkUpdateModal').modal('hide');
                $('#bulkActionsModal').modal('hide');

                // Clear the selection once (events muted) instead of letting every row fire the handler.
                window.__tasksBulkBusy = true;
                try { table.deselectRow(); } catch (e) { /* ignore */ }
                window.__tasksBulkBusy = false;
                if (typeof applyTaskSelectionState === 'function') applyTaskSelectionState();

                var total = ids.length;
                var done = 0;       // processed (deleted + skipped)
                var deleted = 0;
                var notes = [];
                var failed = false;
                var CHUNK = 25;

                $('#bulk-delete-progress').remove();
                var $panel = $(
                    '<div id="bulk-delete-progress" class="card shadow" style="position:fixed;right:20px;bottom:20px;width:340px;z-index:10050;">' +
                        '<div class="card-body py-3">' +
                            '<div class="d-flex align-items-center mb-2">' +
                                '<div class="spinner-border spinner-border-sm text-danger me-2" role="status" id="bdp-spinner"></div>' +
                                '<strong id="bdp-title">Deleting tasks…</strong>' +
                            '</div>' +
                            '<div class="progress mb-2" style="height:8px;"><div id="bdp-bar" class="progress-bar bg-danger" style="width:0%"></div></div>' +
                            '<div class="small text-muted" id="bdp-text">0 of ' + total + ' processed. You can keep working while this runs.</div>' +
                        '</div>' +
                    '</div>'
                ).appendTo('body');

                var beforeUnload = function (ev) { ev.preventDefault(); ev.returnValue = ''; return ''; };
                window.addEventListener('beforeunload', beforeUnload);

                function finish() {
                    window.removeEventListener('beforeunload', beforeUnload);
                    window.__tasksBulkDeleting = false;
                    $('#bdp-spinner').remove();
                    $('#bdp-bar').css('width', '100%').toggleClass('bg-danger', failed).toggleClass('bg-success', !failed);
                    $('#bdp-title').text(failed ? 'Delete stopped' : 'Delete complete');
                    var msg = deleted + ' task(s) deleted' + (notes.length ? ' — ' + notes.join('; ') : '') +
                        (failed ? '. ' + (total - done) + ' task(s) were not deleted.' : '.');
                    $('#bdp-text').text(msg);
                    if (typeof updateStatistics === 'function') updateStatistics();
                    if (typeof refreshTodayDeletedBadge === 'function') refreshTodayDeletedBadge();
                    setTimeout(function () { $panel.fadeOut(function () { $(this).remove(); }); }, failed ? 12000 : 6000);
                }

                function next() {
                    if (done >= total) { finish(); return; }
                    var chunk = ids.slice(done, done + CHUNK);
                    $.ajax({
                        url: '/tasks/bulk-update',
                        type: 'POST',
                        data: { _token: '{{ csrf_token() }}', action: 'delete', task_ids: chunk },
                        success: function (response) {
                            var removed = (response && response.deleted_ids) ? response.deleted_ids : chunk;
                            deleted += removed.length;
                            if (removed.length < chunk.length && response && response.message) {
                                var m = String(response.message).replace(/^\d+ task\(s\) deleted successfully!\s*/, '').replace(/^\(|\)$/g, '');
                                if (m && notes.indexOf(m) === -1) notes.push(m);
                            }
                            removeDeletedTaskRows(removed);
                            done += chunk.length;
                            var pct = Math.round(done / total * 100);
                            $('#bdp-bar').css('width', pct + '%');
                            $('#bdp-text').text(done + ' of ' + total + ' processed. You can keep working while this runs.');
                            setTimeout(next, 0);
                        },
                        error: function (xhr) {
                            var skippedOnly = xhr.status === 403 && xhr.responseJSON && xhr.responseJSON.message;
                            if (skippedOnly) {
                                // None of this batch belongs to the user: skip it and carry on with the rest.
                                var m2 = String(xhr.responseJSON.message);
                                if (notes.indexOf(m2) === -1) notes.push(m2);
                                done += chunk.length;
                                setTimeout(next, 0);
                                return;
                            }
                            failed = true;
                            var errMsg = (xhr.responseJSON && xhr.responseJSON.message) || xhr.statusText || 'Something went wrong';
                            notes.push(errMsg);
                            finish();
                        }
                    });
                }

                setTimeout(next, 0);
            }

            // Bulk Change Priority
            $('#bulk-priority-btn').on('click', function(e) {
                e.preventDefault();
                bulkActionType = 'priority';
                var html = `
                    <p class="mb-3"><strong>Select new priority for ${selectedTasks.length} task(s):</strong></p>
                    <div class="mb-3">
                        <label for="bulk-priority-select" class="form-label">Priority:</label>
                        <select class="form-select" id="bulk-priority-select">
                            <option value="low">Low</option>
                            <option value="normal" selected>Normal</option>
                            <option value="high">Urgent</option>
                        </select>
                    </div>
                `;
                showBulkUpdateForm('Change Priority', html);
            });

            // Bulk Change TID
            $('#bulk-tid-btn').on('click', function(e) {
                e.preventDefault();
                bulkActionType = 'tid';
                var html = `
                    <p class="mb-3"><strong>Set new TID date for ${selectedTasks.length} task(s):</strong></p>
                    <div class="mb-3">
                        <label for="bulk-tid-input" class="form-label">TID (Task Initiation Date):</label>
                        <input type="datetime-local" class="form-control" id="bulk-tid-input" required>
                    </div>
                `;
                showBulkUpdateForm('Change TID Date', html);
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

            // Bulk Change Status
            $('#bulk-status-btn').on('click', function(e) {
                e.preventDefault();
                bulkActionType = 'status';
                var statuses = ['Todo', 'Working', 'Done', 'Partial', 'Need Help', 'Need Approval', 'Dependent', 'Approved', 'Hold', 'Monitor', 'Rework', 'Not Possible'];
                var html = '<p class="mb-3"><strong>Change status for ' + selectedTasks.length + ' task(s):</strong></p>' +
                    '<div class="mb-3"><label for="bulk-status-select" class="form-label">Status:</label>' +
                    '<select class="form-select" id="bulk-status-select"><option value="">Please Select</option>' +
                    statuses.map(function (s) { return '<option value="' + s + '">' + s + '</option>'; }).join('') +
                    '</select><small class="text-muted d-none" id="bulk-status-hint">The next step asks for ATC and the completion details.</small></div>' +
                    '<div class="mb-3 d-none" id="bulk-status-assignee-wrap"><label for="bulk-status-assignee" class="form-label" id="bulk-status-assignee-label">Assignee</label>' +
                    '<select class="form-select" id="bulk-status-assignee">' + $('#add-assignee-status-assignee-id').html() + '</select></div>' +
                    '<div class="mb-0 d-none" id="bulk-status-reason-wrap"><label for="bulk-status-reason" class="form-label" id="bulk-status-reason-label">Reason</label>' +
                    '<textarea class="form-control" id="bulk-status-reason" rows="2"></textarea></div>';
                showBulkUpdateForm('Change Status', html);
                $('#bulk-status-assignee').val('');
            });

            $(document).on('change', '#bulk-status-select', function() {
                var status = $(this).val();
                var cfg = addAssigneeStatusConfig[status];
                var needsReason = status === 'Rework' || !!(cfg && cfg.requireTaskRequired);
                $('#bulk-status-hint').toggleClass('d-none', status !== 'Done' && status !== 'Partial');
                $('#bulk-status-assignee-wrap').toggleClass('d-none', !cfg);
                $('#bulk-status-assignee-label').text(cfg && cfg.requireAssignee ? 'Assignee to add *' : 'Assignee to add (optional)');
                $('#bulk-status-reason-wrap').toggleClass('d-none', !needsReason);
                $('#bulk-status-reason-label').text(status === 'Rework' ? 'Rework reason *' : 'Task Required *');
            });

            function submitBulkStatus() {
                var status = $('#bulk-status-select').val();
                if (!status) {
                    alert('Please select a status');
                    return;
                }
                if (status === 'Done' || status === 'Partial') {
                    var ids = collectIncompleteTaskIdsFrom(selectedTasks);
                    if (!ids.length) {
                        alert('Select at least one task that is not already Done.');
                        return;
                    }
                    $('#bulkUpdateModal').one('hidden.bs.modal', function () {
                        openDoneModalForTasks(ids, status === 'Partial' ? 'no' : null);
                    }).modal('hide');
                    return;
                }
                var cfg = addAssigneeStatusConfig[status];
                var data = { status: status };
                if (cfg && $('#bulk-status-assignee').val()) {
                    data.assignee_id = $('#bulk-status-assignee').val();
                }
                if (cfg && cfg.requireAssignee && !data.assignee_id) {
                    alert('Please select an assignee to add.');
                    return;
                }
                if (status === 'Rework' || (cfg && cfg.requireTaskRequired)) {
                    data.rework_reason = $('#bulk-status-reason').val().trim();
                    if (!data.rework_reason) {
                        alert(status === 'Rework' ? 'Please enter the rework reason.' : 'Please enter Task Required.');
                        return;
                    }
                }
                bulkUpdate('status', data, '{{ route('tasks.bulkStatus') }}');
            }

            // Bulk Duplicate
            $('#bulk-duplicate-btn').on('click', function(e) {
                e.preventDefault();
                bulkActionType = 'duplicate';
                var users = $('#add-assignee-status-assignee-id').html();
                var field = function (id, label, control) {
                    return '<div class="mb-2"><label for="' + id + '" class="form-label">' + label + '</label>' + control + '</div>';
                };
                var html = '<p class="mb-2"><strong>Duplicate ' + selectedTasks.length + ' task(s):</strong></p>' +
                    field('bulk-duplicate-assignee', 'Assignee', '<select class="form-select" id="bulk-duplicate-assignee">' + users + '</select>') +
                    (canDeleteAnyTask ? field('bulk-duplicate-assignor', 'Assignor', '<select class="form-select" id="bulk-duplicate-assignor">' + users + '</select>') : '') +
                    field('bulk-duplicate-group', 'Group', '<input type="text" class="form-control" id="bulk-duplicate-group" maxlength="255" placeholder="Same as original">') +
                    field('bulk-duplicate-suffix', 'Add to task name', '<input type="text" class="form-control" id="bulk-duplicate-suffix" maxlength="200" placeholder="Optional, e.g. (Copy)">');
                showBulkUpdateForm('Duplicate Tasks', html, 'Duplicate');
                $('#bulk-duplicate-assignee, #bulk-duplicate-assignor').val('').find('option[value=""]').text('Same as original');
            });

            // Show Bulk Update Form
            function showBulkUpdateForm(title, content, buttonLabel) {
                $('#confirm-bulk-update-btn').html('<i class="mdi mdi-check me-1"></i>' + (buttonLabel || 'Update'));
                $('#bulkActionsModal').modal('hide');
                $('#bulkUpdateModalTitle').text(title);
                $('#bulkUpdateModalBody').html(content);
                $('#bulkUpdateModal').modal('show');
            }

            // Confirm Bulk Update
            $('#confirm-bulk-update-btn').on('click', function() {
                var data = {};
                
                if (bulkActionType === 'duplicate') {
                    bulkUpdate('duplicate', {
                        assignee_id: $('#bulk-duplicate-assignee').val() || '',
                        assignor_id: $('#bulk-duplicate-assignor').val() || '',
                        group: $('#bulk-duplicate-group').val().trim(),
                        title_suffix: $('#bulk-duplicate-suffix').val().trim()
                    }, '{{ route('tasks.bulkDuplicate') }}');
                    return;
                }
                
                if (bulkActionType === 'status') {
                    submitBulkStatus();
                    return;
                }
                
                switch(bulkActionType) {
                    case 'priority':
                        data.priority = $('#bulk-priority-select').val();
                        break;
                    case 'tid':
                        data.tid = $('#bulk-tid-input').val();
                        if (!data.tid) {
                            alert('Please select a date and time');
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
                }
                
                bulkUpdate(bulkActionType, data);
            });

            // Bulk Update Function
            function bulkUpdate(action, data, url) {
                var $confirm = $('#confirm-bulk-update-btn').prop('disabled', true);
                $.ajax({
                    complete: function () { $confirm.prop('disabled', false); },
                    url: url || '/tasks/bulk-update',
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        action: action,
                        task_ids: selectedTasks,
                        ...data
                    },
                    success: function(response) {
                        $('#bulkUpdateModal').modal('hide');
                        $('#bulkActionsModal').modal('hide');
                        var deletedIds = action === 'delete' ? (selectedTasks || []).slice() : [];
                        table.deselectRow();
                        if (action === 'delete') {
                            removeDeletedTaskRows(deletedIds);
                        } else {
                            table.replaceData();
                        }
                        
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
                        const errorMsg = xhr.responseJSON?.message || xhr.statusText || 'Something went wrong';
                        console.error('❌ Bulk update failed:', xhr);
                        
                        // Show instant error notification
                        const errorHtml = `
                            <div class="alert alert-danger alert-dismissible position-fixed fade show" 
                                 style="top: 20px; left: 20px; right: 20px; z-index: 9999;" 
                                 role="alert">
                                <h5 class="alert-heading">
                                    <i class="mdi mdi-alert-circle me-2"></i>Bulk Update Failed
                                </h5>
                                <p><strong>Error:</strong> ${errorMsg}</p>
                                <p class="mb-0"><small>Status: ${xhr.status} - ${xhr.statusText}</small></p>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        `;
                        $('body').prepend(errorHtml);
                        
                        // Auto dismiss after 8 seconds
                        setTimeout(function() {
                            $('.alert-danger').fadeOut();
                        }, 8000);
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

            function syncViewTaskReworkButton(taskId, data) {
                var status = (data && data.status) ? String(data.status) : '';
                var aid = data && data.assignor_id != null ? parseInt(data.assignor_id, 10) : NaN;
                var canRework = isAdmin || canDeleteAnyTask || (!isNaN(aid) && aid === currentUserId);
                var disallowed = status === 'Rework' || status === 'Archived';
                var $btn = $('#view-task-rework-btn');
                $btn.data('task-id', taskId);
                if (canRework && !disallowed) {
                    $btn.show();
                } else {
                    $btn.hide();
                }
            }

            $('#viewTaskModal').on('hidden.bs.modal', function () {
                $('#view-task-rework-btn').hide().removeData('task-id');
            });

            $(document).on('click', '#view-task-rework-btn', function () {
                var tid = $(this).data('task-id');
                if (tid) {
                    openReworkModalForTask(tid);
                }
            });

            $('#statusChangeModal').on('hidden.bs.modal', function () {
                $('#status-change-reason').attr('placeholder', 'Why are you changing the status?');
            });

            // Expand Task Info (show full title and description)
            $(document).on('click', '.expand-task-info', function(e) {
                e.preventDefault();
                e.stopPropagation();
                
                var taskId = $(this).data('id');
                console.log('Expanding task:', taskId);
                
                $.ajax({
                    url: '/tasks/' + taskId,
                    type: 'GET',
                    success: function(response) {
                        console.log('Task data loaded:', response);
                        $('#task-info-title').text(response.title || 'No title');
                        $('#task-info-description').text(response.description || 'No description available.');
                        var infoReason = response.rework_reason != null ? String(response.rework_reason).trim() : '';
                        if (infoReason) {
                            $('#task-info-reason').text(infoReason);
                            $('#task-info-reason-wrap').show();
                        } else {
                            $('#task-info-reason').text('');
                            $('#task-info-reason-wrap').hide();
                        }
                        $('#taskInfoModal').modal('show');
                    },
                    error: function(xhr) {
                        console.error('Error loading task:', xhr);
                        alert('Failed to load task details');
                    }
                });
            });

            var firedChecklistQuestions = [];

            function setFiredChecklistClId(clId) {
                var value = String(clId || '').trim();
                $('#fired-checklist-cl-id').text(value || '—');
                if (value) {
                    $('#fired-checklist-copy-cl-id').removeClass('d-none').data('cl-id', value);
                } else {
                    $('#fired-checklist-copy-cl-id').addClass('d-none').data('cl-id', '');
                }
            }

            function savedChecklistChoice(raw) {
                if (raw == null) return null;
                if (typeof raw === 'boolean') {
                    return { yes: raw, actions: [], corrective: '' };
                }
                if (typeof raw === 'string') {
                    if (raw === 'yes' || raw === 'Yes') return { yes: true, actions: [], corrective: '' };
                    if (raw === 'no' || raw === 'No') return { yes: false, actions: [], corrective: '' };
                    return null;
                }
                if (typeof raw === 'object') {
                    var yes = raw.answer === true || raw.answer === 1 || raw.answer === '1' || raw.answer === 'yes' || raw.answer === 'Yes';
                    var no = raw.answer === false || raw.answer === 0 || raw.answer === '0' || raw.answer === 'no' || raw.answer === 'No';
                    if (!yes && !no) return null;
                    var actions = [];
                    if (Array.isArray(raw.actions)) {
                        raw.actions.forEach(function(a) {
                            var v = String(a || '').trim();
                            if (v) actions.push(v);
                        });
                    } else if (raw.action) {
                        var one = String(raw.action).trim();
                        if (one) actions.push(one);
                    }
                    return { yes: !!yes, actions: actions, corrective: String(raw.corrective_action || '').trim() };
                }
                return null;
            }

            function renderFiredChecklistQuestions(questions, options) {
                options = options || {};
                var $box = options.box || $('#fired-checklist-questions');
                var answers = options.answers || null;
                var readOnly = !!options.readOnly;
                var idPrefix = options.idPrefix || 'fired';
                var dis = readOnly ? ' disabled' : '';
                var lockStyle = readOnly ? ' style="opacity:1;accent-color:#198754;"' : '';
                $box.empty();
                if (!options.box) {
                    firedChecklistQuestions = questions || [];
                }
                var list = questions || [];
                if (!options.box) {
                    if (!list.length) {
                        $('#fired-checklist-empty').removeClass('d-none');
                        $('#fired-checklist-submit-btn').prop('disabled', true);
                        return;
                    }
                    $('#fired-checklist-empty').addClass('d-none');
                    $('#fired-checklist-submit-btn').prop('disabled', readOnly);
                }
                list.forEach(function(q, idx) {
                    var req = (!readOnly && q.required) ? ' <span class="text-danger">*</span>' : '';
                    var qid = doneEsc(q.id);
                    var savedRaw = answers ? answers[q.id] : null;
                    var html = '<div class="border rounded p-2 ' + (readOnly ? 'bg-white' : 'bg-light') + ' fired-cl-item" data-qid="' + qid + '" data-type="' + doneEsc(q.type) + '">';
                    html += '<div class="fw-semibold mb-2">' + (idx + 1) + '. ' + doneEsc(q.label) + req + '</div>';
                    if (q.type === 'checkbox') {
                        var choice = savedChecklistChoice(savedRaw);
                        var yesChecked = choice && choice.yes ? ' checked' : '';
                        var noChecked = choice && !choice.yes ? ' checked' : '';
                        var tick = function(on) {
                            return on ? ' <i class="mdi mdi-check-bold text-success" aria-hidden="true"></i>' : '';
                        };
                        html += '<div class="d-flex gap-3 mb-2">' +
                            '<div class="form-check"><input class="form-check-input fired-cl-yn" type="radio" name="' + idPrefix + '_cl_yn_' + qid + '" id="' + idPrefix + '_cl_yes_' + qid + '" value="yes" data-qid="' + qid + '"' + yesChecked + dis + lockStyle + '>' +
                            '<label class="form-check-label" for="' + idPrefix + '_cl_yes_' + qid + '">Yes' + tick(choice && choice.yes) + '</label></div>' +
                            '<div class="form-check"><input class="form-check-input fired-cl-yn" type="radio" name="' + idPrefix + '_cl_yn_' + qid + '" id="' + idPrefix + '_cl_no_' + qid + '" value="no" data-qid="' + qid + '"' + noChecked + dis + lockStyle + '>' +
                            '<label class="form-check-label" for="' + idPrefix + '_cl_no_' + qid + '">No' + tick(choice && !choice.yes) + '</label></div>' +
                            '</div>';
                        var showNo = choice && !choice.yes;
                        if (readOnly) {
                            if (showNo) {
                                html += '<div class="border-top pt-2 mt-1">';
                                var acts = choice.actions || [];
                                if (acts.length) {
                                    html += '<div class="small fw-semibold mb-1">Action</div>';
                                    acts.forEach(function(act) {
                                        html += '<div class="small mb-1"><i class="mdi mdi-checkbox-marked text-success me-1"></i>' + doneEsc(act) + '</div>';
                                    });
                                }
                                if (choice.corrective) {
                                    html += '<div class="small fw-semibold mb-1">Corrective action</div>';
                                    html += '<div class="small"><i class="mdi mdi-checkbox-marked text-success me-1"></i>' + doneEsc(choice.corrective) + '</div>';
                                }
                                html += '</div>';
                            }
                        } else {
                            html += '<div class="fired-cl-no-fields' + (showNo ? '' : ' d-none') + ' border-top pt-2 mt-1" data-qid="' + qid + '">' +
                                '<div class="small text-muted mb-2">If No — fill at least one of the fields below <span class="text-danger">*</span></div>' +
                                '<div class="mb-2">' +
                                '<div class="d-flex justify-content-between align-items-center mb-1">' +
                                '<label class="form-label small fw-semibold mb-0">Action</label>' +
                                '<button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 fired-cl-add-action" data-qid="' + qid + '" title="Add another action">+</button>' +
                                '</div>' +
                                '<div class="fired-cl-actions-list vstack gap-2" data-qid="' + qid + '">' +
                                '<div class="input-group input-group-sm fired-cl-action-row">' +
                                '<input type="text" class="form-control fired-cl-action" data-qid="' + qid + '" placeholder="Action">' +
                                '</div></div></div>' +
                                '<div class="mb-0"><label class="form-label small fw-semibold mb-1">Corrective action</label>' +
                                '<input type="text" class="form-control form-control-sm fired-cl-corrective" data-qid="' + qid + '" placeholder="Corrective action"></div>' +
                                '</div>';
                        }
                    } else {
                        var textVal = (savedRaw != null && typeof savedRaw !== 'object') ? doneEsc(savedRaw) : '';
                        html += '<input type="text" class="form-control form-control-sm fired-cl-text" data-qid="' + qid + '" placeholder="Enter answer" value="' + textVal + '"' + (readOnly ? ' readonly' : '') + '>';
                    }
                    html += '</div>';
                    $box.append(html);
                });
            }

            function collectFiredChecklistAnswers() {
                var answers = {};
                var missing = null;
                firedChecklistQuestions.forEach(function(q) {
                    if (q.type === 'checkbox') {
                        var yn = $('input.fired-cl-yn[name="fired_cl_yn_' + q.id + '"]:checked').val();
                        if (!yn) {
                            if (!missing) missing = 'Select Yes or No for: ' + q.label;
                            return;
                        }
                        var isYes = yn === 'yes';
                        var actions = [];
                        $('.fired-cl-action[data-qid="' + q.id + '"]').each(function() {
                            var v = ($(this).val() || '').trim();
                            if (v) actions.push(v);
                        });
                        var corrective = ($('.fired-cl-corrective[data-qid="' + q.id + '"]').val() || '').trim();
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
                        var val = ($('.fired-cl-text[data-qid="' + q.id + '"]').val() || '').trim();
                        if (q.required && !val && !missing) missing = 'Please complete required field: ' + q.label;
                        answers[q.id] = val;
                    }
                });
                return { answers: answers, missing: missing };
            }

            function applySavedChecklistReview(data, clIdHint) {
                var form = data.form || {};
                var clId = form.cl_id || (form.id ? ('CL-' + form.id) : (clIdHint || ''));
                setFiredChecklistClId(clId);
                if (data.task_title) {
                    $('#fired-checklist-task-title').text(data.task_title);
                }
                $('#fired-checklist-saved-note').removeClass('d-none');
                $('#fired-checklist-submit-btn').addClass('d-none').prop('disabled', true);
                renderFiredChecklistQuestions(form.questions ? form.questions.slice() : [], {
                    answers: data.answers || {},
                    readOnly: true
                });
            }

            async function openFiredChecklistModal(automateTaskId, taskTitle, clIdHint, taskId, taskStatus) {
                if (!automateTaskId && !taskId) return;
                var status = String(taskStatus || '');
                var isDoneTask = status === 'Done' || status === 'Archived';
                $('#viewTaskModal').modal('hide');
                $('#fired-checklist-automate-task-id').val(automateTaskId || '');
                $('#fired-checklist-task-title').text(taskTitle || (automateTaskId ? ('Task #' + automateTaskId) : 'Task'));
                setFiredChecklistClId(clIdHint || '');
                $('#fired-checklist-questions').empty();
                $('#fired-checklist-empty').addClass('d-none');
                $('#fired-checklist-error').addClass('d-none').text('');
                $('#fired-checklist-saved-note').addClass('d-none');
                $('#fired-checklist-submit-btn').removeClass('d-none').prop('disabled', true);
                $('#fired-checklist-loading').removeClass('d-none');
                $('#firedChecklistModal').modal('show');
                try {
                    if (isDoneTask && taskId) {
                        var reviewRes = await fetch('/tasks/' + taskId + '/done-checklist-review', {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin'
                        });
                        var review = await reviewRes.json().catch(function() { return {}; });
                        if (reviewRes.ok && review.has_checklist) {
                            $('#fired-checklist-loading').addClass('d-none');
                            applySavedChecklistReview(review, clIdHint);
                            if (!review.has_saved_answers) {
                                $('#fired-checklist-saved-note')
                                    .removeClass('alert-success').addClass('alert-warning')
                                    .html('<i class="mdi mdi-alert-outline me-1"></i>This task is Done, but no saved checklist ticks were found.');
                            } else {
                                $('#fired-checklist-saved-note')
                                    .removeClass('alert-warning').addClass('alert-success')
                                    .html('<i class="mdi mdi-checkbox-marked-circle-outline me-1"></i>These are the boxes ticked when the task was marked Done. They stay visible for the assignor.');
                            }
                            return;
                        }
                    }
                    if (!automateTaskId) {
                        $('#fired-checklist-loading').addClass('d-none');
                        $('#fired-checklist-error').removeClass('d-none').text('Failed to load checklist');
                        return;
                    }
                    var res = await fetch('/tasks/automated/' + automateTaskId + '/checklist', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });
                    var data = await res.json().catch(function() { return {}; });
                    $('#fired-checklist-loading').addClass('d-none');
                    if (!res.ok) {
                        $('#fired-checklist-error').removeClass('d-none').text(data.message || 'Failed to load checklist');
                        return;
                    }
                    if (data.task_title && !taskTitle) {
                        $('#fired-checklist-task-title').text(data.task_title);
                    }
                    var form = data.form;
                    var clId = form && (form.cl_id || form.id) ? (form.cl_id || ('CL-' + form.id)) : (clIdHint || '');
                    setFiredChecklistClId(clId);
                    renderFiredChecklistQuestions((form && form.questions) ? form.questions.slice() : []);
                } catch (err) {
                    $('#fired-checklist-loading').addClass('d-none');
                    $('#fired-checklist-error').removeClass('d-none').text('Failed to load checklist');
                }
            }

            function checklistViewCell(data, linkCellFn) {
                var canOpen = !!(data.checklist_auto_id || (data.automate_task_id && (data.has_checklist_form || data.cl_id || /^CL-\d+$/i.test(String(data.link7 || data.checklist_link || '')))));
                if (canOpen) {
                    var cl = data.cl_id ? String(data.cl_id) : '';
                    var isDoneTask = data.status === 'Done' || data.status === 'Archived';
                    var label = isDoneTask ? 'View checklist ticks' : 'Open checklist';
                    var color = isDoneTask ? '#198754' : '#c4a000';
                    return '<button type="button" class="btn btn-link p-0 task-cl-open" data-task-id="' + String(data.id || '').replace(/"/g, '&quot;') + '" data-task-status="' + String(data.status || '').replace(/"/g, '&quot;') + '" data-automate-task-id="' + String(data.checklist_auto_id || data.automate_task_id).replace(/"/g, '&quot;') + '" data-task-title="' + String(data.title || '').replace(/"/g, '&quot;') + '" data-cl-id="' + cl.replace(/"/g, '&quot;') + '" style="color:' + color + ';font-weight:600;">' +
                        '<i class="mdi ' + (isDoneTask ? 'mdi-checkbox-marked-circle-outline' : 'mdi-magnify') + '"></i> ' + label + (cl ? ' (' + cl + ')' : '') + '</button>';
                }
                var raw = String(data.checklist_link || data.link7 || '').trim();
                if (/^CL-\d+$/i.test(raw)) {
                    return '<span style="font-weight:600;color:#198754;">' + raw + '</span>';
                }
                return linkCellFn(raw);
            }

            $(document).on('click', '.task-cl-open', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openFiredChecklistModal($(this).data('automate-task-id'), $(this).data('task-title'), $(this).data('cl-id'), $(this).data('task-id'), $(this).data('task-status'));
            });

            // CL Report (green dot in the Report column): read-only view of all CL form data.
            async function openClReportModal(taskId, taskTitle, clIdHint) {
                if (!taskId) return;
                $('#viewTaskModal').modal('hide');
                $('#cl-report-task-title').text(taskTitle || ('Task #' + taskId));
                $('#cl-report-cl-id').text(clIdHint || '—');
                $('#cl-report-form-title').text('—');
                $('#cl-report-status').text('—');
                $('#cl-report-questions').empty();
                $('#cl-report-error').addClass('d-none').text('');
                $('#cl-report-note').addClass('d-none').text('');
                $('#cl-report-extra').addClass('d-none');
                $('#cl-report-text').text('');
                $('#cl-report-loading').removeClass('d-none');
                $('#clReportModal').modal('show');
                try {
                    var res = await fetch('/tasks/' + taskId + '/done-checklist-review', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });
                    var data = await res.json().catch(function() { return {}; });
                    $('#cl-report-loading').addClass('d-none');
                    if (!res.ok) {
                        $('#cl-report-error').removeClass('d-none').text(data.message || 'Failed to load CL report');
                        return;
                    }
                    var form = data.form || {};
                    if (!data.has_checklist) {
                        $('#cl-report-note').removeClass('d-none alert-success').addClass('alert-warning')
                            .text('No CL form is attached to this task.');
                        return;
                    }
                    $('#cl-report-cl-id').text(form.cl_id || clIdHint || '—');
                    $('#cl-report-form-title').text(form.title || '—');
                    $('#cl-report-status').text(data.status || '—');
                    renderFiredChecklistQuestions(form.questions ? form.questions.slice() : [], {
                        box: $('#cl-report-questions'),
                        answers: data.answers || {},
                        readOnly: true,
                        idPrefix: 'clrep'
                    });
                    if (data.has_saved_answers) {
                        $('#cl-report-note').removeClass('d-none alert-warning').addClass('alert-success')
                            .html('<i class="mdi mdi-checkbox-marked-circle-outline me-1"></i>Submitted CL form data.');
                    } else {
                        $('#cl-report-note').removeClass('d-none alert-success').addClass('alert-warning')
                            .html('<i class="mdi mdi-alert-outline me-1"></i>The CL form has not been submitted for this task yet.');
                    }
                    var row = (typeof table !== 'undefined' && table) ? (table.getRow(String(taskId)) || table.getRow(parseInt(taskId, 10))) : null;
                    var report = row ? String((row.getData() || {}).report || '').trim() : '';
                    if (report) {
                        $('#cl-report-text').text(report);
                        $('#cl-report-extra').removeClass('d-none');
                    }
                } catch (err) {
                    $('#cl-report-loading').addClass('d-none');
                    $('#cl-report-error').removeClass('d-none').text('Failed to load CL report');
                }
            }

            $(document).on('click', '.task-cl-report-open', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openClReportModal($(this).data('task-id'), $(this).data('task-title'), $(this).data('cl-id'));
            });

            $(document).on('click', '#fired-checklist-copy-cl-id', function(e) {
                e.preventDefault();
                var value = String($(this).data('cl-id') || $('#fired-checklist-cl-id').text() || '').trim();
                if (!value || value === '—') return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(value);
                }
            });

            $(document).on('change', '.fired-cl-yn', function() {
                var qid = $(this).data('qid');
                var $fields = $('.fired-cl-no-fields[data-qid="' + qid + '"]');
                if ($(this).val() === 'no') {
                    $fields.removeClass('d-none');
                } else {
                    $fields.addClass('d-none');
                }
            });

            $(document).on('click', '.fired-cl-add-action', function() {
                var qid = $(this).data('qid');
                var $list = $('.fired-cl-actions-list[data-qid="' + qid + '"]');
                $list.append(
                    '<div class="input-group input-group-sm fired-cl-action-row">' +
                    '<input type="text" class="form-control fired-cl-action" data-qid="' + qid + '" placeholder="Action">' +
                    '<button type="button" class="btn btn-outline-secondary fired-cl-remove-action" title="Remove">&times;</button>' +
                    '</div>'
                );
            });

            $(document).on('click', '.fired-cl-remove-action', function() {
                $(this).closest('.fired-cl-action-row').remove();
            });

            $('#fired-checklist-submit-btn').on('click', async function() {
                var automateTaskId = $('#fired-checklist-automate-task-id').val();
                if (!automateTaskId) return;
                var collected = collectFiredChecklistAnswers();
                if (collected.missing) {
                    $('#fired-checklist-error').removeClass('d-none').text(collected.missing);
                    return;
                }
                var $btn = $(this).prop('disabled', true);
                $('#fired-checklist-error').addClass('d-none').text('');
                try {
                    var res = await fetch('/tasks/automated/' + automateTaskId + '/checklist/submit', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ answers: collected.answers })
                    });
                    var data = await res.json().catch(function() { return {}; });
                    if (!res.ok) {
                        $('#fired-checklist-error').removeClass('d-none').text(data.message || 'Failed to submit checklist');
                        $btn.prop('disabled', false);
                        return;
                    }
                    $('#firedChecklistModal').modal('hide');
                    alert(data.message || 'Checklist submitted.');
                } catch (err) {
                    $('#fired-checklist-error').removeClass('d-none').text('Failed to submit checklist');
                    $btn.prop('disabled', false);
                }
            });

            // View Task - use row data from table first (has link1-9), else fetch from API
            $(document).on('click', '.view-task', function() {
                var taskId = $(this).data('id');
                var row = table.getRow(taskId);
                var data = row ? row.getData() : null;
                if (data) {
                    // Build modal from table row: L1/L2=link1/link2; link3-7=training,video,form_report,checklist
                    var l1Val = data.l1 || data.link1 || '';
                    var l2Val = data.l2 || data.link2 || '';
                    var training = data.training_link || data.link3 || '';
                    var video = data.video_link || data.link4 || '';
                    var formReport = data.form_report_link || data.link6 || '';
                    var checklist = data.checklist_link || data.link7 || '';
                    var escapeHtml = function(s) { return (s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); };
                    var linkCell = function(url, text) {
                        if (!url || !String(url).trim()) return '<span style="color: #adb5bd;">-</span>';
                        var u = String(url).trim();
                        var t = text || u;
                        return '<a href="' + escapeHtml(u) + '" target="_blank" style="color: #0d6efd;">' + escapeHtml(t) + '</a>';
                    };
                    var reasonRow = '';
                    var rr = data.rework_reason != null ? String(data.rework_reason).trim() : '';
                    if (rr) {
                        reasonRow = '<tr><th width="200" style="color: #6c757d; font-weight: 600; vertical-align: top;">Note / reason:</th><td style="white-space: pre-wrap; overflow-wrap: anywhere;">' + escapeHtml(rr) + '</td></tr>';
                    }
                    var completionReport = data.report != null ? String(data.report).trim() : '';
                    var completionRef = data.reference_link != null ? String(data.reference_link).trim() : '';
                    var completionReportRow = '';
                    if (completionReport) {
                        completionReportRow = '<tr><th width="200" style="color: #6c757d; font-weight: 600; vertical-align: top;">Completion report:</th><td style="white-space: pre-wrap; overflow-wrap: anywhere;">' + formatReportWithMissedMarker(completionReport) + '</td></tr>';
                    }
                    var completionRefRow = '';
                    if (completionRef) {
                        completionRefRow = '<tr><th width="200" style="color: #6c757d; font-weight: 600;">Reference link:</th><td>' + linkCell(completionRef, completionRef) + '</td></tr>';
                    }
                    var descText = data.description != null ? String(data.description).trim() : '';
                    var descRow = descText
                        ? '<tr><th width="200" style="color: #6c757d; font-weight: 600; vertical-align: top;">Description:</th><td style="white-space: pre-wrap; overflow-wrap: anywhere;">' + escapeHtml(descText) + '</td></tr>'
                        : '';
                    var html = '<div style="padding: 10px;">' +
                        '<table class="table table-borderless">' +
                        descRow +
                        taskCountRowsHtml(data) +
                        reasonRow +
                        completionReportRow +
                        completionRefRow +
                        '<tr><th width="200" style="color: #6c757d; font-weight: 600;">L1:</th><td>' + (l1Val ? linkCell(l1Val) : '<span style="color: #adb5bd;">-</span>') + '</td></tr>' +
                        '<tr><th style="color: #6c757d; font-weight: 600;">L2:</th><td>' + (l2Val ? linkCell(l2Val) : '<span style="color: #adb5bd;">-</span>') + '</td></tr>' +
                        '<tr><th style="color: #6c757d; font-weight: 600;">Training Link:</th><td>' + linkCell(training) + '</td></tr>' +
                        '<tr><th style="color: #6c757d; font-weight: 600;">Video Link:</th><td>' + linkCell(video) + '</td></tr>' +
                        '<tr><th style="color: #6c757d; font-weight: 600;">Form Report Link:</th><td>' + linkCell(formReport) + '</td></tr>' +
                        '<tr><th style="color: #6c757d; font-weight: 600;">Checklist Link:</th><td>' + checklistViewCell(data, function(url) { return linkCell(url); }) + '</td></tr>' +
                        taskScreenshotsViewHtml(data) +
                        '</table></div>';
                    syncViewTaskReworkButton(taskId, data);
                    $('#task-details').html(html);
                    $('#viewTaskModal').modal('show');
                } else {
                    $.ajax({
                        url: '/tasks/' + taskId,
                        type: 'GET',
                        success: function(response) {
                            var l1Val = response.l1 || response.link1 || '';
                            var l2Val = response.l2 || response.link2 || '';
                            var training = response.training_link || response.link3 || '';
                            var video = response.video_link || response.link4 || '';
                            var formReport = response.form_report_link || response.link6 || '';
                            var checklist = response.checklist_link || response.link7 || '';
                            var escapeHtml = function(s) { return (s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); };
                            var linkCell = function(url) {
                                if (!url || !String(url).trim()) return '<span style="color: #adb5bd;">-</span>';
                                var u = String(url).trim();
                                return '<a href="' + escapeHtml(u) + '" target="_blank" style="color: #0d6efd;">' + escapeHtml(u) + '</a>';
                            };
                            var reasonRowAjax = '';
                            var rrAjax = response.rework_reason != null ? String(response.rework_reason).trim() : '';
                            if (rrAjax) {
                                reasonRowAjax = '<tr><th width="200" style="color: #6c757d; font-weight: 600; vertical-align: top;">Note / reason:</th><td style="white-space: pre-wrap; overflow-wrap: anywhere;">' + escapeHtml(rrAjax) + '</td></tr>';
                            }
                            var completionReportAjax = response.report != null ? String(response.report).trim() : '';
                            var completionRefAjax = response.reference_link != null ? String(response.reference_link).trim() : '';
                            var completionReportRowAjax = '';
                            if (completionReportAjax) {
                                completionReportRowAjax = '<tr><th width="200" style="color: #6c757d; font-weight: 600; vertical-align: top;">Completion report:</th><td style="white-space: pre-wrap; overflow-wrap: anywhere;">' + formatReportWithMissedMarker(completionReportAjax) + '</td></tr>';
                            }
                            var completionRefRowAjax = '';
                            if (completionRefAjax) {
                                completionRefRowAjax = '<tr><th width="200" style="color: #6c757d; font-weight: 600;">Reference link:</th><td>' + linkCell(completionRefAjax) + '</td></tr>';
                            }
                            var descTextAjax = response.description != null ? String(response.description).trim() : '';
                            var descRowAjax = descTextAjax
                                ? '<tr><th width="200" style="color: #6c757d; font-weight: 600; vertical-align: top;">Description:</th><td style="white-space: pre-wrap; overflow-wrap: anywhere;">' + escapeHtml(descTextAjax) + '</td></tr>'
                                : '';
                            var html = '<div style="padding: 10px;">' +
                                '<table class="table table-borderless">' +
                                descRowAjax +
                                taskCountRowsHtml(response) +
                                reasonRowAjax +
                                completionReportRowAjax +
                                completionRefRowAjax +
                                '<tr><th width="200" style="color: #6c757d; font-weight: 600;">L1:</th><td>' + (l1Val ? linkCell(l1Val) : '<span style="color: #adb5bd;">-</span>') + '</td></tr>' +
                                '<tr><th style="color: #6c757d; font-weight: 600;">L2:</th><td>' + (l2Val ? linkCell(l2Val) : '<span style="color: #adb5bd;">-</span>') + '</td></tr>' +
                                '<tr><th style="color: #6c757d; font-weight: 600;">Training Link:</th><td>' + linkCell(training) + '</td></tr>' +
                                '<tr><th style="color: #6c757d; font-weight: 600;">Video Link:</th><td>' + linkCell(video) + '</td></tr>' +
                                '<tr><th style="color: #6c757d; font-weight: 600;">Form Report Link:</th><td>' + linkCell(formReport) + '</td></tr>' +
                                '<tr><th style="color: #6c757d; font-weight: 600;">Checklist Link:</th><td>' + checklistViewCell(response, function(url) { return linkCell(url); }) + '</td></tr>' +
                                taskScreenshotsViewHtml(response) +
                                '</table></div>';
                            syncViewTaskReworkButton(taskId, response);
                            $('#task-details').html(html);
                            $('#viewTaskModal').modal('show');
                        }
                    });
                }
            });

            // View Done Note — opens the read-only completion report modal.
            // Triggered by the eye icon rendered inside the DONE NOTE column.
            // Reads task data directly from the Tabulator row (already in
            // memory) to avoid a network roundtrip; falls back to the JSON
            // /tasks/{id} endpoint only when the row data isn't available
            // (e.g. after a filter that hides the row).
            $(document).on('click', '.view-done-note', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var taskId = $(this).data('id');
                var row = (typeof table !== 'undefined' && table) ? table.getRow(taskId) : null;
                var data = row ? row.getData() : null;
                if (data) {
                    renderDoneNoteModal(data);
                } else {
                    $.ajax({
                        url: '/tasks/' + taskId,
                        type: 'GET',
                        success: function(resp) { renderDoneNoteModal(resp || {}); },
                        error: function() { renderDoneNoteModal({}); }
                    });
                }
            });

            // Populate #doneNoteViewModal from a task payload and show it.
            // The status badge mirrors the palette used by the STATUS column
            // so a "Done" submission renders the same green pill the user
            // already recognises in the grid.
            function renderDoneNoteModal(d) {
                var escapeHtml = function(s) {
                    return String(s == null ? '' : s)
                        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                };

                var statusPalette = {
                    'Todo':          { bg: '#0dcaf0', text: '#000' },
                    'Working':       { bg: '#ffc107', text: '#000' },
                    'Archived':      { bg: '#6c757d', text: '#fff' },
                    'Done':          { bg: '#28a745', text: '#fff' },
                    'Partial':       { bg: '#f59e0b', text: '#000' },
                    'Need Help':     { bg: '#fd7e14', text: '#000' },
                    'Need Approval': { bg: '#6610f2', text: '#fff' },
                    'Dependent':     { bg: '#d63384', text: '#fff' },
                    'Approved':      { bg: '#20c997', text: '#000' },
                    'Hold':          { bg: '#495057', text: '#fff' },
                    'Monitor':       { bg: '#0f766e', text: '#fff' },
                    'Rework':        { bg: '#f5576c', text: '#fff' },
                    'Not Possible':  { bg: '#343a40', text: '#fff' }
                };
                var statusVal = d && d.status ? d.status : '-';
                var pal = statusPalette[statusVal] || { bg: '#6c757d', text: '#fff' };
                $('#done-note-status-cell').html(
                    '<span style="background: ' + pal.bg + '; color: ' + pal.text +
                    '; padding: 3px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; display: inline-block;">' +
                    escapeHtml(statusVal) + '</span>'
                );

                // Task title — strip the "[Auto: DD-MMM-YY]" suffix that
                // recurring automated tasks carry for consistency with how
                // the grid renders titles.
                var title = String(d && d.title || '')
                    .replace(/\s*\[Auto:\s*\d{1,2}-[A-Za-z]{3}-\d{2}\]\s*$/i, '');
                $('#done-note-task-title').text(title || '-');

                var counts = taskCounts(d);
                $('#done-note-open-count').html(formatTaskCount(counts.open));
                $('#done-note-close-count').html(formatTaskCount(counts.close));
                $('#done-note-count-diff').html(formatTaskCount(counts.diff, true));
                $('.done-note-count-row').toggle(counts.open !== null || counts.close !== null);

                // Assignee — name (designation) when available.
                var aName = (d && d.assignee_name) ? d.assignee_name : '';
                var aDesg = (d && d.assignee_designation) ? d.assignee_designation : '';
                if (aName) {
                    $('#done-note-assignee').text(aDesg ? (aName + ' (' + aDesg + ')') : aName);
                    $('#done-note-assignee-row').show();
                } else {
                    $('#done-note-assignee-row').hide();
                }

                // ATC — minutes the assignee said they actually spent.
                var atcRaw = d ? d.etc_done : null;
                var atcNum = (atcRaw === null || atcRaw === undefined || atcRaw === '')
                    ? NaN : Number(atcRaw);
                if (!isNaN(atcNum) && atcNum > 0) {
                    $('#done-note-atc').text(Math.round(atcNum) + ' min');
                    $('#done-note-atc-row').show();
                } else {
                    $('#done-note-atc-row').hide();
                }

                // completion_date is the completion time only once the task is Done.
                // Before that (e.g. Partial) it still holds the due date.
                var isDone = !!d && d.status === 'Done';
                var shownDate = formatDoneWhen(d ? (isDone ? d.completion_date : d.due_date) : '').split(',')[0];
                if (shownDate) {
                    $('#done-note-completion-label').text(isDone ? 'Completed at' : 'Due date');
                    $('#done-note-completion-at').text(shownDate);
                    $('#done-note-completion-row').show();
                } else {
                    $('#done-note-completion-row').hide();
                }

                // Report body (pre-wrap; escaped before injection, with an
                // auto-generated [MISSED] marker rendered in red).
                var report = (d && d.report != null) ? String(d.report).trim() : '';
                if (report) {
                    $('#done-note-report').html(formatDoneNoteReport(report));
                } else {
                    $('#done-note-report').html(
                        '<span style="color:#adb5bd; font-style: italic;">No report text submitted.</span>'
                    );
                }

                // Reference link — clickable when present.
                var refLink = (d && d.reference_link != null)
                    ? String(d.reference_link).trim() : '';
                if (refLink) {
                    $('#done-note-ref-link').attr('href', refLink).text(refLink);
                    $('#done-note-ref-wrap').show();
                } else {
                    $('#done-note-ref-wrap').hide();
                }

                var noteLinksHtml = submittedLinksRowsHtml(d);
                if (noteLinksHtml) {
                    $('#done-note-links').html(noteLinksHtml);
                    $('#done-note-links-wrap').show();
                } else {
                    $('#done-note-links').empty();
                    $('#done-note-links-wrap').hide();
                }

                $('#done-note-checklist').empty();
                $('#done-note-checklist-wrap').hide();
                var noteTaskId = d && d.id ? d.id : '';
                if (noteTaskId && (d.status === 'Done' || d.status === 'Archived' || (d.has_checklist_form && report && String(report).indexOf('Checklist Form #') === 0))) {
                    loadDoneNoteChecklist(noteTaskId);
                }

                $('#doneNoteViewModal').modal('show');
            }

            async function loadDoneNoteChecklist(taskId) {
                try {
                    var res = await fetch('/tasks/' + taskId + '/done-checklist-review', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });
                    var data = await res.json().catch(function() { return {}; });
                    if (!res.ok || !data.has_checklist || !data.form || !data.form.questions || !data.form.questions.length) {
                        return;
                    }
                    renderFiredChecklistQuestions(data.form.questions.slice(), {
                        box: $('#done-note-checklist'),
                        answers: data.answers || {},
                        readOnly: true,
                        idPrefix: 'done_note'
                    });
                    $('#done-note-checklist-wrap').show();
                } catch (err) {
                    $('#done-note-checklist-wrap').hide();
                }
            }

            // Edit Task — multiple selected rows open bulk actions; otherwise open the
            // shared Add/Edit side panel (offcanvas) instead of navigating to a separate page.
            $(document).on('click', '.edit-task', function() {
                var taskId = String($(this).data('id'));
                var selectedIdSet = new Set(selectedTasks.map(function(id) { return String(id); }));
                if (selectedTasks.length > 1 && selectedIdSet.has(taskId)) {
                    openBulkActionsModal();
                    return;
                }
                var row = table.getRow(taskId);
                openTaskPanel('edit', row ? row.getData() : { id: taskId });
            });

            // ============================================================
            // Shared Add / Edit Task side panel (offcanvas)
            // Replaces the old separate /tasks/create and /tasks/{id}/edit pages.
            // ============================================================
            var currentUserName = @json(Auth::user()->name ?? '');
            var taskFormOffcanvasEl = document.getElementById('taskFormOffcanvas');
            var taskFormOffcanvas = taskFormOffcanvasEl ? new bootstrap.Offcanvas(taskFormOffcanvasEl) : null;
            var tfSelect2Ready = false;

            function tfInitSelect2() {
                if (tfSelect2Ready) return;
                $('#tf_assignee_id').select2({
                    theme: 'bootstrap-5',
                    placeholder: 'Please Select',
                    allowClear: true,
                    closeOnSelect: false,
                    width: '100%',
                    dropdownParent: $('#taskFormOffcanvas')
                });
                $('#tf_assignor_id').select2({
                    theme: 'bootstrap-5',
                    placeholder: 'Please Select',
                    dropdownParent: $('#taskFormOffcanvas')
                });
                tfSelect2Ready = true;
            }

            function tfSetMoreFields(open) {
                if (open) {
                    $('#tf-more-fields').show();
                    $('#tf-toggle-more').html('<i class="mdi mdi-chevron-up" id="tf-toggle-icon"></i> Hide Fields');
                } else {
                    $('#tf-more-fields').hide();
                    $('#tf-toggle-more').html('<i class="mdi mdi-chevron-down" id="tf-toggle-icon"></i> More Fields');
                }
            }

            // Normalize "Y-m-d H:i:s" / ISO to the "Y-m-dTH:i" datetime-local input format.
            function tfToLocalDatetime(val) {
                if (!val) return '';
                var s = String(val).replace('T', ' ');
                var m = s.match(/^(\d{4})-(\d{2})-(\d{2})[ ](\d{2}):(\d{2})/);
                if (m) return m[1] + '-' + m[2] + '-' + m[3] + 'T' + m[4] + ':' + m[5];
                var m2 = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
                if (m2) return m2[1] + '-' + m2[2] + '-' + m2[3] + 'T00:00';
                return '';
            }

            function tfSetVal(id, val) {
                $('#' + id).val(val == null ? '' : val);
            }

            function tfNowLocal() {
                var d = new Date();
                var pad = function(n) { return (n < 10 ? '0' : '') + n; };
                return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
            }

            var tfNewScreenshots = [];
            var tfKeptScreenshots = [];
            var TF_SCREENSHOT_MAX = 12;
            var tfScreenshotUploadBase = @json(asset('uploads/tasks'));

            function tfScreenshotCount() {
                return tfKeptScreenshots.length + tfNewScreenshots.length;
            }

            function tfResetScreenshots() {
                tfNewScreenshots.forEach(function(item) {
                    if (item && item.url) {
                        try { URL.revokeObjectURL(item.url); } catch (e) {}
                    }
                });
                tfNewScreenshots = [];
                tfKeptScreenshots = [];
                $('#tf_screenshots').val('');
                tfRenderScreenshots();
            }

            function tfLoadExistingScreenshots(names) {
                tfResetScreenshots();
                tfKeptScreenshots = (names || []).slice();
                tfRenderScreenshots();
            }

            function tfAddScreenshotFile(file) {
                if (!file || !file.type || String(file.type).indexOf('image/') !== 0) return false;
                if (tfScreenshotCount() >= TF_SCREENSHOT_MAX) {
                    alert('You can attach up to ' + TF_SCREENSHOT_MAX + ' screenshots.');
                    return false;
                }
                tfNewScreenshots.push({
                    id: 'n' + Date.now() + Math.random(),
                    file: file,
                    url: URL.createObjectURL(file)
                });
                tfRenderScreenshots();
                return true;
            }

            function tfRenderScreenshots() {
                var $list = $('#tf_screenshot_list');
                if (!$list.length) return;
                $list.empty();
                tfKeptScreenshots.forEach(function(name, i) {
                    $list.append(tfScreenshotThumbHtml(tfScreenshotUploadBase + '/' + name, 'kept', i));
                });
                tfNewScreenshots.forEach(function(item, i) {
                    $list.append(tfScreenshotThumbHtml(item.url, 'new', i));
                });
                if (!tfScreenshotCount()) {
                    $list.append('<span class="text-muted" style="font-size:11px;"><i class="mdi mdi-image-off-outline"></i> No screenshots yet. Paste or choose files.</span>');
                }
            }

            function tfScreenshotThumbHtml(src, kind, index) {
                return '<div class="tf-ss-thumb" data-kind="' + kind + '" data-index="' + index + '">' +
                    '<a href="' + src + '" target="_blank" rel="noopener"><img src="' + src + '" alt="Screenshot"></a>' +
                    '<button type="button" class="tf-ss-remove" title="Remove">&times;</button>' +
                    '</div>';
            }

            function tfHandlePasteEvent(e) {
                var clipboard = e && e.clipboardData;
                if (!clipboard || !clipboard.items) return false;
                var added = false;
                for (var i = 0; i < clipboard.items.length; i++) {
                    if (clipboard.items[i].type && clipboard.items[i].type.indexOf('image/') === 0) {
                        var blob = clipboard.items[i].getAsFile();
                        if (!blob) continue;
                        var file = new File([blob], 'screenshot_' + Date.now() + '_' + i + '.png', { type: blob.type || 'image/png' });
                        if (tfAddScreenshotFile(file)) added = true;
                    }
                }
                if (added) {
                    e.preventDefault();
                    return true;
                }
                return false;
            }

            var TF_STATUS_COLORS = {
                'Todo': {bg: '#0dcaf0', text: '#000'},
                'Working': {bg: '#ffc107', text: '#000'},
                'Archived': {bg: '#6c757d', text: '#fff'},
                'Done': {bg: '#28a745', text: '#fff'},
                'Partial': {bg: '#f59e0b', text: '#000'},
                'Need Help': {bg: '#fd7e14', text: '#000'},
                'Need Approval': {bg: '#6610f2', text: '#fff'},
                'Dependent': {bg: '#d63384', text: '#fff'},
                'Approved': {bg: '#20c997', text: '#000'},
                'Hold': {bg: '#495057', text: '#fff'},
                'Monitor': {bg: '#0f766e', text: '#fff'},
                'Rework': {bg: '#f5576c', text: '#fff'},
                'Not Possible': {bg: '#343a40', text: '#fff'},
                'Missed': {bg: '#dc3545', text: '#fff'}
            };

            // Fill the panel's Status dropdown for a task (edit mode, allowed users only).
            function tfSetupStatus(mode, rowData) {
                var $wrap = $('#tf-status-wrap');
                var $sel = $('#tf_status');
                if (mode !== 'edit' || !rowData || !rowData.id) {
                    $wrap.hide();
                    return;
                }
                var canUpdateStatus = isAdmin
                    || parseInt(rowData.assignor_id, 10) === currentUserId
                    || currentUserIsAssigneeOnTask(rowData);
                if (!canUpdateStatus) {
                    $wrap.hide();
                    return;
                }
                var current = rowData.status || 'Todo';
                var list = ['Todo', 'Working', 'Done', 'Partial', 'Need Help', 'Need Approval', 'Dependent', 'Approved', 'Hold', 'Monitor', 'Rework', 'Not Possible'];
                // Archived / Missed are system statuses: show them as the current value only.
                if (current === 'Archived' || current === 'Missed') {
                    list.unshift(current);
                }
                $sel.empty();
                list.forEach(function(s) {
                    $sel.append($('<option/>').val(s).text(s));
                });
                tfApplyStatusToSelect(rowData.id, current);
                $wrap.show();
            }

            function tfApplyStatusToSelect(taskId, status) {
                var $sel = $('#tf_status');
                var c = TF_STATUS_COLORS[status] || {bg: '#6c757d', text: '#fff'};
                $sel.attr('data-task-id', taskId).data('task-id', taskId)
                    .attr('data-current-status', status).data('current-status', status)
                    .val(status)
                    .css({background: c.bg, color: c.text});
                var $when = $('#tf-done-when');
                if (status !== 'Done') {
                    $when.text('').hide();
                    return;
                }
                var row = (typeof table !== 'undefined' && table) ? (table.getRow(taskId) || table.getRow(parseInt(taskId, 10))) : null;
                var d = row ? row.getData() : null;
                var stamp = formatDoneWhen(d && doneWhenSource(d));
                if (!stamp) {
                    $when.text('').hide();
                    return;
                }
                $when.text(stamp).show();
            }

            // After a status change (table reloaded) keep an open panel's Status in step with the row.
            function tfSyncStatusFromTable() {
                var id = $('#tf_task_id').val();
                if (!id || !$('#tf-status-wrap').is(':visible') || typeof table === 'undefined' || !table) return;
                var row = table.getRow(id) || table.getRow(parseInt(id, 10));
                var d = row ? row.getData() : null;
                if (d && d.status) {
                    tfApplyStatusToSelect(id, d.status);
                }
            }

            function openTaskPanel(mode, rowData) {
                tfInitSelect2();
                rowData = rowData || {};
                $('#task-form-alert').empty();
                tfResetScreenshots();

                // Permissions (mirror the actions-column logic).
                var assignorId = parseInt(rowData.assignor_id, 10);
                var isOwner = canDeleteAnyTask || (!isNaN(assignorId) && assignorId === currentUserId);
                var isAssigneeOnly = (mode === 'edit') && !isOwner;
                var lock = (mode === 'edit') && !isOwner; // assignee-only: lock everything except links

                if (mode === 'add') {
                    $('#task-form-title').text('Add Task');
                    $('#task-form-title-icon').attr('class', 'mdi mdi-plus-circle me-1');
                    $('#tf-submit-label').text('Create Task');
                    $('#tf_method').val('');
                    $('#tf_task_id').val('');
                    $('#task-form-delete-wrap').hide();
                    $('#task-form-convert-wrap').hide();
                    $('#task-form-assignee-note').hide();

                    tfSetVal('tf_group', '');
                    tfSetVal('tf_title', '');
                    tfSetVal('tf_description', '');
                    $('#tf_assignee_id').val(null).trigger('change');
                    $('#tf_split_tasks').prop('checked', false);
                    tfSetVal('tf_etc_minutes', 10);
                    $('#tf_is_corrective_action').prop('checked', false);
                    $('#tf_priority').val('normal');
                    if (!$('#tf_assignor_id option[value="' + currentUserId + '"]').length) {
                        $('#tf_assignor_id').append(new Option(currentUserName, String(currentUserId), false, false));
                    }
                    $('#tf_assignor_id').val(String(currentUserId)).trigger('change');
                    tfSetVal('tf_tid', tfNowLocal());
                    ['tf_l1','tf_l2','tf_training_link','tf_video_link','tf_form_report_link','tf_checklist_link'].forEach(function(id){ tfSetVal(id, ''); });
                    tfResetScreenshots();
                    tfSetMoreFields(false);
                } else {
                    var id = rowData.id;
                    $('#task-form-title').text(isAssigneeOnly ? 'Add Reference Links' : 'Edit Task');
                    $('#task-form-title-icon').attr('class', (isAssigneeOnly ? 'mdi mdi-link-variant-plus' : 'mdi mdi-pencil') + ' me-1');
                    $('#tf-submit-label').text(isAssigneeOnly ? 'Save Links' : 'Update Task');
                    $('#tf_method').val('PUT');
                    $('#tf_task_id').val(id);

                    tfSetVal('tf_group', rowData.group);
                    tfSetVal('tf_title', rowData.title);
                    tfSetVal('tf_description', rowData.description);
                    if (rowData.description === undefined && id) {
                        // Grid row did not carry the description — load it from the task.
                        $.get('/tasks/' + id).done(function(resp) {
                            if (String($('#tf_task_id').val()) === String(id) && resp) {
                                tfSetVal('tf_description', resp.description);
                            }
                        });
                    }
                    var assigneeIds = [];
                    if (rowData.assignee_ids && rowData.assignee_ids.length) {
                        assigneeIds = rowData.assignee_ids.map(function(id) { return String(id); });
                    } else if (rowData.assignee_id) {
                        assigneeIds = [String(rowData.assignee_id)];
                    }
                    $('#tf_assignee_id').val(assigneeIds.length ? assigneeIds : null).trigger('change');
                    $('#tf_split_tasks').prop('checked', rowData.split_tasks === true || rowData.split_tasks === 1 || rowData.split_tasks === '1');
                    tfSetVal('tf_etc_minutes', rowData.eta_time || rowData.etc_minutes || 10);
                    $('#tf_is_corrective_action').prop('checked', !!(rowData.is_corrective_action === true || rowData.is_corrective_action === 1 || rowData.is_corrective_action === '1'));
                    $('#tf_priority').val(rowData.priority || 'normal');
                    if (rowData.assignor_id && !$('#tf_assignor_id option[value="' + rowData.assignor_id + '"]').length) {
                        $('#tf_assignor_id').append(new Option(rowData.assignor_name || String(rowData.assignor_id), String(rowData.assignor_id), false, false));
                    }
                    $('#tf_assignor_id').val(rowData.assignor_id ? String(rowData.assignor_id) : '').trigger('change');
                    tfSetVal('tf_tid', tfToLocalDatetime(rowData.start_date || rowData.tid));
                    tfSetVal('tf_l1', rowData.link1);
                    tfSetVal('tf_l2', rowData.link2);
                    tfSetVal('tf_training_link', rowData.link3);
                    tfSetVal('tf_video_link', rowData.link4);
                    tfSetVal('tf_form_report_link', rowData.link6);
                    tfSetVal('tf_checklist_link', rowData.link7);

                    tfLoadExistingScreenshots(taskScreenshotNames(rowData));

                    if (canConvertTaskToAutomated(rowData)) {
                        $('#tf-convert-btn').data('id', id).attr('data-id', id);
                        $('#task-form-convert-wrap').show();
                    } else {
                        $('#task-form-convert-wrap').hide();
                    }

                    if (userCanDeleteTaskRow(rowData)) {
                        $('#tf-delete-btn').data('id', id).attr('data-id', id);
                        $('#task-form-delete-wrap').show();
                    } else {
                        $('#task-form-delete-wrap').hide();
                    }

                    $('#task-form-assignee-note').toggle(isAssigneeOnly);
                    tfSetMoreFields(isAssigneeOnly);
                }

                tfSetupStatus(mode, rowData);

                // Lock non-link fields for assignee-only edit; unlock otherwise.
                $('.tf-lockable').prop('disabled', lock);
                $('#tf_assignee_id').prop('disabled', lock).trigger('change.select2');
                // Assignor: editable when editing as owner; on add only the president may choose.
                $('#tf_assignor_id').prop('disabled', lock).trigger('change.select2');
                var lockAssignorOnAdd = (mode === 'add') && !canChangeTaskAssignorOnAdd;
                $('#tf_assignor_id').next('.select2-container').css('pointer-events', lockAssignorOnAdd ? 'none' : '').css('opacity', lockAssignorOnAdd ? '0.65' : '');
                $('#tf-split-wrap').toggle(!lock);
                $('.tf-image-wrap').toggle(!lock); // assignees can't change the image

                if (taskFormOffcanvas) taskFormOffcanvas.show();
            }

            $('#tf-toggle-more').on('click', function() {
                tfSetMoreFields($('#tf-more-fields').is(':hidden'));
            });

            $('#tf_screenshots').on('change', function() {
                var files = this.files || [];
                for (var i = 0; i < files.length; i++) {
                    tfAddScreenshotFile(files[i]);
                }
                this.value = '';
            });

            $('#tf_screenshot_list').on('click', '.tf-ss-remove', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var $thumb = $(this).closest('.tf-ss-thumb');
                var kind = $thumb.data('kind');
                var index = parseInt($thumb.data('index'), 10);
                if (kind === 'kept') {
                    tfKeptScreenshots.splice(index, 1);
                } else if (kind === 'new' && tfNewScreenshots[index]) {
                    if (tfNewScreenshots[index].url) {
                        try { URL.revokeObjectURL(tfNewScreenshots[index].url); } catch (err) {}
                    }
                    tfNewScreenshots.splice(index, 1);
                }
                tfRenderScreenshots();
            });

            $('#tf_screenshot_paste').on('click', function() {
                this.focus();
            });

            $('#tf_screenshot_paste').on('paste', function(e) {
                var ev = e.originalEvent || e;
                if (tfHandlePasteEvent(ev)) {
                    var box = this;
                    setTimeout(function() {
                        box.innerHTML = 'Click here, then <strong>Ctrl+V</strong> / <strong>Cmd+V</strong> to paste. You can add multiple screenshots.';
                    }, 0);
                }
            });

            $(document).on('paste.tfScreenshots', function(e) {
                if (!$('#taskFormOffcanvas').hasClass('show')) return;
                var t = e.target;
                if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA')) return;
                if (t && t.id === 'tf_screenshot_paste') return;
                tfHandlePasteEvent(e.originalEvent || e);
            });

            // Submit (Add or Edit) via AJAX so the task list stays in place.
            $('#task-form').on('submit', function(e) {
                e.preventDefault();
                var taskId = $('#tf_task_id').val();
                var isEdit = $('#tf_method').val() === 'PUT';
                var url = isEdit ? ('/tasks/' + taskId) : '{{ route('tasks.store') }}';
                var fieldsLocked = $('#tf_assignee_id').prop('disabled');
                if (!fieldsLocked) {
                    var selectedAssignees = $('#tf_assignee_id').val() || [];
                    if (!Array.isArray(selectedAssignees)) {
                        selectedAssignees = selectedAssignees ? [selectedAssignees] : [];
                    }
                    selectedAssignees = selectedAssignees.filter(Boolean);
                    if (!selectedAssignees.length) {
                        alert('Please select an assignee.');
                        $('#tf_assignee_id').select2('open');
                        return;
                    }
                    if ($('#tf_split_tasks').is(':checked') && selectedAssignees.length < 2) {
                        alert('Select at least two assignees to split this task.');
                        $('#tf_assignee_id').select2('open');
                        return;
                    }
                    if (!$('#tf_assignor_id').val()) {
                        alert('Please select an assignor.');
                        tfSetMoreFields(true);
                        if ($('#tf_assignor_id').hasClass('tf-select2') || $('#tf_assignor_id').hasClass('select2-hidden-accessible')) {
                            $('#tf_assignor_id').select2('open');
                        } else {
                            $('#tf_assignor_id').trigger('focus');
                        }
                        return;
                    }
                }

                var formData = new FormData(this);
                if (!isEdit) formData.delete('_method');
                formData.delete('image');
                formData.delete('screenshots[]');
                formData.delete('screenshots');
                formData.append('existing_screenshots_sent', '1');
                tfKeptScreenshots.forEach(function(name) {
                    formData.append('existing_screenshots[]', name);
                });
                tfNewScreenshots.forEach(function(item) {
                    if (item && item.file) formData.append('screenshots[]', item.file, item.file.name || 'screenshot.png');
                });

                var $btn = $('#tf-submit-btn');
                var prevHtml = $btn.html();
                $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin me-1"></i> Saving...');

                $.ajax({
                    url: url,
                    type: 'POST', // real verb; _method=PUT spoofs the update route on edit
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    success: function(resp) {
                        if (taskFormOffcanvas) taskFormOffcanvas.hide();
                        table.replaceData();
                        var msg = (resp && resp.message) ? resp.message : (isEdit ? 'Task updated successfully!' : 'Task created successfully!');
                        var alertHtml = '<div class="alert alert-success alert-dismissible fade show" role="alert">' +
                            '<i class="mdi mdi-check-circle me-2"></i>' + msg +
                            '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
                        $('.task-card .card-body').prepend(alertHtml);
                        setTimeout(function() { $('.task-card .card-body .alert').fadeOut(function() { $(this).remove(); }); }, 3500);
                        $btn.prop('disabled', false).html(prevHtml);
                    },
                    error: function(xhr) {
                        var msg = 'Failed to save task.';
                        if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                            msg = Object.values(xhr.responseJSON.errors).map(function(a){ return a.join(' '); }).join(' ');
                        } else if (xhr.responseJSON && xhr.responseJSON.message) {
                            msg = xhr.responseJSON.message;
                        }
                        $('#task-form-alert').html('<div class="alert alert-danger py-2 px-2" style="font-size:12px;"><i class="mdi mdi-alert-circle me-1"></i>' + msg + '</div>');
                        $btn.prop('disabled', false).html(prevHtml);
                    }
                });
            });

            // Delete from within the panel (owners/admins only — button is hidden otherwise).
            $('#tf-delete-btn').on('click', function() {
                var taskId = $(this).data('id');
                var rowData = null;
                try { rowData = table.getRow(taskId) ? table.getRow(taskId).getData() : null; } catch (e) { rowData = null; }
                if (rowData && !userCanDeleteTaskRow(rowData)) {
                    alert('Corrective action tasks can only be deleted by the assignee or president@5core.com.');
                    return;
                }
                if (!confirm('Delete this task? This action cannot be undone.')) return;
                var $btn = $(this);
                $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin me-1"></i> Deleting...');
                $.ajax({
                    url: '/tasks/' + taskId,
                    type: 'DELETE',
                    data: { _token: '{{ csrf_token() }}' },
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    success: function(resp) {
                        if (taskFormOffcanvas) taskFormOffcanvas.hide();
                        removeDeletedTaskRows([taskId]);
                        var msg = (resp && resp.message) ? resp.message : 'Task deleted successfully!';
                        var alertHtml = '<div class="alert alert-success alert-dismissible fade show" role="alert">' +
                            '<i class="mdi mdi-check-circle me-2"></i>' + msg +
                            '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
                        $('.task-card .card-body').prepend(alertHtml);
                        setTimeout(function() { $('.task-card .card-body .alert').fadeOut(function() { $(this).remove(); }); }, 3500);
                        $btn.prop('disabled', false).html('<i class="mdi mdi-delete me-1"></i> Delete Task');
                    },
                    error: function(xhr) {
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to delete task. You may not have permission.';
                        alert('Error: ' + msg);
                        $btn.prop('disabled', false).html('<i class="mdi mdi-delete me-1"></i> Delete Task');
                    }
                });
            });

            // Open the shared panel in Add mode.
            $(document).on('click', '.tf-add-task-btn', function() {
                openTaskPanel('add', {});
            });

            // Task chat: open the window synchronously so the browser does not block it as a popup.
            window.openTaskChat = function(taskId) {
                var chatWin = window.open('about:blank', 'task-chat-' + taskId);
                $.ajax({
                    url: '/tasks/' + taskId + '/chat',
                    type: 'POST',
                    data: { _token: '{{ csrf_token() }}' },
                    success: function(response) {
                        var url = response.url || ('/chat?channel=' + response.channel_id);
                        if (chatWin && !chatWin.closed) {
                            chatWin.location.href = url;
                        } else {
                            window.location.href = url;
                        }
                    },
                    error: function(xhr) {
                        if (chatWin && !chatWin.closed) {
                            chatWin.close();
                        }
                        alert((xhr.responseJSON && xhr.responseJSON.message) || 'Could not open the task chat.');
                    }
                });
            };

            // ACTION column delete: single row, or all selected if this row is among a multi-selection.
            $(document).on('click', '.delete-task', function(e) {
                e.preventDefault();
                e.stopPropagation();

                var taskId = String($(this).data('id'));
                var rowData = null;
                try { rowData = table.getRow(taskId) ? table.getRow(taskId).getData() : null; } catch (e) { rowData = null; }
                if (rowData && !userCanDeleteTaskRow(rowData) && !(selectedTasks.length > 1)) {
                    alert('Corrective action tasks can only be deleted by the assignee or president@5core.com.');
                    return;
                }
                var selectedIdSet = new Set((selectedTasks || []).map(function(sid) { return String(sid); }));
                var deleteMany = selectedTasks.length > 1 && selectedIdSet.has(taskId);

                if (deleteMany) {
                    if (!confirm('Delete ' + selectedTasks.length + ' selected task(s)? This cannot be undone.')) {
                        return;
                    }
                    bulkUpdate('delete', {});
                    return;
                }

                var isMissedArchived = !!(rowData && rowData.missed_archived);
                if (!confirm(isMissedArchived ? 'Delete this missed task from the list?' : 'Delete this task? This cannot be undone.')) {
                    return;
                }

                var deleteUrl = isMissedArchived
                    ? '/tasks/missed/' + Math.abs(parseInt(taskId, 10))
                    : '/tasks/' + taskId;

                $.ajax({
                    url: deleteUrl,
                    type: 'DELETE',
                    data: { _token: '{{ csrf_token() }}' },
                    success: function(response) {
                        removeDeletedTaskRows([taskId]);
                        var alertHtml = `
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="mdi mdi-check-circle me-2"></i>${response.message || 'Task deleted successfully!'}
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        `;
                        $('.task-card .card-body').prepend(alertHtml);
                        setTimeout(function() {
                            $('.alert').fadeOut(function() { $(this).remove(); });
                        }, 3000);
                    },
                    error: function(xhr) {
                        console.error('Delete failed:', xhr.responseJSON);
                        var errorMsg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to delete task. You may not have permission.';
                        alert('Error: ' + errorMsg);
                    }
                });
            });

            // Convert a normal task to an automated (recurring) task
            var caScheduleType = 'daily';

            function caSetSchedule(type) {
                caScheduleType = type;
                $('#convertAutomatedModal .ca-freq-btn').removeClass('active')
                    .filter('[data-schedule="' + type + '"]').addClass('active');
                $('#ca-weekly-options').toggleClass('d-none', type !== 'weekly');
                $('#ca-monthly-options').toggleClass('d-none', type !== 'monthly');
                $('#ca-time-wrap').toggleClass('d-none', type === 'daily');
                $('#ca-freq-label').text(type === 'daily' ? 'Every day' : (type === 'weekly' ? 'Every week' : 'Every month'));
                if (type === 'weekly' && $('#convertAutomatedModal .ca-day-btn.active').length === 0) {
                    $('#convertAutomatedModal .ca-day-btn[data-day="Mon"]').addClass('active');
                }
            }

            // Edit Task panel: close it, then open the same convert popup.
            $('#tf-convert-btn').on('click', function(e) {
                e.preventDefault();
                var taskId = String($(this).data('id'));
                if (!taskId) return;
                if (taskFormOffcanvas) taskFormOffcanvas.hide();
                openConvertAutomatedModal(taskId);
            });

            $(document).on('click', '.convert-to-automated', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openConvertAutomatedModal(String($(this).data('id')));
            });

            function openConvertAutomatedModal(taskId) {
                var row = null;
                try { row = table.getRow(taskId); } catch (err) { row = null; }
                var data = row ? row.getData() : null;
                if (data && !canConvertTaskToAutomated(data)) {
                    alert('You cannot convert this task to an automated task.');
                    return;
                }
                $('#ca-task-id').val(taskId);
                $('#ca-task-title').text(data && data.title ? data.title : 'Task #' + taskId);
                $('#ca-error').addClass('d-none').text('');
                $('#convertAutomatedModal .ca-day-btn').removeClass('active');
                $('#convertAutomatedModal .ca-date-btn').removeClass('active');
                $('#ca-schedule-time').val('12:00');
                caSetSchedule('daily');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('convertAutomatedModal')).show();
            }

            $(document).on('click', '#convertAutomatedModal .ca-freq-btn', function() {
                caSetSchedule(String($(this).data('schedule')));
            });
            $(document).on('click', '#convertAutomatedModal .ca-day-btn, #convertAutomatedModal .ca-date-btn', function() {
                $(this).toggleClass('active');
            });

            $('#ca-confirm-btn').on('click', function() {
                var $btn = $(this);
                var taskId = $('#ca-task-id').val();
                var days = '';
                if (caScheduleType === 'weekly') {
                    days = $('#convertAutomatedModal .ca-day-btn.active').map(function() { return $(this).data('day'); }).get().join(',');
                    if (!days) {
                        $('#ca-error').removeClass('d-none').text('Select at least one weekday.');
                        return;
                    }
                } else if (caScheduleType === 'monthly') {
                    days = $('#convertAutomatedModal .ca-date-btn.active').map(function() { return $(this).data('date'); }).get().join(',');
                    if (!days) {
                        $('#ca-error').removeClass('d-none').text('Select at least one date of the month.');
                        return;
                    }
                }
                var scheduleTime = $('#ca-schedule-time').val();
                if (caScheduleType !== 'daily' && !scheduleTime) {
                    $('#ca-error').removeClass('d-none').text('Please choose a time.');
                    return;
                }
                $('#ca-error').addClass('d-none').text('');
                $btn.prop('disabled', true);

                $.ajax({
                    url: '/tasks/' + encodeURIComponent(taskId) + '/convert-to-automated',
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        schedule_type: caScheduleType,
                        schedule_days: days,
                        schedule_time: caScheduleType === 'daily' ? '' : scheduleTime
                    },
                    success: function(response) {
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('convertAutomatedModal')).hide();
                        var row = null;
                        try { row = table.getRow(taskId); } catch (err) { row = null; }
                        if (row && response && response.task) {
                            var $rowEl = $(row.getElement());
                            $rowEl.find('.convert-to-automated').remove();
                            row.update(response.task);
                            row.reformat();
                        }
                        var alertHtml = `
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="mdi mdi-check-circle me-2"></i>${escapeHtml((response && response.message) || 'Task converted to an automated task.')}
                                <a href="{{ route('tasks.automated') }}" class="ms-2 alert-link">View automated tasks</a>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        `;
                        $('.task-card .card-body').prepend(alertHtml);
                        setTimeout(function() {
                            $('.alert').fadeOut(function() { $(this).remove(); });
                        }, 6000);
                    },
                    error: function(xhr) {
                        var msg = (xhr.responseJSON && (xhr.responseJSON.message || (xhr.responseJSON.errors && Object.values(xhr.responseJSON.errors)[0][0]))) || 'Failed to convert task. You may not have permission.';
                        $('#ca-error').removeClass('d-none').text(msg);
                    },
                    complete: function() {
                        $btn.prop('disabled', false);
                    }
                });
            });

            // Subtasks management
            var subtaskUsersLoaded = false;

            function populateSubtaskAssigneeDropdown() {
                if (subtaskUsersLoaded) return;
                $.ajax({
                    url: '{{ route("tasks.usersList") }}',
                    type: 'GET',
                    success: function(response) {
                        var $select = $('#subtask-assignee').empty().append('<option value="">Unassigned</option>');
                        (response || []).forEach(function(u) {
                            $select.append('<option value="' + escapeHtml(String(u.id)) + '">' + escapeHtml(u.name) + '</option>');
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
                    var statusBadge = '<span class="badge rounded-pill" style="background:#6c757d; font-size:10px;">' + escapeHtml(s.status || 'Todo') + '</span>';
                    var title = escapeHtml(s.title || 'Untitled');
                    var assignee = escapeHtml(s.assign_to || 'Unassigned');
                    $list.append(
                        '<div class="list-group-item d-flex justify-content-between align-items-center py-2">' +
                        '<div class="small"><strong>#' + escapeHtml(String(s.id)) + '</strong> ' + title + '</div>' +
                        '<div class="d-flex align-items-center gap-2">' +
                        '<span class="text-muted small">' + assignee + '</span>' + statusBadge +
                        '</div></div>'
                    );
                });
            }

            function loadSubtasks(parentId) {
                $('#subtasks-list').html('<div class="list-group-item text-muted small py-2"><i class="mdi mdi-loading mdi-spin me-1"></i>Loading…</div>');
                $.ajax({
                    url: '/tasks/' + parentId + '/subtasks',
                    type: 'GET',
                    success: function(response) {
                        renderSubtasksList(response);
                    },
                    error: function() {
                        $('#subtasks-list').html('<div class="list-group-item text-danger small py-2">Failed to load subtasks.</div>');
                    }
                });
            }

            // ACTION column link button: show every link on the task in a read-only modal
            $(document).on('click', '.view-task-links', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var taskId = String($(this).data('id'));
                var row = table.getRow(taskId);
                var d = row ? row.getData() : null;
                var title = String((d && d.title) || ('Task #' + taskId));
                $('#task-links-title').text(title);
                var rowsHtml = submittedLinksRowsHtml(d);
                $('#task-links-list').html(rowsHtml || '<div class="text-muted fst-italic">No links submitted on this task.</div>');
                var ref = (d && d.reference_link != null) ? String(d.reference_link).trim() : '';
                if (ref) {
                    $('#task-links-ref').attr('href', ref).text(ref);
                    $('#task-links-ref-wrap').removeClass('d-none');
                } else {
                    $('#task-links-ref-wrap').addClass('d-none');
                }
                $('#taskLinksModal').modal('show');
            });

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
                $('#subtask-tid').val('');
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
                    etc_minutes: $('#subtask-etc').val(),
                    tid: $('#subtask-tid').val()
                };
                $('#subtask-add-btn').prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin me-1"></i>Adding…');
                $.ajax({
                    url: '/tasks/' + parentId + '/subtasks',
                    type: 'POST',
                    data: payload,
                    success: function(response) {
                        $('#subtask-add-btn').prop('disabled', false).html('<i class="mdi mdi-plus me-1"></i>Add Subtask');
                        if (response.success) {
                            $('#subtask-title').val('');
                            $('#subtask-description').val('');
                            $('#subtask-tid').val('');
                            $('#subtask-error').addClass('d-none').text('');
                            loadSubtasks(parentId);
                            table.replaceData();
                        } else {
                            $('#subtask-error').removeClass('d-none').text(response.error || 'Failed to add subtask.');
                        }
                    },
                    error: function(xhr) {
                        $('#subtask-add-btn').prop('disabled', false).html('<i class="mdi mdi-plus me-1"></i>Add Subtask');
                        var msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Failed to add subtask.';
                        $('#subtask-error').removeClass('d-none').text(msg);
                    }
                });
            });

            // Handle Status Change
            var currentTaskId = null;
            var previousStatus = null;
            var newStatusValue = null;
            var doneChecklistMode = false;
            var doneChecklistQuestions = [];
            var doneTargetTaskIds = [];
            var statusChangeSelectedSnapshot = [];

            function doneEsc(t) {
                return String(t == null ? '' : t)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            // Labelled list of the links already stored on a task (L1, L2, Training, ...).
            // Returns HTML rows (escaped); empty string when the task has no links.
            function submittedLinksRowsHtml(d) {
                if (!d) return '';
                var slots = [
                    ['L1', d.link1 || d.l1],
                    ['L2', d.link2 || d.l2],
                    ['Training', d.link3 || d.training_link],
                    ['Video', d.link4 || d.video_link],
                    ['Form', d.link5 || d.form_link],
                    ['Report', d.link6 || d.form_report_link],
                    ['Checklist', d.link7 || d.checklist_link],
                    ['PL', d.link8 || d.pl],
                    ['Process', d.link9 || d.process]
                ];
                var html = '';
                slots.forEach(function(s) {
                    var v = s[1] == null ? '' : String(s[1]).trim();
                    if (!v) return;
                    // link8 also carries internal job markers such as "lmp-missing-daily"; those are not links.
                    if (s[0] === 'PL' && /^[a-z0-9]+([-_][a-z0-9]+)+$/i.test(v)) return;
                    var safe = doneEsc(v);
                    var shown = /^https?:\/\//i.test(v)
                        ? '<a href="' + safe + '" target="_blank" rel="noopener" style="word-break:break-all;">' + safe + '</a>'
                        : '<span style="word-break:break-all;">' + safe + '</span>';
                    html += '<div class="d-flex gap-2 mb-1"><span class="text-muted fw-semibold" style="min-width:70px;">' + doneEsc(s[0]) + ':</span><span>' + shown + '</span></div>';
                });
                return html;
            }

            function resetDoneModalUi() {
                doneChecklistMode = false;
                doneChecklistQuestions = [];
                doneTargetTaskIds = [];
                $('#done-checklist-pane').addClass('d-none');
                $('#done-report-pane').addClass('d-none');
                $('#done-checklist-questions').empty();
                $('#done-checklist-form-meta').text('—');
                $('#done-modal-loading').addClass('d-none');
                $('#task-done-report').val('');
                $('#task-done-reference-link').val('');
                $('#task-done-remarks').val('');
                $('#task-done-atc').val('');
                $('#done-modal-errors').addClass('d-none').text('');
                $('#done-bulk-hint').addClass('d-none').text('');
                $('#done-modal-title-text').text('Mark Task as Done');
                $('#confirm-done-btn-label').text('Submit & mark Done');
                $('#task-done-report').removeClass('is-invalid');
                $('#task-done-report-feedback').addClass('d-none');
                $('#task-done-atc').removeClass('is-invalid');
                $('#task-done-atc-feedback').addClass('d-none');
                resetDoneFully();
            }

            function resetDoneFully() {
                $('input[name="task-done-fully"]').prop('checked', false);
                $('#task-done-partial-reason, #task-done-partial-steps').val('').removeClass('is-invalid');
                $('#done-partial-fields').addClass('d-none');
                $('#doneModal').removeClass('is-partial');
            }

            function syncDoneFully() {
                var partial = $('input[name="task-done-fully"]:checked').val() === 'no';
                $('#done-partial-fields').toggleClass('d-none', !partial);
                $('#doneModal').toggleClass('is-partial', partial);
                var n = (doneTargetTaskIds || []).length;
                var status = partial ? 'Partial' : 'Done';
                $('#confirm-done-btn-label').text('Submit & mark ' + (n > 1 ? n + ' ' : '') + status);
            }

            $(document).on('change', 'input[name="task-done-fully"]', syncDoneFully);

            function taskRowDataById(id) {
                try {
                    var row = table.getRow(id);
                    return row ? row.getData() : null;
                } catch (e) {
                    return null;
                }
            }

            function isTaskAlreadyDone(id) {
                var d = taskRowDataById(id);
                return !!(d && (d.status === 'Done' || d.status === 'Archived'));
            }

            function collectIncompleteTaskIdsFrom(pool, clickedId) {
                var ids = [];
                var seen = {};
                (pool || []).forEach(function(id) {
                    var sid = String(id);
                    if (!sid || seen[sid] || isTaskAlreadyDone(sid)) {
                        return;
                    }
                    seen[sid] = true;
                    ids.push(sid);
                });
                var clicked = clickedId != null ? String(clickedId) : '';
                if (clicked && !seen[clicked] && !isTaskAlreadyDone(clicked)) {
                    ids.unshift(clicked);
                }
                return ids;
            }

            function collectDoneTargetTaskIds(clickedId, snapshotIds) {
                var clicked = String(clickedId);
                var pool = (snapshotIds && snapshotIds.length) ? snapshotIds : (selectedTasks || []);
                var set = new Set(pool.map(function(id) { return String(id); }));
                if (pool.length > 1 && set.has(clicked)) {
                    var ids = collectIncompleteTaskIdsFrom(pool, clicked);
                    return ids.length ? ids : [clicked];
                }
                return [clicked];
            }

            function pickDoneModalPrimaryTaskId(ids) {
                for (var i = 0; i < ids.length; i++) {
                    var d = taskRowDataById(ids[i]);
                    if (d && d.has_checklist_form) {
                        return ids[i];
                    }
                }
                return ids[0];
            }

            function applyDoneModalChrome(ids) {
                var n = ids.length;
                if (n > 1) {
                    $('#done-modal-title-text').text('Mark ' + n + ' Tasks as Done');
                    $('#confirm-done-btn-label').text('Submit & mark ' + n + ' Done');
                    var hint = 'ATC and notes will be applied to all ' + n + ' selected tasks.';
                    var autoKeys = [];
                    var hasForm = false;
                    var hasNone = false;
                    ids.forEach(function(id) {
                        var d = taskRowDataById(id);
                        if (d && d.has_checklist_form) {
                            hasForm = true;
                            autoKeys.push(String(d.checklist_auto_id || d.automate_task_id || id));
                        } else {
                            hasNone = true;
                        }
                    });
                    var uniqueForms = Array.from(new Set(autoKeys));
                    if (uniqueForms.length > 1) {
                        hint += ' Selected tasks use different checklists — fill the form shown; others that need a different checklist will be skipped.';
                    } else if (hasForm && hasNone) {
                        hint += ' Some selected tasks have a checklist. Fill it if shown; tasks that need a different checklist may be skipped.';
                    }
                    $('#done-bulk-hint').removeClass('d-none').text(hint);
                } else {
                    $('#done-modal-title-text').text('Mark Task as Done');
                    $('#confirm-done-btn-label').text('Submit & mark Done');
                    $('#done-bulk-hint').addClass('d-none').text('');
                }
            }

            function renderDoneChecklistQuestions(questions) {
                var $box = $('#done-checklist-questions');
                $box.empty();
                (questions || []).forEach(function(q, idx) {
                    var req = q.required ? ' <span class="text-danger">*</span>' : '';
                    var qid = doneEsc(q.id);
                    var html = '<div class="border rounded p-2 bg-light done-cl-item" data-qid="' + qid + '" data-type="' + doneEsc(q.type) + '">';
                    html += '<div class="fw-semibold mb-2">' + (idx + 1) + '. ' + doneEsc(q.label) + req + '</div>';
                    if (q.type === 'checkbox') {
                        html += '<div class="dm-seg dm-seg-sm">' +
                            '<input class="done-cl-yn" type="radio" name="done_cl_yn_' + qid + '" id="done_cl_yes_' + qid + '" value="yes" data-qid="' + qid + '">' +
                            '<label class="dm-yes" for="done_cl_yes_' + qid + '">Yes</label>' +
                            '<input class="done-cl-yn" type="radio" name="done_cl_yn_' + qid + '" id="done_cl_no_' + qid + '" value="no" data-qid="' + qid + '">' +
                            '<label class="dm-no" for="done_cl_no_' + qid + '">No</label>' +
                            '</div>';
                        html += '<div class="done-cl-no-fields d-none border-top pt-2 mt-1" data-qid="' + qid + '">' +
                            '<div class="small text-muted mb-2">If No — fill at least one field <span class="text-danger">*</span></div>' +
                            '<div class="mb-2">' +
                            '<div class="d-flex justify-content-between align-items-center mb-1">' +
                            '<label class="form-label small fw-semibold mb-0">Action</label>' +
                            '<button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 done-cl-add-action" data-qid="' + qid + '" title="Add another action">+</button>' +
                            '</div>' +
                            '<div class="done-cl-actions-list vstack gap-2" data-qid="' + qid + '">' +
                            '<div class="input-group input-group-sm done-cl-action-row">' +
                            '<input type="text" class="form-control done-cl-action" data-qid="' + qid + '" placeholder="Action">' +
                            '</div></div></div>' +
                            '<div class="mb-0"><label class="form-label small fw-semibold mb-1">Corrective action</label>' +
                            '<input type="text" class="form-control form-control-sm done-cl-corrective" data-qid="' + qid + '" placeholder="Corrective action"></div>' +
                            '</div>';
                    } else {
                        html += '<input type="text" class="form-control form-control-sm done-cl-text" data-qid="' + qid + '" placeholder="Enter answer">';
                    }
                    html += '</div>';
                    $box.append(html);
                });
            }

            function collectDoneChecklistAnswers() {
                var answers = {};
                var missing = null;
                doneChecklistQuestions.forEach(function(q) {
                    if (q.type === 'checkbox') {
                        var yn = $('input.done-cl-yn[name="done_cl_yn_' + q.id + '"]:checked').val();
                        if (!yn) {
                            if (!missing) missing = 'Select Yes or No for: ' + q.label;
                            return;
                        }
                        var isYes = yn === 'yes';
                        var actions = [];
                        $('.done-cl-action[data-qid="' + q.id + '"]').each(function() {
                            var v = ($(this).val() || '').trim();
                            if (v) actions.push(v);
                        });
                        var corrective = ($('.done-cl-corrective[data-qid="' + q.id + '"]').val() || '').trim();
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
                        var val = ($('.done-cl-text[data-qid="' + q.id + '"]').val() || '').trim();
                        if (q.required && !val && !missing) missing = 'Please complete required field: ' + q.label;
                        answers[q.id] = val;
                    }
                });
                return { answers: answers, missing: missing };
            }

            async function openDoneModalForTasks(taskIds, presetFully) {
                var ids = (taskIds || []).map(function(id) { return String(id); }).filter(Boolean);
                if (!ids.length) {
                    alert('Select at least one task that is not already Done.');
                    return;
                }
                doneTargetTaskIds = ids;
                currentTaskId = pickDoneModalPrimaryTaskId(ids);
                doneChecklistMode = false;
                doneChecklistQuestions = [];
                $('#done-checklist-pane').addClass('d-none');
                $('#done-report-pane').addClass('d-none');
                $('#done-checklist-questions').empty();
                $('#done-checklist-form-meta').text('—');
                $('#task-done-report').val('');
                $('#task-done-reference-link').val('');
                $('#task-done-remarks').val('');
                $('#task-done-atc').val('');
                $('#done-modal-errors').addClass('d-none').text('');
                $('#task-done-report').removeClass('is-invalid');
                $('#task-done-report-feedback').addClass('d-none');
                $('#task-done-atc').removeClass('is-invalid');
                $('#task-done-atc-feedback').addClass('d-none');
                applyDoneModalChrome(ids);
                resetDoneFully();
                if (presetFully === 'no') {
                    $('#task-done-fully-no').prop('checked', true);
                    syncDoneFully();
                }
                $('#done-modal-loading').removeClass('d-none');
                $('#doneModal').modal('show');
                try {
                    var res = await fetch('/tasks/' + currentTaskId + '/done-checklist', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });
                    var data = await res.json().catch(function() { return {}; });
                    $('#done-modal-loading').addClass('d-none');
                    if (!res.ok) {
                        doneChecklistMode = false;
                        $('#done-checklist-pane').addClass('d-none');
                        $('#done-report-pane').addClass('d-none');
                        return;
                    }
                    if (data.has_checklist && data.form && data.form.questions && data.form.questions.length) {
                        doneChecklistMode = true;
                        doneChecklistQuestions = data.form.questions.slice();
                        $('#done-checklist-pane').removeClass('d-none');
                        $('#done-report-pane').addClass('d-none');
                        $('#done-checklist-form-meta').text(
                            'CL ID: ' + (data.form.cl_id || (data.form.id ? ('CL-' + data.form.id) : '—')) +
                            (data.form.title ? ' · ' + data.form.title : '') +
                            (data.automate_task_id ? ' · Automated task #' + data.automate_task_id : '')
                        );
                        renderDoneChecklistQuestions(doneChecklistQuestions);
                    } else {
                        doneChecklistMode = false;
                        $('#done-checklist-pane').addClass('d-none');
                        $('#done-report-pane').addClass('d-none');
                    }
                } catch (e) {
                    $('#done-modal-loading').addClass('d-none');
                    doneChecklistMode = false;
                    $('#done-checklist-pane').addClass('d-none');
                    $('#done-report-pane').addClass('d-none');
                }
            }

            async function openDoneModalForTask(taskId) {
                return openDoneModalForTasks(collectDoneTargetTaskIds(taskId));
            }

            function openReworkModalForTask(taskId) {
                var row = table.getRow(taskId);
                var rowData = row ? row.getData() : null;
                currentTaskId = taskId;
                newStatusValue = 'Rework';
                previousStatus = rowData && rowData.status ? rowData.status : 'Todo';
                $('#new-status-label').text('Rework');
                $('#status-change-reason').attr('placeholder', 'What should the assignee change or redo?');
                $('#viewTaskModal').modal('hide');
                $('#statusChangeModal').modal('show');
            }

            $(document).on('click', '.open-rework-from-actions', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var tid = $(this).data('id');
                if (tid) {
                    openReworkModalForTask(tid);
                }
            });

            $(document).on('change', '.done-cl-yn', function() {
                var qid = $(this).data('qid');
                var isNo = $(this).val() === 'no' && $(this).is(':checked');
                var $fields = $('.done-cl-no-fields[data-qid="' + qid + '"]');
                if (isNo) $fields.removeClass('d-none');
                else $fields.addClass('d-none');
            });

            $(document).on('click', '.done-cl-add-action', function(e) {
                e.preventDefault();
                var qid = $(this).data('qid');
                var $list = $('.done-cl-actions-list[data-qid="' + qid + '"]');
                $list.append(
                    '<div class="input-group input-group-sm done-cl-action-row">' +
                    '<input type="text" class="form-control done-cl-action" data-qid="' + doneEsc(qid) + '" placeholder="Action">' +
                    '<button type="button" class="btn btn-outline-danger done-cl-remove-action" title="Remove">&times;</button>' +
                    '</div>'
                );
                $list.find('.done-cl-action').last().focus();
            });

            $(document).on('click', '.done-cl-remove-action', function(e) {
                e.preventDefault();
                var $list = $(this).closest('.done-cl-actions-list');
                $(this).closest('.done-cl-action-row').remove();
                if (!$list.find('.done-cl-action-row').length) {
                    $list.append(
                        '<div class="input-group input-group-sm done-cl-action-row">' +
                        '<input type="text" class="form-control done-cl-action" data-qid="' + doneEsc($list.data('qid')) + '" placeholder="Action">' +
                        '</div>'
                    );
                }
            });
            
            var statusLabels = {
                'Todo': 'Todo',
                'Working': 'Working',
                'Archived': 'Archived',
                'Done': 'Done',
                'Partial': 'Partial',
                'Need Help': 'Need Help',
                'Need Approval': 'Need Approval',
                'Dependent': 'Dependent',
                'Approved': 'Approved',
                'Hold': 'Hold',
                'Monitor': 'Monitor',
                'Rework': 'Rework',
                'Not Possible': 'Not Possible'
            };
            
            var addAssigneeStatusConfig = {
                'Dependent': {
                    title: 'Mark as Dependent',
                    help: 'Choose an assignee to add to this task, then set status to Dependent.',
                    headerBg: 'linear-gradient(135deg, #d63384 0%, #ab296a 100%)',
                    btnBg: '#d63384',
                    requireAssignee: true,
                    requireTaskRequired: true
                },
                'Need Help': {
                    title: 'Mark as Need Help',
                    help: 'Optionally add an assignee who can help, then set status to Need Help.',
                    headerBg: 'linear-gradient(135deg, #fd7e14 0%, #e8590c 100%)',
                    btnBg: '#fd7e14',
                    requireAssignee: false,
                    requireTaskRequired: false
                },
                'Need Approval': {
                    title: 'Mark as Need Approval',
                    help: 'Optionally add an assignee for approval, then set status to Need Approval.',
                    headerBg: 'linear-gradient(135deg, #6610f2 0%, #520dc2 100%)',
                    btnBg: '#6610f2',
                    requireAssignee: false,
                    requireTaskRequired: false
                }
            };

            $(document).on('mousedown', '.status-select', function() {
                statusChangeSelectedSnapshot = (selectedTasks || []).slice();
            });

            $(document).on('change', '.status-select', function() {
                var select = $(this);
                newStatusValue = select.val();
                currentTaskId = select.data('task-id');
                previousStatus = select.data('current-status');

                // Status picked from the Edit Task side panel: close the panel first when a modal is
                // needed (Done / Rework / Dependent / Need Help / Need Approval), so the offcanvas
                // focus trap does not block typing in that modal.
                if (select.is('#tf_status') && taskFormOffcanvas
                    && (newStatusValue === 'Done' || newStatusValue === 'Partial' || newStatusValue === 'Rework' || addAssigneeStatusConfig[newStatusValue])) {
                    taskFormOffcanvas.hide();
                }
                
                if (newStatusValue === 'Done' || (newStatusValue === 'Partial' && previousStatus !== 'Done' && previousStatus !== 'Archived')) {
                    openDoneModalForTasks(collectDoneTargetTaskIds(currentTaskId, statusChangeSelectedSnapshot), newStatusValue === 'Partial' ? 'no' : null);
                    select.val(previousStatus);
                    statusChangeSelectedSnapshot = [];
                } else if (addAssigneeStatusConfig[newStatusValue]) {
                    // Dependent / Need Help / Need Approval — offer add-assignee modal
                    openAddAssigneeStatusModal(currentTaskId, newStatusValue);
                    select.val(previousStatus);
                } else if (newStatusValue === 'Rework') {
                    // Rework specifically requires a reason
                    openReworkModalForTask(currentTaskId);
                    select.val(previousStatus);
                } else {
                    // All other statuses: apply immediately — no reason prompt
                    updateTaskStatus(currentTaskId, newStatusValue);
                }
            });

            function openAddAssigneeStatusModal(taskId, status) {
                var cfg = addAssigneeStatusConfig[status];
                if (!cfg) return;

                currentTaskId = taskId;
                newStatusValue = status;
                var row = (typeof table !== 'undefined' && table) ? table.getRow(taskId) : null;
                var rowData = row ? row.getData() : null;
                previousStatus = rowData && rowData.status ? rowData.status : 'Todo';

                $('#add-assignee-status-title').text(cfg.title);
                $('#add-assignee-status-help').text(cfg.help);
                $('#add-assignee-status-label').text(status);
                $('#add-assignee-status-header').css('background', cfg.headerBg);
                $('#confirm-add-assignee-status-btn').css({ background: cfg.btnBg, borderColor: cfg.btnBg });
                $('#add-assignee-required-mark').toggle(!!cfg.requireAssignee);
                $('#add-assignee-task-required-wrap').toggle(!!cfg.requireTaskRequired);
                $('#add-assignee-status-assignee-id').val('');
                $('#add-assignee-status-reason').val('');
                $('#addAssigneeStatusModal').modal('show');
                setTimeout(function() { $('#add-assignee-status-assignee-id').focus(); }, 300);
            }

            // Keep old name as alias (any leftover callers)
            function openDependentStatusModal(taskId) {
                openAddAssigneeStatusModal(taskId, 'Dependent');
            }

            $('#addAssigneeStatusModal').on('hidden.bs.modal', function () {
                $('#add-assignee-status-assignee-id').val('');
                $('#add-assignee-status-reason').val('');
            });

            $('#confirm-add-assignee-status-btn').on('click', function() {
                var status = newStatusValue;
                var cfg = addAssigneeStatusConfig[status] || {};
                var assigneeId = $('#add-assignee-status-assignee-id').val();
                var reason = $('#add-assignee-status-reason').val().trim();

                if (cfg.requireAssignee && !assigneeId) {
                    alert('Please select an assignee to add.');
                    $('#add-assignee-status-assignee-id').focus();
                    return;
                }
                if (cfg.requireTaskRequired && !reason) {
                    alert('Please enter Task Required.');
                    $('#add-assignee-status-reason').focus();
                    return;
                }

                updateTaskStatus(currentTaskId, status, null, reason || null, assigneeId || null);
                $('#addAssigneeStatusModal').modal('hide');
                $('#add-assignee-status-assignee-id').val('');
                $('#add-assignee-status-reason').val('');
            });

            // Confirm Done — checklist (if linked) or normal report + ATC
            $('#confirm-done-btn').on('click', function() {
                $('#done-modal-errors').addClass('d-none').text('');
                $('#task-done-report').removeClass('is-invalid');
                $('#task-done-report-feedback').addClass('d-none');
                $('#task-done-atc').removeClass('is-invalid');
                $('#task-done-atc-feedback').addClass('d-none');

                var payload = {
                    _token: '{{ csrf_token() }}',
                    reference_link: $('#task-done-reference-link').val().trim() || '',
                    remarks: $('#task-done-remarks').val().trim(),
                    atc: null
                };

                if (doneChecklistMode) {
                    var collected = collectDoneChecklistAnswers();
                    if (collected.missing) {
                        $('#done-modal-errors').removeClass('d-none').text(collected.missing);
                        return;
                    }
                    payload.checklist_answers = collected.answers;
                }
                // No checklist → no report required; ATC + optional reference link only

                $('#task-done-partial-reason, #task-done-partial-steps').removeClass('is-invalid');
                var fully = $('input[name="task-done-fully"]:checked').val();
                if (!fully) {
                    $('#done-modal-errors').removeClass('d-none').text('Select Yes or No for: Was it completed fully?');
                    return;
                }
                payload.completed_fully = fully;
                if (fully === 'no') {
                    var partialReason = $('#task-done-partial-reason').val().trim();
                    var partialSteps = $('#task-done-partial-steps').val().trim();
                    if (!partialReason) $('#task-done-partial-reason').addClass('is-invalid');
                    if (!partialSteps) $('#task-done-partial-steps').addClass('is-invalid');
                    if (!partialReason || !partialSteps) {
                        $('#done-modal-errors').removeClass('d-none').text('Please enter both Reason and Steps Taken To Resolve.');
                        return;
                    }
                    payload.partial_reason = partialReason;
                    payload.partial_steps = partialSteps;
                }

                var atcRaw = $('#task-done-atc').val();
                var atcNum = parseInt(atcRaw, 10);
                if (!atcRaw || isNaN(atcNum) || atcNum <= 0) {
                    $('#task-done-atc').addClass('is-invalid');
                    $('#task-done-atc-feedback').removeClass('d-none');
                    return;
                }
                if (String(atcRaw).length > 10 || atcNum > 9999999999) {
                    $('#task-done-atc').addClass('is-invalid');
                    $('#task-done-atc-feedback').removeClass('d-none');
                    return;
                }
                payload.atc = atcNum;

                var $btn = $(this);
                $btn.prop('disabled', true);

                var targetIds = (doneTargetTaskIds && doneTargetTaskIds.length)
                    ? doneTargetTaskIds.slice()
                    : [String(currentTaskId)];
                var isBulkDone = targetIds.length > 1;
                if (isBulkDone) {
                    payload.task_ids = targetIds;
                }

                $.ajax({
                    url: isBulkDone ? '{{ route('tasks.bulkComplete') }}' : ('/tasks/' + currentTaskId + '/complete'),
                    type: 'POST',
                    data: payload,
                    success: function(response) {
                        $('#doneModal').modal('hide');
                        resetDoneModalUi();
                        if (isBulkDone && table && typeof table.deselectRow === 'function') {
                            table.deselectRow();
                        }
                        table.replaceData();

                        var alertHtml = `
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="mdi mdi-check-circle me-2"></i>${response.message || 'Task completed successfully!'}
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        `;
                        $('.task-card .card-body .alert').remove();
                        $('.task-card .card-body').prepend(alertHtml);
                        setTimeout(function() {
                            $('.alert').fadeOut(function() { $(this).remove(); });
                        }, 3000);
                    },
                    error: function(xhr) {
                        if (xhr.status === 422 && xhr.responseJSON) {
                            var e = xhr.responseJSON.errors || {};
                            var parts = [];
                            if (e.report) {
                                parts = parts.concat(e.report);
                            }
                            if (e.checklist_answers) {
                                parts = parts.concat(e.checklist_answers);
                            }
                            if (e.reference_link) {
                                parts = parts.concat(e.reference_link);
                            }
                            if (e.atc) {
                                parts = parts.concat(e.atc);
                            }
                            if (xhr.responseJSON.message && parts.length === 0) {
                                parts.push(xhr.responseJSON.message);
                            }
                            if (parts.length) {
                                $('#done-modal-errors').removeClass('d-none').html(parts.map(function(p) {
                                    return $('<div/>').text(p).html();
                                }).join('<br>'));
                                return;
                            }
                        }
                        var msg = (xhr.responseJSON && xhr.responseJSON.message)
                            ? xhr.responseJSON.message
                            : 'Could not complete the task. Please try again.';
                        alert(msg);
                    },
                    complete: function() {
                        $btn.prop('disabled', false);
                    }
                });
            });

            $('#doneModal').on('hidden.bs.modal', function () {
                resetDoneModalUi();
            });

            // Confirm Status Change
            $('#confirm-status-change-btn').on('click', function() {
                var reason = $('#status-change-reason').val().trim();
                if (!reason) {
                    alert('Please provide a reason for this status change.');
                    return;
                }
                
                var finalStatus = newStatusValue;
                updateTaskStatus(currentTaskId, finalStatus, null, reason);
                $('#statusChangeModal').modal('hide');
                $('#status-change-reason').val('');
            });

            // Update Task Status Function
            function updateTaskStatus(taskId, status, atc = null, reworkReason = null, assigneeId = null) {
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

                if (assigneeId) {
                    data.assignee_id = assigneeId;
                }
                
                $.ajax({
                    url: '/tasks/' + taskId + '/update-status',
                    type: 'POST',
                    data: data,
                        success: function(response) {
                            // Update table data without page reload
                            var reloaded = table.replaceData();
                            if (reloaded && typeof reloaded.then === 'function') {
                                reloaded.then(tfSyncStatusFromTable);
                            }
                            
                            // Show success message
                            var message = (response && response.archived && response.message)
                                ? response.message
                                : ((status === 'Rework' && reworkReason) ? 'Task marked for rework' : 'Status updated successfully!');
                            var alertHtml = `
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <i class="mdi mdi-check-circle me-2"></i>${message}
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            `;
                            $('.task-card .card-body .alert').remove(); // Remove old alerts
                            $('.task-card .card-body').prepend(alertHtml);
                            
                            // Auto dismiss after 3 seconds
                            setTimeout(function() {
                                $('.alert').fadeOut(function() { $(this).remove(); });
                            }, 3000);
                        },
                    error: function(xhr) {
                        alert('Error updating status. Please try again.');
                        table.replaceData();
                    }
                });
            }
        });
        
        // History Chart functionality for stat cards
        let taskHistoryChart = null;
        let currentTaskMetric = null;
        let currentTaskPeriod = 7;

        // Defensive cleanup so a stuck/orphan modal-backdrop doesn't darken the page after close.
        function forceCleanupModalBackdrop() {
            // If no modals are still visible, strip any leftover backdrops + body lock.
            const anyOpen = document.querySelector('.modal.show');
            if (!anyOpen) {
                document.querySelectorAll('.modal-backdrop').forEach(el => el.parentNode && el.parentNode.removeChild(el));
                document.body.classList.remove('modal-open');
                document.body.style.removeProperty('overflow');
                document.body.style.removeProperty('padding-right');
            }
        }
        ['taskHistoryChartModal', 'tatChartModal', 'missedChartModal'].forEach(function(id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('hidden.bs.modal', function() {
                if (id === 'taskHistoryChartModal' && taskHistoryChart) {
                    try { taskHistoryChart.destroy(); } catch (e) {}
                    taskHistoryChart = null;
                }
                if (id === 'tatChartModal' && typeof tatLineChart !== 'undefined' && tatLineChart) {
                    try { tatLineChart.destroy(); } catch (e) {}
                    tatLineChart = null;
                }
                if (id === 'missedChartModal' && typeof missedLineChart !== 'undefined' && missedLineChart) {
                    try { missedLineChart.destroy(); } catch (e) {}
                    missedLineChart = null;
                }
                // Run cleanup on next tick so Bootstrap finishes its own teardown first.
                setTimeout(forceCleanupModalBackdrop, 50);
            });
        });

        $(document).on('click', '.stat-card-ca', function () {
            var current = $('#filter-ca').val();
            $('#filter-ca').val(current === '1' ? '' : '1').trigger('change');
        });

        var overdueBadgeClickTimer = null;
        $(document).on('click', '.task-stat-trigger[data-metric="overdue"]', function (e) {
            e.preventDefault();
            e.stopPropagation();
            clearTimeout(overdueBadgeClickTimer);
            overdueBadgeClickTimer = setTimeout(function () {
                var current = $('#filter-overdue').val();
                $('#filter-overdue').val(current === '1' ? '' : '1').trigger('change');
            }, 280);
        });
        $(document).on('dblclick', '.task-stat-trigger[data-metric="overdue"]', function (e) {
            e.preventDefault();
            e.stopPropagation();
            clearTimeout(overdueBadgeClickTimer);
            currentTaskMetric = 'overdue';
            var currentValue = parseFloat(this.getAttribute('data-value')) || 0;
            showTaskHistoryChart('overdue', currentTaskPeriod, currentValue);
        });

        // Stat card click handlers
        document.querySelectorAll('.task-stat-trigger').forEach(card => {
            card.addEventListener('click', function() {
                if (this.getAttribute('data-metric') === 'overdue') {
                    return;
                }
                if (this.getAttribute('data-metric') === 'missed') {
                    const query = new URLSearchParams({ status: 'missed' });
                    ['assignee', 'assignor'].forEach(function (key) {
                        const name = String($('#filter-' + key).val() || '').trim();
                        if (name && name !== '__NULL__') query.set(key, name);
                    });
                    window.location.href = "{{ route('tasks.deleted') }}?" + query.toString();
                    return;
                }
                currentTaskMetric = this.getAttribute('data-metric');
                const currentValue = parseFloat(this.getAttribute('data-value')) || 0;
                showTaskHistoryChart(currentTaskMetric, currentTaskPeriod, currentValue);
            });
        });

        // Period selector buttons
        document.querySelectorAll('#taskHistoryChartModal [data-period]').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('#taskHistoryChartModal [data-period]').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                currentTaskPeriod = parseInt(this.getAttribute('data-period'));
                if (currentTaskMetric) {
                    const currentValue = parseFloat(document.querySelector(`.task-stat-trigger[data-metric="${currentTaskMetric}"]`).getAttribute('data-value')) || 0;
                    showTaskHistoryChart(currentTaskMetric, currentTaskPeriod, currentValue);
                }
            });
        });

        function showTaskHistoryChart(metric, period, currentValue) {
            const modalEl = document.getElementById('taskHistoryChartModal');
            const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            
            // Set title based on metric
            const titles = {
                'total': 'Total Tasks History',
                'overdue': 'Overdue Tasks History',
                'etc': 'ETC 30D History (Hours)',
                'atc': 'ATC 30D History (Hours)',
                'tat': 'TAT History (Days)',
                'score': 'Average Score History',
                'missed': 'Missed Tasks History',
                'pending_etc': 'Pending ETC History (Hours)'
            };
            document.getElementById('taskHistoryChartTitle').textContent = titles[metric] || 'History Trend';
            
            // Generate historical data
            const data = generateTaskHistoricalData(metric, period, currentValue);
            
            // Destroy existing chart if any
            if (taskHistoryChart) {
                taskHistoryChart.destroy();
            }
            
            // Create new chart
            const ctx = document.getElementById('taskHistoryChart').getContext('2d');
            const numericHist = data.values.filter(v => v != null && !isNaN(v));
            let histMin = numericHist.length ? Math.min(...numericHist) : 0;
            let histMax = numericHist.length ? Math.max(...numericHist) : 1;
            if (histMin === histMax) { histMax = histMin + 1; }
            const colors = {
                'total': { border: '#667eea', bg: 'rgba(102, 126, 234, 0.1)' },
                'overdue': { border: '#f5576c', bg: 'rgba(245, 87, 108, 0.1)' },
                'etc': { border: '#f7b733', bg: 'rgba(247, 183, 51, 0.1)' },
                'atc': { border: '#0891b2', bg: 'rgba(8, 145, 178, 0.1)' },
                'tat': { border: '#0dcaf0', bg: 'rgba(13, 202, 240, 0.1)' },
                'score': { border: '#38ef7d', bg: 'rgba(56, 239, 125, 0.1)' },
                'missed': { border: '#dc3545', bg: 'rgba(220, 53, 69, 0.1)' },
                'pending_etc': { border: '#0dcaf0', bg: 'rgba(13, 202, 240, 0.1)' }
            };
            
            taskHistoryChart = new Chart(ctx, {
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
                    maintainAspectRatio: false,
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
                                    if (metric === 'score') {
                                        label += context.parsed.y.toFixed(2);
                                    } else if (metric === 'etc' || metric === 'atc') {
                                        label += context.parsed.y + 'h';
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
                            beginAtZero: false,
                            min: histMin,
                            max: histMax,
                            ticks: {
                                font: {
                                    size: 12
                                },
                                callback: function(value) {
                                    if (metric === 'etc' || metric === 'atc') {
                                        return value + 'h';
                                    } else if (metric === 'score') {
                                        return value.toFixed(1);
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

        function generateTaskHistoricalData(metric, period, currentValue) {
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
                let historicalValue;
                
                if (metric === 'score') {
                    // Score ranges from 0-5
                    historicalValue = Math.max(0, Math.min(5, currentValue * (0.7 + variance + trendFactor * 0.3)));
                    historicalValue = parseFloat(historicalValue.toFixed(2));
                } else {
                    historicalValue = Math.max(0, Math.round(currentValue * (0.7 + variance + trendFactor * 0.3)));
                }
                values.push(historicalValue);
            }
            
            // Ensure last value is current value
            if (metric === 'score') {
                values[values.length - 1] = parseFloat(currentValue.toFixed(2));
            } else {
                values[values.length - 1] = currentValue;
            }
            
            return { labels, values };
        }

        // ===== Training Video header icon: view (click) / edit link (double-click) =====
        $(function () {
            var $icon = $('#training-video-icon');
            if (!$icon.length) return;

            var saveUrl = '{{ route("tasks.trainingVideo.save") }}';
            var csrfToken = '{{ csrf_token() }}';
            var clickTimer = null;

            function getLink() { return ($icon.attr('data-link') || '').trim(); }
            function canEdit() { return $icon.attr('data-can-edit') === '1'; }

            // Build an embeddable player from a URL (YouTube / Vimeo / direct file).
            function buildPlayerHtml(url) {
                var common = 'width:100%;height:100%;border:0;display:block;';
                var yt = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/);
                if (yt) {
                    return '<iframe src="https://www.youtube.com/embed/' + yt[1] + '?rel=0&autoplay=1" style="' + common + '" allow="autoplay; encrypted-media; fullscreen" allowfullscreen></iframe>';
                }
                var vimeo = url.match(/vimeo\.com\/(?:video\/)?(\d+)/);
                if (vimeo) {
                    return '<iframe src="https://player.vimeo.com/video/' + vimeo[1] + '?autoplay=1" style="' + common + '" allow="autoplay; fullscreen" allowfullscreen></iframe>';
                }
                if (/\.(mp4|webm|ogg|mov)(\?.*)?$/i.test(url)) {
                    return '<video src="' + url.replace(/"/g, '&quot;') + '" style="' + common + 'object-fit:contain;background:#000;" controls autoplay></video>';
                }
                // Fallback: try to embed the URL directly in an iframe.
                return '<iframe src="' + url.replace(/"/g, '&quot;') + '" style="' + common + '" allow="autoplay; fullscreen" allowfullscreen></iframe>';
            }

            function openViewModal() {
                var link = getLink();
                var $wrap = $('#training-video-frame-wrap');
                var $empty = $('#training-video-empty');
                if (link) {
                    $wrap.html(buildPlayerHtml(link)).removeClass('d-none');
                    $empty.addClass('d-none');
                } else {
                    $wrap.empty().addClass('d-none');
                    $empty.removeClass('d-none');
                }
                $('#trainingVideoModal').modal('show');
            }

            function openEditModal() {
                $('#training-video-link-input').val(getLink()).removeClass('is-invalid');
                $('#trainingVideoEditModal').modal('show');
            }

            $icon.on('click', function () {
                if (clickTimer) return; // a dblclick is in progress
                clickTimer = setTimeout(function () {
                    clickTimer = null;
                    openViewModal();
                }, 250);
            });

            $icon.on('dblclick', function () {
                if (clickTimer) { clearTimeout(clickTimer); clickTimer = null; }
                if (canEdit()) {
                    openEditModal();
                }
            });

            // Stop the video when the view modal closes.
            $('#trainingVideoModal').on('hidden.bs.modal', function () {
                $('#training-video-frame-wrap').empty();
            });

            $('#training-video-save-btn').on('click', function () {
                var $input = $('#training-video-link-input');
                var val = ($input.val() || '').trim();
                if (val && !/^https?:\/\//i.test(val)) {
                    $input.addClass('is-invalid');
                    return;
                }
                $input.removeClass('is-invalid');
                var $btn = $(this).prop('disabled', true);
                $.ajax({
                    url: saveUrl,
                    method: 'POST',
                    data: { link: val, _token: csrfToken },
                    success: function (res) {
                        $icon.attr('data-link', (res && res.link) ? res.link : '');
                        $('#trainingVideoEditModal').modal('hide');
                    },
                    error: function (xhr) {
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to save the link.';
                        alert(msg);
                    },
                    complete: function () {
                        $btn.prop('disabled', false);
                    }
                });
            });
        });
    </script>
@endsection
