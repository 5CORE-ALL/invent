@extends('layouts.vertical', ['title' => 'Listing eBay', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

<meta name="csrf-token" content="{{ csrf_token() }}">

@section('css')
    <link rel="stylesheet" href="{{ asset('css/listing-page-tools.css') }}?v=20261028-attach">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        /* ========== TABLE SHELL ========== */
        #ebay-listing-wrap {
            overflow-x: auto;
            overflow-y: visible;
            width: 100%;
        }

        #ebay-listing-wrap .tabulator {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            font-size: 13px;
            background: #fff;
            width: 100% !important;
        }

        .card-body:has(#ebay-listing-toolbar) {
            width: 100%;
        }

        #ebay-listing-wrap .tabulator .tabulator-tableholder {
            background: #fff;
        }

        /* ========== HEADER ========== */
        #ebay-listing-wrap .tabulator .tabulator-header {
            background: #00d5d5;
            border-bottom: 1px solid #ffffff;
        }

        #ebay-listing-wrap .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        #ebay-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-content-holder,
        #ebay-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-title-holder {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            white-space: normal !important;
        }

        #ebay-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            white-space: normal !important;
            height: auto !important;
            min-height: 0 !important;
            display: block;
            align-items: unset;
            justify-content: unset;
            font-size: 12.5px;
            font-weight: 700;
            line-height: 1.25;
            padding: 5px 2px;
            text-align: center;
            color: #000 !important;
        }

        #ebay-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content {
            height: auto !important;
            min-height: 34px;
            padding: 0;
        }

        #ebay-listing-wrap .tabulator .tabulator-header .tabulator-col {
            height: auto !important;
            min-height: 34px;
            vertical-align: middle;
            background: #00d5d5 !important;
            border-right: 1px solid #ffffff;
            color: #000 !important;
            font-weight: bold;
        }

        #ebay-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content-holder {
            padding-left: 2px !important;
            padding-right: 2px !important;
        }

        /* Header filters */
        #ebay-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-header-filter input {
            width: 100%;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 4px 8px;
            font-size: 12px;
            color: #475569;
            background: #fff;
            box-shadow: none;
        }

        #ebay-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-header-filter input:focus {
            outline: none;
            border-color: #4361ee;
            box-shadow: 0 0 0 2px rgba(67, 97, 238, 0.15);
        }

        /* ========== ROWS / CELLS ========== */
        #ebay-listing-wrap .tabulator .tabulator-row {
            min-height: 36px;
            border-bottom: 1px solid #f1f5f9;
        }

        #ebay-listing-wrap .tabulator .tabulator-row .tabulator-cell {
            padding: 5px 6px !important;
            border-right: 1px solid #f1f5f9;
            vertical-align: middle;
        }

        #ebay-listing-wrap .tabulator-row .tabulator-cell input[type="checkbox"],
        #ebay-listing-wrap .tabulator-header .tabulator-col input[type="checkbox"] {
            width: 16px;
            height: 16px;
            cursor: pointer;
            accent-color: #4361ee;
            margin: 0;
            vertical-align: middle;
        }

        #ebay-listing-wrap .tabulator-row.parent-row .tabulator-cell input[type="checkbox"] {
            display: none;
        }

        #ebay-listing-wrap .tabulator .tabulator-row:hover {
            background-color: #f8fafc !important;
        }

        #ebay-listing-wrap .tabulator .tabulator-row.tabulator-row-even {
            background-color: #fcfcfd;
        }

        #ebay-listing-wrap .tabulator-row.parent-row,
        #ebay-listing-wrap .tabulator-row.parent-row .tabulator-cell {
            background-color: #fffef2 !important;
            font-weight: 700 !important;
            color: #0f172a;
        }

        #ebay-listing-wrap .tabulator-row.parent-row:hover,
        #ebay-listing-wrap .tabulator-row.parent-row:hover .tabulator-cell {
            background-color: #fefce8 !important;
        }

        /* ========== FOOTER / PAGINATION ========== */
        #ebay-listing-wrap .tabulator .tabulator-footer {
            background: #f8fafc !important;
            border-top: 1px solid #e2e8f0 !important;
            padding: 10px 16px !important;
        }

        #ebay-listing-wrap .tabulator .tabulator-footer .tabulator-paginator {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            flex-wrap: wrap;
        }

        #ebay-listing-wrap .tabulator .tabulator-footer .tabulator-paginator label {
            margin-right: 6px;
            font-size: 12px;
            color: #475569;
            font-weight: 600;
        }

        #ebay-listing-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page-size {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 4px 8px;
            font-size: 13px;
            color: #475569;
            background: #fff;
            min-height: 36px;
        }

        #ebay-listing-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page {
            font-size: 14px !important;
            font-weight: 500 !important;
            min-width: 36px !important;
            height: 36px !important;
            line-height: 36px !important;
            padding: 0 10px !important;
            border-radius: 8px !important;
            border: 1px solid #e2e8f0 !important;
            background: #fff !important;
            color: #475569 !important;
            cursor: pointer;
            transition: all 0.15s ease !important;
            text-align: center !important;
        }

        #ebay-listing-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page:hover {
            background: #f1f5f9 !important;
            border-color: #cbd5e1 !important;
            color: #1e293b !important;
        }

        #ebay-listing-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page.active {
            background: #4361ee !important;
            border-color: #4361ee !important;
            color: #fff !important;
            font-weight: 600 !important;
            box-shadow: 0 2px 6px rgba(67, 97, 238, 0.3) !important;
        }

        #ebay-listing-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page[disabled] {
            opacity: 0.4 !important;
            cursor: not-allowed !important;
        }

        #ebay-listing-wrap .tabulator .tabulator-footer .tabulator-page-counter {
            margin: 0 0.5rem;
            font-size: 12px;
            color: #334155;
        }

        /* ========== TOOLBAR (badges + filters, one line, autofit page) ========== */
        #ebay-listing-toolbar {
            background: transparent;
            border: none;
            border-radius: 0;
            padding: 0;
            overflow: visible;
            width: 100%;
            box-sizing: border-box;
        }

        #ebay-listing-toolbar .ebay-listing-toolbar-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .35rem;
            width: 100%;
            min-width: 0;
            box-sizing: border-box;
        }

        #ebay-listing-toolbar .listing-stat-badges {
            display: inline-flex;
            flex: 0 0 auto;
            align-items: stretch;
            gap: 0;
            margin: 0;
            padding: 0;
        }

        #ebay-listing-toolbar .listing-stat-badge {
            flex: 0 0 auto;
            justify-content: center;
            margin: 0 !important;
            border-radius: 0;
        }

        #ebay-listing-toolbar .listing-stat-badges .listing-stat-badge:first-child {
            border-radius: 8px 0 0 8px;
        }

        #ebay-listing-toolbar .listing-stat-badges .listing-stat-badge:last-child {
            border-radius: 0 8px 8px 0;
        }

        #ebay-listing-toolbar .filter-select {
            flex: 0 0 auto;
            min-width: 0;
            width: 92px !important;
            max-width: 92px;
            border-radius: 5px;
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #64748b;
            font-size: 11px;
            font-weight: 600;
            padding: 2px 16px 2px 4px;
            height: 30px;
            line-height: 1.2;
        }

        #ebay-listing-toolbar .filter-select:focus {
            outline: none;
            border-color: #4361ee;
            box-shadow: 0 0 0 2px rgba(67, 97, 238, 0.15);
        }

        #ebay-listing-toolbar .toolbar-actions {
            display: flex;
            flex: 0 0 auto;
            align-items: center;
            margin-left: 0;
        }

        #ebay-listing-toolbar .listing-io-btn {
            border-radius: 5px;
            font-weight: 600;
            font-size: 14px;
            width: 32px;
            height: 30px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            line-height: 1;
        }

        #ebay-listing-toolbar .listing-io-btn::after {
            display: none;
        }

        #ebay-listing-toolbar .listing-io-menu {
            min-width: 42px;
            padding: 4px;
        }

        #ebay-listing-toolbar .listing-io-menu .dropdown-item {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 32px;
            padding: 0;
            border-radius: 4px;
            font-size: 14px;
        }

        #ebay-listing-toolbar .listing-io-menu .dropdown-item:hover {
            background: #f1f5f9;
        }

        /* ========== STAT BADGES ========== */
        .listing-stat-badge {
            display: inline-flex;
            align-items: center;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: .25rem .4rem;
            border-radius: 6px;
            white-space: nowrap;
            line-height: 1.2;
        }

        .listing-stat-badge > span {
            margin-left: 4px;
            font-weight: 800;
        }

        .listing-stat-badge--req { background: #22c55e; color: #052e16; }
        .listing-stat-badge--nrl { background: #ef4444; color: #fff; }
        .listing-stat-badge--nolink { background: #f59e0b; color: #1c1917; }
        .listing-stat-badge--listed { background: #0ea5e9; color: #fff; }
        .listing-stat-badge--pending { background: #dc3545; color: #fff; }
        .listing-stat-badge--pending {
            cursor: pointer;
            user-select: none;
        }
        .listing-stat-badge--pending:hover {
            filter: brightness(0.95);
        }
        .listing-stat-badge--pending.is-active {
            outline: 2px solid #fff;
            box-shadow: 0 0 0 2px #dc3545;
        }
        .listing-stat-badge--rows { background: #334155; color: #fff; }

        /* ========== DROPDOWNS ========== */
        #ebay-listing-wrap select.nr-req-dropdown,
        #ebay-listing-wrap select.listed-dropdown {
            border: 1px solid transparent;
            border-radius: 6px;
            font-weight: 700;
            font-size: 13px;
            padding: 4px 6px;
            cursor: pointer;
            appearance: auto;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
        }

        #ebay-listing-wrap select.nr-req-dropdown:focus,
        #ebay-listing-wrap select.listed-dropdown:focus {
            outline: none;
            box-shadow: 0 0 0 2px rgba(67, 97, 238, 0.25);
        }

        #ebay-listing-wrap select.nr-req-dropdown[data-val="REQ"],
        #ebay-listing-wrap select.nr-req-dropdown option.req-option {
            background-color: #28a745;
            color: #fff;
        }

        #ebay-listing-wrap select.nr-req-dropdown[data-val="NR"],
        #ebay-listing-wrap select.nr-req-dropdown option.nr-option {
            background-color: #dc3545;
            color: #fff;
        }

        #ebay-listing-wrap select.listed-dropdown[data-val="Listed"],
        #ebay-listing-wrap select.listed-dropdown option.listed-option {
            background-color: #28a745;
            color: #fff;
        }

        #ebay-listing-wrap select.listed-dropdown[data-val="Pending"],
        #ebay-listing-wrap select.listed-dropdown option.pending-option {
            background-color: #dc3545;
            color: #fff;
        }

        .nrl-badge-btn,
        .listing-auto-badge {
            display: inline-block;
            color: #fff;
            padding: 6px 10px;
            border: none;
            cursor: default;
            font-size: 13px;
            font-weight: 700;
            text-align: center;
            border-radius: 6px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
            min-width: 72px;
        }

        .listing-auto-badge--req,
        .listing-auto-badge--listed { background-color: #28a745; }
        .listing-auto-badge--nrl,
        .listing-auto-badge--not-listed { background-color: #dc3545; }

        .listing-listed-tick {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 6px;
            background-color: #28a745;
            color: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
        }

        .listing-listed-tick > i {
            font-size: 14px;
            font-weight: 700;
            line-height: 1;
        }

        /* ========== LINK CELL ========== */
        #ebay-listing-wrap a.listing-item-link {
            font-weight: 600;
            color: #0d6efd;
            text-decoration: none;
        }

        #ebay-listing-wrap a.listing-item-link:hover {
            color: #1d4ed8 !important;
            text-decoration: underline;
        }

        /* ========== LOADER ========== */
        .card-loader-overlay {
            position: absolute;
            inset: 0;
            background: rgba(255, 255, 255, 0.78);
            z-index: 20;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 0.375rem;
        }

        .loader-content {
            text-align: center;
            padding: 16px 20px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        }

        .loader-text {
            margin-top: 10px;
            font-weight: 600;
            color: #475569;
        }

        /* ========== PLACEHOLDER ========== */
        #ebay-listing-wrap .tabulator-placeholder {
            color: #64748b;
            font-weight: 600;
            padding: 24px;
        }

        .md-dot { display:inline-block; width:14px; height:14px; border-radius:50%; cursor:pointer; vertical-align:middle; box-shadow:0 0 0 2px rgba(0,0,0,.06); }
        .md-dot--red { background:#dc2626; }
        .md-dot--green { background:#16a34a; cursor:default; }
        .md-overlay { position:fixed; inset:0; background:rgba(15,23,42,.55); z-index:2000; display:flex; align-items:stretch; justify-content:center; padding:0; }
        .md-card { background:#fff; border-radius:0; width:min(760px,100%); height:100vh; display:flex; flex-direction:column; box-shadow:0 0 50px rgba(0,0,0,.3); }
        .md-group-head { display:flex; align-items:center; gap:10px; background:#f3f4f6; border:1px solid #e5e7eb; border-radius:6px 6px 0 0; padding:8px 12px; }
        .md-group-head .md-group-title { margin:0; flex:1; }
        .md-group-head a { font-size:12px; font-weight:600; color:#2563eb; text-decoration:none; white-space:nowrap; }
        .md-group-head a:hover { text-decoration:underline; }
        .md-rows { border:1px solid #e5e7eb; border-top:0; border-radius:0 0 6px 6px; }
        .md-row { display:flex; align-items:center; gap:10px; padding:7px 12px; border-top:1px solid #f1f5f9; font-size:13px; }
        .md-row:first-child { border-top:0; }
        .md-row .md-num { width:26px; color:#9ca3af; font-size:12px; }
        .md-row .md-name { flex:1; font-weight:600; color:#b91c1c; }
        .md-row .md-flag { font-size:11px; font-weight:700; border-radius:999px; padding:2px 9px; background:#dc2626; color:#fff; }
        .md-row .md-flag--opt { background:#fee2e2; color:#b91c1c; }
        .md-head { display:flex; align-items:center; gap:12px; padding:14px 18px; border-bottom:1px solid #e5e7eb; }
        .md-head h5 { margin:0; font-size:16px; flex:1; }
        .md-head a.md-update { font-size:13px; font-weight:600; color:#2563eb; text-decoration:none; white-space:nowrap; }
        .md-head a.md-update:hover { text-decoration:underline; }
        .md-close { border:0; background:transparent; font-size:22px; line-height:1; cursor:pointer; color:#6b7280; }
        .md-body { padding:14px 18px; overflow:auto; }
        .md-group { margin-bottom:14px; }
        .md-group-title { font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:#374151; margin-bottom:6px; }
        .md-chip { display:inline-block; margin:0 6px 6px 0; padding:3px 10px; border-radius:999px; background:#fee2e2; color:#b91c1c; font-size:12px; font-weight:600; }
        .md-chip--req { background:#dc2626; color:#fff; }
    </style>
@endsection

@section('content')
    @include('layouts.shared/page-title', ['page_title' => 'Listing eBay', 'sub_title' => 'eBay'])

    <div class="row">
        <div class="col-12">
            <div class="card position-relative">
                <div class="card-body">
                    <div id="ebay-listing-toolbar" class="mb-3">
                        <div class="ebay-listing-toolbar-row">
                            <div class="listing-stat-badges">
                                <span class="listing-stat-badge listing-stat-badge--req">REQ:<span id="req-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--nrl">NRL:<span id="nrl-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--nolink">No Link:<span id="without-link-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--listed">Listed:<span id="listed-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--pending" id="missing-l-badge" role="button" tabindex="0" title="Click to show Missing L SKUs (REQ + not listed), including the ones with 0 inventory. Click again to clear.">Missing L = 0:<span id="pending-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--pending" id="missing-l-inv-badge" role="button" tabindex="0" title="Click to show Missing L SKUs (REQ + not listed) that have inventory (INV above 0). Click again to clear.">Missing L > 0:<span id="pending-inv-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--rows">Rows:<span id="rows-total">0</span></span>
                            </div>

                            <select id="row-data-type" class="form-select form-select-sm filter-select" aria-label="Data Type">
                                <option value="all" selected>Data Type</option>
                                <option value="sku">SKU (Child)</option>
                                <option value="parent">Parent</option>
                            </select>
                            <select id="inv-filter" class="form-select form-select-sm filter-select" aria-label="INV">
                                <option value="all" selected>INV: All</option>
                                <option value="inv-only">INV Only</option>
                                <option value="inv-zero">INV = 0</option>
                            </select>
                            <select id="nr-req-filter" class="form-select form-select-sm filter-select" aria-label="NRL/REQ">
                                <option value="all" selected>NRL/REQ</option>
                                <option value="REQ">REQ</option>
                                <option value="NR">NRL</option>
                            </select>
                            <select id="link-filter" class="form-select form-select-sm filter-select" aria-label="Buyer Link">
                                <option value="all" selected>Buyer Link</option>
                                <option value="with-link">With Link</option>
                                <option value="without-link">Without Link</option>
                            </select>
                            <select id="listed-filter" class="form-select form-select-sm filter-select" aria-label="Listed">
                                <option value="all" selected>Listed</option>
                                <option value="Listed">Listed Only</option>
                                <option value="Pending">Missing L</option>
                            </select>
                            <button type="button"
                                class="btn btn-sm btn-primary listing-page-tools-btn"
                                id="bulk-publish-btn"
                                title="Publish selected SKUs as parent variations">
                                <i class="fas fa-cloud-upload-alt"></i>
                            </button>
                            <div class="toolbar-actions">
                                <button type="button"
                                    class="btn btn-sm btn-primary listing-io-btn"
                                    id="sales-toggle-btn"
                                    title="Hide the eBay L30, L90 and All sales columns">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <button type="button"
                                    class="btn btn-sm btn-primary listing-io-btn"
                                    id="import-btn"
                                    title="Import">
                                    <i class="fas fa-file-import"></i>
                                </button>
                                <button type="button"
                                    class="btn btn-sm btn-primary listing-io-btn"
                                    id="export-btn"
                                    title="Export the filtered rows, only the columns that are showing">
                                    <i class="fas fa-file-export"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Import Editable Fields</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <a href="{{ asset('sample_excel/sample_listing_file.csv') }}" download class="btn btn-outline-secondary mb-3">📄 Download Sample File</a>
                                    <input type="file" id="importFile" name="file" accept=".csv,.txt" class="form-control" />
                                    <small class="text-muted">Only CSV or TXT files are supported</small>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-primary" id="confirmImportBtn">Import</button>
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    @include('market-places.listing-market-places._listing_publish_modal', ['publishChannel' => 'ebay'])


                    <div id="ebay-listing-wrap">
                        <div id="ebayListing-table"></div>
                    </div>

                    <div id="data-loader" class="card-loader-overlay" style="display: none;">
                        <div class="loader-content">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <div class="loader-text">Loading Listing data...</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

@include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        document.body.style.zoom = "80%";

        let ebayListingTable = null;
        let allListingData = [];

        function isParentSku(sku) {
            return String(sku || '').toUpperCase().includes('PARENT');
        }

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function showNotification(type, message) {
            const notification = $(`
                <div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1080">
                    <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                        ${escapeHtml(message)}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                </div>
            `);
            $('body').append(notification);
            setTimeout(() => notification.find('.alert').alert('close'), 3000);
        }

        function showLoader() {
            $('#data-loader').fadeIn(100);
        }

        function hideLoader() {
            $('#data-loader').fadeOut(100);
        }

        // ---- eBay L30 / L90 / All sales columns, their show/hide button, and Relist / Delete listing ----
        const SALES_FIELDS = ['ebay_l30', 'ebay_l90', 'ebay_all_sales'];
        const SALES_PREF_KEY = 'listingEbaySalesVisible';

        function salesColumn(title, field, tooltip) {
            return {
                title: title,
                field: field,
                hozAlign: 'center',
                headerHozAlign: 'center',
                sorter: 'number',
                width: 100,
                headerTooltip: tooltip,
                formatter: function (cell) {
                    const data = cell.getRow().getData();
                    if (data.is_parent) return '';
                    const v = parseInt(cell.getValue(), 10);
                    if (!isFinite(v)) return '<span class="text-muted">\u2014</span>';
                    return v > 0 ? '<span style="font-weight:600;">' + v.toLocaleString() + '</span>' : '<span class="text-muted">0</span>';
                }
            };
        }

        function salesColumnsVisible() {
            if (!ebayListingTable) return true;
            return SALES_FIELDS.some(function (f) {
                const col = ebayListingTable.getColumn(f);
                return col && col.isVisible();
            });
        }

        function setSalesVisible(show) {
            if (!ebayListingTable) return;
            SALES_FIELDS.forEach(function (f) {
                const col = ebayListingTable.getColumn(f);
                if (col) {
                    if (show) col.show(); else col.hide();
                }
            });
            const btn = $('#sales-toggle-btn');
            btn.find('i').attr('class', show ? 'fas fa-eye' : 'fas fa-eye-slash');
            btn.attr('title', show ? 'Hide the eBay L30, L90 and All sales columns' : 'Show the eBay L30, L90 and All sales columns');
        }

        function listingActionsFormatter(cell) {
            const data = cell.getRow().getData();
            if (data.is_parent) return '';
            if (data.listed !== 'Listed' || !String(data.eBay_item_id || '').trim()) {
                return '<span class="text-muted" title="Only a listed SKU can be relisted or deleted">\u2014</span>';
            }
            const sku = escapeHtml(data.sku);
            return '<button type="button" class="btn btn-sm btn-outline-primary ebay-relist-btn me-1" data-sku="' + sku + '" ' +
                'style="padding:1px 6px;" title="Relist: end the live eBay listing, then publish it again"><i class="fas fa-redo"></i></button>' +
                '<button type="button" class="btn btn-sm btn-outline-danger ebay-delete-btn" data-sku="' + sku + '" ' +
                'style="padding:1px 6px;" title="Delete the live eBay listing"><i class="fas fa-trash"></i></button>';
        }

        function runListingAction(kind, sku) {
            sku = String(sku || '').trim();
            if (!sku || !ebayListingTable) return;
            const key = fieldCountKey(sku);
            const row = (allListingData || []).find(function (r) { return fieldCountKey(r.sku) === key; });
            const itemId = row ? String(row.eBay_item_id || '').trim() : '';
            if (!itemId) {
                showNotification('danger', sku + ' has no live eBay listing.');
                return;
            }
            const shared = (allListingData || []).filter(function (r) {
                return !r.is_parent && String(r.eBay_item_id || '').trim() === itemId && fieldCountKey(r.sku) !== key;
            }).map(function (r) { return r.sku; });
            let msg = (kind === 'relist'
                ? 'RELIST ' + sku + '?\n\nThe live eBay listing (item ' + itemId + ') will be ENDED on eBay first, then ' + sku + ' is published again as a new listing.'
                : 'DELETE the live eBay listing of ' + sku + '?\n\nThe listing (item ' + itemId + ') will be ENDED on eBay. It will show as Missing L here.');
            if (shared.length) {
                msg += '\n\nWARNING: this eBay listing is shared with ' + shared.length + ' other SKU' + (shared.length === 1 ? '' : 's') + ' (' +
                    shared.slice(0, 8).join(', ') + (shared.length > 8 ? ', ...' : '') + '). Ending it ends ALL of them on eBay.';
            }
            if (!confirm(msg)) return;

            const buttons = $('#ebay-listing-wrap .ebay-relist-btn, #ebay-listing-wrap .ebay-delete-btn').prop('disabled', true);
            showLoader();
            $.ajax({
                url: kind === 'relist' ? '/listing_ebay/relist' : '/listing_ebay/delete-listing',
                type: 'POST',
                data: { sku: sku },
                timeout: 330000,
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
            }).done(function (res) {
                applyListingActionResult(res, sku);
                if (res && res.success) {
                    showNotification('success', res.message || 'Done.');
                } else {
                    alert((res && res.message) || 'Something went wrong.');
                }
            }).fail(function (xhr) {
                const res = xhr.responseJSON || {};
                alert(res.message || (xhr.status === 0 || xhr.statusText === 'timeout'
                    ? 'No answer from the server. Check eBay before trying again.'
                    : 'Failed (' + xhr.status + ').'));
            }).always(function () {
                buttons.prop('disabled', false);
                hideLoader();
            });
        }

        // After Delete / Relist: the ended SKUs go to Missing L, the relisted SKU gets its new item id.
        function applyListingActionResult(res, sku) {
            if (!res || !ebayListingTable) return;
            const endedKeys = {};
            (res.skus || []).forEach(function (s) { endedKeys[fieldCountKey(s)] = true; });
            const own = fieldCountKey(sku);
            const patchFor = function (rowSku) {
                const k = fieldCountKey(rowSku);
                if (!endedKeys[k]) return null;
                if (k === own && res.published && res.item_id) {
                    return { eBay_item_id: String(res.item_id), listed: 'Listed' };
                }
                return { eBay_item_id: null, listed: 'Pending', buyer_link: '', seller_link: '' };
            };
            (allListingData || []).forEach(function (r) {
                const p = patchFor(r.sku);
                if (p) Object.assign(r, p);
            });
            ebayListingTable.getRows().forEach(function (r) {
                const p = patchFor(r.getData().sku);
                if (p) r.update(p);
            });
            applyListingFilters();
            calculateTotals();
        }

        function listingItemId(item) {
            const direct = String((item && (item.eBay_item_id || item.listing_id)) || '').trim();
            if (/^\d{6,}$/.test(direct)) {
                return direct;
            }
            const blobs = [item && item.buyer_link, item && item.seller_link, direct];
            for (let i = 0; i < blobs.length; i++) {
                const text = String(blobs[i] || '');
                const itm = text.match(/\/itm\/(\d{6,})/i);
                if (itm) return itm[1];
                const keyword = text.match(/[?&]keyword=(\d{6,})/i);
                if (keyword) return keyword[1];
            }
            return '';
        }

        function normalizeListingRows(rows) {
            const mapped = (rows || []).map(item => {
                const inv = parseFloat(item.INV) || 0;
                // The server decides Listed (eBay seller-portal sync, same as the Missing L total on
                // /missing-listing). Re-reading saved buyer links here made ended listings Listed again.
                const serverDecided = item.listed === 'Listed' || item.listed === 'Pending' || item.listed === 'Created';
                const itemId = serverDecided
                    ? (/^\d{6,}$/.test(String(item.eBay_item_id || '').trim()) ? String(item.eBay_item_id).trim() : '')
                    : listingItemId(item);
                // Automated: NRL from EbayTwoDataView; Listed from ebay_metrics.item_id
                const nrReq = (item.nr_req === 'NR' || item.nr_req === 'NRL') ? 'NR' : 'REQ';
                const listed = item.page_created ? 'Created' : (serverDecided ? item.listed : (itemId ? 'Listed' : 'Pending'));
                return {
                    ...item,
                    parent: item.parent ?? item.Parent ?? '',
                    sku: item.sku ?? '',
                    INV: inv,
                    L30: parseFloat(item.L30) || 0,
                    nr_req: nrReq,
                    listed: listed,
                    eBay_item_id: itemId || null,
                    buyer_link: item.buyer_link || '',
                    seller_link: item.seller_link || '',
                    is_parent: isParentSku(item.sku)
                };
            });

            mapped.sort((a, b) => {
                const parentCmp = String(a.parent || '').localeCompare(String(b.parent || ''), undefined, { sensitivity: 'base' });
                if (parentCmp !== 0) return parentCmp;
                return (a.is_parent ? 1 : 0) - (b.is_parent ? 1 : 0);
            });

            return mapped;
        }

        function calculateTotals() {
            try {
                if (!ebayListingTable) {
                    resetMetricsToZero();
                    return;
                }

                const rows = (allListingData && allListingData.length) ? allListingData : (ebayListingTable.getData() || []);
                const visibleRows = ebayListingTable.getData('active') || [];
                const metrics = {
                    invTotal: 0,
                    reqTotal: 0,
                    nrlTotal: 0,
                    withoutLinkTotal: 0,
                    listedTotal: 0,
                    pendingTotal: 0,
                    pendingInvTotal: 0
                };

                rows.forEach(item => {
                    // Missing L counts do not follow the INV dropdown: "with 0 Inv" counts every missing SKU, "without 0 Inv" only those with INV above 0.
                    if (!(item.is_parent || isParentSku(item.sku))) {
                        const parkedRow = item.listed === 'Created' || item.listed === 'Incomplete' || !!item.page_created;
                        if (!parkedRow && item.nr_req !== 'NR' && (item.listed === 'Pending' || !item.listed)) {
                            metrics.pendingTotal++;
                            if ((parseFloat(item.INV) || 0) > 0) {
                                metrics.pendingInvTotal++;
                            }
                        }
                    }
                    if (!(item.is_parent || isParentSku(item.sku)) && invFilterPass(item, $('#inv-filter').val())) {
                        const parked = item.listed === 'Created' || item.listed === 'Incomplete' || !!item.page_created;
                        metrics.invTotal += parseFloat(item.INV) || 0;

                        if (item.nr_req === 'REQ') {
                            metrics.reqTotal++;
                            // No Link: REQ rows with no ebay item id (dynamic link unavailable)
                            if (!String(item.eBay_item_id || '').trim()) {
                                metrics.withoutLinkTotal++;
                            }
                        }
                        if (item.nr_req === 'NR') {
                            metrics.nrlTotal++;
                        }
                        if (!parked && item.nr_req !== 'NR') {
                            if (item.listed === 'Listed') {
                                metrics.listedTotal++;
                            }
                        }
                    }
                });

                $('#req-total').text(metrics.reqTotal);
                $('#nrl-total').text(metrics.nrlTotal);
                $('#without-link-total').text(metrics.withoutLinkTotal);
                $('#listed-total').text(metrics.listedTotal);
                $('#pending-total').text(metrics.pendingTotal);
                $('#pending-inv-total').text(metrics.pendingInvTotal);
                $('#rows-total').text(visibleRows.length.toLocaleString());
            } catch (error) {
                console.error('Error in calculateTotals:', error);
                resetMetricsToZero();
            }
        }

        function resetMetricsToZero() {
            $('#req-total').text('0');
            $('#nrl-total').text('0');
            $('#without-link-total').text('0');
            $('#listed-total').text('0');
            $('#pending-total').text('0');
            $('#pending-inv-total').text('0');
            $('#rows-total').text('0');
        }

        // INV filter: 'inv-only' keeps rows with stock, 'inv-zero' keeps rows with no stock (INV = 0 or empty), anything else keeps all.
        function invFilterPass(item, mode) {
            const inv = parseFloat(item.INV) || 0;
            if (mode === 'inv-only') return inv > 0;
            if (mode === 'inv-zero') return inv <= 0;
            return true;
        }

        function applyListingFilters() {
            if (!ebayListingTable) return;

            const dataType = $('#row-data-type').val();
            const invFilter = $('#inv-filter').val();
            const nrReqFilter = $('#nr-req-filter').val();
            const linkFilter = $('#link-filter').val();
            const listedFilter = $('#listed-filter').val();

            ebayListingTable.setFilter(function (data) {
                if (dataType === 'parent' && !data.is_parent) return false;
                if (dataType === 'sku' && data.is_parent) return false;

                if (!data.is_parent && !invFilterPass(data, invFilter)) return false;

                if (nrReqFilter !== 'all' && data.nr_req !== nrReqFilter) return false;

                const hasItemLink = !!String(data.eBay_item_id || '').trim();
                if (linkFilter === 'with-link' && !hasItemLink) return false;
                if (linkFilter === 'without-link' && hasItemLink) return false;

                if (listedFilter === 'Pending') {
                    if (data.is_parent || isParentSku(data.sku) || !invFilterPass(data, invFilter)) return false;
                    if (data.nr_req === 'NR' || data.listed === 'Created' || data.listed === 'Incomplete' || data.page_created) return false;
                    if (data.listed && data.listed !== 'Pending') return false;
                } else if (listedFilter !== 'all' && data.listed !== listedFilter) return false;

                return true;
            });

            calculateTotals();
        }

        function formatNrReq(cell) {
            const data = cell.getRow().getData();
            if (data.is_parent) return '';

            const value = data.nr_req || 'REQ';
            if (value === 'NR') {
                return `<span class="listing-auto-badge listing-auto-badge--nrl" title="From ebay2 NRL (EbayTwoDataView)">NRL</span>`;
            }
            return `<span class="listing-auto-badge listing-auto-badge--req" title="From ebay2 NRL (EbayTwoDataView)">REQ</span>`;
        }

        function showBsModal(id) {
            const el = document.getElementById(id);
            if (!el) return;
            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(el).show();
            } else {
                $(el).modal('show');
            }
        }

        function hideBsModal(id) {
            const el = document.getElementById(id);
            if (!el) return;
            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(el).hide();
            } else {
                $(el).modal('hide');
            }
        }

        function formatEbayItemLink(cell, type) {
            const data = cell.getRow().getData();
            if (data.is_parent) return '';

            const itemId = String(data.eBay_item_id || '').trim();
            if (!itemId) {
                return `<span class="text-muted" title="No ebay item id">—</span>`;
            }

            const isBuyer = type === 'buyer';
            const href = isBuyer
                ? ('https://www.ebay.com/itm/' + encodeURIComponent(itemId))
                : ('https://www.ebay.com/sh/lst/active?keyword=' + encodeURIComponent(itemId) + '&source=filterbar&action=search');
            const label = isBuyer ? 'Buyer' : 'Seller';
            const title = isBuyer
                ? ('Buyer link — eBay Item ' + itemId)
                : ('Seller active listings search — eBay Item ' + itemId);

            return `<a href="${escapeHtml(href)}" target="_blank" rel="noopener noreferrer" class="listing-item-link"
                title="${escapeHtml(title)}" onclick="event.stopPropagation();">
                <i class="fas fa-external-link-alt me-1"></i>${label}
            </a>`;
        }

        function formatBuyerLink(cell) {
            return formatEbayItemLink(cell, 'buyer');
        }

        function formatSellerLink(cell) {
            return formatEbayItemLink(cell, 'seller');
        }

        function formatListed(cell) {
            const data = cell.getRow().getData();
            if (data.is_parent) return '';

            // Missing Listing logic (same as /ebay2-tabulator-view): has eBay item id = Listed
            const itemId = String(data.eBay_item_id || '').trim();
            if (itemId) {
                return `<span class="listing-listed-tick" title="Listed (ebay_2_metrics.item_id)" aria-label="Listed">
                    <i class="fas fa-check"></i>
                </span>`;
            }
            return `<span class="listing-auto-badge listing-auto-badge--not-listed" title="Missing L — no ebay item id">Missing L</span>`;
        }

        // Mandatory / Missing columns: fields with data / fields, counted from our app data (Technical Specifications).
        let fieldCounts = {};
        let fieldCountsState = 'loading'; // loading | ready | error
        let fieldCountsRequested = false;

        function fieldCountKey(sku) {
            return String(sku || '').replace(/\u00a0/g, ' ').trim().toUpperCase();
        }

        function fieldCountPair(data, which) {
            const entry = fieldCounts[fieldCountKey(data.sku)];
            const pair = entry && entry[which];
            return Array.isArray(pair) && pair[1] > 0 ? pair : null;
        }

        function fieldCountFormatter(which, label, showMissing) {
            return function (cell) {
                const data = cell.getRow().getData();
                if (data.is_parent) return '';
                if (fieldCountsState === 'loading') return '<span class="text-muted" title="Counting fields…">…</span>';
                if (fieldCountsState === 'error') return '<span class="text-muted" title="Could not count the fields">—</span>';
                const pair = fieldCountPair(data, which);
                if (!pair) {
                    const entry = fieldCounts[fieldCountKey(data.sku)];
                    let why = 'No ' + label + ' for this SKU.';
                    if (!entry) {
                        why = 'No Technical Specifications data for this SKU.';
                    } else if (which === 'm') {
                        why = !entry.cat
                            ? 'No eBay category is set for this SKU, so eBay\u2019s mandatory fields are unknown. Set the category on Technical Specifications.'
                            : 'eBay\u2019s mandatory fields could not be loaded for category "' + entry.cat + '" (category ID not found or eBay API keys missing on this server).';
                    }
                    return '<span class="text-muted" title="' + escapeHtml(why) + '">—</span>';
                }
                const full = pair[0] === pair[1];
                const missing = pair[1] - pair[0];
                // showMissing: "missing / total" (Missing column); otherwise "with data / total" (Mandatory column).
                return '<span style="color:' + (full ? '#16a34a' : '#dc2626') + ';font-weight:700;" title="'
                    + missing + ' missing of ' + pair[1] + ' ' + label + ' (' + pair[0] + ' have data)">'
                    + (showMissing ? missing : pair[0]) + '/' + pair[1] + '</span>';
            };
        }

        // Header badge on the Missing column: missing fields / required fields over every listing in the table.
        function updateFieldTotals() {
            if (!ebayListingTable || fieldCountsState !== 'ready') return;
            const col = ebayListingTable.getColumn('field_all');
            if (!col) return;
            let missing = 0, total = 0, listings = 0;
            (ebayListingTable.getData() || []).forEach(function (row) {
                if (row.is_parent) return;
                const pair = fieldCountPair(row, 'a');
                if (!pair) return;
                listings += 1;
                total += pair[1];
                missing += pair[1] - pair[0];
            });
            const el = col.getElement();
            const titleEl = el && el.querySelector('.tabulator-col-title');
            if (!titleEl) return;
            let badge = titleEl.querySelector('.fc-total');
            if (!badge) {
                badge = document.createElement('div');
                badge.className = 'fc-total';
                badge.style.cssText = 'font-size:11px;font-weight:700;margin-top:2px;';
                titleEl.appendChild(badge);
            }
            badge.style.color = missing ? '#b91c1c' : '#15803d';
            badge.textContent = missing + '/' + total;
            badge.title = 'Total: ' + missing + ' fields missing of ' + total + ' required fields across ' + listings + ' listings';
        }

        // Sorts by how many fields are missing.
        function fieldCountSorter(which) {
            return function (a, b, aRow, bRow) {
                const gap = function (row) {
                    const pair = fieldCountPair(row.getData(), which);
                    return pair ? pair[1] - pair[0] : -1;
                };
                return gap(aRow) - gap(bRow);
            };
        }

        // Missing data column: red dot per row, click opens the list of missing fields grouped like Technical Specifications.
        let fieldGroups = [];

        function missingDataFor(data) {
            const entry = fieldCounts[fieldCountKey(data.sku)];
            if (!entry) return null;
            const all = (entry.a && entry.a[2]) || [];
            const required = (entry.m && entry.m[2]) || [];
            return { all: all, required: required };
        }

        function missingDataFormatter(cell) {
            const data = cell.getRow().getData();
            if (data.is_parent) return '';
            if (fieldCountsState === 'loading') return '<span class="text-muted" title="Checking data…">…</span>';
            if (fieldCountsState === 'error') return '<span class="text-muted" title="Could not check the data">—</span>';
            const info = missingDataFor(data);
            if (!info) return '<span class="text-muted" title="No eBay category or fields for this SKU">—</span>';
            if (!info.all.length && !info.required.length) return '<span class="md-dot md-dot--green" title="Nothing missing"></span>';
            const n = Math.max(info.all.length, info.required.length);
            return '<span class="md-dot md-dot--red" title="' + n + ' missing — click to see what"></span>';
        }

        function specNameKey(name) {
            return String(name || '').toLowerCase().replace(/[^a-z0-9]+/g, '');
        }

        function openMissingDataModal(data) {
            const info = missingDataFor(data);
            if (!info) return;
            const requiredSet = {};
            info.required.forEach(function (n) { requiredSet[specNameKey(n)] = true; });
            const names = info.all.slice();
            info.required.forEach(function (n) {
                if (!names.some(function (x) { return specNameKey(x) === specNameKey(n); })) names.push(n);
            });

            const groupOf = {};
            fieldGroups.forEach(function (g) {
                (g.columns || []).forEach(function (col) {
                    const k = specNameKey(col);
                    if (k && !groupOf[k]) groupOf[k] = g.name;
                });
            });
            const buckets = {};
            const order = [];
            names.forEach(function (name) {
                const group = groupOf[specNameKey(name)] || (requiredSet[specNameKey(name)] ? 'Mandatory eBay fields' : 'Other fields');
                if (!buckets[group]) { buckets[group] = []; order.push(group); }
                buckets[group].push(name);
            });

            // Groups holding eBay-required fields first, "Other fields" last.
            const hasRequired = function (group) { return buckets[group].some(function (n) { return requiredSet[specNameKey(n)]; }); };
            order.sort(function (a, b) {
                if (a === 'Other fields') return 1;
                if (b === 'Other fields') return -1;
                return (hasRequired(b) ? 1 : 0) - (hasRequired(a) ? 1 : 0);
            });

            // Every group is filled in on Technical Specifications; the eBay data page edits the same item specifics per eBay account.
            const body = order.map(function (group) {
                const rows = buckets[group].map(function (name, i) {
                    const req = requiredSet[specNameKey(name)];
                    return '<div class="md-row"><span class="md-num">' + (i + 1) + '</span><span class="md-name">' + escapeHtml(name) + '</span>'
                        + '<span class="md-flag' + (req ? '' : ' md-flag--opt') + '">' + (req ? 'Required by eBay' : 'Optional') + '</span></div>';
                }).join('');
                return '<div class="md-group"><div class="md-group-head"><div class="md-group-title">' + escapeHtml(group) + ' (' + buckets[group].length + ')</div>'
                    + '<a href="/technical-specifications" target="_blank" rel="noopener" title="Update this group\u2019s data on Technical Specifications">Update on Technical Specifications &rarr;</a>'
                    + '<a href="/ebay1-data" target="_blank" rel="noopener" title="Edit the item specifics per eBay account">eBay data &rarr;</a></div>'
                    + '<div class="md-rows">' + rows + '</div></div>';
            }).join('') || '<p class="text-muted mb-0">Nothing is missing.</p>';

            const old = document.getElementById('md-overlay');
            if (old) old.remove();
            const el = document.createElement('div');
            el.id = 'md-overlay';
            el.className = 'md-overlay';
            el.innerHTML = '<div class="md-card" role="dialog" aria-modal="true">'
                + '<div class="md-head"><h5>Missing data &mdash; ' + escapeHtml(data.sku) + '</h5>'
                + '<a class="md-update" href="/technical-specifications" target="_blank" rel="noopener">Update data &rarr;</a>'
                + '<button type="button" class="md-close" aria-label="Close">&times;</button></div>'
                + '<div class="md-body">' + body
                + '</div></div>';
            el.addEventListener('click', function (e) {
                if (e.target === el || e.target.closest('.md-close')) el.remove();
            });
            document.body.appendChild(el);
        }

        // Create draft column: SKUs that already have an eBay draft show a green tick instead of the button.
        let draftStatuses = {};
        let draftsRequested = false;

        function loadDrafts() {
            if (draftsRequested) return;
            draftsRequested = true;
            fetch('/listing_ebay/drafts', { headers: { Accept: 'application/json' } })
                .then(function (res) { return res.json(); })
                .then(function (json) {
                    draftStatuses = (json && json.data) || {};
                    if (ebayListingTable) ebayListingTable.redraw(true);
                })
                .catch(function () {});
        }

        function loadFieldCounts() {
            if (fieldCountsRequested) return;
            fieldCountsRequested = true;
            fetch('/listing_ebay/field-counts', { headers: { Accept: 'application/json' } })
                .then(function (res) { return res.json().then(function (json) { return { ok: res.ok, json: json }; }); })
                .then(function (result) {
                    if (!result.ok || result.json.status !== 200) throw new Error(result.json.message || 'failed');
                    fieldCounts = result.json.data || {};
                    fieldGroups = Array.isArray(result.json.groups) ? result.json.groups : [];
                    fieldCountsState = 'ready';
                })
                .catch(function () { fieldCountsState = 'error'; })
                .then(function () {
                    if (ebayListingTable) ebayListingTable.redraw(true);
                    updateFieldTotals();
                });
        }

        $(document).ready(function () {
            showLoader();

            ebayListingTable = new Tabulator('#ebayListing-table', {
                ajaxURL: '/listing_ebay/view-data',
                ajaxResponse: function (url, params, response) {
                    const rows = Array.isArray(response) ? response : (response.data || []);
                    allListingData = normalizeListingRows(rows);
                    return allListingData;
                },
                height: '650px',
                layout: 'fitColumns',
                placeholder: 'No matching records found',
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [25, 50, 100, 250, 500],
                paginationCounter: 'rows',
                paginationButtonCount: 10,
                selectableRows: true,
                selectableRowsCheck: function (row) {
                    return !row.getData().is_parent;
                },
                rowFormatter: function (row) {
                    const el = row.getElement();
                    if (row.getData().is_parent) {
                        el.classList.add('parent-row');
                    } else {
                        el.classList.remove('parent-row');
                    }
                },
                columns: [
                    {
                        formatter: 'rowSelection',
                        titleFormatter: 'rowSelection',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        width: 44,
                        minWidth: 44,
                        resizable: false,
                        frozen: true,
                        cellClick: function (e, cell) {
                            e.stopPropagation();
                            const data = cell.getRow().getData();
                            if (data.is_parent) return;
                            cell.getRow().toggleSelect();
                        }
                    },
                    {
                        title: 'Parent',
                        field: 'parent',
                        hozAlign: 'left',
                        headerHozAlign: 'center',
                        minWidth: 140,
                        widthGrow: 1
                    },
                    {
                        title: 'Sku',
                        field: 'sku',
                        hozAlign: 'left',
                        headerHozAlign: 'center',
                        minWidth: 160,
                        widthGrow: 1.2
                    },
                    {
                        title: 'INV',
                        field: 'INV',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        sorter: 'number',
                        width: 90,
                        formatter: function (cell) {
                            const v = parseFloat(cell.getValue()) || 0;
                            return v.toLocaleString();
                        }
                    },

                    {

                        title: 'Std Prc',

                        field: 'std_price',

                        hozAlign: 'center',

                        headerHozAlign: 'center',

                        sorter: 'number',

                        width: 100,

                        headerTooltip: 'Std Prc from LMP Overall. Same STANDARD_PRICE, including linked SKUs.',

                        formatter: function (cell) {

                            const v = parseFloat(cell.getValue());

                            if (!isFinite(v) || v <= 0) return '\u2014';

                            return '<span style="color:#198754;font-weight:600;">$' + v.toFixed(2) + '</span>';

                        }

                    },
                    salesColumn('eBay L30', 'ebay_l30', 'Units sold on eBay in the last 30 days.'),
                    salesColumn('eBay L90', 'ebay_l90', 'Units sold on eBay in the last 90 days (from the eBay orders, refreshed daily).'),
                    salesColumn('All sales', 'ebay_all_sales', 'Units sold on eBay over all the orders eBay still returns (up to about 2 years back, refreshed daily).'),
                    {
                        title: 'NRL/REQ',
                        field: 'nr_req',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        width: 110,
                        headerTooltip: 'Automatic from EbayTwoDataView NRL (same source as /ebay2-tabulator-view NRL column)',
                        formatter: formatNrReq
                    },
                    {
                        title: 'Buyer Link',
                        field: 'eBay_item_id',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        minWidth: 100,
                        widthGrow: 1,
                        headerTooltip: 'Dynamic buyer link: https://www.ebay.com/itm/{item_id}',
                        formatter: formatBuyerLink
                    },
                    {
                        title: 'Seller Link',
                        field: 'seller_item_link',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        minWidth: 100,
                        widthGrow: 1,
                        headerTooltip: 'Dynamic seller link: https://www.ebay.com/sh/lst/active?keyword={item_id}&source=filterbar&action=search',
                        formatter: formatSellerLink
                    },
                    {
                        title: 'Missing L',
                        field: 'listed',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        width: 130,
                        headerTooltip: 'Automatic from ebay_2_metrics.item_id (same Missing Listing logic as /ebay2-tabulator-view)',
                        formatter: formatListed
                    },
                    {
                        title: 'Mandatory',
                        field: 'field_mandatory',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        width: 110,
                        sorter: fieldCountSorter('m'),
                        headerTooltip: 'Mandatory fields with data / mandatory fields: the eBay required fields of the SKU category. Green when all have data, red when some are missing. Data is from our app (Technical Specifications).',
                        formatter: fieldCountFormatter('m', 'mandatory')
                    },
                    {
                        title: 'Missing',
                        field: 'field_all',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        width: 110,
                        sorter: fieldCountSorter('a'),
                        headerTooltip: 'Fields missing / all fields of the SKU category (required fields, fields saved for the category and UPC). Green when none are missing, red when some are. The number under the title is the total across all listings. Data is from our app (Technical Specifications).',
                        formatter: fieldCountFormatter('a', 'fields', true)
                    },
                    {
                        title: 'Missing data',
                        field: 'field_missing_data',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        width: 110,
                        headerTooltip: 'Red dot = some data is missing. Click it to see what is missing, grouped.',
                        formatter: missingDataFormatter,
                        cellClick: function (e, cell) {
                            if (e.target.closest && e.target.closest('.md-dot--red')) openMissingDataModal(cell.getRow().getData());
                        }
                    },
                    {
                        title: 'Actions',
                        field: 'listing_actions',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        width: 96,
                        headerTooltip: 'Relist = end the live eBay listing, then publish it again. Delete = end the live eBay listing.',
                        formatter: listingActionsFormatter
                    }
                ]
            });

            // Show / hide button for the eBay L30, L90 and All sales columns (remembered in this browser).
            ebayListingTable.on('tableBuilt', function () {
                if (localStorage.getItem(SALES_PREF_KEY) === '0') {
                    setTimeout(function () { setSalesVisible(false); }, 1500);
                }
            });
            $('#sales-toggle-btn').on('click', function () {
                const show = !salesColumnsVisible();
                setSalesVisible(show);
                localStorage.setItem(SALES_PREF_KEY, show ? '1' : '0');
            });

            $(document).on('click', '#ebay-listing-wrap .ebay-relist-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                runListingAction('relist', String($(this).attr('data-sku') || ''));
            });
            $(document).on('click', '#ebay-listing-wrap .ebay-delete-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                runListingAction('delete', String($(this).attr('data-sku') || ''));
            });

            ebayListingTable.on('dataProcessed', function () {
                hideLoader();
                loadFieldCounts();
                loadDrafts();
                updateFieldTotals();
                // /listing-ebay?missing=1 (link from the Missing L counts) opens on the Missing L list.
                const missingParam = new URLSearchParams(window.location.search).get('missing');
                if ((missingParam === '1' || missingParam === 'inv') && !window.__ebayMissingApplied) {
                    window.__ebayMissingApplied = true;
                    $('#row-data-type').val('sku');
                    $('#nr-req-filter').val('REQ');
                    $('#link-filter').val('all');
                    $('#listed-filter').val('Pending');
                    missingLFilterActive = missingParam === 'inv' ? 'inv' : 'all';
                    $('#inv-filter').val(missingLFilterActive === 'inv' ? 'inv-only' : 'all');
                    $(missingLFilterActive === 'inv' ? '#missing-l-inv-badge' : '#missing-l-badge').addClass('is-active');
                }
                applyListingFilters();
            });
            ebayListingTable.on('dataFiltered', function () {
                calculateTotals();
            });
            ebayListingTable.on('dataLoadError', function () {
                hideLoader();
                showNotification('danger', 'Failed to load data. Please try again.');
            });

            $('#row-data-type, #inv-filter, #nr-req-filter, #link-filter, #listed-filter').on('change', applyListingFilters);

            let missingLFilterActive = '';
            // Missing L badge → filter table to unlisted REQ SKUs (toggle).
            //   'all' = Missing L = 0 (every missing SKU), 'inv' = Missing L > 0 (INV above 0 only).
            function applyMissingLBadgeFilter(mode) {
                missingLFilterActive = missingLFilterActive === mode ? '' : mode;
                $('#missing-l-badge, #missing-l-inv-badge').removeClass('is-active');
                if (missingLFilterActive) {
                    $('#row-data-type').val('sku');
                    $('#nr-req-filter').val('REQ');
                    $('#link-filter').val('all');
                    $('#listed-filter').val('Pending');
                    $('#inv-filter').val(missingLFilterActive === 'inv' ? 'inv-only' : 'all');
                    $(missingLFilterActive === 'inv' ? '#missing-l-inv-badge' : '#missing-l-badge').addClass('is-active');
                } else {
                    $('#listed-filter').val('all');
                    $('#nr-req-filter').val('all');
                    $('#inv-filter').val('all');
                }
                applyListingFilters();
            }
            [['#missing-l-badge', 'all'], ['#missing-l-inv-badge', 'inv']].forEach(function (pair) {
                $(document).on('click', pair[0], function () {
                    applyMissingLBadgeFilter(pair[1]);
                });
                $(document).on('keydown', pair[0], function (e) {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        applyMissingLBadgeFilter(pair[1]);
                    }
                });
            });
            $('#listed-filter, #nr-req-filter, #inv-filter, #row-data-type').on('change.missingLBadge', function () {
                if (!missingLFilterActive) return;
                const stillMissing =
                    $('#listed-filter').val() === 'Pending' &&
                    $('#nr-req-filter').val() === 'REQ' &&
                    $('#row-data-type').val() === 'sku' &&
                    $('#inv-filter').val() !== 'inv-zero' &&
                    ($('#inv-filter').val() === 'inv-only') === (missingLFilterActive === 'inv');
                if (!stillMissing) {
                    missingLFilterActive = '';
                    $('#missing-l-badge, #missing-l-inv-badge').removeClass('is-active');
                }
            });

            $('#import-btn').on('click', function () {
                showBsModal('importModal');
            });

            $(document).on('click', '#confirmImportBtn', function () {
                const file = $('#importFile')[0].files[0];
                if (!file) {
                    alert('Please select a file to import.');
                    return;
                }

                const formData = new FormData();
                formData.append('file', file);

                showLoader();
                $.ajax({
                    url: "{{ route('listing_ebay.import') }}",
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    success: function (response) {
                        hideBsModal('importModal');
                        $('#importFile').val('');
                        let message = 'File imported successfully!';
                        if (response.success) {
                            message = response.success;
                            if (response.processed !== undefined) {
                                message += ` (Processed: ${response.processed}`;
                                if (response.skipped !== undefined) message += `, Skipped: ${response.skipped}`;
                                if (response.errors !== undefined && response.errors > 0) message += `, Errors: ${response.errors}`;
                                message += ')';
                            }
                        }
                        showNotification('success', message);
                        ebayListingTable.setData('/listing_ebay/view-data');
                    },
                    error: function (xhr) {
                        hideLoader();
                        let errorMessage = 'Import failed';
                        if (xhr.responseJSON && xhr.responseJSON.error) {
                            errorMessage = xhr.responseJSON.error;
                        }
                        showNotification('danger', errorMessage);
                    }
                });
            });

        });
    </script>

    <script>
        window.listingPageConfig = {
            wrap: '#ebay-listing-wrap',
            tableId: 'ebayListing-table',
            exportName: 'ebay_listing',
            channel: 'ebay',
            channelLabel: "eBay",
            publishColumnTitle: 'Create draft',
            publishButtonLabel: 'Create draft',
            publishColumnBefore: 'field_all',
            publishDraftAfter: 'field_missing_data',
            createDraftUrl: '/listing_ebay/create-draft',
            publishDraftUrl: '/listing_ebay/publish-draft',
            publishDraftUsesModal: true,
            // Export: the filtered rows, and only the columns that are showing (button / Columns box hide the rest).
            exportVisibleColumns: true,
            exportSkipFields: ['listing_actions', 'publish_to_marketplace', 'publish_draft'],
            exportValue: function (field, row) {
                switch (field) {
                    case 'nr_req': return row.nr_req === 'NR' ? 'NRL' : (row.nr_req || '');
                    case 'listed': return row.listed === 'Pending' ? 'Missing L' : (row.listed || '');
                    case 'eBay_item_id': {
                        const id = String(row.eBay_item_id || '').trim();
                        return id ? 'https://www.ebay.com/itm/' + id : '';
                    }
                    case 'seller_item_link': {
                        const id = String(row.eBay_item_id || '').trim();
                        return id ? 'https://www.ebay.com/sh/lst/active?keyword=' + id + '&source=filterbar&action=search' : '';
                    }
                    case 'field_mandatory': {
                        const p = fieldCountPair(row, 'm');
                        return p ? p[0] + '/' + p[1] : '';
                    }
                    case 'field_all': {
                        const p = fieldCountPair(row, 'a');
                        return p ? (p[1] - p[0]) + '/' + p[1] : '';
                    }
                    case 'field_missing_data': {
                        const info = missingDataFor(row);
                        if (!info) return '';
                        const names = (info.all || []).slice();
                        (info.required || []).forEach(function (n) {
                            if (!names.some(function (x) { return specNameKey(x) === specNameKey(n); })) names.push(n);
                        });
                        return names.join('; ');
                    }
                    case 'std_price': {
                        const v = parseFloat(row.std_price);
                        return isFinite(v) && v > 0 ? v.toFixed(2) : '';
                    }
                }
                return undefined;
            },
            // Publish dialog Status column: every specific with data / every specific, and images / 13.
            // Each is green when complete, red when not.
            publishStatusHtml: function (sku) {
                if (fieldCountsState !== 'ready') return '';
                const entry = fieldCounts[fieldCountKey(sku)];
                if (!entry) return '';
                const part = function (label, have, total, title, missing) {
                    const ok = have >= total;
                    return '<div style="color:' + (ok ? '#16a34a' : '#dc2626') + ';font-weight:700;white-space:nowrap;" title="' +
                        escapeHtml(missing ? title : 'All ' + total + ' ' + label.toLowerCase() + ' are there') + '">' +
                        label + ' ' + have + '/' + total + '</div>';
                };
                let html = '';
                const pair = fieldCountPair({ sku: sku }, 'a');
                if (pair) {
                    const names = (entry.a && entry.a[2]) || [];
                    html += part('Specifics', pair[0], pair[1], (pair[1] - pair[0]) + ' specifics missing: ' + names.join(', '), pair[0] < pair[1]);
                }
                if (typeof entry.i === 'number') {
                    html += part('Images', entry.i, 13, entry.i + ' of 13 images saved', entry.i < 13);
                }
                return html;
            },
            draftStatusFor: function (sku) { return draftStatuses[fieldCountKey(sku)] || ''; },
            onDraftCreated: function (sku, state) {
                draftStatuses[fieldCountKey(sku)] = state;
                if (ebayListingTable) ebayListingTable.redraw(true);
            },
            previewUrl: '/listing_ebay/save-status',
            publishUrl: '/listing_ebay/save-status'
        };
    </script>
    <script src="{{ asset('js/listing-page-tools.js') }}?v={{ @filemtime(public_path('js/listing-page-tools.js')) }}{{ @filemtime(public_path('js/listing-page-tools.js')) ?: 0 }}"></script>
@include('partials.listing-sku-search')
@endsection
