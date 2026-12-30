@extends('layouts.vertical', ['title' => 'Faire - Analytics', 'sidenav' => 'condensed'])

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
        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0 !important;
        }
        #faire-pricing-table .tabulator-header .tabulator-col {
            background: #dbeafe !important;
            background-color: #dbeafe !important;
        }
        #faire-pricing-table .tabulator-header .tabulator-col[tabulator-field="_fr_select"] .tabulator-col-title,
        #faire-pricing-table .tabulator-header .tabulator-col[tabulator-field="_parent_expand"] .tabulator-col-title {
            writing-mode: horizontal-tb;
            transform: none;
            height: auto;
        }
        .tabulator-row.fr-parent-row,
        .tabulator-row.fr-parent-row .tabulator-cell {
            background-color: #fffef2 !important;
            font-weight: 700 !important;
            min-height: 48px !important;
            color: #1e3a5f;
        }
        .tabulator-row.fr-parent-row .tabulator-cell {
            min-height: 48px !important; height: 48px !important;
            padding-top: 8px !important; padding-bottom: 8px !important;
            overflow: visible !important; vertical-align: middle !important;
        }
        .tabulator-row.fr-parent-row:hover,
        .tabulator-row.fr-parent-row:hover .tabulator-cell {
            background-color: #93c5fd !important;
        }
        #faire-pricing-table .tabulator-calcs-top,
        #faire-pricing-table .tabulator-calcs-holder {
            display: none !important;
        }
        .tabulator .tabulator-footer {
            background: #f8fafc !important; border-top: 1px solid #e2e8f0 !important;
            padding: 10px 16px !important;
        }
        /* Toolbar: compact controls (matches /ebay2-tabulator-view) */
        .fr-toolbar-row {
            row-gap: 4px;
            column-gap: 4px !important;
        }
        .fr-toolbar-row > .form-select.pricing-filter-item { padding-left: 6px; padding-right: 20px; background-position: right 4px center; }
        .fr-toolbar-row > input.form-control { width: 120px !important; }
        .fr-toolbar-row > .form-select,
        .fr-toolbar-row .form-select.pricing-filter-item,
        .fr-toolbar-row > .btn,
        .fr-toolbar-row > .dropdown > .btn,
        .fr-toolbar-row > .btn-group > .btn {
            padding: 3px 10px;
            font-size: 0.8125rem;
            line-height: 1.3;
            min-height: 30px;
        }
        .fr-toolbar-row .form-select {
            padding-right: 24px;
            background-position: right 6px center;
            width: auto;
            display: inline-block;
        }
        .fr-toolbar-row .dropdown-menu {
            font-size: 0.8125rem;
        }
        #faire-pricing-table .tabulator-cell {
            white-space: nowrap;
        }
        #fr-image-hover-preview {
            pointer-events: auto;
            z-index: 10050;
        }
        /* Badges above the filter controls (matches /ebay2-tabulator-view) */
        #fr-summary-stats {
            order: -1;
            padding: 0.5rem 0.7rem !important;
            margin-top: 0 !important;
            margin-bottom: 0.5rem !important;
        }
        #fr-summary-stats .ebay2-summary-badge-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: clamp(0.2rem, 0.5vw, 0.45rem);
            width: 100%;
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'faire'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'faire'])
        #fr-summary-stats .fr-filter-badge.active-filter {
            box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.45);
            outline: 2px solid #0d6efd;
        }
        #fr-summary-stats .ebay2-summary-badge-row > .badge {
            flex: 0 0 auto;
            min-width: 0;
            font-size: clamp(0.62rem, 0.35rem + 0.85vw, 1.05rem);
            padding: clamp(0.28rem, 0.4vw, 0.5rem) clamp(0.2rem, 0.5vw, 0.5rem);
            font-weight: bold;
            box-sizing: border-box;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            white-space: nowrap;
        }

        /* Metric history modal — full width (theme uses --tz-modal-width / --tz-modal-margin) */
        #frMetricChartModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #frMetricChartModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #frMetricChartModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Faire - Analytics',
        'sub_title'  => '',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-body py-2 d-flex flex-column">
                    {{-- Filter toolbar (compact UI matches /ebay2-tabulator-view) --}}
                    <div class="d-flex align-items-center flex-wrap gap-2 fr-toolbar-row">
                        <input type="text" id="fr-pricing-parent-search" class="form-control form-control-sm"
                            style="width:160px; display:inline-block;" placeholder="Search Parent..." title="Filter by Parent column">
                        <input type="text" id="fr-pricing-sku-search" class="form-control form-control-sm"
                            style="width:160px; display:inline-block;" placeholder="Search SKU...">

                        <select id="fr-row-type-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">All Rows</option>
                            <option value="parents">Parents</option>
                            <option value="skus" selected>SKUs</option>
                        </select>
                        <select id="fr-inv-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">INV</option>
                            <option value="zero">0 INV</option>
                            <option value="more" selected>INV &gt; 0</option>
                        </select>
                        <select id="fr-stock-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">Faire stock</option>
                            <option value="zero">0 Faire stock</option>
                            <option value="more">Faire stock &gt; 0</option>
                        </select>
                        <select id="fr-gpft-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">GPFT%</option>
                            <option value="negative">Negative</option>
                            <option value="0-10">0–10%</option>
                            <option value="10-20">10–20%</option>
                            <option value="20-30">20–30%</option>
                            <option value="30-40">30–40%</option>
                            <option value="40-50">40–50%</option>
                            <option value="50plus">Above 50%</option>
                        </select>
                        <select id="fr-cvr-filter" class="form-select form-select-sm pricing-filter-item" title="CVR = Units sold ÷ Page views (Faire Performance sheet)">
                            <option value="all">CVR%</option>
                            <option value="0-0">0%</option>
                            <option value="0-2">0-2%</option>
                            <option value="2-4">2-4%</option>
                            <option value="4-7">4-7%</option>
                            <option value="7-13">7-13%</option>
                            <option value="13plus">13%+</option>
                        </select>
                        <select id="fr-roi-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">ROI%</option>
                            <option value="lt40">&lt; 40%</option>
                            <option value="40-75">40–75%</option>
                            <option value="75-125">75–125%</option>
                            <option value="gt125">125%+</option>
                        </select>
                        {{-- NROI% / NPFT% band filters (same bands as the colours; Faire has no Ads%, so NROI = GROI and NPFT = GPFT) --}}
                        <select id="fr-nroi-filter" class="form-select form-select-sm pricing-filter-item" title="NROI% — same bands as the NROI% colours">
                            <option value="all">NROI%</option>
                            <option value="lt-40">&lt; 40%</option>
                            <option value="40-70">40–70%</option>
                            <option value="70-125">70–125%</option>
                            <option value="gte-125">≥ 125%</option>
                        </select>
                        <select id="fr-npft-filter" class="form-select form-select-sm pricing-filter-item" title="NPFT% — same bands as the NPFT% colours">
                            <option value="all">NPFT%</option>
                            <option value="lte-10">≤ 10%</option>
                            <option value="10-20">10–20%</option>
                            <option value="20-33">20–33%</option>
                            <option value="gte-33">≥ 33%</option>
                        </select>
                        <select id="fr-fqty-filter" class="form-select form-select-sm pricing-filter-item" title="Units sold (Faire daily data)">
                            <option value="all">Sold</option>
                            <option value="more">Sold &gt; 0</option>
                            <option value="0">0 Sold</option>
                            <option value="0-10">1–10</option>
                            <option value="10plus">10+</option>
                        </select>
                        <select id="pl30-trend-filter" class="form-select form-select-sm pricing-filter-item"
                            title="PF L30 arrow: Up = PF L30 &gt; F L30, Down = PF L30 &lt; F L30, Equal = same">
                            <option value="all" selected>PF L30 &#8593;&#8595;</option>
                            <option value="up">&#8593; Up</option>
                            <option value="down">&#8595; Down</option>
                            <option value="equal">&ndash; Equal</option>
                        </select>
                        <select id="fr-dil-filter" class="form-select form-select-sm pricing-filter-item">
                            <option value="all">DIL%</option>
                            <option value="red">Red &lt;25%</option>
                            <option value="green">Green 25-50%</option>
                            <option value="pink">Pink 50%+</option>
                        </select>

                        <button type="button" id="fr-refresh-pricing" class="btn btn-sm btn-outline-primary pricing-filter-item" title="Reload table">
                            <i class="fa fa-refresh"></i>
                        </button>
                        <button type="button" id="fr-export-pricing" class="btn btn-sm btn-success pricing-filter-item" title="Export CSV" aria-label="Export CSV">
                            <i class="fas fa-file-csv"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-primary pricing-filter-item" data-bs-toggle="modal"
                            data-bs-target="#uploadFaireViewsModal" title="Upload Faire Performance sheet (replaces previous upload)">
                            <i class="fa fa-upload"></i> Views
                        </button>
                        <div class="dropdown d-inline-block pricing-filter-item">
                            <button class="btn btn-sm btn-secondary dropdown-toggle" type="button" id="frColumnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Columns" aria-label="Columns">
                                <i class="fa fa-eye"></i>
                            </button>
                            <ul class="dropdown-menu" aria-labelledby="frColumnVisibilityDropdown" id="fr-column-dropdown-menu">
                            </ul>
                        </div>
                        {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view). Same Price keeps this page's behaviour: one SPRICE for every SKU row. --}}
                        <div class="btn-group pricing-filter-item">
                            <button type="button" id="fr-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                                <i class="fas fa-percent"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end" id="fr-price-pct-dropdown">
                                <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="same" title="One SPRICE for every SKU row"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter (ticked SKUs)"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter (ticked SKUs)"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                                <li><a class="dropdown-item" href="#" id="menu-clear-sprice-btn" title="Clear S PRC of the selected SKUs"><i class="fas fa-eraser text-danger"></i> Clear SPRICE</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                            </ul>
                        </div>
                        @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'faire'])
                        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'faire'])
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'faire', 'amzRuleMode' => 'dec'])
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'faire', 'amzRuleMode' => 'inc'])
                        <button type="button" id="fr-push-to-faire-btn" class="btn btn-sm btn-primary pricing-filter-item" style="display: none;"
                            title="Push SPRICE for selected SKUs to Faire (or all with SPRICE if none selected)">
                            <i class="fas fa-upload"></i> Push to Faire
                        </button>

                        <!-- Play / Pause parent navigation -->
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

                        {{-- Sync API sits in the toolbar's 2nd row (was its own row above the filters) --}}
                        <button type="button" class="btn btn-sm btn-warning text-dark fw-bold pricing-filter-item fr-sync-badge" id="frSyncFromApiBtn"
                            title="Pulls live listings, wholesale price, and stock into faire_metric (API only)">
                            <i class="fas fa-cloud-download-alt me-1"></i>Sync API
                        </button>
                        <span id="frSyncFromApiStatus" class="small text-muted text-nowrap"></span>
                    </div>

                    <div id="fr-discount-container" class="p-2 bg-light border rounded mb-2" style="display:none;">
                        <div class="d-flex align-items-center flex-wrap gap-2">
                            <span id="fr-selected-skus-count" class="fw-bold text-secondary"></span>
                            <span id="fr-discount-input-label" class="fw-bold small" style="display:none;"></span>
                            <span id="fr-discount-type-wrap">
                            <select id="fr-discount-type" class="form-select form-select-sm" style="width:120px;">
                                <option value="percentage">Percentage</option>
                                <option value="value">Value ($)</option>
                            </select>
                            </span>
                            <input type="number" id="fr-discount-input" class="form-control form-control-sm" placeholder="Enter %" step="0.01" style="width:110px;">
                            <button id="fr-apply-discount-btn" type="button" class="btn btn-primary btn-sm">Apply</button>
                            <button id="fr-clear-sprice-btn" type="button" class="btn btn-danger btn-sm">
                                <i class="fas fa-eraser"></i> Clear SPRICE
                            </button>
                        </div>
                    </div>

                    <div id="fr-summary-stats" class="mt-2 p-3 bg-light rounded">
                        <div class="ebay2-summary-badge-row" role="group" aria-label="Summary metrics">
                            <div id="analytics-cards">
                                <x-analytics-card title="L30 · Sales & Profit">
                                    <span class="badge bg-primary fs-6 p-2 fr-badge-chart fr-hover-chart" id="fr-total-sales-badge" data-metric="total_sales" style="font-weight:700;cursor:pointer;" title="Click or hover (½s) for daily trend">Sales: $0</span>
                                    <span class="badge bg-warning fs-6 p-2 fr-badge-chart fr-hover-chart" id="fr-total-fqty-badge" data-metric="total_al30" style="font-weight:700;color:#111;cursor:pointer;" title="Click or hover for daily trend (units)">Sold: 0</span>
                                    <span class="badge bg-success fs-6 p-2 d-none fr-badge-chart fr-hover-chart" id="fr-total-profit-badge" data-metric="total_pft" style="font-weight:700;cursor:pointer;" aria-hidden="true" title="View trend">Profit: 0</span>
                                    <span class="badge bg-info fs-6 p-2 fr-badge-chart fr-hover-chart" id="fr-avg-gpft-badge" data-metric="avg_gpft" style="font-weight:700;color:#111;cursor:pointer;" title="Same as Faire Sales Data: total order-style profit ÷ total sales (0.75×wholesale revenue − LP×qty). Click or hover for trend.">PFt: 0%</span>
                                    <span class="badge bg-secondary fs-6 p-2 fr-badge-chart fr-hover-chart" id="fr-avg-roi-badge" data-metric="avg_roi" style="font-weight:700;color:#111;cursor:pointer;" title="Click or hover for daily trend">ROI: 0%</span>
                                </x-analytics-card>
                                <x-analytics-card title="Listing">
                                    <span class="badge bg-info fs-6 p-2" id="fr-total-views-badge" style="font-weight:700;color:#111;" title="Σ Page views from the latest Faire Performance sheet upload">Views: 0</span>
                                    <span class="badge bg-danger fs-6 p-2" id="fr-avg-cvr-badge" style="font-weight:700;" title="CVR = Σ Units sold ÷ Σ Page views × 100 (Faire Performance sheet)">CVR: 0%</span>
                                    @include('partials.analytics-dil-badge', ['dilChannel' => 'faire'])
                                </x-analytics-card>
                                <x-analytics-card title="Sold">
                                    <span class="badge fs-6 p-2 fr-hover-chart fr-filter-badge" id="fr-zero-sold-badge" data-metric="zero_sold" data-filter="zero_sold" style="font-weight:700;background:#dc3545;color:#fff;cursor:pointer;" title="Click to filter table · Hover ½s for daily trend">0 Sold: 0</span>
                                    <span class="badge fs-6 p-2 fr-hover-chart fr-filter-badge" id="fr-more-sold-badge" data-metric="more_sold" data-filter="more_sold" style="font-weight:700;background:#b6e0fe;color:#0f172a;cursor:pointer;" title="Click to filter table · Hover ½s for daily trend">&gt;0 Sold: 0</span>
                                </x-analytics-card>
                                <x-analytics-card title="Price Alerts">
                                    <span class="badge fs-6 p-2" id="faire-blue-triangle-badge"
                                        style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                        title="Blue triangle: S PRC ≠ Price. Click to show only those rows. Click again to clear.">
                                        <i class="fas fa-exclamation-triangle"></i> 0</span>
                                    <span class="badge fs-6 p-2" id="faire-clearance-badge"
                                        style="background-color:#dc3545;color:#fff;font-weight:700;cursor:pointer;"
                                        title="C = Clearance SKUs (Inv days clearance = YES). Click to filter. Click again to clear."
                                        aria-label="Clearance SKUs">C 0</span>
                                    <x-analytics-push-price />
                                </x-analytics-card>
                            </div>
                        </div>
                    </div>

                    <div id="faire-pricing-table"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Faire pricing summary — daily snapshot trend (amazon_channel_summary_data channel=faire) -->
    <div class="modal fade p-0" id="frMetricChartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="frChartModalTitle">Faire — Metric trend</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="frChartRangeSelect" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="frChartContainer" style="height: 22vh; display: none; flex-direction: row; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="frMetricChart"></canvas>
                        </div>
                        <div id="frChartRefPanel" style="width: 100px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0;">
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #dc3545; margin-bottom: 1px;">Highest</div>
                                <div id="frChartHighest" style="font-size: 13px; font-weight: 700; color: #dc3545;">-</div>
                            </div>
                            <div style="text-align: center; border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d; margin-bottom: 1px;">Median</div>
                                <div id="frChartMedian" style="font-size: 13px; font-weight: 700; color: #6c757d;">-</div>
                            </div>
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #198754; margin-bottom: 1px;">Lowest</div>
                                <div id="frChartLowest" style="font-size: 13px; font-weight: 700; color: #198754;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="frChartLoading" class="text-center py-3" style="display: none;">
                        <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data...</p>
                    </div>
                    <div id="frChartNoData" class="text-center py-3" style="display: none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">No daily snapshots yet. Load this page on separate days to build history (saved automatically with pricing data).</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Links Modal -->
    <div class="modal fade" id="faireEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="faireEditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="faireSellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="faireBuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="faireSaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'faire'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'faire'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'faire', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'faire', 'amzRuleMode' => 'inc'])

    <div class="modal fade" id="uploadFaireViewsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fa fa-chart-line me-2"></i>Upload Faire Views</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="uploadFaireViewsForm" action="{{ route('faire.pricing.upload.views') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label fw-bold"><i class="fa fa-file-excel text-success me-1"></i>Faire Performance sheet</label>
                            <input type="file" class="form-control" name="views_file" accept=".xlsx,.xls,.csv,.txt,.tsv" required>
                        </div>
                        <div class="alert alert-info mb-2">
                            <small>
                                Use Faire portal <strong>Products → Performance → Export</strong>.
                                Required columns: <strong>Product name, SKU, Type, Page views, Orders, Units sold</strong>.
                                <a href="{{ route('faire.pricing.views.sample') }}" class="alert-link">
                                    <i class="fa fa-download"></i> Download sample
                                </a>
                            </small>
                        </div>
                        <div class="alert alert-warning mb-0">
                            <i class="fa fa-exclamation-triangle me-2"></i><strong>Warning:</strong> This replaces the previous Views upload (old rows are truncated).
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" form="uploadFaireViewsForm" class="btn btn-primary">
                        <i class="fa fa-upload me-1"></i>Upload
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    <script>
        // S PRC is saved + pushed by the server (faire:sprc-dil-auto-push). The page only shows it.
        window.CH_STD_SERVER_OWNED = true;
        // A clearance SKU is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in both modes.
        window.CH_CLEARANCE_KEEPS_RULES = true;
        // The SNROI% column here is SGROI on the S PRC (Ship already taken off, no Ads%), so the SNROI Cap judges the same number.
        window.CH_PROMO_ADS_FN = function() { return 0; };
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'faire'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'faire'])
        @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
        @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'faire', 'temuRuleLiveLabel' => 'Pricing'])
        let table = null;
        let allTableData = [];
        let summaryDataCache = [];
        let frZeroSoldActive = false;
        let frMoreSoldActive = false;
        let blueTriangleFilterActive = false;
        let clearanceFilterActive = false;

        function frFaireMargin(d) {
            const raw = parseFloat(d && d._margin);
            if (isFinite(raw) && raw > 0) return raw > 1 ? raw / 100 : raw;
            return 0.75;
        }
        function frFaireSpriceMetrics(d, sprice) {
            const lp = parseFloat(d && d.lp) || 0;
            const margin = frFaireMargin(d);
            const s = parseFloat(sprice) || 0;
            const profit = (s * margin) - lp;
            return {
                sgpft: s > 0 ? Math.round((profit / s) * 100) : 0,
                sroi: lp > 0 ? Math.round((profit / lp) * 100) : 0,
            };
        }
        /** ROI of the Sprice column. Ship is not in the profit. Ads% is 0, so SNROI = SGROI. */
        function frFaireShownRoi(d) {
            const sprice = (typeof frRowSpriceForAlert === 'function') ? frRowSpriceForAlert(d) : 0;
            if (!(sprice > 0)) return parseFloat(d && d.sroi) || 0;
            return frFaireSpriceMetrics(d, sprice).sroi;
        }
        /** SGPFT of the Sprice column. Faire Ads% = 0, so SNPFT = SGPFT. Ship not used. */
        function frFaireShownSgpft(d) {
            const sprice = (typeof frRowSpriceForAlert === 'function') ? frRowSpriceForAlert(d) : 0;
            if (!(sprice > 0)) return parseFloat(d && d.sgpft) || 0;
            return frFaireSpriceMetrics(d, sprice).sgpft;
        }
        function frIsClearance(d) {
            d = typeof frRowData === 'function' ? frRowData(d) : d;
            if (!d || (typeof frIsParentRow === 'function' && frIsParentRow(d))) return false;
            return typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(d);
        }
        function frClearanceMarkHtml(d) {
            if (!frIsClearance(d)) return '';
            return '<span class="fr-sprice-clearance" title="Clearance" style="display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:50%;background:#dc3545;color:#fff;font-size:10px;font-weight:800;line-height:1;">C</span>';
        }
        window.frIsClearance = frIsClearance;
        function frFaireRoiHtml(v) {
            const n = Math.round(Number(v) || 0);
            if (!n) return '<span style="font-weight:700;">0%</span>';
            let color;
            if (n < 40) color = '#a00211';
            else if (n < 75) color = '#ffc107';
            else if (n < 125) color = '#28a745';
            else color = '#d63384';
            return '<span style="color:' + color + ';font-weight:700;">' + n + '%</span>';
        }
        function frRowData(row) {
            if (!row) return null;
            if (typeof row.getData === 'function') {
                try { return row.getData(); } catch (e) { return null; }
            }
            return row;
        }
        function frRowInv(data) {
            data = frRowData(data);
            if (!data) return 0;
            if (typeof chPromoInv === 'function') {
                const n = Number(chPromoInv(data));
                if (isFinite(n) && n > 0) return n;
            }
            const raw = (data.inv != null && data.inv !== '') ? data.inv
                : (data.INV != null && data.INV !== '' ? data.INV : data.inventory);
            const n = parseFloat(raw);
            return isFinite(n) ? n : 0;
        }
        /** Saved S PRC (what the server holds). */
        function frSavedSprice(data) {
            data = frRowData(data);
            if (!data || frIsParentRow(data)) return 0;
            if (typeof chPromoTableSprice === 'function') {
                const saved = Number(chPromoTableSprice(data)) || 0;
                if (saved > 0) return saved;
            }
            const stored = parseFloat(data.SPRICE != null ? data.SPRICE : data.sprice);
            return (isFinite(stored) && stored > 0) ? +stored.toFixed(2) : 0;
        }
        function frSpriceRule() {
            return (typeof window.spriceActiveRule === 'function') ? window.spriceActiveRule() : 'std';
        }
        /** Std Prc of the row (this page names the field standard_price). */
        function frStdPrice(d) {
            const n = parseFloat(d && (d.standard_price != null && d.standard_price !== '' ? d.standard_price : d.STANDARD_PRICE));
            return (isFinite(n) && n > 0) ? n : 0;
        }
        /** Faire has no LMP data, so no LMP rule applies on this page. */
        function frRowLmp() { return 0; }
        /** No A Price / Amz cap on Faire. */
        function frAmzPrice() { return 0; }
        /** Sprc Dil price before the Std Prc maximum: Dil slab + CVR overlay + Diff points (no Ship, no Ads). 0 when the rule gives none. */
        function frDilRawSprice(data) {
            if (typeof ebayDilGroiMetaForRow !== 'function') return 0;
            const meta = ebayDilGroiMetaForRow(data);
            const n = meta ? Number(meta.rawSprc > 0 ? meta.rawSprc : meta.sprc) : 0;
            return n > 0 ? Math.round(n * 100) / 100 : 0;
        }
        /** Sprc Dil switch ON: the Dil price with Std Prc as the maximum. No LMP cap. */
        function frCapDilSprice(data, raw) {
            let out = Math.round((parseFloat(raw) || 0) * 100) / 100;
            if (!(out > 0)) return 0;
            const std = frStdPrice(data);
            if (std > 0 && out > std + 0.0001) out = Math.round(std * 100) / 100;
            return out;
        }
        /** The rule price of the ON switch, with its caps, worked out live. 0 while the rules are loading or the row has none. */
        function frLiveRuleSprice(data) {
            data = frRowData(data);
            if (!data || frIsParentRow(data)) return 0;
            try {
                // Both switches OFF: no rule prices anything, the saved S PRC stays as it is.
                if (frSpriceRule() === 'none') return 0;
                // Clearance (Inv days clearance = YES): only the Clearance Target NROI% prices it, in either mode. No slab, Diff or Std rule.
                if (frIsClearance(data)) {
                    return typeof window.ebayClearancePriceForRow === 'function' ? (Number(window.ebayClearancePriceForRow(data)) || 0) : 0;
                }
                if (frSpriceRule() === 'dil') {
                    if (window._ebayDilRulesLoaded !== true) return 0;
                    const raw = frDilRawSprice(data);
                    return raw > 0 ? frCapDilSprice(data, raw) : 0;
                }
                if (window.__chStdSettled !== true) return 0;
                if (typeof window.chStdPriceForRow === 'function') {
                    const std = Number(window.chStdPriceForRow(data)) || 0;
                    if (std > 0) return Math.round(std * 100) / 100;
                }
            } catch (e) { /* rules not loaded yet */ }
            return 0;
        }
        window.frLiveRuleSprice = frLiveRuleSprice;
        /** Live rule price first (so a switch or rule edit repaints at once), else the saved S PRC. */
        function frDisplayedSprice(data) {
            data = frRowData(data);
            if (!data || frIsParentRow(data)) return 0;
            const live = frLiveRuleSprice(data);
            if (live > 0) return live;
            return frSavedSprice(data);
        }
        function frShownSprice(data) { return frDisplayedSprice(data); }
        /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
        function frDiffCfgNow() {
            const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
            return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
        }
        /** Std Diff % = (Std Prc - Price) / Price x 100, same as /amazon-tabulator-view. null when either is missing. */
        function frStdPrcDiffPct(rowData) {
            rowData = frRowData(rowData);
            if (!rowData || frIsParentRow(rowData)) return null;
            const std = frStdPrice(rowData);
            const price = parseFloat(rowData.price) || 0;
            if (!(std > 0) || !(price > 0)) return null;
            return ((std - price) / price) * 100;
        }
        /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
        function frRenderStdPrcDiff(el, rowData) {
            const pct = frStdPrcDiffPct(rowData);
            let html = '';
            let bg = '';
            let color = '';
            if (pct !== null) {
                if (pct > frDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
        // The Sprc Dil Diff rule reads Std Prc and the Faire price from these two columns.
        window.ebayDiffStdPrice = function(d) { return frStdPrice(d); };
        window.ebayDiffLivePrice = function(d) { return parseFloat(d && d.price) || 0; };
        function frRowSpriceForAlert(data) {
            return frDisplayedSprice(data);
        }
        function frPushSprice(d) {
            return frDisplayedSprice(d);
        }
        window.frDisplayedSprice = frDisplayedSprice;
        window.frPushSprice = frPushSprice;
        /** Ship from Shipping Master (product_master Values.ship — the "Ship" column there). */
        function frShipAmount(data) {
            data = frRowData(data);
            if (!data || frIsParentRow(data)) return 0;
            const n = parseFloat(data.ship);
            return (isFinite(n) && n > 0) ? n : 0;
        }
        /** Price this page pushes to Faire: the saved Sprice (the server already took Ship off it). */
        function frPushPrice(data) {
            data = frRowData(data);
            if (!data || frIsParentRow(data)) return 0;
            return frDisplayedSprice(data);
        }
        window.frShipAmount = frShipAmount;
        window.frPushPrice = frPushPrice;
        function frRefreshSpriceCells() {
            if (typeof table === 'undefined' || !table || typeof table.getRows !== 'function') return;
            try {
                (table.getRows('visible') || []).forEach(function(row) {
                    try { if (row && typeof row.reformat === 'function') row.reformat(); } catch (e) { /* ignore */ }
                });
            } catch (e2) { /* ignore */ }
        }
        window.frRefreshSpriceCells = frRefreshSpriceCells;
        // Switch Sprc Dil <-> Std prc vs dil: repaint at once from the ON rule. The server saves the same S PRC right after the response.
        window.spriceOnRuleSwitched = function() { frRefreshSpriceCells(); };
        // A Sprc Dil edit (slab, Diff, CVR overlay) was saved: the cells repaint from the new rule; the server saves it too.
        window.ebayOnDilRulesSaved = function() { frRefreshSpriceCells(); };
        // Rules and the clearance list finish loading after the first paint: repaint once so no S PRC stays blank.
        $(document).on('chStd:settled', function() { frRefreshSpriceCells(); });
        function frListingPrice(data) {
            data = frRowData(data);
            if (!data) return 0;
            const n = parseFloat(data && data.price);
            return isFinite(n) && n > 0 ? n : 0;
        }
        function frSpriceDiffersFromPrice(data, spriceOverride) {
            data = frRowData(data);
            // Compared against the price this page pushes (the saved Sprice).
            const sprice = spriceOverride != null ? Number(spriceOverride) : frPushPrice(data);
            const price = frListingPrice(data);
            return sprice > 0 && price > 0 && sprice.toFixed(2) !== price.toFixed(2);
        }
        function frHasBlueTriangle(data) {
            data = frRowData(data);
            if (!data || frIsParentRow(data)) return false;
            // Same as Amazon badge: INV > 0 and visible S PRC ≠ Price.
            if (!(frRowInv(data) > 0)) return false;
            return frSpriceDiffersFromPrice(data);
        }
        window.frHasBlueTriangle = frHasBlueTriangle;
        function syncFrTriangleBadgeState() {
            $('#faire-blue-triangle-badge').css({
                outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: blueTriangleFilterActive ? '2px' : ''
            });
            $('#faire-clearance-badge').css({
                outline: clearanceFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: clearanceFilterActive ? '2px' : ''
            });
        }
        function frSyncFilterBadgeActiveClasses() {
            $('#fr-zero-sold-badge').toggleClass('active-filter', frZeroSoldActive);
            $('#fr-more-sold-badge').toggleClass('active-filter', frMoreSoldActive);
        }

        let frDecreaseModeActive = false;
        let frIncreaseModeActive = false;
        let frUniformPriceModeActive = false;
        let frTargetSnroiModeActive = false; // Prc Mode: S PRC set so SNROI% = typed target (ticked SKUs)
        let frTargetSgroiModeActive = false; // Prc Mode: S PRC set so SGROI% = typed target (ticked SKUs)
        let frSelectedSkus = new Set();
        window.AnalyticsPricePush?.useGrid(frSelectedSkus, d => frPushSprice(d));

        const FR_BADGE_CHART_URL = '{{ url('/faire/badge-chart-data') }}';
        const frBadgeMetricLabels = {
            total_sales: 'Sales',
            total_al30: 'Sold (units)',
            total_views: 'Views',
            cvr: 'CVR%',
            total_pft: 'Profit',
            avg_gpft: 'PFt %',
            avg_roi: 'ROI %',
            zero_sold: '0 Sold',
            more_sold: '> 0 Sold',
        };
        const frBadgeDollarMetrics = ['total_sales', 'total_pft'];
        const frBadgePctMetrics = ['avg_gpft', 'avg_roi', 'cvr'];
        let frChartInstance = null;
        let frChartAjax = null;
        let frChartDays = 30;
        let frChartMetricKey = '';

        function frFmtChartVal(v) {
            if (frBadgeDollarMetrics.includes(frChartMetricKey)) {
                const n = Number(v);
                if (Number.isFinite(n) && Math.abs(n % 1) > 1e-9) {
                    return '$' + n.toFixed(2);
                }
                return '$' + Math.round(n).toLocaleString('en-US');
            }
            if (frBadgePctMetrics.includes(frChartMetricKey)) {
                return Number(v).toFixed(1) + '%';
            }
            return Math.round(Number(v)).toLocaleString('en-US');
        }

        function frShowMetricChart(metricKey) {
            frChartMetricKey = metricKey;
            frChartDays = 30;
            $('#frChartRangeSelect').val('30');
            const label = frBadgeMetricLabels[metricKey] || metricKey;
            $('#frChartModalTitle').text('Faire — ' + label + ' (Daily snapshot)');
            const modalEl = document.getElementById('frMetricChartModal');
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            } else {
                $(modalEl).modal('show');
            }
            frLoadMetricChart();
        }

        function frLoadMetricChart() {
            if (frChartAjax) frChartAjax.abort();
            $('#frChartNoData').hide();
            $('#frChartContainer').hide();
            $('#frChartLoading').show();

            frChartAjax = $.ajax({
                url: FR_BADGE_CHART_URL,
                method: 'GET',
                data: { metric: frChartMetricKey, days: frChartDays },
                success: function(resp) {
                    frChartAjax = null;
                    $('#frChartLoading').hide();
                    if (resp.success && resp.data && resp.data.length > 0) {
                        $('#frChartContainer').css({ display: 'flex', flexDirection: 'row', alignItems: 'stretch' }).show();
                        frRenderMetricChart(resp.data);
                    } else {
                        $('#frChartNoData').show();
                    }
                },
                error: function(xhr, status) {
                    frChartAjax = null;
                    if (status === 'abort') return;
                    $('#frChartLoading').hide();
                    $('#frChartNoData').show();
                }
            });
        }

        function frRenderMetricChart(data) {
            const ctx = document.getElementById('frMetricChart').getContext('2d');
            if (frChartInstance) frChartInstance.destroy();

            const labels = data.map(function(d) { return d.date; });
            const values = data.map(function(d) { return d.value; });

            const dataMin = Math.min.apply(null, values);
            const dataMax = Math.max.apply(null, values);
            const sorted = values.slice().sort(function(a, b) { return a - b; });
            const mid = Math.floor(sorted.length / 2);
            const median = sorted.length % 2 !== 0 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
            const range = dataMax - dataMin || 1;
            const yMin = Math.max(0, dataMin - range * 0.1);
            const yMax = dataMax + range * 0.1;

            document.getElementById('frChartHighest').textContent = frFmtChartVal(dataMax);
            document.getElementById('frChartMedian').textContent = frFmtChartVal(median);
            document.getElementById('frChartLowest').textContent = frFmtChartVal(dataMin);

            const dotColors = values.map(function(v, i) {
                if (i === 0) return '#6c757d';
                return v < values[i - 1] ? '#dc3545' : (v > values[i - 1] ? '#28a745' : '#6c757d');
            });
            const labelColors = values.map(function(v) {
                return v === 0 ? '#198754' : v > 0 ? '#dc3545' : '#6c757d';
            });

            const medianLinePlugin = {
                id: 'frMedianLine',
                afterDraw: function(chart) {
                    const yScale = chart.scales.y, xScale = chart.scales.x, c = chart.ctx;
                    const yPixel = yScale.getPixelForValue(median);
                    c.save(); c.setLineDash([6, 4]); c.strokeStyle = '#6c757d'; c.lineWidth = 1.2;
                    c.beginPath(); c.moveTo(xScale.left, yPixel); c.lineTo(xScale.right, yPixel); c.stroke(); c.restore();
                }
            };

            const valueLabelsPlugin = {
                id: 'frValueLabels',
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
                        const txt = frFmtChartVal(dataset.data[i]);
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

            frChartInstance = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        backgroundColor: 'rgba(184, 134, 11, 0.1)',
                        borderColor: '#b8860b',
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
                            titleFont: { size: 10 },
                            bodyFont: { size: 10 },
                            padding: 6,
                            callbacks: {
                                label: function(context) {
                                    const idx = context.dataIndex;
                                    const parts = ['Value: ' + frFmtChartVal(context.raw)];
                                    if (idx > 0) {
                                        const diff = context.raw - values[idx - 1];
                                        parts.push('vs prior: ' + (diff < 0 ? '▼' : diff > 0 ? '▲' : '▬') + ' ' + frFmtChartVal(Math.abs(diff)));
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
                            ticks: { font: { size: 9 }, callback: function(v) { return frFmtChartVal(v); } }
                        },
                        x: { ticks: { maxRotation: 45, minRotation: 45, autoSkip: true, maxTicksLimit: 30, font: { size: 8 } } }
                    }
                }
            });
        }

        let frBadgeHoverTimer = null;
        $(document).on('click', '.fr-badge-chart', function(e) {
            e.stopPropagation();
            const m = $(this).data('metric');
            if (m) frShowMetricChart(m);
        });
        $(document).on('mouseenter', '.fr-hover-chart', function() {
            const metric = $(this).data('metric');
            if (!metric) return;
            frBadgeHoverTimer = setTimeout(function() {
                frShowMetricChart(metric);
            }, 500);
        });
        $(document).on('mouseleave', '.fr-hover-chart', function() {
            if (frBadgeHoverTimer) { clearTimeout(frBadgeHoverTimer); frBadgeHoverTimer = null; }
        });
        $(document).on('mousedown', '.fr-hover-chart', function() {
            if (frBadgeHoverTimer) { clearTimeout(frBadgeHoverTimer); frBadgeHoverTimer = null; }
        });

        let frSkuColHoverBase = null;
        let frSkuColHoverActive = false;

        function frResetSkuColHoverWidth() {
            if (table && frSkuColHoverActive && frSkuColHoverBase != null) {
                try {
                    const col = table.getColumn('sku');
                    if (col) col.setWidth(frSkuColHoverBase);
                } catch (err) { /* ignore */ }
            }
            frSkuColHoverActive = false;
            frSkuColHoverBase = null;
        }

        let frImagePreviewHideTimer = null;
        let frImagePreviewEl = null;

        function frRemoveImagePreview() {
            if (frImagePreviewHideTimer) {
                clearTimeout(frImagePreviewHideTimer);
                frImagePreviewHideTimer = null;
            }
            document.querySelectorAll('#fr-image-hover-preview').forEach(function(el) {
                el.remove();
            });
            frImagePreviewEl = null;
        }

        function frCancelImagePreviewHide() {
            if (frImagePreviewHideTimer) {
                clearTimeout(frImagePreviewHideTimer);
                frImagePreviewHideTimer = null;
            }
        }

        function frScheduleImagePreviewHide() {
            frCancelImagePreviewHide();
            frImagePreviewHideTimer = setTimeout(frRemoveImagePreview, 220);
        }

        function frEnsureImagePreviewListeners(wrap) {
            if (wrap.dataset.frPreviewListeners === '1') return;
            wrap.dataset.frPreviewListeners = '1';
            wrap.addEventListener('mouseenter', frCancelImagePreviewHide);
            wrap.addEventListener('mouseleave', frScheduleImagePreviewHide);
        }

        function frClampImagePreviewPosition(wrap, clientX, clientY) {
            const pad = 12;
            let left = clientX + pad;
            let top = clientY + pad;
            wrap.style.position = 'fixed';
            wrap.style.left = left + 'px';
            wrap.style.top = top + 'px';
            const rect = wrap.getBoundingClientRect();
            const vw = window.innerWidth;
            const vh = window.innerHeight;
            const m = 8;
            if (rect.right > vw - m) left = Math.max(m, vw - rect.width - m);
            if (rect.bottom > vh - m) top = Math.max(m, vh - rect.height - m);
            if (left < m) left = m;
            if (top < m) top = m;
            wrap.style.left = left + 'px';
            wrap.style.top = top + 'px';
        }

        function frShowImagePreview(clientX, clientY, fullUrl) {
            if (!fullUrl) return;
            frCancelImagePreviewHide();
            const existing = frImagePreviewEl;
            if (existing && document.body.contains(existing)) {
                const prevImg = existing.querySelector('img');
                if (prevImg && prevImg.getAttribute('src') === fullUrl) {
                    frClampImagePreviewPosition(existing, clientX, clientY);
                    return;
                }
            }
            document.querySelectorAll('#fr-image-hover-preview').forEach(function(el) {
                el.remove();
            });
            frImagePreviewEl = null;

            const wrap = document.createElement('div');
            wrap.id = 'fr-image-hover-preview';
            wrap.style.zIndex = '10050';
            wrap.style.pointerEvents = 'auto';
            wrap.style.border = '1px solid #ccc';
            wrap.style.background = '#fff';
            wrap.style.padding = '4px';
            wrap.style.boxShadow = '0 4px 16px rgba(0,0,0,0.18)';
            wrap.style.borderRadius = '6px';
            const big = document.createElement('img');
            big.style.maxWidth = '350px';
            big.style.maxHeight = '350px';
            big.style.display = 'block';
            big.alt = '';
            big.src = fullUrl;
            wrap.appendChild(big);
            frEnsureImagePreviewListeners(wrap);
            document.body.appendChild(wrap);
            frImagePreviewEl = wrap;
            frClampImagePreviewPosition(wrap, clientX, clientY);
        }

        function money(value) {
            return '$' + (parseFloat(value) || 0).toFixed(2);
        }

        function frEscUrlAttr(url) {
            if (url == null || url === '') return '';
            return String(url).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
        }

        let frSavingPrices = false;
        function frPriceNotice(type, text) {
            if (window.toastr) toastr[type](text);
            else alert(text);
        }

        async function saveFaireSpriceUpdates(updates, note = '') {
            if (frSavingPrices || !updates.length) return;
            const bySku = new Map(table.getRows().map(row => [row.getData().sku, row]));
            if (updates.some(u => !bySku.has(u.sku) || !Number.isFinite(u.sprice) || u.sprice < 0)) {
                frPriceNotice('error', 'Invalid SKU or S PRC. No prices saved.');
                return;
            }
            // Send the final prices once. A separate zero-price request can erase the old batch on failure.
            const prices = updates.map(({ sku, sprice }) => ({
                sku,
                sprice: sprice > 0 ? chPromoFinalSpriceToSave(bySku.get(sku).getData(), sprice) : 0,
            }));
            if (prices.some((p, i) => !Number.isFinite(p.sprice) || (updates[i].sprice > 0 && p.sprice <= 0))) {
                frPriceNotice('error', 'Invalid S PRC. No prices saved.');
                return;
            }
            frSavingPrices = true;
            const controls = $('#fr-apply-discount-btn, #fr-clear-sprice-btn, #fr-discount-input, #ch-manual-sprice-push-btn').filter(':enabled');
            controls.prop('disabled', true);
            $('#fr-push-to-faire-btn').prop('disabled', true);
            try {
                await saveChannelSpriceBatch(prices, { skip_push: true, queue_push: false });
                const patches = new Map();
                prices.forEach(({ sku, sprice }) => {
                    const metrics = frFaireSpriceMetrics(bySku.get(sku).getData(), sprice);
                    patches.set(sku, { ...metrics, SNPFT: metrics.sgpft, sprice, SPRICE: sprice, push_status: null });
                });
                await Promise.all(table.getRows().map(row => {
                    const patch = patches.get(row.getData().sku);
                    if (patch) return row.update(patch);
                }));
                // Row-type filters can rebuild the grid from allTableData while the request is in flight.
                allTableData.forEach(d => {
                    if (patches.has(d.sku)) Object.assign(d, patches.get(d.sku));
                });
                frRefreshSpriceCells();
                updateSummary();
                $('#fr-discount-input').val('');
                frPriceNotice(note ? 'warning' : 'success', `Saved S PRC for ${prices.length} SKU(s).${note}`);
            } catch (err) {
                console.error('Faire SPRICE save or refresh failed:', err);
                frPriceNotice('error', 'Could not confirm all Faire prices. Reload before retrying or pushing.');
            } finally {
                frSavingPrices = false;
                controls.prop('disabled', false);
                frUpdatePushButtonVisibility();
            }
        }

        function frSavePushStatus(sku, pushStatus, sprice) {
            return $.ajax({
                url: '{{ route("faire.pricing.save.sprice") }}',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: {
                    _token: '{{ csrf_token() }}',
                    sku: sku,
                    sprice: sprice,
                    push_status: pushStatus
                }
            });
        }

        /** Push SPRICE to Faire price API with retries (same pattern as /doba-tabulator). */
        function frPushPriceToFaireWithRetry(sku, price, productId, maxRetries, delay) {
            maxRetries = maxRetries || 5;
            delay = delay || 5000;
            return new Promise(function(resolve, reject) {
                let attempt = 0;
                function attemptPush() {
                    attempt++;
                    $.ajax({
                        url: '{{ route("faire.pricing.push.price") }}',
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                        data: {
                            _token: '{{ csrf_token() }}',
                            sku: sku,
                            price: price,
                            product_id: productId || ''
                        },
                        success: function(response) {
                            if (response && response.success === false) {
                                const errorMsg = (response.errors && response.errors[0] && response.errors[0].message) || 'Push failed';
                                if (attempt < maxRetries) {
                                    setTimeout(attemptPush, delay);
                                } else {
                                    reject({ error: true, response: response, message: errorMsg });
                                }
                                return;
                            }
                            resolve({ success: true, response: response });
                        },
                        error: function(xhr) {
                            const errorMsg = (xhr.responseJSON && xhr.responseJSON.errors && xhr.responseJSON.errors[0] && xhr.responseJSON.errors[0].message)
                                || (xhr.responseJSON && xhr.responseJSON.message)
                                || xhr.responseText
                                || 'Network error';
                            if (attempt < maxRetries) {
                                setTimeout(attemptPush, delay);
                            } else {
                                reject({ error: true, xhr: xhr, message: errorMsg });
                            }
                        }
                    });
                }
                attemptPush();
            });
        }

        /** Tabulator 6: do NOT call cell.reformat() (stub warns / throws). Rebuild Push HTML. */
        function frRefreshPushCell(row) {
            if (!row) return;
            const pushCell = row.getCell('_push');
            if (!pushCell) return;
            try {
                const col = pushCell.getColumn && pushCell.getColumn();
                const def = col && col.getDefinition ? col.getDefinition() : null;
                if (def && typeof def.formatter === 'function') {
                    const html = def.formatter(pushCell);
                    pushCell.getElement().innerHTML = (html == null ? '' : String(html));
                    return;
                }
            } catch (e) { /* ignore */ }
            try {
                const d = row.getData();
                const sprice = frPushPrice(d);
                const status = d.push_status || null;
                const el = pushCell.getElement();
                if (!el) return;
                if (status === 'pushing') {
                    el.innerHTML = '<i class="fas fa-spinner fa-spin" style="color:#ffc107;" title="Pushing to Faire..."></i>';
                } else if (status === 'pushed') {
                    el.innerHTML = '<i class="fa-solid fa-check-double" style="color:#28a745;" title="Pushed to Faire"></i>';
                } else if (status === 'error') {
                    el.innerHTML = '<button type="button" class="fr-push-single-btn" data-sku="' + String(d.sku || '').replace(/"/g, '&quot;') + '" data-price="' + sprice + '" style="border:none;background:none;color:#dc3545;cursor:pointer;padding:4px 6px;" title="Push failed — click to retry"><i class="fa-solid fa-x"></i></button>';
                } else if (sprice > 0) {
                    el.innerHTML = '<button type="button" class="fr-push-single-btn" data-sku="' + String(d.sku || '').replace(/"/g, '&quot;') + '" data-price="' + sprice + '" style="border:none;background:none;color:#0d6efd;cursor:pointer;padding:4px 6px;" title="Push Sprice to Faire"><i class="fas fa-upload"></i></button>';
                } else {
                    el.innerHTML = '';
                }
            } catch (e2) { /* ignore */ }
        }

        function frRunPushForRow(row) {
            if (!row || frSavingPrices) return;
            const d = row.getData();
            if (d.is_parent) return;
            const sku = d.sku;
            const price = frPushPrice(d);          // Sprice (pushed to Faire)
            const spriceSaved = frDisplayedSprice(d); // SPRICE itself stays unchanged in the DB
            const productId = d.product_id || '';
            if (!sku || price <= 0) {
                if (window.toastr) toastr.warning('Sprice must be > 0 to push');
                else alert('Sprice must be > 0 to push');
                return;
            }

            row.update({ push_status: 'pushing' }, true);
            frRefreshPushCell(row);

            if (window.toastr) toastr.info('Pushing ' + sku + '…');
            // Fewer/faster retries so failures surface quickly in the UI
            frPushPriceToFaireWithRetry(sku, price, productId, 3, 1500)
                .then(function() {
                    row.update({ push_status: 'pushed', price: price }, true);
                    frRefreshPushCell(row);
                    frSavePushStatus(sku, 'pushed', spriceSaved);
                    if (typeof updateSummary === 'function') {
                        try { updateSummary(); } catch (e) { /* ignore */ }
                    }
                    if (window.toastr) toastr.success('Pushed to Faire: ' + sku);
                    else alert('Pushed to Faire: ' + sku);
                })
                .catch(function(err) {
                    row.update({ push_status: 'error' }, true);
                    frRefreshPushCell(row);
                    frSavePushStatus(sku, 'error', spriceSaved);
                    const msg = (err && err.message) ? err.message : 'Push failed';
                    if (window.toastr) toastr.error(msg);
                    else alert(msg);
                });
        }

        function frCollectPushableRows(selectedOnly) {
            const list = [];
            if (!table) return list;
            table.getRows().forEach(function(row) {
                const d = row.getData();
                if (d.is_parent) return;
                const sku = d.sku;
                const price = frPushPrice(d);
                if (!sku || price <= 0) return;
                if (selectedOnly && !frSelectedSkus.has(sku)) return;
                list.push({
                    sku: sku,
                    price: price,
                    sprice: frDisplayedSprice(d),
                    productId: d.product_id || '',
                    row: row
                });
            });
            return list;
        }

        function frUpdatePushButtonVisibility() {
            const $btn = $('#fr-push-to-faire-btn');
            if (!$btn.length || !table) return;
            const selected = frSelectedSkus.size > 0;
            const count = frCollectPushableRows(selected).length;
            if (count > 0) {
                const label = selected
                    ? ('Push to Faire (' + count + ')')
                    : ('Push all Sprice (' + count + ')');
                $btn.show().prop('disabled', frSavingPrices).html('<i class="fas fa-upload"></i> ' + label);
            } else {
                $btn.hide();
            }
        }

        function frRunBulkPush(skusWithSprice) {
            if (!skusWithSprice || !skusWithSprice.length) return;
            const $btn = $('#fr-push-to-faire-btn');
            const originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Pushing...');

            let currentIndex = 0;
            let successCount = 0;
            let errorCount = 0;

            function processNext() {
                if (currentIndex >= skusWithSprice.length) {
                    $btn.prop('disabled', false);
                    frUpdatePushButtonVisibility();
                    if (! $btn.is(':visible')) $btn.html(originalHtml);
                    if (successCount > 0 && errorCount === 0) {
                        if (window.toastr) toastr.success('Pushed prices for ' + successCount + ' SKU(s) to Faire');
                        else alert('Pushed prices for ' + successCount + ' SKU(s) to Faire');
                    } else if (successCount > 0 && errorCount > 0) {
                        if (window.toastr) toastr.warning('Pushed ' + successCount + ' SKU(s), ' + errorCount + ' failed');
                        else alert('Pushed ' + successCount + ' SKU(s), ' + errorCount + ' failed');
                    } else {
                        if (window.toastr) toastr.error('Failed to push prices for ' + errorCount + ' SKU(s)');
                        else alert('Failed to push prices for ' + errorCount + ' SKU(s)');
                    }
                    return;
                }

                const item = skusWithSprice[currentIndex];
                $btn.html('<i class="fas fa-spinner fa-spin"></i> ' + (currentIndex + 1) + '/' + skusWithSprice.length);

                item.row.update({ push_status: 'pushing' }, true);
                frRefreshPushCell(item.row);

                frPushPriceToFaireWithRetry(item.sku, item.price, item.productId, 3, 1500)
                    .then(function() {
                        successCount++;
                        item.row.update({ push_status: 'pushed', price: item.price }, true);
                        frRefreshPushCell(item.row);
                        frSavePushStatus(item.sku, 'pushed', item.sprice);
                        currentIndex++;
                        setTimeout(processNext, 1500);
                    })
                    .catch(function() {
                        errorCount++;
                        item.row.update({ push_status: 'error' }, true);
                        frRefreshPushCell(item.row);
                        frSavePushStatus(item.sku, 'error', item.sprice);
                        frSelectedSkus.delete(item.sku);
                        currentIndex++;
                        setTimeout(processNext, 1500);
                    });
            }

            processNext();
        }

        function frBindPushUi() {
            // Match Doba: delegate on class (clicks on the <i> icon still bubble).
            $(document).off('click.frPush', '.fr-push-single-btn').on('click.frPush', '.fr-push-single-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                if (!table) return;
                const $btn = $(this).closest('.fr-push-single-btn');
                const sku = $btn.attr('data-sku') || $btn.data('sku');
                if (!sku) return;
                let row = null;
                table.getRows().forEach(function(r) {
                    if (row) return;
                    const d = r.getData();
                    if (!d.is_parent && String(d.sku) === String(sku)) row = r;
                });
                if (!row && typeof table.searchRows === 'function') {
                    const found = table.searchRows('sku', '=', sku);
                    if (found && found.length) row = found[0];
                }
                if (!row) {
                    if (window.toastr) toastr.warning('Row not found for SKU ' + sku);
                    else alert('Row not found for SKU ' + sku);
                    return;
                }
                frRunPushForRow(row);
            });

            $(document).off('click.frBulkPush', '#fr-push-to-faire-btn').on('click.frBulkPush', '#fr-push-to-faire-btn', function() {
                if (!table || frSavingPrices) return;
                const selected = frSelectedSkus.size > 0;
                const skusWithSprice = frCollectPushableRows(selected);

                if (!skusWithSprice.length) {
                    if (window.toastr) toastr.warning('No SKUs with SPRICE found. Set SPRICE first.');
                    else alert('No SKUs with SPRICE found. Set SPRICE first.');
                    return;
                }

                const scope = selected ? 'selected' : 'all';
                if (!confirm('Push SPRICE for ' + skusWithSprice.length + ' ' + scope + ' SKU(s) to Faire?')) {
                    return;
                }
                frRunBulkPush(skusWithSprice);
            });
        }

        function frRoundToRetailPrice(price) {
            if (price < 20.99) {
                return +price.toFixed(2);
            }
            return Math.ceil(price) - 0.01;
        }

        function frSyncPriceModeUi() {
            const $btn = $('#fr-price-mode-btn');
            const selectCol = table ? table.getColumn('_fr_select') : null;
            const isTarget = frTargetSnroiModeActive || frTargetSgroiModeActive;
            // Prc Mode dropdown button look (same as /amazon-tabulator-view)
            $btn.removeClass('btn-primary btn-secondary btn-danger btn-warning btn-success btn-info btn-outline-primary');
            if (frDecreaseModeActive) {
                $btn.addClass('btn-warning').html('<i class="fas fa-minus-circle"></i> Decrease');
            } else if (frIncreaseModeActive) {
                $btn.addClass('btn-success').html('<i class="fas fa-plus-circle"></i> Increase');
            } else if (frUniformPriceModeActive) {
                $btn.addClass('btn-info').html('<i class="fas fa-equals"></i> Same Price');
            } else if (isTarget) {
                $btn.addClass('btn-info').html('<i class="fas fa-bullseye"></i> Target ' + (frTargetSnroiModeActive ? 'SNROI%' : 'SGROI%'));
            } else {
                $btn.addClass('btn-primary').html('<i class="fas fa-percent"></i>');
            }
            $('#fr-discount-type-wrap').toggle(!frUniformPriceModeActive && !isTarget);
            if (frUniformPriceModeActive) {
                $('#fr-discount-input-label').text('Price ($):').show();
                if (selectCol) selectCol.hide();
                frSelectedSkus.clear();
                $('#fr-discount-input').attr('placeholder', 'SPRICE $');
                frUpdateSelectedCount();
                return;
            }
            if (isTarget) {
                $('#fr-discount-input-label').text('Target ' + (frTargetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):').show();
                $('#fr-discount-input').attr('placeholder', 'e.g. 25 (can be negative)');
                if (selectCol) selectCol.show();
                frUpdateSelectedCount();
                return;
            }
            $('#fr-discount-input-label').hide();
            $('#fr-discount-input').attr('placeholder', $('#fr-discount-type').val() === 'percentage' ? 'Enter %' : 'Enter $');
            if (frDecreaseModeActive || frIncreaseModeActive) {
                if (selectCol) selectCol.show();
                frUpdateSelectedCount();
                return;
            }
            if (selectCol) selectCol.hide();
            frSelectedSkus.clear();
            frUpdateSelectedCount();
        }

        function frUpdateSelectedCount() {
            window.AnalyticsPricePush?.setSelection(frSelectedSkus);
            if (frUniformPriceModeActive) {
                $('#fr-selected-skus-count').text('One SPRICE for every SKU row (not parent summaries).');
            } else {
                const cnt = frSelectedSkus.size;
                $('#fr-selected-skus-count').text(cnt + ' SKU' + (cnt !== 1 ? 's' : '') + ' selected');
            }
            const showPanel = frUniformPriceModeActive
                || (frSelectedSkus.size > 0 && (frDecreaseModeActive || frIncreaseModeActive || frTargetSnroiModeActive || frTargetSgroiModeActive));
            $('#fr-discount-container').toggle(showPanel);
            frUpdatePushButtonVisibility();
        }

        function frApplyDiscount() {
            const discountType = $('#fr-discount-type').val();
            const discountVal = parseFloat($('#fr-discount-input').val());
            if (!table || frSavingPrices || !Number.isFinite(discountVal) || discountVal <= 0) return;
            if (!frUniformPriceModeActive && !frSelectedSkus.size) return;

            const updates = [];
            table.getRows().forEach(row => {
                const d = row.getData();
                if (frIsParentRow(d) || !d.sku) return;
                if (frUniformPriceModeActive) {
                    updates.push({ sku: d.sku, sprice: frRoundToRetailPrice(Math.max(0.99, discountVal)) });
                    return;
                }
                if (!frSelectedSkus.has(d.sku)) return;
                const current = Number(d.price);
                if (!Number.isFinite(current) || current <= 0) return;
                const delta = discountType === 'percentage' ? current * discountVal / 100 : discountVal;
                const raw = Math.max(0.99, frIncreaseModeActive ? current + delta : current - delta);
                let sprice = frRoundToRetailPrice(raw);
                // A small discount must not be rounded back to the original price (or higher) by .99 pricing.
                if (!frIncreaseModeActive && sprice >= current) sprice = +raw.toFixed(2);
                if (!frIncreaseModeActive && sprice >= current) return;
                updates.push({ sku: d.sku, sprice });
            });
            const skipped = frUniformPriceModeActive ? 0 : frSelectedSkus.size - updates.length;
            const note = skipped ? ` ${skipped} skipped: missing row, no price or minimum price reached.` : '';
            if (!updates.length) return frPriceNotice('warning', 'No prices changed.' + note);
            return saveFaireSpriceUpdates(updates, note);
        }

        function frClearSpriceForSelected() {
            if (frUniformPriceModeActive) {
                if (!confirm('Clear SPRICE for ALL SKU rows?')) return;
                const updates = [];
                table.getRows().forEach(function(row) {
                    const d = row.getData();
                    if (!d.is_parent) {
                        updates.push({ sku: d.sku, sprice: 0 });
                    }
                });
                if (updates.length) saveFaireSpriceUpdates(updates);
                return;
            }
            if (!frSelectedSkus.size) return;
            if (!confirm('Clear SPRICE for ' + frSelectedSkus.size + ' SKU(s)?')) return;
            const updates = [];
            table.getRows().forEach(function(row) {
                const d = row.getData();
                if (frSelectedSkus.has(d.sku) && !d.is_parent) {
                    updates.push({ sku: d.sku, sprice: 0 });
                }
            });
            if (updates.length) saveFaireSpriceUpdates(updates);
        }

        // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only (skip_push, no queue), never a push.
        const chRuleAdapter = {
            table: () => table,
            sku: d => d && d.sku,
            isParent: d => frIsParentRow(d),
            inv: d => parseFloat(d && d.inv) || 0,
            price: d => parseFloat(d && d.price) || 0,
            // Same as the Dil column: OV L30 / INV
            l30: d => parseFloat(d && d.ov_l30) || 0,
            // Same as the CVR column (field cvr, else units sold / views)
            cvr: d => {
                let v = parseFloat(d && d.cvr);
                if (!Number.isFinite(v) || v < 0) {
                    const views = parseFloat(d && d.views) || 0;
                    const units = parseFloat(d && d.units_sold) || 0;
                    v = views > 0 ? (units / views) * 100 : 0;
                }
                return v;
            },
            // Faire Ads% = 0 and Ship is not used, so NPFT% = GPFT% and NROI% = GROI% (the page's SNPFT / SNROI are defined the same way)
            npft: d => parseFloat(d && d.gpft) || 0,
            nroi: d => parseFloat(d && d.groi) || 0,
            // Same as the Sold column (al30)
            sold: d => parseFloat(d && d.al30) || 0,
            save: (sku, price, row) => {
                // Same final-price step as the page's Apply (saveFaireSpriceUpdates)
                const sprice = (row && Number(price) > 0) ? chPromoFinalSpriceToSave(row.getData(), price) : 0;
                if (!Number.isFinite(sprice) || !(sprice > 0)) return Promise.reject(new Error('A positive S PRC is required'));
                return new Promise(function(resolve, reject) {
                    saveChannelSpriceBatch([{ sku: sku, sprice: sprice }], { skip_push: true, queue_push: false }).then(function(res) {
                        resolve(Object.assign({}, res || {}, { _chRulePrice: sprice }));
                    }, function(err) {
                        reject((err && err.status) ? { xhr: err } : new Error(String(err || 'save failed')));
                    });
                });
            },
            applySaved: (row, sku, price, response) => {
                const sprice = (response && response._chRulePrice) || price;
                // Same patch as saveFaireSpriceUpdates
                const metrics = frFaireSpriceMetrics(row.getData() || {}, sprice);
                const patch = { ...metrics, SNPFT: metrics.sgpft, sprice: sprice, SPRICE: sprice, push_status: null };
                row.update(patch);
                try { row.reformat(); } catch (e) { /* ignore */ }
                allTableData.forEach(d => { if (d && d.sku === sku) Object.assign(d, patch); });
                // One refresh after a burst of saves, not one per SKU.
                clearTimeout(window._frRuleRefreshT);
                window._frRuleRefreshT = setTimeout(function() {
                    try { frRefreshSpriceCells(); updateSummary(); } catch (e) { /* ignore */ }
                }, 400);
            },
            toast: (type, message) => chPromoToast(type, message)
        };
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'faire', 'amzRuleMode' => 'dec'])
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'faire', 'amzRuleMode' => 'inc'])

        function normalizeRows(rowsInput) {
            if (Array.isArray(rowsInput)) {
                return rowsInput.map(row => {
                    if (row && typeof row.getData === 'function') return row.getData();
                    return row || {};
                });
            }
            if (rowsInput && typeof rowsInput === 'object') {
                return Object.values(rowsInput).map(row => {
                    if (row && typeof row.getData === 'function') return row.getData();
                    return row || {};
                });
            }
            return [];
        }

        /** Matches /faire-tabulator: keep 0.75 of wholesale dollars minus LP×qty (per-SKU aggregate). */
        const FAIRE_ORDER_KEEP = 0.75;

        function updateSummary(rowsInput = null) {
            let rows = normalizeRows(rowsInput);
            if (!rows.length && table && typeof table.getData === 'function') {
                const activeRows = normalizeRows(table.getData('active'));
                const allRows = normalizeRows(table.getData());
                rows = activeRows.length ? activeRows : allRows;
            }
            if (!rows.length) rows = normalizeRows(summaryDataCache);

            let totalSales = 0, totalFqty = 0, totalProfit = 0, totalCogs = 0;
            let totalViews = 0, totalUnitsSold = 0;
            let zeroSold = 0, moreSold = 0;

            rows.forEach(row => {
                if (row.is_parent) return;
                const fqty = parseFloat(row.al30) || 0;
                const sales = parseFloat(row.sales) || 0;
                const lp = parseFloat(row.lp) || 0;
                const listProfitPerUnit = parseFloat(row.profit) || 0;
                const views = parseInt(row.views, 10) || 0;
                const unitsSold = parseInt(row.units_sold, 10) || 0;

                totalSales += sales;
                totalFqty += fqty;
                totalCogs += lp * fqty;
                totalViews += views;
                totalUnitsSold += unitsSold;

                let rowOrderPft = 0;
                if (sales > 0 && fqty > 0) {
                    rowOrderPft = FAIRE_ORDER_KEEP * sales - lp * fqty;
                } else if (fqty > 0) {
                    rowOrderPft = fqty * listProfitPerUnit;
                }
                totalProfit += rowOrderPft;

                if (fqty === 0) zeroSold++; else moreSold++;
            });

            const pftPct = totalSales > 0 ? (totalProfit / totalSales) * 100 : 0;
            const roiPct = totalCogs > 0 ? (totalProfit / totalCogs) * 100 : 0;

            const sheetCvrPct = totalViews > 0 ? (totalUnitsSold / totalViews) * 100 : 0;
            $('#fr-total-sales-badge').text('Sales: $' + Math.round(totalSales).toLocaleString());
            $('#fr-total-fqty-badge').text('Sold: ' + totalFqty.toLocaleString());
            $('#fr-total-views-badge').text('Views: ' + totalViews.toLocaleString());
            $('#fr-avg-cvr-badge').text('CVR: ' + (Math.round(sheetCvrPct * 10) / 10) + '%');
            $('#fr-total-profit-badge').text('Profit: ' + Math.round(totalProfit).toLocaleString());
            $('#fr-avg-gpft-badge').text('PFt: ' + Math.round(pftPct) + '%');
            $('#fr-avg-roi-badge').text('ROI: ' + Math.round(roiPct) + '%');
            $('#fr-zero-sold-badge').text('0 Sold: ' + zeroSold.toLocaleString());
            $('#fr-more-sold-badge').text('>0 Sold: ' + moreSold.toLocaleString());
            const blueSrc = (allTableData && allTableData.length)
                ? allTableData
                : (table && typeof table.getData === 'function' ? (table.getData('all') || table.getData() || []) : rows);
            let blueTriangleCount = 0;
            let clearanceCount = 0;
            let clearanceInv = 0;
            (blueSrc || []).forEach(function(row) {
                if (frHasBlueTriangle(row)) blueTriangleCount++;
                if (frIsClearance(row)) {
                    clearanceCount++;
                    clearanceInv += parseFloat(row.INV != null ? row.INV : row.inv) || 0;
                }
            });
            $('#faire-blue-triangle-badge').html(
                '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
            );
            $('#faire-clearance-badge').text('C ' + clearanceCount.toLocaleString() + ' · INV ' + Math.round(clearanceInv).toLocaleString());
            if (typeof syncFrTriangleBadgeState === 'function') syncFrTriangleBadgeState();
        
            if (window.AnalyticsDilBadge) {
                var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                    : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                    : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                    : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                AnalyticsDilBadge.paintFromRows(__dilRows);
            }
        }

        // Play / Pause parent navigation state
        let frUniqueParents = [];
        let isFrPlayActive = false;
        let currentFrParentIndex = -1;

        function normalizeFrParentKey(val) {
            if (val == null || val === '') return '';
            return String(val).trim().replace(/\s+/g, ' ').replace(/^PARENT\s+/i, '');
        }
        function buildFrUniqueParents() {
            if (!table) return [];
            const allRows = table.getData('all') || [];
            const seen = {};
            const list = [];
            allRows.forEach(function(r) {
                const p = normalizeFrParentKey(r.parent);
                if (p && !seen[p]) { seen[p] = true; list.push(p); }
            });
            list.sort(function(a, b) { return String(a).localeCompare(String(b)); });
            return list;
        }
        function updateFrPlayButtonStates() {
            $('#play-backward').prop('disabled', !isFrPlayActive || currentFrParentIndex <= 0);
            $('#play-forward').prop('disabled', !isFrPlayActive || currentFrParentIndex >= frUniqueParents.length - 1);
        }
        function startFrPlay() {
            frUniqueParents = buildFrUniqueParents();
            if (frUniqueParents.length === 0) return;
            isFrPlayActive = true;
            currentFrParentIndex = 0;
            $('#play-auto').hide();
            $('#play-pause').show();
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updateFrPlayButtonStates();
        }
        function stopFrPlay() {
            isFrPlayActive = false;
            currentFrParentIndex = -1;
            $('#play-pause').hide();
            $('#play-auto').show();
            applyFilters();
            updateFrPlayButtonStates();
        }
        function nextFrParent() {
            if (!isFrPlayActive || currentFrParentIndex >= frUniqueParents.length - 1) return;
            currentFrParentIndex++;
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updateFrPlayButtonStates();
        }
        function previousFrParent() {
            if (!isFrPlayActive || currentFrParentIndex <= 0) return;
            currentFrParentIndex--;
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updateFrPlayButtonStates();
        }
        $('#play-auto').on('click', startFrPlay);
        $('#play-pause').on('click', stopFrPlay);
        $('#play-forward').on('click', nextFrParent);
        $('#play-backward').on('click', previousFrParent);

        function frIsParentRow(d) {
            if (!d) return false;
            if (d.is_parent === true || d.is_parent === 1 || d.is_parent === '1' || d.is_parent === 'true') return true;
            const sku = String(d.sku || '').trim().toUpperCase();
            // Child SKUs store the parent name in `parent` ("PARENT GSTOOL I") — that is not a parent row.
            return /^PARENT\b/.test(sku);
        }

        function frCurrentRowType() {
            return $('#fr-row-type-filter').val() || 'skus';
        }

        function frRowsForRowType(rows, rowType) {
            rowType = rowType || frCurrentRowType();
            if (!Array.isArray(rows)) return [];
            if (rowType === 'parents') return rows.filter(frIsParentRow);
            if (rowType === 'skus') return rows.filter(function(d) { return !frIsParentRow(d); });
            return rows.slice();
        }

        let frSyncingRowType = false;

        function frCurrentTableRows() {
            if (!table || typeof table.getData !== 'function') return [];
            try { return table.getData('all') || []; } catch (e) { return []; }
        }
        function frNeedsRowTypeSwap(rowType, source) {
            const current = frCurrentTableRows();
            if (!source.length) return false;
            const hasParent = current.some(frIsParentRow);
            const hasChild = current.some(function(d) { return !frIsParentRow(d); });
            if (rowType === 'skus') return hasParent;
            if (rowType === 'parents') return hasChild;
            if (rowType === 'all') return current.length !== source.length;
            return false;
        }
        function applyFilters() {
            if (frSyncingRowType) return;
            if (window.ParentExpand && ParentExpand.isExpanded()) {
                ParentExpand.beforeFilters(function(){ applyFilters(); });
                return;
            }
            if (!table) return;

            const source = (allTableData && allTableData.length) ? allTableData : frCurrentTableRows();

            if (isFrPlayActive && frUniqueParents.length > 0 && currentFrParentIndex >= 0) {
                const currentKey = frUniqueParents[currentFrParentIndex];
                if (currentKey) {
                    const group = source.filter(function(d) {
                        const p = normalizeFrParentKey(d.parent);
                        return p === currentKey || p === ('PARENT ' + currentKey);
                    });
                    frSyncingRowType = true;
                    table.setData(group).then(function() { frSyncingRowType = false; })
                        .catch(function() { frSyncingRowType = false; });
                }
                return;
            }

            const rowType = frCurrentRowType();
            if (frNeedsRowTypeSwap(rowType, source)) {
                const desired = frRowsForRowType(source, rowType);
                frSyncingRowType = true;
                table.setData(desired).then(function() {
                    frSyncingRowType = false;
                    applyMetricFilters();
                }).catch(function() { frSyncingRowType = false; });
                return;
            }

            applyMetricFilters();
        }

        function applyMetricFilters() {
            if (!table) return;
            table.clearFilter();

            const skuSearch = ($('#fr-pricing-sku-search').val() || '').toLowerCase().trim();
            const parentSearch = ($('#fr-pricing-parent-search').val() || '').toLowerCase().trim();
            const rowType = frCurrentRowType();
            const invFilter = $('#fr-inv-filter').val();
            const stockFilter = $('#fr-stock-filter').val();
            const gpftFilter = $('#fr-gpft-filter').val();
            const cvrFilter = $('#fr-cvr-filter').val();
            const roiFilter = $('#fr-roi-filter').val();
            const nroiBand = $('#fr-nroi-filter').val() || 'all';
            const npftBand = $('#fr-npft-filter').val() || 'all';
            const fqtyFilter = $('#fr-fqty-filter').val();
            const dilColor = $('#fr-dil-filter').val() || 'all';

            if (skuSearch) {
                table.addFilter(d => (d.sku || '').toLowerCase().includes(skuSearch));
            }
            if (parentSearch) {
                table.addFilter(function(d) {
                    const p = (d.parent || '').toLowerCase();
                    const sku = (d.sku || '').toLowerCase();
                    if (d.is_parent === true) {
                        return p.includes(parentSearch) || sku.includes(parentSearch);
                    }
                    return p.includes(parentSearch) || sku.includes(parentSearch);
                });
            }
            if (rowType === 'parents') {
                table.addFilter(function(d) { return frIsParentRow(d); });
            } else if (rowType === 'skus') {
                table.addFilter(function(d) { return !frIsParentRow(d); });
            }
            if (invFilter === 'zero') {
                table.addFilter(function(d) {
                    if (frIsParentRow(d)) return rowType !== 'skus';
                    return frRowInv(d) === 0;
                });
            } else if (invFilter === 'more') {
                table.addFilter(function(d) {
                    if (frIsParentRow(d)) return rowType !== 'skus';
                    return frRowInv(d) > 0;
                });
            }
            if (stockFilter === 'zero') {
                table.addFilter(d => (parseInt(d.ae_stock, 10) || 0) === 0);
            } else if (stockFilter === 'more') {
                table.addFilter(d => (parseInt(d.ae_stock, 10) || 0) > 0);
            }
            if (gpftFilter !== 'all') {
                table.addFilter(function(d) {
                    const gpft = parseFloat(d.gpft) || 0;
                    if (gpftFilter === 'negative') return gpft < 0;
                    if (gpftFilter === '50plus') return gpft >= 50;
                    const parts = gpftFilter.split('-').map(Number);
                    return gpft >= parts[0] && gpft < parts[1];
                });
            }
            if (cvrFilter !== 'all') {
                table.addFilter(function(d) {
                    const cvrPercent = parseFloat(d.cvr);
                    const cvrRounded = Number.isFinite(cvrPercent)
                        ? Math.round(cvrPercent * 100) / 100
                        : 0;
                    if (cvrFilter === '0-0') return cvrRounded === 0;
                    if (cvrFilter === '0-2') return cvrRounded > 0 && cvrRounded <= 2;
                    if (cvrFilter === '2-4') return cvrRounded > 2 && cvrRounded <= 4;
                    if (cvrFilter === '4-7') return cvrRounded > 4 && cvrRounded <= 7;
                    if (cvrFilter === '7-13') return cvrRounded > 7 && cvrRounded <= 13;
                    if (cvrFilter === '13plus') return cvrRounded > 13;
                    return true;
                });
            }
            if (roiFilter !== 'all') {
                table.addFilter(function(d) {
                    if (d.is_parent) return true;
                    const roi = parseFloat(d.groi) || 0;
                    if (roiFilter === 'lt40') return roi < 40;
                    if (roiFilter === '40-75') return roi >= 40 && roi < 75;
                    if (roiFilter === '75-125') return roi >= 75 && roi < 125;
                    if (roiFilter === 'gt125') return roi >= 125;
                    return true;
                });
            }
            // NROI% / NPFT% bands (no Ads% on Faire, so these are the GROI% / GPFT% values)
            if (nroiBand !== 'all') {
                table.addFilter(function(d) {
                    if (d.is_parent) return true;
                    const n = parseFloat(d.groi) || 0;
                    if (nroiBand === 'lt-40') return n < 40;
                    if (nroiBand === '40-70') return n >= 40 && n < 70;
                    if (nroiBand === '70-125') return n >= 70 && n < 125;
                    if (nroiBand === 'gte-125') return n >= 125;
                    return true;
                });
            }
            if (npftBand !== 'all') {
                table.addFilter(function(d) {
                    if (d.is_parent) return true;
                    const n = parseFloat(d.gpft) || 0;
                    if (npftBand === 'lte-10') return n <= 10;
                    if (npftBand === '10-20') return n > 10 && n < 20;
                    if (npftBand === '20-33') return n >= 20 && n < 33;
                    if (npftBand === 'gte-33') return n >= 33;
                    return true;
                });
            }
            if (fqtyFilter !== 'all') {
                table.addFilter(function(d) {
                    if (frRowInv(d) <= 0) return false;
                    const fqty = parseFloat(d.al30) || 0;
                    if (fqtyFilter === 'more') return fqty > 0;
                    if (fqtyFilter === '0') return fqty === 0;
                    if (fqtyFilter === '0-10') return fqty > 0 && fqty <= 10;
                    if (fqtyFilter === '10plus') return fqty > 10;
                    return true;
                });
            }
            if (dilColor !== 'all') {
                table.addFilter(function(d) {
                    const inv = frRowInv(d);
                    const ovL30 = parseFloat(d.ov_l30) || 0;
                    const dil = inv === 0 ? 0 : (ovL30 / inv) * 100;
                    if (dilColor === 'red') return dil < 25;
                    if (dilColor === 'green') return dil >= 25 && dil < 50;
                    if (dilColor === 'pink') return dil >= 50;
                    return true;
                });
            }
            if (typeof frSyncFilterBadgeActiveClasses === 'function') frSyncFilterBadgeActiveClasses();
            const frPl30Filter = $('#pl30-trend-filter').val();
            if (frPl30Filter && frPl30Filter !== 'all') {
                table.addFilter(function(d) {
                    if (frIsParentRow(d)) return true;
                    const p = Math.round(((parseFloat(d['F L7']) || 0) / 7) * 30);
                    const l30 = Math.round(parseFloat(d.al30) || 0);
                    if (frPl30Filter === 'up') return p > l30;
                    if (frPl30Filter === 'down') return p < l30;
                    if (frPl30Filter === 'equal') return p === l30;
                    return true;
                });
            }
            if (frZeroSoldActive) table.addFilter(d => (parseFloat(d.al30) || 0) === 0);
            if (frMoreSoldActive) table.addFilter(d => (parseFloat(d.al30) || 0) > 0);
            if (blueTriangleFilterActive) {
                table.addFilter(function(data) {
                    return frHasBlueTriangle(frRowData(data) || data);
                });
            }
            if (clearanceFilterActive) {
                table.addFilter(function(data) {
                    return frIsClearance(frRowData(data) || data);
                });
            }
            try { table.setPage(1); } catch (e) {}
            if (typeof syncFrTriangleBadgeState === 'function') syncFrTriangleBadgeState();
        }

        // Columns panel: shared with every Tabulator page (resources/views/partials/tabulator-column-manager.blade.php),
        // same panel as /amazon-tabulator-view. Saved with the shared endpoint (channel faire_pricing).
        function frClassifyColumn(field, title) {
            const s = (String(field || '') + ' ' + String(title || '')).toLowerCase();
            if (/discount|disc\b/.test(s)) return 'discounts';
            if (/price|prc|lmp|roi|pft|profit|sprice|sprc|sroi|sgpft|snroi|snpft|^lp$|ship|sales|std/.test(s)) return 'pricing';
            if (/parent|image|sku|link|inv|stock|l30|dil|cvr|view|unit|fqty/.test(s)) return 'basic';
            return 'other';
        }
        const tcmConfig = {
            channel: 'faire_pricing',
            menuId: 'fr-column-dropdown-menu',
            toggleId: 'frColumnVisibilityDropdown',
            groups: [
                { key: 'basic', label: 'Basic' },
                { key: 'pricing', label: 'Pricing' },
                { key: 'discounts', label: 'Discounts' },
                { key: 'other', label: 'Other' }
            ],
            fallbackGroup: 'other',
            showAll: true,
            // First time on the shared panel: start from what the old Faire Columns menu saved.
            legacyUrl: '{{ route("faire.pricing.column.get") }}'
        };
        const tcmHooks = {
            classify: function(field, title) { return frClassifyColumn(field, title); },
            skip: function(field) { return field === '_fr_select' || field === '_select' || field === '_parent_expand'; },
            legacyApply: function(col, field, legacy) {
                if (Object.prototype.hasOwnProperty.call(legacy, field)) {
                    if (legacy[field]) col.show(); else col.hide();
                }
            }
        };
        @include('partials.tabulator-column-manager')

        function frBuildColumnDropdown() {
            if (!table) return;
            buildColumnDropdown();
        }
        function frSaveColumnVisibilityToServer() {
            if (!table) return;
            saveColumnVisibilityToServer();
        }
        function frApplyColumnVisibilityFromServer() {
            if (!table) return;
            Promise.resolve(applyColumnVisibilityFromServer()).finally(function() {
                try {
                    // Show SNPFT once for layouts saved before it existed; after that the user's choice stands.
                    if (localStorage.getItem('faire_snpft_revealed') !== '1') {
                        localStorage.setItem('faire_snpft_revealed', '1');
                        const snpftCol = table.getColumn('SNPFT');
                        if (snpftCol) { snpftCol.show(); saveColumnVisibilityToServer(); }
                    }
                } catch (e) { /* ignore */ }
                frBuildColumnDropdown();
                if (typeof applyFilters === 'function') applyFilters();
            });
        }

        // ---- Edit Links (Buyer / Seller) ----
        function frLinksNotify(msg, type) {
            if (window.toastr) {
                if (type === 'error' || type === 'danger') toastr.error(msg);
                else if (type === 'warning') toastr.warning(msg);
                else toastr.success(msg);
                return;
            }
            let c = document.getElementById('frLinksToastContainer');
            if (!c) {
                c = document.createElement('div');
                c.id = 'frLinksToastContainer';
                c.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;';
                document.body.appendChild(c);
            }
            const t = document.createElement('div');
            const bg = (type === 'error' || type === 'danger') ? '#dc3545' : (type === 'warning' ? '#fd7e14' : '#198754');
            t.style.cssText = 'min-width:220px;max-width:340px;color:#fff;background:' + bg + ';padding:12px 16px;border-radius:6px;box-shadow:0 4px 12px rgba(0,0,0,0.18);font-size:14px;opacity:0;transition:opacity .25s ease;';
            t.textContent = msg;
            c.appendChild(t);
            requestAnimationFrame(function() { t.style.opacity = '1'; });
            setTimeout(function() { t.style.opacity = '0'; setTimeout(function() { t.remove(); }, 300); }, 2600);
        }
        let faireEditLinksRow = null;
        window.openFaireEditLinksModal = function(row) {
            faireEditLinksRow = row;
            const d = row.getData();
            $('#faireEditLinksSku').text(d.sku || '');
            $('#faireSellerLinkInput').val(d.seller_link || '');
            $('#faireBuyerLinkInput').val(d.buyer_link || '');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('faireEditLinksModal')).show();
        };
        $(document).on('click', '#faireSaveLinksBtn', function() {
            if (!faireEditLinksRow) return;
            const sku = faireEditLinksRow.getData().sku;
            const sellerLink = $('#faireSellerLinkInput').val().trim();
            const buyerLink = $('#faireBuyerLinkInput').val().trim();
            const $btn = $(this);
            $btn.prop('disabled', true).text('Saving...');
            $.ajax({
                url: '/faire/save-links',
                method: 'POST',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    sku: sku,
                    seller_link: sellerLink,
                    buyer_link: buyerLink
                },
                success: function(res) {
                    if (res && res.success) {
                        faireEditLinksRow.update({
                            seller_link: res.seller_link || '',
                            buyer_link: res.buyer_link || ''
                        });
                        frLinksNotify('Links saved successfully', 'success');
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('faireEditLinksModal')).hide();
                    } else {
                        frLinksNotify((res && res.message) || 'Failed to save links', 'error');
                    }
                },
                error: function(xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save links';
                    frLinksNotify(msg, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).text('Save');
                }
            });
        });

        $(document).ready(function() {
            $('#frChartRangeSelect').on('change', function() {
                const days = parseInt($(this).val(), 10);
                if (days === frChartDays) return;
                frChartDays = days;
                const label = frBadgeMetricLabels[frChartMetricKey] || frChartMetricKey;
                $('#frChartModalTitle').text('Faire — ' + label + ' (Daily snapshot)');
                frLoadMetricChart();
            });

            table = new Tabulator('#faire-pricing-table', {
                ajaxURL: '/faire/pricing-data',
                ajaxResponse: function(url, params, response) {
                    const rows = Array.isArray(response) ? response : [];
                    rows.forEach(function(r) {
                        if (!r || typeof r !== 'object') return;
                        const sku = String(r.sku || '').trim().toUpperCase();
                        if (r.is_parent === true || r.is_parent === 1 || r.is_parent === '1' || /^PARENT\b/.test(sku)) {
                            r.is_parent = true;
                        }
                    });
                    allTableData = rows;
                    if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
                    summaryDataCache = normalizeRows(rows);
                    updateSummary(summaryDataCache);
                    return frRowsForRowType(rows, 'skus');
                },
                layout: 'fitDataStretch',
                height: 'calc(100vh - 260px)',
                pagination: true,
                paginationSize: 100,
                headerSort: true,
                initialSort: [],
                rowFormatter: function(row) {
                    if (frIsParentRow(row.getData())) {
                        row.getElement().classList.add('fr-parent-row');
                    }
                },
                columns: [
                    {
                        title: 'Image', field: 'image', width: 60, headerSort: true, frozen: true,
                        sorter: function(a, b) {
                            return (a ? 1 : 0) - (b ? 1 : 0);
                        },
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const src = cell.getValue();
                            if (d.is_parent || !src) return '';
                            const esc = String(src).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                            return '<img src="' + esc + '" data-full="' + esc + '" class="fr-hover-thumb" alt="" ' +
                                'style="width:44px;height:44px;object-fit:cover;border-radius:4px;cursor:pointer;" ' +
                                'onerror="this.onerror=null;this.style.display=\'none\'">';
                        },
                        cellMouseOver: function(e, cell) {
                            if (cell.getRow().getData().is_parent) return;
                            const img = cell.getElement().querySelector('.fr-hover-thumb');
                            if (!img) return;
                            frShowImagePreview(e.clientX, e.clientY, img.getAttribute('data-full'));
                        },
                        cellMouseMove: function(e, cell) {
                            const preview = frImagePreviewEl;
                            if (!preview || !document.body.contains(preview)) return;
                            if (cell.getRow().getData().is_parent) return;
                            const img = cell.getElement().querySelector('.fr-hover-thumb');
                            const fullUrl = img ? img.getAttribute('data-full') : '';
                            const big = preview.querySelector('img');
                            if (!fullUrl || !big || big.getAttribute('src') !== fullUrl) return;
                            frClampImagePreviewPosition(preview, e.clientX, e.clientY);
                        },
                        cellMouseOut: function(e, cell) {
                            const related = e.relatedTarget;
                            if (related && typeof related.closest === 'function' && related.closest('#fr-image-hover-preview')) {
                                frCancelImagePreviewHide();
                                return;
                            }
                            frScheduleImagePreviewHide();
                        }
                    },
                    {
                        title: "<input type=\"checkbox\" id=\"fr-select-all\">",
                        field: '_fr_select',
                        hozAlign: 'center',
                        headerSort: false,
                        width: 38,
                        minWidth: 38,
                        maxWidth: 42,
                        download: false,
                        visible: false,
                        frozen: true,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const sku = String(d.sku || '');
                            const esc = sku.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                            const chk = frSelectedSkus.has(d.sku) ? 'checked' : '';
                            return '<input type="checkbox" class="fr-sku-chk" data-sku="' + esc + '" ' + chk + '>';
                        }
                    },
                    {
                        title: 'Parent', field: 'parent', width: 120, frozen: true, headerSort: true, sorter: 'string',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const v = cell.getValue() || '';
                            if (!v) return '<span style="color:#adb5bd;">–</span>';
                            return '<span style="color:#0d6efd;font-size:11px;font-weight:600;">' + v + '</span>';
                        }
                    },
                    (function() {
                        const pe = ParentExpand.columnDef();
                        if (pe) {
                            pe.headerSort = true;
                            pe.sorter = function(a, b, aRow, bRow) {
                                const ap = aRow.getData() && aRow.getData().is_parent ? 1 : 0;
                                const bp = bRow.getData() && bRow.getData().is_parent ? 1 : 0;
                                return ap - bp;
                            };
                        }
                        return pe;
                    })(),
                    {
                        title: 'SKU', field: 'sku', minWidth: 200, frozen: true, headerSort: true, sorter: 'string',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const val = cell.getValue() || '';
                            if (d.is_parent) {
                                return '<span style="color:#0f5132;font-size:13px;font-weight:700;">' + String(val).replace(/</g, '&lt;') + '</span>';
                            }
                            const raw = String(val);
                            const esc = raw.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
                            return '<span class="d-inline-flex align-items-center gap-1">' +
                                '<span class="fw-bold">' + esc + '</span>' +
                                '<button type="button" class="btn btn-sm btn-link p-0 fr-copy-sku-btn" data-sku="' + esc + '" title="Copy SKU" ' +
                                'style="min-width:auto;line-height:1;color:#6c757d;vertical-align:middle;"><i class="fas fa-copy" style="font-size:12px;"></i></button>' +
                                '</span>';
                        }
                    },
                    {
                        title: 'Links',
                        field: 'buyer_link',
                        headerSort: true,
                        sorter: function(a, b, aRow, bRow) {
                            const score = function(d) {
                                return (d && d.seller_link ? 2 : 0) + (d && d.buyer_link ? 1 : 0);
                            };
                            return score(aRow.getData()) - score(bRow.getData());
                        },
                        hozAlign: 'center',
                        width: 55,
                        download: false,
                        frozen: true,
                        tooltip: 'Double-click to add / edit links',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const b = d.buyer_link || '';
                            const s = d.seller_link || '';
                            let html = '<div style="display:flex;flex-direction:column;gap:1px;line-height:1.1;">';
                            if (s) {
                                html += '<a href="' + frEscUrlAttr(s) + '" target="_blank" rel="noopener noreferrer" class="text-info" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> S</a>';
                            }
                            if (b) {
                                html += '<a href="' + frEscUrlAttr(b) + '" target="_blank" rel="noopener noreferrer" class="text-success" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> B</a>';
                            }
                            if (!s && !b) {
                                html += '<span class="text-muted" style="font-size:12px;">-</span>';
                            }
                            html += '</div>';
                            return html;
                        },
                        cellDblClick: function(e, cell) {
                            if (cell.getRow().getData().is_parent) return;
                            openFaireEditLinksModal(cell.getRow());
                        }
                    },
                    {
                        title: 'INV', field: 'inv', sorter: 'number', headerSort: true, hozAlign: 'center', width: 55,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="font-weight:700;">' + cell.getValue() + '</span>';
                            const val = parseInt(cell.getValue(), 10) || 0;
                            if (val === 0) return '<span style="color:#dc3545;font-weight:600;">0</span>';
                            return '<span style="font-weight:600;">' + val + '</span>';
                        }
                    },
                    {
                        title: 'Faire stock', field: 'ae_stock', sorter: 'number', headerSort: true, hozAlign: 'center', width: 82,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="font-weight:700;">' + cell.getValue() + '</span>';
                            const val = parseInt(cell.getValue(), 10) || 0;
                            if (val === 0) return '<span style="color:#dc3545;font-weight:600;">0</span>';
                            return '<span style="font-weight:600;">' + val + '</span>';
                        }
                    },
                    {
                        title: 'OV L30', field: 'ov_l30', sorter: 'number', headerSort: true, hozAlign: 'center', width: 60,
                        formatter: function(cell) {
                            return '<span style="font-weight:700;">' + (parseInt(cell.getValue(), 10) || 0) + '</span>';
                        }
                    },
                    {
                        title: 'Dil', field: 'dil_percent', sorter: 'number', headerSort: true, hozAlign: 'center', width: 55,
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const inv = parseFloat(row.inv) || 0;
                            const ovL30 = parseFloat(row.ov_l30) || 0;
                            if (inv === 0) return '<span style="color:#6c757d;">0%</span>';
                            const dil = (ovL30 / inv) * 100;
                            let color = dil < 25 ? '#a00211' : dil < 50 ? '#28a745' : '#e83e8c';
                            return '<span style="color:' + color + ';font-weight:600;">' + Math.round(dil) + '%</span>';
                        }
                    },
                    {
                        title: 'Sold', field: 'al30', sorter: 'number', headerSort: true, hozAlign: 'center', width: 55,
                        formatter: function(cell) {
                            const v = parseInt(cell.getValue(), 10) || 0;
                            return '<span style="font-weight:700;">' + v + '</span>';
                        }
                    },
                    {
                        title: "F L7 Sold",
                        field: "F L7",
                        hozAlign: "center",
                        width: 60,
                        sorter: "number",
                        headerTooltip: "Units sold in the last 7 Pacific days (through today), from marketplace order lines.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            if (frIsParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                            return Math.round(parseFloat(cell.getValue()) || 0);
                        }
                    },
                    {
                        title: "PF L30",
                        field: "p_f_l30",
                        hozAlign: "center",
                        width: 70,
                        sorter: "number",
                        headerTooltip: "Projected units sold (30-day pace) = F L7 Sold \u00f7 7 \u00d7 30. Arrow compares PF L30 vs F L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                        mutator: function(value, data) {
                            return ((parseFloat(data["F L7"]) || 0) / 7) * 30;
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            if (frIsParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                            const p = Math.round(parseFloat(cell.getValue()) || 0);
                            const l30 = Math.round(parseFloat(rowData.al30) || 0);
                            let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                            if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                            else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                            const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                            const tip = 'PF L30 ' + p + ' vs F L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                            return '<span style="white-space:nowrap;">' + p +
                                ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                        }
                    },
                    {
                        title: 'Views', field: 'views', sorter: 'number', headerSort: true, hozAlign: 'center', width: 62,
                        headerTooltip: 'Page views from Faire Products → Performance export. Replaced on each Views sheet upload.',
                        formatter: function(cell) {
                            const v = parseInt(cell.getValue(), 10) || 0;
                            return v > 0
                                ? '<span style="font-weight:700;">' + v.toLocaleString() + '</span>'
                                : '0';
                        }
                    },
                    @include('partials.analytics-sku-reviews-column', ['marketplace' => 'faire'])
                    {
                        title: 'CVR', field: 'cvr', sorter: 'number', headerSort: true, hozAlign: 'center', width: 58,
                        headerTooltip: 'CVR = Units sold ÷ Page views × 100 (Faire Performance sheet)',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            let cvr = parseFloat(cell.getValue());
                            if (!Number.isFinite(cvr) || cvr < 0) {
                                const views = parseFloat(d.views) || 0;
                                const units = parseFloat(d.units_sold) || 0;
                                cvr = views > 0 ? (units / views) * 100 : 0;
                            }
                            let color = '#a00211';
                            if (cvr > 4 && cvr <= 7) color = '#ffc107';
                            else if (cvr > 7 && cvr <= 13) color = '#28a745';
                            else if (cvr > 13) color = '#e83e8c';
                            return '<span style="color:' + color + ';font-weight:600;">' + (Math.round(cvr * 10) / 10) + '%</span>';
                        }
                    },
                    {
                        title: 'STD prc',
                        field: 'standard_price',
                        sorter: 'number',
                        headerSort: true,
                        hozAlign: 'right',
                        width: 78,
                        headerTooltip: 'Standard Price (STD PRC) — same as /pricing-errors-form (amazon_data_view.STANDARD_PRICE)',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = parseFloat(cell.getValue());
                            if (!isFinite(v) || !(v > 0)) return '<span style="color:#6c757d;">–</span>';
                            const reviewTri = (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(d) : '');
                            return '<span style="font-weight:600;display:inline-flex;align-items:center;gap:4px;">' + money(v) + reviewTri + '</span>';
                        }
                    },
                    {
                        title: 'Std Diff', field: 'std_prc_diff', hozAlign: 'center', width: 62, headerSort: true,
                        headerTooltip: 'Std Diff = (Std Prc − Price) / Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target SNROI), red = below −5%, green = the rest.',
                        sorter: tabSortBlankLast(function(d) { return frStdPrcDiffPct(d); }),
                        formatter: function(cell) {
                            return frRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                        }
                    },
                    {
                        title: 'Pricing', field: 'price', sorter: 'number', headerSort: true, hozAlign: 'right',
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            return '<span style="font-weight:700;">' + money(cell.getValue()) + '</span>';
                        }
                    },
                    {
                        title: 'GROI%', field: 'groi', sorter: 'number', headerSort: true, hozAlign: 'right',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = parseFloat(cell.getValue()) || 0;
                            let color;
                            if (v < 40) color = '#a00211';
                            else if (v < 75) color = '#ffc107';
                            else if (v < 125) color = '#28a745';
                            else color = '#d63384';
                            return '<span style="color:' + color + ';font-weight:700;">' + Math.round(v) + '%</span>';
                        }
                    },
                    {
                        title: 'GPFT%', field: 'gpft', sorter: 'number', headerSort: true, hozAlign: 'right',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const v = parseFloat(cell.getValue());
                            if (isNaN(v)) return '<span style="color:#6c757d;">–</span>';
                            if (v === 0 && !d.is_parent) return '0%';
                            if (v === 0 && d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            let color = v < 10 ? '#a00211' : v < 15 ? '#ffc107' : v < 20 ? '#3591dc' : v <= 40 ? '#28a745' : '#e83e8c';
                            return '<span style="color:' + color + ';font-weight:' + (d.is_parent ? '700' : '600') + ';">' + Math.round(v) + '%</span>';
                        }
                    },
                    {
                        title: 'Profit', field: 'profit', sorter: 'number', headerSort: true, hozAlign: 'right', visible: false,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const v = parseFloat(cell.getValue()) || 0;
                            if (d.is_parent) {
                                if (v === 0) return '<span style="color:#6c757d;">–</span>';
                                const color = v >= 0 ? '#28a745' : '#dc3545';
                                return '<span style="color:' + color + ';font-weight:700;">' + money(v) + '</span>';
                            }
                            return money(v);
                        }
                    },
                    {
                        title: 'Sales', field: 'sales', sorter: 'number', headerSort: true, hozAlign: 'right', visible: false,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const v = parseFloat(cell.getValue()) || 0;
                            if (d.is_parent) {
                                if (v === 0) return '<span style="color:#6c757d;">–</span>';
                                return '<span style="font-weight:700;">' + money(v) + '</span>';
                            }
                            return money(v);
                        }
                    },
                    {
                        title: 'LP', field: 'lp', sorter: 'number', headerSort: true, hozAlign: 'right', visible: false,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            return money(cell.getValue());
                        }
                    },
                    ...(typeof channelPromoAnalyticsColumns === 'function' ? channelPromoAnalyticsColumns() : (typeof channelPromoPricingColumns === 'function' ? channelPromoPricingColumns() : [])),
                    {
                        title: 'Ship', field: 'ship', sorter: 'number', headerSort: true, hozAlign: 'right', width: 62,
                        headerTooltip: 'Ship from Shipping Master (the "Ship" column there = Ship + Handling + O-Size + PR charge).',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (frIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                            const v = frShipAmount(d);
                            if (!(v > 0)) return '<span style="color:#6c757d;">–</span>';
                            return '<span style="font-weight:600;">' + money(v) + '</span>';
                        }
                    },
                    {
                        title: 'Sprice', field: 'sprice', headerSort: true, hozAlign: 'right',
                        sorter: tabSortBlankLast(function(d) { if (d.is_parent) return null; const v = frDisplayedSprice(d); return v > 0 ? v : null; }),
                        editable: false,
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        headerTooltip: 'Not editable. The ON switch fills this column: Sprc Dil (Dil slab Target SNROI with the CVR overlay and Diff, no Ship, Std Prc as the maximum) or Std prc vs dil (Std Prc − Age/Dil/B/0 Sold (AL30)/CVR/Rev Disc, then the Ship column taken off, C = clearance). Turning one ON turns the other OFF. The server saves it right after a switch or rule edit and pushes at 04:45 and 20:45 IST (and every 10 min for blue triangles). LMP and Amz are not used. Brown triangle = capped at Std Prc. Blue triangle = S PRC ≠ Price. Hover for every rule used.',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (frIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                            let value = frDisplayedSprice(d);
                            if (!(value > 0)) value = parseFloat(cell.getValue() || 0) || 0;
                            const clearanceMark = frClearanceMarkHtml(d);
                            if (!(value > 0)) return clearanceMark || '<span style="color:#6c757d;">–</span>';
                            const live = frListingPrice(d);
                            const formatted = money(value);
                            // Same as Amazon S PRC cell: blue triangle when painted S PRC ≠ Price.
                            const blueTri = (value > 0 && live > 0 && value.toFixed(2) !== live.toFixed(2))
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + value.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                                : '';
                            // Brown triangle: Sprc Dil price capped at Std Prc (no LMP on Faire).
                            let capTris = '';
                            let capColor = '';
                            if (frSpriceRule() === 'dil' && !frIsClearance(d) && window.chClr && typeof chClr.capFlags === 'function') {
                                const rawDil = frDilRawSprice(d);
                                if (rawDil > 0) {
                                    const flags = chClr.capFlags({ raw: rawDil, shown: value, lmp: 0, std: frStdPrice(d), sgroiAtLmp: null });
                                    capTris = flags ? (flags.reviewTri + flags.stdTri) : '';
                                    capColor = flags && flags.color ? flags.color : '';
                                }
                            }
                            return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;"><span style="font-weight:600;' + (capColor ? 'color:' + capColor + ';' : '') + '">' + formatted + '</span>' + clearanceMark + blueTri + capTris + '</span>';
                        }
                    },
                    {
                        title: 'SGROI%', field: 'sroi', headerSort: true, hozAlign: 'right',
                        sorter: function(a, b, aRow, bRow) {
                            return frFaireShownRoi(aRow.getData()) - frFaireShownRoi(bRow.getData());
                        },
                        headerTooltip: 'SGROI of the Sprice column. ((S PRC × margin − LP) / LP) × 100. Ship not used. Faire Ads% = 0, so SNROI = SGROI.',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            return frFaireRoiHtml(frFaireShownRoi(d));
                        }
                    },
                    {
                        title: 'SNROI', field: 'SNROI', headerSort: true, hozAlign: 'right',
                        sorter: function(a, b, aRow, bRow) {
                            return frFaireShownRoi(aRow.getData()) - frFaireShownRoi(bRow.getData());
                        },
                        headerTooltip: 'SNROI of the Sprice column. Faire Ads% = 0, so SNROI = SGROI. Ship not used.',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            return frFaireRoiHtml(frFaireShownRoi(d));
                        }
                    },
                    {
                        title: 'SGPFT%', field: 'sgpft', headerSort: true, hozAlign: 'right',
                        sorter: function(a, b, aRow, bRow) {
                            return (frFaireShownSgpft(aRow.getData()) || 0) - (frFaireShownSgpft(bRow.getData()) || 0);
                        },
                        headerTooltip: 'SGPFT of the Sprice column. ((S PRC × margin − LP) / S PRC) × 100. Ship not used. Faire Ads% = 0, so SNPFT = SGPFT.',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = frFaireShownSgpft(d);
                            if (isNaN(v) || v === 0) return '0%';
                            let color = v < 10 ? '#a00211' : v < 15 ? '#ffc107' : v < 20 ? '#3591dc' : v <= 40 ? '#28a745' : '#e83e8c';
                            return '<span style="color:' + color + ';font-weight:600;">' + Math.round(v) + '%</span>';
                        }
                    },
                    {
                        title: 'SNPFT%', field: 'SNPFT', width: 62, headerSort: true, hozAlign: 'right', visible: true,
                        sorter: function(a, b, aRow, bRow) {
                            return (frFaireShownSgpft(aRow.getData()) || 0) - (frFaireShownSgpft(bRow.getData()) || 0);
                        },
                        headerTooltip: 'SNPFT of the Sprice column. Faire Ads% = 0, so SNPFT = SGPFT. Ship not used.',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '<span style="color:#6c757d;">–</span>';
                            const v = frFaireShownSgpft(d);
                            if (isNaN(v) || v === 0) return '0%';
                            let color = v < 10 ? '#a00211' : v < 15 ? '#ffc107' : v < 20 ? '#3591dc' : v <= 40 ? '#28a745' : '#e83e8c';
                            return '<span style="color:' + color + ';font-weight:600;">' + Math.round(v) + '%</span>';
                        }
                    },
                    {
                        title: 'Push',
                        field: '_push',
                        width: 52,
                        hozAlign: 'center',
                        headerSort: true,
                        sorter: function(a, b, aRow, bRow) {
                            const rank = function(d) {
                                const status = String((d && d.push_status) || '');
                                if (status === 'pushed') return 4;
                                if (status === 'pushing') return 3;
                                if (status === 'error') return 2;
                                return frPushPrice(d) > 0 ? 1 : 0;
                            };
                            return rank(aRow.getData()) - rank(bRow.getData());
                        },
                        headerTooltip: 'Push Sprice to Faire wholesale price API (same status UX as /doba-tabulator)',
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const sprice = frPushPrice(d);
                            if (sprice <= 0) return '';
                            const pushStatus = d.push_status || null;
                            const sku = String(d.sku || '');
                            const productId = String(d.product_id || '');
                            const esc = function(v) {
                                return String(v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                            };
                            if (pushStatus === 'pushing') {
                                return '<i class="fas fa-spinner fa-spin" style="color:#ffc107;" title="Pushing to Faire..."></i>';
                            }
                            if (pushStatus === 'pushed') {
                                return '<i class="fa-solid fa-check-double" style="color:#28a745;" title="Pushed to Faire"></i>';
                            }
                            if (pushStatus === 'error') {
                                return '<button type="button" class="fr-push-single-btn" data-sku="' + esc(sku) + '" data-price="' + sprice + '" data-product-id="' + esc(productId) + '" style="border:none;background:none;color:#dc3545;cursor:pointer;padding:4px 6px;" title="Push failed — click to retry"><i class="fa-solid fa-x"></i></button>';
                            }
                            return '<button type="button" class="fr-push-single-btn" data-sku="' + esc(sku) + '" data-price="' + sprice + '" data-product-id="' + esc(productId) + '" style="border:none;background:none;color:#0d6efd;cursor:pointer;padding:4px 6px;" title="Push Sprice to Faire"><i class="fas fa-upload"></i></button>';
                        },
                        // Tabulator can swallow nested button clicks — handle via cellClick too
                        cellClick: function(e, cell) {
                            const t = e.target;
                            if (!t || typeof t.closest !== 'function') return;
                            const btn = t.closest('.fr-push-single-btn');
                            if (!btn) return;
                            e.preventDefault();
                            e.stopPropagation();
                            frRunPushForRow(cell.getRow());
                        }
                    },
                ],
                dataLoaded: function(data) {
                    if (!allTableData.length && Array.isArray(data)) {
                        allTableData = data;
                        if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
                    }
                    frResetSkuColHoverWidth();
                    frRemoveImagePreview();
                    updateSummary(data);
                    if (!frSyncingRowType && typeof applyFilters === 'function') applyFilters();
                    setTimeout(frUpdatePushButtonVisibility, 50);
                },
                dataFiltered: function(filters, rows) { updateSummary(rows); },
                dataProcessed: function() { updateSummary(); },
                renderComplete: function() {
                    window.table = table;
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

            function frApplyBadgeFilterFromUrl() {
                const badge = (new URLSearchParams(window.location.search).get('badge') || '').toLowerCase();
                if (!badge || !table) return;
                frZeroSoldActive = frMoreSoldActive = false;
                if (badge === 'zero_sold') frZeroSoldActive = true;
                else if (badge === 'more_sold') frMoreSoldActive = true;
                else return;
                frSyncFilterBadgeActiveClasses();
                applyFilters();
            }

            // Std Diff follows the row when Std Prc or the Price changes.
            table.on('rowUpdated', function(row) {
                try {
                    const c = row.getCell('std_prc_diff');
                    if (!c) return;
                    const el = c.getElement();
                    el.innerHTML = frRenderStdPrcDiff(el, row.getData());
                } catch (e) { /* ignore */ }
            });

            table.on('tableBuilt', function() {
                frBuildColumnDropdown();
                frApplyColumnVisibilityFromServer();
                frApplyBadgeFilterFromUrl();
            });

            table.on('scrollVertical', frRemoveImagePreview);
            table.on('scrollHorizontal', frRemoveImagePreview);

            $(document).on('click', '.fr-copy-sku-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const sku = $(this).attr('data-sku');
                if (!sku) return;
                const done = function() {
                    if (window.toastr) toastr.success('SKU copied');
                };
                const fail = function() {
                    if (window.toastr) toastr.error('Could not copy SKU');
                    else alert('Could not copy SKU');
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(sku).then(done).catch(fail);
                } else {
                    const ta = document.createElement('textarea');
                    ta.value = sku;
                    ta.style.position = 'fixed';
                    ta.style.left = '-9999px';
                    document.body.appendChild(ta);
                    ta.select();
                    try {
                        if (document.execCommand('copy')) done(); else fail();
                    } catch (err) { fail(); }
                    document.body.removeChild(ta);
                }
            });

            frSyncPriceModeUi();

            $(document).on('click', '#fr-price-pct-dropdown a[data-mode]', function(e) {
                e.preventDefault();
                const mode = $(this).data('mode');
                frDecreaseModeActive = (mode === 'decrease');
                frIncreaseModeActive = (mode === 'increase');
                frUniformPriceModeActive = (mode === 'same');
                frTargetSnroiModeActive = (mode === 'target_snroi');
                frTargetSgroiModeActive = (mode === 'target_sgroi');
                $('#fr-discount-input').val('');
                frSyncPriceModeUi();
            });

            $('#fr-discount-type').on('change', function() {
                $('#fr-discount-input').attr('placeholder', $(this).val() === 'percentage' ? 'Enter %' : 'Enter $');
            });
            // Target modes back-solve the exact S PRC (Faire has no Ads%, so SNROI = SGROI); the other modes use frApplyDiscount().
            function frApplyPrcMode() {
                if (frTargetSnroiModeActive || frTargetSgroiModeActive) {
                    const raw = String($('#fr-discount-input').val() || '').trim().replace(',', '.');
                    const t = parseFloat(raw);
                    if (raw === '' || !isFinite(t)) {
                        if (window.toastr) toastr.error('Please enter the target %');
                        return;
                    }
                    frApplyTargetBackSolve(function (lp, margin) {
                        return (lp * (1 + t / 100)) / margin;
                    }, 'Target ' + (frTargetSnroiModeActive ? 'SNROI' : 'SGROI') + ' ' + t + '%');
                    return;
                }
                frApplyDiscount();
            }
            $('#fr-apply-discount-btn').on('click', function() { frApplyPrcMode(); });
            $('#fr-discount-input').on('keypress', function(e) { if (e.which === 13) frApplyPrcMode(); });
            // Prc Mode menu: Clear SPRICE. With SKUs ticked it clears them (same as the Clear SPRICE button); otherwise it shows the checkbox column so SKUs can be ticked.
            $(document).on('click', '#menu-clear-sprice-btn', function(e) {
                e.preventDefault();
                if (frSelectedSkus.size > 0) {
                    $('#fr-clear-sprice-btn').first().trigger('click');
                    return;
                }
                try { const selCol = table.getColumn('_select'); if (selCol) selCol.show(); } catch (err) { /* column always visible */ }
                const clrMsg = 'Select SKUs, then click Clear SPRICE';
                if (typeof showToast === 'function') showToast(clrMsg, 'info'); else if (window.toastr) toastr.info(clrMsg); else alert(clrMsg);
            });

            $('#fr-clear-sprice-btn').on('click', function() { frClearSpriceForSelected(); });

            /*
             * Target ROI% / Target GPFT% bulk apply (Faire, per-row `_margin`, default 0.75)
             * -----------------------------------------------------------------------------
             * Back-solves SPRICE so the resulting SROI / SGPFT column matches the entered
             * target. Faire's server-side SGPFT / SROI formulas (FaireController::
             * saveFaireSpriceUpdates lines 1060-1061) do NOT include shipping — they're:
             *     SGPFT% = ((sprice * margin − lp) / sprice) * 100
             *     SROI%  = ((sprice * margin − lp) / lp)     * 100
             *   → sprice = lp * (1 + ROI%/100) / margin
             *   → sprice = lp / (margin − GPFT%/100)
             * Metrics are refreshed after the batch is saved. Plain 2-decimal rounding — no .99
             * snapping — because snapping would shift the achieved SROI / SGPFT off
             * the user-typed target.
             */
            function frApplyTargetBackSolve(computeFn, labelPrefix) {
                if (frSelectedSkus.size === 0) {
                    if (window.toastr) toastr.warning('Please check at least one SKU first (turn on Pricing mode to reveal checkboxes)');
                    return;
                }

                const updates     = [];
                let skippedNoLp   = 0;
                const skippedHigh = [];

                frSelectedSkus.forEach(function (sku) {
                    const rows = table.searchRows('sku', '=', sku);
                    if (!rows.length) return;
                    const row     = rows[0];
                    const rowData = row.getData();
                    if (rowData.is_parent) return;

                    const lp = parseFloat(rowData.lp) || 0;
                    if (lp <= 0) { skippedNoLp++; return; }
                    const marginRaw = parseFloat(rowData._margin);
                    const margin    = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : 0.75;

                    const computed = computeFn(lp, margin);
                    if (computed == null) { skippedHigh.push(sku); return; }
                    const newSprice = +computed.toFixed(2);
                    if (!isFinite(newSprice) || newSprice <= 0) return;

                    updates.push({ sku: sku, sprice: newSprice });
                });

                if (updates.length === 0) {
                    if (skippedHigh.length > 0) {
                        if (window.toastr) toastr.error(`${labelPrefix} too high — must be less than each row's take-home margin (typically < 75%).`);
                    } else {
                        if (window.toastr) toastr.warning('No checked rows have a usable LP > 0');
                    }
                    return;
                }

                let note = '';
                if (skippedNoLp > 0)    note += ' (' + skippedNoLp + ' skipped — no LP)';
                if (skippedHigh.length) note += ' (' + skippedHigh.length + ' skipped — target ≥ margin)';
                saveFaireSpriceUpdates(updates, note);
            }

            $(document).on('change', '#fr-select-all', function() {
                const checked = $(this).prop('checked');
                const rows = table.getData('active').filter(function(d) { return !d.is_parent; });
                rows.forEach(function(d) {
                    if (checked) frSelectedSkus.add(d.sku); else frSelectedSkus.delete(d.sku);
                });
                $('.fr-sku-chk').prop('checked', checked);
                frUpdateSelectedCount();
            });

            $(document).on('change', '.fr-sku-chk', function() {
                const sku = $(this).attr('data-sku');
                if ($(this).prop('checked')) frSelectedSkus.add(sku); else frSelectedSkus.delete(sku);
                frUpdateSelectedCount();
            });

            $(document).off('click.frBlueAlert', '#faire-blue-triangle-badge')
                .on('click.frBlueAlert', '#faire-blue-triangle-badge', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    blueTriangleFilterActive = !blueTriangleFilterActive;
                    if (blueTriangleFilterActive) {
                        frZeroSoldActive = false;
                        frMoreSoldActive = false;
                        clearanceFilterActive = false;
                    }
                    if (typeof frSyncFilterBadgeActiveClasses === 'function') frSyncFilterBadgeActiveClasses();
                    applyFilters();
                });

            $(document).off('click.frClearance', '#faire-clearance-badge')
                .on('click.frClearance', '#faire-clearance-badge', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    clearanceFilterActive = !clearanceFilterActive;
                    if (clearanceFilterActive) {
                        frZeroSoldActive = false;
                        frMoreSoldActive = false;
                        blueTriangleFilterActive = false;
                    }
                    if (typeof frSyncFilterBadgeActiveClasses === 'function') frSyncFilterBadgeActiveClasses();
                    applyFilters();
                });

            function frRepaintSpriceMarks() {
                try {
                    if (table && typeof table.getRows === 'function') {
                        table.getRows('active').forEach(function(r) {
                            try { r.reformat(); } catch (e) { /* ignore */ }
                        });
                    }
                } catch (e) { /* ignore */ }
                try { if (typeof updateSummary === 'function') updateSummary(); } catch (e) { /* ignore */ }
            }
            $(document).off('chStd:settled.faire').on('chStd:settled.faire', frRepaintSpriceMarks);
            (function loadClearanceForBadge(tries) {
                if (typeof window.chStdLoadClearance !== 'function') {
                    if (tries < 40) setTimeout(function() { loadClearanceForBadge(tries + 1); }, 250);
                    return;
                }
                window.chStdLoadClearance().always(function() {
                    frRepaintSpriceMarks();
                    setTimeout(frRepaintSpriceMarks, 2500);
                });
            })(0);

            table.on('cellEdited', function(cell) {
                if (cell.getField() === 'standard_price' || cell.getField() === 'STANDARD_PRICE') {
                    const row = cell.getRow();
                    if (typeof applyChannelSpriceFromStdChange === 'function') {
                        applyChannelSpriceFromStdChange(row);
                    }
                    return;
                }
                if (cell.getField() !== 'sprice') return;
                const d = cell.getRow().getData();
                if (d.is_parent) return;
                const sku = d.sku;
                const sprice = parseFloat(cell.getValue()) || 0;
                const margin = parseFloat(d._margin) || 0.75;
                const lp = parseFloat(d.lp) || 0;
                const sgpft = sprice > 0 ? Math.round(((sprice * margin - lp) / sprice) * 100) : 0;
                const sroi = lp > 0 ? Math.round(((sprice * margin - lp) / lp) * 100) : 0;
                cell.getRow().update({ sgpft: sgpft, SNPFT: sgpft, sroi: sroi, push_status: null });
                frRefreshPushCell(cell.getRow());
                frUpdatePushButtonVisibility();
                saveFaireSpriceUpdates([{ sku: sku, sprice: sprice }]);
            });

            $('#fr-pricing-parent-search, #fr-pricing-sku-search').on('input', function() { applyFilters(); });
            $('#fr-row-type-filter, #fr-inv-filter, #fr-stock-filter, #fr-gpft-filter, #fr-cvr-filter, #fr-roi-filter, #fr-nroi-filter, #fr-npft-filter, #fr-fqty-filter, #fr-dil-filter, #pl30-trend-filter').on('change', function() { applyFilters(); });

            $('#fr-zero-sold-badge').on('click', function() {
                frZeroSoldActive = !frZeroSoldActive;
                frMoreSoldActive = false;
                if (frZeroSoldActive) {
                    blueTriangleFilterActive = false;
                    clearanceFilterActive = false;
                }
                applyFilters();
            });
            $('#fr-more-sold-badge').on('click', function() {
                frMoreSoldActive = !frMoreSoldActive;
                frZeroSoldActive = false;
                if (frMoreSoldActive) {
                    blueTriangleFilterActive = false;
                    clearanceFilterActive = false;
                }
                applyFilters();
            });

            $('#uploadFaireViewsForm').on('submit', function(e) {
                e.preventDefault();
                const form = this;
                const formData = new FormData(form);
                const $btn = $('button[form="uploadFaireViewsForm"]');
                const original = $btn.html();
                $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin me-1"></i>Uploading...');
                $.ajax({
                    url: $(form).attr('action'),
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    success: function(res) {
                        const msg = res.success || 'Views uploaded.';
                        if (window.toastr) toastr.success(msg);
                        else alert(msg);
                        $('#uploadFaireViewsModal').modal('hide');
                        form.reset();
                        if (table) table.setData('/faire/pricing-data');
                    },
                    error: function(xhr) {
                        const msg = (xhr.responseJSON && xhr.responseJSON.error) || 'Error uploading Views sheet';
                        if (window.toastr) toastr.error(msg);
                        else alert(msg);
                    },
                    complete: function() {
                        $btn.prop('disabled', false).html(original);
                    }
                });
            });

            $('#fr-refresh-pricing').on('click', function() {
                table.setData('/faire/pricing-data');
            });
            $('#fr-export-pricing').on('click', function() {
                table.download('csv', 'faire_analytics_data.csv');
            });
            frBindPushUi();

            function frSyncFromApiPage(page, reset) {
                var $btn = $('#frSyncFromApiBtn');
                var $status = $('#frSyncFromApiStatus');
                $status.text(reset ? 'Starting Faire API sync…' : ('Syncing page ' + page + '…'));
                return $.ajax({
                    url: '{{ route("faire.pricing.sync.api") }}',
                    type: 'POST',
                    timeout: 0,
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    data: { page: page, reset: reset ? 1 : 0 },
                }).then(function (res) {
                    if (!res || !res.success) {
                        throw new Error((res && res.message) || 'Sync failed.');
                    }
                    $status.text(res.message || ('Page ' + page + ' done'));
                    if (res.done) {
                        return res;
                    }
                    return frSyncFromApiPage(page + 1, false);
                });
            }

            $('#frSyncFromApiBtn').on('click', function () {
                var $btn = $(this);
                if ($btn.prop('disabled')) return;
                if (!confirm('Pull live Faire listings, wholesale prices, and stock from the Faire products API into faire_metric?\n\nUsed by pricing and listings.')) {
                    return;
                }
                $btn.prop('disabled', true);
                frSyncFromApiPage(1, true)
                    .then(function (res) {
                        if (window.toastr) toastr.success((res && res.message) || 'Faire API sync completed.');
                        else alert((res && res.message) || 'Faire API sync completed.');
                        if (table) table.setData('/faire/pricing-data');
                    })
                    .catch(function (err) {
                        var message = (err && err.message) ? err.message : 'Faire API sync failed.';
                        if (err && err.responseJSON && err.responseJSON.message) {
                            message = err.responseJSON.message;
                        }
                        if (window.toastr) toastr.error(message);
                        else alert(message);
                    })
                    .always(function () {
                        $btn.prop('disabled', false);
                    });
            });
        });
    </script>
@endsection
