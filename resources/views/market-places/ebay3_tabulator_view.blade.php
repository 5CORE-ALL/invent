@extends('layouts.vertical', ['title' => 'Ebay 3 - Analytics', 'sidenav' => 'condensed', 'skipHighcharts' => true])

@section('css')
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        /* Image column hover preview (forecast.analysis) */
        #image-hover-preview {
            transition: opacity 0.2s ease;
            pointer-events: auto;
            z-index: 10050;
        }

        /* LMP modal: full-viewport backdrop (avoid black gaps behind modal) */
        #lmpModal {
            z-index: 1060 !important;
        }

        body.modal-open .modal-backdrop {
            position: fixed !important;
            inset: 0 !important;
            width: 100vw !important;
            height: 100vh !important;
        }

        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }
        
        /* Vertical column headers — same 64px gap as Amazon */
        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            white-space: nowrap;
            transform: rotate(180deg);
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 600;
        }
        
        .tabulator .tabulator-header .tabulator-col {
            height: 64px !important;
        }

        /* Dense body rows — same spacing as Amazon */
        #ebay3-table .tabulator-row {
            height: 36px !important;
            max-height: 36px !important;
            min-height: 36px !important;
        }
        #ebay3-table .tabulator-row .tabulator-cell {
            font-size: 13px !important;
            line-height: 1.2 !important;
            height: 36px !important;
            max-height: 36px !important;
            padding-top: 2px !important;
            padding-bottom: 2px !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            vertical-align: middle !important;
        }
        #ebay3-table .tabulator-row .tabulator-cell span,
        #ebay3-table .tabulator-row .tabulator-cell a,
        #ebay3-table .tabulator-row .tabulator-cell div,
        #ebay3-table .tabulator-row .tabulator-cell button,
        #ebay3-table .tabulator-row .tabulator-cell label,
        #ebay3-table .tabulator-row .tabulator-cell input:not([type="checkbox"]):not([type="radio"]),
        #ebay3-table .tabulator-row .tabulator-cell select,
        #ebay3-table .tabulator-row .tabulator-cell i {
            font-size: 13px !important;
        }
        #ebay3-table .tabulator-row .tabulator-cell img.hover-thumb {
            width: 28px !important;
            height: 28px !important;
            max-width: 28px !important;
            max-height: 28px !important;
            object-fit: cover !important;
            display: block !important;
            flex-shrink: 0 !important;
        }
        #ebay3-table .tabulator-row .tabulator-cell > div {
            flex-wrap: nowrap !important;
            max-width: 100%;
            overflow: hidden;
        }

        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0px !important;
        }

        /* Custom pagination label (same as eBay 1) */
        .tabulator-paginator label {
            margin-right: 5px;
        }
        #ebay3-table .tabulator-footer {
            background: #e6e6e6;
        }

        /* Link tooltip styling */
        .link-tooltip {
            position: absolute;
            background-color: #333;
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 11px;
            white-space: nowrap;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.3);
        }

        .link-tooltip a {
            text-decoration: none;
        }

        .link-tooltip a:hover {
            text-decoration: underline;
        }
        
        /* eBay3 specific styling - purple accent */
        .badge.bg-ebay3 {
            background-color: #6f42c1 !important;
        }

        /* Frozen columns need solid background to prevent overlap on horizontal scroll */
        .tabulator .tabulator-header .tabulator-frozen {
            background-color: #00d5d5 !important;
            z-index: 11 !important;
        }
        .tabulator-row .tabulator-frozen {
            background-color: #fff !important;
            z-index: 11 !important;
        }
        .tabulator .tabulator-footer .tabulator-frozen {
            background-color: #fff !important;
            z-index: 11 !important;
        }
        
        /* PARENT row light yellow background */
        .tabulator-row.parent-row {
            background-color: #fffef2 !important;
        }
        .tabulator-row.parent-row .tabulator-frozen {
            background-color: #fffef2 !important;
        }
        .tabulator-row.parent-row:hover {
            background-color: #fefce8 !important;
        }
        .tabulator-row.parent-row:hover .tabulator-frozen {
            background-color: #fefce8 !important;
        }

        /* P (parent-expand) column — removed from this page */
        #ebay3-table .tabulator-col[tabulator-field="_parent_expand"],
        #ebay3-table .tabulator-cell[tabulator-field="_parent_expand"] {
            display: none !important;
            width: 0 !important;
            min-width: 0 !important;
            padding: 0 !important;
            border: none !important;
            overflow: hidden !important;
        }

        /* Hide tree + / − glyphs and box styling; keep control clickable to expand/collapse */
        #ebay3-table .tabulator-data-tree-control {
            background: transparent !important;
            border: none !important;
        }
        #ebay3-table .tabulator-data-tree-control .tabulator-data-tree-control-expand,
        #ebay3-table .tabulator-data-tree-control .tabulator-data-tree-control-expand::after,
        #ebay3-table .tabulator-data-tree-control .tabulator-data-tree-control-collapse,
        #ebay3-table .tabulator-data-tree-control .tabulator-data-tree-control-collapse::after {
            visibility: hidden !important;
            width: 0 !important;
            height: 0 !important;
            min-height: 0 !important;
            overflow: hidden !important;
        }

        .ebay3-variation-dot:focus {
            outline: 2px solid #0d6efd;
            outline-offset: 2px;
        }

        /* Compact badges + filters — same density as /ebay-tabulator-view */
        .card-body.py-2,
        .card-body.py-1 {
            padding-top: 0.25rem !important;
            padding-bottom: 0.25rem !important;
        }
        #ebay3-filter-bar {
            gap: 4px 6px !important;
            align-items: center !important;
        }
        #ebay3-filter-bar .form-select,
        #ebay3-filter-bar .form-control,
        #ebay3-filter-bar .btn,
        #ebay3-filter-bar .btn-sm,
        #ebay3-filter-bar .dropdown > .btn {
            height: 26px !important;
            min-height: 26px !important;
            font-size: 0.75rem !important;
            padding: 0 0.4rem !important;
            line-height: 1.2 !important;
            box-sizing: border-box !important;
        }
        #ebay3-filter-bar .form-select {
            width: auto !important;
            max-width: 120px;
            padding-right: 1.15rem !important;
            padding-left: 0.35rem !important;
            background-position: right 0.28rem center !important;
        }
        #ebay3-filter-bar .pricing-filter-item.border,
        #ebay3-filter-bar .d-inline-flex.border {
            height: 26px !important;
            min-height: 26px !important;
            padding: 0 4px !important;
            gap: 3px !important;
            align-items: center !important;
        }
        #ebay3-filter-bar .pricing-filter-item .form-label,
        #ebay3-filter-bar .d-inline-flex .form-label {
            font-size: 0.72rem !important;
            margin-bottom: 0 !important;
        }
        #summary-stats {
            order: -1;
            padding: 0.28rem 0.45rem !important;
            margin-top: 0 !important;
            margin-bottom: 0.28rem !important;
        }
        #summary-stats .d-flex {
            gap: 4px !important;
            flex-wrap: wrap !important;
            align-items: center;
        }
        #summary-stats .badge {
            flex: 0 0 auto;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem !important;
            padding: 0.18rem 0.4rem !important;
            font-weight: 700 !important;
            line-height: 1.25 !important;
            border-radius: 0.28rem !important;
            white-space: nowrap;
        }
        #ebay3-filter-bar #summary-stats,
        #ebay3-filter-bar #summary-stats > .d-flex { display: contents !important; }
        #ebay3-filter-bar #parent-search,
        #ebay3-filter-bar #sku-search {
            flex: 1 1 140px;
            min-width: 110px;
            max-width: 220px;
            width: auto !important;
        }
        #ebay3-filter-bar .ebay3-play-nav { flex: 0 0 auto; }
        #ebay3-filter-bar #custom-pagination-counter {
            flex: 0 0 auto;
            font-size: 12px;
            color: #555;
            white-space: nowrap;
        }
        #ebay3-filter-bar .ms-2 { margin-left: 0 !important; }
        #ebay3-filter-bar .p-1 { padding: 0 4px !important; }
        .ebay3-play-nav {
            display: inline-flex;
            align-items: center;
            gap: 2px;
            padding: 2px 4px;
            background: #f8f9fa;
            border-radius: 50px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.08);
        }
        .ebay3-play-nav .btn {
            width: 28px !important;
            height: 28px !important;
            min-height: 28px !important;
            padding: 0 !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
        }
        .ebay3-play-nav .btn i { font-size: 0.7rem; }
        .green-bg {
            color: #05bd30 !important;
        }

        .pink-bg {
            color: #ff01d0 !important;
        }

        .red-bg {
            color: #ff2727 !important;
        }

        .status-circle {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 8px;
            border: 1px solid #ddd;
        }
        .status-circle.default { background-color: #6c757d; }
        .status-circle.red { background-color: #dc3545; }
        .status-circle.yellow { background-color: #ffc107; }
        .status-circle.green { background-color: #28a745; }
        .status-circle.pink { background-color: #e83e8c; }
        .status-circle.blue { background-color: #0d6efd; }

        .manual-dropdown-container.pricing-filter-item {
            position: relative;
            display: inline-block;
        }
        .manual-dropdown-container.pricing-filter-item .dropdown-menu {
            display: none;
        }
        .manual-dropdown-container.pricing-filter-item.show .dropdown-menu {
            display: block;
        }
        .manual-dropdown-container.pricing-filter-item .dropdown-item.active {
            background-color: #e9ecef;
            font-weight: 600;
        }

        /* Metric history modal — full width (theme uses --tz-modal-width / --tz-modal-margin) */
        #ebay3MetricChartModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #ebay3MetricChartModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #ebay3MetricChartModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }

        #skuMetricsModal .modal-dialog,
        #amzMetricChartModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #skuMetricsModal .modal-content,
        #amzMetricChartModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }

        .eca-sync-cell { display: inline-flex; align-items: center; justify-content: center; gap: 5px; white-space: nowrap; }
        .eca-sync-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.12); }
        .eca-sync-dot.is-green { background: #16a34a; }
        .eca-sync-dot.is-yellow { background: #f59e0b; }
        .eca-sync-dot.is-red { background: #dc2626; }
        .eca-push-alert {
            display: inline-flex; align-items: center; justify-content: center;
            width: 16px; height: 16px; border-radius: 50%; background: #dc2626; color: #fff;
            font-size: 11px; font-weight: 700; line-height: 1; cursor: help;
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'ebay3', 'ruleDrawers' => true])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'ebay3', 'ruleDrawers' => true])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'css'])
@include('market-places.partials.ebay-pmt-multibuy', ['pmtPart' => 'css', 'pmtAccount' => 'ebay3'])
        @include('partials.ebay-rule-drawers', ['ebayDrawerPart' => 'css'])
    </style>
@endsection

@section('script')
    <script src="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    @include('partials.lazy-chart-js')
    <script src="{{ asset('js/npft-coupon-column.js') }}?v={{ file_exists(public_path('js/npft-coupon-column.js')) ? filemtime(public_path('js/npft-coupon-column.js')) : '1' }}"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Ebay 3 - Analytics',
        'sub_title' => '',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-1 d-flex flex-column">
                <div class="d-flex align-items-center flex-wrap" id="ebay3-filter-bar">
                <div id="summary-stats">
                    <div class="d-flex flex-wrap gap-2">
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales & Profit">
                                <span class="badge bg-success d-none ebay3-badge-chart ebay3-hover-chart" id="total-pft-amt-badge" data-metric="total_pft_amt" style="color: black; font-weight: bold; cursor: pointer;" aria-hidden="true" title="View trend">Total PFT: $0</span>
                                <span class="badge bg-primary ebay3-badge-chart ebay3-hover-chart" id="total-sales-amt-badge" data-metric="total_sales_amt" style="color: black; font-weight: bold; cursor: pointer;" title="View trend">Sales: $0</span>
                                <span class="badge" id="qty-sold-badge" style="background-color: #6f42c1; color: white; font-weight: bold;" title="L30 units sold (Σ real ebay3 order quantity, excl. cancelled &amp; fully-refunded). Same value /ebay3/daily-sales shows.">Qty: {{ number_format((int) ($ordersL30TotalQty ?? 0)) }}</span>
                                <span class="badge bg-info ebay3-badge-chart ebay3-hover-chart" id="avg-gpft-badge" data-metric="gpft_percent" style="color: black; font-weight: bold; cursor: pointer;" title="View trend">GPFT: 0%</span>
                                <span class="badge bg-secondary ebay3-badge-chart ebay3-hover-chart" id="groi-percent-badge" data-metric="groi_percent" style="color: white; font-weight: bold; cursor: pointer;" title="View trend">GROI: 0%</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing">
                                <span class="badge bg-warning ebay3-badge-chart ebay3-hover-chart" id="avg-price-badge" data-metric="avg_price" style="color: black; font-weight: bold; cursor: pointer;" title="View trend">Prc: $0.00</span>
                                <span class="badge bg-danger ebay3-badge-chart ebay3-hover-chart" id="avg-cvr-badge" data-metric="cvr_percent" style="color: white; font-weight: bold; cursor: pointer;" title="CVR = (real-orders L30 units sold / Σ Views) × 100. Numerator is the orders-API L30 units (same source /ebay3/daily-sales uses), denominator is Σ views across rows with E Stock > 0. Click for trend.">CVR: 0%</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'ebay3'])
                                <span class="badge" id="avg-l7-views-badge" style="background-color: #6610f2; color: white; font-weight: bold;" title="Average L7 views across rows with E Stock &gt; 0 — drives L7 View colours">L7: 0</span>
                                <span class="badge bg-primary d-none" id="total-inv-badge" style="color: black; font-weight: bold;" aria-hidden="true">E Stock: 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Sold">
                                <span class="badge bg-danger sold-filter-badge ebay3-hover-chart" data-filter="zero" data-metric="zero_sold_count" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter · Hover for daily trend">0 Sold: <span id="zero-sold-count">0</span></span>
                                <span class="badge sold-filter-badge ebay3-hover-chart" data-filter="sold" data-metric="sold_count" style="background-color: #b6e0fe; color: #0f172a; font-weight: 700; cursor: pointer;" title="Click to filter · Hover for daily trend">&gt; 0 Sold: <span id="more-sold-count">0</span></span>
                            </x-analytics-card>
                            <x-analytics-card title="Price & LMP Alerts">
                                <span class="badge fs-6 p-2" id="ebay3-blue-triangle-badge"
                                    style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Blue alert: INV > 0 and Price ≠ S PRC. Click to show only those SKUs.">
                                    <i class="fas fa-exclamation-triangle"></i> 0
                                </span>
                                @include('partials.channel-clearance-badge', ['chClrPart' => 'badge', 'chClrBadgeId' => 'ebay3-clearance-badge'])
                                <span class="badge fs-6 p-2" id="ebay3-lmp-missing-badge"
                                    style="background-color:#28a745;color:#fff;font-weight:700;cursor:pointer;"
                                    title="LMP M.: SKUs with no LMP data. Green = 0 missing. Click to show only those rows.">
                                    LMP M. 0</span>
                                <x-analytics-push-price />
                            </x-analytics-card>
                        </div>
                    </div>
                </div>
                    <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Parent" title="Search Parent">
                    <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="SKU" title="Search SKU">

                    <select id="view-mode-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="sku" selected>SKUs</option>
                        <option value="parent">Parents</option>
                        <option value="both">Both</option>
                    </select>

                    <select id="inv-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">INV</option>
                        <option value="zero">0 INV</option>
                        <option value="more" selected>INV &gt; 0</option>
                    </select>

                    <select id="sold-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;" title="Filter by sold (L30) quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>

                    <select id="el30-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all" selected>E L30</option>
                        <option value="zero">0 E L30</option>
                        <option value="more">E L30 &gt; 0</option>
                    </select>

                    <select id="variation-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all" selected>Variation</option>
                        <option value="red">Var Red</option>
                        <option value="green">Var Green</option>
                    </select>


                    <!-- Pricing section filters -->
                    <select id="growth-sign-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;"
                        title="eBay E L30 vs E L60: (L30 − L60) / L60 × 100; L60=0 and L30&gt;0 counts as +100%">
                        <option value="all" selected>Growth</option>
                        <option value="negative">Negative Only</option>
                        <option value="zero">Zero Only</option>
                        <option value="positive">Positive Only</option>
                    </select>

                    <select id="el30-trend-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;"
                        title="E L30 arrow: Up = E L30 &gt; E L60, Down = E L30 &lt; E L60, Equal = same">
                        <option value="all" selected>E L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>

                    <select id="pel7-trend-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;"
                        title="PEL30 arrow: Up = PEL30 &gt; E L30, Down = PEL30 &lt; E L30, Equal = same">
                        <option value="all" selected>PEL30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>

                    <select id="nrl-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;">
                        <option value="all">Status</option>
                        <option value="REQ" selected>REQ Only</option>
                        <option value="NR">NR Only</option>
                    </select>

                    <select id="gpft-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;">
                        <option value="all">GPFT%</option>
                        <option value="negative">Negative</option>
                        <option value="0-10">0-10%</option>
                        <option value="10-20">10-20%</option>
                        <option value="20-30">20-30%</option>
                        <option value="30-40">30-40%</option>
                        <option value="40plus">Above 40%</option>
                    </select>
                    <select id="cvr-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;">
                        <option value="all">CVR%</option>
                        <option value="0-0">0%</option>
                        <option value="0-3">0-3%</option>
                        <option value="3-7">3-7%</option>
                        <option value="7-13">7-13%</option>
                        <option value="13plus">13%+</option>
                    </select>

                    <select id="roi-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;">
                        <option value="all">ROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-75">40–75%</option>
                        <option value="75-125">75–125%</option>
                        <option value="gt125">125%+</option>
                    </select>

                    <select id="nroi-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;"
                        title="Filter by NROI% band at the current eBay Price (same bands as the NROI% colours)">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>

                    <select id="npft-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;"
                        title="Filter by NPFT% band (GPFT% − Ads%, same bands as the NPFT% colours)">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>

                    <select id="cvr-trend-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;"
                        title="CVR L30 vs prior period L31–L60 (CVR L60)">
                        <option value="all">CVR trend</option>
                        <option value="down">Down</option>
                        <option value="up">Up</option>
                        <option value="same">Same</option>
                    </select>

                    <select id="sprice-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;">
                        <option value="all">SPRICE</option>
                        <option value="blank">Blank SPRICE only</option>
                    </select>

                    <!-- DIL Filter (plain select — matches /amazon & eBay 1/2 dropdown UI) -->
                    <select id="dil-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;">
                        <option value="all">DIL%</option>
                        <option value="red">Red &lt;25%</option>
                        <option value="green">Green 25-50%</option>
                        <option value="pink">Pink 50%+</option>
                    </select>

                    <!-- Column Visibility Dropdown -->
                    <div class="dropdown d-inline-block pricing-filter-item">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Columns">
                            <i class="fa fa-eye"></i>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu">
                            <!-- Columns will be populated by JavaScript -->
                        </ul>
                    </div>
                    <button id="show-all-columns-btn" class="btn btn-sm btn-outline-secondary pricing-filter-item" title="Show all columns">
                        <i class="fa fa-eye"></i>
                    </button>

                    {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view) --}}
                    <div class="btn-group pricing-filter-item">
                        <button type="button" id="ebay3-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                            <i class="fas fa-percent"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" id="ebay3-price-pct-dropdown">
                            <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                        </ul>
                    </div>

                    <button id="clear-sprice-btn" class="btn btn-sm btn-danger pricing-filter-item" title="Clear SPRICE for selected SKUs (use the left checkbox column)" aria-label="Clear SPRICE"><i class="fas fa-eraser"></i></button>

                    <button type="button" id="export-section-btn" class="btn btn-sm btn-success pricing-filter-item" title="Export current section (visible columns & filtered data)">
                        <i class="fas fa-file-export"></i>
                    </button>

                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'ebay3'])
@include('market-places.partials.ebay-pmt-multibuy', ['pmtPart' => 'buttons', 'pmtAccount' => 'ebay3'])
                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'ebay3'])
                    @include('partials.ebay-cvr-price-rule', ['ebayCvrRulePart' => 'buttons', 'ebayCvrRuleChannel' => 'ebay3'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'ebay3', 'amzRuleMode' => 'dec'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'ebay3', 'amzRuleMode' => 'inc'])
                    @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'button', 'ebayZeroSoldChannel' => 'ebay3'])
                    <div class="btn-group ebay3-play-nav" role="group" aria-label="Parent navigation">
                        <button type="button" id="play-backward" class="btn btn-sm btn-light rounded-circle" title="Previous parent" disabled>
                            <i class="fas fa-step-backward"></i>
                        </button>
                        <button type="button" id="play-auto" class="btn btn-sm btn-success rounded-circle" title="Play — parents low → high by CVR 30 (SCVR)">
                            <i class="fas fa-play"></i>
                        </button>
                        <button type="button" id="play-pause" class="btn btn-sm btn-success rounded-circle" style="display: none;" title="Pause - show all">
                            <i class="fas fa-pause"></i>
                        </button>
                        <button type="button" id="play-forward" class="btn btn-sm btn-light rounded-circle" title="Next parent" disabled>
                            <i class="fas fa-step-forward"></i>
                        </button>
                    </div>
                    <span id="custom-pagination-counter"></span>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <!-- Discount Input Box (shown when SKUs are selected) -->
                <div id="discount-input-container" class="p-2 bg-light border-bottom" style="display: none;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span id="ebay3-discount-type-block" class="d-flex align-items-center gap-2">
                            <label class="mb-0 fw-bold">Type:</label>
                            <select id="discount-type-select" class="form-select form-select-sm" style="width: 130px;">
                                <option value="percentage">Percentage</option>
                                <option value="value">Value ($)</option>
                            </select>
                        </span>
                        <label class="mb-0 fw-bold" id="discount-input-label">Value:</label>
                        <input type="number" id="discount-percentage-input" class="form-control form-control-sm"
                            placeholder="Enter percentage" step="0.01" min="0" style="width: 150px;">
                        <button id="apply-discount-btn" class="btn btn-primary btn-sm">
                            <i class="fas fa-check"></i> Apply
                        </button>
                        <span id="selected-skus-count" class="text-muted ms-2"></span>
                    </div>
                </div>
                <div id="ebay3-table-wrapper" style="height: calc(100vh - 150px); display: flex; flex-direction: column; min-height: 0;">
                    <div id="ebay3-table" style="flex: 1; min-height: 0;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- LMP Competitors Modal -->
    <div class="modal fade" id="lmpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fa fa-shopping-cart"></i> eBay3 Competitors for SKU: <span id="lmpSku"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Add New Competitor Form -->
                    <div class="card mb-4">
                        <div class="card-header bg-success text-white">
                            <h6 class="mb-0"><i class="fa fa-plus-circle"></i> Add New Competitor</h6>
                        </div>
                        <div class="card-body">
                            <form id="addCompetitorForm">
                                <input type="hidden" id="addCompSku" name="sku">
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label">eBay Item ID *</label>
                                        <input type="text" class="form-control" id="addCompItemId" name="item_id" required placeholder="e.g., 123456789012">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Price *</label>
                                        <input type="number" class="form-control" id="addCompPrice" name="price" step="0.01" min="0" required placeholder="0.00">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Shipping</label>
                                        <input type="number" class="form-control" id="addCompShipping" name="shipping_cost" step="0.01" min="0" placeholder="0.00">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Product Link</label>
                                        <input type="url" class="form-control" id="addCompLink" name="product_link" placeholder="https://ebay.com/itm/...">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">&nbsp;</label>
                                        <button type="submit" class="btn btn-success w-100">
                                            <i class="fa fa-plus"></i> Add
                                        </button>
                                    </div>
                                </div>
                                <div class="row mt-2">
                                    <div class="col-12">
                                        <label class="form-label">Product Title (optional)</label>
                                        <input type="text" class="form-control" id="addCompTitle" name="product_title" placeholder="Product title">
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <!-- Competitors List -->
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

    <!-- eBay 3 summary badge daily trend (same idea as amazon-tabulator-view badge chart) -->
    <div class="modal fade p-0" id="ebay3MetricChartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="ebay3ChartModalTitle">eBay 3 — Metric trend</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="ebay3ChartRangeSelect" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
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
                    <div id="ebay3ChartContainer" style="height: 22vh; display: none; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="ebay3MetricChart"></canvas>
                        </div>
                        <div id="ebay3ChartRefPanel" style="width: 100px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0;">
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #dc3545; margin-bottom: 1px;">Highest</div>
                                <div id="ebay3ChartHighest" style="font-size: 13px; font-weight: 700; color: #dc3545;">-</div>
                            </div>
                            <div style="text-align: center; border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d; margin-bottom: 1px;">Median</div>
                                <div id="ebay3ChartMedian" style="font-size: 13px; font-weight: 700; color: #6c757d;">-</div>
                            </div>
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #198754; margin-bottom: 1px;">Lowest</div>
                                <div id="ebay3ChartLowest" style="font-size: 13px; font-weight: 700; color: #198754;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="ebay3ChartLoading" class="text-center py-3" style="display: none;">
                        <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data...</p>
                    </div>
                    <div id="ebay3ChartNoData" class="text-center py-3" style="display: none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0" id="ebay3ChartNoDataMsg">No daily snapshots yet. Open this page on separate days to build history (auto-saved from summary).</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Links Modal -->
    <div class="modal fade" id="ebay3EditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="ebay3EditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="ebay3SellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="ebay3BuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="ebay3SaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'ebay3', 'ruleDrawers' => true])
@include('market-places.partials.ebay-pmt-multibuy', ['pmtPart' => 'modals', 'pmtAccount' => 'ebay3'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'ebay3'])
    @include('partials.ebay-cvr-price-rule', ['ebayCvrRulePart' => 'modals', 'ebayCvrRuleChannel' => 'ebay3'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'ebay3', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'ebay3', 'amzRuleMode' => 'inc'])
    @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'modal', 'ebayZeroSoldChannel' => 'ebay3'])
@endsection

@section('script-bottom')
@include('partials.lmp-missing-badge-script')
@include('partials.price-gt-lmp-badge-script')
@include('partials.price-lt80-lmp-badge-script')
<script>
    /** Stored in DB table channel_tabulator_column_settings (shared for all users). */
    const TABULATOR_COLUMN_CHANNEL = 'ebay3_tabulator';
    const TABULATOR_COLUMN_VISIBILITY_URL = '/tabulator-column-visibility';
    const EBAY3_CHANNEL_ADS_PCT = {{ (float) ($channelAdsPercent ?? 0) }};
    const EBAY3_TAKEHOME = {{ (float) ($ebayTakeHome ?? 1) }};
    // S PRC is saved + pushed by the server (ebay:push-blue-prices every 10 min). The page only shows it.
    window.CH_STD_SERVER_OWNED = true;
        // A clearance SKU is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in both modes.
        window.CH_CLEARANCE_KEEPS_RULES = true;
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'ebay3', 'ruleDrawers' => true])
    @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
        $(function () {
@include('market-places.partials.ebay-pmt-multibuy', ['pmtPart' => 'script', 'pmtAccount' => 'ebay3'])
        });
    @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'script', 'ebayZeroSoldChannel' => 'ebay3'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'ebay3', 'ruleDrawers' => true])
    @include('partials.ebay-cvr-price-rule', ['ebayCvrRulePart' => 'script', 'ebayCvrRuleChannel' => 'ebay3'])
    @include('partials.ebay-rule-drawers', ['ebayDrawerPart' => 'script'])
    @include('partials.lmp-ignore', ['lmpIgnorePart' => 'script'])
    let table = null;

    /** Keep "Showing X–Y of Z rows" in sync with filtered/active set (same as eBay 1). */
    function ebay3UpdatePaginationCounter() {
        var $el = $('#custom-pagination-counter');
        if (!$el.length || !table) return;
        try {
            var totalRows = (typeof table.getDataCount === 'function')
                ? table.getDataCount('active')
                : ((table.getData('active') || []).length);
            var pageSize = table.getPageSize();
            var showAll = pageSize === true || pageSize === 'true'
                || (typeof pageSize === 'number' && pageSize >= totalRows && totalRows > 0);
            if (totalRows === 0) {
                $el.text('No rows');
            } else if (showAll) {
                $el.text('Showing all ' + totalRows + ' rows');
            } else {
                var currentPage = table.getPage() || 1;
                var start = (currentPage - 1) * Number(pageSize) + 1;
                var end = Math.min(currentPage * Number(pageSize), totalRows);
                $el.text('Showing ' + start + '-' + end + ' of ' + totalRows + ' rows');
            }
        } catch (e) {
            /* ignore */
        }
    }

    let decreaseModeActive = false;
    let increaseModeActive = false;
    let samePriceModeActive = false;
    let targetSnroiModeActive = false; // S PRC solved so SNROI% = the entered %
    let targetSgroiModeActive = false; // S PRC solved so SGROI% = the entered %
    let selectedSkus = new Set();
    window.AnalyticsPricePush?.useGrid(selectedSkus, d => ebay3DisplayedSprice(d));

    /**
     * S PRC that makes SNROI% or SGROI% equal `targetPct` (inverse of the S GROI / SNROI formulas on this page).
     *   SGROI: price = (LP × (1 + T/100) + ship) / margin
     *   SNROI: price = (LP × (1 + T/100) + ship) / (margin − Ads%/100)
     * margin = the row's take-home (`percentage`), else the eBay take-home. Returns 0 when LP is missing or it can't be solved.
     */
    function ebay3PriceForTargetRoi(rowData, targetPct, kind) {
        const t = parseFloat(targetPct);
        const lp = parseFloat(rowData && rowData.LP_productmaster);
        if (!isFinite(t) || !(lp > 0)) return 0;
        const ship = parseFloat(rowData.Ship_productmaster) || 0;
        const marginRaw = parseFloat(rowData.percentage);
        let margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY3_TAKEHOME;
        if (margin > 1) margin = margin / 100;
        const adsFrac = (kind === 'snroi') ? ((parseFloat(EBAY3_CHANNEL_ADS_PCT) || 0) / 100) : 0;
        const denom = margin - adsFrac;
        if (!(denom > 0)) return 0;
        const price = (lp * (1 + t / 100) + ship) / denom;
        return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
    }

    /** NROI% at the current eBay Price: ((Price × take-home − Ship − LP) − Price × Ads%) / LP × 100. null without price / LP. */
    function ebay3ComputeNroiAtPrice(rowData) {
        if (!rowData) return null;
        const price = parseFloat(rowData['eBay Price']);
        const lp = parseFloat(rowData.LP_productmaster);
        if (!isFinite(price) || price <= 0 || !isFinite(lp) || lp <= 0) return null;
        const ship = parseFloat(rowData.Ship_productmaster) || 0;
        const marginRaw = parseFloat(rowData.percentage);
        const margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY3_TAKEHOME;
        const adsFrac = (parseFloat(EBAY3_CHANNEL_ADS_PCT) || 0) / 100;
        return (((price * margin - ship - lp) - price * adsFrac) / lp) * 100;
    }

    /** Average L7 views (rows with E Stock > 0) — drives L7 View colours. */
    let avgL7ViewsGlobal = 0;

    /** L7 View colour band: red < avg, green avg..2×avg, pink ≥ 2×avg. */
    function l7ViewBand(value) {
        const v = parseFloat(value) || 0;
        const avg = avgL7ViewsGlobal || 0;
        if (avg <= 0) return { key: '', color: '' };
        if (v < avg) return { key: 'red', color: '#a00211' };
        if (v < avg * 2) return { key: 'green', color: '#28a745' };
        return { key: 'pink', color: '#d63384' };
    }

    /**
     * L7 daily pace vs L30 daily pace. Green = accelerating, red = slowing.
     */
    function viewsPaceVariation(rowData) {
        const l30 = parseFloat(rowData && rowData.views) || 0;
        const l7 = parseFloat(rowData && rowData.l7_views) || 0;
        const l30Pace = l30 / 30;
        const l7Pace = l7 / 7;
        const tol = Math.max(0.05, l30Pace * 0.05);
        if (l7Pace > l30Pace + tol) {
            return { color: '#28a745', label: 'up', icon: 'fa-arrow-up', title: 'L7 pace > L30 pace (views accelerating)' };
        }
        if (l7Pace < l30Pace - tol) {
            return { color: '#a00211', label: 'down', icon: 'fa-arrow-down', title: 'L7 pace < L30 pace (views slowing)' };
        }
        return { color: '#6c757d', label: 'flat', icon: 'fa-minus', title: 'L7 pace ≈ L30 pace (steady)' };
    }

    /** History dot for E L30. Click opens the eBay 3 daily sold-units chart. */
    function ebay3El30HistoryDotHtml(rowData) {
        if (!rowData) return '';
        const isParent = rowData.Parent && String(rowData.Parent).toUpperCase().startsWith('PARENT');
        const sku = rowData['(Child) sku'] || '';
        if (!sku || isParent) return '';
        const skuAttr = String(sku).replace(/"/g, '&quot;');
        return '<button type="button" class="btn btn-sm p-0 ebay3-views-chart align-middle" data-sku="' + skuAttr + '" data-metric="ebay_l30"'
            + ' title="View E L30 history"'
            + ' style="border:none;background:none;cursor:pointer;padding:0 2px;line-height:1;vertical-align:middle;">'
            + '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#e83e8c;"></span></button>';
    }

    /** Arrow for child rows only (parent rows have no per-SKU pace). Click opens the eBay 3 daily history chart. */
    function viewsPaceArrowHtml(rowData, metric) {
        if (!rowData) return '';
        const isParent = rowData.Parent && String(rowData.Parent).toUpperCase().startsWith('PARENT');
        const sku = rowData['(Child) sku'] || '';
        if (!sku || isParent) return '';
        const m = (metric === 'l7_views') ? 'l7_views' : 'views';
        const label = m === 'l7_views' ? 'L7 View' : 'L30 View';
        const v = viewsPaceVariation(rowData);
        const skuAttr = String(sku).replace(/"/g, '&quot;');
        return '<button type="button" class="btn btn-sm p-0 ebay3-views-chart align-middle" data-sku="' + skuAttr + '" data-metric="' + m + '"'
            + ' title="' + v.title + ' — click for ' + label + ' history"'
            + ' style="border:none;background:none;cursor:pointer;padding:0 2px;line-height:1;vertical-align:middle;">'
            + '<i class="fas ' + v.icon + '" style="color:' + v.color + ';font-size:12px;"></i></button>';
    }

    // Badge filter state variables
    let zeroSoldFilterActive = false;
    let moreSoldFilterActive = false;
    let blueTriangleFilterActive = false;
    let lmpMissingFilterActive = false;
    let priceLt80LmpFilterActive = false;
    let endedListingFilterActive = false;

    /** Daily snapshot badge chart (amazon_channel_summary_data, channel=ebay3) */
    const ebay3BadgeMetricLabels = {
        zero_sold_count: '0 Sold',
        sold_count: '> 0 Sold',
        total_pft_amt: 'Total PFT',
        total_sales_amt: 'Sales',
        gpft_percent: 'GPFT %',
        groi_percent: 'GROI %',
        avg_price: 'Avg price',
        cvr_percent: 'CVR %',
    };
    // L30 units sold from real ebay3 orders (same source /ebay3/daily-sales uses) — CVR numerator.
    const ORDERS_L30_TOTAL_QTY = {{ (int) ($ordersL30TotalQty ?? 0) }};
    // L30 Sales / GPFT% / GROI% from the same real orders /ebay3/daily-sales uses (fixed server values).
    const ORDERS_L30_TOTAL_SALES = {{ (float) ($ordersL30TotalSales ?? 0) }};
    const ORDERS_L30_GPFT = {{ (float) ($ordersL30Gpft ?? 0) }};
    const ORDERS_L30_GROI = {{ (float) ($ordersL30Groi ?? 0) }};

    /**
     * Gross ROI — same formula as GROI% (ROI%) column:
     *   ((price × margin − Ship − LP) / LP) × 100
     * @param {object} rowData
     * @param {string} priceKey  'eBay Price' for GROI%, 'SPRICE' for S GROI
     */
    function ebayEffectiveLmp(row) {
        if (!row) return 0;
        if (window.LmpIgnore && typeof LmpIgnore.effectiveLmp === 'function') {
            const n = Number(LmpIgnore.effectiveLmp(row));
            if (isFinite(n) && n > 0) return n;
        }
        if (window.SpriceLmpCap && typeof SpriceLmpCap.lmpOf === 'function') {
            const n = Number(SpriceLmpCap.lmpOf(row));
            if (isFinite(n) && n > 0) return n;
        }
        return parseFloat(row.lmp_price) || 0;
    }
    function ebay3SgroiAtPrice(rowData, price) {
        const sprice = parseFloat(price);
        const lp = parseFloat(rowData && rowData.LP_productmaster);
        if (!(sprice > 0) || !(lp > 0)) return null;
        const ship = parseFloat(rowData.Ship_productmaster) || 0;
        const marginRaw = parseFloat(rowData.percentage);
        let margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY3_TAKEHOME;
        if (margin > 1) margin = margin / 100;
        if (!(margin > 0)) return null;
        return ((sprice * margin - lp - ship) / lp) * 100;
    }
    /** Same as Amazon: Dil below LMP stays Dil; cap only when Dil ≥ LMP and SNROI at LMP ≥ 20%; S PRC then = LMP (Std switch) or LMP × 0.98 (Sprc Dil switch). */
    function ebay3ShouldCapSpriceToLmp(rowData, sprice) {
        const lmp = ebayEffectiveLmp(rowData);
        const s = parseFloat(sprice);
        if (!(lmp > 0) || !(s > 0) || s + 0.0001 < lmp) return false;
        const sgroiAtLmp = ebay3SgroiAtPrice(rowData, lmp);
        if (sgroiAtLmp != null && sgroiAtLmp < 20) return false;
        return true;
    }
    function ebay3CapSpriceToLmp(rowData, sprice) {
        const s = parseFloat(sprice);
        if (!(s > 0)) return s;
        let out = +Number(s).toFixed(2);
        if (ebay3ShouldCapSpriceToLmp(rowData, s)) {
            const lmp = ebayEffectiveLmp(rowData);
            // Sprc Dil switch ON: S PRC at LMP lands on LMP × 0.98 (AmazonDilGroiRule::DIL_LMP_REDUCE_PCT).
            // Std prc vs dil switch ON: S PRC = LMP.
            const dilOn = (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'dil');
            const reducePct = (typeof window.ebayLmpReducePctForRow === 'function') ? window.ebayLmpReducePctForRow(rowData) : 3;
            if (lmp > 0) out = +Number(dilOn ? lmp * (1 - reducePct / 100) : lmp).toFixed(2);
        }
        const lmpNow = ebayEffectiveLmp(rowData);
        if (window.SpriceLmpCap && typeof SpriceLmpCap.capToStdWhenNoLmp === 'function') {
            return SpriceLmpCap.capToStdWhenNoLmp(out, lmpNow, SpriceLmpCap.stdOf(rowData));
        }
        return out;
    }
    /** Saved SPRICE only: the server value from load, or a successful save. Rule auto-fills write
     *  row.SPRICE in memory without saving, so they must not show here. */
    function ebay3RawRuleSprice(rowData) {
        if (!rowData || rowData.is_parent_summary || rowData.is_parent_row || rowData.is_parent) return 0;
        const raw = rowData.SPRICE_SERVER !== undefined ? rowData.SPRICE_SERVER : rowData.SPRICE;
        const n = Number(raw);
        return (isFinite(n) && n > 0) ? Math.round(n * 100) / 100 : 0;
    }
    /** The rule price before the LMP cap and the Std Prc maximum: Sprc Dil price (switch ON) or the Std prc vs dil price. 0 when none. */
        /** SKUs cleared with the Clear SPRICE button stay blank (no rule repaint) until reload or a rule switch (the switch script empties the Set). Upper-case SKU keys. */
        window.amzSpriceClearedSkus = window.amzSpriceClearedSkus || new Set();
        function ebay3SpriceIsCleared(rowData) {
            if (!rowData || !window.amzSpriceClearedSkus || window.amzSpriceClearedSkus.size === 0) return false;
            return window.amzSpriceClearedSkus.has(String(rowData['(Child) sku'] || '').trim().toUpperCase());
        }
        /** S PRC set by hand on this page (Prc Mode / Target SNROI% / SGROI%), or a hand-saved price the server has not pushed yet: shown exactly as saved, the rule price does not repaint over it. */
        function ebay3SpriceIsManual(rowData) {
            if (!rowData) return false;
            if (!(Number(rowData.SPRICE_SERVER !== undefined ? rowData.SPRICE_SERVER : rowData.SPRICE) > 0)) return false;
            return rowData.sprice_manual === true || rowData.SPRICE_MANUAL_PENDING === true;
        }
        function ebay3LiveRuleSprice(rowData) {
            if (!rowData || rowData.is_parent_summary || rowData.is_parent_row || rowData.is_parent) return 0;
            if (ebay3SpriceIsCleared(rowData)) return 0;
            if (ebay3SpriceIsManual(rowData)) return 0;
            // Sprc Dil and Std prc vs dil both switched OFF: no rule price, the saved S PRC stays as it is.
            if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'none') return 0;
            try {
                // Clearance (Inv days clearance = YES): only the Clearance Target NROI% prices it, in either mode. No slab, Diff, LMP or Std rule.
                if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData)) {
                    return (typeof window.ebayClearancePriceForRow === 'function') ? (Number(window.ebayClearancePriceForRow(rowData)) || 0) : 0;
                }
                if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'dil') {
                    // Rules not loaded yet: the defaults would flash a wrong price, so show the saved one.
                    if (window._ebayDilRulesLoaded !== true) return 0;
                    const meta = (typeof ebayDilGroiMetaForRow === 'function') ? ebayDilGroiMetaForRow(rowData) : null;
                    return (meta && meta.rawSprc > 0) ? Number(meta.rawSprc) : 0;
                }
                if (window.__chStdSettled !== true) return 0;
                if (typeof window.chStdPriceForRow === 'function') {
                    const n = Number(window.chStdPriceForRow(rowData)) || 0;
                    return n > 0 ? n : 0;
                }
            } catch (e) { /* rule not loaded yet */ }
            return 0;
        }
        /**
         * S PRC shown on the page (and used by S GROI, S NROI, SGPFT, the summaries): the LIVE rule price after the LMP cap
         * and the Std Prc maximum, like Amazon / eBay 1. A rule change repaints at once; the server saves the same price right
         * after (EbayRuleSpriceApply). Falls back to the saved S PRC while the rules are not loaded or the row has no rule price.
         */
        function ebay3DisplayedSprice(rowData) {
            const base = ebay3DisplayedSpriceBase(rowData);
            if (!rowData || rowData.is_parent_summary || rowData.is_parent_row || rowData.is_parent) return base;
            if (ebay3SpriceIsCleared(rowData)) return 0;
            if (ebay3SpriceIsManual(rowData) && base > 0) return base;
            // Both S PRC switches OFF: only the CVR Price Rule prices (off Std Prc). Other SKUs keep their saved S PRC.
            if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'none') {
                const onlyP = (typeof window.ebayCvrOnlyPrice === 'function') ? window.ebayCvrOnlyPrice(rowData, ebay3CapSpriceToLmp) : 0;
                return onlyP > 0 ? onlyP : base;
            }
            // CVR Price Rule (CVR Price Rule modal): its % comes off the S PRC the other rules made. S PRC, SGROI / SNROI, Push Prc
            // and the saved price all read this one number; a PARENT row never gets the % itself (its SKUs do). Server twin: EbayRuleSprice::price() -> EbayCvrPriceRule.
            try {
                const isClr = (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData));
                // Only on top of a live rule price (the saved S PRC is left alone while the rules are not loaded).
                if (!isClr && base > 0 && ebay3LiveRuleSprice(rowData) > 0 && typeof window.ebayCvrRuleApplyToPrice === 'function') {
                    const out = Number(window.ebayCvrRuleApplyToPrice(rowData, ebay3CvrRuleBase(rowData, base)));
                    if (isFinite(out) && out > 0) return Math.round(out * 100) / 100;
                }
            } catch (e) { /* no CVR Price Rule */ }
            return base;
        }
        /**
         * The price the CVR Price Rule takes its % off. Not bounded by LMP or Std Prc (same as Amazon / eBay 1): the rule's own price
         * before those caps. Server twin: EbayRuleSprice::price().
         */
        function ebay3CvrRuleBase(rowData, cappedBase) {
            if (typeof EBAY_CVR_V2 !== 'undefined' && EBAY_CVR_V2) {
                try {
                    const raw = Number(ebay3LiveRuleSprice(rowData));
                    if (isFinite(raw) && raw > 0) return Math.round(raw * 100) / 100;
                } catch (e) { /* use the capped base */ }
            }
            return cappedBase;
        }
        window.ebayCvrRuleBase = ebay3CvrRuleBase;
        /** S PRC before the CVR Price Rule (the rule's base). */
        function ebay3DisplayedSpriceBase(rowData) {
            const saved = ebay3RawRuleSprice(rowData);
            if (!rowData || rowData.is_parent_summary || rowData.is_parent_row || rowData.is_parent) return saved;
            try {
                const raw = ebay3LiveRuleSprice(rowData);
                if (raw > 0) {
                    const isClr = (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData));
                    const capped = isClr ? raw : Number(ebay3CapSpriceToLmp(rowData, raw));
                    const live = (isFinite(capped) && capped > 0) ? capped : raw;
                    // CVR up / down rule (Sprc Dil modal): Disc % of Std Prc comes off after the LMP and Std Prc steps. Server twin: EbayRuleSprice::price().
                    const afterRule = (!isClr && typeof window.ebayLmpCvrApplyToPrice === 'function') ? Number(window.ebayLmpCvrApplyToPrice(rowData, live)) : live;
                    return Math.round(((isFinite(afterRule) && afterRule > 0) ? afterRule : live) * 100) / 100;
                }
            } catch (e) { /* use the saved price */ }
            return saved;
        }
        // ---------------------------------------------------------------------------------------------
        // Hover explainer: hovering a S PRC or Price cell opens a card listing every rule and exception
        // that produced that number (applied rules are green, rules that did not apply are grey).
        // ---------------------------------------------------------------------------------------------
        let ebayRuleTipEl = null;
        let ebayRuleTipShowTimer = null;
        let ebayRuleTipHideTimer = null;

        function ebayRuleEsc(s) {
            return String(s == null ? '' : s).replace(/[&<>"]/g, function(c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
            });
        }
        function ebayRuleMoney(n) {
            n = Number(n);
            return (isFinite(n) && n > 0) ? '$' + n.toFixed(2) : '—';
        }
        function ebayRuleStep(state, title, detail) {
            return { state: state, title: title, detail: detail };
        }

        /** Every rule / exception behind the S PRC shown in the grid. */
        function ebayExplainSprice(d) {
            // Clearance (Inv days clearance = YES): only the Clearance Target NROI% applies. No slab, Diff, LMP or Std rule.
            if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(d)) {
                const cp = (typeof window.ebayClearancePriceForRow === 'function') ? (Number(window.ebayClearancePriceForRow(d)) || 0) : 0;
                const lp = (typeof ebayDgLp === 'function') ? ebayDgLp(d) : 0;
                const ship = (typeof ebayDgShip === 'function') ? ebayDgShip(d) : 0;
                const margin = (typeof ebayDilTakehomeMargin === 'function') ? ebayDilTakehomeMargin(d) : 0.8;
                const ads = (typeof ebayDilAdsPct === 'function') ? Number(ebayDilAdsPct()) || 0 : 0;
                const nroi = (typeof window.ebayClearanceNroiValue === 'function') ? window.ebayClearanceNroiValue() : null;
                return {
                    title: 'S PRC ' + ebayRuleMoney(cp) + ' (Clearance)',
                    sub: (d['(Child) sku'] || '') + ' · Clearance Target NROI%',
                    steps: [ebayRuleStep('info', 'Clearance',
                        'This SKU is on the Inv days clearance list (YES). Only the Clearance Target NROI% (last row of the Sprc Dil modal) applies'
                        + (nroi != null ? ' = <b>' + nroi + '%</b>' : '') + ': (LP ' + ebayRuleMoney(lp) + ' × (1 + NROI) + Ship ' + ebayRuleMoney(ship)
                        + ') ÷ (take-home ' + (margin * 100).toFixed(0) + '% − Ads ' + ads.toFixed(1) + '%) = <b>' + ebayRuleMoney(cp) + '</b>. No slab, Diff, LMP or Std Prc rule is applied.')],
                    notes: [], finalNote: ''
                };
            }
            const steps = [];
            const notes = [];
            const dilOn = typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'dil';
            // Both Sprc Dil and Std prc vs dil switched OFF: no rule prices the SKU (the saved S PRC stays), so no rule steps are shown.
            const noRule = typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'none';
            const saved = (typeof ebay3DisplayedSprice === 'function') ? ebay3DisplayedSprice(d) : (parseFloat(d.SPRICE) || 0);
            const std = parseFloat(d.STANDARD_PRICE) || 0;
            const lmp = (typeof ebayEffectiveLmp === 'function') ? ebayEffectiveLmp(d) : (parseFloat(d.lmp_price) || 0);
            const inv = parseFloat(d.INV) || 0;
            let raw = 0;

            if (dilOn) {
                const meta = (typeof ebayDilGroiMetaForRow === 'function') ? ebayDilGroiMetaForRow(d) : null;
                if (!meta || !(meta.rawSprc > 0)) {
                    steps.push(ebayRuleStep('skip', 'Sprc Dil', 'No rule price. It needs INV &gt; 0, an LP, and a matching Dil slab.'));
                } else {
                    raw = meta.rawSprc;
                    steps.push(ebayRuleStep('info', '1 · Dil slab',
                        'Dil <b>' + Number(meta.dil || 0).toFixed(1) + '%</b> → slab <b>' + ebayRuleEsc(meta.label) + '</b>'
                        + (meta.clamped ? ' (outside the table, so the nearest slab)' : '')
                        + ' → Target SNROI <b>' + meta.slabGroi + '%</b>'));
                    const cvrTxt = (typeof ebayDgCvr30 === 'function') ? Number(ebayDgCvr30(d)).toFixed(1) + '%' : '';
                    const trend = (typeof ebayDgCvrTrend === 'function') ? ebayDgCvrTrend(d) : '';
                    if (meta.cvrAdj) {
                        steps.push(ebayRuleStep('ok', '2 · CVR overlay',
                            'CVR ' + cvrTxt + ' with ' + trend + ' arrow → <b>' + (meta.cvrAdj > 0 ? '+' : '') + meta.cvrAdj + '</b> to Target SNROI'));
                    } else {
                        steps.push(ebayRuleStep('skip', '2 · CVR overlay',
                            'CVR ' + cvrTxt + (trend ? ' (' + trend + ' arrow)' : '') + ' is inside the thresholds, so no adjustment'));
                    }
                    if (typeof EBAY_AGE_ADJ_ON !== 'undefined' && EBAY_AGE_ADJ_ON) {
                        const ageDays = (typeof ebayRowAgeDays === 'function') ? ebayRowAgeDays(d) : null;
                        if (meta.ageAdj) {
                            const ai = (typeof ebayAgeAdjSlabIdx === 'function') ? ebayAgeAdjSlabIdx(ageDays, ebayAgeAdj) : -1;
                            const ab = (ai >= 0 && typeof ebayAgeAdjBand === 'function') ? ebayAgeAdjBand(ebayAgeAdj[ai]) : null;
                            steps.push(ebayRuleStep('ok', '2b · Ageing rule',
                                'Age <b>' + (ageDays === null ? '?' : Math.round(ageDays)) + '</b> days' + (ab ? (' → slab ' + ab.min + '–' + ab.max) : '') + ' → <b>' + (meta.ageAdj > 0 ? '+' : '') + meta.ageAdj + '</b> to Target SNROI'));
                        } else {
                            steps.push(ebayRuleStep('skip', '2b · Ageing rule',
                                ageDays === null ? 'No age for this SKU. Not applied.'
                                    : ('Age ' + Math.round(ageDays) + ' days is in no Ageing band (or its band adds 0). No adjustment.')));
                        }
                    }
                    const diffPct = (typeof ebayStdPrcDiffPct === 'function') ? ebayStdPrcDiffPct(d) : null;
                    if (meta.diffAdj) {
                        steps.push(ebayRuleStep('ok', '3 · Diff rule',
                            'Diff ' + diffPct.toFixed(1) + '% is above ' + ebayDiffCfgNow().gt_pct + '% → <b>' + (meta.diffAdj > 0 ? '+' : '') + meta.diffAdj + '</b> to Target SNROI'));
                    } else {
                        steps.push(ebayRuleStep('skip', '3 · Diff rule',
                            diffPct === null ? 'Needs both Std Prc and Price. Not applied.'
                                : ('Diff ' + diffPct.toFixed(1) + '% is not above ' + ebayDiffCfgNow().gt_pct + '%. No ' + (ebayDiffCfgNow().points > 0 ? '+' : '') + ebayDiffCfgNow().points)));
                    }
                    steps.push(ebayRuleStep('info', '4 · Target SNROI', 'Final target <b>' + meta.groi + '%</b>'));
                    const lp = (typeof ebayDgLp === 'function') ? ebayDgLp(d) : 0;
                    const ship = (typeof ebayDgShip === 'function') ? ebayDgShip(d) : 0;
                    const margin = (typeof ebayDilTakehomeMargin === 'function') ? ebayDilTakehomeMargin(d) : 0.8;
                    const ads = (typeof ebayDilAdsPct === 'function') ? Number(ebayDilAdsPct()) || 0 : 0;
                    steps.push(ebayRuleStep('ok', '5 · Price from target',
                        '(LP ' + ebayRuleMoney(lp) + ' × (1 + ' + meta.groi + '%) + Ship ' + ebayRuleMoney(ship) + ') ÷ (take-home '
                        + (margin * 100).toFixed(0) + '% − Ads ' + ads.toFixed(1) + '%) = <b>' + ebayRuleMoney(raw) + '</b>'));
                }
            } else if (noRule) {
                const cvrOnly = (typeof window.ebayCvrOnlyRowPrice === 'function') ? Number(window.ebayCvrOnlyRowPrice(d)) || 0 : 0;
                steps.push(ebayRuleStep('skip', 'Sprc Dil and Std prc vs dil (both OFF)',
                    'Both switches are OFF, so no rule prices this SKU. S PRC stays the saved value ' + ebayRuleMoney(saved) + '.'));
                if (typeof window.ebayCvrRuleIsOn === 'function' && window.ebayCvrRuleIsOn()) {
                    steps.push(ebayRuleStep(cvrOnly > 0 ? 'ok' : 'skip', 'CVR Price Rule (ON)',
                        cvrOnly > 0
                            ? 'The CVR Price Rule takes its % off the live Price → S PRC = <b>' + ebayRuleMoney(cvrOnly) + '</b>.'
                            : 'The CVR Price Rule does not change this SKU right now (no % for its case, or it already holds at the live Price).'));
                }
            } else {
                steps.push(ebayRuleStep('info', 'Std prc vs dil (switch ON)',
                    'S PRC = Std Prc ' + ebayRuleMoney(std) + ' × (1 − (Age + Dil + B Disc + 0 Sold + CVR + Review discounts) ÷ 100).'));
                notes.push('Clearance SKUs stay on the discount price.');
            }

            // Caps applied after the rule price (same order as the grid: LMP cap, then Std Prc maximum)
            let afterLmp = raw;
            if (!noRule && (raw > 0 || !dilOn)) {
                const stdLive = dilOn ? 0 : ((typeof ebay3LiveRuleSprice === 'function') ? ebay3LiveRuleSprice(d) : 0);
                const base = dilOn ? raw : (stdLive > 0 ? stdLive : saved);
                const n = dilOn ? '6' : '2';
                if (!(lmp > 0)) {
                    steps.push(ebayRuleStep('skip', n + ' · LMP cap', 'No LMP available, so no LMP cap.'));
                } else if (!(base > 0) || base + 0.0001 < lmp) {
                    steps.push(ebayRuleStep('skip', n + ' · LMP cap',
                        'Price ' + ebayRuleMoney(base) + ' is below LMP ' + ebayRuleMoney(lmp) + '. The price is kept.'));
                } else {
                    const sg = (typeof ebay3SgroiAtPrice === 'function') ? ebay3SgroiAtPrice(d, lmp) : null;
                    if (sg != null && sg < 20) {
                        steps.push(ebayRuleStep('skip', n + ' · LMP cap',
                            'Price is at or above LMP ' + ebayRuleMoney(lmp) + ', but SNROI at LMP is ' + sg.toFixed(1)
                            + '% (below 20%). The cap is <b>not</b> applied.'));
                    } else {
                        const pct = (typeof window.ebayLmpReducePctForRow === 'function') ? window.ebayLmpReducePctForRow(d) : 3;
                        afterLmp = +(dilOn ? lmp * (1 - pct / 100) : lmp).toFixed(2);
                        steps.push(ebayRuleStep('ok', n + ' · LMP cap',
                            'Price is at or above LMP ' + ebayRuleMoney(lmp) + ' and SNROI at LMP is '
                            + (sg != null ? sg.toFixed(1) + '%' : 'n/a') + ' (20% or more) → S PRC = '
                            + (dilOn ? 'LMP − ' + pct + '% (Dil band)' : 'LMP') + ' = <b>' + ebayRuleMoney(afterLmp) + '</b>'));
                    }
                }
                const stdBase = dilOn ? (afterLmp > 0 ? afterLmp : raw) : (stdLive > 0 ? stdLive : saved);
                const sn = dilOn ? '7' : '3';
                if (!(std > 0)) {
                    steps.push(ebayRuleStep('skip', sn + ' · Std Prc maximum', 'Std Prc is blank, so there is no maximum.'));
                } else if (stdBase > std + 0.0001) {
                    steps.push(ebayRuleStep('ok', sn + ' · Std Prc maximum',
                        'Price ' + ebayRuleMoney(stdBase) + ' is above Std Prc ' + ebayRuleMoney(std) + ' → capped at <b>' + ebayRuleMoney(std) + '</b>'));
                } else {
                    steps.push(ebayRuleStep('skip', sn + ' · Std Prc maximum',
                        'Price is within Std Prc ' + ebayRuleMoney(std) + '. Not capped.'));
                }
            }

            // CVR up / down discount (Sprc Dil modal): Disc % of Std Prc comes off after the LMP and Std Prc steps.
            if (!noRule && typeof window.ebayLmpCvrStep === 'function') {
                const cvrStep = window.ebayLmpCvrStep(d, saved);
                if (cvrStep) steps.push(ebayRuleStep(cvrStep.state, cvrStep.title, cvrStep.detail));
            }
            if (lmp > 0 && std > 0 && lmp > std + 0.0001) {
                notes.push('LMP ' + ebayRuleMoney(lmp) + ' is above Std Prc ' + ebayRuleMoney(std) + ': every price is capped at Std Prc. Review the Std price.');
            }
            if (inv <= 0) notes.push('INV is 0, so Sprc Dil does not price this SKU.');
            if (d.has_custom_sprice === false || d.SPRICE_STATUS === 'error') {
                notes.push('Last save / push status: ' + ebayRuleEsc(d.SPRICE_STATUS || 'error') + '.');
            }

            let finalNote = '';
            const serverSaved = (typeof ebay3RawRuleSprice === 'function') ? ebay3RawRuleSprice(d) : 0;
            if (saved > 0 && serverSaved > 0 && Math.abs(serverSaved - saved) > 0.009) {
                finalNote = 'The page shows the live rule price ' + ebayRuleMoney(saved) + '. The saved S PRC is still '
                    + ebayRuleMoney(serverSaved) + '; the server re-saves it from the rules right after a rule change.';
            }
            return {
                title: 'S PRC ' + ebayRuleMoney(saved),
                sub: (d['(Child) sku'] || '') + ' · ' + (dilOn ? 'Sprc Dil rule' : (noRule ? 'Sprc Dil and Std prc vs dil OFF' : 'Std prc vs dil rule')),
                steps: steps, notes: notes, finalNote: finalNote
            };
        }

        /** Where the listing Price stands vs S PRC, yesterday, Std Prc and LMP. */
        function ebayExplainPrice(d) {
            const steps = [];
            const notes = [];
            const price = parseFloat(d['eBay Price']) || 0;
            const saved = (typeof ebay3DisplayedSprice === 'function') ? ebay3DisplayedSprice(d) : (parseFloat(d.SPRICE) || 0);
            const std = parseFloat(d.STANDARD_PRICE) || 0;
            const lmp = (typeof ebayEffectiveLmp === 'function') ? ebayEffectiveLmp(d) : (parseFloat(d.lmp_price) || 0);
            const inv = parseFloat(d.INV) || 0;

            steps.push(ebayRuleStep('info', '1 · Source', 'Price is the <b>live eBay listing price</b>. It changes only when a new price is pushed to eBay.'));
            if (saved > 0) {
                if (Math.abs(saved - price) <= 0.009) {
                    steps.push(ebayRuleStep('ok', '2 · S PRC', 'S PRC ' + ebayRuleMoney(saved) + ' is already live. Price matches S PRC.'));
                } else {
                    const st = d.SPRICE_STATUS ? ' Status: <b>' + ebayRuleEsc(d.SPRICE_STATUS) + '</b>.' : '';
                    steps.push(ebayRuleStep('warn', '2 · S PRC',
                        'S PRC ' + ebayRuleMoney(saved) + ' is not live yet (Price ' + ebayRuleMoney(price) + '). It goes live when S PRC is pushed.' + st));
                }
            } else {
                steps.push(ebayRuleStep('skip', '2 · S PRC', 'No S PRC saved, so there is nothing waiting to be pushed.'));
            }
            const yest = parseFloat(d.price_yesterday);
            if (isFinite(yest) && yest > 0 && price > 0) {
                const ch = ((price - yest) / yest) * 100;
                steps.push(ebayRuleStep(Math.abs(ch) < 0.005 ? 'skip' : 'info', '3 · vs yesterday',
                    ebayRuleMoney(yest) + ' → ' + ebayRuleMoney(price) + ' (' + (ch > 0 ? '+' : '') + ch.toFixed(1) + '%). Dot is '
                    + (price > yest ? 'green (up)' : (price < yest ? 'red (down)' : 'grey (same)')) + '.'));
            } else {
                steps.push(ebayRuleStep('skip', '3 · vs yesterday', 'No earlier price snapshot yet.'));
            }
            const diff = (typeof ebayStdPrcDiffPct === 'function') ? ebayStdPrcDiffPct(d) : null;
            if (diff !== null) {
                steps.push(ebayRuleStep(diff > 20 ? 'warn' : (diff < -5 ? 'warn' : 'ok'), '4 · vs Std Prc',
                    'Std Prc ' + ebayRuleMoney(std) + ' vs Price → Diff <b>' + diff.toFixed(1) + '%</b> ('
                    + (diff > 20 ? 'pink: Price far below Std' : (diff < -5 ? 'red: Price above Std' : 'green: normal')) + ').'));
            } else {
                steps.push(ebayRuleStep('skip', '4 · vs Std Prc', 'Needs both Std Prc and Price.'));
            }
            if (lmp > 0 && price > 0) {
                const over = inv > 0 && price > lmp;
                steps.push(ebayRuleStep(over ? 'warn' : 'ok', '5 · vs LMP',
                    'LMP ' + ebayRuleMoney(lmp) + ' · Price is ' + (price > lmp ? 'above' : (price < lmp ? 'below' : 'equal to')) + ' LMP'
                    + (over ? ' (red triangle).' : '.')));
                if (price < lmp * 0.8) notes.push('Price is below 80% of LMP (purple triangle).');
            } else {
                steps.push(ebayRuleStep('skip', '5 · vs LMP', 'No LMP available.'));
            }
            if (price <= 0) notes.push('Price is $0. The listing price is missing.');
            return {
                title: 'Price ' + ebayRuleMoney(price),
                sub: (d['(Child) sku'] || '') + ' · where this price stands',
                steps: steps, notes: notes, finalNote: ''
            };
        }

        function ebayRuleTipRender(model) {
            const icon = { ok: '✓', skip: '–', info: 'i', warn: '!' };
            let html = '<div class="ebay-rule-tip-head"><div class="ebay-rule-tip-title">' + ebayRuleEsc(model.title)
                + '</div><div class="ebay-rule-tip-sub">' + ebayRuleEsc(model.sub) + '</div></div><div class="ebay-rule-tip-body">';
            model.steps.forEach(function(s) {
                html += '<div class="ebay-rule-step is-' + s.state + '"><span class="ebay-rule-ico">' + icon[s.state]
                    + '</span><div><div class="ebay-rule-step-title">' + ebayRuleEsc(s.title) + '</div><div class="ebay-rule-step-detail">'
                    + s.detail + '</div></div></div>';
            });
            if (model.notes.length) {
                html += '<div class="ebay-rule-notes"><b>Exceptions</b><ul>'
                    + model.notes.map(function(n) { return '<li>' + n + '</li>'; }).join('') + '</ul></div>';
            }
            if (model.finalNote) html += '<div class="ebay-rule-final">' + model.finalNote + '</div>';
            return html + '</div>';
        }

        function ebayRuleTipEnsure() {
            if (ebayRuleTipEl) return ebayRuleTipEl;
            if (!document.getElementById('ebay-rule-tip-css')) {
                const st = document.createElement('style');
                st.id = 'ebay-rule-tip-css';
                st.textContent = [
                    '#ebay-rule-tip{position:fixed;z-index:20000;width:380px;max-width:92vw;max-height:80vh;overflow:auto;background:#fff;border-radius:12px;box-shadow:0 12px 40px rgba(15,23,42,.28);font-size:12px;color:#334155;display:none}',
                    '#ebay-rule-tip .ebay-rule-tip-head{padding:10px 14px;background:linear-gradient(90deg,#6f42c1,#8b5cf6);color:#fff;border-radius:12px 12px 0 0}',
                    '#ebay-rule-tip .ebay-rule-tip-title{font-size:15px;font-weight:700}',
                    '#ebay-rule-tip .ebay-rule-tip-sub{font-size:11px;opacity:.85}',
                    '#ebay-rule-tip .ebay-rule-tip-body{padding:8px 12px 10px}',
                    '#ebay-rule-tip .ebay-rule-step{display:flex;gap:8px;padding:5px 0;border-bottom:1px dashed #e2e8f0}',
                    '#ebay-rule-tip .ebay-rule-ico{flex:0 0 18px;height:18px;border-radius:50%;text-align:center;line-height:18px;font-size:11px;font-weight:700;color:#fff;background:#94a3b8}',
                    '#ebay-rule-tip .is-ok .ebay-rule-ico{background:#16a34a}',
                    '#ebay-rule-tip .is-info .ebay-rule-ico{background:#3b82f6}',
                    '#ebay-rule-tip .is-warn .ebay-rule-ico{background:#f59e0b}',
                    '#ebay-rule-tip .is-skip{opacity:.7}',
                    '#ebay-rule-tip .ebay-rule-step-title{font-weight:700;color:#1e293b}',
                    '#ebay-rule-tip .ebay-rule-step-detail{line-height:1.35}',
                    '#ebay-rule-tip .ebay-rule-notes{margin-top:8px;padding:6px 10px;background:#fff7ed;border-radius:8px;color:#9a3412}',
                    '#ebay-rule-tip .ebay-rule-notes ul{margin:2px 0 0;padding-left:16px}',
                    '#ebay-rule-tip .ebay-rule-final{margin-top:8px;padding:6px 10px;background:#eff6ff;border-radius:8px;color:#1d4ed8}'
                ].join('');
                document.head.appendChild(st);
            }
            ebayRuleTipEl = document.createElement('div');
            ebayRuleTipEl.id = 'ebay-rule-tip';
            document.body.appendChild(ebayRuleTipEl);
            ebayRuleTipEl.addEventListener('mouseenter', function() { clearTimeout(ebayRuleTipHideTimer); });
            ebayRuleTipEl.addEventListener('mouseleave', ebayRuleTipScheduleHide);
            return ebayRuleTipEl;
        }
        function ebayRuleTipScheduleHide() {
            clearTimeout(ebayRuleTipShowTimer);
            clearTimeout(ebayRuleTipHideTimer);
            ebayRuleTipHideTimer = setTimeout(function() {
                if (ebayRuleTipEl) ebayRuleTipEl.style.display = 'none';
            }, 200);
        }
        function ebayRuleTipShow(kind, cell) {
            clearTimeout(ebayRuleTipHideTimer);
            clearTimeout(ebayRuleTipShowTimer);
            ebayRuleTipShowTimer = setTimeout(function() {
                const d = cell.getRow().getData();
                if (!d || d.is_parent_summary) return;
                const sku = String(d['(Child) sku'] || '');
                if (!sku || sku.toUpperCase().indexOf('PARENT') !== -1) return;
                let model;
                try {
                    model = kind === 'sprice' ? ebayExplainSprice(d) : ebayExplainPrice(d);
                } catch (e) { return; }
                const el = ebayRuleTipEnsure();
                el.innerHTML = ebayRuleTipRender(model);
                el.style.display = 'block';
                const r = cell.getElement().getBoundingClientRect();
                const w = el.offsetWidth;
                const h = el.offsetHeight;
                let left = r.right + 8;
                if (left + w > window.innerWidth - 8) left = Math.max(8, r.left - w - 8);
                let top = r.top - 10;
                if (top + h > window.innerHeight - 8) top = Math.max(8, window.innerHeight - h - 8);
                el.style.left = left + 'px';
                el.style.top = Math.max(8, top) + 'px';
            }, 250);
        }
        window.ebayRuleTipShow = ebayRuleTipShow;
        window.ebayRuleTipScheduleHide = ebayRuleTipScheduleHide;

        /** Switch Sprc Dil <-> Std prc vs dil: repaint every S PRC dependent cell from the rule now ON. */
        window.spriceOnRuleSwitched = function() {
            try { if (typeof table !== 'undefined' && table) table.redraw(true); } catch (e) { /* ignore */ }
            try {
                if (typeof window.updateEbay3Summary === 'function') window.updateEbay3Summary();
                else if (typeof window.updateSummary === 'function') window.updateSummary();
            } catch (e) { /* ignore */ }
        };
        /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
        function ebayDiffCfgNow() {
            const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
            return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
        }
        /** Diff % = (Std Prc − eBay Price) / eBay Price × 100; null when either value is missing. */
        function ebayStdPrcDiffPct(rowData) {
            if (!rowData || rowData.is_parent_summary || rowData.is_parent_row || rowData.is_parent) return null;
            const std = parseFloat(rowData.STANDARD_PRICE) || 0;
            const price = parseFloat(rowData['eBay Price']) || 0;
            if (!(std > 0) || !(price > 0)) return null;
            return ((std - price) / price) * 100;
        }
        /** Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. */
        function ebayRenderStdPrcDiff(el, rowData) {
            const pct = ebayStdPrcDiffPct(rowData);
            let html = '';
            let bg = '';
            let color = '';
            if (pct !== null) {
                if (pct > ebayDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
    function ebay3SpriceAmount(rowData) {
        return ebay3DisplayedSprice(rowData) || 0;
    }
    function ebay3ComputeGrossRoi(rowData, priceKey) {
        if (!rowData) return null;
        const price = priceKey === 'SPRICE'
            ? ebay3SpriceAmount(rowData)
            : parseFloat(rowData[priceKey]);
        const lp = parseFloat(rowData.LP_productmaster);
        if (!isFinite(price) || price <= 0 || !isFinite(lp) || lp <= 0) return null;
        const ship = parseFloat(rowData.Ship_productmaster) || 0;
        const marginRaw = parseFloat(rowData.percentage);
        const margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY3_TAKEHOME;
        return ((price * margin - lp - ship) / lp) * 100;
    }

    /** S GPFT uses S PRC (SPRICE). */
    function ebay3ComputeSgpftFromSprice(rowData) {
        if (!rowData) return null;
        const price = ebay3SpriceAmount(rowData);
        if (!isFinite(price) || price <= 0) return null;
        const lp = parseFloat(rowData.LP_productmaster) || 0;
        const ship = parseFloat(rowData.Ship_productmaster) || 0;
        const marginRaw = parseFloat(rowData.percentage);
        const margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY3_TAKEHOME;
        return ((price * margin - ship - lp) / price) * 100;
    }

    /** SNROI = ((S PRC × take-home − Ship − LP) − S PRC × Ads%) / LP × 100. Same shape as eBay 1 / Amazon SNROI. */
    function ebay3ComputeSnroiFromSprice(rowData) {
        if (!rowData) return null;
        const price = ebay3SpriceAmount(rowData);
        const lp = parseFloat(rowData.LP_productmaster);
        if (!isFinite(price) || price <= 0 || !isFinite(lp) || lp <= 0) return null;
        const ship = parseFloat(rowData.Ship_productmaster) || 0;
        const marginRaw = parseFloat(rowData.percentage);
        const margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY3_TAKEHOME;
        const adsFrac = (parseFloat(EBAY3_CHANNEL_ADS_PCT) || 0) / 100;
        return (((price * margin - ship - lp) - price * adsFrac) / lp) * 100;
    }
    /** SNPFT% = S GPFT% − Ads% (channel TACOS). */
    function ebay3ComputeSnpftFromSprice(rowData) {
        const sgpft = ebay3ComputeSgpftFromSprice(rowData);
        if (sgpft === null || !isFinite(sgpft)) return null;
        return sgpft - (parseFloat(EBAY3_CHANNEL_ADS_PCT) || 0);
    }
    window.ebay3ComputeSnpftFromSprice = ebay3ComputeSnpftFromSprice;
    /** True when S PRC has a saved/entered amount (including when it matches Price). */
    function ebay3HasDistinctSprice(rowData) {
        return ebay3SpriceAmount(rowData) > 0;
    }
    const ebay3BadgeDollarMetrics = ['total_pft_amt', 'total_sales_amt', 'avg_price'];
    const ebay3BadgePctMetrics = ['gpft_percent', 'groi_percent', 'cvr_percent'];
    let ebay3ChartInstance = null;
    let ebay3ChartAjax = null;
    let ebay3ChartDays = 30;
    let ebay3ChartMetricKey = '';
    /** 'badge' = channel summary series; 'sku' = per-SKU L30 View / L7 View daily history (own endpoint). */
    let ebay3ChartMode = 'badge';
    let ebay3ChartSku = '';
    const EBAY3_SKU_VIEW_LABELS = { views: 'L30 View', l7_views: 'L7 View', ebay_l30: 'E L30' };
    const EBAY3_NO_DATA_BADGE = 'No daily snapshots yet. Open this page on separate days to build history (auto-saved from summary).';
    const EBAY3_NO_DATA_SKU = 'No historical data for this SKU yet. Data appears after the metrics collection job runs.';

    function ebay3FmtChartVal(v) {
        if (ebay3BadgeDollarMetrics.includes(ebay3ChartMetricKey)) {
            const n = Number(v);
            if (Number.isFinite(n) && Math.abs(n % 1) > 1e-9) {
                return '$' + n.toFixed(2);
            }
            return '$' + Math.round(n).toLocaleString('en-US');
        }
        if (ebay3BadgePctMetrics.includes(ebay3ChartMetricKey)) {
            return Number(v).toFixed(1) + '%';
        }
        return Math.round(Number(v)).toLocaleString('en-US');
    }

    function ebay3OpenChartModal() {
        const modalEl = document.getElementById('ebay3MetricChartModal');
        modalEl.style.zIndex = '1080';
        $(modalEl).off('shown.bs.modal.ebay3z').on('shown.bs.modal.ebay3z', function() {
            const backs = document.querySelectorAll('.modal-backdrop');
            if (backs.length) backs[backs.length - 1].style.zIndex = '1075';
        });
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else {
            $(modalEl).modal('show');
        }
    }

    function ebay3ChartTitle() {
        if (ebay3ChartMode === 'sku') {
            return 'eBay 3 — ' + (EBAY3_SKU_VIEW_LABELS[ebay3ChartMetricKey] || ebay3ChartMetricKey) + ' — ' + ebay3ChartSku + ' (Daily snapshot)';
        }
        return 'eBay 3 — ' + (ebay3BadgeMetricLabels[ebay3ChartMetricKey] || ebay3ChartMetricKey) + ' (Daily snapshot)';
    }

    function showEbay3MetricChart(metricKey) {
        ebay3ChartMode = 'badge';
        ebay3ChartSku = '';
        ebay3ChartMetricKey = metricKey;
        ebay3ChartDays = 30;
        $('#ebay3ChartRangeSelect').val('30');
        $('#ebay3ChartModalTitle').text(ebay3ChartTitle());
        ebay3OpenChartModal();
        loadEbay3MetricChart();
    }

    /** Per-SKU L30 View / L7 View / E L30 daily history (eBay 3 only: /ebay3-metrics-history). */
    function showEbay3SkuViewsChart(sku, metricKey) {
        if (!sku) return;
        ebay3ChartMode = 'sku';
        ebay3ChartSku = sku;
        ebay3ChartMetricKey = (metricKey === 'l7_views' || metricKey === 'ebay_l30') ? metricKey : 'views';
        ebay3ChartDays = 30;
        $('#ebay3ChartRangeSelect').val('30');
        $('#ebay3ChartModalTitle').text(ebay3ChartTitle());
        ebay3OpenChartModal();
        loadEbay3MetricChart();
    }

    function loadEbay3MetricChart() {
        if (ebay3ChartAjax) {
            ebay3ChartAjax.abort();
        }
        $('#ebay3ChartNoData').hide();
        $('#ebay3ChartContainer').hide();
        $('#ebay3ChartLoading').show();
        $('#ebay3ChartNoDataMsg').text(ebay3ChartMode === 'sku' ? EBAY3_NO_DATA_SKU : EBAY3_NO_DATA_BADGE);

        if (ebay3ChartMode === 'sku') {
            const field = ebay3ChartMetricKey === 'l7_views'
                ? 'l7_views'
                : (ebay3ChartMetricKey === 'ebay_l30' ? 'ebay_l30' : 'views');
            ebay3ChartAjax = $.ajax({
                url: '/ebay3-metrics-history',
                method: 'GET',
                data: { sku: ebay3ChartSku, days: ebay3ChartDays },
                success: function(resp) {
                    ebay3ChartAjax = null;
                    $('#ebay3ChartLoading').hide();
                    const rows = (resp && resp.success && Array.isArray(resp.data)) ? resp.data : [];
                    const series = rows.filter(function(d) {
                        return d && d.date && d[field] != null && d[field] !== '' && isFinite(Number(d[field]));
                    }).map(function(d) {
                        return { date: d.date_formatted || d.date, value: Number(d[field]) };
                    });
                    if (series.length) {
                        $('#ebay3ChartContainer').css({ display: 'flex', flexDirection: 'row', alignItems: 'stretch' }).show();
                        renderEbay3MetricChart(series);
                    } else {
                        $('#ebay3ChartNoData').show();
                    }
                },
                error: function(xhr, status) {
                    ebay3ChartAjax = null;
                    if (status === 'abort') return;
                    $('#ebay3ChartLoading').hide();
                    $('#ebay3ChartNoData').show();
                }
            });
            return;
        }

        ebay3ChartAjax = $.ajax({
            url: '/ebay3-badge-chart-data',
            method: 'GET',
            data: { metric: ebay3ChartMetricKey, days: ebay3ChartDays },
            success: function(resp) {
                ebay3ChartAjax = null;
                $('#ebay3ChartLoading').hide();
                if (resp.success && resp.data && resp.data.length > 0) {
                    $('#ebay3ChartContainer').css({ display: 'flex', flexDirection: 'row', alignItems: 'stretch' }).show();
                    renderEbay3MetricChart(resp.data);
                } else {
                    $('#ebay3ChartNoData').show();
                }
            },
            error: function(xhr, status) {
                ebay3ChartAjax = null;
                if (status === 'abort') {
                    return;
                }
                $('#ebay3ChartLoading').hide();
                $('#ebay3ChartNoData').show();
            }
        });
    }

    function renderEbay3MetricChart(data) {
        if (typeof Chart === 'undefined') {
            if (typeof loadChartJs === 'function') {
                loadChartJs().then(function() { renderEbay3MetricChart(data); });
            }
            return;
        }
        const ctx = document.getElementById('ebay3MetricChart').getContext('2d');
        if (ebay3ChartInstance) {
            ebay3ChartInstance.destroy();
        }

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

        document.getElementById('ebay3ChartHighest').textContent = ebay3FmtChartVal(dataMax);
        document.getElementById('ebay3ChartMedian').textContent = ebay3FmtChartVal(median);
        document.getElementById('ebay3ChartLowest').textContent = ebay3FmtChartVal(dataMin);

        const dotColors = values.map(function(v, i) {
            if (i === 0) return '#6c757d';
            return v < values[i - 1] ? '#dc3545' : (v > values[i - 1] ? '#28a745' : '#6c757d');
        });
        const labelColors = values.map(function(v) {
            return v === 0 ? '#198754' : v > 0 ? '#dc3545' : '#6c757d';
        });

        const medianLinePlugin = {
            id: 'ebay3MedianLine',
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
            id: 'ebay3ValueLabels',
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
                    const txt = ebay3FmtChartVal(dataset.data[i]);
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

        ebay3ChartInstance = new Chart(ctx, {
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
                        titleFont: { size: 10 },
                        bodyFont: { size: 10 },
                        padding: 6,
                        callbacks: {
                            label: function(context) {
                                const idx = context.dataIndex;
                                const parts = ['Value: ' + ebay3FmtChartVal(context.raw)];
                                if (idx > 0) {
                                    const diff = context.raw - values[idx - 1];
                                    parts.push('vs prior: ' + (diff < 0 ? '▼' : diff > 0 ? '▲' : '▬') + ' ' + ebay3FmtChartVal(Math.abs(diff)));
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
                        ticks: { font: { size: 9 }, callback: function(v) { return ebay3FmtChartVal(v); } }
                    },
                    x: { ticks: { maxRotation: 45, minRotation: 45, autoSkip: true, maxTicksLimit: 30, font: { size: 8 } } }
                }
            }
        });
    }

    let ebay3BadgeHoverTimer = null;
    $(document).on('click', '.ebay3-badge-chart', function(e) {
        e.stopPropagation();
        const m = $(this).data('metric');
        if (m) {
            showEbay3MetricChart(m);
        }
    });
    // L30 View / L7 View arrow: per-SKU daily history (eBay 3 own endpoint).
    $(document).on('click', '.ebay3-views-chart', function(e) {
        e.preventDefault();
        e.stopPropagation();
        showEbay3SkuViewsChart($(this).attr('data-sku'), $(this).attr('data-metric') || 'views');
    });
    $(document).on('mouseenter', '.ebay3-hover-chart', function() {
        const metric = $(this).data('metric');
        if (!metric) return;
        ebay3BadgeHoverTimer = setTimeout(function() {
            showEbay3MetricChart(metric);
        }, 500);
    });
    $(document).on('mouseleave', '.ebay3-hover-chart', function() {
        if (ebay3BadgeHoverTimer) {
            clearTimeout(ebay3BadgeHoverTimer);
            ebay3BadgeHoverTimer = null;
        }
    });
    $(document).on('mousedown', '.ebay3-hover-chart', function() {
        if (ebay3BadgeHoverTimer) {
            clearTimeout(ebay3BadgeHoverTimer);
            ebay3BadgeHoverTimer = null;
        }
    });

    // Toast notification function
    function showToast(message, type = 'info') {
        const toastContainer = document.querySelector('.toast-container');
        if (!toastContainer) return;
        
        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-white bg-${type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info'} border-0`;
        toast.setAttribute('role', 'alert');
        toast.setAttribute('aria-live', 'assertive');
        toast.setAttribute('aria-atomic', 'true');
        toast.innerHTML = `
            <div class="d-flex">
                <div class="toast-body">${message}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        `;
        toastContainer.appendChild(toast);
        if (typeof bootstrap !== 'undefined' && bootstrap.Toast) {
            const bsToast = new bootstrap.Toast(toast);
            bsToast.show();
            toast.addEventListener('hidden.bs.toast', () => toast.remove());
        } else {
            toast.classList.add('show');
            toast.style.position = 'fixed';
            toast.style.top = '1rem';
            toast.style.right = '1rem';
            toast.style.zIndex = '10800';
            setTimeout(function() { toast.remove(); }, 5000);
        }
    }

    function escAttr(s) {
        if (s == null) return '';
        return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    /** Std Prc vs Amz price (fallback eBay Price): reduce / increase → red / green. Hold (match) = no yellow dot. */
    function ebayStdPrcChangeDotMeta(stdPrc, comparePrice) {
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

    function ebayStdPrcChangeDotHtml(stdPrc, comparePrice, sku) {
        const meta = ebayStdPrcChangeDotMeta(stdPrc, comparePrice);
        if (!meta) return '';
        const tip = meta.title + ' — Std Prc (shared with Amazon)';
        return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
            'background:' + meta.color + ';flex-shrink:0;" title="' + escAttr(tip) + '"></span>';
    }

    /** Apply STANDARD_PRICE to a SKU row + all Sku Link LMP siblings in the grid */
    function applyEbayStandardPriceToLinkedRows(sku, std, appliedSkus) {
        if (typeof table === 'undefined' || !table) return null;
        const target = String(sku || '').trim().toUpperCase();
        const appliedSet = new Set(
            (Array.isArray(appliedSkus) ? appliedSkus : [])
                .map(function(s) { return String(s || '').trim().toUpperCase(); })
                .filter(Boolean)
        );
        if (target) appliedSet.add(target);

        let primaryRow = null;
        const seen = new Set();
        function walk(r) {
            if (!r || seen.has(r)) return;
            seen.add(r);
            const d = (typeof r.getData === 'function') ? r.getData() : null;
            if (d && !d.is_parent_summary && !d.is_parent_row) {
                const rowSku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim();
                if (rowSku && rowSku.toUpperCase().indexOf('PARENT') === -1) {
                    const rowKey = rowSku.toUpperCase();
                    const linked = Array.isArray(d.linked_lmp_skus) ? d.linked_lmp_skus : [];
                    const inGroup = appliedSet.has(rowKey)
                        || linked.some(function(s) { return String(s || '').trim().toUpperCase() === target; })
                        || (target && rowKey === target);
                    if (inGroup) {
                        r.update({ STANDARD_PRICE: std });
                        if (typeof applyChannelSpriceFromStdChange === 'function') {
                            applyChannelSpriceFromStdChange(r, { persist: true, skip_push: false });
                        }
                        if (rowKey === target) primaryRow = r;
                    }
                }
            }
            if (typeof r.getTreeChildren === 'function') {
                (r.getTreeChildren() || []).forEach(walk);
            }
        }
        (table.getRows('all') || table.getRows() || []).forEach(walk);
        return primaryRow;
    }

    // Shared LMP modal SP box (lmp-modal-sp.js) → keep grid Std Prc in sync
    document.addEventListener('lmp-modal-sp-saved', function(e) {
        const detail = (e && e.detail) || {};
        const sku = detail.sku;
        const saved = parseFloat(detail.standard_price);
        if (!sku || !isFinite(saved) || saved <= 0) return;
        applyEbayStandardPriceToLinkedRows(sku, saved, detail.applied_skus);
    });

    const VARIATION_GREEN_KEY = 'ebay3_variation_green_skus';

    function loadVariationGreenSkus() {
        try {
            const raw = localStorage.getItem(VARIATION_GREEN_KEY);
            const arr = raw ? JSON.parse(raw) : [];
            return new Set(Array.isArray(arr) ? arr : []);
        } catch (e) {
            return new Set();
        }
    }

    function persistVariationGreenSkus() {
        try {
            localStorage.setItem(VARIATION_GREEN_KEY, JSON.stringify([...variationGreenSkus]));
        } catch (e) {}
    }

    let variationGreenSkus = loadVariationGreenSkus();
    

        /** Table row for a child SKU, walking the dataTree (table.getRows() alone only returns the PARENT rows). */
        function ebay3FindRowBySku(sku) {
            const want = String(sku || '').trim().toUpperCase();
            if (!want || typeof table === 'undefined' || !table) return null;
            let found = null;
            function walk(r) {
                if (found || !r || typeof r.getData !== 'function') return;
                const d = r.getData() || {};
                if (String(d['(Child) sku'] || '').trim().toUpperCase() === want) { found = r; return; }
                if (typeof r.getTreeChildren === 'function') (r.getTreeChildren() || []).forEach(walk);
            }
            try { (table.getRows() || []).forEach(walk); } catch (e) { /* table not ready */ }
            if (!found) {
                try { (table.getRows('all') || []).forEach(walk); } catch (e) { /* ignore */ }
            }
            return found;
        }

        // Retry function for saving SPRICE
        // exact = true (Target SNROI% / SGROI%): save the typed-target price to the cent, no LMP / Std cap.
        function saveSpriceWithRetry(sku, sprice, row, retryCount = 0, skipClear, exact) {
            if (row && Number(sprice) > 0 && !exact) {
                sprice = (typeof chPromoFinalSpriceToSave === 'function')
                    ? chPromoFinalSpriceToSave(row.getData(), sprice)
                    : (typeof ebay3CapSpriceToLmp === 'function'
                        ? ebay3CapSpriceToLmp(row.getData(), sprice)
                        : (window.SpriceLmpCap ? SpriceLmpCap.prepare(row.getData(), sprice) : sprice));
            }
            if (!skipClear && retryCount === 0 && Number(sprice) > 0) {
                if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                else if (row) row.update({ SPRICE: 0, has_custom_sprice: false, SGPFT: 0, SGROI: 0 });
                return new Promise((resolve, reject) => {
                    $.ajax({
                        url: '/ebay3/save-sprice',
                        method: 'POST',
                        data: { sku: sku, sprice: 0, skip_push: 1, _token: '{{ csrf_token() }}' }
                    }).always(function() {
                        saveSpriceWithRetry(sku, sprice, row, 0, true, exact).then(resolve).catch(reject);
                    });
                });
            }
            return new Promise((resolve, reject) => {
                if (row) {
                    row.update({ SPRICE_STATUS: 'processing' });
                }
                
                $.ajax({
                    url: '/ebay3/save-sprice',
                    method: 'POST',
                    data: {
                        sku: sku,
                        sprice: sprice,
                        skip_push: 1,
                        // Typed / bulk-set on this page: still pushed by the server catch-up when every rule is OFF.
                        manual: 1,
                        _token: '{{ csrf_token() }}'
                    },
                    success: function(response) {
                        let targetRow = row;
                        if (table && table.getRows) {
                            targetRow = ebay3FindRowBySku(sku) || row;
                        }
                        const numSprice = (typeof sprice === 'number' && !isNaN(sprice)) ? sprice : parseFloat(sprice);
                        if (targetRow) {
                            if (numSprice === 0) {
                                targetRow.update({
                                    sprice_manual: false,
                                    SPRICE: null,
                                    SPRICE_SERVER: 0,
                                    SPFT: null,
                                    SROI: null,
                                    SGROI: null,
                                    SGPFT: null,
                                    SPRICE_STATUS: 'saved',
                                    has_custom_sprice: false
                                });
                            } else {
                                // The SKU has a price again: drop it from the "cleared" set (that set blanks the S PRC cell),
                                // and pin the hand-saved price so the rule price does not repaint over it.
                                try {
                                    if (window.amzSpriceClearedSkus) window.amzSpriceClearedSkus.delete(String(sku || '').trim().toUpperCase());
                                } catch (e) { /* ignore */ }
                                targetRow.update({
                                    sprice_manual: true,
                                    SPRICE: numSprice,
                                    SPRICE_SERVER: numSprice,
                                    SPFT: response.data?.spft || response.spft_percent,
                                    SROI: response.data?.sroi || response.sroi_percent,
                                    SGROI: response.data?.sgroi ?? response.sgroi_percent ?? null,
                                    SGPFT: response.data?.sgpft || response.sgpft_percent,
                                    SPRICE_STATUS: 'saved',
                                    has_custom_sprice: true
                                });
                            }
                            targetRow.reformat();
                        }
                        if (numSprice > 0 && typeof enqueueChannelPushSpriceAfterSave === 'function') {
                            enqueueChannelPushSpriceAfterSave(sku, numSprice, targetRow);
                        }
                        resolve(response);
                    },
                    error: function(xhr) {
                        const errorMsg = xhr.responseJSON?.error || xhr.responseText || 'Failed to save SPRICE';
                        console.error(`Attempt ${retryCount + 1} for SKU ${sku} failed:`, errorMsg);
                        
                        if (retryCount < 1) {
                            console.log(`Retrying SKU ${sku} in 2 seconds...`);
                            setTimeout(() => {
                                saveSpriceWithRetry(sku, sprice, row, retryCount + 1, true, exact)
                                    .then(resolve)
                                    .catch(reject);
                            }, 2000);
                        } else {
                            console.error(`Max retries reached for SKU ${sku}`);
                            if (row) {
                                row.update({ SPRICE_STATUS: 'error' });
                            }
                            reject({ error: true, xhr: xhr });
                        }
                    }
                });
            });
        }


    // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only, never a push.
    // The table is a dataTree (child SKUs sit under PARENT rows), so the rule sees it through a flat facade.
    function ebay3RuleFlatRows(subset) {
        const out = [];
        function walk(r) {
            if (!r || typeof r.getData !== 'function') return;
            out.push(r);
            if (typeof r.getTreeChildren === 'function') (r.getTreeChildren() || []).forEach(walk);
        }
        try { (table.getRows(subset) || []).forEach(walk); } catch (e) { /* table not ready */ }
        return out;
    }
    const ebay3RuleTable = {
        getData: function(subset) {
            return ebay3RuleFlatRows(subset === 'active' ? 'active' : 'all').map(function(r) { return r.getData(); });
        },
        getRows: function() { return ebay3RuleFlatRows('all'); }
    };
    const chRuleAdapter = {
        table: () => (typeof table !== 'undefined' && table) ? ebay3RuleTable : null,
        sku: d => d && d['(Child) sku'],
        // Same test as ebay3IsAlertParentRow, which lives inside $(document).ready and is out of reach here.
        isParent: d => !d || !!(d.is_parent_summary || d.is_parent_row || d.is_parent) || String(d['(Child) sku'] || '').toUpperCase().includes('PARENT'),
        inv: d => parseFloat(d && d.INV) || 0,
        price: d => parseFloat(d && d['eBay Price']) || 0,
        l30: d => (typeof chPromoOvL30 === 'function') ? chPromoOvL30(d) : (parseFloat(d && d['L30']) || 0),
        cvr: d => parseFloat(d && d.SCVR) || 0,
        npft: d => (parseFloat(d && d['GPFT%']) || 0) - (parseFloat(EBAY3_CHANNEL_ADS_PCT) || 0),
        nroi: d => { const v = ebay3ComputeNroiAtPrice(d); return (v === null || !isFinite(v)) ? 0 : v; },
        sold: d => parseFloat(d && d['eBay L30']) || 0,
        trend: d => {
            const c30 = parseFloat(d && d.SCVR) || 0, c60 = parseFloat(d && d.CVR_60) || 0, tol = 0.1;
            return c30 > c60 + tol ? 'up' : (c30 < c60 - tol ? 'down' : 'equal');
        },
        save: (sku, price, row) => {
            let sprice = price;
            if (row && Number(sprice) > 0) {
                sprice = (typeof chPromoFinalSpriceToSave === 'function')
                    ? chPromoFinalSpriceToSave(row.getData(), sprice)
                    : (typeof ebay3CapSpriceToLmp === 'function'
                        ? ebay3CapSpriceToLmp(row.getData(), sprice)
                        : (window.SpriceLmpCap ? SpriceLmpCap.prepare(row.getData(), sprice) : sprice));
            }
            if (!(Number(sprice) > 0)) return Promise.reject(new Error('A positive S PRC is required'));
            const attempt = function(n) {
                return new Promise(function(resolve, reject) {
                    if (row) row.update({ SPRICE_STATUS: 'processing' });
                    $.ajax({
                        url: '/ebay3/save-sprice',
                        method: 'POST',
                        data: { sku: sku, sprice: sprice, skip_push: 1, manual: 1, _token: '{{ csrf_token() }}' },
                        success: function(response) {
                            resolve(Object.assign({}, response || {}, { _chRulePrice: sprice }));
                        },
                        error: function(xhr) {
                            if (n < 1) {
                                setTimeout(function() { attempt(n + 1).then(resolve, reject); }, 2000);
                            } else {
                                if (row) row.update({ SPRICE_STATUS: 'error' });
                                reject({ error: true, xhr: xhr });
                            }
                        }
                    });
                });
            };
            return attempt(0);
        },
        applySaved: (row, sku, price, response) => {
            response = response || {};
            const numSprice = Number(response._chRulePrice || price);
            const targetRow = ebay3FindRowBySku(sku) || row;
            if (!targetRow) return;
            try {
                if (window.amzSpriceClearedSkus) window.amzSpriceClearedSkus.delete(String(sku || '').trim().toUpperCase());
            } catch (e) { /* ignore */ }
            targetRow.update({
                sprice_manual: true,
                SPRICE: numSprice,
                SPRICE_SERVER: numSprice,
                SPFT: response.data?.spft || response.spft_percent,
                SROI: response.data?.sroi || response.sroi_percent,
                SGROI: response.data?.sgroi ?? response.sgroi_percent ?? null,
                SGPFT: response.data?.sgpft || response.sgpft_percent,
                SPRICE_STATUS: 'saved',
                has_custom_sprice: true
            });
            try { targetRow.reformat(); } catch (e) { /* row filtered out during save */ }
        },
        // showToast(message, type): this page has no 'warning' colour, so a warning is shown as an error (red).
        toast: (type, message) => showToast(message, type === 'warning' ? 'error' : type)
    };
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'ebay3', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'ebay3', 'amzRuleMode' => 'inc'])

    // Update selected count display
    function updateSelectedCount() {
        window.AnalyticsPricePush?.setSelection(selectedSkus);
        const count = selectedSkus.size;
        $('#selected-skus-count').text(`${count} SKU${count !== 1 ? 's' : ''} selected`);
        $('#discount-input-container').toggle(
            count > 0 || decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive
        );
    }

    // Update select all checkbox state
    function updateSelectAllCheckbox() {
        if (!table) return;
        
        const filteredData = table.getData('active').filter(row => !(row.Parent && row.Parent.startsWith('PARENT')));
        
        if (filteredData.length === 0) {
            $('#select-all-checkbox').prop('checked', false);
            return;
        }
        
        const filteredSkus = new Set(filteredData.map(row => row['(Child) sku']).filter(sku => sku));
        
        const allFilteredSelected = filteredSkus.size > 0 && 
            Array.from(filteredSkus).every(sku => selectedSkus.has(sku));
        
        $('#select-all-checkbox').prop('checked', allFilteredSelected);
    }

    $(document).ready(function() {
        const lmpModalEl = document.getElementById('lmpModal');
        if (lmpModalEl) {
            lmpModalEl.addEventListener('hidden.bs.modal', cleanupLmpModalBackdrop);
        }

        // ---- Edit Links (Buyer / Seller) ----
        let ebay3EditLinksRow = null;
        window.openEbay3EditLinksModal = function(row) {
            ebay3EditLinksRow = row;
            const d = row.getData();
            $('#ebay3EditLinksSku').text(d['(Child) sku'] || '');
            $('#ebay3SellerLinkInput').val(d.seller_link || '');
            $('#ebay3BuyerLinkInput').val(d.buyer_link || '');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('ebay3EditLinksModal')).show();
        };

        $('#ebay3SaveLinksBtn').on('click', function() {
            if (!ebay3EditLinksRow) return;
            const sku = ebay3EditLinksRow.getData()['(Child) sku'];
            const sellerLink = $('#ebay3SellerLinkInput').val().trim();
            const buyerLink = $('#ebay3BuyerLinkInput').val().trim();
            const $btn = $(this);
            $btn.prop('disabled', true).text('Saving...');
            $.ajax({
                url: '/ebay3/save-links',
                method: 'POST',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    sku: sku,
                    seller_link: sellerLink,
                    buyer_link: buyerLink
                },
                success: function(res) {
                    if (res && res.success) {
                        ebay3EditLinksRow.update({
                            seller_link: res.seller_link || '',
                            buyer_link: res.buyer_link || ''
                        }).then(function() {
                            ebay3EditLinksRow.reformat();
                        }).catch(function() {
                            ebay3EditLinksRow.reformat();
                        });
                        showToast('Links saved successfully', 'success');
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('ebay3EditLinksModal')).hide();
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

        $('#ebay3ChartRangeSelect').on('change', function() {
            const days = parseInt($(this).val(), 10);
            if (days === ebay3ChartDays) return;
            ebay3ChartDays = days;
            $('#ebay3ChartModalTitle').text(ebay3ChartTitle());
            loadEbay3MetricChart();
        });

        // Discount type dropdown change handler
        $('#discount-type-select').on('change', function() {
            if (samePriceModeActive) {
                return;
            }
            const discountType = $(this).val();
            const $input = $('#discount-percentage-input');
            if (discountType === 'percentage') {
                $input.attr('placeholder', 'Enter percentage');
                $input.attr('max', '100');
            } else {
                $input.attr('placeholder', 'Enter value');
                $input.removeAttr('max');
            }
        });

        function syncEbay3DiscountBarForMode() {
            const $inp = $('#discount-percentage-input');
            if (samePriceModeActive) {
                $('#ebay3-discount-type-block').addClass('d-none');
                $('#discount-input-label').text('eBay price:');
                $inp.attr('placeholder', 'Each row — click Apply');
                $inp.prop('disabled', true);
                $inp.removeAttr('max');
                $inp.val('');
            } else if (targetSnroiModeActive || targetSgroiModeActive) {
                $('#ebay3-discount-type-block').addClass('d-none');
                $('#discount-input-label').text('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):');
                $inp.attr('placeholder', 'e.g. 25 (can be negative)');
                $inp.prop('disabled', false);
                $inp.removeAttr('max');
            } else {
                $('#ebay3-discount-type-block').removeClass('d-none');
                $('#discount-input-label').text('Value:');
                $inp.prop('disabled', false);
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

        function syncEbay3PriceModeUi() {
            if (!table || !table.getColumn) {
                return;
            }
            const $btn = $('#ebay3-price-mode-btn');
            const selectColumn = table.getColumn('_select');
            syncEbay3DiscountBarForMode();
            if (selectColumn) selectColumn.show();
            ebayPrcModeBtnUi($btn);
            if (decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) {
                updateSelectedCount();
                return;
            }
            $('#discount-input-container').hide();
            updateSelectedCount();
            updateSelectAllCheckbox();
        }

        // Prc Mode dropdown (same as /amazon-tabulator-view): pick Decrease / Increase / Same Price / Target SNROI% / Target SGROI% / Cancel
        function ebayPrcModeBtnUi($btn) {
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
        // Apply button / Enter key in the Prc Mode bar (Decrease, Increase, Same Price, Target SNROI%, Target SGROI%)
        $(document).on('click', '#apply-discount-btn', function(e) {
            e.preventDefault();
            applyDiscount();
        });
        $(document).on('keypress', '#discount-percentage-input', function(e) {
            if (e.which === 13) {
                e.preventDefault();
                applyDiscount();
            }
        });
        $(document).on('click', '#ebay3-price-pct-dropdown a[data-mode]', function(e) {
            e.preventDefault();
            const mode = $(this).data('mode');
            decreaseModeActive = (mode === 'decrease');
            increaseModeActive = (mode === 'increase');
            samePriceModeActive = (mode === 'same');
            targetSnroiModeActive = (mode === 'target_snroi');
            targetSgroiModeActive = (mode === 'target_sgroi');
            $('#discount-percentage-input').val('');
            syncEbay3PriceModeUi();
        });


        function roundToRetailPrice(price) {
            if (price < 20.99) {
                return +price.toFixed(2);
            }
            const roundedDollar = Math.ceil(price);
            return +(roundedDollar - 0.01).toFixed(2);
        }
        function roundToRetailPrice49(price) {
            if (price < 20.99) {
                return +price.toFixed(2);
            }
            const roundedDollar = Math.ceil(price);
            return +(roundedDollar - 0.51).toFixed(2);
        }

        // Clear SPRICE for the ticked SKUs (same as Amazon's Clear SPRICE button)
        $(document).on('click', '#clear-sprice-btn', function() {
            clearSpriceForSelected();
        });

        function clearSpriceForSelected() {
            if (!table || selectedSkus.size === 0) {
                showToast('Please select SKUs first (pick a Prc Mode to show the checkboxes)', 'error');
                return;
            }
            if (!confirm('Are you sure you want to clear SPRICE for ' + selectedSkus.size + ' selected SKU(s)?')) {
                return;
            }

            // The S PRC cell repaints the live rule price when nothing is stored, so remember the cleared SKUs:
            // they stay blank until the page reloads or the ON rule is switched.
            const clearedSet = window.amzSpriceClearedSkus || (window.amzSpriceClearedSkus = new Set());
            const updates = [];

            table.getRows('all').forEach(function(row) {
                const rowData = row.getData() || {};
                if (rowData.is_parent_summary || rowData.is_parent_row || rowData.is_parent) return;
                const sku = rowData['(Child) sku'];
                if (!sku || String(sku).toUpperCase().indexOf('PARENT') !== -1 || !selectedSkus.has(sku)) return;
                const key = String(sku).trim().toUpperCase();
                clearedSet.add(key);
                // Also the full-data copy the page re-reads when it redraws.
                (typeof allTableData !== 'undefined' && allTableData ? allTableData : []).some(function(r) {
                    if (String((r && r['(Child) sku']) || '').trim().toUpperCase() !== key) return false;
                    r.SPRICE = null; r.SPRICE_SERVER = 0; r.has_custom_sprice = false; r.SPRICE_STATUS = null;
                    return true;
                });
                if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                row.update({
                    SPRICE: null,
                    SPRICE_SERVER: 0,
                    SPFT: null,
                    'Spft%': null,
                    SROI: null,
                    SGROI: null,
                    SGPFT: null,
                    SPRICE_STATUS: null,
                    has_custom_sprice: false
                });
                try { row.reformat(); } catch (e) { /* ignore */ }
                updates.push({ sku: sku, sprice: 0 });
            });

            if (updates.length === 0) {
                showToast('No SPRICE values to clear for selected SKUs', 'warning');
                return;
            }

            // Existing S PRC save route in batch form ({ updates: [{ sku, sprice }] }), sprice 0 = cleared (server sets SPRICE_CLEARED). No push.
            $.ajax({
                url: '/ebay3/save-sprice',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { updates: updates, _token: '{{ csrf_token() }}' },
                success: function(res) {
                    const n = (res && res.saved != null) ? res.saved : updates.length;
                    const skipped = (res && res.skipped) ? res.skipped : 0;
                    showToast('SPRICE cleared for ' + n + ' SKU(s)' + (skipped > 0 ? (', ' + skipped + ' failed') : ''), skipped > 0 ? 'error' : 'success');
                },
                error: function(xhr) {
                    console.error('Failed to clear SPRICE:', xhr);
                    showToast('Failed to clear SPRICE data', 'error');
                }
            });
        }

        // Apply discount to selected SKUs (Price %: Decrease / Increase / Same Price — aligned with Open Box)
        function applyDiscount() {
            if (!decreaseModeActive && !increaseModeActive && !samePriceModeActive && !targetSnroiModeActive && !targetSgroiModeActive) {
                showToast('Turn on Price % (Decrease, Increase, Same Price, Target SNROI% or Target SGROI%)', 'error');
                return;
            }
            if (selectedSkus.size === 0) {
                showToast('Please select at least one SKU', 'error');
                return;
            }

            const rawInput = $('#discount-percentage-input').val();
            const inputValue = parseFloat(String(rawInput || '').replace(',', '.'));
            const discountType = $('#discount-type-select').val();
            const targetModeOn = targetSnroiModeActive || targetSgroiModeActive;
            const targetLabel = targetSnroiModeActive ? 'SNROI%' : 'SGROI%';

            if (targetModeOn) {
                if (rawInput === '' || rawInput == null || isNaN(inputValue)) {
                    showToast('Please enter a valid target %', 'error');
                    return;
                }
            } else if (!samePriceModeActive) {
                if (rawInput === '' || rawInput == null) {
                    showToast('Please enter a value (% or $)', 'error');
                    return;
                }
                if (isNaN(inputValue) || inputValue < 0) {
                    showToast('Please enter a valid positive number', 'error');
                    return;
                }
                if (discountType === 'percentage' && inputValue > 100) {
                    showToast('Percentage cannot exceed 100', 'error');
                    return;
                }
            }

            const allData = table.getData('all');
            let updatedCount = 0;
            let errorCount = 0;
            const totalSkus = selectedSkus.size;
            const appliedAsSamePrice = samePriceModeActive;
            const appliedAsTarget = targetModeOn;

            allData.forEach(row => {
                const isParent = row.Parent && row.Parent.startsWith('PARENT');
                if (isParent) return;

                const sku = row['(Child) sku'];
                if (!selectedSkus.has(sku)) return;

                const originalPrice = parseFloat(row['eBay Price']) || 0;
                if (!targetModeOn && originalPrice <= 0) return;

                let newPriceNum;
                if (targetModeOn) {
                    // Solve S PRC so SNROI% / SGROI% hits the target (exact cents).
                    newPriceNum = ebay3PriceForTargetRoi(row, inputValue, targetSnroiModeActive ? 'snroi' : 'sgroi');
                    if (!(newPriceNum > 0)) {
                        errorCount++;
                        if (updatedCount + errorCount === totalSkus) {
                            showToast(`Target ${targetLabel} set for ${updatedCount} SKU(s), ${errorCount} failed (missing LP or not solvable)`, 'error');
                        }
                        return;
                    }
                } else if (samePriceModeActive) {
                    let newSPrice = roundToRetailPrice(originalPrice);
                    if (newSPrice.toFixed(2) === originalPrice.toFixed(2)) {
                        newSPrice = roundToRetailPrice49(newSPrice);
                    }
                    newPriceNum = parseFloat(newSPrice.toFixed(2));
                } else {
                    let newSPrice;
                    if (discountType === 'percentage') {
                        const decimal = inputValue / 100;
                        if (increaseModeActive) {
                            newSPrice = originalPrice * (1 + decimal);
                        } else {
                            newSPrice = originalPrice * (1 - decimal);
                        }
                    } else {
                        if (increaseModeActive) {
                            newSPrice = originalPrice + inputValue;
                        } else {
                            newSPrice = Math.max(0.01, originalPrice - inputValue);
                        }
                    }
                    newSPrice = Math.max(0.01, newSPrice);
                    newSPrice = roundToRetailPrice(newSPrice);
                    if (newSPrice.toFixed(2) === originalPrice.toFixed(2)) {
                        newSPrice = roundToRetailPrice49(newSPrice);
                    }
                    newPriceNum = parseFloat(newSPrice.toFixed(2));
                }

                const originalSPrice = parseFloat(row['SPRICE']) || 0;
                const tableRow = ebay3FindRowBySku(sku);

                if (tableRow) {
                    tableRow.update({ SPRICE: newPriceNum, SPRICE_STATUS: 'processing' });
                }

                saveSpriceWithRetry(sku, newPriceNum, tableRow, 0, false, appliedAsTarget)
                    .then(() => {
                        updatedCount++;
                        if (updatedCount + errorCount === totalSkus) {
                            if (errorCount === 0) {
                                showToast(
                                    appliedAsTarget
                                        ? `S PRC set for Target ${targetLabel} ${inputValue}% on ${updatedCount} SKU(s)`
                                        : appliedAsSamePrice
                                        ? `SPRICE set to eBay price for ${updatedCount} SKU(s)`
                                        : `Discount applied to ${updatedCount} SKU(s)`,
                                    'success'
                                );
                            } else {
                                showToast(
                                    (appliedAsSamePrice || appliedAsTarget)
                                        ? `Updated ${updatedCount} SKU(s), ${errorCount} failed`
                                        : `Discount applied to ${updatedCount} SKU(s), ${errorCount} failed`,
                                    'error'
                                );
                            }
                        }
                    })
                    .catch(() => {
                        errorCount++;
                        if (tableRow) {
                            tableRow.update({ SPRICE: originalSPrice });
                        }
                        if (updatedCount + errorCount === totalSkus) {
                            showToast(
                                (appliedAsSamePrice || appliedAsTarget)
                                    ? `Updated ${updatedCount} SKU(s), ${errorCount} failed`
                                    : `Discount applied to ${updatedCount} SKU(s), ${errorCount} failed`,
                                'error'
                            );
                        }
                    });
            });
        }

        // ==================== Play/Pause parent navigation (like pricing-master-cvr) ====================
        /** CVR 30 for a parent tree row: SCVR from API, else eBay L30 / views. */
        function parentRowCvr30(parentRow) {
            if (!parentRow) return 0;
            const scvr = parseFloat(parentRow['SCVR']);
            if (!isNaN(scvr)) return scvr;
            const views = parseFloat(parentRow.views || 0);
            const l30 = parseFloat(parentRow['eBay L30'] || 0);
            return views > 0 ? (l30 / views) * 100 : 0;
        }

        function getPlayModeParentList() {
            if (isPlayNavigationActive && playModeParentList && playModeParentList.length) {
                return playModeParentList;
            }
            return allTableData;
        }

        /** True when row is marked NR in NR/REQ column (excluded from Play). */
        function ebay3RowNrReqIsNr(row) {
            return !!(row && String(row.nr_req || '').trim() === 'NR');
        }

        function ebay3EbayStockQty(row) {
            return parseFloat(row['eBay Stock'] || row['E Stock'] || 0) || 0;
        }

        function ebay3GetSummaryTreeRoots() {
            return allTableData || [];
        }

        // Full catalog child SKUs (tree flatten). Used when the table is not ready.
        function ebay3GetBackendSkuRows() {
            const skuRows = [];
            function walk(node) {
                if (!node) return;
                const sku = String((node['(Child) sku']) || '').toUpperCase();
                if (sku && !sku.includes('PARENT')) {
                    skuRows.push(node);
                }
                if (node._children && Array.isArray(node._children) && node._children.length) {
                    node._children.forEach(walk);
                }
            }
            (ebay3GetSummaryTreeRoots() || []).forEach(walk);
            return skuRows;
        }

        /**
         * Every loaded child SKU, one row per SKU, walked the same way as the S PRC push scan:
         * live table rows (with tree children) first, then the loaded dataset. Badge count = push queue.
         */
        function ebay3GetAllSkuRowsForBadge() {
            const out = [];
            const seen = new Set();
            function add(d) {
                if (!d || ebay3IsAlertParentRow(d)) return;
                const key = String(d['(Child) sku'] || d.SKU || d.sku || '').trim().toUpperCase();
                if (!key || key.includes('PARENT') || seen.has(key)) return;
                seen.add(key);
                out.push(d);
            }
            function walkRow(row) {
                if (!row || typeof row.getData !== 'function') return;
                add(row.getData());
                if (typeof row.getTreeChildren === 'function') (row.getTreeChildren() || []).forEach(walkRow);
            }
            function walkData(node) {
                if (!node) return;
                add(node);
                if (Array.isArray(node._children)) node._children.forEach(walkData);
            }
            try {
                if (typeof table !== 'undefined' && table && typeof table.getRows === 'function') {
                    (table.getRows() || []).forEach(walkRow);
                }
            } catch (e) { /* table not ready */ }
            (Array.isArray(window.allTableData) && window.allTableData.length ? window.allTableData : (allTableData || []))
                .forEach(walkData);
            return out;
        }

        // Child SKUs currently shown in the table (active filters / search).
        function ebay3GetVisibleSkuRows() {
            const skuRows = [];
            const seen = new Set();
            function add(d) {
                if (!d || ebay3IsAlertParentRow(d)) return;
                const sku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim().toUpperCase();
                if (!sku || sku.includes('PARENT') || seen.has(sku)) return;
                seen.add(sku);
                skuRows.push(d);
            }
            if (typeof table === 'undefined' || !table) {
                return ebay3GetBackendSkuRows();
            }
            function walk(row) {
                if (!row || typeof row.getData !== 'function') return;
                add(row.getData() || {});
                if (typeof row.getTreeChildren === 'function') {
                    (row.getTreeChildren() || []).forEach(walk);
                }
            }
            let rows = [];
            try { rows = table.getRows('active') || []; } catch (e) { rows = []; }
            if (!rows.length) {
                try { rows = table.getRows() || []; } catch (e) { rows = []; }
            }
            rows.forEach(walk);
            return skuRows;
        }

        function ebay3IsAlertParentRow(data) {
            if (!data) return true;
            if (data.is_parent_summary || data.is_parent_row || data.is_parent) return true;
            return String(data['(Child) sku'] || '').toUpperCase().includes('PARENT');
        }
        function ebay3RowSpriceForAlert(data) {
            if (ebay3IsAlertParentRow(data)) return 0;
            if (typeof ebay3DisplayedSprice === 'function') {
                const shown = ebay3DisplayedSprice(data);
                if (shown > 0) return shown;
            }
            if (typeof chPromoSavedOrLiveSprice === 'function') {
                return chPromoSavedOrLiveSprice(data) || 0;
            }
            return parseFloat(data && (data.SPRICE != null ? data.SPRICE : data.sprice)) || 0;
        }
        function ebay3IsEndedListing(data) {
            if (!data || ebay3IsAlertParentRow(data)) return false;
            if (typeof chPromoIsEndedListing === 'function') return chPromoIsEndedListing(data);
            if (data.listing_ended === true || data.listing_ended === 1 || data.listing_ended === '1') return true;
            const raw = String(data.listing_status || '').trim().toUpperCase();
            return raw === 'ENDED' || raw === 'INACTIVE' || raw === 'UNSOLD'
                || raw === 'COMPLETED' || raw === 'SOLD';
        }
        function ebay3HasBlueTriangle(data) {
            if (ebay3IsAlertParentRow(data)) return false;
            if (!(ebay3Qty(data && data.INV) > 0)) return false;
            if (ebay3IsEndedListing(data)) return false;
            // Live rule price (same as the S PRC cell), so a rule change moves the badge at once like Amazon.
            // The server saves the same price right after the change, and the blue push sends the saved one.
            let sprice = Number(ebay3DisplayedSprice(data)) || 0;
            if (!(sprice > 0)) {
                sprice = (data.SPRICE_SERVER !== undefined)
                    ? (Number(data.SPRICE_SERVER) || 0)
                    : ebay3RowSpriceForAlert(data);
            }
            const price = parseFloat(data['eBay Price']) || 0;
            return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
        }
        window.ebay3HasBlueTriangle = ebay3HasBlueTriangle;
        window.ebay3DisplayedSprice = ebay3DisplayedSprice;
        window.ebayDisplayedSpriceBase = ebay3DisplayedSpriceBase;
        window.ebayCvrOnlyRowPrice = function(d) { return (typeof window.ebayCvrOnlyPrice === 'function') ? window.ebayCvrOnlyPrice(d, ebay3CapSpriceToLmp) : 0; };
        function syncEbay3TriangleBadgeState() {
            $('#ebay3-blue-triangle-badge').css({
                outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: blueTriangleFilterActive ? '2px' : ''
            });
            $('#ebay3-lmp-missing-badge').css({
                outline: lmpMissingFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: lmpMissingFilterActive ? '2px' : ''
            });
            $('#ebay3-purple-triangle-badge').css({
                outline: priceLt80LmpFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: priceLt80LmpFilterActive ? '2px' : ''
            });
            $('#ebay3-ended-listing-badge').css({
                outline: endedListingFilterActive ? '3px solid #0d6efd' : '',
                outlineOffset: endedListingFilterActive ? '2px' : ''
            });
        }
        function ebay3TriangleParentKeys(pred) {
            const keys = {};
            (ebay3GetVisibleSkuRows() || []).forEach(function(d) {
                if (!pred(d)) return;
                const p = String(d.Parent || '').replace(/^PARENT\s+/i, '').trim().toUpperCase();
                if (p) keys[p] = true;
            });
            return keys;
        }
        function ebay3TriangleFilterMatch(data, pred, parentKeys) {
            if (ebay3IsAlertParentRow(data)) {
                const key = String(data.Parent || String(data['(Child) sku'] || '').replace(/^PARENT\s+/i, ''))
                    .replace(/^PARENT\s+/i, '').trim().toUpperCase();
                return !!(key && parentKeys && parentKeys[key]);
            }
            return pred(data);
        }

        /** Rows to show in Play: INV>0, not NR/REQ=NR; parent row only if INV>0 and not NR. */
        function ebay3BuildPlayDisplayData(parentRow) {
            if (!parentRow) return [];
            var rawChildren = (parentRow._children && Array.isArray(parentRow._children)) ? parentRow._children : [];
            var invKids = [];
            if (typeof ebay3Qty === 'function') {
                invKids = rawChildren.filter(function(c) {
                    if (ebay3RowNrReqIsNr(c)) return false;
                    return ebay3Qty(c.INV) > 0;
                });
            } else {
                invKids = rawChildren.filter(function(c) {
                    if (ebay3RowNrReqIsNr(c)) return false;
                    return (parseFloat(c.INV || 0) || 0) > 0;
                });
            }
            var parentInvOk = typeof ebay3Qty === 'function'
                ? ebay3Qty(parentRow.INV) > 0
                : (parseFloat(parentRow.INV || 0) || 0) > 0;
            var parentOkForPlay = parentInvOk && !ebay3RowNrReqIsNr(parentRow);
            return parentOkForPlay ? invKids.concat([parentRow]) : invKids.slice();
        }

        function showCurrentParentPlayView() {
            var parentList = getPlayModeParentList();
            if (!parentList || parentList.length === 0) return;
            if (currentPlayParentIndex < 0) {
                currentPlayParentIndex = 0;
            }

            while (currentPlayParentIndex < parentList.length) {
                var displayData = ebay3BuildPlayDisplayData(parentList[currentPlayParentIndex]);
                if (displayData.length > 0) {
                    table.clearFilter(true);
                    table.setData(displayData).then(function() {
                        updateCalcValues();
                        updateSummary();
                        updatePlayButtonStates();
                    });
                    return;
                }
                currentPlayParentIndex++;
            }

            if (isPlayNavigationActive) {
                showToast('No parent left with inventory — exiting Play', 'warning');
                stopPlayNavigation();
            }
        }

        function startPlayNavigation() {
            if (!allTableData || allTableData.length === 0) {
                showToast('No parent data to navigate', 'warning');
                return;
            }
            playModeParentList = [...allTableData].sort(function(a, b) {
                const da = parentRowCvr30(a);
                const db = parentRowCvr30(b);
                if (da !== db) return da - db;
                const sa = String(a['(Child) sku'] || a['Parent'] || '');
                const sb = String(b['(Child) sku'] || b['Parent'] || '');
                return sa.localeCompare(sb);
            });
            isPlayNavigationActive = true;
            currentPlayParentIndex = 0;
            showCurrentParentPlayView();
            $('#play-auto').hide();
            $('#play-pause').show();
            updatePlayButtonStates();
        }

        function stopPlayNavigation() {
            isPlayNavigationActive = false;
            currentPlayParentIndex = 0;
            playModeParentList = null;
            $('#play-pause').hide();
            $('#play-auto').show();
            $('#play-backward, #play-forward').prop('disabled', true);
            table.setData(allTableData);
            applyFilters();
        }

        function updatePlayButtonStates() {
            const plist = getPlayModeParentList();
            const len = plist && plist.length ? plist.length : 0;
            $('#play-backward').prop('disabled', !isPlayNavigationActive || currentPlayParentIndex <= 0);
            $('#play-forward').prop('disabled', !isPlayNavigationActive || currentPlayParentIndex >= len - 1);
            $('#play-auto').attr('title', isPlayNavigationActive ? 'Show all' : 'Play — parents low → high by CVR 30 (SCVR)');
            $('#play-pause').attr('title', 'Pause - show all');
        }

        function playNextParent() {
            const plist = getPlayModeParentList();
            if (!isPlayNavigationActive || !plist || !plist.length) return;
            if (currentPlayParentIndex >= plist.length - 1) return;
            currentPlayParentIndex++;
            showCurrentParentPlayView();
        }

        function playPreviousParent() {
            var parentList = getPlayModeParentList();
            if (!isPlayNavigationActive || !parentList || !parentList.length) return;
            if (currentPlayParentIndex <= 0) return;
            currentPlayParentIndex--;
            while (currentPlayParentIndex >= 0) {
                var displayData = ebay3BuildPlayDisplayData(parentList[currentPlayParentIndex]);
                if (displayData.length > 0) {
                    table.clearFilter(true);
                    table.setData(displayData).then(function() {
                        updateCalcValues();
                        updateSummary();
                        updatePlayButtonStates();
                    });
                    return;
                }
                currentPlayParentIndex--;
            }
            currentPlayParentIndex = 0;
            showCurrentParentPlayView();
        }

        $('#play-auto').on('click', startPlayNavigation);
        $('#play-pause').on('click', stopPlayNavigation);
        $('#play-forward').on('click', playNextParent);
        $('#play-backward').on('click', playPreviousParent);

        // Sold dropdown (Sold / Sold > 0 / 0 Sold): drives the same filter as the 0 Sold / > 0 Sold badges
        (function() {
            function soldDdSync() { $('#sold-filter').val((zeroSoldFilterActive ? 'zero' : (moreSoldFilterActive ? 'sold' : 'all'))); }
            $('#sold-filter').on('change', function() {
                const v = $(this).val();
                zeroSoldFilterActive = (v === 'zero'); moreSoldFilterActive = (v === 'sold');
                applyFilters();
                soldDdSync();
            });
            // Badge clicks (and other badges that reset the sold flags) re-sync the dropdown
            document.addEventListener('click', function(ev) {
                if (ev.target && ev.target.closest && ev.target.closest('.badge')) setTimeout(soldDdSync, 0);
            }, true);
            soldDdSync();
        })();

        // Badge filter click handlers (same pattern as Ebay 2)
        $('.sold-filter-badge[data-filter="zero"]').on('click', function() {
            zeroSoldFilterActive = !zeroSoldFilterActive;
            moreSoldFilterActive = false;
            applyFilters();
            updateBadgeStyles();
        });

        $('.sold-filter-badge[data-filter="sold"]').on('click', function() {
            moreSoldFilterActive = !moreSoldFilterActive;
            zeroSoldFilterActive = false;
            applyFilters();
            updateBadgeStyles();
        });

        $('#ebay3-blue-triangle-badge').on('click', function() {
            blueTriangleFilterActive = !blueTriangleFilterActive;
            if (blueTriangleFilterActive) {
                lmpMissingFilterActive = false;
                priceLt80LmpFilterActive = false;
                endedListingFilterActive = false;
            }
            applyFilters();
            syncEbay3TriangleBadgeState();
        });
        $('#ebay3-lmp-missing-badge').on('click', function() {
            lmpMissingFilterActive = !lmpMissingFilterActive;
            if (lmpMissingFilterActive) {
                blueTriangleFilterActive = false;
                priceLt80LmpFilterActive = false;
                endedListingFilterActive = false;
            }
            applyFilters();
            syncEbay3TriangleBadgeState();
        });
        $('#ebay3-purple-triangle-badge').on('click', function() {
            priceLt80LmpFilterActive = !priceLt80LmpFilterActive;
            if (priceLt80LmpFilterActive) {
                blueTriangleFilterActive = false;
                lmpMissingFilterActive = false;
                endedListingFilterActive = false;
            }
            applyFilters();
            syncEbay3TriangleBadgeState();
        });
        $('#ebay3-ended-listing-badge').on('click', function() {
            endedListingFilterActive = !endedListingFilterActive;
            if (endedListingFilterActive) {
                blueTriangleFilterActive = false;
                lmpMissingFilterActive = false;
                priceLt80LmpFilterActive = false;
            }
            applyFilters();
            syncEbay3TriangleBadgeState();
        });

        function updateBadgeStyles() {
            if (zeroSoldFilterActive) {
                $('.sold-filter-badge[data-filter="zero"]').css('opacity', '1').css('box-shadow', '0 0 10px rgba(220, 53, 69, 0.8)');
            } else {
                $('.sold-filter-badge[data-filter="zero"]').css('opacity', '0.8').css('box-shadow', 'none');
            }

            if (moreSoldFilterActive) {
                $('.sold-filter-badge[data-filter="sold"]').css('opacity', '1').css('box-shadow', '0 0 10px rgba(14, 165, 233, 0.75)');
            } else {
                $('.sold-filter-badge[data-filter="sold"]').css('opacity', '0.8').css('box-shadow', 'none');
            }
        }

        // Store all unfiltered data for summary calculations
        let allTableData = [];
        // Play/Pause parent navigation (like pricing-master-cvr)
        let isPlayNavigationActive = false;
        let currentPlayParentIndex = 0;
        /** While play is active: top-level parents sorted by CVR 30 (SCVR) ascending. */
        let playModeParentList = null;

        let ebayMpImagePreviewHideTimer = null;
        let ebayMpImagePreviewEl = null;
        function ebayMpRemoveImagePreview() {
            if (ebayMpImagePreviewHideTimer) {
                clearTimeout(ebayMpImagePreviewHideTimer);
                ebayMpImagePreviewHideTimer = null;
            }
            document.querySelectorAll('#image-hover-preview').forEach(function(el) { el.remove(); });
            ebayMpImagePreviewEl = null;
        }
        function ebayMpCancelImagePreviewHide() {
            if (ebayMpImagePreviewHideTimer) {
                clearTimeout(ebayMpImagePreviewHideTimer);
                ebayMpImagePreviewHideTimer = null;
            }
        }
        function ebayMpScheduleImagePreviewHide() {
            ebayMpCancelImagePreviewHide();
            ebayMpImagePreviewHideTimer = setTimeout(ebayMpRemoveImagePreview, 220);
        }
        function ebayMpEnsureImagePreviewListeners(wrap) {
            if (wrap.dataset.ebayMpPreviewListeners === '1') return;
            wrap.dataset.ebayMpPreviewListeners = '1';
            wrap.addEventListener('mouseenter', ebayMpCancelImagePreviewHide);
            wrap.addEventListener('mouseleave', ebayMpScheduleImagePreviewHide);
        }
        function ebayMpClampPreviewPosition(wrap, clientX, clientY) {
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
        function ebayMpShowImagePreview(clientX, clientY, fullUrl) {
            if (!fullUrl) return;
            ebayMpCancelImagePreviewHide();
            const existing = ebayMpImagePreviewEl;
            if (existing && document.body.contains(existing)) {
                const prevImg = existing.querySelector('img');
                if (prevImg && prevImg.getAttribute('src') === fullUrl) {
                    ebayMpClampPreviewPosition(existing, clientX, clientY);
                    return;
                }
            }
            document.querySelectorAll('#image-hover-preview').forEach(function(el) { el.remove(); });
            ebayMpImagePreviewEl = null;
            const wrap = document.createElement('div');
            wrap.id = 'image-hover-preview';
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
            ebayMpEnsureImagePreviewListeners(wrap);
            document.body.appendChild(wrap);
            ebayMpImagePreviewEl = wrap;
            ebayMpClampPreviewPosition(wrap, clientX, clientY);
        }
        
        function ebay3HasCampaignAdsRow(data) {
            if (!data) return false;
            if (data.ca_has_ad_row == 1 || data.ca_has_ad_row === true || data.ca_has_ad_row === '1') return true;
            if (data.ca_suggested_bid != null && data.ca_suggested_bid !== '') return true;
            if (data.ca_bid_percentage != null && data.ca_bid_percentage !== '') return true;
            return false;
        }
        // Initialize Tabulator
        table = new Tabulator("#ebay3-table", {
            ajaxURL: "/ebay3-data-json",
            ajaxResponse: function(url, params, response) {
                let rows = response;
                if (response && !Array.isArray(response) && response.data !== undefined) {
                    rows = response.data;
                } else {
                    rows = Array.isArray(response) ? response : [];
                }
                if (typeof window.chPromoCaptureServerSprice === 'function') window.chPromoCaptureServerSprice(rows || []);
                allTableData = rows || [];
                if (window.LmpIgnore) LmpIgnore.applyDataset(allTableData);
                window.allTableData = allTableData;
                console.log('API Response - Total rows:', allTableData.length);

                // Tree: eBay L30 is on child SKUs under _children — sum whole tree, not just roots
                let totalL30 = 0;
                let parentRowCount = 0;
                function walkTreeL30Log(node) {
                    if (!node) return;
                    const skuU = String(node['(Child) sku'] || '').toUpperCase();
                    if (skuU.includes('PARENT')) {
                        parentRowCount++;
                    } else {
                        totalL30 += parseFloat(node['eBay L30'] || 0) || 0;
                    }
                    if (node._children && Array.isArray(node._children) && node._children.length) {
                        node._children.forEach(walkTreeL30Log);
                    }
                }
                (allTableData || []).forEach(walkTreeL30Log);
                console.log('Total eBay3 L30 (all SKU rows in tree):', totalL30, '· PARENT group rows in tree:', parentRowCount);

                return rows;
            },
            ajaxSorting: false,
            layout: "fitDataStretch",
            rowHeight: 36,
            height: "100%",
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [25, 50, 100, 200, 500, 1000, true], // true = All (same as eBay 1)
            paginationCounter: function() {
                if (typeof ebay3UpdatePaginationCounter === 'function') ebay3UpdatePaginationCounter();
                return '';
            },
            columnCalcs: "both",
            dataTree: true,
            dataTreeStartExpanded: false,
            dataTreeChildField: "_children",
            dataTreeFilter: true,
            dataTreeChildColumnCalcs: true,
            langs: {
                "default": {
                    "pagination": {
                        "page_size": "SKU Count",
                        "first": "First",
                        "first_title": "First Page",
                        "last": "Last",
                        "last_title": "Last Page",
                        "prev": "Prev",
                        "prev_title": "Prev Page",
                        "next": "Next",
                        "next_title": "Next Page"
                    }
                }
            },
            initialSort: [{
                column: "Parent",
                dir: "asc"
            }],
            rowFormatter: function(row) {
                const sku = row.getData()['(Child) sku'] || '';
                if (sku.toUpperCase().includes('PARENT')) {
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
                    visible: false, 
                },
                {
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
                        const sku = rowData['(Child) sku'];
                        const isSelected = selectedSkus.has(sku);
                        return `<input type="checkbox" class="sku-select-checkbox" data-sku="${sku}" ${isSelected ? 'checked' : ''} style="cursor: pointer;">`;
                    }
                },
                {
                    title: "Image",
                    field: "image_path",
                    frozen: true,
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value) {
                            const u = String(value).replace(/"/g, '&quot;');
                            return '<img src="' + u + '" data-full="' + u + '" class="hover-thumb" alt="Product" style="width: 50px; height: 50px; object-fit: cover; cursor: zoom-in;">';
                        }
                        return '';
                    },
                    cellMouseOver: function(e, cell) {
                        const img = cell.getElement().querySelector('.hover-thumb');
                        if (!img) return;
                        ebayMpShowImagePreview(e.clientX, e.clientY, img.getAttribute('data-full'));
                    },
                    cellMouseMove: function(e, cell) {
                        const preview = ebayMpImagePreviewEl;
                        if (!preview || !document.body.contains(preview)) return;
                        const img = cell.getElement().querySelector('.hover-thumb');
                        const fullUrl = img ? img.getAttribute('data-full') : '';
                        const big = preview.querySelector('img');
                        if (!fullUrl || !big || big.getAttribute('src') !== fullUrl) return;
                        ebayMpClampPreviewPosition(preview, e.clientX, e.clientY);
                    },
                    cellMouseOut: function(e, cell) {
                        const related = e.relatedTarget;
                        if (related && typeof related.closest === 'function' && related.closest('#image-hover-preview')) {
                            ebayMpCancelImagePreviewHide();
                            return;
                        }
                        ebayMpScheduleImagePreviewHide();
                    },
                    headerSort: false,
                    width: 80,
                    visible: false
                },
                {
                    title: "Sku",
                    field: "(Child) sku",
                    sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                    headerFilter: "input",
                    headerFilterPlaceholder: "Search SKU...",
                    cssClass: "text-primary fw-bold",
                    tooltip: true,
                    frozen: true,
                    width: 250,
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sku = cell.getValue();
                        const isParent = sku && sku.toUpperCase().startsWith('PARENT');
                        
                        if (isParent) {
                            return `<span style="font-weight: 700;">${sku}</span>`;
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
                    field: "buyer_link",
                    hozAlign: "center",
                    width: 55,
                    frozen: true,
                    headerSort: false,
                    headerTooltip: "eBay Buyer / Seller links (same source as pricing-master-cvr)",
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
                        openEbay3EditLinksModal(cell.getRow());
                    }
                },
                {
                    title: "INV",
                    field: "INV",
                    hozAlign: "center",
                    width: 50,
                    sorter: "number",
                    bottomCalc: "sum",
                    bottomCalcFormatter: function(cell) {
                        const value = cell.getValue();
                        return value ? value.toLocaleString() : '0';
                    }
                },
                {
                    title: "OV L30",
                    field: "L30",
                    hozAlign: "center",
                    width: 50,
                    sorter: "number",
                    bottomCalc: "sum",
                    bottomCalcFormatter: function(cell) {
                        const value = cell.getValue();
                        return value ? value.toLocaleString() : '0';
                    }
                },
                {
                    title: "Dil",
                    field: "E Dil%",
                    hozAlign: "center",
                    // Sort by the Dil the cell shows (OV L30 ÷ INV × 100), not the raw server "E Dil%" field (different scale / source).
                    sorter: function(a, b, aRow, bRow) {
                        const dilOf = function(r) {
                            const d = (r && typeof r.getData === 'function') ? (r.getData() || {}) : {};
                            const v = (typeof chPromoDil === 'function')
                                ? Number(chPromoDil(d))
                                : ((parseFloat(d.INV) || 0) > 0 ? ((parseFloat(d['L30']) || 0) / (parseFloat(d.INV) || 0)) * 100 : 0);
                            return isFinite(v) ? v : 0;
                        };
                        return dilOf(aRow) - dilOf(bRow);
                    },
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
                    width: 50
                },
                {
                    title: "CVR 60",
                    field: "CVR_60",
                    visible: false,
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const val = parseFloat(cell.getValue()) || 0;
                        let color = val <= 4 ? '#a00211' : (val > 4 && val <= 7 ? '#ffc107' : (val > 7 && val <= 13 ? '#28a745' : '#e83e8c'));
                        return `<span style="color: ${color}; font-weight: 600;">${val.toFixed(1)}%</span>`;
                    },
                    width: 60
                },
                {
                    title: "CVR 30",
                    field: "SCVR",
                    hozAlign: "center",
                    sorter: function(a, b, aRow, bRow) {
                        const aData = aRow.getData();
                        const bData = bRow.getData();
                        const aVal = parseFloat(aData.SCVR) || 0;
                        const bVal = parseFloat(bData.SCVR) || 0;
                        return aVal - bVal;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const val = parseFloat(cell.getValue()) || 0;
                        const cvr60 = parseFloat(rowData.CVR_60) || 0;
                        const tol = 0.1;
                        let arrowHtml = '';
                        let dotColor = '#008000'; // green by default
                        const isParent = rowData.Parent && String(rowData.Parent).toUpperCase().startsWith('PARENT');
                        if (!isParent) {
                            let arrowColor = '#6c757d';
                            let arrowIcon = 'fa-minus';
                            if (val > cvr60 + tol) {
                                // CVR 30 > CVR 60 (improving)
                                arrowColor = '#28a745';
                                arrowIcon = 'fa-arrow-up';
                                dotColor = '#28a745'; // green
                            } else if (val < cvr60 - tol) {
                                // CVR 60 > CVR 30 (declining)
                                arrowColor = '#a00211';
                                arrowIcon = 'fa-arrow-down';
                                dotColor = '#a00211'; // red
                            } else {
                                // CVR 30 equals CVR 60 (within tolerance)
                                dotColor = '#ffc107'; // yellow
                            }
                            arrowHtml = ` <span title="CVR 30 vs CVR 60: ${cvr60.toFixed(1)}%" style="vertical-align: middle;"><i class="fas ${arrowIcon}" style="color: ${arrowColor}; font-size: 12px;"></i></span>`;
                        }
                        const color = val <= 4 ? '#a00211' : (val > 4 && val <= 7 ? '#ffc107' : (val > 7 && val <= 13 ? '#28a745' : '#e83e8c'));
                        const dotIndicator = !isParent ? ` <span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: ${dotColor}; vertical-align: middle;"></span>` : '';
                        return `<span style="color: ${color}; font-weight: 600;">${val.toFixed(1)}%</span>${arrowHtml}${dotIndicator}`;
                    },
                    width: 65
                },
                {
                    title: "LT O CVR",
                    field: "LT_O_CVR",
                    hozAlign: "center",
                    minWidth: 72,
                    headerTooltip: "Overall CVR over the last 60 days: (eBay L30 + eBay L31–60 units) ÷ (L30 views + views of the prior 30 days) × 100. Prior views come from the daily snapshot saved 30 days ago. Blank when that snapshot is missing. A PARENT row adds up the SKUs that have a snapshot.",
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        let lto = (row.LT_O_CVR === null || row.LT_O_CVR === undefined || row.LT_O_CVR === '') ? NaN : parseFloat(row.LT_O_CVR);
                        // CVR Price Rule: a SKU with no lifetime CVR starts from LT O CVR = 0% (a PARENT row stays blank).
                        if (!isFinite(lto) && !ebay3IsAlertParentRow(row) && !row.is_parent_summary && typeof EBAY_CVR_V2 !== 'undefined' && EBAY_CVR_V2) lto = 0;
                        if (!isFinite(lto)) return '<span class="text-muted">—</span>';
                        let tip = 'LT O CVR (last 60 days, ads + organic)';
                        if (!ebay3IsAlertParentRow(row)) {
                            const units = (parseFloat(row['eBay L30']) || 0) + (parseFloat(row['eBay L60']) || 0);
                            const views = (parseFloat(row.views) || 0) + (parseFloat(row.views_prior) || 0);
                            tip = units + ' orders ÷ ' + views + ' views (L30 + prior 30 days)';
                        }
                        return '<span title="' + String(tip).replace(/"/g, '&quot;') + '">' + lto.toFixed(1) + '%</span>';
                    },
                    sorter: function(a, b) {
                        const x = (a === null || a === undefined || a === '') ? NaN : parseFloat(a);
                        const y = (b === null || b === undefined || b === '') ? NaN : parseFloat(b);
                        return (isFinite(x) ? x : -1) - (isFinite(y) ? y : -1);
                    },
                },
                {
                    title: "CVR Δ",
                    field: "CVR_VS_LTO",
                    hozAlign: "center",
                    width: 66,
                    headerTooltip: "CVR 30 vs LT O CVR using the targets set in CVR Price Rule (default 20%): within the targets shows --, above the Up target the up arrow, below the Down target the down arrow. A CVR L30 between 7% and 13% never shows an up / down arrow. A pink up arrow is added when CVR L30 is above the pink target set in the CVR Price Rule modal (default 12.99%).",
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const t = (typeof ebayCvrRuleTrendValue === 'function') ? ebayCvrRuleTrendValue(row, null) : null;
                        if (t === null) return '<span class="text-muted">—</span>';
                        // CVR L30 above the pink target (CVR Price Rule modal, default 12.99%): an extra pink up arrow next to the normal arrow.
                        let pinkUp = '';
                        if (typeof EBAY_CVR_V2 !== 'undefined' && EBAY_CVR_V2) {
                            const cvr30 = parseFloat(row.SCVR) || 0;
                            const pinkAbove = (typeof ebayCvrRulePinkAbove === 'function') ? ebayCvrRulePinkAbove() : 12.99;
                            if (cvr30 > pinkAbove) pinkUp = '<span title="CVR L30 ' + cvr30.toFixed(1) + '% is above ' + pinkAbove + '%"><i class="fas fa-arrow-up" style="color:#e83e8c;font-size:12px;"></i></span>';
                        }
                        const ltoRaw = parseFloat(row.LT_O_CVR);
                        const lto = isFinite(ltoRaw) ? ltoRaw : 0; // no lifetime CVR starts from 0%
                        const tip = 'CVR ' + (parseFloat(row.SCVR) || 0).toFixed(1) + '% vs LT O CVR ' + lto.toFixed(1) + '%';
                        const pcts = ebayCvrRuleBandPcts(null);
                        let main;
                        if (t > 0) main = '<span title="' + tip + ' · more than ' + pcts.up + '% above"><i class="fas fa-arrow-up" style="color:#28a745;font-size:12px;"></i></span>';
                        else if (t < 0) main = '<span title="' + tip + ' · more than ' + pcts.down + '% below"><i class="fas fa-arrow-down" style="color:#a00211;font-size:12px;"></i></span>';
                        else main = '<span title="' + tip + ' · within the CVR targets">--</span>';
                        return pinkUp ? (main + ' ' + pinkUp) : main;
                    },
                    sorter: function(a, b, aRow, bRow) {
                        const x = ebayCvrRuleTrendValue(aRow.getData(), null);
                        const y = ebayCvrRuleTrendValue(bRow.getData(), null);
                        return (x === null ? -2 : x) - (y === null ? -2 : y);
                    },
                },
                {
                    title: "E Stock",
                    field: "eBay Stock",
                    visible: false,
                    hozAlign: "center",
                    width: 60,
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        if (value === 0) {
                            return '<span style="color: #dc3545; font-weight: 600;">0</span>';
                        }
                        return `<span style="font-weight: 600;">${value}</span>`;
                    }
                },
                {
                    title: "EL60 Sold",
                    field: "eBay L60",
                    hozAlign: "center",
                    width: 60,
                    sorter: "number",
                    headerTooltip: "eBay units sold in the last 60 days.",
                    formatter: function(cell) {
                        return Math.round(parseFloat(cell.getValue()) || 0);
                    }
                },
                {
                    title: "E L30",
                    field: "eBay L30",
                    hozAlign: "center",
                    width: 88,
                    sorter: "number",
                    headerTooltip: "eBay units sold in the last 30 days. Arrow compares E L30 vs E L60: green up = E L30 is higher, red down = E L30 is lower, grey = equal. Click the dot for daily E L30 history.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        const l30 = Math.round(parseFloat(cell.getValue()) || 0);
                        const l60 = Math.round(parseFloat(rowData['eBay L60']) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (l30 > l60) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (l30 < l60) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l60 > 0 ? Math.round(((l30 - l60) / l60) * 100) : (l30 > 0 ? 100 : 0);
                        const tip = 'E L30 ' + l30 + ' vs E L60 ' + l60 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">' + l30 +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i>' +
                            ebay3El30HistoryDotHtml(rowData) + '</span>';
                    }
                },
                {
                    title: "EL7 Sold",
                    field: "eBay L7",
                    hozAlign: "center",
                    width: 60,
                    sorter: "number",
                    headerTooltip: "eBay units sold in the last 7 days.",
                    formatter: function(cell) {
                        return Math.round(parseFloat(cell.getValue()) || 0);
                    }
                },
                {
                    title: "PEL30",
                    field: "p_el7",
                    hozAlign: "center",
                    width: 72,
                    sorter: "number",
                    headerTooltip: "Projected eBay units sold (30-day pace) = EL7 Sold \u00f7 7 \u00d7 30. Arrow compares PEL30 vs E L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                    mutator: function(value, data) {
                        return ((parseFloat(data['eBay L7']) || 0) / 7) * 30;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        const p = Math.round(parseFloat(cell.getValue()) || 0);
                        const l30 = Math.round(parseFloat(rowData['eBay L30']) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                        const tip = 'PEL30 ' + p + ' vs E L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + p +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'column', 'ebayZeroSoldChannel' => 'ebay3'])
                {
                    title: "View",
                    field: "views",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "L30 views. Click the value or arrow for daily history. Arrow: L7 pace vs L30 pace (green up = accelerating, red down = slowing).",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        let color = '';
                        
                        if (value >= 30) color = '#28a745';
                        else color = '#a00211';
                        
                        const rowData = cell.getRow().getData();
                        const isParent = rowData.Parent && String(rowData.Parent).toUpperCase().startsWith('PARENT');
                        const sku = rowData['(Child) sku'] || '';
                        const num = Math.round(value);
                        const arrow = viewsPaceArrowHtml(rowData, 'views');
                        // Child SKU: the number opens the same eBay 3 L30 View history as the arrow.
                        if (sku && !isParent) {
                            const skuAttr = String(sku).replace(/"/g, '&quot;');
                            return `<span class="ebay3-views-chart" data-sku="${skuAttr}" data-metric="views" title="View L30 View history" style="color: ${color}; font-weight: 600; cursor: pointer; white-space: nowrap;">${num}</span> ` + arrow;
                        }
                        return `<span style="color: ${color}; font-weight: 600;">${num}</span> ` + arrow;
                    },
                    width: 70
                },
                @include('partials.analytics-sku-reviews-column', ['marketplace' => 'ebay3'])
                {
                    title: "L7 View",
                    field: "l7_views",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "L7 views. Red = below avg L7, green = avg–2× avg, pink = ≥ 2× avg. Arrow = L7 pace vs L30 pace.",
                    formatter: function(cell) {
                        var value = parseInt(cell.getValue() || 0);
                        var color = l7ViewBand(value).color;
                        var style = color ? ` style="color: ${color}; font-weight: 600;"` : '';
                        return `<span${style}>${value.toLocaleString()}</span> ` + viewsPaceArrowHtml(cell.getRow().getData(), 'l7_views');
                    },
                    width: 80
                },
               
                {
                    title: "NR/REQ",
                    field: "nr_req",
                    hozAlign: "center",
                    headerSort: false,
                    visible: false,
                    formatter: function(cell) {
                        let value = cell.getValue();
                        if (value === null || value === undefined || value === '' || (typeof value === 'string' && value.trim() === '')) {
                            value = 'REQ';
                        }
                        
                        const rowData = cell.getRow().getData();
                        const sku = rowData['(Child) sku'] || '';
                        
                        return `<select class="form-select form-select-sm nr-req-dropdown" 
                            data-sku="${sku}"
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
                    title: "LMP",
                    field: "lmp_price",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        return (window.LmpIgnore && typeof LmpIgnore.columnHtml === 'function')
                            ? LmpIgnore.columnHtml(rowData, { colorVsPrice: true })
                            : '';
                    },
                    width: 88
                },
                {
                    title: "Std Prc",
                    field: "STANDARD_PRICE",
                    hozAlign: "center",
                    headerTooltip: "Standard Price (Std Prc) — same shared value as /amazon-tabulator-view (amazon_data_view.STANDARD_PRICE). Editable; saves to all Sku Link LMP siblings. Dot vs Amz price.",
                    editor: "input",
                    width: 70,
                    sorter: "number",
                    editable: function(cell) {
                        const d = cell.getRow().getData();
                        if (d.is_parent_summary || d.is_parent_row) return false;
                        const sku = String(d['(Child) sku'] || '');
                        return sku && !String(d.Parent || '').toUpperCase().startsWith('PARENT');
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary || rowData.is_parent_row) return '';
                        const value = cell.getValue();
                        const std = parseFloat(value) || 0;
                        if (!value || std <= 0) return '';
                        const sku = rowData['(Child) sku'] || '';
                        const amzPrice = parseFloat(rowData['A Price']) || 0;
                        const ebayPrice = parseFloat(rowData['eBay Price']) || 0;
                        const comparePrice = amzPrice > 0 ? amzPrice : ebayPrice;
                        const dot = ebayStdPrcChangeDotHtml(std, comparePrice, sku);
                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' +
                            dot + ('$' + std.toFixed(2)) + (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(rowData) : '') + '</span>';
                    }
                },
                {
                        title: "Diff",
                        field: "std_prc_diff",
                        hozAlign: "center",
                        width: 62,
                        headerSort: true,
                        headerTooltip: "Diff = (Std Prc − Price) / Price. Pink = above the Diff threshold set in Sprc Dil (default 20%, adds points to the Target SNROI), Red < −5%, otherwise Green.",
                        sorter: function(a, b, aRow, bRow) {
                            const av = ebayStdPrcDiffPct(aRow.getData());
                            const bv = ebayStdPrcDiffPct(bRow.getData());
                            if (av === null && bv === null) return 0;
                            if (av === null) return -1;
                            if (bv === null) return 1;
                            return av - bv;
                        },
                        formatter: function(cell) {
                            return ebayRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                        }
                    },
                    {
                    title: "Price",
                    field: "eBay Price",
                    cellMouseEnter: function(e, cell) { ebayRuleTipShow('price', cell); },
                    cellMouseLeave: function() { ebayRuleTipScheduleHide(); },
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        const rowData = cell.getRow().getData();
                        const lmpPrice = (window.LmpIgnore && typeof LmpIgnore.effectiveLmp === 'function')
                            ? LmpIgnore.effectiveLmp(rowData)
                            : (parseFloat(rowData['lmp_price'] || 0) || 0);
                        const overLmp = lmpPrice > 0 && value > lmpPrice;
                        const redTri = overLmp
                            ? '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="Price $'
                                + value.toFixed(2) + ' &gt; LMP $' + lmpPrice.toFixed(2) + '"></i>'
                            : '';
                        const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(value, lmpPrice) : '');
                        
                        if (value === 0) {
                            return `<span style="color: #a00211; font-weight: 600;">$0.00 <i class="fas fa-exclamation-triangle" style="margin-left: 4px;"></i></span>`;
                        }
                        if (overLmp) {
                            return '<span style="color:#dc3545;font-weight:600;white-space:nowrap;">$'
                                + value.toFixed(2) + redTri + '</span>';
                        }
                        
                        return `$${value.toFixed(2)}` + purpleTri;
                    },
                    width: 80
                },
                {
                    title: "GROI%",
                    field: "ROI%",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value === null || value === undefined) return '';
                        const percent = parseFloat(value);
                        let color = '';
                        
                        if (percent < 40) color = '#a00211';
                        else if (percent < 75) color = '#ffc107';
                        else if (percent < 125) color = '#28a745';
                        else color = '#d63384';
                        
                        return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                    },
                    bottomCalc: "avg",
                    bottomCalcFormatter: function(cell) {
                        const value = cell.getValue();
                        return `<strong>${parseFloat(value).toFixed(2)}%</strong>`;
                    },
                    width: 65
                },
                {
                    title: "GPFT%",
                    field: "GPFT%",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value === null || value === undefined) return '';
                        const percent = parseFloat(value);
                        let color = '';
                        
                        if (percent < 10) color = '#a00211';
                        else if (percent >= 10 && percent < 15) color = '#ffc107';
                        else if (percent >= 15 && percent < 20) color = '#3591dc';
                        else if (percent >= 20 && percent <= 40) color = '#28a745';
                        else color = '#e83e8c';
                        
                        return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                    },
                    width: 50
                },
                // NPFT C: NPFT% after the coupon, only on rows that have a coupon running.
                window.npftCouponColumn({
                    pct: function(r) {
                        const m = String((typeof window.ebayZeroSoldColumnCode === 'function') ? window.ebayZeroSoldColumnCode(r) : '').match(/^SAVE(\d+)OFF/i);
                        return m ? parseFloat(m[1]) : 0;
                    },
                    price: function(r) { return parseFloat(r['eBay Price']); },
                    margin: function(r) { const m = parseFloat(r.percentage); return (isFinite(m) && m > 0) ? m : EBAY3_TAKEHOME; },
                    ads: function() { return parseFloat(EBAY3_CHANNEL_ADS_PCT) || 0; }
                }),
                // SNPFT C: SNPFT% after the coupon (on S PRC), only on rows that have a coupon running.
                window.npftCouponColumn({
                    title: 'SNPFT C', field: '_snpft_c', tipLabel: 'SNPFT',
                    tooltip: 'SNPFT% after the coupon discount, on S PRC: (S PRC × (1 − coupon%) × margin − Ship − LP) ÷ (S PRC × (1 − coupon%)) − Ads%. Only rows with a coupon running and an S PRC show a value.',
                    pct: function(r) {
                        const m = String((typeof window.ebayZeroSoldColumnCode === 'function') ? window.ebayZeroSoldColumnCode(r) : '').match(/^SAVE(\d+)OFF/i);
                        return m ? parseFloat(m[1]) : 0;
                    },
                    price: function(r) { return ebay3SpriceAmount(r); },
                    margin: function(r) { const m = parseFloat(r.percentage); return (isFinite(m) && m > 0) ? m : EBAY3_TAKEHOME; },
                    ads: function() { return parseFloat(EBAY3_CHANNEL_ADS_PCT) || 0; }
                }),
                    ...(typeof channelPromoPricingColumns === 'function' ? channelPromoPricingColumns() : []),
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
                    headerTooltip: "Suggested price from Dil → Target NROI% slabs. Dil = OV L30 ÷ INV. Dil = 0 uses the 0–0 slab. Every INV > 0 SKU Dil-matches, including 0 Sold; Dil outside the table uses the nearest slab. CVR < 7% subtracts 10 from Target NROI%; CVR > 10% adds 10. Formula: (LP × (1 + NROI%/100) + Ship) / (take-home − Ads%/100) so SNROI = target.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary || rowData.is_parent_row) return '';
                        if (typeof ebay3IsAlertParentRow === 'function' && ebay3IsAlertParentRow(rowData)) return '';
                        if (typeof ebayDilGroiMetaForRow !== 'function') return '';
                        const meta = ebayDilGroiMetaForRow(rowData);
                        if (!meta || !(meta.sprc > 0)) return '';
                        const tip = (typeof ebayDilGroiTipText === 'function')
                            ? ebayDilGroiTipText(meta)
                            : ('Dil ' + (isFinite(meta.dil) ? meta.dil.toFixed(1) : '0') + '%'
                                + ' → ' + meta.label
                                + ' → GROI ' + meta.groi + '%'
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
                    headerSort: true,
                    sorter: function(a, b, aRow, bRow) {
                        const av = (typeof ebay3SpriceAmount === 'function')
                            ? (ebay3SpriceAmount(aRow.getData()) || 0)
                            : (parseFloat(a) || 0);
                        const bv = (typeof ebay3SpriceAmount === 'function')
                            ? (ebay3SpriceAmount(bRow.getData()) || 0)
                            : (parseFloat(b) || 0);
                        return av - bv;
                    },
                    editable: false,
                    cellMouseEnter: function(e, cell) { ebayRuleTipShow('sprice', cell); },
                    cellMouseLeave: function() { ebayRuleTipScheduleHide(); },
                    headerTooltip: "Read-only. Same as Amazon: Dil below LMP stays Dil. Dil at/above LMP becomes LMP only when SNROI at that LMP is ≥ 20%; if SNROI at LMP is < 20%, Dil is kept. Std Prc is always the maximum. Red triangle = S PRC reached LMP. Orange triangle = LMP is above Std Prc, S PRC capped at Std (review Std). Brown triangle = capped at Std Prc. Blue triangle = S PRC ≠ Price. Red C = clearance SKU.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary || rowData.is_parent_row) return '';
                            // Same as eBay 1 / Amazon: the live rule price drives the number and every cap icon.
                            const saved = ebay3DisplayedSprice(rowData);
                            if (!(saved > 0)) return '';
                            const sprice = saved;
                            const lmpNow = (typeof ebayEffectiveLmp === 'function')
                                ? ebayEffectiveLmp(rowData)
                                : (parseFloat(rowData.lmp_price) || 0);
                            const stdNow = parseFloat(rowData.STANDARD_PRICE) || 0;
                            // Capping icons need the rule price BEFORE the caps (a saved price is already capped).
                            const liveRaw = ebay3LiveRuleSprice(rowData);
                            const raw = liveRaw > 0 ? liveRaw : saved;
                            const capped = Number(ebay3CapSpriceToLmp(rowData, raw));
                            const shown = capped > 0 ? capped : raw;
                            const sgroiAtLmp = (typeof ebay3SgroiAtPrice === 'function') ? ebay3SgroiAtPrice(rowData, lmpNow) : null;
                            const cap = (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData))
                                ? { color: '', redTri: '', reviewTri: '', stdTri: '' }
                                : (window.chClr && typeof chClr.capFlags === 'function')
                                ? chClr.capFlags({ raw: raw, shown: shown, lmp: lmpNow, std: stdNow, sgroiAtLmp: sgroiAtLmp })
                                : { color: '', redTri: '', reviewTri: '', stdTri: '' };
                            const sku = rowData['(Child) sku'] || '';
                            const ebayPrice = parseFloat(rowData['eBay Price']) || 0;
                            const dot = (typeof ebayStdPrcChangeDotHtml === 'function') ? ebayStdPrcChangeDotHtml(sprice, ebayPrice, sku) : '';
                            let formattedValue = '$' + Number(sprice).toFixed(2);
                            if (cap.color) {
                                formattedValue = '<span style="color:' + cap.color + ';font-weight:600;">' + formattedValue + '</span>';
                            }
                            const blueTri = ebay3HasBlueTriangle(rowData)
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + Number(sprice).toFixed(2) + ' ≠ Price $' + ebayPrice.toFixed(2) + '"></i>'
                                : '';
                            const clearanceBadge = (window.chClr && chClr.markHtml) ? chClr.markHtml(rowData) : '';
                            // CVR Price Rule: the number above already includes it; a small arrow shows it moved the price.
                            let cvrMark = '';
                            try {
                                cvrMark = (liveRaw > 0 && typeof window.ebayCvrRuleMarkHtml === 'function')
                                    ? window.ebayCvrRuleMarkHtml(rowData, ebay3CvrRuleBase(rowData, ebay3DisplayedSpriceBase(rowData))) : '';
                            } catch (e) { cvrMark = ''; }
                            return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">'
                                + dot + formattedValue + cvrMark + clearanceBadge + blueTri + cap.redTri + cap.reviewTri + cap.stdTri + '</span>';
                    },
                    width: 118
                },
                {
                    title: "SGROI%",
                    field: "SGROI",
                    hozAlign: "center",
                    headerTooltip: "S GROI from the visible S PRC. LMP cap (when SNROI at LMP ≥ 20%) can lower the shown %.",
                    sorter: function(a, b, aRow, bRow) {
                        const aVal = ebay3HasDistinctSprice(aRow.getData())
                            ? ebay3ComputeGrossRoi(aRow.getData(), 'SPRICE') : null;
                        const bVal = ebay3HasDistinctSprice(bRow.getData())
                            ? ebay3ComputeGrossRoi(bRow.getData(), 'SPRICE') : null;
                        return ((aVal == null || !isFinite(aVal)) ? 0 : aVal)
                             - ((bVal == null || !isFinite(bVal)) ? 0 : bVal);
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sprice = ebay3SpriceAmount(rowData);

                        if (!isFinite(sprice) || sprice <= 0) return '';

                        // Same formula as GROI% (ROI%) but price = S PRC / SPRICE:
                        // ((SPRICE × margin − LP − Ship) / LP) × 100
                        const percent = ebay3ComputeGrossRoi(rowData, 'SPRICE');
                        if (percent === null || !isFinite(percent)) return '';

                        let color = '';
                        if (percent < 40) color = '#a00211';
                        else if (percent < 75) color = '#ffc107';
                        else if (percent < 125) color = '#28a745';
                        else color = '#d63384';

                        return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                    },
                    width: 80
                },
                {
                    title: "SGPFT%",
                    field: "SGPFT",
                    sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                    hozAlign: "center",
                    headerTooltip: "S GPFT from S PRC (SPRICE).",
                    formatter: function(cell) {
                        const percent = ebay3ComputeSgpftFromSprice(cell.getRow().getData());
                        if (percent === null || !isFinite(percent)) return '';
                        
                        let color = '';
                        if (percent < 10) color = '#a00211';
                        else if (percent >= 10 && percent < 15) color = '#ffc107';
                        else if (percent >= 15 && percent < 20) color = '#3591dc';
                        else if (percent >= 20 && percent <= 40) color = '#28a745';
                        else color = '#e83e8c';
                        
                        return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                    },
                    width: 80
                },
                {
                    title: "SNROI%",
                    field: "SNROI",
                    hozAlign: "center",
                    headerTooltip: "SNROI from S PRC: (gross PFT$ − S PRC × Ads%/100) / LP × 100.",
                    sorter: function(a, b, aRow, bRow) {
                        const aVal = ebay3ComputeSnroiFromSprice(aRow.getData());
                        const bVal = ebay3ComputeSnroiFromSprice(bRow.getData());
                        return ((aVal == null || !isFinite(aVal)) ? 0 : aVal)
                             - ((bVal == null || !isFinite(bVal)) ? 0 : bVal);
                    },
                    formatter: function(cell) {
                        const percent = ebay3ComputeSnroiFromSprice(cell.getRow().getData());
                        if (percent === null || !isFinite(percent)) return '';
                        const st = (window.MetricPctColors && MetricPctColors.styleForField('NROI', percent)) || '';
                        return st ? `<span style="${st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 80
                },
                {
                    title: "SNPFT%",
                    field: "SNPFT",
                    hozAlign: "center",
                    headerTooltip: "SNPFT = S GPFT − Ads%, with S GPFT from S PRC.",
                    sorter: function(a, b, aRow, bRow) {
                        const aVal = ebay3ComputeSnpftFromSprice(aRow.getData());
                        const bVal = ebay3ComputeSnpftFromSprice(bRow.getData());
                        return ((aVal == null || !isFinite(aVal)) ? 0 : aVal)
                             - ((bVal == null || !isFinite(bVal)) ? 0 : bVal);
                    },
                    formatter: function(cell) {
                        const percent = ebay3ComputeSnpftFromSprice(cell.getRow().getData());
                        if (percent === null || !isFinite(percent)) return '';
                        const st = (window.MetricPctColors && MetricPctColors.styleForField('GPFT%', percent)) || '';
                        return st ? `<span style="${st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 80
                },
                {
                    title: "ES BID",
                    field: "ca_suggested_bid",
                    hozAlign: "center",
                    sorter: "number",
                    width: 90,
                    formatter: function(cell) {
                        const v = parseFloat(cell.getValue());
                        if (isNaN(v)) return '<span class="text-muted">—</span>';
                        return `<span class="text-info fw-semibold">${v.toFixed(1)}%</span>`;
                    }
                },
                {
                    title: "C BID",
                    field: "ca_bid_percentage",
                    hozAlign: "center",
                    sorter: "number",
                    width: 90,
                    headerTooltip: "Live eBay bid percentage.",
                    formatter: function(cell) {
                        const v = parseFloat(cell.getValue());
                        if (isNaN(v)) return '<span class="text-muted">—</span>';
                        const color = v <= 4 ? '#dc3545' : v <= 7 ? '#ffc107' : v <= 13 ? '#198754' : '#e83e8c';
                        return '<span style="color:' + color + '; font-weight:600;">' + v.toFixed(1) + '%</span>';
                    }
                },
@include('market-places.partials.ebay-pmt-multibuy', ['pmtPart' => 'columns', 'pmtAccount' => 'ebay3'])
            ]
        });
        window.table = table;

        /** Tabulator dataTree always draws parent before children; move each parent row after its last visible descendant. */
        function reorderEbay3ParentRowsBelowSkus() {
            if (!table) return;
            if (isPlayNavigationActive) return;
            if (($('#view-mode-filter').val() || '') === 'sku') return;

            var roots;
            try {
                roots = document.querySelectorAll('#ebay3-table .tabulator-row.parent-row.tabulator-tree-level-0');
            } catch (e) {
                return;
            }

            roots.forEach(function(level0) {
                var lastDescEl = null;
                var walker = level0.nextElementSibling;
                while (walker && !walker.classList.contains('tabulator-tree-level-0')) {
                    lastDescEl = walker;
                    walker = walker.nextElementSibling;
                }
                if (lastDescEl && lastDescEl.parentNode === level0.parentNode) {
                    lastDescEl.after(level0);
                }
            });
        }

        // SKU Search functionality
        $('#sku-search, #parent-search').on('keyup', function() {
            applyFilters();
        });

        /** Parent + all child SKUs in the same eBay3 tree group (for NR cascade). */
        function ebay3GetNrCascadeSkus(primarySku) {
            var key = (primarySku || '').toString().trim();
            if (!key || !Array.isArray(allTableData) || !allTableData.length) {
                return [key];
            }
            for (var i = 0; i < allTableData.length; i++) {
                var pRow = allTableData[i];
                var pSku = ((pRow['(Child) sku'] || '') + '').trim();
                if (pSku.toUpperCase().indexOf('PARENT') === -1) {
                    continue;
                }
                var kids = pRow._children;
                if (!kids || !Array.isArray(kids) || kids.length === 0) {
                    if (pSku === key) {
                        return [pSku];
                    }
                    continue;
                }
                var match = (pSku === key) || kids.some(function(c) {
                    return (((c['(Child) sku'] || '') + '').trim() === key);
                });
                if (match) {
                    var out = [pSku];
                    kids.forEach(function(c) {
                        var cs = ((c['(Child) sku'] || '') + '').trim();
                        if (cs) {
                            out.push(cs);
                        }
                    });
                    return [...new Set(out)];
                }
            }
            if (typeof table !== 'undefined' && table && typeof table.searchRows === 'function') {
                var hits = table.searchRows('(Child) sku', '=', key);
                if (hits.length > 0) {
                    var pdata = hits[0].getData();
                    var parentVal = ((pdata.Parent || '') + '').trim();
                    if (parentVal) {
                        for (var j = 0; j < allTableData.length; j++) {
                            var pr = allTableData[j];
                            var ps = ((pr['(Child) sku'] || '') + '').trim();
                            if (ps.toUpperCase().indexOf('PARENT') === -1) {
                                continue;
                            }
                            if (((pr.Parent || '') + '').trim() !== parentVal) {
                                continue;
                            }
                            var ch2 = pr._children;
                            var out2 = [ps];
                            if (ch2 && Array.isArray(ch2)) {
                                ch2.forEach(function(c) {
                                    var cs = ((c['(Child) sku'] || '') + '').trim();
                                    if (cs) {
                                        out2.push(cs);
                                    }
                                });
                            }
                            return [...new Set(out2)];
                        }
                    }
                }
            }
            return [key];
        }

        function ebay3DeepUpdateNrReqForSkus(skuList, val) {
            var set = {};
            skuList.forEach(function(s) { set[s] = true; });
            function walk(rows) {
                if (!rows || !rows.length) {
                    return;
                }
                rows.forEach(function(r) {
                    if (set[r['(Child) sku']]) {
                        r.nr_req = val;
                    }
                    if (r._children && r._children.length) {
                        walk(r._children);
                    }
                });
            }
            walk(allTableData);
        }

        function ebay3UpdateVisibleRowsNrReq(skuList, val) {
            skuList.forEach(function(s) {
                var sku = (s || '').toString().trim();
                if (!sku) return;
                var rows = table.searchRows('(Child) sku', '=', sku);
                rows.forEach(function(r) {
                    r.update({ nr_req: val });
                });
            });
        }

        // NR/REQ dropdown change handler
        $(document).on('change', '.nr-req-dropdown', function() {
            const $select = $(this);
            const value = $select.val();
            const sku = ($select.attr('data-sku') || $select.data('sku') || '').toString().trim();

            if (!sku) {
                console.error('Could not find SKU in dropdown data attribute');
                showToast('Could not find SKU', 'error');
                return;
            }

            const skusToSave = (value === 'NR')
                ? ebay3GetNrCascadeSkus(sku)
                : [sku];

            console.log('Saving NR/REQ for SKU(s):', skusToSave, 'Value:', value);

            const token = '{{ csrf_token() }}';
            const saveOne = function(s) {
                return $.ajax({
                    url: '/listing_ebaythree/save-status',
                    method: 'POST',
                    dataType: 'json',
                    data: {
                        _token: token,
                        sku: s,
                        nr_req: value
                    }
                });
            };

            const saveOk = function(response) {
                return response && (response.status === 'success' || response.status === true);
            };

            const onSuccess = function() {
                if (value === 'NR') {
                    ebay3DeepUpdateNrReqForSkus(skusToSave, 'NR');
                    ebay3UpdateVisibleRowsNrReq(skusToSave, 'NR');
                } else {
                    ebay3DeepUpdateNrReqForSkus([sku], value);
                    ebay3UpdateVisibleRowsNrReq([sku], value);
                }
                const message = value === 'REQ'
                    ? 'REQ updated'
                    : (value === 'NR'
                        ? (skusToSave.length > 1 ? ('NR applied to parent and ' + (skusToSave.length - 1) + ' SKU(s)') : 'NR updated')
                        : 'Status cleared');
                showToast(message, 'success');
            };

            const onFail = function(xhr, labelSku) {
                console.error('Failed to save NR/REQ for', labelSku, 'Error:', xhr && xhr.responseText);
                showToast('Failed to save NR/REQ for ' + (labelSku || sku), 'error');
            };

            var idx = 0;
            function saveNext() {
                if (idx >= skusToSave.length) {
                    onSuccess();
                    return;
                }
                var s = skusToSave[idx++];
                saveOne(s)
                    .done(function(response) {
                        if (saveOk(response)) {
                            saveNext();
                        } else {
                            showToast((response && response.message) || 'Failed to save status', 'error');
                        }
                    })
                    .fail(function(xhr) {
                        onFail(xhr, s);
                    });
            }

            saveNext();
        });

        table.on('cellEdited', function(cell) {
            var row = cell.getRow();
            var data = row.getData();
            var field = cell.getColumn().getField();
            var value = cell.getValue();

            // Std Prc — shared amazon_data_view.STANDARD_PRICE (same as /amazon-tabulator-view)
            if (field === 'STANDARD_PRICE') {
                const sku = data['(Child) sku'];
                const std = parseFloat(value);
                if (!sku || !isFinite(std) || std <= 0) {
                    row.update({ STANDARD_PRICE: null });
                    return;
                }
                row.update({ STANDARD_PRICE: std });
                if (typeof applyChannelSpriceFromStdChange === 'function') {
                    applyChannelSpriceFromStdChange(row, { persist: false });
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
                        applyEbayStandardPriceToLinkedRows(sku, saved, response.applied_skus);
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
                row.update({ SPRICE_STATUS: 'processing' });
                
                saveSpriceWithRetry(data['(Child) sku'], value, row)
                    .then((response) => {
                        const autoPush = typeof chPushSpriceAutoPushAllowed === 'function'
                            ? chPushSpriceAutoPushAllowed()
                            : (typeof chPromoPageReloadPushAllowed === 'function' ? chPromoPageReloadPushAllowed() : true);
                        showToast(autoPush
                            ? 'S PRC saved — eBay 3 push queued (page close OK)'
                            : 'S PRC saved — auto-push is off', 'success');
                    })
                    .catch((error) => {
                        showToast('Failed to save SPRICE', 'error');
                    });
            } else if (field === 'Listed' || field === 'Live') {
                $.ajax({
                    url: '/ebay3/update-listed-live',
                    method: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        sku: data['(Child) sku'],
                        field: field,
                        value: value
                    },
                    success: function(response) {
                        showToast(field + ' status updated successfully', 'success');
                    },
                    error: function(error) {
                        showToast('Failed to update ' + field + ' status', 'error');
                    }
                });
            }
            if (field === 'INV' || field === 'eBay Stock' || field === 'E Stock' || field === 'nr_req' || field === 'eBay_item_id') {
                ebay3ServerSummary = null;
                if (typeof isPlayNavigationActive === 'undefined' || !isPlayNavigationActive) {
                    try {
                        if (table && table.getData) {
                            const d = table.getData('all');
                            if (d && d.length) {
                                allTableData = d;
                            }
                        }
                    } catch (e) { /* ignore */ }
                }
                updateSummary();
                setTimeout(function() {
                    if (typeof chPromoInvalidateListingDilCache === 'function') {
                        chPromoInvalidateListingDilCache();
                    }
                    updateSummary();
                }, 400);
            }
        });

        /** Parse Shop/PM stock (INV) for row filters: numbers, comma thousands, trim, no false "0" from bad parse. */
        function ebay3Qty(v) {
            if (v == null || v === '' || v === false) {
                return 0;
            }
            if (typeof v === 'number' && Number.isFinite(v)) {
                return v;
            }
            var s = String(v).replace(/,/g, '').replace(/[\s\u00A0]+/g, '').trim();
            if (s === '' || s === '—' || s === '-' || s === 'N/A' || s === 'n/a') {
                return 0;
            }
            var n = parseFloat(s);
            return Number.isFinite(n) ? n : 0;
        }


        // Apply filters
        // Clearance "C" badge: count + click-to-filter (partials/channel-clearance-badge).
        if (window.chClr) chClr.init({ badgeId: 'ebay3-clearance-badge', getTable: function() { return table; }, applyFilters: function() { applyFilters(); } });
        function applyFilters() {
            if (isPlayNavigationActive) {
                showCurrentParentPlayView();
                return;
            }

            const viewModeFilter = $('#view-mode-filter').val();
            const invFilter = $('#inv-filter').val() || 'more';
            const el30Filter = $('#el30-filter').val();
            const nrlFilter = $('#nrl-filter').val();
            const gpftFilter = $('#gpft-filter').val();
            const roiFilter = $('#roi-filter').val();
            const nroiFilter = $('#nroi-filter').val() || 'all';
            const npftFilter = $('#npft-filter').val() || 'all';
            const cvrFilter = $('#cvr-filter').val();
            const cvrTrendFilter = $('#cvr-trend-filter').val();
            const spriceFilter = $('#sprice-filter').val();
            const variationFilter = $('#variation-filter').val() || 'all';
            const dilFilter = $('#dil-filter').val() || 'all';

            table.clearFilter(true);
            if (window.chClr && chClr.filterOn()) table.addFilter(chClr.filterFn);
            
            // Disable tree mode for SKU-only view
            if (viewModeFilter === 'sku') {
                // Flatten the tree for SKU-only view
                const flatData = [];
                allTableData.forEach(parent => {
                    if (parent._children && Array.isArray(parent._children)) {
                        // Add only child rows, skip parent
                        flatData.push(...parent._children);
                    } else {
                        // If no children, check if it's not a parent row
                        const sku = parent['(Child) sku'] || '';
                        if (!sku.toUpperCase().includes('PARENT')) {
                            flatData.push(parent);
                        }
                    }
                });
                table.setData(flatData);
            } else {
                // Restore original tree data for parent or both mode
                table.setData(allTableData);
            }

            // View Mode Filter - controls parent/SKU/both visibility
            if (viewModeFilter === 'parent') {
                // Show only parent rows, hide child rows
                table.addFilter(function(data) {
                    const sku = data['(Child) sku'] || '';
                    return sku.toUpperCase().includes('PARENT');
                });
            }
            // If 'both' is selected, no additional filter needed
            // If 'sku' is selected, data is already filtered above

            // Same as Amazon: blue click = only INV > 0, Price ≠ S PRC SKUs. Other filters do not stack,
            // so the row count matches the badge. Parent rows stay so tree children remain visible.
            if (blueTriangleFilterActive) {
                const blueOnlyParents = ebay3TriangleParentKeys(ebay3HasBlueTriangle);
                table.addFilter(function(data) {
                    return ebay3TriangleFilterMatch(data, ebay3HasBlueTriangle, blueOnlyParents);
                });
                updateCalcValues();
                updateSummary();
                setTimeout(function() {
                    if (typeof ebay3UpdatePaginationCounter === 'function') ebay3UpdatePaginationCounter();
                    updateSelectAllCheckbox();
                }, 100);
                return;
            }

            const skuSearch = String($('#sku-search').val() || '').trim().toUpperCase();
            const parentSearch = String($('#parent-search').val() || '').trim().toUpperCase();
            if (skuSearch) {
                table.addFilter(function(data) {
                    return String((data && data['(Child) sku']) || '').toUpperCase().indexOf(skuSearch) !== -1;
                });
            }
            if (parentSearch) {
                table.addFilter(function(data) {
                    return String((data && data.Parent) || '').toUpperCase().indexOf(parentSearch) !== -1;
                });
            }

            if (invFilter === 'zero') {
                table.addFilter(function(data) {
                    if (!data) {
                        return false;
                    }
                    return ebay3Qty(data.INV) === 0;
                });
            } else if (invFilter === 'more') {
                table.addFilter(function(data) {
                    if (!data) {
                        return false;
                    }
                    return ebay3Qty(data.INV) > 0;
                });
            }

            if (el30Filter === 'zero') {
                table.addFilter(function(data) {
                    return (parseFloat(data['eBay L30'] || 0) || 0) === 0;
                });
            } else if (el30Filter === 'more') {
                table.addFilter(function(data) {
                    return (parseFloat(data['eBay L30'] || 0) || 0) > 0;
                });
            }

            // E L30 arrow filter - same rule as the arrow on the E L30 column (rounded E L30 vs E L60)
            const el30Trend = $('#el30-trend-filter').val();
            if (el30Trend && el30Trend !== 'all') {
                table.addFilter(function(data) {
                    const l30 = Math.round(parseFloat(data['eBay L30']) || 0);
                    const l60 = Math.round(parseFloat(data['eBay L60']) || 0);
                    if (el30Trend === 'up') return l30 > l60;
                    if (el30Trend === 'down') return l30 < l60;
                    if (el30Trend === 'equal') return l30 === l60;
                    return true;
                });
            }

            // PEL30 arrow filter - same rule as the arrow on the PEL30 column (rounded PEL30 vs E L30)
            const pel7Trend = $('#pel7-trend-filter').val();
            if (pel7Trend && pel7Trend !== 'all') {
                table.addFilter(function(data) {
                    const p = Math.round(((parseFloat(data['eBay L7']) || 0) / 7) * 30);
                    const l30 = Math.round(parseFloat(data['eBay L30']) || 0);
                    if (pel7Trend === 'up') return p > l30;
                    if (pel7Trend === 'down') return p < l30;
                    if (pel7Trend === 'equal') return p === l30;
                    return true;
                });
            }

            const growthSign = $('#growth-sign-filter').val();
            if (growthSign && growthSign !== 'all') {
                table.addFilter(function(data) {
                    const l30 = parseFloat(data['eBay L30']) || 0;
                    const l60 = parseFloat(data['eBay L60']) || 0;
                    let growth = 0;
                    if (l60 > 0) {
                        growth = ((l30 - l60) / l60) * 100;
                    } else if (l30 > 0) {
                        growth = 100;
                    }
                    const g = Math.round(growth);
                    if (growthSign === 'negative') return g < 0;
                    if (growthSign === 'zero') return g === 0;
                    if (growthSign === 'positive') return g > 0;
                    return true;
                });
            }

            // Skip other filters for PARENT rows in tree mode
            if (nrlFilter !== 'all') {
                table.addFilter(function(data) {
                    // Skip filter for parent rows
                    const sku = data['(Child) sku'] || '';
                    if (sku.toUpperCase().includes('PARENT')) return true;
                    
                    if (nrlFilter === 'REQ') {
                        return data.nr_req === 'REQ';
                    } else if (nrlFilter === 'NR') {
                        return data.nr_req === 'NR';
                    }
                    return true;
                });
            }

            if (gpftFilter !== 'all') {
                table.addFilter(function(data) {
                    // Skip filter for parent rows in tree mode
                    const sku = data['(Child) sku'] || '';
                    if (viewModeFilter !== 'sku' && sku.toUpperCase().includes('PARENT')) return true;
                    
                    const gpft = parseFloat(data['GPFT%']) || 0;
                    
                    if (gpftFilter === 'negative') return gpft < 0;
                    if (gpftFilter === '0-10') return gpft >= 0 && gpft < 10;
                    if (gpftFilter === '10-20') return gpft >= 10 && gpft < 20;
                    if (gpftFilter === '20-30') return gpft >= 20 && gpft < 30;
                    if (gpftFilter === '30-40') return gpft >= 30 && gpft < 40;
                    if (gpftFilter === '40plus') return gpft >= 40;
                    return true;
                });
            }

            if (roiFilter !== 'all') {
                table.addFilter(function(data) {
                    const sku = data['(Child) sku'] || '';
                    if (sku.toUpperCase().includes('PARENT')) return true;
                    const roiVal = parseFloat(data['ROI%']) || 0;
                    if (roiFilter === 'lt40') return roiVal < 40;
                    if (roiFilter === '40-75') return roiVal >= 40 && roiVal < 75;
                    if (roiFilter === '75-125') return roiVal >= 75 && roiVal < 125;
                    if (roiFilter === 'gt125') return roiVal >= 125;
                    return true;
                });
            }

            if (nroiFilter !== 'all') {
                table.addFilter(function(data) {
                    const sku = data['(Child) sku'] || '';
                    if (sku.toUpperCase().includes('PARENT')) return true;
                    if (data.Parent && String(data.Parent).toUpperCase().startsWith('PARENT')) return true;
                    // NROI% at the current eBay Price (no price / LP counts as 0).
                    const net = ebay3ComputeNroiAtPrice(data);
                    const v = (net == null || !isFinite(net)) ? 0 : net;
                    if (nroiFilter === 'lt-40') return v < 40;
                    if (nroiFilter === '40-70') return v >= 40 && v < 70;
                    if (nroiFilter === '70-125') return v >= 70 && v < 125;
                    if (nroiFilter === 'gte-125') return v >= 125;
                    return true;
                });
            }

            if (npftFilter !== 'all') {
                table.addFilter(function(data) {
                    const sku = data['(Child) sku'] || '';
                    if (sku.toUpperCase().includes('PARENT')) return true;
                    if (data.Parent && String(data.Parent).toUpperCase().startsWith('PARENT')) return true;
                    // NPFT% = GPFT% − channel Ads%.
                    const ads = parseFloat(EBAY3_CHANNEL_ADS_PCT) || 0;
                    const v = (parseFloat(data['GPFT%']) || 0) - ads;
                    if (npftFilter === 'lte-10') return v <= 10;
                    if (npftFilter === '10-20') return v > 10 && v < 20;
                    if (npftFilter === '20-33') return v >= 20 && v < 33;
                    if (npftFilter === 'gte-33') return v >= 33;
                    return true;
                });
            }

            if (cvrFilter !== 'all') {
                const slabs = { low: 3.5, mid: 7, high: 13, yellow_start: 0.01, pink_after: 13.01 };
                table.addFilter(function(data) {
                    if (data.Parent && String(data.Parent).toUpperCase().startsWith('PARENT')) return true;
                    const cvr = (typeof amazonRowCvrL30 === 'function')
                        ? amazonRowCvrL30(data)
                        : (parseFloat(data['SCVR']) || 0);
                    const isZero = (typeof amazonCvrIsZero === 'function')
                        ? amazonCvrIsZero(cvr)
                        : (!isFinite(cvr) || Math.abs(cvr) < 0.005);

                    if (cvrFilter === 'zero' || cvrFilter === '0-0') return isZero;
                    if (isZero) return false;

                    let key = cvrFilter;
                    if (key === '0-3') key = 'yellow';
                    else if (key === '3-7') key = 'blue';
                    else if (key === '7-13') key = 'green';
                    else if (key === '13plus') key = 'pink';

                    const slab = (typeof amazonCvrSlab === 'function')
                        ? amazonCvrSlab(cvr, slabs.low, slabs.mid, slabs.high)
                        : (cvr <= slabs.low ? 'red' : (cvr <= slabs.mid ? 'blue' : (cvr <= (slabs.high + 0.01) ? 'green' : 'pink')));
                    if (key === 'yellow') return slab === 'red';
                    if (key === 'blue' || key === 'green' || key === 'pink') return slab === key;
                    return true;
                });
            }

            // CVR trend filter: CVR L30 vs prior L31–L60 (same as Amazon — Down / Up / Same)
            if (cvrTrendFilter !== 'all') {
                const cvrTrendTol = 0.1;
                table.addFilter(function(data) {
                    let trend = null;
                    if (typeof amazonCvrTrend === 'function') {
                        trend = amazonCvrTrend(data, cvrTrendTol);
                    } else {
                        const cvr30 = parseFloat(data['SCVR'] || 0);
                        const cvr60 = parseFloat(data['CVR_60'] || 0);
                        if (cvr30 > cvr60 + cvrTrendTol) trend = 'up';
                        else if (cvr30 < cvr60 - cvrTrendTol) trend = 'down';
                        else trend = 'equal';
                    }
                    if (cvrTrendFilter === 'down') return trend === 'down';
                    if (cvrTrendFilter === 'up') return trend === 'up';
                    if (cvrTrendFilter === 'same' || cvrTrendFilter === 'equal') return trend === 'equal';
                    return true;
                });
            }

            if (spriceFilter === 'blank') {
                table.addFilter(function(data) {
                    const sku = data['(Child) sku'] || '';
                    if (viewModeFilter !== 'sku' && sku.toUpperCase().includes('PARENT')) return true;
                    const sprice = data.SPRICE;
                    if (sprice == null || sprice === '') return true;
                    const num = parseFloat(sprice);
                    return isNaN(num) || num <= 0;
                });
            }

            // DIL% filter (OV dil: L30 / INV) — same bands as before
            if (dilFilter !== 'all') {
                table.addFilter(function(data) {
                    const sku = data['(Child) sku'] || '';
                    if (viewModeFilter !== 'sku' && sku.toUpperCase().includes('PARENT')) return true;

                    const dil = (typeof chPromoDil === 'function')
                        ? chPromoDil(data)
                        : (function() {
                            const inv = parseFloat(data.INV) || 0;
                            const l30 = parseFloat(data['L30']) || 0;
                            return inv === 0 ? 0 : (l30 / inv) * 100;
                        })();
                    if (dilFilter === 'red') return dil < 25;
                    if (dilFilter === 'green') return dil >= 25 && dil < 50;
                    if (dilFilter === 'pink') return dil >= 50;
                    return true;
                });
            }

            // 0 Sold filter (based on eBay L30) - triggered by badge click
            if (zeroSoldFilterActive) {
                table.addFilter(function(data) {
                    // Skip filter for parent rows in tree mode
                    const sku = data['(Child) sku'] || '';
                    if (viewModeFilter !== 'sku' && sku.toUpperCase().includes('PARENT')) return true;
                    
                    const l30 = parseFloat(data['eBay L30']) || 0;
                    return l30 === 0;
                });
            }

            // > 0 Sold filter (based on eBay L30) - triggered by badge click
            if (moreSoldFilterActive) {
                table.addFilter(function(data) {
                    // Skip filter for parent rows in tree mode
                    const sku = data['(Child) sku'] || '';
                    if (viewModeFilter !== 'sku' && sku.toUpperCase().includes('PARENT')) return true;
                    
                    const l30 = parseFloat(data['eBay L30']) || 0;
                    return l30 > 0;
                });
            }

            if (blueTriangleFilterActive) {
                const blueParents = ebay3TriangleParentKeys(ebay3HasBlueTriangle);
                table.addFilter(function(data) {
                    return ebay3TriangleFilterMatch(data, ebay3HasBlueTriangle, blueParents);
                });
            }
            if (endedListingFilterActive) {
                const endedParents = ebay3TriangleParentKeys(ebay3IsEndedListing);
                table.addFilter(function(data) {
                    return ebay3TriangleFilterMatch(data, ebay3IsEndedListing, endedParents);
                });
            }
            if (lmpMissingFilterActive && window.LmpMissingBadge) {
                table.addFilter(function(data) {
                    return LmpMissingBadge.isMissingLmp(data);
                });
            }
            if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
                table.addFilter(function(data) {
                    return PriceLt80LmpBadge.hasPurpleTriangle(data, 'eBay Price');
                });
            }

            // Variation column state: default red; green = user-marked in this browser
            if (variationFilter === 'red') {
                table.addFilter(function(data) {
                    const sku = data['(Child) sku'] || '';
                    if (!sku) return true;
                    return !variationGreenSkus.has(sku);
                });
            } else if (variationFilter === 'green') {
                table.addFilter(function(data) {
                    const sku = data['(Child) sku'] || '';
                    if (!sku) return true;
                    return variationGreenSkus.has(sku);
                });
            }

            updateCalcValues();
            updateSummary();
            setTimeout(function() {
                if (typeof ebay3UpdatePaginationCounter === 'function') ebay3UpdatePaginationCounter();
                updateSelectAllCheckbox();
            }, 100);
        }

        $('#view-mode-filter, #inv-filter, #el30-filter, #variation-filter, #nrl-filter, #gpft-filter, #roi-filter, #nroi-filter, #npft-filter, #cvr-filter, #cvr-trend-filter, #sprice-filter, #dil-filter').on('change', function() {
            applyFilters();
        });

        $('#growth-sign-filter, #el30-trend-filter, #pel7-trend-filter').on('change', function() {
            applyFilters();
        });

        // No-op kept for backward compatibility with existing callers (e.g. tableBuilt).
        function applySectionColumnVisibility(_sectionVal) {
            if (table && table.redraw) table.redraw(true);
        }

        // Flatten one tree branch for export (parent row then all _children), without mutating source objects
        function ebay3FlattenTreeBranchForExport(rowData, out) {
            if (!rowData || typeof rowData !== 'object') {
                return;
            }
            var kids = rowData._children;
            var rowCopy = {};
            Object.keys(rowData).forEach(function(k) {
                if (k !== '_children') {
                    rowCopy[k] = rowData[k];
                }
            });
            out.push(rowCopy);
            if (Array.isArray(kids) && kids.length) {
                kids.forEach(function(child) {
                    ebay3FlattenTreeBranchForExport(child, out);
                });
            }
        }

        function ebay3CsvEscapeCell(val) {
            if (val === null || val === undefined) {
                return '';
            }
            if (typeof val === 'object') {
                try {
                    val = JSON.stringify(val);
                } catch (e) {
                    val = String(val);
                }
            } else {
                val = String(val);
            }
            if (/[",\r\n]/.test(val)) {
                return '"' + val.replace(/"/g, '""') + '"';
            }
            return val;
        }

        function ebay3VisibleExportColumns() {
            var cols = [];
            // Hidden-but-available columns are exported too (js/tabulator-download-all-columns.js).
            var allowedCols = window.tabDownloadColumns ? window.tabDownloadColumns(table) : null;
            table.getColumns().forEach(function(col) {
                try {
                    if (!col.isVisible() && !(allowedCols && allowedCols.indexOf(col) !== -1)) {
                        return;
                    }
                    var def = col.getDefinition();
                    if (def.download === false) {
                        return;
                    }
                    var f = def.field;
                    if (f === undefined || f === null || f === '' || f === '_select') {
                        return;
                    }
                    var t = def.title !== undefined && def.title !== null ? String(def.title) : String(f);
                    cols.push({ field: f, title: t });
                } catch (e) {}
            });
            return cols;
        }

        function ebay3ExportDisplayValue(row, field) {
            if (!row) return '';
            if (field === 'E Dil%') {
                var inv = parseFloat(row.INV) || 0;
                var ov = parseFloat(row.L30) || 0;
                return inv > 0 ? Math.round((ov / inv) * 100) : 0;
            }
            if (field === 'growth_percent') {
                var l30 = parseFloat(row['eBay L30']) || 0;
                var l60 = parseFloat(row['eBay L60']) || 0;
                if (l60 > 0) return Math.round(((l30 - l60) / l60) * 100);
                return l30 > 0 ? 100 : 0;
            }
            if (field === 'SPRICE') {
                var shown = (typeof ebay3SpriceAmount === 'function') ? ebay3SpriceAmount(row) : 0;
                return shown > 0 ? Number(shown).toFixed(2) : '';
            }
            if (field === 'SGROI' && typeof ebay3ComputeGrossRoi === 'function') {
                var sgroi = ebay3ComputeGrossRoi(row, 'SPRICE');
                return (sgroi == null || !isFinite(sgroi)) ? '' : Math.round(sgroi);
            }
            if (field === 'SGPFT' && typeof ebay3ComputeSgpftFromSprice === 'function') {
                var sgpft = ebay3ComputeSgpftFromSprice(row);
                return (sgpft == null || !isFinite(sgpft)) ? '' : Math.round(sgpft);
            }
            if (field === 'SCVR' || field === 'CVR_45' || field === 'CVR_60') {
                var cvr = parseFloat(row[field]);
                return isFinite(cvr) ? Number(cvr).toFixed(1) : '';
            }
            if (field === 'ROI%' || field === 'GPFT%' || field === 'PFT %' || field === 'AD%') {
                var stored = parseFloat(row[field]);
                return isFinite(stored) ? Math.round(stored) : '';
            }
            return row[field];
        }

        function ebay3DownloadManualCsv(filename, rows, cols) {
            var lines = [];
            lines.push(cols.map(function(c) {
                return ebay3CsvEscapeCell(c.title);
            }).join(','));
            rows.forEach(function(row) {
                lines.push(cols.map(function(c) {
                    return ebay3CsvEscapeCell(ebay3ExportDisplayValue(row, c.field));
                }).join(','));
            });
            var blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(a.href);
        }

        // Export button: download CSV for current section (visible columns + filtered data)
        // Always build the CSV manually from table.getRows('active') so that all dropdown,
        // column, and tree filters are honored consistently. Tabulator's built-in
        // table.download('csv', { downloadRowRange: 'active' }) is unreliable with
        // dataTree + dataTreeFilter and can emit unfiltered rows.
        $('#export-section-btn').on('click', function() {
            var dateStr = new Date().toISOString().slice(0, 10);
            var filename = 'ebay3_export_' + dateStr + '.csv';
            try {
                if (!table) {
                    throw new Error('Table not ready');
                }

                var exportCols = ebay3VisibleExportColumns();
                if (!exportCols.length) {
                    throw new Error('No visible columns to export');
                }

                var viewMode = $('#view-mode-filter').val();
                var activeRows = table.getRows('active');
                var flatRows = [];

                if (viewMode === 'both') {
                    // Parent + SKU: emit each visible parent followed by all its descendants.
                    activeRows.forEach(function(rc) {
                        ebay3FlattenTreeBranchForExport(rc.getData(), flatRows);
                    });
                } else {
                    // sku or parent: emit only the rows that pass the active filter set,
                    // stripped of the _children reference so the CSV stays flat.
                    activeRows.forEach(function(rc) {
                        var d = rc.getData() || {};
                        var copy = {};
                        Object.keys(d).forEach(function(k) {
                            if (k !== '_children') {
                                copy[k] = d[k];
                            }
                        });
                        flatRows.push(copy);
                    });
                }

                ebay3DownloadManualCsv(filename, flatRows, exportCols);

                if (typeof showToast === 'function') {
                    showToast('success', 'Export started (' + flatRows.length + ' rows)');
                }
            } catch (e) {
                if (typeof showToast === 'function') {
                    showToast('error', 'Export failed: ' + (e.message || e));
                } else {
                    alert('Export failed: ' + (e.message || e));
                }
            }
        });

        // NRL listing-status dropdown change handler (kw-nrl-dropdown class kept for compat)
        $(document).on('change', '.kw-nrl-dropdown', function() {
            var $select = $(this);
            var value = $select.val();
            var sku = $select.data('sku');
            $.ajax({
                url: '/update-ebay3-nr-data',
                method: 'POST',
                data: { _token: '{{ csrf_token() }}', sku: sku, field: 'NRL', value: value },
                success: function(response) {
                    if (response.success) {
                        showToast('NRL updated for ' + sku, 'success');
                    } else {
                        showToast('Error updating NRL', 'error');
                    }
                },
                error: function() { showToast('Error updating NRL', 'error'); }
            });
        });

        // NRA listing-status dropdown change handler (kw-nra-dropdown class kept for compat)
        $(document).on('change', '.kw-nra-dropdown', function() {
            var $select = $(this);
            var value = $select.val();
            var sku = $select.data('sku');
            $.ajax({
                url: '/update-ebay3-nr-data',
                method: 'POST',
                data: { _token: '{{ csrf_token() }}', sku: sku, field: 'NR', value: value },
                success: function(response) {
                    if (response.success) {
                        showToast('NRA updated for ' + sku, 'success');
                    } else {
                        showToast('Error updating NRA', 'error');
                    }
                },
                error: function() { showToast('Error updating NRA', 'error'); }
            });
        });

        // Update calc values
        function updateCalcValues() {
            const data = table.getData("active");
            let totalSales = 0;
            let totalProfit = 0;
            let sumLp = 0;
            
            data.forEach(row => {
                const profit = parseFloat(row['Total_pft']) || 0;
                const salesL30 = parseFloat(row['T_Sale_l30']) || 0;
                if (profit > 0 && salesL30 > 0) {
                    totalProfit += profit;
                    totalSales += salesL30;
                }
                sumLp += parseFloat(row['LP_productmaster']) || 0;
            });
        }

        // Update summary badges — same metrics/order as Ebay 2 (E Stock gate uses eBay Stock with E Stock fallback)
        // Shared partials (S PRC save, push queue) recount the badges through window.updateSummary.
        window.updateSummary = function() { try { return updateSummary(); } catch (e) { /* table not ready yet */ } };
        function updateSummary() {
            try { if (window.chClr) chClr.refresh(); } catch (e) { /* ignore */ }
            const data = ebay3GetBackendSkuRows();

            let totalPftAmt = 0;
            let totalSalesAmt = 0;
            let totalLpAmt = 0;
            let totalEStockSum = 0;
            let zeroSoldCount = 0;
            let moreSoldCount = 0;

            data.forEach(row => {
                const estock = parseFloat(row['eBay Stock'] || row['E Stock'] || 0) || 0;
                const ebayL30 = parseFloat(row['eBay L30'] || 0);

                if (estock > 0) {
                    totalPftAmt += parseFloat(row['Total_pft'] || 0);
                    totalSalesAmt += parseFloat(row['T_Sale_l30'] || 0);
                    totalLpAmt += parseFloat(row['LP_productmaster'] || 0) * ebayL30;
                    totalEStockSum += estock;
                    if (ebayL30 === 0) {
                        zeroSoldCount++;
                    } else {
                        moreSoldCount++;
                    }
                }

            });

            let totalWeightedPrice = 0;
            let totalL30 = 0;
            let totalViews = 0;
            let totalL7Views = 0;
            let l7ViewsCount = 0;
            data.forEach(row => {
                if (parseFloat(row['eBay Stock'] || row['E Stock'] || 0) > 0) {
                    const price = parseFloat(row['eBay Price'] || 0);
                    const l30 = parseFloat(row['eBay L30'] || 0);
                    totalWeightedPrice += price * l30;
                    totalL30 += l30;
                    totalViews += parseFloat(row.views || 0);
                    totalL7Views += parseFloat(row.l7_views || 0);
                    l7ViewsCount++;
                }
            });
            const avgPrice = totalL30 > 0 ? totalWeightedPrice / totalL30 : 0;
            // CVR = (real-orders L30 units sold / Σ views) × 100. Numerator is the orders-API
            // L30 units (same value /ebay3/daily-sales shows), not the laggier datasheet
            // "eBay L30" sum — matches the eBay 1 & 2 tabulator CVR.
            const avgCVR = totalViews > 0 ? (ORDERS_L30_TOTAL_QTY / totalViews * 100) : 0;
            const avgL7Views = l7ViewsCount > 0 ? (totalL7Views / l7ViewsCount) : 0;
            const prevAvgL7Views = avgL7ViewsGlobal;
            avgL7ViewsGlobal = avgL7Views;

            $('#zero-sold-count').text(zeroSoldCount.toLocaleString());
            $('#more-sold-count').text(moreSoldCount.toLocaleString());
            $('#total-pft-amt-badge').text('Total PFT: $' + Math.round(totalPftAmt).toLocaleString());
            // Sales / GPFT% / GROI% are fixed server values from the same real L30 orders
            // /ebay3/daily-sales uses, so this page agrees with that page (the per-SKU datasheet
            // is tax-excluded, lags the Orders API, and only counts filtered rows).
            $('#total-sales-amt-badge').text('Sales: $' + Math.round(ORDERS_L30_TOTAL_SALES).toLocaleString());
            $('#avg-gpft-badge').text('GPFT: ' + Math.round(ORDERS_L30_GPFT) + '%');
            $('#groi-percent-badge').text('GROI: ' + Math.round(ORDERS_L30_GROI) + '%');
            $('#avg-price-badge').text('Prc: $' + avgPrice.toFixed(2));
            $('#avg-cvr-badge').text('CVR: ' + avgCVR.toFixed(1) + '%');

            const visible = ebay3GetVisibleSkuRows();
            let blueTriangleCount = 0;
            let endedListingCount = 0;
            visible.forEach(function(row) {
                if (ebay3IsEndedListing(row)) endedListingCount++;
            });
            // Same as Amazon: blue count is every loaded SKU, ignoring filters (same rows the push scans).
            ebay3GetAllSkuRowsForBadge().forEach(function(row) {
                if (ebay3HasBlueTriangle(row)) blueTriangleCount++;
            });
            $('#ebay3-blue-triangle-badge').html(
                '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
            );
            $('#ebay3-ended-listing-badge').html(
                '<i class="fas fa-exclamation-triangle"></i> ' + endedListingCount.toLocaleString()
            );
            if (window.LmpMissingBadge) {
                LmpMissingBadge.update('#ebay3-lmp-missing-badge', visible, 'ebay3');
            }
            if (window.PriceLt80LmpBadge) {
                PriceLt80LmpBadge.update('#ebay3-purple-triangle-badge', visible, 'ebay3', 'eBay Price');
            }
            syncEbay3TriangleBadgeState();

            $('#avg-l7-views-badge').text('L7: ' + avgL7Views.toFixed(1));
            $('#total-inv-badge').text('E Stock: ' + Math.round(totalEStockSum).toLocaleString());


            // Repaint L7 View colours when the avg changes.
            if (table && Math.abs(prevAvgL7Views - avgL7Views) > 0.0001) {
                table.redraw(false);
            }
        
            if (window.AnalyticsDilBadge) {
                var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                    : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                    : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                    : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                AnalyticsDilBadge.paintFromRows(__dilRows);
            }
        }
        window.updateEbay3Summary = updateSummary;

        function classifyEbay3Column(field, title) {
            const f = String(field || '');
            // Every discount column goes under one Discounts header.
            if (/^(age|dil|lmp|moq_m|buss|pricing|roi|zero_sold|cvr|review|sum)_discount(_amt)?$|^t_discounts$/i.test(f)) return 'discounts';
            const t = String(title || field || '').replace(/<[^>]*>/g, '');
            const tl = t.toLowerCase();

            if (
                /^(eBay Price|STANDARD_PRICE|GPFT%|ROI%|lmp_price|linked_lmp_skus|linked_lmp_sku_add|SPRICE|SPRC_DIL|SGPFT|SGROI|SNROI|SNPFT|E Dil%|SCVR|CVR_45|CVR_60|prmt_pct|cpn_pct|zero_sold|dsc|appr|push_prc|sbid_diff_.+|sbid_total_discount)$/i.test(f) ||
                /\b(prc|price|std\s*prc|gpft|groi|lmp|t\s*prc|target|s\s*prc|s\s*gpft|s\s*groi|dil|cvr|push\s*std\s*prc|es\s*bid|c\s*bid|s\s*bid|alert)\b/i.test(tl) ||
                /^\+$/i.test(t)
            ) {
                return 'pricing';
            }

            if (
                /^(image_path|Parent|\(Child\) sku|INV|L30|rating|links_column|E Stock|nr_req|nrp|NRL|NR|eBay L30|eBay L7|eBay L45|eBay L60|growth_percent)$/i.test(f) ||
                /\b(image|parent|sku|inv|ov\s*l30|links|rating|stock|nr\/req|nrp|nrl|nra|growth|e\s*l\d+)\b/i.test(tl)
            ) {
                return 'basics';
            }

            return 'others';
        }

        // Columns panel: shared with every Tabulator page (resources/views/partials/tabulator-column-manager.blade.php)
        const tcmConfig = {
            channel: TABULATOR_COLUMN_CHANNEL,
            visibilityUrl: TABULATOR_COLUMN_VISIBILITY_URL,
            groups: [
                { key: 'basics', label: 'Basics' },
                { key: 'pricing', label: 'Pricing' },
                { key: 'discounts', label: 'Discounts' },
                { key: 'others', label: 'Others' }
            ],
            fallbackGroup: 'others',
            showAll: true
        };
        const tcmHooks = {
            classify: function(field, title) { return classifyEbay3Column(field, title); },
            skip: function(field) {
                return field === '_parent_expand' || field === '_select' || field === 'nr_req' || field === 'CVR_60' || field === 'eBay Stock'
                    || /^(cvr_up_dn|t_discounts|zero_sold_prmt|gt_sold_pct|growth_percent|NROI|PFT %|SROI|SPFT)$/i.test(field);
            },
            forceVisible: function(field) {
                if (field === 'nr_req' || field === 'CVR_60' || field === 'eBay Stock') return false;
                if (field === 'ca_bid_percentage' || field === '_bid_alert') return true;
                return undefined;
            }
        };
        @include('partials.tabulator-column-manager')

        // Wait for table to be built
        table.on('tableBuilt', function() {
            try {
                const pe = table.getColumn('_parent_expand');
                if (pe) pe.delete();
            } catch (e) { /* column not present */ }
            applySectionColumnVisibility('all');
            syncEbay3PriceModeUi();
            applyColumnVisibilityFromServer();
            buildColumnDropdown();
            applyFilters();
            
        });

        table.on('dataLoaded', function() {
            if (typeof isPlayNavigationActive === 'undefined' || !isPlayNavigationActive) {
                try {
                    if (table && table.getData) {
                        const d = table.getData('all');
                        if (d && d.length) {
                            allTableData = d;
                        }
                    }
                } catch (e) { /* ignore */ }
            }
            if (typeof chPromoInvalidateListingDilCache === 'function') chPromoInvalidateListingDilCache();
            updateCalcValues();
            updateSummary();
            requestAnimationFrame(function() {
                reorderEbay3ParentRowsBelowSkus();
            });
            setTimeout(function() {
                $('.sku-select-checkbox').each(function() {
                    const sku = $(this).data('sku');
                    $(this).prop('checked', selectedSkus.has(sku));
                });
                updateSelectAllCheckbox();
            }, 100);
        });

        table.on('dataTreeRowExpanded', function() {
            requestAnimationFrame(function() {
                reorderEbay3ParentRowsBelowSkus();
            });
        });

        window.table = table;
        table.on('renderComplete', function() {
            if (typeof ebay3UpdatePaginationCounter === 'function') ebay3UpdatePaginationCounter();
            reorderEbay3ParentRowsBelowSkus();
            setTimeout(function() {
                $('.sku-select-checkbox').each(function() {
                    const sku = $(this).data('sku');
                    $(this).prop('checked', selectedSkus.has(sku));
                });
                updateSelectAllCheckbox();
            }, 100);
        });

        table.on('pageLoaded', function() {
            if (typeof ebay3UpdatePaginationCounter === 'function') ebay3UpdatePaginationCounter();
            $('.sku-select-checkbox').each(function() {
                const sku = $(this).data('sku');
                $(this).prop('checked', selectedSkus.has(sku));
            });
            updateSelectAllCheckbox();
        });

        // Row checkbox: add/remove SKU from selectedSkus
        $(document).on('change', '.sku-select-checkbox', function() {
            const sku = $(this).attr('data-sku') || $(this).data('sku');
            if (!sku) return;
            if ($(this).prop('checked')) {
                selectedSkus.add(sku);
            } else {
                selectedSkus.delete(sku);
            }
            updateSelectedCount();
            updateSelectAllCheckbox();
        });

        // Select-all checkbox: add/remove all filtered (non-parent) SKUs
        $(document).on('change', '#select-all-checkbox', function() {
            const checked = $(this).prop('checked');
            const filteredData = table.getData('active').filter(function(row) {
                return !(row.Parent && row.Parent.startsWith('PARENT'));
            });
            const filteredSkus = filteredData.map(function(row) { return row['(Child) sku']; }).filter(Boolean);
            if (checked) {
                filteredSkus.forEach(function(sku) { selectedSkus.add(sku); });
            } else {
                filteredSkus.forEach(function(sku) { selectedSkus.delete(sku); });
            }
            table.getRows().forEach(function(row) {
                row.reformat();
            });
            updateSelectedCount();
            updateSelectAllCheckbox();
        });

        // Toolbar "show all columns" button (the panel has its own Show all too)
        (function() {
            var showAllBtn = document.getElementById("show-all-columns-btn");
            if (showAllBtn) {
                showAllBtn.addEventListener("click", function() {
                    table.getColumns().forEach(col => {
                        const f = col.getField && col.getField();
                        if (f === 'nr_req' || f === 'CVR_60' || f === 'eBay Stock') return;
                        col.show();
                    });
                    buildColumnDropdown();
                    saveColumnVisibilityToServer();
                });
            }
        })();

        document.addEventListener("click", function(e) {
            // Copy SKU to clipboard
            if (e.target.classList.contains("copy-sku-btn")) {
                const sku = e.target.getAttribute("data-sku");
                
                navigator.clipboard.writeText(sku).then(function() {
                    showToast(`SKU "${sku}" copied to clipboard!`, 'success');
                }).catch(function(err) {
                    const textarea = document.createElement('textarea');
                    textarea.value = sku;
                    document.body.appendChild(textarea);
                    textarea.select();
                    document.execCommand('copy');
                    document.body.removeChild(textarea);
                    showToast(`SKU "${sku}" copied to clipboard!`, 'success');
                });
            }
        });
        
        // LMP Modal function
        window.showLmpModal = function(lmpEntries) {
            let modalHtml = `
                <div class="modal fade" id="lmpModal" tabindex="-1" aria-labelledby="lmpModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="lmpModalLabel">Lowest Marketplace Prices</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>Price</th>
                                            <th>Title</th>
                                            <th>Seller</th>
                                            <th>Link</th>
                                        </tr>
                                    </thead>
                                    <tbody>
            `;
            
            lmpEntries.forEach(function(entry) {
                const price = entry.price ? '$' + parseFloat(entry.price).toFixed(2) : '-';
                const title = entry.title || '-';
                const seller = entry.seller || '-';
                const link = entry.link || '#';
                
                modalHtml += `
                    <tr>
                        <td><strong>${price}</strong></td>
                        <td>${title}</td>
                        <td>${seller}</td>
                        <td><a href="${link}" target="_blank" class="btn btn-sm btn-primary"><i class="fas fa-external-link-alt"></i> View</a></td>
                    </tr>
                `;
            });
            
            modalHtml += `
                                    </tbody>
                                </table>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            // This function is deprecated - using new enhanced LMP modal
        };
        
        // Global variable to store current LMP data
        let currentLmpData = {
            sku: null,
            competitors: [],
            lowestPrice: null,
            linkedLmpSkus: []
        };

        // Load Competitors Modal Function
        function cleanupLmpModalBackdrop() {
            document.querySelectorAll('.modal-backdrop').forEach(function(node) {
                node.remove();
            });
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
        }

        function openLmpModal() {
            const el = document.getElementById('lmpModal');
            if (!el) {
                return;
            }
            if (el.parentElement !== document.body) {
                document.body.appendChild(el);
            }
            cleanupLmpModalBackdrop();
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(el).show();
            } else {
                $(el).modal('show');
            }
        }

        function loadEbayCompetitorsModal(sku, linkedLmpSkus) {
            $('#lmpSku').text(sku);
            currentLmpData.sku = sku;
            currentLmpData.linkedLmpSkus = Array.isArray(linkedLmpSkus) ? linkedLmpSkus : [];
            
            // Pre-fill form with SKU
            $('#addCompSku').val(sku);
            $('#addCompItemId').val('');
            $('#addCompPrice').val('');
            $('#addCompShipping').val('');
            $('#addCompLink').val('');
            $('#addCompTitle').val('');
            
            openLmpModal();
            
            // Show loading state
            $('#lmpDataList').html(`
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading competitors...</p>
                </div>
            `);
            
            // Fetch LMP data
            $.ajax({
                url: '/ebay-lmp-data',
                method: 'GET',
                data: { sku: sku, linked_lmp_skus: currentLmpData.linkedLmpSkus },
                success: function(response) {
                    if (response.success && response.competitors && response.competitors.length > 0) {
                        currentLmpData.sku = sku;
                        currentLmpData.competitors = response.competitors;
                        currentLmpData.lowestPrice = response.lowest_price;
                        
                        renderEbayCompetitorsList(response.competitors, response.lowest_price);
                        if (window.LmpIgnore) {
                            LmpIgnore.patchGrid({
                                table: typeof table !== 'undefined' ? table : null,
                                dataset: typeof allTableData !== 'undefined' ? allTableData : [],
                                sku: sku,
                                linkedSkus: currentLmpData.linkedLmpSkus,
                                competitors: response.competitors
                            });
                        }
                    } else {
                        $('#lmpDataList').html(`
                            <div class="alert alert-warning">
                                <i class="fa fa-info-circle"></i> No competitors found yet. Add your first competitor above!
                            </div>
                        `);
                    }
                },
                error: function(xhr) {
                    console.error('Error loading competitors:', xhr);
                    $('#lmpDataList').html(`
                        <div class="alert alert-warning">
                            <i class="fa fa-info-circle"></i> No competitors found yet. Add your first competitor above!
                        </div>
                    `);
                }
            });
        }

        // Render Competitors List — Ignore excludes the row from L1 / Lowest (same as eBay 2)
        function renderEbayCompetitorsList(competitors, lowestPrice) {
            competitors = Array.isArray(competitors) ? competitors : [];
            if (!competitors.length) {
                $('#lmpDataList').html(`
                    <div class="alert alert-info">
                        <i class="fa fa-info-circle"></i> No competitors found for this SKU
                    </div>
                `);
                return;
            }

            let l1Price = (window.LmpIgnore && LmpIgnore.l1) ? LmpIgnore.l1(competitors) : null;
            if (l1Price === null && lowestPrice != null) l1Price = parseFloat(lowestPrice);
            const skuEsc = currentLmpData.sku || '';

            let html = '<div class="table-responsive"><table class="table table-striped table-hover">';
            html += `
                <thead class="table-dark">
                    <tr>
                        <th>Image</th>
                        <th>Price</th>
                        <th>Shipping</th>
                        <th>Total</th>
                        <th>Title</th>
                        ${LmpIgnore.header()}
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
            `;

            competitors.forEach(function(item) {
                const ignored = !!item.ignored;
                const total = parseFloat(item.total_price) || 0;
                const isLowest = !ignored && l1Price !== null && Math.abs(total - l1Price) < 0.005;
                const rowClass = (ignored ? 'lmp-ignored-row ' : '') + (isLowest ? 'table-success' : '');
                const badge = isLowest
                    ? '<span class="badge bg-success ms-2">Lowest</span>'
                    : (ignored ? '<span class="badge bg-secondary ms-2">Ignored</span>' : '');
                const productLink = item.link || `https://www.ebay.com/itm/${item.item_id}`;
                const imageCell = item.image
                    ? `<img src="${item.image}" alt="" style="width:48px;height:48px;object-fit:contain;border-radius:4px;" loading="lazy">`
                    : '<span class="text-muted">—</span>';

                html += `
                    <tr class="${rowClass}">
                        <td>${imageCell}</td>
                        <td>$${parseFloat(item.price).toFixed(2)}</td>
                        <td>${parseFloat(item.shipping_cost) === 0 ? '<span class="badge bg-info">FREE</span>' : '$' + parseFloat(item.shipping_cost).toFixed(2)}</td>
                        <td><strong>$${total.toFixed(2)}</strong> ${badge}</td>
                        <td style="max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${item.title || 'N/A'}</td>
                        <td class="text-center align-middle">${LmpIgnore.checkbox(item, 'ebay', skuEsc)}</td>
                        <td>
                            <div class="btn-group btn-group-sm">
                                <a href="${productLink}" target="_blank" class="btn btn-sm btn-info" title="View Product on eBay"><i class="fa fa-external-link"></i></a>
                                <button class="btn btn-sm btn-danger delete-ebay-lmp-btn" data-id="${item.id}" data-item-id="${item.item_id}" data-price="${item.total_price}" title="Delete this competitor"><i class="fa fa-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                `;
            });

            html += '</tbody></table></div>';
            if (l1Price !== null) {
                html = `<div class="small text-muted mb-2">L1 (lowest non-ignored): <strong>$${Number(l1Price).toFixed(2)}</strong></div>` + html;
            }
            $('#lmpDataList').html(html);
        }
        LmpIgnore.bind({
            marketplace: 'ebay',
            sku: function() { return currentLmpData.sku || ''; },
            competitors: function() { return currentLmpData.competitors || []; },
            onToggled: function() {
                currentLmpData.lowestPrice = LmpIgnore.l1(currentLmpData.competitors);
                renderEbayCompetitorsList(currentLmpData.competitors, currentLmpData.lowestPrice);
                LmpIgnore.patchGrid({
                    table: typeof table !== 'undefined' ? table : null,
                    dataset: typeof allTableData !== 'undefined' ? allTableData : [],
                    sku: currentLmpData.sku,
                    linkedSkus: currentLmpData.linkedLmpSkus || currentLmpData.linked_lmp_skus || [],
                    competitors: currentLmpData.competitors || []
                });
            }
        });

        // View Competitors Modal Event Listener
        $(document).on('click', '.view-lmp-competitors', function(e) {
            e.preventDefault();
            const sku = $(this).data('sku');
            let linkedSkus = $(this).data('linked-skus') || [];
            if (typeof linkedSkus === 'string') {
                try { linkedSkus = JSON.parse(linkedSkus) || []; } catch (err) { linkedSkus = []; }
            }
            if (!Array.isArray(linkedSkus) || !linkedSkus.length) {
                if (table && table.getRows) {
                    const r = table.getRows().find(row => row.getData()['(Child) sku'] === sku);
                    const fromRow = r ? r.getData().linked_lmp_skus : null;
                    if (Array.isArray(fromRow)) linkedSkus = fromRow;
                }
            }
            loadEbayCompetitorsModal(sku, linkedSkus);
        });

        // Add Competitor Form Submission
        $('#addCompetitorForm').on('submit', function(e) {
            e.preventDefault();
            
            const $submitBtn = $(this).find('button[type="submit"]');
            const originalHtml = $submitBtn.html();
            $submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Adding...');
            
            $.ajax({
                url: '/ebay-lmp-add',
                method: 'POST',
                headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')},
                data: {
                    sku: $('#addCompSku').val(),
                    item_id: $('#addCompItemId').val(),
                    price: $('#addCompPrice').val(),
                    shipping_cost: $('#addCompShipping').val() || 0,
                    product_link: $('#addCompLink').val(),
                    product_title: $('#addCompTitle').val()
                },
                success: function(response) {
                    if (response.success) {
                        showToast('Competitor added successfully', 'success');
                        $('#addCompItemId, #addCompPrice, #addCompShipping, #addCompLink, #addCompTitle').val('');
                        loadEbayCompetitorsModal($('#addCompSku').val());
                        table.replaceData();
                    } else {
                        showToast(response.error || 'Failed to add competitor', 'error');
                    }
                },
                error: function(xhr) {
                    showToast(xhr.responseJSON?.error || 'Failed to add competitor', 'error');
                },
                complete: function() {
                    $submitBtn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Delete Competitor Button Click
        $(document).on('click', '.delete-ebay-lmp-btn', function() {
            const $btn = $(this);
            const id = $btn.data('id');
            const itemId = $btn.data('item-id');
            const price = $btn.data('price');
            
            if (!confirm(`Delete competitor ${itemId} ($${price})?`)) return;
            
            const originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
            
            $.ajax({
                url: '/ebay-lmp-delete',
                method: 'POST',
                headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')},
                data: { id: id },
                success: function(response) {
                    if (response.success) {
                        showToast('Competitor deleted successfully', 'success');
                        loadEbayCompetitorsModal(currentLmpData.sku);
                        table.replaceData();
                    } else {
                        showToast(response.error || 'Failed to delete competitor', 'error');
                    }
                },
                error: function(xhr) {
                    showToast(xhr.responseJSON?.error || 'Failed to delete competitor', 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

    });
</script>
@endsection

