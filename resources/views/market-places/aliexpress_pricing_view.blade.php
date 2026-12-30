@extends('layouts.vertical', ['title' => 'Aliexpress - Analytics', 'sidenav' => 'condensed'])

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

        /* Parent row – identical to shein-pricing / amazon_tabulator_view */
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

        .tabulator-paginator label {
            margin-right: 5px;
        }
        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0 !important;
        }
        #aliexpress-pricing-table .tabulator-calcs-top,
        #aliexpress-pricing-table .tabulator-calcs-holder {
            display: none !important;
        }

        /* ── DIL dropdown (identical to TikTok) ── */
        /* Compact filter / action bar so it fits in two rows. */
        #ae-filter-bar { gap: 4px !important; }
        #ae-filter-bar > select.form-select {
            width: 98px !important; font-size: 12px; padding: .2rem 1.3rem .2rem .4rem; background-position: right .35rem center;
        }
        #ae-filter-bar > #ae-inv-filter { width: 112px !important; }
        #ae-filter-bar > #ae-al30-filter { display: none !important; }
        #ae-filter-bar > #pricing-sku-search { max-width: 130px !important; font-size: 12px; padding: .2rem .4rem; }
        #ae-filter-bar .btn-sm { padding: .2rem .45rem; font-size: 12px; }
        #ae-filter-bar .ms-1, #ae-filter-bar .ms-2 { margin-left: 0 !important; }
        #ae-filter-bar #ae-target-roi-controls,
        #ae-filter-bar #ae-target-gpft-controls { padding: 2px 4px !important; gap: 3px !important; }
        #ae-filter-bar #ae-target-roi-controls label,
        #ae-filter-bar #ae-target-gpft-controls label { font-size: 11px; }
        #ae-filter-bar #ae-target-roi-controls input,
        #ae-filter-bar #ae-target-gpft-controls input { width: 46px !important; font-size: 12px; padding: .15rem .3rem; }
        .ae-manual-dropdown { position: relative; display: inline-block; }
        .ae-manual-dropdown .dropdown-menu {
            position: absolute; top: 100%; left: 0; z-index: 1050;
            display: none; min-width: 200px; padding: .5rem 0; margin: 0;
            background: #fff; border: 1px solid #dee2e6; border-radius: .375rem;
            box-shadow: 0 .125rem .25rem rgba(0,0,0,.075);
        }
        .ae-manual-dropdown.show .dropdown-menu { display: block; }
        .ae-dropdown-item {
            display: block; width: 100%; padding: .5rem 1rem; clear: both;
            font-weight: 400; color: #212529; text-decoration: none;
            background: transparent; border: 0; cursor: pointer; white-space: nowrap;
        }
        .ae-dropdown-item:hover { background: #e9ecef; }

        /* ── Status circles ── */
        .ae-sc { display:inline-block; width:12px; height:12px; border-radius:50%; margin-right:6px; border:1px solid #ddd; }
        .ae-sc.def    { background:#6c757d; }
        .ae-sc.red    { background:#dc3545; }
        .ae-sc.yellow { background:#ffc107; }
        .ae-sc.green  { background:#28a745; }
        .ae-sc.pink   { background:#e83e8c; }

        /* Summary badges — Amazon-style wrap + gap */
        #summary-stats .d-flex { gap: 8px !important; }
        #summary-stats .badge {
            font-size: 1rem;
            white-space: nowrap;
            box-sizing: border-box;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            font-weight: bold;
        }
        #summary-stats .ae-filter-badge.active-filter {
            outline: 3px solid #0d6efd;
            outline-offset: 2px;
            box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.35);
        }
        #aliexpress-push-cross-badge.active-filter {
            outline: 3px solid #ffc107;
            outline-offset: 2px;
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
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'aliexpress'])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'css', 'lmpIgnoreModal' => '#aeLmpModal'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'aliexpress'])
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Aliexpress - Analytics',
        'sub_title'  => '',
    ])

    <div class="row">
        <div class="col-12">
            @php
                $canAeApiSync = strtolower(trim((string) (auth()->user()->email ?? ''))) === 'software@5core.com';
            @endphp
            @if($canAeApiSync)
            <div class="card border-primary mb-3">
                <div class="card-header bg-primary bg-opacity-10 py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <strong><i class="fas fa-cloud-download-alt me-1"></i> AliExpress API sync</strong>
                        <span class="text-muted small ms-2">
                            <strong>Price</strong> → list price + AE stock into <code>aliexpress_pricing_prices</code>.
                            <strong>Orders</strong> → AL30 into <code>aliexpress_metric</code>.
                        </span>
                    </div>
                    <span class="badge bg-secondary" title="marketplace_percentages.percentage (marketplace = Aliexpress)">
                        Margin: {{ number_format((float) ($marginPercent ?? 89), 2) }}%
                    </span>
                </div>
                <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-primary" id="ae-sync-price-btn" title="Pull listed product price + stock from AliExpress API">
                        <i class="fas fa-tag"></i> Sync Price
                    </button>
                    <button type="button" class="btn btn-sm btn-success" id="ae-sync-orders-btn" title="Pull last 60 days of orders (AL30) from AliExpress API">
                        <i class="fas fa-shopping-cart"></i> Sync Orders
                    </button>
                    <button type="button" class="btn btn-sm btn-info" id="ae-sync-views-btn" title="Pull L30 page views + CVR from AliExpress API">
                        <i class="fas fa-eye"></i> Sync Views
                    </button>
                    <span id="ae-sync-api-status" class="small text-muted"></span>
                </div>
            </div>
            @endif

            <div class="card">
                <div class="card-body">

                    {{-- ── Row 1: Summary badges (Amazon order) ── --}}
                    <div id="summary-stats" class="mb-2 p-3 bg-light rounded">
                        <div class="d-flex flex-wrap gap-2" role="group" aria-label="Summary metrics">
                            <div id="analytics-cards">
                                <x-analytics-card title="L30 · Sales & Profit">
                                    <span class="badge bg-primary fs-6 p-2 ae-badge-chart ae-hover-chart" id="ae-total-sales-badge"
                                        data-metric="total_sales" style="color:#111;font-weight:700;cursor:pointer;"
                                        title="Click for daily trend">Sales: $0</span>
                                    <span class="badge bg-info fs-6 p-2 ae-badge-chart ae-hover-chart" id="ae-avg-gpft-badge"
                                        data-metric="avg_gpft" style="color:#111;font-weight:700;cursor:pointer;"
                                        title="L30 GPFT % = PFT ÷ Sales (same API orders as /aliexpress-tabulator). Click for daily trend.">GPFT: 0%</span>
                                    <span class="badge bg-success fs-6 p-2 ae-badge-chart ae-hover-chart" id="ae-total-profit-badge"
                                        data-metric="total_pft" style="color:#111;font-weight:700;cursor:pointer;"
                                        title="Click for daily trend">PFT: $0</span>
                                    <span class="badge fs-6 p-2 ae-badge-chart ae-hover-chart" id="ae-avg-roi-badge"
                                        data-metric="avg_roi"
                                        style="background-color:#6f42c1;color:#fff;font-weight:700;cursor:pointer;"
                                        title="L30 GROI % = PFT ÷ COGS (same API orders as /aliexpress-tabulator). Click for daily trend.">GROI: 0%</span>
                                </x-analytics-card>
                                <x-analytics-card title="Listing">
                                    <span class="badge bg-info fs-6 p-2 ae-badge-chart ae-hover-chart" id="ae-total-views-badge"
                                        data-metric="total_views" style="color:#111;font-weight:700;cursor:pointer;"
                                        title="Σ AliExpress L30 page views (API viewedCount)">Views: 0</span>
                                    <span class="badge bg-success fs-6 p-2 ae-badge-chart ae-hover-chart" id="ae-avg-cvr-badge"
                                        data-metric="cvr" style="color:#111;font-weight:700;cursor:pointer;"
                                        title="CVR = Σ outputOrder ÷ Σ L30 page views × 100 (API)">CVR: 0%</span>
                                    @include('partials.analytics-dil-badge', ['dilChannel' => 'aliexpress'])
                                </x-analytics-card>
                                <x-analytics-card title="Rows & Sold">
                                    <span class="badge bg-dark fs-6 p-2" id="ae-rows-count-badge"
                                        style="color:#fff;font-weight:700;"
                                        title="Number of rows currently shown (after filters)">Row: 0</span>
                                    <span class="badge bg-success fs-6 p-2 ae-hover-chart ae-filter-badge" id="ae-sold-pct-badge"
                                        data-metric="more_sold" data-filter="more_sold"
                                        style="color:#111;font-weight:700;cursor:pointer;"
                                        title="Click to filter AL30 &gt; 0 (INV &gt; 0). Click again to clear.">
                                        Sold &gt;0: <span id="ae-more-sold-count">0</span>
                                    </span>
                                    <span class="badge bg-danger fs-6 p-2 ae-hover-chart ae-filter-badge" id="ae-zero-sold-badge"
                                        data-metric="zero_sold" data-filter="zero_sold"
                                        style="color:#fff;font-weight:700;cursor:pointer;"
                                        title="Click to filter AL30 = 0 (INV &gt; 0). Click again to clear.">
                                        0 Sold: <span id="ae-zero-sold-count">0</span>
                                    </span>
                                </x-analytics-card>
                                <x-analytics-card title="Price & LMP Alerts">
                                    @include('partials.lmp-missing-badge', ['lmpBadgeId' => 'aliexpress-lmp-missing-badge', 'lmpChannelKey' => 'aliexpress'])
                                    @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'aliexpress-price-gt-lmp-badge', 'pglChannelKey' => 'aliexpress', 'pglPriceField' => 'price'])
                                    @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'aliexpress-price-lt80-lmp-badge', 'pltChannelKey' => 'aliexpress', 'pltPriceField' => 'price'])
                                    <span class="badge fs-6 p-2" id="aliexpress-blue-triangle-badge"
                                        style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                        title="Blue triangle: S PRC ≠ Price. Click to show only those rows. Click again to clear.">
                                        <i class="fas fa-exclamation-triangle"></i> 0</span>
                                    <span class="badge fs-6 p-2" id="aliexpress-push-cross-badge"
                                        style="background-color:#dc3545;color:#fff;font-weight:700;cursor:pointer;"
                                        title="Cross rows: Sprice is not live and SGROI is at or above Stop %. INV 0 and SGROI below Stop are excluded. Click to filter.">
                                        <i class="fa-solid fa-xmark"></i> 0</span>
                                    <x-analytics-push-price />
                                </x-analytics-card>
                            </div>
                        </div>
                    </div>

                    {{-- ── Row 2: Filter bar ── --}}
                    <div id="ae-filter-bar" class="d-flex flex-wrap align-items-center gap-2 mb-2">

                        {{-- Row type filter (All Rows / Parents / SKUs) – same as Amazon --}}
                    <select id="ae-row-type-filter" class="form-select form-select-sm" style="width:120px;">
                        <option value="all">All Rows</option>
                        <option value="parents">Parents</option>
                        <option value="skus" selected>SKUs</option>
                    </select>

                    {{-- Inventory filter --}}
                        <select id="ae-inv-filter" class="form-select form-select-sm" style="width:140px;">
                            <option value="all">All Inventory</option>
                            <option value="zero">0 Inventory</option>
                            <option value="more" selected>More than 0</option>
                        </select>

                        <select id="ae-sold-filter" class="form-select form-select-sm" style="width:120px;"
                            title="Filter by AliExpress sold (AL30). 0 sold / &gt; 0 sold require INV &gt; 0.">
                            <option value="all">Sold</option>
                            <option value="more">Sold &gt; 0</option>
                            <option value="zero">0 Sold</option>
                        </select>

                        {{-- GPFT% + CVR% (AliExpress API: outputOrder ÷ viewedCount) --}}
                        <select id="ae-gpft-filter" class="form-select form-select-sm" style="width:130px;">
                            <option value="all">GPFT%</option>
                            <option value="negative">Negative</option>
                            <option value="0-10">0–10%</option>
                            <option value="10-20">10–20%</option>
                            <option value="20-30">20–30%</option>
                            <option value="30-40">30–40%</option>
                            <option value="40-50">40–50%</option>
                            <option value="50plus">Above 50%</option>
                        </select>
                        <select id="ae-cvr-filter" class="form-select form-select-sm" style="width:130px;">
                            <option value="all">All CVR%</option>
                            <option value="0-0">0%</option>
                            <option value="0-2">0-2%</option>
                            <option value="2-4">2-4%</option>
                            <option value="4-7">4-7%</option>
                            <option value="7-13">7-13%</option>
                            <option value="13plus">13%+</option>
                        </select>

                        {{-- ROI% filter --}}
                        <select id="ae-roi-filter" class="form-select form-select-sm" style="width:130px;">
                            <option value="all">ROI%</option>
                            <option value="lt40">&lt; 40%</option>
                            <option value="40-75">40–75%</option>
                            <option value="75-125">75–125%</option>
                            <option value="gt125">125%+</option>
                        </select>

                        {{-- NROI% / NPFT% band filters (same bands as the colours; AliExpress has no Ads%, so NROI = GROI and NPFT = GPFT) --}}
                        <select id="ae-nroi-filter" class="form-select form-select-sm" style="width:130px;"
                            title="NROI% — same bands as the NROI% colours">
                            <option value="all">NROI%</option>
                            <option value="lt-40">&lt; 40%</option>
                            <option value="40-70">40–70%</option>
                            <option value="70-125">70–125%</option>
                            <option value="gte-125">≥ 125%</option>
                        </select>
                        <select id="ae-npft-filter" class="form-select form-select-sm" style="width:130px;"
                            title="NPFT% — same bands as the NPFT% colours">
                            <option value="all">NPFT%</option>
                            <option value="lte-10">≤ 10%</option>
                            <option value="10-20">10–20%</option>
                            <option value="20-33">20–33%</option>
                            <option value="gte-33">≥ 33%</option>
                        </select>

                        {{-- AL30 filter — hidden (badge removed; Sold % still uses AL30) --}}
                        <select id="ae-al30-filter" class="form-select form-select-sm" style="width:130px;display:none;" title="Excludes 0 inventory items">
                            <option value="all">AL30</option>
                            <option value="0">0</option>
                            <option value="0-10">1–10</option>
                            <option value="10plus">10+</option>
                        </select>

                        {{-- DIL% dropdown (identical to TikTok) --}}
                        <div class="ae-manual-dropdown">
                            <button class="btn btn-light btn-sm ae-dil-toggle" type="button" id="ae-dil-btn">
                                <span class="ae-sc def"></span>DIL%
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="ae-dropdown-item ae-dil-item active" href="#" data-color="all">
                                    <span class="ae-sc def"></span>All DIL</a></li>
                                <li><a class="ae-dropdown-item ae-dil-item" href="#" data-color="red">
                                    <span class="ae-sc red"></span>Red (&lt;25%)</a></li>
                                <li><a class="ae-dropdown-item ae-dil-item" href="#" data-color="green">
                                    <span class="ae-sc green"></span>Green (25–50%)</a></li>
                                <li><a class="ae-dropdown-item ae-dil-item" href="#" data-color="pink">
                                    <span class="ae-sc pink"></span>Pink (50%+)</a></li>
                            </ul>
                        </div>

                        {{-- SKU search --}}
                        <input type="text" id="pricing-sku-search" class="form-control form-control-sm"
                            style="max-width:220px;" placeholder="Search SKU...">

                        <button type="button" id="refresh-pricing-table" class="btn btn-sm btn-outline-primary" title="Refresh">
                            <i class="fa fa-refresh"></i>
                        </button>
                        <button type="button" id="ae-push-price-btn" class="btn btn-sm btn-dark"
                            title="Push each selected SKU's SPRICE (or Price if no SPRICE) live to AliExpress">
                            <i class="fas fa-cloud-upload-alt"></i> Ali
                        </button>
                        <button type="button" id="export-pricing-btn" class="btn btn-sm btn-success" title="Export CSV">
                            <i class="fas fa-file-csv"></i>
                        </button>
                        @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'aliexpress'])
                        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'aliexpress'])
                        @include('partials.aliexpress-zero-sold-automation', ['zsPart' => 'button'])
                        <a href="{{ route('aliexpress.lmp') }}" class="btn btn-sm btn-outline-info">
                            <i class="fas fa-table"></i> LMP sheet
                        </a>

                        {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view). Acts on the rows ticked in the left checkbox column. --}}
                        <div class="btn-group ms-2">
                            <button type="button" id="ae-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                                <i class="fas fa-percent"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end" id="ae-price-pct-dropdown">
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
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'aliexpress', 'amzRuleMode' => 'dec'])
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'aliexpress', 'amzRuleMode' => 'inc'])
                        <button id="clear-sprice-btn" class="btn btn-sm btn-danger" title="Clear SPRICE for selected SKUs (use the left checkbox column)" aria-label="Clear SPRICE"><i class="fas fa-eraser"></i></button>
                        <span id="ae-discount-container" class="ms-1" style="display:none;">
                            <span class="d-inline-flex align-items-center gap-1">
                                <span id="ae-discount-type-wrap">
                                    <select id="ae-discount-type" class="form-select form-select-sm" style="width:110px;">
                                        <option value="percentage">Percent (%)</option>
                                        <option value="value">Value ($)</option>
                                    </select>
                                </span>
                                <label id="ae-discount-input-label" for="ae-discount-input" class="form-label mb-0 small fw-bold text-nowrap d-none">Value:</label>
                                <input type="number" id="ae-discount-input" class="form-control form-control-sm" step="0.01" style="width:120px;" placeholder="Enter %">
                                <button type="button" id="ae-apply-discount-btn" class="btn btn-sm btn-primary">Apply</button>
                                <span id="ae-selected-skus-count" class="small text-muted text-nowrap"></span>
                            </span>
                        </span>

                        {{-- Target ROI% / GPFT% — Amazon-style 🎯 + icon-only Apply --}}
                        <div class="d-inline-flex align-items-center gap-1 ms-2 p-1 border rounded bg-light"
                            id="ae-target-roi-controls"
                            title="Target ROI% — sets S PRC = (LP × (1 + Target ROI%/100) + Ship) / margin on every checked row (back-solves so SROI column equals the target)">
                            <label for="ae-target-roi-input" class="form-label mb-0 small fw-bold text-nowrap">
                                <span style="font-size:1em;" aria-hidden="true">🎯</span> SGROI:
                            </label>
                            <input type="number" id="ae-target-roi-input" class="form-control form-control-sm text-end"
                                placeholder="30" step="0.1" style="width: 56px;"
                                title="Target ROI% applied to all checked rows when you click Apply">
                            <button id="ae-apply-target-roi-btn" class="btn btn-sm btn-primary" type="button"
                                title="Compute & save S PRC = (LP × (1 + Target ROI%/100) + Ship) / margin for every checked row">
                                <i class="fas fa-calculator"></i>
                            </button>
                        </div>

                        <div class="d-inline-flex align-items-center gap-1 ms-2 p-1 border rounded bg-light"
                            id="ae-target-gpft-controls"
                            title="Target GPFT% — sets S PRC = (LP + Ship) / (margin − Target GPFT%/100) on every checked row (back-solves so SGPFT column equals the target)">
                            <label for="ae-target-gpft-input" class="form-label mb-0 small fw-bold text-nowrap">
                                <span style="font-size:1em;" aria-hidden="true">🎯</span> GPFT%:
                            </label>
                            <input type="number" id="ae-target-gpft-input" class="form-control form-control-sm text-end"
                                placeholder="30" step="0.1" style="width: 56px;"
                                title="Target GPFT% applied to all checked rows when you click Apply. Must be less than each row's take-home margin.">
                            <button id="ae-apply-target-gpft-btn" class="btn btn-sm btn-primary" type="button"
                                title="Compute & save S PRC = (LP + Ship) / (margin − Target GPFT%/100) for every checked row">
                                <i class="fas fa-calculator"></i>
                            </button>
                        </div>

                        {{-- Column Visibility Dropdown (persists in channel_tabulator_column_settings, channel='aliexpress_pricing') --}}
                        <div class="dropdown d-inline-block ms-2">
                            <button class="btn btn-sm btn-secondary" type="button"
                                id="ae-column-visibility-dropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
                                title="Columns">
                                <i class="fa fa-eye"></i>
                            </button>
                            <ul class="dropdown-menu" aria-labelledby="ae-column-visibility-dropdown"
                                id="ae-column-dropdown-menu">
                                {{-- Populated by JS --}}
                            </ul>
                        </div>

                        <!-- Play / Pause parent navigation -->
                        <div class="btn-group align-items-center ms-2" role="group" aria-label="Parent navigation">
                            <button type="button" id="play-backward" class="btn btn-sm btn-light rounded-circle shadow-sm" title="Previous parent" disabled>
                                <i class="fas fa-step-backward"></i>
                            </button>
                            <button type="button" id="play-auto" class="btn btn-sm btn-primary rounded-circle shadow-sm" title="Start parent navigation">
                                <i class="fas fa-play"></i>
                            </button>
                            <button type="button" id="play-pause" class="btn btn-sm btn-warning rounded-circle shadow-sm" style="display: none;" title="Stop navigation and show all">
                                <i class="fas fa-pause"></i>
                            </button>
                            <button type="button" id="play-forward" class="btn btn-sm btn-light rounded-circle shadow-sm" title="Next parent" disabled>
                                <i class="fas fa-step-forward"></i>
                            </button>
                        </div>
                    </div>

                    <div id="aliexpress-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column;">
                        <div id="aliexpress-pricing-table" data-ae-hide-parents="1" style="flex: 1;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Badge Trend Chart Modal – matches Amazon tabulator view UI --}}
    <div class="modal fade p-0" id="aeBadgeChartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size:13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="aeBadgeChartTitle">Aliexpress – Badge Trend</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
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
                    <!-- Line chart + stat panel -->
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
                                <div id="aeBadgeMedian"  style="font-size:13px;font-weight:700;color:#6c757d;">–</div>
                            </div>
                            <div style="text-align:center;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#198754;margin-bottom:1px;">Lowest</div>
                                <div id="aeBadgeLowest"  style="font-size:13px;font-weight:700;color:#198754;">–</div>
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

    <div class="modal fade" id="aeLmpModal" tabindex="-1" aria-labelledby="aeLmpModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="aeLmpModalLabel"><i class="fas fa-link me-2"></i>LMP for <span id="aeLmpModalSku"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="border rounded p-3 mb-3 bg-light">
                        <h6 class="mb-3"><i class="fas fa-plus text-success me-1"></i> Add New LMP</h6>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-2">
                                <label class="form-label small mb-0">Price <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="aeLmpNewPrice" placeholder="e.g. 29.99">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-0">Shipping</label>
                                <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="aeLmpNewShip" placeholder="0.00">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small mb-0">Product Link</label>
                                <input type="text" class="form-control form-control-sm" id="aeLmpNewLink" placeholder="https://...">
                            </div>
                            <div class="col-md-3 d-flex gap-1">
                                <button type="button" class="btn btn-sm btn-primary" id="aeLmpAddRowBtn"><i class="fas fa-plus me-1"></i> Add LMP</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="aeLmpClearFormBtn" title="Clear form"><i class="fas fa-undo"></i></button>
                            </div>
                        </div>
                    </div>
                    <h6 class="mb-2">LMP List</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" id="aeLmpListTable">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th title="Displayed price is item price + shipping">Price</th>
                                    <th style="width: 90px;">Ship</th>
                                    <th>Link</th>
                                    <th class="text-center" style="width: 70px;" title="Ignore for L1">Ignore</th>
                                    <th style="width: 80px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="aeLmpEntriesContainer"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <span id="aeLmpAutosaveStatus" class="me-auto small text-muted">Changes save automatically</span>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Std Prc editor (magnifying glass) — same as /amazon-tabulator-view. Std GROI% / Std GPFT% follow the typed price. -->
    <div class="modal fade" id="stdPrcEditModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 720px;">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title mb-0">Std Price — <span id="stdPrcEditSku"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 align-items-end">
                        <div class="col-4">
                            <label class="form-label mb-1 small fw-bold" for="stdPrcEditInput">Std Prc</label>
                            <input type="number" class="form-control form-control-sm text-end fw-bold" id="stdPrcEditInput"
                                step="0.01" min="0.01" placeholder="0.00" autocomplete="off">
                        </div>
                        <div class="col-4">
                            <div class="form-label mb-1 small fw-bold">Std NROI%</div>
                            <div id="stdPrcEditNroi" class="form-control form-control-sm bg-light fw-bold text-center" title="((Std Prc × margin − ship − LP) / LP) × 100 (no Ads% on AliExpress)">—</div>
                        </div>
                        <div class="col-4">
                            <div class="form-label mb-1 small fw-bold">Std NPFT%</div>
                            <div id="stdPrcEditNpft" class="form-control form-control-sm bg-light fw-bold text-center" title="((Std Prc × margin − ship − LP) / Std Prc) × 100 (no Ads% on AliExpress)">—</div>
                        </div>
                    </div>
                    <div class="row g-2 mt-2">
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg GPFT%</div>
                            <div id="stdPrcAvgGpft" class="form-control form-control-sm bg-light fw-bold text-center" title="Avg GPFT% from Pricing Master CVR">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg GROI%</div>
                            <div id="stdPrcAvgGroi" class="form-control form-control-sm bg-light fw-bold text-center" title="Avg GROI% from Pricing Master CVR">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg NPFT%</div>
                            <div id="stdPrcAvgNpft" class="form-control form-control-sm bg-light fw-bold text-center" title="Avg NPFT% from Pricing Master CVR">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg NROI%</div>
                            <div id="stdPrcAvgNroi" class="form-control form-control-sm bg-light fw-bold text-center" title="Avg NROI% from Pricing Master CVR">—</div>
                        </div>
                    </div>
                    <div class="row g-2 mt-1">
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">OV LMP</div>
                            <div id="stdPrcOvLmp" class="form-control form-control-sm bg-light fw-bold text-center" title="Lowest LMP across Amazon, eBay, Temu, and Google">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg LMP</div>
                            <div id="stdPrcAvgLmp" class="form-control form-control-sm bg-light fw-bold text-center" title="Average LMP across Amazon, eBay, Temu, and Google">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">My LMP</div>
                            <div id="stdPrcMyLmp" class="form-control form-control-sm bg-light fw-bold text-center" title="Manual My LMP">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Diff</div>
                            <div id="stdPrcDiff" class="form-control form-control-sm fw-bold text-center" title="(Avg LMP − Avg Price) / Avg Price">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg Price</div>
                            <div id="stdPrcAvgPrice" class="form-control form-control-sm bg-light fw-bold text-center" title="Avg Price from Pricing Master CVR">—</div>
                        </div>
                    </div>
                    <div class="form-text mt-2">Saves Std Prc for this SKU and its Sku Link LMP siblings. Avg and LMP figures match LMP Overall.</div>
                    <div class="small mt-1" id="stdPrcEditMsg"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary btn-sm" id="stdPrcEditSave">Save</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Links Modal -->
    <div class="modal fade" id="aeEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="aeEditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="aeSellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="aeBuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="aeSaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'aliexpress'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'aliexpress'])
    @include('partials.aliexpress-zero-sold-automation', ['zsPart' => 'modal'])
@include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'aliexpress', 'amzRuleMode' => 'dec'])
@include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'aliexpress', 'amzRuleMode' => 'inc'])
@endsection

@section('script-bottom')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    <script>
        // S PRC is saved + pushed by the server (aliexpress:sprc-dil-auto-push). The page only shows it.
        window.CH_STD_SERVER_OWNED = true;
        // A clearance SKU is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in both modes; the cell shows the price and a red C.
        window.CH_CLEARANCE_KEEPS_RULES = true;
        // The SNROI% column here is SGROI (no Ads%), so the SNROI Cap in Std prc vs dil judges the same number.
        window.CH_PROMO_ADS_FN = function() { return 0; };
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'aliexpress'])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'script'])
        // AliExpress has no "Stop < N%" control on this page and the server job has no SGROI stop, so Sprc Dil must not skip SKUs for it.
        window.aeStopLowSgroi = false;
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'aliexpress'])
        @include('partials.aliexpress-zero-sold-automation', ['zsPart' => 'script'])
        @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
        @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'aliexpress', 'temuRuleLiveLabel' => 'Price'])
        let table = null;
        let allTableData = [];
        let summaryDataCache = [];
        let aeLmpModalSku = '';
        let aeL30OrderBadges = null;

        function aePaintOrderGpftGroi() {
            if (!aeL30OrderBadges) return;
            $('#ae-avg-gpft-badge').text(
                'GPFT: ' + Math.round(parseFloat(aeL30OrderBadges.pft_percentage) || 0) + '%'
            );
            $('#ae-avg-roi-badge').text(
                'GROI: ' + Math.round(parseFloat(aeL30OrderBadges.roi_percentage) || 0) + '%'
            );
        }

        function aeLoadOrderBadgeStats() {
            $.ajax({
                url: '{{ route("aliexpress.tabulator.badges") }}',
                type: 'GET',
                success: function(response) {
                    if (response && response.success && response.l30) {
                        aeL30OrderBadges = response.l30;
                        aePaintOrderGpftGroi();
                    }
                }
            });
        }

        function aeNotify(msg, type) {
            if (window.toastr) {
                if (type === 'warning') toastr.warning(msg);
                else if (type === 'error') toastr.error(msg);
                else toastr.success(msg);
                return;
            }
            let c = document.getElementById('aeNotifyToastContainer');
            if (!c) {
                c = document.createElement('div');
                c.id = 'aeNotifyToastContainer';
                c.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;';
                document.body.appendChild(c);
            }
            const t = document.createElement('div');
            const bg = type === 'error' ? '#dc3545' : (type === 'warning' ? '#fd7e14' : '#198754');
            t.style.cssText = 'min-width:220px;max-width:340px;color:#fff;background:' + bg + ';padding:12px 16px;border-radius:6px;box-shadow:0 4px 12px rgba(0,0,0,0.18);font-size:14px;opacity:0;transition:opacity .25s ease;';
            t.textContent = msg;
            c.appendChild(t);
            requestAnimationFrame(function() { t.style.opacity = '1'; });
            setTimeout(function() { t.style.opacity = '0'; setTimeout(function() { t.remove(); }, 300); }, 2600);
        }

        // Badge-click filter flags (identical to TikTok pattern)
        let aeZeroSoldActive = false;
        let aeMoreSoldActive = false;
        let priceGtLmpFilterActive = false;
        let priceLt80LmpFilterActive = false;
        let lmpMissingFilterActive = false;
        let blueTriangleFilterActive = false;
        let aePushCrossFilterActive = false;
        let aeBadgeHoverTimer = null;

        function aeEntryIsIgnored(e) {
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
        function aeLmpEntryShip(e) {
            if (!e) return 0;
            const raw = (e.ship != null && e.ship !== '') ? e.ship
                : ((e.delivery != null && e.delivery !== '') ? e.delivery : e.shipping_cost);
            const n = parseFloat(raw);
            return n > 0 ? n : 0;
        }
        function aeLmpEntryLanded(e) {
            const p = parseFloat(e && e.price);
            if (!(p > 0)) return 0;
            return Math.round((p + aeLmpEntryShip(e)) * 100) / 100;
        }
        function aeLmpLowestFromEntries(entries) {
            let min = null;
            let link = null;
            let ignoredMin = null;
            (entries || []).forEach(function(e) {
                const landed = aeLmpEntryLanded(e);
                if (!(landed > 0)) return;
                if (aeEntryIsIgnored(e)) {
                    if (ignoredMin === null || landed < ignoredMin) ignoredMin = landed;
                    return;
                }
                if (min === null || landed < min) {
                    min = landed;
                    link = e.link || link;
                }
            });
            return { lmp: min, lmp_link: link, ignored_price: ignoredMin };
        }
        function aeEffectiveLmp(row) {
            if (!row) return 0;
            const entries = Array.isArray(row.lmp_entries) ? row.lmp_entries : [];
            if (entries.length) {
                const extra = aeLmpLowestFromEntries(entries);
                return extra.lmp > 0 ? extra.lmp : 0;
            }
            return parseFloat(row.lmp_price || row.lmp || row.LMP) || 0;
        }
        /** Same yellow chip for live GROI/GPFT cells and saved SGROI/SGPFT/SNROI/SNPFT. */
        function aePctStyle(color) {
            if (window.MetricPctColors && typeof MetricPctColors.styleForCellColor === 'function') {
                return MetricPctColors.styleForCellColor(color);
            }
            if (color === '#ffc107') {
                return 'color:#000;background-color:#ffc107;font-weight:700;padding:1px 5px;border-radius:3px;';
            }
            return 'color:' + color + ';font-weight:600;';
        }
        /** Same GROI / GPFT bands as /amazon-tabulator-view (MetricPctColors). */
        function aeRoiColor(v) {
            if (window.MetricPctColors) return MetricPctColors.groiColor(v);
            return v < 60 ? '#dc3545' : v < 90 ? '#ffc107' : v < 150 ? '#28a745' : '#e83e8c';
        }
        function aeGpftColor(v) {
            if (window.MetricPctColors) return MetricPctColors.gpftColor(v);
            return v <= 20 ? '#dc3545' : v < 30 ? '#ffc107' : v < 43 ? '#28a745' : '#4e0dab';
        }
        function aePctHtml(v, kind, extra) {
            extra = extra || {};
            const tip = extra.title ? (' title="' + String(extra.title).replace(/"/g, '&quot;') + '"') : '';
            const style = (window.MetricPctColors && MetricPctColors.styleFor(kind === 'gpft' ? 'gpft' : 'groi', v))
                || aePctStyle(kind === 'gpft' ? aeGpftColor(v) : aeRoiColor(v));
            return '<span' + tip + ' style="' + style + '">' + Math.round(v) + '%</span>';
        }

        /** Saved S PRC (what the server holds). */
        function aeSavedSprice(data) {
            if (!data || data.is_parent) return 0;
            if (typeof chPromoTableSprice === 'function') {
                const saved = Number(chPromoTableSprice(data)) || 0;
                if (saved > 0) return saved;
            }
            const sprice = parseFloat(data.sprice || data.SPRICE) || 0;
            return sprice > 0 ? Math.round(sprice * 100) / 100 : 0;
        }
        function aeSpriceRule() {
            return (typeof window.spriceActiveRule === 'function') ? window.spriceActiveRule() : 'std';
        }
        /** LMP (lowest landed, non-ignored) for the caps and the hover. */
        function aeRowLmp(data) {
            const n = aeEffectiveLmp(data);
            return n > 0 ? Math.round(n * 100) / 100 : 0;
        }
        /** AliExpress has no A Price / Amz cap. */
        function aeAmzPrice() { return 0; }
        /** SGROI at a price with the AE take-home %, LP and Ship: ((price x margin - LP - Ship) / LP) x 100. null without LP or price. */
        function aeSgroiAtPrice(data, price) {
            const p = parseFloat(price);
            const lp = (typeof chPromoLp === 'function') ? Number(chPromoLp(data)) : (parseFloat(data && data.lp) || 0);
            if (!(p > 0) || !(lp > 0)) return null;
            const ship = (typeof chPromoShipCost === 'function') ? Number(chPromoShipCost(data)) : (parseFloat(data && data.ship) || 0);
            const margin = (typeof chPromoTakehomeMargin === 'function') ? Number(chPromoTakehomeMargin(data)) : (parseFloat(data && data._margin) || 0.89);
            return ((p * margin - lp - ship) / lp) * 100;
        }
        /** Sprc Dil price before the LMP cap and the Std Prc maximum: Dil slab + Diff points, with Ship. 0 when the rule gives none. */
        function aeDilRawSprice(data) {
            if (typeof ebayDilGroiMetaForRow !== 'function') return 0;
            const meta = ebayDilGroiMetaForRow(data);
            const n = meta ? Number(meta.rawSprc > 0 ? meta.rawSprc : meta.sprc) : 0;
            return n > 0 ? Math.round(n * 100) / 100 : 0;
        }
        /**
         * LMP cap, same as /amazon-tabulator-view: price at/above LMP and SNROI at LMP >= 20% -> S PRC = LMP x (1 - x%).
         * x = the SKU's Dil band (Sprc Dil modal, LMP cap table) for Sprc Dil; 0 for Std prc vs dil (S PRC = LMP).
         */
        function aeApplyLmpCap(data, price, reducePct) {
            let out = Math.round((parseFloat(price) || 0) * 100) / 100;
            if (!(out > 0)) return 0;
            const lmp = aeRowLmp(data);
            if (lmp > 0 && out + 0.0001 >= lmp) {
                const sg = aeSgroiAtPrice(data, lmp);
                if (sg === null || sg >= 20) {
                    const pct = isFinite(Number(reducePct)) ? Number(reducePct) : 0;
                    out = Math.round(lmp * (1 - pct / 100) * 100) / 100;
                }
            }
            return out;
        }
        /** Sprc Dil switch ON: the Dil price, the LMP cap by Dil band, then Std Prc as the maximum. */
        function aeCapDilSprice(data, raw) {
            const pct = (typeof window.ebayLmpReducePctForRow === 'function') ? Number(window.ebayLmpReducePctForRow(data)) : 3;
            let out = aeApplyLmpCap(data, raw, isFinite(pct) ? pct : 3);
            const std = parseFloat(data && data.STANDARD_PRICE) || 0;
            if (std > 0 && out > std + 0.0001) out = Math.round(std * 100) / 100;
            return out;
        }
        /** The rule price of the ON switch, with its caps, worked out live. 0 while the rules are loading or the row has none. */
        function aeLiveRuleSprice(data) {
            if (!data || data.is_parent) return 0;
            try {
                // Both switches OFF: no rule prices anything, the saved S PRC stays as it is.
                if (aeSpriceRule() === 'none') return 0;
                // Clearance (Inv days clearance = YES): only the Clearance Target NROI% prices it, in either mode. No slab, Diff, LMP or Std rule.
                if (window.chStdIsClearance && window.chStdIsClearance(data)) {
                    return typeof window.ebayClearancePriceForRow === 'function' ? (Number(window.ebayClearancePriceForRow(data)) || 0) : 0;
                }
                if (aeSpriceRule() === 'dil') {
                    if (window._ebayDilRulesLoaded !== true) return 0;
                    if (typeof ebayDilGroiMetaForRow !== 'function') return 0;
                    const meta = ebayDilGroiMetaForRow(data);
                    if (!meta) return 0;
                    // Dil above every slab (INV > 0): Std Prc, or LMP when Std Prc is above LMP. Already worked out in the meta.
                    if (meta.outOfSlabStd) return meta.sprc > 0 ? Math.round(Number(meta.sprc) * 100) / 100 : 0;
                    const raw = aeDilRawSprice(data);
                    return raw > 0 ? aeCapDilSprice(data, raw) : 0;
                }
                if (window.__chStdSettled !== true) return 0;
                if (typeof window.chStdPriceForRow === 'function') {
                    const std = Number(window.chStdPriceForRow(data)) || 0;
                    if (std > 0) return aeApplyLmpCap(data, std, 0);
                }
            } catch (e) { /* rules not loaded yet */ }
            return 0;
        }
        window.aeLiveRuleSprice = aeLiveRuleSprice;
        /** Shared with partials/sprice-rule-switch, which clears this Set when the ON rule is switched. */
        function aeSpriceClearedSet() {
            return window.amzSpriceClearedSkus || (window.amzSpriceClearedSkus = new Set());
        }
        function aeIsSpriceCleared(data) {
            const set = window.amzSpriceClearedSkus;
            if (!set || !set.size || !data) return false;
            return set.has(String(data.sku || '').trim().toUpperCase());
        }
        /** Live rule price first (so a switch or rule edit repaints at once), else the saved S PRC. */
        function aeRuleSpriceRaw(data) {
            if (!data || data.is_parent) return 0;
            // A SKU under clearance is priced by the Clearance Target NROI% only (aeLiveRuleSprice); until the rules load, the saved S PRC.
            // SKUs cleared with the Clear SPRICE button stay blank until a rule switch (partial clears the set) or reload.
            if (aeIsSpriceCleared(data)) return 0;
            const live = aeLiveRuleSprice(data);
            if (live > 0) return live;
            return aeSavedSprice(data);
        }
        function aeShownSprice(data) { return aeRuleSpriceRaw(data); }
        /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
        function aeDiffCfgNow() {
            const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
            return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
        }
        /** Std Diff % = (Std Prc - Price) / Price x 100, same as /amazon-tabulator-view. null when either is missing. */
        function aeStdPrcDiffPct(rowData) {
            if (!rowData || rowData.is_parent) return null;
            const std = parseFloat(rowData.STANDARD_PRICE) || 0;
            const price = parseFloat(rowData.price) || 0;
            if (!(std > 0) || !(price > 0)) return null;
            return ((std - price) / price) * 100;
        }
        /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
        function aeRenderStdPrcDiff(el, rowData) {
            const pct = aeStdPrcDiffPct(rowData);
            let html = '';
            let bg = '';
            let color = '';
            if (pct !== null) {
                if (pct > aeDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
        // The Sprc Dil Diff rule reads Std Prc and the AliExpress price from these two columns.
        window.ebayDiffStdPrice = function(d) { return parseFloat(d && d.STANDARD_PRICE) || 0; };
        window.ebayDiffLivePrice = function(d) { return parseFloat(d && d.price) || 0; };
        /** Repaint every S PRC dependent cell from the rule now ON (switch, or a rule edit). No row writes, no scroll jump. */
        function aeRefreshSpriceCells() {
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
        window.aeRefreshSpriceCells = aeRefreshSpriceCells;
        // Switch Sprc Dil <-> Std prc vs dil: repaint at once from the ON rule. The server saves the same S PRC right after the response.
        window.spriceOnRuleSwitched = function() {
            aeRefreshSpriceCells();
            const rule = aeSpriceRule();
            if (typeof aeNotify === 'function') aeNotify(rule === 'none' ? 'S PRC rules are OFF, S PRC is left as it is' : 'S PRC now follows ' + (rule === 'dil' ? 'Sprc Dil' : 'Std prc vs dil'));
        };
        // A Sprc Dil edit (slab, Diff, LMP cap) was saved: the cells repaint from the new rule; the server saves it too.
        window.ebayOnDilRulesSaved = function() { aeRefreshSpriceCells(); };
        // Rules load after the first paint: repaint once so no S PRC stays blank.
        $(document).on('chStd:settled', function() { aeRefreshSpriceCells(); });
        function aeShouldCapSpriceToLmp(data) {
            if (typeof chPromoShouldCapSpriceToLmp === 'function') {
                return chPromoShouldCapSpriceToLmp(data);
            }
            return !(typeof chPromoIsZeroSoldRow === 'function' && chPromoIsZeroSoldRow(data));
        }
        /** Visible S PRC = saved SPRICE (same $ as the cell / DB). Dil is the Sprc Dil column. */
        function aeVisibleSprice(data) {
            return aeRuleSpriceRaw(data);
        }
        function aeSpriceMetrics(data, spriceOpt) {
            const sprice = spriceOpt != null ? Number(spriceOpt) : aeVisibleSprice(data);
            if (!(sprice > 0)) return { sgpft: 0, sroi: 0, sgpftRaw: null, sroiRaw: null };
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
            // Same formulas as /amazon-tabulator-view (margin = AliExpress channel margin).
            // *Raw values are unrounded so colour bands match Amazon (it colours the raw %).
            const sgpftRaw = ((sprice * margin - ship - lp) / sprice) * 100;
            const sroiRaw = lp > 0 ? ((sprice * margin - lp - ship) / lp) * 100 : null;
            return {
                sgpft: Math.round(sgpftRaw),
                sroi: sroiRaw === null ? 0 : Math.round(sroiRaw),
                sgpftRaw: sgpftRaw,
                sroiRaw: sroiRaw
            };
        }
        /** Live GROI / GPFT at a price — same formula as amazonComputeGroiAt / amazonComputeGpftAt. */
        function aeComputeAt(price, data) {
            const p = parseFloat(price);
            if (!data || !(p > 0)) return { groi: null, gpft: null };
            const lp = parseFloat(data.lp) || 0;
            const ship = parseFloat(data.ship) || 0;
            const mRaw = parseFloat(data._margin);
            const margin = (isFinite(mRaw) && mRaw > 0) ? mRaw : 0.80;
            const gpft = ((p * margin - ship - (lp > 0 ? lp : 0)) / p) * 100;
            const groi = lp > 0 ? ((p * margin - ship - lp) / lp) * 100 : null;
            return { groi: groi, gpft: gpft };
        }
        function aePrepareSpriceToSave(data, sprice) {
            let shown = Number(sprice) || 0;
            if (!(shown > 0)) shown = aeVisibleSprice(data) || parseFloat(data && data.price) || 0;
            if (shown > 0 && window.SpriceLmpCap && aeShouldCapSpriceToLmp(data)) {
                const cap = SpriceLmpCap.apply(data, shown, aeEffectiveLmp);
                if (cap && cap.shown > 0) shown = Math.round(cap.shown * 100) / 100;
            } else if (shown > 0) {
                shown = Math.round(shown * 100) / 100;
            }
            const m = aeSpriceMetrics(data, shown);
            return { sprice: shown, sgpft: m.sgpft, sroi: m.sroi };
        }
        function aeSkuDilPct(data) {
            const inv = parseFloat(data && data.inv) || 0;
            const ov = parseFloat(data && data.ov_l30) || 0;
            if (inv > 0) return (ov / inv) * 100;
            const stored = parseFloat(data && data.dil_percent);
            return Number.isFinite(stored) ? stored : 0;
        }
        function aeRowSpriceForAlert(data) {
            const visible = aeVisibleSprice(data);
            if (visible > 0) return visible;
            return aeStoredSprice(data);
        }
        function aeStoredSprice(data) {
            return Math.round((parseFloat(data && (data.sprice || data.SPRICE)) || 0) * 100) / 100;
        }
        function aeSpricePushed(data) {
            if (!data || data.is_parent) return false;
            const stored = aeStoredSprice(data);
            const live = parseFloat(data.price) || 0;
            if (stored > 0 && live > 0 && Math.round(stored * 100) === Math.round(live * 100)) return true;
            const visible = aeVisibleSprice(data);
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
        function aeNormSku(sku) {
            return String(sku || '').replace(/[\u00A0\u202F]/g, ' ').replace(/\s+/g, ' ').trim().toUpperCase();
        }
        function aeReformatPushRow(row) {
            if (!row || typeof row.reformat !== 'function') return;
            try { row.reformat(); } catch (e) { /* ignore */ }
        }
        function aeWalkTableRows(fn) {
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
                if (typeof table !== 'undefined' && table && typeof table.getRows === 'function') {
                    walk(table.getRows());
                }
            } catch (e) { /* ignore */ }
        }
        function aeApplyPushPatchToSku(sku, patch) {
            const want = aeNormSku(sku);
            if (!want || !patch) return;
            const price = parseFloat(patch.price != null ? patch.price : patch.SPRICE_PUSHED_VALUE);
            const full = Object.assign({}, patch);
            if (full.SPRICE_STATUS === 'pushed' && price > 0) {
                if (full.price == null) full.price = price;
                if (full.sprice == null) full.sprice = price;
                if (full.SPRICE == null) full.SPRICE = price;
                if (full.SPRICE_PUSHED_VALUE == null) full.SPRICE_PUSHED_VALUE = price;
            }
            full._push = String(full.SPRICE_STATUS || 'updated') + ':' + (price > 0 ? price : Date.now());
            const walkData = function(arr) {
                if (!Array.isArray(arr)) return;
                arr.forEach(function(row) {
                    if (!row) return;
                    if (aeNormSku(row.sku) === want) Object.assign(row, full);
                    if (Array.isArray(row._children)) walkData(row._children);
                });
            };
            walkData(typeof aeFullTableData !== 'undefined' ? aeFullTableData : null);
            walkData(typeof allTableData !== 'undefined' ? allTableData : null);
            aeWalkTableRows(function(row) {
                const d = (typeof row.getData === 'function') ? (row.getData() || {}) : {};
                if (aeNormSku(d.sku) !== want) return;
                try {
                    const p = row.update(full);
                    if (p && typeof p.then === 'function') {
                        p.then(function() { aeReformatPushRow(row); }).catch(function() { aeReformatPushRow(row); });
                    } else {
                        aeReformatPushRow(row);
                    }
                } catch (e) {
                    aeReformatPushRow(row);
                }
            });
            if (typeof updateSummary === 'function') {
                try { updateSummary(); } catch (e) { /* ignore */ }
            }
        }
        window.aeApplyPushPatchToSku = aeApplyPushPatchToSku;
        function aePushablePrice(data) {
            return aeVisibleSprice(data) || aeStoredSprice(data) || 0;
        }
        window.aeVisibleSprice = aeVisibleSprice;
        window.aePushablePrice = aePushablePrice;
        function aeHasPushCross(data) {
            if (!data || data.is_parent) return false;
            if (aeSpricePushed(data)) return false;
            const price = aePushablePrice(data);
            if (!(price > 0)) return false;
            return true;
        }
        function aeRowSgroi(data) {
            return aeSpriceMetrics(data).sroi;
        }
        function aeHasBlueTriangle(data) {
            if (!data || aeIsParentRow(data)) return false;
            if (!(parseFloat(data.INV != null ? data.INV : data.inv) > 0)) return false;
            const sprice = aeRowSpriceForAlert(data);
            const price = parseFloat(data.price) || 0;
            if (!(sprice > 0) || !(price > 0) || Math.round(sprice * 100) === Math.round(price * 100)) return false;
            const lmp = aeEffectiveLmp(data);
            if (aeShouldCapSpriceToLmp(data) && lmp > 0 && sprice + 0.0001 >= lmp) return false;
            return true;
        }
        window.aeHasBlueTriangle = aeHasBlueTriangle;
        function aeBadgeCountRows() {
            const src = (typeof aeFullTableData !== 'undefined' && aeFullTableData.length)
                ? aeFullTableData
                : ((typeof allTableData !== 'undefined' && allTableData.length)
                    ? allTableData
                    : (table && typeof table.getData === 'function' ? table.getData() : []));
            return (src || []).filter(function(row) {
                return aeRowMatchesFilters(row, { skipBadges: true });
            });
        }
        function syncAeTriangleBadgeState() {
            $('#aliexpress-blue-triangle-badge').css({
                outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: blueTriangleFilterActive ? '2px' : ''
            });
        }

        function aeClearBadgeHoverTimer() {
            if (aeBadgeHoverTimer) {
                clearTimeout(aeBadgeHoverTimer);
                aeBadgeHoverTimer = null;
            }
        }

        function aeHideBadgeChartModal() {
            const el = document.getElementById('aeBadgeChartModal');
            if (!el || typeof bootstrap === 'undefined') return;
            const inst = bootstrap.Modal.getInstance(el);
            if (inst) inst.hide();
        }

        function aeSyncFilterBadgeActiveClasses() {
            if (typeof jQuery === 'undefined') return;
            $('#ae-sold-pct-badge').toggleClass('active-filter', aeMoreSoldActive);
            $('#ae-zero-sold-badge').toggleClass('active-filter', aeZeroSoldActive);
            const $sold = $('#ae-sold-filter');
            if ($sold.length) {
                if (aeZeroSoldActive) $sold.val('zero');
                else if (aeMoreSoldActive) $sold.val('more');
                else $sold.val('all');
            }
        }

        function aeApplyBadgeFilterFromUrl() {
            const badge = (new URLSearchParams(window.location.search).get('badge') || '').toLowerCase();
            if (!badge || !table) return;
            aeZeroSoldActive = aeMoreSoldActive = false;
            if (badge === 'zero_sold') aeZeroSoldActive = true;
            else if (badge === 'more_sold') aeMoreSoldActive = true;
            else return;
            aeSyncFilterBadgeActiveClasses();
            applyFilters();
        }

        // Price Mode (Decrease / Increase / Same Price)
        let decreaseModeActive = false;
        let increaseModeActive = false;
        let samePriceModeActive = false;
        let targetSnroiModeActive = false; // Prc Mode: S PRC set so SNROI% = typed target
        let targetSgroiModeActive = false; // Prc Mode: S PRC set so SGROI% = typed target
        let selectedSkus = new Set();
        window.AnalyticsPricePush?.useGrid(selectedSkus, d => aeVisibleSprice(d));

        function roundToRetailPrice(price) {
            if (price < 20.99) {
                return +price.toFixed(2);
            }
            return Math.ceil(price) - 0.01;
        }

        function syncAeDiscountInputUi() {
            const $input = $('#ae-discount-input');
            if (samePriceModeActive) {
                $('#ae-discount-type-wrap').hide();
                $('#ae-discount-input-label').text('Price ($):').removeClass('d-none');
                $input.attr('placeholder', 'Enter price (e.g. 19.99)').attr('step', '0.01');
                $('#ae-apply-discount-btn').text('Apply Same Price');
            } else if (targetSnroiModeActive || targetSgroiModeActive) {
                $('#ae-discount-type-wrap').hide();
                $('#ae-discount-input-label').text('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):').removeClass('d-none');
                $input.attr('placeholder', 'e.g. 25 (can be negative)').attr('step', '0.01');
                $('#ae-apply-discount-btn').text('Apply Target');
            } else {
                $('#ae-discount-type-wrap').show();
                $('#ae-discount-input-label').addClass('d-none');
                const t = $('#ae-discount-type').val();
                $input.attr('placeholder', t === 'percentage' ? 'Enter %' : 'Enter $');
                $('#ae-apply-discount-btn').text('Apply');
            }
        }

        // Prc Mode dropdown button look (same as /amazon-tabulator-view)
        function aePrcModeBtnUi($btn) {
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

        function syncPriceModeUi() {
            aePrcModeBtnUi($('#ae-price-mode-btn'));
            syncAeDiscountInputUi();
            updateSelectedCount();
        }

        $(document).on('click', '#ae-price-pct-dropdown a[data-mode]', function(e) {
            e.preventDefault();
            const mode = $(this).data('mode');
            decreaseModeActive = (mode === 'decrease');
            increaseModeActive = (mode === 'increase');
            samePriceModeActive = (mode === 'same');
            targetSnroiModeActive = (mode === 'target_snroi');
            targetSgroiModeActive = (mode === 'target_sgroi');
            $('#ae-discount-input').val('');
            syncPriceModeUi();
        });

        function updateSelectedCount() {
            window.AnalyticsPricePush?.setSelection(selectedSkus);
            const cnt = selectedSkus.size;
            $('#ae-selected-skus-count').text(`${cnt} SKU${cnt !== 1 ? 's' : ''} selected`);
            $('#ae-discount-container').toggle(decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive);
        }

        function saveSpriceUpdates(updates, opts) {
            opts = opts || {};
            updates = (updates || []).map(function(u) {
                const next = Object.assign({}, u);
                // A new S PRC for a SKU cleared earlier: let it show again.
                if (Number(next.sprice) > 0 && next.sku && window.amzSpriceClearedSkus) window.amzSpriceClearedSkus.delete(String(next.sku).trim().toUpperCase());
                if (!(Number(next.sprice) > 0) || !next.sku || !table) return next;
                let row = null;
                try {
                    const rows = table.searchRows('sku', '=', next.sku);
                    if (rows && rows.length) row = rows[0];
                } catch (e) { /* ignore */ }
                const d = row && row.getData ? (row.getData() || {}) : {};
                const prepared = aePrepareSpriceToSave(d, next.sprice);
                next.sprice = prepared.sprice;
                if (row && prepared.sprice > 0) {
                    if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                    row.update({
                        sprice: prepared.sprice,
                        sgpft: prepared.sgpft,
                        sroi: prepared.sroi,
                        SPRICE_STATUS: null,
                        SPRICE_PUSHED_VALUE: null
                    });
                }
                return next;
            }).filter(function(u) {
                return u && u.sku && Number(u.sprice) > 0;
            });
            if (!updates.length) return;
            if (typeof chPromoBatchClearThenSave === 'function' && opts.clearFirst === true) {
                chPromoBatchClearThenSave(updates, function(next) {
                    saveSpriceUpdates(next, Object.assign({}, opts, { clearFirst: false }));
                }, {
                    paint: true,
                    wipeFn: function(zeros) {
                        return $.ajax({
                            url: '{{ route("aliexpress.pricing.save.sprice") }}',
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                            data: { updates: zeros }
                        });
                    }
                });
                return;
            }
            const post = function() {
                return $.ajax({
                    url: '{{ route("aliexpress.pricing.save.sprice") }}',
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
            };
            if (typeof chPromoEnqueueSpriceSave === 'function') chPromoEnqueueSpriceSave(post);
            else post();
        }

        /** Prc Mode acts on the rows ticked in the left checkbox column (child rows only). */
        function aeSamePriceTargetRows() {
            if (!table) return [];
            const rows = [];
            selectedSkus.forEach(function(sku) {
                let found = [];
                try { found = table.searchRows('sku', '=', sku) || []; } catch (e) { found = []; }
                if (found.length && !(found[0].getData() || {}).is_parent) rows.push(found[0]);
            });
            return rows;
        }

        /** Clear SPRICE for the rows ticked in the left checkbox column (same selection as Prc Mode Apply). */
        function clearSpriceForSelected() {
            const targetRows = aeSamePriceTargetRows();
            if (!targetRows.length) {
                aeNotify('Please select SKUs first (pick a Prc Mode to show the checkboxes)', 'error');
                return;
            }
            if (!confirm('Are you sure you want to clear SPRICE for ' + targetRows.length + ' selected SKU(s)?')) return;

            // The S PRC cell repaints the live rule price when nothing is stored, so remember the cleared SKUs:
            // they stay blank until a rule switch or reload.
            const clearedSet = aeSpriceClearedSet();
            const updates = [];
            targetRows.forEach(function(row) {
                const sku = (row.getData() || {}).sku;
                if (!sku) return;
                clearedSet.add(String(sku).trim().toUpperCase());
                if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                // Also the full-data copies the page re-reads on filter / redraw, and the table rows.
                aeApplyPushPatchToSku(sku, {
                    SPRICE: 0, sprice: 0, has_custom_sprice: false,
                    SGPFT: 0, sgpft: 0, SROI: 0, sroi: 0, SGROI: 0, sgroi: 0, SNROI: 0, snroi: 0,
                    SPFT: 0, spft: 0, 'Spft%': 0,
                    SPRICE_STATUS: null, SPRICE_PUSHED_VALUE: null
                });
                updates.push({ sku: sku, sprice: 0 });
            });
            if (!updates.length) {
                aeNotify('No SPRICE values to clear for selected SKUs', 'warning');
                return;
            }
            const post = function() {
                return $.ajax({
                    url: '{{ route("aliexpress.pricing.save.sprice") }}',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: { updates: updates },
                    success: function() { aeNotify('SPRICE cleared for ' + updates.length + ' SKU(s)', 'success'); },
                    error: function(xhr) {
                        console.error('Failed to clear SPRICE:', xhr);
                        aeNotify('Failed to clear SPRICE data', 'error');
                    }
                });
            };
            if (typeof chPromoEnqueueSpriceSave === 'function') chPromoEnqueueSpriceSave(post);
            else post();
        }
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

        $(document).on('click', '#clear-sprice-btn', function(e) {
            e.preventDefault();
            clearSpriceForSelected();
        });

        // Decrease / Increase Rule (generic partial): Price base = Price (`price`) like the Prc Mode Apply;
        // S PRC saved with the page's own endpoint (aliexpress.pricing.save.sprice) as a one-element batch. No push (the Ali push button is untouched).
        // AliExpress has no CVR / CVR trend data on this page, so those rule columns show as n/a.
        const chRuleAdapter = {
            table: () => table,
            sku: d => d && d.sku,
            isParent: d => aeIsParentRow(d),
            inv: d => aeInvQty(d),
            price: d => parseFloat(d && d.price) || 0,
            // Dil column: OV L30 / INV
            l30: d => parseFloat(d && d.ov_l30) || 0,
            // No Ads% on AliExpress: NPFT% = GPFT% and NROI% = GROI% (same as the NPFT% / NROI% filters)
            npft: d => parseFloat(d && d.gpft) || 0,
            nroi: d => parseFloat(d && d.groi) || 0,
            // AL30 column
            sold: d => parseFloat(d && d.al30) || 0,
            // Same price prep + row patch as saveSpriceUpdates (LMP cap, wipe, clear flags), then the same POST.
            save: (sku, price, row) => {
                const d = (row && row.getData) ? (row.getData() || {}) : {};
                const prev = { sprice: d.sprice, SPRICE: d.SPRICE, sgpft: d.sgpft, sroi: d.sroi, has_custom_sprice: d.has_custom_sprice, SPRICE_STATUS: d.SPRICE_STATUS, SPRICE_PUSHED_VALUE: d.SPRICE_PUSHED_VALUE };
                const prepared = aePrepareSpriceToSave(d, price);
                if (!(prepared.sprice > 0)) return Promise.reject(new Error('no valid S PRC'));
                if (window.amzSpriceClearedSkus) window.amzSpriceClearedSkus.delete(String(sku).trim().toUpperCase());
                if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                row.update({ sprice: prepared.sprice, sgpft: prepared.sgpft, sroi: prepared.sroi, SPRICE_STATUS: null, SPRICE_PUSHED_VALUE: null });
                const post = function () {
                    return $.ajax({
                        url: '{{ route("aliexpress.pricing.save.sprice") }}',
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                        data: { updates: [{ sku: sku, sprice: prepared.sprice }] }
                    });
                };
                const run = (typeof chPromoEnqueueSpriceSave === 'function') ? chPromoEnqueueSpriceSave(post) : post();
                return Promise.resolve(run).then(function (res) {
                    if (!res || !res.success || !(parseInt(res.updated, 10) > 0)) {
                        return Promise.reject(new Error((res && (res.error || res.message)) || 'server did not update the S PRC'));
                    }
                    return Object.assign({}, res, { chRuleSprice: prepared.sprice });
                }).catch(function (err) {
                    try { row.update(prev); row.reformat(); } catch (e) { /* ignore */ }
                    throw err;
                });
            },
            // The row was already patched in save() (same as Apply); just repaint it.
            applySaved: (row) => { try { row.reformat(); } catch (e) { /* ignore */ } },
            // aeNotify(msg, type): success / warning / error
            toast: (type, message) => aeNotify(message, type)
        };
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'aliexpress', 'amzRuleMode' => 'dec'])
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'aliexpress', 'amzRuleMode' => 'inc'])

        function applyAeDiscount() {
            const discountType = $('#ae-discount-type').val();
            const discountVal  = parseFloat($('#ae-discount-input').val());
            if (!decreaseModeActive && !increaseModeActive && !samePriceModeActive) return;
            if (isNaN(discountVal) || discountVal <= 0) {
                aeNotify('Please enter a valid positive number', 'error');
                return;
            }

            const targetRows = aeSamePriceTargetRows();
            if (!targetRows.length) {
                aeNotify('Please check at least one SKU first', 'warning');
                return;
            }

            let updatedCount = 0;
            const updates = [];

            targetRows.forEach(row => {
                const rowData = row.getData();
                const sku = rowData.sku;
                const currentPrice = parseFloat(rowData.price) || 0;
                // Same Price applies even when current price is empty;
                // Decrease / Increase still need a positive price to compute against.
                if (!samePriceModeActive && currentPrice <= 0) return;

                let newSprice;
                if (samePriceModeActive) {
                    newSprice = Math.max(0.99, discountVal);
                } else if (discountType === 'percentage') {
                    newSprice = increaseModeActive
                        ? currentPrice * (1 + discountVal / 100)
                        : currentPrice * (1 - discountVal / 100);
                } else {
                    newSprice = increaseModeActive
                        ? currentPrice + discountVal
                        : currentPrice - discountVal;
                }
                newSprice = roundToRetailPrice(Math.max(0.99, newSprice));
                const prepared = aePrepareSpriceToSave(rowData, newSprice);
                row.update({ sprice: prepared.sprice, sgpft: prepared.sgpft, sroi: prepared.sroi });
                updates.push({ sku: sku, sprice: prepared.sprice });
                updatedCount++;
            });

            if (updates.length) {
                saveSpriceUpdates(updates);
                aeNotify('Prc Mode applied to ' + updatedCount + ' SKU(s)', 'success');
            }
            $('#ae-discount-input').val('');
        }

        /** Std Prc vs channel price: reduce / hold / increase → red / yellow / green. */
        function aeStdPrcChangeDotMeta(stdPrc, comparePrice) {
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

        function aeStdPrcChangeDotHtml(stdPrc, comparePrice) {
            const meta = aeStdPrcChangeDotMeta(stdPrc, comparePrice);
            if (!meta) return '';
            return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
                'background:' + meta.color + ';flex-shrink:0;" title="' + meta.title + ' — Std Prc (shared with Amazon)"></span>';
        }

        function applyAeStandardPriceToLinkedRows(sku, std, appliedSkus) {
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
            applyAeStandardPriceToLinkedRows(sku, saved, detail.applied_skus);
        });

        // ── Std Prc editor modal (magnifying glass) — same as /amazon-tabulator-view ──
        let stdPrcEditState = { sku: '', rowData: null, lastSaved: null };
        const stdPrcLmpMetricIds = ['stdPrcAvgGpft', 'stdPrcAvgGroi', 'stdPrcAvgNpft', 'stdPrcAvgNroi', 'stdPrcOvLmp', 'stdPrcAvgLmp', 'stdPrcMyLmp', 'stdPrcDiff', 'stdPrcAvgPrice'];
        const stdPrcLmpCache = {};
        let stdPrcLmpXhr = null;

        function aeEscAttr(s) {
            return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        }

        function aeRowDataBySku(sku) {
            const target = String(sku || '').trim().toUpperCase();
            if (!target || typeof table === 'undefined' || !table) return null;
            const rows = table.getRows('all') || table.getRows() || [];
            for (let i = 0; i < rows.length; i++) {
                const d = rows[i].getData();
                if (!d || d.is_parent) continue;
                if (String(d.sku || d['(Child) sku'] || d.SKU || '').trim().toUpperCase() === target) return d;
            }
            return null;
        }

        /** Std NROI% / NPFT% at a typed Std Prc. AliExpress has no Ads%, so net = gross on the channel margin. */
        function aeStdMetricsAt(sp, row) {
            const price = parseFloat(sp);
            if (!row || !isFinite(price) || price <= 0) return { nroi: null, npft: null };
            const lp = parseFloat(row.lp) || 0;
            const ship = parseFloat(row.ship) || 0;
            const mRaw = parseFloat(row._margin);
            const margin = (isFinite(mRaw) && mRaw > 0) ? mRaw : 0.80;
            const profit = price * margin - ship - lp;
            return {
                nroi: lp > 0 ? (profit / lp) * 100 : null,
                npft: (profit / price) * 100
            };
        }

        function stdPrcColoredHtml(kind, v) {
            if (v === null || !isFinite(v)) return '<span class="text-muted">—</span>';
            if (window.MetricPctColors) {
                const html = MetricPctColors.htmlFor(kind, v, { decimals: 0, empty: '' });
                if (html) return html;
            }
            return '<span style="font-weight:600;">' + Math.round(v) + '%</span>';
        }

        function refreshStdPrcEditMetrics() {
            const m = aeStdMetricsAt($('#stdPrcEditInput').val(), stdPrcEditState.rowData);
            $('#stdPrcEditNroi').html(stdPrcColoredHtml('nroi', m.nroi));
            $('#stdPrcEditNpft').html(stdPrcColoredHtml('npft', m.npft));
        }

        function stdPrcMetricDash(id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.style.background = '';
            el.style.color = '';
            el.innerHTML = '<span class="text-muted">—</span>';
        }

        function stdPrcPaintPct(id, kind, value) {
            const el = document.getElementById(id);
            if (!el) return;
            el.style.background = '';
            el.style.color = '';
            const n = Number(value);
            if (value == null || value === '' || !isFinite(n)) {
                el.innerHTML = '<span class="text-muted">—</span>';
                return;
            }
            el.innerHTML = stdPrcColoredHtml(kind, n);
        }

        function stdPrcPaintMoney(id, value) {
            const el = document.getElementById(id);
            if (!el) return;
            el.style.background = '';
            el.style.color = '';
            const n = Number(value);
            el.innerHTML = (isFinite(n) && n > 0) ? ('$' + n.toFixed(2)) : '<span class="text-muted">—</span>';
        }

        function paintStdPrcLmpMetrics(data) {
            if (!data) {
                stdPrcLmpMetricIds.forEach(stdPrcMetricDash);
                return;
            }
            stdPrcPaintPct('stdPrcAvgGpft', 'gpft', data.gpft);
            stdPrcPaintPct('stdPrcAvgGroi', 'groi', data.groi);
            stdPrcPaintPct('stdPrcAvgNpft', 'npft', data.npft);
            stdPrcPaintPct('stdPrcAvgNroi', 'nroi', data.nroi);
            stdPrcPaintMoney('stdPrcOvLmp', data.ov_lmp);
            stdPrcPaintMoney('stdPrcAvgLmp', data.avg_lmp);
            stdPrcPaintMoney('stdPrcMyLmp', data.my_lmp);
            stdPrcPaintMoney('stdPrcAvgPrice', data.avg_price);
            const diffEl = document.getElementById('stdPrcDiff');
            const pct = Number(data.diff);
            if (!diffEl) return;
            if (data.diff == null || data.diff === '' || !isFinite(pct)) {
                stdPrcMetricDash('stdPrcDiff');
                return;
            }
            let bg = '#ff00ff';
            if (pct < 0) bg = '#dc3545';
            else if (pct < 10) bg = '#28a745';
            else if (pct <= 20) bg = '#ffc107';
            diffEl.style.background = bg;
            diffEl.style.color = '#000';
            diffEl.textContent = Math.round(pct) + '%';
        }

        function loadStdPrcLmpMetrics(sku) {
            const key = String(sku || '').trim().toUpperCase();
            if (!key) {
                paintStdPrcLmpMetrics(null);
                return;
            }
            if (stdPrcLmpCache[key]) {
                paintStdPrcLmpMetrics(stdPrcLmpCache[key]);
                return;
            }
            stdPrcLmpMetricIds.forEach(function(id) {
                const el = document.getElementById(id);
                if (!el) return;
                el.style.background = '';
                el.style.color = '';
                el.textContent = '…';
            });
            if (stdPrcLmpXhr && typeof stdPrcLmpXhr.abort === 'function') stdPrcLmpXhr.abort();
            stdPrcLmpXhr = $.ajax({
                url: '/lmp-overall/sku-metrics',
                method: 'GET',
                data: { sku: sku },
                headers: { 'Accept': 'application/json' }
            }).done(function(res) {
                if (String(stdPrcEditState.sku || '').trim().toUpperCase() !== key) return;
                if (!res || !res.success) {
                    paintStdPrcLmpMetrics(null);
                    return;
                }
                stdPrcLmpCache[key] = res;
                paintStdPrcLmpMetrics(res);
            }).fail(function(xhr) {
                if (xhr && xhr.statusText === 'abort') return;
                if (String(stdPrcEditState.sku || '').trim().toUpperCase() !== key) return;
                paintStdPrcLmpMetrics(null);
            });
        }

        function openStdPrcEditModal(sku) {
            const key = String(sku || '').trim();
            if (!key) return;
            const row = aeRowDataBySku(key);
            stdPrcEditState.sku = key;
            stdPrcEditState.rowData = row || null;
            let sp = null;
            if (row) {
                const std = parseFloat(row.STANDARD_PRICE);
                if (isFinite(std) && std > 0) sp = std;
            }
            stdPrcEditState.lastSaved = sp;
            $('#stdPrcEditSku').text(key);
            $('#stdPrcEditMsg').text('');
            $('#stdPrcEditInput').val(sp != null ? sp.toFixed(2) : '');
            refreshStdPrcEditMetrics();
            loadStdPrcLmpMetrics(key);
            const el = document.getElementById('stdPrcEditModal');
            if (!el || typeof bootstrap === 'undefined' || !bootstrap.Modal) return;
            bootstrap.Modal.getOrCreateInstance(el).show();
            setTimeout(function() {
                const input = document.getElementById('stdPrcEditInput');
                if (input) {
                    input.focus();
                    input.select();
                }
            }, 200);
        }

        function stdPrcHideModal() {
            const el = document.getElementById('stdPrcEditModal');
            if (el && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(el).hide();
            }
        }

        function saveStdPrcEditModal(closeAfter) {
            const sku = stdPrcEditState.sku;
            const sp = parseFloat($('#stdPrcEditInput').val());
            if (!sku || !isFinite(sp) || sp <= 0) return;
            if (stdPrcEditState.lastSaved != null && Math.abs(stdPrcEditState.lastSaved - sp) < 0.0001) {
                if (closeAfter) stdPrcHideModal();
                return;
            }
            stdPrcEditState.lastSaved = sp;
            $('#stdPrcEditMsg').text('Saving…');
            $.ajax({
                url: '/save-amazon-sprice',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { sku: sku, sprice: sp, is_standard_price: 1 },
                success: function(response) {
                    const std = parseFloat(response.data);
                    const saved = (isFinite(std) && std > 0) ? std : sp;
                    stdPrcEditState.lastSaved = saved;
                    const primary = applyAeStandardPriceToLinkedRows(sku, saved, response.applied_skus);
                    if (primary) stdPrcEditState.rowData = primary.getData();
                    refreshStdPrcEditMetrics();
                    const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                    const msg = n > 1 ? ('Std Prc saved for ' + n + ' linked SKUs') : 'Std Prc saved';
                    $('#stdPrcEditMsg').text(n > 1 ? ('Saved for ' + n + ' linked SKUs') : 'Saved');
                    aeNotify(msg, 'success');
                    if (closeAfter) stdPrcHideModal();
                },
                error: function() {
                    stdPrcEditState.lastSaved = null;
                    $('#stdPrcEditMsg').text('Failed to save');
                    aeNotify('Failed to save Std Prc', 'error');
                }
            });
        }

        $(document).on('click', '.open-std-prc-modal', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const sku = $(this).attr('data-sku') || $(this).data('sku');
            if (sku) openStdPrcEditModal(sku);
        });
        $(document).on('input', '#stdPrcEditInput', refreshStdPrcEditMetrics);
        $(document).on('keydown', '#stdPrcEditInput', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                saveStdPrcEditModal(true);
            }
        });
        $(document).on('click', '#stdPrcEditSave', function() {
            saveStdPrcEditModal(true);
        });

        function money(value) {
            return `$${(parseFloat(value) || 0).toFixed(2)}`;
        }

        // ── applyFilters (mirrors TikTok applyFilters) ────────────────
        // Play / Pause parent navigation state
        let aePlayUniqueParents = [];
        let isAePlayActive = false;
        let currentAePlayParentIndex = -1;

        function normalizeAeParentKey(val) {
            if (val == null || val === '') return '';
            return String(val).trim().replace(/\s+/g, ' ').replace(/^PARENT\s+/i, '');
        }
        function buildAeUniqueParents() {
            if (!table) return [];
            const allRows = table.getData('all') || [];
            const seen = {};
            const list = [];
            allRows.forEach(function(r) {
                const p = normalizeAeParentKey(r.parent);
                if (p && !seen[p]) { seen[p] = true; list.push(p); }
            });
            list.sort(function(a, b) { return String(a).localeCompare(String(b)); });
            return list;
        }
        function updateAePlayButtonStates() {
            $('#play-backward').prop('disabled', !isAePlayActive || currentAePlayParentIndex <= 0);
            $('#play-forward').prop('disabled', !isAePlayActive || currentAePlayParentIndex >= aePlayUniqueParents.length - 1);
        }
        function startAePlay() {
            aePlayUniqueParents = buildAeUniqueParents();
            if (aePlayUniqueParents.length === 0) return;
            isAePlayActive = true;
            currentAePlayParentIndex = 0;
            $('#play-auto').hide();
            $('#play-pause').show();
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updateAePlayButtonStates();
        }
        function stopAePlay() {
            isAePlayActive = false;
            currentAePlayParentIndex = -1;
            $('#play-pause').hide();
            $('#play-auto').show();
            applyFilters();
            updateAePlayButtonStates();
        }
        function nextAeParent() {
            if (!isAePlayActive || currentAePlayParentIndex >= aePlayUniqueParents.length - 1) return;
            currentAePlayParentIndex++;
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updateAePlayButtonStates();
        }
        function previousAeParent() {
            if (!isAePlayActive || currentAePlayParentIndex <= 0) return;
            currentAePlayParentIndex--;
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updateAePlayButtonStates();
        }
        $('#play-auto').on('click', startAePlay);
        $('#play-pause').on('click', stopAePlay);
        $('#play-forward').on('click', nextAeParent);
        $('#play-backward').on('click', previousAeParent);

        function aeDbgLog(hypothesisId, location, message, data) {
            // #region agent log
            fetch('http://127.0.0.1:7459/ingest/02b94a65-ae60-4d7e-bef0-17c519b7f744',{method:'POST',headers:{'Content-Type':'application/json','X-Debug-Session-Id':'1b30dc'},body:JSON.stringify({sessionId:'1b30dc',runId:'post-fix',hypothesisId:hypothesisId,location:location,message:message,data:data||{},timestamp:Date.now()})}).catch(()=>{});
            // #endregion
        }

        let aeFullTableData = [];
        function aeSyncPushDatasets() {
            window.aeFullTableData = aeFullTableData;
            window.allTableData = allTableData;
            window.table = table;
        }
        let aeSwapData = false;
        let aeApplyingFilters = false;
        function aeRowsForType(rowType, rows) {
            const src = Array.isArray(rows) ? rows : [];
            if (rowType === 'parents') return src.filter(function(r) { return aeIsParentRow(r); });
            if (rowType === 'all') return src;
            return src.filter(function(r) { return !aeIsParentRow(r); });
        }

        function aeIsParentRow(d) {
            if (!d) return false;
            if (typeof d.getData === 'function') {
                try { d = d.getData() || {}; } catch (e) { /* use original */ }
            }
            if (typeof window.isPmParentRowData === 'function' && window.isPmParentRowData(d)) return true;
            if (d.is_parent === true || d.is_parent === 1 || d.is_parent === '1' || d.is_parent === 'true') return true;
            if (d.is_parent_summary === true || d.is_parent_summary === 1 || d.is_parent_row === true) return true;
            const sku = String(d.sku || d.SKU || d['(Child) sku'] || '').trim().toUpperCase();
            return sku.includes('PARENT');
        }

        /** Shopify INV. Negative (untracked / -1) counts as 0 so "More than 0" hides it. */
        function aeInvQty(d) {
            if (!d) return 0;
            const raw = d.inv != null ? d.inv : (d.INV != null ? d.INV : d.inventory);
            const n = parseInt(raw, 10);
            if (!Number.isFinite(n) || n < 0) return 0;
            return n;
        }

        function aeRowMatchesFilters(d, opts) {
            opts = opts || {};
            if (!d) return false;
            if (typeof d.getData === 'function') {
                try { d = d.getData() || {}; } catch (e) { /* use original */ }
            }
            if (!d) return false;
            const isParent = aeIsParentRow(d);
            const skuSearch  = ($('#pricing-sku-search').val() || '').toLowerCase().trim();
            const rowType    = $('#ae-row-type-filter').val() || 'skus';
            const invFilter  = $('#ae-inv-filter').val() || 'all';
            const gpftFilter = $('#ae-gpft-filter').val() || 'all';
            const cvrFilter = $('#ae-cvr-filter').val() || 'all';
            const roiFilter  = $('#ae-roi-filter').val() || 'all';
            const sgroiFilter = opts.sgroiOverride != null ? opts.sgroiOverride : 'all';
            const al30Filter = $('#ae-al30-filter').val() || 'all';
            const soldFilter = $('#ae-sold-filter').val() || 'all';
            const dilColor   = $('.ae-dil-item.active').data('color') || 'all';
            const parentRowsBypass = (rowType === 'parents' || rowType === 'all');

            if (rowType === 'parents' && !isParent) return false;
            if (rowType !== 'parents' && rowType !== 'all' && isParent) return false;
            if (skuSearch && !(String(d.sku || '').toLowerCase().includes(skuSearch))) return false;
            if (isParent && parentRowsBypass) return true;

            const invQty = aeInvQty(d);
            if (invFilter === 'zero' && invQty !== 0) return false;
            if (invFilter === 'more' && invQty <= 0) return false;

            if (opts.skipPlay !== true && typeof isAePlayActive !== 'undefined' && isAePlayActive
                && typeof aePlayUniqueParents !== 'undefined' && aePlayUniqueParents.length > 0
                && typeof currentAePlayParentIndex !== 'undefined' && currentAePlayParentIndex >= 0) {
                const currentKey = aePlayUniqueParents[currentAePlayParentIndex];
                if (!currentKey) return true;
                const p = normalizeAeParentKey(d.parent);
                return p === currentKey || p === ('PARENT ' + currentKey);
            }

            if (gpftFilter !== 'all') {
                const gpft = parseFloat(d.gpft) || 0;
                if (gpftFilter === 'negative') { if (!(gpft < 0)) return false; }
                else if (gpftFilter === '50plus') { if (!(gpft >= 50)) return false; }
                else if (String(gpftFilter).includes('-')) {
                    const [min, max] = gpftFilter.split('-').map(Number);
                    if (!(gpft >= min && gpft < max)) return false;
                }
            }

            if (cvrFilter !== 'all') {
                const cvrRounded = Math.round((parseFloat(d.cvr) || 0) * 100) / 100;
                if (cvrFilter === '0-0' && cvrRounded !== 0) return false;
                if (cvrFilter === '0-2' && !(cvrRounded > 0 && cvrRounded <= 2)) return false;
                if (cvrFilter === '2-4' && !(cvrRounded > 2 && cvrRounded <= 4)) return false;
                if (cvrFilter === '4-7' && !(cvrRounded > 4 && cvrRounded <= 7)) return false;
                if (cvrFilter === '7-13' && !(cvrRounded > 7 && cvrRounded <= 13)) return false;
                if (cvrFilter === '13plus' && !(cvrRounded > 13)) return false;
            }

            if (roiFilter !== 'all') {
                const roi = parseFloat(d.groi) || 0;
                if (roiFilter === 'lt40' && !(roi < 40)) return false;
                if (roiFilter === '40-75' && !(roi >= 40 && roi < 75)) return false;
                if (roiFilter === '75-125' && !(roi >= 75 && roi < 125)) return false;
                if (roiFilter === 'gt125' && !(roi >= 125)) return false;
            }

            // NROI% / NPFT% bands (no Ads% on AliExpress, so these are the GROI% / GPFT% values)
            const nroiBand = $('#ae-nroi-filter').val() || 'all';
            if (nroiBand !== 'all') {
                const n = parseFloat(d.groi) || 0;
                if (nroiBand === 'lt-40' && !(n < 40)) return false;
                if (nroiBand === '40-70' && !(n >= 40 && n < 70)) return false;
                if (nroiBand === '70-125' && !(n >= 70 && n < 125)) return false;
                if (nroiBand === 'gte-125' && !(n >= 125)) return false;
            }
            const npftBand = $('#ae-npft-filter').val() || 'all';
            if (npftBand !== 'all') {
                const n = parseFloat(d.gpft) || 0;
                if (npftBand === 'lte-10' && !(n <= 10)) return false;
                if (npftBand === '10-20' && !(n > 10 && n < 20)) return false;
                if (npftBand === '20-33' && !(n >= 20 && n < 33)) return false;
                if (npftBand === 'gte-33' && !(n >= 33)) return false;
            }

            if (sgroiFilter !== 'all') {
                const sgroi = aeRowSgroi(d);
                if (sgroiFilter === 'lt40' && !(sgroi < 40)) return false;
                if (sgroiFilter === '40-75' && !(sgroi >= 40 && sgroi < 75)) return false;
                if (sgroiFilter === '75-125' && !(sgroi >= 75 && sgroi < 125)) return false;
                if (sgroiFilter === 'gt125' && !(sgroi >= 125)) return false;
            }

            if (al30Filter !== 'all') {
                if (invQty <= 0) return false;
                const al30 = parseFloat(d.al30) || 0;
                if (al30Filter === '0' && al30 !== 0) return false;
                if (al30Filter === '0-10' && !(al30 > 0 && al30 <= 10)) return false;
                if (al30Filter === '10plus' && !(al30 > 10)) return false;
            }

            if (dilColor !== 'all') {
                const inv = invQty;
                const ovL30 = parseFloat(d.ov_l30) || 0;
                const dil = inv === 0 ? 0 : (ovL30 / inv) * 100;
                if (dilColor === 'red' && !(dil < 25)) return false;
                if (dilColor === 'green' && !(dil >= 25 && dil < 50)) return false;
                if (dilColor === 'pink' && !(dil >= 50)) return false;
            }

            if (soldFilter === 'zero') {
                if (!(invQty > 0 && (parseFloat(d.al30) || 0) === 0)) return false;
            } else if (soldFilter === 'more') {
                if (!(invQty > 0 && (parseFloat(d.al30) || 0) > 0)) return false;
            }

            if (opts.skipBadges !== true) {
                if (lmpMissingFilterActive && window.LmpMissingBadge) {
                    if (!LmpMissingBadge.isMissingLmp(d)) return false;
                }
                if (priceGtLmpFilterActive && window.PriceGtLmpBadge) {
                    if (!PriceGtLmpBadge.hasRedTriangle(d, 'price')) return false;
                }
                if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
                    if (!PriceLt80LmpBadge.hasPurpleTriangle(d, 'price')) return false;
                }
                if (blueTriangleFilterActive && !aeHasBlueTriangle(d)) return false;
                if (aePushCrossFilterActive && !aeHasPushCross(d)) return false;
            }

            return true;
        }

        function applyFilters() {
            if (aeApplyingFilters) return;
            if (!table) {
                aeDbgLog('A', 'aliexpress_pricing_view.blade.php:applyFilters', 'early return table missing', {});
                return;
            }

            const rowType = $('#ae-row-type-filter').val() || 'skus';
            const full = aeFullTableData.length ? aeFullTableData : allTableData;
            if (!aeSwapData && (rowType === 'all' || rowType === 'parents') && full.length && !full.some(function(r) { return aeIsParentRow(r); })) {
                aeDbgLog('D', 'aliexpress_pricing_view.blade.php:applyFilters', 'reloading pricing-data with parents', { rowType: rowType });
                aeSwapData = true;
                table.setData('/aliexpress/pricing-data?include_parents=1').then(function() {
                    aeSwapData = false;
                    applyFilters();
                }).catch(function() { aeSwapData = false; });
                return;
            }

            if (!full.length) return;

            const filtered = aeRowsForType(rowType, full).filter(function(d) {
                return aeRowMatchesFilters(d);
            });
            aeDbgLog('B', 'aliexpress_pricing_view.blade.php:applyFilters', 'rowType at filter time', {
                rowType: rowType,
                rawVal: $('#ae-row-type-filter').val(),
                invFilter: $('#ae-inv-filter').val(),
                fullCount: full.length,
                filteredCount: filtered.length
            });

            aeApplyingFilters = true;
            table.setData(filtered).then(function() {
                aeApplyingFilters = false;
                try { table.clearFilter(true); } catch (e) {}
                try { table.setPage(1); } catch (e) {}
                try { updateSummary(filtered); } catch (e) {}
            }).catch(function() {
                aeApplyingFilters = false;
            });
        }


        if (window.LmpMissingBadge) {
            LmpMissingBadge.bind({
                badge: '#aliexpress-lmp-missing-badge',
                getActive: function() { return lmpMissingFilterActive; },
                onToggle: function(on) {
                    lmpMissingFilterActive = on;
                    if (on) {
                        priceGtLmpFilterActive = false;
                        priceLt80LmpFilterActive = false;
                        blueTriangleFilterActive = false;
                        aePushCrossFilterActive = false;
                    }
                    applyFilters();
                }
            });
        }
        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.bind({
                badge: '#aliexpress-price-gt-lmp-badge',
                getActive: function() { return priceGtLmpFilterActive; },
                onToggle: function(on) {
                    priceGtLmpFilterActive = on;
                    if (on) {
                        blueTriangleFilterActive = false;
                        lmpMissingFilterActive = false;
                        aePushCrossFilterActive = false;
                    }
                    applyFilters();
                }
            });
        }
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.bind({
                badge: '#aliexpress-price-lt80-lmp-badge',
                getActive: function() { return priceLt80LmpFilterActive; },
                onToggle: function(on) {
                    priceLt80LmpFilterActive = on;
                    if (on) {
                        blueTriangleFilterActive = false;
                        lmpMissingFilterActive = false;
                        aePushCrossFilterActive = false;
                    }
                    applyFilters();
                }
            });
        }
        $('#aliexpress-blue-triangle-badge').on('click', function() {
            blueTriangleFilterActive = !blueTriangleFilterActive;
            if (blueTriangleFilterActive) {
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
                lmpMissingFilterActive = false;
                aePushCrossFilterActive = false;
                aeZeroSoldActive = aeMoreSoldActive = false;
                aeSyncFilterBadgeActiveClasses();
            }
            applyFilters();
        });
        $('#aliexpress-push-cross-badge').on('click', function() {
            aePushCrossFilterActive = !aePushCrossFilterActive;
            if (aePushCrossFilterActive) {
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
                lmpMissingFilterActive = false;
                blueTriangleFilterActive = false;
                aeZeroSoldActive = aeMoreSoldActive = false;
                aeSyncFilterBadgeActiveClasses();
            }
            applyFilters();
        });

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
            let rows = normalizeRows(rowsInput);
            if (!rows.length && table && typeof table.getData === "function") {
                const activeRows = normalizeRows(table.getData("active"));
                const allRows    = normalizeRows(table.getData());
                rows = activeRows.length ? activeRows : allRows;
            }
            if (!rows.length) rows = normalizeRows(summaryDataCache);

            let totalSales = 0, totalAl30 = 0, totalProfit = 0;
            let zeroSold = 0, moreSold = 0;
            let totalViews = 0, totalOutputOrder = 0;
            const seenViewProducts = {};

            rows.forEach(row => {
                if (aeIsParentRow(row)) return;
                const views = parseInt(row.views, 10) || 0;
                const outputOrder = parseInt(row.output_order, 10) || 0;
                const pid = (row.ae_product_id || '').toString().trim();
                if (pid) {
                    if (!seenViewProducts[pid]) {
                        seenViewProducts[pid] = true;
                        totalViews += views;
                        totalOutputOrder += outputOrder;
                    }
                } else {
                    totalViews += views;
                    totalOutputOrder += outputOrder;
                }
                const al30   = parseFloat(row.al30)   || 0;
                const profit = parseFloat(row.profit) || 0;
                const inv    = aeInvQty(row);

                totalProfit += al30 * profit;
                totalSales  += parseFloat(row.sales) || 0;

                totalAl30 += al30;
                if (inv <= 0) return;
                if (al30 === 0) zeroSold++; else moreSold++;
            });

            let visibleCount = rows.length;
            if (table && typeof table.getData === 'function') {
                const active = table.getData('active') || [];
                if (active.length) visibleCount = active.length;
            }
            $('#ae-rows-count-badge').text('Row: ' + visibleCount.toLocaleString());

            $('#ae-total-sales-badge').text(`Sales: $${Math.round(totalSales).toLocaleString()}`);
            $('#ae-total-profit-badge').text(`PFT: $${Math.round(totalProfit).toLocaleString()}`);
            aePaintOrderGpftGroi();
            const badgeRows = aeBadgeCountRows();
            const pglAllRows = (typeof aeFullTableData !== 'undefined' && aeFullTableData.length)
                ? aeFullTableData
                : ((typeof allTableData !== 'undefined' && allTableData.length)
                    ? allTableData
                    : badgeRows);
            if (window.PriceGtLmpBadge) {
                PriceGtLmpBadge.update('#aliexpress-price-gt-lmp-badge', pglAllRows, 'aliexpress', 'price');
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.update('#aliexpress-price-lt80-lmp-badge', badgeRows, 'aliexpress', 'price');
                }
            }
            if (window.LmpMissingBadge) {
                LmpMissingBadge.update('#aliexpress-lmp-missing-badge', badgeRows, 'aliexpress');
            }
            $('#ae-more-sold-count').text(moreSold.toLocaleString());
            $('#ae-zero-sold-count').text(zeroSold.toLocaleString());
            let blueTriangleCount = 0;
            badgeRows.forEach(function(row) {
                if (aeHasBlueTriangle(row)) blueTriangleCount++;
            });
            $('#aliexpress-blue-triangle-badge').html(
                '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
            );
            if (typeof syncAeTriangleBadgeState === 'function') syncAeTriangleBadgeState();
            let pushCrossCount = 0;
            badgeRows.forEach(function(row) {
                if (aeHasPushCross(row)) pushCrossCount++;
            });
            $('#aliexpress-push-cross-badge').html(
                '<i class="fa-solid fa-xmark"></i> ' + pushCrossCount.toLocaleString()
            );
            $('#aliexpress-push-cross-badge').toggleClass('active-filter', aePushCrossFilterActive);
            $('#ae-total-views-badge').text('Views: ' + totalViews.toLocaleString());
            const cvrPct = totalViews > 0 ? (totalOutputOrder / totalViews) * 100 : 0;
            $('#ae-avg-cvr-badge').text('CVR: ' + Math.round(cvrPct) + '%');
            aeSyncFilterBadgeActiveClasses();
        
            if (window.AnalyticsDilBadge) {
                var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                    : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                    : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                    : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                AnalyticsDilBadge.paintFromRows(__dilRows);
            }
        }

        // ---- Edit Links (Buyer / Seller) ----
        let aeEditLinksRow = null;
        window.openAeEditLinksModal = function(row) {
            aeEditLinksRow = row;
            const d = row.getData();
            $('#aeEditLinksSku').text(d.sku || '');
            $('#aeSellerLinkInput').val(d.seller_link || '');
            $('#aeBuyerLinkInput').val(d.buyer_link || '');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('aeEditLinksModal')).show();
        };

        $(document).on('click', '#aeSaveLinksBtn', function() {
            if (!aeEditLinksRow) return;
            const sku = aeEditLinksRow.getData().sku;
            const sellerLink = $('#aeSellerLinkInput').val().trim();
            const buyerLink = $('#aeBuyerLinkInput').val().trim();
            const $btn = $(this);
            $btn.prop('disabled', true).text('Saving...');
            $.ajax({
                url: '/aliexpress/save-links',
                method: 'POST',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    sku: sku,
                    seller_link: sellerLink,
                    buyer_link: buyerLink
                },
                success: function(res) {
                    if (res && res.success) {
                        aeEditLinksRow.update({
                            seller_link: res.seller_link || '',
                            buyer_link: res.buyer_link || ''
                        }).then(function() {
                            aeEditLinksRow.reformat();
                        }).catch(function() {
                            aeEditLinksRow.reformat();
                        });
                        aeNotify('Links saved successfully', 'success');
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('aeEditLinksModal')).hide();
                    } else {
                        aeNotify((res && res.message) || 'Failed to save links', 'error');
                    }
                },
                error: function(xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save links';
                    aeNotify(msg, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).text('Save');
                }
            });
        });

        $(document).ready(function() {
            aeLoadOrderBadgeStats();
            table = new Tabulator("#aliexpress-pricing-table", {
                ajaxURL: "/aliexpress/pricing-data",
                filterMode: "local",
                paginationMode: "local",
                initialFilter: function(data) { return aeRowMatchesFilters(data); },
                ajaxResponse: function(url, params, response) {
                    const rows = Array.isArray(response) ? response : [];
                    rows.forEach(function(r) {
                        if (!r || typeof r !== 'object') return;
                        const sku = String(r.sku || r.SKU || '').trim().toUpperCase();
                        if (r.is_parent === true || r.is_parent === 1 || r.is_parent === '1' || r.is_parent === 'true'
                            || r.is_parent_summary || r.is_parent_row || /\bPARENT\b/.test(sku)) {
                            r.is_parent = true;
                            r.is_parent_summary = true;
                            r.is_parent_row = true;
                        }
                    });
                    aeFullTableData = rows;
                    allTableData = rows;
                    aeSyncPushDatasets();
                    const rowType = $('#ae-row-type-filter').val() || 'skus';
                    const visibleRows = aeRowsForType(rowType, rows).filter(function(r) {
                        return aeRowMatchesFilters(r);
                    });
                    summaryDataCache = normalizeRows(rows);
                    try { updateSummary(visibleRows); } catch (e) { console.error(e); }
                    aeDbgLog('E', 'aliexpress_pricing_view.blade.php:ajaxResponse', 'stripped parents from table payload', {
                        total: rows.length,
                        parentNamed: rows.filter(function(r) { return aeIsParentRow(r); }).length,
                        returned: visibleRows.length,
                        rowType: rowType,
                        invFilter: $('#ae-inv-filter').val()
                    });
                    setTimeout(aeApplyBadgeFilterFromUrl, 0);
                    return visibleRows;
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
                    if (typeof aeIsParentRow === 'function' ? aeIsParentRow(row.getData()) : row.getData().is_parent === true) {
                        row.getElement().classList.add('ae-parent-row');
                    }
                },
                columns: [
                    // ── Select checkbox (always visible) ──────────────────
                    {
                        title: "<input type='checkbox' id='ae-select-all'>",
                        field: "_ae_select",
                        hozAlign: "center",
                        headerSort: false,
                        frozen: true,
                        width: 38,
                        minWidth: 38,
                        maxWidth: 42,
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
                        headerSort: true,
                        cssClass: "text-muted",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const v = cell.getValue() || '';
                            if (!v) return '<span style="color:#adb5bd;">–</span>';
                            return `<span style="color:#0d6efd;font-size:11px;font-weight:600;">${v}</span>`;
                        }
                    },
                    {
                        title: "Image",
                        field: "image",
                        width: 60,
                        headerSort: true,
                        sorter: function(a, b) {
                            const av = a ? 1 : 0;
                            const bv = b ? 1 : 0;
                            return av - bv;
                        },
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
                        headerSort: true,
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
                        headerSort: true,
                        sorter: function(a, b, aRow, bRow) {
                            const score = function(d) {
                                return (d && d.seller_link ? 2 : 0) + (d && d.buyer_link ? 1 : 0);
                            };
                            return score(aRow.getData()) - score(bRow.getData());
                        },
                        tooltip: "Double-click to add / edit links",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const pid = String(d.ae_product_id || '').trim();
                            let buyerLink = d.buyer_link || '';
                            let sellerLink = d.seller_link || '';
                            if (pid) {
                                if (!buyerLink) buyerLink = 'https://www.aliexpress.com/item/' + encodeURIComponent(pid) + '.html';
                                if (!sellerLink) sellerLink = 'https://gsp.aliexpress.com/m_apps/product-publish/publish?productId=' + encodeURIComponent(pid);
                            }
                            let html = '<div style="display:flex;flex-direction:column;gap:1px;line-height:1.1;">';
                            if (sellerLink) {
                                html += '<a href="' + sellerLink.replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" class="text-info" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> S</a>';
                            }
                            if (buyerLink) {
                                html += '<a href="' + buyerLink.replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" class="text-success" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> B</a>';
                            }
                            if (!sellerLink && !buyerLink) {
                                html += '<span class="text-muted" style="font-size:12px;">-</span>';
                            }
                            html += '</div>';
                            return html;
                        },
                        cellDblClick: function(e, cell) {
                            if (cell.getRow().getData().is_parent) return;
                            openAeEditLinksModal(cell.getRow());
                        }
                    },
                    {
                        title: "INV",
                        field: "inv",
                        sorter: "number",
                        headerSort: true,
                        hozAlign: "center",
                        width: 55,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return `<span style="font-weight:700;">${cell.getValue()}</span>`;
                            const raw = parseInt(cell.getValue(), 10);
                            const val = aeInvQty(d);
                            if (val === 0) {
                                const shown = Number.isFinite(raw) ? raw : 0;
                                return `<span style="color:#dc3545;font-weight:600;">${shown}</span>`;
                            }
                            return `<span style="font-weight:600;">${val}</span>`;
                        }
                    },
                    {
                        title: "AE Stock",
                        field: "ae_stock",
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
                        title: "Dil",
                        field: "dil_percent",
                        sorter: "number",
                        hozAlign: "center",
                        width: 55,
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const inv   = parseFloat(row.inv)    || 0;
                            const ovL30 = parseFloat(row.ov_l30) || 0;
                            if (inv === 0) return `<span style="color:#6c757d;">0%</span>`;
                            const dil = (ovL30 / inv) * 100;
                            if (!(dil > 0)) return `<span style="color:#6c757d;">0%</span>`;
                            // Same Dil bands as /amazon-tabulator-view: red <25 · green 25–50 · pink 50%+.
                            let color = dil < 25 ? '#a00211' : dil < 50 ? '#28a745' : '#e83e8c';
                            return `<span style="color:${color};font-weight:600;">${Math.round(dil)}%</span>`;
                        }
                    },
                    {
                        title: "AL30",
                        field: "al30",
                        sorter: "number",
                        hozAlign: "center",
                        width: 55,
                        visible: false,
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
                        headerTooltip: "0 Sold Automation: green % OFF = the price of this SKU is cut right now (no sale in 30 days; the old price comes back when it sells). 'queued' = 0 sold with stock, the next 10-minute run will cut it. Blank = no cut.",
                        sorter: function(a, b, aRow, bRow) { return window.AEZS ? window.AEZS.sorter(a, b, aRow, bRow) : 0; },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (!window.AEZS) return '';
                            return window.AEZS.cellHtml(rowData, !!rowData.is_parent);
                        }
                    },
                    {
                        title: "Std Prc",
                        field: "STANDARD_PRICE",
                        hozAlign: "center",
                        headerSort: true,
                        headerTooltip: "Standard Price — same shared value as /amazon-tabulator-view. Not editable in the cell. Magnifying glass opens Std Prc, Std NROI%, Std NPFT% and LMP metrics; saves to all Sku Link LMP siblings. Dot vs channel price. Orange triangle = LMP is above Std Prc.",
                        width: 108,
                        sorter: "number",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const sku = String(d.sku || d['(Child) sku'] || d.SKU || '').trim();
                            const searchBtn = sku
                                ? '<button type="button" class="btn btn-sm p-0 open-std-prc-modal" data-sku="' + aeEscAttr(sku) + '" title="Std Prc plus Avg GPFT, GROI, NPFT, NROI, OV LMP, Avg LMP, My LMP, Diff, and Avg Price" style="border:none;background:none;color:#0d6efd;line-height:1;"><i class="fa fa-search"></i></button>'
                                : '';
                            const value = cell.getValue();
                            const std = parseFloat(value) || 0;
                            if (!value || std <= 0) return searchBtn;
                            const comparePrice = parseFloat(d.price || 0) || 0;
                            const dot = aeStdPrcChangeDotHtml(std, comparePrice);
                            const reviewTri = (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function') ? SpriceLmpCap.reviewStdTriangleHtml(d) : '';

                            return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' + dot + ('$' + std.toFixed(2)) + reviewTri + searchBtn + '</span>';
                        },
                        cellClick: function(e, cell) {
                            const btn = e.target && e.target.closest ? e.target.closest('.open-std-prc-modal') : null;
                            if (btn) {
                                e.preventDefault();
                                e.stopPropagation();
                                const d = cell.getRow().getData() || {};
                                const sku = btn.getAttribute('data-sku') || d.sku || d['(Child) sku'] || '';
                                if (sku) openStdPrcEditModal(sku);
                                return false;
                            }
                        }
                    },
                    {
                        title: "Std Diff",
                        field: "std_prc_diff",
                        hozAlign: "center",
                        width: 62,
                        headerTooltip: "Std Diff = (Std Prc − Price) / Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target SNROI), red = below −5%, green = the rest.",
                        sorter: tabSortBlankLast(function(d) { return aeStdPrcDiffPct(d); }),
                        formatter: function(cell) {
                            return aeRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                        }
                    },
                    {
                        title: "Price",
                        field: "price",
                        sorter: "number",
                        hozAlign: "right",
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const lmpForTri = aeEffectiveLmp(d);
                            const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(cell.getValue(), lmpForTri) : '');
                            const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(cell.getValue(), lmpForTri) : '');
                            // Same as /amazon-tabulator-view: bold; red when Price > LMP.
                            const priceNum = parseFloat(cell.getValue()) || 0;
                            if (priceNum <= 0) return money(cell.getValue()) + lmpTri + purpleTri;
                            if (lmpForTri > 0 && priceNum > lmpForTri) {
                                return '<span style="color:#dc3545;font-weight:700;">' + money(cell.getValue()) + '</span>' + lmpTri;
                            }
                            return '<span style="font-weight:700;">' + money(cell.getValue()) + '</span>' + purpleTri;
                        }
                    },
                    {
                        title: "LMP",
                        field: "lmp",
                        hozAlign: "center",
                        sorter: "number",
                        headerSort: true,
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            if (row.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const entries = row.lmp_entries || [];
                            const extra = aeLmpLowestFromEntries(entries);
                            const lowest = extra.lmp;
                            const hasLmp = lowest !== null && lowest > 0;
                            const displayNum = hasLmp ? (lowest % 1 === 0 ? lowest.toLocaleString() : lowest.toFixed(2)) : '';
                            const activeCount = entries.filter(function(e) { return !aeEntryIsIgnored(e); }).length;
                            const skuEsc = (row.sku || '').replace(/"/g, '&quot;');
                            const redDot = '<span class="ae-lmp-missing-dot d-inline-flex align-items-center justify-content-center" style="width:14px;height:14px;border-radius:50%;background:#dc3545;box-shadow:0 0 0 1px rgba(0,0,0,.08);"></span>';
                            if (hasLmp) {
                                let title = displayNum + ' (' + activeCount + ' active) — click to edit';
                                const lowestEntry = (entries || []).find(function(e) {
                                    return !aeEntryIsIgnored(e) && aeLmpEntryLanded(e) === lowest;
                                });
                                const shipPart = lowestEntry ? aeLmpEntryShip(lowestEntry) : 0;
                                if (shipPart > 0 && lowestEntry) {
                                    const base = parseFloat(lowestEntry.price) || 0;
                                    title = base.toFixed(2) + ' + ' + shipPart.toFixed(2) + ' ship = ' + displayNum
                                        + ' (' + activeCount + ' active) — click to edit';
                                }
                                // Same as /amazon-tabulator-view: red when LMP < Price, else green.
                                const curPrice = parseFloat(row.price) || 0;
                                const lmpColor = (lowest < curPrice) ? '#dc3545' : '#28a745';
                                return '<span class="ae-lmp-display d-inline-flex align-items-center gap-1" style="color:' + lmpColor + ';font-weight:600;" title="' + title.replace(/"/g, '&quot;') + '">' + displayNum + '</span> ' +
                                    '<button type="button" class="btn btn-sm btn-link p-0 ae-lmp-eye-btn" data-sku="' + skuEsc + '" title="' + title.replace(/"/g, '&quot;') + '"><i class="fas fa-info-circle text-info"></i></button>';
                            }
                            if (extra.ignored_price > 0) {
                                const ign = extra.ignored_price % 1 === 0 ? extra.ignored_price.toLocaleString() : extra.ignored_price.toFixed(2);
                                return '<span class="ae-lmp-display d-inline-flex align-items-center gap-1" style="text-decoration:line-through;color:#94a3b8;">' + ign + '</span> ' +
                                    '<button type="button" class="btn btn-sm btn-link p-0 ae-lmp-eye-btn" data-sku="' + skuEsc + '" title="Ignored — not counted. Click to edit"><i class="fas fa-times text-danger"></i></button>';
                            }
                            return '<button type="button" class="btn btn-sm btn-link p-0 ae-lmp-eye-btn d-inline-flex align-items-center justify-content-center border-0" data-sku="' + skuEsc + '" title="No LMP — click to add" style="min-width:auto;line-height:1;">' + redDot + '</button>';
                        },
                        cellClick: function(e, cell) {
                            if (e.target.closest('.ae-lmp-eye-btn')) {
                                e.stopPropagation();
                                const row = cell.getRow().getData();
                                aeOpenLmpModal(row.sku, row.lmp_entries || []);
                            }
                        }
                    },
                    {
                        title: "GROI%",
                        field: "groi",
                        sorter: "number",
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const live = aeComputeAt(d.price, d).groi;
                            if (live !== null && isFinite(live)) return aePctHtml(live, 'groi');
                            const v = parseFloat(cell.getValue()) || 0;
                            return aePctHtml(v, 'groi');
                        }
                    },
                    {
                        title: "GPFT%",
                        field: "gpft",
                        sorter: "number",
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (!d.is_parent) {
                                const live = aeComputeAt(d.price, d).gpft;
                                if (live !== null && isFinite(live)) return aePctHtml(live, 'gpft');
                            }
                            const v = parseFloat(cell.getValue());
                            if (isNaN(v)) return '<span style="color:#6c757d;">–</span>';
                            if (v === 0 && !d.is_parent) return '0%';
                            if (v === 0 &&  d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            return aePctHtml(v, 'gpft');
                        }
                    },
                    {
                        title: "Profit",
                        field: "profit",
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
                    //     title: "AL30",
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
                        sorter: tabSortBlankLast(function(d) { if (d.is_parent) return null; const v = aeRuleSpriceRaw(d); return v > 0 ? v : null; }),
                        hozAlign: "right",
                        editable: false,
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        headerTooltip: "Not editable. The ON switch fills this column: Sprc Dil (Dil slab Target SNROI with Diff, Ship included, LMP cap by Dil band, Std Prc as the maximum; Dil above every slab = Std Prc, or LMP when Std Prc is above LMP) or Std prc vs dil (Std Prc − Age/Dil/B/0 Sold/CVR/Rev Disc, LMP cap). Each rule has its own Rule ON / OFF switch in its modal. Sprc Dil ON fills it from Sprc Dil, else Std prc vs dil ON fills it from Std prc vs dil. Both OFF: S PRC is left as it is. The server saves it right after a switch or rule edit and pushes at 04:15 and 20:15 IST. Blue triangle = S PRC ≠ Price. Red = capped at LMP, brown = capped at Std Prc. Hover for every rule used.",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            // Clearance SKU: price from the Clearance Target NROI% followed by the red C (blue triangle when it differs from the live price). No cap marks.
                            if (window.chClr && chClr.isClearance(d)) {
                                const cv = aeRuleSpriceRaw(d);
                                const cMark = chClr.markHtml(d);
                                if (!(cv > 0)) return cMark;
                                const cLive = parseFloat(d.price) || 0;
                                const cBlue = (cLive > 0 && Math.round(cv * 100) !== Math.round(cLive * 100))
                                    ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $' + cv.toFixed(2) + ' ≠ Price $' + cLive.toFixed(2) + '"></i>'
                                    : '';
                                return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;"><span style="font-weight:600;">$' + cv.toFixed(2) + '</span>' + cMark + cBlue + '</span>';
                            }
                            const raw = aeRuleSpriceRaw(d);
                            if (!(raw > 0)) return '';
                            const lmpNow = aeEffectiveLmp(d);
                            const allowLmpCap = aeShouldCapSpriceToLmp(d);
                            const cap = (allowLmpCap && window.SpriceLmpCap)
                                ? SpriceLmpCap.apply(d, raw, aeEffectiveLmp)
                                : null;
                            const sprice = raw;
                            const atOrAboveLmp = allowLmpCap && (cap
                                ? cap.alert
                                : (lmpNow > 0 && sprice + 0.0001 >= lmpNow));
                            if (!(sprice > 0)) return '';
                            const live = parseFloat(d.price) || 0;
                            const redTri = atOrAboveLmp
                                ? (cap ? cap.triangleHtml : '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="S PRC capped at LMP $'
                                    + (lmpNow > 0 ? lmpNow.toFixed(2) : '') + '"></i>')
                                : '';
                            // Cap marks (same rules as /amazon-tabulator-view), Sprc Dil only: orange = LMP above Std Prc, brown = Std Prc max.
                            let capTris = '';
                            if (aeSpriceRule() === 'dil' && window.chClr && typeof chClr.capFlags === 'function') {
                                const rawDil = aeDilRawSprice(d);
                                if (rawDil > 0) {
                                    const flags = chClr.capFlags({ raw: rawDil, shown: sprice, lmp: lmpNow, std: parseFloat(d.STANDARD_PRICE) || 0, sgroiAtLmp: aeSgroiAtPrice(d, lmpNow) });
                                    capTris = flags ? (flags.reviewTri + flags.stdTri) : '';
                                }
                            }
                            const blueTri = (!atOrAboveLmp && live > 0 && sprice > 0
                                && Math.round(live * 100) !== Math.round(sprice * 100))
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + sprice.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                                : '';
                            const formatted = '$' + sprice.toFixed(2);
                            const priceHtml = atOrAboveLmp
                                ? '<span style="color:#dc3545;font-weight:600;">' + formatted + '</span>'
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
                        headerTooltip: "Double tick = Sprice is live on AliExpress. Cross = not pushed. Click a cross to push that SKU.",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const sku = String(d.sku || '').replace(/"/g, '&quot;');
                            const status = String(d.SPRICE_STATUS || '').toLowerCase();
                            if (status === 'processing') {
                                return '<i class="fas fa-spinner fa-spin" style="color:#ffc107;" title="Pushing…"></i>';
                            }
                            if (aeSpricePushed(d)) {
                                return '<i class="fa-solid fa-check-double" style="color:#28a745;font-size:16px;" title="Price pushed — live Price matches Sprice"></i>';
                            }
                            const shown = aePushablePrice(d);
                            if (!(shown > 0)) {
                                return '<span style="color:#adb5bd;" title="Not pushed — set Sprice first">-</span>';
                            }
                            const title = 'Not pushed — click to push $' + shown.toFixed(2);
                            return '<button type="button" class="btn btn-sm ae-push-row-btn" data-sku="' + sku
                                + '" title="' + title.replace(/"/g, '&quot;')
                                + '" style="border:none;background:none;color:#dc3545;padding:0;cursor:pointer;font-size:16px;">'
                                + '<i class="fa-solid fa-xmark"></i></button>';
                        },
                        cellClick: function(e, cell) {
                            const $t = $(e.target);
                            if (!$t.closest('.ae-push-row-btn').length) return;
                            e.stopPropagation();
                            const d = cell.getRow().getData() || {};
                            if (d.is_parent || aeSpricePushed(d)) return;
                            const sku = d.sku;
                            const price = aePushablePrice(d);
                            if (!sku || !(price > 0)) {
                                aeNotify('Set Sprice first', 'warning');
                                return;
                            }
                            aeApplyPushPatchToSku(sku, { SPRICE_STATUS: 'processing' });
                            aePushUpdatesInChunks([{ sku: sku, price: price, row: cell.getRow() }], $t.closest('.ae-push-row-btn'));
                        }
                    },
                    {
                        title: "SGROI%",
                        field: "sroi",
                        headerTooltip: "SGROI at the saved S PRC (Std Prc rule, LMP cap).",
                        sorter: function(a, b, aRow, bRow) {
                            const av = aeSpriceMetrics(aRow && aRow.getData ? aRow.getData() : {}).sroi;
                            const bv = aeSpriceMetrics(bRow && bRow.getData ? bRow.getData() : {}).sroi;
                            return av - bv;
                        },
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = aeSpriceMetrics(d).sroiRaw;
                            if (v === null || !isFinite(v)) return '';
                            return aePctHtml(v, 'groi');
                        }
                    },
                    {
                        title: "SGPFT%",
                        field: "sgpft",
                        sorter: function(a, b, aRow, bRow) {
                            const av = aeSpriceMetrics(aRow && aRow.getData ? aRow.getData() : {}).sgpft;
                            const bv = aeSpriceMetrics(bRow && bRow.getData ? bRow.getData() : {}).sgpft;
                            return av - bv;
                        },
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = aeSpriceMetrics(d).sgpftRaw;
                            if (v === null || !isFinite(v)) return '';
                            return aePctHtml(v, 'gpft');
                        }
                    },
                    {
                        title: "SNROI%",
                        field: "SNROI",
                        headerTooltip: "SNROI = SGROI on AliExpress (no Ads%). Same live value as the SGROI column.",
                        sorter: function(a, b, aRow, bRow) {
                            const av = aeSpriceMetrics(aRow && aRow.getData ? aRow.getData() : {}).sroi;
                            const bv = aeSpriceMetrics(bRow && bRow.getData ? bRow.getData() : {}).sroi;
                            return av - bv;
                        },
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = aeSpriceMetrics(d).sroiRaw;
                            if (v === null || !isFinite(v)) return '';
                            return aePctHtml(v, 'groi', { title: 'SNROI = SGROI (no Ads%)' });
                        }
                    },
                    {
                        title: "SNPFT%",
                        field: "SNPFT",
                        headerTooltip: "SNPFT = SGPFT on AliExpress (no Ads%). Same live value as the SGPFT column.",
                        sorter: function(a, b, aRow, bRow) {
                            const av = aeSpriceMetrics(aRow && aRow.getData ? aRow.getData() : {}).sgpft;
                            const bv = aeSpriceMetrics(bRow && bRow.getData ? bRow.getData() : {}).sgpft;
                            return av - bv;
                        },
                        hozAlign: "right",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = aeSpriceMetrics(d).sgpftRaw;
                            if (v === null || !isFinite(v)) return '';
                            return aePctHtml(v, 'gpft', { title: 'SNPFT = SGPFT (no Ads%)' });
                        }
                    },
                ],
                dataLoaded: function(data) {
                    if (aeFullTableData.length) {
                        allTableData = aeFullTableData;
                    } else if (!aeApplyingFilters && !aeSwapData) {
                        allTableData = Array.isArray(data) ? data : [];
                    }
                    aeSyncPushDatasets();
                    if (!$('#ae-row-type-filter').val()) {
                        $('#ae-row-type-filter').val('skus');
                    }
                    if (aeApplyingFilters || aeSwapData) {
                        try { updateSummary(); } catch (e) { console.error(e); }
                        if (typeof window.chPromoAutofitColumns === 'function') {
                            window.chPromoAutofitColumns(table);
                        }
                        return;
                    }
                    setTimeout(function() {
                        try {
                            if (typeof applyFilters === 'function') applyFilters();
                        } catch (e) { console.error(e); }
                        try { updateSummary(); } catch (e) { console.error(e); }
                        if (typeof window.chPromoAutofitColumns === 'function') {
                            window.chPromoAutofitColumns(table);
                        }
                    }, 0);
                },
                tableBuilt: function() {
                    if (!$('#ae-row-type-filter').val()) {
                        $('#ae-row-type-filter').val('skus');
                    }
                    setTimeout(function() {
                        try {
                            if (typeof applyFilters === 'function') applyFilters();
                        } catch (e) { console.error(e); }
                    }, 50);
                },
                dataFiltered: function(filters, rows) {
                    updateSummary(rows);
                },
                dataProcessed: function() {
                    updateSummary();
                },
                renderComplete: function() {
                    window.table = table;
                    updateSummary();
                    // #region agent log
                    try {
                        const visible = table.getData('active') || [];
                        const visibleParents = visible.filter(function(r) { return aeIsParentRow(r); }).map(function(r) { return r.sku; }).slice(0, 8);
                        aeDbgLog('D', 'aliexpress_pricing_view.blade.php:renderComplete', 'visible parent rows after render', {
                            visibleCount: visible.length,
                            visibleParentCount: visibleParents.length,
                            visibleParentSkus: visibleParents,
                            rowType: $('#ae-row-type-filter').val()
                        });
                    } catch (e) {}
                    // #endregion
                }
            });

            $('#pricing-sku-search').on('input', function() { applyFilters(); });
            $('#ae-row-type-filter').on('change', function() { applyFilters(); });
            $('#ae-inv-filter').on('change',    function() { applyFilters(); });
            $('#ae-gpft-filter, #ae-cvr-filter').on('change',   function() { applyFilters(); });
            $('#ae-roi-filter, #ae-nroi-filter, #ae-npft-filter').on('change', function() { applyFilters(); });
            $('#ae-al30-filter').on('change',   function() { applyFilters(); });
            $('#ae-sold-filter').on('change', function() {
                const v = $(this).val() || 'all';
                aeZeroSoldActive = (v === 'zero');
                aeMoreSoldActive = (v === 'more');
                aeSyncFilterBadgeActiveClasses();
                applyFilters();
            });

            // DIL dropdown (identical to TikTok manual dropdown)
            $(document).on('click', '.ae-dil-toggle', function(e) {
                e.stopPropagation();
                $(this).closest('.ae-manual-dropdown').toggleClass('show');
            });
            $(document).on('click', '.ae-dil-item', function(e) {
                e.preventDefault(); e.stopPropagation();
                $('.ae-dil-item').removeClass('active');
                $(this).addClass('active');
                const circle = $(this).find('.ae-sc').clone();
                $('#ae-dil-btn').html('').append(circle).append('DIL%');
                $(this).closest('.ae-manual-dropdown').removeClass('show');
                applyFilters();
            });
            $(document).on('click', function() {
                $('.ae-manual-dropdown').removeClass('show');
            });

            $('#ae-discount-type').on('change', function() { syncAeDiscountInputUi(); });
            // Prc Mode apply: target modes back-solve the exact S PRC (no Ads% on AliExpress, so SNROI = SGROI); the rest use applyAeDiscount().
            function aeApplyPrcMode() {
                if (targetSnroiModeActive || targetSgroiModeActive) {
                    const raw = String($('#ae-discount-input').val() || '').trim().replace(',', '.');
                    const t = parseFloat(raw);
                    if (raw === '' || !isFinite(t)) {
                        aeNotify('Please enter the target %', 'error');
                        return;
                    }
                    aeApplyTargetBackSolve(function (lp, ship, margin) {
                        return (lp * (1 + t / 100) + ship) / margin;
                    }, 'Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' ' + t + '%');
                    $('#ae-discount-input').val('');
                    return;
                }
                if (!decreaseModeActive && !increaseModeActive && !samePriceModeActive) {
                    aeNotify('Pick a Prc Mode first', 'warning');
                    return;
                }
                applyAeDiscount();
            }
            $('#ae-apply-discount-btn').on('click', function() { aeApplyPrcMode(); });
            $('#ae-discount-input').on('keypress', function(e) { if (e.which === 13) aeApplyPrcMode(); });

            function aeApplyTargetBackSolve(computeFn, labelPrefix) {
                if (selectedSkus.size === 0) {
                    aeNotify('Please check at least one SKU first', 'warning');
                    return;
                }

                const updates     = [];
                let updatedCount  = 0;
                let skippedNoLp   = 0;
                const skippedHigh = [];

                selectedSkus.forEach(sku => {
                    const rows = table.searchRows('sku', '=', sku);
                    if (!rows.length) return;
                    const row     = rows[0];
                    const rowData = row.getData();
                    if (rowData.is_parent) return;

                    const lp = parseFloat(rowData.lp) || 0;
                    if (lp <= 0) { skippedNoLp++; return; }
                    const ship = parseFloat(rowData.ship) || 0;
                    const marginRaw = parseFloat(rowData._margin);
                    const margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : 1;

                    const computed = computeFn(lp, ship, margin);
                    if (computed == null) { skippedHigh.push(sku); return; }
                    const newSprice = +computed.toFixed(2);
                    if (!isFinite(newSprice) || newSprice <= 0) return;

                    const prepared = aePrepareSpriceToSave(rowData, newSprice);
                    row.update({ sprice: prepared.sprice, sgpft: prepared.sgpft, sroi: prepared.sroi });
                    updates.push({ sku: sku, sprice: prepared.sprice });
                    updatedCount++;
                });

                if (updates.length === 0) {
                    if (skippedHigh.length > 0) {
                        aeNotify(`${labelPrefix} too high — must be less than each row's take-home margin.`, 'error');
                    } else {
                        aeNotify('No checked rows have a usable LP > 0', 'warning');
                    }
                    return;
                }

                saveSpriceUpdates(updates);
                let note = '';
                if (skippedNoLp > 0)    note += ` (${skippedNoLp} skipped — no LP)`;
                if (skippedHigh.length) note += ` (${skippedHigh.length} skipped — target ≥ margin)`;
                aeNotify(`${labelPrefix} applied to ${updatedCount} SKU(s)${note}`, 'success');
            }

            $('#ae-apply-target-roi-btn').on('click', function () {
                const rawInput = $('#ae-target-roi-input').val();
                const targetRoiPct = parseFloat(String(rawInput).replace(',', '.'));

                if (rawInput === '' || rawInput == null) {
                    aeNotify('Please enter a Target ROI%', 'error');
                    return;
                }
                if (!isFinite(targetRoiPct)) {
                    aeNotify('Target ROI% must be a number', 'error');
                    return;
                }

                const roiMultiplier = 1 + (targetRoiPct / 100);
                aeApplyTargetBackSolve(function (lp, ship, margin) {
                    return (lp * roiMultiplier + ship) / margin;
                }, `Target ROI ${targetRoiPct}%`);
            });

            $('#ae-apply-target-gpft-btn').on('click', function () {
                const rawInput = $('#ae-target-gpft-input').val();
                const targetGpftPct = parseFloat(String(rawInput).replace(',', '.'));

                if (rawInput === '' || rawInput == null) {
                    aeNotify('Please enter a Target GPFT%', 'error');
                    return;
                }
                if (!isFinite(targetGpftPct)) {
                    aeNotify('Target GPFT% must be a number', 'error');
                    return;
                }

                const targetFraction = targetGpftPct / 100;
                aeApplyTargetBackSolve(function (lp, ship, margin) {
                    const denom = margin - targetFraction;
                    if (denom <= 0) return null; // signals "target ≥ margin" skip
                    return (lp + ship) / denom;
                }, `Target GPFT ${targetGpftPct}%`);
            });

            $('#ae-target-roi-input').on('keypress', function (e) {
                if (e.which === 13) $('#ae-apply-target-roi-btn').click();
            });
            $('#ae-target-gpft-input').on('keypress', function (e) {
                if (e.which === 13) $('#ae-apply-target-gpft-btn').click();
            });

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

            // Std Prc cell edited — Sprice is rule-only (not editable).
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
                            applyAeStandardPriceToLinkedRows(sku, saved, response.applied_skus);
                            const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                            const msg = n > 1 ? ('Std Prc saved for ' + n + ' linked SKUs') : 'Std Prc saved';
                            if (window.toastr) toastr.success(msg); else if (typeof showToast === 'function') showToast(msg, 'success');
                        },
                        error: function() {
                            if (window.toastr) toastr.error('Failed to save Std Prc'); else if (typeof showToast === 'function') showToast('Failed to save Std Prc', 'error');
                        }
                    });
                    return;
                }
            });

            /*
             * Columns panel: shared with every Tabulator page (resources/views/partials/tabulator-column-manager.blade.php),
             * same panel as /amazon-tabulator-view. Saved with the same channel as before (aliexpress_pricing).
             */
            const AE_COLUMN_VIS_CHANNEL = 'aliexpress_pricing';
            function aeClassifyColumn(field, title) {
                const s = (String(field || '') + ' ' + String(title || '')).toLowerCase();
                if (/discount|disc\b/.test(s)) return 'discounts';
                if (/price|prc|lmp|roi|pft|profit|sprice|sroi|sgpft|snroi|snpft|^lp$|ship|sales|std/.test(s)) return 'pricing';
                if (/parent|image|sku|link|inv|stock|l30|dil|cvr/.test(s)) return 'basic';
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
                skip: function(field) { return field === '_ae_select' || field === '_select' || field === '_parent_expand' || field === 'lp'; },
                forceVisible: function(field) {
                    if (field === 'lp') return false;
                    if (field === 'ship') return true;
                    return undefined;
                }
            };
            @include('partials.tabulator-column-manager')

            // Build dropdown and apply server visibility once the table is built
            // Std Diff follows the row when Std Prc or the Price changes.
            table.on('rowUpdated', function(row) {
                try {
                    const c = row.getCell('std_prc_diff');
                    if (!c) return;
                    const el = c.getElement();
                    el.innerHTML = aeRenderStdPrcDiff(el, row.getData());
                } catch (e) { /* ignore */ }
            });

            table.on('tableBuilt', function() {
                applyColumnVisibilityFromServer();
                buildColumnDropdown();
                syncPriceModeUi();
                updateSelectedCount();
            });

            // Click filter badges → table filter only (never chart)
            $(document).on('click', '.ae-filter-badge', function(e) {
                e.preventDefault();
                e.stopPropagation();
                aeClearBadgeHoverTimer();
                aeHideBadgeChartModal();

                const filterKey = String($(this).data('filter') || '').toLowerCase();
                const wasZero = aeZeroSoldActive;
                const wasMore = aeMoreSoldActive;
                aeZeroSoldActive = aeMoreSoldActive = false;

                if (filterKey === 'zero_sold') {
                    aeZeroSoldActive = !wasZero;
                } else if (filterKey === 'more_sold') {
                    aeMoreSoldActive = !wasMore;
                }

                aeSyncFilterBadgeActiveClasses();
                applyFilters();
            });

            $('#refresh-pricing-table').on('click', function() {
                table.setData("/aliexpress/pricing-data");
            });

            $('#export-pricing-btn').on('click', function() {
                table.download("csv", "aliexpress_analytics_data.csv");
            });

            const AE_PUSH_CHUNK_SIZE = 40;

            function aePushUpdatesInChunks(updates, $btn) {
                if (!updates || updates.length === 0) {
                    aeNotify('Nothing to push', 'error');
                    return;
                }

                const $progressBtn = ($btn && $btn.length && !$btn.hasClass('ae-push-row-btn')) ? $btn : $();
                const origHtml = $progressBtn.length ? $progressBtn.html() : '';
                if ($progressBtn.length) {
                    $progressBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Pushing 0/' + updates.length + '…');
                }

                const chunks = [];
                for (let i = 0; i < updates.length; i += AE_PUSH_CHUNK_SIZE) {
                    chunks.push(updates.slice(i, i + AE_PUSH_CHUNK_SIZE));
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
                        aeNotify(`AliExpress push: ${totalPushed} ok, ${totalFailed} failed`, msgType);
                        if (allFails.length) {
                            console.warn('AliExpress push failures:', allFails);
                            const sample = allFails.slice(0, 3).map(f => `• ${f.sku}: ${f.error || 'failed'}`).join('\n');
                            const more = allFails.length > 3 ? `\n…and ${allFails.length - 3} more (see console)` : '';
                            aeNotify(`Failed:\n${sample}${more}`, 'error');
                        }
                        return;
                    }

                    if ($progressBtn.length) {
                        $progressBtn.html('<i class="fas fa-spinner fa-spin"></i> Pushing ' + Math.min((idx + 1) * AE_PUSH_CHUNK_SIZE, updates.length) + '/' + updates.length + '…');
                    }

                    const payload = chunks[idx].map(function(u) {
                        return { sku: u.sku, price: u.price };
                    });

                    $.ajax({
                        url: '{{ route("aliexpress.pricing.push") }}',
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
                                aeApplyPushPatchToSku(r.sku, {
                                    price: r.price,
                                    SPRICE_STATUS: 'pushed',
                                    SPRICE_PUSHED_VALUE: r.price
                                });
                            });
                            (res.results || []).filter(r => !r.success).forEach(r => {
                                allFails.push(r);
                                aeApplyPushPatchToSku(r.sku, { SPRICE_STATUS: 'error' });
                            });
                        },
                        error: function(xhr) {
                            const r = xhr.responseJSON || {};
                            const err = r.message || r.error || ('HTTP ' + xhr.status);
                            chunks[idx].forEach(u => {
                                allFails.push({ sku: u.sku, error: err });
                                aeApplyPushPatchToSku(u.sku, { SPRICE_STATUS: 'error' });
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

            function aePushSelectedPrices() {
                if (!selectedSkus || selectedSkus.size === 0) {
                    aeNotify('Select SKUs first', 'warning');
                    return;
                }

                const updates = [];
                const skipped = [];
                selectedSkus.forEach(sku => {
                    const rows = table.searchRows('sku', '=', sku);
                    if (!rows.length) return;
                    const d = rows[0].getData();
                    if (d.is_parent) return;
                    const price = aePushablePrice(d) || (parseFloat(d.price) > 0 ? parseFloat(d.price) : 0);
                    if (!(price > 0)) {
                        skipped.push(sku);
                        return;
                    }
                    updates.push({ sku: sku, price: +price.toFixed(2) });
                });

                if (updates.length === 0) {
                    aeNotify('No selected SKU has a positive SPRICE or Price to push', 'error');
                    return;
                }

                const extra = [];
                if (skipped.length) extra.push(skipped.length + ' skipped — no SPRICE/Price');
                const summary = 'Push ' + updates.length + ' price' + (updates.length !== 1 ? 's' : '') + ' live to AliExpress?'
                    + (extra.length ? '\n(' + extra.join('; ') + ')' : '');
                if (!confirm(summary)) return;
                aePushUpdatesInChunks(updates, $('#ae-push-price-btn'));
            }

            $('#ae-push-price-btn').on('click', aePushSelectedPrices);

            function aeSyncPricingApi(mode, $btn) {
                const originalHtml = $btn.html();
                const $status = $('#ae-sync-api-status');
                const label = mode === 'orders' ? 'orders' : (mode === 'views' ? 'views' : 'price');
                $('#ae-sync-price-btn, #ae-sync-orders-btn, #ae-sync-views-btn').prop('disabled', true);
                $btn.html('<i class="fas fa-spinner fa-spin"></i> Syncing…');
                $status.removeClass('text-success text-danger').addClass('text-muted').text('Pulling ' + label + ' from AliExpress API…');

                $.ajax({
                    url: '{{ route("aliexpress.pricing.sync.api") }}',
                    type: 'POST',
                    timeout: 0,
                    data: {
                        _token: '{{ csrf_token() }}',
                        mode: mode,
                        days: 60
                    },
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    success: function(response) {
                        const msg = (response && response.message) ? response.message : ('AliExpress ' + label + ' synced.');
                        if (response && response.success === false) {
                            $status.removeClass('text-muted text-success').addClass('text-danger').text(msg);
                            if (window.toastr) toastr.error(msg); else alert(msg);
                            return;
                        }
                        $status.removeClass('text-muted text-danger').addClass('text-success').text(msg);
                        if (window.toastr) toastr.success(msg); else alert(msg);
                        table.setData('/aliexpress/pricing-data');
                        aeLoadOrderBadgeStats();
                    },
                    error: function(xhr) {
                        let message = 'AliExpress ' + label + ' sync failed.';
                        const j = xhr.responseJSON;
                        if (j && j.message) message = j.message;
                        else if (xhr.status === 419) message = 'Session expired. Refresh the page and try again.';
                        else if (xhr.status === 0) message = 'Request timed out or network error. Try again on the server.';
                        $status.removeClass('text-muted text-success').addClass('text-danger').text(message);
                        if (window.toastr) toastr.error(message); else alert(message);
                    },
                    complete: function() {
                        $('#ae-sync-price-btn, #ae-sync-orders-btn, #ae-sync-views-btn').prop('disabled', false);
                        $btn.html(originalHtml);
                    }
                });
            }

            $('#ae-sync-price-btn').on('click', function() {
                if (!confirm('Sync list price + AE stock from AliExpress API?\n\nThis may take several minutes.')) return;
                aeSyncPricingApi('price', $(this));
            });

            $('#ae-sync-orders-btn').on('click', function() {
                if (!confirm('Sync orders (AL30 / sales) from AliExpress API for the last 60 days?\n\nThis may take several minutes.')) return;
                aeSyncPricingApi('orders', $(this));
            });

            $('#ae-sync-views-btn').on('click', function() {
                if (!confirm('Sync L30 page views + CVR from AliExpress API?\n\nThis may take several minutes.')) return;
                aeSyncPricingApi('views', $(this));
            });

            function aeOpenLmpModal(sku, entries) {
                aeLmpModalSku = sku || '';
                $('#aeLmpModalSku').text(aeLmpModalSku);
                $('#aeLmpNewPrice').val('');
                $('#aeLmpNewShip').val('');
                $('#aeLmpNewLink').val('');
                const tbody = $('#aeLmpEntriesContainer');
                tbody.empty();
                const list = Array.isArray(entries) && entries.length > 0 ? entries : [];
                list.forEach(function(entry) {
                    aeAppendLmpTableRow(
                        tbody,
                        entry.price !== undefined && entry.price !== null ? entry.price : '',
                        entry.link || '',
                        !!entry.ignored,
                        aeLmpEntryShip(entry)
                    );
                });
                aeUpdateLmpLowestHighlight();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('aeLmpModal')).show();
            }
            function aeLmpParseNum(raw) {
                if (raw === '' || raw == null) return null;
                const n = parseFloat(raw);
                return isNaN(n) ? null : n;
            }
            function aeLmpLandedFromTr(tr) {
                const price = aeLmpParseNum($(tr).find('.ae-lmp-price').val());
                if (price === null || !(price > 0)) return null;
                const ship = aeLmpParseNum($(tr).find('.ae-lmp-ship').val());
                const s = (ship !== null && ship > 0) ? ship : 0;
                return Math.round((price + s) * 100) / 100;
            }
            function aeAppendLmpTableRow(tbody, price, link, ignored, ship) {
                const tr = $('<tr class="ae-lmp-entry-row">' +
                    '<td class="ae-lmp-num text-center align-middle"></td>' +
                    '<td class="align-middle">' +
                        '<input type="number" step="0.01" min="0" class="form-control form-control-sm ae-lmp-price border-0 bg-transparent" style="max-width:90px" placeholder="Price" title="Item price">' +
                        '<div class="ae-lmp-landed-display small fw-semibold" title="Price + shipping"></div>' +
                        '<span class="ae-lmp-lowest-badge"></span>' +
                    '</td>' +
                    '<td class="align-middle"><input type="number" step="0.01" min="0" class="form-control form-control-sm ae-lmp-ship border-0 bg-transparent" style="max-width:80px" placeholder="0.00" title="Shipping"></td>' +
                    '<td class="align-middle"><input type="text" class="form-control form-control-sm ae-lmp-link d-inline-block me-1" style="max-width:220px" placeholder="https://..."> <a href="#" class="btn btn-sm btn-outline-primary ae-lmp-open-link" target="_blank" rel="noopener" title="Open link"><i class="fas fa-external-link-alt"></i></a></td>' +
                    '<td class="align-middle text-center"><input type="checkbox" class="form-check-input lmp-ignore-cb" title="Ignore for L1"></td>' +
                    '<td class="align-middle"><button type="button" class="btn btn-sm btn-outline-danger ae-lmp-remove-row" title="Remove"><i class="fas fa-trash-alt"></i></button></td></tr>');
                tr.find('.ae-lmp-price').val(price !== '' && price != null ? price : '');
                tr.find('.ae-lmp-ship').val(ship !== '' && ship != null && parseFloat(ship) > 0 ? ship : '');
                tr.find('.ae-lmp-link').val(link || '');
                if (ignored) {
                    tr.addClass('lmp-ignored-row');
                    tr.find('.lmp-ignore-cb').prop('checked', true);
                }
                tbody.append(tr);
                tr.find('.ae-lmp-remove-row').on('click', function(e) {
                    e.preventDefault();
                    tr.remove();
                    aeRenumberLmpRows();
                    aeUpdateLmpLowestHighlight();
                    aeSaveLmpEntriesNow();
                });
                tr.find('.ae-lmp-price, .ae-lmp-ship, .ae-lmp-link').on('input', function() {
                    aeUpdateLmpLowestHighlight();
                    aeScheduleLmpAutosave();
                });
                tr.find('.ae-lmp-open-link').on('click', function(e) {
                    e.preventDefault();
                    const href = (tr.find('.ae-lmp-link').val() || '').trim();
                    if (href && (href.startsWith('http://') || href.startsWith('https://'))) window.open(href, '_blank');
                });
                aeRenumberLmpRows();
            }
            function aeRenumberLmpRows() {
                $('#aeLmpEntriesContainer .ae-lmp-entry-row').each(function(i) {
                    $(this).find('.ae-lmp-num').text(i + 1);
                    $(this).find('.lmp-ignore-cb')
                        .attr('data-id', 'aliexpress-' + (i + 1))
                        .attr('data-marketplace', 'aliexpress')
                        .attr('data-sku', aeLmpModalSku || '');
                });
            }
            function aeUpdateLmpLowestHighlight() {
                let minVal = null;
                let minTr = null;
                $('#aeLmpEntriesContainer .ae-lmp-entry-row').each(function() {
                    const tr = $(this);
                    const ignored = tr.find('.lmp-ignore-cb').is(':checked');
                    tr.toggleClass('lmp-ignored-row', ignored);
                    tr.removeClass('table-dark');
                    tr.find('.ae-lmp-lowest-badge').empty();
                    const landed = aeLmpLandedFromTr(tr);
                    const ship = aeLmpParseNum(tr.find('.ae-lmp-ship').val());
                    const $landed = tr.find('.ae-lmp-landed-display');
                    if (landed !== null && ship !== null && ship > 0) {
                        const itemPrice = aeLmpParseNum(tr.find('.ae-lmp-price').val()) || 0;
                        $landed.text(landed.toFixed(2)).attr('title', itemPrice.toFixed(2) + ' + ' + ship.toFixed(2) + ' ship');
                    } else {
                        $landed.text('').removeAttr('title');
                    }
                    if (ignored) return;
                    if (landed !== null) {
                        if (minVal === null || landed < minVal) { minVal = landed; minTr = tr; }
                    }
                });
                if (minTr && minVal !== null) {
                    minTr.addClass('table-dark');
                    minTr.find('.ae-lmp-lowest-badge').html(' <span class="badge bg-info">LOWEST</span>');
                }
            }
            let aeLmpSaveTimer = null;
            let aeLmpSaveInFlight = false;
            let aeLmpSaveQueued = false;

            function aeCollectLmpEntries() {
                const entries = [];
                $('#aeLmpEntriesContainer .ae-lmp-entry-row').each(function() {
                    const price = $(this).find('.ae-lmp-price').val();
                    const shipRaw = aeLmpParseNum($(this).find('.ae-lmp-ship').val());
                    const ship = (shipRaw !== null && shipRaw > 0) ? Math.round(shipRaw * 100) / 100 : 0;
                    const link = $(this).find('.ae-lmp-link').val();
                    const ignored = $(this).find('.lmp-ignore-cb').is(':checked');
                    if (price || link) {
                        const priceNum = price ? parseFloat(price) : null;
                        const landed = (priceNum > 0) ? Math.round((priceNum + ship) * 100) / 100 : null;
                        entries.push({
                            price: priceNum,
                            ship: ship,
                            delivery: ship,
                            shipping_cost: ship,
                            total_price: landed,
                            link: link ? String(link).trim() : null,
                            ignored: ignored
                        });
                    }
                });
                return entries;
            }
            function aeSyncLmpToTable(entries) {
                if (!table || !aeLmpModalSku) return;
                const extra = aeLmpLowestFromEntries(entries);
                try {
                    const rows = table.searchRows('sku', '=', aeLmpModalSku);
                    (rows || []).forEach(function(row) {
                        row.update({
                            lmp_entries: entries,
                            lmp: extra.lmp,
                            lmp_price: extra.lmp,
                            lmp_link: extra.lmp_link,
                            lmp_ignored_price: extra.lmp ? null : extra.ignored_price
                        });
                        try { row.reformat(); } catch (e) { /* ignore */ }
                        if (typeof applyChannelSpriceFromStdChange === 'function') {
                            applyChannelSpriceFromStdChange(row);
                        }
                    });
                } catch (e) { /* ignore */ }
                if (typeof updateSummary === 'function') {
                    try { updateSummary(); } catch (e) { /* ignore */ }
                }
            }
            function aeSetLmpAutosaveStatus(text, kind) {
                const $el = $('#aeLmpAutosaveStatus');
                if (!$el.length) return;
                $el.removeClass('text-muted text-success text-danger text-warning');
                $el.addClass(kind === 'error' ? 'text-danger' : (kind === 'ok' ? 'text-success' : 'text-muted'));
                $el.text(text);
            }
            function aeSaveLmpEntriesNow() {
                if (!aeLmpModalSku) return;
                if (aeLmpSaveInFlight) {
                    aeLmpSaveQueued = true;
                    return;
                }
                const entries = aeCollectLmpEntries();
                aeLmpSaveInFlight = true;
                aeSetLmpAutosaveStatus('Saving…', 'muted');
                $.ajax({
                    url: '{{ route("aliexpress.lmp.save") }}',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: {
                        _token: '{{ csrf_token() }}',
                        sku: aeLmpModalSku,
                        lmp_entries: entries
                    },
                    success: function() {
                        aeSetLmpAutosaveStatus('Saved', 'ok');
                        aeSyncLmpToTable(entries);
                    },
                    error: function() {
                        aeSetLmpAutosaveStatus('Save failed', 'error');
                        aeNotify('Failed to save LMP', 'error');
                    },
                    complete: function() {
                        aeLmpSaveInFlight = false;
                        if (aeLmpSaveQueued) {
                            aeLmpSaveQueued = false;
                            aeSaveLmpEntriesNow();
                        }
                    }
                });
            }
            function aeScheduleLmpAutosave() {
                clearTimeout(aeLmpSaveTimer);
                aeLmpSaveTimer = setTimeout(aeSaveLmpEntriesNow, 400);
            }
            $('#aeLmpAddRowBtn').on('click', function() {
                const price = $('#aeLmpNewPrice').val();
                const ship = $('#aeLmpNewShip').val();
                const link = $('#aeLmpNewLink').val();
                if (!price && !link) {
                    aeNotify('Enter Price or Link', 'warning');
                    return;
                }
                aeAppendLmpTableRow($('#aeLmpEntriesContainer'), price || '', link || '', false, ship || 0);
                $('#aeLmpNewPrice').val('');
                $('#aeLmpNewShip').val('');
                $('#aeLmpNewLink').val('');
                aeUpdateLmpLowestHighlight();
                aeSaveLmpEntriesNow();
            });
            $('#aeLmpClearFormBtn').on('click', function() {
                $('#aeLmpNewPrice').val('');
                $('#aeLmpNewShip').val('');
                $('#aeLmpNewLink').val('');
            });
            LmpIgnore.bind({
                modal: '#aeLmpModal',
                marketplace: 'aliexpress',
                sku: function() { return aeLmpModalSku; },
                onToggled: function() {
                    aeUpdateLmpLowestHighlight();
                    aeSaveLmpEntriesNow();
                }
            });
            $(document).on('change', '#aeLmpModal .lmp-ignore-cb', function() {
                aeUpdateLmpLowestHighlight();
                aeSaveLmpEntriesNow();
            });

            // ── Badge trend chart (line only — same as Shein / eBay 3) ──────
            let aeBadgeLineChart = null;
            let aeBadgeMetric    = '';
            let aeBadgeDays      = 30;
            let aeBadgeAjax      = null;

            const aeDollarMetrics  = ['total_pft', 'total_sales', 'total_cogs'];
            const aePercentMetrics = ['avg_gpft', 'avg_roi', 'avg_dil', 'cvr'];

            const aeBadgeLabels = {
                total_pft: 'Profit',
                total_sales: 'Sales',
                total_al30: 'AL30',
                avg_gpft: 'GPFT%',
                avg_roi: 'GROI%',
                avg_dil: 'DIL%',
                total_cogs: 'COGS',
                total_sku: 'SKU',
                zero_sold: '0 Sold',
                more_sold: 'Sold >0',
                total_views: 'Views',
                cvr: 'CVR%',
                missing_count: 'Missing',
                map_count: 'Map',
                nmap_count: 'N Map',
            };

            function aeFormatChartVal(v) {
                const n = Number(v);
                const x = Number.isFinite(n) ? n : 0;
                if (aeDollarMetrics.includes(aeBadgeMetric)) {
                    return '$' + Math.round(x).toLocaleString('en-US');
                }
                if (aePercentMetrics.includes(aeBadgeMetric)) {
                    if (aeBadgeMetric === 'avg_dil' || aeBadgeMetric === 'cvr') {
                        return (Math.round(x * 10) / 10) + '%';
                    }
                    return Math.round(x) + '%';
                }
                return Math.round(x).toLocaleString('en-US');
            }

            function aeBadgeChartModalTitle() {
                const part = aeBadgeLabels[aeBadgeMetric] || aeBadgeMetric;
                const daily = (aeBadgeMetric === 'total_sales' || aeBadgeMetric === 'total_al30' || aeBadgeMetric === 'total_pft')
                    ? 'Daily orders'
                    : 'Daily snapshot';
                return 'Aliexpress – ' + part + ' Trend (' + daily + ')';
            }

            function aeRenderLineChart(points) {
                if (!Array.isArray(points) || !points.length) return false;

                const labels = points.map(function(p) { return p.date; });
                const values = points.map(function(p) { return Number(p.value) || 0; });
                const sorted = values.slice().sort(function(a, b) { return a - b; });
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
                const yMin = Math.min(0, dataMin - pad);
                const yMax = dataMax + pad;

                const dotColors = values.map(function(v, i) {
                    if (i === 0) return '#6c757d';
                    return v < values[i - 1] ? '#dc3545' : (v > values[i - 1] ? '#28a745' : '#6c757d');
                });
                // Same as dots: green = up vs prior day, red = down. Never paint every positive value red.
                const labelColors = dotColors.slice();

                const medianLinePlugin = {
                    id: 'aeBadgeMedianLine',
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
                    id: 'aeBadgeValueLabels',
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
                            c.fillStyle = labelColors[i] || '#6c757d';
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
                    url: '{{ route("aliexpress.badge.chart") }}',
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

            function aeOpenBadgeChartModal(metricKey) {
                aeBadgeMetric = metricKey;
                aeBadgeDays   = 30;
                $('#aeBadgeChartRange').val('30');
                $('#aeBadgeChartTitle').text(aeBadgeChartModalTitle());
                bootstrap.Modal.getOrCreateInstance(document.getElementById('aeBadgeChartModal')).show();
                aeLoadChart();
            }

            $(document).on('click', '.ae-badge-chart', function(e) {
                if ($(this).hasClass('ae-filter-badge')) return;
                e.stopPropagation();
                const m = $(this).data('metric');
                if (m) aeOpenBadgeChartModal(m);
            });

            $(document).on('change', '#aeBadgeChartRange', function() {
                const raw = $(this).val();
                const d = raw === '0' ? 0 : (parseInt(raw, 10) || 30);
                if (d === aeBadgeDays) return;
                aeBadgeDays = d;
                $('#aeBadgeChartTitle').text(aeBadgeChartModalTitle());
                aeLoadChart();
            });
        });
    </script>
@endsection
