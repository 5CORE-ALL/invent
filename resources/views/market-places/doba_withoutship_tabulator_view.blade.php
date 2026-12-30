@extends('layouts.vertical', ['title' => 'Doba Analytics Pre-Paid', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        /* ── #doba-withoutship-table: match /aliexpress-pricing spacing, headers, parent rows, footer ── */
        #doba-withoutship-table.tabulator {
            border: 1px solid #dee2e6 !important;
            border-radius: 8px !important;
            font-size: 11px !important;
        }
        #doba-withoutship-table .tabulator-header {
            background: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
        }
        #doba-withoutship-table .tabulator-row {
            min-height: 44px;
        }
        #doba-withoutship-table .tabulator-cell {
            padding: 4px 4px !important;
            vertical-align: middle !important;
        }
        #doba-withoutship-table .tabulator-header .tabulator-col .tabulator-col-content {
            padding: 4px 2px !important;
        }
        #doba-withoutship-table .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            white-space: nowrap;
            transform: rotate(180deg);
            height: 70px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            font-weight: 600;
        }
        #doba-withoutship-table .tabulator-header .tabulator-col {
            height: 72px !important;
        }
        #doba-withoutship-table .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0 !important;
        }
        #doba-withoutship-table .tabulator-row.nr-hide {
            background-color: rgba(220, 53, 69, 0.1) !important;
        }
        #doba-withoutship-table .tabulator-row.parent-row,
        #doba-withoutship-table .tabulator-row.parent-row .tabulator-cell {
            background-color: #fffef2 !important;
            font-weight: 700 !important;
            min-height: 48px !important;
        }
        #doba-withoutship-table .tabulator-row.parent-row .tabulator-cell {
            padding-top: 8px !important;
            padding-bottom: 8px !important;
            overflow: visible !important;
            vertical-align: middle !important;
            color: #1e3a5f;
        }
        #doba-withoutship-table .tabulator-row.parent-row:hover,
        #doba-withoutship-table .tabulator-row.parent-row:hover .tabulator-cell {
            background-color: #93c5fd !important;
        }
        #doba-withoutship-table .tabulator-cell[tabulator-field="thumb_image"],
        #doba-withoutship-table .tabulator-cell.tabulator-field-thumb_image {
            overflow: hidden;
            padding: 8px 10px !important;
        }
        #doba-withoutship-table .tabulator-footer {
            background: #f8fafc !important;
            border-top: 1px solid #e2e8f0 !important;
            padding: 10px 16px !important;
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 10px !important;
        }
        #doba-withoutship-table .tabulator-footer .tabulator-paginator {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
        }
        #doba-withoutship-table .tabulator-footer .tabulator-paginator .tabulator-page {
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
        #doba-withoutship-table .tabulator-footer .tabulator-paginator .tabulator-page:hover {
            background: #f1f5f9 !important;
            border-color: #cbd5e1 !important;
            color: #1e293b !important;
        }
        #doba-withoutship-table .tabulator-footer .tabulator-paginator .tabulator-page.active {
            background: #4361ee !important;
            border-color: #4361ee !important;
            color: #fff !important;
            font-weight: 600 !important;
            box-shadow: 0 2px 6px rgba(67, 97, 238, 0.3) !important;
        }
        #doba-withoutship-table .tabulator-footer .tabulator-paginator .tabulator-page[disabled] {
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

        /* Image column: thumb in cell; large preview is #dws-img-hover-preview (fixed, avoids frozen-col / overflow clip) */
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

        #dws-footer-visible-rows {
            font-weight: 600;
            color: #4361ee;
            font-size: 13px;
            white-space: nowrap;
        }

        /* DIL dropdown (manual, like AliExpress pricing) */
        .dws-manual-dropdown { position: relative; display: inline-block; }
        .dws-manual-dropdown .dropdown-menu {
            position: absolute; top: 100%; left: 0; z-index: 1050;
            display: none; min-width: 200px; padding: .5rem 0; margin: 0;
            background: #fff; border: 1px solid #dee2e6; border-radius: .375rem;
            box-shadow: 0 .125rem .25rem rgba(0, 0, 0, .075);
        }
        .dws-manual-dropdown.show .dropdown-menu { display: block; }
        .dws-dropdown-item {
            display: block; width: 100%; padding: .5rem 1rem; clear: both;
            font-weight: 400; color: #212529; text-decoration: none;
            background: transparent; border: 0; cursor: pointer; white-space: nowrap;
        }
        .dws-dropdown-item:hover { background: #e9ecef; }
        .dws-sc { display: inline-block; width: 12px; height: 12px; border-radius: 50%; margin-right: 6px; border: 1px solid #ddd; }
        .dws-sc.def { background: #6c757d; }
        .dws-sc.red { background: #dc3545; }
        .dws-sc.yellow { background: #ffc107; }
        .dws-sc.green { background: #28a745; }
        .dws-sc.pink { background: #e83e8c; }
        #dws-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .35rem;
            margin-bottom: .35rem;
        }
        #dws-toolbar .form-select,
        #dws-toolbar .form-control,
        #dws-toolbar .btn {
            height: 31px;
            font-size: 12px;
        }
        #dws-toolbar .form-select {
            flex: 0 0 auto;
            width: auto !important;
        }
        #dws-toolbar .btn {
            flex: 0 0 auto;
            padding: .2rem .45rem;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: .25rem;
        }
        #dws-toolbar .dropdown,
        #dws-toolbar .btn-group,
        #dws-toolbar .dws-manual-dropdown { flex: 0 0 auto; }
        #dws-toolbar #dws-sku-search {
            flex: 1 1 140px;
            min-width: 110px;
            max-width: 220px;
            width: auto !important;
        }
        #dws-toolbar #summary-stats,
        #dws-toolbar #summary-stats > .dws-badge-row { display: contents !important; }
        #dws-toolbar .badge {
            flex: 0 0 auto !important;
            min-width: 0 !important;
            font-size: 12px !important;
            font-weight: 700;
            padding: .25rem .4rem !important;
            white-space: nowrap;
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'doba_withoutship'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'doba_withoutship'])
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Doba Analytics Pre-Paid',
        'sub_title' => 'doba_daily_data: order type = Pickup with a prepaid label only',
    ])
    <div class="toast-container"></div>

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-1">

                <div id="dws-toolbar">
                <div id="summary-stats">
                    <div class="dws-badge-row">
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales & Profit">
                                <span id="dws-total-sales-badge"
                                      class="badge bg-primary text-center"
                                      style="font-weight:700; color: white !important; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;">Sales: $0</span>
                                <span id="pft-percentage-badge"
                                      class="badge bg-danger text-center"
                                      style="color: white; font-weight:700; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;">GPFT: 0%</span>
                                <span id="roi-percentage-badge"
                                      class="badge text-center"
                                      style="background-color: #6f42c1; color: white; font-weight:700; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;">ROI: 0%</span>
                                {{-- L30 GPFT $ and Total COGS badges hidden by request — the
                                     percentage versions (L30 GPFT % / L30 ROI %) carry the same
                                     signal in a more comparable form. The text(...) updaters in
                                     updateSummary() below still write to these IDs harmlessly
                                     (no-op on hidden nodes), so nothing else needs touching. --}}
                                <span id="pft-total-badge" class="badge bg-dark fs-6 p-2" style="color: white; font-weight:700; display:none;">L30 GPFT: $0</span>
                                <span id="total-cogs-badge" class="badge bg-secondary fs-6 p-2" style="color: white; font-weight:700; display:none;">Total COGS: $0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing & Sold">
                                {{-- Rows: count of SKUs currently passing all filters
                                     (excludes PARENT rows). Backed by table.getData("active")
                                     so it updates whenever filters change. --}}
                                <span id="total-skus"
                                      class="badge bg-info text-center"
                                      style="font-weight:700; color: #111 !important; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;"
                                      title="Number of SKU rows passing the current filters">Rows: 0</span>
                                <span id="zero-sold-count"
                                      class="badge bg-danger text-center"
                                      style="font-weight:700; color: white !important; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;">0 Sold: 0</span>
                                <span id="missing-count"
                                      class="badge text-center"
                                      style="background-color: #b02a37; color: white !important; font-weight:700; cursor: pointer; flex:1 1 0; min-width:90px; font-size:14px; padding:8px 10px;"
                                      title="Click to filter missing items"><i class="fas fa-exclamation-triangle"></i> Missing: 0</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'dobawithoutship'])
                            </x-analytics-card>
                            <x-analytics-card title="Price & LMP Alerts">
                                @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'dobawithoutship-price-gt-lmp-badge', 'pglChannelKey' => 'dobawithoutship', 'pglPriceField' => 'self_pick_price'])
                                @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'dobawithoutship-price-lt80-lmp-badge', 'pltChannelKey' => 'dobawithoutship', 'pltPriceField' => 'self_pick_price'])
                                <span id="doba_withoutship-blue-triangle-badge"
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

                    <select id="dws-row-type-filter" class="form-select form-select-sm" style="width:100px;">
                        <option value="all" selected>All Rows</option>
                        <option value="parents">Parents</option>
                        <option value="skus">SKUs</option>
                    </select>

                    <select id="dws-inv-filter" class="form-select form-select-sm" style="width:95px;" title="Inventory (INV)">
                        <option value="all">All INV</option>
                        <option value="zero">0 INV</option>
                        <option value="more" selected>&gt; 0 INV</option>
                    </select>

                    {{-- GPFT% filter — same 5-bucket slab as /topdawg-pricing
                         (Negative / 0-10 / 10-20 / 20-30 / 30+). Simpler than
                         the previous 8-bucket grid and matches the badge color
                         buckets on the page. --}}
                    <select id="dws-gpft-filter" class="form-select form-select-sm" style="width:100px;">
                        <option value="all">GPFT%</option>
                        <option value="negative">Negative</option>
                        <option value="0-10">0–10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-30">20–30%</option>
                        <option value="30plus">30%+</option>
                    </select>

                    {{-- ROI% filter — same 4-bucket slab as /topdawg-pricing
                         (< 40 / 40–75 / 75–125 / 125+). Matches the ROI badge
                         color buckets defined in updateSummary above (red /
                         yellow / green / pink). --}}
                    <select id="dws-roi-filter" class="form-select form-select-sm" style="width:100px;">
                        <option value="all">ROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-75">40–75%</option>
                        <option value="75-125">75–125%</option>
                        <option value="125plus">125%+</option>
                    </select>

                    <select id="dws-nroi-filter" class="form-select form-select-sm" style="width:100px;"
                            title="NROI% — same bands as the NROI% colours">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>
                    <select id="dws-npft-filter" class="form-select form-select-sm" style="width:100px;"
                            title="NPFT% — same bands as the NPFT% colours">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>

                    {{-- Sold dropdown (mirrors Amazon tabulator + /doba page). Backed by `doba L30`;
                         when filtering Sold > 0 / 0 Sold, only child rows with INV > 0 are shown.
                         IDs/values are unchanged so existing applyFilters() logic still matches. --}}
                    <select id="dws-al30-filter" class="form-select form-select-sm" style="width:100px;" title="Sold (Doba L30); when filtering 0 Sold or Sold > 0, only child rows with INV > 0">
                        <option value="all" selected>Sold</option>
                        <option value="more">Sold &gt; 0</option>
                        <option value="0">0 Sold</option>
                    </select>

                    <select id="pl30-trend-filter" class="form-select form-select-sm" style="width:110px;"
                            title="PD L30 arrow: Up = PD L30 &gt; L30, Down = PD L30 &lt; L30, Equal = same">
                        <option value="all" selected>PD L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>

                    <div class="dws-manual-dropdown">
                        <button class="btn btn-light btn-sm dws-dil-toggle" type="button" id="dws-dil-btn">
                            <span class="dws-sc def"></span>DIL%
                        </button>
                        <ul class="dropdown-menu">
                            <li><a class="dws-dropdown-item dws-dil-item active" href="#" data-color="all">
                                <span class="dws-sc def"></span>All DIL</a></li>
                            {{-- DIL bucket dropdown — three buckets after merging
                                 the old yellow band (16.7–25%) into red. Keeps the
                                 filter dropdown in lockstep with the cell color
                                 formatter and the /topdawg-pricing DIL filter. --}}
                            <li><a class="dws-dropdown-item dws-dil-item" href="#" data-color="red">
                                <span class="dws-sc red"></span>Red (&lt;25%)</a></li>
                            <li><a class="dws-dropdown-item dws-dil-item" href="#" data-color="green">
                                <span class="dws-sc green"></span>Green (25–50%)</a></li>
                            <li><a class="dws-dropdown-item dws-dil-item" href="#" data-color="pink">
                                <span class="dws-sc pink"></span>Pink (50%+)</a></li>
                        </ul>
                    </div>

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
                            <button class="dropdown-item" type="button" id="show-all-columns-btn">Show All Columns</button>
                            <div class="dropdown-divider"></div>
                        </div>
                    </div>
                    {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view) --}}
                    <div class="btn-group">
                        <button type="button" id="dws-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                            <i class="fas fa-percent"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" id="dws-price-pct-dropdown">
                            <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                        </ul>
                    </div>
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'doba_withoutship', 'amzRuleMode' => 'dec'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'doba_withoutship', 'amzRuleMode' => 'inc'])
                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'doba_withoutship'])
                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'doba_withoutship'])

                    <button id="push-to-doba-btn" class="btn btn-sm btn-primary" style="display: none;"
                            title="Push pickup / prepaid price (selfPickAnticipatedIncome) to Doba">
                        <i class="fas fa-upload"></i> Push Pickup Price
                    </button>
                    <input type="text" id="dws-sku-search" class="form-control form-control-sm" placeholder="SKU" autocomplete="off">
                </div>

            </div>
            <div class="card-body" style="padding: 0;">
                <!-- Discount Input Box (shown when SKUs are selected) -->
                <div id="discount-input-container" class="p-2 bg-light border-bottom" style="display: none;">
                    <div class="d-flex align-items-center gap-2">
                        <span id="dws-discount-type-block" class="d-flex align-items-center gap-2">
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
                <div id="doba-withoutship-table-wrapper" style="height: calc(100vh - 160px); display: flex; flex-direction: column;">
                    <div id="doba-withoutship-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Links Modal -->
    <div class="modal fade" id="dwsEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="dwsEditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="dwsSellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="dwsBuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="dwsSaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Doba Push API Response Modal -->
    <div class="modal fade" id="dwsPushResponseModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Doba Pickup Price — API Response</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="dws-push-response-summary" class="mb-2 small text-muted"></div>
                    <pre id="dws-push-response-body" class="bg-light border rounded p-3 mb-0"
                         style="max-height: 60vh; overflow: auto; white-space: pre-wrap; word-break: break-word; font-size: 12px;"></pre>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'doba_withoutship', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'doba_withoutship', 'amzRuleMode' => 'inc'])
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'doba_withoutship'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'doba_withoutship'])
@endsection

@section('script-bottom')
    <script>
        const COLUMN_VIS_KEY = "doba_withoutship_tabulator_column_visibility";
        /**
         * Server-persisted column visibility, same pattern as /ebay3-tabulator-view.
         * Toggling a checkbox in the "Columns" dropdown POSTs to
         * /tabulator-column-visibility with this channel name so the user's
         * choices survive page reloads. Channel is distinct from the
         * with-ship page so the two pages can keep different column layouts.
         */
        const TABULATOR_COLUMN_VISIBILITY_URL = '/tabulator-column-visibility';
        const TABULATOR_COLUMN_CHANNEL = 'doba_withoutship_tabulator';
        /** Omit ship in PFT/ROI/GPFT/promo/SPFT/self-pick math; LP column shows product LP (COGS). */
        const FORMULA_SHIP = 0;

        /*
         * ─── Margin formulas (single source of truth) ──────────────────────
         *
         * FORMULA_PERCENT is the Doba take-home margin pulled live from
         * MarketplacePercentage (admin-editable), divided by 100. It's the
         * EXACT same `$percentage` the controller uses to compute NPFT% /
         * NROI%, so SPFT% / SROI% will always match shape and value scale
         * when SPRICE = Price.
         *
         * --- Per-row N (current) margins, computed server-side ---
         *   NPFT % = ((Price × FORMULA_PERCENT − SHIP − LP) ÷ Price) × 100
         *   NROI % = ((Price × FORMULA_PERCENT − SHIP − LP) ÷ LP)    × 100
         *
         * --- Per-row S (seller-override) margins, computed client-side ---
         *   SPFT % = ((SPRICE × FORMULA_PERCENT − SHIP − LP) ÷ SPRICE) × 100
         *   SROI % = ((SPRICE × FORMULA_PERCENT − SHIP − LP) ÷ LP)     × 100
         *
         * --- S PRC on this page ---
         *   Dil + CVR back-solve S PRC so SNROI = Target NROI (Ship = 0).
         *   If Dil has no price, fall back to S Pick from /doba-tabulator.
         *
         * SHIP is FORMULA_SHIP (= 0 on this "without ship" page).
         * Changing the admin Doba percentage automatically updates BOTH N* and S* margins.
         */
        const FORMULA_PERCENT = {{ ($dobaPercentage ?? 95) / 100 }};

        function dwsEscapeHtml(s) {
            if (s == null || s === undefined) return '';
            return String(s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }
        function dwsAttrEscape(s) {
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
        let samePriceModeActive = false; // Fixed SPRICE for all selected
        let targetSnroiModeActive = false; // Prc Mode: S PRC set so SNROI% = typed target
        let targetSgroiModeActive = false; // Prc Mode: S PRC set so SGROI% = typed target
        let selectedSkus = new Set(); // Track selected SKUs across all pages
        window.AnalyticsPricePush?.useGrid(selectedSkus, d => dwsDisplayedSprice(d));
        let discVsAmzFilterActive = false; // Track DISC VS AMZ filter state
        let missingBadgeFilterActive = false; // Missing badge: INV > 0 and Doba L30 === 0
        let priceGtLmpFilterActive = false;
        let priceLt80LmpFilterActive = false;
        let blueTriangleFilterActive = false;
        let dwsColumnVisibilityMap = {};

        function isDobaWithoutshipParentRow(row) {
            if (!row) return false;
            if (row.is_parent === true) return true;
            const sku = String(row['(Child) sku'] || row.SKU || row.sku || '').toUpperCase();
            return sku.includes('PARENT');
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'doba_withoutship'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'doba_withoutship'])
        @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'generic', 'temuRuleLiveLabel' => 'Price'])
        /** SKUs cleared with the Clear SPRICE button stay blank until reload or a rule switch (the switch script empties the Set). Upper-case SKU keys. */
        window.amzSpriceClearedSkus = window.amzSpriceClearedSkus || new Set();
        function dwsSpriceIsCleared(data) {
            if (!data || !window.amzSpriceClearedSkus || window.amzSpriceClearedSkus.size === 0) return false;
            return window.amzSpriceClearedSkus.has(String(data['(Child) sku'] || '').trim().toUpperCase());
        }
        function dwsDisplayedSprice(data) {
            if (!data || isDobaWithoutshipParentRow(data)) return 0;
            if (dwsSpriceIsCleared(data)) return 0;
            // Set by hand in the Price Increase modal (S Pick = SPRICE - Ship): shown exactly as saved
            if (data.sprice_manual) {
                const m = parseFloat(data.sprice != null ? data.sprice : data.SPRICE) || 0;
                if (m > 0) return m;
            }
            if (typeof window.chStdPriceForRow === 'function') {
                const stdRule = Number(window.chStdPriceForRow(data)) || 0;
                if (stdRule > 0) return stdRule;
            }
            if (typeof chPromoSavedOrLiveSprice === 'function') {
                return Number(chPromoSavedOrLiveSprice(data)) || 0;
            }
            return parseFloat(data.sprice != null ? data.sprice : data.SPRICE) || 0;
        }
        function dwsAdsPercentForNet() {
            if (typeof ebayDilAdsPct === 'function') {
                const n = parseFloat(ebayDilAdsPct());
                if (isFinite(n) && n > 0) return n;
            }
            return 0;
        }
        function dwsSgroiPercent(row) {
            if (!row || isDobaWithoutshipParentRow(row)) {
                const n = parseFloat(row && row.sroi);
                return isFinite(n) ? n : null;
            }
            const sprice = dwsDisplayedSprice(row);
            const lp = parseFloat(row && row.LP_productmaster) || 0;
            if (!(sprice > 0) || !(lp > 0)) return null;
            return ((sprice * FORMULA_PERCENT) - FORMULA_SHIP - lp) / lp * 100;
        }
        function dwsSnpftDollars(row) {
            const sprice = dwsDisplayedSprice(row);
            if (!(sprice > 0)) return null;
            const lp = parseFloat(row && row.LP_productmaster) || 0;
            return (sprice * FORMULA_PERCENT) - FORMULA_SHIP - lp
                - (sprice * (dwsAdsPercentForNet() / 100));
        }
        function chPromoSpriceFromTargetRoi(d, roiPct) {
            const lp = parseFloat(d && (d.LP_productmaster != null ? d.LP_productmaster : d.lp)) || 0;
            if (!(lp > 0)) return 0;
            const roi = isFinite(Number(roiPct)) ? Number(roiPct) : 0;
            const ads = dwsAdsPercentForNet();
            const denom = FORMULA_PERCENT - (ads / 100);
            if (!(denom > 0)) return 0;
            const price = (lp * (1 + roi / 100)) / denom;
            if (isFinite(price) && price > 0) return Math.round(price * 100) / 100;
            const copied = Number(d && (d.doba_tabulator_s_pick != null
                ? d.doba_tabulator_s_pick : d.DOBA_TABULATOR_S_PICK)) || 0;
            return copied > 0 ? Math.round(copied * 100) / 100 : 0;
        }
        window.chPromoSpriceFromTargetRoi = chPromoSpriceFromTargetRoi;
        /**
         * Prc Mode target: exact S PRC (to the cent) that makes SGROI% or SNROI% equal the target.
         *   SGROI% = (S × margin − Ship − LP) ÷ LP,  SNROI% = SGROI% − Ads% × S ÷ LP
         */
        function dwsPriceForTargetRoi(d, targetPct, kind) {
            const t = parseFloat(targetPct);
            const lp = parseFloat(d && (d.LP_productmaster != null ? d.LP_productmaster : d.lp)) || 0;
            if (!isFinite(t) || !(lp > 0)) return 0;
            const adsFrac = (kind === 'snroi') ? (dwsAdsPercentForNet() / 100) : 0;
            const denom = FORMULA_PERCENT - adsFrac;
            if (!(denom > 0)) return 0;
            const price = (lp * (1 + t / 100) + FORMULA_SHIP) / denom;
            return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
        }
        function dwsSnroiFromRule(row) {
            if (!row || isDobaWithoutshipParentRow(row)) return null;
            if (typeof ebayDilGroiTargetGroi !== 'function') return null;
            const rule = ebayDilGroiTargetGroi(row);
            if (rule == null || !isFinite(rule)) return null;
            const meta = typeof ebayDilGroiMetaForRow === 'function' ? ebayDilGroiMetaForRow(row) : null;
            const sprice = dwsDisplayedSprice(row);
            if (meta && meta.lmpCapped) return null;
            if (meta && meta.sprc > 0 && sprice > 0
                && Math.round(sprice * 100) !== Math.round(Number(meta.sprc) * 100)) {
                return null;
            }
            return rule;
        }
        function dwsSnroiPercent(row) {
            const fromRule = dwsSnroiFromRule(row);
            if (fromRule != null) return fromRule;
            const snpft = dwsSnpftDollars(row);
            const lp = parseFloat(row && row.LP_productmaster) || 0;
            if (snpft == null || !(lp > 0)) return null;
            return (snpft / lp) * 100;
        }
        function dobaWithoutshipRowSpriceForAlert(data) {
            return dwsDisplayedSprice(data);
        }
        function dobaWithoutshipHasBlueTriangle(data) {
            if (isDobaWithoutshipParentRow(data)) return false;
            if (!(parseFloat(data && data.INV) > 0)) return false;
            const sprice = dobaWithoutshipRowSpriceForAlert(data);
            const price = parseFloat(data && (data.self_pick_price != null ? data.self_pick_price : data['doba Price'])) || 0;
            return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
        }
        window.dobaWithoutshipHasBlueTriangle = dobaWithoutshipHasBlueTriangle;
        function dobaWithoutshipListingPriceEqualsSprice(data, spriceOverride) {
            const price = parseFloat(data && (data.self_pick_price != null ? data.self_pick_price : data['doba Price'])) || 0;
            const sprice = spriceOverride != null
                ? (parseFloat(spriceOverride) || 0)
                : dobaWithoutshipRowSpriceForAlert(data);
            return price > 0 && sprice > 0 && Math.round(price * 100) === Math.round(sprice * 100);
        }
        function syncDobaWithoutshipTriangleBadgeState() {
            $('#doba_withoutship-blue-triangle-badge').css({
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
                $(document).on('mouseenter', '#doba-withoutship-table .dws-img-hover-wrap', function (e) {
                    const sm = this.querySelector('.dws-thumb-sm');
                    if (!sm || !sm.getAttribute('src')) return;
                    popup.src = sm.src;
                    popup.style.display = 'block';
                    clientX = e.clientX;
                    clientY = e.clientY;
                    positionPopup();
                });
                $(document).on('mousemove', '#doba-withoutship-table .dws-img-hover-wrap', function (e) {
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
                $(document).on('mouseleave', '#doba-withoutship-table .dws-img-hover-wrap', function () {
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

            function syncDwsDiscountBarForMode() {
                const $inp = $('#discount-percentage-input');
                if (samePriceModeActive) {
                    $('#dws-discount-type-block').addClass('d-none');
                    $('#discount-input-label').text('Price ($):');
                    $inp.attr('placeholder', 'Enter SPRICE for all selected');
                    $inp.removeAttr('max');
                } else if (targetSnroiModeActive || targetSgroiModeActive) {
                    $('#dws-discount-type-block').addClass('d-none');
                    $('#discount-input-label').text('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):');
                    $inp.attr('placeholder', 'e.g. 25 (can be negative)');
                    $inp.removeAttr('max');
                } else {
                    $('#dws-discount-type-block').removeClass('d-none');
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
            function dwsPrcModeBtnUi($btn) {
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

            function syncDwsPriceModeUi() {
                const $btn = $('#dws-price-mode-btn');
                const selectColumn = table.getColumn('_select');
                syncDwsDiscountBarForMode();
                dwsPrcModeBtnUi($btn);
                if (decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) {
                    selectColumn.show();
                    return;
                }
                // Selection column is now always visible (moved to the first column,
                // before Img). Don't hide it on mode-off — just clear the selection.
                if (selectColumn && !selectColumn.isVisible()) selectColumn.show();
                selectedSkus.clear();
                $('.sku-select-checkbox').prop('checked', false);
                $('#select-all-checkbox').prop('checked', false);
                $('#discount-input-container').hide();
                updateSelectedCount();
            }

            $(document).on('click', '#dws-price-pct-dropdown a[data-mode]', function(e) {
                e.preventDefault();
                const mode = $(this).data('mode');
                decreaseModeActive = (mode === 'decrease');
                increaseModeActive = (mode === 'increase');
                samePriceModeActive = (mode === 'same');
                targetSnroiModeActive = (mode === 'target_snroi');
                targetSgroiModeActive = (mode === 'target_sgroi');
                $('#discount-percentage-input').val('');
                syncDwsPriceModeUi();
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
            function dobaWsPersistClearThenSave(sku, fill, row) {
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
                        url: '/doba/save-sprice-withoutship',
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
                    url: '/doba/save-sprice-withoutship',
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
                        url: '/doba/save-sprice-withoutship',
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
                    const ship = FORMULA_SHIP;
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
                        const newPrice = isTargetMode ? dwsPriceForTargetRoi(rowData, inputValue, targetKind) : fixedPrice;
                        if (isTargetMode && !(newPrice > 0)) {
                            errorCount++;
                            currentIndex++;
                            setTimeout(processNextSamePrice, 50);
                            return;
                        }
                        const selfPickValue = parseFloat(Math.max(0, newPrice - ship).toFixed(2));
                        row.update({ apply_status: 'applying' });
                        const lp = parseFloat(rowData.LP_productmaster) || 0;
                        let spftValue = 0;
                        let sroiValue = 0;
                        if (newPrice > 0 && lp > 0) {
                            spftValue = ((newPrice * FORMULA_PERCENT) - ship - lp) / newPrice * 100;
                            sroiValue = ((newPrice * FORMULA_PERCENT) - ship - lp) / lp       * 100;
                        }
                        dobaWsPersistClearThenSave(sku, {
                            sprice: newPrice,
                            spft_percent: spftValue.toFixed(2),
                            sroi_percent: sroiValue.toFixed(2),
                            s_self_pick: selfPickValue
                        }, row)
                        .done(function() {
                            // Intentionally NOT setting `self_pick_price` here.
                            // self_pick_price drives the "Price" column and must
                            // stay independent of SPRICE — editing SPRICE (via
                            // Same Price / Decrease / Increase / Target apply)
                            // changes seller-side margins, not the displayed
                            // Price column. Same convention as cellEdited.
                            row.update({
                                sprice: newPrice,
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
                        const currentPrice = parseFloat(rowData.self_pick_price) || 0;
                        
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
                        
                        // Calculate Self Pick Price = SPRICE - SHIP (ship excluded on this page)
                        const ship = FORMULA_SHIP;
                        const calculatedSelfPick = Math.max(0, newPrice - ship);
                        const selfPickValue = parseFloat(calculatedSelfPick.toFixed(2));
                        
                        // Calculate SPFT and SROI with new price
                        const lp = parseFloat(rowData.LP_productmaster) || 0;
                        
                        let spftValue = 0;
                        let sroiValue = 0;
                        if (newPrice > 0 && lp > 0) {
                            spftValue = ((newPrice * FORMULA_PERCENT) - ship - lp) / newPrice * 100;
                            sroiValue = ((newPrice * FORMULA_PERCENT) - ship - lp) / lp       * 100;
                        }
                        
                        dobaWsPersistClearThenSave(sku, {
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

            function dwsApplyRuleSpriceToRow(row, price) {
                const d = row.getData() || {};
                const lp = parseFloat(d.LP_productmaster) || 0;
                const ship = FORMULA_SHIP;
                const margin = (typeof FORMULA_PERCENT === 'number' && FORMULA_PERCENT > 0) ? FORMULA_PERCENT : 0.95;
                const spft = price > 0 ? ((price * margin) - ship - lp) / price * 100 : 0;
                const sroi = lp > 0 ? ((price * margin) - ship - lp) / lp * 100 : 0;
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

            // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only, never a push.
            const chRuleAdapter = {
                table: () => table,
                sku: d => d && d['(Child) sku'],
                isParent: d => isDobaWithoutshipParentRow(d),
                // DIL column = OV L30 / Shop INV (ov_dil), so the Shop INV is the base for DIL
                inv: d => parseFloat(d && d.shopify_inv) || 0,
                // same base price the page's own Decrease / Increase Apply takes the % off (the "Price" column)
                price: d => parseFloat(d && d.self_pick_price) || 0,
                l30: d => parseFloat(d && d.L30) || 0,
                // CVR = Doba L30 sold / OV L30 (same value the server sends as 'CVR%'; this page has no CVR column)
                cvr: d => { const ov = parseFloat(d && d.L30) || 0; return ov > 0 ? ((parseFloat(d && d['doba L30']) || 0) / ov) * 100 : 0; },
                // this page shows GPFT / GROI columns (fields NPFT_pct / Roi)
                npft: d => parseFloat(d && d.NPFT_pct) || 0,
                nroi: d => parseFloat(d && d.Roi) || 0,
                sold: d => parseFloat(d && d['doba L30']) || 0,
                // no CVR trend on this page, so no trend member
                save: (sku, price, row) => {
                    let sprice = Number(price);
                    if (row && sprice > 0 && typeof chPromoFinalSpriceToSave === 'function') {
                        const capped = Number(chPromoFinalSpriceToSave(row.getData(), sprice));
                        if (capped > 0) sprice = capped;
                    }
                    sprice = parseFloat(sprice.toFixed(2));
                    if (!(sprice > 0)) return Promise.reject(new Error('A positive S PRC is required'));
                    const rd = (row && row.getData()) || {};
                    const lp = parseFloat(rd.LP_productmaster) || 0;
                    const spft = ((sprice * FORMULA_PERCENT) - FORMULA_SHIP - lp) / sprice * 100;
                    const sroi = lp > 0 ? ((sprice * FORMULA_PERCENT) - FORMULA_SHIP - lp) / lp * 100 : 0;
                    const fill = {
                        sprice: sprice,
                        spft_percent: spft.toFixed(2),
                        sroi_percent: sroi.toFixed(2),
                        s_self_pick: parseFloat(Math.max(0, sprice - FORMULA_SHIP).toFixed(2))
                    };
                    if (row) row.update({ apply_status: 'applying' });
                    return new Promise(function(resolve, reject) {
                        dobaWsPersistClearThenSave(sku, fill, row).then(function(res) {
                            resolve(Object.assign({}, res || {}, { _chRulePrice: Number(fill.sprice) || sprice }));
                        }, function(xhr) {
                            if (row) row.update({ apply_status: 'error' });
                            reject({ error: true, xhr: xhr });
                        });
                    });
                },
                applySaved: (row, sku, price, response) => {
                    dwsApplyRuleSpriceToRow(row, (response && response._chRulePrice) || price);
                    try { row.reformat(); } catch (e) { /* ignore */ }
                },
                toast: (type, message) => showToast(type === 'error' ? 'danger' : type, message)
            };
            @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'doba_withoutship', 'amzRuleMode' => 'dec'])
            @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'doba_withoutship', 'amzRuleMode' => 'inc'])

            $('#clear-sprice-selected-btn').on('click', function() {
                if (selectedSkus.size === 0) {
                    showToast('danger', 'Please select SKUs first');
                    return;
                }

                if (!confirm('Are you sure you want to clear SPRICE for ' + selectedSkus.size + ' selected SKU(s)?')) {
                    return;
                }

                // The S PRC cell repaints the live rule price when nothing is stored, so remember the cleared SKUs:
                // they stay blank (no refill from the rule) until reload or the ON rule is switched.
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
                    url: '/doba/save-sprice-withoutship',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                    data: { updates: zeros, _token: token }
                }).done(function() {
                    showToast('success', 'SPRICE cleared for ' + items.length + ' SKU(s)');
                }).fail(function() {
                    showToast('danger', 'Failed to clear SPRICE data');
                }).always(function() {
                    try { table.getRows('visible').forEach(function(r) { try { r.reformat(); } catch (e) { /* ignore */ } }); } catch (e) { /* ignore */ }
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
                        const ship = FORMULA_SHIP;
                        
                        // Calculate SPFT and SROI
                        const spftValue = suggestedPrice > 0 ? ((suggestedPrice * FORMULA_PERCENT) - ship - lp) / suggestedPrice * 100 : 0;
                        const sroiValue = lp > 0 ? (((suggestedPrice * FORMULA_PERCENT) - ship - lp) / lp) * 100 : 0;
                        const selfPickValue = suggestedPrice * FORMULA_PERCENT;
                        
                        // Update row
                        row.update({
                            sprice: suggestedPrice.toFixed(2),
                            spft: spftValue.toFixed(2),
                            sroi: sroiValue.toFixed(2),
                            s_self_pick: selfPickValue.toFixed(2)
                        });
                        
                        row.reformat();
                        
                        dobaWsPersistClearThenSave(sku, {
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
                        const ship = FORMULA_SHIP;
                        
                        // Calculate SPFT and SROI
                        const spftValue = suggestedPrice > 0 ? ((suggestedPrice * FORMULA_PERCENT) - ship - lp) / suggestedPrice * 100 : 0;
                        const sroiValue = lp > 0 ? (((suggestedPrice * FORMULA_PERCENT) - ship - lp) / lp) * 100 : 0;
                        const selfPickValue = suggestedPrice * FORMULA_PERCENT;
                        
                        // Update row
                        row.update({
                            sprice: suggestedPrice.toFixed(2),
                            spft: spftValue.toFixed(2),
                            sroi: sroiValue.toFixed(2),
                            s_self_pick: selfPickValue.toFixed(2)
                        });
                        
                        row.reformat();
                        
                        dobaWsPersistClearThenSave(sku, {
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


            /** Std Prc vs Amz price: reduce / hold / increase → red / yellow / green. */
            function dwsStdPrcChangeDotMeta(stdPrc, comparePrice) {
                const sp = parseFloat(stdPrc);
                const ap = parseFloat(comparePrice);
                if (!isFinite(sp) || sp <= 0 || !isFinite(ap) || ap <= 0) return null;
                const sp2 = sp.toFixed(2);
                const ap2 = ap.toFixed(2);
                if (parseFloat(sp2) < parseFloat(ap2)) {
                    return { kind: 'reduce', color: '#dc3545', title: 'Reduce vs Amz price' };
                }
                if (parseFloat(sp2) > parseFloat(ap2)) {
                    return { kind: 'increase', color: '#28a745', title: 'Increase vs Amz price' };
                }
                return null;
            }

            function dwsStdPrcChangeDotHtml(stdPrc, comparePrice) {
                const meta = dwsStdPrcChangeDotMeta(stdPrc, comparePrice);
                if (!meta) return '';
                return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
                    'background:' + meta.color + ';flex-shrink:0;" title="' + meta.title + ' — STD Price (shared with Amazon)"></span>';
            }

            function applyDwsStandardPriceToLinkedRows(sku, std, appliedSkus) {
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
                    const rowSku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim();
                    if (!rowSku) return;
                    const rowKey = rowSku.toUpperCase();
                    const linked = Array.isArray(d.linked_lmp_skus) ? d.linked_lmp_skus : [];
                    const inGroup = appliedSet.has(rowKey)
                        || linked.some(function(s) { return String(s || '').trim().toUpperCase() === target; })
                        || (target && rowKey === target);
                    if (!inGroup) return;
                    r.update({ standard_price: std, STANDARD_PRICE: std });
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
                applyDwsStandardPriceToLinkedRows(sku, saved, detail.applied_skus);
            });

            table = new Tabulator("#doba-withoutship-table", {
                ajaxURL: "/doba-data-view-withoutship",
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
                            const selfPickPriceVal = Number(item.self_pick_price) || 0;
                            const price = selfPickPriceVal;
                            const listPriceCol = Number(item.doba_list_price) || 0;
                            const amazonPrice = Number(item.amazon_price) || 0;
                            const shipDisplay = Number(item.Ship_productmaster) || 0;
                            const ship = FORMULA_SHIP;
                            const lp = Number(item.LP_productmaster) || 0;
                            
                            // Calculate DISC VS AMZ for sorting
                            let discVsAmz = 0;
                            if (amazonPrice > 0 && price > 0) {
                                discVsAmz = (price / amazonPrice * 100) - 100;
                            }
                            
                            // Use PFT_percentage and ROI_percentage from controller (already in percentage form)
                            const npft_pct = Number(item.PFT_percentage) || 0;
                            const roi_pct = Number(item.ROI_percentage) || 0;
                            const sold = Number(item['doba L30']) || 0;
                            const promo = sold === 0 ? price * 0.90 : 0;
                            const promo_pu = promo - ship;

                            // SPFT and SROI calculations using same formula as PFT and ROI
                            const tabPick = Number(item.doba_tabulator_s_pick) || 0;
                            const sprice = tabPick > 0 ? tabPick : (Number(item.SPRICE) || 0);
                            // SPFT / SROI use the exact same formula as the backend's
                            // NPFT / NROI (see header comment block above) — only the
                            // input price differs (SPRICE here vs Price for N*).
                            const spft    = sprice > 0 ? ((sprice * FORMULA_PERCENT) - ship - lp) / sprice * 100 : 0;
                            const sprofit = sprice > 0 ?  (sprice * FORMULA_PERCENT) - ship - lp               : 0;
                            const sroi    = (lp > 0 && sprice > 0) ? (((sprice * FORMULA_PERCENT) - ship - lp) / lp) * 100 : 0;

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
                                growth_percent: 0, // Calculated in formatter
                                self_pick_price: selfPickPriceVal,
                                'doba Price': selfPickPriceVal,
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
                                NR: item.NR || '',
                                NPFT_pct: npft_pct,
                                Promo: promo,
                                Promo_PU: promo_pu,
                                missing: (inv > 0 && dobaL30 === 0) ? 1 : 0, // Missing indicator: has inventory but not selling
                                LP_productmaster: lp,
                                Ship_productmaster: shipDisplay,
                                doba_tabulator_s_pick: tabPick,
                                sprice: sprice,
                                spft: item.SPFT || spft,
                                sprofit: sprofit,
                                sroi: item.SROI || sroi,
                                s_self_pick: tabPick > 0 ? tabPick : (Number(item.S_SELF_PICK) || sprice || 0),
                                s_l30: Number(item.s_l30) || 0,  // S L30 from doba_daily_data
                                doba_list_price: listPriceCol,
                                msrp: Number(item.msrp) || 0,
                                map: Number(item.map) || 0,
                                push_status: item.PUSH_STATUS || null, // Saved push status from DB
                                push_status_updated_at: item.PUSH_STATUS_UPDATED_AT || null // Timestamp when push status was updated
                            };
                        });
                        allTableData = processedData;
                        if (window.ParentExpand) ParentExpand.captureDataset(processedData);
                        return processedData;
                    }
                    return [];
                },
                pagination: "local",
                paginationSize: 50,
                paginationSizeSelector: [25, 50, 100, 200, 500, 1000, true], // true = All
                layout: "fitColumns",
                responsiveLayout: false,
                placeholder: "No Data Available",
                selectable: false,
                headerFilterPlaceholder: "",
                columnDefaults: {
                    hozAlign: "center",
                    headerHozAlign: "center",
                    minWidth: 38,
                    resizable: true,
                },
                columns: [
                    {
                        // Selection column — now FIRST (before Img) and visible by
                        // default. Frozen so it stays pinned to the left when the
                        // user scrolls horizontally, matching the Img / SKU column.
                        // Mode toggles (Decrease / Increase / Same Price) still wire
                        // through `selectColumn.show()`, but no longer hide it on
                        // mode-off (see syncDwsPriceModeUi above).
                        field: "_select",
                        hozAlign: "center",
                        headerSort: false,
                        visible: true,
                        frozen: true,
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
                            return `<input type="checkbox" class="sku-select-checkbox" data-sku="${sku}" ${isSelected ? 'checked' : ''} style="cursor: pointer;">`;
                        }
                    },
                    {
                        title: "Img",
                        field: "thumb_image",
                        // No explicit width — Tabulator will auto-size the column
                        // to fit its content (the 36×36 thumbnail + small gutters)
                        // instead of being clipped to a hard 44 px box.
                        widthGrow: 1,
                        minWidth: 50,
                        frozen: true,
                        headerSort: false,
                        resizable: true,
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
                            return '<div class="dws-img-hover-wrap"><img class="dws-thumb-sm" src="' + safe + '" alt="" loading="lazy" style="max-width:36px;max-height:36px;object-fit:contain;"></div>';
                        }
                    },
                    { title: "Parent", field: "Parent", sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" }, visible: false, width: 120 },
                    (window.ParentExpand ? ParentExpand.columnDef() : { title: 'P', field: '_parent_expand', width: 36, frozen: true, headerSort: false }),
                    {
                        title: "SKU",
                        field: "(Child) sku",
                        sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                        // No explicit width — column auto-sizes to fit the longest
                        // SKU. widthGrow lets it claim its share of available space
                        // under fitColumns layout, minWidth prevents collapse, and
                        // resizable lets the user drag the header to taste.
                        widthGrow: 2,
                        minWidth: 110,
                        resizable: true,
                        frozen: true,
                        hozAlign: "left",
                        headerHozAlign: "left",
                        formatter: function(cell, formatterParams) {
                            const value = cell.getValue();
                            const rawData = cell.getRow().getData().raw_data || {};
                            const buyerLink = rawData['B Link'] || '';
                            const sellerLink = rawData['S Link'] || '';
                            const copyBtn = '<button type="button" class="btn btn-link btn-sm py-0 px-1 dws-copy-sku" data-sku="' + dwsAttrEscape(value) + '" title="Copy SKU"><i class="fa-regular fa-copy"></i></button>';
                            
                            /* Image preview only in Img column — SKU tooltip: links only */
                            if (buyerLink || sellerLink) {
                                return (
                                    '<div class="sku-tooltip-container d-flex align-items-center gap-1 flex-wrap">' +
                                    '<span class="sku-text">' + dwsEscapeHtml(value) + '</span>' +
                                    copyBtn +
                                    '<div class="sku-tooltip">' +
                                    (buyerLink ? '<div class="sku-link"><a href="' + dwsAttrEscape(buyerLink) + '" target="_blank" rel="noopener noreferrer">Buyer link</a></div>' : '') +
                                    (sellerLink ? '<div class="sku-link"><a href="' + dwsAttrEscape(sellerLink) + '" target="_blank" rel="noopener noreferrer">Seller link</a></div>' : '') +
                                    '</div></div>'
                                );
                            }
                            return '<div class="d-flex align-items-center gap-1 flex-wrap"><span class="sku-text">' + dwsEscapeHtml(value) + '</span>' + copyBtn + '</div>';
                        }
                    },
                    {
                        title: "B/S",
                        field: "links_column",
                        width: 42,
                        frozen: true,
                        hozAlign: "center",
                        headerSort: false,
                        tooltip: "Double-click to add / edit links",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const raw = d.raw_data || {};
                            const b = raw['B Link'] || d['B Link'] || '';
                            const s = raw['S Link'] || d['S Link'] || '';
                            let html = '<div style="display:flex;flex-direction:column;gap:1px;line-height:1.1;">';
                            if (s) html += '<a href="' + dwsAttrEscape(s) + '" target="_blank" rel="noopener noreferrer" style="font-size:11px;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> S</a>';
                            if (b) html += '<a href="' + dwsAttrEscape(b) + '" target="_blank" rel="noopener noreferrer" style="font-size:11px;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> B</a>';
                            if (!s && !b) html += '<span class="text-muted" style="font-size:12px;">-</span>';
                            html += '</div>';
                            return html;
                        },
                        cellDblClick: function(e, cell) {
                            if (cell.getRow().getData().is_parent) return;
                            openDwsEditLinksModal(cell.getRow());
                        }
                    },
                    
                    {
                        title: "Inv",
                        field: "shopify_inv",
                        width: 80,
                        sorter: "number",
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value.toString();
                        }
                    },
                    {
                        title: "D INV",
                        field: "INV",
                        width: 70,
                        sorter: "number",
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value.toString();
                        }
                    },
                    {
                        title: "OV L30",
                        field: "L30",
                        width: 70,
                        sorter: "number",
                        formatter: function(cell, formatterParams) {
                            return parseFloat(cell.getValue()) || 0;
                        }
                    },
                    {
                        title: "DIL",
                        field: "ov_dil",
                        headerTooltip: "OV L30 ÷ Shop INV. Same Dil as /amazon-tabulator-view. D INV is not used.",
                        width: 80,
                        sorter: "number",
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            const percent = value * 100;
                            let style = '';
                            // DIL color buckets: red < 25, green 25–50, pink ≥ 50.
                            // (The old yellow band 16.7–25% was merged into red so
                            //  the cell color stays in lockstep with the DIL filter
                            //  dropdown and matches /topdawg-pricing.)
                            if (percent < 25) style = 'color: #dc3545; font-weight: 800;'; // red - bold
                            else if (percent >= 25 && percent < 50) style = 'color: #28a745; font-weight: bold;'; // green
                            else style = 'color: #e83e8c; font-weight: 800;'; // pink - bold
                            
                            return `<span style="${style}">${Math.round(percent)}%</span>`;
                        }
                    },
                    {
                        title: "L30",
                        field: "doba L30",
                        width: 70,
                        sorter: "number",
                        formatter: function(cell, formatterParams) {
                            return parseFloat(cell.getValue()) || 0;
                        }
                    },
                    {
                        title: "D L7 Sold",
                        field: "doba L7",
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
                        title: "PD L30",
                        field: "p_doba_l30",
                        hozAlign: "center",
                        width: 70,
                        sorter: "number",
                        headerTooltip: "Projected units sold (30-day pace) = D L7 Sold \u00f7 7 \u00d7 30. Arrow compares PD L30 vs L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                        mutator: function(value, data) {
                            return ((parseFloat(data["doba L7"]) || 0) / 7) * 30;
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            if (rowData.is_parent === true) return '<span style="color:#6c757d;">-</span>';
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
                        sorter: "number",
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
                        sorter: "number",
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
                        sorter: "number",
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
                        sorter: "number",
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
                        title: "PROMO",
                        field: "Promo",
                        width: 80,
                        sorter: "number",
                        visible: false,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return `<span style="color: #000; font-weight: bold;">$${value.toFixed(2)}</span>`;
                        }
                    },
                    {
                        title: "Promo PU",
                        field: "Promo_PU",
                        width: 90,
                        sorter: "number",
                        visible: false,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return `<span style="color: #000; font-weight: bold;">$${value.toFixed(2)}</span>`;
                        }
                    },
                    {
                        title: "STD Price",
                        field: "standard_price",
                        width: 85,
                        sorter: "number",
                        editor: "input",
                        headerTooltip: "Standard Price (STD Price) — same shared value as /amazon-tabulator-view. Editable; saves to all Sku Link LMP siblings. Dot vs Amz price.",
                        editable: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return false;
                            const sku = String(d['(Child) sku'] || d.sku || d.SKU || '');
                            return !!sku;
                        },
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const value = cell.getValue();
                            const std = parseFloat(value) || 0;
                            if (!value || std <= 0) return '';
                            const amzPrice = parseFloat(d.amazon_price || d['A Price'] || d.a_price || 0) || 0;
                            const channelPrice = parseFloat(d.self_pick_price || d.price || 0) || 0;
                            const comparePrice = amzPrice > 0 ? amzPrice : channelPrice;
                            const dot = dwsStdPrcChangeDotHtml(std, comparePrice);

                            return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' + dot + ('$' + std.toFixed(2)) + (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(d) : '') + '</span>';
                        }
                    },
                    {
                        title: "Price",
                        field: "self_pick_price",
                        width: 80,
                        sorter: "number",
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            const rowData = cell.getRow().getData();
                            const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                            const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                            return `$${value.toFixed(2)}` + lmpTri + purpleTri;
                        }
                    },
                    {
                        title: "GROI",
                        field: "Roi",
                        width: 70,
                        sorter: "number",
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            // Value is already a percentage from controller (ROI_percentage)
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'NROI', value)) || '';
                            return _st ? `<span style="${_st}">${Math.round(value)}%</span>` : `${Math.round(value)}%`;
                        }
                    },
                    {
                        title: "GPFT",
                        field: "NPFT_pct",
                        width: 80,
                        sorter: "number",
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            // Value is already a percentage from controller (PFT_percentage)
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'GPFT%', value)) || '';
                            return _st ? `<span style="${_st}">${Math.round(value)}%</span>` : `${Math.round(value)}%`;
                        }
                    },
                    {
                        title: "LP",
                        field: "LP_productmaster",
                        width: 70,
                        sorter: "number",
                        visible: false,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value > 0 ? `$${value.toFixed(2)}` : '';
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
                        headerTooltip: "S PRC from Dil → Target NROI% (Ship not used). Formula: (LP × (1 + NROI%/100)) / (take-home − Ads%/100) so SNROI = target. If Dil has no price, S Pick from /doba-tabulator.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (isDobaWithoutshipParentRow(rowData)) return '';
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
                        field: "sprice", cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); }, cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        width: 92,
                        sorter: "number",
                        visible: true,
                        editable: false,
                        headerTooltip: "Not editable. Auto from Sprc Dil so SNROI = Dil + CVR Target NROI (Ship not used). If Dil has no price, S Pick from /doba-tabulator. Blue triangle = S PRC ≠ Pickup Price. Red triangle = S PRC ≥ LMP.",
                        formatter: function(cell, formatterParams) {
                            const rowData = cell.getRow().getData();
                            if (isDobaWithoutshipParentRow(rowData)) return '';
                            let value = dwsDisplayedSprice(rowData);
                            if (!(value > 0)) value = parseFloat(cell.getValue() || 0);
                            const cap = window.SpriceLmpCap ? SpriceLmpCap.apply(rowData, value) : null;
                            const live = parseFloat(rowData.self_pick_price || rowData['doba Price']) || 0;
                            const lmp = cap ? cap.lmp : (parseFloat(rowData.lmp_price || rowData.lmp || rowData.LMP) || 0);
                            if (!(value > 0)) return '';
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
                            return `<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">${priceHtml}${redTri}${blueTri}</span>`;
                        }
                    },
                    {
                        title: "S Pick Price",
                        field: "s_self_pick",
                        width: 90,
                        sorter: "number",
                        visible: true,
                        headerTooltip: "Same as S PRC: S Pick Price from /doba-tabulator (with-ship SPRICE − Ship). This is the Pick Up amount pushed to Doba.",
                        formatter: function(cell, formatterParams) {
                            const rd = cell.getRow().getData();
                            if (isDobaWithoutshipParentRow(rd)) return '';
                            const tabPick = Number(rd.doba_tabulator_s_pick) || 0;
                            let sprice = tabPick > 0
                                ? tabPick
                                : ((typeof chPromoSavedOrLiveSprice === 'function')
                                    ? Number(chPromoSavedOrLiveSprice(rd))
                                    : (parseFloat(rd.sprice) || 0));
                            const stored = parseFloat(rd.s_self_pick) || 0;
                            const value = sprice > 0 ? sprice : stored;
                            return value > 0 ? `$${value.toFixed(2)}` : '';
                        }
                    },
                    {
                        title: "SGROI %",
                        field: "sroi",
                        width: 70,
                        sorter: function(a, b, aRow, bRow) {
                            const av = dwsSgroiPercent(aRow.getData());
                            const bv = dwsSgroiPercent(bRow.getData());
                            return ((av == null || !isFinite(av)) ? 0 : av)
                                 - ((bv == null || !isFinite(bv)) ? 0 : bv);
                        },
                        visible: true,
                        headerTooltip: "SGROI% = live (S PRC × margin − LP) / LP. Dil + CVR set SNROI, not this column.",
                        formatter: function(cell) {
                            const value = dwsSgroiPercent(cell.getRow().getData());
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
                            const av = dwsSnroiPercent(aRow.getData());
                            const bv = dwsSnroiPercent(bRow.getData());
                            return ((av == null || !isFinite(av)) ? 0 : av)
                                 - ((bv == null || !isFinite(bv)) ? 0 : bv);
                        },
                        visible: true,
                        headerTooltip: "SNROI% = Dil + CVR Target NROI. S PRC is back-solved so this matches the slab. Ads%=0 → same as SGROI. Ship not used. If S PRC was capped, live SNPFT ÷ LP.",
                        formatter: function(cell) {
                            const value = dwsSnroiPercent(cell.getRow().getData());
                            if (value == null || !isFinite(value)) return '';
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField('NROI', value)) || '';
                            return _st ? `<span style="${_st}">${Math.round(value)}%</span>` : `${Math.round(value)}%`;
                        }
                    },
                    {
                        title: "SGPFT%",
                        field: "spft",
                        width: 70,
                        sorter: "number",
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
                            const sprice = parseFloat(rowData.sprice) || 0;
                            const pushStatus = rowData.push_status || null;
                            const applyStatus = rowData.apply_status || null;

                            if (isParent || sprice <= 0) return '';

                            const sku = rowData['(Child) sku'];

                            if (applyStatus === 'applying') {
                                return '<i class="fas fa-clock fa-spin" style="color: #ffc107;" title="Applying..."></i>';
                            }
                            if (pushStatus === 'pushing') {
                                return '<i class="fas fa-spinner fa-spin" style="color: #ffc107;" title="Pushing pickup price..."></i>';
                            }
                            if (pushStatus === 'pushed') {
                                return '<i class="fa-solid fa-check-double" style="color: #28a745;" title="Pickup price pushed to Doba"></i>';
                            }
                            if (pushStatus === 'error') {
                                return `<button class="push-single-btn" data-sku="${sku}" data-price="${sprice}" style="border: none; background: none; color: #dc3545; cursor: pointer;" title="Push failed - Click to retry">
                                    <i class="fa-solid fa-x"></i>
                                </button>`;
                            }
                            return `<button class="push-single-btn" data-sku="${sku}" data-price="${sprice}" style="border: none; background: none; color: #0d6efd; cursor: pointer;" title="Push pickup / prepaid price to Doba">
                                <i class="fas fa-upload"></i>
                            </button>`;
                        }
                    },
                    {
                        title: "MSRP",
                        field: "msrp",
                        width: 75,
                        sorter: "number",
                        visible: false,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value > 0 ? `$${value.toFixed(2)}` : '';
                        }
                    },
                    {
                        title: "MAP",
                        field: "map",
                        width: 70,
                        sorter: "number",
                        visible: false,
                        formatter: function(cell, formatterParams) {
                            const value = parseFloat(cell.getValue()) || 0;
                            return value > 0 ? `$${value.toFixed(2)}` : '';
                        }
                    },
                    {
                        // Moved to the very end of the column list — secondary
                        // signal (inventory exists in Shopify but not listed on
                        // Doba) lives last so the primary pricing columns stay
                        // grouped at the left half of the table.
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

            function ensureFooterVisibleRowsLabel() {
                const tableEl = document.getElementById('doba-withoutship-table');
                if (!tableEl) return;
                const footer = tableEl.querySelector('.tabulator-footer');
                if (!footer || document.getElementById('dws-footer-visible-rows')) return;
                const el = document.createElement('span');
                el.id = 'dws-footer-visible-rows';
                el.textContent = 'Visible rows: 0';
                footer.insertBefore(el, footer.firstChild);
            }

            function applyFilters() {
                if (!table) return;
                if (window.ParentExpand && ParentExpand.isExpanded()) {
                    ParentExpand.beforeFilters(function(){ applyFilters(); });
                    return;
                }
                table.clearFilter();

                const rowType = $('#dws-row-type-filter').val();
                const invFilter = $('#dws-inv-filter').val();
                const gpftFilter = $('#dws-gpft-filter').val();
                const roiFilter = $('#dws-roi-filter').val();
                const nroiBand = $('#dws-nroi-filter').val();
                const npftBand = $('#dws-npft-filter').val();
                const al30Filter = $('#dws-al30-filter').val();
                const pl30TrendFilter = $('#pl30-trend-filter').val();
                const dilColor = $('.dws-dil-item.active').data('color') || 'all';
                const skuSearch = ($('#dws-sku-search').val() || '').trim().toLowerCase();

                if (rowType === 'parents') {
                    table.addFilter(function(data) { return data.is_parent === true; });
                } else if (rowType === 'skus') {
                    table.addFilter(function(data) { return !data.is_parent; });
                }

                if (pl30TrendFilter && pl30TrendFilter !== 'all') {
                    table.addFilter(function(data) {
                        if (data.is_parent) return true;
                        const p = Math.round(((parseFloat(data["doba L7"]) || 0) / 7) * 30);
                        const l30 = Math.round(parseFloat(data["doba L30"]) || 0);
                        if (pl30TrendFilter === 'up') return p > l30;
                        if (pl30TrendFilter === 'down') return p < l30;
                        if (pl30TrendFilter === 'equal') return p === l30;
                        return true;
                    });
                }

                if (skuSearch !== '') {
                    table.addFilter(function(data) {
                        if (data.is_parent) return false;
                        const sku = String(data['(Child) sku'] || '').toLowerCase();
                        return sku.indexOf(skuSearch) !== -1;
                    });
                }

                // D INV dropdown filter is bypassed while Missing badge is active
                // (not-listed items have D INV = 0 but are matched by Shop INV > 0)
                if (!missingBadgeFilterActive) {
                    if (invFilter === 'zero') {
                        table.addFilter(function(data) { return (parseFloat(data.INV) || 0) === 0; });
                    } else if (invFilter === 'more') {
                        table.addFilter(function(data) { return (parseFloat(data.INV) || 0) > 0; });
                    }
                }

                // GPFT% filter — 5 buckets (Negative / 0-10 / 10-20 / 20-30 / 30+).
                // Matches the /topdawg-pricing GPFT filter slabs.
                if (gpftFilter !== 'all') {
                    table.addFilter(function(data) {
                        if (data.is_parent) return true;
                        const gpft = parseFloat(data.NPFT_pct) || 0;
                        if (gpftFilter === 'negative') return gpft < 0;
                        if (gpftFilter === '30plus')   return gpft >= 30;
                        const parts = gpftFilter.split('-');
                        const min = parseFloat(parts[0]);
                        const max = parseFloat(parts[1]);
                        return gpft >= min && gpft < max;
                    });
                }

                // NROI% / NPFT% band filters (same bands as the column colours)
                if (nroiBand && nroiBand !== 'all') {
                    table.addFilter(function(data) {
                        if (data.is_parent) return true;
                        const n = parseFloat(data.Roi) || 0;
                        if (nroiBand === 'lt-40') return n < 40;
                        if (nroiBand === '40-70') return n >= 40 && n < 70;
                        if (nroiBand === '70-125') return n >= 70 && n < 125;
                        if (nroiBand === 'gte-125') return n >= 125;
                        return true;
                    });
                }
                if (npftBand && npftBand !== 'all') {
                    table.addFilter(function(data) {
                        if (data.is_parent) return true;
                        const n = parseFloat(data.NPFT_pct) || 0;
                        if (npftBand === 'lte-10') return n <= 10;
                        if (npftBand === '10-20') return n > 10 && n < 20;
                        if (npftBand === '20-33') return n >= 20 && n < 33;
                        if (npftBand === 'gte-33') return n >= 33;
                        return true;
                    });
                }

                // ROI% filter — 4 buckets (< 40 / 40-75 / 75-125 / 125+).
                // Matches the ROI badge color buckets defined in updateSummary above.
                if (roiFilter !== 'all') {
                    table.addFilter(function(data) {
                        if (data.is_parent) return true;
                        const roiVal = parseFloat(data.Roi) || 0;
                        if (roiFilter === 'lt40')     return roiVal < 40;
                        if (roiFilter === '125plus')  return roiVal >= 125;
                        const [min, max] = roiFilter.split('-').map(Number);
                        return roiVal >= min && roiVal < max;
                    });
                }

                if (al30Filter !== 'all') {
                    table.addFilter(function(data) {
                        if (data.is_parent) return true;
                        if ((parseFloat(data.INV) || 0) <= 0) return false;
                        const al30 = parseFloat(data['doba L30']) || 0;
                        if (al30Filter === '0') return al30 === 0;
                        if (al30Filter === 'more') return al30 > 0;
                        return true;
                    });
                }

                if (dilColor !== 'all') {
                    // Three buckets after merging yellow into red:
                    //   red < 25, green 25–50, pink ≥ 50.
                    table.addFilter(function(data) {
                        const inv = parseFloat(data.INV) || 0;
                        const l30 = parseFloat(data.L30) || 0;
                        const dil = inv === 0 ? 0 : (l30 / inv) * 100;
                        if (dilColor === 'red')   return dil < 25;
                        if (dilColor === 'green') return dil >= 25 && dil < 50;
                        if (dilColor === 'pink')  return dil >= 50;
                        return true;
                    });
                }

                if (missingBadgeFilterActive) {
                    table.addFilter(function(data) {
                        if (data.is_parent) return false;
                        return !!data.is_missing_doba && (data.NR || '') !== 'NR' && (parseFloat(data.shopify_inv) || 0) > 0;
                    });
                }

                if (discVsAmzFilterActive) {
                    table.addFilter(function(data) {
                        const dobaPrice = parseFloat(data.self_pick_price) || 0;
                        const amazonPrice = parseFloat(data.amazon_price) || 0;
                        if (amazonPrice === 0 || dobaPrice === 0) return false;
                        const discountPercent = (dobaPrice / amazonPrice * 100) - 100;
                        return discountPercent > -30;
                    });
                }
                if (priceGtLmpFilterActive && window.PriceGtLmpBadge) {
                    table.addFilter(function(data) {
                        return PriceGtLmpBadge.hasRedTriangle(data, 'self_pick_price');
                    });
                }
                if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
                    table.addFilter(function(data) {
                        return PriceLt80LmpBadge.hasPurpleTriangle(data, 'self_pick_price');
                    });
                }
                if (blueTriangleFilterActive) {
                    table.addFilter(function(data) {
                        return dobaWithoutshipHasBlueTriangle(data);
                    });
                }

                setTimeout(function() {
                    updateSelectAllCheckbox();
                    updateVisibleRowsCount();
                }, 100);
                if (typeof syncDobaWithoutshipTriangleBadgeState === 'function') syncDobaWithoutshipTriangleBadgeState();
            }

            if (window.PriceGtLmpBadge) {
                PriceGtLmpBadge.bind({
                    badge: '#dobawithoutship-price-gt-lmp-badge',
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
                    badge: '#dobawithoutship-price-lt80-lmp-badge',
                    getActive: function() { return priceLt80LmpFilterActive; },
                    onToggle: function(on) {
                        priceLt80LmpFilterActive = on;
                        if (on) blueTriangleFilterActive = false;
                        applyFilters();
                    }
                });
            }
            $('#doba_withoutship-blue-triangle-badge').on('click', function() {
                blueTriangleFilterActive = !blueTriangleFilterActive;
                if (blueTriangleFilterActive) {
                    priceGtLmpFilterActive = false;
                    priceLt80LmpFilterActive = false;
                }
                applyFilters();
                if (typeof updateSummary === 'function') updateSummary();
            });

            function updateVisibleRowsCount() {
                if (!table) return;
                const visibleData = table.getData('active');
                const n = visibleData.filter(row => !row.is_parent).length;
                const el = document.getElementById('dws-footer-visible-rows');
                if (el) el.textContent = 'Visible rows: ' + n;
            }

            $('#dws-row-type-filter, #dws-inv-filter, #dws-gpft-filter, #dws-roi-filter, #dws-nroi-filter, #dws-npft-filter, #dws-al30-filter, #pl30-trend-filter').on('change', function() {
                applyFilters();
            });

            $('#dws-sku-search').on('keyup input', function() {
                applyFilters();
            });

            $(document).on('click', '.dws-dil-toggle', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).closest('.dws-manual-dropdown').toggleClass('show');
            });
            $(document).on('click', function(e) {
                if (!$(e.target).closest('.dws-manual-dropdown').length) {
                    $('.dws-manual-dropdown').removeClass('show');
                }
            });
            $(document).on('click', '.dws-dil-item', function(e) {
                e.preventDefault();
                $('.dws-dil-item').removeClass('active');
                $(this).addClass('active');
                const color = $(this).data('color');
                const circle = $(this).find('.dws-sc').first().clone();
                $('#dws-dil-btn').empty().append(circle).append(document.createTextNode('DIL%'));
                $('.dws-manual-dropdown').removeClass('show');
                applyFilters();
            });

            // Sales / GPFT / ROI from /doba/daily-sales rows with order_type
            // "Pickup with a prepaid label" only (not qty × current self-pick price).
            function fetchDobaWithoutShipSummaryMetrics() {
                fetch('/doba/summary-metrics-withoutship')
                    .then(response => response.json())
                    .then(result => {
                        if (!(result.success && result.data)) return;
                        const data = result.data;
                        $('#dws-total-sales-badge').text(
                            'Sales: $' + Math.round(parseFloat(data.total_sales) || 0).toLocaleString()
                        );
                        $('#pft-percentage-badge').text(
                            'GPFT: ' + (parseFloat(data.pft_percentage) || 0).toFixed(1) + '%'
                        );
                        $('#pft-total-badge').text(
                            'L30 GPFT: $' + Math.round(parseFloat(data.total_pft) || 0).toLocaleString()
                        );
                        const roiVal = parseFloat(data.roi_percentage) || 0;
                        let roiBadgeBg;
                        if      (roiVal < 40)  roiBadgeBg = '#a00211';
                        else if (roiVal < 75)  roiBadgeBg = '#ffc107';
                        else if (roiVal < 125) roiBadgeBg = '#28a745';
                        else                   roiBadgeBg = '#e83e8c';
                        $('#roi-percentage-badge')
                            .css({
                                'background-color': roiBadgeBg,
                                'color': roiBadgeBg === '#ffc107' ? '#000' : '#fff',
                            })
                            .text('ROI: ' + Math.round(roiVal) + '%');
                        $('#total-cogs-badge').text(
                            'Total COGS: $' + Math.round(parseFloat(data.total_cogs) || 0).toLocaleString()
                        );
                    })
                    .catch(error => {
                        console.error('Error fetching Doba withoutship metrics:', error);
                    });
            }

            // Update filter-dependent summary badges (Rows / Missing / etc.)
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

                filteredData.forEach(row => {
                    const inv = parseFloat(row.INV) || 0;
                    const dobaL30 = parseFloat(row['doba L30']) || 0;

                    if (dobaL30 === 0 && inv > 0) l30ZeroSold++;
                    if (dobaL30 > 0) sold++;
                });

                // Calculate missing and disc vs amz from all data (not filtered)
                allNonParentData.forEach(row => {
                    const dobaPrice = parseFloat(row.self_pick_price) || 0;
                    const amazonPrice = parseFloat(row.amazon_price) || 0;
                    
                    // Missing: has inventory but not listed on Doba, excluding NR rows
                    if (row.is_missing_doba && (row.NR || '') !== 'NR' && (parseFloat(row.shopify_inv) || 0) > 0) missing++;
                    
                    // DISC VS AMZ: Count items with discount > -30% (red color items)
                    if (amazonPrice > 0 && dobaPrice > 0) {
                        const discountPercent = (dobaPrice / amazonPrice * 100) - 100;
                        if (discountPercent > -30) discVsAmzCount++;
                    }
                });

                $('#total-skus').text('Rows: ' + totalSkus.toLocaleString());
                $('#zero-sold-count').text('0 Sold: ' + l30ZeroSold);
                $('#missing-count').html('<i class="fas fa-exclamation-triangle"></i> Missing: ' + missing);
                if (window.PriceGtLmpBadge && table) {
                    PriceGtLmpBadge.update('#dobawithoutship-price-gt-lmp-badge', table.getData(), 'dobawithoutship', 'self_pick_price');
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.update('#dobawithoutship-price-lt80-lmp-badge', table.getData(), 'dobawithoutship', 'self_pick_price');
                }
                }
                let blueTriangleCount = 0;
                (table ? table.getData() : []).forEach(function(row) {
                    if (dobaWithoutshipHasBlueTriangle(row)) blueTriangleCount++;
                });
                $('#doba_withoutship-blue-triangle-badge').html(
                    '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
                );
                if (typeof syncDobaWithoutshipTriangleBadgeState === 'function') syncDobaWithoutshipTriangleBadgeState();
                $('#disc-vs-amz-count').html('<i class="fas fa-chart-line"></i> VS AMZ: ' + discVsAmzCount);

                let dilOvL30 = 0, dilShopInv = 0, dilDInv = 0;
                (allTableData || []).forEach(function(row) {
                    if (isDobaWithoutshipParentRow(row)) return;
                    dilOvL30 += parseFloat(row.L30 || 0) || 0;
                    dilShopInv += parseFloat(row.shopify_inv || 0) || 0;
                    dilDInv += parseFloat(row.INV || 0) || 0;
                });
                const dilInv = dilShopInv > 0 ? dilShopInv : dilDInv;
                if (window.AnalyticsDilBadge) {
                    AnalyticsDilBadge.set(dilInv > 0 ? (dilOvL30 / dilInv) * 100 : 0, dilOvL30, dilInv);
                }
            }

            function dwsColumnField(col) {
                if (!col) return '';
                const def = (typeof col.getDefinition === 'function') ? (col.getDefinition() || {}) : {};
                return def.field || (typeof col.getField === 'function' ? col.getField() : '') || '';
            }

            function dwsVisibilityIsOn(v) {
                return v === true || v === 1 || v === '1' || v === 'true';
            }

            function readDwsColumnVisibilityLocal() {
                try {
                    const raw = localStorage.getItem(COLUMN_VIS_KEY);
                    const parsed = raw ? JSON.parse(raw) : {};
                    return (parsed && typeof parsed === 'object') ? parsed : {};
                } catch (e) {
                    return {};
                }
            }

            function writeDwsColumnVisibilityLocal(map) {
                try { localStorage.setItem(COLUMN_VIS_KEY, JSON.stringify(map || {})); } catch (e) {}
            }

            function applyDwsColumnVisibilityMap(map) {
                if (!table || !map || typeof map !== 'object') return;
                dwsColumnVisibilityMap = map;
                table.getColumns().forEach(function(col) {
                    const field = dwsColumnField(col);
                    if (!field || field === '_select' || field === 'sl_no') return;
                    if (!Object.prototype.hasOwnProperty.call(map, field)) return;
                    if (dwsVisibilityIsOn(map[field])) col.show();
                    else col.hide();
                });
            }

            function collectDwsColumnVisibility() {
                const visibility = {};
                if (!table) return visibility;
                table.getColumns().forEach(function(col) {
                    const field = dwsColumnField(col);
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
                        storageKey: 'doba_withoutship_col_cats_v1',
                        skipFields: ['_select', 'sl_no'],
                        onSave: function() {
                            if (typeof saveColumnVisibilityToServer === 'function') saveColumnVisibilityToServer();
                        }
                    });
                    window.AnalyticsColVis.rebuild(savedVisibility || dwsColumnVisibilityMap || null);
                    return;
                }
                const menu = document.getElementById("column-dropdown-menu");
                if (!menu) return;
                const map = (savedVisibility && typeof savedVisibility === 'object')
                    ? savedVisibility
                    : dwsColumnVisibilityMap;

                const existingItems = menu.querySelectorAll('.column-toggle-item');
                existingItems.forEach(item => item.remove());

                table.getColumns().forEach(column => {
                    const field = dwsColumnField(column);
                    if (!field || field === 'sl_no' || field === '_select') return;

                    const isVisible = Object.prototype.hasOwnProperty.call(map, field)
                        ? dwsVisibilityIsOn(map[field])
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
                const visibility = collectDwsColumnVisibility();
                dwsColumnVisibilityMap = visibility;
                writeDwsColumnVisibilityLocal(visibility);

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
                        const localMap = readDwsColumnVisibilityLocal();
                        const map = Object.assign({}, serverMap, localMap);
                        applyDwsColumnVisibilityMap(map);
                        buildColumnDropdown(map);
                    })
                    .catch(err => {
                        console.error('Column visibility load failed:', err);
                        const localMap = readDwsColumnVisibilityLocal();
                        applyDwsColumnVisibilityMap(localMap);
                        buildColumnDropdown(localMap);
                    });
            }

            // SPRICE is not editable — auto-saved from Sprc Dil (same as TikTok / Doba).
            table.on('cellEdited', function(cell) {
                const field = cell.getColumn().getField();
                const row = cell.getRow();
                const data = row.getData();
                const value = cell.getValue();

                if (field === 'standard_price') {
                    const sku = data['(Child) sku'] || data.sku || data.SKU;
                    const std = parseFloat(value);
                    if (!sku || !isFinite(std) || std <= 0) {
                        row.update({ standard_price: null, STANDARD_PRICE: null });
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
                            applyDwsStandardPriceToLinkedRows(sku, saved, response.applied_skus);
                            const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                            showToast('success', n > 1 ? ('STD Price saved for ' + n + ' linked SKUs') : 'STD Price saved');
                        },
                        error: function() {
                            showToast('danger', 'Failed to save STD Price');
                        }
                    });
                }
            });

            // Wait for table to be built
            table.on('tableBuilt', function() {
                ensureFooterVisibleRowsLabel();
                Promise.resolve(applyColumnVisibilityFromServer());
                if (window.AnalyticsDilBadge) {
                    AnalyticsDilBadge.init({ getRows: function() { return allTableData || []; } });
                }
                updateSummary();
                fetchDobaWithoutShipSummaryMetrics();
                applyFilters(); // Default: > 0 inventory
                updateVisibleRowsCount();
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
                    applyDwsColumnVisibilityMap(dwsColumnVisibilityMap);
                    buildColumnDropdown(dwsColumnVisibilityMap);
                }, 800);
                setTimeout(() => {
                    applyFilters();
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

            table.on('renderComplete', function() {
                setTimeout(() => {
                    ensureFooterVisibleRowsLabel();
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

            // Save push status to without-ship SPRICE JSON
            function savePushStatusToDatabase(sku, pushStatus, rowData) {
                return $.ajax({
                    url: '/doba/save-sprice-withoutship',
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    data: {
                        sku: sku,
                        sprice: rowData.sprice || 0,
                        spft_percent: rowData.spft || 0,
                        sroi_percent: rowData.sroi || 0,
                        s_self_pick: rowData.s_self_pick || rowData.sprice || 0,
                        push_status: pushStatus,
                        _token: $('meta[name="csrf-token"]').attr('content')
                    }
                });
            }

            function showPushResponseModal(entries, summaryText) {
                const pretty = JSON.stringify(entries, null, 2);
                $('#dws-push-response-summary').text(summaryText || '');
                $('#dws-push-response-body').text(pretty);
                const modalEl = document.getElementById('dwsPushResponseModal');
                if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                } else {
                    $('#dwsPushResponseModal').modal('show');
                }
            }

            // Push pickup / prepaid price only (mode=pickup → selfPickAnticipatedIncome)
            function pushPickupPriceToDobaWithRetry(sku, pickupPrice, maxRetries = 5, delay = 5000) {
                return new Promise((resolve, reject) => {
                    let attempt = 0;

                    function attemptPush() {
                        attempt++;
                        console.log(`Pickup push attempt ${attempt}/${maxRetries} for SKU ${sku}`);

                        $.ajax({
                            url: '/doba/push-price',
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                            },
                            data: {
                                sku: sku,
                                mode: 'pickup',
                                self_pick_price: pickupPrice,
                                _token: $('meta[name="csrf-token"]').attr('content')
                            },
                            success: function(response) {
                                console.log(`Pickup push response for SKU ${sku}:`, response);
                                if (response.success === false || (response.errors && response.errors.length > 0)) {
                                    const errorMsg = response.errors?.[0]?.message || 'Push failed';
                                    if (attempt < maxRetries) {
                                        setTimeout(attemptPush, delay);
                                    } else {
                                        reject({ error: true, response: response, message: errorMsg });
                                    }
                                } else {
                                    resolve({ success: true, response: response });
                                }
                            },
                            error: function(xhr) {
                                const response = xhr.responseJSON || { raw: xhr.responseText };
                                const errorMsg = response?.errors?.[0]?.message || xhr.responseText || 'Network error';
                                console.error(`Pickup push failed for SKU ${sku}:`, errorMsg, response);
                                if (attempt < maxRetries) {
                                    setTimeout(attemptPush, delay);
                                } else {
                                    reject({ error: true, response: response, message: errorMsg, xhr: xhr });
                                }
                            }
                        });
                    }

                    attemptPush();
                });
            }

            function updatePushCell(row, sku, pickupPrice, status) {
                const pushCell = row.getCell('_push');
                if (!pushCell) return;
                if (status === 'pushed') {
                    pushCell.getElement().innerHTML = '<i class="fa-solid fa-check-double" style="color: #28a745;" title="Pickup price pushed to Doba"></i>';
                } else if (status === 'error') {
                    pushCell.getElement().innerHTML = `<button class="push-single-btn" data-sku="${sku}" data-price="${pickupPrice}" style="border: none; background: none; color: #dc3545; cursor: pointer;" title="Push failed - Click to retry">
                        <i class="fa-solid fa-x"></i>
                    </button>`;
                } else if (status === 'pushing') {
                    pushCell.getElement().innerHTML = '<i class="fas fa-spinner fa-spin" style="color: #ffc107;" title="Pushing pickup price..."></i>';
                }
            }

            function updatePushButtonVisibility() {
                if (!table) return;
                let count = 0;
                selectedSkus.forEach(sku => {
                    const row = table.getRows().find(r => r.getData()['(Child) sku'] === sku);
                    if (!row) return;
                    const data = row.getData();
                    if (!data.is_parent && parseFloat(data.sprice) > 0) {
                        count++;
                    }
                });
                if (count > 0) {
                    $('#push-to-doba-btn').show().html(`<i class="fas fa-upload"></i> Push Pickup Price (${count})`);
                } else {
                    $('#push-to-doba-btn').hide();
                }
            }

            function dwsFindRowBySku(sku) {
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

            function dwsApplyPulledLivePickupPrice(sku, live) {
                const p = Math.round((Number(live) || 0) * 100) / 100;
                if (!(p > 0)) return;
                const row = dwsFindRowBySku(sku);
                if (row) {
                    row.update({ self_pick_price: p });
                    try { row.reformat(); } catch (e) { /* ignore */ }
                }
                const want = String(sku || '').trim().toUpperCase();
                try {
                    (allTableData || []).forEach(function(d) {
                        if (!d) return;
                        if (String(d['(Child) sku'] || '').trim().toUpperCase() === want) {
                            d.self_pick_price = p;
                        }
                    });
                } catch (e) { /* ignore */ }
                if (typeof updateSummary === 'function') updateSummary();
            }

            /** After a successful pickup push, GET live Pick Up price from Doba and write Price. */
            function dwsPullAfterPush(skus) {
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
                    const row = dwsFindRowBySku(sku);
                    const d = row && typeof row.getData === 'function' ? (row.getData() || {}) : {};
                    const want = Number(d.s_self_pick || d.sprice || d.SPRICE) || 0;
                    if (want > 0) expectedBySku[String(sku).toUpperCase()] = want;
                });
                const csrf = $('meta[name="csrf-token"]').attr('content');
                const retryMs = [1500, 3000, 5000];
                function runPull(attempt, pending) {
                    if (!pending || !pending.length) return;
                    $.ajax({
                        url: '/channel-push-sprice/doba_withoutship/pull',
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
                            dwsApplyPulledLivePickupPrice(r.sku, r.price);
                            pulled++;
                        });
                        if (stale.length && attempt + 1 < retryMs.length) {
                            dwsPullAfterPush._t = setTimeout(function() {
                                runPull(attempt + 1, stale);
                            }, retryMs[attempt + 1]);
                            return;
                        }
                        if (stale.length && attempt + 1 >= retryMs.length) {
                            stale.forEach(function(sku) {
                                const match = results.find(function(r) {
                                    return r && String(r.sku || '').toUpperCase() === String(sku).toUpperCase()
                                        && r.success && Number(r.price) > 0;
                                });
                                if (match) dwsApplyPulledLivePickupPrice(match.sku, match.price);
                            });
                        }
                        if (pulled > 0 && !stale.length) {
                            showToast('success', 'Pulled live Pickup Price for ' + pulled + ' SKU(s)');
                        } else if (stale.length) {
                            showToast('success', 'Pushed ' + list.length + ' SKU(s) — live Pickup Price still catching up');
                        } else if (!(Number(resp && resp.skip_count) > 0)) {
                            showToast('danger', (resp && resp.message) || 'Doba Pickup Price pull failed');
                        }
                    }).fail(function(xhr) {
                        if (attempt + 1 < retryMs.length) {
                            dwsPullAfterPush._t = setTimeout(function() {
                                runPull(attempt + 1, pending);
                            }, retryMs[attempt + 1]);
                            return;
                        }
                        showToast('danger', (xhr.responseJSON && xhr.responseJSON.message) || 'Doba Pickup Price pull failed');
                    });
                }
                showToast('success', 'Pulling live Pickup Price for ' + list.length + ' SKU(s)…');
                clearTimeout(dwsPullAfterPush._t);
                dwsPullAfterPush._t = setTimeout(function() {
                    runPull(0, list.slice());
                }, retryMs[0]);
            }

            // Bulk push selected SKUs' pickup / prepaid price
            $('#push-to-doba-btn').on('click', function() {
                const skusWithSprice = [];
                let alreadyEqualCount = 0;
                selectedSkus.forEach(sku => {
                    const row = table.getRows().find(r => r.getData()['(Child) sku'] === sku);
                    if (!row) return;
                    const data = row.getData();
                    if (data.is_parent) return;
                    const pickupPrice = parseFloat(data.s_self_pick) || parseFloat(data.sprice) || 0;
                    if (pickupPrice > 0) {
                        if (dobaWithoutshipListingPriceEqualsSprice(data, pickupPrice)) {
                            alreadyEqualCount++;
                            return;
                        }
                        skusWithSprice.push({ sku: sku, pickupPrice: pickupPrice, row: row });
                    }
                });

                if (skusWithSprice.length === 0) {
                    showToast(alreadyEqualCount > 0
                        ? 'success'
                        : 'warning',
                        alreadyEqualCount > 0
                            ? alreadyEqualCount + ' SKU(s): Price already equals S PRC — left unchanged'
                            : 'No selected SKUs with SPRICE. Set SPRICE first.');
                    return;
                }

                if (!confirm(`Push pickup / prepaid price for ${skusWithSprice.length} SKU(s) to Doba?`)) {
                    return;
                }

                const $btn = $(this);
                const originalHtml = $btn.html();
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Pushing...');

                let currentIndex = 0;
                let successCount = 0;
                let errorCount = 0;
                const responseLog = [];
                const pushedOkSkus = [];

                function processNextSku() {
                    if (currentIndex >= skusWithSprice.length) {
                        $btn.prop('disabled', false).html(originalHtml);
                        updatePushButtonVisibility();
                        if (successCount > 0 && errorCount === 0) {
                            showToast('success', `Pushed pickup price for ${successCount} SKU(s)`);
                        } else if (successCount > 0) {
                            showToast('warning', `Pushed ${successCount}, failed ${errorCount}`);
                        } else {
                            showToast('danger', `Failed to push pickup price for ${errorCount} SKU(s)`);
                        }
                        showPushResponseModal(responseLog, `Done: ${successCount} ok, ${errorCount} failed`);
                        if (pushedOkSkus.length) dwsPullAfterPush(pushedOkSkus);
                        return;
                    }

                    const { sku, pickupPrice, row } = skusWithSprice[currentIndex];
                    $btn.html(`<i class="fas fa-spinner fa-spin"></i> ${currentIndex + 1}/${skusWithSprice.length}`);
                    row.update({ push_status: 'pushing' });
                    updatePushCell(row, sku, pickupPrice, 'pushing');

                    pushPickupPriceToDobaWithRetry(sku, pickupPrice, 5, 5000)
                        .then((result) => {
                            successCount++;
                            pushedOkSkus.push(sku);
                            const apiResponse = result.response || {};
                            responseLog.push({
                                sku: sku,
                                pickup_price: pickupPrice,
                                success: true,
                                request: apiResponse.data?.request_payload || null,
                                doba_response: apiResponse.data?.price_update || apiResponse
                            });
                            row.update({
                                push_status: 'pushed',
                                apply_status: null,
                                self_pick_price: pickupPrice,
                                s_self_pick: pickupPrice
                            });
                            updatePushCell(row, sku, pickupPrice, 'pushed');
                            savePushStatusToDatabase(sku, 'pushed', row.getData());
                            currentIndex++;
                            setTimeout(processNextSku, 2000);
                        })
                        .catch((error) => {
                            errorCount++;
                            const apiResponse = error.response || {};
                            responseLog.push({
                                sku: sku,
                                pickup_price: pickupPrice,
                                success: false,
                                message: error.message || 'Push failed',
                                request: apiResponse.data?.request_payload || null,
                                doba_response: apiResponse.data?.price_update || apiResponse
                            });
                            row.update({ push_status: 'error', apply_status: null });
                            updatePushCell(row, sku, pickupPrice, 'error');
                            selectedSkus.delete(sku);
                            savePushStatusToDatabase(sku, 'error', row.getData());
                            currentIndex++;
                            setTimeout(processNextSku, 2000);
                        });
                }

                processNextSku();
            });

            // Single-row push
            $(document).on('click', '.push-single-btn', function(e) {
                e.stopPropagation();
                const $btn = $(this);
                const sku = $btn.data('sku');
                let pickupPrice = parseFloat($btn.data('price')) || 0;

                let row = null;
                table.getRows().forEach(r => {
                    if (r.getData()['(Child) sku'] === sku) row = r;
                });
                if (!row) {
                    showToast('danger', 'Row not found');
                    return;
                }

                const rowData = row.getData();
                pickupPrice = parseFloat(rowData.s_self_pick) || parseFloat(rowData.sprice) || pickupPrice;
                if (!sku || pickupPrice <= 0) {
                    showToast('danger', 'Invalid SKU or pickup price');
                    return;
                }
                if (dobaWithoutshipListingPriceEqualsSprice(rowData, pickupPrice)) {
                    showToast('success', sku + ': Price already equals S PRC — left unchanged');
                    return;
                }

                $btn.prop('disabled', true);
                row.update({ push_status: 'pushing' });
                updatePushCell(row, sku, pickupPrice, 'pushing');

                pushPickupPriceToDobaWithRetry(sku, pickupPrice, 5, 5000)
                    .then((result) => {
                        const apiResponse = result.response || {};
                        row.update({
                            push_status: 'pushed',
                            apply_status: null,
                            self_pick_price: pickupPrice,
                            s_self_pick: pickupPrice
                        });
                        updatePushCell(row, sku, pickupPrice, 'pushed');
                        savePushStatusToDatabase(sku, 'pushed', row.getData());
                        showToast('success', `Pickup price pushed for ${sku}`);
                        dwsPullAfterPush([sku]);
                        showPushResponseModal([{
                            sku: sku,
                            pickup_price: pickupPrice,
                            success: true,
                            request: apiResponse.data?.request_payload || null,
                            doba_response: apiResponse.data?.price_update || apiResponse
                        }], `SKU ${sku} — success`);
                    })
                    .catch((error) => {
                        const apiResponse = error.response || {};
                        row.update({ push_status: 'error', apply_status: null });
                        updatePushCell(row, sku, pickupPrice, 'error');
                        selectedSkus.delete(sku);
                        savePushStatusToDatabase(sku, 'error', row.getData());
                        showToast('danger', `Failed for ${sku}: ${error.message || 'Unknown error'}`);
                        showPushResponseModal([{
                            sku: sku,
                            pickup_price: pickupPrice,
                            success: false,
                            message: error.message || 'Push failed',
                            request: apiResponse.data?.request_payload || null,
                            doba_response: apiResponse.data?.price_update || apiResponse
                        }], `SKU ${sku} — failed`);
                    });
            });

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
            let dwsEditLinksRow = null;
            window.openDwsEditLinksModal = function(row) {
                dwsEditLinksRow = row;
                const d = row.getData();
                const raw = d.raw_data || {};
                $('#dwsEditLinksSku').text(d['(Child) sku'] || '');
                $('#dwsSellerLinkInput').val(raw['S Link'] || d['S Link'] || '');
                $('#dwsBuyerLinkInput').val(raw['B Link'] || d['B Link'] || '');
                const modalEl = document.getElementById('dwsEditLinksModal');
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            };

            $('#dwsSaveLinksBtn').on('click', function() {
                if (!dwsEditLinksRow) return;
                const sku = dwsEditLinksRow.getData()['(Child) sku'];
                const sellerLink = $('#dwsSellerLinkInput').val().trim();
                const buyerLink = $('#dwsBuyerLinkInput').val().trim();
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
                            const existingRaw = dwsEditLinksRow.getData().raw_data || {};
                            dwsEditLinksRow.update({
                                'S Link': res.seller_link || '',
                                'B Link': res.buyer_link || '',
                                'raw_data': Object.assign({}, existingRaw, { 'S Link': res.seller_link || '', 'B Link': res.buyer_link || '' })
                            }).then(function() {
                                dwsEditLinksRow.reformat();
                            }).catch(function() {
                                dwsEditLinksRow.reformat();
                            });
                            showToast('success', 'Links saved successfully');
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('dwsEditLinksModal')).hide();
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

            // Missing filter toggle on badge click
            $('#missing-count').on('click', function() {
                missingBadgeFilterActive = !missingBadgeFilterActive;
                if (missingBadgeFilterActive) {
                    $(this).css({ 'background-color': '#ffc107', 'color': '#000' });
                    applyFilters();
                    const filteredCount = table.getData('active').filter(row => !row.is_parent).length;
                    showToast('warning', `Filtered to ${filteredCount} missing items`);
                } else {
                    $(this).css({ 'background-color': '#b02a37', 'color': '#ffffff' });
                    applyFilters();
                    showToast('info', 'Showing all items');
                }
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
