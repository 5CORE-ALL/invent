@extends('layouts.vertical', ['title' => 'Ebay 2 - Analytics', 'sidenav' => 'condensed', 'skipHighcharts' => true])

@section('css')
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        /* Toolbar: compact controls, wrap to next row if needed.
           NOTE: do NOT use overflow-x on this row — it clips Bootstrap dropdown menus
           (Columns, DIL%, etc.) so they wouldn't open. */
        .ebay2-toolbar-row {
            row-gap: 4px;
        }
        .ebay2-toolbar-row .dropdown-menu {
            font-size: 0.75rem;
        }

        /* Image column hover preview (forecast.analysis) */
        #image-hover-preview {
            transition: opacity 0.2s ease;
            pointer-events: auto;
            z-index: 10050;
        }

        /* Sku Link LMP (mirrors /ebay-tabulator-view) */
        .linked-sku-badge-wrap { display: inline-flex; align-items: center; gap: 2px; }
        .linked-sku-badge-wrap .sku-link-lmp-remove { font-size: 0.55rem; opacity: 0.65; padding: 0; margin-left: 2px; }
        .linked-sku-badge-wrap .sku-link-lmp-remove:hover { opacity: 1; }
        .sku-link-lmp-suggestion-item { cursor: pointer; }
        .sku-link-lmp-suggestion-item .form-check-input { pointer-events: none; }
        .sku-link-lmp-selected-chip { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 999px; background: #f1f5f9; border: 1px solid #e2e8f0; font-size: 12px; }
        .sku-link-lmp-selected-chip button { border: 0; background: transparent; padding: 0; line-height: 1; font-size: 14px; color: #64748b; }

        /* LMP modal: full-viewport backdrop (avoid black gaps behind modal) */
        #lmpModal {
            z-index: 1060 !important;
        }

        /* LMP ignore: dim ignored competitors; they don't count toward L1 (same as Temu / eBay1) */
        #lmpModal tr.lmp-ignored-row {
            opacity: 0.55;
            background: #f1f3f5 !important;
        }
        #lmpModal tr.lmp-ignored-row td {
            text-decoration: line-through;
            text-decoration-color: #adb5bd;
        }
        #lmpModal tr.lmp-ignored-row td:last-child,
        #lmpModal tr.lmp-ignored-row .lmp-ignore-cb {
            text-decoration: none;
        }
        #lmpModal .lmp-ignore-cb {
            cursor: pointer;
            width: 1.1em;
            height: 1.1em;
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
        #ebay2-table .tabulator-row {
            height: 36px !important;
            max-height: 36px !important;
            min-height: 36px !important;
        }
        #ebay2-table .tabulator-row .tabulator-cell {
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
        #ebay2-table .tabulator-row .tabulator-cell span,
        #ebay2-table .tabulator-row .tabulator-cell a,
        #ebay2-table .tabulator-row .tabulator-cell div,
        #ebay2-table .tabulator-row .tabulator-cell button,
        #ebay2-table .tabulator-row .tabulator-cell label,
        #ebay2-table .tabulator-row .tabulator-cell input:not([type="checkbox"]):not([type="radio"]),
        #ebay2-table .tabulator-row .tabulator-cell select,
        #ebay2-table .tabulator-row .tabulator-cell i {
            font-size: 13px !important;
        }
        #ebay2-table .tabulator-row .tabulator-cell img.hover-thumb {
            width: 28px !important;
            height: 28px !important;
            max-width: 28px !important;
            max-height: 28px !important;
            object-fit: cover !important;
            display: block !important;
            flex-shrink: 0 !important;
        }
        #ebay2-table .tabulator-row .tabulator-cell > div {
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
        #ebay2-table .tabulator-footer {
            background: #e6e6e6;
        }

        /* Status circle indicators */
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

        .status-circle.green {
            background-color: #28a745;
        }

        .status-circle.pink {
            background-color: #e83e8c;
        }

        /* Manual dropdown styling */
        .manual-dropdown-container {
            position: relative;
            display: inline-block;
        }

        .manual-dropdown-container .dropdown-menu {
            display: none;
        }

        .manual-dropdown-container.show .dropdown-menu {
            display: block;
        }

        .manual-dropdown-container .dropdown-item.active {
            background-color: #e9ecef;
            font-weight: 600;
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

        .green-bg {
            color: #05bd30 !important;
        }

        .pink-bg {
            color: #ff01d0 !important;
        }

        .red-bg {
            color: #ff2727 !important;
        }

        /* Forecast NRP (REQ / 2BDC / LATER) — shared with Forecast Analysis */
        .nrp-dot-cell { min-height: 32px; min-width: 44px; }
        .nrp-dot-cell .nrp-status-dot {
            display: inline-block; width: 12px; height: 12px; border-radius: 50%;
            border: 1px solid rgba(0,0,0,.12); flex-shrink: 0;
        }
        .nrp-dot-cell .nrp-nr-select {
            opacity: 0; cursor: pointer; font-size: 11px; padding: 0; border: 0; background: transparent;
        }
        .nrp-dot-cell .nrp-nr-select:focus { opacity: 1; outline: 1px solid #0d6efd; }

        /* Compact toolbar + badges — same density as /ebay-tabulator-view */
        .ebay2-toolbar-row {
            gap: 4px 6px !important;
            align-items: center !important;
        }
        .ebay2-toolbar-row .form-select,
        .ebay2-toolbar-row .form-control,
        .ebay2-toolbar-row .btn,
        .ebay2-toolbar-row .btn-sm,
        .ebay2-toolbar-row .dropdown > .btn {
            height: 26px !important;
            min-height: 26px !important;
            font-size: 0.75rem !important;
            padding: 0 0.4rem !important;
            line-height: 1.2 !important;
            box-sizing: border-box !important;
        }
        .ebay2-toolbar-row .form-select {
            width: auto !important;
            max-width: 120px;
            padding-right: 1.15rem !important;
            padding-left: 0.35rem !important;
            background-position: right 0.28rem center !important;
        }
        .ebay2-toolbar-row .pricing-filter-item.border,
        .ebay2-toolbar-row .d-inline-flex.border {
            height: 26px !important;
            min-height: 26px !important;
            padding: 0 4px !important;
            gap: 3px !important;
            align-items: center !important;
        }
        .ebay2-toolbar-row .pricing-filter-item .form-label,
        .ebay2-toolbar-row .d-inline-flex .form-label {
            font-size: 0.72rem !important;
            margin-bottom: 0 !important;
        }
        .ebay2-toolbar-row #target-roi-input,
        .ebay2-toolbar-row #target-gpft-input {
            width: 52px !important;
            height: 24px !important;
            min-height: 24px !important;
            font-size: 0.75rem !important;
            padding: 0.1rem 0.25rem !important;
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
        #summary-stats #total-pft-amt-badge {
            display: none !important;
        }
        .ebay2-toolbar-row .ms-2 { margin-left: 0 !important; }
        .ebay2-toolbar-row .p-1 { padding: 0 4px !important; }

        /* Metric history modals — full width (same as /ebay-tabulator-view) */
        #skuMetricsModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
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
        .eca-sync-dot {
            width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0;
            box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.12);
        }
        .eca-sync-dot.is-green { background: #16a34a; }
        .eca-sync-dot.is-yellow { background: #f59e0b; }
        .eca-sync-dot.is-red { background: #dc2626; }
        .eca-push-alert {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #dc2626;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
            cursor: help;
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'ebay2'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'ebay2'])
@include('market-places.partials.ebay-pmt-multibuy', ['pmtPart' => 'css', 'pmtAccount' => 'ebay2', 'pmtSbidFallback' => true])
    </style>
@endsection

@section('script')
    <script src="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    @include('partials.lazy-chart-js')
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Ebay 2 - Analytics',
        'sub_title' => '',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-1 d-flex flex-column">
                <div class="d-flex align-items-center flex-wrap ebay2-toolbar-row">
                    <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Search Parent..." style="width: 140px; display: inline-block;">
                    <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search SKU..." style="width: 140px; display: inline-block;">

                    <select id="view-mode-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="ALL = Parent + SKU · Parents = PARENT rows only · SKU = child SKU rows only">
                        <option value="all">ALL</option>
                        <option value="parent">Parents</option>
                        <option value="sku" selected>SKU</option>
                    </select>

                    <select id="inventory-filter" class="form-select form-select-sm"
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
                        title="Filter by NROI% band (same bands as the NROI% colours)">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>

                    <select id="npft-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;"
                        title="Filter by NPFT% band (same bands as the NPFT% colours)">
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

                    {{-- CVR% / coupons / Push Prc / Sprc Dil — PRMT% / 0 Sold removed --}}
                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'ebay2'])
                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'ebay2'])
                    @include('partials.ebay-cvr-price-rule', ['ebayCvrRulePart' => 'buttons', 'ebayCvrRuleChannel' => 'ebay2'])
                    <button type="button" class="btn btn-sm btn-outline-primary pricing-filter-item" data-bs-toggle="modal" data-bs-target="#dilSbidRuleModal"
                        title="Set S Bid from Dil. eBay 2 keeps its own slabs.">
                        Dil vs SBid
                    </button>
                    @include('campaign.partials.ebay-dil-sbid-rule', ['part' => 'button', 'account' => 'eBay 2'])
@include('market-places.partials.ebay-pmt-multibuy', ['pmtPart' => 'buttons', 'pmtAccount' => 'ebay2', 'pmtSbidFallback' => true])
                    @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'button', 'ebayZeroSoldChannel' => 'ebay2'])

                    {{-- Price (eBay Price) min–max range filter --}}
                    <div class="d-inline-flex align-items-center gap-1 pricing-filter-item"
                        id="price-range-filter"
                        title="Filter by Price (eBay Price) — leave blank to ignore Min or Max">
                        <span class="small fw-semibold text-nowrap mb-0">Price</span>
                        <input type="number" id="price-min-filter" class="form-control form-control-sm text-end"
                            placeholder="Min" step="0.01" min="0" style="width: 64px;"
                            title="Minimum Price (eBay Price)">
                        <span class="small text-muted mb-0">–</span>
                        <input type="number" id="price-max-filter" class="form-control form-control-sm text-end"
                            placeholder="Max" step="0.01" min="0" style="width: 64px;"
                            title="Maximum Price (eBay Price)">
                    </div>

                    <!-- DIL Filter (plain select — matches /amazon-tabulator-view dropdown UI) -->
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
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                            aria-expanded="false" title="Columns">
                            <i class="fa fa-eye"></i>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu">
                            <!-- Columns will be populated by JavaScript -->
                        </ul>
                    </div>
                    {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view) --}}
                    <div class="btn-group pricing-filter-item">
                        <button type="button" id="ebay2-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                            <i class="fas fa-percent"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" id="ebay2-price-pct-dropdown">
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

                    <button type="button" class="btn btn-sm btn-success pricing-filter-item" data-bs-toggle="modal" data-bs-target="#exportModal" title="Export">
                        <i class="fa fa-file-excel"></i>
                    </button>




                </div>

                <!-- Summary Stats -->
                <div id="summary-stats" class="bg-light rounded">
                    <div class="d-flex flex-wrap gap-2">
                        <!-- Sold Filter Badges (Clickable) -->
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales">
                                <!-- Financial Metrics -->
                                <span class="badge bg-success d-none" id="total-pft-amt-badge" style="color: black; font-weight: bold;" aria-hidden="true">Total PFT: $0</span>
                                <span class="badge bg-primary" id="total-sales-amt-badge" style="color: black; font-weight: bold;"
                                      title="L30 sales from ebay2_order_metrics (tax-inclusive, excl. cancelled & fully-refunded) — same source as /ebay2/daily-sales and /all-marketplace-master EbayTwo.">Sales: ${{ number_format((float) ($ordersL30TotalSales ?? 0)) }}</span>
                                {{-- Qty: L30 units from ebay2_order_metrics line items. Same getData as /ebay2/daily-sales. --}}
                                <span class="badge" id="qty-sold-badge"
                                      style="background-color: #6f42c1; color: white; font-weight: bold;"
                                      title="L30 units sold from ebay2_order_metrics. Same value /ebay2/daily-sales shows.">Qty: {{ number_format((int) ($ordersL30TotalQty ?? 0)) }}</span>
                                <span class="badge bg-danger sold-filter-badge" data-filter="zero" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter 0 sold items">0 Sold: <span id="zero-sold-count">0</span></span>
                                <span class="badge sold-filter-badge" data-filter="sold" style="background-color: #b6e0fe; color: #0f172a; font-weight: 700; cursor: pointer;" title="Click to filter sold items">> 0 Sold: <span id="more-sold-count">0</span></span>
                            </x-analytics-card>
                            <x-analytics-card title="Profit & Ads">
                                <!-- Percentage Metrics -->
                                <span class="badge bg-info" id="avg-gpft-badge" style="color: black; font-weight: bold;"
                                      title="GPFT% = Σ T PFT / Σ (qty × unit price) × 100 from real L30 orders — same source as /ebay2/daily-sales.">GPFT: {{ round((float) ($ordersL30Gpft ?? 0)) }}%</span>
                                <span class="badge bg-secondary" id="groi-percent-badge" style="color: white; font-weight: bold;"
                                      title="GROI% = Σ T PFT / Σ COGS × 100 from real L30 orders — same source as /ebay2/daily-sales.">GROI: {{ round((float) ($ordersL30Groi ?? 0)) }}%</span>
                                <span class="badge" id="ads-percent-badge" style="background-color: #d63384; color: white; font-weight: bold;"
                                      title="TACOS = eBay 2 channel Total Ad Spend (same source as /ebay2/campaign-ads) ÷ real-orders L30 Sales × 100.">Ads: {{ number_format((float) ($channelAdsPercent ?? 0), 1) }}%</span>
                                <span class="badge" id="npft-percent-badge" style="background-color: #0f766e; color: white; font-weight: bold;"
                                      title="NPFT% = GPFT% − Ads% (net profit margin after ad spend).">NPFT: {{ round((float) ($ordersL30Gpft ?? 0) - (float) ($channelAdsPercent ?? 0)) }}%</span>
                                <span class="badge" id="nroi-percent-badge" style="background-color: #6f42c1; color: white; font-weight: bold;"
                                      title="NROI% = (GPFT$ − Ad Spend) / COGS × 100 — same as Amz (do not cut Ads% from GROI%).">NROI: {{ round((float) ($ordersL30Nroi ?? 0)) }}%</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing">
                                <!-- eBay Metrics -->
                                <span class="badge bg-warning" id="avg-price-badge" style="color: black; font-weight: bold;">Prc: $0.00</span>
                                <span class="badge bg-danger" id="avg-cvr-badge"
                                      style="color: white; font-weight: bold;"
                                      title="CVR = Sold Qty ÷ Views × 100. Sold Qty is the Qty badge (ebay2_order_metrics L30). Views is Σ listing views for child rows with E Stock &gt; 0.">CVR: 0%</span>
                                <span class="badge bg-info" id="total-views-badge" style="color: black; font-weight: bold;"
                                      title="Σ listing views for child rows with E Stock &gt; 0 (PARENT rows excluded). Same scope as CVR and /all-marketplace-master EbayTwo Views.">Views: 0</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'ebay2'])
                                <span class="badge" id="avg-l7-views-badge" style="background-color: #6610f2; color: white; font-weight: bold;" title="Average L7 views across rows with E Stock &gt; 0 — drives L7 View colours">L7: 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Price & LMP Alerts">
                                <span class="badge fs-6 p-2" id="ebay2-blue-triangle-badge"
                                    style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Blue alert: INV > 0 and Price ≠ S PRC. Click to show only those SKUs.">
                                    <i class="fas fa-exclamation-triangle"></i> 0
                                </span>
                                @include('partials.channel-clearance-badge', ['chClrPart' => 'badge', 'chClrBadgeId' => 'ebay2-clearance-badge'])
                                <span class="badge fs-6 p-2" id="ebay2-red-triangle-badge"
                                    style="background-color:#dc3545;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Red triangle: S PRC &gt; LMP. Click to show only those rows. Click again to clear.">
                                    <i class="fas fa-exclamation-triangle"></i> 0</span>
                                <span class="badge fs-6 p-2" id="ebay2-lmp-missing-badge"
                                    style="background-color:#28a745;color:#fff;font-weight:700;cursor:pointer;"
                                    title="LMP M.: SKUs with no LMP data. Green = 0 missing. Click to show only those rows.">
                                    LMP M. 0</span>
                                <x-analytics-push-price />
                            </x-analytics-card>
                        </div>
                        
                    </div>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <!-- Discount Input Box (shown when SKUs are selected) -->
                <div id="discount-input-container" class="p-2 bg-light border-bottom" style="display: none;">
                    <div class="d-flex align-items-center gap-2">
                        <span id="selected-skus-count" class="fw-bold"></span>
                        <span id="ebay2-discount-type-block" class="d-flex align-items-center gap-2">
                            <select id="discount-type-select" class="form-select form-select-sm" style="width: 120px;">
                                <option value="percentage">Percentage</option>
                                <option value="value">Value ($)</option>
                            </select>
                        </span>
                        <label class="mb-0 fw-bold" id="discount-input-label">Value:</label>
                        <input type="number" id="discount-percentage-input" class="form-control form-control-sm" 
                            placeholder="Enter %" step="0.01" style="width: 100px;">
                        <button id="apply-discount-btn" class="btn btn-primary btn-sm">Apply</button>
                    </div>
                </div>
                <div id="ebay2-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column; min-height: 0;">
                    <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 8px; padding: 4px 8px; background: #fff; border-bottom: 1px solid #e5e7eb;">
                        <span id="custom-pagination-counter"
                            style="font-size: 13px; color: #555; white-space: nowrap;"></span>
                    </div>
                    <!-- Table body (scrollable section) -->
                    <div id="ebay2-table" style="flex: 1; min-height: 360px;"></div>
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
                        <i class="fa fa-shopping-cart"></i> eBay2 Competitors for SKU: <span id="lmpSku"></span>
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

    <!-- SKU Metrics Chart Modal (same format as /ebay-tabulator-view; dates = California / Pacific) -->
    <div class="modal fade p-0" id="skuMetricsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="skuChartModalTitle">eBay 2 - <span id="modalSkuName"></span> - Metrics</span> <span id="skuChartModalSuffix">(Rolling L30 · PT)</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="sku-chart-days-filter" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="14">14 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="skuChartContainer" style="height: 20vh; display: flex; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="skuMetricsChart"></canvas>
                        </div>
                        <div id="skuChartRefPanel" style="display: flex; gap: 6px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0; min-width: 0; flex-wrap: nowrap; overflow-x: auto;">
                            <div class="sku-ref-col" data-metric="0" style="min-width: 62px; text-align: center; padding: 4px 4px;">
                                <div style="font-size: 7px; font-weight: 700; margin-bottom: 4px; display: flex; align-items: center; justify-content: center; gap: 3px;"><span id="skuChartRefDot" class="sku-col-dot" style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #adb5bd; flex-shrink: 0;"></span><span id="skuChartRefLabel">Price</span></div>
                                <div style="font-size: 6px; font-weight: 700; color: #dc3545;">High</div><div id="skuCol0High" style="font-size: 10px; font-weight: 700; color: #dc3545;">-</div>
                                <div style="font-size: 6px; font-weight: 700; color: #6c757d;">Med</div><div id="skuCol0Med" style="font-size: 10px; font-weight: 700; color: #6c757d;">-</div>
                                <div style="font-size: 6px; font-weight: 700; color: #198754;">Low</div><div id="skuCol0Low" style="font-size: 10px; font-weight: 700; color: #198754;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="skuChartLoading" class="text-center py-3" style="display: none;">
                        <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data...</p>
                    </div>
                    <div id="chart-no-data-message" class="text-center py-3" style="display: none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">No historical data available for this SKU. Data will appear after running the metrics collection command.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Export Column Selection Modal -->
    <div class="modal fade" id="exportModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Select Columns to Export</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <button type="button" class="btn btn-sm btn-primary" id="select-all-export-columns">
                            <i class="fa fa-check-square"></i> Select All
                        </button>
                        <button type="button" class="btn btn-sm btn-secondary" id="deselect-all-export-columns">
                            <i class="fa fa-square"></i> Deselect All
                        </button>
                    </div>
                    <div id="export-columns-list" style="max-height: 400px; overflow-y: auto; border: 1px solid #ddd; padding: 10px;">
                        <!-- Columns will be populated by JavaScript -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success" id="confirm-export-btn">
                        <i class="fa fa-file-excel"></i> Export Selected Columns
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Import Modal -->
    <div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Import eBay Ratings</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="importForm">
                    @csrf
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="csvFile" class="form-label">Select CSV File</label>
                            <input type="file" class="form-control" id="csvFile" name="file" accept=".csv" required>
                            <div class="form-text">Upload a CSV file with columns: sku, rating (0-5)</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="uploadBtn">
                            <i class="fa fa-upload"></i> Import
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Links Modal -->
    <div class="modal fade" id="ebay2EditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="ebay2EditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="ebay2SellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="ebay2BuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="ebay2SaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Sku Link LMP Modal (same as /ebay-tabulator-view; shared endpoints/table) --}}
    <div class="modal fade" id="skuLinkLmpModal" tabindex="-1" aria-labelledby="skuLinkLmpModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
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

    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'ebay2'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'ebay2'])
    @include('partials.ebay-cvr-price-rule', ['ebayCvrRulePart' => 'modals', 'ebayCvrRuleChannel' => 'ebay2'])
    @include('campaign.partials.ebay-dil-sbid-rule', [
        'part' => 'modal',
        'account' => 'eBay 2',
        'extended' => true,
        'listingWise' => true,
    ])
@include('market-places.partials.ebay-pmt-multibuy', ['pmtPart' => 'modals', 'pmtAccount' => 'ebay2', 'pmtSbidFallback' => true])
    @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'modal', 'ebayZeroSoldChannel' => 'ebay2'])

@endsection

    @section('script-bottom')
    @include('partials.lmp-missing-badge-script')
    @include('partials.price-gt-lmp-badge-script')
    @include('partials.price-lt80-lmp-badge-script')
    <script>
        // Cache bust: v2.1 - OPEN BOX items now included with base SKU lookup
        /** Stored in DB table channel_tabulator_column_settings (shared for all users). */
        const TABULATOR_COLUMN_CHANNEL = 'ebay2_tabulator';
        const TABULATOR_COLUMN_VISIBILITY_URL = '/tabulator-column-visibility';
        const EBAY2_CHANNEL_ADS_PCT = {{ (float) ($channelAdsPercent ?? 0) }};
        /** Take-home from marketplace_percentages (EbayTwo). Used when a row has no percentage. */
        const EBAY2_TAKEHOME = {{ (float) ($ebayTakeHome ?? 1) }};
        // S PRC is saved + pushed by the server (ebay:push-blue-prices every 10 min). The page only shows it.
        window.CH_STD_SERVER_OWNED = true;
        // A clearance SKU is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in both modes.
        window.CH_CLEARANCE_KEEPS_RULES = true;
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'ebay2'])
        @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
        @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'script', 'ebayZeroSoldChannel' => 'ebay2'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'ebay2'])
        @include('partials.ebay-cvr-price-rule', ['ebayCvrRulePart' => 'script', 'ebayCvrRuleChannel' => 'ebay2'])
        @include('campaign.partials.ebay-dil-sbid-rule', [
            'part' => 'script',
            'account' => 'eBay 2',
            'extended' => true,
            'listingWise' => true,
            'getUrl' => url('/ebay2/campaign-ads/dil-sbid-rule'),
            'saveUrl' => url('/ebay2/campaign-ads/dil-sbid-rule'),
            'applyUrl' => url('/ebay2/campaign-ads/push-selected'),
        ])
        $(function () {
@include('market-places.partials.ebay-pmt-multibuy', ['pmtPart' => 'script', 'pmtAccount' => 'ebay2', 'pmtSbidFallback' => true])
        });
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'script'])
        /** L30 units / sales from ebay2_order_metrics — same getData as /ebay2/daily-sales. */
        const ORDERS_L30_TOTAL_QTY = {{ (int) ($ordersL30TotalQty ?? 0) }};
        /** L30 Sales / GPFT% / GROI% from ebay2_order_metrics (fixed server values). */
        const ORDERS_L30_TOTAL_SALES = {{ (float) ($ordersL30TotalSales ?? 0) }};
        const ORDERS_L30_GPFT = {{ (float) ($ordersL30Gpft ?? 0) }};
        const ORDERS_L30_GROI = {{ (float) ($ordersL30Groi ?? 0) }};
        const ORDERS_L30_PFT = {{ (float) ($ordersL30Pft ?? 0) }};
        const ORDERS_L30_COGS = {{ (float) ($ordersL30Cogs ?? 0) }};
        const EBAY2_AD_SPEND = {{ (float) ($ebayAdSpend ?? 0) }};
        const ORDERS_L30_NROI = {{ (float) ($ordersL30Nroi ?? 0) }};

        /**
         * Net ROI — same shape as Amazon NROI / SNROI badge:
         *   (gross profit $ − ad spend $) / COGS × 100
         * where ad spend $ = price × Ads%/100 and COGS = LP.
         * @param {object} rowData
         * @param {string} priceKey  'eBay Price' for NROI, 'SPRICE' for SNROI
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
        function ebay2SgroiAtPrice(rowData, price) {
            const sprice = parseFloat(price);
            const lp = parseFloat(rowData && rowData.LP_productmaster);
            if (!(sprice > 0) || !(lp > 0)) return null;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const marginRaw = parseFloat(rowData.percentage);
            let margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY2_TAKEHOME;
            if (margin > 1) margin = margin / 100;
            if (!(margin > 0)) return null;
            return ((sprice * margin - lp - ship) / lp) * 100;
        }
        /** Same as Amazon: Dil below LMP stays Dil; cap only when Dil ≥ LMP and SNROI at LMP ≥ 20%; S PRC then = LMP (Std switch) or LMP × 0.98 (Sprc Dil switch). */
        function ebay2ShouldCapSpriceToLmp(rowData, sprice) {
            const lmp = ebayEffectiveLmp(rowData);
            const s = parseFloat(sprice);
            if (!(lmp > 0) || !(s > 0) || s + 0.0001 < lmp) return false;
            const sgroiAtLmp = ebay2SgroiAtPrice(rowData, lmp);
            if (sgroiAtLmp != null && sgroiAtLmp < 20) return false;
            return true;
        }
        function ebay2CapSpriceToLmp(rowData, sprice) {
            const s = parseFloat(sprice);
            if (!(s > 0)) return s;
            let out = +Number(s).toFixed(2);
            if (ebay2ShouldCapSpriceToLmp(rowData, s)) {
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
        function ebay2RawRuleSprice(rowData) {
            if (!rowData || rowData.is_parent_summary || rowData.is_parent_row) return 0;
            const raw = rowData.SPRICE_SERVER !== undefined ? rowData.SPRICE_SERVER : rowData.SPRICE;
            const n = Number(raw);
            return (isFinite(n) && n > 0) ? Math.round(n * 100) / 100 : 0;
        }
        /** The rule price before the LMP cap and the Std Prc maximum: Sprc Dil price (switch ON) or the Std prc vs dil price. 0 when none. */
        /** SKUs cleared with the Clear SPRICE button stay blank (no rule repaint) until reload or a rule switch (the switch script empties the Set). Upper-case SKU keys. */
        window.amzSpriceClearedSkus = window.amzSpriceClearedSkus || new Set();
        function ebay2SpriceIsCleared(rowData) {
            if (!rowData || !window.amzSpriceClearedSkus || window.amzSpriceClearedSkus.size === 0) return false;
            return window.amzSpriceClearedSkus.has(String(rowData['(Child) sku'] || '').trim().toUpperCase());
        }
        function ebay2LiveRuleSprice(rowData) {
            if (!rowData || rowData.is_parent_summary || rowData.is_parent_row || rowData.is_parent) return 0;
            if (ebay2SpriceIsCleared(rowData)) return 0;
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
        function ebay2DisplayedSprice(rowData) {
            const base = ebay2DisplayedSpriceBase(rowData);
            if (!rowData || rowData.is_parent_summary || rowData.is_parent_row || rowData.is_parent) return base;
            if (ebay2SpriceIsCleared(rowData)) return 0;
            // Both S PRC switches OFF: only the CVR Price Rule prices (off Std Prc). Other SKUs keep their saved S PRC.
            if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'none') {
                const onlyP = (typeof window.ebayCvrOnlyPrice === 'function') ? window.ebayCvrOnlyPrice(rowData, ebay2CapSpriceToLmp) : 0;
                return onlyP > 0 ? onlyP : base;
            }
            // CVR Price Rule (CVR Price Rule modal): its % comes off the S PRC the other rules made. S PRC, SGROI / SNROI, Push Prc
            // and the saved price all read this one number; a PARENT row averages its SKUs, so it follows. Server twin: EbayRuleSprice::price() -> EbayCvrPriceRule.
            try {
                const isClr = (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData));
                // Only on top of a live rule price (the saved S PRC is left alone while the rules are not loaded).
                if (!isClr && base > 0 && ebay2LiveRuleSprice(rowData) > 0 && typeof window.ebayCvrRuleApplyToPrice === 'function') {
                    const out = Number(window.ebayCvrRuleApplyToPrice(rowData, ebay2CvrRuleBase(rowData, base)));
                    if (isFinite(out) && out > 0) return Math.round(out * 100) / 100;
                }
            } catch (e) { /* no CVR Price Rule */ }
            return base;
        }
        /**
         * The price the CVR Price Rule takes its % off. Not bounded by LMP or Std Prc (same as Amazon / eBay 1): the rule's own price
         * before those caps. Server twin: EbayRuleSprice::price().
         */
        function ebay2CvrRuleBase(rowData, cappedBase) {
            if (typeof EBAY_CVR_V2 !== 'undefined' && EBAY_CVR_V2) {
                try {
                    const raw = Number(ebay2LiveRuleSprice(rowData));
                    if (isFinite(raw) && raw > 0) return Math.round(raw * 100) / 100;
                } catch (e) { /* use the capped base */ }
            }
            return cappedBase;
        }
        window.ebayCvrRuleBase = ebay2CvrRuleBase;
        /** S PRC before the CVR Price Rule (the rule's base). */
        function ebay2DisplayedSpriceBase(rowData) {
            const saved = ebay2RawRuleSprice(rowData);
            if (!rowData || rowData.is_parent_summary || rowData.is_parent_row || rowData.is_parent) return saved;
            try {
                const raw = ebay2LiveRuleSprice(rowData);
                if (raw > 0) {
                    const isClr = (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData));
                    const capped = isClr ? raw : Number(ebay2CapSpriceToLmp(rowData, raw));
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
            const saved = (typeof ebay2DisplayedSprice === 'function') ? ebay2DisplayedSprice(d) : (parseFloat(d.SPRICE) || 0);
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
                const stdLive = dilOn ? 0 : ((typeof ebay2LiveRuleSprice === 'function') ? ebay2LiveRuleSprice(d) : 0);
                const base = dilOn ? raw : (stdLive > 0 ? stdLive : saved);
                const n = dilOn ? '6' : '2';
                if (!(lmp > 0)) {
                    steps.push(ebayRuleStep('skip', n + ' · LMP cap', 'No LMP available, so no LMP cap.'));
                } else if (!(base > 0) || base + 0.0001 < lmp) {
                    steps.push(ebayRuleStep('skip', n + ' · LMP cap',
                        'Price ' + ebayRuleMoney(base) + ' is below LMP ' + ebayRuleMoney(lmp) + '. The price is kept.'));
                } else {
                    const sg = (typeof ebay2SgroiAtPrice === 'function') ? ebay2SgroiAtPrice(d, lmp) : null;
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
            const serverSaved = (typeof ebay2RawRuleSprice === 'function') ? ebay2RawRuleSprice(d) : 0;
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
            const saved = (typeof ebay2DisplayedSprice === 'function') ? ebay2DisplayedSprice(d) : (parseFloat(d.SPRICE) || 0);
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
                if (typeof window.updateEbay2Summary === 'function') window.updateEbay2Summary();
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
        function ebay2SpriceAmount(rowData) {
            return ebay2DisplayedSprice(rowData) || 0;
        }
        function ebay2ComputeNetRoi(rowData, priceKey) {
            if (!rowData) return null;
            const price = priceKey === 'SPRICE'
                ? ebay2SpriceAmount(rowData)
                : parseFloat(rowData[priceKey]);
            const lp = parseFloat(rowData.LP_productmaster);
            if (!isFinite(price) || price <= 0 || !isFinite(lp) || lp <= 0) return null;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const marginRaw = parseFloat(rowData.percentage);
            const margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY2_TAKEHOME;
            const adsFrac = (parseFloat(EBAY2_CHANNEL_ADS_PCT) || 0) / 100;
            const grossPft = (price * margin) - ship - lp;
            const adSpend = price * adsFrac;
            return ((grossPft - adSpend) / lp) * 100;
        }
        /** S GPFT / S GROI / SNROI / SNPFT use S PRC (SPRICE). */
        function ebay2ComputeSgpftFromSprice(rowData) {
            if (!rowData) return null;
            const price = ebay2SpriceAmount(rowData);
            if (!isFinite(price) || price <= 0) return null;
            const lp = parseFloat(rowData.LP_productmaster) || 0;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const marginRaw = parseFloat(rowData.percentage);
            const margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY2_TAKEHOME;
            return ((price * margin - ship - lp) / price) * 100;
        }
        function ebay2ComputeSgroiFromSprice(rowData) {
            if (!rowData) return null;
            if (typeof chPromoZeroSoldDisplayGroi === 'function') {
                const target = chPromoZeroSoldDisplayGroi(rowData);
                if (target != null) return target;
            }
            const price = ebay2SpriceAmount(rowData);
            const lp = parseFloat(rowData.LP_productmaster);
            if (!isFinite(price) || price <= 0 || !isFinite(lp) || lp <= 0) return null;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const marginRaw = parseFloat(rowData.percentage);
            const margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY2_TAKEHOME;
            return ((price * margin - lp - ship) / lp) * 100;
        }
        const EBAY2_DATA_JSON_URL = @json(url('/ebay2-data-json'));
        function ebay2ParseAjaxJson(text) {
            const raw = String(text == null ? '' : text);
            try {
                return JSON.parse(raw);
            } catch (e) {
                const msg = String((e && e.message) || '');
                const m = msg.match(/position\s+(\d+)/i);
                if (m) {
                    const pos = Number(m[1]);
                    if (pos > 0) {
                        try {
                            return JSON.parse(raw.slice(0, pos));
                        } catch (e2) { /* fall through */ }
                    }
                }
                throw e;
            }
        }
        function ebay2TableDataUrl() {
            return EBAY2_DATA_JSON_URL + (String(EBAY2_DATA_JSON_URL).indexOf('?') >= 0 ? '&' : '?') + '_=' + Date.now();
        }
        let skuMetricsChart = null;
        let currentSkuChartMetric = 'price'; // 'price' | 'cvr' | 'views' | 'l7_views' | 'rpt_clicks' | 'rpt_spend' | 'rpt_sales'
        let currentSku = null;
        let currentReportListingId = '';
        let skuChartFirstSeriesStats = null; // { values, median, dataMin, dataMax, valueFmt } for ref panel & plugins
        let table = null; // Global table reference

        /** Keep "Showing X–Y of Z rows" in sync with filtered/active set (same as eBay 1). */
        function ebay2UpdatePaginationCounter() {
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

        let decreaseModeActive = false; // Track decrease mode state
        let increaseModeActive = false; // Track increase mode state
        let samePriceModeActive = false;
        let targetSnroiModeActive = false; // S PRC solved so SNROI% = the entered %
        let targetSgroiModeActive = false; // S PRC solved so SGROI% = the entered %

        /**
         * S PRC that makes SNROI% or SGROI% equal `targetPct` (inverse of the SNROI% / SGROI% formulas on this page).
         *   SGROI: price = (LP × (1 + T/100) + ship) / margin
         *   SNROI: price = (LP × (1 + T/100) + ship) / (margin − Ads%/100)
         * margin = the row's take-home (`percentage`), else the eBay take-home. Returns 0 when LP is missing or it can't be solved.
         */
        function ebay2PriceForTargetRoi(rowData, targetPct, kind) {
            const t = parseFloat(targetPct);
            const lp = parseFloat(rowData && rowData.LP_productmaster);
            if (!isFinite(t) || !(lp > 0)) return 0;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const marginRaw = parseFloat(rowData.percentage);
            let margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY2_TAKEHOME;
            if (margin > 1) margin = margin / 100;
            const adsFrac = (kind === 'snroi') ? ((parseFloat(EBAY2_CHANNEL_ADS_PCT) || 0) / 100) : 0;
            const denom = margin - adsFrac;
            if (!(denom > 0)) return 0;
            const price = (lp * (1 + t / 100) + ship) / denom;
            return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
        }
        let selectedSkus = new Set(); // Track selected SKUs across all pages
        window.AnalyticsPricePush?.useGrid(selectedSkus, d => ebay2DisplayedSprice(d));

        function ebay2SafeRowUpdate(row, patch) {
            if (typeof window.chPushSafeRowUpdate === 'function') {
                window.chPushSafeRowUpdate(row, patch);
                return;
            }
            if (!patch || typeof patch !== 'object') return;
            try {
                const d = (row && typeof row.getData === 'function') ? row.getData() : null;
                if (d && typeof d === 'object') Object.assign(d, patch);
            } catch (e) { /* ignore */ }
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

        /** True when this listing exists on /ebay2/campaign-ads. */
        function ebay2HasCampaignAdsRow(data) {
            if (!data) return false;
            const flag = data.ca_has_ad_row;
            if (flag == 1 || flag === true || flag === '1') return true;
            if (flag == 0 || flag === false || flag === '0') return false;
            if (data.ca_suggested_bid != null && data.ca_suggested_bid !== '') return true;
            if (data.ca_bid_percentage != null && data.ca_bid_percentage !== '') return true;
            return String(data.ca_promote_with_ad || '').trim() !== '';
        }
        function ebay2CampaignBidValue(data, field) {
            const n = parseFloat(data && data[field]);
            return isFinite(n) && n > 0 ? n : 0;
        }
        function getCombinedSbid(row) {
            const listingKey = (typeof dilSbidListingKey === 'function') ? dilSbidListingKey(row) : '';
            if (!ebay2HasCampaignAdsRow(row) && !listingKey) {
                return { bid: 0, color: '#6c757d', skip: true, title: 'No bid on /ebay2/campaign-ads' };
            }
            if (typeof campaignSbid === 'function') return campaignSbid(row);
            return { bid: 0, color: '#6c757d', skip: true, title: 'No Dil vs SBid' };
        }

        /** Same tenth the C Bid and S Bid cells print. Matches /ebay2/campaign-ads. */
        function ebay2TabShownPercent(n) {
            return Math.round(Number(n) * 10) / 10;
        }

        /**
         * Running COST_PER_SALE listing with Dil vs SBid on and a real S Bid. Parent and variation SKUs share that listing bid.
         * While Ads Rule PMT is on it owns the bids (decided per parent), so no S Bid dot is shown.
         */
        function ebay2TabSbidResult(row) {
            if (typeof window.ebayPmtRuleOn === 'function' && window.ebayPmtRuleOn()) return null;
            if (!row || typeof dilSbidEnabled === 'undefined' || !dilSbidEnabled) return null;
            if (String(row.ca_funding_strategy || '') !== 'COST_PER_SALE') return null;
            if (String(row.ca_campaign_status || '').trim().toUpperCase() !== 'RUNNING') return null;
            const res = getCombinedSbid(row);
            if (!res || res.skip || res.off || !(res.bid > 0)) return null;
            return res;
        }

        /** Green when C Bid matches S Bid, yellow when it is still waiting. Null outside that rule. */
        function ebay2TabBidSync(row) {
            const res = ebay2TabSbidResult(row);
            if (!res) return null;
            const live = parseFloat(row.ca_bid_percentage);
            const liveOk = isFinite(live) && live > 0;
            const want = Number(res.bid).toFixed(1);
            const liveText = liveOk ? live.toFixed(1) + '%' : 'empty';
            if (liveOk && ebay2TabShownPercent(live) === ebay2TabShownPercent(res.bid)) {
                return { color: 'green', tip: 'Updated — C Bid matches S Bid ' + want + '%' };
            }
            return { color: 'yellow', tip: 'Pending — S Bid ' + want + '% does not match C Bid ' + liveText };
        }

        /** Same alert as /ebay2/campaign-ads: red only after a failed push. A pending gap stays the yellow dot. */
        function ebay2TabBidAlertText(row) {
            const sync = ebay2TabBidSync(row);
            if (!sync || sync.color !== 'red') return '';
            return 'S Bid: ' + sync.tip;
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
            if (isEbay2TabulatorParentRow(row)) return '';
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
            if (isEbay2TabulatorParentRow(row)) return '';
            const rowSku = rowSkuForLinkLmp(row);
            if (!rowSku) return '';
            return `<div class="d-flex align-items-center justify-content-center py-1">
                <button type="button" class="btn btn-sm btn-outline-primary sku-link-lmp-add-btn" title="Link another SKU" style="padding:2px 8px;" data-sku="${escapeHtmlAttr(rowSku)}"><i class="fas fa-plus"></i></button>
            </div>`;
        }

        function applyAffectedLinkedSkuRows(affected) {
            if (!table || !Array.isArray(affected)) return;
            const bySku = {};
            affected.forEach(function (item) { if (item?.sku) bySku[item.sku] = item.linked_lmp_skus || []; });
            table.getRows().forEach(function (row) {
                const data = row.getData();
                const sku = rowSkuForLinkLmp(data);
                if (!Object.prototype.hasOwnProperty.call(bySku, sku)) return;
                row.update({ linked_lmp_skus: bySku[sku] });
            });
            // Re-fetch /ebay2-data so LMP recomputes across the linked group
            table.replaceData(ebay2TableDataUrl());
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

        // Wire up the Sku Link LMP modal controls once the DOM is ready.
        $(function () {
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
                document.querySelectorAll('.sku-link-lmp-suggestion-cb').forEach(function (cb) { if (cb.value === btn.dataset.sku) cb.checked = false; });
                updateLinkedSkuSelectedSummary();
            });
            document.getElementById('sku-link-lmp-save-btn')?.addEventListener('click', function () { saveLinkedSkuFromModal(); });
        });

        // Badge filter state variables
        let zeroSoldFilterActive = false;
        let moreSoldFilterActive = false;
        let blueTriangleFilterActive = false;
        let redTriangleFilterActive = false;
        let lmpMissingFilterActive = false;
        let priceLt80LmpFilterActive = false;
        let endedListingFilterActive = false;

        function rowEbay2StockQty(data) {
            return parseFloat(data['E Stock'] || 0) || 0;
        }
        function isEbay2TabulatorParentRow(data) {
            if (!data) return false;
            if (data.is_parent_summary || data.is_parent_row || data.is_parent) return true;
            // Child SKUs have Parent = "PARENT GSTOOL I" — that is the parent name, not a parent row.
            // Do not use isPmParentRowData here: it treats Parent containing "PARENT" as a parent row
            // and blanked the LMP column (avg of "children" that never matched).
            const sku = String(data['(Child) sku'] || data.SKU || data.sku || '').toUpperCase();
            return sku.indexOf('PARENT') !== -1;
        }
        /** Listing already has a live promoted ad (running, paused, in campaign, or C BID set). */
        function ebay2AdsAlreadyRunning(data) {
            if (!data) return false;
            const runningFlag = data.ca_ads_running;
            if (runningFlag == 1 || runningFlag === true || runningFlag === '1') return true;
            const status = String(data.ca_campaign_status || '').toUpperCase();
            if (status === 'RUNNING' || status === 'PAUSED' || status === 'SYSTEM_PAUSED') return true;
            if (status === 'ENDED' || status === 'INACTIVE') return false;
            const promote = String(data.ca_promote_with_ad || '').toUpperCase();
            if (promote === 'AD_ALREADY_CREATED') return true;
            const bid = parseFloat(data.ca_bid_percentage);
            return isFinite(bid) && bid > 0;
        }
        /** INV > 0, E L30 sold ≤ 0, and no ad already running. Parent rows are excluded. */
        function ebay2NeedsAds(data) {
            if (!data || isEbay2TabulatorParentRow(data)) return false;
            if (ebay2AdsAlreadyRunning(data)) return false;
            const inv = parseFloat(data.INV) || 0;
            const sold = parseFloat(data['eBay L30']) || 0;
            return inv > 0 && sold <= 0;
        }
        /** Child rows with E Stock > 0 — Views / CVR / L7 badges (ignore table filters). */
        function ebay2ListingViewsScopeRows() {
            const source = (allTableData && allTableData.length)
                ? allTableData
                : (table && typeof table.getData === 'function' ? table.getData() : []);
            return source.filter(function(row) {
                return !isEbay2TabulatorParentRow(row) && (parseFloat(row['E Stock'] || 0) || 0) > 0;
            });
        }
        /** Slice the full dataset for ALL / Parents / SKU so PARENT rows cannot leak through SKU view. */
        function ebay2RowsForViewMode(viewMode, rows) {
            const list = Array.isArray(rows) ? rows : [];
            if (viewMode === 'sku') {
                return list.filter(function(d) { return !isEbay2TabulatorParentRow(d); });
            }
            if (viewMode === 'parent') {
                return list.filter(function(d) { return isEbay2TabulatorParentRow(d); });
            }
            return list;
        }
        function ebay2RowSpriceForAlert(data) {
            const sku = String((data && (data['(Child) sku'] || data.sku)) || '');
            if (!sku || sku.toUpperCase().indexOf('PARENT') !== -1) return 0;
            if (data && (data.is_parent_summary || data.is_parent_row)) return 0;
            if (typeof ebay2DisplayedSprice === 'function') {
                const shown = ebay2DisplayedSprice(data);
                if (shown > 0) return shown;
            }
            if (typeof chPromoSavedOrLiveSprice === 'function') {
                return chPromoSavedOrLiveSprice(data) || 0;
            }
            return parseFloat(data && (data.SPRICE != null ? data.SPRICE : data.sprice)) || 0;
        }
        function ebay2HasBlueTriangle(data) {
            if (isEbay2TabulatorParentRow(data)) return false;
            if (!(Number(String(data && data.INV != null ? data.INV : '').replace(/[,\s\u00A0]/g, '')) > 0)) return false;
            if (ebay2IsEndedListing(data)) return false;
            // Live rule price (same as the S PRC cell), so a rule change moves the badge at once like Amazon.
            // The server saves the same price right after the change, and the blue push sends the saved one.
            let sprice = Number(ebay2DisplayedSprice(data)) || 0;
            if (!(sprice > 0)) {
                sprice = (data.SPRICE_SERVER !== undefined)
                    ? (Number(data.SPRICE_SERVER) || 0)
                    : ebay2RowSpriceForAlert(data);
            }
            const price = parseFloat(data['eBay Price']) || 0;
            return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
        }
        window.ebay2HasBlueTriangle = ebay2HasBlueTriangle;
        window.ebay2DisplayedSprice = ebay2DisplayedSprice;
        window.ebayDisplayedSpriceBase = ebay2DisplayedSpriceBase;
        window.ebayCvrOnlyRowPrice = function(d) { return (typeof window.ebayCvrOnlyPrice === 'function') ? window.ebayCvrOnlyPrice(d, ebay2CapSpriceToLmp) : 0; };
        function ebay2IsEndedListing(data) {
            if (!data) return false;
            const sku = String(data['(Child) sku'] || data.sku || '').trim();
            if (!sku || sku.toUpperCase().indexOf('PARENT') !== -1) return false;
            if (data.is_parent_summary || data.is_parent_row) return false;
            if (typeof chPromoIsEndedListing === 'function') return chPromoIsEndedListing(data);
            if (data.listing_ended === true || data.listing_ended === 1 || data.listing_ended === '1') return true;
            const raw = String(data.listing_status || '').trim().toUpperCase();
            return raw === 'ENDED' || raw === 'INACTIVE' || raw === 'UNSOLD'
                || raw === 'COMPLETED' || raw === 'SOLD';
        }
        let ebay2EndedPullInFlight = false;
        let ebay2EndedPullDone = false;
        function ebay2PullEndedListings(force) {
            if (ebay2EndedPullInFlight) return;
            if (!force && ebay2EndedPullDone) return;
            ebay2EndedPullInFlight = true;
            const $badge = $('#ebay2-ended-listing-badge');
            const prevHtml = $badge.html();
            $badge.css('opacity', 0.7);
            $.ajax({
                url: '/ebay2-pull-ended-listings',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    'Accept': 'application/json'
                },
                data: { _token: $('meta[name="csrf-token"]').attr('content') }
            }).done(function(res) {
                ebay2EndedPullDone = true;
                const n = (res && res.pulled) ? parseInt(res.pulled, 10) : 0;
                if (n > 0 && table && typeof table.replaceData === 'function') {
                    table.replaceData(ebay2TableDataUrl());
                    if (typeof showToast === 'function') {
                        showToast('Pulled ' + n + ' relisted SKU(s) with a new item ID', 'success');
                    }
                }
            }).fail(function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.error) || 'Could not pull relisted ended listings';
                if (typeof showToast === 'function') showToast(msg, 'error');
            }).always(function() {
                ebay2EndedPullInFlight = false;
                $badge.css('opacity', 1);
                if (!$badge.html()) $badge.html(prevHtml);
            });
        }
        function ebay2HasRedTriangle(data) {
            if (isEbay2TabulatorParentRow(data)) return false;
            const sprice = ebay2RowSpriceForAlert(data);
            if (window.SpriceLmpCap) return SpriceLmpCap.hasAlert(data, sprice);
            const lmp = (window.LmpIgnore && typeof LmpIgnore.effectiveLmp === 'function')
                ? LmpIgnore.effectiveLmp(data)
                : (parseFloat(data.lmp_price) || 0);
            return sprice > 0 && lmp > 0 && sprice + 0.0001 >= lmp;
        }
        function syncEbay2TriangleBadgeState() {
            $('#ebay2-blue-triangle-badge').css({
                outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: blueTriangleFilterActive ? '2px' : ''
            });
            $('#ebay2-red-triangle-badge').css({
                outline: redTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: redTriangleFilterActive ? '2px' : ''
            });
            $('#ebay2-lmp-missing-badge').css({
                outline: lmpMissingFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: lmpMissingFilterActive ? '2px' : ''
            });
            $('#ebay2-purple-triangle-badge').css({
                outline: priceLt80LmpFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: priceLt80LmpFilterActive ? '2px' : ''
            });
            $('#ebay2-ended-listing-badge').css({
                outline: endedListingFilterActive ? '3px solid #0d6efd' : '',
                outlineOffset: endedListingFilterActive ? '2px' : ''
            });
        }
        function ebay2NormalizeParentKey(val) {
            return String(val || '').trim().replace(/^PARENT\s+/i, '').trim();
        }
        function ebay2ParentKeyFromRow(row) {
            if (!row) return '';
            const fromParent = ebay2NormalizeParentKey(row.Parent);
            const sku = String(row['(Child) sku'] || '').trim();
            if (sku.toUpperCase().includes('PARENT')) {
                return fromParent || ebay2NormalizeParentKey(sku);
            }
            return fromParent;
        }
        /** ALL view: parent row, then that family's child SKUs, families A–Z. */
        function ebay2StampAllOrder(rows) {
            (rows || []).forEach(function(d) {
                if (!d) return;
                const group = ebay2ParentKeyFromRow(d).toUpperCase();
                const kind = isEbay2TabulatorParentRow(d) ? '0' : '1';
                const sku = String(d['(Child) sku'] || d.sku || '').toUpperCase();
                d._ebay2_all_ord = group + '|' + kind + '|' + sku;
            });
        }
        // Toast notification function
        function showToast(a, b) {
            let type, message;
            if (['success', 'error', 'info', 'warning'].indexOf(String(a)) !== -1 && typeof b === 'string') {
                type = a;
                message = b;
            } else {
                message = a;
                type = b || 'info';
            }
            const toastContainer = document.querySelector('.toast-container');
            if (!toastContainer) return;
            
            const toast = document.createElement('div');
            toast.className = `toast align-items-center text-white bg-${type === 'error' ? 'danger' : type === 'success' ? 'success' : type === 'warning' ? 'warning' : 'info'} border-0`;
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
            const bsToast = new bootstrap.Toast(toast);
            bsToast.show();
            toast.addEventListener('hidden.bs.toast', () => toast.remove());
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

        function ebay2FamilyKey(d) {
            if (!d) return '';
            const sku = String(d['(Child) sku'] || d.sku || '').trim();
            if (sku.toUpperCase().indexOf('PARENT') !== -1) {
                return sku.replace(/^PARENT\s+/i, '').trim().toUpperCase();
            }
            return String(d.Parent || '').replace(/^PARENT\s+/i, '').trim().toUpperCase();
        }

        /** Apply STANDARD_PRICE to a SKU row + LMP siblings (or the whole family if Std was edited on a parent). */
        function applyEbayStandardPriceToLinkedRows(sku, std, appliedSkus) {
            if (typeof table === 'undefined' || !table) return null;
            const target = String(sku || '').trim().toUpperCase();
            const expandFamily = target.indexOf('PARENT') !== -1;
            const targetFamily = target.replace(/^PARENT\s+/i, '').trim();
            const appliedSet = new Set(
                (Array.isArray(appliedSkus) ? appliedSkus : [])
                    .map(function(s) { return String(s || '').trim().toUpperCase(); })
                    .filter(Boolean)
            );
            if (target) appliedSet.add(target);

            let primaryRow = null;
            const seen = new Set();
            function walk(r) {
                if (!r || seen.has(r) || typeof r.getData !== 'function') return;
                seen.add(r);
                const d = r.getData();
                if (d) {
                    const rowSku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim();
                    if (rowSku) {
                        const rowKey = rowSku.toUpperCase();
                        const isParent = typeof isEbay2TabulatorParentRow === 'function'
                            ? isEbay2TabulatorParentRow(d)
                            : !!(d.is_parent_summary || d.is_parent_row);
                        const linked = Array.isArray(d.linked_lmp_skus) ? d.linked_lmp_skus : [];
                        const sameFamily = targetFamily && ebay2FamilyKey(d) === targetFamily;
                        const inGroup = appliedSet.has(rowKey)
                            || linked.some(function(s) { return String(s || '').trim().toUpperCase() === target; })
                            || (target && rowKey === target)
                            || (expandFamily && !isParent && sameFamily);
                        if (inGroup) {
                            r.update({ STANDARD_PRICE: std });
                            if (!isParent && typeof applyChannelSpriceFromStdChange === 'function') {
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
            let roots = [];
            try { roots = table.getRows() || []; } catch (e) { roots = []; }
            if (!roots.length) {
                try { roots = table.getRows('active') || []; } catch (e) { roots = []; }
            }
            roots.forEach(walk);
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

        // Format helper for SKU chart Price series (matches /ebay-tabulator-view)
        function skuChartFmtVal(v) {
            return '$' + (Number(v) === v && v % 1 !== 0 ? v.toFixed(2) : Math.round(v).toLocaleString('en-US'));
        }

        // SKU-specific chart (layout/plugins match /ebay-tabulator-view: ref panel, median line, value labels)
        function initSkuMetricsChart() {
            const canvas = document.getElementById('skuMetricsChart');
            if (!canvas || typeof Chart === 'undefined') {
                return;
            }
            const ctx = canvas.getContext('2d');

            const medianLinePlugin = {
                id: 'skuMedianLine',
                afterDraw(chart) {
                    if (!skuChartFirstSeriesStats || skuChartFirstSeriesStats.median === undefined) return;
                    const yScale = chart.scales.y;
                    const xScale = chart.scales.x;
                    const c = chart.ctx;
                    const yPixel = yScale.getPixelForValue(skuChartFirstSeriesStats.median);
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
                id: 'skuValueLabels',
                afterDatasetsDraw(chart) {
                    if (!chart.data.datasets.length) return;
                    const dataset = chart.data.datasets[0];
                    const meta = chart.getDatasetMeta(0);
                    const c = chart.ctx;
                    const valueFmt = (skuChartFirstSeriesStats && skuChartFirstSeriesStats.valueFmt) ? skuChartFirstSeriesStats.valueFmt : skuChartFmtVal;
                    const angle = -40 * Math.PI / 180; // diagonal so labels don't collide
                    meta.data.forEach((point, i) => {
                        const val = dataset.data[i];
                        if (val == null || !point) return;
                        const txt = String(valueFmt(val));
                        c.save();
                        c.font = 'bold 11px Inter, system-ui, sans-serif';
                        c.fillStyle = '#000000';
                        c.strokeStyle = 'rgba(255,255,255,0.95)';
                        c.lineWidth = 3;
                        c.lineJoin = 'round';
                        c.textAlign = 'left';
                        c.textBaseline = 'middle';
                        c.translate(point.x + 2, point.y - 10);
                        c.rotate(angle);
                        c.strokeText(txt, 0, 0);
                        c.fillText(txt, 0, 0);
                        c.restore();
                    });
                }
            };

            skuMetricsChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: [],
                    datasets: [{
                        label: 'Price (USD)',
                        data: [],
                        borderColor: '#adb5bd',
                        backgroundColor: 'rgba(108,117,125,0.08)',
                        borderWidth: 1.5,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        yAxisID: 'y',
                        tension: 0.3,
                        fill: true
                    }]
                },
                plugins: [medianLinePlugin, valueLabelsPlugin],
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 36, left: 4, right: 14, bottom: 2 } },
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        title: { display: false },
                        tooltip: {
                            enabled: true,
                            mode: 'index',
                            intersect: false,
                            titleFont: { size: 10 },
                            bodyFont: { size: 10 },
                            padding: 6,
                            callbacks: {
                                label: function(context) {
                                    return 'Price: ' + skuChartFmtVal(context.parsed.y || 0);
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            ticks: { maxRotation: 45, minRotation: 45, autoSkip: true, maxTicksLimit: 30, font: { size: 8 } }
                        },
                        y: {
                            type: 'linear',
                            display: true,
                            position: 'left',
                            beginAtZero: true,
                            ticks: {
                                font: { size: 9 },
                                callback: function(v) {
                                    return '$' + (Number(v) === v && v % 1 !== 0 ? v.toFixed(2) : Math.round(v).toLocaleString('en-US'));
                                }
                            }
                        }
                    }
                }
            });
        }

        function ebay2ParentAvgHtml(row, read, money) {
            if (typeof chStdIsParentRow !== 'function' || !chStdIsParentRow(row)) return null;
            if (typeof chStdFamilyAvg !== 'function') return '';
            const avg = chStdFamilyAvg(row, read);
            if (avg === null || !isFinite(avg)) return '';
            const n = (typeof chStdFamilyKids === 'function') ? chStdFamilyKids(row).length : 0;
            const text = money ? ('$' + Number(avg).toFixed(2)) : (Math.round(avg) + '%');
            return '<span style="font-weight:600;" title="Average of ' + n + ' SKUs">' + text + '</span>';
        }
        function ebay2ParentSumHtml(row, field, money) {
            if (typeof chStdIsParentRow !== 'function' || !chStdIsParentRow(row)) return null;
            if (typeof chStdFamilySum !== 'function') return '';
            const sum = chStdFamilySum(row, function(d) { return parseFloat(d[field]); });
            if (sum === null || !isFinite(sum)) return '';
            const n = (typeof chStdFamilyKids === 'function') ? chStdFamilyKids(row).length : 0;
            const text = money ? ('$' + Number(sum).toFixed(2)) : Math.round(sum).toLocaleString('en-US');
            return '<span style="font-weight:600;" title="Sum of ' + n + ' SKUs">' + text + '</span>';
        }
        function ebayRptHistCell(rowData, field, prevField, dateField, metric, money) {
            if (!rowData || rowData.is_parent_summary || rowData.is_parent_row) return '';
            const sku = rowData['(Child) sku'] || '';
            if (!sku || String(sku).toUpperCase().indexOf('PARENT') !== -1) return '';
            const raw = rowData[field];
            const has = raw !== null && raw !== undefined && raw !== '' && isFinite(parseFloat(raw));
            if (!has) return '<span class="text-muted">—</span>';
            const amount = parseFloat(raw);
            const prevRaw = rowData[prevField];
            const hasPrev = prevRaw !== null && prevRaw !== undefined && prevRaw !== '' && isFinite(parseFloat(prevRaw));
            const prev = hasPrev ? parseFloat(prevRaw) : null;
            const prevDate = String(rowData[dateField] || '');
            const prevWhen = prevDate || 'the prior 7 days';
            const fmt = function(n) {
                return money ? ('$' + Number(n).toFixed(2)) : Math.round(Number(n)).toLocaleString('en-US');
            };
            let dotColor = '#6c757d';
            let dotTip = hasPrev ? ('Same as ' + prevWhen + ' (' + fmt(prev) + ')') : 'No prior 7 days yet';
            if (hasPrev && amount > prev) {
                dotColor = '#28a745';
                dotTip = 'Up vs ' + prevWhen + ' (' + fmt(prev) + ')';
            } else if (hasPrev && amount < prev) {
                dotColor = '#a00211';
                dotTip = 'Down vs ' + prevWhen + ' (' + fmt(prev) + ')';
            }
            const skuAttr = String(sku).replace(/"/g, '&quot;');
            const listingAttr = String(rowData.eBay_item_id || rowData.listing_id || '').replace(/"/g, '&quot;');
            const tipAttr = String(dotTip).replace(/"/g, '&quot;');
            const label = metric === 'rpt_spend' ? 'Spend' : (metric === 'rpt_sales' ? 'Sales' : 'Clicks');
            const range = rowData.rpt_range ? ('Last 7 days ' + rowData.rpt_range) : 'Last 7 days';
            const dotBtn = `<button type="button" class="btn btn-sm p-0 view-sku-chart align-middle" data-sku="${skuAttr}" data-listing="${listingAttr}" data-metric="${metric}" title="${tipAttr} — click for ${label} history" style="border: none; background: none; cursor: pointer; padding: 0 2px; line-height: 1; vertical-align: middle;"><span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: ${dotColor};"></span></button>`;
            return `<span style="white-space: nowrap; display: inline-flex; align-items: center; gap: 2px;"><span class="view-sku-chart" data-sku="${skuAttr}" data-listing="${listingAttr}" data-metric="${metric}" title="${range}. Click for daily history." style="font-weight: 600; cursor: pointer;">${fmt(amount)}</span>${dotBtn}</span>`;
        }

        function loadSkuMetricsData(sku, days = 30) {
            if (typeof Chart === 'undefined') {
                if (typeof loadChartJs === 'function') {
                    loadChartJs().then(function() { loadSkuMetricsData(sku, days); });
                }
                return;
            }
            if (!skuMetricsChart) initSkuMetricsChart();
            if (!skuMetricsChart) return;
            $('#skuChartLoading').show();
            $('#skuChartContainer').hide();
            $('#chart-no-data-message').hide();
            const daysNum = days === 0 || days === '0' ? 0 : (parseInt(days, 10) || 30);
            const isRptMetric = String(currentSkuChartMetric).indexOf('rpt_') === 0;
            const historyUrl = isRptMetric
                ? `/ebay2/listing-report-history?days=${daysNum}&listing_id=${encodeURIComponent(currentReportListingId)}`
                : `/ebay2-metrics-history?days=${daysNum}&sku=${encodeURIComponent(sku)}`;
            fetch(historyUrl)
                .then(response => {
                    if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
                    return response.json();
                })
                .then(data => {
                    $('#skuChartLoading').hide();
                    if (!skuMetricsChart) return;

                    function setSkuRefCol(dsIdx, high, med, low, fmt) {
                        const refRed = '#dc3545', refGray = '#6c757d', refGreen = '#198754';
                        const hEl = document.getElementById('skuCol' + dsIdx + 'High');
                        const mEl = document.getElementById('skuCol' + dsIdx + 'Med');
                        const lEl = document.getElementById('skuCol' + dsIdx + 'Low');
                        if (hEl) { hEl.textContent = fmt(high); hEl.style.color = high === 0 ? refGreen : high > 0 ? refRed : refGray; }
                        if (mEl) { mEl.textContent = fmt(med); mEl.style.color = med === 0 ? refGreen : med > 0 ? refRed : refGray; }
                        if (lEl) { lEl.textContent = fmt(low); lEl.style.color = low === 0 ? refGreen : low > 0 ? refRed : refGray; }
                    }
                    function statsForArr(arr) {
                        const valid = arr.filter(v => v != null && !isNaN(v));
                        if (valid.length === 0) return { min: 0, max: 0, median: 0 };
                        const min = Math.min(...valid);
                        const max = Math.max(...valid);
                        const sorted = [...valid].sort((a, b) => a - b);
                        const mid = Math.floor(sorted.length / 2);
                        const median = sorted.length % 2 !== 0 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
                        return { min, max, median };
                    }
                    function clearRefPanel() {
                        skuChartFirstSeriesStats = null;
                        ['skuCol0High', 'skuCol0Med', 'skuCol0Low'].forEach(function(id) {
                            const el = document.getElementById(id);
                            if (el) el.textContent = '-';
                        });
                    }

                    if (!data || data.length === 0) {
                        clearRefPanel();
                        skuMetricsChart.data.labels = [];
                        skuMetricsChart.data.datasets.forEach(dataset => { dataset.data = []; });
                        skuMetricsChart.update('active');
                        $('#chart-no-data-message').show();
                        return;
                    }

                    const isCvr = currentSkuChartMetric === 'cvr';
                    const isViews = currentSkuChartMetric === 'views';
                    const isL7 = currentSkuChartMetric === 'l7_views';
                    const isRptClicks = currentSkuChartMetric === 'rpt_clicks';
                    const isRptSpend = currentSkuChartMetric === 'rpt_spend';
                    const isRptSales = currentSkuChartMetric === 'rpt_sales';
                    const intFmt = v => Math.round(Number(v) || 0).toLocaleString('en-US');
                    const cvrFmt = v => (Number(v) === v ? Number(v).toFixed(1) : v) + '%';
                    let labels;
                    let values;
                    if (isRptClicks || isRptSpend || isRptSales) {
                        const valueField = isRptClicks ? 'clicks' : (isRptSpend ? 'spend' : 'sales');
                        const mapped = data.map(function(d) {
                            const raw = d[valueField];
                            const has = raw !== null && raw !== undefined && raw !== '';
                            return {
                                date: d.date_formatted || d.date || '',
                                value: has ? Number(raw) : null
                            };
                        }).filter(function(d) {
                            return d.date && d.value != null && isFinite(d.value);
                        });
                        labels = mapped.map(function(d) { return d.date; });
                        values = mapped.map(function(d) { return d.value; });
                    } else {
                        labels = data.map(d => d.date_formatted || d.date || '');
                        values = isCvr
                            ? data.map(d => Number(d.cvr_percent) || 0)
                            : isViews
                                ? data.map(d => Number(d.views) || 0)
                                : isL7
                                    ? data.map(d => Number(d.l7_views) || 0)
                                    : data.map(d => Number(d.price) || 0);
                    }

                    const refLabels = { cvr: 'CVR%', views: 'L30 View', l7_views: 'L7 View', rpt_clicks: 'Clicks', rpt_spend: 'Spend', rpt_sales: 'Sales' };
                    const refLabelText = refLabels[currentSkuChartMetric] || 'Price';
                    const refColors = { cvr: '#008000', views: '#0000FF', l7_views: '#0dcaf0', rpt_clicks: '#0d6efd', rpt_spend: '#ef4444', rpt_sales: '#198754' };
                    const bgColors = { cvr: 'rgba(0, 128, 0, 0.1)', views: 'rgba(0, 0, 255, 0.1)', l7_views: 'rgba(13, 202, 240, 0.1)', rpt_clicks: 'rgba(13,110,253,0.12)', rpt_spend: 'rgba(239,68,68,0.12)', rpt_sales: 'rgba(25,135,84,0.12)' };
                    const refDotEl = document.getElementById('skuChartRefDot');
                    const refLabelEl = document.getElementById('skuChartRefLabel');
                    if (refLabelEl) refLabelEl.textContent = refLabelText;
                    if (refDotEl) refDotEl.style.background = refColors[currentSkuChartMetric] || '#adb5bd';

                    skuMetricsChart.data.labels = labels;
                    skuMetricsChart.data.datasets[0].data = values;
                    skuMetricsChart.data.datasets[0].label = refLabelText + ((currentSkuChartMetric === 'price' || isRptSpend) ? ' (USD)' : '');
                    skuMetricsChart.data.datasets[0].borderColor = refColors[currentSkuChartMetric] || '#adb5bd';
                    skuMetricsChart.data.datasets[0].backgroundColor = bgColors[currentSkuChartMetric] || 'rgba(108,117,125,0.08)';

                    const refFmt = isCvr ? cvrFmt : (isViews || isL7 || isRptClicks || isRptSales) ? intFmt : skuChartFmtVal;
                    if (skuMetricsChart.options.scales && skuMetricsChart.options.scales.y) {
                        if (isCvr) skuMetricsChart.options.scales.y.ticks.callback = function(v) { return Number(v).toFixed(0) + '%'; };
                        else if (isViews || isL7 || isRptClicks || isRptSales) skuMetricsChart.options.scales.y.ticks.callback = function(v) { return Math.round(v).toLocaleString('en-US'); };
                        else skuMetricsChart.options.scales.y.ticks.callback = function(v) { return '$' + (Number(v) === v && v % 1 !== 0 ? v.toFixed(2) : Math.round(v).toLocaleString('en-US')); };
                    }
                    if (skuMetricsChart.options.plugins && skuMetricsChart.options.plugins.tooltip && skuMetricsChart.options.plugins.tooltip.callbacks) {
                        if (isCvr) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'CVR%: ' + (context.parsed.y != null ? (Number(context.parsed.y).toFixed(1) + '%') : '-'); };
                        else if (isRptClicks) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'Clicks: ' + (context.parsed.y != null ? intFmt(context.parsed.y) : '-'); };
                        else if (isRptSpend) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'Spend: ' + skuChartFmtVal(context.parsed.y || 0); };
                        else if (isRptSales) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'Sales: ' + (context.parsed.y != null ? intFmt(context.parsed.y) : '-'); };
                        else if (isViews) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'L30 View: ' + (context.parsed.y != null ? intFmt(context.parsed.y) : '-'); };
                        else if (isL7) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'L7 View: ' + (context.parsed.y != null ? intFmt(context.parsed.y) : '-'); };
                        else skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'Price: ' + skuChartFmtVal(context.parsed.y || 0); };
                    }

                    const s0 = statsForArr(values);
                    setSkuRefCol(0, s0.max, s0.median, s0.min, refFmt);

                    const refRed = '#dc3545';
                    const refGray = '#6c757d';
                    const dotColors = values.map((v, i) => {
                        if (i === 0) return refGray;
                        return v > values[i - 1] ? '#28a745' : v < values[i - 1] ? refRed : refGray;
                    });
                    skuChartFirstSeriesStats = { values, median: s0.median, dataMin: s0.min, dataMax: s0.max, dotColors, valueFmt: refFmt };
                    skuMetricsChart.data.datasets[0].pointBackgroundColor = dotColors;
                    skuMetricsChart.data.datasets[0].pointBorderColor = dotColors;
                    skuMetricsChart.data.datasets[0].pointBorderWidth = 1.5;

                    $('#skuChartContainer').show();
                    skuMetricsChart.update('active');
                })
                .catch(error => {
                    $('#skuChartLoading').hide();
                    skuChartFirstSeriesStats = null;
                    ['skuCol0High', 'skuCol0Med', 'skuCol0Low'].forEach(function(id) {
                        const el = document.getElementById(id);
                        if (el) el.textContent = '-';
                    });
                    $('#chart-no-data-message').show();
                    console.error('Error loading SKU metrics data:', error);
                });
        }

        $(document).ready(function() {
            const lmpModalEl = document.getElementById('lmpModal');
            if (lmpModalEl) {
                lmpModalEl.addEventListener('hidden.bs.modal', cleanupLmpModalBackdrop);
            }

            // ---- Edit Links (Buyer / Seller) ----
            function ebay2LinksNotify(msg, type) {
                type = type || 'info';
                var bg = type === 'success' ? 'bg-success' : (type === 'error' || type === 'danger' ? 'bg-danger' : 'bg-info');
                var $c = $('.toast-container');
                if (!$c.length) {
                    $c = $('<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index:1090;"></div>').appendTo('body');
                }
                var $t = $('<div class="toast align-items-center text-white ' + bg + ' border-0" role="alert"><div class="d-flex"><div class="toast-body">' + msg + '</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div></div>');
                $c.append($t);
                var bsT = new bootstrap.Toast($t[0]);
                bsT.show();
                setTimeout(function() { $t.remove(); }, 5000);
            }

            let ebay2EditLinksRow = null;
            window.openEbay2EditLinksModal = function(row) {
                ebay2EditLinksRow = row;
                const d = row.getData();
                $('#ebay2EditLinksSku').text(d['(Child) sku'] || '');
                $('#ebay2SellerLinkInput').val(d['S Link'] || '');
                $('#ebay2BuyerLinkInput').val(d['B Link'] || '');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('ebay2EditLinksModal')).show();
            };

            $('#ebay2SaveLinksBtn').on('click', function() {
                if (!ebay2EditLinksRow) return;
                const sku = ebay2EditLinksRow.getData()['(Child) sku'];
                const sellerLink = $('#ebay2SellerLinkInput').val().trim();
                const buyerLink = $('#ebay2BuyerLinkInput').val().trim();
                const $btn = $(this);
                $btn.prop('disabled', true).text('Saving...');
                $.ajax({
                    url: '/ebay2/save-links',
                    method: 'POST',
                    data: {
                        _token: $('meta[name="csrf-token"]').attr('content'),
                        sku: sku,
                        seller_link: sellerLink,
                        buyer_link: buyerLink
                    },
                    success: function(res) {
                        if (res && res.success) {
                            ebay2EditLinksRow.update({
                                'S Link': res.seller_link || '',
                                'B Link': res.buyer_link || ''
                            }).then(function() {
                                ebay2EditLinksRow.reformat();
                            }).catch(function() {
                                ebay2EditLinksRow.reformat();
                            });
                            ebay2LinksNotify('Links saved successfully', 'success');
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('ebay2EditLinksModal')).hide();
                        } else {
                            ebay2LinksNotify((res && res.message) || 'Failed to save links', 'error');
                        }
                    },
                    error: function(xhr) {
                        const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save links';
                        ebay2LinksNotify(msg, 'error');
                    },
                    complete: function() {
                        $btn.prop('disabled', false).text('Save');
                    }
                });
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

            function syncEbay2DiscountBarForMode() {
                const $inp = $('#discount-percentage-input');
                if (samePriceModeActive) {
                    $('#ebay2-discount-type-block').addClass('d-none');
                    $('#discount-input-label').text('eBay price:');
                    $inp.attr('placeholder', 'Each row — click Apply');
                    $inp.prop('disabled', true);
                    $inp.removeAttr('max');
                    $inp.val('');
                } else if (targetSnroiModeActive || targetSgroiModeActive) {
                    $('#ebay2-discount-type-block').addClass('d-none');
                    $('#discount-input-label').text('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):');
                    $inp.attr('placeholder', 'e.g. 25 (can be negative)');
                    $inp.prop('disabled', false);
                    $inp.removeAttr('max');
                } else {
                    $('#ebay2-discount-type-block').removeClass('d-none');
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

            function syncEbay2PriceModeUi() {
                const $btn = $('#ebay2-price-mode-btn');
                const selectColumn = table.getColumn('_select');
                syncEbay2DiscountBarForMode();
                if (selectColumn) selectColumn.show();
                ebayPrcModeBtnUi($btn);
                if (decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) {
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
            $(document).on('click', '#ebay2-price-pct-dropdown a[data-mode]', function(e) {
                e.preventDefault();
                const mode = $(this).data('mode');
                decreaseModeActive = (mode === 'decrease');
                increaseModeActive = (mode === 'increase');
                samePriceModeActive = (mode === 'same');
                targetSnroiModeActive = (mode === 'target_snroi');
                targetSgroiModeActive = (mode === 'target_sgroi');
                $('#discount-percentage-input').val('');
                syncEbay2PriceModeUi();
            });

            // Select all checkbox handler (matching Amazon approach)
            $(document).on('change', '#select-all-checkbox', function() {
                const isChecked = $(this).prop('checked');
                
                // Get all filtered data (excluding parent rows)
                const filteredData = table.getData('active').filter(row => !(row.Parent && row.Parent.startsWith('PARENT')));
                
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

            // Apply discount button
            $('#apply-discount-btn').on('click', function() {
                applyDiscount();
            });

            // Apply discount on Enter key
            $('#discount-percentage-input').on('keypress', function(e) {
                if (e.which === 13) {
                    applyDiscount();
                }
            });

            // Clear SPRICE for the ticked SKUs (same as Amazon's Clear SPRICE button)
            $('#clear-sprice-btn').on('click', function() {
                clearSpriceForSelected();
            });

            function clearSpriceForSelected() {
                if (!table || selectedSkus.size === 0) {
                    showToast('error', 'Please select SKUs first (pick a Prc Mode to show the checkboxes)');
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
                    if (isEbay2TabulatorParentRow(rowData)) return;
                    const sku = rowData['(Child) sku'];
                    if (!sku || !selectedSkus.has(sku)) return;
                    const key = String(sku).trim().toUpperCase();
                    clearedSet.add(key);
                    // Also the full-data copy the page re-reads when it redraws.
                    (typeof allTableData !== 'undefined' && allTableData ? allTableData : []).some(function(r) {
                        if (String((r && r['(Child) sku']) || '').trim().toUpperCase() !== key) return false;
                        r.SPRICE = 0; r.SPRICE_SERVER = 0; r.has_custom_sprice = false; r.SPRICE_STATUS = null;
                        return true;
                    });
                    if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                    try {
                        row.update({
                            SPRICE: 0,
                            SPRICE_SERVER: 0,
                            SPFT: 0,
                            'Spft%': 0,
                            SROI: 0,
                            SGROI: 0,
                            SGPFT: 0,
                            SPRICE_STATUS: null,
                            has_custom_sprice: false
                        });
                    } catch (e) { ebay2SafeRowUpdate(row, { SPRICE: 0, SPRICE_SERVER: 0, SPRICE_STATUS: null, has_custom_sprice: false }); }
                    try { row.reformat(); } catch (e) { /* ignore */ }
                    updates.push({ sku: sku, sprice: 0 });
                });

                if (updates.length === 0) {
                    showToast('warning', 'No SPRICE values to clear for selected SKUs');
                    return;
                }

                // Existing S PRC save route in batch form ({ updates: [{ sku, sprice }] }), sprice 0 = cleared. No push.
                $.ajax({
                    url: '/save-ebay2-sprice',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: { updates: updates, _token: '{{ csrf_token() }}' },
                    success: function(res) {
                        const n = (res && res.saved != null) ? res.saved : updates.length;
                        const skipped = (res && res.skipped) ? res.skipped : 0;
                        showToast(skipped > 0 ? 'warning' : 'success',
                            'SPRICE cleared for ' + n + ' SKU(s)' + (skipped > 0 ? (', ' + skipped + ' failed') : ''));
                    },
                    error: function(xhr) {
                        console.error('Failed to clear SPRICE:', xhr);
                        showToast('error', 'Failed to clear SPRICE data');
                    }
                });
            }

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

            // Badge filter click handlers - Work together with other filters
            $('.sold-filter-badge[data-filter="zero"], #zero-sold-count-badge').on('click', function() {
                zeroSoldFilterActive = !zeroSoldFilterActive;
                moreSoldFilterActive = false;
                applyFilters();
            });

            $('.sold-filter-badge[data-filter="sold"]').on('click', function() {
                moreSoldFilterActive = !moreSoldFilterActive;
                zeroSoldFilterActive = false;
                applyFilters();
            });
            $('#ebay2-blue-triangle-badge').on('click', function() {
                blueTriangleFilterActive = !blueTriangleFilterActive;
                if (blueTriangleFilterActive) {
                    redTriangleFilterActive = false;
                    lmpMissingFilterActive = false;
                    priceLt80LmpFilterActive = false;
                    endedListingFilterActive = false;
                }
                applyFilters();
            });
            $('#ebay2-red-triangle-badge').on('click', function() {
                redTriangleFilterActive = !redTriangleFilterActive;
                if (redTriangleFilterActive) {
                    blueTriangleFilterActive = false;
                    lmpMissingFilterActive = false;
                    priceLt80LmpFilterActive = false;
                    endedListingFilterActive = false;
                }
                applyFilters();
            });
            $('#ebay2-lmp-missing-badge').on('click', function() {
                lmpMissingFilterActive = !lmpMissingFilterActive;
                if (lmpMissingFilterActive) {
                    blueTriangleFilterActive = false;
                    redTriangleFilterActive = false;
                    priceLt80LmpFilterActive = false;
                    endedListingFilterActive = false;
                }
                applyFilters();
            });
            $('#ebay2-purple-triangle-badge').on('click', function() {
                priceLt80LmpFilterActive = !priceLt80LmpFilterActive;
                if (priceLt80LmpFilterActive) {
                    blueTriangleFilterActive = false;
                    redTriangleFilterActive = false;
                    lmpMissingFilterActive = false;
                    endedListingFilterActive = false;
                }
                applyFilters();
            });
            $('#ebay2-ended-listing-badge').on('click', function() {
                endedListingFilterActive = !endedListingFilterActive;
                if (endedListingFilterActive) {
                    blueTriangleFilterActive = false;
                    redTriangleFilterActive = false;
                    lmpMissingFilterActive = false;
                    priceLt80LmpFilterActive = false;
                    $('#view-mode-filter').val('sku');
                    if (typeof ebay2PullEndedListings === 'function') ebay2PullEndedListings(true);
                }
                applyFilters();
            });

            // Chart days filter
            $('#chart-days-filter').on('change', function() {
                const days = $(this).val();
                loadMetricsData(days);
            });

            // SKU chart days filter (same as /ebay-tabulator-view)
            $('#sku-chart-days-filter').on('change', function() {
                const days = $(this).val();
                const daysNum = parseInt(days, 10);
                const rangeLabel = daysNum === 0 ? 'Lifetime' : 'L' + daysNum;
                const metricLabels = { cvr: 'CVR%', views: 'L30 View', l7_views: 'L7 View', rpt_clicks: 'Clicks', rpt_spend: 'Spend', rpt_sales: 'Sales' };
                const metricLabel = metricLabels[currentSkuChartMetric] || 'Price';
                const rangeSuffix = String(currentSkuChartMetric).indexOf('rpt_') === 0 ? ' (daily report · PT)' : (' (Rolling ' + rangeLabel + ' · PT)');
                $('#skuChartModalSuffix').text(metricLabel + rangeSuffix);
                if (currentSku) loadSkuMetricsData(currentSku, daysNum || 0);
            });

            // Update selected count display
            function updateSelectedCount() {
                window.AnalyticsPricePush?.setSelection(selectedSkus);
                const count = selectedSkus.size;
                $('#selected-skus-count').text(`${count} SKU${count !== 1 ? 's' : ''} selected`);
                $('#discount-input-container').toggle(count > 0);
            }

            // Update select all checkbox state (matching Amazon approach)
            function updateSelectAllCheckbox() {
                if (!table) return;
                
                // Get all filtered data (excluding parent rows)
                const filteredData = table.getData('active').filter(row => !(row.Parent && row.Parent.startsWith('PARENT')));
                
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


            // Retry function for saving SPRICE (only 1 retry for eBay)
            function saveSpriceWithRetry(sku, sprice, row, retryCount = 0, skipClear) {
                if (row && Number(sprice) > 0) {
                    sprice = (typeof chPromoFinalSpriceToSave === 'function')
                        ? chPromoFinalSpriceToSave(row.getData(), sprice)
                        : (typeof ebay2CapSpriceToLmp === 'function'
                            ? ebay2CapSpriceToLmp(row.getData(), sprice)
                            : (window.SpriceLmpCap ? SpriceLmpCap.prepare(row.getData(), sprice) : sprice));
                }
                if (!skipClear && retryCount === 0 && Number(sprice) > 0) {
                    if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                    else if (row) ebay2SafeRowUpdate(row, { SPRICE: 0, has_custom_sprice: false, SGPFT: 0, SGROI: 0 });
                    return new Promise((resolve, reject) => {
                        $.ajax({
                            url: '/save-ebay2-sprice',
                            method: 'POST',
                            data: { sku: sku, sprice: 0, skip_push: 1, _token: '{{ csrf_token() }}' }
                        }).always(function() {
                            saveSpriceWithRetry(sku, sprice, row, 0, true).then(resolve).catch(reject);
                        });
                    });
                }
                return new Promise((resolve, reject) => {
                    // Update status to processing
                    if (row) {
                        ebay2SafeRowUpdate(row, { SPRICE_STATUS: 'processing' });
                    }
                    
                    $.ajax({
                        url: '/save-ebay2-sprice',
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
                            // Update calculated fields instantly
                            if (row) {
                                ebay2SafeRowUpdate(row, {
                                    SPRICE: sprice,
                                    SPRICE_SERVER: Number(sprice) > 0 ? Number(sprice) : 0,
                                    SPFT: response.spft_percent,
                                    SROI: response.sroi_percent,
                                    SGPFT: response.sgpft_percent,
                                    SPRICE_STATUS: 'saved'
                                });
                            }
                            if (typeof enqueueChannelPushSpriceAfterSave === 'function') {
                                enqueueChannelPushSpriceAfterSave(sku, sprice, row);
                            }
                            resolve(response);
                        },
                        error: function(xhr) {
                            const errorMsg = xhr.responseJSON?.error || xhr.responseText || 'Failed to save SPRICE';
                            console.error(`Attempt ${retryCount + 1} for SKU ${sku} failed:`, errorMsg);
                            
                            // Only retry once (retryCount < 1)
                            if (retryCount < 1) {
                                console.log(`Retrying SKU ${sku} in 2 seconds...`);
                                setTimeout(() => {
                                    saveSpriceWithRetry(sku, sprice, row, retryCount + 1, true)
                                        .then(resolve)
                                        .catch(reject);
                                }, 2000);
                            } else {
                                console.error(`Max retries reached for SKU ${sku}`);
                                // Update status to error
                                if (row) {
                                    ebay2SafeRowUpdate(row, { SPRICE_STATUS: 'error' });
                                }
                                reject({ error: true, xhr: xhr });
                            }
                        }
                    });
                });
            }


            // Apply discount to selected SKUs
            function applyDiscount() {
                if (!decreaseModeActive && !increaseModeActive && !samePriceModeActive && !targetSnroiModeActive && !targetSgroiModeActive) {
                    showToast('Turn on Price % (Decrease, Increase, Same Price, Target SNROI% or Target SGROI%)', 'error');
                    return;
                }

                if (selectedSkus.size === 0) {
                    showToast('Please select at least one SKU', 'error');
                    return;
                }

                const targetModeOn = targetSnroiModeActive || targetSgroiModeActive;
                const targetLabel = targetSnroiModeActive ? 'SNROI%' : 'SGROI%';
                const discountValue = parseFloat($('#discount-percentage-input').val().toString().replace(',', '.'));
                const discountType = $('#discount-type-select').val();
                if (targetModeOn) {
                    if (isNaN(discountValue)) {
                        showToast('Please enter a valid target %', 'error');
                        return;
                    }
                } else if (!samePriceModeActive) {
                    if (isNaN(discountValue) || discountValue <= 0) {
                        showToast('Please enter a valid discount value', 'error');
                        return;
                    }
                }

                const allData = table.getData('all');
                let updatedCount = 0;
                let errorCount = 0;
                const totalSkus = selectedSkus.size;
                const isIncrease = increaseModeActive;
                const appliedAsSamePrice = samePriceModeActive;
                const appliedAsTarget = targetModeOn;

                allData.forEach(row => {
                    const isParent = row.Parent && row.Parent.startsWith('PARENT');
                    if (isParent) return;

                    const sku = row['(Child) sku'];
                    if (selectedSkus.has(sku)) {
                        let newSPrice;
                        if (targetModeOn) {
                            // Solve S PRC so SNROI% / SGROI% hits the target (exact cents).
                            newSPrice = ebay2PriceForTargetRoi(row, discountValue, targetSnroiModeActive ? 'snroi' : 'sgroi');
                            if (!(newSPrice > 0)) {
                                errorCount++;
                                if (updatedCount + errorCount === totalSkus) {
                                    showToast(`Target ${targetLabel} set for ${updatedCount} SKU(s), ${errorCount} failed (missing LP or not solvable)`, 'error');
                                }
                                return;
                            }
                        } else if (samePriceModeActive) {
                            const p = parseFloat(row['eBay Price']);
                            newSPrice = isNaN(p) ? 0 : p;
                        } else {
                            const currentPrice = parseFloat(row['eBay Price']) || 0;
                            if (currentPrice <= 0) return;

                            if (discountType === 'percentage') {
                                if (isIncrease) {
                                    newSPrice = currentPrice * (1 + discountValue / 100);
                                } else {
                                    newSPrice = currentPrice * (1 - discountValue / 100);
                                }
                            } else {
                                if (isIncrease) {
                                    newSPrice = currentPrice + discountValue;
                                } else {
                                    newSPrice = currentPrice - discountValue;
                                }
                            }
                            newSPrice = Math.max(0.01, newSPrice);
                        }

                        const originalSPrice = parseFloat(row['SPRICE']) || 0;

                        const tableRow = table.getRows().find(r => {
                            const rowData = r.getData();
                            return rowData['(Child) sku'] === sku;
                        });

                        if (tableRow) {
                            tableRow.update({
                                SPRICE: newSPrice,
                                SPRICE_STATUS: 'processing'
                            });
                        }

                        saveSpriceWithRetry(sku, newSPrice, tableRow)
                            .then((response) => {
                                updatedCount++;
                                if (updatedCount + errorCount === totalSkus) {
                                    if (errorCount === 0) {
                                        showToast(
                                            appliedAsTarget
                                                ? `S PRC set for Target ${targetLabel} ${discountValue}% on ${updatedCount} SKU(s)`
                                                : appliedAsSamePrice
                                                ? `SPRICE set to eBay price for ${updatedCount} SKU(s)`
                                                : `Discount applied to ${updatedCount} SKU(s)`,
                                            'success'
                                        );
                                    } else {
                                        showToast(
                                            (appliedAsSamePrice || appliedAsTarget)
                                                ? `SPRICE updated for ${updatedCount} SKU(s), ${errorCount} failed`
                                                : `Discount applied to ${updatedCount} SKU(s), ${errorCount} failed`,
                                            'error'
                                        );
                                    }
                                }
                            })
                            .catch((error) => {
                                errorCount++;
                                if (tableRow) {
                                    tableRow.update({ SPRICE: originalSPrice });
                                }
                                if (updatedCount + errorCount === totalSkus) {
                                    showToast(
                                        (appliedAsSamePrice || appliedAsTarget)
                                            ? `SPRICE updated for ${updatedCount} SKU(s), ${errorCount} failed`
                                            : `Discount applied to ${updatedCount} SKU(s), ${errorCount} failed`,
                                        'error'
                                    );
                                }
                            });
                    }
                });
            }

            // Event delegation for eye button clicks (add to SKU column formatter)
            let allTableData = []; // Store all unfiltered data
            let ebay2BoundViewMode = null; // last dataset slice: all | parent | sku
            let ebay2SkipNextDataLoadedFilter = false;
            let ebay2FiltersBusy = false;
            let ebay2FiltersPending = false;
            let ebay2AllFamilySort = false;

            function ebay2EscHtmlAttr(val) {
                if (val == null || val === '') return '';
                return String(val).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
            }

            function ebay2UpdateForecastNrp(data, onSuccess, onFail) {
                onSuccess = typeof onSuccess === 'function' ? onSuccess : function() {};
                onFail = typeof onFail === 'function' ? onFail : function() {};
                $.post('{{ route("update.forecast.data") }}', {
                    sku: data.sku,
                    parent: data.parent != null ? String(data.parent) : '',
                    column: 'NR',
                    value: data.value,
                    _token: $('meta[name="csrf-token"]').attr('content')
                }).done(function(res) {
                    if (res.success) {
                        onSuccess();
                    } else {
                        console.warn('NRP not saved:', res.message);
                        onFail();
                    }
                }).fail(function(err) {
                    console.error('NRP save failed:', err);
                    if (typeof showToast === 'function') showToast('Error saving NRP.', 'error');
                    onFail();
                });
            }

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
            
            table = new Tabulator("#ebay2-table", {
                ajaxURL: EBAY2_DATA_JSON_URL,
                ajaxRequestFunc: function(url, config, params) {
                    const qs = params ? new URLSearchParams(params).toString() : '';
                    const href = qs ? (url + (String(url).indexOf('?') >= 0 ? '&' : '?') + qs) : url;
                    return fetch(href, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin'
                    }).then(function(res) {
                        return res.text().then(function(text) {
                            if (!res.ok) {
                                throw new Error('Data load failed (' + res.status + ')');
                            }
                            return ebay2ParseAjaxJson(text);
                        });
                    });
                },
                ajaxResponse: function(url, params, response) {
                    var payload = (response && response.data) ? response.data : response;
                    if (!Array.isArray(payload)) payload = [];
                    if (typeof window.chPromoCaptureServerSprice === 'function') window.chPromoCaptureServerSprice(payload);
                    allTableData = payload;
                    ebay2StampAllOrder(allTableData);
                    if (window.LmpIgnore) LmpIgnore.applyDataset(allTableData);
                    window.allTableData = allTableData;
                    if (typeof dilSbidClearListingCache === 'function') {
                        dilSbidClearListingCache();
                    }
                    if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
                    setTimeout(function() {
                        if (typeof ebay2PullEndedListings === 'function') ebay2PullEndedListings();
                    }, 400);
                    var viewMode = ($('#view-mode-filter').val() || 'sku');
                    var viewRows = ebay2RowsForViewMode(viewMode, payload);
                    ebay2BoundViewMode = viewMode;
                    return viewRows;
                },
                ajaxSorting: false,
                layout: "fitDataStretch",
                rowHeight: 36,
                height: "100%",
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [25, 50, 100, 200, 500, 1000, true], // true = All (same as eBay 1)
                paginationCounter: function() {
                    if (typeof ebay2UpdatePaginationCounter === 'function') ebay2UpdatePaginationCounter();
                    return '';
                },
                columnCalcs: "both",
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
                    column: "SCVR",
                    dir: "asc"
                }],
                rowFormatter: function(row) {
                    const el = row.getElement();
                    const d = row.getData();
                    if (isEbay2TabulatorParentRow(d)) {
                        el.classList.add('parent-row');
                        el.classList.add('pm-parent-row');
                    } else {
                        el.classList.remove('parent-row');
                        el.classList.remove('pm-parent-row');
                    }
                },
                columns: [{
                        field: "_ebay2_all_ord",
                        visible: false,
                        headerSort: false,
                        download: false,
                        clipboard: false
                    },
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
                        visible: false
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
                        width: 80
                    },
                    {
                        title: "SKU",
                        field: "(Child) sku",
                        sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                        headerFilter: "input",
                        headerFilterPlaceholder: "Search SKU...",
                        headerFilterFunc: function(headerValue, rowValue, rowData) {
                            if (headerValue == null || String(headerValue).trim() === '') return true;
                            const viewMode = $('#view-mode-filter').val() || 'sku';
                            if (viewMode === 'sku' && isEbay2TabulatorParentRow(rowData)) return false;
                            return String(rowValue || '').toUpperCase().includes(String(headerValue).trim().toUpperCase());
                        },
                        cssClass: "text-primary fw-bold",
                        // Full SKU tooltip on hover — explicit so it works even when the SKU text
                        // is truncated by the narrower column width.
                        tooltip: function(e, cell) {
                            return cell.getValue() || '';
                        },
                        frozen: true,
                        width: 175,
                        formatter: function(cell) {
                            const sku = cell.getValue();
                            const rowData = cell.getRow().getData();
                            
                            // Ratings display with star icon (like FBA/Amazon format)
                            const ratingDisplay = (rowData.rating && rowData.rating > 0) 
                                ? ` <i class="fa fa-star" style="color: orange;"></i> ${rowData.rating}` 
                                : '';
                            
                            // Truncate the SKU text with ellipsis when it exceeds the narrower column
                            // width; full text remains visible via the column's tooltip on hover.
                            let html = `<span style="display: inline-block; max-width: 105px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: middle;" title="${sku}">${sku}${ratingDisplay}</span>`;
                            
                            // Copy button
                            html += `<i class="fa fa-copy text-secondary copy-sku-btn" 
                                       style="cursor: pointer; margin-left: 6px; font-size: 14px; vertical-align: middle;" 
                                       data-sku="${sku}"
                                       title="Copy SKU"></i>`;
                            
                            return html;
                        }
                    },
                    {
                        // Category from the eBay 2 /excel upload (worksheet name), matched by eBay 2 Item ID
                        title: "Category",
                        field: "excel_category",
                        sorter: "string", sorterParams: { alignEmptyValues: "bottom" },
                        headerFilter: "input",
                        headerFilterPlaceholder: "Search Category...",
                        tooltip: true,
                        width: 140,
                        visible: true,
                        formatter: function(cell) {
                            return cell.getValue() || '';
                        }
                    },
                    // {
                    //     title: "Ratings",
                    //     field: "rating",
                    //     hozAlign: "center",
                    //     editor: "input",
                    //     tooltip: "Enter rating between 0 and 5",
                    //     width: 80
                    // },
                    {
                        title: "Links",
                        field: "links_column",
                        frozen: true,
                        width: 55,
                        visible: true,
                        hozAlign: "center",
                        headerSort: false,
                        tooltip: "Double-click to add / edit links",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const liveItemId = String(rowData.eBay_item_id || rowData.ebay_item_id || rowData.listing_id || rowData.item_id || '').trim();
                            // Dynamic buyer link from item id when no saved B Link
                            const buyerLink = rowData['B Link']
                                || (/^\d{9,}$/.test(liveItemId) ? ('https://www.ebay.com/itm/' + liveItemId) : '');
                            const sellerLink = rowData['S Link'] || '';

                            let html = '<div style="display:flex;flex-direction:column;gap:1px;line-height:1.1;">';
                            if (sellerLink) {
                                html += `<a href="${sellerLink}" target="_blank" rel="noopener noreferrer" class="text-info" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> S</a>`;
                            }
                            if (buyerLink) {
                                html += `<a href="${buyerLink}" target="_blank" rel="noopener noreferrer" class="text-success" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> B</a>`;
                            }
                            if (!sellerLink && !buyerLink) {
                                html += '<span class="text-muted" style="font-size:12px;">-</span>';
                            }
                            html += '</div>';
                            return html;
                        },
                        cellDblClick: function(e, cell) {
                            openEbay2EditLinksModal(cell.getRow());
                        }
                    },
                    
                    {
                        title: "INV",
                        field: "INV",
                        hozAlign: "center",
                        width: 60,
                        sorter: "number",
                        headerTooltip: "INV vs prior day (PT): green = up, red = down, gray = same / no prior.",
                        formatter: function(cell) {
                            const value = parseFloat(cell.getValue()) || 0;
                            const rowData = cell.getRow().getData();
                            const isParent = isEbay2TabulatorParentRow(rowData);
                            const yesterday = parseFloat(rowData.inv_yesterday);
                            const hasYesterday = isFinite(yesterday);
                            let dotColor = '#6c757d';
                            let dotTip = hasYesterday
                                ? ('Same as prior day (' + Math.round(yesterday) + ')')
                                : 'No prior-day INV yet';
                            if (hasYesterday) {
                                if (value > yesterday) {
                                    dotColor = '#28a745';
                                    dotTip = 'Up vs prior day (' + Math.round(yesterday) + ')';
                                } else if (value < yesterday) {
                                    dotColor = '#a00211';
                                    dotTip = 'Down vs prior day (' + Math.round(yesterday) + ')';
                                }
                            }
                            const dot = !isParent
                                ? `<span title="${dotTip}" style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: ${dotColor}; margin-left: 3px; vertical-align: middle;"></span>`
                                : '';
                            return `<span style="white-space: nowrap; display: inline-flex; align-items: center;">${Math.round(value)}${dot}</span>`;
                        }
                    },
                    {
                        title: "OV L30",
                        field: "L30",
                        hozAlign: "center",
                        width: 65,
                        sorter: "number",
                        headerTooltip: "OV L30 vs prior day (PT): green = up, red = down, gray = same / no prior.",
                        formatter: function(cell) {
                            const value = parseFloat(cell.getValue()) || 0;
                            const rowData = cell.getRow().getData();
                            const isParent = isEbay2TabulatorParentRow(rowData);
                            const yesterday = parseFloat(rowData.l30_yesterday);
                            const hasYesterday = isFinite(yesterday);
                            let dotColor = '#6c757d';
                            let dotTip = hasYesterday
                                ? ('Same as prior day (' + Math.round(yesterday) + ')')
                                : 'No prior-day OV L30 yet';
                            if (hasYesterday) {
                                if (value > yesterday) {
                                    dotColor = '#28a745';
                                    dotTip = 'Up vs prior day (' + Math.round(yesterday) + ')';
                                } else if (value < yesterday) {
                                    dotColor = '#a00211';
                                    dotTip = 'Down vs prior day (' + Math.round(yesterday) + ')';
                                }
                            }
                            const dot = !isParent
                                ? `<span title="${dotTip}" style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: ${dotColor}; margin-left: 3px; vertical-align: middle;"></span>`
                                : '';
                            return `<span style="white-space: nowrap; display: inline-flex; align-items: center;">${Math.round(value)}${dot}</span>`;
                        }
                    },

                     {
                        title: "Dil",
                        field: "E Dil%",
                        hozAlign: "center",
                        // Sort by the Dil the cell shows (OV L30 ÷ INV × 100), not the raw server "E Dil%" field (eBay L30 ÷ views).
                        sorter: function(a, b, aRow, bRow) {
                            const dilOf = function(r) {
                                const d = (r && typeof r.getData === 'function') ? (r.getData() || {}) : {};
                                const v = (typeof chPromoSkuDil === 'function')
                                    ? Number(chPromoSkuDil(d))
                                    : ((parseFloat(d.INV) || 0) > 0 ? ((parseFloat(d['L30']) || 0) / (parseFloat(d.INV) || 0)) * 100 : 0);
                                return isFinite(v) ? v : 0;
                            };
                            return dilOf(aRow) - dilOf(bRow);
                        },
                        headerTooltip: "OV L30 ÷ INV. Same Dil as Amazon. Red <25% · Green 25–50% · Pink 50%+.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const dil = (typeof chPromoSkuDil === 'function')
                                ? chPromoSkuDil(rowData)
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

                            return `<span style="color: ${color}; font-weight: 600;" title="OV L30 ÷ INV">${Math.round(dil)}%</span>`;
                        },
                        width: 50
                    },
                    {
                        title: "NRL",
                        field: "NRL",
                        hozAlign: "center",
                        headerSort: false,
                        visible: false,
                        formatter: function(cell) {
                            var sku = cell.getRow().getData()['(Child) sku'];
                            var value = cell.getValue() || 'REQ';
                            return `<select class="form-select form-select-sm kw-nrl-dropdown" 
                                        data-sku="${sku}" data-field="NRL"
                                        style="width: 50px; border: 1px solid gray; padding: 2px; font-size: 20px; text-align: center;">
                                    <option value="REQ" ${value === 'REQ' ? 'selected' : ''}>🟢</option>
                                    <option value="NRL" ${value === 'NRL' ? 'selected' : ''}>🔴</option>
                                    </select>`;
                        },
                        cellClick: function(e, cell) { e.stopPropagation(); },
                        width: 70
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
                        width: 72,
                        sorter: "number",
                        headerTooltip: "eBay units sold in the last 30 days. Arrow compares E L30 vs E L60: green up = E L30 is higher, red down = E L30 is lower, grey = equal.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            const l30 = Math.round(parseFloat(cell.getValue()) || 0);
                            const l60 = Math.round(parseFloat(rowData['eBay L60']) || 0);
                            let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                            if (l30 > l60) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                            else if (l30 < l60) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                            const pct = l60 > 0 ? Math.round(((l30 - l60) / l60) * 100) : (l30 > 0 ? 100 : 0);
                            const tip = 'E L30 ' + l30 + ' vs E L60 ' + l60 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                            return '<span style="white-space:nowrap;">' + l30 +
                                ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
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
                    {
                        title: "Req Ads",
                        field: "req_ads",
                        hozAlign: "center",
                        width: 72,
                        headerTooltip: "Ads Needed Alert when INV > 0, E L30 sold is 0 or less, and the listing is not already in a campaign.",
                        sorter: function(a, b, aRow, bRow) {
                            const av = ebay2NeedsAds(aRow.getData()) ? 1 : 0;
                            const bv = ebay2NeedsAds(bRow.getData()) ? 1 : 0;
                            return av - bv;
                        },
                        formatter: function(cell) {
                            if (!ebay2NeedsAds(cell.getRow().getData())) return '';
                            return '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:14px;" title="Ads Needed Alert" aria-label="Ads Needed Alert"></i>';
                        }
                    },
                    @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'column', 'ebayZeroSoldChannel' => 'ebay2'])
                    {
                        title: "Growth",
                        field: "growth_percent",
                        hozAlign: "center",
                        width: 50,
                        sorter: function(a, b, aRow, bRow) {
                            function ebaySalesGrowthPct(row) {
                                const d = row.getData();
                                const l30 = parseFloat(d['eBay L30']) || 0;
                                const l60 = parseFloat(d['eBay L60']) || 0;
                                if (l60 === 0) return l30 > 0 ? 100 : 0;
                                return ((l30 - l60) / l60) * 100;
                            }
                            return ebaySalesGrowthPct(aRow) - ebaySalesGrowthPct(bRow);
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const l30 = parseFloat(rowData['eBay L30']) || 0;
                            const l60 = parseFloat(rowData['eBay L60']) || 0;
                            if (l60 === 0) {
                                if (l30 > 0) {
                                    return `<span style="color: #28a745; font-weight: bold;">+100%</span>`;
                                }
                                return '<span style="color: #6c757d;">0%</span>';
                            }
                            const growth = ((l30 - l60) / l60) * 100;
                            const growthRounded = Math.round(growth);
                            let color = '#6c757d';
                            if (growthRounded > 0) color = '#28a745';
                            else if (growthRounded < 0) color = '#dc3545';
                            const sign = growthRounded > 0 ? '+' : '';
                            return `<span style="color: ${color}; font-weight: bold;">${sign}${growthRounded}%</span>`;
                        }
                    },
                    {
                        title: "E Stock",
                        field: "E Stock",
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
                    // {
                    //     title: "eBay L60",
                    //     field: "eBay L60",
                    //     hozAlign: "center",
                    //     width: 100,
                    //     visible: false
                    // },
                    {
                        title: "CVR 60",
                        field: "CVR_60",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const val = parseFloat(cell.getValue()) || 0;
                            let color = val <= 4 ? '#a00211' : (val > 4 && val <= 7 ? '#ffc107' : (val > 7 && val <= 13 ? '#28a745' : '#e83e8c'));
                            return `<span style="color: ${color}; font-weight: 600;">${val.toFixed(1)}%</span>`;
                        },
                        width: 60,
                        visible: false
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
                            // ≤3.5 keep 1 decimal; >3.5 round to whole number
                            const fmtCvr = (n) => (n > 3.5 ? String(Math.round(n)) : n.toFixed(1)) + '%';
                            let arrowHtml = '';
                            const isParent = isEbay2TabulatorParentRow(rowData);
                            if (!isParent) {
                                let arrowColor = '#6c757d';
                                let arrowIcon = 'fa-minus';
                                if (val > cvr60 + tol) {
                                    // CVR 30 > CVR 60 (improving)
                                    arrowColor = '#28a745';
                                    arrowIcon = 'fa-arrow-up';
                                } else if (val < cvr60 - tol) {
                                    // CVR 60 > CVR 30 (declining)
                                    arrowColor = '#a00211';
                                    arrowIcon = 'fa-arrow-down';
                                }
                                arrowHtml =
                                    ` <span title="CVR 30 vs CVR 60: ${fmtCvr(cvr60)}" style="vertical-align: middle;"><i class="fas ${arrowIcon}" style="color: ${arrowColor}; font-size: 12px;"></i></span>`;
                            }
                            const color = val <= 4 ? '#a00211' : (val > 4 && val <= 7 ? '#ffc107' :
                                (val > 7 && val <= 13 ? '#28a745' : '#e83e8c'));
                            const sku = rowData['(Child) sku'] || '';
                            // Click the % value to open CVR chart (same as /ebay-tabulator-view)
                            const valueHtml = (sku && !isParent)
                                ? `<span class="view-sku-chart" data-sku="${sku}" data-metric="cvr" title="View CVR chart" style="color: ${color}; font-weight: 600; cursor: pointer;">${fmtCvr(val)}</span>`
                                : `<span style="color: ${color}; font-weight: 600;">${fmtCvr(val)}</span>`;
                            return `<span style="white-space: nowrap; display: inline-flex; align-items: center; gap: 2px;">${valueHtml}${arrowHtml}</span>`;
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
                            if (!isFinite(lto) && !isEbay2TabulatorParentRow(row) && !row.is_parent_summary && typeof EBAY_CVR_V2 !== 'undefined' && EBAY_CVR_V2) lto = 0;
                            if (!isFinite(lto)) return '<span class="text-muted">—</span>';
                            let tip = 'LT O CVR (last 60 days, ads + organic)';
                            if (!isEbay2TabulatorParentRow(row)) {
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
                        title: "View",
                        field: "views",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const value = parseFloat(cell.getValue() || 0);
                            let color = '';
                            
                            // getViewColor logic from inc/dec page
                            if (value >= 30) color = '#28a745'; // green
                            else color = '#a00211'; // red
                            
                            return `<span style="color: ${color}; font-weight: 600;">${Math.round(value)}</span>`;
                        },
                        width: 50
                    },
                    @include('partials.analytics-sku-reviews-column', ['marketplace' => 'ebay2'])
                    {
                        title: "L7 View",
                        field: "l7_views",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            var value = parseInt(cell.getValue() || 0);
                            var color = l7ViewBand(value).color;
                            var style = color ? ` style="color: ${color}; font-weight: 600;"` : '';
                            return `<span${style}>${value.toLocaleString()}</span>`;
                        },
                        width: 70
                    },
                     {
                        title: "NR/REQ",
                        field: "nr_req",
                        hozAlign: "center",
                        headerSort: false,
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const isParent = rowData['Parent'] && rowData['Parent'].startsWith('PARENT');
                            
                            // Don't show dropdown for parent rows
                            // if (isParent) {
                            //     return '';
                            // }
                            
                            // Get value and handle null/undefined/empty cases
                            let value = cell.getValue();
                            if (value === null || value === undefined || value === '' || value.trim() === '') {
                                value = 'REQ';
                            }
                            
                            let bgColor = '#f8f9fa';
                            let textColor = '#000';
                            
                            if (value === 'REQ') {
                                bgColor = '#28a745';
                                textColor = 'white';
                            } else if (value === 'NR') {
                                bgColor = '#dc3545';
                                textColor = 'white';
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
                        headerTooltip: "Price vs yesterday (PT): green = up, red = down, gray = same / no yesterday. Red triangle = Price > LMP. Click price or dot for chart.",
                        formatter: function(cell) {
                            const value = parseFloat(cell.getValue() || 0);
                            const rowData = cell.getRow().getData();
                            const lmpPrice = (window.LmpIgnore && typeof LmpIgnore.effectiveLmp === 'function')
                                ? LmpIgnore.effectiveLmp(rowData)
                                : (parseFloat(rowData['lmp_price'] || 0) || 0);
                            const sku = rowData['(Child) sku'] || '';
                            const isParent = isEbay2TabulatorParentRow(rowData);
                            const overLmp = lmpPrice > 0 && value > lmpPrice;
                            const redTri = overLmp
                                ? '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="Price $'
                                    + value.toFixed(2) + ' &gt; LMP $' + lmpPrice.toFixed(2) + '"></i>'
                                : '';
                            const yellowTri = '';
                            const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(value, lmpPrice) : '');
                            const yesterday = parseFloat(rowData.price_yesterday);
                            const hasYesterday = isFinite(yesterday) && yesterday > 0;

                            // Green if price > yesterday, red if <, gray otherwise (same / missing)
                            let dotColor = '#6c757d';
                            let dotTip = hasYesterday
                                ? ('Same as yesterday ($' + yesterday.toFixed(2) + ')')
                                : 'No yesterday price yet';
                            if (hasYesterday && value > 0) {
                                if (value > yesterday) {
                                    dotColor = '#28a745';
                                    dotTip = 'Up vs yesterday ($' + yesterday.toFixed(2) + ')';
                                } else if (value < yesterday) {
                                    dotColor = '#a00211';
                                    dotTip = 'Down vs yesterday ($' + yesterday.toFixed(2) + ')';
                                }
                            }
                            const dotBtn = (sku && !isParent)
                                ? `<button type="button" class="btn btn-sm p-0 view-sku-chart align-middle" data-sku="${sku}" data-metric="price" title="${dotTip} — click for Price chart" style="border: none; background: none; cursor: pointer; padding: 0 2px; line-height: 1; vertical-align: middle;"><span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: ${dotColor};"></span></button>`
                                : '';

                            if (value === 0) {
                                if (sku && !isParent) {
                                    return `<span style="white-space: nowrap; display: inline-flex; align-items: center; gap: 2px;"><span class="view-sku-chart" data-sku="${sku}" data-metric="price" title="View Price chart" style="color: #a00211; font-weight: 600; cursor: pointer;">$0.00 <i class="fas fa-exclamation-triangle" style="margin-left: 4px;"></i></span>${dotBtn}</span>`;
                                }
                                return `<span style="color: #a00211; font-weight: 600;">$0.00 <i class="fas fa-exclamation-triangle" style="margin-left: 4px;"></i></span>`;
                            }

                            const priceFormatted = '$' + value.toFixed(2);
                            const ended = ebay2IsEndedListing(rowData);
                            const priceColor = ended ? '#d39e00' : (overLmp ? '#dc3545' : 'inherit');
                            const priceWeight = (ended || overLmp) ? '600' : 'normal';
                            const priceTitle = ended ? 'Ended listing' : 'View Price chart';
                            if (sku && !isParent) {
                                return `<span style="white-space: nowrap; display: inline-flex; align-items: center; gap: 2px;"><span class="view-sku-chart" data-sku="${sku}" data-metric="price" title="${priceTitle}" style="color: ${priceColor}; font-weight: ${priceWeight}; cursor: pointer;">${priceFormatted}${yellowTri}${redTri}${purpleTri}</span>${dotBtn}</span>`;
                            }
                            if (ended) {
                                return `<span style="color: #d39e00; font-weight: 600;" title="Ended listing">${priceFormatted}${yellowTri}</span>`;
                            }
                            if (overLmp) {
                                return `<span style="color: #dc3545; font-weight: 600;">${priceFormatted}${redTri}</span>`;
                            }
                            return priceFormatted + purpleTri;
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
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'NROI', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        bottomCalc: "avg",
                        bottomCalcFormatter: function(cell) {
                            const value = cell.getValue();
                            return `<strong>${parseFloat(value).toFixed(2)}%</strong>`;
                        },
                        width: 65
                    },
                    {
                        title: "NROI%",
                        field: "NROI",
                        hozAlign: "center",
                        // Same formula as Amazon NROI: (PFT$ − Ad Spend$) / LP × 100
                        sorter: function(a, b, aRow, bRow) {
                            const aNet = ebay2ComputeNetRoi(aRow.getData(), 'eBay Price');
                            const bNet = ebay2ComputeNetRoi(bRow.getData(), 'eBay Price');
                            return ((aNet == null || !isFinite(aNet)) ? 0 : aNet)
                                 - ((bNet == null || !isFinite(bNet)) ? 0 : bNet);
                        },
                        formatter: function(cell) {
                            const percent = ebay2ComputeNetRoi(cell.getRow().getData(), 'eBay Price');
                            if (percent === null || !isFinite(percent)) return '';
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'NROI', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        bottomCalc: function(values, data) {
                            let sum = 0, n = 0;
                            data.forEach(r => {
                                const v = ebay2ComputeNetRoi(r, 'eBay Price');
                                if (v != null && isFinite(v)) { sum += v; n++; }
                            });
                            return n ? sum / n : 0;
                        },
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
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'GPFT%', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 50
                    },


                     {
                        title: "NPFT%",
                        field: "PFT %",
                        hozAlign: "center",
                        sorter: function(a, b, aRow, bRow) {
                            const ads = (typeof EBAY2_CHANNEL_ADS_PCT !== 'undefined') ? (parseFloat(EBAY2_CHANNEL_ADS_PCT) || 0) : 0;
                            return ((parseFloat(aRow.getData()['GPFT%'] || 0) - ads) - (parseFloat(bRow.getData()['GPFT%'] || 0) - ads));
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const ads = (typeof EBAY2_CHANNEL_ADS_PCT !== 'undefined') ? (parseFloat(EBAY2_CHANNEL_ADS_PCT) || 0) : 0;
                            // NPFT% = GPFT% − Ads% (channel TACOS)
                            const percent = (parseFloat(rowData['GPFT%'] || 0)) - ads;
                            const _st = (window.MetricPctColors && MetricPctColors.styleFor('npft', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        bottomCalc: function(values, data) {
                            const ads = (typeof EBAY2_CHANNEL_ADS_PCT !== 'undefined') ? (parseFloat(EBAY2_CHANNEL_ADS_PCT) || 0) : 0;
                            let sum = 0, n = 0;
                            data.forEach(r => { const v = parseFloat(r['GPFT%']); if (!isNaN(v)) { sum += (v - ads); n++; } });
                            return n ? sum / n : 0;
                        },
                        bottomCalcFormatter: function(cell) {
                            const value = cell.getValue();
                            return `<strong>${parseFloat(value).toFixed(2)}%</strong>`;
                        },
                        width: 50
                    },

                    {
                        title: "LMP",
                        field: "lmp_price",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const isParent = typeof isEbay2TabulatorParentRow === 'function'
                                && isEbay2TabulatorParentRow(rowData);
                            if (isParent && window.ParentExpand) {
                                const avgHtml = ParentExpand.parentAvgLmpHtml(rowData, { dataset: allTableData });
                                if (avgHtml !== null) return avgHtml;
                            }
                            return (window.LmpIgnore && typeof LmpIgnore.columnHtml === 'function')
                                ? LmpIgnore.columnHtml(rowData, {
                                    colorVsPrice: true,
                                    parentAvg: false,
                                    parentOpts: { dataset: typeof allTableData !== 'undefined' ? allTableData : undefined }
                                })
                                : '';
                        },
                        width: 88
                    },
                    {
                        title: "Sku Link LMP",
                        field: "linked_lmp_skus",
                        hozAlign: "left",
                        headerHozAlign: "center",
                        width: 200,
                        headerSort: false,
                        cssClass: "linked-sku-col",
                        formatter: linkedLmpSkuFormatter,
                        cellClick: function (e, cell) {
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
                        width: 50,
                        headerSort: false,
                        formatter: linkedLmpSkuAddFormatter,
                        cellClick: function (e, cell) {
                            if (e.target.closest('.sku-link-lmp-add-btn')) {
                                e.preventDefault();
                                e.stopPropagation();
                                openLinkedSkuModal(cell.getRow().getData());
                            }
                        },
                    },
                    // CPN % / Push Prc — PRMT% removed; Sprc Dil + CPN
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
                            if (rowData.is_parent_summary) return '';
                            if (typeof isEbay2TabulatorParentRow === 'function' && isEbay2TabulatorParentRow(rowData)) return '';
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
                            const av = (typeof ebay2SpriceAmount === 'function')
                                ? (ebay2SpriceAmount(aRow.getData()) || 0)
                                : (parseFloat(a) || 0);
                            const bv = (typeof ebay2SpriceAmount === 'function')
                                ? (ebay2SpriceAmount(bRow.getData()) || 0)
                                : (parseFloat(b) || 0);
                            return av - bv;
                        },
                        editable: false,
                        cellMouseEnter: function(e, cell) { ebayRuleTipShow('sprice', cell); },
                        cellMouseLeave: function() { ebayRuleTipScheduleHide(); },
                        headerTooltip: "Read-only. Same as Amazon: Dil below LMP stays Dil. Dil at/above LMP becomes LMP only when SNROI at that LMP is ≥ 20%; if SNROI at LMP is < 20%, Dil is kept. Std Prc is always the maximum. Red triangle = S PRC reached LMP. Orange triangle = LMP is above Std Prc, S PRC capped at Std (review Std). Brown triangle = capped at Std Prc. Blue triangle = S PRC ≠ Price. Red C = clearance SKU.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const parentHtml = ebay2ParentAvgHtml(rowData, function(d) {
                                return (typeof ebay2DisplayedSprice === 'function') ? (ebay2DisplayedSprice(d) || 0) : 0;
                            }, true);
                            if (parentHtml !== null) return parentHtml;
                            if (rowData.is_parent_summary || rowData.is_parent_row) return '';
                            // Same as eBay 1 / Amazon: the live rule price drives the number and every cap icon.
                            const saved = ebay2DisplayedSprice(rowData);
                            if (!(saved > 0)) return '';
                            const sprice = saved;
                            const lmpNow = (typeof ebayEffectiveLmp === 'function')
                                ? ebayEffectiveLmp(rowData)
                                : (parseFloat(rowData.lmp_price) || 0);
                            const stdNow = parseFloat(rowData.STANDARD_PRICE) || 0;
                            // Capping icons need the rule price BEFORE the caps (a saved price is already capped).
                            const liveRaw = ebay2LiveRuleSprice(rowData);
                            const raw = liveRaw > 0 ? liveRaw : saved;
                            const capped = Number(ebay2CapSpriceToLmp(rowData, raw));
                            const shown = capped > 0 ? capped : raw;
                            const sgroiAtLmp = (typeof ebay2SgroiAtPrice === 'function') ? ebay2SgroiAtPrice(rowData, lmpNow) : null;
                            const cap = (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData))
                                ? { color: '', redTri: '', reviewTri: '', stdTri: '' }
                                : (window.chClr && typeof chClr.capFlags === 'function')
                                ? chClr.capFlags({ raw: raw, shown: shown, lmp: lmpNow, std: stdNow, sgroiAtLmp: sgroiAtLmp })
                                : { color: '', redTri: '', reviewTri: '', stdTri: '' };
                            const sku = rowData['(Child) sku'] || '';
                            const ebayPrice = parseFloat(rowData['eBay Price']) || 0;
                            const dot = (typeof ebayStdPrcChangeDotHtml === 'function') ? ebayStdPrcChangeDotHtml(sprice, ebayPrice, sku) : '';
                            const ended = ebay2IsEndedListing(rowData);
                            let formattedValue = '$' + Number(sprice).toFixed(2);
                            if (ended) {
                                formattedValue = '<span style="color:#d39e00;font-weight:700;" title="Ended listing">' + formattedValue + '</span>';
                            } else if (cap.color) {
                                formattedValue = '<span style="color:' + cap.color + ';font-weight:600;">' + formattedValue + '</span>';
                            }
                            const blueTri = ebay2HasBlueTriangle(rowData)
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + Number(sprice).toFixed(2) + ' ≠ Price $' + ebayPrice.toFixed(2) + '"></i>'
                                : '';
                            const clearanceBadge = (window.chClr && chClr.markHtml) ? chClr.markHtml(rowData) : '';
                            // CVR Price Rule: the number above already includes it; a small arrow shows it moved the price.
                            let cvrMark = '';
                            try {
                                cvrMark = (liveRaw > 0 && typeof window.ebayCvrRuleMarkHtml === 'function')
                                    ? window.ebayCvrRuleMarkHtml(rowData, ebay2CvrRuleBase(rowData, ebay2DisplayedSpriceBase(rowData))) : '';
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
                        sorter: "number",
                        headerTooltip: "SGROI from the visible S PRC. LMP cap (when SNROI at LMP ≥ 20%) can lower the shown %.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const parentHtml = ebay2ParentAvgHtml(row, function(d) {
                                const n = ebay2ComputeSgroiFromSprice(d);
                                return (n === null || !isFinite(n)) ? NaN : n;
                            }, false);
                            if (parentHtml !== null) return parentHtml;
                            const percent = ebay2ComputeSgroiFromSprice(row);
                            if (percent === null || !isFinite(percent)) return '';

                            const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'NROI', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 80
                    },
                    {
                        title: "SNROI%",
                        field: "SROI",
                        hozAlign: "center",
                        headerTooltip: "SNROI from S PRC using eBay 2 Ads%.",
                        sorter: function(a, b, aRow, bRow) {
                            const aNet = ebay2ComputeNetRoi(aRow.getData(), 'SPRICE');
                            const bNet = ebay2ComputeNetRoi(bRow.getData(), 'SPRICE');
                            return ((aNet == null || !isFinite(aNet)) ? 0 : aNet)
                                 - ((bNet == null || !isFinite(bNet)) ? 0 : bNet);
                        },
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const parentHtml = ebay2ParentAvgHtml(row, function(d) {
                                const n = ebay2ComputeNetRoi(d, 'SPRICE');
                                return (n === null || !isFinite(n)) ? NaN : n;
                            }, false);
                            if (parentHtml !== null) return parentHtml;
                            const percent = ebay2ComputeNetRoi(row, 'SPRICE');
                            if (percent === null || !isFinite(percent)) return '';

                            const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'NROI', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 80
                    },
                    {
                        title: "SGPFT%",
                        field: "SGPFT",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        headerTooltip: "S GPFT from S PRC (SPRICE), eBay 1 take-home formula.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const parentHtml = ebay2ParentAvgHtml(row, function(d) {
                                const n = ebay2ComputeSgpftFromSprice(d);
                                return (n === null || !isFinite(n)) ? NaN : n;
                            }, false);
                            if (parentHtml !== null) return parentHtml;
                            const percent = ebay2ComputeSgpftFromSprice(row);
                            if (percent === null || !isFinite(percent)) return '';

                            const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'GPFT%', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 80
                    },
                    {
                        title: "SNPFT%",
                        field: "SPFT",
                        hozAlign: "center",
                        sorter: "number",
                        headerTooltip: "SNPFT = S GPFT − eBay 2 Ads%, with S GPFT from S PRC.",
                        formatter: function(cell) {
                            const sgpft = ebay2ComputeSgpftFromSprice(cell.getRow().getData());
                            if (sgpft === null || !isFinite(sgpft)) return '';
                            const ads = parseFloat(EBAY2_CHANNEL_ADS_PCT) || 0;
                            const percent = sgpft - ads;

                            const _st = (window.MetricPctColors && MetricPctColors.styleFor('npft', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 80,
                        visible: false
                    },


                    {
                        title: "NRP",
                        field: "nrp",
                        hozAlign: "center",
                        sorter: "string",
                        headerSort: true,
                        width: 56,
                        minWidth: 52,
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const isParent = rowData.Parent && String(rowData.Parent).startsWith('PARENT');
                            if (isParent) {
                                return '<span style="color: #999;">-</span>';
                            }
                            let value = cell.getValue();
                            if (value === null || value === undefined || value === '') {
                                value = rowData.nrp;
                            }
                            if (value === null || value === undefined) {
                                value = '';
                            } else {
                                value = String(value).trim().toUpperCase();
                            }
                            if (!value || value === '') {
                                value = 'REQ';
                            }
                            if (value !== 'REQ' && value !== 'NR' && value !== 'LATER') {
                                value = 'REQ';
                            }
                            const sku = String(rowData['(Child) sku'] || '');
                            const parent = rowData.Parent != null ? String(rowData.Parent) : '';
                            let dotColor = '#22c55e';
                            let tip = 'REQ';
                            if (value === 'NR') {
                                dotColor = '#dc3545';
                                tip = '2BDC';
                            } else if (value === 'LATER') {
                                dotColor = '#facc15';
                                tip = 'LATER';
                            }
                            const skuAttr = ebay2EscHtmlAttr(sku);
                            const parentAttr = ebay2EscHtmlAttr(parent);
                            return (
                                '<div class="nrp-dot-cell position-relative d-flex justify-content-center align-items-center w-100" title="' +
                                ebay2EscHtmlAttr(tip + ' (click to change)') + '">' +
                                '<span class="nrp-status-dot" style="background-color:' + dotColor + ';" aria-hidden="true"></span>' +
                                '<select class="form-select form-select-sm nrp-nr-select position-absolute top-0 start-0 w-100 h-100" ' +
                                'data-sku="' + skuAttr + '" data-parent="' + parentAttr + '" ' +
                                'aria-label="NRP: ' + ebay2EscHtmlAttr(tip) + '">' +
                                '<option value="REQ"' + (value === 'REQ' ? ' selected' : '') + '>REQ</option>' +
                                '<option value="NR"' + (value === 'NR' ? ' selected' : '') + '>2BDC</option>' +
                                '<option value="LATER"' + (value === 'LATER' ? ' selected' : '') + '>LATER</option>' +
                                '</select></div>'
                            );
                        },
                        cellClick: function(e, cell) { e.stopPropagation(); }
                    },
                  
                    // {
                    //     title: "Listed",
                    //     field: "Listed",
                    //     formatter: "tickCross",
                    //     hozAlign: "center",
                    //     editor: true,
                    //     cellClick: function(e, cell) {
                    //         var currentValue = cell.getValue();
                    //         cell.setValue(!currentValue);
                    //     },
                    //     width: 100
                    // },
                    // {
                    //     title: "Live",
                    //     field: "Live",
                    //     formatter: "tickCross",
                    //     hozAlign: "center",
                    //     editor: true,
                    //     cellClick: function(e, cell) {
                    //         var currentValue = cell.getValue();
                    //         cell.setValue(!currentValue);
                    //     },
                    //     width: 100
                    // },

                    // === Campaign-Ads columns (ES BID / C BID / PROMOTE) ===
                    // Same source & formatters as /ebay2/campaign-ads. SKU-wise via listing_id; rows
                    // without a campaign-ads match stay visible with the data displayed as-is ('—').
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
                        title: "Clicks",
                        field: "rpt_clicks",
                        hozAlign: "center",
                        sorter: "number",
                        width: 100,
                        headerTooltip: "Clicks over the last 7 report days. Green = up vs the 7 days before, red = down. Click the dot for each day.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const parentHtml = ebay2ParentSumHtml(row, 'rpt_clicks', false);
                            if (parentHtml !== null) return parentHtml;
                            return ebayRptHistCell(row, 'rpt_clicks', 'rpt_clicks_prev', 'rpt_clicks_prev_date', 'rpt_clicks', false);
                        }
                    },
                    {
                        title: "Spend",
                        field: "rpt_spend",
                        hozAlign: "center",
                        sorter: "number",
                        width: 110,
                        headerTooltip: "Ad spend over the last 7 report days. Green = up vs the 7 days before, red = down. Click the dot for each day.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const parentHtml = ebay2ParentSumHtml(row, 'rpt_spend', true);
                            if (parentHtml !== null) return parentHtml;
                            return ebayRptHistCell(row, 'rpt_spend', 'rpt_spend_prev', 'rpt_spend_prev_date', 'rpt_spend', true);
                        }
                    },
                    {
                        title: "Sales",
                        field: "rpt_sales",
                        hozAlign: "center",
                        sorter: "number",
                        width: 100,
                        headerTooltip: "Sales count over the last 7 report days. Green = up vs the 7 days before, red = down. Click the dot for each day.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const parentHtml = ebay2ParentSumHtml(row, 'rpt_sales', false);
                            if (parentHtml !== null) return parentHtml;
                            return ebayRptHistCell(row, 'rpt_sales', 'rpt_sales_prev', 'rpt_sales_prev_date', 'rpt_sales', false);
                        }
                    },
                    {
                        title: "C BID",
                        field: "ca_bid_percentage",
                        hozAlign: "center",
                        sorter: "number",
                        width: 90,
                        headerTooltip: "Live eBay bid percentage. Hover a value for the source and what the Ads Rule PMT pushes.",
                        formatter: function(cell) {
                            const v = parseFloat(cell.getValue());
                            const cRow = cell.getRow().getData();
                            const cSync = ebay2TabBidSync(cRow);
                            const cDot = cSync
                                ? '<span class="eca-sync-dot is-' + cSync.color + '" title="' + escapeHtmlAttr(cSync.tip) + '"></span>'
                                : '';
                            const cWrap = function(inner) { return cSync ? '<span class="eca-sync-cell">' + cDot + inner + '</span>' : inner; };
                            if (isNaN(v)) return cWrap('<span class="text-muted">—</span>');
                            const color = v <= 4 ? '#dc3545' : v <= 7 ? '#ffc107' : v <= 13 ? '#198754' : '#e83e8c';
                            const cPmt = typeof window.ebayPmtDetail === 'function' ? window.ebayPmtDetail(cRow) : null;
                            const cOn = typeof window.ebayPmtRuleOn === 'function' && window.ebayPmtRuleOn();
                            const cData = ['Live bid on eBay now: ' + v.toFixed(1) + '%'];
                            if (cPmt && cPmt.bid !== null) cData.push('PMT BID (Ads Rule PMT, rule ' + cPmt.rule + '): ' + Number(cPmt.bid).toFixed(1) + '%');
                            const cTip = typeof window.ebayBidTipAttrs === 'function'
                                ? window.ebayBidTipAttrs({
                                    src: 'Live eBay bid (campaign ads, last pulled from eBay): the bid the ad is running at now',
                                    data: cData,
                                    steps: [
                                        'Read from eBay campaign ads: the bid the ad is running at (last pull).',
                                        cOn ? 'Ads Rule PMT is ON: it decides the bid per PARENT (family INV, OV L30 and eBay sold) and pushes it to every ad listing of that parent.' : 'Ads Rule PMT is off here, so no rule bid is pushed.',
                                        (cPmt && cPmt.bid !== null) ? (Math.abs(v - cPmt.bid) < 0.05 ? 'Live bid equals the PMT bid: up to date.' : 'Live bid differs from the PMT bid: it is pushed at the next run (every 30 minutes).') : 'No PMT bid for this row.'
                                    ],
                                    result: 'C BID ' + v.toFixed(1) + '%',
                                    pushed: typeof window.ebayBidPushedText === 'function' ? window.ebayBidPushedText(cRow) : '',
                                    pmtSteps: cPmt ? cPmt.steps : []
                                })
                                : '';
                            return cWrap('<span ' + cTip + ' style="color:' + color + '; font-weight:600;">' + v.toFixed(1) + '%</span>');
                        }
                    },
                    {
                        title: "Alert",
                        field: "_bid_alert",
                        width: 56,
                        hozAlign: "center",
                        headerSort: false,
                        headerTooltip: "Shown only when the S Bid push failed. A pending gap stays the yellow dot on C Bid.",
                        formatter: function(cell) {
                            const tip = ebay2TabBidAlertText(cell.getRow().getData());
                            if (!tip) return '';
                            const safe = (typeof escapeHtmlAttr === 'function') ? escapeHtmlAttr(tip) : tip;
                            return '<span class="eca-push-alert" title="' + safe + '" aria-label="' + safe + '">!</span>';
                        }
                    },
                    ...(typeof ebaySbidDiffColumns === 'function' ? ebaySbidDiffColumns() : []),
                    {
                        title: "S BID",
                        field: "s_bid",
                        hozAlign: "center",
                        width: 108,
                        headerTooltip: "eBay 2 Dil vs SBid is one bid per parent. Dil, Views, CVR, eBay Sold and Std NPFT % come from the parent row, then CVR / L30 View overlays, then the Min cap (a bid above ES Bid uses ES Bid). Every SKU under that parent shows the same S Bid. Orange dil means this S BID is from Dil and the listing has no ad running.",
                        sorter: function(a, b, aRow, bRow) {
                            return getCombinedSbid(aRow.getData()).bid - getCombinedSbid(bRow.getData()).bid;
                        },
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const res = getCombinedSbid(row);
                            if (res && res.off) {
                                return `<span class="fw-bold" style="color:#842029;" title="${res.title || 'Paused slab'}">OFF</span>`;
                            }
                            if (res.skip) {
                                const why = String(res.title || 'No S Bid').replace(/"/g, '&quot;');
                                return `<span style="color:#b45309; font-size:10px; font-weight:600; white-space:nowrap; cursor:help;" title="${why}">${res.short || 'No S Bid'}</span>`;
                            }
                            const color = res.bid > EBAY2_CHANNEL_ADS_PCT ? '#a00211' : '#28a745';
                            const title = res.title || 'Dil vs SBid';
                            const noAds = !isEbay2TabulatorParentRow(row) && !ebay2AdsAlreadyRunning(row);
                            const dilText = noAds
                                ? '<span style="color:#fd7e14;font-weight:700;margin-left:4px;" title="No ads. This S BID is from Dil.">dil</span>'
                                : '';
                            return `<span title="${title}" style="color:${color}; font-weight:700;">${Number(res.bid).toFixed(1)}%</span>${dilText}`;
                        }
                    },
@include('market-places.partials.ebay-pmt-multibuy', ['pmtPart' => 'columns', 'pmtAccount' => 'ebay2', 'pmtSbidFallback' => true])
                    {
                        title: "PROMOTE",
                        field: "ca_promote_with_ad",
                        hozAlign: "center",
                        headerTooltip: "eBay Promotion eligibility status (from /ebay2/campaign-ads)",
                        width: 140,
                        formatter: function(cell) {
                            const v = cell.getValue();
                            if (!v) return '<span class="text-muted">—</span>';
                            const map = {
                                'RECOMMENDED':        { color: '#198754', bg: '#d1f5e0', label: '⭐ Eligible' },
                                'OPTIONAL':           { color: '#856404', bg: '#fff3cd', label: '⚡ Optional' },
                                'AD_ALREADY_CREATED': { color: '#0d6efd', bg: '#cfe2ff', label: '📢 In Campaign' },
                                'NOT_RECOMMENDED':    { color: '#6c757d', bg: '#f8f9fa', label: '— Not Rec.' },
                                'UNDETERMINED':       { color: '#6c757d', bg: '#f8f9fa', label: '? Unknown' },
                            };
                            const s = map[v] || { color: '#6c757d', bg: '#f8f9fa', label: v };
                            return `<span style="color:${s.color}; background:${s.bg}; padding:2px 6px; border-radius:4px; font-size:11px; font-weight:600;">${s.label}</span>`;
                        }
                    }
                ]
            });
            window.table = table;

            $(document).on('change', '#ebay2-table .nrp-nr-select', function() {
                const $el = $(this);
                const newValue = String($el.val() || '').trim();
                const sku = $el.data('sku');
                const parent = $el.data('parent');
                if (!sku || !table) return;
                const rows = table.searchRows('(Child) sku', '=', sku);
                const row = rows && rows.length ? rows[0] : null;
                const prevRaw = row ? String(row.getData().nrp ?? '').trim().toUpperCase() : '';
                const prevSelect = (prevRaw === 'NR' || prevRaw === 'LATER') ? prevRaw : 'REQ';
                ebay2UpdateForecastNrp(
                    { sku: sku, parent: parent, value: newValue },
                    function() {
                        if (row) {
                            row.update({ nrp: newValue }, true);
                            const nrCell = row.getCells().find(function(c) { return c.getField() === 'nrp'; });
                            if (nrCell) nrCell.reformat();
                        }
                        if (typeof showToast === 'function') showToast('NRP saved', 'success');
                    },
                    function() {
                        $el.val(prevSelect);
                    }
                );
            });

            // SKU / Parent search — go through applyFilters so view-mode (SKU vs Parents) is not wiped
            $('#sku-search, #parent-search').on('keyup', function() {
                applyFilters();
            });

            // NR/REQ dropdown change handler
            $(document).on('change', '.nr-req-dropdown', function() {
                const $select = $(this);
                const value = $select.val();
                
                // Find the row and get SKU
                const $cell = $select.closest('.tabulator-cell');
                const row = table.getRow($cell.closest('.tabulator-row')[0]);
                
                if (!row) {
                    console.error('Could not find row');
                    return;
                }
                
                const sku = row.getData()['(Child) sku'];
                
                // Update the row data
                row.update({nr_req: value});
                
                // Save to database using listing_ebaytwo endpoint (saves to ebay_two_listing_status table)
                $.ajax({
                    url: '/listing_ebaytwo/save-status',
                    method: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        sku: sku,
                        nr_req: value
                    },
                    success: function(response) {
                        if (response.status === 'success') {
                            console.log('NR/REQ saved successfully for', sku, 'value:', value);
                            const message = value === 'REQ' ? 'REQ updated' : (value === 'NR' ? 'NR updated' : 'Status cleared');
                            showToast('success', message);
                        } else {
                            showToast('error', response.message || 'Failed to save status');
                        }
                    },
                    error: function(xhr) {
                        console.error('Failed to save NR/REQ for', sku, 'Error:', xhr.responseText);
                        showToast('error', `Failed to save NR/REQ for ${sku}`);
                    }
                });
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

                // Validate and save ratings field (must be between 0 and 5)
                if (field === 'rating') {
                    var numValue = parseFloat(value);
                    if (isNaN(numValue) || numValue < 0 || numValue > 5) {
                        alert('Ratings must be a number between 0 and 5');
                        cell.setValue(data.rating || 0); // Revert to original value
                        return;
                    }
                    
                    // Save rating to database
                    $.ajax({
                        url: '/update-ebay-rating',
                        method: 'POST',
                        data: {
                            sku: data['(Child) sku'],
                            rating: numValue,
                            _token: $('meta[name=\"csrf-token\"]').attr('content')
                        },
                        success: function(response) {
                            console.log('Rating saved successfully');
                            showToast('success', 'Rating updated successfully');
                            // Update the row data
                            row.update({rating: numValue});
                        },
                        error: function(xhr) {
                            console.error('Error saving rating:', xhr.responseText);
                            showToast('error', 'Error saving rating');
                            cell.setValue(data.rating || 0); // Revert on error
                        }
                    });
                    return;
                }

                if (field === 'SPRICE') {
                    // Save SPRICE and recalculate SPFT, SROI
                    const row = cell.getRow();
                    ebay2SafeRowUpdate(row, { SPRICE_STATUS: 'processing' });
                    
                    saveSpriceWithRetry(data['(Child) sku'], value, row)
                        .then((response) => {
                            const autoPush = typeof chPushSpriceAutoPushAllowed === 'function'
                                ? chPushSpriceAutoPushAllowed()
                                : (typeof chPromoPageReloadPushAllowed === 'function' ? chPromoPageReloadPushAllowed() : true);
                            showToast('success', autoPush
                                ? 'S PRC saved — eBay 2 push queued (page close OK)'
                                : 'S PRC saved — auto-push is off');
                        })
                        .catch((error) => {
                            showToast('error', 'Failed to save SPRICE');
                        });
                } else if (field === 'Listed' || field === 'Live') {
                    // Save Listed/Live status
                    $.ajax({
                        url: '/update-listed-live-ebay',
                        method: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}',
                            sku: data['(Child) sku'],
                            field: field,
                            value: value
                        },
                        success: function(response) {
                            showToast('success', field + ' status updated successfully');
                        },
                        error: function(error) {
                            showToast('error', 'Failed to update ' + field + ' status');
                        }
                    });
                }
            });

            // Apply filters
            // Clearance "C" badge: count + click-to-filter (partials/channel-clearance-badge).
            if (window.chClr) chClr.init({ badgeId: 'ebay2-clearance-badge', getTable: function() { return table; }, applyFilters: function() { applyFilters(); } });
            function applyFilters() {
                const viewModeFilter = $('#view-mode-filter').val() || 'sku';
                const inventoryFilter = $('#inventory-filter').val();
                const el30Filter = $('#el30-filter').val();
                const nrlFilter = $('#nrl-filter').val();
                const gpftFilter = $('#gpft-filter').val();
                const roiFilter = $('#roi-filter').val();
                const nroiFilter = $('#nroi-filter').val() || 'all';
                const npftFilter = $('#npft-filter').val() || 'all';
                const cvrFilter = $('#cvr-filter').val();
                const cvrTrendFilter = $('#cvr-trend-filter').val();
                const spriceFilter = $('#sprice-filter').val();
                const dilFilter = $('#dil-filter').val() || 'all';
                const priceMin = parseFloat($('#price-min-filter').val());
                const priceMax = parseFloat($('#price-max-filter').val());
                const skuSearch = ($('#sku-search').val() || '').trim();
                const parentSearch = ($('#parent-search').val() || '').trim();

                function runEbay2Filters() {
                table.clearFilter(true);
                if (window.chClr && chClr.filterOn()) table.addFilter(chClr.filterFn);

                // View mode: ALL (Parent + SKU) · Parents · SKU
                // Dataset is already sliced below; keep addFilter so PARENT rows cannot reappear.
                if (viewModeFilter === 'parent') {
                    table.addFilter(function(data) {
                        return isEbay2TabulatorParentRow(data);
                    });
                } else if (viewModeFilter === 'sku') {
                    table.addFilter(function(data) {
                        return !isEbay2TabulatorParentRow(data);
                    });
                }

                // Same as Amazon: blue click = only INV > 0, Price ≠ S PRC SKUs. Other filters do not stack,
                // so the row count matches the badge.
                if (blueTriangleFilterActive) {
                    table.addFilter(function(data) {
                        return ebay2HasBlueTriangle(data);
                    });
                    updateCalcValues();
                    updateSummary();
                    setTimeout(function() {
                        if (typeof ebay2UpdatePaginationCounter === 'function') ebay2UpdatePaginationCounter();
                        updateSelectAllCheckbox();
                    }, 100);
                    return;
                }

                if (skuSearch) {
                    const skuQ = skuSearch.toUpperCase();
                    table.addFilter(function(data) {
                        if (viewModeFilter === 'sku' && isEbay2TabulatorParentRow(data)) return false;
                        const sku = String(data['(Child) sku'] || data.sku || '').toUpperCase();
                        return sku.includes(skuQ);
                    });
                }
                if (parentSearch) {
                    const parentQ = parentSearch.toUpperCase();
                    table.addFilter(function(data) {
                        const p = String(data.Parent || '').toUpperCase();
                        const key = ebay2NormalizeParentKey(data.Parent || data['(Child) sku'] || '').toUpperCase();
                        return p.includes(parentQ) || key.includes(parentQ);
                    });
                }

                // ALL and Parents keep parent rows. INV / E L30 / CVR filters were
                // dropping every parent, so ALL looked the same as SKU.
                const keepParentRows = (viewModeFilter === 'all' || viewModeFilter === 'parent');
                const addRowFilter = table.addFilter.bind(table);
                if (keepParentRows) {
                    table.addFilter = function(fn) {
                        return addRowFilter(function(data) {
                            if (isEbay2TabulatorParentRow(data)) return true;
                            return fn(data);
                        });
                    };
                }

                // INV filter — same as /ebay-tabulator-view (Shopify INV, not eBay Stock)
                if (inventoryFilter === 'zero') {
                    table.addFilter(function(data) {
                        return (parseFloat(data['INV'] || 0) || 0) === 0;
                    });
                } else if (inventoryFilter === 'more') {
                    table.addFilter(function(data) {
                        return (parseFloat(data['INV'] || 0) || 0) > 0;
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

                if (nrlFilter !== 'all') {
                    table.addFilter(function(data) {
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
                        // const isParent = data.Parent && data.Parent.startsWith('PARENT');
                        // if (isParent) return true;
                        
                        // GPFT% is stored as a number, not a string with %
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
                        // Same value the NROI% column shows. Parent rows have no LP/price of their own, so they pass.
                        const net = ebay2ComputeNetRoi(data, 'eBay Price');
                        if (net == null || !isFinite(net)) return isEbay2TabulatorParentRow(data);
                        if (nroiFilter === 'lt-40') return net < 40;
                        if (nroiFilter === '40-70') return net >= 40 && net < 70;
                        if (nroiFilter === '70-125') return net >= 70 && net < 125;
                        if (nroiFilter === 'gte-125') return net >= 125;
                        return true;
                    });
                }

                if (npftFilter !== 'all') {
                    table.addFilter(function(data) {
                        // Same value the NPFT% column shows: GPFT% − channel Ads%.
                        const ads = parseFloat(EBAY2_CHANNEL_ADS_PCT) || 0;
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
                        if (isEbay2TabulatorParentRow(data)) return true;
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
                        const sprice = data.SPRICE;
                        if (sprice == null || sprice === '') return true;
                        const num = parseFloat(sprice);
                        return isNaN(num) || num <= 0;
                    });
                }

                // Price (Prc / eBay Price) min–max
                if (!isNaN(priceMin) || !isNaN(priceMax)) {
                    table.addFilter(function(data) {
                        const price = parseFloat(data['eBay Price'] || 0) || 0;
                        if (!isNaN(priceMin) && price < priceMin) return false;
                        if (!isNaN(priceMax) && price > priceMax) return false;
                        return true;
                    });
                }

                // Badge Filters (only E Stock > 0)
                if (zeroSoldFilterActive) {
                    table.addFilter(function(data) {
                        const ebayL30 = parseFloat(data['eBay L30']) || 0;
                        const estock = parseFloat(data['E Stock'] || 0) || 0;
                        return ebayL30 === 0 && estock > 0;
                    });
                }

                if (moreSoldFilterActive) {
                    table.addFilter(function(data) {
                        const ebayL30 = parseFloat(data['eBay L30']) || 0;
                        const estock = parseFloat(data['E Stock'] || 0) || 0;
                        return ebayL30 > 0 && estock > 0;
                    });
                }

                if (blueTriangleFilterActive) {
                    table.addFilter(function(data) {
                        return ebay2HasBlueTriangle(data);
                    });
                }
                if (redTriangleFilterActive) {
                    table.addFilter(function(data) {
                        return ebay2HasRedTriangle(data);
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
                if (endedListingFilterActive) {
                    table.addFilter(function(data) {
                        return ebay2IsEndedListing(data);
                    });
                }

                if (dilFilter !== 'all') {
                    table.addFilter(function(data) {
                        const dil = (typeof chPromoSkuDil === 'function')
                            ? chPromoSkuDil(data)
                            : (function() {
                                const INV = parseFloat(data['INV'] || 0);
                                const OVL30 = parseFloat(data['L30'] || 0);
                                return INV === 0 ? 0 : (OVL30 / INV) * 100;
                            })();

                        if (dilFilter === 'red') return dil < 25;
                        if (dilFilter === 'green') return dil >= 25 && dil < 50;
                        if (dilFilter === 'pink') return dil >= 50;
                        return true;
                    });
                }

                if (keepParentRows) table.addFilter = addRowFilter;

                // Parents are loaded first, so a plain sort hides child SKUs behind
                // hundreds of PARENT rows. ALL keeps each family together: parent, then SKUs.
                ebay2StampAllOrder(allTableData);
                if (viewModeFilter === 'all') {
                    ebay2AllFamilySort = true;
                    table.setSort('_ebay2_all_ord', 'asc');
                } else if (ebay2AllFamilySort) {
                    ebay2AllFamilySort = false;
                    table.setSort('SCVR', 'asc');
                }

                updateCalcValues();
                updateSummary();
                // Update select-all + pagination counter after filter is applied (same as eBay 1)
                setTimeout(function() {
                    if (typeof ebay2UpdatePaginationCounter === 'function') ebay2UpdatePaginationCounter();
                    updateSelectAllCheckbox();
                }, 100);
                } // end runEbay2Filters

                if (!table) return;

                // Bind the table to the ALL / Parents / SKU slice. Never restore the full
                // dataset while SKU is selected — that was leaking PARENT rows back in.
                const viewRows = ebay2RowsForViewMode(viewModeFilter, allTableData);
                ebay2StampAllOrder(viewRows);
                const needReplace = allTableData.length && (
                    ebay2BoundViewMode !== viewModeFilter
                    || table.getDataCount() !== viewRows.length
                );
                if (needReplace) {
                    if (ebay2FiltersBusy) {
                        ebay2FiltersPending = true;
                        return;
                    }
                    ebay2FiltersBusy = true;
                    ebay2SkipNextDataLoadedFilter = true;
                    table.setData(viewRows).then(function() {
                        ebay2BoundViewMode = viewModeFilter;
                        runEbay2Filters();
                    }).catch(function() {
                        ebay2SkipNextDataLoadedFilter = false;
                        ebay2BoundViewMode = viewModeFilter;
                        runEbay2Filters();
                    }).finally(function() {
                        ebay2FiltersBusy = false;
                        if (ebay2FiltersPending) {
                            ebay2FiltersPending = false;
                            applyFilters();
                        }
                    });
                } else {
                    ebay2BoundViewMode = viewModeFilter;
                    runEbay2Filters();
                }
            }

            $('#view-mode-filter, #inventory-filter, #el30-filter, #nrl-filter, #gpft-filter, #roi-filter, #nroi-filter, #npft-filter, #cvr-filter, #cvr-trend-filter, #sprice-filter, #dil-filter').on('change', function() {
                applyFilters();
            });

            $('#growth-sign-filter, #el30-trend-filter, #pel7-trend-filter').on('change', function() {
                applyFilters();
            });

            // Price (Prc) min–max — apply on change / Enter; light debounce while typing
            let priceRangeFilterTimer = null;
            $('#price-min-filter, #price-max-filter').on('change', function() {
                applyFilters();
            }).on('input', function() {
                clearTimeout(priceRangeFilterTimer);
                priceRangeFilterTimer = setTimeout(function() { applyFilters(); }, 350);
            }).on('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    clearTimeout(priceRangeFilterTimer);
                    applyFilters();
                }
            });

            // No-op kept for backward compatibility with other call sites.
            function applySectionColumnVisibility(_sectionVal) {
                if (table && table.redraw) table.redraw(true);
            }
            
            // Update PFT% and ROI% calc values
            function updateCalcValues() {
                const data = table.getData("active");
                let totalSales = 0;
                let totalProfit = 0;
                let sumLp = 0;
                
                data.forEach(row => {
                    const profit = parseFloat(row['Total_pft']) || 0;
                    const salesL30 = parseFloat(row['T_Sale_l30']) || 0;
                    // Only add if both values are > 0 (matching inc/dec page logic)
                    if (profit > 0 && salesL30 > 0) {
                        totalProfit += profit;
                        totalSales += salesL30;
                    }
                    sumLp += parseFloat(row['LP_productmaster']) || 0;
                });
                
                
            }

            // Update summary badges - use filtered data for accurate counts
            // Shared partials (S PRC save, push queue) recount the badges through window.updateSummary.
            window.updateSummary = function() { try { return updateSummary(); } catch (e) { /* table not ready yet */ } };
            function updateSummary() {
                try { if (window.chClr) chClr.refresh(); } catch (e) { /* ignore */ }
                // Use active (filtered) data for all counts to match what's actually visible
                const data = table.getData('active');
                
                let totalPftAmt = 0;
                let totalSalesAmt = 0;
                let totalLpAmt = 0;
                let totalFbaL30 = 0;
                let zeroSoldCount = 0;
                let moreSoldCount = 0;

                data.forEach(row => {
                    const estock = parseFloat(row['E Stock'] || 0) || 0;
                    const ebayL30 = parseFloat(row['eBay L30'] || 0);
                    
                    if (estock > 0) {
                        totalPftAmt += parseFloat(row['Total_pft'] || 0);
                        totalSalesAmt += parseFloat(row['T_Sale_l30'] || 0);
                        totalLpAmt += parseFloat(row['LP_productmaster'] || 0) * ebayL30;
                        totalFbaL30 += ebayL30;

                        // Count sold
                        if (ebayL30 === 0) zeroSoldCount++;
                        else moreSoldCount++;
                    }
                });

                // Calculate weighted average price
                let totalWeightedPrice = 0;
                let totalL30 = 0;
                data.forEach(row => {
                    if (parseFloat(row['E Stock'] || 0) > 0) {
                        const price = parseFloat(row['eBay Price'] || 0);
                        const l30 = parseFloat(row['eBay L30'] || 0);
                        totalWeightedPrice += price * l30;
                        totalL30 += l30;
                    }
                });
                const avgPrice = totalL30 > 0 ? totalWeightedPrice / totalL30 : 0;

                // Views / CVR / L7: full child dataset, E Stock > 0. Do not use
                // filtered/parent rows — INV>0 or ALL view was dropping OOS-Shopify
                // listings or double-counting PARENT aggregates.
                let totalViews = 0;
                let totalL7Views = 0;
                let l7Count = 0;
                ebay2ListingViewsScopeRows().forEach(row => {
                    totalViews += parseFloat(row.views || 0);
                    totalL7Views += parseFloat(row.l7_views || 0);
                    l7Count++;
                });
                // Same as /ebay-tabulator-view and /ebay3-tabulator-view:
                // CVR = Sold Qty (orders L30) ÷ Σ Views × 100.
                const avgCVR = totalViews > 0 ? (ORDERS_L30_TOTAL_QTY / totalViews * 100) : 0;
                const avgL7Views = l7Count > 0 ? (totalL7Views / l7Count) : 0;
                const prevAvgL7Views = avgL7ViewsGlobal;
                avgL7ViewsGlobal = avgL7Views;

                // Update all badges
                $('#zero-sold-count').text(zeroSoldCount.toLocaleString());
                $('#more-sold-count').text(moreSoldCount.toLocaleString());

                $('#total-pft-amt-badge').text('Total PFT: $' + Math.round(totalPftAmt).toLocaleString());
                // Sales / GPFT% / GROI% — ebay2_order_metrics (same as /ebay2/daily-sales + master).
                
                $('#total-sales-amt-badge').text('Sales: $' + Math.round(ORDERS_L30_TOTAL_SALES).toLocaleString());
                $('#avg-gpft-badge').text('GPFT: ' + Math.round(ORDERS_L30_GPFT) + '%');
                $('#groi-percent-badge').text('GROI: ' + Math.round(ORDERS_L30_GROI) + '%');
                // NPFT% = GPFT% − Ads%. NROI% = (GPFT$ − Ad Spend) / COGS × 100 (Amazon formula).
                $('#npft-percent-badge').text('NPFT: ' + Math.round(ORDERS_L30_GPFT - EBAY2_CHANNEL_ADS_PCT) + '%');
                const nroiBadge = (ORDERS_L30_COGS > 0)
                    ? ((ORDERS_L30_PFT - EBAY2_AD_SPEND) / ORDERS_L30_COGS) * 100
                    : ORDERS_L30_NROI;
                $('#nroi-percent-badge').text('NROI: ' + Math.round(nroiBadge) + '%');

                
                $('#avg-price-badge').text('Prc: $' + avgPrice.toFixed(2));
                $('#avg-cvr-badge').text('CVR: ' + avgCVR.toFixed(2) + '%');
                $('#total-views-badge').text('Views: ' + totalViews.toLocaleString());
                let dilOvL30 = 0, dilInv = 0;
                (allTableData || []).forEach(function(row) {
                    if (typeof isEbay2TabulatorParentRow === 'function' && isEbay2TabulatorParentRow(row)) return;
                    dilOvL30 += parseFloat(row['L30'] || 0) || 0;
                    dilInv += parseFloat(row['INV'] || 0) || 0;
                });
                if (window.AnalyticsDilBadge) {
                    AnalyticsDilBadge.set(dilInv > 0 ? (dilOvL30 / dilInv) * 100 : 0, dilOvL30, dilInv);
                }
                $('#avg-l7-views-badge').text('L7: ' + avgL7Views.toFixed(1));

                let blueTriangleCount = 0;
                let redTriangleCount = 0;
                let endedListingCount = 0;
                const triangleRows = (allTableData && allTableData.length) ? allTableData : table.getData();
                triangleRows.forEach(function(row) {
                    if (ebay2HasBlueTriangle(row)) blueTriangleCount++;
                    if (ebay2HasRedTriangle(row)) redTriangleCount++;
                    if (ebay2IsEndedListing(row)) endedListingCount++;
                });
                $('#ebay2-blue-triangle-badge').html(
                    '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
                );
                $('#ebay2-red-triangle-badge').html(
                    '<i class="fas fa-exclamation-triangle"></i> ' + redTriangleCount.toLocaleString()
                );
                $('#ebay2-ended-listing-badge').html(
                    '<i class="fas fa-exclamation-triangle"></i> ' + endedListingCount.toLocaleString()
                );
                if (window.PriceGtLmpBadge) {
                    PriceGtLmpBadge.paint('#ebay2-red-triangle-badge', redTriangleCount);
                    PriceGtLmpBadge.report('ebay2', redTriangleCount);
                    PriceGtLmpBadge.setOutline(document.getElementById('ebay2-red-triangle-badge'), redTriangleFilterActive);
                }
                if (window.LmpMissingBadge) {
                    LmpMissingBadge.update('#ebay2-lmp-missing-badge', triangleRows, 'ebay2');
                }
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.update('#ebay2-purple-triangle-badge', triangleRows, 'ebay2', 'eBay Price');
                }
                syncEbay2TriangleBadgeState();

                // Repaint L7 View colours when the avg changes.
                if (table && Math.abs(prevAvgL7Views - avgL7Views) > 0.0001) {
                    table.redraw(false);
                }
            }

            function classifyEbay2Column(field, title) {
                const f = String(field || '');
                // Every discount column goes under one Discounts header.
                if (/^(age|dil|lmp|moq_m|buss|pricing|roi|zero_sold|cvr|review|sum)_discount(_amt)?$|^t_discounts$/i.test(f)) return 'discounts';
                const t = String(title || field || '').replace(/<[^>]*>/g, '');
                const fl = f.toLowerCase();
                const tl = t.toLowerCase();
                const blob = fl + ' ' + tl;

                if (
                    /^(views|l7_views|l7_views_chg_pct|l7_views_prev|_ads_pct|rpt_clicks|rpt_spend|rpt_sales|ca_bid_percentage|ca_suggested_bid|s_bid|ca_promote_with_ad|_bid_alert|sbid_diff_.+|sbid_total_discount)$/i.test(f) ||
                    /\b(ads\s*%|es\s*bid|c\s*bid|s\s*bid|promote|l30\s*view|l7\s*view)\b/i.test(t) ||
                    /\b(bid|promote|ads)\b/i.test(blob)
                ) {
                    return 'advertisement';
                }

                if (
                    /^(eBay Price|STANDARD_PRICE|GPFT%|PFT %|ROI%|NROI|lmp_price|linked_lmp_skus|linked_lmp_sku_add|SPRICE|SGPFT|SPFT|SGROI|SROI|E Dil%|SCVR|CVR_45|CVR_60|prmt_pct|cpn_pct|zero_sold|dsc|appr|push_prc)$/i.test(f) ||
                    /\b(prc|price|std\s*prc|gpft|npft|groi|nroi|lmp|t\s*prc|target|s\s*prc|s\s*gpft|s\s*pft|s\s*groi|sroi|dil|cvr|prmt|cpn|t\s*promo|dsc|appr|push\s*prc)\b/i.test(tl) ||
                    /^\+$/i.test(t)
                ) {
                    return 'pricing';
                }

                if (
                    /^(image_path|Parent|\(Child\) sku|excel_category|INV|L30|rating|links_column|E Stock|nr_req|nrp|NRL|NR|eBay L30|eBay L7|eBay L45|eBay L60|growth_percent)$/i.test(f) ||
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
                    { key: 'advertisement', label: 'Advertisement' },
                    { key: 'others', label: 'Others' }
                ],
                fallbackGroup: 'others',
                showAll: true
            };
            const tcmHooks = {
                classify: function(field, title) { return classifyEbay2Column(field, title); },
                skip: function(field) {
                    return field === '_parent_expand' || field === '_select' || field === '_ebay2_all_ord'
                        || /^(cvr_up_dn|t_discounts|zero_sold_prmt|gt_sold_pct)$/i.test(field);
                },
                forceVisible: function(field) {
                    if (field === 'ca_bid_percentage' || field === '_bid_alert' || field === 'rpt_clicks'
                        || field === 'rpt_spend' || field === 'rpt_sales') return true;
                    return undefined;
                }
            };
            @include('partials.tabulator-column-manager')

            // Wait for table to be built
            table.on('tableBuilt', function() {
                applyColumnVisibilityFromServer();
                buildColumnDropdown();
            });

            table.on('dataLoaded', function() {
                if (typeof renderDilSbidTable === 'function' && document.getElementById('dilSbidRuleModal')?.classList.contains('show')) {
                    renderDilSbidTable();
                }
                if (ebay2SkipNextDataLoadedFilter) {
                    ebay2SkipNextDataLoadedFilter = false;
                } else if (allTableData.length) {
                    applyFilters();
                }
                if (typeof chPromoInvalidateListingDilCache === 'function') {
                    chPromoInvalidateListingDilCache({ skipApply: true });
                }
                if (typeof dilSbidClearListingCache === 'function') {
                    dilSbidClearListingCache();
                }
                updateCalcValues();
                updateSummary();
                $(document).trigger('ebay2-tabulator-data-loaded');
                // Refresh checkboxes to reflect selectedSkus set (matching Amazon approach)
                setTimeout(function() {
                    $('.sku-select-checkbox').each(function() {
                        const sku = $(this).data('sku');
                        $(this).prop('checked', selectedSkus.has(sku));
                    });
                    updateSelectAllCheckbox();
                    // Initialize Bootstrap tooltips for dynamically created elements
                    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
                    tooltipTriggerList.forEach(function (tooltipTriggerEl) {
                        new bootstrap.Tooltip(tooltipTriggerEl);
                    });
                }, 100);
            });

            // Also initialize tooltips when table is rendered (matching Amazon approach)
            table.on('renderComplete', function() {
                if (typeof ebay2UpdatePaginationCounter === 'function') ebay2UpdatePaginationCounter();
                setTimeout(function() {
                    // Refresh checkboxes to reflect selectedSkus set
                    $('.sku-select-checkbox').each(function() {
                        const sku = $(this).data('sku');
                        $(this).prop('checked', selectedSkus.has(sku));
                    });
                    updateSelectAllCheckbox();
                    // Initialize Bootstrap tooltips for dynamically created elements
                    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
                    tooltipTriggerList.forEach(function (tooltipTriggerEl) {
                        new bootstrap.Tooltip(tooltipTriggerEl);
                    });
                }, 100);
            });

            table.on('pageLoaded', function() {
                if (typeof ebay2UpdatePaginationCounter === 'function') ebay2UpdatePaginationCounter();
                $('.sku-select-checkbox').each(function() {
                    const sku = $(this).data('sku');
                    $(this).prop('checked', selectedSkus.has(sku));
                });
                updateSelectAllCheckbox();
            });

            function setEbay2ColumnVisible(field, visible) {
                if (!field || !table) return;
                table.getColumns().forEach(function(col) {
                    const def = col.getDefinition();
                    if (def.field !== field) return;
                    if (visible) col.show();
                    else col.hide();
                });
            }

            // Toggle functionality removed - only PMT Spend L30 shown now
            document.addEventListener("click", function(e) {
                // Copy SKU to clipboard
                if (e.target.classList.contains("copy-sku-btn")) {
                    const sku = e.target.getAttribute("data-sku");
                    
                    // Copy to clipboard
                    navigator.clipboard.writeText(sku).then(function() {
                        showToast('success', `SKU "${sku}" copied to clipboard!`);
                    }).catch(function(err) {
                        // Fallback for older browsers
                        const textarea = document.createElement('textarea');
                        textarea.value = sku;
                        document.body.appendChild(textarea);
                        textarea.select();
                        document.execCommand('copy');
                        document.body.removeChild(textarea);
                        showToast('success', `SKU "${sku}" copied to clipboard!`);
                    });
                }

                // View SKU chart (Price or CVR from column / SKU info icon) — same as /ebay-tabulator-view
                if (e.target.closest('.view-sku-chart')) {
                    e.preventDefault();
                    e.stopPropagation();
                    const el = e.target.closest('.view-sku-chart');
                    const sku = el.getAttribute('data-sku');
                    currentSkuChartMetric = (el.getAttribute('data-metric') || 'price');
                    currentSku = sku;
                    $('#modalSkuName').text(sku);
                    $('#sku-chart-days-filter').val('30');
                    currentReportListingId = el.getAttribute('data-listing') || '';
                    const metricLabels = { cvr: 'CVR%', views: 'L30 View', l7_views: 'L7 View', rpt_clicks: 'Clicks', rpt_spend: 'Spend', rpt_sales: 'Sales' };
                    const metricLabel = metricLabels[currentSkuChartMetric] || 'Price';
                    const rangeSuffix = String(currentSkuChartMetric).indexOf('rpt_') === 0 ? ' (daily report · PT)' : ' (Rolling L30 · PT)';
                    $('#skuChartModalSuffix').text(metricLabel + rangeSuffix);
                    $('#skuChartLoading').show();
                    $('#skuChartContainer').hide();
                    $('#chart-no-data-message').hide();
                    loadSkuMetricsData(sku, 30);
                    $('#skuMetricsModal').modal('show');
                }
            });

            // Toast notification
            function showToast(type, message) {
                const toast = $(`
                    <div class="toast align-items-center text-white bg-${type === 'success' ? 'success' : 'danger'} border-0" role="alert">
                        <div class="d-flex">
                            <div class="toast-body">${message}</div>
                            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                        </div>
                    </div>
                `);
                $('.toast-container').append(toast);
                const bsToast = new bootstrap.Toast(toast[0]);
                bsToast.show();
                setTimeout(() => toast.remove(), 3000);
            }

            // Export column mapping (field -> display name)
            const exportColumnMapping = {
                'Parent': 'Parent',
                '(Child) sku': 'SKU',
                'INV': 'INV',
                'L30': 'L30',
                'E Dil%': 'Dil%',
                'eBay L30': 'eBay L30',
                'eBay L7': 'EL7 Sold',
                'p_el7': 'PEL30',
                'eBay L60': 'eBay L60',
                'growth_percent': 'Growth',
                'eBay Price': 'eBay Price',
                'lmp_price': 'LMP',
                'linked_lmp_skus': 'Sku Link LMP',
                'T_Sale_l30': 'Total Sales L30',
                'Total_pft': 'Total Profit',
                'PFT %': 'NPFT%',
                'ROI%': 'GROI%',
                'NROI': 'NROI%',
                'GPFT%': 'GPFT%',
                'views': 'Views',
                'E Stock': 'E Stock',
                'nr_req': 'NR/REQ',
                'SPRICE': 'SPRICE',
                'SPFT': 'SNPFT',
                'SGROI': 'SGROI%',
                'SROI': 'SNROI%',
                'SGPFT': 'SGPFT',
                'Listed': 'Listed',
                'Live': 'Live',
                'SCVR': 'SCVR',
                'LT_O_CVR': 'LT O CVR',
                'CVR_VS_LTO': 'CVR Δ',
                'ebay2_ship': 'eBay2 Ship',
                'LP_productmaster': 'LP',
                'rpt_clicks': 'Clicks',
                'rpt_spend': 'Spend',
                'rpt_sales': 'Sales',
                'ca_suggested_bid': 'ES BID',
                'sbid_diff_dil': 'Dil',
                'sbid_diff_views': 'Views',
                'sbid_diff_cvr': 'CVR %',
                'sbid_diff_sold': 'eBay Sold',
                'sbid_diff_npft': 'Std NPFT %',
                'sbid_diff_cvrAdj': 'CVR up / down',
                'sbid_diff_viewAdj': 'L30 View up / down',
                'sbid_total_discount': 'Sum S Bid',
                's_bid': 'S BID',
                'ca_bid_percentage': 'C BID',
                'ca_promote_with_ad': 'PROMOTE'
            };

            // Build export columns list
            function buildExportColumnsList() {
                const container = document.getElementById('export-columns-list');
                container.innerHTML = '';
                
                const columns = table.getColumns().filter(col => {
                    const field = col.getField();
                    return field && exportColumnMapping[field] && field !== '_select';
                });

                columns.forEach(col => {
                    const field = col.getField();
                    const displayName = exportColumnMapping[field];
                    
                    const div = document.createElement('div');
                    div.className = 'form-check mb-2';
                    div.innerHTML = `
                        <input class="form-check-input export-column-checkbox" type="checkbox" 
                               value="${field}" id="export-col-${field}" checked>
                        <label class="form-check-label" for="export-col-${field}">
                            ${displayName}
                        </label>
                    `;
                    container.appendChild(div);
                });
            }

            // Select all export columns
            $('#select-all-export-columns').on('click', function() {
                $('.export-column-checkbox').prop('checked', true);
            });

            // Deselect all export columns
            $('#deselect-all-export-columns').on('click', function() {
                $('.export-column-checkbox').prop('checked', false);
            });

            // Confirm export
            $('#confirm-export-btn').on('click', function() {
                const selectedColumns = [];
                $('.export-column-checkbox:checked').each(function() {
                    selectedColumns.push($(this).val());
                });

                if (selectedColumns.length === 0) {
                    showToast('error', 'Please select at least one column to export');
                    return;
                }

                // Build export URL with selected columns
                const columnsParam = encodeURIComponent(JSON.stringify(selectedColumns));
                const exportUrl = `/export-ebay2-pricing-data?columns=${columnsParam}`;
                
                // Close modal and trigger download
                $('#exportModal').modal('hide');
                window.location.href = exportUrl;
            });

            // When export modal is shown, build the columns list
            $('#exportModal').on('show.bs.modal', function() {
                if (table) {
                    buildExportColumnsList();
                }
            });

            // Import Ratings Modal Handler
            $('#importForm').on('submit', function(e) {
                e.preventDefault();

                const formData = new FormData();
                const file = $('#csvFile')[0].files[0];

                if (!file) {
                    showToast('error', 'Please select a CSV file');
                    return;
                }

                formData.append('file', file);
                formData.append('_token', '{{ csrf_token() }}');

                const uploadBtn = $('#uploadBtn');
                uploadBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Importing...');

                $.ajax({
                    url: '/import-ebay-ratings',
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(response) {
                        uploadBtn.prop('disabled', false).html('<i class="fa fa-upload"></i> Import');
                        $('#importModal').modal('hide');
                        $('#csvFile').val('');
                        showToast('success', response.success || 'Ratings imported successfully');
                        
                        // Reload table data
                        setTimeout(() => {
                            table.setData(ebay2TableDataUrl());
                        }, 1000);
                    },
                    error: function(xhr) {
                        uploadBtn.prop('disabled', false).html('<i class="fa fa-upload"></i> Import');
                        const errorMsg = xhr.responseJSON?.error || 'Failed to import ratings';
                        showToast('error', errorMsg);
                    }
                });
            });
        });

        // Global variable to store current LMP data
        let currentLmpData = {
            sku: null,
            competitors: [],
            lowestPrice: null,
            linkedLmpSkus: []
        };

        function refreshEbay2TableData() {
            if (typeof table !== 'undefined' && table) {
                // Preserve the horizontal scroll position so the table doesn't
                // "slide" back to the left when data is reloaded (e.g. after a push).
                const holder = table.element ? table.element.querySelector('.tabulator-tableHolder') : null;
                const scrollLeft = holder ? holder.scrollLeft : 0;

                table.replaceData(ebay2TableDataUrl()).then(function() {
                    const h = table.element ? table.element.querySelector('.tabulator-tableHolder') : null;
                    if (h) h.scrollLeft = scrollLeft;
                }).catch(function() {});
            }
        }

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
            
            // Pre-fill form with SKU
            $('#addCompSku').val(sku);
            $('#addCompItemId').val('');
            $('#addCompPrice').val('');
            $('#addCompShipping').val('');
            $('#addCompLink').val('');
            $('#addCompTitle').val('');

            currentLmpData.sku = sku;
            currentLmpData.linkedLmpSkus = Array.isArray(linkedLmpSkus) ? linkedLmpSkus : [];
            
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
            
            // Fetch LMP data (merged across Sku Link LMP group — same as LMP column)
            $.ajax({
                url: '/ebay-lmp-data',
                method: 'GET',
                traditional: true,
                data: {
                    sku: sku,
                    linked_lmp_skus: currentLmpData.linkedLmpSkus
                },
                success: function(response) {
                    if (response.success && response.competitors && response.competitors.length > 0) {
                        currentLmpData.sku = sku;
                        currentLmpData.competitors = response.competitors;
                        currentLmpData.lowestPrice = response.lowest_price;
                        
                        renderEbayCompetitorsList(response.competitors, response.lowest_price);
                        patchEbay2GridLmp();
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

        // Render Competitors List — Ignore excludes the row from L1 / Lowest (same as Temu LMP)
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
            if (l1Price === null && lowestPrice != null && (!window.LmpIgnore || LmpIgnore.activeCount(competitors) > 0)) {
                l1Price = parseFloat(lowestPrice);
            }

            const skuEsc = String(currentLmpData.sku || '').replace(/"/g, '&quot;');
            let html = '<div class="table-responsive"><table class="table table-striped table-hover">';
            html += `
                <thead class="table-dark">
                    <tr>
                        <th>Image</th>
                        <th>Price</th>
                        <th>Shipping</th>
                        <th>Total</th>
                        <th>Title</th>
                        <th class="text-center" title="Ignore for L1">Ignore</th>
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
                const ignoreCb = `<input type="checkbox" class="form-check-input lmp-ignore-cb" title="Ignore for L1"`
                    + (ignored ? ' checked' : '')
                    + ` data-id="${item.id}" data-marketplace="ebay" data-sku="${skuEsc}">`;

                html += `
                    <tr class="${rowClass}">
                        <td>${imageCell}</td>
                        <td>$${parseFloat(item.price).toFixed(2)}</td>
                        <td>${parseFloat(item.shipping_cost) === 0 ? '<span class="badge bg-info">FREE</span>' : '$' + parseFloat(item.shipping_cost).toFixed(2)}</td>
                        <td><strong>$${total.toFixed(2)}</strong> ${badge}</td>
                        <td style="max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                            ${item.title || 'N/A'}
                        </td>
                        <td class="text-center align-middle">${ignoreCb}</td>
                        <td>
                            <div class="btn-group btn-group-sm">
                                <a href="${productLink}" target="_blank" class="btn btn-sm btn-info" title="View Product on eBay">
                                    <i class="fa fa-external-link"></i>
                                </a>
                                <button class="btn btn-sm btn-danger delete-ebay-lmp-btn" 
                                    data-id="${item.id}" 
                                    data-item-id="${item.item_id}" 
                                    data-price="${item.total_price}"
                                    title="Delete this competitor">
                                    <i class="fa fa-trash"></i>
                                </button>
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

        function patchEbay2GridLmp() {
            if (!window.LmpIgnore) return;
            LmpIgnore.patchGrid({
                table: typeof table !== 'undefined' ? table : null,
                dataset: typeof allTableData !== 'undefined' ? allTableData : [],
                sku: currentLmpData.sku,
                linkedSkus: currentLmpData.linkedLmpSkus || [],
                competitors: currentLmpData.competitors || []
            });
        }
        LmpIgnore.bind({
            marketplace: 'ebay',
            sku: function() { return currentLmpData.sku || ''; },
            competitors: function() { return currentLmpData.competitors || []; },
            onToggled: function(id, ignored) {
                const l1 = LmpIgnore.l1(currentLmpData.competitors);
                currentLmpData.lowestPrice = l1;
                renderEbayCompetitorsList(currentLmpData.competitors, l1);
                patchEbay2GridLmp();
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
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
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
                        
                        // Clear form
                        $('#addCompItemId').val('');
                        $('#addCompPrice').val('');
                        $('#addCompShipping').val('');
                        $('#addCompLink').val('');
                        $('#addCompTitle').val('');
                        
                        // Reload competitors list
                        const sku = $('#addCompSku').val();
                        loadEbayCompetitorsModal(sku, currentLmpData.linkedLmpSkus);
                        
                        // Reload main table data
                        refreshEbay2TableData();
                    } else {
                        showToast(response.error || 'Failed to add competitor', 'error');
                    }
                },
                error: function(xhr) {
                    const errorMsg = xhr.responseJSON?.error || 'Failed to add competitor';
                    showToast(errorMsg, 'error');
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
            
            if (!confirm(`Delete competitor ${itemId} ($${price})?`)) {
                return;
            }
            
            const originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
            
            $.ajax({
                url: '/ebay-lmp-delete',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: { id: id },
                success: function(response) {
                    if (response.success) {
                        showToast('Competitor deleted successfully', 'success');
                        
                        // Reload competitors list
                        const sku = currentLmpData.sku;
                        loadEbayCompetitorsModal(sku, currentLmpData.linkedLmpSkus);
                        
                        // Reload main table data
                        refreshEbay2TableData();
                    } else {
                        showToast(response.error || 'Failed to delete competitor', 'error');
                    }
                },
                error: function(xhr) {
                    const errorMsg = xhr.responseJSON?.error || 'Failed to delete competitor';
                    showToast(errorMsg, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        // Tooltip functions for eBay2 links
        function showEbay2Tooltip(element) {
            const tooltip = element.nextElementSibling;
            if (tooltip && tooltip.classList.contains('link-tooltip')) {
                tooltip.style.opacity = '1';
                tooltip.style.visibility = 'visible';
            }
        }

        function hideEbay2Tooltip(element) {
            const tooltip = element.nextElementSibling;
            if (tooltip && tooltip.classList.contains('link-tooltip')) {
                tooltip.style.opacity = '0';
                tooltip.style.visibility = 'hidden';
            }
        }

    </script>
@endsection
