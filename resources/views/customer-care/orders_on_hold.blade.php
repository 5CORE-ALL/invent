@extends('layouts.vertical', ['title' => $pageTitle ?? 'Orders On Hold (CC Action)', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <style>
        .orders-hold-table {
            table-layout: fixed;
            width: 100%;
            font-size: 12px;
            border: 1px solid #dee2e6;
            border-collapse: collapse;
        }

        .orders-hold-table th,
        .orders-hold-table td {
            padding: 0.45rem 0.4rem;
            vertical-align: middle;
            border: 1px solid #dee2e6;
            text-align: center;
        }

        .orders-hold-table td {
            word-break: break-word;
            white-space: normal;
        }

        .orders-hold-col-idx {
            width: 4%;
        }

        .orders-hold-col-sku {
            width: 11%;
        }

        .orders-hold-col-qty {
            width: 7%;
        }

        .orders-hold-col-parent {
            width: 13%;
        }

        .orders-hold-col-mp {
            width: 11%;
        }

        .orders-hold-col-issue {
            width: 10%;
        }

        .orders-hold-col-created-by {
            width: 11%;
        }

        .orders-hold-col-created-at {
            width: 12%;
        }

        .orders-hold-col-action {
            width: 10%;
        }

        .orders-hold-col-what {
            width: 6%;
        }

        .orders-hold-col-close {
            width: 8%;
            text-align: center;
        }

        .hold-action-btn {
            width: 20px;
            height: 20px;
            padding: 0;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            flex: 0 0 20px;
            line-height: 1;
            border: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            border-radius: 0;
        }

        .hold-action-btn i {
            font-size: 16px;
            line-height: 1;
        }

        .hold-edit-btn {
            color: #0dcaf0 !important;
        }

        .hold-archive-btn {
            color: #dc3545 !important;
        }

        .hold-delete-btn {
            color: #842029 !important;
        }

        .hold-close-actions {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: center;
            gap: 6px;
            margin: 0 auto;
            width: fit-content;
            max-width: 100%;
        }

        .orders-hold-close-cell {
            padding: 0.3rem 0.25rem !important;
            text-align: center;
            vertical-align: middle;
            white-space: nowrap;
            overflow: hidden;
        }

        .what-happened-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            background-color: #dc3545;
            vertical-align: middle;
        }

        .what-happened-dot-damaged {
            background-color: #b8860b;
        }

        .what-happened-dot-mapping {
            background-color: #0d6efd;
        }

        .what-happened-dot-notes {
            background-color: #6c757d;
        }

        /* The issue modal wraps its body/footer in a <form>, which breaks
           Bootstrap's modal-dialog-scrollable layout. Restore the flex chain
           so the modal body scrolls instead of overflowing the viewport. */
        #ordersOnHoldIssueModal .modal-content {
            overflow: hidden;
        }

        #ordersOnHoldIssueForm {
            display: flex;
            flex-direction: column;
            flex: 1 1 auto;
            min-height: 0;
        }

        #ordersOnHoldIssueForm .modal-body {
            overflow-y: auto;
        }

        .sku-image-preview {
            width: 88px;
            height: 88px;
            object-fit: contain;
            border: 1px solid #dee2e6;
            border-radius: 0.375rem;
            background: #fff;
            padding: 4px;
        }

        .action-icon-hints {
            margin-top: 6px;
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
            color: #6c757d;
            font-size: 12px;
        }

        .action-icon-hints i {
            font-size: 15px;
            vertical-align: middle;
            margin-right: 4px;
        }

        .cc-action-select {
            font-size: 12px;
            padding: 0.2rem 1.4rem 0.2rem 0.4rem;
            width: 100%;
            min-width: 0;
            max-width: 100%;
            box-sizing: border-box;
            font-weight: 600;
            border-color: #ced4da;
        }

        .orders-hold-table td.label-td,
        .orders-hold-table td.cc-history-td {
            text-align: center;
        }

        .parent-col {
            display: none;
        }

        .cc-action-col {
            display: none;
        }

        .order-num-cell {
            white-space: nowrap;
            position: relative;
        }

        .orders-hold-channel-filter {
            width: 100%;
            min-width: 0;
            max-width: 100%;
            font-size: 11px;
            padding: 1px 16px 1px 2px;
            font-weight: normal;
        }

        .orders-hold-table thead th.hold-sort {
            cursor: pointer;
            user-select: none;
        }

        .orders-hold-table thead th.hold-sort .hold-sort-label::after {
            content: '↕';
            margin-left: 4px;
            font-size: 10px;
            color: #94a3b8;
            font-weight: 700;
        }

        .orders-hold-table thead th.hold-sort.is-asc .hold-sort-label::after {
            content: '↑';
            color: #2563eb;
        }

        .orders-hold-table thead th.hold-sort.is-desc .hold-sort-label::after {
            content: '↓';
            color: #2563eb;
        }

        .orders-hold-rows { display: flex; flex-direction: column; gap: 8px; }
        .orders-hold-row {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: 6px;
            overflow-x: auto;
        }
        .orders-hold-toolbar > * {
            flex: 0 0 auto;
            margin: 0;
        }

        .orders-hold-rows .badge {
            height: auto;
            min-width: 0;
            padding: 3px 10px;
            font-size: 12px;
            font-weight: 700;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-align: center;
        }

        .l30-badge {
            background: linear-gradient(100deg, #7c3aed, #db2777) !important;
            color: #fff !important;
            cursor: pointer;
            border: 0;
        }

        .l30-badge.is-on {
            box-shadow: 0 0 0 2px #fff, 0 0 0 4px #db2777;
        }

        .rc-pending-badge {
            background: #d97706 !important;
            color: #fff !important;
            cursor: pointer;
            border: 0;
        }

        .rc-pending-badge.is-on {
            box-shadow: 0 0 0 2px #fff, 0 0 0 4px #d97706;
        }

        .l30-hist-dot {
            width: 12px;
            height: 12px;
            padding: 0;
            border: 2px solid #fff;
            border-radius: 50%;
            background: #fde047;
            cursor: pointer;
            flex-shrink: 0;
        }

        .l30-hist-dot:hover,
        .l30-hist-dot:focus-visible {
            transform: scale(1.25);
            outline: none;
            box-shadow: 0 0 0 3px rgba(255, 255, 255, .45);
        }

        .orders-hold-col-issue .orders-hold-channel-filter {
            width: 100%;
            min-width: 0;
            max-width: 100%;
        }

        #l30HistModal .modal-content {
            background: radial-gradient(120% 80% at 0% 0%, #312e81 0%, #0c0a12 42%, #09090b 100%);
            color: #f4f4f5;
            border: 1px solid rgba(255, 255, 255, .08);
            border-radius: 20px;
            overflow: hidden;
        }

        #l30HistModal .modal-header,
        #l30HistModal .modal-footer {
            border-color: rgba(255, 255, 255, .08);
        }

        #l30HistModal .btn-close {
            filter: invert(1);
        }

        #l30HistSubtitle {
            color: #d4d4d8;
        }

        .l30-theme {
            display: inline-flex;
            padding: 2px;
            border-radius: 999px;
            background: rgba(255, 255, 255, .08);
            border: 1px solid rgba(255, 255, 255, .14);
        }

        .l30-theme-btn {
            border: 0;
            background: transparent;
            color: #d4d4d8;
            font-size: 12px;
            font-weight: 700;
            border-radius: 999px;
            padding: 3px 10px;
            line-height: 1.4;
        }

        .l30-theme-btn.is-on {
            background: #fff;
            color: #18181b;
        }

        #l30HistModal.l30-light .modal-content {
            background: #fff;
            color: #18181b;
            border-color: #e4e4e7;
        }

        #l30HistModal.l30-light .modal-header,
        #l30HistModal.l30-light .modal-footer {
            border-color: #e4e4e7;
        }

        #l30HistModal.l30-light .btn-close {
            filter: none;
        }

        #l30HistModal.l30-light .l30-kicker {
            color: #7c3aed;
        }

        #l30HistModal.l30-light #l30HistSubtitle {
            color: #52525b;
        }

        #l30HistModal.l30-light .l30-chart-wrap,
        #l30HistModal.l30-light .l30-day {
            background: #fafafa;
            border-color: #e4e4e7;
        }

        #l30HistModal.l30-light .l30-case {
            color: #3f3f46;
        }

        #l30HistModal.l30-light .l30-empty {
            color: #71717a;
        }

        #l30HistModal.l30-light .l30-theme {
            background: #f4f4f5;
            border-color: #e4e4e7;
        }

        #l30HistModal.l30-light .l30-theme-btn {
            color: #52525b;
        }

        #l30HistModal.l30-light .l30-theme-btn.is-on {
            background: #18181b;
            color: #fff;
        }

        #l30HistModal .l30-kicker {
            color: #c4b5fd;
            font-size: 12px;
            letter-spacing: .04em;
            text-transform: uppercase;
        }

        .l30-chart-wrap {
            position: relative;
            height: 240px;
            border-radius: 16px;
            overflow: hidden;
            background: rgba(255, 255, 255, .04);
            border: 1px solid rgba(255, 255, 255, .08);
        }

        .l30-chart-wrap canvas {
            display: block;
            width: 100%;
            height: 100%;
        }

        .l30-hist-list {
            max-height: 280px;
            overflow: auto;
            margin-top: 14px;
            padding-right: 4px;
        }

        .l30-day {
            border: 1px solid rgba(255, 255, 255, .08);
            border-radius: 14px;
            padding: 8px 12px;
            margin-bottom: 8px;
            background: rgba(255, 255, 255, .04);
        }

        .l30-day-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .l30-count-pill {
            background: linear-gradient(90deg, #22d3ee, #e879f9);
            color: #0c0a12;
            border-radius: 999px;
            padding: 0 8px;
            font-size: 12px;
            line-height: 20px;
        }

        .l30-case {
            font-size: 12px;
            color: #d4d4d8;
            padding: 2px 0;
        }

        .l30-empty {
            color: #a1a1aa;
            font-size: 13px;
            padding: 8px 2px;
        }

        .order-num-short {
            display: inline-block;
            max-width: 0;
            overflow: hidden;
            vertical-align: bottom;
            white-space: nowrap;
            opacity: 0;
            transition: max-width 0.25s ease, opacity 0.2s ease;
        }

        .order-num-cell:hover .order-num-short {
            max-width: 30ch;
            opacity: 1;
        }

        .copy-order-btn {
            color: #0d6efd;
            font-size: 0.8rem;
            line-height: 1;
            padding: 0 2px;
            border: none;
            background: none;
            cursor: pointer;
            vertical-align: middle;
            transition: color 0.15s;
        }

        .copy-order-btn:hover {
            color: #0a58ca;
        }

        .copy-order-btn.copied {
            color: #198754;
        }

        .shopify-link-icon {
            color: #28a745;
            text-decoration: none;
            margin-left: 6px;
            font-size: 0.85rem;
            white-space: nowrap;
        }

        .m-link-icon {
            color: #20c4c4;
            text-decoration: none;
            font-size: 1.25rem;
            line-height: 1;
        }

        .m-link-icon:hover {
            color: #17a2a2;
        }

        .m-link-none {
            display: inline-block;
            width: 11px;
            height: 11px;
            border-radius: 50%;
            background-color: #dc3545;
        }

        .shopify-link-icon:hover {
            color: #1e7e34;
        }

        .sku-thumb {
            width: 44px;
            height: 44px;
            object-fit: contain;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            background: #fff;
            padding: 2px;
        }

        td.hold-image-cell {
            padding: 2px !important;
        }

        .hold-image-full {
            display: block;
            width: 70%;
            max-width: 70%;
            height: auto;
            max-height: 56px;
            margin-inline: auto;
            object-fit: contain;
        }

        .option-zoom {
            cursor: zoom-in;
        }

        #optionsHoverPreview {
            position: fixed;
            z-index: 2000;
            max-width: 340px;
            max-height: 340px;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            background: #fff;
            padding: 4px;
            box-shadow: 0 6px 22px rgba(0, 0, 0, 0.28);
            display: none;
            pointer-events: none;
            object-fit: contain;
        }

        .cc-action-select.cc-action-bg-pending {
            background-color: #ffffff !important;
            color: #212529 !important;
        }

        .cc-action-select.cc-action-bg-offer {
            background-color: #ffe600 !important;
            color: #4d3b00 !important;
        }

        .cc-action-select.cc-action-bg-refunded {
            background-color: #00e676 !important;
            color: #0a3d22 !important;
        }

        .cc-action-select.cc-action-bg-sent {
            background-color: #cfe2ff !important;
            color: #084298 !important;
        }

        /* History badges reuse the bg classes without the select scope */
        .badge.cc-action-bg-offer {
            background-color: #ffe600 !important;
            color: #4d3b00 !important;
        }

        .badge.cc-action-bg-refunded {
            background-color: #00e676 !important;
            color: #0a3d22 !important;
        }

        .badge.cc-action-bg-sent {
            background-color: #cfe2ff !important;
            color: #084298 !important;
        }

        .badge.cc-action-bg-pending {
            background-color: #e9ecef !important;
            color: #212529 !important;
        }

        .cc-history-cell {
            text-align: left;
            font-size: 11px;
            line-height: 1.3;
        }

        .cc-history-entry {
            padding: 2px 0;
        }

        .cc-history-view-btn {
            font-size: 11px;
            text-decoration: none;
        }

        .created-cell-wrap {
            font-size: 11px;
            line-height: 1.3;
        }

        .created-history-btn {
            font-size: 11px;
            text-decoration: none;
        }

        .cc-history-val {
            font-weight: 600;
            display: block;
        }

        .cc-history-meta {
            color: #6c757d;
            display: block;
        }

        .label-dot-btn {
            border: 0;
            background: transparent;
            padding: 2px;
            line-height: 1;
            cursor: pointer;
        }

        .label-dot {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            display: inline-block;
            vertical-align: middle;
        }

        .label-dot-red {
            background-color: #dc3545;
        }

        .label-dot-green {
            background-color: #198754;
        }

        .label-dot-blue {
            background-color: #0d6efd;
        }

        .options-bulb-btn {
            border: 0;
            background: transparent;
            padding: 2px;
            line-height: 1;
            cursor: pointer;
        }

        .options-bulb-btn i {
            color: #ffc107;
            font-size: 1.15rem;
            filter: drop-shadow(0 0 3px rgba(255, 193, 7, 0.85));
            transition: filter 0.15s ease, transform 0.15s ease;
        }

        .options-bulb-btn.options-bulb-on i {
            filter: drop-shadow(0 0 6px rgba(255, 193, 7, 1)) drop-shadow(0 0 10px rgba(255, 193, 7, 0.7));
        }

            .options-bulb-btn:hover i {
                transform: scale(1.15);
                filter: drop-shadow(0 0 7px rgba(255, 193, 7, 1)) drop-shadow(0 0 12px rgba(255, 193, 7, 0.8));
            }

            .options-bulb-btn.options-bulb-none i {
                color: #6c757d;
                filter: none;
            }

            .options-bulb-btn.options-bulb-none:hover i {
                color: #495057;
                filter: none;
            }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => $pageTitle ?? 'Orders On Hold (CC Action)',
        'sub_title' => 'Customer Care',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body py-2">
                    <div class="orders-hold-rows">
                        <div class="orders-hold-row">
                            <button type="button" class="btn btn-sm btn-primary flex-shrink-0" data-bs-toggle="modal" data-bs-target="#ordersOnHoldIssueModal">
                                <i class="bi bi-plus-lg me-1"></i> Add Hold Issue
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" id="btnShowHistory">
                                <i class="bi bi-clock-history me-1"></i> History
                            </button>
                            <button type="button" class="btn btn-sm btn-success flex-shrink-0" id="btnExportCsv">
                                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-info flex-shrink-0" id="btnImportCsv">
                                <i class="bi bi-upload me-1"></i> Import CSV
                            </button>
                            <button type="button" class="btn btn-link btn-sm text-muted p-0 flex-shrink-0" title="Use Add Hold Issue to record SKU hold issues. SKU lookup auto-fills Parent and available QTY.">
                                <i class="bi bi-info-circle"></i>
                            </button>
                            <span class="badge bg-primary text-nowrap ms-auto" title="Rows shown in the table">
                                Rows: <span id="hold_issue_total_count">0</span>
                            </span>
                            <span class="badge l30-badge text-nowrap d-inline-flex align-items-center gap-2" id="l30Badge"
                                role="button" tabindex="0" title="Cases in the last 30 days. Click to show only those rows.">
                                <span>L30: <span id="l30_count">0</span></span>
                                <button type="button" class="l30-hist-dot" id="l30HistDot"
                                    title="L30 graph and history" aria-label="Show L30 graph and history"></button>
                            </span>
                            <span class="badge rc-pending-badge text-nowrap" id="rcPendingBadge"
                                role="button" tabindex="0" title="Cases with no Root Cause Fixed. Click to show only those rows.">
                                RC Pending: <span id="rc_pending_count">0</span>
                            </span>
                        </div>
                        <div class="orders-hold-row orders-hold-toolbar">
                            <span class="small fw-semibold text-nowrap">{{ $recordsTitle ?? 'Orders On Hold (CC Action) Records' }}</span>
                            <div class="input-group input-group-sm" style="width: 280px;">
                                <span class="input-group-text" id="orders-hold-general-search-icon">
                                    <i class="bi bi-search"></i>
                                </span>
                                <input type="search" id="orders-hold-general-search" class="form-control"
                                    placeholder="Search anything (order #, channel, issue, tracking, notes…)"
                                    aria-label="Search all columns" aria-describedby="orders-hold-general-search-icon"
                                    title="Type one or more words. Every word must appear somewhere in the row (any column)."
                                    autocomplete="off">
                            </div>
                            <div class="input-group input-group-sm" style="width: 140px;">
                                <span class="input-group-text" id="orders-hold-sku-search-icon">
                                    <i class="bi bi-search"></i>
                                </span>
                                <input type="search" id="orders-hold-sku-search" class="form-control"
                                    placeholder="SKU"
                                    aria-label="Search by SKU" aria-describedby="orders-hold-sku-search-icon"
                                    autocomplete="off">
                            </div>
                            <div class="input-group input-group-sm" style="width: 140px;">
                                <span class="input-group-text" id="orders-hold-parent-search-icon">
                                    <i class="bi bi-search"></i>
                                </span>
                                <input type="search" id="orders-hold-parent-search" class="form-control"
                                    placeholder="Parent"
                                    aria-label="Search by parent" aria-describedby="orders-hold-parent-search-icon"
                                    autocomplete="off">
                            </div>
                            <select id="orders-hold-date-range" class="form-select form-select-sm" style="width: 130px;"
                                title="Filter by Order Date (Created date when the order date is unknown)">
                                <option value="">All dates</option>
                                <option value="l30" selected>L30</option>
                                <option value="custom">Custom range</option>
                            </select>
                            <div id="orders-hold-date-custom" class="d-none align-items-center gap-1">
                                <input type="date" id="orders-hold-date-from" class="form-control form-control-sm" style="width: 132px;" aria-label="From date">
                                <span class="text-muted small">to</span>
                                <input type="date" id="orders-hold-date-to" class="form-control form-control-sm" style="width: 132px;" aria-label="To date">
                            </div>
                            <select id="dept-filter-select" class="form-select form-select-sm" style="width: 160px;" title="Department">
                                <option value="">All Departments</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="card-body p-0 border-top">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover table-sm mb-0 orders-hold-table" id="ordersHoldTable">
                            <thead class="table-light">
                                <tr>
                                    <th class="orders-hold-col-idx hold-sort" data-sort="id" data-type="num" title="Click to sort"><span class="hold-sort-label">#</span></th>
                                    <th class="orders-hold-col-qty hold-sort" data-sort="image" data-type="text" title="Click to sort"><span class="hold-sort-label">Image</span></th>
                                    <th class="orders-hold-col-sku hold-sort" data-sort="sku" data-type="text" title="Click to sort"><span class="hold-sort-label">SKU</span></th>
                                    <th class="orders-hold-col-qty hold-sort" data-sort="shopify" data-type="text" title="Click to sort"><span class="hold-sort-label">Shopify</span></th>
                                    <th class="orders-hold-col-action hold-sort" data-sort="ord" data-type="text" title="Click to sort"><span class="hold-sort-label">Ord</span></th>
                                    <th class="orders-hold-col-created-at hold-sort" data-sort="date" data-type="text" title="Click to sort by order date"><span class="hold-sort-label">Order Date</span></th>
                                    <th class="orders-hold-col-qty hold-sort" data-sort="qty" data-type="num" title="Click to sort"><span class="hold-sort-label">Qty Avl</span></th>
                                    <th class="orders-hold-col-qty hold-sort" data-sort="oqty" data-type="num" title="Click to sort"><span class="hold-sort-label">Order Qty</span></th>
                                    <th class="orders-hold-col-parent parent-col hold-sort" data-sort="parent" data-type="text" title="Click to sort"><span class="hold-sort-label">Parent</span></th>
                                    <th class="orders-hold-col-mp hold-sort" data-sort="mkt1" data-type="text" title="Click the name to sort">
                                        <div class="hold-sort-label">MKT1</div>
                                        <select id="channel-filter-select" class="form-select form-select-sm mt-1 orders-hold-channel-filter"
                                            title="Filter by channel (MKT1)" aria-label="Filter by channel">
                                            <option value="">All</option>
                                        </select>
                                    </th>
                                    <th class="orders-hold-col-mp hold-sort" data-sort="mkt2" data-type="text" title="Click to sort"><span class="hold-sort-label">MKT2</span></th>
                                    <th class="orders-hold-col-qty hold-sort" data-sort="mlink" data-type="text" title="Click to sort"><span class="hold-sort-label">M link</span></th>
                                    <th class="orders-hold-col-what hold-sort" data-sort="issue" data-type="text" title="Click to sort"><span class="hold-sort-label">Issue?</span></th>
                                    <th class="orders-hold-col-qty hold-sort" data-sort="options" data-type="text" title="Click to sort"><span class="hold-sort-label">Options</span></th>
                                    <th class="orders-hold-col-action cc-action-col" title="Customer Care Action">CC action</th>
                                    <th class="orders-hold-col-qty hold-sort" data-sort="label" data-type="text" title="Click to sort"><span class="hold-sort-label">CC Action</span></th>
                                    <th class="orders-hold-col-created-at hold-sort" data-sort="history" data-type="num" title="Click to sort"><span class="hold-sort-label">CC History</span></th>
                                    <th class="orders-hold-col-issue hold-sort" data-sort="root" data-type="text" title="Click the name to sort">
                                        <div class="hold-sort-label">Root Cause</div>
                                        <select id="root-cause-filter-select" class="form-select form-select-sm mt-1 orders-hold-channel-filter"
                                            title="Filter by root cause" aria-label="Filter by root cause">
                                            <option value="">All</option>
                                        </select>
                                    </th>
                                    <th class="orders-hold-col-action hold-sort" data-sort="fixed" data-type="text" title="Click to sort"><span class="hold-sort-label">Root Cause Fixed</span></th>
                                    <th class="orders-hold-col-close">Close</th>
                                    <th class="orders-hold-col-mp hold-sort" data-sort="dept" data-type="text" title="Click to sort"><span class="hold-sort-label">Dept</span></th>
                                    <th class="orders-hold-col-created-at hold-sort" data-sort="created" data-type="text" title="Click to sort"><span class="hold-sort-label">Created</span></th>
                                </tr>
                            </thead>
                            <tbody id="hold_issue_table_body">
                                <tr id="hold_issue_empty_row">
                                    <td colspan="22" class="text-center text-muted py-4">No records found.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card mt-3 d-none" id="holdIssueHistoryCard">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h5 class="mb-0">Order History</h5>
                    <span class="badge bg-light text-dark" id="hold_issue_history_total_count">0</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover table-sm mb-0 orders-hold-table">
                            <thead class="table-light">
                                <tr>
                                    <th class="orders-hold-col-idx">#</th>
                                    <th class="orders-hold-col-sku">SKU</th>
                                    <th class="orders-hold-col-qty">Shopify</th>
                                    <th class="orders-hold-col-qty">Qty Avl</th>
                                    <th class="orders-hold-col-qty">Order Qty</th>
                                    <th class="orders-hold-col-parent parent-col">Parent</th>
                                    <th class="orders-hold-col-mp">MKT1</th>
                                    <th class="orders-hold-col-mp">MKT2</th>
                                    <th class="orders-hold-col-what">Issue?</th>
                                    <th class="orders-hold-col-action cc-action-col" title="Customer Care Action">CC
                                        action</th>                                    <th class="orders-hold-col-issue">Root Cause</th>
                                    <th class="orders-hold-col-action">Root Cause Fixed</th>
                                    <th class="orders-hold-col-action">Close</th>
                                    <th class="orders-hold-col-action">Event</th>
                                    <th class="orders-hold-col-mp">Dept</th>
                                    <th class="orders-hold-col-created-by">Created By</th>
                                    <th class="orders-hold-col-created-at">Logged At</th>
                                </tr>
                            </thead>
                            <tbody id="hold_issue_history_table_body">
                                <tr id="hold_issue_history_empty_row">
                                    <td colspan="17" class="text-center text-muted py-4">No history found.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ── Import CSV Modal ── --}}
    <div class="modal fade" id="importCsvModal" tabindex="-1" aria-labelledby="importCsvModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="importCsvModalLabel"><i class="bi bi-upload me-2"></i>Import CSV</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="importCsvAlert" class="d-none mb-3"></div>
                    <p class="text-muted small mb-2">
                        Upload a CSV file with the following columns (header row required):<br>
                        <code>sku, qty, order_qty, parent, marketplace_1, marketplace_2, what_happened, action_1, action_1_remark, replacement_tracking, issue, issue_remark, c_action_1, c_action_1_remark</code>
                    </p>
                    <p class="text-muted small mb-3">Required: <strong>sku</strong>, <strong>qty</strong>, <strong>issue</strong> (Root Cause Found).</p>
                    <div class="mb-3">
                        <label for="importCsvFile" class="form-label">CSV File</label>
                        <input type="file" class="form-control" id="importCsvFile" accept=".csv,.txt">
                    </div>
                    <div id="importCsvProgress" class="d-none">
                        <div class="progress mb-2">
                            <div class="progress-bar progress-bar-striped progress-bar-animated bg-info" style="width:100%"></div>
                        </div>
                        <p class="text-muted small text-center">Uploading…</p>
                    </div>
                    <div id="importCsvErrors" class="d-none">
                        <p class="fw-semibold small mb-1 text-warning">Skipped rows:</p>
                        <ul id="importCsvErrorList" class="small text-warning mb-0" style="max-height:160px;overflow-y:auto;"></ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <a href="#" id="importCsvSampleLink" class="btn btn-sm btn-outline-secondary me-auto">
                        <i class="bi bi-download me-1"></i> Download Sample
                    </a>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-info" id="importCsvSubmitBtn">
                        <i class="bi bi-upload me-1"></i> Import
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ── Label Checklist Modal ── --}}
    <div class="modal fade" id="labelModal" tabindex="-1" aria-labelledby="labelModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="labelModalLabel"><i class="bi bi-tag me-2"></i>CC Action</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="labelModalAlert" class="alert alert-danger d-none mb-3" role="alert"></div>
                    <input type="hidden" id="label_issue_id" value="">
                    <div class="form-check mb-3">
                        <input class="form-check-input label-check" type="checkbox" id="label_alternate_upgrade_done">
                        <label class="form-check-label" for="label_alternate_upgrade_done">Alternate/Upgrade Done?</label>
                    </div>
                    <div class="form-check mb-3 ms-4 d-none" id="label_q2_wrap">
                        <input class="form-check-input label-check" type="checkbox" id="label_stock_adjustment_done">
                        <label class="form-check-label" for="label_stock_adjustment_done">If Alternate/Upgrade Sent, Has
                            the Stock Adjustment Being Done?</label>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input label-check" type="checkbox" id="label_refunded">
                        <label class="form-check-label" for="label_refunded">Refunded?</label>
                    </div>
                    <div class="form-check mb-3 ms-4 d-none" id="label_q4_wrap">
                        <input class="form-check-input label-check" type="checkbox" id="label_label_voided">
                        <label class="form-check-label" for="label_label_voided">If refunded, Has a label being
                            Voided?</label>
                    </div>
                    <p class="text-muted small mb-0">Only one set can be selected. Ticking
                        <strong>Alternate/Upgrade + Stock Adjustment</strong> shows a
                        <span class="label-dot label-dot-green d-inline-block align-middle"></span> green dot;
                        ticking <strong>Refunded + Label Voided</strong> shows a
                        <span class="label-dot label-dot-blue d-inline-block align-middle"></span> blue dot.
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="labelSaveBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ── Options (Variant / Upgrade SKU) Modal ── --}}
    <div class="modal fade" id="optionsModal" tabindex="-1" aria-labelledby="optionsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="optionsModalLabel"><i
                            class="bi bi-lightbulb-fill text-warning me-2"></i>Options</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="optionsModalAlert" class="alert alert-danger d-none mb-3" role="alert"></div>
                    <div id="optionsReadonlyNote" class="alert alert-info d-none py-2 mb-3 small" role="alert">
                        View only. Adding or removing options is restricted to authorised users.
                    </div>
                    <input type="hidden" id="options_issue_id" value="">
                    <div class="mb-3 text-center d-none" id="options_sku_image_wrap">
                        <img src="" alt="SKU Image" id="options_sku_image" class="sku-image-preview option-zoom">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">SKU</label>
                        <input type="text" class="form-control" id="options_sku_display" readonly>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="options_no_options">
                        <label class="form-check-label fw-semibold" for="options_no_options">No options</label>
                        <div class="form-text">No variant/upgrade options for this SKU. The bulb shows a grey cross.</div>
                    </div>

                    <datalist id="options_sku_datalist"></datalist>

                    <div class="mb-4">
                        <label class="form-label fw-semibold">Variant SKUs</label>
                        <div class="input-group input-group-sm mb-2 options-add-row" id="variant_add_row">
                            <input type="text" class="form-control" id="options_variant_input"
                                list="options_sku_datalist" placeholder="Search SKU from product master…">
                            <button type="button" class="btn btn-outline-primary" id="options_variant_add_btn"><i
                                    class="bi bi-plus-lg"></i> Add</button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0 options-items-table">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width:70px;">Image</th>
                                        <th>SKU</th>
                                        <th style="width:120px;">Inv Available</th>
                                        <th style="width:48px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="options_variant_tbody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold">Upgrade SKUs</label>
                        <div class="input-group input-group-sm mb-2 options-add-row" id="upgrade_add_row">
                            <input type="text" class="form-control" id="options_upgrade_input"
                                list="options_sku_datalist" placeholder="Search SKU from product master…">
                            <button type="button" class="btn btn-outline-primary" id="options_upgrade_add_btn"><i
                                    class="bi bi-plus-lg"></i> Add</button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0 options-items-table">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width:70px;">Image</th>
                                        <th>SKU</th>
                                        <th style="width:120px;">Inv Available</th>
                                        <th style="width:48px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="options_upgrade_tbody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="optionsSaveBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ── CC Action History Modal ── --}}
    <div class="modal fade" id="ccHistoryModal" tabindex="-1" aria-labelledby="ccHistoryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="ccHistoryModalLabel"><i class="bi bi-clock-history me-2"></i>CC Action
                        History</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2"><strong>SKU:</strong> <span id="cc_history_sku"></span></div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:48px;">#</th>
                                    <th>Status</th>
                                    <th>By</th>
                                    <th>Date &amp; Time</th>
                                </tr>
                            </thead>
                            <tbody id="cc_history_tbody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ── Created / Edit History Modal ── --}}
    <div class="modal fade" id="createdHistoryModal" tabindex="-1" aria-labelledby="createdHistoryModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="createdHistoryModalLabel"><i class="bi bi-clock-history me-2"></i>Created
                        / Edit History</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2"><strong>SKU:</strong> <span id="created_history_sku"></span></div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:48px;">#</th>
                                    <th>Event</th>
                                    <th>By</th>
                                    <th>Date &amp; Time</th>
                                </tr>
                            </thead>
                            <tbody id="created_history_tbody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="ordersOnHoldIssueModal" tabindex="-1" aria-labelledby="ordersOnHoldIssueModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="ordersOnHoldIssueModalLabel">{{ $pageTitle ?? 'Orders On Hold (CC Action)' }} Issue</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="ordersOnHoldIssueForm" autocomplete="off">
                    <div class="modal-body">
                        <div id="ordersOnHoldIssueAlert" class="alert alert-danger d-none mb-3" role="alert"></div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="hold_issue_sku" class="form-label">SKU <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="hold_issue_sku" name="sku"
                                    list="hold_issue_sku_datalist" placeholder="Search SKU" required>
                                <datalist id="hold_issue_sku_datalist"></datalist>
                                <div class="mt-2 d-none" id="hold_issue_sku_image_wrap">
                                    <img src="" alt="SKU Image" id="hold_issue_sku_image" class="sku-image-preview">
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label for="hold_issue_order_number" class="form-label">Ord</label>
                                <input type="text" class="form-control" id="hold_issue_order_number"
                                    name="order_number" placeholder="Enter order number">
                            </div>

                            <div class="col-md-4">
                                <label for="hold_issue_qty" class="form-label">Qty as in Stock</label>
                                <input type="number" class="form-control" id="hold_issue_qty" name="qty" readonly>
                            </div>

                            <div class="col-md-4">
                                <label for="hold_issue_order_qty" class="form-label">Order Qty</label>
                                <input type="number" class="form-control" id="hold_issue_order_qty" name="order_qty"
                                    min="0" step="1" placeholder="Enter order qty">
                            </div>

                            <div class="col-md-4">
                                <label for="hold_issue_parent" class="form-label">Parent</label>
                                <input type="text" class="form-control" id="hold_issue_parent" name="parent" readonly>
                            </div>

                            <div class="col-md-6">
                                <label for="hold_issue_marketplace_1" class="form-label">MKT1</label>
                                <input type="text" class="form-control" id="hold_issue_marketplace_1" name="marketplace_1"
                                    list="hold_issue_marketplace_datalist" placeholder="Select Marketplace">
                            </div>

                            <div class="col-md-6">
                                <label for="hold_issue_marketplace_2" class="form-label">MKT2</label>
                                <input type="text" class="form-control" id="hold_issue_marketplace_2" name="marketplace_2"
                                    list="hold_issue_marketplace_datalist" placeholder="Select Marketplace">
                            </div>

                            <div class="col-md-6">
                                <label for="hold_issue_what_happened" class="form-label">Issue?</label>
                                <select class="form-select" id="hold_issue_what_happened" name="what_happened">
                                    <option value="">Select</option>
                                    <option value="0 Stock">0 Stock</option>
                                    <option value="Damaged">Damaged</option>
                                    <option value="Mapping">Mapping</option>
                                    <option value="Notes">Notes</option>
                                </select>
                            </div>

                            <datalist id="hold_issue_marketplace_datalist">
                                @foreach (($marketplaces ?? collect()) as $marketplace)
                                    <option value="{{ $marketplace }}"></option>
                                @endforeach
                            </datalist>

                            <div class="col-md-4 d-none">
                                <label for="hold_issue_action_1" class="form-label" title="Customer Care Action">CC
                                    action</label>
                                <select class="form-select" id="hold_issue_action_1" name="action_1">
                                    <option value="Pending" selected>Pending</option>
                                    <option value="V/U Offer">V/U Offer</option>
                                    <option value="Refunded">Refunded</option>
                                    <option value="V/U Sent">V/U Sent</option>
                                </select>
                            </div>

                            <div class="col-md-8 d-none" id="action1RemarkWrap">
                                <label for="hold_issue_action_1_remark" class="form-label">Action Remark</label>
                                <input type="text" class="form-control" id="hold_issue_action_1_remark" name="action_1_remark"
                                    placeholder="Write remark for Other">
                            </div>

                            <div class="col-md-6">
                                <label for="hold_issue_replacement_tracking" class="form-label">Replacement Tracking Number</label>
                                <input type="text" class="form-control" id="hold_issue_replacement_tracking"
                                    name="replacement_tracking" maxlength="50" placeholder="Optional tracking number">
                            </div>

                            <div class="col-12">
                                <label for="hold_issue_text" class="form-label">Root Cause Found <span class="text-danger">*</span></label>
                                <select class="form-select" id="hold_issue_text" name="issue" required>
                                    <option value="">Select Root Cause Found</option>
                                    <option value="Mapping">Mapping</option>
                                    <option value="Replacement Issued But not Entered">Replacement Issued But not Entered</option>
                                    <option value="FBA stock Issued But not Entered">FBA stock Issued But not Entered</option>
                                    <option value="Alternate Issued But not Entered">Alternate Issued But not Entered</option>
                                    <option value="Stock Balance not Entered">Stock Balance not Entered</option>
                                    <option value="Reserve Stock Issue">Reserve Stock Issue</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>

                            <div class="col-12 d-none" id="rootCauseRemarkWrap">
                                <label for="hold_issue_remark" class="form-label">Root Cause Remark</label>
                                <input type="text" class="form-control" id="hold_issue_remark" name="issue_remark"
                                    placeholder="Write remark for Other">
                            </div>

                            <div class="col-md-6">
                                <label for="hold_issue_c_action_1" class="form-label">Root Cause Fixed</label>
                                <input type="text" class="form-control" id="hold_issue_c_action_1" name="c_action_1"
                                    list="hold_issue_root_cause_fixed_datalist" placeholder="Select Root Cause Fixed">
                                <datalist id="hold_issue_root_cause_fixed_datalist">
                                    <option value="Mapping Fixed"></option>
                                    <option value="Replacement Entry Fixed"></option>
                                    <option value="FBA Entry Fixed"></option>
                                    <option value="Alternate Entry Fixed"></option>
                                    <option value="Stock Balance Fixed"></option>
                                    <option value="Reserve Stock Fixed"></option>
                                    <option value="Other"></option>
                                </datalist>
                            </div>

                            <div class="col-md-6 d-none" id="cAction1RemarkWrap">
                                <label for="hold_issue_c_action_1_remark" class="form-label">Root Cause Fixed Remark</label>
                                <input type="text" class="form-control" id="hold_issue_c_action_1_remark"
                                    name="c_action_1_remark" placeholder="Write remark for Other">
                            </div>

                            <div class="col-md-6">
                                <label for="hold_issue_department_toggle" class="form-label">Department <span
                                        class="text-danger">*</span></label>
                                <div class="dropdown" id="hold_issue_department_dropdown">
                                    <button class="form-select text-start d-flex align-items-center justify-content-between"
                                        type="button" id="hold_issue_department_toggle" data-bs-toggle="dropdown"
                                        data-bs-auto-close="outside" aria-expanded="false">
                                        <span id="hold_issue_department_label" class="text-truncate">Select department(s)</span>
                                    </button>
                                    <div class="dropdown-menu w-100 p-2" id="hold_issue_department_menu"
                                        aria-labelledby="hold_issue_department_toggle"
                                        style="max-height: 260px; overflow-y: auto;">
                                        {{-- Checkbox items are generated from the hidden select below. --}}
                                    </div>
                                </div>
                                {{-- Hidden backing field; the dropdown checkboxes sync their state here so
                                     all existing save/load/validation logic keeps working unchanged. --}}
                                <select class="d-none" id="hold_issue_department" name="department[]" multiple required>
                                    <option value="Dispatch">Dispatch</option>
                                    <option value="Shipping">Shipping</option>
                                    <option value="Listing">Listing</option>
                                    {{-- Display labels for carrier departments; `value=` stays the same. --}}
                                    <option value="Carrier">Carrier Claims</option>
                                    <option value="Carrier Issue">Carrier Scan Issue</option>
                                    <option value="Customer Care">Customer Care</option>
                                    <option value="Pricing">Pricing</option>
                                    <option value="QC">QC</option>
                                    <option value="Packaging">Packaging</option>
                                    <option value="Orders on Hold">Orders on Hold</option>
                                    <option value="Mapping / Software">Mapping / Software</option>
                                </select>
                                <div class="form-text">Select one or more.</div>
                            </div>

                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="l30HistModal" tabindex="-1" aria-labelledby="l30HistModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <div class="l30-kicker">Last 30 days</div>
                        <h5 class="modal-title" id="l30HistModalLabel">L30 cases</h5>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <div class="l30-theme" role="group" aria-label="Chart appearance">
                            <button type="button" class="l30-theme-btn is-on" data-theme="dark" aria-pressed="true">Dark</button>
                            <button type="button" class="l30-theme-btn" data-theme="light" aria-pressed="false">White</button>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body">
                    <p class="small mb-2" id="l30HistSubtitle"></p>
                    <div class="l30-chart-wrap">
                        <canvas id="l30HistCanvas"></canvas>
                    </div>
                    <div class="l30-hist-list" id="l30HistList"></div>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('script')
    @php($holdBoardQuery = ! empty($holdBoard) ? ['board' => $holdBoard] : [])
    <script>
        (function() {
            const skuSearchUrl = @json(route('customer.care.followups.skus'));
            const skuDetailsUrl = @json(route('customer.care.orders.on.hold.sku.details'));
            const holdBoard = @json($holdBoard ?? '');
            const holdBoardParams = holdBoard ? { board: holdBoard } : {};
            const holdBoardDepartment = @json($holdBoardDepartment ?? '');
            const recordsListUrl = @json(route('customer.care.orders.on.hold.issues.index', $holdBoardQuery));
            const canArchiveRecords = @json(strtolower(trim((string) auth()->user()?->email)) === 'president@5core.com');
            const recordsStoreUrl = @json(route('customer.care.orders.on.hold.issues.store'));
            const recordsUpdateBaseUrl = @json(url('/customer-care/orders-on-hold/issues'));
            const historyListUrl = @json(route('customer.care.orders.on.hold.history.index', $holdBoardQuery));
            const importCsvUrl = @json(route('customer.care.orders.on.hold.issues.import', $holdBoardQuery));
            const shopifyStoreUrl = @json(config('services.shopify.store_url'));
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            function shopifySkuLinkHtml(sku) {
                const s = String(sku || '').trim();
                if (!s || !shopifyStoreUrl) return '';
                const url = 'https://' + shopifyStoreUrl + '/admin/products/inventory?query=' +
                    encodeURIComponent(s);
                return ' <a href="' + url +
                    '" target="_blank" rel="noopener" class="shopify-link-icon" title="View in Shopify"><i class="bi bi-box-arrow-up-right"></i></a>';
            }

            function shopifyCellHtml(sku) {
                const s = String(sku || '').trim();
                if (!s || !shopifyStoreUrl) return '<span class="text-muted">—</span>';
                const url = 'https://' + shopifyStoreUrl + '/admin/products/inventory?query=' +
                    encodeURIComponent(s);
                return '<a href="' + url +
                    '" target="_blank" rel="noopener" class="shopify-link-icon" title="View in Shopify"><i class="bi bi-box-arrow-up-right"></i></a>';
            }

            function skuImageHtml(row) {
                const url = String(row?.image_url || '').trim();
                if (!url) return '<span class="text-muted">—</span>';
                return '<img src="' + escAttr(url) + '" alt="" class="hold-image-full option-zoom" loading="lazy">';
            }

            function mLinkHtml(row) {
                const url = String(row?.m_link || '').trim();
                if (!url) {
                    return '<span class="m-link-none" title="No marketplace Customer Care message link"></span>';
                }
                return '<a href="' + escAttr(url) +
                    '" target="_blank" rel="noopener" class="m-link-icon" title="Open marketplace Customer Care message page"><i class="bi bi-link-45deg"></i></a>';
            }

            const skuInput = document.getElementById('hold_issue_sku');
            const orderNumberInput = document.getElementById('hold_issue_order_number');
            const skuDatalist = document.getElementById('hold_issue_sku_datalist');
            const skuImageWrap = document.getElementById('hold_issue_sku_image_wrap');
            const skuImage = document.getElementById('hold_issue_sku_image');
            const qtyInput = document.getElementById('hold_issue_qty');
            const orderQtyInput = document.getElementById('hold_issue_order_qty');
            const parentInput = document.getElementById('hold_issue_parent');
            const marketplace1Input = document.getElementById('hold_issue_marketplace_1');
            const marketplace2Input = document.getElementById('hold_issue_marketplace_2');
            const whatHappenedInput = document.getElementById('hold_issue_what_happened');
            const issueInput = document.getElementById('hold_issue_text');
            const issueRemarkInput = document.getElementById('hold_issue_remark');
            const rootCauseRemarkWrap = document.getElementById('rootCauseRemarkWrap');
            const action1Input = document.getElementById('hold_issue_action_1');
            const action1RemarkInput = document.getElementById('hold_issue_action_1_remark');
            const action1RemarkWrap = document.getElementById('action1RemarkWrap');
            const replacementTrackingInput = document.getElementById('hold_issue_replacement_tracking');
            const cAction1Input = document.getElementById('hold_issue_c_action_1');
            const cAction1RemarkInput = document.getElementById('hold_issue_c_action_1_remark');
            const cAction1RemarkWrap = document.getElementById('cAction1RemarkWrap');
            const departmentInput = document.getElementById('hold_issue_department');
            const deptFilterSelect = document.getElementById('dept-filter-select');
            const form = document.getElementById('ordersOnHoldIssueForm');
            const alertBox = document.getElementById('ordersOnHoldIssueAlert');
            const tableBody = document.getElementById('hold_issue_table_body');
            const emptyRow = document.getElementById('hold_issue_empty_row');
            const totalCountEl = document.getElementById('hold_issue_total_count');
            const historyTotalCountEl = document.getElementById('hold_issue_history_total_count');
            const modalEl = document.getElementById('ordersOnHoldIssueModal');
            const historyTableBody = document.getElementById('hold_issue_history_table_body');
            const historyEmptyRow = document.getElementById('hold_issue_history_empty_row');
            const historyCard = document.getElementById('holdIssueHistoryCard');
            const btnShowHistory = document.getElementById('btnShowHistory');

            let skuTimer = null;
            let holdIssueRows = [];
            let holdIssueHistoryRows = [];
            let editingIssueId = null;
            let activeDeptFilter = null;

            function parseDepartmentList(val) {
                if (Array.isArray(val)) return val.map(x => String(x).trim()).filter(Boolean);
                if (val === null || val === undefined) return [];
                const s = String(val).trim();
                if (!s) return [];
                if (s.startsWith('[')) {
                    try {
                        const j = JSON.parse(s);
                        return Array.isArray(j) ? j.map(x => String(x).trim()).filter(Boolean) : [];
                    } catch (e) {
                        return [];
                    }
                }
                return [s];
            }

            function rowDepartments(r) {
                if (Array.isArray(r.departments) && r.departments.length) return r.departments;
                return parseDepartmentList(r.department);
            }

            function departmentDisplayHtml(r) {
                const depts = rowDepartments(r);
                if (!depts.length) return '—';
                return escapeHtml(depts.join(', '));
            }

            const CC_ACTION_OPTIONS = ['Pending', 'V/U Offer', 'Refunded', 'V/U Sent'];

            function ccActionValue(row) {
                const v = String(row?.action_1 ?? '').trim();
                return CC_ACTION_OPTIONS.includes(v) ? v : 'Pending';
            }

            function ccActionBgClass(value) {
                switch (String(value || 'Pending').trim()) {
                    case 'V/U Offer':
                        return 'cc-action-bg-offer';
                    case 'Refunded':
                        return 'cc-action-bg-refunded';
                    case 'V/U Sent':
                        return 'cc-action-bg-sent';
                    default:
                        return 'cc-action-bg-pending';
                }
            }

            function ccActionSelectHtml(row) {
                const current = ccActionValue(row);
                let opts = '';
                CC_ACTION_OPTIONS.forEach(o => {
                    opts += '<option value="' + escAttr(o) + '"' + (o === current ? ' selected' : '') + '>' +
                        escapeHtml(o) + '</option>';
                });
                return '<select class="form-select form-select-sm cc-action-select ' + ccActionBgClass(current) +
                    '" data-id="' + escAttr(row.id) + '">' + opts + '</select>';
            }

            function ccHistoryHtml(row) {
                const hist = Array.isArray(row?.cc_action_history) ? row.cc_action_history : [];
                if (!hist.length) return '<span class="text-muted">—</span>';
                const latest = hist[hist.length - 1] || {};
                const v = escapeHtml(latest.value ?? '');
                const by = escapeHtml(latest.by ?? '');
                const at = escapeHtml(latest.at ?? '');
                return '<div class="cc-history-cell">' +
                    '<div class="cc-history-entry"><span class="cc-history-val">' + v +
                    '</span><span class="cc-history-meta">' + by + ' · ' + at + '</span></div>' +
                    '<button type="button" class="btn btn-link btn-sm p-0 cc-history-view-btn" data-id="' + escAttr(
                        row.id) + '">View all (' + hist.length + ')</button>' +
                    '</div>';
            }

            function rowLabel(row) {
                const l = row?.label || {};
                return {
                    alternate_upgrade_done: !!l.alternate_upgrade_done,
                    stock_adjustment_done: !!l.stock_adjustment_done,
                    refunded: !!l.refunded,
                    label_voided: !!l.label_voided,
                };
            }

            function labelDotState(row) {
                const l = rowLabel(row);
                if (l.alternate_upgrade_done && l.stock_adjustment_done) return 'green';
                if (l.refunded && l.label_voided) return 'blue';
                return 'red';
            }

            function labelDotHtml(row) {
                const state = labelDotState(row);
                const cls = state === 'green' ? 'label-dot-green' :
                    (state === 'blue' ? 'label-dot-blue' : 'label-dot-red');
                return '<button type="button" class="label-dot-btn" data-id="' + escAttr(row.id) +
                    '" title="Open label checklist"><span class="label-dot ' + cls + '"></span></button>';
            }

            function createdCellHtml(row) {
                const by = escapeHtml(row.created_by || '—');
                const at = escapeHtml(row.created_at || '');
                return '<div class="created-cell-wrap">' +
                    '<div class="created-by fw-semibold">' + by + '</div>' +
                    '<div class="created-at text-muted">' + at + '</div>' +
                    '<button type="button" class="btn btn-link btn-sm p-0 created-history-btn" data-id="' + escAttr(
                        row.id) + '">View history</button>' +
                    '</div>';
            }

            function rowOptions(row) {
                const o = row?.options || {};
                return {
                    variant_skus: Array.isArray(o.variant_skus) ? o.variant_skus : [],
                    upgrade_skus: Array.isArray(o.upgrade_skus) ? o.upgrade_skus : [],
                    no_options: !!o.no_options,
                };
            }

            function optionsBulbHtml(row) {
                const o = rowOptions(row);
                if (o.no_options) {
                    return '<button type="button" class="options-bulb-btn options-bulb-none" data-id="' + escAttr(row
                        .id) + '" title="No options"><i class="bi bi-x-circle-fill"></i></button>';
                }
                const lit = (o.variant_skus.length || o.upgrade_skus.length) ? ' options-bulb-on' : '';
                return '<button type="button" class="options-bulb-btn' + lit + '" data-id="' + escAttr(row.id) +
                    '" title="Variant / Upgrade SKU options"><i class="bi bi-lightbulb-fill"></i></button>';
            }

            function getDepartmentPayload() {
                if (!departmentInput) return [];
                return Array.from(departmentInput.selectedOptions || []).map(o => o.value.trim()).filter(Boolean);
            }

            function setDepartmentMultiSelect(record) {
                if (!departmentInput) return;
                const depts = rowDepartments(record);
                Array.from(departmentInput.options).forEach(o => {
                    o.selected = depts.includes(o.value);
                });
                syncDepartmentDropdownFromSelect();
            }

            function clearDepartmentMultiSelect() {
                if (!departmentInput) return;
                Array.from(departmentInput.options).forEach(o => {
                    o.selected = holdBoardDepartment !== '' && o.value === holdBoardDepartment;
                });
                syncDepartmentDropdownFromSelect();
            }

            // ── Department dropdown (checkbox menu backed by the hidden <select>) ──
            const departmentMenu = document.getElementById('hold_issue_department_menu');
            const departmentLabel = document.getElementById('hold_issue_department_label');

            function updateDepartmentLabel() {
                if (!departmentLabel || !departmentInput) return;
                const selected = Array.from(departmentInput.selectedOptions || [])
                    .map(o => o.textContent.trim())
                    .filter(Boolean);
                departmentLabel.textContent = selected.length
                    ? selected.join(', ')
                    : 'Select department(s)';
            }

            function buildDepartmentDropdown() {
                if (!departmentMenu || !departmentInput) return;
                departmentMenu.innerHTML = '';
                Array.from(departmentInput.options).forEach((opt, idx) => {
                    const id = 'hold_issue_dept_opt_' + idx;
                    const wrap = document.createElement('div');
                    wrap.className = 'form-check';
                    const input = document.createElement('input');
                    input.className = 'form-check-input';
                    input.type = 'checkbox';
                    input.id = id;
                    input.value = opt.value;
                    input.checked = opt.selected;
                    input.addEventListener('change', () => {
                        opt.selected = input.checked;
                        updateDepartmentLabel();
                    });
                    const label = document.createElement('label');
                    label.className = 'form-check-label w-100';
                    label.setAttribute('for', id);
                    label.textContent = opt.textContent;
                    wrap.appendChild(input);
                    wrap.appendChild(label);
                    departmentMenu.appendChild(wrap);
                });
                updateDepartmentLabel();
            }

            function syncDepartmentDropdownFromSelect() {
                if (!departmentMenu || !departmentInput) return;
                const checkboxes = departmentMenu.querySelectorAll('input[type="checkbox"]');
                checkboxes.forEach((cb, idx) => {
                    const opt = departmentInput.options[idx];
                    if (opt) cb.checked = opt.selected;
                });
                updateDepartmentLabel();
            }

            buildDepartmentDropdown();

            function rowMatchesActiveDeptFilter(r) {
                if (!activeDeptFilter) return true;
                const needle = String(activeDeptFilter).trim().toLowerCase();
                return rowDepartments(r).some(d => String(d).trim().toLowerCase() === needle);
            }

            // SKU and parent are searched on their own fields, so a parent query
            // never matches a SKU that happens to contain the same text.
            let activeSkuQuery = '';
            let activeParentQuery = '';

            function rowMatchesSkuQuery(r) {
                if (!activeSkuQuery) return true;
                return String(r?.sku || '').toLowerCase().includes(activeSkuQuery);
            }

            function rowMatchesParentQuery(r) {
                if (!activeParentQuery) return true;
                return String(r?.parent || '').toLowerCase().includes(activeParentQuery);
            }

            // General search: every word typed must appear somewhere in the row (any column, any
            // text the row carries: order numbers, channels, issue / root-cause text and remarks, CC action
            // and its history, tracking, notes, departments, who created it, linked SKUs ...).
            let activeGeneralTokens = [];

            function rowSearchBlob(r) {
                const parts = [
                    r?.id, r?.sku, r?.parent, r?.order_number, r?.shopify_order_number,
                    r?.order_date, r?.order_date_display, r?.qty, r?.order_qty,
                    r?.marketplace_1, r?.marketplace_2, r?.m_link,
                    r?.what_happened, r?.issue, r?.issue_remark,
                    r?.action_1, r?.action_1_remark, ccActionValue(r),
                    r?.replacement_tracking, r?.c_action_1, r?.c_action_1_remark, r?.close_note,
                    rowDepartments(r).join(' '), r?.created_by, r?.created_at, r?.created_at_raw,
                ];
                const lbl = r?.label || {};
                if (lbl.alternate_upgrade_done) parts.push('alternate upgrade done');
                if (lbl.stock_adjustment_done) parts.push('stock adjustment done');
                if (lbl.refunded) parts.push('refunded');
                if (lbl.label_voided) parts.push('label voided');
                const opt = r?.options || {};
                (opt.variant_skus || []).forEach(v => parts.push(typeof v === 'object' ? Object.values(v || {}).join(' ') : v));
                (opt.upgrade_skus || []).forEach(v => parts.push(typeof v === 'object' ? Object.values(v || {}).join(' ') : v));
                if (opt.no_options) parts.push('no options');
                (Array.isArray(r?.cc_action_history) ? r.cc_action_history : []).forEach(h => {
                    parts.push(h?.value, h?.by, h?.at);
                });
                return parts.filter(p => p !== null && p !== undefined && p !== '').join(' \n ').toLowerCase();
            }

            function rowMatchesGeneralQuery(r) {
                if (!activeGeneralTokens.length) return true;
                const blob = rowSearchBlob(r);
                return activeGeneralTokens.every(t => blob.includes(t));
            }

            // Date range filter on Order Date (falls back to Created date). Bounds are
            // inclusive 'YYYY-MM-DD' strings so plain string comparison works.
            let activeDateRange = { from: '', to: '' };

            function localYmd(d) {
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' +
                    String(d.getDate()).padStart(2, '0');
            }

            function rowDateKey(r) {
                const raw = String(r?.order_date || r?.created_at_raw || '').trim();
                return /^\d{4}-\d{2}-\d{2}/.test(raw) ? raw.slice(0, 10) : '';
            }

            function rowMatchesDateRange(r) {
                const key = rowDateKey(r);
                if (!key) return false;
                if (activeDateRange.from && key < activeDateRange.from) return false;
                if (activeDateRange.to && key > activeDateRange.to) return false;
                return true;
            }

            let activeChannelFilter = '';

            function rowChannel(r) {
                return String(r?.marketplace_1 || '').trim();
            }

            function buildChannelFilter() {
                const select = document.getElementById('channel-filter-select');
                if (!select) return;
                const counts = {};
                const labels = {};
                holdIssueRows.forEach(r => {
                    const ch = rowChannel(r);
                    const key = ch.toLowerCase();
                    counts[key] = (counts[key] || 0) + 1;
                    if (!labels[key]) labels[key] = ch || '(blank)';
                });
                const keys = Object.keys(counts).sort((a, b) => labels[a].localeCompare(labels[b]));
                select.innerHTML = '<option value="">All (' + holdIssueRows.length + ')</option>';
                keys.forEach(key => {
                    const opt = document.createElement('option');
                    opt.value = key === '' ? '__blank__' : key;
                    opt.textContent = labels[key] + ' (' + counts[key] + ')';
                    select.appendChild(opt);
                });
                const stillThere = activeChannelFilter === '' ||
                    Array.from(select.options).some(o => o.value === activeChannelFilter);
                if (!stillThere) activeChannelFilter = '';
                select.value = activeChannelFilter;
            }

            function rowMatchesChannelFilter(r) {
                const key = rowChannel(r).toLowerCase();
                return activeChannelFilter === '__blank__' ? key === '' : key === activeChannelFilter;
            }

            let activeRootCauseFilter = '';
            let activeRootCausePending = false;

            function rowRootCausePending(r) {
                return String(r?.c_action_1 || '').trim() === '';
            }

            function rowRootCause(r) {
                return String(r?.issue || '').trim();
            }

            function buildRootCauseFilter() {
                const select = document.getElementById('root-cause-filter-select');
                if (!select) return;
                const counts = {};
                const labels = {};
                holdIssueRows.forEach(r => {
                    const cause = rowRootCause(r);
                    const key = cause.toLowerCase();
                    counts[key] = (counts[key] || 0) + 1;
                    if (!labels[key]) labels[key] = cause || '(blank)';
                });
                const keys = Object.keys(counts).sort((a, b) => labels[a].localeCompare(labels[b]));
                select.innerHTML = '<option value="">All (' + holdIssueRows.length + ')</option>';
                keys.forEach(key => {
                    const opt = document.createElement('option');
                    opt.value = key === '' ? '__blank__' : key;
                    opt.textContent = labels[key] + ' (' + counts[key] + ')';
                    opt.title = labels[key] + ' (' + counts[key] + ')';
                    select.appendChild(opt);
                });
                const stillThere = activeRootCauseFilter === '' ||
                    Array.from(select.options).some(o => o.value === activeRootCauseFilter);
                if (!stillThere) activeRootCauseFilter = '';
                select.value = activeRootCauseFilter;
            }

            function rowMatchesRootCauseFilter(r) {
                if (!activeRootCauseFilter) return true;
                const key = rowRootCause(r).toLowerCase();
                return activeRootCauseFilter === '__blank__' ? key === '' : key === activeRootCauseFilter;
            }

            function l30Bounds() {
                const today = new Date();
                const start = new Date(today);
                start.setDate(today.getDate() - 29);
                return { from: localYmd(start), to: localYmd(today) };
            }

            function rowsMatchingFilters(includeDate, includePending) {
                let rows = holdIssueRows;
                if (activeChannelFilter) rows = rows.filter(rowMatchesChannelFilter);
                if (activeDeptFilter) rows = rows.filter(rowMatchesActiveDeptFilter);
                if (activeSkuQuery) rows = rows.filter(rowMatchesSkuQuery);
                if (activeParentQuery) rows = rows.filter(rowMatchesParentQuery);
                if (activeGeneralTokens.length) rows = rows.filter(rowMatchesGeneralQuery);
                if (activeRootCauseFilter) rows = rows.filter(rowMatchesRootCauseFilter);
                if (includeDate && (activeDateRange.from || activeDateRange.to)) rows = rows.filter(rowMatchesDateRange);
                if (includePending !== false && activeRootCausePending) rows = rows.filter(rowRootCausePending);
                return rows;
            }

            let holdSort = { key: '', dir: 'asc', type: 'text' };

            function holdSortValue(row, key) {
                switch (key) {
                    case 'id': return Number(row?.id) || 0;
                    case 'image': return String(row?.image_url || '').trim() ? '1' : '0';
                    case 'sku': return String(row?.sku || '');
                    case 'shopify': return String(row?.sku || '');
                    case 'ord': return String(row?.order_number || '');
                    case 'date': return rowDateKey(row);
                    case 'qty': return Number(row?.qty) || 0;
                    case 'oqty': return Number(row?.order_qty) || 0;
                    case 'parent': return String(row?.parent || '');
                    case 'mkt1': return String(row?.marketplace_1 || '');
                    case 'mkt2': return String(row?.marketplace_2 || '');
                    case 'mlink': return String(row?.m_link || '').trim() ? '1' : '0';
                    case 'issue': return String(row?.what_happened || '');
                    case 'options': {
                        const o = rowOptions(row);
                        if (o.no_options) return '0';
                        return (o.variant_skus.length || o.upgrade_skus.length) ? '2' : '1';
                    }
                    case 'label': {
                        const state = labelDotState(row);
                        return state === 'green' ? '2' : (state === 'blue' ? '1' : '0');
                    }
                    case 'history': return Array.isArray(row?.cc_action_history) ? row.cc_action_history.length : 0;
                    case 'root': return String(row?.issue || '');
                    case 'fixed': return String(row?.c_action_1 || '');
                    case 'dept': return rowDepartments(row).join(', ');
                    case 'created': return String(row?.created_at_raw || '');
                    default: return '';
                }
            }

            function applyHoldSort(rows) {
                if (!holdSort.key) return rows;
                const dir = holdSort.dir === 'desc' ? -1 : 1;
                const numeric = holdSort.type === 'num';
                return rows.slice().sort((a, b) => {
                    const av = holdSortValue(a, holdSort.key);
                    const bv = holdSortValue(b, holdSort.key);
                    if (numeric) return (av - bv) * dir;
                    return String(av).localeCompare(String(bv), undefined, { numeric: true, sensitivity: 'base' }) * dir;
                });
            }

            function l30Rows() {
                const bounds = l30Bounds();
                return rowsMatchingFilters(false, false).filter(r => {
                    const key = rowDateKey(r);
                    return key && key >= bounds.from && key <= bounds.to;
                });
            }

            function updateL30Badge() {
                const countEl = document.getElementById('l30_count');
                const badge = document.getElementById('l30Badge');
                const rangeSelect = document.getElementById('orders-hold-date-range');
                if (countEl) countEl.textContent = String(l30Rows().length);
                if (badge) badge.classList.toggle('is-on', rangeSelect && rangeSelect.value === 'l30');
            }

            function updateRcPendingBadge() {
                const countEl = document.getElementById('rc_pending_count');
                const badge = document.getElementById('rcPendingBadge');
                const count = rowsMatchingFilters(true, false).filter(rowRootCausePending).length;
                if (countEl) countEl.textContent = String(count);
                if (badge) badge.classList.toggle('is-on', activeRootCausePending);
            }

            function getFilteredRows() {
                return applyHoldSort(rowsMatchingFilters(true));
            }

            function buildDeptFilters() {
                if (!deptFilterSelect) return;
                const counts = {};
                holdIssueRows.forEach(r => {
                    rowDepartments(r).forEach(d => {
                        if (d) counts[d] = (counts[d] || 0) + 1;
                    });
                });
                const depts = Object.keys(counts).sort();
                const prev = deptFilterSelect.value !== '' ? deptFilterSelect.value : (activeDeptFilter || '');
                deptFilterSelect.innerHTML = '<option value="">All Departments (' + holdIssueRows.length + ')</option>';
                depts.forEach(d => {
                    const opt = document.createElement('option');
                    opt.value = d;
                    opt.textContent = d + ' (' + counts[d] + ')';
                    if (d === prev) opt.selected = true;
                    deptFilterSelect.appendChild(opt);
                });
                if (prev && !Object.prototype.hasOwnProperty.call(counts, prev)) {
                    activeDeptFilter = null;
                    deptFilterSelect.value = '';
                } else if (prev) {
                    activeDeptFilter = prev;
                    deptFilterSelect.value = prev;
                }
            }

            function escAttr(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/"/g, '&quot;')
                    .replace(/</g, '&lt;');
            }

            function showAlert(message, type = 'danger') {
                alertBox.textContent = message;
                alertBox.classList.remove('alert-danger', 'alert-success');
                alertBox.classList.add(type === 'success' ? 'alert-success' : 'alert-danger');
                alertBox.classList.remove('d-none');
            }

            function hideAlert() {
                alertBox.classList.add('d-none');
                alertBox.textContent = '';
            }

            function escapeHtml(value) {
                const el = document.createElement('div');
                el.textContent = String(value ?? '');
                return el.innerHTML;
            }

            function whatHappenedDotHtml(value) {
                const text = String(value || '').trim();
                if (text.toLowerCase() === '0 stock') {
                    return '<span class="what-happened-dot" title="0 Stock"></span>';
                }
                if (text.toLowerCase() === 'damaged') {
                    return '<span class="what-happened-dot what-happened-dot-damaged" title="Damaged"></span>';
                }
                if (text.toLowerCase() === 'mapping') {
                    return '<span class="what-happened-dot what-happened-dot-mapping" title="Mapping"></span>';
                }
                if (text.toLowerCase() === 'notes') {
                    return '<span class="what-happened-dot what-happened-dot-notes" title="Notes"></span>';
                }
                return '—';
            }

            function action1DisplayHtml(value, remark) {
                const action = String(value || '').trim();
                const rmk = String(remark || '').trim();
                if (!action) return '—';
                if (action === 'Other' && rmk) {
                    return escapeHtml(action + ': ' + rmk);
                }
                return escapeHtml(action);
            }

            function rootCauseDisplayHtml(value, remark) {
                const root = String(value || '').trim();
                const rmk = String(remark || '').trim();
                if (!root) return '—';
                if (root === 'Other' && rmk) {
                    return escapeHtml(root + ': ' + rmk);
                }
                return escapeHtml(root);
            }

            function rootCauseFixedDisplayHtml(value, remark) {
                const fixed = String(value || '').trim();
                const rmk = String(remark || '').trim();
                if (!fixed) return '—';
                if (fixed === 'Other' && rmk) {
                    return escapeHtml(fixed + ': ' + rmk);
                }
                return escapeHtml(fixed);
            }

            function resetSkuImage() {
                if (!skuImage || !skuImageWrap) return;
                skuImage.setAttribute('src', '');
                skuImageWrap.classList.add('d-none');
            }

            function setSkuImage(url) {
                if (!skuImage || !skuImageWrap) return;
                const u = String(url || '').trim();
                if (!u) {
                    resetSkuImage();
                    return;
                }
                skuImage.setAttribute('src', u);
                skuImageWrap.classList.remove('d-none');
            }

            function toggleRootCauseRemarkField() {
                const selected = String(issueInput?.value || '').trim();
                const isOther = selected === 'Other';
                if (rootCauseRemarkWrap) {
                    rootCauseRemarkWrap.classList.toggle('d-none', !isOther);
                }
                if (issueRemarkInput) {
                    issueRemarkInput.required = isOther;
                    if (!isOther) issueRemarkInput.value = '';
                }
            }

            function toggleAction1RemarkField() {
                const selected = String(action1Input?.value || '').trim();
                const isOther = selected === 'Other';
                if (action1RemarkWrap) {
                    action1RemarkWrap.classList.toggle('d-none', !isOther);
                }
                if (action1RemarkInput) {
                    action1RemarkInput.required = isOther;
                    if (!isOther) action1RemarkInput.value = '';
                }
            }

            function toggleCAction1RemarkField() {
                const selected = String(cAction1Input?.value || '').trim();
                const isOther = selected === 'Other';
                if (cAction1RemarkWrap) {
                    cAction1RemarkWrap.classList.toggle('d-none', !isOther);
                }
                if (cAction1RemarkInput) {
                    cAction1RemarkInput.required = isOther;
                    if (!isOther) cAction1RemarkInput.value = '';
                }
            }

            function updateTotalCount(shown = holdIssueRows.length) {
                if (!totalCountEl) return;
                const total = holdIssueRows.length;
                totalCountEl.textContent = shown === total ? String(total) : shown + ' / ' + total;
            }

            function renderRows() {
                if (!tableBody) return;

                buildDeptFilters();
                buildChannelFilter();
                buildRootCauseFilter();
                updateL30Badge();
                updateRcPendingBadge();
                const rows = getFilteredRows();

                if (!rows.length) {
                    if (emptyRow) emptyRow.classList.remove('d-none');
                    tableBody.innerHTML = emptyRow ? emptyRow.outerHTML : '';
                    const e = document.getElementById('hold_issue_empty_row');
                    if (e) {
                        e.classList.remove('d-none');
                        const cell = e.querySelector('td');
                        if (cell) {
                            cell.textContent = (activeGeneralTokens.length && (activeDateRange.from || activeDateRange.to))
                                ? 'No match in the selected dates. Set the date filter to "All dates" to search older orders too.'
                                : 'No records found.';
                        }
                    }
                    updateTotalCount(0);
                    return;
                }

                if (emptyRow) emptyRow.classList.add('d-none');

                const dataRowsHtml = rows.map((row, index) => {
                    const buttonsHtml =
                        '<div class="hold-close-actions">' +
                        '<button type="button" class="btn btn-sm hold-action-btn hold-edit-btn" data-id="' + row.id +
                        '" title="Edit"><i class="bi bi-pencil-fill"></i></button>' +
                        (canArchiveRecords ?
                        '<button type="button" class="btn btn-sm hold-action-btn hold-delete-btn" data-id="' + row.id +
                            '" title="Archive"><i class="bi bi-trash-fill"></i></button>' : '') +
                        '</div>';
                    return '<tr>' +
                        '<td>' + escapeHtml(row.id) + '</td>' +
                        '<td class="hold-image-cell">' + skuImageHtml(row) + '</td>' +
                        '<td>' + escapeHtml(row.sku) + '</td>' +
                        '<td>' + shopifyCellHtml(row.sku) + '</td>' +
                        '<td class="order-num-cell">' + (row.order_number ?
                            '<button class="copy-order-btn" data-copy="' + escAttr(row.order_number) +
                            '" title="' + escAttr(row.order_number) +
                            '"><i class="bi bi-clipboard"></i></button><span class="order-num-short">' +
                            escapeHtml(row.order_number) + '</span>' : '—') + '</td>' +
                        '<td class="text-nowrap">' + (row.order_date_display ? escapeHtml(row.order_date_display) : '—') + '</td>' +
                        '<td>' + escapeHtml(row.qty) + '</td>' +
                        '<td>' + escapeHtml(row.order_qty) + '</td>' +
                        '<td class="parent-col">' + escapeHtml(row.parent) + '</td>' +
                        '<td>' + escapeHtml(row.marketplace_1) + '</td>' +
                        '<td>' + escapeHtml(row.marketplace_2) + '</td>' +
                        '<td class="m-link-td">' + mLinkHtml(row) + '</td>' +
                        '<td>' + whatHappenedDotHtml(row.what_happened) + '</td>' +
                        '<td class="options-td">' + optionsBulbHtml(row) + '</td>' +
                        '<td class="cc-action-col">' + ccActionSelectHtml(row) + '</td>' +
                        '<td class="label-td">' + labelDotHtml(row) + '</td>' +
                        '<td class="cc-history-td">' + ccHistoryHtml(row) + '</td>' +                        '<td>' + rootCauseDisplayHtml(row.issue, row.issue_remark) + '</td>' +
                        '<td>' + rootCauseFixedDisplayHtml(row.c_action_1, row.c_action_1_remark) + '</td>' +
                        '<td class="orders-hold-close-cell">' + buttonsHtml + '</td>' +
                        '<td>' + departmentDisplayHtml(row) + '</td>' +
                        '<td class="created-cell">' + createdCellHtml(row) + '</td>' +
                        '</tr>';
                }).join('');

                tableBody.innerHTML = (emptyRow ? emptyRow.outerHTML : '') + dataRowsHtml;
                const nextEmpty = document.getElementById('hold_issue_empty_row');
                if (nextEmpty) nextEmpty.classList.add('d-none');
                updateTotalCount(rows.length);
            }

            function updateHistoryTotalCount() {
                if (historyTotalCountEl) {
                    historyTotalCountEl.textContent = String(holdIssueHistoryRows.length);
                }
            }

            function renderHistoryRows() {
                if (!historyTableBody) return;

                if (!holdIssueHistoryRows.length) {
                    if (historyEmptyRow) historyEmptyRow.classList.remove('d-none');
                    updateHistoryTotalCount();
                    return;
                }

                if (historyEmptyRow) historyEmptyRow.classList.add('d-none');

                const dataRowsHtml = holdIssueHistoryRows.map((row, index) => {
                    return '<tr>' +
                        '<td>' + escapeHtml(row.issue_ref || row.orders_on_hold_issue_id || row.id) + '</td>' +
                        '<td>' + escapeHtml(row.sku) + '</td>' +
                        '<td>' + shopifyCellHtml(row.sku) + '</td>' +
                        '<td>' + escapeHtml(row.qty) + '</td>' +
                        '<td>' + escapeHtml(row.order_qty) + '</td>' +
                        '<td class="parent-col">' + escapeHtml(row.parent) + '</td>' +
                        '<td>' + escapeHtml(row.marketplace_1) + '</td>' +
                        '<td>' + escapeHtml(row.marketplace_2) + '</td>' +
                        '<td>' + whatHappenedDotHtml(row.what_happened) + '</td>' +
                        '<td class="cc-action-col"><span class="badge ' + ccActionBgClass(ccActionValue(row)) +
                        '" style="font-weight:600;">' + escapeHtml(ccActionValue(row)) + '</span></td>' +                        '<td>' + rootCauseDisplayHtml(row.issue, row.issue_remark) + '</td>' +
                        '<td>' + rootCauseFixedDisplayHtml(row.c_action_1, row.c_action_1_remark) + '</td>' +
                        '<td>' + escapeHtml(row.close_note) + '</td>' +
                        '<td>' + escapeHtml(row.event_type) + '</td>' +
                        '<td>' + departmentDisplayHtml(row) + '</td>' +
                        '<td>' + escapeHtml(row.created_by) + '</td>' +
                        '<td>' + escapeHtml(row.logged_at) + '</td>' +
                        '</tr>';
                }).join('');

                historyTableBody.innerHTML = (historyEmptyRow ? historyEmptyRow.outerHTML : '') + dataRowsHtml;
                const nextEmpty = document.getElementById('hold_issue_history_empty_row');
                if (nextEmpty && holdIssueHistoryRows.length) nextEmpty.classList.add('d-none');
                updateHistoryTotalCount();
            }

            function formatDateToMonthDay(dateStr) {
                if (!dateStr) return '';
                const parts = String(dateStr).split(' ')[0].split('-');
                if (parts.length >= 3) {
                    const day = parseInt(parts[0], 10);
                    const monthIndex = parseInt(parts[1], 10) - 1;
                    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                    return day + ' ' + months[monthIndex];
                }
                return dateStr;
            }

            function normalizeRecord(row) {
                return {
                    id: row?.id ?? null,
                    sku: row?.sku ?? '',
                    image_url: row?.image_url ?? '',
                    m_link: row?.m_link ?? '',
                    order_number: row?.order_number ?? '',
                    shopify_order_number: row?.shopify_order_number ?? '',
                    order_date: row?.order_date ?? '',
                    order_date_display: row?.order_date_display ?? '',
                    qty: row?.qty ?? 0,
                    order_qty: row?.order_qty ?? '',
                    parent: row?.parent ?? '',
                    marketplace_1: row?.marketplace_1 ?? '',
                    marketplace_2: row?.marketplace_2 ?? '',
                    what_happened: row?.what_happened ?? '',
                    issue: row?.issue ?? '',
                    issue_remark: row?.issue_remark ?? '',
                    action_1: row?.action_1 ?? '',
                    action_1_remark: row?.action_1_remark ?? '',
                    replacement_tracking: row?.replacement_tracking ?? '',
                    c_action_1: row?.c_action_1 ?? '',
                    c_action_1_remark: row?.c_action_1_remark ?? '',
                    close_note: row?.close_note ?? '',
                    department: row?.department ?? '',
                    departments: Array.isArray(row?.departments) ? row.departments : parseDepartmentList(row?.department),
                    cc_action_history: Array.isArray(row?.cc_action_history) ? row.cc_action_history : [],
                    label: {
                        alternate_upgrade_done: !!(row?.label?.alternate_upgrade_done),
                        stock_adjustment_done: !!(row?.label?.stock_adjustment_done),
                        refunded: !!(row?.label?.refunded),
                        label_voided: !!(row?.label?.label_voided),
                    },
                    options: {
                        variant_skus: Array.isArray(row?.options?.variant_skus) ? row.options.variant_skus : [],
                        upgrade_skus: Array.isArray(row?.options?.upgrade_skus) ? row.options.upgrade_skus : [],
                        no_options: !!(row?.options?.no_options),
                    },
                    created_by: row?.created_by ?? 'System',
                    created_at: formatDateToMonthDay(row?.created_at_display ?? row?.created_at ?? ''),
                    created_at_raw: row?.created_at ?? '',
                };
            }

            function normalizeHistoryRecord(row) {
                return {
                    id: row?.id ?? null,
                    orders_on_hold_issue_id: row?.orders_on_hold_issue_id ?? null,
                    revision_no: row?.revision_no ?? null,
                    issue_ref: row?.issue_ref ?? null,
                    event_type: row?.event_type ?? '',
                    sku: row?.sku ?? '',
                    qty: row?.qty ?? 0,
                    order_qty: row?.order_qty ?? '',
                    parent: row?.parent ?? '',
                    marketplace_1: row?.marketplace_1 ?? '',
                    marketplace_2: row?.marketplace_2 ?? '',
                    what_happened: row?.what_happened ?? '',
                    issue: row?.issue ?? '',
                    issue_remark: row?.issue_remark ?? '',
                    action_1: row?.action_1 ?? '',
                    action_1_remark: row?.action_1_remark ?? '',
                    replacement_tracking: row?.replacement_tracking ?? '',
                    c_action_1: row?.c_action_1 ?? '',
                    c_action_1_remark: row?.c_action_1_remark ?? '',
                    close_note: row?.close_note ?? '',
                    department: row?.department ?? '',
                    departments: Array.isArray(row?.departments) ? row.departments : parseDepartmentList(row?.department),
                    created_by: row?.created_by ?? 'System',
                    logged_at: formatDateToMonthDay(row?.logged_at_display ?? row?.logged_at ?? ''),
                    logged_at_full: row?.logged_at_display ?? row?.logged_at ?? '',
                };
            }

            async function loadHoldIssueRows() {
                try {
                    const response = await fetch(recordsListUrl, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        }
                    });
                    const data = await response.json();
                    holdIssueRows = Array.isArray(data?.data) ? data.data.map(normalizeRecord) : [];
                    renderRows();
                } catch (error) {
                    holdIssueRows = [];
                    renderRows();
                }
            }

            async function loadHoldIssueHistoryRows() {
                try {
                    const response = await fetch(historyListUrl, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        }
                    });
                    const data = await response.json();
                    holdIssueHistoryRows = Array.isArray(data?.data) ? data.data.map(normalizeHistoryRecord) : [];
                    renderHistoryRows();
                } catch (error) {
                    holdIssueHistoryRows = [];
                    renderHistoryRows();
                }
            }

            function resetForm() {
                form.reset();
                editingIssueId = null;
                const submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) submitBtn.textContent = 'Save';
                if (orderNumberInput) orderNumberInput.value = '';
                qtyInput.value = '';
                orderQtyInput.value = '';
                parentInput.value = '';
                resetSkuImage();
                marketplace1Input.value = '';
                marketplace2Input.value = '';
                whatHappenedInput.value = '';
                issueRemarkInput.value = '';
                toggleRootCauseRemarkField();
                action1Input.value = 'Pending';
                action1RemarkInput.value = '';
                toggleAction1RemarkField();
                replacementTrackingInput.value = '';
                cAction1Input.value = '';
                cAction1RemarkInput.value = '';
                toggleCAction1RemarkField();
                clearDepartmentMultiSelect();
                hideAlert();
            }

            function getRecordById(id) {
                const normalizedId = Number(id);
                return holdIssueRows.find(r => Number(r.id) === normalizedId) || null;
            }

            function openEditModal(record) {
                if (!record) return;
                editingIssueId = Number(record.id);
                skuInput.value = record.sku || '';
                if (orderNumberInput) orderNumberInput.value = record.order_number || '';
                qtyInput.value = record.qty ?? '';
                orderQtyInput.value = record.order_qty ?? '';
                parentInput.value = record.parent || '';
                marketplace1Input.value = record.marketplace_1 || '';
                marketplace2Input.value = record.marketplace_2 || '';
                whatHappenedInput.value = record.what_happened || '';
                issueInput.value = record.issue || '';
                issueRemarkInput.value = record.issue_remark || '';
                toggleRootCauseRemarkField();
                action1Input.value = ccActionValue(record);
                action1RemarkInput.value = record.action_1_remark || '';
                toggleAction1RemarkField();
                replacementTrackingInput.value = record.replacement_tracking || '';
                cAction1Input.value = record.c_action_1 || '';
                cAction1RemarkInput.value = record.c_action_1_remark || '';
                toggleCAction1RemarkField();
                setDepartmentMultiSelect(record);
                hideAlert();

                const submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) submitBtn.textContent = 'Update';

                const modalInstance = window.bootstrap?.Modal?.getOrCreateInstance(modalEl);
                if (modalInstance) modalInstance.show();
            }

            async function archiveRecord(recordId) {
                if (!canArchiveRecords) {
                    showAlert('Only president@5core.com can archive records.');
                    return;
                }
                if (!confirm('Archive this record?\nIt will be removed from this list but kept, along with its label, options and CC history.')) return;
                try {
                    const response = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(recordId) + '/archive', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                    });
                    const data = await response.json();
                    if (!response.ok) {
                        showAlert(data?.message || 'Unable to archive record.');
                        return;
                    }
                    holdIssueRows = holdIssueRows.filter(r => Number(r.id) !== Number(recordId));
                    renderRows();
                    loadHoldIssueHistoryRows();
                    showAlert(data?.message || 'Hold issue archived successfully.', 'success');
                } catch (error) {
                    showAlert('Unable to archive record. Please try again.');
                }
            }

            async function refreshSkuSuggestions(query) {
                const q = String(query || '').trim();
                if (q.length < 1) {
                    skuDatalist.innerHTML = '';
                    return;
                }

                try {
                    const response = await fetch(skuSearchUrl + '?q=' + encodeURIComponent(q), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await response.json();
                    const list = Array.isArray(data?.skus) ? data.skus : [];

                    skuDatalist.innerHTML = list.map(item => {
                        const sku = item?.sku ?? '';
                        const parent = item?.parent ?? '';
                        const label = parent ? (parent + ' · ' + sku) : sku;
                        return '<option value="' + escAttr(sku) + '" label="' + escAttr(label) + '"></option>';
                    }).join('');
                } catch (e) {
                    skuDatalist.innerHTML = '';
                }
            }

            async function fillSkuDetails() {
                const sku = skuInput.value.trim();
                qtyInput.value = '';
                parentInput.value = '';
                resetSkuImage();

                if (!sku) return;

                try {
                    const response = await fetch(skuDetailsUrl + '?sku=' + encodeURIComponent(sku), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await response.json();

                    if (!response.ok || !data.found) {
                        return;
                    }

                    qtyInput.value = data.qty ?? 0;
                    parentInput.value = data.parent ?? '';
                    setSkuImage(data.image_url ?? '');
                } catch (e) {
                    // Keep inputs blank on request errors.
                }
            }

            skuInput.addEventListener('input', () => {
                clearTimeout(skuTimer);
                skuTimer = setTimeout(() => refreshSkuSuggestions(skuInput.value), 220);
            });

            skuInput.addEventListener('focus', () => {
                clearTimeout(skuTimer);
                refreshSkuSuggestions(skuInput.value);
            });

            skuInput.addEventListener('change', fillSkuDetails);
            skuInput.addEventListener('blur', fillSkuDetails);

            issueInput.addEventListener('change', toggleRootCauseRemarkField);

            action1Input.addEventListener('change', toggleAction1RemarkField);

            cAction1Input.addEventListener('input', toggleCAction1RemarkField);
            cAction1Input.addEventListener('change', toggleCAction1RemarkField);

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                hideAlert();

                const sku = skuInput.value.trim();
                const issue = issueInput.value.trim();

                if (!sku) {
                    showAlert('SKU is required.');
                    skuInput.focus();
                    return;
                }
                if (!issue) {
                    showAlert('Root Cause Found is required.');
                    issueInput.focus();
                    return;
                }
                if (issueInput.value.trim() === 'Other' && issueRemarkInput.value.trim() === '') {
                    showAlert('Please enter Root Cause remark for Other.');
                    issueRemarkInput.focus();
                    return;
                }
                if (action1Input.value.trim() === 'Other' && action1RemarkInput.value.trim() === '') {
                    showAlert('Please enter Action remark for Other.');
                    action1RemarkInput.focus();
                    return;
                }
                if (cAction1Input.value.trim() === 'Other' && cAction1RemarkInput.value.trim() === '') {
                    showAlert('Please enter Root Cause Fixed remark for Other.');
                    cAction1RemarkInput.focus();
                    return;
                }
                if (getDepartmentPayload().length === 0) {
                    showAlert('Please select at least one Department.');
                    const deptToggle = document.getElementById('hold_issue_department_toggle');
                    if (deptToggle) deptToggle.focus();
                    return;
                }

                try {
                    const payload = {
                        sku: sku,
                        order_number: orderNumberInput ? orderNumberInput.value.trim() : '',
                        qty: qtyInput.value === '' ? 0 : Number(qtyInput.value),
                        order_qty: orderQtyInput.value === '' ? null : Number(orderQtyInput.value),
                        parent: parentInput.value.trim(),
                        marketplace_1: marketplace1Input.value.trim(),
                        marketplace_2: marketplace2Input.value.trim(),
                        what_happened: whatHappenedInput.value.trim(),
                        issue: issue,
                        issue_remark: issueRemarkInput.value.trim(),
                        action_1: action1Input.value.trim(),
                        action_1_remark: action1RemarkInput.value.trim(),
                        replacement_tracking: replacementTrackingInput.value.trim(),
                        c_action_1: cAction1Input.value.trim(),
                        c_action_1_remark: cAction1RemarkInput.value.trim(),
                        department: getDepartmentPayload(),
                        ...holdBoardParams,
                    };

                    const isEdit = editingIssueId !== null;
                    const targetUrl = isEdit
                        ? recordsUpdateBaseUrl + '/' + encodeURIComponent(editingIssueId)
                        : recordsStoreUrl;

                    const response = await fetch(targetUrl, {
                        method: isEdit ? 'PUT' : 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify(payload),
                    });

                    const data = await response.json();

                    if (!response.ok) {
                        if (data?.errors && typeof data.errors === 'object') {
                            const firstKey = Object.keys(data.errors)[0];
                            const firstError = firstKey ? data.errors[firstKey]?.[0] : null;
                            showAlert(firstError || data?.message || 'Unable to save hold issue.');
                            return;
                        }
                        showAlert(data?.message || 'Unable to save hold issue.');
                        return;
                    }

                    if (isEdit) {
                        await loadHoldIssueRows();
                    } else {
                        holdIssueRows.unshift(normalizeRecord(data?.row || {}));
                        renderRows();
                    }
                    loadHoldIssueHistoryRows();
                    showAlert(data?.message || (isEdit ? 'Hold issue updated successfully.' : 'Hold issue saved successfully.'), 'success');

                    const modalInstance = window.bootstrap?.Modal?.getInstance(modalEl);
                    if (modalInstance) {
                        setTimeout(() => {
                            modalInstance.hide();
                        }, 250);
                    }
                } catch (error) {
                    showAlert('Unable to save hold issue. Please try again.');
                }
            });

            tableBody.addEventListener('click', (event) => {
                const editBtn = event.target.closest('.hold-edit-btn');
                if (editBtn) {
                    const record = getRecordById(editBtn.getAttribute('data-id'));
                    openEditModal(record);
                    return;
                }

                const optionsBtn = event.target.closest('.options-bulb-btn');
                if (optionsBtn) {
                    openOptionsModal(optionsBtn.getAttribute('data-id'));
                    return;
                }

                const ccHistBtn = event.target.closest('.cc-history-view-btn');
                if (ccHistBtn) {
                    openCcHistoryModal(ccHistBtn.getAttribute('data-id'));
                    return;
                }

                const createdHistBtn = event.target.closest('.created-history-btn');
                if (createdHistBtn) {
                    openCreatedHistoryModal(createdHistBtn.getAttribute('data-id'));
                    return;
                }

                const copyBtn = event.target.closest('.copy-order-btn');
                if (copyBtn) {
                    const text = copyBtn.getAttribute('data-copy') || '';
                    navigator.clipboard.writeText(text).then(() => {
                        copyBtn.classList.add('copied');
                        copyBtn.innerHTML = '<i class="bi bi-clipboard-check"></i>';
                        setTimeout(() => {
                            copyBtn.classList.remove('copied');
                            copyBtn.innerHTML = '<i class="bi bi-clipboard"></i>';
                        }, 1500);
                    }).catch(() => {
                        const ta = document.createElement('textarea');
                        ta.value = text;
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        document.body.removeChild(ta);
                    });
                    return;
                }

                const labelBtn = event.target.closest('.label-dot-btn');
                if (labelBtn) {
                    openLabelModal(labelBtn.getAttribute('data-id'));
                    return;
                }

                const archiveBtn = event.target.closest('.hold-archive-btn');
                if (archiveBtn) {
                    archiveRecord(archiveBtn.getAttribute('data-id'));
                    return;
                }

                const deleteBtn = event.target.closest('.hold-delete-btn');
                if (deleteBtn) {
                    archiveRecord(deleteBtn.getAttribute('data-id'));
                }
            });

            const labelModalEl = document.getElementById('labelModal');
            let labelEditingId = null;

            function toggleLabelConditionals() {
                const q1 = document.getElementById('label_alternate_upgrade_done');
                const q2wrap = document.getElementById('label_q2_wrap');
                const q2 = document.getElementById('label_stock_adjustment_done');
                const q3 = document.getElementById('label_refunded');
                const q4wrap = document.getElementById('label_q4_wrap');
                const q4 = document.getElementById('label_label_voided');

                // Conditional visibility: Q2 only when Q1, Q4 only when Q3.
                if (q2wrap) q2wrap.classList.toggle('d-none', !q1.checked);
                if (!q1.checked && q2) q2.checked = false;
                if (q4wrap) q4wrap.classList.toggle('d-none', !q3.checked);
                if (!q3.checked && q4) q4.checked = false;

                // Only one set may be active: if Set A (Alternate/Upgrade) is on, lock Set B
                // (Refunded), and vice versa.
                const aActive = q1.checked;
                const bActive = q3.checked;
                q3.disabled = aActive;
                q4.disabled = aActive;
                q1.disabled = bActive;
                q2.disabled = bActive;
            }

            function openLabelModal(id) {
                const rec = holdIssueRows.find(r => Number(r.id) === Number(id));
                if (!rec) return;
                labelEditingId = Number(id);
                const l = rowLabel(rec);
                document.getElementById('label_issue_id').value = id;
                document.getElementById('label_alternate_upgrade_done').checked = l.alternate_upgrade_done;
                document.getElementById('label_stock_adjustment_done').checked = l.stock_adjustment_done;
                document.getElementById('label_refunded').checked = l.refunded;
                document.getElementById('label_label_voided').checked = l.label_voided;
                toggleLabelConditionals();
                document.getElementById('labelModalAlert').classList.add('d-none');
                window.bootstrap?.Modal?.getOrCreateInstance(labelModalEl)?.show();
            }

            document.getElementById('label_alternate_upgrade_done')?.addEventListener('change', function () {
                if (this.checked) {
                    document.getElementById('label_refunded').checked = false;
                    document.getElementById('label_label_voided').checked = false;
                }
                toggleLabelConditionals();
            });
            document.getElementById('label_refunded')?.addEventListener('change', function () {
                if (this.checked) {
                    document.getElementById('label_alternate_upgrade_done').checked = false;
                    document.getElementById('label_stock_adjustment_done').checked = false;
                }
                toggleLabelConditionals();
            });

            function refreshLabelDot(id) {
                const rec = holdIssueRows.find(r => Number(r.id) === Number(id));
                if (!rec) return;
                const btn = tableBody.querySelector('.label-dot-btn[data-id="' + String(id) + '"]');
                const td = btn ? btn.closest('.label-td') : null;
                if (td) td.innerHTML = labelDotHtml(rec);
            }

            document.getElementById('labelSaveBtn')?.addEventListener('click', async () => {
                if (labelEditingId === null) return;
                const payload = {
                    alternate_upgrade_done: document.getElementById('label_alternate_upgrade_done').checked,
                    stock_adjustment_done: document.getElementById('label_stock_adjustment_done').checked,
                    refunded: document.getElementById('label_refunded').checked,
                    label_voided: document.getElementById('label_label_voided').checked,
                };
                const alertEl = document.getElementById('labelModalAlert');
                alertEl.classList.add('d-none');
                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(labelEditingId) +
                        '/label', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: JSON.stringify(payload),
                        });
                    const data = await res.json();
                    if (!res.ok) {
                        alertEl.textContent = data?.message || 'Unable to save label.';
                        alertEl.classList.remove('d-none');
                        return;
                    }
                    const rec = holdIssueRows.find(r => Number(r.id) === Number(labelEditingId));
                    if (rec) rec.label = data.label || payload;
                    refreshLabelDot(labelEditingId);
                    window.bootstrap?.Modal?.getInstance(labelModalEl)?.hide();
                } catch (e) {
                    alertEl.textContent = 'Unable to save label. Please try again.';
                    alertEl.classList.remove('d-none');
                }
            });

            const createdHistoryModalEl = document.getElementById('createdHistoryModal');

            function openCreatedHistoryModal(id) {
                const rec = holdIssueRows.find(r => Number(r.id) === Number(id));
                document.getElementById('created_history_sku').textContent = rec ? (rec.sku || '') : '';
                const events = holdIssueHistoryRows
                    .filter(h => Number(h.orders_on_hold_issue_id) === Number(id));
                const tbody = document.getElementById('created_history_tbody');
                tbody.innerHTML = events.length ? events.map((h, i) => {
                    return '<tr><td>' + (i + 1) + '</td><td>' + escapeHtml(h.event_type || '') + '</td><td>' +
                        escapeHtml(h.created_by || '') + '</td><td>' + escapeHtml(h.logged_at_full || h.logged_at ||
                            '') + '</td></tr>';
                }).join('') : '<tr><td colspan="4" class="text-center text-muted">No history.</td></tr>';
                window.bootstrap?.Modal?.getOrCreateInstance(createdHistoryModalEl)?.show();
            }

            const ccHistoryModalEl = document.getElementById('ccHistoryModal');

            function openCcHistoryModal(id) {
                const rec = holdIssueRows.find(r => Number(r.id) === Number(id));
                if (!rec) return;
                document.getElementById('cc_history_sku').textContent = rec.sku || '';
                const hist = Array.isArray(rec.cc_action_history) ? rec.cc_action_history.slice().reverse() : [];
                const tbody = document.getElementById('cc_history_tbody');
                tbody.innerHTML = hist.length ? hist.map((h, i) => {
                    return '<tr><td>' + (hist.length - i) + '</td><td><span class="badge ' + ccActionBgClass(h
                            ?.value) + '">' + escapeHtml(h?.value ?? '') + '</span></td><td>' + escapeHtml(h?.by ??
                            '') +
                        '</td><td>' + escapeHtml(h?.at ?? '') + '</td></tr>';
                }).join('') : '<tr><td colspan="4" class="text-center text-muted">No history.</td></tr>';
                window.bootstrap?.Modal?.getOrCreateInstance(ccHistoryModalEl)?.show();
            }

            const optionsModalEl = document.getElementById('optionsModal');

            let optionsHoverPreviewEl = null;

            function ensureHoverPreview() {
                if (!optionsHoverPreviewEl) {
                    optionsHoverPreviewEl = document.createElement('img');
                    optionsHoverPreviewEl.id = 'optionsHoverPreview';
                    document.body.appendChild(optionsHoverPreviewEl);
                }
                return optionsHoverPreviewEl;
            }

            function hideHoverPreview() {
                if (optionsHoverPreviewEl) optionsHoverPreviewEl.style.display = 'none';
            }

            function moveHoverPreview(e) {
                if (!optionsHoverPreviewEl || optionsHoverPreviewEl.style.display === 'none') return;
                const pad = 18;
                const w = optionsHoverPreviewEl.offsetWidth || 340;
                const h = optionsHoverPreviewEl.offsetHeight || 340;
                let x = e.clientX + pad;
                let y = e.clientY + pad;
                if (x + w > window.innerWidth) x = e.clientX - w - pad;
                if (y + h > window.innerHeight) y = e.clientY - h - pad;
                optionsHoverPreviewEl.style.left = Math.max(4, x) + 'px';
                optionsHoverPreviewEl.style.top = Math.max(4, y) + 'px';
            }

            function attachImageHoverPreview(container) {
                if (!container) return;
                container.addEventListener('mouseover', (e) => {
                    const img = e.target.closest('img.option-zoom');
                    if (!img) return;
                    const src = img.getAttribute('src');
                    if (!src) return;
                    const p = ensureHoverPreview();
                    p.setAttribute('src', src);
                    p.style.display = 'block';
                });
                container.addEventListener('mousemove', moveHoverPreview);
                container.addEventListener('mouseout', (e) => {
                    if (e.target.closest('img.option-zoom')) hideHoverPreview();
                });
            }

            attachImageHoverPreview(optionsModalEl);
            attachImageHoverPreview(tableBody);
            optionsModalEl?.addEventListener('hidden.bs.modal', hideHoverPreview);

            let optionsEditingId = null;
            let optionsCanEdit = false;
            let optionsVariants = [];
            let optionsUpgrades = [];
            let optionsSkuTimer = null;

            function optionsInvDisplay(inv) {
                if (inv === null || inv === undefined || inv === '') return '—';
                const n = Number(inv);
                return Number.isFinite(n) ? String(n) : '—';
            }

            function optionItemRowHtml(item, type, idx) {
                const url = String(item?.image_url || '').trim();
                const img = url ?
                    '<img src="' + escAttr(url) + '" alt="" class="sku-thumb option-zoom">' :
                    '<span class="text-muted">—</span>';
                const remove = optionsCanEdit ?
                    '<button type="button" class="btn btn-sm btn-link text-danger p-0 options-remove-btn" data-type="' +
                    type + '" data-idx="' + idx + '" title="Remove"><i class="bi bi-x-circle-fill"></i></button>' : '';
                return '<tr><td>' + img + '</td><td>' + escapeHtml(item.sku) + shopifySkuLinkHtml(item.sku) +
                    '</td><td>' + optionsInvDisplay(item.inv) + '</td><td class="text-center">' + remove + '</td></tr>';
            }

            function renderOptionItems() {
                const vt = document.getElementById('options_variant_tbody');
                const ut = document.getElementById('options_upgrade_tbody');
                if (vt) vt.innerHTML = optionsVariants.length ? optionsVariants.map((it, i) => optionItemRowHtml(it,
                    'variant', i)).join('') : '<tr><td colspan="4" class="text-center text-muted">None added.</td></tr>';
                if (ut) ut.innerHTML = optionsUpgrades.length ? optionsUpgrades.map((it, i) => optionItemRowHtml(it,
                    'upgrade', i)).join('') : '<tr><td colspan="4" class="text-center text-muted">None added.</td></tr>';
            }

            function applyOptionsEditPermission() {
                const noOptCb = document.getElementById('options_no_options');
                const noOpt = !!(noOptCb && noOptCb.checked);
                ['variant_add_row', 'upgrade_add_row'].forEach(id => {
                    const el = document.getElementById(id);
                    if (el) el.classList.toggle('d-none', !optionsCanEdit || noOpt);
                });
                const saveBtn = document.getElementById('optionsSaveBtn');
                if (saveBtn) saveBtn.classList.toggle('d-none', !optionsCanEdit);
                const note = document.getElementById('optionsReadonlyNote');
                if (note) note.classList.toggle('d-none', optionsCanEdit);
                if (noOptCb) noOptCb.disabled = !optionsCanEdit;
            }

            document.getElementById('options_no_options')?.addEventListener('change', function () {
                if (this.checked) {
                    optionsVariants = [];
                    optionsUpgrades = [];
                    renderOptionItems();
                }
                applyOptionsEditPermission();
            });

            async function openOptionsModal(id) {
                const rec = holdIssueRows.find(r => Number(r.id) === Number(id));
                if (!rec) return;
                optionsEditingId = Number(id);
                optionsVariants = [];
                optionsUpgrades = [];
                optionsCanEdit = false;
                document.getElementById('options_issue_id').value = id;
                document.getElementById('options_sku_display').value = rec.sku || '';
                const optImgWrap = document.getElementById('options_sku_image_wrap');
                const optImg = document.getElementById('options_sku_image');
                const optUrl = String(rec.image_url || '').trim();
                if (optImg && optImgWrap) {
                    if (optUrl) {
                        optImg.setAttribute('src', optUrl);
                        optImgWrap.classList.remove('d-none');
                    } else {
                        optImg.setAttribute('src', '');
                        optImgWrap.classList.add('d-none');
                    }
                }
                document.getElementById('optionsModalAlert').classList.add('d-none');
                document.getElementById('options_variant_input').value = '';
                document.getElementById('options_upgrade_input').value = '';
                document.getElementById('options_no_options').checked = false;
                applyOptionsEditPermission();
                renderOptionItems();
                window.bootstrap?.Modal?.getOrCreateInstance(optionsModalEl)?.show();
                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(id) + '/options', {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await res.json();
                    optionsCanEdit = !!data.can_edit;
                    optionsVariants = Array.isArray(data.variants) ? data.variants : [];
                    optionsUpgrades = Array.isArray(data.upgrades) ? data.upgrades : [];
                    document.getElementById('options_no_options').checked = !!data.no_options;
                    applyOptionsEditPermission();
                    renderOptionItems();
                } catch (e) {}
            }

            function refreshOptionsBulb(id) {
                const rec = holdIssueRows.find(r => Number(r.id) === Number(id));
                if (!rec) return;
                const btn = tableBody.querySelector('.options-bulb-btn[data-id="' + String(id) + '"]');
                const td = btn ? btn.closest('td') : null;
                if (td) td.innerHTML = optionsBulbHtml(rec);
            }

            async function refreshOptionsSkuSuggestions(q) {
                const dl = document.getElementById('options_sku_datalist');
                if (!dl) return;
                const term = String(q || '').trim();
                if (term.length < 1) {
                    dl.innerHTML = '';
                    return;
                }
                try {
                    const res = await fetch(skuSearchUrl + '?q=' + encodeURIComponent(term), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await res.json();
                    const list = Array.isArray(data?.skus) ? data.skus : [];
                    dl.innerHTML = list.map(it => '<option value="' + escAttr(it?.sku ?? '') + '"></option>').join('');
                } catch (e) {
                    dl.innerHTML = '';
                }
            }

            async function addOptionSku(type) {
                if (!optionsCanEdit) return;
                const input = document.getElementById(type === 'variant' ? 'options_variant_input' :
                    'options_upgrade_input');
                const sku = (input?.value || '').trim();
                if (!sku) return;
                const list = type === 'variant' ? optionsVariants : optionsUpgrades;
                if (list.some(x => String(x.sku).toLowerCase() === sku.toLowerCase())) {
                    input.value = '';
                    return;
                }
                let item = {
                    sku: sku,
                    inv: null,
                    image_url: null
                };
                try {
                    const res = await fetch(skuDetailsUrl + '?sku=' + encodeURIComponent(sku), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await res.json();
                    if (data && data.found) {
                        item = {
                            sku: data.sku || sku,
                            inv: data.qty ?? null,
                            image_url: data.image_url ?? null
                        };
                    }
                } catch (e) {}
                list.push(item);
                input.value = '';
                renderOptionItems();
            }

            document.getElementById('options_variant_input')?.addEventListener('input', () => {
                clearTimeout(optionsSkuTimer);
                optionsSkuTimer = setTimeout(() => refreshOptionsSkuSuggestions(document.getElementById(
                    'options_variant_input').value), 220);
            });
            document.getElementById('options_upgrade_input')?.addEventListener('input', () => {
                clearTimeout(optionsSkuTimer);
                optionsSkuTimer = setTimeout(() => refreshOptionsSkuSuggestions(document.getElementById(
                    'options_upgrade_input').value), 220);
            });
            document.getElementById('options_variant_add_btn')?.addEventListener('click', () => addOptionSku(
                'variant'));
            document.getElementById('options_upgrade_add_btn')?.addEventListener('click', () => addOptionSku(
                'upgrade'));
            ['options_variant_input', 'options_upgrade_input'].forEach(id => {
                document.getElementById(id)?.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        addOptionSku(id === 'options_variant_input' ? 'variant' : 'upgrade');
                    }
                });
            });
            optionsModalEl?.addEventListener('click', (event) => {
                const rm = event.target.closest('.options-remove-btn');
                if (!rm || !optionsCanEdit) return;
                const type = rm.getAttribute('data-type');
                const idx = parseInt(rm.getAttribute('data-idx'), 10);
                const list = type === 'variant' ? optionsVariants : optionsUpgrades;
                if (idx >= 0 && idx < list.length) {
                    list.splice(idx, 1);
                    renderOptionItems();
                }
            });

            document.getElementById('optionsSaveBtn')?.addEventListener('click', async () => {
                if (optionsEditingId === null || !optionsCanEdit) return;
                const payload = {
                    variant_skus: optionsVariants.map(x => x.sku),
                    upgrade_skus: optionsUpgrades.map(x => x.sku),
                    no_options: document.getElementById('options_no_options').checked,
                };
                const alertEl = document.getElementById('optionsModalAlert');
                alertEl.classList.add('d-none');
                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(optionsEditingId) +
                        '/options', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: JSON.stringify(payload),
                        });
                    const data = await res.json();
                    if (!res.ok) {
                        alertEl.textContent = data?.message || 'Unable to save options.';
                        alertEl.classList.remove('d-none');
                        return;
                    }
                    const rec = holdIssueRows.find(r => Number(r.id) === Number(optionsEditingId));
                    if (rec) rec.options = data.options || {
                        variant_skus: payload.variant_skus,
                        upgrade_skus: payload.upgrade_skus
                    };
                    refreshOptionsBulb(optionsEditingId);
                    window.bootstrap?.Modal?.getInstance(optionsModalEl)?.hide();
                } catch (e) {
                    alertEl.textContent = 'Unable to save options. Please try again.';
                    alertEl.classList.remove('d-none');
                }
            });

            function applyCcActionBg(sel, value) {
                sel.classList.remove('cc-action-bg-pending', 'cc-action-bg-offer', 'cc-action-bg-refunded',
                    'cc-action-bg-sent');
                sel.classList.add(ccActionBgClass(value));
            }

            tableBody.addEventListener('change', async (event) => {
                const sel = event.target.closest('.cc-action-select');
                if (!sel) return;

                const id = sel.getAttribute('data-id');
                const newVal = sel.value;
                const rec = holdIssueRows.find(r => Number(r.id) === Number(id));
                applyCcActionBg(sel, newVal);

                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(id) + '/cc-action', {
                        method: 'PATCH',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            cc_action: newVal
                        }),
                    });
                    const data = await res.json();
                    if (!res.ok) {
                        if (rec) {
                            sel.value = ccActionValue(rec);
                            applyCcActionBg(sel, ccActionValue(rec));
                        }
                        return;
                    }
                    if (rec) {
                        rec.action_1 = data.cc_action ?? (newVal === 'Pending' ? '' : newVal);
                        if (Array.isArray(data.cc_action_history)) {
                            rec.cc_action_history = data.cc_action_history;
                        }
                        const tr = sel.closest('tr');
                        const histTd = tr ? tr.querySelector('.cc-history-td') : null;
                        if (histTd) histTd.innerHTML = ccHistoryHtml(rec);
                    }
                } catch (e) {
                    if (rec) {
                        sel.value = ccActionValue(rec);
                        applyCcActionBg(sel, ccActionValue(rec));
                    }
                }
            });

            deptFilterSelect?.addEventListener('change', (e) => {
                activeDeptFilter = e.target.value || null;
                renderRows();
            });

            (function setupOrdersHoldSearch() {
                const skuInput = document.getElementById('orders-hold-sku-search');
                const parentInput = document.getElementById('orders-hold-parent-search');
                const generalInput = document.getElementById('orders-hold-general-search');
                let searchTimer = null;
                const apply = () => {
                    const sku = String(skuInput?.value || '').trim().toLowerCase();
                    const parent = String(parentInput?.value || '').trim().toLowerCase();
                    const tokens = String(generalInput?.value || '').toLowerCase().split(/\s+/).filter(Boolean);
                    if (sku === activeSkuQuery && parent === activeParentQuery
                        && tokens.join(' ') === activeGeneralTokens.join(' ')) return;
                    activeSkuQuery = sku;
                    activeParentQuery = parent;
                    activeGeneralTokens = tokens;
                    renderRows();
                };
                [generalInput, skuInput, parentInput].forEach(input => {
                    if (!input) return;
                    input.addEventListener('input', () => {
                    if (searchTimer) clearTimeout(searchTimer);
                    searchTimer = setTimeout(apply, 120);
                });
                    input.addEventListener('search', apply);
                });
            })();

            (function initChannelFilter() {
                const select = document.getElementById('channel-filter-select');
                if (!select) return;
                select.addEventListener('click', e => e.stopPropagation());
                select.addEventListener('change', () => {
                    activeChannelFilter = select.value;
                    renderRows();
                });
            })();

            (function initHoldSort() {
                const headers = document.querySelectorAll('#ordersHoldTable thead th.hold-sort');
                headers.forEach(th => {
                    th.addEventListener('click', (e) => {
                        if (e.target.closest('select, option, button, input, a')) return;
                        const key = th.getAttribute('data-sort') || '';
                        if (!key) return;
                        if (holdSort.key === key) holdSort.dir = holdSort.dir === 'asc' ? 'desc' : 'asc';
                        else {
                            holdSort.key = key;
                            holdSort.dir = 'asc';
                            holdSort.type = th.getAttribute('data-type') || 'text';
                        }
                        headers.forEach(el => {
                            el.classList.remove('is-asc', 'is-desc');
                            el.removeAttribute('aria-sort');
                        });
                        th.classList.add(holdSort.dir === 'asc' ? 'is-asc' : 'is-desc');
                        th.setAttribute('aria-sort', holdSort.dir === 'asc' ? 'ascending' : 'descending');
                        renderRows();
                    });
                });
            })();

            (function initRootCauseFilter() {
                const select = document.getElementById('root-cause-filter-select');
                if (!select) return;
                select.addEventListener('click', e => e.stopPropagation());
                select.addEventListener('change', () => {
                    activeRootCauseFilter = select.value;
                    renderRows();
                });
            })();

            (function initDateRangeFilter() {
                const rangeSelect = document.getElementById('orders-hold-date-range');
                const customWrap = document.getElementById('orders-hold-date-custom');
                const fromInput = document.getElementById('orders-hold-date-from');
                const toInput = document.getElementById('orders-hold-date-to');
                if (!rangeSelect || !customWrap || !fromInput || !toInput) return;

                const apply = () => {
                    const mode = rangeSelect.value;
                    customWrap.classList.toggle('d-none', mode !== 'custom');
                    customWrap.classList.toggle('d-flex', mode === 'custom');
                    if (mode === 'l30') {
                        const today = new Date();
                        const start = new Date(today);
                        start.setDate(today.getDate() - 29);
                        activeDateRange = { from: localYmd(start), to: localYmd(today) };
                    } else if (mode === 'custom') {
                        let from = fromInput.value || '';
                        let to = toInput.value || '';
                        if (from && to && from > to) [from, to] = [to, from];
                        activeDateRange = { from, to };
                    } else {
                        activeDateRange = { from: '', to: '' };
                    }
                    renderRows();
                };

                rangeSelect.addEventListener('change', () => {
                    if (rangeSelect.value === 'custom' && !fromInput.value && !toInput.value) {
                        const today = new Date();
                        const start = new Date(today);
                        start.setDate(today.getDate() - 29);
                        fromInput.value = localYmd(start);
                        toInput.value = localYmd(today);
                    }
                    apply();
                });
                fromInput.addEventListener('change', apply);
                toInput.addEventListener('change', apply);
                rangeSelect.value = 'l30';
                apply();
            })();

            (function initRcPendingBadge() {
                const badge = document.getElementById('rcPendingBadge');
                if (!badge) return;
                const toggle = () => {
                    activeRootCausePending = !activeRootCausePending;
                    renderRows();
                };
                badge.addEventListener('click', toggle);
                badge.addEventListener('keydown', (e) => {
                    if (e.key !== 'Enter' && e.key !== ' ') return;
                    e.preventDefault();
                    toggle();
                });
            })();

            (function initL30History() {
                const dot = document.getElementById('l30HistDot');
                const modalEl = document.getElementById('l30HistModal');
                const canvas = document.getElementById('l30HistCanvas');
                const subtitle = document.getElementById('l30HistSubtitle');
                const list = document.getElementById('l30HistList');
                const badge = document.getElementById('l30Badge');
                const rangeSelect = document.getElementById('orders-hold-date-range');
                if (!dot || !modalEl || !canvas || !list) return;

                let frame = 0;
                let running = false;
                let snapshot = null;
                let light = false;
                try { light = localStorage.getItem('ordersHoldL30Theme') === 'light'; } catch (e) {}
                const themeBtns = modalEl.querySelectorAll('.l30-theme-btn');

                function applyTheme() {
                    modalEl.classList.toggle('l30-light', light);
                    themeBtns.forEach(btn => {
                        const on = (btn.getAttribute('data-theme') === 'light') === light;
                        btn.classList.toggle('is-on', on);
                        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                    });
                }

                applyTheme();
                themeBtns.forEach(btn => {
                    btn.addEventListener('click', () => {
                        light = btn.getAttribute('data-theme') === 'light';
                        try { localStorage.setItem('ordersHoldL30Theme', light ? 'light' : 'dark'); } catch (e) {}
                        applyTheme();
                    });
                });

                function prettyDay(ymd) {
                    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                    const parts = ymd.split('-');
                    return Number(parts[2]) + ' ' + months[Number(parts[1]) - 1];
                }

                function ymdToDate(ymd) {
                    const [y, m, d] = ymd.split('-').map(Number);
                    return new Date(y, m - 1, d);
                }

                function buildSnapshot() {
                    const bounds = l30Bounds();
                    const rows = l30Rows();
                    const byDay = {};
                    rows.forEach(r => {
                        const key = rowDateKey(r);
                        if (!key) return;
                        if (!byDay[key]) byDay[key] = [];
                        byDay[key].push(r);
                    });
                    const days = [];
                    for (let d = ymdToDate(bounds.from), end = ymdToDate(bounds.to); d <= end; d.setDate(d.getDate() + 1)) {
                        const key = localYmd(d);
                        days.push({ key: key, rows: byDay[key] || [] });
                    }
                    return { bounds: bounds, rows: rows, days: days };
                }

                function smooth(pts) {
                    if (pts.length < 3) return pts.slice();
                    const out = [];
                    for (let i = 0; i < pts.length - 1; i++) {
                        const p0 = pts[Math.max(0, i - 1)];
                        const p1 = pts[i];
                        const p2 = pts[i + 1];
                        const p3 = pts[Math.min(pts.length - 1, i + 2)];
                        for (let s = 0; s < 8; s++) {
                            const t = s / 8;
                            const t2 = t * t;
                            const t3 = t2 * t;
                            out.push({
                                x: 0.5 * ((2 * p1.x) + (-p0.x + p2.x) * t + (2 * p0.x - 5 * p1.x + 4 * p2.x - p3.x) * t2 + (-p0.x + 3 * p1.x - 3 * p2.x + p3.x) * t3),
                                y: 0.5 * ((2 * p1.y) + (-p0.y + p2.y) * t + (2 * p0.y - 5 * p1.y + 4 * p2.y - p3.y) * t2 + (-p0.y + 3 * p1.y - 3 * p2.y + p3.y) * t3),
                            });
                        }
                    }
                    out.push(pts[pts.length - 1]);
                    return out;
                }

                function pointAlong(pts, t) {
                    let total = 0;
                    const lens = [];
                    for (let i = 1; i < pts.length; i++) {
                        const len = Math.hypot(pts[i].x - pts[i - 1].x, pts[i].y - pts[i - 1].y);
                        lens.push(len);
                        total += len;
                    }
                    if (!total) return pts[0];
                    let dist = (t % 1) * total;
                    for (let i = 1; i < pts.length; i++) {
                        const len = lens[i - 1];
                        if (dist <= len || i === pts.length - 1) {
                            const p = len ? Math.min(1, dist / len) : 0;
                            return {
                                x: pts[i - 1].x + (pts[i].x - pts[i - 1].x) * p,
                                y: pts[i - 1].y + (pts[i].y - pts[i - 1].y) * p,
                            };
                        }
                        dist -= len;
                    }
                    return pts[pts.length - 1];
                }

                function draw(progress) {
                    const s = snapshot;
                    if (!s) return;
                    const dpr = window.devicePixelRatio || 1;
                    const wrap = canvas.parentElement;
                    const w = wrap.clientWidth || 640;
                    const h = wrap.clientHeight || 240;
                    canvas.width = Math.max(1, Math.floor(w * dpr));
                    canvas.height = Math.max(1, Math.floor(h * dpr));
                    const ctx = canvas.getContext('2d');
                    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                    ctx.clearRect(0, 0, w, h);

                    const pad = { l: 34, r: 16, t: 16, b: 28 };
                    const plotW = Math.max(1, w - pad.l - pad.r);
                    const plotH = Math.max(1, h - pad.t - pad.b);
                    const values = s.days.map(d => d.rows.length);
                    const max = Math.max(1, ...values);
                    const n = values.length || 1;
                    const pts = values.map((v, i) => ({
                        x: pad.l + (n === 1 ? plotW / 2 : (plotW * i) / (n - 1)),
                        y: pad.t + plotH - (v / max) * (plotH - 8) - 4,
                    }));
                    const curve = smooth(pts);
                    const floor = pad.t + plotH;

                    ctx.strokeStyle = light ? 'rgba(24, 24, 27, .1)' : 'rgba(255,255,255,.08)';
                    ctx.lineWidth = 1;
                    ctx.font = '11px system-ui, sans-serif';
                    ctx.fillStyle = light ? '#64748b' : '#a1a1aa';
                    ctx.textAlign = 'right';
                    ctx.textBaseline = 'middle';
                    for (let g = 0; g <= 3; g++) {
                        const y = pad.t + (plotH * g) / 3;
                        ctx.beginPath();
                        ctx.moveTo(pad.l, y);
                        ctx.lineTo(w - pad.r, y);
                        ctx.stroke();
                        ctx.fillText(String(Math.round(max * (1 - g / 3))), pad.l - 6, y);
                    }

                    const clampY = y => Math.min(floor, Math.max(pad.t, y));
                    ctx.beginPath();
                    curve.forEach((p, i) => {
                        const y = clampY(p.y);
                        if (i) ctx.lineTo(p.x, y);
                        else ctx.moveTo(p.x, y);
                    });
                    ctx.lineTo(pts[pts.length - 1].x, floor);
                    ctx.lineTo(pts[0].x, floor);
                    ctx.closePath();
                    const fill = ctx.createLinearGradient(0, pad.t, 0, floor);
                    fill.addColorStop(0, light ? 'rgba(219, 39, 119, .28)' : 'rgba(232, 121, 249, .5)');
                    fill.addColorStop(0.55, light ? 'rgba(8, 145, 178, .12)' : 'rgba(34, 211, 238, .18)');
                    fill.addColorStop(1, 'rgba(34, 211, 238, 0)');
                    ctx.fillStyle = fill;
                    ctx.fill();

                    ctx.beginPath();
                    curve.forEach((p, i) => {
                        const y = clampY(p.y);
                        if (i) ctx.lineTo(p.x, y);
                        else ctx.moveTo(p.x, y);
                    });
                    const stroke = ctx.createLinearGradient(pad.l, 0, w - pad.r, 0);
                    stroke.addColorStop(0, light ? '#0891b2' : '#22d3ee');
                    stroke.addColorStop(1, light ? '#db2777' : '#e879f9');
                    ctx.strokeStyle = stroke;
                    ctx.lineWidth = 3;
                    ctx.lineJoin = 'round';
                    ctx.lineCap = 'round';
                    ctx.shadowColor = light ? 'rgba(219, 39, 119, .35)' : 'rgba(232, 121, 249, .85)';
                    ctx.shadowBlur = 14;
                    ctx.stroke();
                    ctx.shadowBlur = 0;

                    const orb = pointAlong(curve, progress);
                    orb.y = clampY(orb.y);
                    const glow = ctx.createRadialGradient(orb.x, orb.y, 0, orb.x, orb.y, 18);
                    glow.addColorStop(0, '#ffffff');
                    glow.addColorStop(0.28, '#f9a8d4');
                    glow.addColorStop(1, 'rgba(249, 168, 212, 0)');
                    ctx.fillStyle = glow;
                    ctx.beginPath();
                    ctx.arc(orb.x, orb.y, 18, 0, Math.PI * 2);
                    ctx.fill();

                    ctx.fillStyle = light ? '#475569' : '#d4d4d8';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'alphabetic';
                    s.days.forEach((day, i) => {
                        if (i % 5 !== 0 && i !== s.days.length - 1) return;
                        ctx.fillText(prettyDay(day.key), pts[i].x, h - 8);
                    });
                }

                function renderList() {
                    const s = snapshot;
                    if (!s || !subtitle) return;
                    const fmt = ymd => prettyDay(ymd) + ' ' + ymd.slice(0, 4);
                    subtitle.textContent = s.rows.length + ' case(s) from ' + fmt(s.bounds.from) + ' to ' + fmt(s.bounds.to) +
                        '. SKU, parent, channel, department and root cause filters apply.';
                    const days = s.days.filter(d => d.rows.length).slice().reverse();
                    if (!days.length) {
                        list.innerHTML = '<div class="l30-empty">No L30 cases for the current filters.</div>';
                        return;
                    }
                    list.innerHTML = days.map(day => {
                        const cases = day.rows.map(r => {
                            const bits = [String(r.sku || '').trim(), String(r.parent || '').trim(), rowRootCause(r)].filter(Boolean);
                            return '<div class="l30-case">' + escapeHtml(bits.join(' · ') || '—') + '</div>';
                        }).join('');
                        return '<div class="l30-day"><div class="l30-day-head"><span>' + escapeHtml(prettyDay(day.key)) +
                            '</span><span class="l30-count-pill">' + day.rows.length + '</span></div>' + cases + '</div>';
                    }).join('');
                }

                function tick(ts) {
                    if (!running) return;
                    draw(((ts || 0) % 7000) / 7000);
                    frame = requestAnimationFrame(tick);
                }

                function start() {
                    snapshot = buildSnapshot();
                    renderList();
                    running = true;
                    cancelAnimationFrame(frame);
                    frame = requestAnimationFrame(tick);
                }

                function stop() {
                    running = false;
                    cancelAnimationFrame(frame);
                }

                dot.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    const modal = window.bootstrap?.Modal?.getOrCreateInstance(modalEl);
                    if (modal) modal.show();
                    else showAlert('Could not open the L30 history. Please reload the page.');
                });
                modalEl.addEventListener('shown.bs.modal', start);
                modalEl.addEventListener('hidden.bs.modal', stop);

                if (badge && rangeSelect) {
                    const toggle = () => {
                        rangeSelect.value = rangeSelect.value === 'l30' ? '' : 'l30';
                        rangeSelect.dispatchEvent(new Event('change'));
                    };
                    badge.addEventListener('click', (e) => {
                        if (e.target.closest('#l30HistDot')) return;
                        toggle();
                    });
                    badge.addEventListener('keydown', (e) => {
                        if (e.target !== badge) return;
                        if (e.key !== 'Enter' && e.key !== ' ') return;
                        e.preventDefault();
                        toggle();
                    });
                }
            })();

            btnShowHistory.addEventListener('click', () => {
                historyCard.classList.remove('d-none');
                loadHoldIssueHistoryRows();
                historyCard.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            });

            document.getElementById('btnExportCsv').addEventListener('click', () => {
                function csvEscape(val) {
                    const str = String(val ?? '').replace(/"/g, '""');
                    return /[",\n\r]/.test(str) ? `"${str}"` : str;
                }

                function buildCsv(headers, rows) {
                    const lines = [headers.map(csvEscape).join(',')];
                    rows.forEach(r => lines.push(r.map(csvEscape).join(',')));
                    return lines.join('\r\n');
                }

                function downloadCsv(content, filename) {
                    const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = filename;
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    URL.revokeObjectURL(url);
                }

                const activeHeaders = ['#', 'SKU', 'Ord', 'Order Date', 'QTY', 'Order QTY', 'Parent', 'MKT1', 'MKT2',
                    'Issue?', 'CC Action', 'CC History', 'Action Remark', 'Replacement Tracking',
                    'Root Cause Found', 'Root Cause Remark', 'Root Cause Fixed',
                    'Root Cause Fixed Remark', 'Department', 'Created By', 'Created At'];
                const activeData = getFilteredRows().map(r => [
                    r.id, r.sku, r.order_number, r.order_date_display || '', r.qty, r.order_qty, r.parent,
                    r.marketplace_1, r.marketplace_2, r.what_happened,
                    ccActionValue(r),
                    (Array.isArray(r.cc_action_history) ? r.cc_action_history : []).map(h => (h.value || '') +
                        ' (' + (h.by || '') + ' ' + (h.at || '') + ')').join(' | '),
                    r.action_1_remark, r.replacement_tracking,
                    r.issue, r.issue_remark, r.c_action_1, r.c_action_1_remark,
                    rowDepartments(r).join(', '), r.created_by, r.created_at
                ]);

                const dateStr = new Date().toISOString().slice(0, 10);
                downloadCsv(buildCsv(activeHeaders, activeData), `orders_on_hold_active_${dateStr}.csv`);
            });

            document.getElementById('btnImportCsv').addEventListener('click', () => {
                document.getElementById('importCsvFile').value = '';
                document.getElementById('importCsvAlert').className = 'd-none mb-3';
                document.getElementById('importCsvAlert').innerHTML = '';
                document.getElementById('importCsvProgress').classList.add('d-none');
                document.getElementById('importCsvErrors').classList.add('d-none');
                document.getElementById('importCsvErrorList').innerHTML = '';
                new bootstrap.Modal(document.getElementById('importCsvModal')).show();
            });

            document.getElementById('importCsvSampleLink').addEventListener('click', (e) => {
                e.preventDefault();
                const headers = ['sku','qty','order_qty','parent','marketplace_1','marketplace_2','what_happened','action_1','action_1_remark','replacement_tracking','issue','issue_remark','c_action_1','c_action_1_remark'];
                const sample  = ['SAMPLE-SKU-001','5','2','PARENT-001','Amz','eBay','Damaged','Cancelled','','TRK123','Quality Issue','','Fixed',''];
                const csv = [headers.join(','), sample.join(',')].join('\r\n');
                const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a'); a.href = url;
                a.download = 'import_sample.csv';
                document.body.appendChild(a); a.click();
                document.body.removeChild(a); URL.revokeObjectURL(url);
            });

            document.getElementById('importCsvSubmitBtn').addEventListener('click', async () => {
                const fileInput  = document.getElementById('importCsvFile');
                const alertEl    = document.getElementById('importCsvAlert');
                const progressEl = document.getElementById('importCsvProgress');
                const errorsEl   = document.getElementById('importCsvErrors');
                const errList    = document.getElementById('importCsvErrorList');

                if (!fileInput.files.length) {
                    alertEl.className = 'alert alert-warning mb-3';
                    alertEl.textContent = 'Please select a CSV file.';
                    return;
                }

                const formData = new FormData();
                formData.append('file', fileInput.files[0]);
                formData.append('_token', document.querySelector('meta[name="csrf-token"]').content);

                alertEl.className = 'd-none mb-3';
                progressEl.classList.remove('d-none');
                errorsEl.classList.add('d-none');
                document.getElementById('importCsvSubmitBtn').disabled = true;

                try {
                    const res  = await fetch(importCsvUrl, { method: 'POST', body: formData });
                    const data = await res.json();
                    progressEl.classList.add('d-none');
                    if (res.ok) {
                        alertEl.className = 'alert alert-success mb-3';
                        alertEl.textContent = data.message || 'Import complete.';
                        if (data.errors && data.errors.length) {
                            errList.innerHTML = data.errors.map(e => `<li>${e}</li>`).join('');
                            errorsEl.classList.remove('d-none');
                        }
                        await loadHoldIssueRows();
                    } else {
                        alertEl.className = 'alert alert-danger mb-3';
                        alertEl.textContent = data.message || 'Import failed.';
                    }
                } catch (err) {
                    progressEl.classList.add('d-none');
                    alertEl.className = 'alert alert-danger mb-3';
                    alertEl.textContent = 'Network error. Please try again.';
                } finally {
                    document.getElementById('importCsvSubmitBtn').disabled = false;
                }
            });

            modalEl.addEventListener('hidden.bs.modal', resetForm);
            toggleRootCauseRemarkField();
            toggleAction1RemarkField();
            toggleCAction1RemarkField();
            renderRows();
            renderHistoryRows();
            loadHoldIssueRows();
            loadHoldIssueHistoryRows();
        })();
    </script>
@endsection
