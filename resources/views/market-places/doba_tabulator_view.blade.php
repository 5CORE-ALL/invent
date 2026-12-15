@extends('layouts.vertical', ['title' => 'Doba Analytics Paid', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        /* ── #doba-table: match /aliexpress-pricing spacing, headers, parent rows, footer ── */
        #doba-table.tabulator {
            border: 1px solid #dee2e6 !important;
            border-radius: 8px !important;
            font-size: 12px !important;
        }
        #doba-table .tabulator-header {
            background: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
        }
        #doba-table .tabulator-row {
            min-height: 50px;
        }
        #doba-table .tabulator-cell {
            padding: 10px 12px !important;
            vertical-align: middle !important;
        }
        #doba-table .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            white-space: nowrap;
            transform: rotate(180deg);
            height: 78px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 600;
        }
        #doba-table .tabulator-header .tabulator-col {
            height: 80px !important;
        }
        #doba-table .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0 !important;
        }
        #doba-table .tabulator-row.nr-hide {
            background-color: rgba(220, 53, 69, 0.1) !important;
        }
        #doba-table .tabulator-row.parent-row,
        #doba-table .tabulator-row.parent-row .tabulator-cell {
            background-color: #fffef2 !important;
            font-weight: 700 !important;
            min-height: 48px !important;
        }
        #doba-table .tabulator-row.parent-row .tabulator-cell {
            padding-top: 8px !important;
            padding-bottom: 8px !important;
            overflow: visible !important;
            vertical-align: middle !important;
            color: #1e3a5f;
        }
        #doba-table .tabulator-row.parent-row:hover,
        #doba-table .tabulator-row.parent-row:hover .tabulator-cell {
            background-color: #93c5fd !important;
        }
        #doba-table .tabulator-cell[tabulator-field="thumb_image"],
        #doba-table .tabulator-cell.tabulator-field-thumb_image {
            overflow: hidden;
            padding: 8px 10px !important;
        }
        #doba-table .tabulator-footer {
            background: #f8fafc !important;
            border-top: 1px solid #e2e8f0 !important;
            padding: 10px 16px !important;
        }
        #doba-footer-visible-rows {
            font-weight: 600;
            color: #4361ee;
            font-size: 13px;
            white-space: nowrap;
        }
        #doba-table .tabulator-footer .tabulator-paginator {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
        }
        #doba-table .tabulator-footer .tabulator-paginator .tabulator-page {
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
        #doba-table .tabulator-footer .tabulator-paginator .tabulator-page:hover {
            background: #f1f5f9 !important;
            border-color: #cbd5e1 !important;
            color: #1e293b !important;
        }
        #doba-table .tabulator-footer .tabulator-paginator .tabulator-page.active {
            background: #4361ee !important;
            border-color: #4361ee !important;
            color: #fff !important;
            font-weight: 600 !important;
            box-shadow: 0 2px 6px rgba(67, 97, 238, 0.3) !important;
        }
        #doba-table .tabulator-footer .tabulator-paginator .tabulator-page[disabled] {
            opacity: 0.4 !important;
            cursor: not-allowed !important;
        }

        /* Color coded cells */
        .dil-percent-value {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-weight: bold;
        }

        .dil-percent-value.red {
            color: #dc3545;
        }

        .dil-percent-value.blue {
            color: #3591dc;
        }

        .dil-percent-value.yellow {
            color: #ffc107;
        }

        .dil-percent-value.green {
            color: #28a745;
        }

        .dil-percent-value.pink {
            color: #e83e8c;
        }

        .dil-percent-value.gray {
            color: #6c757d;
        }

        /* Status circles for DIL filter */
        .status-circle {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 6px;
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
        .status-circle.green {
            background-color: #28a745;
        }
        .status-circle.pink {
            background-color: #e83e8c;
        }
        .manual-dropdown-container .dropdown-menu {
            z-index: 1050;
        }
        .column-filter.active {
            background-color: #e7f3ff;
            font-weight: bold;
        }

        /* SKU Tooltips */
        .sku-tooltip-container {
            position: relative;
            display: inline-block;
        }

        .sku-tooltip {
            visibility: hidden;
            width: auto;
            min-width: 120px;
            background-color: #fff;
            color: #333;
            text-align: left;
            border-radius: 4px;
            padding: 8px;
            position: absolute;
            z-index: 1001;
            top: 100%;
            left: 50%;
            transform: translateX(-50%);
            opacity: 0;
            transition: opacity 0.3s;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            border: 1px solid #ddd;
            white-space: nowrap;
        }

        .sku-tooltip-container:hover .sku-tooltip {
            visibility: visible;
            opacity: 1;
        }

        .sku-link {
            padding: 4px 0;
            white-space: nowrap;
        }

        .sku-link a {
            color: #0d6efd;
            text-decoration: none;
        }

        .sku-link a:hover {
            text-decoration: underline;
        }

        .dws-img-hover-wrap {
            display: inline-block;
            width: fit-content;
            max-width: 100%;
            line-height: 0;
            vertical-align: middle;
        }
        .dws-img-hover-wrap .dws-thumb-sm {
            display: block;
            cursor: zoom-in;
        }
        #dws-img-hover-preview {
            position: fixed;
            display: none;
            z-index: 200050;
            pointer-events: none;
            width: min(480px, 92vw);
            height: min(480px, 85vh);
            object-fit: contain;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.35);
        }
        .dws-copy-sku {
            color: #0d6efd !important;
            vertical-align: middle;
            line-height: 1;
        }
        .dws-copy-sku:hover {
            color: #0a58ca !important;
        }
        #doba-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .35rem;
            margin-bottom: .35rem;
        }
        #doba-toolbar .form-select,
        #doba-toolbar .form-control,
        #doba-toolbar .btn {
            height: 31px;
            font-size: 12px;
        }
        #doba-toolbar .form-select {
            flex: 0 0 auto;
            width: auto !important;
        }
        #doba-toolbar .btn {
            flex: 0 0 auto;
            padding: .2rem .45rem;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: .25rem;
        }
        #doba-toolbar .dropdown,
        #doba-toolbar .btn-group { flex: 0 0 auto; }
        #doba-toolbar #parent-search,
        #doba-toolbar #sku-search {
            flex: 1 1 140px;
            min-width: 110px;
            max-width: 220px;
            width: auto !important;
        }
        #doba-toolbar #summary-stats,
        #doba-toolbar #summary-stats > .doba-badge-row { display: contents !important; }
        #doba-toolbar .badge {
            flex: 0 0 auto !important;
            min-width: 0 !important;
            font-size: 12px !important;
            font-weight: 700;
            padding: .25rem .4rem !important;
            white-space: nowrap;
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'doba'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'doba'])
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    @include('partials.lazy-chart-js')
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Doba Analytics Paid',
        'sub_title' => '',
    ])
    <div class="toast-container"></div>
    
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-1">

                <div id="doba-toolbar">
                <div id="summary-stats">
                    <div class="doba-badge-row">
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales & Profit">
                                <span id="doba-total-sales-badge"
                                      class="badge bg-primary text-center"
                                      style="font-weight:700; color: white !important; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;">Sales: $0</span>
                                {{--
                                    GROWTH / GROWTH GPFT / GROWTH GPFT % badges intentionally removed.
                                    They compared totalL30* vs totalL60*, but doba_metrics.quantity_l60 is
                                    populated as "every order older than 30 days" (FetchDobaDailyData tags
                                    anything not in the last 30 days as period='l60' with no upper bound),
                                    so L60 covered ~7 months of accumulated history. The math always made
                                    GROWTH look catastrophically red (e.g. -89%) even when sales were fine.
                                    Re-add only after redefining L60 as "the prior 30 days (today-60 → today-31)".
                                --}}
                                <span id="pft-percentage-badge"
                                      class="badge bg-danger text-center"
                                      style="color: white; font-weight:700; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;">GPFT: 0%</span>
                                <span id="roi-percentage-badge"
                                      class="badge text-center"
                                      style="background-color: #6f42c1; color: white; font-weight:700; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;">ROI: 0%</span>
                                {{-- L30 GPFT $ and Total COGS hidden — the % versions
                                     carry the same signal in a more comparable form.
                                     The text(...) updaters in updateSummary() and the
                                     controller-response handler keep writing to these
                                     IDs harmlessly (no-op on hidden nodes). --}}
                                <span id="pft-total-badge" class="badge bg-dark fs-6 p-2" style="color: white; font-weight:700; display:none;">L30 GPFT: $0</span>
                                <span id="total-cogs-badge" class="badge bg-secondary fs-6 p-2" style="color: white; font-weight:700; display:none;">Total COGS: $0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing & Sold">
                                <span id="total-skus"
                                      class="badge bg-info text-center"
                                      style="font-weight:700; color: #111 !important; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;"
                                      title="Number of SKU rows passing the current filters">Rows: 0</span>
                                <span id="zero-sold-count"
                                      class="badge bg-danger text-center"
                                      style="font-weight:700; color: white !important; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;">0 Sold: 0</span>
                                {{-- SOLD badge hidden (redundant with 0 Sold + Sales). --}}
                                <span id="sold-count" class="badge bg-success fs-6 p-2" style="font-weight:700; color: white !important; display:none;">SOLD: 0</span>
                                <span id="missing-count"
                                      class="badge text-center"
                                      style="background-color: #b02a37; color: white !important; font-weight:700; cursor: pointer; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;"
                                      title="Click to filter missing items"><i class="fas fa-exclamation-triangle"></i> Missing: 0</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'doba'])
                            </x-analytics-card>
                            <x-analytics-card title="Price & LMP Alerts">
                                @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'doba-price-gt-lmp-badge', 'pglChannelKey' => 'doba', 'pglPriceField' => 'doba Price'])
                                @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'doba-price-lt80-lmp-badge', 'pltChannelKey' => 'doba', 'pltPriceField' => 'doba Price'])
                                <span id="doba-blue-triangle-badge"
                                      class="badge text-center"
                                      style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;flex:1 1 0;min-width:90px;font-size:14px;padding:8px 10px;"
                                      title="Blue alert: Price ≠ S PRC. Click to show only those SKUs. Auto-push skips SKUs where Price already equals S PRC.">
                                    <i class="fas fa-exclamation-triangle"></i> 0</span>
                                <span id="disc-vs-amz-count"
                                      class="badge text-center"
                                      style="background-color: #dc3545; color: white !important; font-weight:700; cursor: pointer; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;"
                                      title="Click to filter non-competitive items"><i class="fas fa-chart-line"></i> VS AMZ: 0</span>
                                <x-analytics-push-price />
                            </x-analytics-card>
                        </div>
                    </div>
                </div>

                    <select id="inventory-filter" class="form-select form-select-sm" style="width:100px;">
                        <option value="">All INV</option>
                        <option value="positive" selected>INV > 0</option>
                        <option value="zero">INV = 0</option>
                    </select>

                    <select id="parent-filter" class="form-select form-select-sm" style="width:110px;">
                        <option value="">Row</option>
                        <option value="parent">Parent Only</option>
                        <option value="child" selected>Child Only</option>
                    </select>

                    {{-- "Missing" filter — dropdown is hidden by request, but the
                         <select> element stays in the DOM because the Missing badge's
                         click-to-filter handler writes to #missing-filter directly. --}}
                    <select id="missing-filter" class="form-select form-select-sm" style="display:none;">
                        <option value="">All Products</option>
                        <option value="missing">Missing Only</option>
                    </select>

                    <select id="gpft-filter" class="form-select form-select-sm" style="width:100px;"
                            title="GPFT% — uses NPFT%">
                        <option value="all">GPFT%</option>
                        <option value="negative">Negative</option>
                        <option value="0-10">0-10%</option>
                        <option value="10-20">10-20%</option>
                        <option value="20-30">20-30%</option>
                        <option value="30-40">30-40%</option>
                        <option value="40-50">40-50%</option>
                        <option value="50plus">Above 50%</option>
                    </select>
                    <select id="cvr-filter" class="form-select form-select-sm" style="width:100px;"
                            title="CVR — Doba L30 sold ÷ OV L30 (Shopify)">
                        <option value="all">CVR</option>
                        <option value="0-0">0%</option>
                        <option value="0-3">0-3%</option>
                        <option value="3-7">3-7%</option>
                        <option value="7-13">7-13%</option>
                        <option value="13plus">13%+</option>
                    </select>

                    {{-- Sold dropdown (mirrors Amazon tabulator). Filters on `doba L30`:
                         all → no filter; sold → Doba L30 > 0; zero → Doba L30 = 0. --}}
                    <select id="sold-filter" class="form-select form-select-sm" style="width:100px;"
                            title="Filter by Doba L30 sold quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>

                    <select id="pl30-trend-filter" class="form-select form-select-sm" style="width:110px;"
                            title="PD L30 arrow: Up = PD L30 &gt; L30, Down = PD L30 &lt; L30, Equal = same">
                        <option value="all" selected>PD L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>

                    <!-- DIL Filter -->
                    <div class="dropdown manual-dropdown-container">
                        <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="dilFilterDropdown"
                                data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="status-circle default"></span> DIL%
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="dilFilterDropdown">
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="all">
                                    <span class="status-circle default"></span> All DIL</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="red">
                                    <span class="status-circle red"></span> Red (&lt;25%)</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="green">
                                    <span class="status-circle green"></span> Green (25–50%)</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="pink">
                                    <span class="status-circle pink"></span> Pink (50%+)</a></li>
                        </ul>
                    </div>

                    <select id="nroi-filter" class="form-select form-select-sm" style="width:100px;"
                            title="NROI% — same bands as the NROI% colours">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>
                    <select id="npft-filter" class="form-select form-select-sm" style="width:100px;"
                            title="NPFT% — same bands as the NPFT% colours">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>

                    <select id="roi-filter" class="form-select form-select-sm" style="width:100px;">
                        <option value="all">ROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-75">40–75%</option>
                        <option value="75-125">75–125%</option>
                        <option value="gt125">125%+</option>
                    </select>

                    <button type="button" id="export-csv-btn" class="btn btn-sm btn-success"
                            title="Export CSV" aria-label="Export CSV">
                        <i class="fas fa-download"></i>
                    </button>
                    <div class="dropdown">
                        <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button"
                                data-bs-toggle="dropdown" id="column-visibility-btn"
                                title="Show / hide columns" aria-label="Show / hide columns">
                            <i class="fas fa-columns"></i>
                        </button>
                        <div class="dropdown-menu" id="column-dropdown-menu" style="max-height: 300px; overflow-y: auto;">
                            <button class="dropdown-item" id="show-all-columns-btn">Show All Columns</button>
                            <div class="dropdown-divider"></div>
                        </div>
                    </div>
                    {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view) --}}
                    <div class="btn-group">
                        <button type="button" id="doba-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                            <i class="fas fa-percent"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" id="doba-price-pct-dropdown">
                            <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                        </ul>
                    </div>
                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'doba'])
                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'doba'])
                    <button id="push-to-doba-btn" class="btn btn-sm btn-primary" style="display: none;">
                        <i class="fas fa-upload"></i> Push to Doba
                    </button>
                    <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Parent" autocomplete="off">
                    <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="SKU" autocomplete="off">
                </div>

            </div>
            <div class="card-body" style="padding: 0;">
                <!-- Discount Input Box (shown when SKUs are selected) -->
                <div id="discount-input-container" class="p-2 bg-light border-bottom" style="display: none;">
                    <div class="d-flex align-items-center gap-2">
                        <span id="doba-discount-type-block" class="d-flex align-items-center gap-2">
                            <label class="mb-0 fw-bold">Type:</label>
                            <select id="discount-type-select" class="form-select form-select-sm" style="width: 130px;">
                                <option value="percentage">Percentage</option>
                                <option value="value">Value ($)</option>
                            </select>
                        </span>
                        <label class="mb-0 fw-bold" id="discount-input-label">Value:</label>
                        <input type="number" id="discount-percentage-input" class="form-control form-control-sm" 
                            placeholder="Enter percentage" step="0.01" min="0"
                            style="width: 150px; display: inline-block;">
                        <button id="apply-discount-btn" class="btn btn-sm btn-primary">
                            <i class="fas fa-check"></i> Apply
                        </button>
                        <button id="clear-sprice-selected-btn" class="btn btn-sm btn-danger">
                            <i class="fa fa-eraser"></i> Clear SPRICE
                        </button>
                        <button id="sugg-amz-30-btn" class="btn btn-sm btn-warning">
                            <i class="fab fa-amazon"></i> SUGG AMZ - 30%
                        </button>
                        <button id="sugg-amz-25-btn" class="btn btn-sm btn-info">
                            <i class="fab fa-amazon"></i> SUGG AMZ - 25%
                        </button>
                        <span id="selected-skus-count" class="text-muted ms-2"></span>
                    </div>
                </div>
                <div id="doba-table-wrapper" style="height: calc(100vh - 160px); display: flex; flex-direction: column;">
                    <div id="doba-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Links Modal -->
    <div class="modal fade" id="dobaEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="dobaEditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="dobaSellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="dobaBuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="dobaSaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'doba'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'doba'])
@endsection

@section('script-bottom')
    <script>
        // A clearance SKU is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in both modes; the cell shows the price and a red C.
        window.CH_CLEARANCE_KEEPS_RULES = true;
        const COLUMN_VIS_KEY = "doba_tabulator_column_visibility";
        /**
         * Server-persisted column visibility, same pattern as /ebay3-tabulator-view.
         * Toggling a checkbox in the "Columns" dropdown POSTs to
         * /tabulator-column-visibility with this channel so the user's
         * choices survive page reloads. Channel is distinct from the
         * without-ship page so the two pages can keep different column layouts.
         */
        const TABULATOR_COLUMN_VISIBILITY_URL = '/tabulator-column-visibility';
        const TABULATOR_COLUMN_CHANNEL = 'doba_tabulator';
        // Doba take-home margin = the Doba % on the Marketplace % page (never hard-coded).
        const DOBA_MARGIN = (function () { const p = {{ (float) ($dobaPercentage ?? 95) }} / 100; return p > 0 ? p : 0.95; })();
        function dobaEscapeHtml(s) {
            if (s == null || s === undefined) return '';
            return String(s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }
        function dobaAttrEscape(s) {
            if (s == null || s === undefined) return '';
            return String(s)
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }
        let table = null; // Global table reference
        let allTableData = [];
        let decreaseModeActive = false; // Track decrease mode state
        let increaseModeActive = false; // Track increase mode state
        let samePriceModeActive = false;
        let targetSnroiModeActive = false; // Prc Mode: S PRC set so SNROI% = typed target
        let targetSgroiModeActive = false; // Prc Mode: S PRC set so SGROI% = typed target
        let selectedSkus = new Set(); // Track selected SKUs across all pages
        window.AnalyticsPricePush?.useGrid(selectedSkus, d => dobaDisplayedSprice(d));
        let discVsAmzFilterActive = false; // Track DISC VS AMZ filter state
        let priceGtLmpFilterActive = false;
        let priceLt80LmpFilterActive = false;
        let blueTriangleFilterActive = false;

        function isDobaParentRow(row) {
            if (!row) return false;
            if (row.is_parent === true) return true;
            const sku = String(row['(Child) sku'] || row.SKU || row.sku || '').toUpperCase();
            return sku.includes('PARENT');
        }

        let dobaParentRowByKey = {};

        function dobaNormalizeParentKey(val) {
            return String(val == null ? '' : val).trim().replace(/^PARENT\s+/i, '').trim().toUpperCase();
        }

        function dobaParentKey(row) {
            if (!row) return '';
            if (isDobaParentRow(row)) {
                return dobaNormalizeParentKey(row.Parent || row['(Child) sku'] || row.SKU || '');
            }
            return dobaNormalizeParentKey(row.Parent);
        }

        function dobaRollupParentRows(rows) {
            dobaParentRowByKey = {};
            const kidsByParent = {};
            (rows || []).forEach(function(r) {
                if (!r || isDobaParentRow(r)) return;
                const k = dobaParentKey(r);
                if (!k) return;
                (kidsByParent[k] = kidsByParent[k] || []).push(r);
            });
            const sumFields = ['INV', 'shopify_inv', 'L30', 'doba L30', 'doba L60', 'doba L45', 'quantity_l7', 'quantity_l7_prev', 's_l30', 'Profit', 'T_COGS', 'Sales L30'];
            const avgFields = ['doba Price', 'self_pick_price', 'standard_price', 'sprice', 's_self_pick', 'Roi', 'NPFT_pct', 'PFT_percentage', 'msrp', 'map', 'amazon_price', 'l30_avg_price', 'l60_avg_price', 'spft', 'sroi', 'snroi'];
            (rows || []).forEach(function(r) {
                if (!r || !isDobaParentRow(r)) return;
                const k = dobaParentKey(r);
                if (k) dobaParentRowByKey[k] = r;
                const kids = kidsByParent[k] || [];
                if (!kids.length) return;
                sumFields.forEach(function(f) {
                    r[f] = kids.reduce(function(s, x) { return s + (parseFloat(x[f]) || 0); }, 0);
                });
                avgFields.forEach(function(f) {
                    const used = kids.filter(function(x) { return (parseFloat(x[f]) || 0) !== 0; });
                    const src = used.length ? used : kids;
                    r[f] = src.length
                        ? src.reduce(function(s, x) { return s + (parseFloat(x[f]) || 0); }, 0) / src.length
                        : 0;
                });
                const shopInv = parseFloat(r.shopify_inv) || 0;
                const ovL30 = parseFloat(r.L30) || 0;
                r.ov_dil = shopInv > 0 ? ovL30 / shopInv : 0;
                r['Dil%'] = r.ov_dil * 100;
                const l30 = parseFloat(r['doba L30']) || 0;
                const l60 = parseFloat(r['doba L60']) || 0;
                r.growth_percent = l60 > 0 ? ((l30 - l60) / l60) * 100 : (l30 > 0 ? 100 : 0);
                if ((parseFloat(r['doba Price']) || 0) > 0 && (parseFloat(r.amazon_price) || 0) > 0) {
                    r.disc_vs_amz = (parseFloat(r['doba Price']) / parseFloat(r.amazon_price) * 100) - 100;
                }
            });
            return rows;
        }

        function dobaParentAwareCmp(aRow, bRow, field, isNum) {
            const da = aRow && typeof aRow.getData === 'function' ? aRow.getData() : (aRow || {});
            const db = bRow && typeof bRow.getData === 'function' ? bRow.getData() : (bRow || {});
            if (isNum) {
                // Numeric columns sort strictly by each row's own value. Grouping children under their parent's
                // average made low-to-high show negative, then positive, then negative again.
                // Sort by what the cell displays. SPRICE / S Pick Price show a live saved value, not the raw loaded field.
                const shown = function(d) {
                    if (!isDobaParentRow(d) && typeof dobaDisplayedSprice === 'function') {
                        if (field === 'sprice') {
                            const s = dobaDisplayedSprice(d);
                            return s > 0 ? s : d[field];
                        }
                        if (field === 's_self_pick') {
                            const s = dobaDisplayedSprice(d) || parseFloat(d.sprice) || 0;
                            const sh = parseFloat(d.Ship_productmaster) || 0;
                            return s > 0 ? Math.max(0, s - sh) : 0;
                        }
                    }
                    return d[field];
                };
                const na = parseFloat(shown(da));
                const nb = parseFloat(shown(db));
                const fa = isFinite(na) ? na : 0;
                const fb = isFinite(nb) ? nb : 0;
                if (fa !== fb) return fa - fb;
                if (!!da.is_parent !== !!db.is_parent) return da.is_parent ? -1 : 1;
                return String(da['(Child) sku'] || '').localeCompare(String(db['(Child) sku'] || ''), undefined, { numeric: true, sensitivity: 'base' });
            }
            const ka = dobaParentKey(da);
            const kb = dobaParentKey(db);
            const parentVal = function(row, key) {
                const parent = key ? dobaParentRowByKey[key] : null;
                const src = parent || row;
                if (field === '(Child) sku') return key || String(row[field] || '');
                return src[field];
            };
            if (isNum) {
                const va = parseFloat(parentVal(da, ka)) || 0;
                const vb = parseFloat(parentVal(db, kb)) || 0;
                if (va !== vb) return va - vb;
            } else {
                const va = String(parentVal(da, ka) || '');
                const vb = String(parentVal(db, kb) || '');
                const c = va.localeCompare(vb, undefined, { numeric: true, sensitivity: 'base' });
                if (c) return c;
            }
            if (!!da.is_parent !== !!db.is_parent) return da.is_parent ? -1 : 1;
            if (isNum) return (parseFloat(da[field]) || 0) - (parseFloat(db[field]) || 0);
            return String(da[field] || '').localeCompare(String(db[field] || ''), undefined, { numeric: true, sensitivity: 'base' });
        }

        function dobaNumberSorter(a, b, aRow, bRow, column) {
            const field = (column && typeof column.getField === 'function') ? column.getField() : '';
            return dobaParentAwareCmp(aRow, bRow, field, true);
        }

        function dobaSkuSorter(a, b, aRow, bRow) {
            return dobaParentAwareCmp(aRow, bRow, '(Child) sku', false);
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'doba'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'doba'])
        @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
        @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'doba', 'temuRuleLiveLabel' => 'PRICE'])
        /** Saved S PRC (what the server holds). */
        function dobaSavedSprice(data) {
            if (!data || isDobaParentRow(data)) return 0;
            if (typeof chPromoTableSprice === 'function') {
                const saved = Number(chPromoTableSprice(data)) || 0;
                if (saved > 0) return saved;
            }
            if (typeof chPromoSavedOrLiveSprice === 'function') {
                return Number(chPromoSavedOrLiveSprice(data)) || 0;
            }
            return parseFloat(data.sprice != null ? data.sprice : data.SPRICE) || 0;
        }
        function dobaSpriceRule() {
            return (typeof window.spriceActiveRule === 'function') ? window.spriceActiveRule() : 'std';
        }
        /** Sprc Dil price before the Std Prc maximum: Dil slab + Diff points, with Ship. 0 when the rule gives none. */
        function dobaDilRawSprice(data) {
            if (typeof ebayDilGroiMetaForRow !== 'function') return 0;
            const meta = ebayDilGroiMetaForRow(data);
            const n = meta ? Number(meta.rawSprc > 0 ? meta.rawSprc : meta.sprc) : 0;
            return n > 0 ? Math.round(n * 100) / 100 : 0;
        }
        /** Doba has no LMP data, so no LMP rule applies on this page. */
        function dobaRowLmp() { return 0; }
        /** No A Price / Amz cap on Doba. */
        function dobaAmzPrice() { return 0; }
        /** Sprc Dil switch ON: the Dil price (Dil slab + Diff points) with Std Prc as the maximum. No LMP cap. */
        function dobaCapDilSprice(data, raw) {
            let out = Math.round((parseFloat(raw) || 0) * 100) / 100;
            if (!(out > 0)) return 0;
            const std = parseFloat(data && (data.STANDARD_PRICE != null ? data.STANDARD_PRICE : data.standard_price)) || 0;
            if (std > 0 && out > std + 0.0001) out = Math.round(std * 100) / 100;
            return out;
        }
        /** The rule price of the ON switch, with its caps, worked out live. 0 while the rules are loading or the row has none. */
        /** SKUs cleared with the Clear SPRICE button stay blank until reload or a rule switch (the switch script empties the Set). Upper-case SKU keys. */
        window.amzSpriceClearedSkus = window.amzSpriceClearedSkus || new Set();
        function dobaSpriceIsCleared(data) {
            if (!data || !window.amzSpriceClearedSkus || window.amzSpriceClearedSkus.size === 0) return false;
            return window.amzSpriceClearedSkus.has(String(data['(Child) sku'] || '').trim().toUpperCase());
        }
        function dobaLiveRuleSprice(data) {
            if (!data || isDobaParentRow(data)) return 0;
            if (dobaSpriceIsCleared(data)) return 0;
            try {
                // Both switches OFF: no rule prices anything, the saved S PRC stays as it is.
                if (dobaSpriceRule() === 'none') return 0;
                // Clearance (Inv days clearance = YES): only the Clearance Target NROI% prices it, in either mode. No Diff or Std rule.
                if (window.chStdIsClearance && window.chStdIsClearance(data)) {
                    return typeof window.ebayClearancePriceForRow === 'function' ? (Number(window.ebayClearancePriceForRow(data)) || 0) : 0;
                }
                if (dobaSpriceRule() === 'dil') {
                    if (window._ebayDilRulesLoaded !== true) return 0;
                    const raw = dobaDilRawSprice(data);
                    return raw > 0 ? dobaCapDilSprice(data, raw) : 0;
                }
                if (window.__chStdSettled !== true) return 0;
                if (typeof window.chStdPriceForRow === 'function') {
                    const std = Number(window.chStdPriceForRow(data)) || 0;
                    if (std > 0) return Math.round(std * 100) / 100;
                }
            } catch (e) { /* rules not loaded yet */ }
            return 0;
        }
        window.dobaLiveRuleSprice = dobaLiveRuleSprice;
        /** Live rule price first (so a switch or rule edit repaints at once), else the saved S PRC. */
        function dobaDisplayedSprice(data) {
            if (!data || isDobaParentRow(data)) return 0;
            // Set by hand in the Price Increase modal: shown exactly as saved (the live rule price must not repaint it)
            if (data.sprice_manual && dobaSavedSprice(data) > 0) return dobaSavedSprice(data);
            const live = dobaLiveRuleSprice(data);
            if (live > 0) return live;
            return dobaSavedSprice(data);
        }
        const dobaShownSprice = dobaDisplayedSprice;
        /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
        function dobaDiffCfgNow() {
            const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
            return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
        }
        /** Std Diff % = (Std Prc - Price) / Price x 100, same as /amazon-tabulator-view. null when either is missing. */
        function dobaStdPrcDiffPct(rowData) {
            if (!rowData || isDobaParentRow(rowData)) return null;
            const std = parseFloat(rowData.STANDARD_PRICE != null ? rowData.STANDARD_PRICE : rowData.standard_price) || 0;
            const price = parseFloat(rowData['doba Price']) || 0;
            if (!(std > 0) || !(price > 0)) return null;
            return ((std - price) / price) * 100;
        }
        /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
        function dobaRenderStdPrcDiff(el, rowData) {
            const pct = dobaStdPrcDiffPct(rowData);
            let html = '';
            let bg = '';
            let color = '';
            if (pct !== null) {
                if (pct > dobaDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
        // The Sprc Dil Diff rule reads Std Prc and the Doba price from these two columns.
        window.ebayDiffStdPrice = function(d) { return parseFloat(d && (d.STANDARD_PRICE != null ? d.STANDARD_PRICE : d.standard_price)) || 0; };
        window.ebayDiffLivePrice = function(d) { return parseFloat(d && d['doba Price']) || 0; };
        /** Repaint every S PRC dependent cell from the rule now ON (switch, or a rule edit). No row writes, no scroll jump. */
        function dobaRefreshSpriceCells() {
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
        window.dobaRefreshSpriceCells = dobaRefreshSpriceCells;
        // Switch Sprc Dil <-> Std prc vs dil: repaint at once from the ON rule. The server saves the same S PRC right after the response.
        window.spriceOnRuleSwitched = function() { dobaRefreshSpriceCells(); };
        // A Sprc Dil edit (slab, Diff) was saved: the cells repaint from the new rule; the server saves it too.
        window.ebayOnDilRulesSaved = function() { dobaRefreshSpriceCells(); };
        // Rules and the clearance list finish loading after the first paint: repaint once so no S PRC stays blank.
        $(document).on('chStd:settled', function() { dobaRefreshSpriceCells(); });
        function dobaAdsPercentForNet() {
            if (typeof ebayDilAdsPct === 'function') {
                const n = parseFloat(ebayDilAdsPct());
                if (isFinite(n) && n > 0) return n;
            }
            return 0;
        }
        function dobaSnpftDollars(row) {
            const sprice = dobaDisplayedSprice(row);
            if (!(sprice > 0)) return null;
            const lp = parseFloat(row && row.LP_productmaster) || 0;
            const ship = parseFloat(row && row.Ship_productmaster) || 0;
            return (sprice * DOBA_MARGIN) - ship - lp - (sprice * (dobaAdsPercentForNet() / 100));
        }
        function dobaSgroiPercent(row) {
            if (!row || isDobaParentRow(row)) {
                const n = parseFloat(row && row.sroi);
                return isFinite(n) ? n : null;
            }
            const sprice = dobaDisplayedSprice(row);
            const lp = parseFloat(row && row.LP_productmaster) || 0;
            const ship = parseFloat(row && row.Ship_productmaster) || 0;
            if (!(sprice > 0) || !(lp > 0)) return null;
            return ((sprice * DOBA_MARGIN) - ship - lp) / lp * 100;
        }
        /** Back-solve S PRC so SNROI (Dil + CVR Target NROI) matches. */
        function chPromoSpriceFromTargetRoi(d, roiPct) {
            const lp = parseFloat(d && (d.LP_productmaster != null ? d.LP_productmaster : d.lp)) || 0;
            if (!(lp > 0)) return 0;
            const ship = parseFloat(d && (d.Ship_productmaster != null ? d.Ship_productmaster : d.ship)) || 0;
            const roi = isFinite(Number(roiPct)) ? Number(roiPct) : 0;
            const ads = dobaAdsPercentForNet();
            const denom = DOBA_MARGIN - (ads / 100);
            if (!(denom > 0)) return 0;
            const price = (lp * (1 + roi / 100) + ship) / denom;
            return (isFinite(price) && price > 0) ? Math.round(price * 100) / 100 : 0;
        }
        window.chPromoSpriceFromTargetRoi = chPromoSpriceFromTargetRoi;
        /**
         * Prc Mode target: exact S PRC (to the cent) that makes SGROI% or SNROI% equal the target.
         *   SGROI% = (S × margin − Ship − LP) ÷ LP,  SNROI% = SGROI% − Ads% × S ÷ LP
         */
        function dobaPriceForTargetRoi(d, targetPct, kind) {
            const t = parseFloat(targetPct);
            const lp = parseFloat(d && (d.LP_productmaster != null ? d.LP_productmaster : d.lp)) || 0;
            if (!isFinite(t) || !(lp > 0)) return 0;
            const ship = parseFloat(d && (d.Ship_productmaster != null ? d.Ship_productmaster : d.ship)) || 0;
            const adsFrac = (kind === 'snroi') ? (dobaAdsPercentForNet() / 100) : 0;
            const denom = DOBA_MARGIN - adsFrac;
            if (!(denom > 0)) return 0;
            const price = (lp * (1 + t / 100) + ship) / denom;
            return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
        }
        /** Dil + CVR Target NROI when S PRC is the Dil price (not LMP capped). */
        function dobaSnroiFromRule(row) {
            if (!row || isDobaParentRow(row)) return null;
            if (typeof ebayDilGroiTargetGroi !== 'function') return null;
            const rule = ebayDilGroiTargetGroi(row);
            if (rule == null || !isFinite(rule)) return null;
            const meta = typeof ebayDilGroiMetaForRow === 'function' ? ebayDilGroiMetaForRow(row) : null;
            const sprice = dobaDisplayedSprice(row);
            if (meta && meta.lmpCapped) return null;
            if (meta && meta.sprc > 0 && sprice > 0
                && Math.round(sprice * 100) !== Math.round(Number(meta.sprc) * 100)) {
                return null;
            }
            return rule;
        }
        function dobaSnroiPercent(row) {
            const fromRule = dobaSnroiFromRule(row);
            if (fromRule != null) return fromRule;
            const snpft = dobaSnpftDollars(row);
            const lp = parseFloat(row && row.LP_productmaster) || 0;
            if (snpft == null || !(lp > 0)) return null;
            return (snpft / lp) * 100;
        }
        function dobaRowSpriceForAlert(data) {
            return dobaDisplayedSprice(data);
        }
        window.dobaDisplayedSprice = dobaDisplayedSprice;
        function dobaHasBlueTriangle(data) {
            if (isDobaParentRow(data)) return false;
            if (!(parseFloat(data && data.INV) > 0)) return false;
            const sprice = dobaRowSpriceForAlert(data);
            const price = parseFloat(data && data['doba Price']) || 0;
            return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
        }
        window.dobaHasBlueTriangle = dobaHasBlueTriangle;
        function dobaListingPriceEqualsSprice(data, spriceOverride) {
            const price = parseFloat(data && data['doba Price']) || 0;
            const sprice = spriceOverride != null
                ? (parseFloat(spriceOverride) || 0)
                : dobaRowSpriceForAlert(data);
            return price > 0 && sprice > 0 && Math.round(price * 100) === Math.round(sprice * 100);
        }
        function syncDobaTriangleBadgeState() {
            $('#doba-blue-triangle-badge').css({
                outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: blueTriangleFilterActive ? '2px' : ''
            });
        }

        $(document).ready(function() {

            (function initDwsImageHoverPreview() {
                const popup = document.createElement('img');
                popup.id = 'dws-img-hover-preview';
                popup.alt = '';
                document.body.appendChild(popup);
                let moveRaf = false;
                let clientX = 0;
                let clientY = 0;
                function positionPopup() {
                    popup.style.top = (clientY + 16) + 'px';
                    popup.style.left = (clientX + 16) + 'px';
                }
                $(document).on('mouseenter', '#doba-table .dws-img-hover-wrap', function (e) {
                    const sm = this.querySelector('.dws-thumb-sm');
                    if (!sm || !sm.getAttribute('src')) return;
                    popup.src = sm.src;
                    popup.style.display = 'block';
                    clientX = e.clientX;
                    clientY = e.clientY;
                    positionPopup();
                });
                $(document).on('mousemove', '#doba-table .dws-img-hover-wrap', function (e) {
                    if (popup.style.display !== 'block') return;
                    clientX = e.clientX;
                    clientY = e.clientY;
                    if (moveRaf) return;
                    moveRaf = true;
                    requestAnimationFrame(function () {
                        moveRaf = false;
                        positionPopup();
                    });
                });
                $(document).on('mouseleave', '#doba-table .dws-img-hover-wrap', function () {
                    popup.style.display = 'none';
                });
            })();

            $(document).on('click', '.dws-copy-sku', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const text = $(this).attr('data-sku');
                if (text == null || text === '') return;
                const done = function() {
                    showToast('success', 'Copied: ' + text);
                };
                const fail = function() {
                    showToast('danger', 'Could not copy to clipboard');
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done).catch(function() {
                        const ta = document.createElement('textarea');
                        ta.value = text;
                        ta.style.position = 'fixed';
                        ta.style.left = '-9999px';
                        document.body.appendChild(ta);
                        ta.select();
                        try {
                            document.execCommand('copy');
                            done();
                        } catch (err) {
                            fail();
                        }
                        document.body.removeChild(ta);
                    });
                } else {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.style.position = 'fixed';
                    ta.style.left = '-9999px';
                    document.body.appendChild(ta);
                    ta.select();
                    try {
                        document.execCommand('copy');
                        done();
                    } catch (err) {
                        fail();
                    }
                    document.body.removeChild(ta);
                }
            });

            // SKU Search functionality
            // Discount type dropdown change handler
            $('#discount-type-select').on('change', function() {
                if (samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) {
                    return;
                }
                const type = $(this).val();
                const $input = $('#discount-percentage-input');
                
                if (type === 'percentage') {
                    $input.attr('placeholder', 'Enter percentage');
                    $input.attr('max', '100');
                } else {
                    $input.attr('placeholder', 'Enter value');
                    $input.removeAttr('max');
                }
            });

            function syncDobaDiscountBarForMode() {
                const $inp = $('#discount-percentage-input');
                if (samePriceModeActive) {
                    $('#doba-discount-type-block').addClass('d-none');
                    $('#discount-input-label').text('Price ($):');
                    $inp.attr('placeholder', 'Enter SPRICE for all selected');
                    $inp.removeAttr('max');
                } else if (targetSnroiModeActive || targetSgroiModeActive) {
                    $('#doba-discount-type-block').addClass('d-none');
                    $('#discount-input-label').text('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):');
                    $inp.attr('placeholder', 'e.g. 25 (can be negative)');
                    $inp.removeAttr('max');
                } else {
                    $('#doba-discount-type-block').removeClass('d-none');
                    $('#discount-input-label').text('Value:');
                    const type = $('#discount-type-select').val();
                    if (type === 'percentage') {
                        $inp.attr('placeholder', 'Enter percentage');
                        $inp.attr('max', '100');
                    } else {
                        $inp.attr('placeholder', 'Enter value');
                        $inp.removeAttr('max');
                    }
                }
            }

            // Prc Mode dropdown button look (same as /amazon-tabulator-view)
            function dobaPrcModeBtnUi($btn) {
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

            function syncDobaPriceModeUi() {
                const $btn = $('#doba-price-mode-btn');
                const selectColumn = table.getColumn('_select');
                syncDobaDiscountBarForMode();
                dobaPrcModeBtnUi($btn);
                if (decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) {
                    selectColumn.show();
                    return;
                }
                selectColumn.hide();
                selectedSkus.clear();
                $('.sku-select-checkbox').prop('checked', false);
                $('#select-all-checkbox').prop('checked', false);
                $('#discount-input-container').hide();
                updateSelectedCount();
            }

            $(document).on('click', '#doba-price-pct-dropdown a[data-mode]', function(e) {
                e.preventDefault();
                const mode = $(this).data('mode');
                decreaseModeActive = (mode === 'decrease');
                increaseModeActive = (mode === 'increase');
                samePriceModeActive = (mode === 'same');
                targetSnroiModeActive = (mode === 'target_snroi');
                targetSgroiModeActive = (mode === 'target_sgroi');
                $('#discount-percentage-input').val('');
                syncDobaPriceModeUi();
            });

            // Checkbox change handler - track selected SKUs
            $(document).on('change', '.sku-select-checkbox', function() {
                const sku = $(this).data('sku');
                const isChecked = $(this).prop('checked');
                
                if (isChecked) {
                    selectedSkus.add(sku);
                } else {
                    selectedSkus.delete(sku);
                }
                
                updateSelectedCount();
                updateSelectAllCheckbox();
                updatePushButtonVisibility(); // Update push button count when selection changes
            });

            // Update selected count and discount input visibility
            function updateSelectedCount() {
                window.AnalyticsPricePush?.setSelection(selectedSkus);
                const selectedCount = selectedSkus.size;
                
                if (selectedCount > 0) {
                    $('#discount-input-container').show();
                    $('#selected-skus-count').text(`(${selectedCount} SKU${selectedCount > 1 ? 's' : ''} selected)`);
                } else {
                    $('#discount-input-container').hide();
                }
            }

            // Update select all checkbox state based on current selections
            function updateSelectAllCheckbox() {
                if (!table) return;
                
                // Get all filtered data (excluding parent rows)
                const filteredData = table.getData('active').filter(row => !row.is_parent);
                
                if (filteredData.length === 0) {
                    $('#select-all-checkbox').prop('checked', false);
                    return;
                }
                
                // Get all filtered SKUs
                const filteredSkus = new Set(filteredData.map(row => row['(Child) sku']).filter(sku => sku));
                
                // Check if all filtered SKUs are selected
                const allFilteredSelected = filteredSkus.size > 0 && 
                    Array.from(filteredSkus).every(sku => selectedSkus.has(sku));
                
                $('#select-all-checkbox').prop('checked', allFilteredSelected);
            }

            // Select All checkbox handler
            $(document).on('change', '#select-all-checkbox', function() {
                const isChecked = $(this).prop('checked');
                
                // Get all filtered data (excluding parent rows)
                const filteredData = table.getData('active').filter(row => !row.is_parent);
                
                // Add or remove all filtered SKUs from the selected set
                filteredData.forEach(row => {
                    const sku = row['(Child) sku'];
                    if (sku) {
                        if (isChecked) {
                            selectedSkus.add(sku);
                        } else {
                            selectedSkus.delete(sku);
                        }
                    }
                });
                
                // Update all visible checkboxes
                $('.sku-select-checkbox').each(function() {
                    const sku = $(this).data('sku');
                    $(this).prop('checked', selectedSkus.has(sku));
                });
                
                updateSelectedCount();
                updatePushButtonVisibility(); // Update push button count when select all changes
            });

            /** Same as eBay: persist SPRICE = 0, then insert the rule price. */
            function dobaPersistClearThenSave(sku, fill, row) {
                const token = $('meta[name="csrf-token"]').attr('content');
                let fillPrice = Number(fill && fill.sprice != null ? fill.sprice : fill);
                const fillData = (fill && typeof fill === 'object')
                    ? fill
                    : { sprice: fillPrice };
                if (row && fillPrice > 0 && typeof chPromoFinalSpriceToSave === 'function') {
                    const capped = Number(chPromoFinalSpriceToSave(row.getData(), fillPrice));
                    if (capped > 0) {
                        fillPrice = capped;
                        fillData.sprice = capped;
                    }
                }
                if (!(fillPrice > 0)) {
                    return $.ajax({
                        url: '/doba/save-sprice',
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': token },
                        data: Object.assign({ sku: sku, _token: token }, fillData)
                    });
                }
                if (row && typeof row.update === 'function') {
                    row.update({ sprice: 0, s_self_pick: 0, spft: 0, sroi: 0 });
                    try { row.reformat(); } catch (e) { /* ignore */ }
                }
                const deferred = $.Deferred();
                const wipe = $.ajax({
                    url: '/doba/save-sprice',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': token },
                    data: {
                        sku: sku,
                        sprice: 0,
                        spft_percent: 0,
                        sroi_percent: 0,
                        s_self_pick: 0,
                        _token: token
                    }
                });
                wipe.always(function() {
                    if (row && typeof row.update === 'function') {
                        const restore = { sprice: fillPrice };
                        if (fillData.spft_percent != null) restore.spft = Number(fillData.spft_percent);
                        if (fillData.sroi_percent != null) restore.sroi = Number(fillData.sroi_percent);
                        if (fillData.s_self_pick != null) restore.s_self_pick = Number(fillData.s_self_pick);
                        row.update(restore);
                        try { row.reformat(); } catch (e) { /* ignore */ }
                    }
                    $.ajax({
                        url: '/doba/save-sprice',
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': token },
                        data: Object.assign({ sku: sku, _token: token }, fillData)
                    }).done(function(res) {
                        deferred.resolve(res);
                    }).fail(function(xhr) {
                        deferred.reject(xhr);
                    });
                });
                return deferred.promise();
            }

            // Apply Discount/Increase Button
            $('#apply-discount-btn').on('click', function() {
                const $applyBtn = $(this);

                if (selectedSkus.size === 0) {
                    showToast('danger', 'Please select at least one SKU');
                    return;
                }

                if (!decreaseModeActive && !increaseModeActive && !samePriceModeActive && !targetSnroiModeActive && !targetSgroiModeActive) {
                    showToast('danger', 'Pick a Prc Mode (Decrease, Increase, Same Price, Target SNROI% or Target SGROI%)');
                    return;
                }

                if (samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) {
                    const isTargetMode = targetSnroiModeActive || targetSgroiModeActive;
                    const targetKind = targetSnroiModeActive ? 'snroi' : 'sgroi';
                    const inputValue = parseFloat($('#discount-percentage-input').val());
                    if (isNaN(inputValue) || (!isTargetMode && inputValue < 0)) {
                        showToast('danger', isTargetMode ? 'Please enter the target %' : 'Please enter a valid price');
                        return;
                    }
                    const fixedPrice = isTargetMode ? 0 : parseFloat(inputValue.toFixed(2));
                    const skusToProcess = Array.from(selectedSkus);
                    let currentIndex = 0;
                    let successCount = 0;
                    let errorCount = 0;
                    $applyBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Applying...');

                    function processNextSamePrice() {
                        if (currentIndex >= skusToProcess.length) {
                            $applyBtn.prop('disabled', false).html('<i class="fas fa-check"></i> Apply');
                            if (successCount > 0) {
                                showToast('success', isTargetMode
                                    ? `Target ${targetSnroiModeActive ? 'SNROI' : 'SGROI'} ${inputValue}% applied to ${successCount} SKU(s)`
                                    : `Same price $${fixedPrice.toFixed(2)} applied to ${successCount} SKU(s)`);
                            }
                            if (errorCount > 0) {
                                showToast('warning', `${errorCount} SKU(s) could not be updated`);
                            }
                            updatePushButtonVisibility();
                            return;
                        }
                        const sku = skusToProcess[currentIndex];
                        let row = null;
                        table.getRows().forEach(r => {
                            if (r.getData()['(Child) sku'] === sku) {
                                row = r;
                            }
                        });
                        if (!row || row.getData().is_parent) {
                            errorCount++;
                            currentIndex++;
                            setTimeout(processNextSamePrice, 50);
                            return;
                        }
                        const rowData = row.getData();
                        // Target modes: exact S PRC that makes SNROI% / SGROI% equal the typed target
                        const newPrice = isTargetMode ? dobaPriceForTargetRoi(rowData, inputValue, targetKind) : fixedPrice;
                        if (isTargetMode && !(newPrice > 0)) {
                            errorCount++;
                            currentIndex++;
                            setTimeout(processNextSamePrice, 50);
                            return;
                        }
                        const ship = parseFloat(rowData.Ship_productmaster) || 0;
                        const selfPickValue = parseFloat(Math.max(0, newPrice - ship).toFixed(2));
                        row.update({ apply_status: 'applying' });
                        const lp = parseFloat(rowData.LP_productmaster) || 0;
                        let spftValue = 0;
                        let sroiValue = 0;
                        if (newPrice > 0 && lp > 0) {
                            spftValue = ((newPrice * DOBA_MARGIN) - ship - lp) / newPrice * 100;
                            sroiValue = ((newPrice * DOBA_MARGIN) - ship - lp) / lp * 100;
                        }
                        dobaPersistClearThenSave(sku, {
                            sprice: newPrice,
                            spft_percent: spftValue.toFixed(2),
                            sroi_percent: sroiValue.toFixed(2),
                            s_self_pick: selfPickValue
                        }, row)
                        .done(function() {
                            row.update({
                                sprice: newPrice,
                                'doba Price': isTargetMode ? rowData['doba Price'] : newPrice,
                                s_self_pick: selfPickValue,
                                spft: spftValue,
                                sroi: sroiValue,
                                apply_status: 'applied'
                            });
                            successCount++;
                            currentIndex++;
                            setTimeout(processNextSamePrice, 100);
                        })
                        .fail(function(xhr) {
                            console.error('Same price save error:', sku, xhr && xhr.responseText);
                            row.update({ apply_status: 'error' });
                            errorCount++;
                            currentIndex++;
                            setTimeout(processNextSamePrice, 100);
                        });
                    }
                    processNextSamePrice();
                    return;
                }

                const inputValue = parseFloat($('#discount-percentage-input').val());
                
                if (isNaN(inputValue) || inputValue < 0) {
                    showToast('danger', 'Please enter a valid positive number');
                    return;
                }

                const mode = increaseModeActive ? 'increase' : 'decrease';
                const discountType = $('#discount-type-select').val();
                let successCount = 0;
                let errorCount = 0;
                let totalToProcess = selectedSkus.size;
                const skusToProcess = Array.from(selectedSkus);
                let currentIndex = 0;
                
                // Disable button during processing
                $applyBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Applying...');
                
                // Process SKUs sequentially (like Amazon)
                function processNextSku() {
                    if (currentIndex >= skusToProcess.length) {
                        // All done
                        $('#apply-discount-btn').prop('disabled', false).html('<i class="fas fa-check"></i> Apply');
                        
                        if (successCount > 0) {
                            const action = mode === 'decrease' ? 'decreased' : 'increased';
                            showToast('success', `Successfully ${action} SPRICE for ${successCount} SKU(s)`);
                        }
                        if (errorCount > 0) {
                            showToast('warning', `${errorCount} SKU(s) could not be updated`);
                        }
                        
                        // DON'T clear selections - keep checkboxes checked like Amazon
                        // Update Push to Doba button visibility
                        updatePushButtonVisibility();
                        return;
                    }
                    
                    const sku = skusToProcess[currentIndex];
                    
                    // Find the row
                    let row = null;
                    table.getRows().forEach(r => {
                        if (r.getData()['(Child) sku'] === sku) {
                            row = r;
                        }
                    });
                    
                    if (row) {
                        const rowData = row.getData();
                        const currentPrice = parseFloat(rowData['doba Price']) || 0;
                        
                        if (currentPrice <= 0) {
                            row.update({ apply_status: 'error' });
                            errorCount++;
                            currentIndex++;
                            processNextSku();
                            return;
                        }
                        
                        // Show clock icon while processing
                        row.update({ apply_status: 'applying' });
                        
                        let newPrice;
                        if (discountType === 'percentage') {
                            const adjustmentAmount = currentPrice * (inputValue / 100);
                            newPrice = mode === 'decrease' 
                                ? currentPrice - adjustmentAmount 
                                : currentPrice + adjustmentAmount;
                        } else {
                            newPrice = mode === 'decrease' 
                                ? currentPrice - inputValue 
                                : currentPrice + inputValue;
                        }
                        
                        newPrice = Math.max(0, newPrice);
                        newPrice = parseFloat(newPrice.toFixed(2));
                        
                        // Calculate Self Pick Price = SPRICE - SHIP
                        const ship = parseFloat(rowData.Ship_productmaster) || 0;
                        const calculatedSelfPick = Math.max(0, newPrice - ship);
                        const selfPickValue = parseFloat(calculatedSelfPick.toFixed(2));
                        
                        // Calculate SPFT and SROI with new price
                        const lp = parseFloat(rowData.LP_productmaster) || 0;
                        
                        let spftValue = 0;
                        let sroiValue = 0;
                        if (newPrice > 0 && lp > 0) {
                            spftValue = ((newPrice * DOBA_MARGIN) - ship - lp) / newPrice * 100;
                            sroiValue = ((newPrice * DOBA_MARGIN) - ship - lp) / lp * 100;
                        }
                        
                        dobaPersistClearThenSave(sku, {
                            sprice: newPrice,
                            spft_percent: spftValue.toFixed(2),
                            sroi_percent: sroiValue.toFixed(2),
                            s_self_pick: selfPickValue
                        }, row)
                        .done(function() {
                            row.update({
                                sprice: newPrice,
                                s_self_pick: selfPickValue,
                                spft: spftValue,
                                sroi: sroiValue,
                                apply_status: 'applied'
                            });
                            successCount++;
                            currentIndex++;
                            setTimeout(processNextSku, 100);
                        })
                        .fail(function(xhr) {
                            console.error('Save error for SKU:', sku, xhr && xhr.responseText);
                            row.update({ apply_status: 'error' });
                            errorCount++;
                            currentIndex++;
                            setTimeout(processNextSku, 100);
                        });
                    } else {
                        errorCount++;
                        currentIndex++;
                        processNextSku();
                    }
                }
                
                // Start processing
                processNextSku();
            });

            // Allow Enter key to apply discount
            $('#discount-percentage-input').on('keypress', function(e) {
                if (e.which === 13) {
                    $('#apply-discount-btn').click();
                }
            });

            // Clear SPRICE for selected SKUs, save 0, then refill Sprc Dil (same as TikTok).
            function dobaApplyRuleSpriceToRow(row, price) {
                const d = row.getData() || {};
                const lp = parseFloat(d.LP_productmaster) || 0;
                const ship = parseFloat(d.Ship_productmaster) || 0;
                const spft = price > 0 ? ((price * DOBA_MARGIN) - ship - lp) / price * 100 : 0;
                const sroi = lp > 0 ? ((price * DOBA_MARGIN) - ship - lp) / lp * 100 : 0;
                const sPick = Math.max(0, +(price - ship).toFixed(2));
                const patch = (typeof chPromoSpricePatch === 'function')
                    ? chPromoSpricePatch(price)
                    : { sprice: price, SPRICE: price, has_custom_sprice: true };
                row.update(Object.assign({}, patch, {
                    sprice: price,
                    s_self_pick: sPick,
                    spft: spft,
                    sroi: sroi,
                    SPRICE_STATUS: 'applied',
                    push_status: null,
                    apply_status: 'applied',
                }));
            }

            $('#clear-sprice-selected-btn').on('click', function() {
                if (selectedSkus.size === 0) {
                    showToast('danger', 'Please select SKUs first');
                    return;
                }

                if (!confirm('Are you sure you want to clear SPRICE for ' + selectedSkus.size + ' selected SKU(s)?')) {
                    return;
                }

                // The S PRC cell repaints the live rule price when nothing is stored, so remember the cleared SKUs:
                // they stay blank (no refill from Sprc Dil / Std prc vs dil) until reload or the ON rule is switched.
                const clearedSet = window.amzSpriceClearedSkus || (window.amzSpriceClearedSkus = new Set());
                const items = [];
                selectedSkus.forEach(function(sku) {
                    const rows = table.searchRows('(Child) sku', '=', sku);
                    if (!rows.length) return;
                    const row = rows[0];
                    const key = String(sku).trim().toUpperCase();
                    clearedSet.add(key);
                    // Also the full-data copy the page re-reads when it redraws.
                    (allTableData || []).some(function(r) {
                        if (String((r && r['(Child) sku']) || '').trim().toUpperCase() !== key) return false;
                        r.sprice = 0; r.SPRICE = 0; r.has_custom_sprice = false; r.sprice_manual = false;
                        return true;
                    });
                    if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                    else {
                        row.update({ sprice: 0, spft: 0, sroi: 0, s_self_pick: 0, has_custom_sprice: false });
                    }
                    try { row.update({ sprice_manual: false, push_status: null }); } catch (e) { /* ignore */ }
                    try { row.reformat(); } catch (e) { /* ignore */ }
                    items.push({ row: row, sku: sku });
                });

                if (!items.length) return;

                const token = $('meta[name="csrf-token"]').attr('content');
                const zeros = items.map(function(i) {
                    return { sku: i.sku, sprice: 0, spft_percent: 0, sroi_percent: 0, s_self_pick: 0 };
                });
                $.ajax({
                    url: '/doba/save-sprice',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                    data: { updates: zeros, _token: token }
                }).done(function() {
                    showToast('success', 'SPRICE cleared for ' + items.length + ' SKU(s)');
                }).fail(function() {
                    showToast('danger', 'Failed to clear SPRICE data');
                }).always(function() {
                    if (typeof dobaRefreshSpriceCells === 'function') dobaRefreshSpriceCells();
                    if (typeof updatePushButtonVisibility === 'function') updatePushButtonVisibility();
                });
            });

            // SUGG AMZ - 30% button handler
            $('#sugg-amz-30-btn').on('click', function() {
                if (selectedSkus.size === 0) {
                    showToast('danger', 'Please select SKUs first');
                    return;
                }

                let appliedCount = 0;
                let noAmazonPriceCount = 0;

                selectedSkus.forEach(sku => {
                    const rows = table.searchRows("(Child) sku", "=", sku);
                    
                    if (rows.length > 0) {
                        const row = rows[0];
                        const rowData = row.getData();
                        const amazonPrice = parseFloat(rowData.amazon_price) || 0;
                        
                        if (amazonPrice === 0) {
                            noAmazonPriceCount++;
                            return; // Skip this SKU if no Amz price
                        }
                        
                        // Calculate suggested price: Amazon Price - 30%
                        const suggestedPrice = amazonPrice * 0.70;
                        const lp = parseFloat(rowData.LP_productmaster) || 0;
                        const ship = parseFloat(rowData.Ship_productmaster) || 0;
                        
                        // Calculate SPFT and SROI; S Pick = SPRICE − Ship
                        const spftValue = suggestedPrice > 0 ? ((suggestedPrice * DOBA_MARGIN) - ship - lp) / suggestedPrice * 100 : 0;
                        const sroiValue = lp > 0 ? (((suggestedPrice * DOBA_MARGIN) - ship - lp) / lp) * 100 : 0;
                        const selfPickValue = Math.max(0, parseFloat((suggestedPrice - ship).toFixed(2)));
                        
                        // Update row
                        row.update({
                            sprice: suggestedPrice.toFixed(2),
                            spft: spftValue.toFixed(2),
                            sroi: sroiValue.toFixed(2),
                            s_self_pick: selfPickValue.toFixed(2)
                        });
                        
                        row.reformat();
                        
                        dobaPersistClearThenSave(sku, {
                            sprice: suggestedPrice.toFixed(2),
                            spft_percent: spftValue.toFixed(2),
                            sroi_percent: sroiValue.toFixed(2),
                            s_self_pick: selfPickValue.toFixed(2),
                            push_status: null
                        }, row)
                        .done(function() {
                            console.log('Amz - 30% price applied for SKU:', sku);
                        })
                        .fail(function(xhr) {
                            console.error('Failed to save Amz - 30% price for SKU:', sku, xhr && xhr.responseText);
                        });
                        
                        appliedCount++;
                    }
                });

                if (appliedCount > 0) {
                    showToast('success', `Amz - 30% price applied to ${appliedCount} SKU(s)`);
                }
                if (noAmazonPriceCount > 0) {
                    showToast('warning', `${noAmazonPriceCount} SKU(s) skipped (no Amz price)`);
                }
            });

            // SUGG AMZ - 25% button handler
            $('#sugg-amz-25-btn').on('click', function() {
                if (selectedSkus.size === 0) {
                    showToast('danger', 'Please select SKUs first');
                    return;
                }

                let appliedCount = 0;
                let noAmazonPriceCount = 0;

                selectedSkus.forEach(sku => {
                    const rows = table.searchRows("(Child) sku", "=", sku);
                    
                    if (rows.length > 0) {
                        const row = rows[0];
                        const rowData = row.getData();
                        const amazonPrice = parseFloat(rowData.amazon_price) || 0;
                        
                        if (amazonPrice === 0) {
                            noAmazonPriceCount++;
                            return; // Skip this SKU if no Amz price
                        }
                        
                        // Calculate suggested price: Amazon Price - 25%
                        const suggestedPrice = amazonPrice * 0.75;
                        const lp = parseFloat(rowData.LP_productmaster) || 0;
                        const ship = parseFloat(rowData.Ship_productmaster) || 0;
                        
                        // Calculate SPFT and SROI
                        const spftValue = suggestedPrice > 0 ? ((suggestedPrice * DOBA_MARGIN) - ship - lp) / suggestedPrice * 100 : 0;
                        const sroiValue = lp > 0 ? (((suggestedPrice * DOBA_MARGIN) - ship - lp) / lp) * 100 : 0;
                        const selfPickValue = Math.max(0, parseFloat((suggestedPrice - ship).toFixed(2)));
                        
                        // Update row
                        row.update({
                            sprice: suggestedPrice.toFixed(2),
                            spft: spftValue.toFixed(2),
                            sroi: sroiValue.toFixed(2),
                            s_self_pick: selfPickValue.toFixed(2)
                        });
                        
                        row.reformat();
                        
                        dobaPersistClearThenSave(sku, {
                            sprice: suggestedPrice.toFixed(2),
                            spft_percent: spftValue.toFixed(2),
                            sroi_percent: sroiValue.toFixed(2),
                            s_self_pick: selfPickValue.toFixed(2),
                            push_status: null
                        }, row)
                        .done(function() {
                            console.log('Amz - 25% price applied for SKU:', sku);
                        })
                        .fail(function(xhr) {
                            console.error('Failed to save Amz - 25% price for SKU:', sku, xhr && xhr.responseText);
                        });
                        
                        appliedCount++;
                    }
                });

                if (appliedCount > 0) {
                    showToast('success', `Amz - 25% price applied to ${appliedCount} SKU(s)`);
                }
                if (noAmazonPriceCount > 0) {
                    showToast('warning', `${noAmazonPriceCount} SKU(s) skipped (no Amz price)`);
                }
            });

            // Save push status to database
            function savePushStatusToDatabase(sku, pushStatus, rowData) {
                return $.ajax({
                    url: '/doba/save-sprice',
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    data: {
                        sku: sku,
                        sprice: rowData.sprice || 0,
                        spft_percent: rowData.spft || 0,
                        sroi_percent: rowData.sroi || 0,
                        s_self_pick: rowData.s_self_pick || 0,
                        push_status: pushStatus,
                        _token: $('meta[name="csrf-token"]').attr('content')
                    }
                });
            }

            function dobaFindRowBySku(sku) {
                const want = String(sku || '').trim().toUpperCase();
                if (!want || !table) return null;
                let found = null;
                try {
                    (table.getRows() || []).forEach(function(r) {
                        if (found || !r || typeof r.getData !== 'function') return;
                        const d = r.getData() || {};
                        if (String(d['(Child) sku'] || '').trim().toUpperCase() === want) found = r;
                    });
                } catch (e) { /* ignore */ }
                return found;
            }

            function dobaApplyPulledLivePrice(sku, live, pickup) {
                const p = Math.round((Number(live) || 0) * 100) / 100;
                if (!(p > 0)) return;
                const row = dobaFindRowBySku(sku);
                const pick = (Number(pickup) > 0)
                    ? Math.round(Number(pickup) * 100) / 100
                    : null;
                if (row) {
                    const d = row.getData() || {};
                    const patch = { 'doba Price': p };
                    if (pick != null) patch.self_pick_price = pick;
                    row.update(patch);
                    try { row.reformat(); } catch (e) { /* ignore */ }
                }
                const want = String(sku || '').trim().toUpperCase();
                try {
                    (allTableData || []).forEach(function(d) {
                        if (!d) return;
                        if (String(d['(Child) sku'] || '').trim().toUpperCase() === want) {
                            d['doba Price'] = p;
                            if (pick != null) d.self_pick_price = pick;
                        }
                    });
                } catch (e) { /* ignore */ }
                if (typeof updateSummary === 'function') updateSummary();
            }

            /** After a successful push, GET live Delivery/Pick Up for only those changed SKUs. */
            function dobaPullAfterPush(skus) {
                const list = [];
                const seen = {};
                (skus || []).forEach(function(sku) {
                    const s = String(sku || '').trim();
                    const key = s.toUpperCase();
                    if (!s || seen[key]) return;
                    seen[key] = true;
                    list.push(s);
                });
                if (!list.length) return;
                const expectedBySku = {};
                list.forEach(function(sku) {
                    const row = dobaFindRowBySku(sku);
                    const d = row && typeof row.getData === 'function' ? (row.getData() || {}) : {};
                    const want = Number(typeof dobaDisplayedSprice === 'function' ? dobaDisplayedSprice(d) : (d.sprice || d.SPRICE)) || 0;
                    if (want > 0) expectedBySku[String(sku).toUpperCase()] = want;
                });
                const csrf = $('meta[name="csrf-token"]').attr('content');
                const retryMs = [1500, 3000, 5000];
                if (!dobaPullAfterPush._timers) dobaPullAfterPush._timers = {};
                function runPull(attempt, pending) {
                    if (!pending || !pending.length) return;
                    $.ajax({
                        url: '/channel-push-sprice/doba/pull',
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        data: { _token: csrf, skus: pending },
                        timeout: 300000,
                    }).done(function(resp) {
                        const results = (resp && resp.results) || [];
                        const stale = [];
                        let pulled = 0;
                        results.forEach(function(r) {
                            if (!r || !r.success || !(Number(r.price) > 0) || !r.sku) return;
                            const want = Number(expectedBySku[String(r.sku).toUpperCase()]) || 0;
                            if (want > 0 && Math.abs(Number(r.price) - want) > 0.05) {
                                stale.push(r.sku);
                                return;
                            }
                            dobaApplyPulledLivePrice(r.sku, r.price, r.self_pick_price);
                            pulled++;
                        });
                        if (stale.length && attempt + 1 < retryMs.length) {
                            pending.forEach(function(sku) {
                                const key = String(sku).toUpperCase();
                                clearTimeout(dobaPullAfterPush._timers[key]);
                                dobaPullAfterPush._timers[key] = setTimeout(function() {
                                    runPull(attempt + 1, stale);
                                }, retryMs[attempt + 1]);
                            });
                            return;
                        }
                        if (stale.length && attempt + 1 >= retryMs.length) {
                            stale.forEach(function(sku) {
                                const match = results.find(function(r) {
                                    return r && String(r.sku || '').toUpperCase() === String(sku).toUpperCase()
                                        && r.success && Number(r.price) > 0;
                                });
                                if (match) dobaApplyPulledLivePrice(match.sku, match.price, match.self_pick_price);
                            });
                        }
                        if (pulled > 0 && !stale.length) {
                            showToast('success', 'Pulled live Price for ' + pulled + ' SKU(s)');
                        } else if (stale.length) {
                            showToast('success', 'Pushed ' + list.length + ' SKU(s) — live Price still catching up');
                        } else if (!(Number(resp && resp.skip_count) > 0)) {
                            const fail = results.find(function(r) { return r && r.message && !r.success; });
                            showToast('danger', (resp && resp.message) || (fail && fail.message) || 'Doba Price pull failed');
                        }
                    }).fail(function(xhr) {
                        if (attempt + 1 < retryMs.length) {
                            pending.forEach(function(sku) {
                                const key = String(sku).toUpperCase();
                                clearTimeout(dobaPullAfterPush._timers[key]);
                                dobaPullAfterPush._timers[key] = setTimeout(function() {
                                    runPull(attempt + 1, pending);
                                }, retryMs[attempt + 1]);
                            });
                            return;
                        }
                        showToast('danger', (xhr.responseJSON && xhr.responseJSON.message) || 'Doba Price pull failed');
                    });
                }
                showToast('success', 'Pulling live Price for ' + list.length + ' changed SKU(s)…');
                list.forEach(function(sku) {
                    const key = String(sku).toUpperCase();
                    clearTimeout(dobaPullAfterPush._timers[key]);
                    dobaPullAfterPush._timers[key] = setTimeout(function() {
                        runPull(0, [sku]);
                    }, retryMs[0]);
                });
            }

            // Push price to Doba API with retry functionality (5 retries, 1 minute gap)
            function pushPriceToDobaWithRetry(sku, price, selfPickPrice = null, maxRetries = 5, delay = 5000) {
                return new Promise((resolve, reject) => {
                    let attempt = 0;
                    
                    function attemptPush() {
                        attempt++;
                        console.log(`Attempt ${attempt}/${maxRetries} for SKU ${sku}`);
                        
                        const requestData = {
                            sku: sku,
                            price: price,
                            _token: $('meta[name="csrf-token"]').attr('content')
                        };
                        
                        // Add self_pick_price if provided
                        if (selfPickPrice !== null && selfPickPrice > 0) {
                            requestData.self_pick_price = selfPickPrice;
                        }
                        
                        $.ajax({
                            url: '/doba/push-price',
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                            },
                            data: requestData,
                            success: function(response) {
                                console.log(`Attempt ${attempt} response for SKU ${sku}:`, response);
                                
                                if (response.errors && response.errors.length > 0) {
                                    const errorMsg = response.errors[0].message || 'Unknown error';
                                    console.error(`Attempt ${attempt} for SKU ${sku} failed:`, errorMsg);
                                    
                                    if (attempt < maxRetries) {
                                        console.log(`Retry ${attempt + 1}/${maxRetries} for SKU ${sku} in ${delay/1000} seconds...`);
                                        setTimeout(attemptPush, delay);
                                    } else {
                                        console.error(`Max retries (${maxRetries}) reached for SKU ${sku}`);
                                        reject({ error: true, response: response, message: errorMsg });
                                    }
                                } else if (response.success === false) {
                                    const errorMsg = response.errors?.[0]?.message || 'Push failed';
                                    console.error(`Attempt ${attempt} for SKU ${sku} failed:`, errorMsg);
                                    
                                    if (attempt < maxRetries) {
                                        console.log(`Retry ${attempt + 1}/${maxRetries} for SKU ${sku} in ${delay/1000} seconds...`);
                                        setTimeout(attemptPush, delay);
                                    } else {
                                        console.error(`Max retries (${maxRetries}) reached for SKU ${sku}`);
                                        reject({ error: true, response: response, message: errorMsg });
                                    }
                                } else {
                                    console.log(`Successfully pushed price for SKU ${sku} on attempt ${attempt}`);
                                    resolve({ success: true, response: response });
                                }
                            },
                            error: function(xhr) {
                                const errorMsg = xhr.responseJSON?.errors?.[0]?.message || xhr.responseText || 'Network error';
                                console.error(`Attempt ${attempt} for SKU ${sku} failed:`, errorMsg);
                                
                                if (attempt < maxRetries) {
                                    console.log(`Retry ${attempt + 1}/${maxRetries} for SKU ${sku} in ${delay/1000} seconds...`);
                                    setTimeout(attemptPush, delay);
                                } else {
                                    console.error(`Max retries (${maxRetries}) reached for SKU ${sku}`);
                                    reject({ error: true, xhr: xhr, message: errorMsg });
                                }
                            }
                        });
                    }
                    
                    attemptPush();
                });
            }

            // Push to Doba button handler
            $('#push-to-doba-btn').on('click', function() {
                // Only selected SKUs whose S PRC differs from live Price
                const skusWithSprice = [];
                let alreadyEqualCount = 0;
                
                selectedSkus.forEach(sku => {
                    const row = table.getRows().find(r => r.getData()['(Child) sku'] === sku);
                    if (!row) return;
                    const data = row.getData();
                    const shown = dobaDisplayedSprice(data);
                    if (data.is_parent || !(shown > 0)) return;
                    if (dobaListingPriceEqualsSprice(data, shown)) {
                        alreadyEqualCount++;
                        return;
                    }
                    skusWithSprice.push({
                        sku: data['(Child) sku'],
                        price: +shown.toFixed(2),
                        selfPickPrice: data.s_self_pick || null,
                        row: row
                    });
                });
                
                if (skusWithSprice.length === 0) {
                    showToast(alreadyEqualCount > 0
                        ? 'success'
                        : 'warning',
                        alreadyEqualCount > 0
                            ? alreadyEqualCount + ' SKU(s): Price already equals S PRC — left unchanged'
                            : 'No SKUs with SPRICE found. Please set SPRICE first.');
                    return;
                }
                
                // Confirm before pushing
                if (!confirm(`Are you sure you want to push prices for ${skusWithSprice.length} SKU(s) to Doba?`)) {
                    return;
                }
                
                const $btn = $(this);
                const originalHtml = $btn.html();
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Pushing...');
                
                let currentIndex = 0;
                let successCount = 0;
                let errorCount = 0;
                const pushedOkSkus = [];
                
                function processNextSku() {
                    if (currentIndex >= skusWithSprice.length) {
                        // All done
                        $btn.prop('disabled', false).html(originalHtml);
                        
                        if (successCount > 0 && errorCount === 0) {
                            showToast('success', `Successfully pushed prices for ${successCount} SKU(s) to Doba`);
                        } else if (successCount > 0 && errorCount > 0) {
                            showToast('warning', `Pushed ${successCount} SKU(s), ${errorCount} failed`);
                        } else {
                            showToast('danger', `Failed to push prices for ${errorCount} SKU(s)`);
                        }
                        if (typeof updateSummary === 'function') {
                            try { updateSummary(); } catch (e) { /* ignore */ }
                        }
                        return;
                    }
                    
                    const { sku, price, selfPickPrice, row } = skusWithSprice[currentIndex];
                    
                    // Update status to show processing
                    $btn.html(`<i class="fas fa-spinner fa-spin"></i> ${currentIndex + 1}/${skusWithSprice.length}`);
                    
                    // Update row status to pushing
                    row.update({ push_status: 'pushing' });
                    
                    // 5 retries with 5 second gap
                    pushPriceToDobaWithRetry(sku, price, selfPickPrice, 5, 5000)
                        .then((result) => {
                            successCount++;
                            pushedOkSkus.push(sku);
                            console.log(`SKU ${sku}: Price pushed successfully`);
                            dobaPullAfterPush([sku]);
                            row.update({ push_status: 'pushed', apply_status: null, 'doba Price': price });
                            
                            // Force update the cell to show double tick immediately
                            const pushCell = row.getCell('_push');
                            if (pushCell) {
                                pushCell.getElement().innerHTML = '<i class="fa-solid fa-check-double" style="color: #28a745;" title="Pushed to Doba"></i>';
                            }
                            
                            // Get fresh row data for saving
                            const freshRowData = row.getData();
                            
                            // Save pushed status to database
                            savePushStatusToDatabase(sku, 'pushed', freshRowData)
                                .done(function() {
                                    console.log(`Push status 'pushed' saved to DB for SKU ${sku}`);
                                })
                                .fail(function(err) {
                                    console.error(`Failed to save push status to DB for SKU ${sku}:`, err);
                                });
                            
                            // Process next SKU with delay to avoid rate limiting
                            currentIndex++;
                            setTimeout(processNextSku, 2000);
                        })
                        .catch((error) => {
                            errorCount++;
                            console.error(`SKU ${sku}: Failed to push price after all retries`);
                            row.update({ push_status: 'error', apply_status: null });
                            
                            // Force update the cell to show error button
                            const pushCell = row.getCell('_push');
                            if (pushCell) {
                                pushCell.getElement().innerHTML = `<button class="push-single-btn" data-sku="${sku}" data-price="${price}" style="border: none; background: none; color: #dc3545; cursor: pointer;" title="Push failed - Click to retry">
                                    <i class="fa-solid fa-x"></i>
                                </button>`;
                            }
                            
                            // Uncheck the checkbox (like Amazon)
                            selectedSkus.delete(sku);
                            
                            // Get fresh row data for saving
                            const freshRowData = row.getData();
                            
                            // Save error status to database
                            savePushStatusToDatabase(sku, 'error', freshRowData)
                                .done(function() {
                                    console.log(`Push status 'error' saved to DB for SKU ${sku}`);
                                })
                                .fail(function(err) {
                                    console.error(`Failed to save push status to DB for SKU ${sku}:`, err);
                                });
                            
                            // Process next SKU with delay
                            currentIndex++;
                            setTimeout(processNextSku, 2000);
                        });
                }
                
                // Start processing
                processNextSku();
            });

            // Single push button click handler
            $(document).on('click', '.push-single-btn', function(e) {
                e.stopPropagation();
                
                const $btn = $(this);
                const sku = $btn.data('sku');
                let price = parseFloat($btn.data('price')) || 0;
                
                if (!sku || !price) {
                    showToast('danger', 'Invalid SKU or price');
                    return;
                }
                
                // Immediately show spinner on button (like Amazon)
                $btn.prop('disabled', true);
                $btn.html('<i class="fas fa-spinner fa-spin" style="color: #ffc107;"></i>');
                
                // Find the row
                let row = null;
                table.getRows().forEach(r => {
                    if (r.getData()['(Child) sku'] === sku) {
                        row = r;
                    }
                });
                
                if (!row) {
                    showToast('danger', 'Row not found');
                    $btn.prop('disabled', false);
                    $btn.html('<i class="fas fa-upload"></i>');
                    return;
                }
                
                // Get S (PP) from row data (calculated as SPRICE - SHIP)
                const rowData = row.getData();
                const shown = dobaDisplayedSprice(rowData);
                if (shown > 0) price = +shown.toFixed(2);
                if (dobaListingPriceEqualsSprice(rowData, price)) {
                    showToast('success', sku + ': Price already equals S PRC — left unchanged');
                    $btn.prop('disabled', false);
                    $btn.html('<i class="fas fa-upload"></i>');
                    return;
                }
                const selfPickPrice = rowData.s_self_pick || null;
                
                // Update status to pushing (this also updates the cell formatter)
                row.update({ push_status: 'pushing' });
                
                // 5 retries with 5 second gap
                pushPriceToDobaWithRetry(sku, price, selfPickPrice, 5, 5000)
                    .then((result) => {
                        // Success - update row immediately
                        row.update({ push_status: 'pushed', apply_status: null, 'doba Price': price });
                        
                        // Force update the cell to show double tick immediately
                        const pushCell = row.getCell('_push');
                        if (pushCell) {
                            pushCell.getElement().innerHTML = '<i class="fa-solid fa-check-double" style="color: #28a745;" title="Pushed to Doba"></i>';
                        }
                        
                        // Get fresh row data for saving
                        const freshRowData = row.getData();
                        
                        // Save pushed status to database so it persists after refresh
                        savePushStatusToDatabase(sku, 'pushed', freshRowData)
                            .done(function() {
                                console.log(`Push status 'pushed' saved to DB for SKU ${sku}`);
                            })
                            .fail(function(err) {
                                console.error(`Failed to save push status to DB for SKU ${sku}:`, err);
                            });
                        
                        showToast('success', `Price pushed successfully for ${sku}`);
                        dobaPullAfterPush([sku]);
                    })
                    .catch((error) => {
                        // Failed after all retries - update row
                        row.update({ push_status: 'error', apply_status: null });
                        
                        // Force update the cell to show error button immediately
                        const pushCell = row.getCell('_push');
                        if (pushCell) {
                            pushCell.getElement().innerHTML = `<button class="push-single-btn" data-sku="${sku}" data-price="${price}" style="border: none; background: none; color: #dc3545; cursor: pointer;" title="Push failed - Click to retry">
                                <i class="fa-solid fa-x"></i>
                            </button>`;
                        }
                        
                        // Uncheck the checkbox (like Amazon)
                        selectedSkus.delete(sku);
                        
                        // Get fresh row data for saving
                        const freshRowData = row.getData();
                        
                        // Save error status to database so it persists after refresh
                        savePushStatusToDatabase(sku, 'error', freshRowData)
                            .done(function() {
                                console.log(`Push status 'error' saved to DB for SKU ${sku}`);
                            })
                            .fail(function(err) {
                                console.error(`Failed to save push status to DB for SKU ${sku}:`, err);
                            });
                        
                        const errorMsg = error.message || 'Unknown error after 5 retries';
                        showToast('danger', `Failed to push price for ${sku}: ${errorMsg}`);
                    });
            });

            table = new Tabulator("#doba-table", {
                ajaxURL: "/doba-data-view",
                ajaxConfig: "GET",
                ajaxResponse: function(url, params, response) {
                    // Process data exactly like doba_pricing_cvr.blade.php
                    if (response && response.data) {
                        const processedData = response.data.map((item, index) => {
                            const inv = Number(item.INV) || 0;
                            const shopInv = Number(item.shopify_inv) || 0;
                            const l30 = Number(item.L30) || 0;
                            const dobaL30 = Number(item['doba L30']) || 0;
                            const dobaL60 = Number(item['doba L60']) || 0;
                            const dobaL45 = Number(item['doba L45']) || 0;
                            const dobaL7 = Number(item['doba L7']) || 0;
                            const quantityL7 = Number(item.quantity_l7) || 0;
                            const quantityL7Prev = Number(item.quantity_l7_prev) || 0;
                            const ovDil = shopInv > 0 ? l30 / shopInv : 0;
                            const price = Number(item['doba Price']) || 0;
                            const amazonPrice = Number(item.amazon_price) || 0;
                            const ship = Number(item.Ship_productmaster) || 0;
                            const lp = Number(item.LP_productmaster) || 0;
                            
                            // Calculate DISC VS AMZ for sorting
                            let discVsAmz = 0;
                            if (amazonPrice > 0 && price > 0) {
                                discVsAmz = (price / amazonPrice * 100) - 100;
                            }
                            
                            // Use PFT_percentage and ROI_percentage from controller (already in percentage form)
                            const npft_pct = Number(item.PFT_percentage) || 0;
                            // SPFT and SROI calculations using same formula as PFT and ROI
                            const sprice = Number(item.SPRICE) || 0;
                            const spft = sprice > 0 ? ((sprice * DOBA_MARGIN) - ship - lp) / sprice * 100 : 0;
                            const sprofit = sprice > 0 ? (sprice * DOBA_MARGIN) - ship - lp : 0;
                            const sroi = lp > 0 && sprice > 0 ? (((sprice * DOBA_MARGIN) - ship - lp) / lp) * 100 : 0;
                            // Pick Price = live Doba Pick Up (selfPickAnticipatedIncome).
                            // S Pick Price stays SPRICE − Ship (what we would push).
                            const livePick = Number(item.self_pick_price) || 0;
                            const pickPrice = livePick > 0 ? parseFloat(livePick.toFixed(2)) : 0;
                            const sPickPrice = sprice > 0 ? Math.max(0, parseFloat((sprice - ship).toFixed(2))) : 0;

                            return {
                                sl_no: index + 1,
                                'Sl': index + 1,
                                Parent: item.Parent || item.parent || item.parent_asin || item.Parent_ASIN || '(No Parent)',
                                '(Child) sku': item['(Child) sku'] || '',
                                'R&A': item['R&A'] !== undefined ? item['R&A'] : '',
                                INV: inv,
                                shopify_inv: Number(item.shopify_inv) || 0,
                                age_days: (item.age_days === null || item.age_days === undefined || item.age_days === '')
                                    ? null
                                    : Number(item.age_days),
                                is_missing_doba: !!item.is_missing_doba,
                                L30: l30,
                                ov_dil: ovDil,
                                'doba L30': dobaL30,
                                'doba L7': dobaL7,
                                'doba L60': dobaL60,
                                'doba L45': dobaL45,
                                quantity_l7: quantityL7,
                                quantity_l7_prev: quantityL7Prev,
                                // Same formula the Growth cell displays, so header sort matches what is shown.
                                growth_percent: dobaL60 > 0
                                    ? ((dobaL30 - dobaL60) / dobaL60) * 100
                                    : (dobaL30 > 0 ? 100 : 0),
                                l30_avg_price: Number(item.l30_avg_price) || 0,
                                l60_avg_price: Number(item.l60_avg_price) || 0,
                                'doba Price': price,
                                standard_price: Number(item.standard_price || item.STANDARD_PRICE) || 0,
                                STANDARD_PRICE: Number(item.STANDARD_PRICE || item.standard_price) || 0,
                                prmt_pct: item.prmt_pct,
                                cpn_pct: item.cpn_pct,
                                zero_sold_prmt: item.zero_sold_prmt,
                                dsc: item.dsc,
                                appr: item.appr,
                                'Dil%': (ovDil > 0 && ovDil <= 2) ? ovDil * 100 : ovDil,
                                'CVR%': item['CVR%'],
                                lmp_price: item.lmp_price || item.lmp || item.LMP || null,
                                _prmt_pct_applied: item._prmt_pct_applied,
                                _cpn_pct_applied: item._cpn_pct_applied,
                                _zero_sold_prmt_applied: item._zero_sold_prmt_applied,
                                _dsc_applied: item._dsc_applied,
                                amazon_price: amazonPrice,
                                disc_vs_amz: discVsAmz,
                                Profit: item.Total_pft || item.Profit || 0,
                                'Sales L30': dobaL30,
                                Roi: item.ROI_percentage || 0,
                                PFT_percentage: item.PFT_percentage || 0,
                                pickup_price: item['PICK UP PRICE '] || item.pickup_price || 0,
                                is_parent: item['(Child) sku'] ? item['(Child) sku'].toUpperCase().includes("PARENT") : false,
                                thumb_image: item.image_path || item.image || '',
                                raw_data: item || {},
                                'B Link': item['B Link'] || '',
                                'S Link': item['S Link'] || '',
                                NR: item.NR || '',
                                NPFT_pct: npft_pct,
                                missing: (inv > 0 && dobaL30 === 0) ? 1 : 0, // Missing indicator: has inventory but not selling
                                LP_productmaster: lp,
                                Ship_productmaster: ship,
                                sprice: item.SPRICE || 0,
                                spft: item.SPFT || spft,
                                sprofit: sprofit,
                                sroi: item.SROI || sroi,
                                snroi: lp > 0 && sprice > 0
                                    ? (((sprice * DOBA_MARGIN) - ship - lp) / lp) * 100
                                    : (item.SROI || sroi),
                                s_self_pick: sPickPrice, // always SPRICE − Ship
                                s_l30: Number(item.s_l30) || 0,  // S L30 from doba_daily_data
                                self_pick_price: pickPrice, // live Doba Pick Up
                                msrp: Number(item.msrp) || 0,
                                map: Number(item.map) || 0,
                                push_status: item.PUSH_STATUS || null, // Saved push status from DB
                                push_status_updated_at: item.PUSH_STATUS_UPDATED_AT || null // Timestamp when push status was updated
                            };
                        });
                        dobaRollupParentRows(processedData);
                        allTableData = processedData;
                        if (window.ParentExpand) ParentExpand.captureDataset(processedData);
                        return processedData;
                    }
                    return [];
                },
                pagination: "local",
                paginationSize: 50,
                paginationSizeSelector: [25, 50, 100, 200, true], // true = All
                layout: "fitData",
                responsiveLayout: false,
                placeholder: "No Data Available",
                selectable: false,
                headerFilterPlaceholder: "",
                columnDefaults: {
                    hozAlign: "center",
                    headerHozAlign: "center",
                },
                columns: [
                    {
                        title: "Img",
                        field: "thumb_image",
                        width: 58,
                        frozen: true,
                        headerSort: false,
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            if (row.is_parent) {
                                return '';
                            }
                            const url = cell.getValue();
                            if (!url) {
                                return '<span class="text-muted" style="font-size:11px;">—</span>';
                            }
                            const safe = String(url).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
                            return '<div class="dws-img-hover-wrap"><img class="dws-thumb-sm" src="' + safe + '" alt="" loading="lazy" style="max-width:48px;max-height:48px;object-fit:contain;"></div>';
                        }
                    },
                    { title: "Parent", field: "Parent", sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" }, visible: false, width: 120 },
                    (window.ParentExpand ? ParentExpand.columnDef() : { title: 'P', field: '_parent_expand', width: 36, frozen: true, headerSort: false }),
                    {
                        title: "SKU",
                        field: "(Child) sku",
                        width: 175,
                        frozen: true,
                        hozAlign: "left",
                        headerHozAlign: "left",
                        sorter: dobaSkuSorter,
                        formatter: function(cell, formatterParams) {
                            const value = cell.getValue();
                            const copyBtn = '<button type="button" class="btn btn-link btn-sm py-0 px-1 dws-copy-sku" data-sku="' + dobaAttrEscape(value) + '" title="Copy SKU"><i class="fa-regular fa-copy"></i></button>';
                            return '<div class="d-flex align-items-center gap-1 flex-wrap"><span class="sku-text">' + dobaEscapeHtml(value) + '</span>' + copyBtn + '</div>';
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
                            if (s) html += '<a href="' + dobaAttrEscape(s) + '" target="_blank" rel="noopener noreferrer" style="font-size:11px;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> S</a>';
                            if (b) html += '<a href="' + dobaAttrEscape(b) + '" target="_blank" rel="noopener noreferrer" style="font-size:11px;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> B</a>';
                            if (!s && !b) html += '<span class="text-muted" style="font-size:12px;">-</span>';
                            html += '</div>';
                            return html;
                        },
                        cellDblClick: function(e, cell) {
                            if (cell.getRow().getData().is_parent) return;
                            openDobaEditLinksModal(cell.getRow());
                        }
                    },
                    
                    {
                        title: "Shop INV",
                        field: "shopify_inv",
                        width: 80,
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value.toString();
                        }
                    },
                    {
                        title: "D INV",
                        field: "INV",
                        width: 70,
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value.toString();
                        }
                    },
                    {
                        title: "OV L30",
                        field: "L30",
                        width: 70,
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            return parseFloat(cell.getValue()) || 0;
                        }
                    },
                    {
                        title: "DIL",
                        field: "ov_dil",
                        headerTooltip: "OV L30 ÷ Shop INV. Same Dil as /amazon-tabulator-view. D INV is not used.",
                        width: 80,
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            const percent = value * 100;
                            let style = '';
                            if (percent < 25) style = 'color: #dc3545; font-weight: 800;';
                            else if (percent >= 25 && percent < 50) style = 'color: #28a745; font-weight: bold;';
                            else style = 'color: #e83e8c; font-weight: 800;';
                            
                            return `<span style="${style}">${Math.round(percent)}%</span>`;
                        }
                    },
                    {
                        title: "L30",
                        field: "doba L30",
                        width: 70,
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            return parseFloat(cell.getValue()) || 0;
                        }
                    },
                    {
                        title: "D L7 Sold",
                        field: "doba L7",
                        hozAlign: "center",
                        width: 60,
                        sorter: dobaNumberSorter,
                        headerTooltip: "Units sold in the last 7 Pacific days (through today), from marketplace order lines.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            if (isDobaParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                            return Math.round(parseFloat(cell.getValue()) || 0);
                        }
                    },
                    {
                        title: "PD L30",
                        field: "p_doba_l30",
                        hozAlign: "center",
                        width: 70,
                        sorter: dobaNumberSorter,
                        headerTooltip: "Projected units sold (30-day pace) = D L7 Sold \u00f7 7 \u00d7 30. Arrow compares PD L30 vs L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                        mutator: function(value, data) {
                            return ((parseFloat(data["doba L7"]) || 0) / 7) * 30;
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            if (isDobaParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                            const p = Math.round(parseFloat(cell.getValue()) || 0);
                            const l30 = Math.round(parseFloat(rowData["doba L30"]) || 0);
                            let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                            if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                            else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                            const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                            const tip = 'PD L30 ' + p + ' vs L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                            return '<span style="white-space:nowrap;">' + p +
                                ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                        }
                    },
                    {
                        title: "Growth",
                        field: "growth_percent",
                        width: 80,
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            const rowData = cell.getRow().getData();
                            const l30 = parseFloat(rowData['doba L30']) || 0;
                            const l60 = parseFloat(rowData['doba L60']) || 0;
                            
                            // L60 is the previous 30 days (days 31-60)
                            // L30 is the last 30 days (days 1-30)
                            
                            if (l60 === 0) {
                                if (l30 > 0) {
                                    return `<span style="color: #28a745; font-weight: bold;">+100%</span>`;
                                }
                                return '<span style="color: #6c757d;">0%</span>';
                            }
                            
                            // Calculate growth percentage: (L30 - L60) / L60 * 100
                            const growth = ((l30 - l60) / l60) * 100;
                            const growthRounded = Math.round(growth);
                            
                            // Color code: green for positive, red for negative, gray for zero
                            let color = '#6c757d'; // gray for 0
                            if (growthRounded > 0) {
                                color = '#28a745'; // green for positive
                            } else if (growthRounded < 0) {
                                color = '#dc3545'; // red for negative
                            }
                            
                            const sign = growthRounded > 0 ? '+' : '';
                            return `<span style="color: ${color}; font-weight: bold;">${sign}${growthRounded}%</span>`;
                        }
                    },
                    {
                        title: "L7",
                        field: "quantity_l7",
                        width: 70,
                        sorter: dobaNumberSorter,
                        visible: false,
                        formatter: function(cell, formatterParams) {
                            const value = parseInt(cell.getValue()) || 0;
                            if (value > 0) {
                                return `<span style="color: #28a745; font-weight: bold;">${value}</span>`;
                            }
                            return value;
                        }
                    },
                    {
                        title: "L7-14",
                        field: "quantity_l7_prev",
                        width: 70,
                        sorter: dobaNumberSorter,
                        visible: false,
                        formatter: function(cell, formatterParams) {
                            const value = parseInt(cell.getValue()) || 0;
                            if (value > 0) {
                                return `<span style="color: #3591dc; font-weight: bold;">${value}</span>`;
                            }
                            return value;
                        }
                    },
                    {
                        title: "S L30",
                        field: "s_l30",
                        width: 70,
                        sorter: dobaNumberSorter,
                        visible: false,
                        formatter: function(cell, formatterParams) {
                            const value = parseInt(cell.getValue()) || 0;
                            if (value > 0) {
                                return `<span style="color: #28a745; font-weight: bold;">${value}</span>`;
                            }
                            return value;
                        }
                    },
                    {
                        title: "Missing",
                        field: "missing",
                        width: 70,
                        hozAlign: "center",
                        headerSort: false,
                        formatter: function(cell, formatterParams) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent) return '';
                            const nrVal = rowData.NR || '';
                            const shopInv = parseFloat(rowData.shopify_inv) || 0;
                            // Missing = has inventory but not listed on Doba, excluding NR rows
                            if (rowData.is_missing_doba && nrVal !== 'NR' && shopInv > 0) {
                                return '<span style="font-size: 16px; color: #dc3545; font-weight: bold;">M</span>';
                            }
                            return '';
                        }
                    },
                    {
                        title: "STD Price",
                        field: "standard_price",
                        width: 85,
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value > 0 ? `$${value.toFixed(2)}` : '';
                        }
                    },
                    {
                        title: "Std Diff",
                        field: "std_prc_diff",
                        hozAlign: "center",
                        width: 62,
                        headerTooltip: "Std Diff = (Std Prc − Price) / Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target NROI), red = below −5%, green = the rest.",
                        sorter: tabSortBlankLast(function(d) { return dobaStdPrcDiffPct(d); }),
                        formatter: function(cell) {
                            return dobaRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                        }
                    },
                    {
                        title: "PRICE",
                        field: "doba Price",
                        width: 80,
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            const rowData = cell.getRow().getData();
                            const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                            const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                            return `$${value.toFixed(2)}` + lmpTri + purpleTri;
                        }
                    },
                    {
                        title: "Pick Price",
                        field: "self_pick_price",
                        width: 85,
                        sorter: dobaNumberSorter,
                        visible: true,
                        headerTooltip: "Live Doba Pick Up (selfPickAnticipatedIncome). Not PRICE − Ship.",
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value > 0 ? `$${value.toFixed(2)}` : '';
                        }
                    },
                    {
                        title: "NROI%",
                        field: "Roi",
                        width: 70,
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            // Value is already a percentage from controller (ROI_percentage)
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'NROI', value)) || '';
                            return _st ? `<span style="${_st}">${Math.round(value)}%</span>` : `${Math.round(value)}%`;
                        }
                    },
                    {
                        title: "NPFT%",
                        field: "NPFT_pct",
                        width: 80,
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            // Value is already a percentage from controller (PFT_percentage)
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'GPFT%', value)) || '';
                            return _st ? `<span style="${_st}">${Math.round(value)}%</span>` : `${Math.round(value)}%`;
                        }
                    },
                    {
                        field: "_select",
                        hozAlign: "center",
                        headerSort: false,
                        visible: false,
                        width: 50,
                        titleFormatter: function(column) {
                            return `<div style="display: flex; align-items: center; justify-content: center; gap: 5px;">
                                <input type="checkbox" id="select-all-checkbox" style="cursor: pointer;" title="Select All Filtered SKUs">
                            </div>`;
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const isParent = rowData.is_parent;
                            
                            if (isParent) return '';
                            
                            const sku = rowData['(Child) sku'];
                            const isSelected = selectedSkus.has(sku);
                            
                            // Just show checkbox - status icons are in _push column (like Amazon)
                            return `<input type="checkbox" class="sku-select-checkbox" data-sku="${sku}" ${isSelected ? 'checked' : ''} style="cursor: pointer;">`;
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
                        headerTooltip: "S PRC from Dil → Target NROI% slabs. Dil = OV L30 ÷ Shop INV (same as Amazon). Dil = 0 uses the 0–0 slab. Doba L30 = 0 still uses the Dil-matching slab. Formula: (LP × (1 + NROI%/100) + Ship) / (Doba % − Ads%/100) so SNROI = target.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (isDobaParentRow(rowData)) return '';
                            if (typeof ebayDilGroiMetaForRow !== 'function') return '';
                            const meta = ebayDilGroiMetaForRow(rowData);
                            if (!meta || !(meta.sprc > 0)) return '';
                            const tip = (typeof ebayDilGroiTipText === 'function')
                                ? ebayDilGroiTipText(meta, { zeroSoldLabel: '0 Sold Doba L30 → min Target NROI' })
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
                        title: "SPRICE",
                        field: "sprice",
                        width: 92,
                        sorter: dobaNumberSorter,
                        visible: true,
                        editable: false,
                        // Export what the cell shows (live rule / clearance price), not the raw loaded field.
                        accessorDownload: function(value, data) {
                            if (!data) return '';
                            const v = isDobaParentRow(data) ? (parseFloat(data.sprice) || 0) : (dobaDisplayedSprice(data) || parseFloat(value) || 0);
                            return v > 0 ? v.toFixed(2) : '';
                        },
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        headerTooltip: "Not editable. The ON switch fills this column: Sprc Dil (Dil slab Target NROI with Diff, Ship included, Std Prc as the maximum; no LMP rule, Doba has no LMP) or Std prc vs dil. Turning one ON turns the other OFF. The server saves it too. Blue triangle = S PRC ≠ Price. Brown = capped at Std Prc. Hover for every rule used.",
                        formatter: function(cell, formatterParams) {
                            const rowData = cell.getRow().getData();
                            if (isDobaParentRow(rowData)) {
                                const parentSprice = parseFloat(rowData.sprice) || 0;
                                return parentSprice > 0 ? ('$' + parentSprice.toFixed(2)) : '';
                            }
                            const clrMark = window.chClr ? chClr.markHtml(rowData) : '';
                            let value = dobaDisplayedSprice(rowData);
                            if (!(value > 0)) value = parseFloat(cell.getValue() || 0);
                            const cap = window.SpriceLmpCap ? SpriceLmpCap.apply(rowData, value) : null;
                            const live = parseFloat(rowData['doba Price']) || 0;
                            const lmp = cap ? cap.lmp : (parseFloat(rowData.lmp_price || rowData.lmp || rowData.LMP) || 0);
                            if (!(value > 0)) return clrMark;
                            // Clearance: the Clearance Target NROI% price, no cap marks. The red C follows the price.
                            if (window.chClr && chClr.isClearance(rowData)) {
                                const cBlue = (live > 0 && Math.round(value * 100) !== Math.round(live * 100))
                                    ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                        + value.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                                    : '';
                                return `<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;"><span style="color:#000;font-weight:600;">$${value.toFixed(2)}</span>${clrMark}${cBlue}</span>`;
                            }
                            const formatted = '$' + value.toFixed(2);
                            const overLmp = cap ? cap.alert : (lmp > 0 && value + 0.0001 >= lmp);
                            const priceHtml = overLmp
                                ? `<span style="color:#dc3545;font-weight:600;">${formatted}</span>`
                                : `<span style="color:#000;font-weight:600;">${formatted}</span>`;
                            const redTri = overLmp
                                ? '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="Saved S PRC ≥ LMP $'
                                    + Number(lmp).toFixed(2) + '"></i>'
                                : '';
                            const blueTri = (!overLmp && live > 0 && value > 0
                                && live.toFixed(2) !== value.toFixed(2))
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + value.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                                : '';
                            // Cap mark (same rule as /amazon-tabulator-view), Sprc Dil only. Doba has no LMP, so only the brown Std Prc maximum applies.
                            let capTris = '';
                            if (dobaSpriceRule() === 'dil' && window.chClr && typeof chClr.capFlags === 'function') {
                                const rawDil = dobaDilRawSprice(rowData);
                                if (rawDil > 0) {
                                    const flags = chClr.capFlags({ raw: rawDil, shown: value, lmp: 0, std: parseFloat(rowData.STANDARD_PRICE) || 0, sgroiAtLmp: null });
                                    capTris = flags ? flags.stdTri : '';
                                }
                            }
                            return `<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">${priceHtml}${clrMark}${redTri}${blueTri}${capTris}</span>`;
                        }
                    },
                    {
                        title: "S Pick Price",
                        field: "s_self_pick",
                        width: 90,
                        sorter: dobaNumberSorter,
                        visible: true,
                        accessorDownload: function(value, data) {
                            if (!data) return '';
                            if (isDobaParentRow(data)) {
                                const rolled = parseFloat(data.s_self_pick) || 0;
                                return rolled > 0 ? rolled.toFixed(2) : '';
                            }
                            const sprice = dobaDisplayedSprice(data) || parseFloat(data.sprice) || 0;
                            const ship = parseFloat(data.Ship_productmaster) || 0;
                            const v = sprice > 0 ? Math.max(0, sprice - ship) : 0;
                            return v > 0 ? v.toFixed(2) : '';
                        },
                        formatter: function(cell, formatterParams) {
                            const rd = cell.getRow().getData();
                            if (isDobaParentRow(rd)) {
                                const rolled = parseFloat(rd.s_self_pick) || 0;
                                return rolled > 0 ? ('$' + rolled.toFixed(2)) : '';
                            }
                            const sprice = dobaDisplayedSprice(rd) || parseFloat(rd.sprice) || 0;
                            const ship = parseFloat(rd.Ship_productmaster) || 0;
                            const value = sprice > 0 ? Math.max(0, sprice - ship) : 0;
                            return value > 0 ? `$${value.toFixed(2)}` : '';
                        }
                    },
                    {
                        title: "LP",
                        field: "LP_productmaster",
                        width: 70,
                        sorter: dobaNumberSorter,
                        visible: true,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value > 0 ? `$${value.toFixed(2)}` : '';
                        }
                    },
                    {
                        title: "Ship",
                        field: "Ship_productmaster",
                        width: 70,
                        sorter: dobaNumberSorter,
                        visible: true,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value > 0 ? `$${value.toFixed(2)}` : '';
                        }
                    },
                    {
                        title: "SGROI%",
                        field: "sroi",
                        width: 70,
                        sorter: function(a, b, aRow, bRow) {
                            const av = dobaSgroiPercent(aRow.getData());
                            const bv = dobaSgroiPercent(bRow.getData());
                            return ((av == null || !isFinite(av)) ? 0 : av)
                                 - ((bv == null || !isFinite(bv)) ? 0 : bv);
                        },
                        visible: true,
                        accessorDownload: function(value, data) {
                            const v = dobaSgroiPercent(data);
                            return (v == null || !isFinite(v) || v === 0) ? '' : Math.round(v);
                        },
                        headerTooltip: "SGROI% = live (S PRC × Doba % − Ship − LP) / LP. Dil + CVR set SNROI, not this column.",
                        formatter: function(cell) {
                            const value = dobaSgroiPercent(cell.getRow().getData());
                            if (value == null || !isFinite(value) || value === 0) return '';
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField('NROI', value)) || '';
                            return _st ? `<span style="${_st}">${Math.round(value)}%</span>` : `${Math.round(value)}%`;
                        }
                    },
                    {
                        title: "SNROI%",
                        field: "snroi",
                        width: 70,
                        sorter: function(a, b, aRow, bRow) {
                            const av = dobaSnroiPercent(aRow.getData());
                            const bv = dobaSnroiPercent(bRow.getData());
                            return ((av == null || !isFinite(av)) ? 0 : av)
                                 - ((bv == null || !isFinite(bv)) ? 0 : bv);
                        },
                        visible: true,
                        accessorDownload: function(value, data) {
                            const v = dobaSnroiPercent(data);
                            return (v == null || !isFinite(v)) ? '' : Math.round(v);
                        },
                        headerTooltip: "SNROI% = Dil + CVR Target NROI. S PRC is back-solved so this matches the slab (same as eBay / Amazon). Ads%=0 → same as SGROI. If S PRC was capped, live SNPFT ÷ LP.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const value = dobaSnroiPercent(row);
                            if (value == null || !isFinite(value)) return '';
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField('NROI', value)) || '';
                            return _st ? `<span style="${_st}">${Math.round(value)}%</span>` : `${Math.round(value)}%`;
                        }
                    },
                    {
                        title: "SGPFT%",
                        field: "spft",
                        width: 70,
                        sorter: dobaNumberSorter,
                        visible: true,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            if (value === 0) return '';
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'GPFT%', value)) || '';
                            return _st ? `<span style="${_st}">${Math.round(value)}%</span>` : `${Math.round(value)}%`;
                        }
                    },
                    {
                        title: "Push",
                        field: "_push",
                        width: 50,
                        hozAlign: "center",
                        headerSort: false,
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const isParent = rowData.is_parent;
                            const sprice = window.SpriceLmpCap
                                ? SpriceLmpCap.prepare(rowData, dobaDisplayedSprice(rowData))
                                : dobaDisplayedSprice(rowData);
                            const pushStatus = rowData.push_status || null;
                            const applyStatus = rowData.apply_status || null;
                            
                            if (isParent || sprice <= 0) return '';
                            
                            const sku = rowData['(Child) sku'];
                            
                            // Show spinner while applying discount
                            if (applyStatus === 'applying') {
                                return '<i class="fas fa-clock fa-spin" style="color: #ffc107;" title="Applying discount..."></i>';
                            }
                            
                            // Show spinner while pushing
                            if (pushStatus === 'pushing') {
                                return '<i class="fas fa-spinner fa-spin" style="color: #ffc107;" title="Pushing..."></i>';
                            }
                            
                            // Show double tick only if pushed successfully
                            if (pushStatus === 'pushed') {
                                return '<i class="fa-solid fa-check-double" style="color: #28a745;" title="Pushed to Doba"></i>';
                            }
                            
                            // Show error with retry button
                            if (pushStatus === 'error') {
                                return `<button class="push-single-btn" data-sku="${sku}" data-price="${sprice}" style="border: none; background: none; color: #dc3545; cursor: pointer;" title="Push failed - Click to retry">
                                    <i class="fa-solid fa-x"></i>
                                </button>`;
                            }
                            
                            // Default: show push button (for new SPRICE, after discount applied, or null status)
                            return `<button class="push-single-btn" data-sku="${sku}" data-price="${sprice}" style="border: none; background: none; color: #0d6efd; cursor: pointer;" title="Push to Doba">
                                <i class="fas fa-upload"></i>
                            </button>`;
                        }
                    },
                    {
                        title: "MSRP",
                        field: "msrp",
                        width: 75,
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value > 0 ? `$${value.toFixed(2)}` : '';
                        }
                    },
                    {
                        title: "MAP",
                        field: "map",
                        width: 70,
                        sorter: dobaNumberSorter,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value > 0 ? `$${value.toFixed(2)}` : '';
                        }
                    }
                ],
                rowFormatter: function(row) {
                    const data = row.getData();
                    if (data.is_parent) {
                        row.getElement().classList.add("parent-row");
                    }
                    if (data.NR === 'NRA') {
                        row.getElement().classList.add('nr-hide');
                    }
                }
            });

            // Apply filters
            function applyFilters() {
                if (window.ParentExpand && ParentExpand.isExpanded()) {
                    ParentExpand.beforeFilters(function(){ applyFilters(); });
                    return;
                }
                var sortSnapshot = [];
                try {
                    sortSnapshot = (table.getSorters() || []).map(function(s) {
                        try {
                            var col = s.column;
                            var field = col && typeof col.getField === 'function' ? col.getField() : null;
                            return field ? { column: field, dir: s.dir } : null;
                        } catch (errCol) {
                            return null;
                        }
                    }).filter(Boolean);
                } catch (errSnap) {
                    sortSnapshot = [];
                }
                const inventoryFilter = $('#inventory-filter').val();
                const parentFilter = $('#parent-filter').val();
                const missingFilter = $('#missing-filter').val();
                const dilFilter = $('.column-filter[data-column="dil_percent"].active')?.data('color') || 'all';
                
                table.clearFilter(true);

                if (inventoryFilter === 'positive') {
                    table.addFilter(function(data) {
                        return (parseFloat(data.shopify_inv) || 0) > 0;
                    });
                } else if (inventoryFilter === 'zero') {
                    table.addFilter(function(data) {
                        return (parseFloat(data.shopify_inv) || 0) === 0;
                    });
                }

                if (parentFilter === 'parent') {
                    table.addFilter(function(data) { return !!data.is_parent; });
                } else if (parentFilter === 'child') {
                    table.addFilter(function(data) { return !data.is_parent; });
                }

                if (missingFilter === 'missing') {
                    // Show items that have inventory but aren't listed on Doba, excluding NR rows
                    table.addFilter(function(data) {
                        if (data.is_parent) return false;
                        return !!data.is_missing_doba && (data.NR || '') !== 'NR' && (parseFloat(data.shopify_inv) || 0) > 0;
                    });
                }

                const skuSearch = ($('#sku-search').val() || '').trim().toLowerCase();
                if (skuSearch !== '') {
                    table.addFilter(function(data) {
                        const sku = String(data['(Child) sku'] || '').toLowerCase();
                        const parent = String(data.Parent || '').toLowerCase();
                        return sku.indexOf(skuSearch) !== -1 || parent.indexOf(skuSearch) !== -1;
                    });
                }

                const parentSearch = ($('#parent-search').val() || '').trim().toLowerCase();
                if (parentSearch !== '') {
                    table.addFilter(function(data) {
                        const parent = String(data.Parent || '').toLowerCase();
                        return parent.indexOf(parentSearch) !== -1;
                    });
                }

                const gpftFilter = $('#gpft-filter').val();
                if (gpftFilter !== 'all') {
                    table.addFilter(function(data) {
                        const gpft = parseFloat(data.NPFT_pct) || 0;
                        if (gpftFilter === 'negative') return gpft < 0;
                        if (gpftFilter === '0-10') return gpft >= 0 && gpft < 10;
                        if (gpftFilter === '10-20') return gpft >= 10 && gpft < 20;
                        if (gpftFilter === '20-30') return gpft >= 20 && gpft < 30;
                        if (gpftFilter === '30-40') return gpft >= 30 && gpft < 40;
                        if (gpftFilter === '40-50') return gpft >= 40 && gpft < 50;
                        if (gpftFilter === '50plus') return gpft >= 50;
                        return true;
                    });
                }

                const cvrFilter = $('#cvr-filter').val();
                if (cvrFilter !== 'all') {
                    table.addFilter(function(data) {
                        const ovL30 = parseFloat(data.L30) || 0;
                        const sold = parseFloat(data['doba L30']) || 0;
                        const cvrPercent = ovL30 > 0 ? (sold / ovL30) * 100 : 0;
                        const cvrRounded = Math.round(cvrPercent * 100) / 100;
                        if (cvrFilter === '0-0') return cvrRounded === 0;
                        if (cvrFilter === '0-3') return cvrRounded > 0 && cvrRounded <= 3;
                        if (cvrFilter === '3-7') return cvrRounded > 3 && cvrRounded <= 7;
                        if (cvrFilter === '7-13') return cvrRounded > 7 && cvrRounded <= 13;
                        if (cvrFilter === '13plus') return cvrRounded > 13;
                        return true;
                    });
                }

                // Sold filter (mirrors Amazon tabulator). Stacks with the existing L30 min/max
                // filter so users can combine "Sold > 0" with a range. Parent rows have a
                // summary `doba L30`, so they participate naturally — no special-casing here.
                const soldFilter = $('#sold-filter').val();
                if (soldFilter && soldFilter !== 'all') {
                    table.addFilter(function(data) {
                        const dobaL30 = parseFloat(data['doba L30']) || 0;
                        if (soldFilter === 'sold') return dobaL30 > 0;
                        if (soldFilter === 'zero') return dobaL30 === 0;
                        return true;
                    });
                }

                const pl30TrendFilter = $('#pl30-trend-filter').val();
                if (pl30TrendFilter && pl30TrendFilter !== 'all') {
                    table.addFilter(function(data) {
                        if (isDobaParentRow(data)) return true;
                        const p = Math.round(((parseFloat(data["doba L7"]) || 0) / 7) * 30);
                        const l30 = Math.round(parseFloat(data["doba L30"]) || 0);
                        if (pl30TrendFilter === 'up') return p > l30;
                        if (pl30TrendFilter === 'down') return p < l30;
                        if (pl30TrendFilter === 'equal') return p === l30;
                        return true;
                    });
                }

                // DIL Filter (based on inventory and L30)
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

                // Growth Filter (optional min/max %, combined with sign filter when both set)
                const growthMin = parseFloat($('#growth-min-filter').val());
                const growthMax = parseFloat($('#growth-max-filter').val());
                
                if (!isNaN(growthMin) || !isNaN(growthMax)) {
                    table.addFilter(function(data) {
                        const l30 = parseFloat(data['doba L30']) || 0;
                        const l60 = parseFloat(data['doba L60']) || 0;
                        
                        let growth = 0;
                        if (l60 > 0) {
                            growth = ((l30 - l60) / l60) * 100;
                        } else if (l30 > 0) {
                            growth = 100;
                        }
                        
                        if (!isNaN(growthMin) && growth < growthMin) return false;
                        if (!isNaN(growthMax) && growth > growthMax) return false;
                        return true;
                    });
                }

                // L30 Sold Filter
                const l30SoldMin = parseFloat($('#l30-sold-min-filter').val());
                const l30SoldMax = parseFloat($('#l30-sold-max-filter').val());
                
                if (!isNaN(l30SoldMin) || !isNaN(l30SoldMax)) {
                    table.addFilter(function(data) {
                        const l30Sold = parseFloat(data['doba L30']) || 0;
                        
                        if (!isNaN(l30SoldMin) && l30Sold < l30SoldMin) return false;
                        if (!isNaN(l30SoldMax) && l30Sold > l30SoldMax) return false;
                        return true;
                    });
                }

                // L60 Sold Filter
                const l60SoldMin = parseFloat($('#l60-sold-min-filter').val());
                const l60SoldMax = parseFloat($('#l60-sold-max-filter').val());
                
                if (!isNaN(l60SoldMin) || !isNaN(l60SoldMax)) {
                    table.addFilter(function(data) {
                        const l60Sold = parseFloat(data['doba L60']) || 0;
                        
                        if (!isNaN(l60SoldMin) && l60Sold < l60SoldMin) return false;
                        if (!isNaN(l60SoldMax) && l60Sold > l60SoldMax) return false;
                        return true;
                    });
                }

                // SPFT Filter
                const spftMin = parseFloat($('#spft-min-filter').val());
                const spftMax = parseFloat($('#spft-max-filter').val());
                
                if (!isNaN(spftMin) || !isNaN(spftMax)) {
                    table.addFilter(function(data) {
                        const spft = parseFloat(data.spft) || 0;
                        
                        if (!isNaN(spftMin) && spft < spftMin) return false;
                        if (!isNaN(spftMax) && spft > spftMax) return false;
                        return true;
                    });
                }

                // NPFT Filter
                const npftMin = parseFloat($('#npft-min-filter').val());
                const npftMax = parseFloat($('#npft-max-filter').val());
                
                if (!isNaN(npftMin) || !isNaN(npftMax)) {
                    table.addFilter(function(data) {
                        const npft = parseFloat(data.NPFT_pct) || 0;
                        
                        if (!isNaN(npftMin) && npft < npftMin) return false;
                        if (!isNaN(npftMax) && npft > npftMax) return false;
                        return true;
                    });
                }

                // NROI% / NPFT% band filters (same bands as the column colours)
                const nroiBand = $('#nroi-filter').val();
                if (nroiBand && nroiBand !== 'all') {
                    table.addFilter(function(data) {
                        const n = parseFloat(data.Roi) || 0;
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
                        const n = parseFloat(data.NPFT_pct) || 0;
                        if (npftBand === 'lte-10') return n <= 10;
                        if (npftBand === '10-20') return n > 10 && n < 20;
                        if (npftBand === '20-33') return n >= 20 && n < 33;
                        if (npftBand === 'gte-33') return n >= 33;
                        return true;
                    });
                }

                // ROI Filter
                const roiFilter = $('#roi-filter').val();
                if (roiFilter !== 'all') {
                    table.addFilter(function(data) {
                        const roiVal = parseFloat(data.Roi) || 0;
                        if (roiFilter === 'lt40') return roiVal < 40;
                        if (roiFilter === '40-75') return roiVal >= 40 && roiVal < 75;
                        if (roiFilter === '75-125') return roiVal >= 75 && roiVal < 125;
                        if (roiFilter === 'gt125') return roiVal >= 125;
                        return true;
                    });
                }

                // DISC VS AMZ Min/Max Filter
                const discAmzMin = parseFloat($('#disc-amz-min-filter').val());
                const discAmzMax = parseFloat($('#disc-amz-max-filter').val());
                
                if (!isNaN(discAmzMin) || !isNaN(discAmzMax)) {
                    table.addFilter(function(data) {
                        const dobaPrice = parseFloat(data['doba Price']) || 0;
                        const amazonPrice = parseFloat(data.amazon_price) || 0;
                        
                        if (amazonPrice === 0 || dobaPrice === 0) return false;
                        
                        const discountPercent = (dobaPrice / amazonPrice * 100) - 100;
                        
                        if (!isNaN(discAmzMin) && discountPercent < discAmzMin) return false;
                        if (!isNaN(discAmzMax) && discountPercent > discAmzMax) return false;
                        return true;
                    });
                }

                // DISC VS AMZ Filter (show only non-competitive items)
                if (discVsAmzFilterActive) {
                    table.addFilter(function(data) {
                        const dobaPrice = parseFloat(data['doba Price']) || 0;
                        const amazonPrice = parseFloat(data.amazon_price) || 0;
                        
                        if (amazonPrice === 0 || dobaPrice === 0) return false;
                        
                        const discountPercent = (dobaPrice / amazonPrice * 100) - 100;
                        // Show only items with discount > -30% (red color items)
                        return discountPercent > -30;
                    });
                }
                if (priceGtLmpFilterActive && window.PriceGtLmpBadge) {
                    table.addFilter(function(data) {
                        return PriceGtLmpBadge.hasRedTriangle(data, 'doba Price');
                    });
                }
                if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
                    table.addFilter(function(data) {
                        return PriceLt80LmpBadge.hasPurpleTriangle(data, 'doba Price');
                    });
                }
                if (blueTriangleFilterActive) {
                    table.addFilter(function(data) {
                        return dobaHasBlueTriangle(data);
                    });
                }
                
                // Update select all checkbox after filter is applied
                setTimeout(function() {
                    updateSelectAllCheckbox();
                    updateVisibleRowsCount();
                }, 100);
                if (typeof syncDobaTriangleBadgeState === 'function') syncDobaTriangleBadgeState();
                queueMicrotask(function() {
                    if (sortSnapshot && sortSnapshot.length) {
                        try { table.setSort(sortSnapshot); } catch (eSort) { /* ignore */ }
                    }
                });
            }

            if (window.PriceGtLmpBadge) {
                PriceGtLmpBadge.bind({
                    badge: '#doba-price-gt-lmp-badge',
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
                    badge: '#doba-price-lt80-lmp-badge',
                    getActive: function() { return priceLt80LmpFilterActive; },
                    onToggle: function(on) {
                        priceLt80LmpFilterActive = on;
                        if (on) blueTriangleFilterActive = false;
                        applyFilters();
                    }
                });
            }
            $('#doba-blue-triangle-badge').on('click', function() {
                blueTriangleFilterActive = !blueTriangleFilterActive;
                if (blueTriangleFilterActive) {
                    priceGtLmpFilterActive = false;
                    priceLt80LmpFilterActive = false;
                }
                applyFilters();
                if (typeof updateSummary === 'function') updateSummary();
            });
            
            // Visible rows count shown in the table footer (like other pages)
            function ensureFooterVisibleRowsLabel() {
                const tableEl = document.getElementById('doba-table');
                if (!tableEl) return;
                const footer = tableEl.querySelector('.tabulator-footer');
                if (!footer || document.getElementById('doba-footer-visible-rows')) return;
                const el = document.createElement('span');
                el.id = 'doba-footer-visible-rows';
                el.textContent = 'Visible rows: 0';
                footer.insertBefore(el, footer.firstChild);
            }

            function updateVisibleRowsCount() {
                ensureFooterVisibleRowsLabel();
                const visibleData = table.getData("active");
                const visibleNonParentRows = visibleData.filter(row => !row.is_parent);
                const el = document.getElementById('doba-footer-visible-rows');
                if (el) el.textContent = 'Visible rows: ' + visibleNonParentRows.length;
            }

            $('#inventory-filter, #parent-filter, #missing-filter, #gpft-filter, #nroi-filter, #npft-filter, #cvr-filter, #sold-filter, #pl30-trend-filter').on('change', function() {
                applyFilters();
            });

            $('#sku-search, #parent-search').on('keyup input', function() {
                applyFilters();
            });

            // ROI filter handler
            $('#roi-filter').on('change', function() {
                applyFilters();
            });

            // DIL Filter click handlers
            $('.column-filter[data-column="dil_percent"]').on('click', function(e) {
                e.preventDefault();
                $('.column-filter[data-column="dil_percent"]').removeClass('active');
                $(this).addClass('active');
                
                const color = $(this).data('color');
                const circle = $(this).find('.status-circle').clone();
                const text = color === 'all' ? 'DIL%' : $(this).text().trim();
                $('#dilFilterDropdown').html(circle[0].outerHTML + ' ' + text.split(' ')[0]);
                
                applyFilters();
            });

            // L30 GPFT%/ROI from doba_daily_data (same source as /doba/daily-sales),
            // excluding "Pickup with a prepaid label".
            function fetchDobaSummaryMetrics() {
                fetch('/doba/summary-metrics')
                    .then(response => response.json())
                    .then(result => {
                        if (result.success && result.data) {
                            const data = result.data;
                            $('#pft-percentage-badge').text('GPFT: ' + parseFloat(data.pft_percentage).toFixed(1) + '%');
                            // Color the ROI badge by the same 4-bucket slab as the
                            // ROI filter dropdown (red < 40, yellow 40–75, green
                            // 75–125, pink ≥ 125). Mirrors /doba-tabulator-withoutship.
                            const _roiVal = parseFloat(data.roi_percentage) || 0;
                            let _roiBg;
                            if      (_roiVal < 40)  _roiBg = '#a00211';
                            else if (_roiVal < 75)  _roiBg = '#ffc107';
                            else if (_roiVal < 125) _roiBg = '#28a745';
                            else                    _roiBg = '#e83e8c';
                            $('#roi-percentage-badge')
                                .css({
                                    'background-color': _roiBg,
                                    'color': _roiBg === '#ffc107' ? '#000' : '#fff',
                                })
                                .text('ROI: ' + Math.round(_roiVal) + '%');
                            // L30 GPFT $ + Total COGS are hidden badges, but the
                            // assignments are preserved so the data lives on the
                            // node in case it's ever turned back on.
                            $('#pft-total-badge').text('L30 GPFT: $' + Math.round(parseFloat(data.total_pft)).toLocaleString());
                            $('#total-cogs-badge').text('Total COGS: $' + Math.round(parseFloat(data.total_cogs)).toLocaleString());
                            $('#metrics-date-badge').text('Date: ' + data.date);
                        }
                    })
                    .catch(error => {
                        console.error('Error fetching Doba metrics:', error);
                    });
            }

            // Update summary badges for SKU counts
            function updateSummary() {
                const tableData = table.getData("active");
                const filteredData = tableData.filter(row => !row.is_parent);
                
                // For missing count, use all data (not filtered by INV)
                const allData = table.getData();
                const allNonParentData = allData.filter(row => !row.is_parent);
                
                const totalSkus = filteredData.length;
                let l30ZeroSold = 0;
                let sold = 0;
                let missing = 0;
                let discVsAmzCount = 0;
                let totalL30Sales = 0;
                let totalL30COGS = 0;
                let totalL30Shipping = 0;

                filteredData.forEach(row => {
                    const inv = parseFloat(row.INV) || 0;
                    const dobaL30 = parseFloat(row['doba L30']) || 0;
                    const dobaPrice = parseFloat(row['doba Price']) || 0;
                    const lp = parseFloat(row.LP_productmaster) || 0;
                    const ship = parseFloat(row.Ship_productmaster) || 0;

                    // L30 0 SOLD: doba L30 == 0, INV > 0
                    if (dobaL30 === 0 && inv > 0) l30ZeroSold++;
                    // SOLD: count all SKUs with any doba L30
                    if (dobaL30 > 0) sold++;

                    totalL30Sales += dobaL30 * dobaPrice;
                    totalL30COGS += dobaL30 * lp;
                    totalL30Shipping += dobaL30 * ship;
                });

                // Calculate missing and disc vs amz from all data (not filtered)
                allNonParentData.forEach(row => {
                    const inv = parseFloat(row.INV) || 0;
                    const dobaL30 = parseFloat(row['doba L30']) || 0;
                    const dobaPrice = parseFloat(row['doba Price']) || 0;
                    const amazonPrice = parseFloat(row.amazon_price) || 0;
                    
                    // Missing: has inventory but not listed on Doba, excluding NR rows
                    if (row.is_missing_doba && (row.NR || '') !== 'NR' && (parseFloat(row.shopify_inv) || 0) > 0) missing++;

                    // DISC VS AMZ: Count items with discount > -30% (red color items)
                    if (amazonPrice > 0 && dobaPrice > 0) {
                        const discountPercent = (dobaPrice / amazonPrice * 100) - 100;
                        if (discountPercent > -30) discVsAmzCount++;
                    }
                });

                // L30 GPFT and L30 GPFT % (period-over-period growth badges removed —
                // see HTML comment above the badge bar for why L60 was unreliable).
                const l30Profit = totalL30Sales - totalL30COGS - totalL30Shipping;
                let l30GpftPercent = 0;
                if (totalL30Sales > 0) {
                    l30GpftPercent = (l30Profit / totalL30Sales) * 100;
                }

                $('#doba-total-sales-badge').text('Sales: $' + Math.round(totalL30Sales).toLocaleString());
                $('#total-skus').text('Rows: ' + Number(totalSkus).toLocaleString());
                $('#zero-sold-count').text('0 Sold: ' + l30ZeroSold);
                // sold-count is hidden; keep the assignment so the data lives on the node.
                $('#sold-count').text('SOLD: ' + sold);
                $('#missing-count').html('<i class="fas fa-exclamation-triangle"></i> Missing: ' + missing);
                if (window.PriceGtLmpBadge && table) {
                    PriceGtLmpBadge.update('#doba-price-gt-lmp-badge', table.getData(), 'doba', 'doba Price');
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.update('#doba-price-lt80-lmp-badge', table.getData(), 'doba', 'doba Price');
                }
                }
                let blueTriangleCount = 0;
                (table ? table.getData() : []).forEach(function(row) {
                    if (dobaHasBlueTriangle(row)) blueTriangleCount++;
                });
                $('#doba-blue-triangle-badge').html(
                    '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
                );
                if (typeof syncDobaTriangleBadgeState === 'function') syncDobaTriangleBadgeState();
                $('#disc-vs-amz-count').html('<i class="fas fa-chart-line"></i> VS AMZ: ' + discVsAmzCount);

                $('#pft-percentage-badge').text('GPFT: ' + l30GpftPercent.toFixed(1) + '%');
                // pft-total-badge is hidden; preserved for parity with the
                // controller-response handler above (and easy re-enable later).
                $('#pft-total-badge').text('L30 GPFT: $' + Math.round(l30Profit).toLocaleString());

                let dilOvL30 = 0, dilShopInv = 0, dilDInv = 0;
                (allTableData || []).forEach(function(row) {
                    if (isDobaParentRow(row)) return;
                    dilOvL30 += parseFloat(row.L30 || 0) || 0;
                    dilShopInv += parseFloat(row.shopify_inv || 0) || 0;
                    dilDInv += parseFloat(row.INV || 0) || 0;
                });
                const dilInv = dilShopInv > 0 ? dilShopInv : dilDInv;
                if (window.AnalyticsDilBadge) {
                    AnalyticsDilBadge.set(dilInv > 0 ? (dilOvL30 / dilInv) * 100 : 0, dilOvL30, dilInv);
                }
            }

            /**
             * Column visibility persistence — same as /shopify-b2c-pricing / TikTok.
             * Restore must show() checked columns and hide() unchecked ones.
             * Hiding-only left "checked" columns hidden after refresh when the
             * column def default is visible:false or after table.redraw(true).
             */
            let dobaColumnVisibilityMap = {};

            function dobaColumnField(col) {
                if (!col) return '';
                const def = (typeof col.getDefinition === 'function') ? (col.getDefinition() || {}) : {};
                return def.field || (typeof col.getField === 'function' ? col.getField() : '') || '';
            }

            function dobaVisibilityIsOn(v) {
                return v === true || v === 1 || v === '1' || v === 'true';
            }

            function readDobaColumnVisibilityLocal() {
                try {
                    const raw = localStorage.getItem(COLUMN_VIS_KEY);
                    const parsed = raw ? JSON.parse(raw) : {};
                    return (parsed && typeof parsed === 'object') ? parsed : {};
                } catch (e) {
                    return {};
                }
            }

            function writeDobaColumnVisibilityLocal(map) {
                try { localStorage.setItem(COLUMN_VIS_KEY, JSON.stringify(map || {})); } catch (e) {}
            }

            function applyDobaColumnVisibilityMap(map) {
                if (!table || !map || typeof map !== 'object') return;
                dobaColumnVisibilityMap = map;
                table.getColumns().forEach(function(col) {
                    const field = dobaColumnField(col);
                    if (!field || field === '_select' || field === 'sl_no') return;
                    if (!Object.prototype.hasOwnProperty.call(map, field)) return;
                    if (dobaVisibilityIsOn(map[field])) col.show();
                    else col.hide();
                });
            }

            function collectDobaColumnVisibility() {
                const visibility = {};
                if (!table) return visibility;
                table.getColumns().forEach(function(col) {
                    const field = dobaColumnField(col);
                    if (!field || field === '_select' || field === 'sl_no') return;
                    visibility[field] = !!col.isVisible();
                });
                return visibility;
            }

            function buildColumnDropdown(savedVisibility) {
                if (window.AnalyticsColVis) {
                    window.AnalyticsColVis.install({
                        getTable: function() { return table; },
                        menuId: 'column-dropdown-menu',
                        storageKey: 'doba_col_cats_v1',
                        skipFields: ['_select', 'sl_no'],
                        onSave: function() {
                            if (typeof saveColumnVisibilityToServer === 'function') saveColumnVisibilityToServer();
                        }
                    });
                    window.AnalyticsColVis.rebuild(savedVisibility || dobaColumnVisibilityMap || null);
                    return;
                }
                const menu = document.getElementById("column-dropdown-menu");
                if (!menu) return;
                const map = (savedVisibility && typeof savedVisibility === 'object')
                    ? savedVisibility
                    : dobaColumnVisibilityMap;

                const existingItems = menu.querySelectorAll('.column-toggle-item');
                existingItems.forEach(item => item.remove());

                table.getColumns().forEach(column => {
                    const field = dobaColumnField(column);
                    if (!field || field === 'sl_no' || field === '_select') return;

                    const isVisible = Object.prototype.hasOwnProperty.call(map, field)
                        ? dobaVisibilityIsOn(map[field])
                        : column.isVisible();
                    const item = document.createElement('label');
                    item.className = 'dropdown-item column-toggle-item d-flex align-items-center';
                    item.innerHTML = `
                        <input type="checkbox" class="form-check-input me-2"
                               data-column="${field}" data-field="${field}"
                               ${isVisible ? 'checked' : ''}>
                        ${column.getDefinition().title}
                    `;
                    menu.appendChild(item);
                });
            }

            function saveColumnVisibilityToServer() {
                if (!table) return;
                const visibility = collectDobaColumnVisibility();
                dobaColumnVisibilityMap = visibility;
                writeDobaColumnVisibilityLocal(visibility);

                fetch(TABULATOR_COLUMN_VISIBILITY_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    body: JSON.stringify({
                        channel: TABULATOR_COLUMN_CHANNEL,
                        visibility: visibility
                    })
                }).catch(err => console.error('Column visibility save failed:', err));
            }

            function applyColumnVisibilityFromServer() {
                if (!table) return Promise.resolve();
                return fetch(TABULATOR_COLUMN_VISIBILITY_URL + '?channel=' + encodeURIComponent(TABULATOR_COLUMN_CHANNEL), {
                        method: 'GET',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        }
                    })
                    .then(response => response.json())
                    .then(savedVisibility => {
                        const serverMap = (savedVisibility && typeof savedVisibility === 'object') ? savedVisibility : {};
                        const localMap = readDobaColumnVisibilityLocal();
                        const map = Object.assign({}, serverMap, localMap);
                        applyDobaColumnVisibilityMap(map);
                        buildColumnDropdown(map);
                    })
                    .catch(err => {
                        console.error('Column visibility load failed:', err);
                        const localMap = readDobaColumnVisibilityLocal();
                        applyDobaColumnVisibilityMap(localMap);
                        buildColumnDropdown(localMap);
                    });
            }

            // SPRICE is not editable — auto-saved from Sprc Dil (same as TikTok).

            // Std Diff follows the row when Std Prc or the Price changes.
            table.on('rowUpdated', function(row) {
                try {
                    const c = row.getCell('std_prc_diff');
                    if (!c) return;
                    const el = c.getElement();
                    el.innerHTML = dobaRenderStdPrcDiff(el, row.getData());
                } catch (e) { /* ignore */ }
            });

            // Wait for table to be built
            table.on('tableBuilt', function() {
                Promise.resolve(applyColumnVisibilityFromServer());
                if (window.AnalyticsDilBadge) {
                    AnalyticsDilBadge.init({ getRows: function() { return allTableData || []; } });
                }
                updateSummary();
                applyFilters(); // Apply default INV > 0 filter
            });

            if (window.ParentExpand) {
                ParentExpand.configure({
                    parentField: 'Parent',
                    skuField: '(Child) sku',
                    getTable: () => table,
                    getDataset: () => allTableData,
                    onAfterExpand: () => { if (typeof updateSummary === 'function') updateSummary(); },
                    onCollapse: () => { if (typeof applyFilters === 'function') applyFilters(); },
                });
                ParentExpand.bind();
            }

            // Sorting groups children under their parent's rolled-up value. S PRC rules and saves change the
            // children's SGPFT% / SGROI% / S PRC after load, so rebuild the parent rollup from the live rows
            // right before every sort, otherwise the groups sort on stale parent numbers and look unsorted.
            table.on('dataSorting', function() {
                try {
                    if (window.ParentExpand && ParentExpand.isExpanded()) return;
                    const live = table.getData();
                    if (Array.isArray(live) && live.length) dobaRollupParentRows(live);
                } catch (eRoll) { /* keep the previous rollup */ }
            });

            table.on('dataLoaded', function(data) {
                if (Array.isArray(data) && data.length) {
                    // ParentExpand.expand() replaces the table data with a single parent's
                    // children, which fires dataLoaded again. Without this guard allTableData would
                    // be overwritten by that subset and later filters would run against only
                    // those rows, leaving the table stuck on the expanded group.
                    if (window.ParentExpand && ParentExpand.isExpanded()) {
                        if (typeof ebayScheduleSprcDilAutoApply === 'function') {
                            ebayScheduleSprcDilAutoApply();
                        }
                        return;
                    }
                    allTableData = data;
                    if (window.ParentExpand) ParentExpand.captureDataset(data);
                }
                if (typeof ebayScheduleSprcDilAutoApply === 'function') {
                    ebayScheduleSprcDilAutoApply();
                }
                setTimeout(function() {
                    applyDobaColumnVisibilityMap(dobaColumnVisibilityMap);
                    buildColumnDropdown(dobaColumnVisibilityMap);
                }, 800);
                setTimeout(() => {
                    updateSummary();
                    updateVisibleRowsCount();
                    fetchDobaSummaryMetrics(); // Fetch financial metrics from marketplace_daily_metrics
                    // Refresh checkboxes to reflect selectedSkus set
                    $('.sku-select-checkbox').each(function() {
                        const sku = $(this).data('sku');
                        $(this).prop('checked', selectedSkus.has(sku));
                    });
                    updateSelectAllCheckbox();
                    updatePushButtonVisibility();
                }, 100);
            });

            table.on('renderComplete', function() {
                setTimeout(() => {
                    updateSummary();
                    updateVisibleRowsCount();
                    // Refresh checkboxes to reflect selectedSkus set
                    $('.sku-select-checkbox').each(function() {
                        const sku = $(this).data('sku');
                        $(this).prop('checked', selectedSkus.has(sku));
                    });
                    updateSelectAllCheckbox();
                    updatePushButtonVisibility();
                }, 100);
            });

            // Update Push to Doba button visibility based on SELECTED SKUs with SPRICE (like Amazon)
            function updatePushButtonVisibility() {
                // Only count selected SKUs that have SPRICE > 0
                let spriceCount = 0;
                selectedSkus.forEach(sku => {
                    const row = table.getRows().find(r => r.getData()['(Child) sku'] === sku);
                    if (row) {
                        const data = row.getData();
                        const shown = dobaDisplayedSprice(data);
                        if (!data.is_parent && shown > 0
                            && !dobaListingPriceEqualsSprice(data, shown)) {
                            spriceCount++;
                        }
                    }
                });
                
                if (spriceCount > 0) {
                    $('#push-to-doba-btn').show().html(`<i class="fas fa-upload"></i> Push to Doba (${spriceCount})`);
                } else {
                    $('#push-to-doba-btn').hide();
                }
            }

            // Toggle column from dropdown — persist choice (AnalyticsColVis handles its own checkboxes).
            document.getElementById("column-dropdown-menu").addEventListener("change", function(e) {
                if (!e.target || e.target.type !== 'checkbox') return;
                if (e.target.classList.contains('col-vis-field-toggle')
                    || e.target.classList.contains('col-vis-group-toggle')) {
                    return;
                }
                const columnField = e.target.getAttribute('data-field')
                    || e.target.getAttribute('data-column');
                const column = columnField ? table.getColumn(columnField) : null;
                if (!column) return;

                if (e.target.checked) {
                    column.show();
                } else {
                    column.hide();
                }
                saveColumnVisibilityToServer();
            });

            // Show All Columns button — also persists.
            document.getElementById("show-all-columns-btn").addEventListener("click", function() {
                table.getColumns().forEach(column => {
                    column.show();
                });
                buildColumnDropdown();
                saveColumnVisibilityToServer();
            });

            // Export CSV
            $('#export-csv-btn').on('click', function() {
                table.download("csv", "doba_pricing_cvr_export.csv");
            });

            // Toast notification
            function showToast(type, message) {
                const toast = $(`
                    <div class="toast align-items-center text-white bg-${type} border-0" role="alert">
                        <div class="d-flex">
                            <div class="toast-body">${message}</div>
                            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                        </div>
                    </div>
                `);
                $('.toast-container').append(toast);
                const bsToast = new bootstrap.Toast(toast[0]);
                bsToast.show();
                setTimeout(() => toast.remove(), 5000);
            }

            // ---- Edit Links (Buyer / Seller) ----
            let dobaEditLinksRow = null;
            window.openDobaEditLinksModal = function(row) {
                dobaEditLinksRow = row;
                const d = row.getData();
                $('#dobaEditLinksSku').text(d['(Child) sku'] || '');
                $('#dobaSellerLinkInput').val(d['S Link'] || '');
                $('#dobaBuyerLinkInput').val(d['B Link'] || '');
                const modalEl = document.getElementById('dobaEditLinksModal');
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            };

            $('#dobaSaveLinksBtn').on('click', function() {
                if (!dobaEditLinksRow) return;
                const sku = dobaEditLinksRow.getData()['(Child) sku'];
                const sellerLink = $('#dobaSellerLinkInput').val().trim();
                const buyerLink = $('#dobaBuyerLinkInput').val().trim();
                const $btn = $(this);
                $btn.prop('disabled', true).text('Saving...');
                $.ajax({
                    url: '/doba/save-links',
                    method: 'POST',
                    data: {
                        _token: $('meta[name="csrf-token"]').attr('content'),
                        sku: sku,
                        seller_link: sellerLink,
                        buyer_link: buyerLink
                    },
                    success: function(res) {
                        if (res && res.success) {
                            dobaEditLinksRow.update({
                                'S Link': res.seller_link || '',
                                'B Link': res.buyer_link || '',
                                'raw_data': { 'S Link': res.seller_link || '', 'B Link': res.buyer_link || '' }
                            }).then(function() {
                                dobaEditLinksRow.reformat();
                            }).catch(function() {
                                dobaEditLinksRow.reformat();
                            });
                            showToast('success', 'Links saved successfully');
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('dobaEditLinksModal')).hide();
                        } else {
                            showToast('danger', (res && res.message) || 'Failed to save links');
                        }
                    },
                    error: function(xhr) {
                        const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save links';
                        showToast('danger', msg);
                    },
                    complete: function() {
                        $btn.prop('disabled', false).text('Save');
                    }
                });
            });

            // Missing filter toggle on badge click — show only items not listed on Doba
            let missingFilterActive = false;
            $('#missing-count').on('click', function() {
                if (missingFilterActive) {
                    $('#missing-filter').val('');
                    $(this).css({ 'background-color': '#b02a37', 'color': '#ffffff' });
                    applyFilters();
                    showToast('info', 'Showing all items');
                } else {
                    $('#missing-filter').val('missing');
                    $(this).css({ 'background-color': '#ffc107', 'color': '#000' });
                    applyFilters();
                    const filteredCount = table.getData("active").filter(r => !r.is_parent).length;
                    showToast('warning', `Filtered to ${filteredCount} missing items`);
                }
                missingFilterActive = !missingFilterActive;
            });

            // DISC VS AMZ filter toggle on badge click
            $('#disc-vs-amz-count').on('click', function() {
                discVsAmzFilterActive = !discVsAmzFilterActive;
                
                if (discVsAmzFilterActive) {
                    $(this).css({
                        'background-color': '#28a745',
                        'color': '#ffffff'
                    });
                    applyFilters();
                    const filteredCount = table.getData("active").filter(row => !row.is_parent).length;
                    showToast('info', `Filtered to ${filteredCount} non-competitive items (discount > -30%)`);
                } else {
                    $(this).css({
                        'background-color': '#dc3545',
                        'color': '#ffffff'
                    });
                    applyFilters();
                    showToast('info', 'Showing all items');
                }
            });
        });
    </script>
@endsection
