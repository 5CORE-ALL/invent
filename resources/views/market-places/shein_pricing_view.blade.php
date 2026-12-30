@extends('layouts.vertical', ['title' => 'Shein Pricing', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .tabulator { border: 1px solid #dee2e6; border-radius: 8px; font-size: 12px; }
        .tabulator .tabulator-header { background: #f8f9fa; border-bottom: 1px solid #dee2e6; }
        .tabulator-col .tabulator-col-sorter { display: none !important; }
        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl; text-orientation: mixed; transform: rotate(180deg);
            white-space: nowrap; height: 78px; display: flex; align-items: center;
            justify-content: center; font-size: 11px; font-weight: 600;
        }
        .tabulator .tabulator-tableholder { scrollbar-width: thin; scrollbar-color: #c1c1c1 transparent; }
        .tabulator .tabulator-tableholder::-webkit-scrollbar { width: 8px; height: 8px; }
        .tabulator .tabulator-tableholder::-webkit-scrollbar-track { background: transparent; }
        .tabulator .tabulator-tableholder::-webkit-scrollbar-thumb { background: #c1c1c1; border-radius: 4px; }
        .tabulator .tabulator-tableholder::-webkit-scrollbar-thumb:hover { background: #a8a8a8; }

        /* ── Parent row – identical to amazon_tabulator_view ── */
        .tabulator-row.ae-parent-row,
        .tabulator-row.ae-parent-row .tabulator-cell {
            background-color: #fffef2 !important;
            font-weight: 700 !important;
            min-height: 48px !important;
        }
        .tabulator-row.ae-parent-row .tabulator-cell {
            min-height: 48px !important; height: 48px !important;
            padding-top: 8px !important; padding-bottom: 8px !important;
            overflow: visible !important; vertical-align: middle !important;
            color: #1e3a5f;
        }
        .tabulator-row.ae-parent-row:hover,
        .tabulator-row.ae-parent-row:hover .tabulator-cell {
            background-color: #93c5fd !important;
        }

        /* Custom pagination label (match ebay-tabulator-view) */
        .tabulator-paginator label {
            margin-right: 5px;
        }
        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0 !important;
        }

        /* Sku Link LMP (mirrors /ebay-tabulator-view) */
        .linked-sku-badge-wrap { display: inline-flex; align-items: center; gap: 2px; }
        .linked-sku-badge-wrap .sku-link-lmp-remove { font-size: 0.55rem; opacity: 0.65; padding: 0; margin-left: 2px; }
        .linked-sku-badge-wrap .sku-link-lmp-remove:hover { opacity: 1; }
        .sku-link-lmp-suggestion-item { cursor: pointer; }
        .sku-link-lmp-suggestion-item .form-check-input { pointer-events: none; }
        .sku-link-lmp-selected-chip {
            display: inline-flex; align-items: center; gap: 4px;
            padding: 2px 8px; border-radius: 999px; background: #f1f5f9;
            border: 1px solid #e2e8f0; font-size: 12px;
        }
        .sku-link-lmp-selected-chip button {
            border: 0; background: transparent; padding: 0; line-height: 1;
            font-size: 14px; color: #64748b;
        }

        /* Toolbar: compact controls, wrap to next row (matches /ebay2-tabulator-view).
           Do NOT use overflow-x — it clips Bootstrap dropdown menus (Columns).
           Keep toolbar z-index ABOVE the table (1) but BELOW .leftside-menu (1000)
           so sidebar open does not paint Search / filters over the menu. */
        .shein-toolbar-row {
            row-gap: 4px;
            position: relative;
            z-index: 2;
        }
        .shein-toolbar-row > .form-select,
        .shein-toolbar-row .form-select.pricing-filter-item,
        .shein-toolbar-row > .form-control,
        .shein-toolbar-row > .btn,
        .shein-toolbar-row > .dropdown > .btn,
        .shein-toolbar-row > .btn-group > .btn {
            padding: 3px 10px;
            font-size: 0.8125rem;
            line-height: 1.3;
            min-height: 30px;
        }
        .shein-toolbar-row .form-select {
            padding-right: 20px;
            background-position: right 5px center;
            width: auto;
            max-width: 100px;
            display: inline-block;
        }
        /* Compact toolbar: fits in two rows */
        .shein-toolbar-row { column-gap: 4px !important; }
        .shein-toolbar-row > .form-select, .shein-toolbar-row .form-select.pricing-filter-item { padding-left: 6px; font-size: 0.78rem; }
        .shein-toolbar-row > input.form-control { width: 120px !important; }
        .shein-toolbar-row > .btn, .shein-toolbar-row > .dropdown > .btn, .shein-toolbar-row > .btn-group > .btn { padding: 3px 7px; }
        /* The open Columns panel must paint above later toolbar siblings that share its z-index. */
        .shein-toolbar-row .dropdown:has(> .dropdown-menu.show),
        .shein-toolbar-row .btn-group:has(> .dropdown-menu.show) { z-index: 10; }
        .shein-toolbar-row .dropdown,
        .shein-toolbar-row .btn-group {
            position: relative;
            z-index: 3;
        }
        .shein-toolbar-row .dropdown-menu {
            font-size: 0.8125rem;
            z-index: 20 !important;
        }
        #shein-pricing-table {
            position: relative;
            z-index: 1;
        }
        .shein-toolbar-row .pricing-filter-item .form-control {
            padding: 3px 8px;
            font-size: 0.8125rem;
            min-height: 30px;
        }
        .shein-toolbar-row .pricing-filter-item .btn {
            padding: 3px 8px;
            min-height: 30px;
        }

        /* Badges above the filter controls (matches /ebay2-tabulator-view) */
        #summary-stats {
            order: -1;
            padding: 0.5rem 0.7rem !important;
            margin-top: 0 !important;
            margin-bottom: 0.5rem !important;
        }

        /* Metric history modal — full width (theme uses --tz-modal-width / --tz-modal-margin) */
        #aeBadgeChartModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #aeBadgeChartModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #aeBadgeChartModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'shein'])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'css', 'lmpIgnoreModal' => '#sheinLmpModal'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'shein'])
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Shein Pricing',
        'sub_title'  => 'Separate pricing page (sales page unchanged — Shein)',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-body py-2 d-flex flex-column">

                    {{-- Filter toolbar (layout / compact UI matches /ebay2-tabulator-view) --}}
                    <div class="d-flex align-items-center flex-wrap gap-2 shein-toolbar-row mb-1">
                        <input type="text" id="pricing-parent-search" class="form-control form-control-sm"
                            placeholder="Search Parent..." style="width: 160px; display: inline-block;">
                        <input type="text" id="pricing-sku-search" class="form-control form-control-sm"
                            placeholder="Search SKU..." style="width: 160px; display: inline-block;">

                        <select id="ae-inv-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">INV</option>
                            <option value="zero">0 INV</option>
                            <option value="more" selected>INV &gt; 0</option>
                        </select>

                        <select id="sold-filter" class="form-select form-select-sm pricing-filter-item" title="Filter by sold (L30) quantity">
                            <option value="all">Sold</option>
                            <option value="sold">Sold &gt; 0</option>
                            <option value="zero">0 Sold</option>
                        </select>

                        <select id="ae-stock-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">Sh Stock</option>
                            <option value="zero">0 Sh Stock</option>
                            <option value="more">Sh Stock &gt; 0</option>
                        </select>

                        <select id="ae-al30-filter" class="form-select form-select-sm pricing-filter-item"
                            title="Excludes 0 inventory items">
                            <option value="all">Sh L30</option>
                            <option value="0">=0</option>
                            <option value="more">>0</option>
                        </select>

                        <select id="pl30-trend-filter" class="form-select form-select-sm pricing-filter-item"
                            title="PSh L30 arrow: Up = PSh L30 &gt; Sh L30, Down = PSh L30 &lt; Sh L30, Equal = same">
                            <option value="all" selected>PSh L30 &#8593;&#8595;</option>
                            <option value="up">&#8593; Up</option>
                            <option value="down">&#8595; Down</option>
                            <option value="equal">&ndash; Equal</option>
                        </select>

                        <select id="ae-nrl-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">Status</option>
                            <option value="REQ" selected>REQ Only</option>
                            <option value="NR">NR Only</option>
                        </select>

                        <select id="ae-gpft-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">GPFT%</option>
                            <option value="negative">Negative</option>
                            <option value="0-10">0-10%</option>
                            <option value="10-20">10-20%</option>
                            <option value="20-30">20-30%</option>
                            <option value="30-40">30-40%</option>
                            <option value="40plus">Above 40%</option>
                        </select>

                        <select id="ae-roi-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">ROI%</option>
                            <option value="lt40">&lt; 40%</option>
                            <option value="40-75">40–75%</option>
                            <option value="75-125">75–125%</option>
                            <option value="gt125">125%+</option>
                        </select>

                        <select id="ae-nroi-filter" class="form-select form-select-sm pricing-filter-item"
                            title="NROI% — same bands as the NROI% colours (Shein has no Ads%, so NROI = GROI)">
                            <option value="all">NROI%</option>
                            <option value="lt-40">&lt; 40%</option>
                            <option value="40-70">40–70%</option>
                            <option value="70-125">70–125%</option>
                            <option value="gte-125">≥ 125%</option>
                        </select>

                        <select id="ae-npft-filter" class="form-select form-select-sm pricing-filter-item"
                            title="NPFT% — same bands as the NPFT% colours (Shein has no Ads%, so NPFT = GPFT)">
                            <option value="all">NPFT%</option>
                            <option value="lte-10">≤ 10%</option>
                            <option value="10-20">10–20%</option>
                            <option value="20-33">20–33%</option>
                            <option value="gte-33">≥ 33%</option>
                        </select>

                        <select id="ae-sprice-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">SPRICE</option>
                            <option value="blank">Blank SPRICE only</option>
                        </select>

                        {{-- DIL Filter (plain select — matches /ebay2-tabulator-view) --}}
                        <select id="ae-dil-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">DIL%</option>
                            <option value="red">Red &lt;25%</option>
                            <option value="green">Green 25-50%</option>
                            <option value="pink">Pink 50%+</option>
                        </select>

                        <select id="ae-row-type-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">All Rows</option>
                            <option value="skus" selected>SKUs</option>
                        </select>

                        <div class="dropdown d-inline-block pricing-filter-item">
                            <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                                id="ae-column-visibility-dropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                                aria-expanded="false" title="Columns">
                                <i class="fa fa-eye"></i>
                            </button>
                            <ul class="dropdown-menu" aria-labelledby="ae-column-visibility-dropdown"
                                id="ae-column-dropdown-menu">
                            </ul>
                        </div>

                        {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view) --}}
                        <div class="btn-group pricing-filter-item">
                            <button type="button" id="ae-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                                <i class="fas fa-percent"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end" id="ae-price-pct-dropdown">
                                <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                                <li><a class="dropdown-item" href="#" id="menu-clear-sprice-btn" title="Clear S PRC of the selected SKUs"><i class="fas fa-eraser text-danger"></i> Clear SPRICE</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                            </ul>
                        </div>

                        <button type="button" id="export-pricing-btn" class="btn btn-sm btn-success pricing-filter-item" title="Export">
                            <i class="fas fa-file-excel"></i>
                        </button>
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'shein', 'amzRuleMode' => 'dec'])
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'shein', 'amzRuleMode' => 'inc'])
                        @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'shein'])
                        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'shein'])
                        @include('partials.mirakl-zero-sold-automation', ['zsPart' => 'button', 'zsChannel' => 'shein'])

                        <button type="button" id="refresh-pricing-table" class="btn btn-sm btn-outline-primary pricing-filter-item" title="Reload table">
                            <i class="fa fa-refresh"></i>
                        </button>
                        <button type="button" id="sync-pricing-api-btn" class="btn btn-sm btn-warning pricing-filter-item" title="Pull price/stock from Shein API">
                            <i class="fas fa-cloud-download-alt"></i> Sync API
                        </button>
                        <button type="button" id="shein-push-price-btn" class="btn btn-sm btn-dark pricing-filter-item"
                            title="Push each selected SKU's Sprice live to Shein">
                            <i class="fas fa-cloud-upload-alt"></i> Push
                        </button>

                        <div class="btn-group align-items-center pricing-filter-item" role="group" aria-label="Parent navigation">
                            <button type="button" id="play-backward" class="btn btn-sm btn-light" title="Previous parent" disabled>
                                <i class="fas fa-step-backward"></i>
                            </button>
                            <button type="button" id="play-auto" class="btn btn-sm btn-primary" title="Start parent navigation">
                                <i class="fas fa-play"></i>
                            </button>
                            <button type="button" id="play-pause" class="btn btn-sm btn-warning" style="display: none;" title="Stop navigation and show all">
                                <i class="fas fa-pause"></i>
                            </button>
                            <button type="button" id="play-forward" class="btn btn-sm btn-light" title="Next parent" disabled>
                                <i class="fas fa-step-forward"></i>
                            </button>
                        </div>
                    </div>

                    {{-- Discount input (shown when Price % is active) --}}
                    <div id="ae-discount-container" class="p-2 bg-light border rounded mb-2" style="display:none;">
                        <div class="d-flex align-items-center gap-2">
                            <span id="ae-selected-skus-count" class="fw-bold text-secondary"></span>
                            <span id="ae-discount-input-label" class="text-muted small d-none"></span>
                            <span id="ae-discount-type-wrap">
                            <select id="ae-discount-type" class="form-select form-select-sm" style="width:120px;">
                                <option value="percentage">Percentage</option>
                                <option value="value">Value ($)</option>
                            </select>
                            </span>
                            <input type="number" id="ae-discount-input" class="form-control form-control-sm"
                                placeholder="Enter %" step="0.01" style="width:110px;">
                            <button id="ae-apply-discount-btn" class="btn btn-primary btn-sm">Apply</button>
                            <button id="ae-clear-sprice-btn" class="btn btn-danger btn-sm">
                                <i class="fas fa-eraser"></i> Clear SPRICE
                            </button>
                        </div>
                    </div>

                    {{-- Summary badges above filters via CSS order (matches /ebay2-tabulator-view: no hover chart) --}}
                    <div id="summary-stats" class="mt-2 p-3 bg-light rounded">
                        <div class="shein-summary-badge-row">
                            <div id="analytics-cards">
                                <x-analytics-card title="L30 · Sales & Profit">
                                    <span class="badge bg-primary fs-6 p-2" id="ae-total-sales-badge" style="font-weight:700;color:#111;" title="Same as /shein-tabulator: Σ (product_price × qty) from API orders">Sales: $0</span>
                                    <span class="badge bg-warning fs-6 p-2" id="ae-total-al30-badge" style="font-weight:700;color:#111;" title="Same as /shein-tabulator Total Quantity">Qty: 0</span>
                                    <span class="badge bg-info fs-6 p-2" id="ae-avg-gpft-badge" style="font-weight:700;color:#111;" title="Same as /shein-tabulator: rounded PFT ÷ rounded sales. PFT = (sales × margin) − COGS − COGS Ship.">GPFT: 0%</span>
                                    <span class="badge bg-secondary fs-6 p-2" id="ae-avg-roi-badge" style="font-weight:700;color:#fff;" title="Same as /shein-tabulator: rounded PFT ÷ rounded COGS. COGS = LP × Qty.">GROI: 0%</span>
                                    <span class="badge bg-success fs-6 p-2 d-none" id="ae-total-pft-badge" style="font-weight:700;color:#111;" aria-hidden="true">PFT: $0</span>
                                </x-analytics-card>
                                <x-analytics-card title="Listing">
                                    <span class="badge bg-info fs-6 p-2" id="ae-total-views-badge" style="font-weight:700;color:#111;" title="Σ Shein API page views (shein_metrics.views). Same total as /all-marketplace-master Shein views.">Views: 0</span>
                                    <span class="badge bg-danger fs-6 p-2" id="ae-avg-cvr-badge" style="font-weight:700;" title="CVR = Σ Sh L30 ÷ Σ Views × 100. Same formula as /all-marketplace-master Shein CVR.">CVR: 0%</span>
                                    @include('partials.analytics-dil-badge', ['dilChannel' => 'shein'])
                                    <span class="badge bg-warning fs-6 p-2 d-none" id="ae-avg-dil-badge" style="font-weight:700;color:#111;" aria-hidden="true">DIL%: 0%</span>
                                </x-analytics-card>
                                <x-analytics-card title="Rows & Sold">
                                    <span class="badge bg-secondary fs-6 p-2" id="ae-total-sku-badge" style="font-weight:700;">SKU: 0</span>
                                    <span class="badge bg-danger fs-6 p-2" id="ae-zero-sold-badge" style="font-weight:700;cursor:pointer;" title="Click to filter 0 sold items">0 Sold: 0</span>
                                    <span class="badge fs-6 p-2" id="ae-more-sold-badge" style="font-weight:700;cursor:pointer;background:#b6e0fe;color:#0f172a;" title="Click to filter sold items">&gt; 0 Sold: 0</span>
                                </x-analytics-card>
                                <x-analytics-card title="Price & LMP Alerts">
                                    <span class="badge fs-6 p-2" id="shein-blue-triangle-badge"
                                        style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                        title="Blue triangle: S PRC ≠ Sp. Price. Click to show only those rows. Click again to clear.">
                                        <i class="fas fa-exclamation-triangle"></i> 0</span>
                                    @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'shein-price-gt-lmp-badge', 'pglChannelKey' => 'shein', 'pglPriceField' => 'special_offer'])
                                    @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'shein-price-lt80-lmp-badge', 'pltChannelKey' => 'shein', 'pltPriceField' => 'special_offer'])
                                    <x-analytics-push-price />
                                </x-analytics-card>
                            </div>
                        </div>
                    </div>

                    <div id="shein-pricing-table"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Badge trend modal — eBay 3 style: wide top-aligned dialog, line chart + stats only --}}
    <div class="modal fade p-0" id="aeBadgeChartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size:13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="aeBadgeChartTitle">Shein — Summary (Daily snapshot)</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2 me-2">
                        <select id="aeBadgeChartRange" class="form-select form-select-sm bg-white"
                            style="width:110px;height:26px;font-size:11px;padding:1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="14">14 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size:10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="aeBadgeLineWrap" style="display:none;height:38vh;flex-direction:row;align-items:stretch;">
                        <div style="flex:1;min-width:0;position:relative;">
                            <canvas id="aeBadgeLineCanvas"></canvas>
                        </div>
                        <div id="aeBadgeStatPanel" style="width:100px;display:flex;flex-direction:column;justify-content:center;
                                gap:8px;padding:6px 8px;border-left:1px solid #e9ecef;background:#f8f9fa;border-radius:0 4px 4px 0;">
                            <div style="text-align:center;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#dc3545;margin-bottom:1px;">Highest</div>
                                <div id="aeBadgeHighest" style="font-size:13px;font-weight:700;color:#dc3545;">–</div>
                            </div>
                            <div style="text-align:center;border-top:1px dashed #adb5bd;border-bottom:1px dashed #adb5bd;padding:4px 0;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6c757d;margin-bottom:1px;">Median</div>
                                <div id="aeBadgeMedian" style="font-size:13px;font-weight:700;color:#6c757d;">–</div>
                            </div>
                            <div style="text-align:center;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#198754;margin-bottom:1px;">Lowest</div>
                                <div id="aeBadgeLowest" style="font-size:13px;font-weight:700;color:#198754;">–</div>
                            </div>
                        </div>
                    </div>
                    <div id="aeBadgeLoading" class="text-center py-3" style="display:none;">
                        <div class="spinner-border spinner-border-sm text-primary"></div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data...</p>
                    </div>
                    <div id="aeBadgeNoData" class="text-center py-3" style="display:none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">No trend data yet. Data is saved each time the page loads.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Links Modal -->
    <div class="modal fade" id="sheinEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="sheinEditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="sheinSellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="sheinBuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="sheinSaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    <!-- LMP Competitors Modal (same as Amz page) -->
    <div class="modal fade" id="sheinLmpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fa fa-shopping-cart"></i> Competitors for SKU: <span id="sheinLmpSku"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Add / Edit Competitor LMP -->
                    <div class="card mb-3 border-success" id="sheinLmpFormCard">
                        <div class="card-header bg-success text-white py-2" id="sheinLmpFormHeader">
                            <strong><i class="fa fa-plus-circle" id="sheinLmpFormHeaderIcon"></i> <span id="sheinLmpFormHeaderText">Add Competitor LMP</span></strong>
                            <span class="float-end small" id="sheinLmpFormHeaderHint">Max 4 per SKU</span>
                        </div>
                        <div class="card-body py-2">
                            <form id="sheinAddLmpForm" class="row g-2 align-items-end">
                                <input type="hidden" id="sheinEditLmpSlot" value="">
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small"><strong>SKU</strong></label>
                                    <input type="text" class="form-control form-control-sm" id="sheinAddLmpSku" readonly>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small"><strong>Price</strong> <span class="text-danger">*</span></label>
                                    <input type="number" class="form-control form-control-sm" id="sheinAddLmpPrice" placeholder="9.99" step="0.01" min="0.01" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label mb-1 small"><strong>Product Link</strong></label>
                                    <input type="url" class="form-control form-control-sm" id="sheinAddLmpLink" placeholder="https://us.shein.com/...">
                                </div>
                                <div class="col-md-3 d-flex gap-1">
                                    <button type="submit" class="btn btn-success btn-sm flex-grow-1" id="sheinAddLmpBtn">
                                        <i class="fa fa-plus"></i> <span id="sheinAddLmpBtnText">Add</span>
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="sheinCancelEditLmpBtn" title="Cancel edit">
                                        <i class="fa fa-times"></i>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div id="sheinLmpDataList"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Sku Link LMP Modal (same as /ebay-tabulator-view; shared sku.link.lmp.* routes) --}}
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
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'shein'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'shein'])
    @include('partials.mirakl-zero-sold-automation', ['zsPart' => 'modal', 'zsChannel' => 'shein'])
@include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'shein', 'amzRuleMode' => 'dec'])
@include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'shein', 'amzRuleMode' => 'inc'])
@endsection

@section('script-bottom')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    <script>
        // S PRC is saved + pushed by the server (shein:sprc-dil-auto-push). The page only shows it.
        window.CH_STD_SERVER_OWNED = true;
        // A clearance SKU is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in both modes.
        window.CH_CLEARANCE_KEEPS_RULES = true;
        // The SNROI% column here is (S PRC x margin - Ship - LP) / LP with no Ads%, so the SNROI Cap judges the same number.
        window.CH_PROMO_ADS_FN = function() { return 0; };
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'shein'])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'script'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'shein'])
        @include('partials.mirakl-zero-sold-automation', ['zsPart' => 'script', 'zsChannel' => 'shein'])
        @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
        @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'shein', 'temuRuleLiveLabel' => 'Sp. Price'])
        let table = null;
        let allTableData = [];
        let summaryDataCache = [];
        // Sales / GPFT / GROI from /shein-tabulator API orders (product_price × qty) — not special_offer
        let salesPageTotals = null;

        // Badge-click filter flags (identical to TikTok pattern)
        let aeZeroSoldActive = false;
        let aeMoreSoldActive = false;
        let blueTriangleFilterActive = false;
        let priceGtLmpFilterActive = false;
        let priceLt80LmpFilterActive = false;

        function sheinEntryIsIgnored(e) {
            if (window.LmpIgnore && typeof LmpIgnore.isIgnored === 'function') {
                return LmpIgnore.isIgnored(e);
            }
            if (!e) return false;
            const v = e.ignored;
            if (v === true || v === 1 || v === '1') return true;
            if (typeof v === 'string') {
                return ['true', 'yes', 'on'].indexOf(v.toLowerCase().trim()) !== -1;
            }
            return false;
        }
        function sheinLmpLowestFromEntries(entries) {
            let min = null;
            let ignoredMin = null;
            (entries || []).forEach(function(e) {
                const p = parseFloat(e && e.price);
                if (!(p > 0)) return;
                if (sheinEntryIsIgnored(e)) {
                    if (ignoredMin === null || p < ignoredMin) ignoredMin = p;
                    return;
                }
                if (min === null || p < min) min = p;
            });
            return { lmp: min, ignored_price: ignoredMin };
        }
        function sheinEffectiveLmp(row) {
            if (!row) return 0;
            if (window.LmpIgnore && typeof LmpIgnore.effectiveLmp === 'function') {
                const n = Number(LmpIgnore.effectiveLmp(row));
                if (isFinite(n) && n > 0) return n;
            }
            const entries = Array.isArray(row.lmp_entries) ? row.lmp_entries : [];
            if (entries.length) {
                const extra = sheinLmpLowestFromEntries(entries);
                return extra.lmp > 0 ? extra.lmp : 0;
            }
            return parseFloat(row.lmp_price || row.lmp || row.LMP) || 0;
        }
        function sheinPctStyle(color) {
            if (window.MetricPctColors && typeof MetricPctColors.styleForCellColor === 'function') {
                return MetricPctColors.styleForCellColor(color);
            }
            if (color === '#ffc107') {
                return 'color:#000;background-color:#ffc107;font-weight:700;padding:1px 5px;border-radius:3px;';
            }
            return 'color:' + color + ';font-weight:600;';
        }
        function sheinRoiColor(v) {
            if (v < 40) return '#a00211';
            if (v < 75) return '#ffc107';
            if (v < 125) return '#28a745';
            return '#d63384';
        }
        function sheinGpftColor(v) {
            return v < 10 ? '#a00211' : v < 15 ? '#ffc107' : v < 20 ? '#3591dc' : v <= 40 ? '#28a745' : '#e83e8c';
        }
        function sheinPctHtml(v, kind) {
            const color = kind === 'gpft' ? sheinGpftColor(v) : sheinRoiColor(v);
            return '<span style="' + sheinPctStyle(color) + '">' + Math.round(v) + '%</span>';
        }
        /** Saved S PRC (what the server holds). Shown even when it equals Sp. Price. */
        function sheinSavedSprice(data) {
            if (!data || data.is_parent) return 0;
            if (typeof chPromoTableSprice === 'function') {
                const saved = Number(chPromoTableSprice(data)) || 0;
                if (saved > 0) return saved;
            }
            const sprice = parseFloat(data.sprice || data.SPRICE) || 0;
            return sprice > 0 ? Math.round(sprice * 100) / 100 : 0;
        }
        function sheinSpriceRule() {
            return (typeof window.spriceActiveRule === 'function') ? window.spriceActiveRule() : 'std';
        }
        /** LMP (lowest non-ignored competitor price) for the caps and the hover. */
        function sheinRowLmp(data) {
            const n = sheinEffectiveLmp(data);
            return n > 0 ? Math.round(n * 100) / 100 : 0;
        }
        /** Shein has no A Price / Amz cap. */
        function sheinAmzPrice() { return 0; }
        /** SGROI at a price with the Shein take-home %, LP and Ship: ((price x margin - LP - Ship) / LP) x 100. null without LP or price. */
        function sheinSgroiAtPrice(data, price) {
            const p = parseFloat(price);
            const lp = (typeof chPromoLp === 'function') ? Number(chPromoLp(data)) : (parseFloat(data && data.lp) || 0);
            if (!(p > 0) || !(lp > 0)) return null;
            const ship = (typeof chPromoShipCost === 'function') ? Number(chPromoShipCost(data)) : (parseFloat(data && data.ship) || 0);
            const margin = (typeof chPromoTakehomeMargin === 'function') ? Number(chPromoTakehomeMargin(data)) : (parseFloat(data && data._margin) || 1);
            return ((p * margin - lp - ship) / lp) * 100;
        }
        /** Sprc Dil price before the LMP cap and the Std Prc maximum: Dil slab (nearest slab outside the table) + CVR overlay (only with views) + Diff points, with Ship. 0 when the rule gives none. */
        function sheinDilRawSprice(data) {
            if (typeof ebayDilGroiMetaForRow !== 'function') return 0;
            const meta = ebayDilGroiMetaForRow(data);
            const n = meta ? Number(meta.rawSprc > 0 ? meta.rawSprc : meta.sprc) : 0;
            return n > 0 ? Math.round(n * 100) / 100 : 0;
        }
        /**
         * LMP cap, same as /amazon-tabulator-view: price at/above LMP and SNROI at LMP >= 20% -> S PRC = LMP x (1 - x%).
         * x = the SKU's Dil band (Sprc Dil modal, LMP cap table) for Sprc Dil; 0 for Std prc vs dil (S PRC = LMP).
         */
        function sheinApplyLmpCap(data, price, reducePct) {
            let out = Math.round((parseFloat(price) || 0) * 100) / 100;
            if (!(out > 0)) return 0;
            const lmp = sheinRowLmp(data);
            if (lmp > 0 && out + 0.0001 >= lmp) {
                const sg = sheinSgroiAtPrice(data, lmp);
                if (sg === null || sg >= 20) {
                    const pct = isFinite(Number(reducePct)) ? Number(reducePct) : 0;
                    out = Math.round(lmp * (1 - pct / 100) * 100) / 100;
                }
            }
            return out;
        }
        /** Sprc Dil switch ON: the Dil price, the LMP cap by Dil band, then Std Prc as the maximum. */
        function sheinCapDilSprice(data, raw) {
            const pct = (typeof window.ebayLmpReducePctForRow === 'function') ? Number(window.ebayLmpReducePctForRow(data)) : 3;
            let out = sheinApplyLmpCap(data, raw, isFinite(pct) ? pct : 3);
            const std = parseFloat(data && data.STANDARD_PRICE) || 0;
            if (std > 0 && out > std + 0.0001) out = Math.round(std * 100) / 100;
            return out;
        }
        /** The rule price of the ON switch, with its caps, worked out live. 0 while the rules load or when the row has none. */
        function sheinLiveRuleSprice(data) {
            if (!data || data.is_parent) return 0;
            try {
                // Both switches OFF: no rule prices anything, the saved S PRC stays as it is.
                if (sheinSpriceRule() === 'none') return 0;
                // Clearance (Inv days clearance = YES): only the Clearance Target NROI% prices it, in either mode. No slab, Diff, LMP or Std rule.
                if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) {
                    return typeof window.ebayClearancePriceForRow === 'function' ? (Number(window.ebayClearancePriceForRow(data)) || 0) : 0;
                }
                if (sheinSpriceRule() === 'dil') {
                    if (window._ebayDilRulesLoaded !== true) return 0;
                    const raw = sheinDilRawSprice(data);
                    return raw > 0 ? sheinCapDilSprice(data, raw) : 0;
                }
                if (window.__chStdSettled !== true) return 0;
                if (typeof window.chStdPriceForRow === 'function') {
                    const std = Number(window.chStdPriceForRow(data)) || 0;
                    if (std > 0) return sheinApplyLmpCap(data, std, 0);
                }
            } catch (e) { /* rules not loaded yet */ }
            return 0;
        }
        window.sheinLiveRuleSprice = sheinLiveRuleSprice;
        /** Live rule price first (so a switch or rule edit repaints at once), else the saved S PRC. */
        function sheinRuleSpriceRaw(data) {
            if (!data || data.is_parent) return 0;
            const live = sheinLiveRuleSprice(data);
            if (live > 0) return live;
            return sheinSavedSprice(data);
        }
        function sheinShownSprice(data) { return sheinRuleSpriceRaw(data); }
        /** Name used across the page and by the shared partials. */
        function sheinVisibleSprice(data) { return sheinShownSprice(data); }
        /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
        function sheinDiffCfgNow() {
            const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
            return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
        }
        /** Std Diff % = (Std Prc - Sp. Price) / Sp. Price x 100, same as /amazon-tabulator-view. null when either is missing. */
        function sheinStdPrcDiffPct(rowData) {
            if (!rowData || rowData.is_parent) return null;
            const std = parseFloat(rowData.STANDARD_PRICE) || 0;
            const price = parseFloat(rowData.special_offer) || 0;
            if (!(std > 0) || !(price > 0)) return null;
            return ((std - price) / price) * 100;
        }
        /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
        function sheinRenderStdPrcDiff(el, rowData) {
            const pct = sheinStdPrcDiffPct(rowData);
            let html = '';
            let bg = '';
            let color = '';
            if (pct !== null) {
                if (pct > sheinDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
        // The Sprc Dil Diff rule reads Std Prc and the Shein Sp. Price from these two columns.
        window.ebayDiffStdPrice = function(d) { return parseFloat(d && d.STANDARD_PRICE) || 0; };
        window.ebayDiffLivePrice = function(d) { return parseFloat(d && d.special_offer) || 0; };
        /** Repaint every S PRC dependent cell from the rule now ON (switch, or a rule edit). No row writes, no scroll jump. */
        function sheinRefreshSpriceCells() {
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
        window.sheinRefreshSpriceCells = sheinRefreshSpriceCells;
        // Switch Sprc Dil <-> Std prc vs dil: repaint at once from the ON rule. The server saves the same S PRC right after the response.
        window.spriceOnRuleSwitched = function() { sheinRefreshSpriceCells(); };
        // A Sprc Dil edit (slab, CVR overlay, Diff, LMP cap) was saved: the cells repaint from the new rule; the server saves it too.
        window.ebayOnDilRulesSaved = function() { sheinRefreshSpriceCells(); };
        // Rules and the clearance list finish loading after the first paint: repaint once so no S PRC stays blank.
        $(document).on('chStd:settled', function() { sheinRefreshSpriceCells(); });
        window.sheinVisibleSprice = sheinVisibleSprice;
        function sheinNormSku(sku) {
            return String(sku || '').replace(/[\u00A0\u202F]/g, ' ').replace(/\s+/g, ' ').trim().toUpperCase();
        }
        function sheinStoredSprice(data) {
            return Math.round((parseFloat(data && (data.sprice || data.SPRICE)) || 0) * 100) / 100;
        }
        function sheinPushablePrice(data) {
            return sheinVisibleSprice(data) || sheinStoredSprice(data) || 0;
        }
        window.sheinPushablePrice = sheinPushablePrice;
        function sheinSpricePushed(data) {
            if (!data || sheinIsParentRow(data)) return false;
            const stored = sheinStoredSprice(data);
            const visible = sheinVisibleSprice(data);
            const live = parseFloat(data.special_offer) || 0;
            if (stored > 0 && live > 0 && Math.round(stored * 100) === Math.round(live * 100)) return true;
            if (visible > 0 && live > 0 && Math.round(visible * 100) === Math.round(live * 100)) return true;
            const st = String(data.SPRICE_STATUS || '').toLowerCase();
            const pv = parseFloat(data.SPRICE_PUSHED_VALUE);
            if ((st === 'pushed' || st === 'applied') && pv > 0) {
                if (stored > 0 && Math.round(pv * 100) === Math.round(stored * 100)) return true;
                if (visible > 0 && Math.round(pv * 100) === Math.round(visible * 100)) return true;
                if (live > 0 && Math.round(pv * 100) === Math.round(live * 100)) return true;
            }
            return false;
        }
        function sheinReformatPushRow(row) {
            if (!row || typeof row.reformat !== 'function') return;
            try { row.reformat(); } catch (e) { /* ignore */ }
        }
        function sheinWalkTableRows(fn) {
            const walk = function(rows) {
                (rows || []).forEach(function(row) {
                    if (!row) return;
                    fn(row);
                    if (typeof row.getTreeChildren === 'function') {
                        try { walk(row.getTreeChildren() || []); } catch (e) { /* ignore */ }
                    }
                });
            };
            try {
                if (table && typeof table.getRows === 'function') walk(table.getRows());
            } catch (e) { /* ignore */ }
        }
        function sheinApplyPushPatchToSku(sku, patch, opts) {
            const want = sheinNormSku(sku);
            if (!want || !patch) return;
            const live = !!(opts && opts.live);
            const price = parseFloat(patch.price != null ? patch.price : patch.SPRICE_PUSHED_VALUE);
            const full = Object.assign({}, patch);
            // Shein reviews a price change: the Sp. Price column keeps the live price until a live read-back (opts.live)
            // brings the new one. A push result alone never moves it.
            if (live && price > 0) {
                full.special_offer = price;
                full.price = price;
            } else {
                delete full.special_offer;
                delete full.price;
            }
            if (full.SPRICE_STATUS === 'pushed' && price > 0) {
                if (full.SPRICE_PUSHED_VALUE == null) full.SPRICE_PUSHED_VALUE = price;
            }
            full._push = String(full.SPRICE_STATUS || 'updated') + ':' + (price > 0 ? price : Date.now());
            const walkData = function(arr) {
                if (!Array.isArray(arr)) return;
                arr.forEach(function(row) {
                    if (!row) return;
                    if (sheinNormSku(row.sku) === want) Object.assign(row, full);
                    if (Array.isArray(row._children)) walkData(row._children);
                });
            };
            walkData(typeof allTableData !== 'undefined' ? allTableData : null);
            sheinWalkTableRows(function(row) {
                const d = (typeof row.getData === 'function') ? (row.getData() || {}) : {};
                if (sheinNormSku(d.sku) !== want) return;
                try {
                    const p = row.update(full);
                    if (p && typeof p.then === 'function') {
                        p.then(function() { sheinReformatPushRow(row); }).catch(function() { sheinReformatPushRow(row); });
                    } else {
                        sheinReformatPushRow(row);
                    }
                } catch (e) {
                    sheinReformatPushRow(row);
                }
            });
            if (window.ParentExpand && typeof ParentExpand.captureDataset === 'function') {
                ParentExpand.captureDataset(allTableData);
            }
            if (typeof updateSummary === 'function') {
                try { updateSummary(); } catch (e) { /* ignore */ }
            }
        }
        window.sheinApplyPushPatchToSku = sheinApplyPushPatchToSku;
        function sheinSpriceMetrics(data, spriceOpt) {
            const sprice = spriceOpt != null ? Number(spriceOpt) : sheinVisibleSprice(data);
            if (!(sprice > 0)) return { sgpft: 0, sroi: 0 };
            const zeroSold = typeof chPromoIsZeroSoldRow === 'function' && chPromoIsZeroSoldRow(data);
            const margin = zeroSold && typeof chPromoZeroSoldTakehomeMargin === 'function'
                ? chPromoZeroSoldTakehomeMargin(data)
                : ((typeof chPromoTakehomeMargin === 'function')
                    ? chPromoTakehomeMargin(data)
                    : (parseFloat(data && data._margin) || 1));
            const lp = (typeof chPromoLp === 'function')
                ? chPromoLp(data)
                : (parseFloat(data && data.lp) || 0);
            const ship = (typeof chPromoShipCost === 'function')
                ? chPromoShipCost(data)
                : (parseFloat(data && data.ship) || 0);
            const sgpft = Math.round(((sprice * margin - ship - lp) / sprice) * 100);
            const sroi = lp > 0 ? Math.round(((sprice * margin - lp - ship) / lp) * 100) : 0;
            return { sgpft: sgpft, sroi: sroi };
        }
        function sheinPrepareSpriceToSave(data, sprice) {
            let shown = Number(sprice) || 0;
            if (!(shown > 0)) shown = sheinVisibleSprice(data) || parseFloat(data && data.special_offer) || 0;
            if (shown > 0 && typeof chPromoCapSpriceToLmp === 'function') {
                const capped = Number(chPromoCapSpriceToLmp(data, shown));
                if (capped > 0) shown = Math.round(capped * 100) / 100;
            } else if (shown > 0 && window.SpriceLmpCap) {
                const cap = SpriceLmpCap.apply(data, shown, sheinEffectiveLmp);
                if (cap && cap.shown > 0) shown = Math.round(cap.shown * 100) / 100;
            } else if (shown > 0) {
                shown = Math.round(shown * 100) / 100;
            }
            const m = sheinSpriceMetrics(data, shown);
            return { sprice: shown, sgpft: m.sgpft, sroi: m.sroi };
        }
        function sheinPersistVisibleSprices() {
            if (typeof chPromoOverwriteStoredSpriceFromRules === 'function') {
                chPromoOverwriteStoredSpriceFromRules({ silent: true, skip_push: true });
            }
            if (!table || typeof table.getRows !== 'function') return;
            const updates = [];
            table.getRows().forEach(function(row) {
                const d = row.getData() || {};
                if (d.is_parent || !d.sku) return;
                const shown = sheinVisibleSprice(d);
                if (!(shown > 0)) return;
                const stored = Math.round((parseFloat(d.sprice || d.SPRICE) || 0) * 100) / 100;
                if (stored === shown) return;
                const m = sheinSpriceMetrics(d, shown);
                if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                row.update({ sprice: shown, sgpft: m.sgpft, sroi: m.sroi });
                updates.push({ sku: d.sku, sprice: shown });
            });
            if (updates.length) saveSpriceUpdates(updates, { clearFirst: false });
        }
        function sheinRowSpriceForAlert(data) {
            return sheinVisibleSprice(data);
        }
        function sheinHasBlueTriangle(data) {
            if (!data || data.is_parent) return false;
            // Not on Shein (no skuCode): nothing to push, so it is Missing, never blue.
            if (data.is_missing_shein === true || String(data.missing || '').toUpperCase() === 'M') return false;
            const inv = parseFloat(data.INV != null && data.INV !== '' ? data.INV : data.inv);
            if (!(inv > 0)) return false;
            const sprice = sheinRowSpriceForAlert(data);
            const price = parseFloat(data.special_offer) || 0;
            if (!(sprice > 0) || !(price > 0) || Math.round(sprice * 100) === Math.round(price * 100)) return false;
            const lmp = sheinEffectiveLmp(data);
            if (lmp > 0 && sprice + 0.0001 >= lmp) return false;
            return true;
        }
        window.sheinHasBlueTriangle = sheinHasBlueTriangle;
        function syncSheinTriangleBadgeState() {
            $('#shein-blue-triangle-badge').css({
                outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: blueTriangleFilterActive ? '2px' : ''
            });
        }

        function aeApplyBadgeFilterFromUrl() {
            const badge = (new URLSearchParams(window.location.search).get('badge') || '').toLowerCase();
            if (!badge || !table) return;
            aeZeroSoldActive = aeMoreSoldActive = false;
            if (badge === 'zero_sold') aeZeroSoldActive = true;
            else if (badge === 'more_sold') aeMoreSoldActive = true;
            else return;
            applyFilters();
        }

        // Price Mode (mirrors TikTok exactly)
        let decreaseModeActive = false;
        let increaseModeActive = false;
        let targetSnroiModeActive = false; // Prc Mode: S PRC set so SNROI% = typed target
        let targetSgroiModeActive = false; // Prc Mode: S PRC set so SGROI% = typed target
        let selectedSkus = new Set();
        window.AnalyticsPricePush?.useGrid(selectedSkus, d => sheinVisibleSprice(d));

        function roundToRetailPrice(price) {
            if (price < 20.99) {
                return +price.toFixed(2);
            }
            return Math.ceil(price) - 0.01;
        }

        /** When clamped SPRICE is under $20, use cents only; at $20+ apply .99 retail rounding. */
        function finalizeSprice(price) {
            const clamped = Math.max(0.99, parseFloat(price) || 0);
            if (clamped < 20) {
                return Math.round(clamped * 100) / 100;
            }
            return roundToRetailPrice(clamped);
        }

        function syncAeDiscountInputUi() {
            const $input = $('#ae-discount-input');
            if (targetSnroiModeActive || targetSgroiModeActive) {
                $('#ae-discount-type-wrap').hide();
                $('#ae-discount-input-label').text('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):').removeClass('d-none');
                $input.attr('placeholder', 'e.g. 25 (can be negative)').attr('step', '0.01').removeAttr('min').removeAttr('max');
                $('#ae-apply-discount-btn').text('Apply Target');
            } else {
                $('#ae-discount-type-wrap').show();
                $('#ae-discount-input-label').addClass('d-none');
                $input.attr('placeholder', $('#ae-discount-type').val() === 'percentage' ? 'Enter %' : 'Enter $');
                $('#ae-apply-discount-btn').text('Apply');
            }
        }

        // Prc Mode dropdown button look (same as /amazon-tabulator-view)
        function aePrcModeBtnUi($btn) {
            $btn.removeClass('btn-primary btn-secondary btn-danger btn-warning btn-success btn-info btn-outline-primary btn-outline-secondary btn-outline-danger');
            if (decreaseModeActive) {
                $btn.addClass('btn-warning').html('<i class="fas fa-minus-circle"></i> Decrease');
            } else if (increaseModeActive) {
                $btn.addClass('btn-success').html('<i class="fas fa-plus-circle"></i> Increase');
            } else if (targetSnroiModeActive || targetSgroiModeActive) {
                $btn.addClass('btn-info').html('<i class="fas fa-bullseye"></i> Target ' + (targetSnroiModeActive ? 'SNROI%' : 'SGROI%'));
            } else {
                $btn.addClass('btn-primary').html('<i class="fas fa-percent"></i>');
            }
        }

        function syncPriceModeUi() {
            // Select column stays visible at all times (ebay-tabulator-view pattern);
            // we only toggle the Prc Mode button label / selection state here.
            aePrcModeBtnUi($('#ae-price-mode-btn'));
            syncAeDiscountInputUi();
            if (!(decreaseModeActive || increaseModeActive || targetSnroiModeActive || targetSgroiModeActive)) {
                selectedSkus.clear();
            }
            updateSelectedCount();
        }

        function updateSelectedCount() {
            window.AnalyticsPricePush?.setSelection(selectedSkus);
            const cnt = selectedSkus.size;
            $('#ae-selected-skus-count').text(`${cnt} SKU${cnt !== 1 ? 's' : ''} selected`);
            $('#ae-discount-container').toggle(cnt > 0 && (decreaseModeActive || increaseModeActive || targetSnroiModeActive || targetSgroiModeActive));
        }

        function saveSpriceUpdates(updates, opts) {
            opts = opts || {};
            updates = (updates || []).map(function(u) {
                const next = Object.assign({}, u);
                if (!(Number(next.sprice) > 0) || !next.sku || !table) return next;
                let row = null;
                try {
                    const rows = table.searchRows('sku', '=', next.sku);
                    if (rows && rows.length) row = rows[0];
                } catch (e) { /* ignore */ }
                const d = row && row.getData ? (row.getData() || {}) : {};
                const prepared = sheinPrepareSpriceToSave(d, next.sprice);
                next.sprice = prepared.sprice;
                if (row && prepared.sprice > 0) {
                    if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                    row.update({ sprice: prepared.sprice, sgpft: prepared.sgpft, sroi: prepared.sroi });
                }
                return next;
            }).filter(function(u) {
                return u && u.sku && Number(u.sprice) > 0;
            });
            if (!updates.length) return;
            if (typeof chPromoBatchClearThenSave === 'function' && opts.clearFirst !== false) {
                chPromoBatchClearThenSave(updates, function(next) {
                    saveSpriceUpdates(next, Object.assign({}, opts, { clearFirst: false }));
                }, {
                    paint: true,
                    wipeFn: function(zeros) {
                        return $.ajax({
                            url: '{{ route("shein.pricing.save.sprice") }}',
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                            data: { updates: zeros }
                        });
                    }
                });
                return;
            }
            $.ajax({
                url: '{{ route("shein.pricing.save.sprice") }}',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { updates: updates },
                success: function(res) {
                    if (res.success) console.log('AE SPRICE saved:', res.updated);
                },
                error: function(xhr) {
                    console.error('AE SPRICE save error:', xhr.responseJSON);
                }
            });
        }

        // Decrease / Increase Rule (generic partial): Price base = Sp. Price (special_offer, else original_price) like the Prc Mode Apply;
        // S PRC saved with the page's own endpoint (shein.pricing.save.sprice) as a one-element batch. No push (the Push button is untouched).
        // Shein has no CVR / CVR trend data on this page, so those rule columns show as n/a.
        const chRuleAdapter = {
            table: () => table,
            sku: d => d && d.sku,
            isParent: d => sheinIsParentRow(d),
            inv: d => sheinInvQty(d),
            price: d => parseFloat(d && d.special_offer) || parseFloat(d && d.original_price) || 0,
            // Dil column: OV L30 / INV
            l30: d => parseFloat(d && d.ov_l30) || 0,
            // NPFT% = GPFT% and NROI% = GROI% (Shein has no Ads%; same as the NPFT% / NROI% filters)
            npft: d => parseFloat(d && d.gpft) || 0,
            nroi: d => parseFloat(d && d.groi) || 0,
            // Sh L30 column
            sold: d => parseFloat(d && d.al30) || 0,
            // Same price prep as Apply (LMP cap), same row patch, then the same POST saveSpriceUpdates sends.
            save: (sku, price, row) => {
                const d = (row && row.getData) ? (row.getData() || {}) : {};
                const prev = { sprice: d.sprice, SPRICE: d.SPRICE, sgpft: d.sgpft, sroi: d.sroi, has_custom_sprice: d.has_custom_sprice };
                const prepared = sheinPrepareSpriceToSave(d, price);
                if (!(prepared.sprice > 0)) return Promise.reject(new Error('no valid S PRC'));
                if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                row.update({ sprice: prepared.sprice, sgpft: prepared.sgpft, sroi: prepared.sroi });
                return $.ajax({
                    url: '{{ route("shein.pricing.save.sprice") }}',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: { updates: [{ sku: sku, sprice: prepared.sprice }] }
                }).then(function (res) {
                    if (!res || !res.success || !(parseInt(res.updated, 10) > 0)) {
                        return $.Deferred().reject(new Error((res && (res.error || res.message)) || 'server did not update the S PRC'));
                    }
                    return $.extend({}, res, { chRuleSprice: prepared.sprice, chRuleSgpft: prepared.sgpft, chRuleSroi: prepared.sroi });
                }).then(null, function (err) {
                    try { row.update(prev); row.reformat(); } catch (e) { /* ignore */ }
                    return $.Deferred().reject(err);
                });
            },
            // The row was already patched in save() (same as Apply); just repaint it.
            applySaved: (row) => { try { row.reformat(); } catch (e) { /* ignore */ } },
            // sheinLinksNotify(message, type): success / warning / error
            toast: (type, message) => sheinLinksNotify(message, type)
        };
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'shein', 'amzRuleMode' => 'dec'])
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'shein', 'amzRuleMode' => 'inc'])

        /**
         * Prc Mode target: exact S PRC (to the cent, no .99 / retail rounding) that makes SGROI% (= SNROI%, Shein has no Ads%) equal the target.
         * Same margin / LP / Ship as sheinSpriceMetrics (the SGROI / SNROI columns):
         *   SGROI% = (S x margin - Ship - LP) / LP x 100  =>  S = (LP x (1 + T/100) + Ship) / margin
         * Returns 0 when LP <= 0 or margin <= 0 (row is skipped).
         */
        function sheinPriceForTargetRoi(data, targetPct) {
            const t = parseFloat(targetPct);
            if (!isFinite(t) || !data) return 0;
            const zeroSold = typeof chPromoIsZeroSoldRow === 'function' && chPromoIsZeroSoldRow(data);
            const margin = Number(zeroSold && typeof chPromoZeroSoldTakehomeMargin === 'function'
                ? chPromoZeroSoldTakehomeMargin(data)
                : ((typeof chPromoTakehomeMargin === 'function')
                    ? chPromoTakehomeMargin(data)
                    : (parseFloat(data._margin) || 1)));
            const lp = Number((typeof chPromoLp === 'function') ? chPromoLp(data) : (parseFloat(data.lp) || 0)) || 0;
            const ship = Number((typeof chPromoShipCost === 'function') ? chPromoShipCost(data) : (parseFloat(data.ship) || 0)) || 0;
            if (!(lp > 0) || !(margin > 0)) return 0;
            const price = (lp * (1 + t / 100) + ship) / margin;
            return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
        }

        function applyAeDiscount() {
            const discountType = $('#ae-discount-type').val();
            const discountVal  = parseFloat($('#ae-discount-input').val());
            const isTargetMode = targetSnroiModeActive || targetSgroiModeActive;
            if (selectedSkus.size === 0) return;
            if (!decreaseModeActive && !increaseModeActive && !isTargetMode) return;
            if (isTargetMode) {
                // Negative targets are allowed; just require a finite number.
                if (!isFinite(discountVal)) {
                    sheinLinksNotify('Please enter the target % (e.g. 25, can be negative)', 'error');
                    return;
                }
            } else if (isNaN(discountVal) || discountVal === 0) {
                return;
            }

            let updatedCount = 0;
            let skippedCount = 0;
            const updates = [];

            selectedSkus.forEach(sku => {
                const rows = table.searchRows('sku', '=', sku);
                if (!rows.length) return;
                const row     = rows[0];
                const rowData = row.getData();
                // Base on Sp. Price (special_offer) first — same as GPFT/calc_price on server.
                // Using original_price first made "decrease" raise SPRICE when original ≫ listing.
                if (isTargetMode) {
                    if (rowData.is_parent) return;
                    // Exact price (2 decimals, no .99 / retail rounding) so SGROI% / SNROI% equals the target
                    const exact = sheinPriceForTargetRoi(rowData, discountVal);
                    if (!(exact > 0)) { skippedCount++; return; }
                    const preparedT = sheinPrepareSpriceToSave(rowData, exact);
                    if (!(preparedT.sprice > 0)) { skippedCount++; return; }
                    row.update({ sprice: preparedT.sprice, sgpft: preparedT.sgpft, sroi: preparedT.sroi });
                    updates.push({ sku: sku, sprice: preparedT.sprice });
                    updatedCount++;
                    return;
                }
                const currentPrice = parseFloat(rowData.special_offer) || parseFloat(rowData.original_price) || 0;
                if (currentPrice <= 0) return;

                let newSprice;
                if (discountType === 'percentage') {
                    newSprice = increaseModeActive
                        ? currentPrice * (1 + discountVal / 100)
                        : currentPrice * (1 - discountVal / 100);
                } else {
                    newSprice = increaseModeActive
                        ? currentPrice + discountVal
                        : currentPrice - discountVal;
                }
                newSprice = finalizeSprice(newSprice);
                const prepared = sheinPrepareSpriceToSave(rowData, newSprice);
                if (!(prepared.sprice > 0)) return;

                row.update({ sprice: prepared.sprice, sgpft: prepared.sgpft, sroi: prepared.sroi });
                updates.push({ sku: sku, sprice: prepared.sprice });
                updatedCount++;
            });

            if (updates.length) saveSpriceUpdates(updates);
            if (isTargetMode) {
                let msg = `Target ${targetSnroiModeActive ? 'SNROI' : 'SGROI'} ${discountVal}% applied to ${updatedCount} SKU(s)`;
                if (skippedCount > 0) msg += ` (${skippedCount} skipped: LP ≤ 0 or margin ≤ 0)`;
                sheinLinksNotify(msg, updatedCount > 0 ? 'success' : 'error');
            }
            $('#ae-discount-input').val('');
        }

        function clearSpriceForSelected() {
            if (!selectedSkus.size) return;
            if (!confirm(`Reset Sprice from rules for ${selectedSkus.size} SKU(s)?`)) return;
            table.getRows().forEach(row => {
                const d = row.getData();
                if (d.is_parent || !selectedSkus.has(d.sku)) return;
                if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
            });
            sheinPersistVisibleSprices();
        }

        /** Std Prc vs channel price: reduce / hold / increase → red / yellow / green. */
        function sheinStdPrcChangeDotMeta(stdPrc, comparePrice) {
            const sp = parseFloat(stdPrc);
            const ap = parseFloat(comparePrice);
            if (!isFinite(sp) || sp <= 0 || !isFinite(ap) || ap <= 0) return null;
            const sp2 = sp.toFixed(2);
            const ap2 = ap.toFixed(2);
            if (parseFloat(sp2) < parseFloat(ap2)) {
                return { kind: 'reduce', color: '#dc3545', title: 'Reduce vs channel price' };
            }
            if (parseFloat(sp2) > parseFloat(ap2)) {
                return { kind: 'increase', color: '#28a745', title: 'Increase vs channel price' };
            }
            return null;
        }

        function sheinStdPrcChangeDotHtml(stdPrc, comparePrice) {
            const meta = sheinStdPrcChangeDotMeta(stdPrc, comparePrice);
            if (!meta) return '';
            return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
                'background:' + meta.color + ';flex-shrink:0;" title="' + meta.title + ' — Std Prc (shared with Amazon)"></span>';
        }

        function applySheinStandardPriceToLinkedRows(sku, std, appliedSkus) {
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
                if (!d || d.is_parent) return;
                const rowSku = String(d.sku || d['(Child) sku'] || d.SKU || '').trim();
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
            applySheinStandardPriceToLinkedRows(sku, saved, detail.applied_skus);
        });

        function money(value) {
            return `$${(parseFloat(value) || 0).toFixed(2)}`;
        }

        /** INV vs Shein stock = Map if diff ≤ 3 OR ≤ 3% of INV (same as amazon_tabulator_view). */
        function sheinInvWithinMapTolerance(inv, sheinStock) {
            const invNum = parseFloat(inv) || 0;
            const shNum = parseFloat(sheinStock) || 0;
            if (invNum <= 0) return true;
            const diff = Math.abs(invNum - shNum);
            if (diff <= 3 + 1e-9) return true;
            return diff <= invNum * 0.03 + 1e-9;
        }

        /** NR/REQ status — prefer editable nr_req (shein_listing_statuses), fall back to meta NR. Same source eBay uses. */
        function sheinNrReq(row) {
            return ((row && (row.nr_req || row.NR)) || '').toString().trim().toUpperCase();
        }

        /**
         * Missing L — same logic as eBay isEbayMissingL:
         * not listed (no Shein price / special offer), NR/REQ === 'REQ', INV > 0, not a parent row.
         */
        function sheinRowIsMissingL(row) {
            if (!row || row.is_parent) return false;
            const inv = parseFloat(row.inv) || 0;
            const nr = sheinNrReq(row);
            const isMissingShein = !!row.is_missing_shein || (String(row.missing || '').trim().toUpperCase() === 'M');
            const price = parseFloat(row.special_offer) || 0;
            return inv > 0 && nr === 'REQ' && (isMissingShein || price <= 0);
        }

        /** MAP / N MP helpers — same structure as /ebay2-tabulator-view (both sides need stock). */
        function sheinRowIsListedForMap(row) {
            if (!row || row.is_parent) return false;
            const inv = parseFloat(row.inv) || 0;
            if (inv <= 0) return false;
            if (sheinNrReq(row) !== 'REQ') return false;
            if (row.is_missing_shein || (parseFloat(row.special_offer) || 0) <= 0) return false;
            return (parseFloat(row.shein_stock) || 0) > 0;
        }
        function sheinRowIsMap(row) {
            if (!sheinRowIsListedForMap(row)) return false;
            return sheinInvWithinMapTolerance(row.inv, row.shein_stock);
        }
        function sheinRowIsNMap(row) {
            if (!sheinRowIsListedForMap(row)) return false;
            return !sheinInvWithinMapTolerance(row.inv, row.shein_stock);
        }

        // ── applyFilters (mirrors TikTok applyFilters) ────────────────
        // Play / Pause parent navigation state
        let shPlayUniqueParents = [];
        let isShPlayActive = false;
        let currentShPlayParentIndex = -1;
        function sheinIsParentRow(d) {
            if (!d) return false;
            if (typeof d.getData === 'function') {
                try { d = d.getData() || {}; } catch (e) { /* use original */ }
            }
            if (!d) return false;
            if (d.is_parent === true || d.is_parent === 1 || d.is_parent === '1' || d.is_parent === 'true') return true;
            if (d.is_parent_summary === true || d.is_parent_row === true) return true;
            const sku = String(d.sku || d.SKU || d['(Child) sku'] || '').trim().toUpperCase();
            return /^PARENT\b/.test(sku);
        }

        function sheinCurrentRowType() {
            return $('#ae-row-type-filter').val() || 'skus';
        }

        /** Shopify INV. Untracked / negative (-1) counts as 0 so INV > 0 hides it. */
        function sheinInvQty(d) {
            if (!d) return 0;
            if (typeof d.getData === 'function') {
                try { d = d.getData() || {}; } catch (e) { /* use original */ }
            }
            if (!d) return 0;
            const raw = (d.inv != null && d.inv !== '') ? d.inv
                : (d.INV != null && d.INV !== '' ? d.INV : d.inventory);
            const n = parseFloat(raw);
            if (!isFinite(n) || n <= 0) return 0;
            return n;
        }

        function sheinRowMatchesFilters(d) {
            if (!d) return false;
            if (typeof d.getData === 'function') {
                try { d = d.getData() || {}; } catch (e) { /* use original */ }
            }
            if (!d) return false;

            const skuSearch  = ($('#pricing-sku-search').val() || '').toLowerCase().trim();
            const parentSearch = ($('#pricing-parent-search').val() || '').toLowerCase().trim();
            const rowType    = sheinCurrentRowType();
            const invFilter  = $('#ae-inv-filter').val() || 'more';
            const stockFilter= $('#ae-stock-filter').val();
            const gpftFilter = $('#ae-gpft-filter').val();
            const roiFilter  = $('#ae-roi-filter').val();
            const al30Filter = $('#ae-al30-filter').val();
            const pl30TrendFilter = $('#pl30-trend-filter').val();
            const nrlFilter  = $('#ae-nrl-filter').val() || 'all';
            const spriceFilter = $('#ae-sprice-filter').val() || 'all';
            const dilColor   = $('#ae-dil-filter').val() || 'all';
            const isParent   = sheinIsParentRow(d);
            const invQty     = sheinInvQty(d);

            if (isShPlayActive && shPlayUniqueParents.length > 0 && currentShPlayParentIndex >= 0) {
                const currentKey = shPlayUniqueParents[currentShPlayParentIndex];
                if (currentKey) {
                    const p = normalizeShParentKey(d.parent);
                    if (!(p === currentKey || p === ('PARENT ' + currentKey))) return false;
                }
            }

            if (skuSearch && !(String(d.sku || '').toLowerCase().includes(skuSearch))) return false;
            if (parentSearch && !String(d.parent || '').toLowerCase().includes(parentSearch)) return false;

            if (rowType === 'parents' && !isParent) return false;
            if (rowType === 'skus' && isParent) return false;

            if (invFilter === 'zero' && invQty !== 0) return false;
            if (invFilter === 'more' && !(invQty > 0)) return false;

            if (stockFilter === 'zero' || stockFilter === 'more') {
                if (isParent) {
                    if (rowType === 'skus') return false;
                } else {
                    const stock = parseInt(d.shein_stock, 10) || 0;
                    if (stockFilter === 'zero' && stock !== 0) return false;
                    if (stockFilter === 'more' && !(stock > 0)) return false;
                }
            }

            if (nrlFilter === 'REQ' || nrlFilter === 'NR') {
                if (isParent) {
                    if (rowType === 'skus') return false;
                } else if (sheinNrReq(d) !== nrlFilter) {
                    return false;
                }
            }

            if (gpftFilter && gpftFilter !== 'all') {
                const gpft = parseFloat(d.gpft) || 0;
                if (gpftFilter === 'negative' && !(gpft < 0)) return false;
                if (gpftFilter === '0-10' && !(gpft >= 0 && gpft < 10)) return false;
                if (gpftFilter === '10-20' && !(gpft >= 10 && gpft < 20)) return false;
                if (gpftFilter === '20-30' && !(gpft >= 20 && gpft < 30)) return false;
                if (gpftFilter === '30-40' && !(gpft >= 30 && gpft < 40)) return false;
                if (gpftFilter === '40plus' && !(gpft >= 40)) return false;
            }

            if (roiFilter && roiFilter !== 'all') {
                if (isParent) {
                    if (rowType === 'skus') return false;
                } else {
                    const roi = parseFloat(d.groi) || 0;
                    if (roiFilter === 'lt40' && !(roi < 40)) return false;
                    if (roiFilter === '40-75' && !(roi >= 40 && roi < 75)) return false;
                    if (roiFilter === '75-125' && !(roi >= 75 && roi < 125)) return false;
                    if (roiFilter === 'gt125' && !(roi >= 125)) return false;
                }
            }

            const nroiBand = $('#ae-nroi-filter').val() || 'all';
            if (nroiBand !== 'all') {
                if (isParent) {
                    if (rowType === 'skus') return false;
                } else {
                    // Shein has no Ads%: NROI = GROI (the GROI% column)
                    const n = parseFloat(d.groi) || 0;
                    if (nroiBand === 'lt-40' && !(n < 40)) return false;
                    if (nroiBand === '40-70' && !(n >= 40 && n < 70)) return false;
                    if (nroiBand === '70-125' && !(n >= 70 && n < 125)) return false;
                    if (nroiBand === 'gte-125' && !(n >= 125)) return false;
                }
            }
            const npftBand = $('#ae-npft-filter').val() || 'all';
            if (npftBand !== 'all') {
                if (isParent) {
                    if (rowType === 'skus') return false;
                } else {
                    // Shein has no Ads%: NPFT = GPFT (the GPFT% column)
                    const n = parseFloat(d.gpft) || 0;
                    if (npftBand === 'lte-10' && !(n <= 10)) return false;
                    if (npftBand === '10-20' && !(n > 10 && n < 20)) return false;
                    if (npftBand === '20-33' && !(n >= 20 && n < 33)) return false;
                    if (npftBand === 'gte-33' && !(n >= 33)) return false;
                }
            }

            if (pl30TrendFilter && pl30TrendFilter !== 'all' && !isParent) {
                const p = Math.round(((parseFloat(d['Sh L7']) || 0) / 7) * 30);
                const l30 = Math.round(parseFloat(d.al30) || 0);
                if (pl30TrendFilter === 'up' && !(p > l30)) return false;
                if (pl30TrendFilter === 'down' && !(p < l30)) return false;
                if (pl30TrendFilter === 'equal' && !(p === l30)) return false;
            }

            if (al30Filter && al30Filter !== 'all') {
                if (isParent) {
                    if (rowType === 'skus') return false;
                } else if (!(invQty > 0)) {
                    return false;
                } else {
                    const al30 = parseFloat(d.al30) || 0;
                    if (al30Filter === '0' && al30 !== 0) return false;
                    if (al30Filter === 'more' && !(al30 > 0)) return false;
                }
            }

            if (spriceFilter === 'blank') {
                if (isParent) {
                    if (rowType === 'skus') return false;
                } else if (sheinVisibleSprice(d) > 0) {
                    return false;
                }
            }

            if (dilColor && dilColor !== 'all') {
                if (isParent) {
                    if (rowType === 'skus') return false;
                } else {
                    const ovL30 = parseFloat(d.ov_l30) || 0;
                    const dil = invQty === 0 ? 0 : (ovL30 / invQty) * 100;
                    if (dilColor === 'red' && !(dil < 25)) return false;
                    if (dilColor === 'green' && !(dil >= 25 && dil < 50)) return false;
                    if (dilColor === 'pink' && !(dil >= 50)) return false;
                }
            }

            if (aeZeroSoldActive && (parseFloat(d.al30) || 0) !== 0) return false;
            if (aeMoreSoldActive && !((parseFloat(d.al30) || 0) > 0)) return false;
            if (blueTriangleFilterActive && !sheinHasBlueTriangle(d)) return false;
            if (priceGtLmpFilterActive && window.PriceGtLmpBadge && !PriceGtLmpBadge.hasRedTriangle(d, 'special_offer', sheinEffectiveLmp)) return false;
            if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge && !PriceLt80LmpBadge.hasPurpleTriangle(d, 'special_offer')) return false;

            return true;
        }

        let sheinApplyingFilters = false;
        let sheinOwnDataLoad = false;

        function sheinMarkParentFlags(rows) {
            (Array.isArray(rows) ? rows : []).forEach(function(r) {
                if (!r || typeof r !== 'object') return;
                if (sheinIsParentRow(r)) r.is_parent = true;
            });
            return rows;
        }

        function normalizeShParentKey(val) {
            if (val == null || val === '') return '';
            return String(val).trim().replace(/\s+/g, ' ').replace(/^PARENT\s+/i, '');
        }
        function buildShUniqueParents() {
            const allRows = (allTableData && allTableData.length)
                ? allTableData
                : (table ? (table.getData('all') || []) : []);
            const seen = {};
            const list = [];
            allRows.forEach(function(r) {
                const p = normalizeShParentKey(r.parent);
                if (p && !seen[p]) { seen[p] = true; list.push(p); }
            });
            list.sort(function(a, b) { return String(a).localeCompare(String(b)); });
            return list;
        }
        function updateShPlayButtonStates() {
            $('#play-backward').prop('disabled', !isShPlayActive || currentShPlayParentIndex <= 0);
            $('#play-forward').prop('disabled', !isShPlayActive || currentShPlayParentIndex >= shPlayUniqueParents.length - 1);
        }
        function startShPlay() {
            shPlayUniqueParents = buildShUniqueParents();
            if (shPlayUniqueParents.length === 0) return;
            isShPlayActive = true;
            currentShPlayParentIndex = 0;
            $('#play-auto').hide();
            $('#play-pause').show();
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updateShPlayButtonStates();
        }
        function stopShPlay() {
            isShPlayActive = false;
            currentShPlayParentIndex = -1;
            $('#play-pause').hide();
            $('#play-auto').show();
            applyFilters();
            updateShPlayButtonStates();
        }
        function nextShParent() {
            if (!isShPlayActive || currentShPlayParentIndex >= shPlayUniqueParents.length - 1) return;
            currentShPlayParentIndex++;
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updateShPlayButtonStates();
        }
        function previousShParent() {
            if (!isShPlayActive || currentShPlayParentIndex <= 0) return;
            currentShPlayParentIndex--;
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updateShPlayButtonStates();
        }
        $('#play-auto').on('click', startShPlay);
        $('#play-pause').on('click', stopShPlay);
        $('#play-forward').on('click', nextShParent);
        $('#play-backward').on('click', previousShParent);

        function sheinSyncTableEditsToCache() {
            if (!table || !allTableData.length || typeof table.getData !== 'function') return;
            let current = [];
            try { current = table.getData('all') || []; } catch (e) { return; }
            if (!current.length) return;
            const bySku = {};
            current.forEach(function(r) {
                const sku = String((r && r.sku) || '').trim().toUpperCase();
                if (sku) bySku[sku] = r;
            });
            allTableData.forEach(function(r, i) {
                const sku = String((r && r.sku) || '').trim().toUpperCase();
                if (sku && bySku[sku]) allTableData[i] = bySku[sku];
            });
        }

        function applyFilters() {
            if (sheinApplyingFilters) return;
            if (window.ParentExpand && ParentExpand.isExpanded()) {
                ParentExpand.beforeFilters(function(){ applyFilters(); });
                return;
            }
            if (!table) return;

            sheinSyncTableEditsToCache();
            const source = (allTableData && allTableData.length)
                ? allTableData
                : (table.getData('all') || []);
            const filtered = source.filter(sheinRowMatchesFilters);

            sheinApplyingFilters = true;
            sheinOwnDataLoad = true;
            try { table.clearFilter(); } catch (e) {}
            const finish = function() {
                sheinApplyingFilters = false;
                sheinOwnDataLoad = false;
            };
            let pending;
            try {
                pending = table.setData(filtered);
            } catch (e) {
                finish();
                return;
            }
            if (pending && typeof pending.then === 'function') {
                pending.then(function() {
                    finish();
                    try { table.setPage(1); } catch (e) {}
                }).catch(finish);
            } else {
                finish();
                try { table.setPage(1); } catch (e) {}
            }
        }

        function normalizeRows(rowsInput) {
            if (Array.isArray(rowsInput)) {
                return rowsInput.map(row => {
                    if (row && typeof row.getData === "function") {
                        return row.getData();
                    }
                    return row || {};
                });
            }
            if (rowsInput && typeof rowsInput === "object") {
                return Object.values(rowsInput).map(row => {
                    if (row && typeof row.getData === "function") {
                        return row.getData();
                    }
                    return row || {};
                });
            }
            return [];
        }

        function updateSummary(rowsInput = null) {
            // Always use the full loaded dataset (summaryDataCache) — same source the
            // daily chart snapshot is saved from. Filtered table views must not change
            // Sales / GPFT / GROI / etc. or badges diverge from the graph.
            let rows = normalizeRows(summaryDataCache);
            if (!rows.length) {
                rows = normalizeRows(rowsInput);
            }
            if (!rows.length && table && typeof table.getData === "function") {
                rows = normalizeRows(table.getData());
            }
            if (!rows.length) return;

            let zeroSold = 0, moreSold = 0;
            let dilSum = 0, dilCount = 0;
            let totalViews = 0, totalAl30Views = 0;

            const childCount = rows.filter(r => !r.is_parent).length;

            rows.forEach(row => {
                if (row.is_parent) return;
                const al30   = parseFloat(row.al30)   || 0;
                const inv    = parseFloat(row.inv)    || 0;
                const ovL30  = parseFloat(row.ov_l30) || 0;
                totalViews += parseInt(row.views, 10) || 0;
                totalAl30Views += al30;
                if (al30 === 0) zeroSold++; else moreSold++;
                if (inv > 0) { dilSum += (ovL30 / inv) * 100; dilCount++; }
            });

            // Sales / Qty / GPFT / GROI — identical to /shein-tabulator (API order product_price)
            const sp = salesPageTotals || {};
            const totalSales = parseFloat(sp.total_sales) || 0;
            const totalPft   = parseFloat(sp.total_pft) || 0;
            const totalQty   = parseInt(sp.total_quantity, 10) || 0;
            const avgGpft    = parseFloat(sp.pft_percentage);
            const avgRoi     = parseFloat(sp.roi_percentage);
            const hasSalesTotals = salesPageTotals != null;
            const avgDil  = dilCount > 0 ? dilSum / dilCount : 0;

            $('#ae-total-sku-badge').text(`SKU: ${childCount.toLocaleString()}`);
            $('#ae-total-sales-badge').text(hasSalesTotals && totalSales > 0 ? `Sales: $${Math.round(totalSales).toLocaleString()}` : (hasSalesTotals ? 'Sales: $0' : 'Sales: –'));
            $('#ae-total-pft-badge').text(hasSalesTotals ? `PFT: $${Math.round(totalPft).toLocaleString()}` : 'PFT: –');
            $('#ae-total-al30-badge').text(hasSalesTotals ? `Qty: ${totalQty.toLocaleString()}` : 'Qty: –');
            $('#ae-avg-gpft-badge').text(hasSalesTotals && Number.isFinite(avgGpft) ? `GPFT: ${Math.round(avgGpft)}%` : 'GPFT: –');
            $('#ae-zero-sold-badge').text(`0 Sold: ${zeroSold.toLocaleString()}`);
            $('#ae-more-sold-badge').text(`> 0 Sold: ${moreSold.toLocaleString()}`);
            let blueTriangleCount = 0;
            rows.forEach(function(row) {
                if (sheinHasBlueTriangle(row)) blueTriangleCount++;
            });
            $('#shein-blue-triangle-badge').html(
                '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
            );
            if (typeof syncSheinTriangleBadgeState === 'function') syncSheinTriangleBadgeState();
            if (window.PriceGtLmpBadge) {
                PriceGtLmpBadge.update('#shein-price-gt-lmp-badge', rows, 'shein', 'special_offer', sheinEffectiveLmp);
                PriceGtLmpBadge.setOutline(document.getElementById('shein-price-gt-lmp-badge'), priceGtLmpFilterActive);
            }
            if (window.PriceLt80LmpBadge) {
                PriceLt80LmpBadge.update('#shein-price-lt80-lmp-badge', rows, 'shein', 'special_offer');
                PriceLt80LmpBadge.setOutline(document.getElementById('shein-price-lt80-lmp-badge'), priceLt80LmpFilterActive);
            }
            $('#ae-avg-dil-badge').text(dilCount > 0 ? `DIL%: ${avgDil.toFixed(1)}%` : 'DIL%: –');
            if ($('#ae-avg-roi-badge').length) {
                $('#ae-avg-roi-badge').text(hasSalesTotals && Number.isFinite(avgRoi) ? `GROI: ${Math.round(avgRoi)}%` : 'GROI: –');
            }
            $('#ae-total-views-badge').text('Views: ' + totalViews.toLocaleString());
            const sheinCvr = totalViews > 0 ? (totalAl30Views / totalViews) * 100 : 0;
            $('#ae-avg-cvr-badge').text('CVR: ' + Math.round(sheinCvr) + '%');
        
            if (window.AnalyticsDilBadge) {
                var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                    : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                    : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                    : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                AnalyticsDilBadge.paintFromRows(__dilRows);
            }
        }

        // ── Sku Link LMP (mirrors /ebay-tabulator-view; shared sku.link.lmp.* routes) ──
        const linkedSkuAddUrl = @json(route('sku.link.lmp.linked-skus.add'));
        const linkedSkuBulkLinkUrl = @json(route('sku.link.lmp.linked-skus.bulk-link'));
        const linkedSkuRemoveUrl = @json(route('sku.link.lmp.linked-skus.remove'));
        const filteredSkusUrl = @json(route('sku.link.lmp.filtered-skus'));
        const skuLinkLmpCsrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        let linkedSkuModal = null;
        let linkedSkuModalRow = null;
        let linkedSkuModalSelectedSkus = new Set();
        let linkedSkuSuggestionTimer = null;
        let linkedSkuSuggestionRequestId = 0;

        function rowSkuForLinkLmp(rowData) {
            return String(rowData?.sku || '').trim();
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
            if (row.is_parent) return '';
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
            if (row.is_parent) return '';
            const rowSku = rowSkuForLinkLmp(row);
            if (!rowSku) return '';
            return `<div class="d-flex align-items-center justify-content-center py-1">
                <button type="button" class="btn btn-sm btn-outline-primary sku-link-lmp-add-btn" title="Link another SKU" style="padding:2px 8px;" data-sku="${escapeHtmlAttr(rowSku)}"><i class="fas fa-plus"></i></button>
            </div>`;
        }

        function applyAffectedLinkedSkuRows(affected) {
            if (!table || !Array.isArray(affected)) return;
            // Re-fetch so LMP recomputes across the linked group (same as ebay-tabulator-view)
            table.replaceData();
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
                applyAffectedLinkedSkuRows(response.affected);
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
                applyAffectedLinkedSkuRows(response.affected);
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
            table = new Tabulator("#shein-pricing-table", {
                ajaxURL: "/shein/pricing-data",
                filterMode: "local",
                paginationMode: "local",
                initialFilter: function(data) { return sheinRowMatchesFilters(data); },
                ajaxResponse: function(url, params, response) {
                    // New shape: { data: rows[], sales_page: {...} } — same Sales/GPFT/GROI as /shein-tabulator
                    let rows = response;
                    if (response && !Array.isArray(response) && Array.isArray(response.data)) {
                        salesPageTotals = response.sales_page || null;
                        rows = response.data;
                    } else if (Array.isArray(response)) {
                        salesPageTotals = null;
                        rows = response;
                    }
                    sheinMarkParentFlags(rows);
                    allTableData = rows;
                    if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
                    summaryDataCache = normalizeRows(rows);
                    updateSummary(summaryDataCache);
                    setTimeout(aeApplyBadgeFilterFromUrl, 0);
                    return rows.filter(sheinRowMatchesFilters);
                },
                layout: "fitDataStretch",
                height: "calc(100vh - 260px)",
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [10, 25, 50, 100, 200, true],
                langs: {
                    "default": {
                        "pagination": {
                            "page_size": "SKU Count"
                        }
                    }
                },
                initialSort: [],
                rowFormatter: function(row) {
                    if (sheinIsParentRow(row.getData())) {
                        row.getElement().classList.add('ae-parent-row');
                    }
                },
                columns: [
                    // ── Select checkbox (always visible; same UX as ebay-tabulator-view) ──
                    {
                        title: "<input type='checkbox' id='ae-select-all'>",
                        field: "_ae_select",
                        hozAlign: "center",
                        headerSort: false,
                        frozen: true,
                        width: 38,
                        visible: true,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const sku = d.sku;
                            const chk = selectedSkus.has(sku) ? 'checked' : '';
                            return `<input type='checkbox' class='ae-sku-chk' data-sku='${sku.replace(/'/g,"\\'")}' ${chk}>`;
                        }
                    },
                    {
                        title: "Parent",
                        field: "parent",
                        width: 120,
                        frozen: true,
                        visible: false,
                        cssClass: "text-muted",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const v = cell.getValue() || '';
                            if (!v) return '<span style="color:#adb5bd;">–</span>';
                            return `<span style="color:#0d6efd;font-size:11px;font-weight:600;">${v}</span>`;
                        }
                    },
                    ParentExpand.columnDef(),
                    {
                        title: "Image",
                        field: "image",
                        width: 60,
                        headerSort: false,
                        formatter: function(cell) {
                            const d   = cell.getRow().getData();
                            const src = cell.getValue();
                            if (d.is_parent || !src) return '';
                            return `<img src="${src}" alt="" style="width:44px;height:44px;object-fit:cover;border-radius:4px;"
                                onerror="this.style.display='none'">`;
                        }
                    },
                    {
                        title: "SKU",
                        field: "sku",
                        minWidth: 200,
                        frozen: true,
                        headerFilter: "input",
                        cssClass: "fw-bold text-primary",
                        formatter: function(cell) {
                            const d   = cell.getRow().getData();
                            const val = cell.getValue() || '';
                            if (d.is_parent) {
                                return `<span style="color:#1e40af;font-size:13px;font-weight:700;">${val}</span>`;
                            }
                            const esc = val.replace(/&/g,'&amp;').replace(/</g,'&lt;');
                            return `<span class="fw-bold">${esc}</span>`;
                        }
                    },
                    {
                        title: "Links",
                        field: "links_column",
                        width: 55,
                        frozen: true,
                        hozAlign: "center",
                        headerSort: false,
                        tooltip: "Double-click to add / edit links",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const b = d['B Link'] || '';
                            const s = d['S Link'] || '';
                            let html = '<div style="display:flex;flex-direction:column;gap:1px;line-height:1.1;">';
                            if (s) {
                                html += '<a href="' + String(s).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" class="text-info" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> S</a>';
                            }
                            if (b) {
                                html += '<a href="' + String(b).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" class="text-success" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> B</a>';
                            }
                            if (!s && !b) {
                                html += '<span class="text-muted" style="font-size:12px;">-</span>';
                            }
                            html += '</div>';
                            return html;
                        },
                        cellDblClick: function(e, cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return;
                            openSheinEditLinksModal(cell.getRow());
                        }
                    },
                    {
                        title: "NR",
                        field: "nr_req",
                        width: 60,
                        frozen: true,
                        hozAlign: "center",
                        headerSort: false,
                        tooltip: "Required (REQ) / Not Required (NR)",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const sku = String(d.sku || '').replace(/"/g, '&quot;');
                            const value = cell.getValue() || 'REQ';
                            return '<select class="form-select form-select-sm shein-nr-dropdown" data-sku="' + sku + '" style="width:52px;border:1px solid #adb5bd;padding:2px;font-size:16px;text-align:center;cursor:pointer;" onclick="event.stopPropagation();">' +
                                '<option value="REQ"' + (value === 'REQ' ? ' selected' : '') + '>\uD83D\uDFE2</option>' +
                                '<option value="NR"' + (value === 'NR' ? ' selected' : '') + '>\uD83D\uDD34</option>' +
                                '</select>';
                        },
                        cellClick: function(e, cell) {
                            e.stopPropagation();
                        }
                    },
                    {
                        title: "Missing L",
                        field: "missing",
                        hozAlign: "center",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            if (sheinRowIsMissingL(d)) {
                                return '<span class="badge bg-danger">L</span>';
                            }
                            return '';
                        }
                    },
                    {
                        title: "MAP",
                        field: "map",
                        hozAlign: "center",
                        width: 90,
                        headerTooltip: "MP when within map-issues tolerance (3 units, or rounded 3% for INV ≥ 100); N MP otherwise (listed rows with Shein Stock > 0).",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            // Same structure as /ebay2-tabulator-view MAP column.
                            if (sheinRowIsMap(d)) {
                                return '<span style="color: #28a745; font-weight: bold;">MP</span>';
                            }
                            if (sheinRowIsNMap(d)) {
                                const inv = parseFloat(d.inv) || 0;
                                const sheinStock = parseFloat(d.shein_stock) || 0;
                                const signedDiff = Math.round(inv - sheinStock);
                                const sign = signedDiff > 0 ? '+' : '';
                                return `<span style="color: #dc3545; font-weight: bold;">N MP<br>(${sign}${signedDiff})</span>`;
                            }
                            return '';
                        }
                    },
                    {
                        title: "INV",
                        field: "inv",
                        sorter: "number",
                        hozAlign: "center",
                        width: 55,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const val = Math.floor(sheinInvQty(d));
                            if (d.is_parent) return `<span style="font-weight:700;">${val}</span>`;
                            if (val === 0) return `<span style="color:#dc3545;font-weight:600;">0</span>`;
                            return `<span style="font-weight:600;">${val}</span>`;
                        }
                    },
                    {
                        title: "Shein Stock",
                        field: "shein_stock",
                        sorter: "number",
                        hozAlign: "center",
                        width: 65,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return `<span style="font-weight:700;">${cell.getValue()}</span>`;
                            const val = parseInt(cell.getValue(), 10) || 0;
                            if (val === 0) return `<span style="color:#dc3545;font-weight:600;">0</span>`;
                            return `<span style="font-weight:600;">${val}</span>`;
                        }
                    },
                    {
                        title: "OV L30",
                        field: "ov_l30",
                        sorter: "number",
                        hozAlign: "center",
                        width: 60,
                        formatter: function(cell) {
                            return `<span style="font-weight:700;">${parseInt(cell.getValue(), 10) || 0}</span>`;
                        }
                    },
                    {
                        title: "Views",
                        field: "views",
                        sorter: "number",
                        hozAlign: "center",
                        width: 65,
                        headerTooltip: "Shein API page views (shein_metrics.views from viewCount / visits / pageViews)",
                        formatter: function(cell) {
                            return `<span style="font-weight:700;">${parseInt(cell.getValue(), 10) || 0}</span>`;
                        }
                    },
                    @include('partials.analytics-sku-reviews-column', ['marketplace' => 'shein'])
                    {
                        title: "Dil",
                        field: "dil_percent",
                        sorter: "number",
                        hozAlign: "center",
                        width: 55,
                        headerTooltip: "SKU Dil (OV L30 ÷ INV). Red <25% · Green 25–50% · Pink 50%+. ",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const inv   = parseFloat(row.inv)    || 0;
                            const ovL30 = parseFloat(row.ov_l30) || 0;
                            // INV=0 → 0% red (same as /ebay2-tabulator-view)
                            if (inv === 0) return '<span style="color:#a00211;font-weight:600;">0%</span>';
                            const dil = (ovL30 / inv) * 100;
                            let color;
                            // No yellow band — red absorbs former 16.66–25% (same as ebay-tabulator-view / Dil filter slabs)
                            if (dil < 25) color = '#a00211';
                            else if (dil < 50) color = '#28a745';
                            else color = '#e83e8c';
                            return `<span style="color:${color};font-weight:600;">${Math.round(dil)}%</span>`;
                        }
                    },
                    {
                        title: "Sh L30",
                        field: "al30",
                        sorter: "number",
                        hozAlign: "center",
                        width: 55,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const v = parseInt(cell.getValue(), 10) || 0;
                            return `<span style="font-weight:700;">${v}</span>`;
                        }
                    },
                    {
                        title: "0 Sold",
                        field: "zs_discount",
                        hozAlign: "center",
                        width: 78,
                        headerSort: true,
                        headerTooltip: "0 Sold Automation: green % OFF = the SHEIN sale price of this SKU is cut right now (no sale in 30 days; the old price comes back when it sells). 'queued' = 0 sold with stock, the next 10-minute run will cut it. Blank = no cut.",
                        sorter: function(a, b, aRow, bRow) { return window.MZS ? window.MZS.sorter(a, b, aRow, bRow) : 0; },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            if (!window.MZS) return '';
                            const sku = String(rowData.sku || rowData['(Child) sku'] || '');
                            return window.MZS.cellHtml(rowData, !!rowData.is_parent || /PARENT/i.test(sku));
                        }
                    },
                    {
                        title: "Sh L7 Sold",
                        field: "Sh L7",
                        hozAlign: "center",
                        width: 60,
                        sorter: "number",
                        headerTooltip: "Units sold in the last 7 Pacific days (through today), from marketplace order lines.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            if (rowData.is_parent === true) return '<span style="color:#6c757d;">-</span>';
                            return Math.round(parseFloat(cell.getValue()) || 0);
                        }
                    },
                    {
                        title: "PSh L30",
                        field: "p_sh_l30",
                        hozAlign: "center",
                        width: 70,
                        sorter: "number",
                        headerTooltip: "Projected units sold (30-day pace) = Sh L7 Sold \u00f7 7 \u00d7 30. Arrow compares PSh L30 vs Sh L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                        mutator: function(value, data) {
                            return ((parseFloat(data["Sh L7"]) || 0) / 7) * 30;
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            if (rowData.is_parent === true) return '<span style="color:#6c757d;">-</span>';
                            const p = Math.round(parseFloat(cell.getValue()) || 0);
                            const l30 = Math.round(parseFloat(rowData.al30) || 0);
                            let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                            if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                            else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                            const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                            const tip = 'PSh L30 ' + p + ' vs Sh L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                            return '<span style="white-space:nowrap;">' + p +
                                ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                        }
                    },
                    {
                        title: "Std Prc",
                        field: "STANDARD_PRICE",
                        hozAlign: "center",
                        headerTooltip: "Standard Price (Std Prc) — same shared value as /amazon-tabulator-view. Editable; saves to all Sku Link LMP siblings. Dot vs Sp. Price / LMP.",
                        editor: "input",
                        width: 70,
                        sorter: "number",
                        editable: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return false;
                            const sku = String(d.sku || d['(Child) sku'] || d.SKU || '');
                            return !!sku;
                        },
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const value = cell.getValue();
                            const std = parseFloat(value) || 0;
                            if (!value || std <= 0) return '';
                            const lmpPrice = parseFloat(d.lmp_price || 0) || 0;
                            const channelPrice = parseFloat(d.special_offer || d.original_price || 0) || 0;
                            const comparePrice = lmpPrice > 0 ? lmpPrice : channelPrice;
                            const dot = sheinStdPrcChangeDotHtml(std, comparePrice);

                            return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' + dot + ('$' + std.toFixed(2)) + (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(d) : '') + '</span>';
                        }
                    },
                    {
                        title: "Std Diff",
                        field: "std_prc_diff",
                        hozAlign: "center",
                        width: 62,
                        headerTooltip: "Std Diff = (Std Prc − Sp. Price) / Sp. Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target SNROI), red = below −5%, green = the rest.",
                        sorter: tabSortBlankLast(function(d) { return sheinStdPrcDiffPct(d); }),
                        formatter: function(cell) {
                            return sheinRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                        }
                    },
                    {
                        title: "Sp. Price",
                        field: "special_offer",
                        sorter: "number",
                        hozAlign: "right",
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = parseFloat(cell.getValue()) || 0;
                            if (v === 0) return '<span style="color:#adb5bd;">–</span>';
                            const lmpForTri = sheinEffectiveLmp(d);
                            const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(v, lmpForTri) : '');
                            const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(v, lmpForTri) : '');
                            return `<span style="color:#e83e8c;font-weight:600;">${money(v)}</span>` + lmpTri + purpleTri;
                        }
                    },
                    {
                        title: "LMP",
                        field: "lmp_price",
                        sorter: "number",
                        hozAlign: "center",
                        width: 90,
                        tooltip: "Lowest market price (Shein competitors)",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (window.ParentExpand) {
                                const avgHtml = ParentExpand.parentAvgLmpHtml(d, {
                                    dataset: typeof allTableData !== 'undefined' ? allTableData : undefined,
                                    field: 'lmp_price',
                                    getValue: function(r) {
                                        const n = sheinEffectiveLmp(r);
                                        return n > 0 ? n : null;
                                    }
                                });
                                if (avgHtml !== null) return avgHtml;
                            }
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const entries = Array.isArray(d.lmp_entries) ? d.lmp_entries : [];
                            const extra = sheinLmpLowestFromEntries(entries);
                            const lowest = extra.lmp;
                            const total = entries.length;
                            const activeCount = entries.filter(function(e) { return !sheinEntryIsIgnored(e); }).length;
                            if (!(lowest > 0) && extra.ignored_price > 0) {
                                return '<span style="text-decoration:line-through;color:#94a3b8;font-weight:600;">' + money(extra.ignored_price) + '</span>'
                                    + ' <a href="#" class="shein-view-lmp" data-sku="' + String(d.sku || '').replace(/"/g, '&quot;') + '" title="Ignored — not counted"><i class="fas fa-times text-danger"></i></a>';
                            }
                            if (!(lowest > 0) || total === 0) return '<span style="color:#adb5bd;">N/A</span>';

                            const myPrice = parseFloat(d.special_offer) || 0;
                            const priceColor = (myPrice > 0 && lowest < myPrice) ? '#dc3545' : '#28a745';

                            let html = '<div style="display:flex;flex-direction:column;align-items:center;gap:2px;line-height:1.15;">';
                            html += '<span style="color:' + priceColor + ';font-weight:700;font-size:14px;">' + money(lowest) + '</span>';
                            html += '<a href="#" class="shein-view-lmp" data-sku="' + String(d.sku || '').replace(/"/g, '&quot;') + '"' + (d.lmp_entries ? ' data-lmp=\'' + JSON.stringify(d.lmp_entries).replace(/'/g, '&#39;') + '\'' : '') + ' style="color:#0d6efd;text-decoration:none;font-size:11px;"><i class="fa fa-eye"></i> View ' + activeCount + '</a>';
                            html += '</div>';
                            return html;
                        }
                    },
                    {
                        title: "Sku Link LMP",
                        field: "linked_lmp_skus",
                        hozAlign: "left",
                        headerHozAlign: "center",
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
                    },
                    {
                        title: "GROI%",
                        field: "groi",
                        sorter: "number",
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = parseFloat(cell.getValue()) || 0;
                            return sheinPctHtml(v, 'groi');
                        }
                    },
                    {
                        title: "GPFT%",
                        field: "gpft",
                        sorter: "number",
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const v = parseFloat(cell.getValue());
                            if (isNaN(v)) return '<span style="color:#6c757d;">–</span>';
                            if (v === 0 && !d.is_parent) return '0%';
                            if (v === 0 &&  d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            return sheinPctHtml(v, 'gpft');
                        }
                    },
                    {
                        title: "Profit",
                        field: "profit",
                        visible: false,
                        sorter: "number",
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const v = parseFloat(cell.getValue()) || 0;
                            if (d.is_parent) {
                                if (v === 0) return '<span style="color:#6c757d;">–</span>';
                                const color = v >= 0 ? '#28a745' : '#dc3545';
                                return `<span style="color:${color};font-weight:700;">${money(v)}</span>`;
                            }
                            return money(v);
                        }
                    },
                    {
                        title: "Sales",
                        field: "sales",
                        sorter: "number",
                        hozAlign: "right",
                        visible: false,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const v = parseFloat(cell.getValue()) || 0;
                            if (d.is_parent) {
                                if (v === 0) return '<span style="color:#6c757d;">–</span>';
                                return `<span style="font-weight:700;">${money(v)}</span>`;
                            }
                            return money(v);
                        }
                    },
                    // {
                    //     title: "Sh L30",
                    //     field: "al30",
                    //     sorter: "number",
                    //     hozAlign: "center",
                    //     formatter: function(cell) {
                    //         const d = cell.getRow().getData();
                    //         const v = parseInt(cell.getValue(), 10) || 0;
                    //         return `<span style="font-weight:${d.is_parent?'700':'400'};">${v}</span>`;
                    //     }
                    // },
                    {
                        title: "LP",
                        field: "lp",
                        sorter: "number",
                        hozAlign: "right",
                        visible: false,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            return money(cell.getValue());
                        }
                    },
                    {
                        title: "Ship",
                        field: "ship",
                        sorter: "number",
                        hozAlign: "right",
                        visible: false,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            return money(cell.getValue());
                        }
                    },
                    ...(typeof channelPromoAnalyticsColumns === 'function' ? channelPromoAnalyticsColumns() : (typeof channelPromoPricingColumns === 'function' ? channelPromoPricingColumns() : [])),
                    {
                        title: "Sprice",
                        field: "sprice",
                        download: true,
                        accessorDownload: function(value, data) {
                            const shown = (typeof sheinVisibleSprice === 'function')
                                ? sheinVisibleSprice(data)
                                : (parseFloat(value) || 0);
                            return shown > 0 ? +Number(shown).toFixed(2) : '';
                        },
                        sorter: tabSortBlankLast(function(d) { if (d.is_parent) return null; const v = sheinRuleSpriceRaw(d); return v > 0 ? v : null; }),
                        hozAlign: "right",
                        editable: false,
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        headerTooltip: "Not editable. The ON switch fills this column: Sprc Dil (Dil slab Target SNROI with the CVR overlay and Diff, Ship in the price, LMP cap by Dil band, Std Prc as the maximum) or Std prc vs dil (Std × (1 − (Age + Dil + B + 0 Sold + CVR + Rev Disc)/100), capped to LMP when SNROI at LMP ≥ 20%). Turning one ON turns the other OFF. The server saves it right after a switch or rule edit and pushes twice daily (and every 10 min for blue triangles). Red / orange / brown triangle = capped at LMP / LMP above Std Prc / capped at Std Prc. Blue triangle = S PRC ≠ Sp. Price. Hover for every rule used.",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            // Clearance SKU: price from the Clearance Target NROI% followed by the red C (blue triangle when it differs from the live price). No cap marks.
                            if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(d)) {
                                const cv = sheinVisibleSprice(d);
                                const cMark = (window.chClr && chClr.markHtml) ? chClr.markHtml(d) : '';
                                if (!(cv > 0)) return cMark;
                                const cLive = parseFloat(d.special_offer) || 0;
                                const cBlue = (cLive > 0 && Math.round(cv * 100) !== Math.round(cLive * 100))
                                    ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $' + cv.toFixed(2) + ' ≠ Sp. Price $' + cLive.toFixed(2) + '"></i>'
                                    : '';
                                return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;"><span style="font-weight:600;">$' + cv.toFixed(2) + '</span>' + cMark + cBlue + '</span>';
                            }
                            const raw = sheinRuleSpriceRaw(d);
                            if (!(raw > 0)) return '';
                            const lmpNow = sheinEffectiveLmp(d);
                            const sprice = sheinVisibleSprice(d) || raw;
                            const atOrAboveLmp = lmpNow > 0 && raw + 0.0001 >= lmpNow;
                            if (!(sprice > 0)) return '';
                            const live = parseFloat(d.special_offer) || 0;
                            // Cap marks (same rules as /amazon-tabulator-view), Sprc Dil only: red = LMP, orange = LMP above Std Prc, brown = Std Prc max.
                            let flags = null;
                            if (sheinSpriceRule() === 'dil' && window.chClr && typeof chClr.capFlags === 'function') {
                                const rawDil = sheinDilRawSprice(d);
                                if (rawDil > 0) {
                                    flags = chClr.capFlags({ raw: rawDil, shown: sprice, lmp: lmpNow, std: parseFloat(d.STANDARD_PRICE) || 0, sgroiAtLmp: sheinSgroiAtPrice(d, lmpNow) });
                                }
                            }
                            const capTris = flags ? (flags.redTri + flags.reviewTri + flags.stdTri) : '';
                            const capColor = flags && flags.color ? flags.color : '';
                            const redTri = (!flags && atOrAboveLmp)
                                ? '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="S PRC ≥ LMP $'
                                    + (lmpNow > 0 ? lmpNow.toFixed(2) : '') + '"></i>'
                                : '';
                            const blueTri = (!atOrAboveLmp && live > 0 && sprice > 0
                                && Math.round(live * 100) !== Math.round(sprice * 100))
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + sprice.toFixed(2) + ' ≠ Sp. Price $' + live.toFixed(2) + '"></i>'
                                : '';
                            const formatted = '$' + sprice.toFixed(2);
                            const priceHtml = (!flags && atOrAboveLmp) || capColor
                                ? '<span style="color:' + (capColor || '#dc3545') + ';font-weight:600;">' + formatted + '</span>'
                                : '<span style="font-weight:600;">' + formatted + '</span>';
                            return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">'
                                + priceHtml + blueTri + redTri + capTris + '</span>';
                        }
                    },
                    {
                        title: "Push",
                        field: "_push",
                        hozAlign: "center",
                        headerSort: false,
                        width: 52,
                        headerTooltip: "Double tick = Sprice is live on Shein. Cross = not pushed. Click a cross to push that SKU.",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (sheinIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                            const sku = String(d.sku || '').replace(/"/g, '&quot;');
                            const status = String(d.SPRICE_STATUS || '').toLowerCase();
                            if (status === 'processing') {
                                return '<i class="fas fa-spinner fa-spin" style="color:#ffc107;" title="Pushing…"></i>';
                            }
                            if (sheinSpricePushed(d)) {
                                return '<i class="fa-solid fa-check-double" style="color:#28a745;font-size:16px;" title="Price pushed — live Sp. Price matches Sprice"></i>';
                            }
                            const shown = sheinPushablePrice(d);
                            if (!(shown > 0)) {
                                return '<span style="color:#adb5bd;" title="Not pushed — set Sprice first">-</span>';
                            }
                            const title = 'Not pushed — click to push $' + shown.toFixed(2);
                            return '<button type="button" class="btn btn-sm shein-push-row-btn" data-sku="' + sku
                                + '" title="' + title.replace(/"/g, '&quot;')
                                + '" style="border:none;background:none;color:#dc3545;padding:0;cursor:pointer;font-size:16px;">'
                                + '<i class="fa-solid fa-xmark"></i></button>';
                        },
                        cellClick: function(e, cell) {
                            const $t = $(e.target);
                            if (!$t.closest('.shein-push-row-btn').length) return;
                            e.stopPropagation();
                            const d = cell.getRow().getData() || {};
                            if (sheinIsParentRow(d) || sheinSpricePushed(d)) return;
                            const sku = d.sku;
                            const price = sheinPushablePrice(d);
                            if (!sku || !(price > 0)) {
                                sheinLinksNotify('Set Sprice first', 'warning');
                                return;
                            }
                            sheinApplyPushPatchToSku(sku, { SPRICE_STATUS: 'processing' });
                            sheinPushUpdatesInChunks([{ sku: sku, price: price }], $t.closest('.shein-push-row-btn'));
                        }
                    },
                    {
                        title: "SGROI",
                        field: "sroi",
                        headerTooltip: "SGROI at the saved S PRC (with Ship).",
                        sorter: function(a, b, aRow, bRow) {
                            const av = sheinSpriceMetrics(aRow && aRow.getData ? aRow.getData() : {}).sroi;
                            const bv = sheinSpriceMetrics(bRow && bRow.getData ? bRow.getData() : {}).sroi;
                            return av - bv;
                        },
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = sheinSpriceMetrics(d).sroi;
                            if (isNaN(v)) return '0%';
                            return sheinPctHtml(v, 'groi');
                        }
                    },
                    {
                        title: "SGPFT",
                        field: "sgpft",
                        headerTooltip: "SGPFT from Sprice. Shein has no Ads%.",
                        sorter: function(a, b, aRow, bRow) {
                            const av = sheinSpriceMetrics(aRow && aRow.getData ? aRow.getData() : {}).sgpft;
                            const bv = sheinSpriceMetrics(bRow && bRow.getData ? bRow.getData() : {}).sgpft;
                            return av - bv;
                        },
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = sheinSpriceMetrics(d).sgpft;
                            if (isNaN(v)) return '0%';
                            return sheinPctHtml(v, 'gpft');
                        }
                    },
                    {
                        title: "SNROI",
                        field: "SNROI",
                        headerTooltip: "SNROI = SGROI on Shein (no Ads%).",
                        sorter: function(a, b, aRow, bRow) {
                            const av = sheinSpriceMetrics(aRow && aRow.getData ? aRow.getData() : {}).sroi;
                            const bv = sheinSpriceMetrics(bRow && bRow.getData ? bRow.getData() : {}).sroi;
                            return av - bv;
                        },
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = sheinSpriceMetrics(d).sroi;
                            if (isNaN(v)) return '0%';
                            return sheinPctHtml(v, 'groi');
                        }
                    },
                    {
                        title: "SNPFT",
                        field: "SNPFT",
                        headerTooltip: "SNPFT = SGPFT on Shein (no Ads%).",
                        sorter: function(a, b, aRow, bRow) {
                            const av = sheinSpriceMetrics(aRow && aRow.getData ? aRow.getData() : {}).sgpft;
                            const bv = sheinSpriceMetrics(bRow && bRow.getData ? bRow.getData() : {}).sgpft;
                            return av - bv;
                        },
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = sheinSpriceMetrics(d).sgpft;
                            if (isNaN(v)) return '0%';
                            return sheinPctHtml(v, 'gpft');
                        }
                    },
                ],
                dataLoaded: function(data) {
                    if (sheinOwnDataLoad) {
                        sheinOwnDataLoad = false;
                        updateSummary(allTableData.length ? allTableData : data);
                        return;
                    }
                    if (!allTableData.length && Array.isArray(data)) {
                        sheinMarkParentFlags(data);
                        allTableData = data;
                        if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
                    }
                    updateSummary(allTableData.length ? allTableData : data);
                    // After Tabulator applies the ajax payload. setData() also fires dataLoaded,
                    // so sheinOwnDataLoad skips that second pass.
                    setTimeout(function() {
                        if (!sheinApplyingFilters && typeof applyFilters === 'function') applyFilters();
                    }, 0);
                },
                dataFiltered: function(filters, rows) {
                    updateSummary(rows);
                },
                dataProcessed: function() {
                    updateSummary();
                },
                renderComplete: function() {
                    updateSummary();
                }
            });

            if (window.ParentExpand) {
                ParentExpand.configure({
                    parentField: 'parent',
                    skuField: 'sku',
                    getTable: () => table,
                    getDataset: () => allTableData,
                    onAfterExpand: () => { if (typeof updateSummary === 'function') updateSummary(); },
                    onCollapse: () => { if (typeof applyFilters === 'function') applyFilters(); },
                });
                ParentExpand.bind();
            }

            $('#pricing-sku-search').on('input', function() { applyFilters(); });
            $('#pricing-parent-search').on('input', function() { applyFilters(); });
            $('#ae-row-type-filter').on('change', function() { applyFilters(); });
            $('#ae-inv-filter').on('change',    function() { applyFilters(); });
            $('#ae-stock-filter').on('change',  function() { applyFilters(); });
            $('#ae-gpft-filter').on('change',   function() { applyFilters(); });
            $('#ae-roi-filter').on('change',    function() { applyFilters(); });
            $('#ae-nroi-filter').on('change',   function() { applyFilters(); });
            $('#ae-npft-filter').on('change',   function() { applyFilters(); });
            $('#ae-al30-filter').on('change',   function() { applyFilters(); });
            $('#pl30-trend-filter').on('change', function() { applyFilters(); });
            $('#ae-nrl-filter').on('change',    function() { applyFilters(); });
            $('#ae-sprice-filter').on('change', function() { applyFilters(); });
            $('#ae-dil-filter').on('change',    function() { applyFilters(); });

            // ── Price % (Increase / Decrease) ─────────────────────
            $(document).on('click', '#ae-price-pct-dropdown a[data-mode]', function(e) {
                e.preventDefault();
                const mode = $(this).data('mode');
                decreaseModeActive = (mode === 'decrease');
                increaseModeActive = (mode === 'increase');
                targetSnroiModeActive = (mode === 'target_snroi');
                targetSgroiModeActive = (mode === 'target_sgroi');
                $('#ae-discount-input').val('');
                syncPriceModeUi();
            });

            $('#ae-discount-type').on('change', function() {
                if (targetSnroiModeActive || targetSgroiModeActive) return;
                $('#ae-discount-input').attr('placeholder', $(this).val() === 'percentage' ? 'Enter %' : 'Enter $');
            });
            $('#ae-apply-discount-btn').on('click', function() { applyAeDiscount(); });
            $('#ae-discount-input').on('keypress', function(e) { if (e.which === 13) applyAeDiscount(); });
            // Prc Mode menu: Clear SPRICE. With SKUs ticked it clears them (same as the Clear SPRICE button); otherwise it shows the checkbox column so SKUs can be ticked.
            $(document).on('click', '#menu-clear-sprice-btn', function(e) {
                e.preventDefault();
                if (selectedSkus.size > 0) {
                    $('#ae-clear-sprice-btn').first().trigger('click');
                    return;
                }
                try { const selCol = table.getColumn('_select'); if (selCol) selCol.show(); } catch (err) { /* column always visible */ }
                const clrMsg = 'Select SKUs, then click Clear SPRICE';
                if (typeof showToast === 'function') showToast(clrMsg, 'info'); else if (window.toastr) toastr.info(clrMsg); else alert(clrMsg);
            });

            $('#ae-clear-sprice-btn').on('click', function() { clearSpriceForSelected(); });

            // Select all checkbox
            $(document).on('change', '#ae-select-all', function() {
                const checked = $(this).prop('checked');
                const rows = table.getData('active').filter(d => !d.is_parent);
                rows.forEach(d => { if (checked) selectedSkus.add(d.sku); else selectedSkus.delete(d.sku); });
                $('.ae-sku-chk').prop('checked', checked);
                updateSelectedCount();
            });

            // Individual checkbox
            $(document).on('change', '.ae-sku-chk', function() {
                const sku = $(this).data('sku');
                if ($(this).prop('checked')) selectedSkus.add(sku); else selectedSkus.delete(sku);
                updateSelectedCount();
            });

            const SHEIN_PUSH_CHUNK_SIZE = 50;

            function sheinPushUpdatesInChunks(updates, $btn) {
                if (!updates || updates.length === 0) {
                    sheinLinksNotify('Nothing to push', 'error');
                    return;
                }

                const $progressBtn = ($btn && $btn.length && !$btn.hasClass('shein-push-row-btn')) ? $btn : $();
                const origHtml = $progressBtn.length ? $progressBtn.html() : '';
                if ($progressBtn.length) {
                    $progressBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Pushing 0/' + updates.length + '…');
                }

                const chunks = [];
                for (let i = 0; i < updates.length; i += SHEIN_PUSH_CHUNK_SIZE) {
                    chunks.push(updates.slice(i, i + SHEIN_PUSH_CHUNK_SIZE));
                }

                let totalPushed = 0;
                let totalFailed = 0;
                const allFails = [];

                function next(idx) {
                    if (idx >= chunks.length) {
                        if ($progressBtn.length) {
                            $progressBtn.prop('disabled', false).html(origHtml);
                        }
                        const msgType = totalFailed > 0 ? (totalPushed > 0 ? 'warning' : 'error') : 'success';
                        sheinLinksNotify('Shein push: ' + totalPushed + ' ok, ' + totalFailed + ' failed', msgType);
                        if (allFails.length) {
                            console.warn('Shein push failures:', allFails);
                            const sample = allFails.slice(0, 3).map(f => '• ' + f.sku + ': ' + (f.error || 'failed')).join('\n');
                            const more = allFails.length > 3 ? '\n…and ' + (allFails.length - 3) + ' more (see console)' : '';
                            sheinLinksNotify('Failed:\n' + sample + more, 'error');
                        }
                        return;
                    }

                    if ($progressBtn.length) {
                        $progressBtn.html('<i class="fas fa-spinner fa-spin"></i> Pushing '
                            + Math.min((idx + 1) * SHEIN_PUSH_CHUNK_SIZE, updates.length) + '/' + updates.length + '…');
                    }

                    const payload = chunks[idx].map(function(u) {
                        return { sku: u.sku, price: u.price };
                    });

                    $.ajax({
                        url: '{{ route("shein.pricing.push") }}',
                        type: 'POST',
                        timeout: 0,
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '{{ csrf_token() }}',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        data: {
                            _token: '{{ csrf_token() }}',
                            updates: payload
                        },
                        success: function(res) {
                            totalPushed += (res.pushed || 0);
                            totalFailed += (res.failed || 0);
                            (res.results || []).filter(r => r.success).forEach(r => {
                                sheinApplyPushPatchToSku(r.sku, {
                                    SPRICE_STATUS: 'pushed',
                                    SPRICE_PUSHED_VALUE: r.price
                                });
                            });
                            (res.results || []).filter(r => !r.success).forEach(r => {
                                allFails.push(r);
                                sheinApplyPushPatchToSku(r.sku, { SPRICE_STATUS: 'error' });
                            });
                        },
                        error: function(xhr) {
                            const r = xhr.responseJSON || {};
                            const err = r.message || r.error || ('HTTP ' + xhr.status);
                            chunks[idx].forEach(u => {
                                allFails.push({ sku: u.sku, error: err });
                                sheinApplyPushPatchToSku(u.sku, { SPRICE_STATUS: 'error' });
                            });
                            totalFailed += chunks[idx].length;
                        },
                        complete: function() {
                            if (typeof updateSummary === 'function') {
                                try { updateSummary(); } catch (e) { /* ignore */ }
                            }
                            next(idx + 1);
                        }
                    });
                }

                next(0);
            }

            function sheinPushSelectedPrices() {
                if (!selectedSkus || selectedSkus.size === 0) {
                    sheinLinksNotify('Select SKUs first (use the checkboxes)', 'warning');
                    return;
                }

                const updates = [];
                const skipped = [];
                selectedSkus.forEach(sku => {
                    let d = null;
                    try {
                        const rows = table.searchRows('sku', '=', sku);
                        if (rows.length) d = rows[0].getData();
                    } catch (e) { /* ignore */ }
                    if (!d) {
                        const want = sheinNormSku(sku);
                        d = (allTableData || []).find(function(row) { return sheinNormSku(row.sku) === want; }) || null;
                    }
                    if (!d || sheinIsParentRow(d)) return;
                    const price = sheinPushablePrice(d);
                    if (!(price > 0)) {
                        skipped.push(sku);
                        return;
                    }
                    updates.push({ sku: sku, price: +price.toFixed(2) });
                });

                if (updates.length === 0) {
                    sheinLinksNotify('No selected SKU has a positive Sprice to push', 'error');
                    return;
                }

                const extra = skipped.length ? '\n(' + skipped.length + ' skipped — no Sprice)' : '';
                if (!confirm('Push ' + updates.length + ' price' + (updates.length !== 1 ? 's' : '') + ' live to Shein?' + extra)) {
                    return;
                }
                updates.forEach(function(u) {
                    sheinApplyPushPatchToSku(u.sku, { SPRICE_STATUS: 'processing' });
                });
                sheinPushUpdatesInChunks(updates, $('#shein-push-price-btn'));
            }

            $('#shein-push-price-btn').on('click', sheinPushSelectedPrices);

            // SPRICE cell edited – save immediately, recalculate SGPFT + SROI with proper margin
            table.on('cellEdited', function(cell) {
                const field = cell.getField();
                const row = cell.getRow();
                const d = row.getData();
                const value = cell.getValue();

                if (field === 'STANDARD_PRICE') {
                    if (d.is_parent) return;
                    const sku = d.sku || d['(Child) sku'] || d.SKU;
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
                            applySheinStandardPriceToLinkedRows(sku, saved, response.applied_skus);
                            const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                            const msg = n > 1 ? ('Std Prc saved for ' + n + ' linked SKUs') : 'Std Prc saved';
                            if (window.toastr) toastr.success(msg);
                            else if (typeof showToast === 'function') showToast(msg, 'success');
                        },
                        error: function() {
                            if (window.toastr) toastr.error('Failed to save Std Prc');
                            else if (typeof showToast === 'function') showToast('Failed to save Std Prc', 'error');
                        }
                    });
                    return;
                }

                if (field === 'sprice') return;
            });

            /*
             * Columns panel: shared with every Tabulator page (resources/views/partials/tabulator-column-manager.blade.php),
             * same panel as /amazon-tabulator-view. Saved with the same channel as before (shein_pricing).
             */
            const AE_COLUMN_VIS_CHANNEL = 'shein_pricing';
            function aeClassifyColumn(field, title) {
                const s = (String(field || '') + ' ' + String(title || '')).toLowerCase();
                if (/discount|disc\b/.test(s)) return 'discounts';
                if (/price|prc|lmp|roi|pft|profit|sprice|sroi|sgpft|snroi|snpft|^lp$|ship|sales|std|promo|pef/.test(s)) return 'pricing';
                if (/parent|image|sku|link|inv|stock|l30|l7|l60|dil|cvr|status|nr/.test(s)) return 'basic';
                return 'other';
            }
            const tcmConfig = {
                channel: AE_COLUMN_VIS_CHANNEL,
                menuId: 'ae-column-dropdown-menu',
                toggleId: 'ae-column-visibility-dropdown',
                groups: [
                    { key: 'basic', label: 'Basic' },
                    { key: 'pricing', label: 'Pricing' },
                    { key: 'discounts', label: 'Discounts' },
                    { key: 'other', label: 'Other' }
                ],
                fallbackGroup: 'other',
                showAll: true
            };
            const tcmHooks = {
                classify: function(field, title) { return aeClassifyColumn(field, title); },
                skip: function(field, title, def) {
                    return field === '_ae_select' || field === '_select' || field === '_parent_expand' || !(def && def.title);
                }
            };
            @include('partials.tabulator-column-manager')

            function sheinRepaintClearance() {
                const run = function() {
                    try { table.getRows('active').forEach(function(r) { try { r.reformat(); } catch (e) { /* ignore */ } }); } catch (e) { /* ignore */ }
                };
                run();
                setTimeout(run, 2500);
            }
            $(document).off('chStd:settled.sheinClearance').on('chStd:settled.sheinClearance', sheinRepaintClearance);

            // Std Diff follows the row when Std Prc or the Sp. Price changes.
            table.on('rowUpdated', function(row) {
                try {
                    const c = row.getCell('std_prc_diff');
                    if (!c) return;
                    const el = c.getElement();
                    el.innerHTML = sheinRenderStdPrcDiff(el, row.getData());
                } catch (e) { /* ignore */ }
            });

            table.on('tableBuilt', function() {
                Promise.resolve(applyColumnVisibilityFromServer()).finally(function() { buildColumnDropdown(); });
                // Clearance SKUs show "C" in S PRC: repaint once the Inv days clearance list is loaded.
                (function loadClearanceMarks(tries) {
                    if (typeof window.chStdLoadClearance !== 'function') {
                        if (tries < 40) setTimeout(function() { loadClearanceMarks(tries + 1); }, 250);
                        return;
                    }
                    window.chStdLoadClearance().always(sheinRepaintClearance);
                })(0);
            });

            // Sold dropdown (Sold / Sold > 0 / 0 Sold): drives the same filter as the 0 Sold / > 0 Sold badges
            (function() {
                function soldDdSync() { $('#sold-filter').val((aeZeroSoldActive ? 'zero' : (aeMoreSoldActive ? 'sold' : 'all'))); }
                $('#sold-filter').on('change', function() {
                    const v = $(this).val();
                    aeZeroSoldActive = (v === 'zero'); aeMoreSoldActive = (v === 'sold');
                    applyFilters();
                    soldDdSync();
                });
                // Badge clicks (and other badges that reset the sold flags) re-sync the dropdown
                document.addEventListener('click', function(ev) {
                    if (ev.target && ev.target.closest && ev.target.closest('.badge')) setTimeout(soldDdSync, 0);
                }, true);
                soldDdSync();
            })();

            // Badge click → table filter only (same as /ebay2-tabulator-view — no hover/click chart)
            $('#ae-zero-sold-badge').on('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                aeZeroSoldActive = !aeZeroSoldActive;
                aeMoreSoldActive = false;
                if (aeZeroSoldActive) {
                    blueTriangleFilterActive = false;
                    priceGtLmpFilterActive = false;
                    priceLt80LmpFilterActive = false;
                }
                applyFilters();
            });
            $('#ae-more-sold-badge').on('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                aeMoreSoldActive = !aeMoreSoldActive;
                aeZeroSoldActive = false;
                if (aeMoreSoldActive) {
                    blueTriangleFilterActive = false;
                    priceGtLmpFilterActive = false;
                    priceLt80LmpFilterActive = false;
                }
                applyFilters();
            });
            $('#shein-blue-triangle-badge').on('click', function() {
                blueTriangleFilterActive = !blueTriangleFilterActive;
                if (blueTriangleFilterActive) {
                    aeZeroSoldActive = aeMoreSoldActive = false;
                    priceGtLmpFilterActive = false;
                    priceLt80LmpFilterActive = false;
                }
                applyFilters();
            });
            if (window.PriceGtLmpBadge) {
                PriceGtLmpBadge.bind({
                    badge: '#shein-price-gt-lmp-badge',
                    getActive: function() { return priceGtLmpFilterActive; },
                    onToggle: function(on) {
                        priceGtLmpFilterActive = on;
                        if (on) {
                            blueTriangleFilterActive = false;
                            priceLt80LmpFilterActive = false;
                            aeZeroSoldActive = aeMoreSoldActive = false;
                        }
                        applyFilters();
                        if (typeof syncSheinTriangleBadgeState === 'function') syncSheinTriangleBadgeState();
                    }
                });
            }
            if (window.PriceLt80LmpBadge) {
                PriceLt80LmpBadge.bind({
                    badge: '#shein-price-lt80-lmp-badge',
                    getActive: function() { return priceLt80LmpFilterActive; },
                    onToggle: function(on) {
                        priceLt80LmpFilterActive = on;
                        if (on) {
                            blueTriangleFilterActive = false;
                            priceGtLmpFilterActive = false;
                            aeZeroSoldActive = aeMoreSoldActive = false;
                        }
                        applyFilters();
                        if (typeof syncSheinTriangleBadgeState === 'function') syncSheinTriangleBadgeState();
                    }
                });
            }

            $('#refresh-pricing-table').on('click', function() {
                table.setData("/shein/pricing-data");
            });

            $('#export-pricing-btn').on('click', function() {
                table.download("csv", "shein_pricing_data.csv");
            });

            $('#sync-pricing-api-btn').on('click', function() {
                const $btn = $(this);
                const originalHtml = $btn.html();
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Syncing…');
                $.ajax({
                    url: '{{ route("shein.sync.pricing") }}',
                    type: 'POST',
                    data: { _token: '{{ csrf_token() }}' },
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    success: function(response) {
                        const msg = (response && response.message) ? response.message : 'Pricing synced from Shein API.';
                        if (response && response.success === false) {
                            if (window.toastr) toastr.error(msg); else alert(msg);
                            return;
                        }
                        if (window.toastr) toastr.success(msg); else alert(msg);
                        table.setData('/shein/pricing-data');
                    },
                    error: function(xhr) {
                        let message = 'Pricing API sync failed.';
                        const j = xhr.responseJSON;
                        if (j && j.message) message = j.message;
                        else if (xhr.status === 419) message = 'Session expired. Refresh the page and try again.';
                        if (window.toastr) toastr.error(message); else alert(message);
                    },
                    complete: function() {
                        $btn.prop('disabled', false).html(originalHtml);
                    }
                });
            });

            // ── Badge trend chart (eBay 3 style: line, median line, point labels, hover ½s, Lifetime range) ──────
            let aeBadgeLineChart = null;
            let aeBadgeMetric = '';
            let aeBadgeDays = 30;
            let aeBadgeAjax = null;

            const aeDollarMetrics = ['total_sales', 'total_cogs', 'total_pft'];
            const aePercentMetrics = ['avg_gpft', 'avg_roi', 'avg_dil'];

            const aeBadgeLabels = {
                total_sales: 'Sales',
                total_pft: 'PFT',
                total_al30: 'Sh L30',
                avg_gpft: 'GPFT %',
                avg_roi: 'ROI %',
                avg_dil: 'DIL %',
                total_cogs: 'COGS',
                missing_count: 'Missing',
                map_count: 'Map',
                nmap_count: 'N Map',
                total_sku: 'SKU',
                zero_sold: '0 Sold',
                more_sold: '> 0 Sold',
            };

            function aeFormatChartVal(v) {
                const n = Number(v);
                if (aeDollarMetrics.includes(aeBadgeMetric)) {
                    const x = Number.isFinite(n) ? n : 0;
                    return '$' + Math.round(x).toLocaleString('en-US');
                }
                if (aePercentMetrics.includes(aeBadgeMetric)) {
                    const x = Number.isFinite(n) ? n : 0;
                    if (aeBadgeMetric === 'avg_dil') return x.toFixed(1) + '%';
                    return Math.round(x) + '%';
                }
                return Math.round(Number.isFinite(n) ? n : 0).toLocaleString('en-US');
            }

            function aeBadgeChartModalTitle() {
                const part = aeBadgeLabels[aeBadgeMetric] || aeBadgeMetric;
                return 'Shein — ' + part + ' (Daily snapshot)';
            }

            function aeOpenBadgeChartModal(metricKey) {
                aeBadgeMetric = metricKey;
                aeBadgeDays = 30;
                $('#aeBadgeChartRange').val('30');
                $('#aeBadgeChartTitle').text(aeBadgeChartModalTitle());
                bootstrap.Modal.getOrCreateInstance(document.getElementById('aeBadgeChartModal')).show();
                aeLoadChart();
            }

            // No hover/click chart on badges — match /ebay2-tabulator-view (filter badges click to filter only)

            function aeRenderLineChart(points) {
                if (!Array.isArray(points) || !points.length) return false;

                const labels = points.map(p => p.date);
                const values = points.map(p => Number(p.value) || 0);
                const sorted = [...values].sort((a, b) => a - b);
                const mid = Math.floor(sorted.length / 2);
                const median = sorted.length % 2 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
                const dataMin = sorted[0];
                const dataMax = sorted[sorted.length - 1];

                $('#aeBadgeHighest').text(aeFormatChartVal(dataMax));
                $('#aeBadgeMedian').text(aeFormatChartVal(median));
                $('#aeBadgeLowest').text(aeFormatChartVal(dataMin));

                const lineCtx = document.getElementById('aeBadgeLineCanvas');
                if (!lineCtx || typeof Chart === 'undefined') return false;

                if (aeBadgeLineChart) aeBadgeLineChart.destroy();

                const range = dataMax - dataMin || 1;
                const pad = range * 0.1 || 1;
                const yMin = dataMin - pad;
                const yMax = dataMax + pad;

                const dotColors = values.map(function(v, i) {
                    if (i === 0) return '#6c757d';
                    return v < values[i - 1] ? '#dc3545' : (v > values[i - 1] ? '#28a745' : '#6c757d');
                });

                const labelColors = values.map(function(v) {
                    return v === 0 ? '#198754' : v > 0 ? '#dc3545' : '#6c757d';
                });

                const medianLinePlugin = {
                    id: 'aeSheinMedianLine',
                    afterDraw: function(chart) {
                        const yScale = chart.scales.y;
                        const xScale = chart.scales.x;
                        const c = chart.ctx;
                        const yPixel = yScale.getPixelForValue(median);
                        c.save();
                        c.setLineDash([6, 4]);
                        c.strokeStyle = '#6c757d';
                        c.lineWidth = 1.2;
                        c.beginPath();
                        c.moveTo(xScale.left, yPixel);
                        c.lineTo(xScale.right, yPixel);
                        c.stroke();
                        c.restore();
                    }
                };

                const valueLabelsPlugin = {
                    id: 'aeSheinValueLabels',
                    afterDatasetsDraw: function(chart) {
                        const dataset = chart.data.datasets[0];
                        const meta = chart.getDatasetMeta(0);
                        const c = chart.ctx;
                        if (!dataset || !meta || !meta.data) return;
                        c.save();
                        c.font = 'bold 9px Inter, system-ui, sans-serif';
                        c.textAlign = 'center';
                        c.textBaseline = 'bottom';
                        meta.data.forEach(function(point, i) {
                            if (point == null || point.skip) return;
                            const txt = aeFormatChartVal(dataset.data[i]);
                            const offsetY = (i % 2 === 0) ? -8 : -16;
                            const py = point.y + offsetY;
                            c.lineJoin = 'round';
                            c.lineWidth = 3;
                            c.strokeStyle = 'rgba(255,255,255,0.92)';
                            c.strokeText(txt, point.x, py);
                            c.fillStyle = labelColors[i];
                            c.fillText(txt, point.x, py);
                        });
                        c.restore();
                    }
                };

                aeBadgeLineChart = new Chart(lineCtx.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: values,
                            backgroundColor: 'rgba(0, 168, 168, 0.08)',
                            borderColor: '#00a8a8',
                            borderWidth: 1.5,
                            fill: true,
                            tension: 0.3,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            pointBackgroundColor: dotColors,
                            pointBorderColor: dotColors,
                            pointBorderWidth: 1.5
                        }]
                    },
                    plugins: [medianLinePlugin, valueLabelsPlugin],
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        layout: { padding: { top: 22, left: 2, right: 2, bottom: 2 } },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(ctx) {
                                        const idx = ctx.dataIndex;
                                        const va = ctx.raw;
                                        const parts = [(aeBadgeLabels[aeBadgeMetric] || 'Value') + ': ' + aeFormatChartVal(va)];
                                        if (idx > 0) {
                                            const diff = va - values[idx - 1];
                                            parts.push('vs prior: ' + (diff < 0 ? '▼' : diff > 0 ? '▲' : '▬') + ' ' + aeFormatChartVal(Math.abs(diff)));
                                        }
                                        return parts;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                min: yMin,
                                max: yMax,
                                ticks: { font: { size: 9 }, callback: function(v) { return aeFormatChartVal(v); } }
                            },
                            x: { ticks: { maxRotation: 45, minRotation: 45, autoSkip: true, maxTicksLimit: 30, font: { size: 8 } } }
                        }
                    }
                });
                return true;
            }

            function aeLoadChart() {
                if (!aeBadgeMetric) return;
                if (aeBadgeAjax) aeBadgeAjax.abort();
                $('#aeBadgeNoData,#aeBadgeLineWrap').hide();
                $('#aeBadgeLoading').show();

                aeBadgeAjax = $.ajax({
                    url: '{{ route("shein.badge.chart") }}',
                    method: 'GET',
                    data: { metric: aeBadgeMetric, days: aeBadgeDays },
                    success: function(res) {
                        aeBadgeAjax = null;
                        $('#aeBadgeLoading').hide();
                        const pts = (res && res.success && Array.isArray(res.data)) ? res.data : [];
                        if (aeRenderLineChart(pts)) {
                            $('#aeBadgeLineWrap').css({ display: 'flex', flexDirection: 'row', alignItems: 'stretch' }).show();
                        } else {
                            $('#aeBadgeNoData').show();
                        }
                    },
                    error: function() {
                        aeBadgeAjax = null;
                        $('#aeBadgeLoading').hide();
                        $('#aeBadgeNoData').show();
                    }
                });
            }

            $(document).on('change', '#aeBadgeChartRange', function() {
                const raw = $(this).val();
                const d = raw === '0' ? 0 : (parseInt(raw, 10) || 30);
                if (d === aeBadgeDays) return;
                aeBadgeDays = d;
                $('#aeBadgeChartTitle').text(aeBadgeChartModalTitle());
                aeLoadChart();
            });
        });

        // ===== Edit Links (Buyer / Seller) =====
        function sheinLinksNotify(message, type) {
            if (window.toastr) {
                if (type === 'error') toastr.error(message);
                else if (type === 'warning') toastr.warning(message);
                else toastr.success(message);
                return;
            }
            let container = document.getElementById('sheinToastContainer');
            if (!container) {
                container = document.createElement('div');
                container.id = 'sheinToastContainer';
                container.style.cssText =
                    'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;';
                document.body.appendChild(container);
            }
            const toast = document.createElement('div');
            const bg = type === 'error' ? '#dc3545' : (type === 'warning' ? '#f59e0b' : '#198754');
            toast.style.cssText =
                'min-width:220px;max-width:340px;color:#fff;background:' + bg +
                ';padding:12px 16px;border-radius:6px;box-shadow:0 4px 12px rgba(0,0,0,0.18);font-size:14px;opacity:0;transition:opacity .25s ease;';
            toast.textContent = message;
            container.appendChild(toast);
            requestAnimationFrame(function() {
                toast.style.opacity = '1';
            });
            setTimeout(function() {
                toast.style.opacity = '0';
                setTimeout(function() {
                    toast.remove();
                }, 300);
            }, 2600);
        }

        let sheinEditLinksRow = null;

        function openSheinEditLinksModal(row) {
            sheinEditLinksRow = row;
            const d = row.getData();
            document.getElementById('sheinEditLinksSku').textContent = d.sku || '';
            document.getElementById('sheinSellerLinkInput').value = d['S Link'] || '';
            document.getElementById('sheinBuyerLinkInput').value = d['B Link'] || '';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('sheinEditLinksModal')).show();
        }

        // ── LMP competitors modal (same as Amazon page) ──────────────────
        let sheinLmpCurrentSku = '';
        let sheinEditLmpSlot = null;

        function sheinResetLmpForm(keepSku) {
            sheinEditLmpSlot = null;
            document.getElementById('sheinEditLmpSlot').value = '';
            document.getElementById('sheinAddLmpSku').value = keepSku || sheinLmpCurrentSku || '';
            document.getElementById('sheinAddLmpPrice').value = '';
            document.getElementById('sheinAddLmpLink').value = '';
            $('#sheinLmpFormCard').removeClass('border-warning').addClass('border-success');
            $('#sheinLmpFormHeader').removeClass('bg-warning text-dark').addClass('bg-success text-white');
            $('#sheinLmpFormHeaderIcon').attr('class', 'fa fa-plus-circle');
            $('#sheinLmpFormHeaderText').text('Add Competitor LMP');
            $('#sheinLmpFormHeaderHint').text('Max 4 per SKU');
            $('#sheinAddLmpBtn').removeClass('btn-warning').addClass('btn-success');
            $('#sheinAddLmpBtn').find('i').attr('class', 'fa fa-plus');
            $('#sheinAddLmpBtnText').text('Add');
            $('#sheinCancelEditLmpBtn').addClass('d-none');
        }

        function sheinEnterEditLmpMode(item) {
            if (!item || !item.slot) return;
            sheinEditLmpSlot = item.slot;
            document.getElementById('sheinEditLmpSlot').value = item.slot;
            document.getElementById('sheinAddLmpSku').value = item.sku || sheinLmpCurrentSku || '';
            document.getElementById('sheinAddLmpPrice').value = item.price != null ? parseFloat(item.price) : '';
            document.getElementById('sheinAddLmpLink').value = item.link || '';
            $('#sheinLmpFormCard').removeClass('border-success').addClass('border-warning');
            $('#sheinLmpFormHeader').removeClass('bg-success text-white').addClass('bg-warning text-dark');
            $('#sheinLmpFormHeaderIcon').attr('class', 'fa fa-edit');
            $('#sheinLmpFormHeaderText').text('Edit Competitor LMP');
            $('#sheinLmpFormHeaderHint').text('Slot #' + item.slot);
            $('#sheinAddLmpBtn').removeClass('btn-success').addClass('btn-warning');
            $('#sheinAddLmpBtn').find('i').attr('class', 'fa fa-save');
            $('#sheinAddLmpBtnText').text('Update');
            $('#sheinCancelEditLmpBtn').removeClass('d-none');
            const formCard = document.getElementById('sheinLmpFormCard');
            if (formCard) formCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        let sheinCurrentLmpEntries = [];
        function renderSheinLmpList(entries) {
            entries = Array.isArray(entries) ? entries.filter(e => (parseFloat(e.price) || 0) > 0) : [];
            sheinCurrentLmpEntries = entries;
            if (entries.length === 0) {
                $('#sheinLmpDataList').html('<div class="alert alert-info mb-0"><i class="fa fa-info-circle"></i> No competitors yet. Add your first one above!</div>');
                return;
            }
            const lowest = (window.LmpIgnore && LmpIgnore.l1)
                ? LmpIgnore.l1(entries, 'price')
                : Math.min.apply(null, entries.filter(e => !e.ignored).map(e => parseFloat(e.price) || Infinity));

            let html = '<div class="table-responsive"><table class="table table-hover table-bordered table-sm align-middle mb-0">';
            html += '<thead class="table-light"><tr>' +
                '<th style="width:40px;">#</th>' +
                '<th style="width:120px;">Price</th>' +
                '<th>Product Link</th>' +
                '<th style="width:60px;">Open</th>' +
                LmpIgnore.header() +
                '<th style="width:100px;">Actions</th>' +
                '</tr></thead><tbody>';

            entries.forEach(function(e, i) {
                const price = parseFloat(e.price) || 0;
                const ignored = !!e.ignored;
                const isLow = !ignored && lowest != null && Math.abs(price - lowest) < 0.01;
                const rowClass = (ignored ? 'lmp-ignored-row ' : '') + (isLow ? 'table-success' : '');
                const priceBadge = isLow
                    ? '<span class="badge bg-success">' + money(price) + ' <i class="fa fa-trophy"></i></span>'
                    : (ignored ? '<strong>' + money(price) + '</strong> <span class="badge bg-secondary ms-1">Ignored</span>' : '<strong>' + money(price) + '</strong>');
                const link = e.link || '';
                const sourceSku = String(e.source_sku || sheinLmpCurrentSku || '').replace(/"/g, '&quot;');
                const slot = e.slot || (i + 1);
                const item = Object.assign({}, e, { id: 'shein-' + slot, ignored: ignored });
                const linkText = link
                    ? '<a href="' + String(link).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" style="font-size:11px;word-break:break-all;">' + String(link).substring(0, 90) + (String(link).length > 90 ? '…' : '') + '</a>'
                    : '<span style="color:#999;">—</span>';
                const openBtn = link
                    ? '<a href="' + String(link).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-info" title="Open competitor"><i class="fa fa-external-link"></i></a>'
                    : '<span style="color:#999;">—</span>';
                const editBtn = '<button class="btn btn-sm btn-warning shein-edit-lmp" data-slot="' + slot + '" data-source-sku="' + sourceSku + '" data-price="' + String(price).replace(/"/g, '&quot;') + '" data-link="' + String(link).replace(/"/g, '&quot;') + '" title="Edit this LMP"><i class="fa fa-edit"></i></button>';
                const delBtn = '<button class="btn btn-sm btn-danger shein-del-lmp" data-slot="' + slot + '" data-source-sku="' + sourceSku + '" title="Remove this LMP"><i class="fa fa-trash"></i></button>';
                html += '<tr class="' + rowClass + '">' +
                    '<td class="text-center"><strong>' + (i + 1) + '</strong></td>' +
                    '<td>' + priceBadge + '</td>' +
                    '<td>' + linkText + '</td>' +
                    '<td class="text-center">' + openBtn + '</td>' +
                    '<td class="text-center align-middle">' + LmpIgnore.checkbox(item, 'shein', sourceSku) + '</td>' +
                    '<td class="text-center text-nowrap">' + editBtn + ' ' + delBtn + '</td>' +
                    '</tr>';
            });
            html += '</tbody></table></div>';
            if (lowest != null && isFinite(lowest)) {
                html = '<div class="small text-muted mb-2">L1 (lowest non-ignored): <strong>$' + Number(lowest).toFixed(2) + '</strong></div>' + html;
            }
            $('#sheinLmpDataList').html(html);
        }
        LmpIgnore.bind({
            modal: '#sheinLmpModal',
            marketplace: 'shein',
            sku: function() { return sheinLmpCurrentSku; },
            onToggled: function(id, ignored, $cb) {
                const src = $cb ? String($cb.attr('data-sku') || $cb.data('sku') || sheinLmpCurrentSku || '') : '';
                sheinCurrentLmpEntries.forEach(function(e) {
                    const eSku = String(e.source_sku || sheinLmpCurrentSku || '');
                    if ('shein-' + String(e.slot) === String(id) && (!src || eSku === src)) e.ignored = ignored;
                });
                renderSheinLmpList(sheinCurrentLmpEntries);
                if (table && sheinLmpCurrentSku) {
                    const match = table.getData().find(r => String(r.sku) === String(sheinLmpCurrentSku) && !r.is_parent);
                    if (match) {
                        const l1 = LmpIgnore.l1(sheinCurrentLmpEntries, 'price');
                        const row = table.getRows().find(r => String(r.getData().sku) === String(sheinLmpCurrentSku) && !r.getData().is_parent);
                        if (row) row.update({ lmp_entries: sheinCurrentLmpEntries, lmp_price: l1 });
                    }
                }
            }
        });

        // After LMP add/delete, refresh the grid so linked-SKU merges stay correct.
        function sheinRefreshLmpAfterChange(sku) {
            if (!table) return;
            const currentSku = sku || sheinLmpCurrentSku;
            table.replaceData().then(function() {
                if (!currentSku) return;
                const match = table.getData().find(r => String(r.sku) === String(currentSku) && !r.is_parent);
                if (match) {
                    renderSheinLmpList(match.lmp_entries || []);
                }
            }).catch(function() {});
        }

        // Refresh the LMP cell of a given SKU row in the grid.
        function sheinUpdateLmpRow(sku, entries) {
            sheinRefreshLmpAfterChange(sku);
        }

        $(document).on('click', '.shein-view-lmp', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const sku = $(this).data('sku');
            let entries = [];
            // Prefer entries embedded on the link; fall back to the table row data.
            const raw = $(this).attr('data-lmp');
            if (raw) {
                try { entries = JSON.parse(raw); } catch (err) { entries = []; }
            }
            if ((!entries || entries.length === 0) && table) {
                const match = table.getData().find(r => String(r.sku) === String(sku) && !r.is_parent);
                if (match && Array.isArray(match.lmp_entries)) entries = match.lmp_entries;
            }
            sheinLmpCurrentSku = sku || '';
            document.getElementById('sheinLmpSku').textContent = sku || '';
            sheinResetLmpForm(sku || '');
            renderSheinLmpList(entries);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('sheinLmpModal')).show();
        });

        // Add or update a competitor LMP.
        $(document).on('submit', '#sheinAddLmpForm', function(e) {
            e.preventDefault();
            const sku = document.getElementById('sheinAddLmpSku').value.trim();
            const price = document.getElementById('sheinAddLmpPrice').value;
            const link = document.getElementById('sheinAddLmpLink').value.trim();
            const editSlot = sheinEditLmpSlot || document.getElementById('sheinEditLmpSlot').value;
            const isEdit = !!editSlot;
            if (!sku) { sheinLinksNotify('SKU is missing', 'error'); return; }
            if (!(parseFloat(price) > 0)) { sheinLinksNotify('Enter a valid price', 'error'); return; }

            const $btn = $('#sheinAddLmpBtn');
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> ' + (isEdit ? 'Updating...' : 'Adding...'));

            const payload = { sku: sku, price: price, link: link };
            if (isEdit) payload.slot = editSlot;

            $.ajax({
                url: isEdit ? '/shein/lmp/update' : '/shein/lmp/add',
                method: 'POST',
                data: payload,
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function(res) {
                    if (res && res.success) {
                        sheinResetLmpForm(sheinLmpCurrentSku);
                        sheinRefreshLmpAfterChange(sheinLmpCurrentSku);
                        sheinLinksNotify(isEdit ? 'LMP updated' : 'LMP added', 'success');
                    } else {
                        sheinLinksNotify((res && res.message) || (isEdit ? 'Error updating LMP' : 'Error adding LMP'), 'error');
                    }
                },
                error: function(xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message) || (isEdit ? 'Error updating LMP' : 'Error adding LMP');
                    sheinLinksNotify(msg, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false);
                    if (sheinEditLmpSlot) {
                        $btn.html('<i class="fa fa-save"></i> <span id="sheinAddLmpBtnText">Update</span>');
                    } else {
                        $btn.html('<i class="fa fa-plus"></i> <span id="sheinAddLmpBtnText">Add</span>');
                    }
                }
            });
        });

        // Edit a competitor LMP — load into the form above.
        $(document).on('click', '.shein-edit-lmp', function() {
            const $btn = $(this);
            sheinEnterEditLmpMode({
                slot: $btn.data('slot'),
                sku: $btn.attr('data-source-sku') || $btn.data('source-sku') || sheinLmpCurrentSku,
                price: $btn.data('price'),
                link: $btn.attr('data-link') || '',
            });
        });

        $(document).on('click', '#sheinCancelEditLmpBtn', function() {
            sheinResetLmpForm(sheinLmpCurrentSku);
        });

        // Delete a competitor LMP slot.
        $(document).on('click', '.shein-del-lmp', function() {
            const slot = $(this).data('slot');
            const sku = $(this).data('source-sku') || sheinLmpCurrentSku;
            if (!sku || !slot) return;
            if (!confirm('Remove this LMP entry?')) return;

            const $btn = $(this);
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');

            $.ajax({
                url: '/shein/lmp/delete',
                method: 'POST',
                data: { sku: sku, slot: slot },
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function(res) {
                    if (res && res.success) {
                        sheinResetLmpForm(sheinLmpCurrentSku);
                        sheinRefreshLmpAfterChange(sheinLmpCurrentSku);
                        sheinLinksNotify('LMP removed', 'success');
                    } else {
                        sheinLinksNotify((res && res.message) || 'Error removing LMP', 'error');
                        $btn.prop('disabled', false).html('<i class="fa fa-trash"></i>');
                    }
                },
                error: function(xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Error removing LMP';
                    sheinLinksNotify(msg, 'error');
                    $btn.prop('disabled', false).html('<i class="fa fa-trash"></i>');
                }
            });
        });

        $(document).on('click', '#sheinSaveLinksBtn', function() {
            if (!sheinEditLinksRow) return;
            const d = sheinEditLinksRow.getData();
            const sku = d.sku || '';
            const sellerLink = document.getElementById('sheinSellerLinkInput').value.trim();
            const buyerLink = document.getElementById('sheinBuyerLinkInput').value.trim();
            const $btn = $(this);
            $btn.prop('disabled', true).text('Saving...');

            $.ajax({
                url: "/shein/save-links",
                method: 'POST',
                data: {
                    sku: sku,
                    buyer_link: buyerLink,
                    seller_link: sellerLink
                },
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                success: function(res) {
                    if (res && res.success) {
                        sheinEditLinksRow.update({
                            'S Link': res.seller_link || '',
                            'B Link': res.buyer_link || ''
                        }).then(function() {
                            sheinEditLinksRow.reformat();
                        }).catch(function() {
                            sheinEditLinksRow.reformat();
                        });
                        sheinLinksNotify('Links saved', 'success');
                        bootstrap.Modal.getOrCreateInstance(document.getElementById(
                            'sheinEditLinksModal')).hide();
                    } else {
                        sheinLinksNotify((res && res.message) || 'Error saving links', 'error');
                    }
                },
                error: function(xhr) {
                    let msg = 'Error saving links';
                    if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                    sheinLinksNotify(msg, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).text('Save');
                }
            });
        });

        // NR / REQ dropdown — saves to shein_listing_statuses (same source as listing-shein)
        $(document).on('change', '.shein-nr-dropdown', function() {
            const $select = $(this);
            const sku = $select.data('sku');
            const value = $select.val();

            const rows = table ? table.searchRows('sku', '=', sku) : [];
            if (rows.length) {
                rows[0].update({ nr_req: value });
            }

            $.ajax({
                url: '/listing_shein/save-status',
                method: 'POST',
                data: {
                    _token: '{{ csrf_token() }}',
                    sku: sku,
                    nr_req: value
                },
                success: function(res) {
                    if (res && res.status === 'success') {
                        sheinLinksNotify(value === 'REQ' ? 'REQ updated' : 'NR updated', 'success');
                    } else {
                        sheinLinksNotify('Failed to save NR/REQ', 'error');
                    }
                },
                error: function() {
                    sheinLinksNotify('Failed to save NR/REQ for ' + sku, 'error');
                }
            });
        });
    </script>
@endsection
