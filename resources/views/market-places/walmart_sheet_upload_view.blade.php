@extends('layouts.vertical', ['title' => 'Walmart - Analytics', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">

    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }
        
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

        .tabulator-paginator label {
            margin-right: 5px;
        }

        /* Walmart-style color coding */
        .walmart-percent-value {
            font-weight: bold;
            background: none !important;
            background-color: transparent !important;
        }

        .walmart-percent-value.red {
            color: #dc3545 !important;
            background: none !important;
        }

        .walmart-percent-value.blue {
            color: #3591dc !important;
            background: none !important;
        }

        .walmart-percent-value.yellow {
            color: #ffc107 !important;
            background: none !important;
        }

        .walmart-percent-value.green {
            color: #28a745 !important;
            background: none !important;
        }

        .walmart-percent-value.pink {
            color: #e83e8c !important;
            background: none !important;
        }

        .walmart-percent-value.purple {
            color: #d63384 !important;
            background: none !important;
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

        /* Status dot styling (for MISSING column) */
        .status-dot {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 5px;
        }

        .status-dot.green {
            background-color: #28a745;
        }

        .status-dot.red {
            background-color: #dc3545;
        }

        .status-dot.yellow {
            background-color: #ffc107;
        }

        /* Dot dropdown styling (for NRA column) */
        .dot-dropdown {
            position: relative;
            display: inline-block;
            width: 100%;
        }

        .dot-dropdown-btn {
            width: 100%;
            padding: 4px 8px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            background: white;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            font-size: 0.875rem;
        }

        .dot-dropdown-btn:hover {
            background-color: #f8f9fa;
        }

        .dot-dropdown-menu {
            display: none;
            position: absolute;
            top: 100%;
            left: 0;
            z-index: 10000;
            min-width: 120px;
            width: 100%;
            background: white;
            border: 1px solid #ced4da;
            border-radius: 4px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
            margin-top: 2px;
        }

        .dot-dropdown-menu.show {
            display: block;
        }

        .dot-dropdown-item {
            padding: 8px 12px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.875rem;
        }

        .dot-dropdown-item:hover {
            background-color: #f8f9fa;
        }

        .dot-dropdown-item.selected {
            background-color: #e7f3ff;
        }

        /* Ensure dropdowns can overflow cells */
        .tabulator-cell {
            position: relative;
            overflow: visible !important;
        }

        .tabulator-row .tabulator-cell {
            overflow: visible !important;
        }

        /* Info icon styling for AD% column */
        .ads-info-icon {
            transition: color 0.2s;
            cursor: pointer;
            margin-left: 5px;
        }

        .ads-info-icon:hover {
            color: #007bff !important;
        }

        #campaignModal .table {
            font-size: 0.875rem;
        }

        /* Vertical column headers (like eBay2 tabulator view) */
        #campaignModal .table th {
            background-color: #f8f9fa;
            font-weight: 600;
            writing-mode: vertical-rl;
            text-orientation: mixed;
            white-space: nowrap;
            transform: rotate(180deg);
            height: 80px;
            min-width: 40px;
            width: 40px;
            padding: 5px;
            vertical-align: middle;
            text-align: center;
            font-size: 11px;
        }

        #campaignModal .table th > * {
            display: inline-block;
        }

        /* Text color classes for campaign modal (like eBay2 - only value colored) */
        #campaignModal .green-bg {
            color: #05bd30 !important;
            font-weight: 600 !important;
        }

        #campaignModal .pink-bg {
            color: #ff01d0 !important;
            font-weight: 600 !important;
        }

        #campaignModal .red-bg {
            color: #ff2727 !important;
            font-weight: 600 !important;
        }

        /* ========== DROPDOWN STYLING ========== */
        .manual-dropdown-container {
            position: relative;
            display: inline-block;
        }

        .manual-dropdown-container .dropdown-menu {
            position: absolute;
            top: 100%;
            left: 0;
            z-index: 1000;
            display: none;
            min-width: 200px;
            padding: 0.5rem 0;
            margin: 0;
            background-color: #fff;
            border: 1px solid #dee2e6;
            border-radius: 0.375rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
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

        /* Badge filter styling - Simple like eBay */
        .badge.fs-6.p-2 {
            cursor: pointer;
            user-select: none;
        }

        #walmart-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; }
        #walmart-toolbar .form-select,
        #walmart-toolbar .form-control,
        #walmart-toolbar .btn { height: 31px; font-size: 12px; }
        #walmart-toolbar .form-select { flex: 0 0 auto; width: auto; }
        #walmart-toolbar .btn { flex: 0 0 auto; padding: .2rem .45rem; white-space: nowrap; display: inline-flex; align-items: center; gap: .25rem; }
        #walmart-toolbar #sku-search { flex: 1 1 140px; min-width: 110px; max-width: 220px; }
        #walmart-toolbar #summary-stats,
        #walmart-toolbar #summary-stats > .d-flex { display: contents !important; }
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0/dist/chartjs-plugin-datalabels.min.js"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Walmart - Analytics',
        'sub_title' => '',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div id="walmart-toolbar">
                    <select id="inventory-filter" class="form-select form-select-sm">
                        <option value="all">All Inventory</option>
                        <option value="gt0" selected>INV &gt; 0</option>
                        <option value="eq0">INV = 0</option>
                    </select>
                    <select id="gpft-filter" class="form-select form-select-sm">
                        <option value="all">All GPFT%</option>
                        <option value="negative">Negative</option>
                        <option value="0-10">0-10%</option>
                        <option value="10-20">10-20%</option>
                        <option value="20-30">20-30%</option>
                        <option value="30-40">30-40%</option>
                        <option value="40-50">40-50%</option>
                        <option value="50-60">50-60%</option>
                        <option value="50plus">50%+</option>
                    </select>
                    <select id="nroi-filter" class="form-select form-select-sm" title="Filter by NROI% band">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>
                    <select id="npft-filter" class="form-select form-select-sm" title="Filter by NPFT% band">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>
                    <select id="cvr-filter" class="form-select form-select-sm">
                        <option value="all">All CVR%</option>
                        <option value="0-0">0%</option>
                        <option value="0-3">0-3%</option>
                        <option value="3-7">3-7%</option>
                        <option value="7-13">7-13%</option>
                        <option value="13plus">13%+</option>
                    </select>
                    <select id="bb-issue-filter" class="form-select form-select-sm" style="color: red; font-weight: bold;">
                        <option value="all">All Prices</option>
                        <option value="bb-issue" style="color: red; font-weight: bold;">BB Issue</option>
                    </select>
                    <select id="rl-nrl-filter" class="form-select form-select-sm">
                        <option value="all">All RL/NRL</option>
                        <option value="RL" selected style="color: #28a745; font-weight: bold;">RL</option>
                        <option value="NRL" style="color: #dc3545; font-weight: bold;">NRL</option>
                    </select>
                    <div class="dropdown manual-dropdown-container">
                        <button class="btn btn-light dropdown-toggle" type="button" id="dilFilterDropdown">
                            <span class="status-circle default"></span> DIL%
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="dilFilterDropdown">
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="all">
                                    <span class="status-circle default"></span> All DIL</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="red">
                                    <span class="status-circle red"></span> Red (&lt;25%)</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="green">
                                    <span class="status-circle green"></span> Green (25-50%)</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="pink">
                                    <span class="status-circle pink"></span> Pink (50%+)</a></li>
                        </ul>
                    </div>
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="Columns" aria-label="Columns">
                            <i class="fa fa-columns"></i>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu"
                            style="max-height: 400px; overflow-y: auto;">
                        </ul>
                    </div>
                    <button type="button" class="btn btn-sm btn-success" id="export-btn" title="Export CSV" aria-label="Export CSV">
                        <i class="fa fa-download"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-success" id="sync-api-price-btn" title="Fetch listed prices from Walmart API into W Prc">
                        <i class="fa fa-sync"></i> Sync API Price
                    </button>
                    <button type="button" class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#uploadListingModal">
                        <i class="fa fa-eye"></i> Upload Listing
                    </button>
                    <button type="button" class="btn btn-sm btn-primary" id="sync-api-orders-btn" title="Fetch orders from Walmart API into W L30">
                        <i class="fa fa-shopping-cart"></i> Sync Orders
                    </button>
                    <button type="button" class="btn btn-sm btn-secondary" id="toggle-ads-columns-btn">
                        <i class="fa fa-ad"></i> Show Ads Columns
                    </button>
                    <div class="btn-group">
                        <button type="button" id="walmart-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode"><i class="fas fa-percent"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end" id="walmart-price-pct-dropdown">
                            <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                        </ul>
                    </div>
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'walmart_sheet', 'amzRuleMode' => 'dec'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'walmart_sheet', 'amzRuleMode' => 'inc'])
                    <div id="summary-stats">
                    <div class="d-flex flex-wrap gap-2">
                        <!-- Top Metrics -->
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales & Orders">
                                <span class="badge bg-primary fs-6 p-2" id="total-sales-amt-badge" style="color: black; font-weight: bold;">SALES AMT: $0.00</span>
                                <span class="badge bg-success fs-6 p-2" id="total-quantity-badge" style="color: black; font-weight: bold;">Quantity: 0</span>
                                <span class="badge bg-info fs-6 p-2" id="total-orders-badge" style="color: black; font-weight: bold;">Orders: 0</span>
                                <span class="badge bg-secondary fs-6 p-2" id="total-walmart-l30-badge" style="color: black; font-weight: bold;">Walmart L30: $0</span>
                                <!-- Clickable Filter Badges (Dark style like eBay) -->
                                <span class="badge bg-danger fs-6 p-2" id="zero-sold-count-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter: W L30 = 0 (Walmart Last 30 Days Quantity = 0, INV>0)">W 0 Sold: 0</span>
                                <span class="badge fs-6 p-2" id="more-than-zero-sold-badge" style="background-color: #28a745; color: white; font-weight: bold; cursor: pointer;" title="Click to filter: W L30 > 0 (Walmart Last 30 Days Quantity > 0, INV>0)">W &gt;0 Sold: 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Costs & Profit">
                                <span class="badge bg-success fs-6 p-2" id="total-pft-amt-badge" style="color: black; font-weight: bold;">PFT AMT: $0.00</span>
                                <span class="badge bg-info fs-6 p-2" id="avg-gpft-badge" style="color: black; font-weight: bold;">AVG GPFT: 0%</span>
                                <span class="badge bg-info fs-6 p-2" id="avg-pft-badge" style="color: black; font-weight: bold;">AVG PFT: 0%</span>
                                <!-- Financial Metrics -->
                                <span class="badge bg-warning fs-6 p-2" id="total-spend-badge" style="color: black; font-weight: bold;">SPEND L30: $0.00</span>
                                <span class="badge bg-info fs-6 p-2" id="total-cogs-badge" style="color: black; font-weight: bold;">COGS AMT: $0.00</span>
                                <span class="badge bg-secondary fs-6 p-2" id="roi-percent-badge" style="color: black; font-weight: bold;">ROI %: 0%</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing">
                                <span class="badge bg-warning fs-6 p-2" id="avg-price-badge" style="color: black; font-weight: bold;">Avg Price: $0.00</span>
                                <span class="badge bg-danger fs-6 p-2" id="avg-cvr-badge" style="color: black; font-weight: bold;">Avg CVR: 0.0%</span>
                                <span class="badge bg-info fs-6 p-2" id="total-views-badge" style="color: black; font-weight: bold;">Views: 0</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'walmart'])
                                <!-- Walmart Metrics -->
                                <span class="badge bg-primary fs-6 p-2" id="total-products-badge" style="color: black; font-weight: bold;">Products: 0</span>
                                <span class="badge bg-danger fs-6 p-2" id="missing-count-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter: Missing items (INV>0)">Missing: 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Price & LMP Alerts">
                                @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'walmart-price-gt-lmp-badge', 'pglChannelKey' => 'walmart', 'pglPriceField' => 'api_price'])
                                @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'walmart-price-lt80-lmp-badge', 'pltChannelKey' => 'walmart', 'pltPriceField' => 'api_price'])
                                <span class="badge bg-danger fs-6 p-2" id="missing-ads-count-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter: Missing Ads (INV>0, no campaign spend)">Missing Ads: 0</span>
                                <span class="badge bg-danger fs-6 p-2" id="lt-amz-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter: API Price < Amz (INV>0)">&lt; AMZ: 0</span>
                                <span class="badge fs-6 p-2" id="gt-amz-badge" style="background-color: #28a745; color: white; font-weight: bold; cursor: pointer;" title="Click to filter: API Price > Amz (INV>0)">&gt; AMZ: 0</span>
                                <span class="badge bg-danger fs-6 p-2" id="bb-issue-count-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter: BB Issue items (API<A)">BB Issue: 0</span>
                                <x-analytics-push-price />
                            </x-analytics-card>
                        </div>
                    </div>
                    </div>
                    <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="SKU" title="Search by SKU">
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="discount-input-container" class="p-2 bg-light border-bottom" style="display: none;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span id="selected-skus-count" class="badge bg-primary">0 SKUs selected</span>
                        <span id="discount-input-label" class="text-muted small d-none">Same Price ($):</span>
                        <span id="discount-type-select-wrap">
                        <select id="discount-type-select" class="form-select form-select-sm" style="width: 120px;">
                            <option value="percentage">Percentage</option>
                            <option value="dollar">Dollar</option>
                        </select>
                        </span>
                        <input type="number" id="discount-percentage-input" class="form-control form-control-sm" 
                               placeholder="Enter %" style="width: 150px;" step="0.01" min="0">
                        <button id="apply-discount-btn" class="btn btn-sm btn-warning">
                            <i class="fas fa-check"></i> Apply
                        </button>
                        <button id="sugg-amz-prc-btn" class="btn btn-sm btn-info">
                            <i class="fas fa-copy"></i> Sugg Amz Prc
                        </button>
                        <button id="clear-sprice-btn" class="btn btn-sm btn-danger">
                            <i class="fas fa-eraser"></i> Clear S PRC
                        </button>
                    </div>
                </div>
                <div id="walmart-table-wrapper" style="height: calc(100vh - 150px); display: flex; flex-direction: column;">
                    <div id="walmart-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Upload Listing Modal -->
    <div class="modal fade" id="uploadListingModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title"><i class="fa fa-eye me-2"></i>Upload Listing Data</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="uploadListingForm" action="{{ route('walmart-sheet-upload-listing-views') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label fw-bold"><i class="fa fa-file-excel text-success me-1"></i>Choose File</label>
                            <input type="file" class="form-control" name="listing_file" accept=".xlsx,.xls,.csv" required>
                        </div>
                        <div class="alert alert-warning">
                            <i class="fa fa-exclamation-triangle me-2"></i><strong>Warning:</strong> This will TRUNCATE (clear) the table before uploading!
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" form="uploadListingForm" class="btn btn-info"><i class="fa fa-upload me-1"></i>Upload</button>
                </div>
            </div>
        </div>
    </div>

    <!-- SKU Metrics Chart Modal -->
    <div class="modal fade" id="skuMetricsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fa fa-chart-line me-2"></i>Metrics Chart for <span id="modalSkuName" class="fw-bold"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3 d-flex justify-content-between align-items-center">
                        <div>
                            <label class="form-label fw-bold mb-0 me-2">Date Range:</label>
                            <select id="sku-chart-days-filter" class="form-select form-select-sm d-inline-block" style="width: auto;">
                                <option value="7" selected>Last 7 Days</option>
                                <option value="14">Last 14 Days</option>
                                <option value="30">Last 30 Days</option>
                                <option value="60">Last 60 Days</option>
                            </select>
                        </div>
                        <div class="text-muted">
                            <small><i class="fa fa-info-circle"></i> Hover over data points for detailed information</small>
                        </div>
                    </div>
                    <div id="chart-no-data-message" class="alert alert-warning" style="display: none;">
                        <i class="fa fa-exclamation-triangle me-2"></i>
                        <strong>No Data Available:</strong> No historical data available for this SKU. Data will appear after running the metrics collection command.
                    </div>
                    <div style="height: 500px; position: relative;">
                        <canvas id="skuMetricsChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Campaign Details Modal (ADS% info icon) -->
    <div class="modal fade" id="campaignModal" tabindex="-1" aria-labelledby="campaignModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="campaignModalLabel">Campaign Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="campaignModalBody">
                    <!-- Content loaded via JS -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Links Modal -->
    <div class="modal fade" id="walmartEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="walmartEditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="walmartSellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="walmartBuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="walmartSaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'walmart_sheet', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'walmart_sheet', 'amzRuleMode' => 'inc'])
@endsection

@section('script-bottom')
<script>
    const COLUMN_VIS_KEY = "walmart_column_visibility";
    let table = null;
    let decreaseModeActive = false;
    let increaseModeActive = false;
    let samePriceModeActive = false;
    let targetSnroiModeActive = false;
    let targetSgroiModeActive = false;
    let selectedSkus = new Set();
    window.AnalyticsPricePush?.setSelection(selectedSkus);
    window.AnalyticsPricePush?.bind({
        label: 'Walmart',
        live: () => @json(\App\Services\Support\ChannelPushSpriceRunner::livePushAllowed()),
        rows: selected => table ? (selected ? table.getData() : table.getData('active')) : [],
        sku: d => d.sku,
        inventory: d => d.INV,
        price: d => d.sprice,
        notify: (type, message) => showToast(message, type),
        async queue(items) {
            const prices = items.map(({ sku, price }) => ({ sku, price }));
            showToast(await AnalyticsPricePush.submit('/channel-push-sprice/walmart', prices), 'success');
        },
    });
    
    // Badge filter states
    let zeroSoldFilterActive = false;
    let moreThanZeroSoldFilterActive = false;
    let missingFilterActive = false;
    let missingAdsFilterActive = false;
    let gtAmzFilterActive = false;
    let ltAmzFilterActive = false;
    let bbIssueFilterActive = false;
    let priceGtLmpFilterActive = false;
    let priceLt80LmpFilterActive = false;
    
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

    // SKU-specific chart
    let skuMetricsChart = null;
    let currentSku = null;

    function initSkuMetricsChart() {
        const ctx = document.getElementById('skuMetricsChart').getContext('2d');
        
        // Register datalabels plugin
        Chart.register(ChartDataLabels);
        
        skuMetricsChart = new Chart(ctx, {
            type: 'line',
            plugins: [ChartDataLabels],
            data: {
                labels: [],
                datasets: [
                    {
                        label: 'Price (USD)',
                        data: [],
                        borderColor: '#FF0000',
                        backgroundColor: 'rgba(255, 0, 0, 0.2)',
                        borderWidth: 3,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#FF0000',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        yAxisID: 'y',
                        tension: 0.1, // Less smooth for better variation visibility
                        fill: false,
                        spanGaps: true,
                        datalabels: {
                            display: true, // Show all labels
                            align: function(context) {
                                // Alternate positions to avoid overlap
                                const index = context.dataIndex;
                                return index % 2 === 0 ? 'top' : 'bottom';
                            },
                            anchor: 'center',
                            offset: function(context) {
                                const index = context.dataIndex;
                                return index % 2 === 0 ? 10 : 10;
                            },
                            clamp: true,
                            color: '#FFFFFF',
                            backgroundColor: '#FF0000',
                            borderRadius: 3,
                            padding: { top: 1, bottom: 1, left: 3, right: 3 },
                            font: {
                                weight: 'bold',
                                size: 8
                            },
                            formatter: function(value) {
                                return value ? '$' + value.toFixed(2) : '';
                            }
                        }
                    },
                    {
                        label: 'Views',
                        data: [],
                        borderColor: '#0000FF',
                        backgroundColor: 'rgba(0, 0, 255, 0.2)',
                        borderWidth: 3,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#0000FF',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        yAxisID: 'y2', // Separate axis for Views
                        tension: 0.1,
                        fill: false,
                        spanGaps: true,
                        datalabels: {
                            display: true, // Show all labels
                            align: function(context) {
                                // Alternate opposite to Price - if Price is top, Views is left
                                const index = context.dataIndex;
                                return index % 2 === 0 ? 'left' : 'right';
                            },
                            anchor: 'center',
                            offset: function(context) {
                                const index = context.dataIndex;
                                return index % 2 === 0 ? 12 : 12;
                            },
                            clamp: true,
                            color: '#FFFFFF',
                            backgroundColor: '#0000FF',
                            borderRadius: 3,
                            padding: { top: 1, bottom: 1, left: 3, right: 3 },
                            font: {
                                weight: 'bold',
                                size: 8
                            },
                            formatter: function(value) {
                                return value ? value.toLocaleString() : '';
                            }
                        }
                    },
                    {
                        label: 'CVR%',
                        data: [],
                        borderColor: '#008000',
                        backgroundColor: 'rgba(0, 128, 0, 0.2)',
                        borderWidth: 3,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#008000',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        yAxisID: 'y1',
                        tension: 0.1,
                        fill: false,
                        spanGaps: true, // Connect points across gaps (missing data)
                        datalabels: {
                            display: true, // Show all labels
                            align: function(context) {
                                // Position based on index pattern - alternate top/bottom opposite to Price
                                const index = context.dataIndex;
                                const dataLength = context.dataset.data.length;
                                // Last point always goes right to avoid edge crowding
                                if (index === dataLength - 1) return 'left';
                                return index % 2 === 0 ? 'bottom' : 'top';
                            },
                            anchor: function(context) {
                                const index = context.dataIndex;
                                const dataLength = context.dataset.data.length;
                                if (index === dataLength - 1) return 'end';
                                return 'center';
                            },
                            offset: function(context) {
                                const index = context.dataIndex;
                                const dataLength = context.dataset.data.length;
                                if (index === dataLength - 1) return 15; // More offset for last point
                                return 10;
                            },
                            clamp: true,
                            color: '#FFFFFF',
                            backgroundColor: '#008000',
                            borderRadius: 3,
                            padding: { top: 1, bottom: 1, left: 3, right: 3 },
                            font: {
                                weight: 'bold',
                                size: 8
                            },
                            formatter: function(value) {
                                return value ? value.toFixed(1) + '%' : '';
                            }
                        }
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: {
                    padding: {
                        top: 35,
                        right: 40, // Extra padding to prevent label crowding at right edge
                        bottom: 35,
                        left: 20
                    }
                },
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            usePointStyle: true,
                            padding: 15,
                            font: {
                                size: 13,
                                weight: 'bold'
                            },
                            color: '#333'
                        }
                    },
                    title: {
                        display: true,
                        text: 'Walmart SKU Metrics',
                        font: {
                            size: 18,
                            weight: 'bold'
                        },
                        color: '#1a1a1a',
                        padding: {
                            top: 10,
                            bottom: 5
                        }
                    },
                    subtitle: {
                        display: true,
                        text: 'Price (Left Axis) | Views (Blue Line) | CVR% (Right Axis)',
                        font: {
                            size: 12,
                            style: 'italic'
                        },
                        color: '#666',
                        padding: {
                            bottom: 15
                        }
                    },
                    tooltip: {
                        enabled: true,
                        mode: 'index',
                        intersect: false,
                        backgroundColor: 'rgba(0, 0, 0, 0.8)',
                        titleColor: '#fff',
                        bodyColor: '#fff',
                        borderColor: '#ddd',
                        borderWidth: 1,
                        padding: 12,
                        displayColors: true,
                        callbacks: {
                            label: function(context) {
                                let label = context.dataset.label || '';
                                let value = context.parsed.y || 0;
                                
                                if (label.includes('Price')) {
                                    return label + ': $' + value.toFixed(2);
                                } else if (label.includes('Views')) {
                                    return label + ': ' + value.toLocaleString();
                                } else if (label.includes('CVR')) {
                                    return label + ': ' + value.toFixed(1) + '%';
                                } else if (label.includes('%')) {
                                    return label + ': ' + value.toFixed(2) + '%';
                                }
                                return label + ': ' + value;
                            }
                        }
                    },
                    datalabels: {
                        display: true,
                        clamp: true, // Keep all labels inside chart boundaries
                        clip: false // But don't clip them (hide), just reposition
                    }
                },
                scales: {
                    x: {
                        title: {
                            display: true,
                            text: 'Date',
                            font: {
                                size: 13,
                                weight: 'bold'
                            },
                            color: '#2c3e50'
                        },
                        ticks: {
                            font: {
                                size: 11,
                                weight: '600'
                            },
                            color: '#34495e'
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)',
                            lineWidth: 1
                        }
                    },
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        title: {
                            display: true,
                            text: 'Price (USD)',
                            font: {
                                size: 13,
                                weight: 'bold'
                            },
                            color: '#FF0000'
                        },
                        beginAtZero: false,
                        // Dynamic min/max set in loadSkuMetricsData for tight scale
                        ticks: {
                            font: {
                                size: 11,
                                weight: '600'
                            },
                            color: '#FF0000',
                            callback: function(value) {
                                return '$' + value.toFixed(2);
                            }
                        },
                        grid: {
                            color: 'rgba(255, 0, 0, 0.1)',
                            lineWidth: 1
                        }
                    },
                    y2: {
                        type: 'linear',
                        display: false, // Hide axis but use for Views scaling
                        position: 'left',
                        beginAtZero: false,
                        // Dynamic min/max set in loadSkuMetricsData for tight scale
                        grid: {
                            drawOnChartArea: false,
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'CVR Percent (%)',
                            font: {
                                size: 13,
                                weight: 'bold'
                            },
                            color: '#006400'
                        },
                        beginAtZero: false, // Don't start at zero to show variations better
                        // Dynamic min/max set in loadSkuMetricsData for tight scale
                        grid: {
                            drawOnChartArea: false,
                        },
                        ticks: {
                            font: {
                                size: 11,
                                weight: '600'
                            },
                            color: '#008000',
                            callback: function(value) {
                                return value.toFixed(1) + '%';
                            }
                        }
                    }
                }
            }
        });
    }

    function loadSkuMetricsData(sku, days = 7) {
        fetch(`/walmart-metrics-history?days=${days}&sku=${encodeURIComponent(sku)}`)
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                if (skuMetricsChart) {
                    if (!data || data.length === 0) {
                        console.warn('No data returned for SKU:', sku);
                        $('#chart-no-data-message').show();
                        skuMetricsChart.data.labels = [];
                        skuMetricsChart.data.datasets.forEach(dataset => {
                            dataset.data = [];
                        });
                        skuMetricsChart.options.plugins.title.text = 'Walmart SKU Metrics';
                        skuMetricsChart.update();
                        return;
                    }
                    
                    $('#chart-no-data-message').hide();
                    
                    skuMetricsChart.options.plugins.title.text = `Walmart Metrics (${days} Days)`;
                    
                    skuMetricsChart.data.labels = data.map(d => d.date_formatted || d.date || '');
                    
                    const priceData = data.map(d => d.price || null);
                    const viewsData = data.map(d => d.views || null);
                    // Convert 0 CVR to null to avoid dramatic drops in the chart
                    const cvrData = data.map(d => {
                        const cvr = d.cvr_percent;
                        return (cvr && cvr > 0) ? cvr : null;
                    });
                    
                    skuMetricsChart.data.datasets[0].data = priceData;
                    skuMetricsChart.data.datasets[1].data = viewsData;
                    skuMetricsChart.data.datasets[2].data = cvrData;
                    
                    // Dynamically calculate min/max for each axis separately (shows small changes clearly)
                    // Filter out null/0 values for proper scaling
                    const priceMin = Math.min(...priceData.filter(p => p != null && p > 0));
                    const priceMax = Math.max(...priceData.filter(p => p != null));
                    const viewsMin = Math.min(...viewsData.filter(v => v != null && v > 0));
                    const viewsMax = Math.max(...viewsData.filter(v => v != null));
                    const cvrMin = Math.min(...cvrData.filter(c => c != null && c > 0));
                    const cvrMax = Math.max(...cvrData.filter(c => c != null && c > 0));
                    
                    // Set tight ranges with minimal padding to show even 1-2 unit changes clearly
                    // For Y axis (Price only) - 3% padding
                    const yMin = priceMin * 0.97; // 3% below min
                    const yMax = priceMax * 1.03; // 3% above max
                    
                    // For Y2 axis (Views only) - 3% padding
                    const y2Min = viewsMin * 0.97; // 3% below min
                    const y2Max = viewsMax * 1.03; // 3% above max
                    
                    // For Y1 axis (CVR%) - 5% padding
                    const y1Min = cvrMin > 0 ? cvrMin * 0.95 : 0; // 5% below min
                    const y1Max = cvrMax * 1.05; // 5% above max
                    
                    // Update scale options dynamically for each axis
                    skuMetricsChart.options.scales.y.min = yMin;
                    skuMetricsChart.options.scales.y.max = yMax;
                    skuMetricsChart.options.scales.y2.min = y2Min;
                    skuMetricsChart.options.scales.y2.max = y2Max;
                    skuMetricsChart.options.scales.y1.min = y1Min;
                    skuMetricsChart.options.scales.y1.max = y1Max;
                    
                    skuMetricsChart.update('active');
                }
            })
            .catch(error => {
                console.error('Error loading SKU metrics data:', error);
                alert('Error loading metrics data. Please check console for details.');
            });
    }

    $(document).ready(function() {
        // ---- Edit Links (Buyer / Seller) ----
        let walmartEditLinksRow = null;
        window.openWalmartEditLinksModal = function(row) {
            walmartEditLinksRow = row;
            const d = row.getData();
            $('#walmartEditLinksSku').text(d.sku || '');
            $('#walmartSellerLinkInput').val(d.seller_link || '');
            $('#walmartBuyerLinkInput').val(d.buyer_link || '');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('walmartEditLinksModal')).show();
        };

        $('#walmartSaveLinksBtn').on('click', function() {
            if (!walmartEditLinksRow) return;
            const sku = walmartEditLinksRow.getData().sku;
            const sellerLink = $('#walmartSellerLinkInput').val().trim();
            const buyerLink = $('#walmartBuyerLinkInput').val().trim();
            const $btn = $(this);
            $btn.prop('disabled', true).text('Saving...');
            $.ajax({
                url: '/walmart-sheet-save-links',
                method: 'POST',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    sku: sku,
                    seller_link: sellerLink,
                    buyer_link: buyerLink
                },
                success: function(res) {
                    if (res && res.success) {
                        walmartEditLinksRow.update({
                            seller_link: res.seller_link || '',
                            buyer_link: res.buyer_link || ''
                        }).then(function() {
                            walmartEditLinksRow.reformat();
                        }).catch(function() {
                            walmartEditLinksRow.reformat();
                        });
                        showToast('Links saved successfully', 'success');
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('walmartEditLinksModal')).hide();
                    } else {
                        showToast((res && res.message) || 'Failed to save links', 'error');
                    }
                },
                error: function(xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save links';
                    showToast(msg, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).text('Save');
                }
            });
        });

        // Initialize SKU-specific chart
        initSkuMetricsChart();

        // SKU chart days filter
        $('#sku-chart-days-filter').on('change', function() {
            const days = $(this).val();
            if (currentSku) {
                if (skuMetricsChart) {
                    skuMetricsChart.options.plugins.title.text = `Walmart Metrics (${days} Days)`;
                    skuMetricsChart.update();
                }
                loadSkuMetricsData(currentSku, days);
            }
        });

        // Event delegation for eye button clicks
        $(document).on('click', '.view-sku-chart', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const sku = $(this).data('sku');
            currentSku = sku;
            $('#modalSkuName').text(sku);
            $('#sku-chart-days-filter').val('7');
            $('#chart-no-data-message').hide();
            loadSkuMetricsData(sku, 7);
            $('#skuMetricsModal').modal('show');
        });

        function walmartAnyPriceModeActive() {
            return decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive;
        }
        function walmartTargetModeActive() {
            return targetSnroiModeActive || targetSgroiModeActive;
        }
        // Prc Mode button look (Amazon style)
        function walmartPrcModeBtnUi() {
            const $b = $('#walmart-price-mode-btn');
            $b.removeClass('btn-primary btn-warning btn-success btn-info btn-secondary btn-danger btn-outline-primary btn-outline-secondary btn-outline-danger');
            if (decreaseModeActive) {
                $b.addClass('btn-warning').html('<i class="fas fa-minus-circle"></i> Decrease');
            } else if (increaseModeActive) {
                $b.addClass('btn-success').html('<i class="fas fa-plus-circle"></i> Increase');
            } else if (samePriceModeActive) {
                $b.addClass('btn-info').html('<i class="fas fa-equals"></i> Same Price');
            } else if (targetSnroiModeActive) {
                $b.addClass('btn-info').html('<i class="fas fa-bullseye"></i> Target SNROI%');
            } else if (targetSgroiModeActive) {
                $b.addClass('btn-info').html('<i class="fas fa-bullseye"></i> Target SGROI%');
            } else {
                $b.addClass('btn-primary').html('<i class="fas fa-percent"></i>');
            }
        }
        // Swap the discount-input panel between %/$, Same Price and Target modes.
        function syncDiscountInputUi() {
            const $input = $('#discount-percentage-input');
            if (targetSnroiModeActive || targetSgroiModeActive) {
                $('#discount-type-select-wrap').hide();
                $('#discount-input-label').removeClass('d-none').text(targetSnroiModeActive ? 'Target SNROI (%):' : 'Target SGROI (%):');
                $input.attr('placeholder', 'e.g. 25 (can be negative)').attr('step', '0.01').removeAttr('min').removeAttr('max');
                $('#apply-discount-btn').html('<i class="fas fa-check"></i> Apply Target');
            } else if (samePriceModeActive) {
                $('#discount-type-select-wrap').hide();
                $('#discount-input-label').removeClass('d-none').text('Same Price ($):');
                $input.attr('placeholder', 'Enter price (e.g. 19.99)').attr('step', '0.01').attr('min', '0');
                $('#apply-discount-btn').html('<i class="fas fa-check"></i> Apply Same Price');
            } else {
                $('#discount-type-select-wrap').show();
                $('#discount-input-label').addClass('d-none');
                const t = $('#discount-type-select').val();
                $input.attr('placeholder', t === 'percentage' ? 'Enter %' : 'Enter $').attr('step', '0.01').attr('min', '0');
                $('#apply-discount-btn').html('<i class="fas fa-check"></i> Apply');
            }
        }

        // Discount type dropdown change handler
        $('#discount-type-select').on('change', function() {
            if (samePriceModeActive || walmartTargetModeActive()) return;
            syncDiscountInputUi();
        });

        // Prc Mode dropdown (Decrease / Increase / Same Price / Target SNROI% / Target SGROI% / Cancel)
        $(document).on('click', '#walmart-price-pct-dropdown a[data-mode]', function(e) {
            e.preventDefault();
            const mode = $(this).data('mode');
            decreaseModeActive = (mode === 'decrease');
            increaseModeActive = (mode === 'increase');
            samePriceModeActive = (mode === 'same');
            targetSnroiModeActive = (mode === 'target_snroi');
            targetSgroiModeActive = (mode === 'target_sgroi');
            $('#discount-percentage-input').val('');

            const selectColumn = table.getColumn('_select');
            if (walmartAnyPriceModeActive()) {
                selectColumn.show();
            } else {
                selectColumn.hide();
                selectedSkus.clear();
                updateSelectedCount();
                updateSelectAllCheckbox();
            }
            walmartPrcModeBtnUi();
            syncDiscountInputUi();
        });

        $(document).on('change', '#select-all-checkbox', function() {
            const isChecked = $(this).prop('checked');
            const filteredData = table.getData('active');
            
            filteredData.forEach(row => {
                const sku = row['sku'];
                if (sku) {
                    if (isChecked) {
                        selectedSkus.add(sku);
                    } else {
                        selectedSkus.delete(sku);
                    }
                }
            });
            
            $('.sku-select-checkbox').each(function() {
                const sku = $(this).data('sku');
                $(this).prop('checked', selectedSkus.has(sku));
            });
            
            updateSelectedCount();
        });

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

        $('#apply-discount-btn').on('click', function() {
            applyDiscount();
        });

        $('#sugg-amz-prc-btn').on('click', function() {
            applySuggestAmazonPrice();
        });

        $('#clear-sprice-btn').on('click', function() {
            clearSpriceForSelected();
        });

        $('#sync-api-price-btn').on('click', function() {
            const $btn = $(this);
            if ($btn.prop('disabled')) return;

            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Syncing...');

            fetch('{{ route('walmart-sheet-sync-listed-prices') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({})
            })
            .then(response => response.json().then(data => ({ ok: response.ok, data })))
            .then(({ ok, data }) => {
                if (!ok || data.error) {
                    throw new Error(data.error || 'Sync failed');
                }
                showToast(data.success || 'Listed prices synced from Walmart API', 'success');
                if (table) {
                    table.setData('/walmart-sheet-upload-data-json');
                }
            })
            .catch(error => {
                console.error('Sync API price failed:', error);
                showToast(error.message || 'Failed to sync listed prices', 'error');
            })
            .finally(() => {
                $btn.prop('disabled', false).html('<i class="fa fa-sync"></i> Sync API Price');
            });
        });

        $('#sync-api-orders-btn').on('click', function() {
            const $btn = $(this);
            if ($btn.prop('disabled')) return;

            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Syncing...');

            fetch('{{ route('walmart-sheet-sync-orders') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ days: 60 })
            })
            .then(response => response.json().then(data => ({ ok: response.ok, data })))
            .then(({ ok, data }) => {
                if (!ok || data.error) {
                    throw new Error(data.error || 'Sync failed');
                }
                showToast(data.success || 'Orders synced from Walmart API', 'success');
                if (table) {
                    table.setData('/walmart-sheet-upload-data-json');
                }
            })
            .catch(error => {
                console.error('Sync API orders failed:', error);
                showToast(error.message || 'Failed to sync orders', 'error');
            })
            .finally(() => {
                $btn.prop('disabled', false).html('<i class="fa fa-shopping-cart"></i> Sync Orders');
            });
        });

        $('#discount-percentage-input').on('keypress', function(e) {
            if (e.which === 13) {
                applyDiscount();
            }
        });

        function updateSelectedCount() {
            window.AnalyticsPricePush?.setSelection(selectedSkus);
            const count = selectedSkus.size;
            $('#selected-skus-count').text(`${count} SKU${count !== 1 ? 's' : ''} selected`);
            $('#discount-input-container').toggle(count > 0);
        }

        function updateSelectAllCheckbox() {
            if (!table) return;
            
            const filteredData = table.getData('active');
            
            if (filteredData.length === 0) {
                $('#select-all-checkbox').prop('checked', false);
                return;
            }
            
            const filteredSkus = new Set(filteredData.map(row => row['sku']).filter(sku => sku));
            const allFilteredSelected = filteredSkus.size > 0 && 
                Array.from(filteredSkus).every(sku => selectedSkus.has(sku));
            
            $('#select-all-checkbox').prop('checked', allFilteredSelected);
        }

        // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only (/walmart-sheet-update-cell), never a push.
        const chRuleAdapter = {
            table: () => table,
            sku: d => d && d.sku,
            isParent: d => String((d && d.sku) || '').trim().toUpperCase().indexOf('PARENT') === 0,
            inv: d => parseFloat(d && d.INV) || 0,
            // same base the page's own Prc Mode Decrease / Increase Apply takes the % off (W Prc = API price)
            price: d => parseFloat(d && d.api_price) || 0,
            // DIL column = OV L30 / INV
            l30: d => parseFloat(d && d.L30) || 0,
            cvr: d => parseFloat(d && d.cvr_percent) || 0,
            npft: d => parseFloat(d && d.pft) || 0,
            nroi: d => parseFloat(d && d.roi) || 0,
            // sold L30 = W L30 (same number the W 0 Sold / W >0 Sold badges use)
            sold: d => parseFloat(d && d.total_qty) || 0,
            // no CVR trend (no prior-period CVR) on this page
            save: (sku, price, row) => fetch('/walmart-sheet-update-cell', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ sku: sku, field: 'sprice', value: Number(price) })
            }).then(r => r.json().catch(() => ({})).then(j => {
                if (!r.ok || !j || !j.success) throw new Error((j && (j.error || j.message)) || ('HTTP ' + r.status));
                return j;
            })),
            applySaved: (row, sku, price, response) => {
                row.update({ sprice: Number(price) });
                try { row.reformat(); } catch (e) { /* ignore */ }
            },
            // page showToast(message, type): success | error | anything else = info
            toast: (type, message) => showToast(message, type)
        };
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'walmart_sheet', 'amzRuleMode' => 'dec'])
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'walmart_sheet', 'amzRuleMode' => 'inc'])

        // Custom price rounding function to round to .99 endings
        function roundToRetailPrice(price) {
            if (price < 20.99) {
                return +price.toFixed(2);
            }
            // Round to the nearest dollar and subtract 0.01 to make it .99
            const roundedDollar = Math.ceil(price);
            return roundedDollar - 0.01;
        }

        function applyDiscount() {
            const discountValue = parseFloat($('#discount-percentage-input').val());
            const discountType = $('#discount-type-select').val();

            if (!walmartAnyPriceModeActive()) {
                showToast('Choose a Prc Mode first (Decrease, Increase, Same Price or Target)', 'error');
                return;
            }
            if (walmartTargetModeActive()) {
                if (!isFinite(discountValue)) {
                    showToast('Please enter a valid target % (can be negative)', 'error');
                    return;
                }
                if (selectedSkus.size === 0) {
                    showToast('Please select at least one SKU', 'error');
                    return;
                }
                applyTargetPrice(discountValue, targetSnroiModeActive ? 'snroi' : 'sgroi');
                return;
            }
            if (isNaN(discountValue) || discountValue <= 0) {
                showToast(samePriceModeActive ? 'Please enter a price (e.g. 19.99)' : 'Please enter a valid discount value', 'error');
                return;
            }
            if (selectedSkus.size === 0) {
                showToast('Please select at least one SKU', 'error');
                return;
            }

            let updatedCount = 0;

            // Loop through selected SKUs using the same approach as applySuggestAmazonPrice
            selectedSkus.forEach(sku => {
                // Find the row using Tabulator's searchRows method
                const rows = table.searchRows("sku", "=", sku);

                if (rows.length > 0) {
                    const row = rows[0]; // Get the first matching row
                    const rowData = row.getData();
                    // Use API Price for increase/decrease mode (from Walmart API)
                    const currentPrice = parseFloat(rowData['api_price']) || 0;

                    // Same Price applies even when API Price is empty;
                    // Decrease / Increase modes still need a positive API Price to compute.
                    if (samePriceModeActive || currentPrice > 0) {
                        let newSPrice;

                        if (samePriceModeActive) {
                            newSPrice = Math.max(0.99, discountValue);
                        } else if (discountType === 'percentage') {
                            if (increaseModeActive) {
                                newSPrice = currentPrice * (1 + discountValue / 100);
                            } else {
                                newSPrice = currentPrice * (1 - discountValue / 100);
                            }
                        } else {
                            if (increaseModeActive) {
                                newSPrice = currentPrice + discountValue;
                            } else {
                                newSPrice = currentPrice - discountValue;
                            }
                        }

                        // Apply retail price rounding (round to .99 endings)
                        newSPrice = roundToRetailPrice(newSPrice);

                        // Ensure minimum price
                        newSPrice = Math.max(0.99, newSPrice);

                        // Update editable S PRC only (W Prc stays from API)
                        row.update({
                            sprice: newSPrice
                        });

                        updatedCount++;
                    }
                }
            });

            const action = samePriceModeActive ? 'Same Price' : (increaseModeActive ? 'Increase' : 'Discount');
            const suffix = samePriceModeActive ? '' : ' based on API Price';
            showToast(`${action} applied to ${updatedCount} SKU(s)${suffix}`, 'success');
            $('#discount-percentage-input').val('');
        }

        // Target SNROI% / SGROI%: exact S PRC (2 decimals, no .99 rounding), inverted from the SROI% / SNROI% columns.
        //   SROI%  = (S*0.80 - LP - Ship) / LP * 100        => S = (LP*(1+T/100) + Ship) / 0.80
        //   SNROI% = SROI% - ADS%                           => S = (LP*(1+(T+ADS)/100) + Ship) / 0.80
        function applyTargetPrice(target, kind) {
            const margin = 0.80;
            let updatedCount = 0;
            let skippedCount = 0;
            let failedCount = 0;
            const pending = [];

            selectedSkus.forEach(sku => {
                const rows = table.searchRows("sku", "=", sku);
                if (rows.length === 0) { skippedCount++; return; }
                const row = rows[0];
                const rowData = row.getData();
                const lp = parseFloat(rowData['lp']) || 0;
                const ship = parseFloat(rowData['ship']) || 0;
                const adsPercent = kind === 'snroi' ? (parseFloat(rowData['ads_percent']) || 0) : 0;
                if (lp <= 0) { skippedCount++; return; }
                const newSPrice = parseFloat(((lp * (1 + (target + adsPercent) / 100) + ship) / margin).toFixed(2));
                if (!isFinite(newSPrice) || newSPrice <= 0) { skippedCount++; return; }
                pending.push({ sku, row, newSPrice });
            });

            if (pending.length === 0) {
                showToast(`No SKUs updated (${skippedCount} skipped: missing LP or invalid price)`, 'warning');
                return;
            }

            let done = 0;
            const finish = () => {
                done++;
                if (done < pending.length) return;
                let msg = `Target ${kind === 'snroi' ? 'SNROI%' : 'SGROI%'} applied to ${updatedCount} SKU(s)`;
                if (skippedCount > 0) msg += `, ${skippedCount} skipped (LP <= 0 / invalid)`;
                if (failedCount > 0) msg += `, ${failedCount} failed to save`;
                showToast(msg, updatedCount > 0 && failedCount === 0 ? 'success' : 'warning');
                $('#discount-percentage-input').val('');
            };

            pending.forEach(item => {
                fetch('/walmart-sheet-update-cell', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify({ sku: item.sku, field: 'sprice', value: item.newSPrice })
                })
                .then(response => response.json())
                .then(result => {
                    if (result.success) {
                        item.row.update({ sprice: item.newSPrice });
                        item.row.reformat();
                        updatedCount++;
                    } else {
                        failedCount++;
                    }
                })
                .catch(() => { failedCount++; })
                .finally(finish);
            });
        }

        function applySuggestAmazonPrice() {
            if (selectedSkus.size === 0) {
                showToast('Please select SKUs first', 'error');
                return;
            }

            let updatedCount = 0;
            let noAmazonPriceCount = 0;
            const updates = []; // Store updates for backend saving

            // Loop through selected SKUs
            selectedSkus.forEach(sku => {
                // Find the row using Tabulator's searchRows method
                const rows = table.searchRows("sku", "=", sku);
                
                if (rows.length > 0) {
                    const row = rows[0]; // Get the first matching row
                    const rowData = row.getData();
                    const amazonPrice = parseFloat(rowData['a_price']);
                    
                    if (amazonPrice && amazonPrice > 0) {
                        // Update the row using the row object's update method
                        row.update({
                            sprice: amazonPrice
                        });
                        
                        // Store update for backend saving
                        updates.push({
                            sku: sku,
                            amazon_price: amazonPrice
                        });
                        
                        updatedCount++;
                    } else {
                        noAmazonPriceCount++;
                    }
                } else {
                    noAmazonPriceCount++;
                }
            });
            
            // Save to backend if there are updates
            if (updates.length > 0) {
                saveAmazonPriceUpdates(updates);
            }
            
            let message = `Amz price applied to ${updatedCount} SKU(s)`;
            if (noAmazonPriceCount > 0) {
                message += ` (${noAmazonPriceCount} SKU(s) had no Amz price or not found)`;
            }
            
            showToast(message, updatedCount > 0 ? 'success' : 'warning');
        }

        function saveAmazonPriceUpdates(updates) {
            $.ajax({
                url: '/walmart-sheet-save-amazon-prices',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: {
                    updates: updates
                },
                success: function(response) {
                    if (response.success) {
                        showToast(`Price updates saved (expires in 12 hours): ${response.updated} record(s)`, 'success');
                        if (response.errors && response.errors.length > 0) {
                            console.warn('Some updates had errors:', response.errors);
                        }
                    }
                },
                error: function(xhr) {
                    console.error('Error saving price updates:', xhr);
                    let errorMessage = 'Error saving price updates';
                    if (xhr.responseJSON && xhr.responseJSON.error) {
                        errorMessage += ': ' + xhr.responseJSON.error;
                    }
                    showToast(errorMessage, 'error');
                }
            });
        }

        function clearSpriceForSelected() {
            if (selectedSkus.size === 0) {
                showToast('Please select SKUs first', 'error');
                return;
            }

            // Confirm before clearing
            if (!confirm(`Clear S PRC for ${selectedSkus.size} selected SKU(s)?\n\nThis will clear:\n- S PRC (Saved Price)\n- SROI% (Saved ROI)\n- SPFT% (Saved PFT)\n- SGPRFT% (Saved GPFT)\n\nAll values will be set to 0.`)) {
                return;
            }

            let clearedCount = 0;
            let failedCount = 0;

            // Loop through selected SKUs
            selectedSkus.forEach(sku => {
                const rows = table.searchRows("sku", "=", sku);
                
                if (rows.length > 0) {
                    const row = rows[0];
                    const rowData = row.getData();
                    const apiPrice = parseFloat(rowData['api_price']) || 0;
                    
                    // Clear sprice and all related calculated fields (SROI, SPFT, SGPRFT)
                    row.update({
                        sprice: 0,  // Clear saved price
                        sroi_percent: 0,  // Clear SROI%
                        spft_percent: 0,  // Clear SPFT%
                        sgprft_percent: 0  // Clear SGPRFT%
                    });
                    
                    // Save to backend
                    fetch('/walmart-sheet-update-cell', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: JSON.stringify({
                            sku: sku,
                            field: 'sprice',
                            value: 0  // Clear to 0
                        })
                    })
                    .then(response => response.json())
                    .then(result => {
                        if (result.success) {
                            clearedCount++;
                        } else {
                            failedCount++;
                            console.error('Failed to clear sprice for ' + sku);
                        }
                        
                        // Show final toast after all requests complete
                        if (clearedCount + failedCount === selectedSkus.size) {
                            if (clearedCount > 0) {
                                showToast(`S PRC, SROI%, SPFT%, SGPRFT% cleared for ${clearedCount} SKU(s)`, 'success');
                            }
                            if (failedCount > 0) {
                                showToast(`Failed to clear ${failedCount} SKU(s)`, 'error');
                            }
                        }
                    })
                    .catch(error => {
                        failedCount++;
                        console.error('Error clearing sprice:', error);
                    });
                    
                } else {
                    failedCount++;
                }
            });
            
            // Clear selection after clearing
            setTimeout(() => {
                selectedSkus.clear();
                updateSelectedCount();
                updateSelectAllCheckbox();
            }, 500);
        }

        function updateSummary() {
            if (!table) {
                return;
            }
            const data = table.getData("all");
            
            let totalProducts = data.length;
            let totalOrders = 0;
            let totalQuantity = 0;
            let totalSpendL30 = 0;
            let totalTcos = 0;
            let totalGpftAmt = 0; // Gross Profit Total (before ads)
            let totalPftAmt = 0; // Net Profit Total (after ads)
            let totalSalesAmt = 0;
            let totalCogsAmt = 0;
            let totalWalmartL30 = 0;
            let zeroSoldCount = 0;
            let totalWeightedPrice = 0;
            let totalQty = 0;
            let totalViews = 0;
            let totalDilPercent = 0;
            let dilCount = 0;
            let bbIssueCount = 0; // Count of items where API Price < A Price
            let missingCount = 0; // Count of items missing in Walmart
            let missingAdsCount = 0; // Count of items with missing ads (INV>0, no campaign spend)
            let moreThanZeroSoldCount = 0; // Count of items with sales > 0
            let gtAmzCount = 0; // Count of items where API Price > Amz Price
            let ltAmzCount = 0; // Count of items where API Price < Amz Price
            
            data.forEach(row => {
                const qty = parseInt(row['total_qty']) || 0;
                const price = parseFloat(row['price']) || 0;
                const lp = parseFloat(row['lp']) || 0;
                const ship = parseFloat(row['ship']) || 0;
                const adSpend = parseFloat(row['spend']) || 0;
                const adsPercent = parseFloat(row['ads_percent']) || 0;
                
                totalQuantity += qty;
                totalOrders += parseInt(row['total_orders']) || 0;
                
                // Weighted price calculation
                totalWeightedPrice += price * qty;
                totalQty += qty;
                
                // Sales amount = Use actual total_revenue from orders (actual item_cost sum)
                // This is the real sales data from Walmart orders, not calculated
                const salesAmt = parseFloat(row['total_revenue']) || 0;
                totalSalesAmt += salesAmt;
                
                // GPFT Amount from data (pre-calculated gross profit)
                totalGpftAmt += parseFloat(row['gpft_amount']) || 0;
                
                // PFT Amount from data (pre-calculated net profit after ads)
                totalPftAmt += parseFloat(row['pft_amount']) || 0;
                
                // COGS = LP × Qty (not including ship for ROI calc)
                const cogs = lp * qty;
                totalCogsAmt += cogs;
                
                // Views
                totalViews += parseInt(row['page_views']) || 0;
                
                // Dil calculation
                const INV = parseFloat(row['INV']) || 0;
                const L30 = parseFloat(row['L30']) || 0;
                if (INV > 0) {
                    const dil = (L30 / INV) * 100;
                    totalDilPercent += dil;
                    dilCount++;
                }
                
                // Walmart L30 (total sales value from actual orders)
                totalWalmartL30 += salesAmt;
                
                // Count if API Price < A Price (BB Issue) and price comparisons
                const apiPrice = parseFloat(row['api_price']) || 0;
                const aPrice = parseFloat(row['a_price']) || 0;
                
                if (apiPrice > 0 && aPrice > 0) {
                    // BB Issue: API Price < A Price
                    if (apiPrice < aPrice) {
                        bbIssueCount++;
                    }
                    
                    // Price comparison with Amazon
                    if (apiPrice > aPrice) {
                        gtAmzCount++;
                    } else if (apiPrice < aPrice) {
                        ltAmzCount++;
                    }
                }
                
                // Count missing items
                if (row['missing'] === 'M') {
                    missingCount++;
                }
                
                // Count missing ads (INV > 0 and no campaign spend)
                if (INV > 0) {
                    const spend = parseFloat(row['spend']) || 0;
                    if (spend === 0) {
                        missingAdsCount++;
                    }
                }
                
                // Count SKUs with 0 sold and more than 0 sold (Walmart L30 only, INV > 0)
                // qty = total_qty from walmart_daily_data (period = L30)
                if (INV > 0) { // Only count items with inventory
                    if (qty === 0) {
                        zeroSoldCount++;
                    } else if (qty > 0) {
                        moreThanZeroSoldCount++;
                    }
                }
                
            });
            
            // ===== MATCH AMAZON SUMMARY CALCULATIONS =====
            
            // Calculate averages
            const avgPrice = totalQty > 0 ? totalWeightedPrice / totalQty : 0;
            
            // AVG GPFT% = (Total GPFT Amount / Total Sales) × 100
            // This is Gross Profit % BEFORE ads
            const avgGpft = totalSalesAmt > 0 ? ((totalGpftAmt / totalSalesAmt) * 100) : 0;
            
            // TACOS% = (Total Ad Spend / Total Sales) × 100
            const tacosPercent = totalSalesAmt > 0 ? ((totalSpendL30 / totalSalesAmt) * 100) : 0;
            
            // AVG PFT% = GPFT% - TACOS%
            // This is Net Profit % AFTER ads
            const avgPft = avgGpft - tacosPercent;
            
            // ROI% = (Total PFT Amount / Total COGS) × 100
            // This is Net ROI AFTER ads
            const roiPercent = totalCogsAmt > 0 ? ((totalPftAmt / totalCogsAmt) * 100) : 0;
            
            // GROI% = (Total GPFT Amount / Total COGS) × 100
            // This is Gross ROI BEFORE ads
            const groiPercent = totalCogsAmt > 0 ? ((totalGpftAmt / totalCogsAmt) * 100) : 0;
            
            // CVR = (Total Qty / Total Views) × 100
            const avgCvr = totalViews > 0 ? (totalQty / totalViews * 100) : 0;
            
            // AVG DIL %
            const avgDilPercent = dilCount > 0 ? (totalDilPercent / dilCount) : 0;
            
            // Update badges (same order as Amazon)
            $('#total-pft-amt-badge').text('PFT AMT: $' + Math.round(totalPftAmt).toLocaleString());
            $('#total-sales-amt-badge').text('SALES AMT: $' + Math.round(totalSalesAmt).toLocaleString());
            $('#avg-gpft-badge').text('AVG GPFT: ' + avgGpft.toFixed(1) + '%');
            $('#avg-pft-badge').text('AVG PFT: ' + avgPft.toFixed(1) + '%');
            $('#avg-price-badge').text('Avg Price: $' + avgPrice.toFixed(2));
            $('#avg-cvr-badge').text('Avg CVR: ' + avgCvr.toFixed(1) + '%');
            $('#total-views-badge').text('Views: ' + totalViews.toLocaleString());
            $('#cvr-badge').text('CVR: ' + avgCvr.toFixed(2) + '%');
            
            // Walmart specific badges
            $('#total-products-badge').text('Products: ' + totalProducts.toLocaleString());
            $('#total-quantity-badge').text('Quantity: ' + totalQuantity.toLocaleString());
            
            // 0 Sold badge (Red when count > 0) - Walmart L30 only
            const zeroSoldBadge = $('#zero-sold-count-badge');
            zeroSoldBadge.text('W 0 Sold: ' + zeroSoldCount.toLocaleString());
            if (zeroSoldCount === 0) {
                zeroSoldBadge.removeClass('bg-danger').addClass('bg-success');
            } else {
                zeroSoldBadge.removeClass('bg-success').addClass('bg-danger');
            }
            
            // More than 0 Sold badge (always green) - Walmart L30 only
            $('#more-than-zero-sold-badge').text('W >0 Sold: ' + moreThanZeroSoldCount.toLocaleString());
            
            // Update Missing badge with green color when count is 0
            const missingBadge = $('#missing-count-badge');
            missingBadge.text('Missing: ' + missingCount.toLocaleString());
            if (missingCount === 0) {
                missingBadge.removeClass('bg-danger').addClass('bg-success');
            } else {
                missingBadge.removeClass('bg-success').addClass('bg-danger');
            }
            if (window.PriceGtLmpBadge && table) {
                PriceGtLmpBadge.update('#walmart-price-gt-lmp-badge', table.getData(), 'walmart', 'api_price');
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.update('#walmart-price-lt80-lmp-badge', table.getData(), 'walmart', 'api_price');
                }
            }
            
            // Update Missing Ads badge with green color when count is 0
            const missingAdsBadge = $('#missing-ads-count-badge');
            missingAdsBadge.text('Missing Ads: ' + missingAdsCount.toLocaleString());
            if (missingAdsCount === 0) {
                missingAdsBadge.removeClass('bg-danger').addClass('bg-success');
            } else {
                missingAdsBadge.removeClass('bg-success').addClass('bg-danger');
            }
            
            // Update Amazon price comparison badges
            const gtAmzBadge = $('#gt-amz-badge');
            gtAmzBadge.text('> AMZ: ' + gtAmzCount.toLocaleString());
            if (gtAmzCount === 0) {
                gtAmzBadge.removeClass('bg-danger').addClass('bg-success');
            } else {
                gtAmzBadge.removeClass('bg-success').addClass('bg-danger');
            }
            
            const ltAmzBadge = $('#lt-amz-badge');
            ltAmzBadge.text('< AMZ: ' + ltAmzCount.toLocaleString());
            
            // Update BB Issue badge with green color when count is 0
            const bbIssueBadge = $('#bb-issue-count-badge');
            bbIssueBadge.text('BB Issue: ' + bbIssueCount.toLocaleString());
            if (bbIssueCount === 0) {
                bbIssueBadge.removeClass('bg-danger').addClass('bg-success');
            } else {
                bbIssueBadge.removeClass('bg-success').addClass('bg-danger');
            }
            
            // Financial metrics
            $('#total-tcos-badge').text('TCOS: Calculating...');
            $('#total-spend-badge').text('SPEND L30: Loading...');
            
            // Fetch campaign spend to calculate TACOS
            fetch('/walmart/running/ads/data')
                .then(response => response.json())
                .then(responseData => {
                    const campaignSpendTotal = responseData.data.reduce((sum, row) => sum + (parseFloat(row.SPEND_L30) || 0), 0);
                    $('#total-spend-badge').text('SPEND L30: $' + Math.round(campaignSpendTotal).toLocaleString());
                    
                    // Update TACOS% with actual order sales and campaign spend
                    // TACOS = (Campaign Spend / Actual Order Sales) * 100
                    const actualTacosPercent = totalSalesAmt > 0 ? ((campaignSpendTotal / totalSalesAmt) * 100) : 0;
                    $('#total-tcos-badge').text('TCOS: ' + Math.round(totalTcos));
                    
                    // Recalculate AVG PFT% with actual TACOS (matching Amazon logic)
                    const actualAvgPft = avgGpft - actualTacosPercent;
                    $('#avg-pft-badge').text('AVG PFT: ' + actualAvgPft.toFixed(1) + '%');
                })
                .catch(error => {
                    console.error('Error fetching campaign spend data:', error);
                    $('#total-spend-badge').text('SPEND L30: Error');
                    $('#total-tcos-badge').text('TCOS: ' + Math.round(totalTcos));
                });
            
            $('#total-cogs-badge').text('COGS AMT: $' + Math.round(totalCogsAmt).toLocaleString());
            $('#roi-percent-badge').text('ROI %: ' + roiPercent.toFixed(1) + '%');
            $('#total-orders-badge').text('Orders: ' + totalOrders.toLocaleString());
            $('#total-walmart-l30-badge').text('Walmart L30: $' + Math.round(totalWalmartL30).toLocaleString());
            $('#avg-dil-percent-badge').text('DIL %: ' + Math.round(avgDilPercent) + '%');
        
            if (window.AnalyticsDilBadge) {
                var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                    : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                    : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                    : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                AnalyticsDilBadge.paintFromRows(__dilRows);
            }
        }

        // Color functions (same as Temu)
        const getPftColor = (value) => (window.MetricPctColors ? MetricPctColors.legacyPftClass(value) : 'red');

        const getRoiColor = (value) => (window.MetricPctColors ? MetricPctColors.legacyRoiClass(value) : 'red');

        table = new Tabulator("#walmart-table", {
            ajaxURL: "/walmart-sheet-upload-data-json",
            ajaxSorting: false,
            layout: "fitDataStretch",
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200, true],
            paginationCounter: "rows",
            initialSort: [
                {column: "cvr_percent", dir: "asc"} // Sort by CVR lowest to highest on page load
            ],
            ajaxError: function(xhr, textStatus, errorThrown) {
                console.error('Table ajax error:', xhr.status, textStatus, errorThrown);
                console.error('Response:', xhr.responseText);
            },
            columns: [
                {
                    title: "SKU",
                    field: "sku",
                    headerFilter: "input",
                    frozen: true,
                    formatter: function(cell) {
                        const sku = cell.getValue();
                        if (!sku) return '';
                        
                        return `${sku} <button class="btn btn-sm ms-1 view-sku-chart" data-sku="${sku}" title="View Metrics Chart" style="border: none; background: none; color: #87CEEB; padding: 2px 6px;"><i class="fa fa-info-circle"></i></button>`;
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
                        const rowData = cell.getRow().getData();
                        const buyerLink = rowData.buyer_link || '';
                        const sellerLink = rowData.seller_link || '';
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
                        openWalmartEditLinksModal(cell.getRow());
                    }
                },
                {
                    title: "INV",
                    field: "INV",
                    hozAlign: "center",
                    sorter: "number"
                },
                {
                    title: "OV L30",
                    field: "L30",
                    hozAlign: "center",
                    sorter: "number"
                },
                {
                    title: "W INV",
                    field: "inventory_walmart",
                    hozAlign: "center",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value === 'Not Listed' || value === null || value === undefined || value === '') {
                            return '<span style="color: #dc3545; font-weight: bold;" title="Not Listed on Walmart">0</span>';
                        }
                        const numValue = parseInt(value);
                        if (numValue === 0) {
                            return '<span style="color: #ffc107; font-weight: bold;">0</span>';
                        }
                        return '<span style="color: #28a745; font-weight: bold;">' + numValue + '</span>';
                    },
                    sorter: function(a, b) {
                        // Custom sorter to handle 'Not Listed' and numeric values
                        if (a === 'Not Listed') a = 0;
                        if (b === 'Not Listed') b = 0;
                        return parseInt(a || 0) - parseInt(b || 0);
                    }
                },
                {
                    title: "Dil",
                    field: "dil_calculated", // Calculate DIL from OV L30/INV
                    hozAlign: "center",
                    sorter: function(a, b, aRow, bRow) {
                        const calcDIL = (row) => {
                            const inv = parseFloat(row['INV']) || 0;
                            const ovl30 = parseFloat(row['L30']) || 0;
                            return inv === 0 ? 0 : (ovl30 / inv) * 100;
                        };
                        return calcDIL(aRow.getData()) - calcDIL(bRow.getData());
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const inv = parseFloat(rowData['INV']) || 0;
                        const ovl30 = parseFloat(rowData['L30']) || 0;
                        
                        // DIL Formula: (OV L30 ÷ INV) × 100
                        // Shows sales velocity ratio compared to current inventory
                        const dil = inv === 0 ? 0 : (ovl30 / inv) * 100;
                        let color = '';
                        
                        // Red: <25% · Green: 25–50% · Pink: 50%+ 
                        // Green: 25-50% (Good - healthy velocity)
                        // Pink: 50%+ (Excellent - high velocity)
                        
                        if (dil < 25) color = '#dc3545'; // red
                        else if (dil >= 25 && dil < 50) color = '#28a745'; // green
                        else color = '#e83e8c'; // pink (50 and above)

                        return `<span style="color: ${color}; font-weight: 600;">${Math.round(dil)}%</span>`;
                    }
                },
                {
                    title: "W L30",
                    field: "total_qty",
                    hozAlign: "center",
                    sorter: "number",
                    sorterParams: {dir: "asc"}
                },
                {
                    title: "M",
                    field: "missing",
                    hozAlign: "center",
                    width: 50,
                    headerSort: true,
                    visible: true, // Visible by default
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value === 'M') {
                            return '<span style="color: #dc3545; font-weight: bold; font-size: 14px;" title="Missing in Walmart - Product exists in Product Master but not listed on Walmart">M</span>';
                        }
                        return '';
                    },
                    sorter: function(a, b) {
                        // M values come first
                        if (a === 'M' && b !== 'M') return -1;
                        if (a !== 'M' && b === 'M') return 1;
                        return 0;
                    }
                },
                {
                    title: "MISSING",
                    field: "hasCampaign",
                    hozAlign: "center",
                    width: 100,
                    visible: false, // Hidden by default, only show when ads columns are visible
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const inv = parseFloat(row.INV || 0);

                        // Don't show red dot for 0 INV items
                        if (inv === 0) {
                            return `<div style="display: flex; align-items: center; justify-content: center;">
                                <span class="status-dot green" title="0 INV - Not applicable"></span>
                            </div>`;
                        }

                        const hasCampaign = row.hasCampaign ?? (row.campaign_name?.trim() !== '');
                        
                        // Check if NRA is selected (red dot) - value should be "NRA"
                        const nraValue = row.nra;
                        const isNRA = nraValue && String(nraValue).trim().toUpperCase() === "NRA";
                        
                        // Determine dot color and title
                        let dotColor = 'red';
                        let title = 'Campaign Missing';
                        
                        if (!hasCampaign && isNRA) {
                            dotColor = 'yellow';
                            title = 'Campaign Missing - NRA Selected';
                        } else if (hasCampaign) {
                            dotColor = 'green';
                            title = 'Campaign Exists';
                        } else {
                            dotColor = 'red';
                            title = 'Campaign Missing';
                        }
                        
                        return `<div style="display: flex; align-items: center; justify-content: center;">
                            <span class="status-dot ${dotColor}" title="${title}"></span>
                        </div>`;
                    }
                },
                {
                    title: "RL/NRL",
                    field: "rl_nrl",
                    hozAlign: "center",
                    width: 100,
                    headerSort: false,
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const value = cell.getValue() || '';
                        const sku = rowData.sku || '';
                        
                        if (!sku) return '';
                        
                        let bgColor = '#6c757d'; // Default gray
                        let textColor = 'white';
                        
                        if (value === 'RL') {
                            bgColor = '#28a745'; // Green
                        } else if (value === 'NRL') {
                            bgColor = '#dc3545'; // Red
                        }
                        
                        return `<select class="rl-nrl-dropdown form-control form-control-sm" data-sku="${sku}" style="width: 90%; padding: 4px 8px; border-radius: 4px; font-weight: bold; text-align: center; color: ${textColor}; background-color: ${bgColor}; border: none; cursor: pointer;">
                            <option value="">Select</option>
                            <option value="RL" ${value === 'RL' ? 'selected' : ''} style="background-color: #28a745; color: white;">RL</option>
                            <option value="NRL" ${value === 'NRL' ? 'selected' : ''} style="background-color: #dc3545; color: white;">NRL</option>
                        </select>`;
                    },
                    cellClick: function(e, cell) {
                        // Prevent default cell click behavior
                        e.stopPropagation();
                    }
                },
                {
                    title: "CVR %",
                    field: "cvr_percent", // Pre-calculated in controller as (W L30 / Views) * 100
                    hozAlign: "center",
                    sorter: "number", // Use built-in number sorter
                    headerSortStartingDir: "asc", // First click sorts lowest to highest
                    accessor: function(value, data, type, params, column) {
                        // Ensure value is always numeric for sorting
                        // Remove any % symbols if present and parse as float
                        if (typeof value === 'string') {
                            return parseFloat(value.replace('%', '')) || 0;
                        }
                        return parseFloat(value) || 0;
                    },
                    accessorDownload: function(value, data, type, params, column) {
                        // For downloads, return numeric value
                        return parseFloat(value) || 0;
                    },
                    formatter: function(cell) {
                        // Get the numeric value (already cleaned by accessor)
                        const cvr = parseFloat(cell.getValue()) || 0;
                        
                        let color = '#000';
                        
                        if (cvr === 0) color = '#6c757d'; // gray for 0
                        else if (cvr <= 4) color = '#a00211'; // red
                        else if (cvr > 4 && cvr <= 7) color = '#ffc107'; // yellow
                        else if (cvr > 7 && cvr <= 13) color = '#28a745'; // green
                        else color = '#e83e8c'; // pink (>13)
                        
                        return `<span style="color: ${color}; font-weight: 600;">${cvr.toFixed(1)}%</span>`;
                    },
                    sorterParams: {
                        alignEmptyValues: "bottom", // Put empty/0 values at bottom when sorting desc
                    }
                },
                {
                    title: "Views",
                    field: "page_views",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseInt(cell.getValue()) || 0;
                        return value.toLocaleString();
                    }
                },
                @include('partials.analytics-sku-reviews-column', ['marketplace' => 'walmart'])
                 {
                    title: "A Price",
                    field: "a_price",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue());
                        if (value === null || value === 0 || isNaN(value)) {
                            return '<span style="color: #6c757d;">-</span>';
                        }
                        return `$${value.toFixed(2)}`;
                    }
                },
                {
                    title: "W Prc",
                    field: "api_price",
                    hozAlign: "center",
                    sorter: "number",
                    visible: true, // Visible by default
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (!value || parseFloat(value) === 0) return '-';
                        const rowData = cell.getRow().getData();
                        const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                        const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                        return `<span style="color: #0066cc; font-weight: 500;">$${parseFloat(value).toFixed(2)}</span>${lmpTri}${purpleTri}`;
                    },
                    tooltip: "Current price from Walmart API"
                },
                {
                    title: "BB PRC",
                    field: "buybox_price",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        const rowData = cell.getRow().getData();
                        const apiPrice = parseFloat(rowData['api_price']) || 0;
                        const buyboxPrice = parseFloat(value) || 0;
                        
                        if (!value || buyboxPrice === 0) return '-';
                        
                        // Green if we have buybox (buybox <= our price), Red if we don't
                        const haveBuybox = buyboxPrice > 0 && apiPrice > 0 && Math.abs(buyboxPrice - apiPrice) < 0.5;
                        const color = haveBuybox ? '#28a745' : '#ffa500';
                        
                        return `<span style="color: ${color}; font-weight: bold;">$${buyboxPrice.toFixed(2)}</span>`;
                    },
                    tooltip: "Buy Box price from Walmart API (Green = You have it)"
                },
                {
                    title: "GROI %",
                    field: "groi", // Show GROI% (Gross ROI % - BEFORE ads)
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        const colorClass = getRoiColor(value);
                        return `<span class="walmart-percent-value ${colorClass}">${Math.round(value)}%</span>`;
                    },
                    width: 100
                },
                {
                    title: "GPRFT %",
                    field: "gpft", // Show GPFT% (Gross Profit % - BEFORE ads)
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        const colorClass = getPftColor(value);
                        return `<span class="walmart-percent-value ${colorClass}">${Math.round(value)}%</span>`;
                    },
                    width: 100
                },
                {
                    title: "ADS%",
                    field: "ads_percent",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        const rowData = cell.getRow().getData();
                        const sku = rowData.sku || rowData.SKU || rowData["(Child) sku"] || '';
                        const iconHtml = sku ? ` <i class="fas fa-info-circle ads-info-icon" style="cursor: pointer; color: #6c757d; margin-left: 5px;" data-sku="${sku}" title="View Campaign Details"></i>` : '';
                        
                        let color = '#000';
                        if (value == 0 || value == 100) color = '#a00211';
                        else if (value > 0 && value <= 7) color = '#ff1493';
                        else if (value > 7 && value <= 14) color = '#28a745';
                        else if (value > 14 && value <= 21) color = '#ffc107';
                        else if (value > 21) color = '#a00211';
                        
                        return `<span style="color: ${color}; font-weight: 600;">${value.toFixed(1)}%</span>${iconHtml}`;
                    }
                },
                {
                    title: "NPFT %",
                    field: "pft", // Show PFT% (Net Profit % - AFTER ads)
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        const colorClass = getPftColor(value);
                        return `<span class="walmart-percent-value ${colorClass}">${Math.round(value)}%</span>`;
                    }
                },
                {
                    title: "NROI %",
                    field: "roi", // Show ROI% (Net ROI % - AFTER ads)
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        const colorClass = getRoiColor(value);
                        return `<span class="walmart-percent-value ${colorClass}">${Math.round(value)}%</span>`;
                    }
                },
                {
                    title: '<input type="checkbox" id="select-all-checkbox">',
                    field: "_select",
                    headerSort: false,
                    visible: false,
                    formatter: function(cell) {
                        const sku = cell.getRow().getData()['sku'];
                        const isChecked = selectedSkus.has(sku) ? 'checked' : '';
                        return `<input type="checkbox" class="sku-select-checkbox" data-sku="${sku}" ${isChecked}>`;
                    },
                    cellClick: function(e, cell) {
                        e.stopPropagation();
                    }
                },
                
                {
                    title: "S PRC",
                    field: "sprice",
                    hozAlign: "center",
                    editable: false,
                    formatter: function(cell) {
                        const value = cell.getValue();
                        const rowData = cell.getRow().getData();
                        const price = parseFloat(rowData['price']) || 0;
                        const sprice = parseFloat(value) || 0;
                        
                        if (!value || sprice === 0) return '';
                        
                        if (sprice === price) {
                            return '<span style="color: #999; font-style: italic;">-</span>';
                        }
                        
                        return `$${parseFloat(value).toFixed(2)}`;
                    }
                },
                {
                    title: "SROI%",
                    field: "sroi_percent",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sprice = parseFloat(rowData['sprice']) || 0;
                        const lp = parseFloat(rowData['lp']) || 0;
                        const ship = parseFloat(rowData['ship']) || 0;
                        const percentage = 0.80; // Walmart percentage
                        
                        if (sprice === 0 || lp === 0) return '';
                        
                        // SROI% = ((SPRICE × 0.80 - LP - Ship) / LP) × 100
                        const sroi = lp > 0 ? ((sprice * percentage - lp - ship) / lp) * 100 : 0;
                        
                        const colorClass = getRoiColor(sroi);
                        return `<span class="walmart-percent-value ${colorClass}">${Math.round(sroi)}%</span>`;
                    }
                },
                {
                    title: "SGPRFT%",
                    field: "sgprft_percent",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sprice = parseFloat(rowData['sprice']) || 0;
                        const lp = parseFloat(rowData['lp']) || 0;
                        const ship = parseFloat(rowData['ship']) || 0;
                        const percentage = 0.80; // Walmart percentage
                        
                        if (sprice === 0) return '';
                        
                        // SGPRFT% = ((SPRICE × 0.80 - LP - Ship) / SPRICE) × 100
                        const sgprft = sprice > 0 ? ((sprice * percentage - lp - ship) / sprice) * 100 : 0;
                        
                        const colorClass = getPftColor(sgprft);
                        return `<span class="walmart-percent-value ${colorClass}">${Math.round(sgprft)}%</span>`;
                    }
                },
                {
                    title: "SPFT%",
                    field: "spft_percent",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sprice = parseFloat(rowData['sprice']) || 0;
                        const lp = parseFloat(rowData['lp']) || 0;
                        const ship = parseFloat(rowData['ship']) || 0;
                        const adsPercent = parseFloat(rowData['ads_percent']) || 0;
                        const percentage = 0.80; // Walmart percentage
                        
                        if (sprice === 0) return '';
                        
                        // SGPRFT%
                        const sgprft = sprice > 0 ? ((sprice * percentage - lp - ship) / sprice) * 100 : 0;
                        
                        // SPFT% = SGPRFT% - ADS%
                        const spft = sgprft - adsPercent;
                        
                        const colorClass = getPftColor(spft);
                        return `<span class="walmart-percent-value ${colorClass}">${Math.round(spft)}%</span>`;
                    }
                },
                {
                    title: "SNROI%",
                    field: "snroi_percent",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sprice = parseFloat(rowData['sprice']) || 0;
                        const lp = parseFloat(rowData['lp']) || 0;
                        const ship = parseFloat(rowData['ship']) || 0;
                        const adsPercent = parseFloat(rowData['ads_percent']) || 0;
                        const percentage = 0.80; // Walmart percentage
                        
                        if (sprice === 0 || lp === 0) return '';
                        
                        // SROI%
                        const sroi = lp > 0 ? ((sprice * percentage - lp - ship) / lp) * 100 : 0;
                        
                        // SNROI% = SROI% - ADS%
                        const snroi = sroi - adsPercent;
                        
                        const colorClass = getRoiColor(snroi);
                        return `<span class="walmart-percent-value ${colorClass}">${Math.round(snroi)}%</span>`;
                    }
                },
                {
                    title: "Spend",
                    field: "spend",
                    hozAlign: "center",
                    sorter: "number",
                    visible: true, // Visible by default
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        return '$' + value.toFixed(2);
                    }
                },
                {
                    title: "LP",
                    field: "lp",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        if (value === 0) {
                            return '<span style="color: #dc3545; font-weight: bold; background-color: #ffe6e6; padding: 2px 4px; border-radius: 3px;" title="Missing LP from Product Master">⚠️ $0.00</span>';
                        }
                        return '<span style="color: #28a745; font-weight: 600;">$' + value.toFixed(2) + '</span>';
                    },
                    visible: true
                },
                {
                    title: "Ship",
                    field: "ship",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        if (value === 0) {
                            return '<span style="color: #dc3545; font-weight: bold; background-color: #ffe6e6; padding: 2px 4px; border-radius: 3px;" title="Missing Ship from Product Master">⚠️ $0.00</span>';
                        }
                        return '<span style="color: #28a745; font-weight: 600;">$' + value.toFixed(2) + '</span>';
                    },
                    visible: true
                },
                // Ads Columns (hidden by default) - matching image columns
                {
                    title: "Price",
                    field: "api_price",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        return value > 0 ? '$' + value.toFixed(2) : '-';
                    },
                    visible: false
                },
                {
                    title: "NRA",
                    field: "nra",
                    hozAlign: "center",
                    width: 100,
                    formatter: function(cell) {
                        const row = cell.getRow();
                        const rowData = row.getData();
                        const sku = rowData.sku;
                        let value = cell.getValue();
                        
                        // Check NRL value - if NRL is "NRL", then NRA should default to "NRA"
                        const nrlValue = rowData.rl_nrl;
                        const isNrlRed = nrlValue && String(nrlValue).trim().toUpperCase() === "NRL";
                        
                        // Handle different value formats
                        let hasValue = false;
                        if (value && value !== '' && value !== null && value !== undefined) {
                            value = String(value).trim().toUpperCase();
                            // Ensure value is either RA or NRA
                            if (value === "RA" || value === "NRA") {
                                hasValue = true;
                            } else {
                                // If NRL is NRL, default to NRA, otherwise default to RA
                                value = isNrlRed ? "NRA" : "RA";
                                hasValue = true;
                            }
                        } else {
                            // If NRL is NRL, default to NRA, otherwise default to RA
                            value = isNrlRed ? "NRA" : "RA";
                            hasValue = true;
                        }
                        
                        const isGreen = value === "RA";
                        const dotClass = isGreen ? "green" : "red";
                        const displayHtml = `<span class="status-dot ${dotClass}"></span>`;

                        return `
                            <div class="dot-dropdown" style="position: relative; width: 100%;">
                                <button type="button" class="dot-dropdown-btn" data-sku="${sku}" data-field="nra" data-value="${value || (isNrlRed ? 'NRA' : 'RA')}" style="justify-content: center;">
                                    ${displayHtml}
                                </button>
                                <div class="dot-dropdown-menu">
                                    <div class="dot-dropdown-item ${value === 'RA' ? 'selected' : ''}" data-value="RA">
                                        <span class="status-dot green"></span>
                                    </div>
                                    <div class="dot-dropdown-item ${value === 'NRA' ? 'selected' : ''}" data-value="NRA">
                                        <span class="status-dot red"></span>
                                    </div>
                                </div>
                            </div>
                        `;
                    },
                    visible: false
                },
                {
                    title: "BGT",
                    field: "campaign_budget",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        return value > 0 ? value.toFixed(0) : '-';
                    },
                    visible: false
                },
                {
                    title: "ACOS L30",
                    field: "ad_acos",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        let color = '#000';
                        if (value === 0) color = '#6c757d';
                        else if (value < 7) color = '#ff01d0'; // pink
                        else if (value >= 7 && value <= 14) color = '#05bd30'; // green
                        else if (value > 14) color = '#ff2727'; // red
                        return '<span style="color: ' + color + '; font-weight: 600;">' + value.toFixed(0) + '%</span>';
                    },
                    visible: false
                },
                {
                    title: "SPEND L30",
                    field: "spend",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        return '$' + value.toFixed(2);
                    },
                    visible: false
                },
                {
                    title: "Clicks L30",
                    field: "ad_clicks",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseInt(cell.getValue()) || 0;
                        return value.toLocaleString();
                    },
                    visible: false
                },
                {
                    title: "D SOLD L30",
                    field: "ad_sold",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseInt(cell.getValue()) || 0;
                        return value.toLocaleString();
                    },
                    visible: false
                },
                {
                    title: "ALD BGT",
                    field: "ald_bgt",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const raw = cell.getValue();
                        const value = (raw !== null && raw !== undefined && raw !== '') ? parseFloat(raw) : NaN;
                        if (isNaN(value)) return '-';
                        return Number(value).toFixed(0);
                    },
                    visible: false
                },
                {
                    title: "S BGT",
                    field: "sbgt",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const raw = cell.getValue();
                        const value = (raw !== null && raw !== undefined && raw !== '') ? parseFloat(raw) : NaN;
                        if (isNaN(value)) return '-';
                        return Number(value).toFixed(0);
                    },
                    visible: false
                },
                {
                    title: "AD CVR",
                    field: "ad_cvr",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        return value.toFixed(2) + '%';
                    },
                    visible: false
                },
                {
                    title: "7 UB%",
                    field: "ub7",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        let color = '#000';
                        if (value >= 66 && value <= 99) color = '#05bd30'; // green
                        else if (value > 99) color = '#ff01d0'; // pink
                        else color = '#ff2727'; // red
                        return '<span style="color: ' + color + '; font-weight: 600;">' + value.toFixed(0) + '%</span>';
                    },
                    visible: false
                },
                {
                    title: "1 UB%",
                    field: "ub1",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        let color = '#000';
                        if (value >= 66 && value <= 99) color = '#05bd30'; // green
                        else if (value > 99) color = '#ff01d0'; // pink
                        else color = '#ff2727'; // red
                        return '<span style="color: ' + color + '; font-weight: 600;">' + value.toFixed(0) + '%</span>';
                    },
                    visible: false
                },
                {
                    title: "L7 CPC",
                    field: "l7_cpc",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        return value > 0 ? value.toFixed(2) : '0.00';
                    },
                    visible: false
                },
                {
                    title: "L1 CPC",
                    field: "l1_cpc",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        return value > 0 ? value.toFixed(2) : '0.00';
                    },
                    visible: false
                },
                {
                    title: "SBID",
                    field: "sbid",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const raw = cell.getValue();
                        if (raw === null || raw === undefined || raw === '') return '-';
                        const value = parseFloat(raw);
                        return !isNaN(value) ? value.toFixed(2) : '-';
                    },
                    visible: false
                },
                {
                    title: "CAMPAIGN",
                    field: "campaign_name",
                    hozAlign: "center",
                    formatter: function(cell) {
                        const value = cell.getValue() || '';
                        return value || '-';
                    },
                    visible: false
                },
                {
                    title: "Status",
                    field: "campaign_status",
                    hozAlign: "center",
                    formatter: function(cell) {
                        const value = (cell.getValue() || '').toString().toUpperCase();
                        if (value === 'LIVE' || value === 'ENABLED' || value === 'ACTIVE' || value === 'RUNNING') {
                            return '<span style="color: #28a745; font-weight: 600;">LIVE</span>';
                        } else if (value === 'PAUSED' || value === 'PAUSE') {
                            return '<span style="color: #ffc107; font-weight: 600;">PAUSED</span>';
                        }
                        return value || '-';
                    },
                    visible: false
                }
            ]
        });

        $('#sku-search').on('keyup', function() {
            const value = $(this).val();
            table.setFilter("sku", "like", value);
            updateSummary();
        });

        // Toggle Ads Columns button - Show only ads columns, hide all others
        let adsColumnsVisible = false;
        let originalColumnVisibility = {}; // Store original visibility state
        // Columns to show when ads view is active (matching image exactly)
        // Note: 'missing', 'api_price', 'spend' are NOT in adsColumnFields because they should be visible by default
        const adsColumnFields = ['hasCampaign', 'nra', 'campaign_budget', 'ad_acos', 'ad_clicks', 'ad_sold', 'ald_bgt', 'sbgt', 'ad_cvr', 'ub7', 'ub1', 'l7_cpc', 'l1_cpc', 'sbid', 'campaign_name', 'campaign_status']; // Only ads-specific columns
        const columnsToKeepVisible = ['sku', 'api_price', 'spend', 'INV', 'L30', 'inventory_walmart', 'dil_calculated', 'total_qty', 'rl_nrl', '_select']; // Keep these columns visible (SKU, W Prc, Spend, INV, OV L30, W INV, Dil, W L30, NRL, Checkbox) - M column will be hidden when ads columns are shown
        
        $('#toggle-ads-columns-btn').on('click', function() {
            adsColumnsVisible = !adsColumnsVisible;
            
            // Get all columns
            const allColumns = table.getColumns();
            
            if (adsColumnsVisible) {
                // Store original visibility state (only first time)
                if (Object.keys(originalColumnVisibility).length === 0) {
                    allColumns.forEach(col => {
                        const field = col.getField();
                        if (field) {
                            originalColumnVisibility[field] = col.isVisible();
                        }
                    });
                }
                
                // Hide all columns except SKU and ads columns
                allColumns.forEach(col => {
                    const field = col.getField();
                    const title = col.getDefinition().title;
                    
                    // Hide W Prc and Spend when showing ads columns (they conflict with Price and SPEND L30)
                    if (title === "W Prc" || title === "Spend") {
                        col.hide();
                    }
                    // Hide M column when showing ads columns
                    else if (title === "M" || field === "missing") {
                        col.hide();
                    }
                    // Hide other columns that are not in keep visible or ads columns
                    else if (field && !columnsToKeepVisible.includes(field) && !adsColumnFields.includes(field)) {
                        col.hide();
                    }
                });
                
                // Show ads columns (including Price and SPEND L30 which replace W Prc and Spend)
                adsColumnFields.forEach(field => {
                    const col = table.getColumn(field);
                    if (col) {
                        col.show();
                    }
                });
                
                // Show Price and SPEND L30 columns (they use same field as W Prc and Spend but are separate columns)
                const priceCol = allColumns.find(col => col.getDefinition().title === "Price");
                const spendL30Col = allColumns.find(col => col.getDefinition().title === "SPEND L30");
                if (priceCol) priceCol.show();
                if (spendL30Col) spendL30Col.show();
                
                // Update button
                $(this).html('<i class="fa fa-eye-slash"></i> Hide Ads Columns').removeClass('btn-secondary').addClass('btn-info');
            } else {
                // Restore original visibility
                allColumns.forEach(col => {
                    const field = col.getField();
                    if (field && originalColumnVisibility.hasOwnProperty(field)) {
                        if (originalColumnVisibility[field]) {
                            col.show();
                        } else {
                            col.hide();
                        }
                    }
                });
                
                // Hide ads columns
                adsColumnFields.forEach(field => {
                    const col = table.getColumn(field);
                    if (col) {
                        col.hide();
                    }
                });
                
                // Hide Price and SPEND L30 columns (show W Prc and Spend instead)
                allColumns.forEach(col => {
                    const title = col.getDefinition().title;
                    if (title === "Price" || title === "SPEND L30") {
                        col.hide();
                    }
                });
                
                // Show W Prc, Spend, and M columns again
                allColumns.forEach(col => {
                    const title = col.getDefinition().title;
                    const field = col.getField();
                    if (title === "W Prc" || title === "Spend" || title === "M" || field === "missing") {
                        if (originalColumnVisibility[field]) {
                            col.show();
                        }
                    }
                });
                
                // Update button
                $(this).html('<i class="fa fa-ad"></i> Show Ads Columns').removeClass('btn-info').addClass('btn-secondary');
            }
        });

        // Apply filters - ALL filters work together (additive)
        function applyFilters() {
            const inventoryFilter = $('#inventory-filter').val();
            const gpftFilter = $('#gpft-filter').val();
            const nroiFilter = $('#nroi-filter').val();
            const npftFilter = $('#npft-filter').val();
            const cvrFilter = $('#cvr-filter').val();
            const bbIssueFilter = $('#bb-issue-filter').val();
            const dilFilter = $('.column-filter[data-column="dil_percent"].active')?.data('color') || 'all';
            const rlNrlFilter = $('#rl-nrl-filter').val();
            const skuSearch = $('#sku-search').val();

            // Clear all filters first
            table.clearFilter();

            // SKU Search (always first)
            if (skuSearch) {
                table.setFilter("sku", "like", skuSearch);
            }

            // === DROPDOWN FILTERS ===
            
            // Inventory Filter
            if (inventoryFilter !== 'all') {
                table.addFilter(function(data) {
                    const inv = parseFloat(data.INV) || 0;
                    if (inventoryFilter === 'gt0') return inv > 0;
                    if (inventoryFilter === 'eq0') return inv === 0;
                    return true;
                });
            }

            // GPFT Filter
            if (gpftFilter !== 'all') {
                table.addFilter(function(data) {
                    const gpft = parseFloat(data.gpft) || 0;
                    
                    if (gpftFilter === 'negative') return gpft < 0;
                    if (gpftFilter === '0-10') return gpft >= 0 && gpft < 10;
                    if (gpftFilter === '10-20') return gpft >= 10 && gpft < 20;
                    if (gpftFilter === '20-30') return gpft >= 20 && gpft < 30;
                    if (gpftFilter === '30-40') return gpft >= 30 && gpft < 40;
                    if (gpftFilter === '40-50') return gpft >= 40 && gpft < 50;
                    if (gpftFilter === '50-60') return gpft >= 50 && gpft < 60;
                    if (gpftFilter === '50plus') return gpft >= 50;
                    return true;
                });
            }

            // NROI% Filter (uses the NROI % column value)
            if (nroiFilter !== 'all') {
                table.addFilter(function(data) {
                    const nroi = parseFloat(data.roi) || 0;
                    if (nroiFilter === 'lt-40') return nroi < 40;
                    if (nroiFilter === '40-70') return nroi >= 40 && nroi < 70;
                    if (nroiFilter === '70-125') return nroi >= 70 && nroi < 125;
                    if (nroiFilter === 'gte-125') return nroi >= 125;
                    return true;
                });
            }

            // NPFT% Filter (uses the NPFT % column value)
            if (npftFilter !== 'all') {
                table.addFilter(function(data) {
                    const npft = parseFloat(data.pft) || 0;
                    if (npftFilter === 'lte-10') return npft <= 10;
                    if (npftFilter === '10-20') return npft > 10 && npft < 20;
                    if (npftFilter === '20-33') return npft >= 20 && npft < 33;
                    if (npftFilter === 'gte-33') return npft >= 33;
                    return true;
                });
            }

            // CVR Filter
            if (cvrFilter !== 'all') {
                table.addFilter(function(data) {
                    const wl30 = parseInt(data['total_qty']) || 0;
                    const views = parseInt(data['page_views']) || 0;
                    const cvrPercent = views > 0 ? (wl30 / views) * 100 : 0;
                    
                    if (cvrFilter === '0-0') return cvrPercent === 0;
                    if (cvrFilter === '0-3') return cvrPercent > 0 && cvrPercent <= 3;
                    if (cvrFilter === '3-7') return cvrPercent > 3 && cvrPercent <= 7;
                    if (cvrFilter === '7-13') return cvrPercent > 7 && cvrPercent <= 13;
                    if (cvrFilter === '13plus') return cvrPercent > 13;
                    return true;
                });
            }

            // BB Issue Dropdown Filter
            if (bbIssueFilter !== 'all') {
                table.addFilter(function(data) {
                    const apiPrice = parseFloat(data.api_price) || 0;
                    const aPrice = parseFloat(data.a_price) || 0;
                    
                    if (bbIssueFilter === 'bb-issue') {
                        return apiPrice > 0 && aPrice > 0 && apiPrice < aPrice;
                    }
                    return true;
                });
            }

            // RL/NRL Dropdown Filter
            if (rlNrlFilter !== 'all') {
                table.addFilter(function(data) {
                    return data.rl_nrl === rlNrlFilter;
                });
            }

            // DIL Filter
            if (dilFilter !== 'all') {
                table.addFilter(function(data) {
                    const inv = parseFloat(data['INV']) || 0;
                    const ovl30 = parseFloat(data['L30']) || 0;
                    const dil = inv === 0 ? 0 : (ovl30 / inv) * 100;
                    
                    // Amazon-style DIL color ranges
                    if (dilFilter === 'red') return dil < 25;
                    if (dilFilter === 'green') return dil >= 25 && dil < 50;
                    if (dilFilter === 'pink') return dil >= 50;
                    return true;
                });
            }

            // === BADGE FILTERS (CLICKABLE) - All work together ===
            
            // 0 Sold Filter - Walmart L30 only (mutually exclusive with >0 Sold)
            // total_qty = Walmart L30 quantity from walmart_daily_data (period = 'l30')
            if (zeroSoldFilterActive) {
                table.addFilter(function(data) {
                    const wL30 = parseInt(data['total_qty']) || 0;
                    const inv = parseFloat(data['INV']) || 0;
                    return wL30 === 0 && inv > 0; // Walmart L30 = 0 AND has inventory
                });
            }
            
            // >0 Sold Filter - Walmart L30 only (mutually exclusive with 0 Sold)
            if (moreThanZeroSoldFilterActive) {
                table.addFilter(function(data) {
                    const wL30 = parseInt(data['total_qty']) || 0;
                    const inv = parseFloat(data['INV']) || 0;
                    return wL30 > 0 && inv > 0; // Walmart L30 > 0 AND has inventory
                });
            }
            
            // Missing Filter (works with all other filters)
            if (missingFilterActive) {
                table.addFilter(function(data) {
                    return data.missing === 'M';
                });
            }
            
            // Missing Ads Filter (INV > 0 and spend = 0)
            if (missingAdsFilterActive) {
                table.addFilter(function(data) {
                    const inv = parseFloat(data.INV || 0);
                    const spend = parseFloat(data.spend || 0);
                    return inv > 0 && spend === 0;
                });
            }
            
            // > AMZ Filter (mutually exclusive with < AMZ)
            if (gtAmzFilterActive) {
                table.addFilter(function(data) {
                    const apiPriceVal = parseFloat(data['api_price']) || 0;
                    const aPriceVal = parseFloat(data['a_price']) || 0;
                    return apiPriceVal > 0 && aPriceVal > 0 && apiPriceVal > aPriceVal;
                });
            }
            
            // < AMZ Filter (mutually exclusive with > AMZ)
            if (ltAmzFilterActive) {
                table.addFilter(function(data) {
                    const apiPriceVal = parseFloat(data['api_price']) || 0;
                    const aPriceVal = parseFloat(data['a_price']) || 0;
                    return apiPriceVal > 0 && aPriceVal > 0 && apiPriceVal < aPriceVal;
                });
            }
            
            // BB Issue Badge Filter (works with all other filters)
            if (bbIssueFilterActive) {
                table.addFilter(function(data) {
                    const apiPriceVal = parseFloat(data.api_price) || 0;
                    const aPriceVal = parseFloat(data.a_price) || 0;
                    return apiPriceVal > 0 && aPriceVal > 0 && apiPriceVal < aPriceVal;
                });
            }
            if (priceGtLmpFilterActive && window.PriceGtLmpBadge) {
                table.addFilter(function(data) {
                    return PriceGtLmpBadge.hasRedTriangle(data, 'api_price');
                });
            }
            if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
                table.addFilter(function(data) {
                    return PriceLt80LmpBadge.hasPurpleTriangle(data, 'api_price');
                });
            }

            // Update UI
            updateSummary();
            updateSelectAllCheckbox();
        }

        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.bind({
                badge: '#walmart-price-gt-lmp-badge',
                getActive: function() { return priceGtLmpFilterActive; },
                onToggle: function(on) {
                    priceGtLmpFilterActive = on;
                    applyFilters();
                }
            });
        }
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.bind({
                badge: '#walmart-price-lt80-lmp-badge',
                getActive: function() { return priceLt80LmpFilterActive; },
                onToggle: function(on) {
                    priceLt80LmpFilterActive = on;
                                        applyFilters();
                }
            });
        }

        $('#inventory-filter, #gpft-filter, #nroi-filter, #npft-filter, #cvr-filter, #bb-issue-filter, #rl-nrl-filter').on('change', function() {
            applyFilters();
        });
        
        // Badge filter click handlers - EXACT eBay pattern
        
        // 0 Sold vs >0 Sold (mutually exclusive)
        $('#zero-sold-count-badge').on('click', function() {
            zeroSoldFilterActive = !zeroSoldFilterActive;
            moreThanZeroSoldFilterActive = false;
            applyFilters();
        });
        
        $('#more-than-zero-sold-badge').on('click', function() {
            moreThanZeroSoldFilterActive = !moreThanZeroSoldFilterActive;
            zeroSoldFilterActive = false;
            applyFilters();
        });
        
        $('#missing-count-badge').on('click', function() {
            missingFilterActive = !missingFilterActive;
            missingAdsFilterActive = false;
            applyFilters();
        });
        
        // Missing Ads filter (independent filter)
        $('#missing-ads-count-badge').on('click', function() {
            missingAdsFilterActive = !missingAdsFilterActive;
            applyFilters();
        });
        
        // < AMZ vs > AMZ (mutually exclusive)
        $('#lt-amz-badge').on('click', function() {
            ltAmzFilterActive = !ltAmzFilterActive;
            gtAmzFilterActive = false;
            applyFilters();
        });
        
        $('#gt-amz-badge').on('click', function() {
            gtAmzFilterActive = !gtAmzFilterActive;
            ltAmzFilterActive = false;
            applyFilters();
        });
        
        // BB Issue (works with all)
        $('#bb-issue-count-badge').on('click', function() {
            bbIssueFilterActive = !bbIssueFilterActive;
            applyFilters();
        });

        // Initialize dropdown functionality (Amazon-style)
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
            button.html('').append(statusCircle).append(' ' + column.toUpperCase());
            
            // Close dropdown
            container.removeClass('show');
            
            // Apply filters
            applyFilters();
        });

        // Close dropdowns when clicking outside
        $(document).on('click', function() {
            $('.manual-dropdown-container').removeClass('show');
        });

        // RL/NRL dropdown change handler
        $(document).on('change', '.rl-nrl-dropdown', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const sku = $(this).data('sku');
            const value = $(this).val();
            const $dropdown = $(this);
            
            console.log('RL/NRL Dropdown Changed:', { sku, value });
            
            if (!sku) {
                showToast('SKU not found', 'error');
                console.error('No SKU found for dropdown');
                return;
            }
            
            if (!value) {
                showToast('Please select RL or NRL', 'error');
                return;
            }
            
            // Update dropdown color immediately
            if (value === 'RL') {
                $dropdown.css('background-color', '#28a745').css('color', 'white');
            } else if (value === 'NRL') {
                $dropdown.css('background-color', '#dc3545').css('color', 'white');
            } else {
                $dropdown.css('background-color', '#6c757d').css('color', 'white');
            }
            
            console.log('Sending request to save RL/NRL...');
            
            // Save to database
            fetch('/walmart-sheet-update-cell', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    sku: sku,
                    field: 'rl_nrl',
                    value: value
                })
            })
            .then(response => {
                console.log('Response status:', response.status);
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(result => {
                console.log('Save result:', result);
                if (result.success) {
                    showToast('RL/NRL updated successfully', 'success');
                    
                    // Update the table data
                    const rows = table.searchRows("sku", "=", sku);
                    if (rows.length > 0) {
                        rows[0].update({ rl_nrl: value });
                    }
                } else {
                    showToast('Error updating RL/NRL: ' + (result.error || 'Unknown error'), 'error');
                    console.error('Save failed:', result);
                }
            })
            .catch(error => {
                console.error('Error updating RL/NRL:', error);
                showToast('Error updating RL/NRL: ' + error.message, 'error');
            });
        });

        table.on('cellEdited', function(cell) {
            const row = cell.getRow();
            const data = row.getData();
            const field = cell.getColumn().getField();
            
            if (field === 'price' || field === 'sprice') {
                const newValue = parseFloat(cell.getValue());
                if (newValue < 0) {
                    showToast('Price cannot be negative', 'error');
                    cell.restoreOldValue();
                    return;
                }
                
                // Save sprice to database
                if (field === 'sprice') {
                    const sku = data.sku;
                    
                    fetch('/walmart-sheet-update-cell', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: JSON.stringify({
                            sku: sku,
                            field: field,
                            value: newValue
                        })
                    })
                    .then(response => response.json())
                    .then(result => {
                        if (result.success) {
                            row.update({ [field]: newValue });
                            row.reformat();
                            showToast('S PRC saved successfully', 'success');
                        } else {
                            showToast('Error saving S PRC: ' + (result.error || 'Unknown error'), 'error');
                            cell.restoreOldValue();
                        }
                    })
                    .catch(error => {
                        console.error('Error saving S PRC:', error);
                        showToast('Error saving S PRC', 'error');
                        cell.restoreOldValue();
                    });
                } else {
                    // For other price fields, just update locally
                    row.update({ [field]: newValue });
                    row.reformat();
                    showToast('Price updated successfully', 'success');
                }
            }
        });

        function buildColumnDropdown() {
            const menu = document.getElementById("column-dropdown-menu");
            menu.innerHTML = '';

            table.getColumns().forEach(col => {
                const def = col.getDefinition();
                if (def.field && def.field !== '_select') {
                    const visible = def.visible !== false;
                    const li = document.createElement('li');
                    li.className = 'dropdown-item';
                    li.innerHTML = `
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="${def.field}" 
                                   id="col-${def.field}" ${visible ? 'checked' : ''}>
                            <label class="form-check-label" for="col-${def.field}">
                                ${def.title}
                            </label>
                        </div>
                    `;
                    menu.appendChild(li);
                }
            });
        }

        table.on('tableBuilt', function() {
            buildColumnDropdown();
        });

        table.on('dataLoaded', function() {
            applyFilters();
            updateSummary();
        });

        table.on('renderComplete', function() {
            updateSummary();
        });

        document.getElementById("column-dropdown-menu").addEventListener("change", function(e) {
            if (e.target.type === 'checkbox') {
                const field = e.target.value;
                const col = table.getColumn(field);
                if (e.target.checked) {
                    col.show();
                } else {
                    col.hide();
                }
            }
        });

        $('#export-btn').on('click', function() {
            table.download("csv", "walmart_data.csv");
        });

        // ADS% Info Icon Click Handler – show KW campaign modal
        $(document).on('click', '.ads-info-icon', function(e) {
            e.stopPropagation();
            const sku = $(this).data('sku');
            if (!sku) {
                showToast('error', 'SKU not found');
                return;
            }
            $('#campaignModalLabel').text('Campaign Details - ' + sku);
            $('#campaignModalBody').html('<div class="text-center"><i class="fa fa-spinner fa-spin"></i> Loading...</div>');
            $('#campaignModal').modal('show');

            $.ajax({
                url: '/walmart-campaign-data-by-sku',
                type: 'GET',
                data: { sku: sku },
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function(response) {
                    function getAcosColorClass(acos) {
                        // Handle edge cases
                        if (acos === 0 || acos === null || isNaN(acos)) return '';
                        // ACOS = 100% (spend but no sales) should be red
                        if (acos >= 100) return 'red-bg';
                        // ACOS < 7% = pink (excellent)
                        if (acos < 7) return 'pink-bg';
                        // ACOS 7-14% = green (good)
                        if (acos >= 7 && acos <= 14) return 'green-bg';
                        // ACOS > 14% = red (poor)
                        if (acos > 14) return 'red-bg';
                        return '';
                    }
                    function fmt(val, decimals) {
                        if (val == null || val === '' || (typeof val === 'number' && isNaN(val))) return '-';
                        return Number(val).toFixed(decimals || 0);
                    }
                    function fmtPct(val) {
                        if (val == null || val === '' || (typeof val === 'number' && isNaN(val))) return '-';
                        return Number(val).toFixed(0) + '%';
                    }
                    function getUbColorClass(ub) {
                        if (ub == null || ub === '' || (typeof ub === 'number' && isNaN(ub))) return '';
                        const n = parseFloat(ub);
                        if (n >= 66 && n <= 99) return 'green-bg';
                        if (n > 99) return 'pink-bg';
                        return 'red-bg';
                    }

                    let html = '';

                    function fmtBid(val) {
                        if (val == null || val === '' || val === '0') return '-';
                        const n = parseFloat(val);
                        return (n > 0) ? n.toFixed(2) : '-';
                    }

                    if (response.kw_campaigns && response.kw_campaigns.length > 0) {
                        response.kw_campaigns.forEach(function(c) {
                            const acos = parseFloat(c.acos || 0);
                            const acosColorClass = getAcosColorClass(acos);
                            const ub7ColorClass = getUbColorClass(c['7ub']);
                            const ub1ColorClass = getUbColorClass(c['1ub']);
                            
                            html += '<h5 class="mb-3">KW Campaign - ' + (c.campaign_name || 'N/A') + '</h5>';
                            html += '<div class="mb-4">';
                            html += '<div class="row">';
                            html += '<div class="col-md-6">';
                            html += '<table class="table table-sm table-borderless mb-0">';
                            
                            // Left column
                            html += '<tr><td class="fw-bold" style="width: 40%;">BGT:</td><td>' + fmt(c.bgt, 0) + '</td></tr>';
                            html += '<tr><td class="fw-bold">ALD BGT:</td><td>' + fmt(c.ald_bgt, 0) + '</td></tr>';
                            html += '<tr><td class="fw-bold">S BGT:</td><td>' + fmt(c.sbgt, 0) + '</td></tr>';
                            html += '<tr><td class="fw-bold">ACOS:</td><td>' + (acosColorClass ? '<span class="' + acosColorClass + '">' + fmtPct(acos) + '</span>' : fmtPct(acos)) + '</td></tr>';
                            html += '<tr><td class="fw-bold">Clicks:</td><td>' + fmt(c.clicks) + '</td></tr>';
                            html += '<tr><td class="fw-bold">Ad Spend:</td><td>$' + fmt(c.ad_spend, 2) + '</td></tr>';
                            html += '<tr><td class="fw-bold">Ad Sales:</td><td>$' + fmt(c.ad_sales, 2) + '</td></tr>';
                            
                            html += '</table></div>';
                            html += '<div class="col-md-6">';
                            html += '<table class="table table-sm table-borderless mb-0">';
                            
                            // Right column
                            html += '<tr><td class="fw-bold" style="width: 40%;">Ad Sold:</td><td>' + fmt(c.ad_sold) + '</td></tr>';
                            html += '<tr><td class="fw-bold">AD CVR:</td><td>' + fmtPct(c.ad_cvr) + '</td></tr>';
                            const ub7Value = c['7ub'] != null ? fmtPct(c['7ub']) : '-';
                            html += '<tr><td class="fw-bold">7UB%:</td><td>' + (ub7ColorClass ? '<span class="' + ub7ColorClass + '">' + ub7Value + '</span>' : ub7Value) + '</td></tr>';
                            const ub1Value = c['1ub'] != null ? fmtPct(c['1ub']) : '-';
                            html += '<tr><td class="fw-bold">1UB%:</td><td>' + (ub1ColorClass ? '<span class="' + ub1ColorClass + '">' + ub1Value + '</span>' : ub1Value) + '</td></tr>';
                            html += '<tr><td class="fw-bold">L7CPC:</td><td>' + (c.l7cpc != null && !isNaN(c.l7cpc) ? fmt(c.l7cpc, 2) : '-') + '</td></tr>';
                            html += '<tr><td class="fw-bold">L1CPC:</td><td>' + (c.l1cpc != null && !isNaN(c.l1cpc) ? fmt(c.l1cpc, 2) : '-') + '</td></tr>';
                            html += '<tr><td class="fw-bold">SBID:</td><td>' + fmtBid(c.sbid) + '</td></tr>';
                            
                            html += '</table></div></div></div>';
                        });
                    } else {
                        html += '<h5 class="mb-3">KW Campaigns</h5><p class="text-muted">No KW campaigns found</p>';
                    }

                    $('#campaignModalBody').html(html);
                },
                error: function(xhr) {
                    console.error('Error loading campaign data:', xhr);
                    $('#campaignModalBody').html('<div class="alert alert-danger">Error loading campaign data. Please try again.</div>');
                }
            });
        });

        // Dot dropdown handlers (for NRA column)
        $(document).on("click", ".dot-dropdown-btn", function (e) {
            e.stopPropagation();
            e.preventDefault();
            const $button = $(this);
            const dropdown = $button.closest(".dot-dropdown");
            const menu = dropdown.find(".dot-dropdown-menu");
            
            // Close all other dropdowns
            $(".dot-dropdown-menu").not(menu).removeClass("show");
            
            // Toggle current dropdown
            menu.toggleClass("show");
        });

        // Handle dot dropdown item selection
        $(document).on("click", ".dot-dropdown-item", function (e) {
            e.stopPropagation();
            e.preventDefault();
            const item = $(this);
            const value = item.data("value");
            const dropdown = item.closest(".dot-dropdown");
            const button = dropdown.find(".dot-dropdown-btn");
            const sku = button.data("sku");
            const field = button.data("field");
            const menu = dropdown.find(".dot-dropdown-menu");

            // Update button display
            const isGreen = value === "RA";
            const dotClass = isGreen ? 'green' : 'red';
            
            button.html(`
                <span class="status-dot ${dotClass}"></span>
            `);
            button.data("value", value);

            // Update selected state
            menu.find(".dot-dropdown-item").removeClass("selected");
            item.addClass("selected");

            // Close dropdown
            menu.removeClass("show");

            // Update table cell value using SKU to find the row
            if (table && sku) {
                try {
                    // Find row by SKU
                    const rows = table.getRows();
                    let tabulatorRow = null;
                    
                    for (let i = 0; i < rows.length; i++) {
                        const rowData = rows[i].getData();
                        if (rowData.sku === sku) {
                            tabulatorRow = rows[i];
                            break;
                        }
                    }
                    
                    if (tabulatorRow) {
                        const rowData = tabulatorRow.getData();
                        rowData[field] = value;
                        
                        // If NRL is set to "NRL" (red dot), automatically set NRA to "NRA" (red dot) as well
                        if (field === "rl_nrl" && value === "NRL") {
                            rowData.nra = "NRA";
                            
                            // Update NRA dropdown button display
                            const nraCell = tabulatorRow.getCell("nra");
                            if (nraCell) {
                                const nraCellElement = nraCell.getElement();
                                const nraDropdown = $(nraCellElement).find(".dot-dropdown");
                                const nraButton = nraDropdown.find(".dot-dropdown-btn");
                                const nraMenu = nraDropdown.find(".dot-dropdown-menu");
                                
                                // Update NRA button display
                                nraButton.html(`
                                    <span class="status-dot red"></span>
                                `);
                                nraButton.data("value", "NRA");
                                
                                // Update NRA dropdown selected state
                                nraMenu.find(".dot-dropdown-item").removeClass("selected");
                                nraMenu.find('.dot-dropdown-item[data-value="NRA"]').addClass("selected");
                            }
                        }
                        
                        // Update the row data - this will trigger Tabulator to refresh the row
                        tabulatorRow.update(rowData);
                        
                        // For the MISSING column, manually update its HTML if NRA was changed
                        if (field === "nra" || (field === "rl_nrl" && value === "NRL")) {
                            // Manually update the MISSING column cell HTML
                            const missingCell = tabulatorRow.getCell("hasCampaign");
                            if (missingCell) {
                                const missingData = tabulatorRow.getData();
                                const inv = parseFloat(missingData.INV || 0);
                                const hasCampaign = missingData.hasCampaign ?? (missingData.campaign_name?.trim() !== '');
                                const nraValue = missingData.nra;
                                const isNRA = nraValue && String(nraValue).trim().toUpperCase() === "NRA";
                                
                                // Don't show red dot for 0 INV items
                                if (inv === 0) {
                                    const cellElement = missingCell.getElement();
                                    if (cellElement) {
                                        cellElement.innerHTML = `<div style="display: flex; align-items: center; justify-content: center;">
                                            <span class="status-dot green" title="0 INV - Not applicable"></span>
                                        </div>`;
                                    }
                                } else {
                                    // If campaign is missing and NRA is selected, show yellow dot
                                    let dotColor, title;
                                    if (!hasCampaign && isNRA) {
                                        dotColor = 'yellow';
                                        title = 'Campaign Missing - NRA Selected';
                                    } else if (hasCampaign) {
                                        dotColor = 'green';
                                        title = 'Campaign Exists';
                                    } else {
                                        dotColor = 'red';
                                        title = 'Campaign Missing';
                                    }
                                    
                                    const cellElement = missingCell.getElement();
                                    if (cellElement) {
                                        cellElement.innerHTML = `<div style="display: flex; align-items: center; justify-content: center;">
                                            <span class="status-dot ${dotColor}" title="${title}"></span>
                                        </div>`;
                                    }
                                }
                            }
                        }
                    } else {
                        console.warn(`Row not found for SKU: ${sku}`);
                    }
                } catch (error) {
                    console.error('Error updating table row:', error);
                }
            }

            // Save to backend
            const endpoint = field === "rl_nrl" ? '/walmart/save-nrl' : '/walmart/save-nra';
            const savePromises = [fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                body: JSON.stringify({ sku, value: value })
            })];

            // If NRL is set to "NRL", also save NRA as "NRA"
            if (field === "rl_nrl" && value === "NRL") {
                savePromises.push(fetch('/walmart/save-nra', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    body: JSON.stringify({ sku, value: "NRA" })
                }));
            }

            Promise.all(savePromises)
            .then(responses => Promise.all(responses.map(r => r.json())))
            .then(results => {
                results.forEach((data, index) => {
                    const savedField = index === 0 ? field : 'nra';
                    if (data.success) {
                        console.log(`Successfully saved ${savedField} for ${sku}: ${index === 0 ? value : 'NRA'}`);
                    } else {
                        console.error(`Failed to update ${savedField}:`, data);
                    }
                });
            })
            .catch(error => {
                console.error('Error saving:', error);
            });
        });

        // Close dropdowns when clicking outside
        $(document).on("click", function (e) {
            if (!$(e.target).closest(".dot-dropdown").length) {
                $(".dot-dropdown-menu").removeClass("show");
            }
        });
    });
</script>
@endsection
