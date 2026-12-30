@extends('layouts.vertical', ['title' => 'Business Analytics', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }
        
        /* Vertical column headers */
        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            white-space: nowrap;
            transform: rotate(180deg);
            height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 600;
        }
        
        .tabulator .tabulator-header .tabulator-col {
            height: 80px !important;
        }

        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0px !important;
        }

        /* Sku Link LMP (same as Amazon / Newegg / Shein) */
        .tabulator .tabulator-cell.linked-sku-col .linked-sku-badge:hover {
            background-color: #cffafe !important;
        }
        .linked-sku-badge-wrap {
            display: inline-flex;
            align-items: center;
            gap: 2px;
        }
        .linked-sku-badge-wrap .sku-link-lmp-remove {
            font-size: 0.55rem;
            opacity: 0.65;
            padding: 0;
            margin-left: 2px;
        }
        .linked-sku-badge-wrap .sku-link-lmp-remove:hover {
            opacity: 1;
        }
        .sku-link-lmp-suggestion-item {
            cursor: pointer;
        }
        .sku-link-lmp-suggestion-item .form-check-input {
            pointer-events: none;
        }
        .sku-link-lmp-selected-chip {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 8px;
            border-radius: 999px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            font-size: 12px;
            margin: 2px;
        }
        .sku-link-lmp-selected-chip button {
            border: 0;
            background: transparent;
            padding: 0;
            line-height: 1;
            font-size: 14px;
            color: #64748b;
        }

        /* Custom pagination label */
        .tabulator-paginator label {
            margin-right: 5px;
        }

        /* ========== STATUS INDICATORS ========== */
        .status-circle {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 8px;
            border: 1px solid #ddd;
        }

        .status-circle.default {
            background-color: #6c757d;
        }

        .status-circle.red {
            background-color: #dc3545;
        }

        .status-circle.yellow {
            background-color: #ffc107;
        }

        .status-circle.blue {
            background-color: #3591dc;
        }

        .status-circle.green {
            background-color: #28a745;
        }

        .status-circle.pink {
            background-color: #e83e8c;
        }

        /* ========== DROPDOWN STYLING ========== */
        /* Match /amazon-tabulator-view: wrap + auto-width selects so sidebar open doesn't clip labels.
           Keep toolbar z-index BELOW .leftside-menu (1000) — high z-index was painting filters over the sidebar. */
        .shopify-b2b-toolbar {
            position: relative;
            z-index: auto;
            overflow: visible !important;
            flex-wrap: wrap !important;
            gap: 8px 10px !important;
        }
        .shopify-b2b-toolbar .form-select {
            width: auto !important;
            max-width: 130px;
            padding-right: 1.35rem !important;
            padding-left: 0.5rem !important;
            background-position: right 0.35rem center !important;
        }
        .shopify-b2b-page .card,
        .shopify-b2b-page .card-body {
            overflow: visible;
        }
        .shopify-b2b-page .card-body.shopify-b2b-controls {
            display: flex;
            flex-direction: column;
            gap: 6px;
            padding: 8px 10px !important;
        }
        .shopify-b2b-page .shopify-b2b-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            min-height: 32px;
            overflow: visible;
        }
        .shopify-b2b-toolbar .dropdown,
        .shopify-b2b-toolbar .btn-group,
        .shopify-b2b-toolbar .manual-dropdown-container {
            position: relative;
            z-index: 2;
        }
        .shopify-b2b-toolbar .dropdown-menu,
        .manual-dropdown-container .dropdown-menu {
            z-index: 20 !important;
        }

        .manual-dropdown-container {
            position: relative;
            display: inline-block;
        }

        .manual-dropdown-container .dropdown-menu {
            position: absolute;
            top: 100%;
            left: 0;
            z-index: 20;
            display: none;
            min-width: 200px;
            padding: 0.5rem 0;
            margin: 0;
            background-color: #fff;
            border: 1px solid #dee2e6;
            border-radius: 0.375rem;
            box-shadow: 0 0.25rem 0.75rem rgba(0, 0, 0, 0.15);
        }

        .manual-dropdown-container.show .dropdown-menu {
            display: block;
        }

        .dropdown-item {
            display: block;
            width: 100%;
            padding: 0.5rem 1rem;
            clear: both;
            font-weight: 400;
            color: #212529;
            text-align: inherit;
            text-decoration: none;
            white-space: nowrap;
            background-color: transparent;
            border: 0;
            cursor: pointer;
        }

        .dropdown-item:hover {
            color: #1e2125;
            background-color: #e9ecef;
        }

        /* ========== FULL-WIDTH PAGE LAYOUT ========== */
        .content-page > .content > .container-fluid {
            padding-left: 12px;
            padding-right: 12px;
            max-width: 100%;
        }
        .shopify-b2b-page .row {
            margin-left: 0;
            margin-right: 0;
        }
        .shopify-b2b-page .row > [class*="col-"],
        .shopify-b2b-page > .row > .card {
            padding-left: 0;
            padding-right: 0;
        }
        .shopify-b2b-page .card { border-radius: 10px; }
        .shopify-b2b-page .card-body { padding: 12px 14px; }
        #lmpModal .lmp-modal-sp-box,
        #lmpModal .lmp-sp-col-th,
        #lmpModal .lmp-sp-cell {
            display: none !important;
        }
        #lmpModal .lmp-add-one-line {
            display: flex;
            flex-wrap: nowrap;
            align-items: flex-end;
            gap: 8px;
        }
        #lmpModal .lmp-add-one-line .lmp-field {
            flex: 1 1 0;
            min-width: 0;
        }
        #lmpModal .lmp-add-one-line .lmp-field-sku { flex: 0 0 130px; }
        #lmpModal .lmp-add-one-line .lmp-field-price { flex: 0 0 90px; }
        #lmpModal .lmp-add-one-line .lmp-field-actions {
            display: flex;
            gap: 4px;
            flex: 0 0 auto;
        }
        #lmpModal .lmp-add-one-line .form-label {
            font-size: 11px;
            margin-bottom: 2px;
        }
        #lmpModal .lmp-add-one-line .form-control {
            height: 32px;
            font-size: 12px;
        }
        #lmpModal .lmp-add-one-line .btn {
            height: 32px;
        }
        .shopify-b2b-page #summary-stats {
            order: 0;
            padding: 0 !important;
            margin: 0 !important;
            background: transparent !important;
        }
        .shopify-b2b-page #summary-stats {
            width: 100%;
        }
        .shopify-b2b-page #summary-stats .summary-badges-row {
            display: flex;
            flex-wrap: wrap;
            align-items: stretch;
            gap: 6px !important;
            width: 100%;
            flex: 1 1 100%;
            min-width: 0;
        }
        /* Only style direct badges; badges inside .analytics-card are sized by components/analytics-card */
        .shopify-b2b-page #summary-stats .summary-badges-row > .badge {
            font-size: 0.75rem !important;
            padding: 0.32rem 0.65rem !important;
            white-space: nowrap;
            flex: 0 0 auto;
            width: auto;
            min-width: 0;
            box-sizing: border-box;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            text-align: center;
            border-radius: 0.375rem;
        }
        .shopify-b2b-page .shopify-b2b-toolbar {
            flex-wrap: wrap !important;
            gap: 6px !important;
        }
        .shopify-b2b-page .shopify-b2b-toolbar > * {
            flex-shrink: 0;
        }

        /* Parent summary rows (Amazon-style) */
        #reverb-table .tabulator-row.parent-row,
        #reverb-table .tabulator-row.parent-row .tabulator-cell {
            background-color: rgba(189, 224, 255, 0.55) !important;
            font-weight: 600;
        }
        #reverb-table .tabulator-row.parent-row:hover,
        #reverb-table .tabulator-row.parent-row:hover .tabulator-cell {
            background-color: rgba(189, 224, 255, 0.8) !important;
        }

        /* Column visibility — grouped menu (Basic / Pricing / Advertisement / Other) */
        #column-dropdown-menu.column-dropdown-multicol,
        #column-dropdown-menu.analytics-col-vis-menu {
            column-count: unset !important;
            right: 0 !important;
            left: auto !important;
        }
        #reverb-table {
            width: 100% !important;
        }
        #reverb-table .tabulator-tableholder {
            overflow-x: auto !important;
        }
        #reverb-table .tabulator-cell {
            white-space: nowrap !important;
            text-overflow: clip !important;
        }

        /* ========== SKU / PARENT SEARCH (inline after NPFT badge) ========== */
        .shopify-b2b-search-group {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            overflow: hidden;
            height: 38px;
            transition: border-color 0.15s, box-shadow 0.15s;
        }
        .shopify-b2b-search-group:focus-within {
            border-color: #0d6efd;
            box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.15);
        }
        .shopify-b2b-search-group .input-group-text {
            background: transparent;
            border: 0;
            color: #94a3b8;
            padding: 0 8px 0 10px;
            font-size: 0.8rem;
        }
        .shopify-b2b-search-group #sku-search,
        .shopify-b2b-search-group #parent-search {
            border: 0;
            background: transparent;
            box-shadow: none !important;
            height: 36px;
            font-size: 0.85rem;
            color: #1e293b;
            padding-left: 2px;
        }
        .shopify-b2b-search-group #sku-search::placeholder,
        .shopify-b2b-search-group #parent-search::placeholder { color: #94a3b8; }
        .shopify-b2b-search-group #sku-search:focus,
        .shopify-b2b-search-group #parent-search:focus { outline: none; border: 0; }

        .shopify-b2b-push-row-btn {
            border: 0;
            background: transparent;
            color: #fd7e14;
            padding: 0 4px;
            cursor: pointer;
            line-height: 1;
        }
        .shopify-b2b-push-row-btn:hover { color: #dc6502; }
        .shopify-b2b-push-row-btn:disabled { opacity: 0.5; cursor: wait; }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'shopify_b2b', 'ruleDrawers' => true])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'shopify_b2b', 'ruleDrawers' => true])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'css'])
        @include('partials.ebay-rule-drawers', ['ebayDrawerPart' => 'css'])
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Business Analytics',
        'sub_title' => '',
    ])
    <div class="toast-container"></div>

    {{-- Sku Link LMP Modal (shared sku.link.lmp.* routes — same as Amazon) --}}
    <div class="modal fade" id="skuLinkLmpModal" tabindex="-1" aria-labelledby="skuLinkLmpModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="skuLinkLmpModalLabel">Sku Link LMP</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-2">Link one or more SKUs to <strong id="sku-link-lmp-source"></strong>. All linked SKUs will show each other's LMP.</p>
                    <label for="sku-link-lmp-input" class="form-label mb-1">Search SKU to link</label>
                    <input type="text" id="sku-link-lmp-input" class="form-control" placeholder="Search or enter SKU..." autocomplete="off">
                    <div id="sku-link-lmp-suggestions" class="list-group mt-2 d-none" style="max-height: 220px; overflow-y: auto;"></div>
                    <div id="sku-link-lmp-selected-wrap" class="mt-2 d-none">
                        <div class="small text-muted mb-1">Selected to link (<span id="sku-link-lmp-selected-count">0</span>):</div>
                        <div id="sku-link-lmp-selected-skus" class="d-flex flex-wrap"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="sku-link-lmp-save-btn">
                        <i class="fas fa-link"></i> <span id="sku-link-lmp-save-btn-label">Link SKU(s)</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Google LMP Competitors Modal (same as /shopify-b2c-pricing) --}}
    <div class="modal fade" id="lmpModal" tabindex="-1" aria-hidden="true" data-skip-lmp-sp="1">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fa fa-shopping-cart"></i> Google LMP Competitors for SKU: <span id="lmpSku"></span>
                    </h5>
                    <a href="#" id="lmpOpenGoogleSearch" class="btn btn-sm btn-outline-light ms-auto me-2" target="_blank" rel="noopener">
                        <i class="fa fa-search"></i> Open Google Search
                    </a>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="card mb-3 border-success">
                        <div class="card-body py-2">
                            <form id="addGoogleLmpForm" class="lmp-add-one-line">
                                <div class="lmp-field lmp-field-sku">
                                    <label class="form-label mb-0" for="addLmpSku">SKU</label>
                                    <input type="text" class="form-control form-control-sm" id="addLmpSku" readonly>
                                </div>
                                <div class="lmp-field">
                                    <label class="form-label mb-0" for="addLmpProductId">Product ID <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-sm" id="addLmpProductId" placeholder="Google product id" required>
                                </div>
                                <div class="lmp-field">
                                    <label class="form-label mb-0" for="addLmpSource">Source</label>
                                    <input type="text" class="form-control form-control-sm" id="addLmpSource" placeholder="e.g. Walmart">
                                </div>
                                <div class="lmp-field lmp-field-price">
                                    <label class="form-label mb-0" for="addLmpPrice">Price <span class="text-danger">*</span></label>
                                    <input type="number" class="form-control form-control-sm" id="addLmpPrice" placeholder="29.99" step="0.01" min="0.01" required>
                                </div>
                                <div class="lmp-field lmp-field-price">
                                    <label class="form-label mb-0" for="addLmpShipping" title="Shipping is added to the price: LMP = Price + Shipping">Shipping</label>
                                    <input type="number" class="form-control form-control-sm" id="addLmpShipping" placeholder="0.00" step="0.01" min="0" value="">
                                </div>
                                <div class="lmp-field">
                                    <label class="form-label mb-0" for="addLmpTitle">Title</label>
                                    <input type="text" class="form-control form-control-sm" id="addLmpTitle" placeholder="Product title">
                                </div>
                                <div class="lmp-field">
                                    <label class="form-label mb-0" for="addLmpLink">Link</label>
                                    <input type="url" class="form-control form-control-sm" id="addLmpLink" placeholder="https://...">
                                </div>
                                <div class="lmp-field-actions">
                                    <button type="submit" class="btn btn-success btn-sm" title="Add competitor">
                                        <i class="fa fa-plus"></i>
                                    </button>
                                    <button type="reset" class="btn btn-secondary btn-sm" title="Clear">
                                        <i class="fa fa-undo"></i>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div id="lmpDataList">
                        <div class="text-center py-5">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading competitors...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="shopify-b2b-page">
    <div class="row">
        <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-body py-2 shopify-b2b-controls">
                <div id="summary-stats" class="shopify-b2b-row shopify-b2b-row-badges">
                    <div class="d-flex flex-wrap gap-2 summary-badges-row">
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales & Profit">
                                <span class="badge bg-success fs-6 p-2 d-none" id="total-pft-amt-badge" style="color: black; font-weight: bold;">PFT: $0</span>
                                <span class="badge bg-primary fs-6 p-2" id="total-sales-amt-badge"
                                      style="color: black; font-weight: bold;"
                                      title="L30 Net Sales from shopify_b2b_daily_data (matches /shopify-b2b/daily-sales Net Sales card and the Shopify row on /all-marketplace-master). Page-level total — unaffected by table filters.">Sales: ${{ number_format((float) ($shopifyB2bL30Sales ?? 0), 0) }}</span>
                                <span class="badge bg-secondary fs-6 p-2" id="total-orders-badge"
                                      style="color: white; font-weight: bold;"
                                      title="L30 distinct orders from shopify_b2b_daily_data (matches /shopify-b2b/daily-sales and /all-marketplace-master Shopify B2B row).">Orders: {{ number_format((int) ($shopifyB2bL30Orders ?? 0)) }}</span>
                                <span class="badge bg-info fs-6 p-2" id="avg-gpft-badge" style="color: black; font-weight: bold;">GPFT: 0%</span>
                                <span class="badge bg-info fs-6 p-2 d-none" id="total-cogs-badge" style="color: black; font-weight: bold;">COGS: $0</span>
                                <span class="badge bg-secondary fs-6 p-2" id="roi-percent-badge" style="color: black; font-weight: bold;" title="GROI% = Σ PFT ÷ Σ COGS × 100 — same as /shopify-b2b/daily-sales">GROI: 0%</span>
                                <span class="badge fs-6 p-2" id="nroi-percent-badge" style="background-color: #e83e8c; color: white; font-weight: bold;">NROI: 0%</span>
                                <span class="badge fs-6 p-2" id="avg-npft-badge" style="background-color: #fd7e14; color: white; font-weight: bold;">NPFT: 0%</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing">
                                <span class="badge bg-warning fs-6 p-2 d-none" id="avg-price-badge" style="color: black; font-weight: bold;">Price: $0</span>
                                <span class="badge bg-primary fs-6 p-2 d-none" id="total-inv-badge" style="color: black; font-weight: bold;">INV: 0</span>
                                <span class="badge fs-6 p-2" id="total-views-badge" style="background-color: #0d6efd; color: white; font-weight: bold;" title="Sum of L30 product page views (sessions)">Views: 0</span>
                                <span class="badge fs-6 p-2" id="avg-cvr-badge" style="background-color: #20c997; color: #000; font-weight: bold;" title="Overall CVR = Qty ÷ Views">CVR: 0%</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'shopifyb2b'])
                                <span class="badge bg-info fs-6 p-2" id="total-b2b-l30-badge" style="color: black; font-weight: bold;">B2B L30: 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Rows & Sold">
                                <span class="badge fs-6 p-2" id="row-count-badge"
                                      style="background-color:#212529;color:#fff;font-weight:bold;"
                                      title="SKU rows currently shown (parents excluded). Updates with filters.">Rows: 0</span>
                                <span class="badge bg-danger fs-6 p-2" id="zero-sold-count-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter B2B L30 = 0">0 Sold: 0</span>
                                <span class="badge fs-6 p-2" id="more-sold-count-badge" style="background-color: #28a745; color: white; font-weight: bold; cursor: pointer;" title="Click to filter B2B L30 > 0">&gt;0 Sold: 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Price & LMP Alerts">
                                <span class="badge fs-6 p-2" id="shopifyb2b-blue-triangle-badge"
                                    style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Blue triangle: S PRC ≠ Price. Click to show only those rows. Click again to clear.">
                                    <i class="fas fa-exclamation-triangle"></i> 0</span>
                                @include('partials.channel-clearance-badge', ['chClrPart' => 'badge', 'chClrBadgeId' => 'shopifyb2b-clearance-badge'])
                                @include('partials.lmp-missing-badge', ['lmpBadgeId' => 'shopifyb2b-lmp-missing-badge', 'lmpChannelKey' => 'shopifyb2b'])
                                @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'shopifyb2b-price-gt-lmp-badge', 'pglChannelKey' => 'shopifyb2b', 'pglPriceField' => 'Price'])
                                @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'shopifyb2b-price-lt80-lmp-badge', 'pltChannelKey' => 'shopifyb2b', 'pltPriceField' => 'Price'])
                                <x-analytics-push-price />
                            </x-analytics-card>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center shopify-b2b-toolbar shopify-b2b-row shopify-b2b-row-filters" id="shopify-b2b-filter-bar">
                    <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Search Parent..." style="width: 140px;">
                    <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search SKU..." style="width: 140px;">

                    <select id="inventory-filter" class="form-select form-select-sm" title="Inventory filter">
                        <option value="all">INV</option>
                        <option value="zero">Zero</option>
                        <option value="more" selected>More</option>
                    </select>

                    <select id="nrl-filter" class="form-select form-select-sm" title="REQ / NR filter">
                        <option value="all">ALL</option>
                        <option value="REQ" selected>REQ</option>
                        <option value="NR">NR</option>
                    </select>

                    <select id="gpft-filter" class="form-select form-select-sm" title="GPFT% filter">
                        <option value="all">GPFT%</option>
                        <option value="negative">Negative</option>
                        <option value="0-10">0-10%</option>
                        <option value="10-20">10-20%</option>
                        <option value="20-30">20-30%</option>
                        <option value="30-40">30-40%</option>
                        <option value="40-50">40-50%</option>
                        <option value="50plus">Above 50%</option>
                    </select>

                    <select id="cvr-filter" class="form-select form-select-sm"
                        title="CVR = B2B L30 ÷ Views">
                        <option value="all">CVR%</option>
                        <option value="0-0">0%</option>
                        <option value="0-3">0-3%</option>
                        <option value="3-7">3-7%</option>
                        <option value="7-13">7-13%</option>
                        <option value="13plus">13%+</option>
                    </select>

                    {{-- Sold dropdown (mirrors Amazon tabulator + /doba page). Backed by `B2B L30`:
                         all  → no filter
                         sold → B2B L30 > 0
                         zero → B2B L30 = 0
                         Acts as the single source of truth — the #zero-sold-count-badge and
                         #more-sold-count-badge click handlers just write into this dropdown so
                         the badges and dropdown can never disagree. --}}
                    <select id="sold-filter" class="form-select form-select-sm" title="Filter by B2B L30 sold quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>

                    <select id="pl30-trend-filter" class="form-select form-select-sm"
                        title="PB2B L30 arrow: Up = PB2B L30 &gt; B2B L30, Down = PB2B L30 &lt; B2B L30, Equal = same">
                        <option value="all" selected>PB2B L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>

                    <select id="nroi-filter" class="form-select form-select-sm"
                            title="NROI% — same bands as the NROI% colours">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>
                    <select id="npft-filter" class="form-select form-select-sm"
                            title="NPFT% — same bands as the NPFT% colours">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>

                    <select id="roi-filter" class="form-select form-select-sm">
                        <option value="all">GROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-60">40–60%</option>
                        <option value="60-80">60–80%</option>
                        <option value="80-100">80–100%</option>
                        <option value="gt100">100%+</option>
                    </select>

                    {{-- Row type filter (All Rows / Parents / SKUs) – same as Amazon tabulator --}}
                    <select id="parent-filter" class="form-select form-select-sm" title="Filter by row type">
                        <option value="all">All Rows</option>
                        <option value="parents">Parents</option>
                        <option value="skus" selected>SKUs</option>
                    </select>

                    <!-- DIL Filter — Amz slabs (Red <25 / Green 25-50 / Pink 50%+) -->
                    <div class="dropdown manual-dropdown-container">
                        <button class="btn btn-sm btn-light dropdown-toggle" type="button" id="dilFilterDropdown"
                            title="DIL% = OV L30 / INV × 100">
                            <span class="status-circle default"></span> DIL%
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="dilFilterDropdown">
                            <li><a class="dropdown-item column-filter active" href="#" data-column="dil_percent" data-color="all">
                                    <span class="status-circle default"></span> All DIL</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="red">
                                    <span class="status-circle red"></span> Red (&lt;25%)</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="green">
                                    <span class="status-circle green"></span> Green (25-50%)</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="pink">
                                    <span class="status-circle pink"></span> Pink (50%+)</a></li>
                        </ul>
                    </div>

                    <!-- Column Visibility Dropdown (icon-only; includes Show All) -->
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown"
                            data-bs-auto-close="outside"
                            data-bs-display="static" aria-expanded="false"
                            title="Columns">
                            <i class="fa fa-eye"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end column-dropdown-multicol" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu">
                            <!-- Columns will be populated by JavaScript -->
                        </ul>
                    </div>

                    <button id="export-btn" class="btn btn-sm btn-dark" title="Export CSV">
                        <i class="fas fa-file-excel"></i>
                    </button>

                    <button type="button" id="shopify-b2b-pull-price-btn" class="btn btn-sm btn-info"
                            title="Pull Price and Views from business5core.com (selected SKUs, or all if none selected)">
                        <i class="fas fa-cloud-download-alt"></i> Pull Price
                    </button>

                    <a href="{{ route('business5core.volume-pricing') }}" class="btn btn-sm btn-success"
                       title="Buy 2 / Buy 3 / Buy 4 from the same Weight, Dil, and Std NPFT slabs as eBay 1">
                        <i class="fas fa-tags"></i> Volume Pricing
                    </a>

                    {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view) --}}
                    <div class="btn-group">
                        <button type="button" id="shopify-b2b-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                            <i class="fas fa-percent"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" id="shopify-b2b-price-pct-dropdown">
                            <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                            <li><a class="dropdown-item" href="#" id="menu-clear-sprice-btn" title="Clear S PRC of the selected SKUs"><i class="fas fa-eraser text-danger"></i> Clear SPRICE</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                        </ul>
                    </div>
                    <button id="clear-sprice-btn" class="btn btn-sm btn-danger" title="Clear SPRICE for selected SKUs (use the left checkbox column)" aria-label="Clear SPRICE"><i class="fas fa-eraser"></i></button>
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'shopify_b2b', 'amzRuleMode' => 'dec'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'shopify_b2b', 'amzRuleMode' => 'inc'])

                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'shopify_b2b'])
                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'shopify_b2b'])
                </div>

                {{-- Prc Mode apply bar (hidden until a mode is picked) --}}
                <div id="sb2b-prc-bar" class="d-none p-2 bg-light border rounded">
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <span id="sb2b-prc-type-block" class="d-flex align-items-center gap-2">
                            <label class="mb-0 fw-bold" for="sb2b-prc-type-select">Type:</label>
                            <select id="sb2b-prc-type-select" class="form-select form-select-sm" style="width: 130px; max-width: none;">
                                <option value="percentage">Percent (%)</option>
                                <option value="value">Value ($)</option>
                            </select>
                        </span>
                        <label class="mb-0 fw-bold" id="sb2b-prc-label" for="sb2b-prc-input">Value:</label>
                        <input type="number" id="sb2b-prc-input" class="form-control form-control-sm"
                               placeholder="Enter percentage" step="0.01" min="0" style="width: 170px;">
                        <button type="button" id="sb2b-prc-apply-btn" class="btn btn-sm btn-primary">
                            <i class="fas fa-check"></i> Apply
                        </button>
                        <span id="sb2b-prc-selected-count" class="text-muted ms-2">(0 SKUs selected)</span>
                    </div>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="reverb-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column;">
                    <div id="reverb-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
        </div>
    </div>
    </div>
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'shopify_b2b', 'ruleDrawers' => true])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'shopify_b2b'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'shopify_b2b', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'shopify_b2b', 'amzRuleMode' => 'inc'])
@endsection

@section('script-bottom')
<script>
    const COLUMN_VIS_KEY = "shopify_b2b_tabulator_column_visibility";
    /** Stored in DB table channel_tabulator_column_settings (shared across all users — same as Amazon). */
    const TABULATOR_COLUMN_CHANNEL = 'shopify_b2b_tabulator';
    const TABULATOR_COLUMN_VISIBILITY_URL = '/tabulator-column-visibility';
    const GOOGLE_LMP_DATA_URL = @json(route('google.lmp.data'));
    const GOOGLE_LMP_ADD_URL = @json(route('google.lmp.add'));
    const GOOGLE_LMP_DELETE_URL = @json(route('google.lmp.delete'));
    const GOOGLE_SEARCH_URL = @json(route('repricer.google-search.index'));
    /** L30 sales + distinct order count from /shopify (shopify_b2b_daily_data with
     *  marketplace exclusions). Page-level totals — used to drive the Total
     *  Sales and Orders badges so this page agrees with /shopify and the
     *  /all-marketplace-master Shopify B2B row. Page filters do NOT narrow these
     *  numbers, mirroring how /shopify reports them. */
    const SHOPIFY_B2B_L30_SALES   = {{ (float) ($shopifyB2bL30Sales   ?? 0) }};
    const SHOPIFY_B2B_L30_ORDERS  = {{ (int)   ($shopifyB2bL30Orders  ?? 0) }};
    const SHOPIFY_B2B_L30_QTY     = {{ (int)   ($shopifyB2bL30Qty     ?? 0) }};
    /** Profit / cost / spend + derived percentages from the same /shopify snapshot
     *  the master Shopify row uses. Drives Total PFT, GPFT, Total Spend, TCOS,
     *  NPFT, and NROI badges on this page so they agree with /all-marketplace-master. */
    const SHOPIFY_B2B_TOTAL_PFT   = {{ (float) ($shopifyB2bTotalPft   ?? 0) }};
    const SHOPIFY_B2B_TOTAL_COGS  = {{ (float) ($shopifyB2bTotalCogs  ?? 0) }};
    const SHOPIFY_B2B_TOTAL_SPEND = {{ (float) ($shopifyB2bTotalSpend ?? 0) }};
    const SHOPIFY_B2B_GPFT_PCT    = {{ (float) ($shopifyB2bGpftPct    ?? 0) }};
    const SHOPIFY_B2B_GROI_PCT    = {{ (float) ($shopifyB2bGroiPct    ?? 0) }};
    const SHOPIFY_B2B_TCOS_PCT    = {{ (float) ($shopifyB2bTcosPct    ?? 0) }};
    const SHOPIFY_B2B_NPFT_PCT    = {{ (float) ($shopifyB2bNpftPct    ?? 0) }};
    const SHOPIFY_B2B_NROI_PCT    = {{ (float) ($shopifyB2bNroiPct    ?? 0) }};

    /**
     * Channel Ads% (TCOS badge) — same role as Amazon AMAZON_CHANNEL_ADS_PCT.
     */
    function shopifyChannelAdsPct() {
        return parseFloat(SHOPIFY_B2B_TCOS_PCT) || 0;
    }

    /** Amazon-style parent summary row (SKU like "PARENT 10 FR"). */
    function isShopifyB2bParentRow(row) {
        if (!row) return false;
        if (row.is_parent_summary === true) return true;
        const sku = String(row['(Child) sku'] || '').toUpperCase();
        return sku.includes('PARENT');
    }
    // A clearance SKU (Inv days clearance = YES) is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in Std prc vs dil
    // and Sprc Dil alike: (LP x (1 + NROI%)) / 0.95 (no Ship, no Ads). No slab, Diff, LMP or Std rule applies. The cell shows the price and a red C.
    window.CH_CLEARANCE_KEEPS_RULES = true;
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'shopify_b2b', 'ruleDrawers' => true, 'channelPromoTakehome' => 0.95])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'shopify_b2b', 'ruleDrawers' => true])
    @include('partials.lmp-ignore', ['lmpIgnorePart' => 'script'])
    @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
    @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'shopifyb2b', 'temuRuleLiveLabel' => 'Price'])

    function shopifyB2bSpriceRule() {
        if (typeof window.spriceActiveRule === 'function') return window.spriceActiveRule();
        return 'std';
    }
    function shopifyB2bRefreshSpriceCells() {
        if (typeof table === 'undefined' || !table || typeof table.getRows !== 'function') return;
        try {
            (table.getRows('visible') || []).forEach(function(row) {
                try { if (row && typeof row.reformat === 'function') row.reformat(); } catch (e) { /* ignore */ }
            });
        } catch (e) { /* ignore */ }
        if (typeof updateSummary === 'function') {
            try { updateSummary(); } catch (e2) { /* ignore */ }
        }
    }
    window.shopifyB2bSpriceRule = shopifyB2bSpriceRule;
    window.shopifyB2bRefreshSpriceCells = shopifyB2bRefreshSpriceCells;
    /** Sprc Dil price before the LMP cap and the Std Prc maximum. 0 when the rule gives none. */
    function shopifyB2bDilRawSprice(data) {
        if (typeof ebayDilGroiMetaForRow !== 'function') return 0;
        const meta = ebayDilGroiMetaForRow(data);
        const n = meta ? Number(meta.rawSprc > 0 ? meta.rawSprc : meta.sprc) : 0;
        return n > 0 ? Math.round(n * 100) / 100 : 0;
    }
    /** LMP (non-ignored) for the caps and the hover. */
    function shopifyB2bRowLmp(data) {
        if (window.SpriceLmpCap && typeof SpriceLmpCap.lmpOf === 'function') {
            const n = Number(SpriceLmpCap.lmpOf(data));
            if (n > 0) return Math.round(n * 100) / 100;
        }
        const raw = parseFloat(data && data.lmp_price) || 0;
        return raw > 0 ? Math.round(raw * 100) / 100 : 0;
    }
    /** No A Price / Amz cap on Shopify B2B. */
    function shopifyB2bAmzPrice() { return 0; }
    /** SGROI at a price, B2B unit (no Ship): ((price × 0.95 − LP) / LP) × 100. null without LP or price. */
    function shopifyB2bSgroiAtPrice(data, price) {
        const p = parseFloat(price);
        const lp = parseFloat(data && data.LP_productmaster);
        if (!(p > 0) || !(lp > 0)) return null;
        return ((p * 0.95 - lp) / lp) * 100;
    }
    /**
     * Same as /amazon-tabulator-view, Sprc Dil switch ON:
     *  - Dil price at/above LMP and SNROI at LMP >= 20%: S PRC = LMP x (1 - x%), x by the SKU's Dil band (Sprc Dil modal, LMP cap table).
     *  - Std Prc is the maximum when it is set.
     */
    function shopifyB2bCapDilSprice(data, raw) {
        let out = Math.round((parseFloat(raw) || 0) * 100) / 100;
        if (!(out > 0)) return 0;
        const lmp = shopifyB2bRowLmp(data);
        if (lmp > 0 && out + 0.0001 >= lmp) {
            const sg = shopifyB2bSgroiAtPrice(data, lmp);
            if (sg === null || sg >= 20) {
                const pct = (typeof window.ebayLmpReducePctForRow === 'function') ? Number(window.ebayLmpReducePctForRow(data)) : 3;
                out = Math.round(lmp * (1 - (isFinite(pct) ? pct : 3) / 100) * 100) / 100;
            }
        }
        const std = parseFloat(data && data.STANDARD_PRICE) || 0;
        if (std > 0 && out > std + 0.0001) out = Math.round(std * 100) / 100;
        return out;
    }
    function shopifyB2bDisplayedSprice(data) {
        if (!data || isShopifyB2bParentRow(data)) return 0;
        // Set by hand in the Price Increase modal: the page shows the saved price, not the rule price
        if (data.sprice_manual && (parseFloat(data.SPRICE) || 0) > 0) return parseFloat(data.SPRICE);
        // Cleared with the Clear SPRICE button: stays blank (no rule price) until reload or a rule switch.
        if (window.amzSpriceClearedSkus && window.amzSpriceClearedSkus.size > 0
            && window.amzSpriceClearedSkus.has(String(data['(Child) sku'] || '').trim().toUpperCase())) return 0;
        // Both switches OFF: no rule prices anything, the page shows the saved S PRC as it is.
        if (shopifyB2bSpriceRule() === 'none') {
            if (typeof chPromoTableSprice === 'function') {
                const savedNone = Number(chPromoTableSprice(data)) || 0;
                if (savedNone > 0) return savedNone;
            }
            return parseFloat(data.SPRICE) || 0;
        }
        if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) {
            return typeof window.ebayClearancePriceForRow === 'function' ? window.ebayClearancePriceForRow(data) : 0;
        }
        if (shopifyB2bSpriceRule() === 'dil') {
            // Sprc Dil: the rule price (Dil slab + CVR + Diff), then the LMP cap by Dil band, then Std Prc as the maximum.
            const raw = shopifyB2bDilRawSprice(data);
            return raw > 0 ? shopifyB2bCapDilSprice(data, raw) : 0;
        }
        if (typeof window.chStdPriceForRow === 'function') {
            const stdRule = Number(window.chStdPriceForRow(data)) || 0;
            if (stdRule > 0) return stdRule;
        }
        if (typeof chPromoTableSprice === 'function') {
            const saved = Number(chPromoTableSprice(data)) || 0;
            if (saved > 0) return saved;
        }
        return parseFloat(data.SPRICE) || 0;
    }
    function shopifyB2bSpriceMetrics(sprice, lp) {
        sprice = parseFloat(sprice) || 0;
        lp = parseFloat(lp) || 0;
        const ads = shopifyChannelAdsPct();
        const gross = (sprice * 0.95) - lp;
        const sgpft = sprice > 0 ? (gross / sprice) * 100 : 0;
        const sroi = lp > 0 ? (gross / lp) * 100 : 0;
        const snpft = sgpft - ads;
        const snroi = lp > 0 ? ((gross - sprice * (ads / 100)) / lp) * 100 : 0;
        return { sgpft: sgpft, sroi: sroi, snpft: snpft, snroi: snroi };
    }
    /** Dil Target NROI — SNROI/SGROI follow this, not the 2-decimal S PRC remainder. */
    function shopifyB2bDilTargetNroi(data) {
        if (typeof ebayDilGroiMetaForRow !== 'function') return null;
        const meta = ebayDilGroiMetaForRow(data);
        if (!meta || !(meta.sprc > 0) || meta.groi == null) return null;
        const n = Number(meta.groi);
        return isFinite(n) ? n : null;
    }
    function shopifyB2bRowPriceMetrics(data) {
        return shopifyB2bSpriceMetrics(data && data.Price, data && data.LP_productmaster);
    }
    function shopifyB2bRowSMetrics(data) {
        return shopifyB2bSpriceMetrics(shopifyB2bDisplayedSprice(data), data && data.LP_productmaster);
    }
    function shopifyB2bRowSpriceForAlert(data) {
        return shopifyB2bDisplayedSprice(data);
    }
    function shopifyB2bSpricePending(data) {
        const shown = shopifyB2bDisplayedSprice(data);
        const price = parseFloat(data && data.Price) || 0;
        return shown > 0 && price > 0 && Math.round(shown * 100) !== Math.round(price * 100);
    }
    function shopifyB2bDiffComparePrice(data) {
        const shown = shopifyB2bDisplayedSprice(data);
        if (shopifyB2bSpricePending(data)) return shown;
        const price = parseFloat(data && data.Price) || 0;
        return price > 0 ? price : shown;
    }
    /** Std Prc vs B2B Price: reduce / increase → red / green. */
    function shopifyB2bStdPrcChangeDotMeta(stdPrc, comparePrice) {
        const sp = parseFloat(stdPrc);
        const ap = parseFloat(comparePrice);
        if (!isFinite(sp) || sp <= 0 || !isFinite(ap) || ap <= 0) return null;
        const sp2 = sp.toFixed(2);
        const ap2 = ap.toFixed(2);
        if (parseFloat(sp2) < parseFloat(ap2)) {
            return { kind: 'reduce', color: '#dc3545', title: 'Reduce vs B2B Price' };
        }
        if (parseFloat(sp2) > parseFloat(ap2)) {
            return { kind: 'increase', color: '#28a745', title: 'Increase vs B2B Price' };
        }
        return null;
    }

    function shopifyB2bStdPrcChangeDotHtml(stdPrc, comparePrice) {
        const meta = shopifyB2bStdPrcChangeDotMeta(stdPrc, comparePrice);
        if (!meta) return '';
        return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
            'background:' + meta.color + ';flex-shrink:0;" title="' + meta.title + ' — Std Prc (shared with Amazon)"></span>';
    }

    /** Apply STANDARD_PRICE to a SKU row + all Sku Link LMP siblings in the grid */
    function applyShopifyB2bStandardPriceToLinkedRows(sku, std, appliedSkus) {
        if (typeof table === 'undefined' || !table) return null;
        const target = String(sku || '').trim().toUpperCase();
        const appliedSet = new Set(
            (Array.isArray(appliedSkus) ? appliedSkus : [])
                .map(function(s) { return String(s || '').trim().toUpperCase(); })
                .filter(Boolean)
        );
        if (target) appliedSet.add(target);

        let primaryRow = null;
        (table.getRows('all') || table.getRows() || []).forEach(function(r) {
            const d = r.getData();
            if (!d || isShopifyB2bParentRow(d)) return;
            const rowSku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim();
            if (!rowSku) return;
            const rowKey = rowSku.toUpperCase();
            const linked = Array.isArray(d.linked_lmp_skus) ? d.linked_lmp_skus : [];
            const inGroup = appliedSet.has(rowKey)
                || linked.some(function(s) { return String(s || '').trim().toUpperCase() === target; })
                || (target && rowKey === target);
            if (!inGroup) return;
            r.update({ STANDARD_PRICE: std });
            if (typeof applyChannelSpriceFromStdChange === 'function') {
                applyChannelSpriceFromStdChange(r);
            }
            if (rowKey === target) primaryRow = r;
        });
        return primaryRow;
    }

    document.addEventListener('lmp-modal-sp-saved', function(e) {
        const detail = (e && e.detail) || {};
        const sku = detail.sku;
        const saved = parseFloat(detail.standard_price);
        if (!sku || !isFinite(saved) || saved <= 0) return;
        applyShopifyB2bStandardPriceToLinkedRows(sku, saved, detail.applied_skus);
    });

    function shopifyB2bHasBlueTriangle(data) {
        if (isShopifyB2bParentRow(data)) return false;
        if (!(parseFloat(data && data.INV) > 0)) return false;
        if (typeof chPromoEbaySpriceSlabsReady === 'function' && !chPromoEbaySpriceSlabsReady()) return false;
        const sprice = shopifyB2bRowSpriceForAlert(data);
        const price = parseFloat(data && data.Price) || 0;
        return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
    }
    window.shopifyB2bHasBlueTriangle = shopifyB2bHasBlueTriangle;
    window.shopifyB2bDisplayedSprice = shopifyB2bDisplayedSprice;
    const shopifyB2bShownSprice = shopifyB2bDisplayedSprice;

    /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
    function shopifyB2bDiffCfgNow() {
        const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
        return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
    }
    /** Std Diff % = (Std Prc − Price) / Price × 100, same as /amazon-tabulator-view. null when either is missing. */
    function shopifyB2bStdPrcDiffPct(rowData) {
        if (!rowData || isShopifyB2bParentRow(rowData)) return null;
        const std = parseFloat(rowData.STANDARD_PRICE) || 0;
        const price = parseFloat(rowData.Price) || 0;
        if (!(std > 0) || !(price > 0)) return null;
        return ((std - price) / price) * 100;
    }
    /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < −5%, else green. Styles the cell element itself. */
    function shopifyB2bRenderStdPrcDiff(el, rowData) {
        const pct = shopifyB2bStdPrcDiffPct(rowData);
        let html = '';
        let bg = '';
        let color = '';
        if (pct !== null) {
            if (pct > shopifyB2bDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
            else if (pct < -5) { bg = '#dc3545'; color = '#fff'; }
            else { bg = '#28a745'; color = '#fff'; }
            html = '<span style="font-weight:600;">' + pct.toFixed(1) + '%</span>';
        }
        if (el) {
            el.style.backgroundColor = bg;
            el.style.color = color;
        }
        return html;
    }
    // The Sprc Dil Diff rule reads Std Prc and the live website Price from these two columns.
    window.ebayDiffStdPrice = function(d) { return parseFloat(d && d.STANDARD_PRICE) || 0; };
    window.ebayDiffLivePrice = function(d) { return parseFloat(d && d.Price) || 0; };
    function syncShopifyB2bTriangleBadgeState() {
        $('#shopifyb2b-blue-triangle-badge').css({
            outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
            outlineOffset: blueTriangleFilterActive ? '2px' : ''
        });
    }

    /**
     * Net ROI (NROI% / SNROI) — B2B unit formula (no Ship):
     *   ((Price × 0.95 − LP − Price × Ads%/100) / LP) × 100
     */
    function shopifyComputeNetRoi(price, lp, ship, adsPct) {
        price = parseFloat(price);
        lp = parseFloat(lp);
        if (!isFinite(price) || price <= 0 || !isFinite(lp) || lp <= 0) return 0;
        const ads = (adsPct != null && isFinite(parseFloat(adsPct)))
            ? parseFloat(adsPct)
            : shopifyChannelAdsPct();
        const grossPft = (price * 0.95) - lp;
        const adSpend = price * (ads / 100);
        return ((grossPft - adSpend) / lp) * 100;
    }

    function shopifyComputeSnroi(sprice, lp, ship, adsPct) {
        return shopifyComputeNetRoi(sprice, lp, ship, adsPct);
    }

    let table = null;
    let lmpMissingFilterActive = false;
    let priceGtLmpFilterActive = false;
    let priceLt80LmpFilterActive = false;
    let blueTriangleFilterActive = false;
    let selectedSkus = new Set();
    window.AnalyticsPricePush?.useGrid(selectedSkus, d => shopifyB2bDisplayedSprice(d));
    // Prc Mode (Amazon style dropdown): only one is true at a time
    let decreaseModeActive = false;
    let increaseModeActive = false;
    let samePriceModeActive = false;
    let targetSnroiModeActive = false; // S PRC set so SNROI% = typed target
    let targetSgroiModeActive = false; // S PRC set so SGROI% = typed target

    /**
     * Prc Mode target: exact S PRC (to the cent) that makes SGROI% or SNROI% equal the target.
     * Inverts the page's own S columns (B2B unit: take-home 0.95, no Ship):
     *   SGROI% = (S × 0.95 − LP) ÷ LP × 100            =>  S = LP × (1 + T/100) ÷ 0.95
     *   SNROI% = SGROI% − Ads% × S ÷ LP                 =>  S = LP × (1 + T/100) ÷ (0.95 − Ads/100)
     * Returns 0 when LP <= 0, the target is not finite or the denominator <= 0.
     */
    function shopifyB2bPriceForTarget(d, targetPct, kind) {
        const t = parseFloat(targetPct);
        const lp = parseFloat(d && d.LP_productmaster) || 0;
        if (!isFinite(t) || !(lp > 0)) return 0;
        const adsFrac = (kind === 'snroi') ? (shopifyChannelAdsPct() / 100) : 0;
        const denom = 0.95 - adsFrac;
        if (!(denom > 0)) return 0;
        const price = (lp * (1 + t / 100)) / denom;
        return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
    }
    /** Retail rounding for Decrease / Increase: < 20.99 as is; else ceil(price) - 0.01 (or ceil - 0.51 when that equals the current price). */
    function shopifyB2bRetailRound(price, current) {
        price = Math.max(0.01, parseFloat(price) || 0);
        if (price < 20.99) return +price.toFixed(2);
        let r = Math.ceil(price) - 0.01;
        if (Math.abs(r - (parseFloat(current) || 0)) < 0.005) r = Math.ceil(price) - 0.51;
        return +Math.max(0.01, r).toFixed(2);
    }

    // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only (/shopify-b2b/save-sprice), never the website push.
    const chRuleAdapter = {
        table: () => table,
        sku: d => d && d['(Child) sku'],
        isParent: d => isShopifyB2bParentRow(d),
        inv: d => parseFloat(d && d.INV) || 0,
        price: d => parseFloat(d && d.Price) || 0,
        l30: d => parseFloat(d && d['L30']) || 0,
        // Same CVR% the column shows: B2B L30 / Views (falls back to the stored CVR% when there are no views).
        cvr: d => {
            const views = parseFloat(d && d['Views']) || 0;
            if (views > 0) return ((parseFloat(d && d['B2B L30']) || 0) / views) * 100;
            return parseFloat(d && d['CVR%']) || parseFloat(d && d.SCVR) || 0;
        },
        npft: d => { const v = shopifyB2bRowPriceMetrics(d).snpft; return isFinite(v) ? v : 0; },
        nroi: d => { const v = shopifyB2bRowPriceMetrics(d).snroi; return isFinite(v) ? v : 0; },
        sold: d => parseFloat(d && d['B2B L30']) || 0,
        // Same arrow the CVR% column draws: CVR 30 vs CVR 60 (0.1 tolerance, 0% CVR counts as down).
        trend: d => {
            const cvr60 = parseFloat(d && d.CVR_60);
            if (!isFinite(cvr60)) return null;
            const cvr = chRuleAdapter.cvr(d), tol = 0.1;
            if (cvr === 0 || cvr < cvr60 - tol) return 'down';
            if (cvr > cvr60 + tol) return 'up';
            return 'equal';
        },
        save: (sku, price, row) => {
            // Like the page's Apply: the price is saved as given (no LMP / Std cap on this page's Apply).
            const sprice = Math.round((parseFloat(price) || 0) * 100) / 100;
            if (!(sprice > 0)) return Promise.reject(new Error('A positive S PRC is required'));
            const attempt = function(n) {
                return new Promise(function(resolve, reject) {
                    $.ajax({
                        url: '/shopify-b2b/save-sprice',
                        method: 'POST',
                        dataType: 'json',
                        data: { sku: sku, sprice: sprice, _token: '{{ csrf_token() }}' },
                        success: function(response) {
                            resolve(Object.assign({}, response || {}, { _chRulePrice: sprice }));
                        },
                        error: function(xhr) {
                            if (n < 1) {
                                setTimeout(function() { attempt(n + 1).then(resolve, reject); }, 2000);
                            } else {
                                reject({ error: true, xhr: xhr });
                            }
                        }
                    });
                });
            };
            return attempt(0);
        },
        applySaved: (row, sku, price, response) => {
            const r = response || {};
            const saved = r._chRulePrice || price;
            const m = shopifyB2bSpriceMetrics(saved, (row.getData() || {}).LP_productmaster);
            const patch = (typeof chPromoSpricePatch === 'function')
                ? chPromoSpricePatch(saved)
                : { SPRICE: saved, sprice: saved, has_custom_sprice: true, calc_price: saved };
            row.update(Object.assign(patch, {
                SGPFT: r.sgpft_percent !== undefined ? r.sgpft_percent : m.sgpft,
                SNPFT: r.snpft_percent !== undefined ? r.snpft_percent : m.snpft,
                SROI: r.sroi_percent !== undefined ? r.sroi_percent : m.sroi,
                SNROI: r.snroi_percent !== undefined ? r.snroi_percent : m.snroi,
                sprice_manual: true, // shown exactly as saved, not replaced by the rule price
                SPRICE_STATUS: 'applied'
            }));
            try { row.reformat(); } catch (e) { /* ignore */ }
            // One summary refresh after a burst of saves, not one per SKU.
            clearTimeout(window._shopifyB2bRuleSummaryT);
            window._shopifyB2bRuleSummaryT = setTimeout(function() {
                if (typeof updateSummary === 'function') { try { updateSummary(); } catch (e2) { /* ignore */ } }
            }, 400);
        },
        toast: (type, message) => showToast(message, type)
    };
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'shopify_b2b', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'shopify_b2b', 'amzRuleMode' => 'inc'])
    @include('partials.ebay-rule-drawers', ['ebayDrawerPart' => 'script', 'ebayDrawerPriceRules' => true])
    
    // Toast notification function
    function showToast(message, type = 'info') {
        const toastContainer = document.querySelector('.toast-container');
        if (!toastContainer) return;
        
        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-white bg-${type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info'} border-0`;
        toast.setAttribute('role', 'alert');
        toast.innerHTML = `
            <div class="d-flex">
                <div class="toast-body">${message}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        `;
        toastContainer.appendChild(toast);
        const bsToast = new bootstrap.Toast(toast);
        bsToast.show();
        toast.addEventListener('hidden.bs.toast', () => toast.remove());
    }

    function escLmpAttr(val) {
        return String(val == null ? '' : val)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    // ── Sku Link LMP (shared sku.link.lmp.* routes — same as Amazon / Newegg) ──
    const linkedSkuAddUrl = @json(route('sku.link.lmp.linked-skus.add'));
    const linkedSkuBulkLinkUrl = @json(route('sku.link.lmp.linked-skus.bulk-link'));
    const linkedSkuRemoveUrl = @json(route('sku.link.lmp.linked-skus.remove'));
    const filteredSkusUrl = @json(route('sku.link.lmp.filtered-skus'));
    const skuLinkLmpCsrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    let linkedSkuModal = null;
    let linkedSkuModalRow = null;
    let linkedSkuModalSelectedSkus = new Set();
    let linkedSkuSuggestionTimer = null;
    let linkedSkuSuggestionRequestId = 0;

    function rowSkuForLinkLmp(rowData) {
        return String(rowData?.['(Child) sku'] || rowData?.sku || '').trim();
    }
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }
    function escapeHtmlAttr(text) {
        return escapeHtml(text).replace(/"/g, '&quot;');
    }

    function linkedLmpSkuFormatter(cell) {
        const row = cell.getRow().getData();
        if (isShopifyB2bParentRow(row)) return '';
        const rowSku = rowSkuForLinkLmp(row);
        let skus = row.linked_lmp_skus || [];
        if (typeof skus === 'string') { try { skus = JSON.parse(skus) || []; } catch (e) { skus = []; } }
        if (!Array.isArray(skus)) skus = [];
        if (!skus.length && rowSku) skus = [rowSku];
        const seen = new Set();
        skus = skus.filter(function (sku) {
            const norm = String(sku || '').trim().toUpperCase();
            if (!norm || seen.has(norm)) return false;
            seen.add(norm); return true;
        });
        const badges = skus.length ? skus.map(function (sku) {
            const skuText = String(sku || '').trim();
            const isSelf = skuText.toUpperCase() === rowSku.toUpperCase();
            const removeBtn = isSelf ? '' : `<button type="button" class="btn-close sku-link-lmp-remove" data-linked-sku="${escapeHtmlAttr(skuText)}" aria-label="Remove"></button>`;
            return `<span class="linked-sku-badge-wrap badge bg-info-subtle text-dark border me-1 mb-1"><span class="linked-sku-badge">${escapeHtml(skuText)}</span>${removeBtn}</span>`;
        }).join('') : '<span class="text-muted fst-italic">No SKUs</span>';
        return `<div class="d-flex flex-wrap align-items-start py-1" style="line-height:1.6;">${badges}</div>`;
    }

    function linkedLmpSkuAddFormatter(cell) {
        const row = cell.getRow().getData();
        if (isShopifyB2bParentRow(row)) return '';
        const rowSku = rowSkuForLinkLmp(row);
        if (!rowSku) return '';
        return `<div class="d-flex align-items-center justify-content-center py-1">
            <button type="button" class="btn btn-sm btn-outline-primary sku-link-lmp-add-btn" title="Link another SKU" style="padding:2px 8px;" data-sku="${escapeHtmlAttr(rowSku)}"><i class="fas fa-plus"></i></button>
        </div>`;
    }

    function applyAffectedLinkedSkuRows() {
        if (table) table.replaceData();
    }

    function removeLinkedSkuFromRow(rowData, linkedSku) {
        const sku = rowSkuForLinkLmp(rowData);
        const target = String(linkedSku || '').trim();
        if (!sku || !target) return;
        if (!confirm(`Remove LMP link between "${sku}" and "${target}"?`)) return;
        fetch(linkedSkuRemoveUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': skuLinkLmpCsrfToken, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: JSON.stringify({ sku: sku, linked_sku: target }),
        }).then(r => r.json()).then(function (response) {
            if (!response.success) throw new Error(response.message || 'Could not remove linked SKU.');
            applyAffectedLinkedSkuRows();
        }).catch(function (err) { alert(err.message || 'Could not remove linked SKU.'); });
    }

    function updateLinkedSkuSelectedSummary() {
        const wrap = document.getElementById('sku-link-lmp-selected-wrap');
        const listEl = document.getElementById('sku-link-lmp-selected-skus');
        const countEl = document.getElementById('sku-link-lmp-selected-count');
        const saveLabel = document.getElementById('sku-link-lmp-save-btn-label');
        const selected = Array.from(linkedSkuModalSelectedSkus);
        if (countEl) countEl.textContent = String(selected.length);
        if (saveLabel) saveLabel.textContent = selected.length > 1 ? 'Link ' + selected.length + ' SKUs' : 'Link SKU(s)';
        if (!wrap || !listEl) return;
        if (!selected.length) { wrap.classList.add('d-none'); listEl.innerHTML = ''; return; }
        wrap.classList.remove('d-none');
        listEl.innerHTML = selected.map(function (sku) {
            return `<span class="sku-link-lmp-selected-chip">${escapeHtml(sku)}<button type="button" class="sku-link-lmp-selected-remove" data-sku="${escapeHtmlAttr(sku)}" title="Remove">&times;</button></span>`;
        }).join('');
    }

    function renderLinkedSkuSuggestions(term) {
        const wrap = document.getElementById('sku-link-lmp-suggestions');
        if (!wrap) return;
        const query = String(term || '').trim();
        if (!query) { wrap.classList.add('d-none'); wrap.innerHTML = ''; return; }
        clearTimeout(linkedSkuSuggestionTimer);
        linkedSkuSuggestionTimer = setTimeout(function () {
            const requestId = ++linkedSkuSuggestionRequestId;
            fetch(`${filteredSkusUrl}?sku=${encodeURIComponent(query)}`, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json()).then(function (response) {
                if (requestId !== linkedSkuSuggestionRequestId) return;
                if (!response.success) throw new Error(response.message || 'Could not search SKUs.');
                const currentSku = rowSkuForLinkLmp(linkedSkuModalRow).toUpperCase();
                const existing = new Set((Array.isArray(linkedSkuModalRow?.linked_lmp_skus) ? linkedSkuModalRow.linked_lmp_skus : []).map(s => String(s || '').trim().toUpperCase()));
                const matches = (Array.isArray(response.skus) ? response.skus : []).map(s => String(s || '').trim())
                    .filter(function (sku) { const norm = sku.toUpperCase(); return sku && norm !== currentSku && !existing.has(norm); }).slice(0, 12);
                if (!matches.length) { wrap.classList.add('d-none'); wrap.innerHTML = ''; return; }
                wrap.classList.remove('d-none');
                wrap.innerHTML = matches.map(function (sku) {
                    const checked = linkedSkuModalSelectedSkus.has(sku);
                    return `<label class="list-group-item list-group-item-action py-2 sku-link-lmp-suggestion-item d-flex align-items-center gap-2 mb-0"><input type="checkbox" class="form-check-input sku-link-lmp-suggestion-cb" value="${escapeHtmlAttr(sku)}" ${checked ? 'checked' : ''}><span class="flex-grow-1">${escapeHtml(sku)}</span></label>`;
                }).join('');
            }).catch(function () { if (requestId !== linkedSkuSuggestionRequestId) return; wrap.classList.add('d-none'); wrap.innerHTML = ''; });
        }, 200);
    }

    function getLinkedSkuModalSelections() {
        const selected = Array.from(linkedSkuModalSelectedSkus);
        const inputVal = String(document.getElementById('sku-link-lmp-input')?.value || '').trim();
        const sourceNorm = rowSkuForLinkLmp(linkedSkuModalRow).toUpperCase();
        if (inputVal && inputVal.toUpperCase() !== sourceNorm) {
            if (!selected.some(s => s.toUpperCase() === inputVal.toUpperCase())) selected.push(inputVal);
        }
        return selected;
    }

    function openLinkedSkuModal(rowData) {
        if (!linkedSkuModal || !rowSkuForLinkLmp(rowData)) return;
        linkedSkuModalRow = rowData;
        linkedSkuModalSelectedSkus = new Set();
        document.getElementById('sku-link-lmp-source').textContent = rowSkuForLinkLmp(rowData);
        const input = document.getElementById('sku-link-lmp-input');
        input.value = '';
        renderLinkedSkuSuggestions('');
        updateLinkedSkuSelectedSummary();
        linkedSkuModal.show();
        setTimeout(function () { input?.focus(); }, 200);
    }

    function saveLinkedSkuFromModal() {
        const sourceSku = rowSkuForLinkLmp(linkedSkuModalRow);
        if (!sourceSku) return;
        const toLink = getLinkedSkuModalSelections();
        if (!toLink.length) { alert('Select one or more SKUs from the list, or enter a SKU to link.'); return; }
        const allSkus = [sourceSku].concat(toLink);
        const uniqueSkus = []; const seen = new Set();
        allSkus.forEach(function (sku) { const norm = String(sku || '').trim().toUpperCase(); if (!norm || seen.has(norm)) return; seen.add(norm); uniqueSkus.push(String(sku).trim()); });
        if (uniqueSkus.length < 2) { alert('Select at least one SKU to link.'); return; }
        const btn = document.getElementById('sku-link-lmp-save-btn');
        const original = btn?.innerHTML || '';
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Linking...'; }
        const isBulk = uniqueSkus.length > 2 || toLink.length > 1;
        const fetchPromise = isBulk
            ? fetch(linkedSkuBulkLinkUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': skuLinkLmpCsrfToken, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body: JSON.stringify({ skus: uniqueSkus }) })
            : fetch(linkedSkuAddUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': skuLinkLmpCsrfToken, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body: JSON.stringify({ sku: sourceSku, linked_sku: toLink[0] }) });
        fetchPromise.then(r => r.json()).then(function (response) {
            if (!response.success) throw new Error(response.message || 'Could not link SKU(s).');
            linkedSkuModalSelectedSkus = new Set();
            linkedSkuModal?.hide();
            applyAffectedLinkedSkuRows();
        }).catch(function (err) { alert(err.message || 'Could not link SKU(s).'); })
        .finally(function () { if (btn) { btn.disabled = false; btn.innerHTML = original; } });
    }

    function initSkuLinkLmpModal() {
        const modalEl = document.getElementById('skuLinkLmpModal');
        if (modalEl) linkedSkuModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        document.getElementById('sku-link-lmp-input')?.addEventListener('input', function () { renderLinkedSkuSuggestions(this.value); });
        document.getElementById('sku-link-lmp-suggestions')?.addEventListener('click', function (e) {
            const item = e.target.closest('.sku-link-lmp-suggestion-item'); if (!item) return;
            const cb = item.querySelector('.sku-link-lmp-suggestion-cb'); if (!cb || e.target === cb) return;
            cb.checked = !cb.checked; cb.dispatchEvent(new Event('change', { bubbles: true }));
        });
        document.getElementById('sku-link-lmp-suggestions')?.addEventListener('change', function (e) {
            const cb = e.target.closest('.sku-link-lmp-suggestion-cb'); if (!cb) return;
            const sku = String(cb.value || '').trim(); if (!sku) return;
            if (cb.checked) linkedSkuModalSelectedSkus.add(sku); else linkedSkuModalSelectedSkus.delete(sku);
            updateLinkedSkuSelectedSummary();
        });
        document.getElementById('sku-link-lmp-selected-skus')?.addEventListener('click', function (e) {
            const btn = e.target.closest('.sku-link-lmp-selected-remove'); if (!btn) return;
            linkedSkuModalSelectedSkus.delete(String(btn.dataset.sku || '').trim());
            document.querySelectorAll('.sku-link-lmp-suggestion-cb').forEach(function (cb) {
                if (cb.value === btn.dataset.sku) cb.checked = false;
            });
            updateLinkedSkuSelectedSummary();
        });
        document.getElementById('sku-link-lmp-save-btn')?.addEventListener('click', function () { saveLinkedSkuFromModal(); });
    }

    $(document).ready(function() {
        initSkuLinkLmpModal();

        // Select all checkbox handler
        $(document).on('change', '#select-all-checkbox', function() {
            const isChecked = $(this).prop('checked');
            const filteredData = table.getData('active').filter(row => !isShopifyB2bParentRow(row));
            
            filteredData.forEach(row => {
                if (isChecked) {
                    selectedSkus.add(row['(Child) sku']);
                } else {
                    selectedSkus.delete(row['(Child) sku']);
                }
            });
            
            $('.sku-select-checkbox').each(function() {
                const sku = $(this).data('sku');
                $(this).prop('checked', selectedSkus.has(sku));
            });
            
            updateSelectedCount();
        });

        // Individual checkbox handler
        $(document).on('change', '.sku-select-checkbox', function() {
            const sku = $(this).data('sku');
            if ($(this).prop('checked')) {
                selectedSkus.add(sku);
            } else {
                selectedSkus.delete(sku);
            }
            updateSelectedCount();
            updateSelectAllCheckbox();
        });

        function shopifyB2bPushRows() {
            if (!table) return [];
            if (typeof selectedSkus !== 'undefined' && selectedSkus.size > 0) {
                const rows = [];
                selectedSkus.forEach(function (sku) {
                    const found = table.searchRows('(Child) sku', '=', sku);
                    if (found.length) rows.push(found[0]);
                });
                return rows;
            }
            return typeof table.getRows === 'function' ? table.getRows('visible') : table.getRows();
        }

        function shopifyB2bPullWebsitePrices() {
            const $btn = $('#shopify-b2b-pull-price-btn');
            const skus = selectedSkus && selectedSkus.size > 0 ? Array.from(selectedSkus) : [];
            const scope = skus.length
                ? (skus.length + ' selected SKU' + (skus.length === 1 ? '' : 's'))
                : 'ALL listings';
            if (!confirm('Pull Price and Views from business5core.com for ' + scope + '?')) {
                return;
            }
            $btn.prop('disabled', true);
            showToast('Pulling from business5core.com…', 'info');
            $.ajax({
                url: '/shopify-b2b/pull-website-prices',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: skus.length ? { skus: skus } : {},
                timeout: 600000
            }).done(function (resp) {
                if (!resp || !resp.success) {
                    showToast((resp && resp.message) || 'Pull failed', 'error');
                    return;
                }
                const failN = Array.isArray(resp.failed) ? resp.failed.length : 0;
                showToast(
                    'Pulled ' + (resp.stored || 0) + ' listing(s) from site'
                        + (resp.with_views != null ? (' · Views ' + resp.with_views) : '')
                        + (failN ? (' · ' + failN + ' failed') : ''),
                    failN && !(resp.stored) ? 'error' : 'success'
                );
                if (table) table.replaceData();
            }).fail(function (xhr) {
                const msg = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error))
                    || 'Pull from business5core.com failed';
                showToast(msg, 'error');
            }).always(function () {
                $btn.prop('disabled', false);
            });
        }

        $(document).on('click', '#shopify-b2b-pull-price-btn', shopifyB2bPullWebsitePrices);

        function shopifyB2bPushWebsiteSprice(sku, sprice, row) {
            return $.ajax({
                url: '/shopify-b2b/push-website-sprice',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { sku: sku, sprice: sprice }
            }).done(function (resp) {
                if (row && resp && resp.success) {
                    const live = parseFloat(resp.price) || sprice;
                    const patch = {
                        Price: live,
                        SPRICE: live,
                        SPRICE_STATUS: 'pushed',
                        PUSH_PRC_STATUS: 'pushed',
                        has_custom_sprice: true
                    };
                    if (resp.views != null) patch.Views = parseInt(resp.views, 10) || 0;
                    row.update(patch);
                    try { row.reformat(); } catch (e) { /* ignore */ }
                }
            }).fail(function (xhr) {
                if (row) {
                    row.update({ SPRICE_STATUS: 'error', PUSH_PRC_STATUS: 'error' });
                    try { row.reformat(); } catch (e) { /* ignore */ }
                }
                const msg = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error))
                    || 'Push failed for ' + sku;
                showToast(msg, 'error');
            });
        }

        function shopifyB2bPushPriceBulk() {
            if (!table) {
                showToast('Load data first', 'error');
                return;
            }
            const ready = [];
            shopifyB2bPushRows().forEach(function (row) {
                const d = row.getData();
                if (isShopifyB2bParentRow(d)) return;
                const sku = String(d['(Child) sku'] || '').trim();
                const sprice = shopifyB2bDisplayedSprice(d);
                if (!sku || !(sprice > 0)) return;
                ready.push({ row: row, sku: sku, sprice: sprice });
            });
            if (!ready.length) {
                showToast('No rows with S PRC > 0 to push', 'warning');
                return;
            }
            if (!confirm('Push S PRC to business5core.com for ' + ready.length + ' SKU(s)?')) return;

            const $btn = $('.shopify-b2b-push-header-btn');
            const html = $btn.length ? $btn.html() : '';
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
            let i = 0;
            let ok = 0;
            let fail = 0;
            function next() {
                if (i >= ready.length) {
                    if ($btn.length) $btn.prop('disabled', false).html(html);
                    showToast('Push Price: ' + ok + ' ok' + (fail ? (', ' + fail + ' failed') : ''), fail && !ok ? 'error' : 'success');
                    return;
                }
                const item = ready[i++];
                item.row.update({ SPRICE_STATUS: 'processing', PUSH_PRC_STATUS: 'processing' });
                try { item.row.reformat(); } catch (e) { /* ignore */ }
                shopifyB2bPushWebsiteSprice(item.sku, item.sprice, item.row)
                    .done(function (resp) {
                        if (resp && resp.success) ok++;
                        else fail++;
                    })
                    .fail(function () { fail++; })
                    .always(next);
            }
            next();
        }

        $(document).on('click', '.shopify-b2b-push-header-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            shopifyB2bPushPriceBulk();
        });
        $(document).on('click', '.shopify-b2b-push-row-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (!table) return;
            const $btn = $(this);
            if ($btn.prop('disabled')) return;
            const sku = String($btn.attr('data-sku') || '').trim();
            const rows = table.searchRows('(Child) sku', '=', sku);
            if (!rows.length) {
                showToast('Row not found', 'error');
                return;
            }
            const row = rows[0];
            const sprice = shopifyB2bDisplayedSprice(row.getData());
            if (!(sprice > 0)) {
                showToast('S PRC is required to push', 'warning');
                return;
            }
            $btn.prop('disabled', true);
            row.update({ SPRICE_STATUS: 'processing', PUSH_PRC_STATUS: 'processing' });
            try { row.reformat(); } catch (err) { /* ignore */ }
            shopifyB2bPushWebsiteSprice(sku, sprice, row).always(function () {
                $btn.prop('disabled', false);
            });
        });

        // Badge clicks just toggle the #sold-filter dropdown so the dropdown stays the
        // single source of truth for the Sold filter (mirrors Amazon tabulator behavior).
        // Clicking the same badge twice clears the filter (toggle semantics preserved).
        function syncSoldBadgeState() {
            const sold = $('#sold-filter').val();
            $('#zero-sold-count-badge').css({
                outline: sold === 'zero' ? '3px solid #ffc107' : '',
                outlineOffset: sold === 'zero' ? '2px' : ''
            });
            $('#more-sold-count-badge').css({
                outline: sold === 'sold' ? '3px solid #ffc107' : '',
                outlineOffset: sold === 'sold' ? '2px' : ''
            });
        }
        $('#zero-sold-count-badge').on('click', function() {
            const next = $('#sold-filter').val() === 'zero' ? 'all' : 'zero';
            $('#sold-filter').val(next);
            applyFilters();
        });
        $('#more-sold-count-badge').on('click', function() {
            const next = $('#sold-filter').val() === 'sold' ? 'all' : 'sold';
            $('#sold-filter').val(next);
            applyFilters();
        });

        // ========== MANUAL DROPDOWN FUNCTIONALITY (Walmart-style) ==========
        // Initialize dropdown functionality
        $(document).on('click', '.manual-dropdown-container .btn', function(e) {
            e.stopPropagation();
            const container = $(this).closest('.manual-dropdown-container');
            
            // Close other dropdowns
            $('.manual-dropdown-container').not(container).removeClass('show');
            
            // Toggle current dropdown
            container.toggleClass('show');
        });

        $(document).on('click', '.column-filter', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const $item = $(this);
            const column = $item.data('column');
            const color = $item.data('color');
            const container = $item.closest('.manual-dropdown-container');
            const button = container.find('.btn');
            
            // Update active state
            container.find('.column-filter').removeClass('active');
            $item.addClass('active');
            
            // Update button text and icon
            const statusCircle = $item.find('.status-circle').clone();
            const text = $item.text().trim();
            button.html('').append(statusCircle).append(' DIL%');
            
            // Close dropdown
            container.removeClass('show');
            
            // Apply filters
            applyFilters();
        });

        // Close dropdowns when clicking outside
        $(document).on('click', function() {
            $('.manual-dropdown-container').removeClass('show');
        });

        function updateSelectedCount() {
            window.AnalyticsPricePush?.setSelection(selectedSkus);
            const n = selectedSkus.size;
            $('#sb2b-prc-selected-count').text('(' + n + ' SKU' + (n === 1 ? '' : 's') + ' selected)');
        }

        // ========== PRC MODE (Decrease / Increase / Same Price / Target SNROI% / Target SGROI%) ==========
        function sb2bAnyPrcModeActive() {
            return decreaseModeActive || increaseModeActive || samePriceModeActive
                || targetSnroiModeActive || targetSgroiModeActive;
        }

        function sb2bPrcModeBtnUi($btn) {
            $btn.removeClass('btn-primary btn-secondary btn-danger btn-warning btn-success btn-info btn-outline-primary');
            if (decreaseModeActive) {
                $btn.addClass('btn-warning').html('<i class="fas fa-minus-circle"></i> Decrease');
            } else if (increaseModeActive) {
                $btn.addClass('btn-success').html('<i class="fas fa-plus-circle"></i> Increase');
            } else if (samePriceModeActive) {
                $btn.addClass('btn-info').html('<i class="fas fa-equals"></i> Same Price');
            } else if (targetSnroiModeActive || targetSgroiModeActive) {
                $btn.addClass('btn-info').html('<i class="fas fa-bullseye"></i> Target ' + (targetSnroiModeActive ? 'SNROI%' : 'SGROI%'));
            } else {
                $btn.addClass('btn-primary').html('<i class="fas fa-percent"></i>');
            }
        }

        function sb2bSyncPrcBarForMode() {
            const $inp = $('#sb2b-prc-input');
            if (samePriceModeActive) {
                $('#sb2b-prc-type-block').addClass('d-none');
                $('#sb2b-prc-label').text('Price ($):');
                $inp.attr('placeholder', 'Enter S PRC for all selected').attr('min', '0').removeAttr('max');
            } else if (targetSnroiModeActive || targetSgroiModeActive) {
                $('#sb2b-prc-type-block').addClass('d-none');
                $('#sb2b-prc-label').text('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):');
                $inp.attr('placeholder', 'e.g. 25 (can be negative)').removeAttr('min').removeAttr('max');
            } else {
                $('#sb2b-prc-type-block').removeClass('d-none');
                $('#sb2b-prc-label').text('Value:');
                $inp.attr('min', '0');
                if ($('#sb2b-prc-type-select').val() === 'percentage') {
                    $inp.attr('placeholder', 'Enter percentage').attr('max', '100');
                } else {
                    $inp.attr('placeholder', 'Enter value').removeAttr('max');
                }
            }
        }

        function syncSb2bPriceModeUi() {
            sb2bPrcModeBtnUi($('#shopify-b2b-price-mode-btn'));
            sb2bSyncPrcBarForMode();
            const selectColumn = table ? table.getColumn('_select') : null;
            if (sb2bAnyPrcModeActive()) {
                if (selectColumn) selectColumn.show();
                $('#sb2b-prc-bar').removeClass('d-none');
                updateSelectedCount();
                return;
            }
            // Cancel: hide the apply bar. The checkbox column stays (Pull Price / Push Price use the same selection).
            $('#sb2b-prc-bar').addClass('d-none');
        }

        $('#sb2b-prc-type-select').on('change', function() {
            if (samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) return;
            sb2bSyncPrcBarForMode();
        });

        $(document).on('click', '#shopify-b2b-price-pct-dropdown a[data-mode]', function(e) {
            e.preventDefault();
            const mode = $(this).data('mode');
            decreaseModeActive = (mode === 'decrease');
            increaseModeActive = (mode === 'increase');
            samePriceModeActive = (mode === 'same');
            targetSnroiModeActive = (mode === 'target_snroi');
            targetSgroiModeActive = (mode === 'target_sgroi');
            $('#sb2b-prc-input').val('');
            syncSb2bPriceModeUi();
        });

        // Clear SPRICE for the ticked rows (checkbox column = selectedSkus), saved through /shopify-b2b/save-sprice with sprice 0.
        // Prc Mode menu: Clear SPRICE. With SKUs ticked it clears them (same as the Clear SPRICE button); otherwise it shows the checkbox column so SKUs can be ticked.
        $(document).on('click', '#menu-clear-sprice-btn', function(e) {
            e.preventDefault();
            if (selectedSkus.size > 0) {
                $('#clear-sprice-btn').first().trigger('click');
                return;
            }
            try { const selCol = table.getColumn('_select'); if (selCol) selCol.show(); } catch (err) { /* column always visible */ }
            const clrMsg = 'Select SKUs, then click Clear SPRICE';
            if (typeof showToast === 'function') showToast(clrMsg, 'info'); else if (window.toastr) toastr.info(clrMsg); else alert(clrMsg);
        });

        $('#clear-sprice-btn').on('click', function() {
            if (!table) return;
            if (selectedSkus.size === 0) {
                showToast('Please select SKUs first (pick a Prc Mode to show the checkboxes)', 'error');
                return;
            }
            const rowByKey = {};
            (table.getRows('all') || []).forEach(function(r) {
                const d = r.getData() || {};
                if (!isShopifyB2bParentRow(d) && d['(Child) sku']) rowByKey[String(d['(Child) sku']).trim().toUpperCase()] = r;
            });
            const targets = [];
            Array.from(selectedSkus).forEach(function(sku) {
                const row = rowByKey[String(sku).trim().toUpperCase()];
                if (row) targets.push({ sku: String(row.getData()['(Child) sku']).trim(), row: row });
            });
            if (!targets.length) {
                showToast('No child SKUs selected', 'error');
                return;
            }
            if (!confirm('Are you sure you want to clear SPRICE for ' + targets.length + ' selected SKU(s)?')) return;

            // Rule-driven S PRC repaints the rule price when nothing is stored, so remember the cleared SKUs:
            // they stay blank until the page reloads or the ON rule is switched (sprice-rule-switch clears this Set).
            const clearedSet = window.amzSpriceClearedSkus || (window.amzSpriceClearedSkus = new Set());
            targets.forEach(function(t) {
                clearedSet.add(t.sku.toUpperCase());
                if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(t.row);
                t.row.update({
                    SPRICE: 0, sprice: 0, calc_price: 0, has_custom_sprice: false,
                    SGPFT: 0, SNPFT: 0, SPFT: 0, SROI: 0, SNROI: 0,
                    sprice_manual: false, SPRICE_MANUAL: false, SPRICE_STATUS: null
                });
                try { t.row.reformat(); } catch (e) { /* ignore */ }
            });

            const $btn = $(this).prop('disabled', true);
            $.ajax({
                url: '/shopify-b2b/save-sprice',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { updates: targets.map(function(t) { return { sku: t.sku, sprice: 0 }; }) }
            }).done(function(resp) {
                const failN = ((resp && resp.errors) || []).length;
                const okN = targets.length - failN;
                if (failN > 0) showToast('SPRICE cleared for ' + okN + ' SKU(s); ' + failN + ' failed to save', 'error');
                else showToast('SPRICE cleared for ' + okN + ' SKU(s)', 'success');
                if (typeof updateSummary === 'function') { try { updateSummary(); } catch (e2) { /* ignore */ } }
            }).fail(function(xhr) {
                console.error('Failed to clear SPRICE:', xhr && xhr.responseText);
                showToast('Failed to clear SPRICE data', 'error');
            }).always(function() {
                $btn.prop('disabled', false);
            });
        });

        $('#sb2b-prc-apply-btn').on('click', function() {
            const $applyBtn = $(this);
            if (!table) return;
            if (!sb2bAnyPrcModeActive()) {
                showToast('Pick a Prc Mode (Decrease, Increase, Same Price, Target SNROI% or Target SGROI%)', 'error');
                return;
            }
            if (selectedSkus.size === 0) {
                showToast('Please select at least one SKU', 'error');
                return;
            }
            const isTargetMode = targetSnroiModeActive || targetSgroiModeActive;
            const targetKind = targetSnroiModeActive ? 'snroi' : 'sgroi';
            const inputValue = parseFloat($('#sb2b-prc-input').val());
            if (!isFinite(inputValue)) {
                showToast(isTargetMode ? 'Please enter the target %' : 'Please enter a valid number', 'error');
                return;
            }
            if (!isTargetMode && inputValue < 0) {
                showToast('Please enter a valid positive number', 'error');
                return;
            }
            const discountType = $('#sb2b-prc-type-select').val();

            const planned = []; // { sku, row, price }
            let skipped = 0;
            Array.from(selectedSkus).forEach(function(sku) {
                const found = table.searchRows('(Child) sku', '=', sku);
                const row = found && found.length ? found[0] : null;
                const d = row ? row.getData() : null;
                if (!d || isShopifyB2bParentRow(d)) { skipped++; return; }
                let newPrice = 0;
                if (isTargetMode) {
                    newPrice = shopifyB2bPriceForTarget(d, inputValue, targetKind);
                } else if (samePriceModeActive) {
                    newPrice = +inputValue.toFixed(2);
                } else {
                    const current = parseFloat(d.Price) || 0;
                    if (!(current > 0)) { skipped++; return; }
                    const raw = discountType === 'percentage'
                        ? (increaseModeActive ? current * (1 + inputValue / 100) : current * (1 - inputValue / 100))
                        : (increaseModeActive ? current + inputValue : current - inputValue);
                    newPrice = shopifyB2bRetailRound(raw, current);
                }
                if (!(newPrice > 0)) { skipped++; return; }
                planned.push({ sku: sku, row: row, price: newPrice });
            });

            if (!planned.length) {
                showToast('No SKUs could be updated' + (skipped ? ' (' + skipped + ' skipped: LP/price missing)' : ''), 'error');
                return;
            }

            const applyHtml = '<i class="fas fa-check"></i> Apply';
            $applyBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Applying...');
            $.ajax({
                url: '/shopify-b2b/save-sprice',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { updates: planned.map(function(p) { return { sku: p.sku, sprice: p.price }; }) }
            }).done(function(resp) {
                const failedSkus = new Set(((resp && resp.errors) || []).map(function(er) { return er && er.sku; }));
                let ok = 0;
                planned.forEach(function(p) {
                    if (failedSkus.has(p.sku)) return;
                    const lp = p.row.getData().LP_productmaster;
                    const m = shopifyB2bSpriceMetrics(p.price, lp);
                    const patch = (typeof chPromoSpricePatch === 'function')
                        ? chPromoSpricePatch(p.price)
                        : { SPRICE: p.price, sprice: p.price, has_custom_sprice: true, calc_price: p.price };
                    p.row.update(Object.assign(patch, {
                        SGPFT: m.sgpft,
                        SNPFT: m.snpft,
                        SROI: m.sroi,
                        SNROI: m.snroi,
                        sprice_manual: true, // shown exactly as saved, not replaced by the rule price
                        SPRICE_STATUS: 'applied'
                    }));
                    try { p.row.reformat(); } catch (e) { /* ignore */ }
                    ok++;
                });
                const failN = planned.length - ok;
                if (ok > 0) {
                    const label = isTargetMode
                        ? ('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' ' + inputValue + '%')
                        : (samePriceModeActive ? ('Same price $' + inputValue.toFixed(2))
                            : (increaseModeActive ? 'Increase' : 'Decrease'));
                    showToast(label + ' applied to ' + ok + ' SKU(s)'
                        + (skipped ? ' · ' + skipped + ' skipped' : ''), 'success');
                }
                if (failN > 0) showToast(failN + ' SKU(s) could not be saved', 'error');
                if (typeof updateSummary === 'function') { try { updateSummary(); } catch (e2) { /* ignore */ } }
            }).fail(function(xhr) {
                const msg = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error))
                    || 'Error saving S PRC';
                showToast(msg, 'error');
            }).always(function() {
                $applyBtn.prop('disabled', false).html(applyHtml);
            });
        });

        // Update select all checkbox state
        function updateSelectAllCheckbox() {
            if (!table) return;
            
            const filteredData = table.getData('active').filter(row => !isShopifyB2bParentRow(row));
            
            if (filteredData.length === 0) {
                $('#select-all-checkbox').prop('checked', false);
                return;
            }
            
            const filteredSkus = new Set(filteredData.map(row => row['(Child) sku']).filter(sku => sku));
            const allFilteredSelected = filteredSkus.size > 0 && 
                [...filteredSkus].every(sku => selectedSkus.has(sku));
            
            $('#select-all-checkbox').prop('checked', allFilteredSelected);
        }

        // Save SPRICE updates to backend (unified function for all SPRICE updates)
        function saveSpriceUpdates(updates, opts) {
            opts = opts || {};
            if (typeof chPromoBatchClearThenSave === 'function' && opts.clearFirst !== false) {
                chPromoBatchClearThenSave(updates, function(next) {
                    saveSpriceUpdates(next, Object.assign({}, opts, { clearFirst: false }));
                }, {
                    paint: true,
                    wipeFn: function(zeros) {
                        return $.ajax({
                            url: '/shopify-b2b/save-sprice',
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                            data: { updates: zeros }
                        });
                    }
                });
                return;
            }
            console.log('Saving SPRICE updates:', updates.length, 'SKUs');
            
            $.ajax({
                url: '/shopify-b2b/save-sprice',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: {
                    updates: updates
                },
                success: function(response) {
                    console.log('Backend response:', response);
                    if (response.success) {
                        showToast(`SPRICE saved for ${response.updated} SKU(s)`, 'success');
                        if (response.errors && response.errors.length > 0) {
                            console.warn('Some updates had errors:', response.errors);
                            showToast(`${response.errors.length} SKU(s) had errors`, 'warning');
                        }
                    } else if (response.message) {
                        showToast(response.message, 'success');
                    }
                },
                error: function(xhr) {
                    console.error('Error saving SPRICE updates:', xhr);
                    console.error('Response:', xhr.responseText);
                    let errorMessage = 'Error saving SPRICE updates to database';
                    if (xhr.responseJSON && xhr.responseJSON.error) {
                        errorMessage += ': ' + xhr.responseJSON.error;
                    }
                    showToast(errorMessage, 'error');
                }
            });
        }

        // SAVE SPRICE to database with retry
        function saveSpriceWithRetry(sku, sprice, row, retryCount = 0, skipClear) {
            const maxRetries = 3;
            if (row && Number(sprice) > 0 && typeof chPromoFinalSpriceToSave === 'function') {
                sprice = chPromoFinalSpriceToSave(row.getData(), sprice);
            }
            if (!skipClear && retryCount === 0 && Number(sprice) > 0) {
                if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                else if (row) row.update({ SPRICE: 0, SGPFT: 0, SROI: 0 });
                $.ajax({
                    url: '/shopify-b2b/save-sprice',
                    method: 'POST',
                    data: { sku: sku, sprice: 0, _token: '{{ csrf_token() }}' }
                }).always(function() {
                    saveSpriceWithRetry(sku, sprice, row, 0, true);
                });
                return;
            }

            $.ajax({
                url: '/shopify-b2b/save-sprice',
                method: 'POST',
                data: {
                    sku: sku,
                    sprice: sprice,
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    showToast(`SPRICE saved for ${sku}`, 'success');
                    // Response from backend will have calculated values
                    if (response.sgpft_percent !== undefined) {
                        row.update({ SGPFT: response.sgpft_percent });
                    }
                    if (response.snpft_percent !== undefined) {
                        row.update({ SNPFT: response.snpft_percent });
                    }
                    if (response.sroi_percent !== undefined) {
                        row.update({ SROI: response.sroi_percent });
                    }
                    if (response.snroi_percent !== undefined) {
                        row.update({ SNROI: response.snroi_percent });
                    }
                },
                error: function(xhr) {
                    if (retryCount < maxRetries) {
                        setTimeout(() => saveSpriceWithRetry(sku, sprice, row, retryCount + 1, true), 2000);
                    } else {
                        showToast(`Failed to save SPRICE for ${sku}`, 'error');
                    }
                }
            });
        }

        // Initialize Tabulator
        table = new Tabulator("#reverb-table", {
            ajaxURL: "/shopify-b2b-data-json",
            ajaxSorting: false,
            layout: "fitData",
            layoutColumnsOnNewData: true,
            columnDefaults: {
                hozAlign: "center",
                headerHozAlign: "center",
                resizable: true,
                minWidth: 64,
            },
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200, true],
            paginationCounter: "rows",
            columnCalcs: "both",
            langs: {
                "default": {
                    "pagination": {
                        "page_size": "SKU Count"
                    }
                }
            },
            ajaxResponse: function(url, params, response) {
                return response.data || response;
            },
            initialSort: [{
                column: "L30",
                dir: "desc"
            }],
            rowFormatter: function(row) {
                if (isShopifyB2bParentRow(row.getData())) {
                    row.getElement().classList.add('parent-row');
                }
            },
            columns: [
               
                {
                    title: "Parent",
                    field: "Parent",
                    sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                    headerFilter: "input",
                    headerFilterPlaceholder: "Search Parent...",
                    cssClass: "text-primary",
                    tooltip: true,
                    frozen: true,
                    width: 150,
                    visible: true
                },
                {
                    title: "Image",
                    field: "image_path",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value) {
                            return `<img src="${value}" alt="Product" style="width: 50px; height: 50px; object-fit: cover;">`;
                        }
                        return '';
                    },
                    headerSort: false,
                    width: 80
                },
                {
                    title: "SKU",
                    field: "(Child) sku",
                    sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                    headerFilter: "input",
                    headerFilterPlaceholder: "Search SKU...",
                    cssClass: "text-primary fw-bold",
                    tooltip: true,
                    frozen: true,
                    width: 250,
                    formatter: function(cell) {
                        const sku = cell.getValue();
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) {
                            return `<span style="font-weight: bold;">${sku}</span>`;
                        }
                        let html = `<span>${sku}</span>`;
                        
                        html += `<i class="fa fa-copy text-secondary copy-sku-btn" 
                                   style="cursor: pointer; margin-left: 8px; font-size: 14px;" 
                                   data-sku="${sku}"
                                   title="Copy SKU"></i>`;
                        
                        return html;
                    }
                },
                {
                    title: "Links",
                    field: "links_column",
                    frozen: true,
                    width: 55,
                    hozAlign: "center",
                    visible: true,
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const buyerLink = rowData['B Link'] || '';
                        const sellerLink = rowData['S Link'] || '';
                        
                        let html = '<div style="display: flex; flex-direction: column; gap: 4px; align-items: center;">';
                        
                        if (sellerLink) {
                            html += `<a href="${sellerLink}" target="_blank" class="text-info" style="font-size: 12px; text-decoration: none;">
                                <i class="fa fa-link"></i> S
                            </a>`;
                        }
                        
                        if (buyerLink) {
                            html += `<a href="${buyerLink}" target="_blank" class="text-success" style="font-size: 12px; text-decoration: none;">
                                <i class="fa fa-link"></i> B
                            </a>`;
                        }
                        
                        if (!sellerLink && !buyerLink) {
                            html += '<span class="text-muted" style="font-size: 12px;">-</span>';
                        }
                        
                        html += '</div>';
                        return html;
                    },
                    headerSort: false
                },
                {
                    title: "INV",
                    field: "INV",
                    hozAlign: "center",
                    width: 64,
                    minWidth: 64,
                    sorter: "number"
                },
                {
                    title: "OV L30",
                    field: "L30",
                    hozAlign: "center",
                    width: 68,
                    minWidth: 68,
                    sorter: "number",
                    headerTooltip: "Overall L30 sold units from shopify_skus (same as /shopify-b2c-pricing). B2B L30 is B2B orders only."
                },
                {
                    title: "Dil",
                    field: "DIL%",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Dil = OV L30 ÷ Shopify INV, per SKU. Red <25% · Green 25–50% · Pink 50%+. Same Dil the 0–0 count uses.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const dil = (typeof chPromoDil === 'function')
                            ? chPromoDil(rowData)
                            : (function() {
                                const INV = parseFloat(rowData.INV) || 0;
                                const OVL30 = parseFloat(rowData['L30']) || 0;
                                return INV === 0 ? 0 : (OVL30 / INV) * 100;
                            })();

                        if (!(dil > 0)) return '<span style="color: #6c757d;">0%</span>';

                        let color = '';
                        if (dil < 25) color = '#a00211';
                        else if (dil >= 25 && dil < 50) color = '#28a745';
                        else color = '#e83e8c';

                        return `<span style="color: ${color}; font-weight: 600;" title="OV L30 ÷ Shopify INV">${Math.round(dil)}%</span>`;
                    },
                    width: 64,
                    minWidth: 64
                },
                {
                    title: "CVR%",
                    field: "CVR%",
                    hozAlign: "center",
                    sorter: "number",
                    width: 80,
                    minWidth: 72,
                    headerTooltip: "CVR 30 = B2B L30 ÷ Views. Arrow vs CVR 60 (same overlay rule as /ebay-tabulator-view).",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const l30 = parseFloat(rowData['B2B L30']) || 0;
                        const views = parseFloat(rowData['Views']) || 0;
                        const cvr = views > 0 ? (l30 / views) * 100 : (parseFloat(rowData['CVR%']) || parseFloat(rowData.SCVR) || 0);
                        const cvr60 = parseFloat(rowData.CVR_60);
                        const hasCvr60 = isFinite(cvr60);
                        let arrowHtml = '';
                        if (!isShopifyB2bParentRow(rowData) && hasCvr60) {
                            const tol = 0.1;
                            let arrowColor = '#ffc107';
                            let arrowIcon = 'fa-minus';
                            if (cvr === 0 || cvr < cvr60 - tol) {
                                arrowColor = '#a00211';
                                arrowIcon = 'fa-arrow-down';
                            } else if (cvr > cvr60 + tol) {
                                arrowColor = '#28a745';
                                arrowIcon = 'fa-arrow-up';
                            }
                            arrowHtml = ` <span title="CVR 30 vs CVR 60: ${cvr60.toFixed(1)}%" style="vertical-align:middle;"><i class="fas ${arrowIcon}" style="color:${arrowColor};font-size:12px;"></i></span>`;
                        }
                        if (!(cvr > 0) && !hasCvr60) return '<span style="color: #6c757d;">0%</span>';
                        let color = '';
                        if (cvr <= 4) color = '#a00211';
                        else if (cvr > 4 && cvr <= 7) color = '#ffc107';
                        else if (cvr > 7 && cvr <= 13) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;"><span style="color:${color};font-weight:600;">${cvr.toFixed(1)}%</span>${arrowHtml}</span>`;
                    }
                },
                {
                    title: "NR/REQ",
                    field: "nr_req",
                    hozAlign: "center",
                    headerSort: false,
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        let value = cell.getValue();
                        if (value === null || value === undefined || value === '' || String(value).trim() === '') {
                            value = 'REQ';
                        }
                        if (isShopifyB2bParentRow(rowData)) {
                            return value === 'NR'
                                ? '<span title="Derived from children">🔴</span>'
                                : '<span title="Derived from children">🟢</span>';
                        }
                        
                        return `<select class="form-select form-select-sm nr-req-dropdown" 
                            style="border: 1px solid #ddd; text-align: center; cursor: pointer; padding: 2px 4px; font-size: 16px; width: 50px; height: 28px;">
                            <option value="REQ" ${value === 'REQ' ? 'selected' : ''}>🟢</option>
                            <option value="NR" ${value === 'NR' ? 'selected' : ''}>🔴</option>
                        </select>`;
                    },
                    cellClick: function(e, cell) {
                        e.stopPropagation();
                    },
                    width: 60
                },
                {
                    title: "B2B L30",
                    field: "B2B L30",
                    hozAlign: "center",
                    width: 74,
                    minWidth: 74,
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseInt(cell.getValue() || 0);
                        if (value === 0) {
                            return '<span style="color: #6c757d;">0</span>';
                        }
                        return `<span style="font-weight: 600;">${value}</span>`;
                    }
                },
                {
                    title: "B2B L7 Sold",
                    field: "B2B L7",
                    hozAlign: "center",
                    width: 60,
                    sorter: "number",
                    headerTooltip: "Units sold in the last 7 Pacific days (through today), from Shopify B2B order lines.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (isShopifyB2bParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                        return Math.round(parseFloat(cell.getValue()) || 0);
                    }
                },
                {
                    title: "PB2B L30",
                    field: "p_b2b_l30",
                    hozAlign: "center",
                    width: 70,
                    sorter: "number",
                    headerTooltip: "Projected units sold (30-day pace) = B2B L7 Sold \u00f7 7 \u00d7 30. Arrow compares PB2B L30 vs B2B L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                    mutator: function(value, data) {
                        return ((parseFloat(data["B2B L7"]) || 0) / 7) * 30;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (isShopifyB2bParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                        const p = Math.round(parseFloat(cell.getValue()) || 0);
                        const l30 = Math.round(parseFloat(rowData["B2B L30"]) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                        const tip = 'PB2B L30 ' + p + ' vs B2B L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + p +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                {
                    title: "Views",
                    field: "Views",
                    hozAlign: "center",
                    width: 70,
                    minWidth: 70,
                    sorter: "number",
                    headerTooltip: "Website views from business5core.com (store:sync-prices)",
                    formatter: function(cell) {
                        const value = parseInt(cell.getValue() || 0, 10);
                        if (value === 0) {
                            return '<span style="color: #6c757d;">0</span>';
                        }
                        return `<span style="font-weight: 600;">${value.toLocaleString()}</span>`;
                    }
                },
                @include('partials.analytics-sku-reviews-column', ['marketplace' => 'shopifyb2b'])
                {
                    title: "LMP",
                    field: "lmp_price",
                    hozAlign: "center",
                    sorter: "number",
                    width: 100,
                    headerTooltip: "Google LMP from /repricer/google-search (manual add supported)",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (window.ParentExpand) {
                            const avgHtml = ParentExpand.parentAvgLmpHtml(rowData, {
                                dataset: typeof allTableData !== 'undefined' ? allTableData : undefined
                            });
                            if (avgHtml !== null) return avgHtml;
                        }
                        if (isShopifyB2bParentRow(rowData)) return '';

                        const sku = String(rowData['(Child) sku'] || '');
                        const lmpPrice = parseFloat(cell.getValue());
                        const totalCompetitors = parseInt(rowData.lmp_entries_total, 10) || 0;
                        const ourPrice = parseFloat(rowData.Price) || 0;
                        const linkedSkus = Array.isArray(rowData.linked_lmp_skus) ? rowData.linked_lmp_skus : [];
                        const linkedSkusAttr = escLmpAttr(JSON.stringify(linkedSkus));
                        const skuAttr = escLmpAttr(sku);
                        const countHtml = totalCompetitors > 0
                            ? ' <a href="#" class="view-lmp-competitors" data-sku="' + skuAttr + '" data-linked-skus="' + linkedSkusAttr + '"'
                                + ' title="View ' + totalCompetitors + ' competitor' + (totalCompetitors === 1 ? '' : 's') + '"'
                                + ' style="color:#007bff;text-decoration:none;cursor:pointer;font-weight:600;">('
                                + totalCompetitors + ')</a>'
                            : '';

                        if (lmpPrice > 0) {
                            const priceColor = (ourPrice > 0 && lmpPrice < ourPrice) ? '#dc3545' : '#28a745';
                            return '<span style="white-space:nowrap;"><span style="color:' + priceColor + ';font-weight:600;">$'
                                + lmpPrice.toFixed(2) + '</span>' + countHtml + '</span>';
                        }

                        const ignoredPrice = parseFloat(rowData.lmp_ignored_price) || 0;
                        if (ignoredPrice > 0) {
                            return '<span style="white-space:nowrap;" title="Ignored LMP — not used for S PRC">'
                                + '<span style="text-decoration:line-through;color:#94a3b8;font-weight:600;">$'
                                + ignoredPrice.toFixed(2) + '</span>'
                                + ' <i class="fas fa-times" style="color:#dc3545;font-size:10px;" title="Ignored — not counted"></i>'
                                + countHtml + '</span>';
                        }

                        if (totalCompetitors > 0) {
                            return '<a href="#" class="view-lmp-competitors" data-sku="' + skuAttr + '" data-linked-skus="' + linkedSkusAttr + '"'
                                + ' title="View ' + totalCompetitors + ' competitor' + (totalCompetitors === 1 ? '' : 's') + '"'
                                + ' style="color:#007bff;text-decoration:none;cursor:pointer;font-weight:600;">('
                                + totalCompetitors + ')</a>';
                        }

                        if (!sku) {
                            return '<span style="color:#999;">N/A</span>';
                        }

                        return '<a href="#" class="view-lmp-competitors" data-sku="' + skuAttr + '" data-linked-skus="' + linkedSkusAttr + '"'
                            + ' title="Add Google LMP competitor"'
                            + ' style="color:#0d6efd;text-decoration:none;cursor:pointer;font-size:14px;line-height:1;">'
                            + '<i class="fas fa-plus"></i></a>';
                    }
                },
                {
                    title: "Diff",
                    field: "lmp_diff_pct",
                    hozAlign: "center",
                    width: 70,
                    headerTooltip: "(Google LMP − Price) / LMP × 100. When S PRC ≠ Price, Diff previews S PRC (what push will use).",
                    sorter: tabSortBlankLast(function(rd) { if (isShopifyB2bParentRow(rd)) return null; const lmp = parseFloat(rd.lmp_price || 0); if (!lmp || lmp <= 0) return null; return ((lmp - shopifyB2bDiffComparePrice(rd)) / lmp) * 100; }),
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';

                        const lmp = parseFloat(rowData.lmp_price || 0);
                        const livePrice = parseFloat(rowData.Price || 0);
                        const compare = shopifyB2bDiffComparePrice(rowData);
                        if (!lmp || lmp <= 0) {
                            return '<span style="color: #999;">N/A</span>';
                        }
                        const diff = ((lmp - compare) / lmp) * 100;
                        const color = diff < 0 ? '#dc3545' : '#28a745';
                        const pending = shopifyB2bSpricePending(rowData);
                        const tip = pending
                            ? ('S PRC $' + compare.toFixed(2) + ' vs LMP (live Price $' + livePrice.toFixed(2) + ')')
                            : ('Price $' + compare.toFixed(2) + ' vs LMP');
                        return '<span title="' + tip + '" style="color:' + color + ';font-weight:600;">' + diff.toFixed(1) + '%</span>';
                    }
                },
                {
                    title: "Std Prc",
                    field: "STANDARD_PRICE",
                    hozAlign: "center",
                    headerTooltip: "Standard Price (Std Prc) — same shared value as /amazon-tabulator-view (amazon_data_view.STANDARD_PRICE). Editable; saves to all Sku Link LMP siblings. Dot vs B2B Price.",
                    editor: "input",
                    width: 70,
                    sorter: "number",
                    editable: function(cell) {
                        const d = cell.getRow().getData();
                        if (isShopifyB2bParentRow(d)) return false;
                        const sku = String(d['(Child) sku'] || d.sku || d.SKU || '');
                        return !!sku && !String(d.Parent || '').toUpperCase().startsWith('PARENT');
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        const value = cell.getValue();
                        const std = parseFloat(value) || 0;
                        if (!value || std <= 0) return '';
                        const channelPrice = parseFloat(rowData['Price'] || rowData.price || 0) || 0;
                        const dot = shopifyB2bStdPrcChangeDotHtml(std, channelPrice);

                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' +
                            dot + ('$' + std.toFixed(2)) + (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(rowData) : '') + '</span>';
                    }
                },
                {
                    title: "Std Diff",
                    field: "std_prc_diff",
                    hozAlign: "center",
                    width: 62,
                    headerTooltip: "Std Diff = (Std Prc − Price) / Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target SNROI), red = below −5%, green = the rest.",
                    sorter: tabSortBlankLast(function(d) { return shopifyB2bStdPrcDiffPct(d); }),
                    formatter: function(cell) {
                        return shopifyB2bRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                    }
                },
                {
                    title: "Price",
                    field: "Price",
                    hozAlign: "center",
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    minWidth: 86,
                    sorter: "number",
                    headerTooltip: "Live website selling price from business5core.com",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        const rowData = cell.getRow().getData();
                        
                        if (value === 0) {
                            return `<span style="color: #a00211; font-weight: 600;">$0.00 <i class="fas fa-exclamation-triangle" style="margin-left: 4px;"></i></span>`;
                        }
                        const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                        const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                        return `<span style="color: #111827; font-weight: 600;">$${value.toFixed(2)}</span>` + lmpTri + purpleTri;
                    },
                    width: 88,
                    minWidth: 88
                },
                {
                    title: "GROI%",
                    field: "ROI%",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        const percent = shopifyB2bRowPriceMetrics(rowData).sroi;
                        let color = '';
                        if (percent < 50) color = '#a00211';
                        else if (percent >= 50 && percent < 75) color = '#ffc107';
                        else if (percent >= 75 && percent <= 125) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                    },
                    width: 50
                },
                {
                    title: "GPFT%",
                    field: "GPFT%",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        const percent = shopifyB2bRowPriceMetrics(rowData).sgpft;
                        let color = '';
                        if (percent < 10) color = '#a00211';
                        else if (percent >= 10 && percent < 20) color = '#3591dc';
                        else if (percent >= 20 && percent < 30) color = '#ffc107';
                        else if (percent >= 30 && percent < 50) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                    },
                    width: 50
                },
                {
                    title: "NPFT%",
                    field: "NPFT%",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        const npft = shopifyB2bRowPriceMetrics(rowData).snpft;
                        let color = '';
                        if (npft < 10) color = '#a00211';
                        else if (npft >= 10 && npft < 20) color = '#3591dc';
                        else if (npft >= 20 && npft < 30) color = '#ffc107';
                        else if (npft >= 30 && npft < 50) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color: ${color}; font-weight: 600;">${npft.toFixed(0)}%</span>`;
                    },
                    width: 50
                },
                {
                    title: "NROI%",
                    field: "NROI%",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        const nroi = shopifyB2bRowPriceMetrics(rowData).snroi;
                        let color = '';
                        if (nroi < 50) color = '#a00211';
                        else if (nroi >= 50 && nroi < 75) color = '#ffc107';
                        else if (nroi >= 75 && nroi <= 125) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color: ${color}; font-weight: 600;">${nroi.toFixed(0)}%</span>`;
                    },
                    width: 50
                },
                {
                    title: "Profit",
                    field: "Profit",
                    hozAlign: "center",
                    sorter: "number",
                    visible: false,
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        let color = value >= 0 ? '#28a745' : '#a00211';
                        return `<span style="color: ${color}; font-weight: 600;">$${value.toFixed(2)}</span>`;
                    },
                    width: 70
                },
                {
                    title: "Sales",
                    field: "Sales L30",
                    hozAlign: "center",
                    sorter: "number",
                    visible: false,
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        return `$${value.toFixed(2)}`;
                    },
                    width: 80
                },
                {
                    title: "LP",
                    field: "LP_productmaster",
                    hozAlign: "center",
                    sorter: "number",
                    visible: false,
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        return `$${value.toFixed(2)}`;
                    },
                    width: 60
                },
                {
                    title: "Ship",
                    field: "Ship_productmaster",
                    hozAlign: "center",
                    sorter: "number",
                    visible: false,
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        return `$${value.toFixed(2)}`;
                    },
                    width: 60
                },
                 {
                    title: "<input type='checkbox' id='select-all-checkbox'>",
                    field: "_select",
                    hozAlign: "center",
                    headerSort: false,
                    width: 40,
                    visible: true,
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        const sku = rowData['(Child) sku'];
                        const isChecked = selectedSkus.has(sku) ? 'checked' : '';
                        return `<input type='checkbox' class='sku-select-checkbox' data-sku='${sku}' ${isChecked}>`;
                    }
                },
                ...(typeof channelPromoAnalyticsColumns === 'function' ? channelPromoAnalyticsColumns() : (typeof channelPromoPricingColumns === 'function' ? channelPromoPricingColumns() : [])),
                {
                    title: "Sprc Dil",
                    field: "SPRC_DIL",
                    hozAlign: "center",
                    headerSort: true,
                    sorter: function(a, b, aRow, bRow) {
                        const val = function(row) {
                            return (typeof ebaySprcDilForRow === 'function')
                                ? (ebaySprcDilForRow(row) || 0)
                                : 0;
                        };
                        return val(aRow.getData()) - val(bRow.getData());
                    },
                    headerTooltip: "S PRC from Dil → Target NROI% slabs (same rule as /amazon-tabulator-view). B2B L30 = 0 still uses the Dil-matching slab. Dil outside the table uses the nearest slab. CVR overlay: Down < 7% / Up > 10% (editable). Diff above the threshold adds its points. 0 Sold and no views skip CVR. B2B formula excludes Ship. This is the S PRC when the switch is on Sprc Dil (after the LMP cap and Std Prc maximum).",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        if (typeof ebayDilGroiMetaForRow !== 'function') return '';
                        const meta = ebayDilGroiMetaForRow(rowData);
                        if (!meta || !(meta.sprc > 0)) return '';
                        const tip = (typeof ebayDilGroiTipText === 'function')
                            ? ebayDilGroiTipText(meta)
                            : ('Dil ' + (isFinite(meta.dil) ? meta.dil.toFixed(1) : '0') + '%'
                                + ' → ' + meta.label
                                + ' → NROI ' + meta.groi + '%'
                                + ' → $' + meta.sprc.toFixed(2));
                        return '<span title="' + String(tip).replace(/"/g, '&quot;') + '" style="font-weight:600;color:#6f42c1;">$'
                            + meta.sprc.toFixed(2) + '</span>';
                    },
                    width: 78
                },
                {
                    title: "S PRC",
                    field: "SPRICE",
                    hozAlign: "center",
                    editable: false,
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    sorter: tabSortBlankLast(function(d) { if (isShopifyB2bParentRow(d)) return null; const v = shopifyB2bDisplayedSprice(d); return v > 0 ? v : null; }),
                    headerTooltip: "Not editable. The ON switch fills this column: Sprc Dil (Dil slab Target SNROI with CVR and Diff, then LMP × (1 − x%) by Dil band when it reaches LMP and SNROI at LMP ≥ 20%, Std Prc as the maximum), or Std prc vs dil (Ship subtracted). Turning one ON turns the other OFF. Clearance SKUs show C. Blue triangle = S PRC ≠ Price. Red = at/above LMP, orange = LMP above Std Prc, brown = capped at Std Prc. Hover for every rule used.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) {
                            return '';
                        }
                        let value = shopifyB2bDisplayedSprice(rowData);
                        const hasCustom = rowData.has_custom_sprice;
                        const status = rowData.SPRICE_STATUS;
                        const live = parseFloat(rowData.Price) || 0;
                        
                        let bgColor = '';
                        if (status === 'pushed') bgColor = 'background-color: #fff3cd;';
                        else if (status === 'applied') bgColor = 'background-color: #d4edda;';
                        else if (status === 'error') bgColor = 'background-color: #f8d7da;';
                        else if (hasCustom) bgColor = 'background-color: #e7f1ff;';

                        if (!(value > 0)) return window.chClr ? chClr.markHtml(rowData) : '';
                        const formatted = '$' + value.toFixed(2);
                        // Cap marks (same rules as /amazon-tabulator-view), Sprc Dil only: red = LMP, orange = LMP above Std Prc, brown = Std Prc max.
                        let flags = null;
                        if (shopifyB2bSpriceRule() === 'dil' && window.chClr && typeof chClr.capFlags === 'function') {
                            const rawDil = shopifyB2bDilRawSprice(rowData);
                            if (rawDil > 0) {
                                const lmpNow = shopifyB2bRowLmp(rowData);
                                flags = chClr.capFlags({
                                    raw: rawDil,
                                    shown: value,
                                    lmp: lmpNow,
                                    std: parseFloat(rowData.STANDARD_PRICE) || 0,
                                    sgroiAtLmp: shopifyB2bSgroiAtPrice(rowData, lmpNow)
                                });
                            }
                        }
                        const capTris = flags ? (flags.redTri + flags.reviewTri + flags.stdTri) : '';
                        const capColor = flags && flags.color ? 'color:' + flags.color + ';' : '';
                        const clrMark = window.chClr ? chClr.markHtml(rowData) : '';
                        const priceHtml = `<span style="font-weight: 600; ${capColor}${bgColor} padding: 2px 6px; border-radius: 3px;">${formatted}</span>`;
                        const blueTri = (live > 0 && Math.round(value * 100) !== Math.round(live * 100))
                            ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                + value.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                            : '';
                        return `<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">${priceHtml}${clrMark}${blueTri}${capTris}</span>`;
                    },
                    width: 92
                },
                {
                    title: "Push",
                    field: "PUSH_PRC_STATUS",
                    hozAlign: "center",
                    headerSort: false,
                    width: 56,
                    minWidth: 56,
                    headerTooltip: "Push this row's S PRC to business5core.com",
                    titleFormatter: function() {
                        return '<button type="button" class="btn btn-sm py-0 px-1 shopify-b2b-push-header-btn" title="Push selected / visible S PRC to the website" style="background:#fd7e14;border-color:#fd7e14;color:#fff;font-size:11px;line-height:1.2;"><i class="fas fa-upload"></i></button>';
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        const sku = String(rowData['(Child) sku'] || '');
                        const status = String(rowData.SPRICE_STATUS || cell.getValue() || '');
                        if (status === 'pushed') {
                            return '<i class="fa-solid fa-check-double" style="color:#28a745;font-size:16px;" title="Pushed — live price pulled"></i>';
                        }
                        let color = '#fd7e14';
                        let tip = 'Push S PRC to website';
                        if (status === 'error') { color = '#dc3545'; tip = 'Last push failed'; }
                        else if (status === 'processing') { color = '#fd7e14'; tip = 'Pushing…'; }
                        const icon = status === 'processing'
                            ? 'fa-spinner fa-spin'
                            : 'fa-upload';
                        return '<button type="button" class="shopify-b2b-push-row-btn" data-sku="'
                            + sku.replace(/"/g, '&quot;') + '" title="' + tip
                            + '" style="color:' + color + ';"><i class="fas ' + icon + '"></i></button>';
                    }
                },
                {
                    title: "SGROI%",
                    field: "SROI",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        const percent = shopifyB2bRowSMetrics(rowData).sroi;
                        let color = '';
                        if (percent < 50) color = '#a00211';
                        else if (percent >= 50 && percent < 75) color = '#ffc107';
                        else if (percent >= 75 && percent <= 125) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                    },
                    width: 50
                },
                {
                    title: "SGPFT%",
                    field: "SGPFT",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        const percent = shopifyB2bRowSMetrics(rowData).sgpft;
                        let color = '';
                        if (percent < 10) color = '#a00211';
                        else if (percent >= 10 && percent < 20) color = '#3591dc';
                        else if (percent >= 20 && percent < 30) color = '#ffc107';
                        else if (percent >= 30 && percent < 50) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                    },
                    width: 50
                },
                {
                    title: "SNPFT%",
                    field: "SNPFT",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        const snpft = shopifyB2bRowSMetrics(rowData).snpft;
                        let color = '';
                        if (snpft < 10) color = '#a00211';
                        else if (snpft >= 10 && snpft < 20) color = '#3591dc';
                        else if (snpft >= 20 && snpft < 30) color = '#ffc107';
                        else if (snpft >= 30 && snpft < 50) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color: ${color}; font-weight: 600;">${snpft.toFixed(0)}%</span>`;
                    },
                    width: 50
                },
                {
                    title: "SNROI%",
                    field: "SNROI",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isShopifyB2bParentRow(rowData)) return '';
                        const snroi = shopifyB2bRowSMetrics(rowData).snroi;
                        let color = '';
                        if (snroi < 50) color = '#a00211';
                        else if (snroi >= 50 && snroi < 75) color = '#ffc107';
                        else if (snroi >= 75 && snroi <= 125) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color: ${color}; font-weight: 600;">${snroi.toFixed(0)}%</span>`;
                    },
                    width: 50
                },
                {
                    title: "Sku Link LMP",
                    field: "linked_lmp_skus",
                    hozAlign: "left",
                    headerHozAlign: "center",
                    visible: false,
                    width: 220,
                    headerSort: false,
                    cssClass: "linked-sku-col",
                    formatter: linkedLmpSkuFormatter,
                    cellClick: function(e, cell) {
                        if (e.target.closest('.sku-link-lmp-remove')) {
                            e.preventDefault();
                            e.stopPropagation();
                            removeLinkedSkuFromRow(
                                cell.getRow().getData(),
                                e.target.closest('.sku-link-lmp-remove').dataset.linkedSku || ''
                            );
                        }
                    },
                },
                {
                    title: "+",
                    field: "linked_lmp_sku_add",
                    hozAlign: "center",
                    headerHozAlign: "center",
                    visible: false,
                    width: 52,
                    headerSort: false,
                    cssClass: "linked-sku-add-col",
                    formatter: linkedLmpSkuAddFormatter,
                    cellClick: function(e, cell) {
                        if (e.target.closest('.sku-link-lmp-add-btn')) {
                            e.preventDefault();
                            e.stopPropagation();
                            openLinkedSkuModal(cell.getRow().getData());
                        }
                    },
                }
            ]
        });

        // SKU Search functionality
        $('#sku-search, #parent-search').on('keyup', function() {
            table.setFilter([
                { field: '(Child) sku', type: 'like', value: $('#sku-search').val() || '' },
                { field: 'Parent', type: 'like', value: $('#parent-search').val() || '' }
            ]);
        });

        // NR/REQ dropdown change handler
        $(document).on('change', '.nr-req-dropdown', function() {
            const $cell = $(this).closest('.tabulator-cell');
            const $rowEl = $cell.closest('.tabulator-row');
            const row = table.getRow($rowEl[0]); // Pass DOM element, not jQuery object
            const rowData = row.getData();
            const sku = rowData['(Child) sku'];
            const newValue = $(this).val();
            
            $.ajax({
                url: '{{ url("/shopify-b2b-update-listed-live") }}',
                method: 'POST',
                data: {
                    sku: sku,
                    nr_req: newValue,
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    showToast(`${sku}: Status updated to ${newValue}`, 'success');
                    row.update({ nr_req: newValue });
                },
                error: function(xhr) {
                    showToast(`Failed to update status for ${sku}`, 'error');
                }
            });
        });

        // SPRICE cell edited - save to database
        table.on('cellEdited', function(cell) {
            const field = cell.getField();
            const row = cell.getRow();
            const data = row.getData();
            const value = cell.getValue();

            if (field === 'STANDARD_PRICE') {
                const sku = data['(Child) sku'] || data.sku || data.SKU;
                const std = parseFloat(value);
                if (!sku || !isFinite(std) || std <= 0) {
                    row.update({ STANDARD_PRICE: null });
                    return;
                }
                $.ajax({
                    url: '/save-amazon-sprice',
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    data: {
                        sku: sku,
                        sprice: std,
                        is_standard_price: 1
                    },
                    success: function(response) {
                        const saved = parseFloat(response.data || response.STANDARD_PRICE || std) || std;
                        applyShopifyB2bStandardPriceToLinkedRows(sku, saved, response.applied_skus);
                        const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                        showToast(n > 1
                            ? ('Std Prc saved for ' + n + ' linked SKUs')
                            : 'Std Prc saved', 'success');
                    },
                    error: function() {
                        showToast('Failed to save Std Prc', 'error');
                    }
                });
                return;
            }

            if (field === 'SPRICE') {
                const row = cell.getRow();
                const rowData = row.getData();
                if (isShopifyB2bParentRow(rowData)) return;
                const sku = rowData['(Child) sku'];
                const newSprice = parseFloat(cell.getValue()) || 0;
                const m = shopifyB2bSpriceMetrics(newSprice, rowData['LP_productmaster']);
                
                row.update({
                    SGPFT: m.sgpft,
                    SNPFT: m.snpft,
                    SROI: m.sroi,
                    SNROI: m.snroi,
                    has_custom_sprice: true
                });
                
                // Save to database
                saveSpriceWithRetry(sku, newSprice, row);
            }
        });

        // Copy SKU button handler
        $(document).on('click', '.copy-sku-btn', function(e) {
            e.stopPropagation();
            const sku = $(this).data('sku');
            navigator.clipboard.writeText(sku).then(() => {
                showToast(`Copied: ${sku}`, 'success');
            });
        });

        // Apply filters
        function applyFilters() {
            const inventoryFilter = $('#inventory-filter').val();
            const nrlFilter = $('#nrl-filter').val();
            const gpftFilter = $('#gpft-filter').val();
            const roiFilter = $('#roi-filter').val();
            const dilFilter = $('.column-filter[data-column="dil_percent"].active').data('color') || 'all';

            // Clear all filters first
            table.clearFilter();

            // Inventory filter
            if (inventoryFilter === 'zero') {
                table.addFilter("INV", "=", 0);
            } else if (inventoryFilter === 'more') {
                table.addFilter("INV", ">", 0);
            }

            // NRL filter
            if (nrlFilter === 'REQ') {
                table.addFilter("nr_req", "=", "REQ");
            } else if (nrlFilter === 'NR') {
                table.addFilter("nr_req", "=", "NR");
            }

            // GPFT filter
            if (gpftFilter !== 'all') {
                if (gpftFilter === 'negative') {
                    table.addFilter("GPFT%", "<", 0);
                } else if (gpftFilter === '50plus') {
                    table.addFilter("GPFT%", ">=", 50);
                } else {
                    const [min, max] = gpftFilter.split('-').map(Number);
                    table.addFilter("GPFT%", ">=", min);
                    table.addFilter("GPFT%", "<", max);
                }
            }

            // ROI filter — same slabs as Amazon GROI%
            if (roiFilter !== 'all') {
                table.addFilter(function(data) {
                    const roiVal = parseFloat(data['ROI%']) || 0;
                    if (roiFilter === 'lt40') return roiVal < 40;
                    if (roiFilter === 'gt100') return roiVal > 100;
                    const [min, max] = roiFilter.split('-').map(Number);
                    return roiVal >= min && roiVal <= max;
                });
            }

            // NROI% / NPFT% band filters (same values as the NROI% / NPFT% columns)
            const nroiBand = $('#nroi-filter').val();
            if (nroiBand && nroiBand !== 'all') {
                table.addFilter(function(data) {
                    if (isShopifyB2bParentRow(data)) return true;
                    const v = shopifyB2bRowPriceMetrics(data).snroi;
                    const n = (v == null || !isFinite(v)) ? 0 : v;
                    if (nroiBand === 'lt-40') return n < 40;
                    if (nroiBand === '40-70') return n >= 40 && n < 70;
                    if (nroiBand === '70-125') return n >= 70 && n < 125;
                    if (nroiBand === 'gte-125') return n >= 125;
                    return true;
                });
            }
            const npftBand = $('#npft-filter').val();
            if (npftBand && npftBand !== 'all') {
                table.addFilter(function(data) {
                    if (isShopifyB2bParentRow(data)) return true;
                    const v = shopifyB2bRowPriceMetrics(data).snpft;
                    const n = (v == null || !isFinite(v)) ? 0 : v;
                    if (npftBand === 'lte-10') return n <= 10;
                    if (npftBand === '10-20') return n > 10 && n < 20;
                    if (npftBand === '20-33') return n >= 20 && n < 33;
                    if (npftBand === 'gte-33') return n >= 33;
                    return true;
                });
            }

            // CVR filter — B2B L30 ÷ Views
            const cvrFilter = $('#cvr-filter').val();
            if (cvrFilter !== 'all') {
                table.addFilter(function(data) {
                    const l30 = parseFloat(data['B2B L30']) || 0;
                    const views = parseFloat(data['Views']) || 0;
                    const cvrPercent = views > 0 ? (l30 / views) * 100 : 0;
                    const cvrRounded = Math.round(cvrPercent * 100) / 100;
                    if (cvrFilter === '0-0') return cvrRounded === 0;
                    if (cvrFilter === '0-3') return cvrRounded > 0 && cvrRounded <= 3;
                    if (cvrFilter === '3-7') return cvrRounded > 3 && cvrRounded <= 7;
                    if (cvrFilter === '7-13') return cvrRounded > 7 && cvrRounded <= 13;
                    if (cvrFilter === '13plus') return cvrRounded > 13;
                    return true;
                });
            }

            // DIL filter — same slabs as Amazon (OV L30 / INV × 100)
            if (dilFilter !== 'all') {
                table.addFilter(function(data) {
                    const inv = parseFloat(data['INV']) || 0;
                    const l30 = parseFloat(data['L30']) || 0;
                    const dil = inv === 0 ? 0 : (l30 / inv) * 100;

                    if (dilFilter === 'red') return dil < 25;
                    if (dilFilter === 'green') return dil >= 25 && dil < 50;
                    if (dilFilter === 'pink') return dil >= 50;
                    return true;
                });
            }

            // Sold filter (based on B2B L30). Driven by the #sold-filter dropdown;
            // the legacy zero/more "badge active" flags are kept in sync below in the
            // badge click handlers so existing badge UX (toggle on/off) still works.
            const soldFilter = $('#sold-filter').val();
            if (soldFilter === 'zero') {
                table.addFilter(function(data) {
                    if (isShopifyB2bParentRow(data)) return false;
                    return (parseFloat(data['B2B L30']) || 0) === 0;
                });
            } else if (soldFilter === 'sold') {
                table.addFilter(function(data) {
                    if (isShopifyB2bParentRow(data)) return false;
                    return (parseFloat(data['B2B L30']) || 0) > 0;
                });
            }
            syncSoldBadgeState();

            // PB2B L30 arrow filter (same rounded rule as the column arrow)
            const pl30TrendFilter = $('#pl30-trend-filter').val();
            if (pl30TrendFilter && pl30TrendFilter !== 'all') {
                table.addFilter(function(data) {
                    if (isShopifyB2bParentRow(data)) return true;
                    const p = Math.round(((parseFloat(data["B2B L7"]) || 0) / 7) * 30);
                    const l30 = Math.round(parseFloat(data["B2B L30"]) || 0);
                    if (pl30TrendFilter === 'up') return p > l30;
                    if (pl30TrendFilter === 'down') return p < l30;
                    if (pl30TrendFilter === 'equal') return p === l30;
                    return true;
                });
            }

            if (lmpMissingFilterActive && window.LmpMissingBadge) {
                table.addFilter(function(data) {
                    return LmpMissingBadge.isMissingLmp(data);
                });
            }
            if (priceGtLmpFilterActive && window.PriceGtLmpBadge) {
                table.addFilter(function(data) {
                    return PriceGtLmpBadge.hasRedTriangle(data, 'Price');
                });
            }
            if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
                table.addFilter(function(data) {
                    return PriceLt80LmpBadge.hasPurpleTriangle(data, 'Price');
                });
            }
            if (blueTriangleFilterActive) {
                table.addFilter(function(data) {
                    return shopifyB2bHasBlueTriangle(data);
                });
            }

            // Clearance "C" header badge filter (Inv days clearance = YES)
            if (window.chClr && chClr.filterOn()) {
                table.addFilter(chClr.filterFn);
            }

            // Row type filter: All Rows / Parents / SKUs (same as Amazon)
            const parentFilter = $('#parent-filter').val();
            if (parentFilter === 'parents') {
                table.addFilter(function(data) {
                    return isShopifyB2bParentRow(data);
                });
            } else if (parentFilter === 'skus') {
                table.addFilter(function(data) {
                    return !isShopifyB2bParentRow(data);
                });
            }

            updateSummary();
        }

        if (window.LmpMissingBadge) {
            LmpMissingBadge.bind({
                badge: '#shopifyb2b-lmp-missing-badge',
                getActive: function() { return lmpMissingFilterActive; },
                onToggle: function(on) {
                    lmpMissingFilterActive = on;
                    applyFilters();
                }
            });
        }
        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.bind({
                badge: '#shopifyb2b-price-gt-lmp-badge',
                getActive: function() { return priceGtLmpFilterActive; },
                onToggle: function(on) {
                    priceGtLmpFilterActive = on;
                    if (on) blueTriangleFilterActive = false;
                    applyFilters();
                }
            });
        }
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.bind({
                badge: '#shopifyb2b-price-lt80-lmp-badge',
                getActive: function() { return priceLt80LmpFilterActive; },
                onToggle: function(on) {
                    priceLt80LmpFilterActive = on;
                    if (on) blueTriangleFilterActive = false;
                    applyFilters();
                }
            });
        }
        $('#shopifyb2b-blue-triangle-badge').on('click', function() {
            blueTriangleFilterActive = !blueTriangleFilterActive;
            if (blueTriangleFilterActive) {
                lmpMissingFilterActive = false;
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
            }
            applyFilters();
        });

        $('#inventory-filter, #nrl-filter, #gpft-filter, #roi-filter, #nroi-filter, #npft-filter, #cvr-filter, #sold-filter, #pl30-trend-filter, #parent-filter').on('change', function() {
            applyFilters();
        });

        // Update summary badges
        function updateSummary() {
            const inventoryFilter = $('#inventory-filter').val();
            const nrlFilter = $('#nrl-filter').val();
            
            // Get ALL data (ignore search filter) and manually apply ONLY dropdown filters
            const allData = table.getData();
            const data = allData.filter(row => {
                // Exclude parent summary rows from badge math
                if (isShopifyB2bParentRow(row)) return false;
                
                // Apply inventory filter
                const inv = parseFloat(row.INV) || 0;
                if (inventoryFilter === 'zero' && inv !== 0) return false;
                if (inventoryFilter === 'more' && inv <= 0) return false;
                
                // Apply NRL filter
                if (nrlFilter === 'REQ' && row.nr_req === 'NR') return false;
                if (nrlFilter === 'NR' && row.nr_req !== 'NR') return false;
                
                return true;
            });
            
            console.log('UpdateSummary - Total rows (ignoring search):', data.length);

            let totalPft = 0, totalSales = 0, totalGpft = 0, totalPrice = 0, priceCount = 0;
            let totalInv = 0, totalViews = 0, totalB2BL30 = 0, zeroSoldCount = 0, moreSoldCount = 0;
            let totalCogs = 0, totalRoi = 0, roiCount = 0;

            data.forEach(row => {
                totalPft += parseFloat(row.Profit) || 0;
                totalSales += parseFloat(row['Sales L30']) || 0;
                totalGpft += parseFloat(row['GPFT%']) || 0;
                
                const price = parseFloat(row['Price']) || 0;
                if (price > 0) {
                    totalPrice += price;
                    priceCount++;
                }
                
                totalInv += parseFloat(row.INV) || 0;
                totalViews += parseFloat(row['Views']) || 0;
                totalB2BL30 += parseFloat(row['B2B L30']) || 0;
                
                // Count based on B2B L30 (not OV L30)
                const b2bL30 = parseFloat(row['B2B L30']) || 0;
                if (b2bL30 === 0) {
                    zeroSoldCount++;
                } else {
                    moreSoldCount++;
                }
                
                // COGS = LP × B2B L30 (not OV L30)
                const lp = parseFloat(row['LP_productmaster']) || 0;
                totalCogs += lp * b2bL30;
                
                const roi = parseFloat(row['ROI%']) || 0;
                if (roi !== 0) {
                    totalRoi += roi;
                    roiCount++;
                }
                
            });

            // Calculate GPFT % = (Total PFT / Total Sales) * 100 (same as Sales page)
            const avgGpft = totalSales > 0 ? (totalPft / totalSales) * 100 : 0;
            const avgPrice = priceCount > 0 ? totalPrice / priceCount : 0;
            // GROI% = Σ PFT ÷ Σ COGS × 100 (same as Amazon / eBay / /shopify-b2b/daily-sales)
            // — NOT a simple average of per-row ROI% values.
            const groiFromRows = totalCogs > 0 ? (totalPft / totalCogs) * 100 : 0;

            // Page-level financial badges use the L30 snapshot from shopify_b2b_daily_data
            // (same source as /shopify-b2b/daily-sales). GROI badge prefers that snapshot.
            const visibleSkuRows = (table.getData('active') || data).filter(function(row) {
                return !isShopifyB2bParentRow(row);
            });
            $('#row-count-badge').text(`Rows: ${visibleSkuRows.length.toLocaleString()}`);
            $('#total-pft-amt-badge').text(`PFT: $${Math.round(SHOPIFY_B2B_TOTAL_PFT).toLocaleString()}`);
            $('#total-sales-amt-badge').text(`Sales: $${Math.round(SHOPIFY_B2B_L30_SALES).toLocaleString()}`);
            $('#total-orders-badge').text(`Orders: ${SHOPIFY_B2B_L30_ORDERS.toLocaleString()}`);
            $('#avg-gpft-badge').text(`GPFT: ${Math.round(SHOPIFY_B2B_GPFT_PCT)}%`);
            $('#avg-price-badge').text(`Price: $${avgPrice.toFixed(2)}`);
            $('#total-inv-badge').text(`INV: ${totalInv.toLocaleString()}`);
            const overallCvr = totalViews > 0 ? (SHOPIFY_B2B_L30_QTY / totalViews) * 100 : 0;
            $('#total-views-badge').text(`Views: ${totalViews.toLocaleString()}`);
            $('#avg-cvr-badge').text(`CVR: ${Math.round(overallCvr)}%`);
            $('#total-b2b-l30-badge').text(`B2B L30: ${totalB2BL30.toLocaleString()}`);
            $('#zero-sold-count-badge').text(`0 Sold: ${zeroSoldCount}`);
            if (window.LmpMissingBadge) {
                LmpMissingBadge.update('#shopifyb2b-lmp-missing-badge', allData, 'shopifyb2b');
            }
            if (window.PriceGtLmpBadge) {
                PriceGtLmpBadge.update('#shopifyb2b-price-gt-lmp-badge', allData, 'shopifyb2b', 'Price');
            }
            if (window.PriceLt80LmpBadge) {
                PriceLt80LmpBadge.update('#shopifyb2b-price-lt80-lmp-badge', allData, 'shopifyb2b', 'Price');
            }
            let blueTriangleCount = 0;
            const blueSrc = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length)
                ? allTableData
                : allData;
            blueSrc.forEach(function(row) {
                if (shopifyB2bHasBlueTriangle(row)) blueTriangleCount++;
            });
            $('#shopifyb2b-blue-triangle-badge').html(
                '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
            );
            if (typeof syncShopifyB2bTriangleBadgeState === 'function') syncShopifyB2bTriangleBadgeState();
            $('#more-sold-count-badge').text(`>0 Sold: ${moreSoldCount}`);
            $('#total-cogs-badge').text(`COGS: $${Math.round(SHOPIFY_B2B_TOTAL_COGS || totalCogs).toLocaleString()}`);
            const groiBadge = (typeof SHOPIFY_B2B_GROI_PCT === 'number' && !isNaN(SHOPIFY_B2B_GROI_PCT))
                ? SHOPIFY_B2B_GROI_PCT
                : groiFromRows;
            $('#roi-percent-badge').text(`GROI: ${Math.round(groiBadge)}%`);
            $('#avg-npft-badge').text(`NPFT: ${Math.round(SHOPIFY_B2B_NPFT_PCT)}%`);
            $('#nroi-percent-badge').text(`NROI: ${Math.round(SHOPIFY_B2B_NROI_PCT)}%`);
        
            if (window.AnalyticsDilBadge) {
                var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                    : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                    : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                    : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                AnalyticsDilBadge.paintFromRows(__dilRows);
            }
        }

        /*
         * Column visibility persists in shared DB table channel_tabulator_column_settings
         * under channel = 'shopify_b2b_tabulator' — same /tabulator-column-visibility
         * endpoint Amazon / ebay / mfrg tabulators use.
         */
        function buildColumnDropdown(savedVisibility) {
            if (window.AnalyticsColVis) {
                window.AnalyticsColVis.install({
                    getTable: function() { return table; },
                    menuId: 'column-dropdown-menu',
                    storageKey: 'shopify_b2b_col_cats_v1',
                    skipFields: ['_select', 'linked_lmp_skus', 'linked_lmp_sku_add'],
                    onSave: function() {
                        if (typeof saveColumnVisibilityToServer === 'function') saveColumnVisibilityToServer();
                    }
                });
                window.AnalyticsColVis.rebuild(savedVisibility || null);
                return;
            }
            const menu = document.getElementById('column-dropdown-menu');
            if (!menu || !table) return;

            const map = (savedVisibility && typeof savedVisibility === 'object') ? savedVisibility : {};
            let html = `<li class="dropdown-item column-dropdown-span-all">
                <a href="#" id="show-all-columns-btn" style="text-decoration: none; color: inherit; display: flex; align-items: center; gap: 8px;">
                    <i class="fa fa-eye"></i> Show All
                </a>
            </li>
            <li class="column-dropdown-span-all"><hr class="dropdown-divider"></li>`;

            table.getColumns().forEach(col => {
                const def = col.getDefinition();
                const field = def.field;
                const title = def.title;
                if (!field || field === '_select' || field === 'linked_lmp_skus' || field === 'linked_lmp_sku_add' || !title) return;

                const isVisible = map.hasOwnProperty(field) ? (map[field] !== false) : col.isVisible();
                const label = String(title).replace(/<[^>]*>/g, '');
                html += `<li class="dropdown-item">
                    <label style="cursor: pointer; display: flex; align-items: center; gap: 8px;">
                        <input type="checkbox" class="column-toggle" data-field="${field}" ${isVisible ? 'checked' : ''}>
                        ${label}
                    </label>
                </li>`;
            });

            menu.innerHTML = html;
        }

        function saveColumnVisibilityToServer() {
            if (!table) return;
            const visibility = {};
            table.getColumns().forEach(col => {
                const field = col.getDefinition().field;
                if (field && field !== '_select') {
                    visibility[field] = col.isVisible();
                }
            });

            fetch(TABULATOR_COLUMN_VISIBILITY_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify({
                    channel: TABULATOR_COLUMN_CHANNEL,
                    visibility: visibility
                })
            }).catch(err => console.error('Error saving column visibility:', err));
        }

        function applyColumnVisibilityFromServer() {
            return fetch(TABULATOR_COLUMN_VISIBILITY_URL + '?channel=' + encodeURIComponent(TABULATOR_COLUMN_CHANNEL), {
                method: 'GET',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            })
                .then(res => res.json())
                .then(savedVisibility => {
                    const map = (savedVisibility && typeof savedVisibility === 'object') ? savedVisibility : {};
                    if (Object.keys(map).length > 0) {
                        table.getColumns().forEach(col => {
                            const field = col.getDefinition().field;
                            if (field && map.hasOwnProperty(field)) {
                                if (map[field]) {
                                    col.show();
                                } else {
                                    col.hide();
                                }
                            }
                        });
                    }
                    table.getColumns().forEach(col => {
                        const field = col.getDefinition().field;
                        if (field === 'linked_lmp_skus' || field === 'linked_lmp_sku_add') {
                            col.hide();
                        }
                    });
                    buildColumnDropdown(map);
                })
                .catch(err => {
                    console.error('Error applying column visibility:', err);
                    buildColumnDropdown();
                });
        }

        // Wait for table to be built
        table.on('tableBuilt', function() {
            applyColumnVisibilityFromServer();
            // Header "C n" badge: count of clearance SKUs, click to filter them. Cells repaint once the clearance list is loaded.
            if (window.chClr && typeof chClr.init === 'function') {
                chClr.init({
                    badgeId: 'shopifyb2b-clearance-badge',
                    getTable: function() { return table; },
                    applyFilters: applyFilters
                });
            }
        });

        // Std Diff follows the row when Std Prc or the live Price changes.
        table.on('rowUpdated', function(row) {
            try {
                const c = row.getCell('std_prc_diff');
                if (!c) return;
                const el = c.getElement();
                el.innerHTML = shopifyB2bRenderStdPrcDiff(el, row.getData());
            } catch (e) { /* ignore */ }
        });

        table.on('dataLoaded', function() {
            if (window.chClr && typeof chClr.refresh === 'function') chClr.refresh();
            setTimeout(function() {
                applyFilters();
                updateSummary();
                if (typeof window.chPromoAutofitColumns === 'function') {
                    window.chPromoAutofitColumns(table);
                }
            }, 100);
        });

        table.on('renderComplete', function() {
            setTimeout(function() {
                updateSummary();
            }, 100);
        });

        // Toggle column from dropdown
        document.getElementById("column-dropdown-menu").addEventListener("change", function(e) {
            if (e.target.closest && e.target.closest('.analytics-col-vis-menu')) return;
            if (e.target.classList.contains('column-toggle')) {
                const field = e.target.dataset.field || e.target.getAttribute('data-field');
                const col = table.getColumn(field);
                if (col) {
                    if (e.target.checked) {
                        col.show();
                    } else {
                        col.hide();
                    }
                    saveColumnVisibilityToServer();
                }
            }
        });

        // Show All Columns (inside Columns dropdown)
        $(document).on('click', '#show-all-columns-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            table.getColumns().forEach(col => {
                if (col.getField() !== '_select') {
                    col.show();
                }
            });
            buildColumnDropdown();
            saveColumnVisibilityToServer();
        });

        // Export CSV button
        $('#export-btn').on('click', function() {
            const exportData = [];
            const visibleColumns = (window.tabDownloadColumns ? window.tabDownloadColumns(table) : table.getColumns().filter(col => col.isVisible() && col.getField() !== '_select'));
            // ^ every column of the page (shown or hidden), see js/tabulator-download-all-columns.js
            
            // Get headers
            const headers = visibleColumns.map(col => {
                let title = col.getDefinition().title || col.getField();
                // Remove HTML tags from header
                return title.replace(/<[^>]*>/g, '');
            });
            exportData.push(headers);
            
            // Get filtered data (all visible rows)
            const data = table.getData("active");
            data.forEach(row => {
                const rowData = [];
                visibleColumns.forEach(col => {
                    const field = col.getField();
                    let value = row[field];
                    if (field === 'SPRICE' || field === 'sprice') {
                        const shown = (typeof shopifyB2bDisplayedSprice === 'function')
                            ? shopifyB2bDisplayedSprice(row)
                            : (parseFloat(value) || 0);
                        value = shown > 0 ? Math.round(shown * 100) / 100 : '';
                    } else if (value === null || value === undefined) {
                        value = '';
                    } else if (typeof value === 'number') {
                        value = parseFloat(value.toFixed(2));
                    } else if (typeof value === 'string') {
                        // Remove HTML tags
                        value = value.replace(/<[^>]*>/g, '').trim();
                    }
                    rowData.push(value);
                });
                exportData.push(rowData);
            });
            
            // Create CSV
            let csv = '';
            exportData.forEach(row => {
                csv += row.map(cell => {
                    if (typeof cell === 'string' && (cell.includes(',') || cell.includes('"') || cell.includes('\n'))) {
                        return '"' + cell.replace(/"/g, '""') + '"';
                    }
                    return cell;
                }).join(',') + '\n';
            });
            
            // Download
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            link.setAttribute('href', url);
            link.setAttribute('download', 'reverb_pricing_export_' + new Date().toISOString().slice(0,10) + '.csv');
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            
            showToast('Export downloaded successfully!', 'success');
        });

        // ==================== Google LMP (from /repricer/google-search) ====================

        function updateShopifyB2bLmpRow(sku, competitors, lowestPrice) {
            if (!table || !sku) return;
            const list = Array.isArray(competitors) ? competitors : [];
            const active = list.filter(function(c) {
                return window.LmpIgnore ? !LmpIgnore.isIgnored(c) : !c.ignored;
            });
            const lowest = (lowestPrice != null && lowestPrice > 0)
                ? parseFloat(lowestPrice)
                : (active.length
                    ? Math.min.apply(null, active.map(c => parseFloat(c.price) || 0).filter(p => p > 0))
                    : null);
            const ignoredOnly = !(lowest > 0) && window.LmpIgnore
                ? LmpIgnore.ignoredPrice(list, 'price')
                : null;

            table.getRows().forEach(function(row) {
                const d = row.getData();
                if (String(d['(Child) sku'] || '') !== String(sku)) return;
                row.update({
                    lmp_price: lowest && lowest > 0 ? Math.round(lowest * 100) / 100 : null,
                    lmp_ignored_price: ignoredOnly && ignoredOnly > 0 ? Math.round(ignoredOnly * 100) / 100 : null,
                    lmp_entries_total: list.length,
                });
            });
        }

        function renderGoogleLmpList(sku, competitors, lowestPrice) {
            const list = Array.isArray(competitors) ? competitors : [];
            if (!list.length) {
                $('#lmpDataList').html(
                    '<div class="alert alert-info mb-0">' +
                    '<i class="fa fa-info-circle"></i> No Google competitors found yet. Add one manually above, or ' +
                    '<a href="' + GOOGLE_SEARCH_URL + '?sku=' + encodeURIComponent(sku) + '" target="_blank" rel="noopener">search on Google</a>.' +
                    '</div>'
                );
                return;
            }

            const lowest = (window.LmpIgnore && LmpIgnore.l1)
                ? LmpIgnore.l1(list, 'price')
                : ((lowestPrice != null && lowestPrice > 0)
                    ? parseFloat(lowestPrice)
                    : Math.min.apply(null, list.filter(function(c) { return !c.ignored; }).map(c => parseFloat(c.price) || 0).filter(p => p > 0)));

            window.currentGoogleLmp = { sku: sku, competitors: list, lowestPrice: lowest };

            let html = '';
            if (lowest && lowest > 0) {
                html += '<div class="mb-3"><span class="badge bg-success">Google lowest (non-ignored): $' + lowest.toFixed(2) + '</span></div>';
            }

            html += '<div class="table-responsive"><table class="table table-hover table-bordered table-sm">' +
                '<thead class="table-light"><tr>' +
                '<th>#</th><th>Price</th><th>Source</th><th>Product ID</th><th>Title</th><th>Rating</th><th>Reviews</th><th>Link</th>' + LmpIgnore.header() + '<th>Actions</th>' +
                '</tr></thead><tbody>';

            list.forEach(function(item, index) {
                const price = parseFloat(item.price) || 0;
                const itemShip = parseFloat(item.shipping) || 0;
                const shipHint = itemShip > 0
                    ? ' <small class="text-muted" title="Item $' + (parseFloat(item.base_price) || 0).toFixed(2) + ' + shipping $' + itemShip.toFixed(2) + '">(incl. $' + itemShip.toFixed(2) + ' ship)</small>'
                    : '';
                const ignored = !!item.ignored;
                const isLowest = !ignored && price > 0 && lowest > 0 && Math.abs(price - lowest) < 0.01;
                const link = item.product_link || item.link || '';
                const title = item.product_title || item.title || '';
                const titleShort = title.length > 50 ? title.substring(0, 50) + '...' : title;
                const source = item.source || '—';
                const productId = item.product_id || '—';
                const image = item.image || '';
                const imgHtml = image
                    ? '<img src="' + escLmpAttr(image) + '" alt="" class="rounded me-1" style="height:40px;width:40px;object-fit:contain;" onerror="this.style.display=\'none\'">'
                    : '';
                const rating = item.rating != null
                    ? '<span><i class="fa fa-star text-warning"></i> ' + parseFloat(item.rating).toFixed(1) + '</span>'
                    : '<span class="text-muted">—</span>';
                const reviews = item.reviews != null
                    ? (parseInt(item.reviews, 10) || 0).toLocaleString()
                    : '<span class="text-muted">—</span>';
                const priceBadge = isLowest
                    ? '<span class="badge bg-success">$' + price.toFixed(2) + ' <i class="fa fa-trophy"></i></span>'
                    : '<strong>$' + price.toFixed(2) + '</strong>';
                const linkBtn = link
                    ? '<a href="' + escLmpAttr(link) + '" target="_blank" rel="noopener" class="btn btn-sm btn-info" title="Open product"><i class="fa fa-external-link"></i></a>'
                    : '<span class="text-muted">—</span>';
                const delBtn = '<button type="button" class="btn btn-sm btn-danger delete-google-lmp-btn" data-id="' +
                    escLmpAttr(item.id) + '" data-sku="' + escLmpAttr(sku) + '" data-price="' + price +
                    '" title="Delete this competitor"><i class="fa fa-trash"></i></button>';

                const priceBadgeHtml = ignored
                    ? '<strong>$' + price.toFixed(2) + '</strong> <span class="badge bg-secondary">Ignored</span>'
                    : priceBadge;
                html += '<tr class="' + (ignored ? 'lmp-ignored-row ' : '') + (isLowest ? 'table-success' : '') + '">' +
                    '<td class="text-center"><strong>' + (index + 1) + '</strong></td>' +
                    '<td><div class="d-flex align-items-center">' + imgHtml + priceBadgeHtml + shipHint + '</div></td>' +
                    '<td style="font-size:11px;" title="' + escLmpAttr(source) + '">' + escLmpAttr(String(source).substring(0, 30)) + '</td>' +
                    '<td style="font-size:11px;">' + escLmpAttr(productId) + '</td>' +
                    '<td style="font-size:11px;" title="' + escLmpAttr(title) + '">' + escLmpAttr(titleShort || '—') + '</td>' +
                    '<td class="text-center">' + rating + '</td>' +
                    '<td class="text-center">' + reviews + '</td>' +
                    '<td class="text-center">' + linkBtn + '</td>' +
                    '<td class="text-center align-middle">' + LmpIgnore.checkbox(item, 'google', sku) + '</td>' +
                    '<td class="text-center">' + delBtn + '</td>' +
                    '</tr>';
            });

            html += '</tbody></table></div>';
            $('#lmpDataList').html(html);
        }
        LmpIgnore.bind({
            marketplace: 'google',
            sku: function() { return (window.currentGoogleLmp && currentGoogleLmp.sku) || ''; },
            onToggled: function(id, ignored) {
                const cache = window.currentGoogleLmp || { sku: '', competitors: [] };
                (cache.competitors || []).forEach(function(c) {
                    if (String(c.id) === String(id)) c.ignored = ignored;
                });
                cache.lowestPrice = LmpIgnore.l1(cache.competitors, 'price');
                renderGoogleLmpList(cache.sku, cache.competitors, cache.lowestPrice);
                updateShopifyB2bLmpRow(cache.sku, cache.competitors, cache.lowestPrice);
            }
        });

        function loadGoogleLmpModal(sku, linkedLmpSkus) {
            $('#lmpSku').text(sku);
            $('#addLmpSku').val(sku);
            $('#addLmpProductId').val('');
            $('#addLmpSource').val('');
            $('#addLmpPrice').val('');
            $('#addLmpShipping').val('');
            $('#addLmpTitle').val('');
            $('#addLmpLink').val('');
            $('#lmpOpenGoogleSearch').attr('href', GOOGLE_SEARCH_URL + '?sku=' + encodeURIComponent(sku));
            $('#lmpModal').data('linked-lmp-skus', Array.isArray(linkedLmpSkus) ? linkedLmpSkus : []);

            const modalEl = document.getElementById('lmpModal');
            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();

            $('#lmpDataList').html(
                '<div class="text-center py-5">' +
                '<div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>' +
                '<p class="mt-2">Loading competitors...</p></div>'
            );

            const ajaxData = { sku: sku };
            const linked = Array.isArray(linkedLmpSkus) ? linkedLmpSkus : [];
            linked.forEach(function(linkedSku, idx) {
                ajaxData['linked_lmp_skus[' + idx + ']'] = linkedSku;
            });

            $.ajax({
                url: GOOGLE_LMP_DATA_URL,
                method: 'GET',
                traditional: true,
                data: ajaxData,
                success: function(response) {
                    if (response.success) {
                        renderGoogleLmpList(sku, response.competitors || [], response.lowest_price);
                        updateShopifyB2bLmpRow(sku, response.competitors || [], response.lowest_price);
                    } else {
                        $('#lmpDataList').html(
                            '<div class="alert alert-warning"><i class="fa fa-info-circle"></i> ' +
                            escLmpAttr(response.error || 'No competitors found. Add one manually above.') +
                            '</div>'
                        );
                    }
                },
                error: function(xhr) {
                    const msg = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message))
                        ? (xhr.responseJSON.error || xhr.responseJSON.message)
                        : 'Failed to load Google LMP data';
                    $('#lmpDataList').html(
                        '<div class="alert alert-danger"><i class="fa fa-exclamation-triangle"></i> ' +
                        escLmpAttr(msg) + '</div>'
                    );
                }
            });
        }

        $(document).on('click', '.view-lmp-competitors', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const sku = $(this).data('sku');
            let linkedSkus = $(this).data('linked-skus') || [];
            if (typeof linkedSkus === 'string') {
                try { linkedSkus = JSON.parse(linkedSkus) || []; } catch (err) { linkedSkus = []; }
            }
            if (sku) loadGoogleLmpModal(String(sku), linkedSkus);
        });

        $('#addGoogleLmpForm').on('reset', function() {
            const sku = ($('#addLmpSku').val() || '').trim();
            setTimeout(function() {
                $('#addLmpSku').val(sku);
            }, 0);
        });

        $('#addGoogleLmpForm').on('submit', function(e) {
            e.preventDefault();

            const sku = ($('#addLmpSku').val() || '').trim();
            const productId = ($('#addLmpProductId').val() || '').trim();
            const source = ($('#addLmpSource').val() || '').trim() || 'manual';
            const price = parseFloat($('#addLmpPrice').val());
            const shipping = parseFloat($('#addLmpShipping').val()) || 0;
            const title = ($('#addLmpTitle').val() || '').trim();
            const link = ($('#addLmpLink').val() || '').trim();

            if (!sku) {
                showToast('SKU is required', 'error');
                return;
            }
            if (!productId) {
                showToast('Product ID is required', 'error');
                return;
            }
            if (!price || price <= 0) {
                showToast('Valid price is required', 'error');
                return;
            }

            const $submitBtn = $(this).find('button[type="submit"]');
            const originalHtml = $submitBtn.html();
            $submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');

            $.ajax({
                url: GOOGLE_LMP_ADD_URL,
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: {
                    sku: sku,
                    product_id: productId,
                    source: source,
                    price: price,
                    shipping: shipping,
                    product_link: link || null,
                    product_title: title || null,
                },
                success: function(response) {
                    $submitBtn.prop('disabled', false).html(originalHtml);
                    if (response.success || response.data) {
                        showToast(response.message || 'Google LMP added successfully', 'success');
                        $('#addLmpProductId').val('');
                        $('#addLmpSource').val('');
                        $('#addLmpPrice').val('');
            $('#addLmpShipping').val('');
                        $('#addLmpTitle').val('');
                        $('#addLmpLink').val('');
                        loadGoogleLmpModal(sku, $('#lmpModal').data('linked-lmp-skus') || []);
                    } else {
                        showToast(response.error || 'Failed to add competitor', 'error');
                    }
                },
                error: function(xhr) {
                    $submitBtn.prop('disabled', false).html(originalHtml);
                    const msg = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message))
                        ? (xhr.responseJSON.error || xhr.responseJSON.message)
                        : 'Failed to add Google LMP';
                    showToast(msg, 'error');
                }
            });
        });

        $(document).on('click', '.delete-google-lmp-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();

            const $btn = $(this);
            const id = $btn.data('id');
            const sku = $btn.data('sku') || $('#lmpSku').text();
            const price = $btn.data('price');

            if (!id) {
                showToast('Invalid competitor ID', 'error');
                return;
            }
            if (!confirm('Delete this Google competitor ($' + (price ? parseFloat(price).toFixed(2) : '') + ')? This cannot be undone.')) {
                return;
            }

            const originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');

            $.ajax({
                url: GOOGLE_LMP_DELETE_URL,
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { id: id },
                success: function(response) {
                    if (response.success) {
                        showToast(response.message || 'Competitor deleted', 'success');
                        loadGoogleLmpModal(sku, $('#lmpModal').data('linked-lmp-skus') || []);
                    } else {
                        $btn.prop('disabled', false).html(originalHtml);
                        showToast(response.error || 'Failed to delete', 'error');
                    }
                },
                error: function(xhr) {
                    $btn.prop('disabled', false).html(originalHtml);
                    const msg = (xhr.responseJSON && xhr.responseJSON.error)
                        ? xhr.responseJSON.error
                        : 'Failed to delete competitor';
                    showToast(msg, 'error');
                }
            });
        });
    });
</script>
@endsection

