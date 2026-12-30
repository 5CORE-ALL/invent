@extends('layouts.vertical', ['title' => 'Ebay 2 Open Box Analytics', 'sidenav' => 'condensed', 'skipHighcharts' => true])

@section('css')
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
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
        .tabulator .tabulator-tableholder {
            overflow-x: auto !important;
        }
        .tabulator .tabulator-row .tabulator-cell {
            white-space: nowrap !important;
            text-overflow: clip !important;
        }
        @include('partials.analytics-column-visibility', ['colVisPart' => 'css'])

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

        /* Custom pagination label */
        .tabulator-paginator label {
            margin-right: 5px;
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

        #summary-stats #tacos-percent-badge.summary-badge-tacos {
            background-color: #b91c1c !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            border-radius: 0.75rem;
            border: none;
        }

        /* Image hover preview (same pattern as doba_tabulator_view) */
        .ebay2op-img-hover-wrap {
            display: inline-block;
            width: fit-content;
            max-width: 100%;
            line-height: 0;
            vertical-align: middle;
        }
        .ebay2op-img-hover-wrap .ebay2op-thumb-sm {
            display: block;
            cursor: zoom-in;
        }
        #ebay2op-img-hover-preview {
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

        .acos-info-icon {
            transition: color 0.2s;
        }

        .acos-info-icon:hover {
            color: #007bff !important;
        }

        #campaignModal .table {
            font-size: 0.875rem;
        }

        #campaignModal .table th {
            background-color: #f8f9fa;
            font-weight: 600;
            white-space: nowrap;
            writing-mode: vertical-rl;
            text-orientation: mixed;
            transform: rotate(180deg);
            height: 60px;
            width: 40px;
            min-width: 40px;
            font-size: 11px;
            vertical-align: middle;
            text-align: center;
            padding: 5px;
        }

        #campaignModal .table td {
            white-space: nowrap;
            vertical-align: middle;
            text-align: center;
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
        #e2op-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .35rem;
            margin-bottom: .35rem;
        }
        #e2op-toolbar .form-select,
        #e2op-toolbar .form-control,
        #e2op-toolbar .btn {
            height: 31px;
            font-size: 12px;
        }
        #e2op-toolbar .form-select {
            flex: 0 0 auto;
            width: auto !important;
        }
        #e2op-toolbar .btn {
            flex: 0 0 auto;
            padding: .2rem .45rem;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: .25rem;
        }
        #e2op-toolbar .dropdown,
        #e2op-toolbar .btn-group,
        #e2op-toolbar .manual-dropdown-container { flex: 0 0 auto; }
        #e2op-toolbar #parent-search,
        #e2op-toolbar #sku-search {
            flex: 1 1 140px;
            min-width: 110px;
            max-width: 220px;
            width: auto !important;
            padding-left: .5rem;
        }
        #e2op-toolbar #custom-pagination-counter {
            flex: 0 0 auto;
            font-size: 12px;
            color: #555;
            white-space: nowrap;
            margin-left: 0;
        }
        #e2op-toolbar #summary-stats,
        #e2op-toolbar #summary-stats > .e2op-badge-row { display: contents !important; }
        #e2op-toolbar #summary-stats.e2op-off { display: none !important; }
        #e2op-toolbar .badge {
            flex: 0 0 auto !important;
            font-size: 12px !important;
            font-weight: 700;
            padding: .25rem .4rem !important;
            white-space: nowrap;
        }
        #e2op-toolbar #kw-ads-stats { flex: 1 0 100%; margin: 0; padding: 0; background: transparent; }
        #kw-ads-stats h6 { display: none; }
        #kw-ads-stats .badge {
            font-size: 12px !important;
            font-weight: 700;
            padding: .25rem .4rem !important;
            white-space: nowrap;
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'ebay2op'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'ebay2op'])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'css'])
    </style>
@endsection

@section('script')
    <script src="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    @include('partials.lazy-chart-js')
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Ebay 2 Open Box Analytics',
        'sub_title' => 'Ebay 2 Open Box Analytics',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-1">
                <div id="e2op-toolbar">
                    <select id="section-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all" selected>Section Filter</option>
                        <option value="pricing">Pricing</option>
                        <option value="kw_ads">KW Ads</option>
                        <option value="pmt_ads">PMT Ads</option>
                    </select>

                    <select id="inventory-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">All E Stock</option>
                        <option value="zero">0 E Stock</option>
                        <option value="more" selected>E Stock &gt; 0</option>
                    </select>

                    <select id="sold-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;" title="Filter by sold (L30) quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>

                    <select id="el30-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all" selected>All E L30</option>
                        <option value="zero">0 E L30</option>
                        <option value="more">E L30 &gt; 0</option>
                    </select>

                    <!-- KW Ads Filter Items (hidden by default) -->
                    <select id="kw-utilization-filter" class="form-select form-select-sm kw-ads-filter-item"
                        style="width: auto; display: none;">
                        <option value="all" selected>Utilization</option>
                        <option value="green-green">Green + Green (0)</option>
                        <option value="green-pink">Green + Pink (0)</option>
                        <option value="green-red">Green + Red (0)</option>
                        <option value="pink-green">Pink + Green (0)</option>
                        <option value="pink-pink">Pink + Pink (0)</option>
                        <option value="pink-red">Pink + Red (0)</option>
                        <option value="red-green">Red + Green (0)</option>
                        <option value="red-pink">Red + Pink (0)</option>
                        <option value="red-red">Red + Red (0)</option>
                    </select>

                    <select id="kw-status-filter" class="form-select form-select-sm kw-ads-filter-item"
                        style="width: auto; display: none;">
                        <option value="all">Campaign Status</option>
                        <option value="RUNNING">Running</option>
                        <option value="PAUSED">Paused</option>
                    </select>

                    <select id="kw-nra-filter" class="form-select form-select-sm kw-ads-filter-item"
                        style="width: auto; display: none;">
                        <option value="all">All NRA</option>
                        <option value="NRA">NRA</option>
                        <option value="RA">RA</option>
                        <option value="LATER">LATER</option>
                    </select>

                    <select id="kw-nrl-filter" class="form-select form-select-sm kw-ads-filter-item"
                        style="width: auto; display: none;">
                        <option value="all">All NRL</option>
                        <option value="NRL">NRL</option>
                        <option value="REQ">REQ</option>
                    </select>

                    <select id="kw-sbidm-filter" class="form-select form-select-sm kw-ads-filter-item"
                        style="width: auto; display: none;">
                        <option value="all">SBID M</option>
                        <option value="blank">Blank</option>
                        <option value="data">Data</option>
                    </select>

                    <!-- KW Ads Bulk Actions Dropdown -->
                    <div class="dropdown kw-ads-filter-item" id="kw-bulk-actions-container" style="display: none;">
                        <button class="btn btn-sm btn-warning dropdown-toggle" type="button"
                            id="kwBulkActionsDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-tasks"></i> Bulk Actions
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="kwBulkActionsDropdown">
                            <li><a class="dropdown-item kw-bulk-action-item" href="#" data-action="NRA">Mark as NRA</a></li>
                            <li><a class="dropdown-item kw-bulk-action-item" href="#" data-action="RA">Mark as RA</a></li>
                            <li><a class="dropdown-item kw-bulk-action-item" href="#" data-action="LATER">Mark as LATER</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item kw-bulk-action-item" href="#" data-action="PAUSE">Pause Campaigns</a></li>
                            <li><a class="dropdown-item kw-bulk-action-item" href="#" data-action="ACTIVATE">Activate Campaigns</a></li>
                        </ul>
                    </div>

                    <select id="nrl-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;">
                        <option value="all">All Status</option>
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
                            <option value="40-50">40-50%</option>
                            <option value="50plus">Above 50%</option>
                        </select>
                        <select id="cvr-filter" class="form-select form-select-sm pricing-filter-item"
                            style="width: auto; display: inline-block;">
                            <option value="all">All CVR%</option>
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
                        title="Filter by NPFT% band (same bands as the PFT % colours)">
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

                    <select id="pel7-trend-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;"
                        title="PEL30 arrow: Up = PEL30 &gt; E L30, Down = PEL30 &lt; E L30, Equal = same">
                        <option value="all" selected>PEL30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>

                    <select id="sprice-filter" class="form-select form-select-sm pricing-filter-item"
                        style="width: auto; display: inline-block;">
                        <option value="all">SPRICE</option>
                        <option value="blank">Blank SPRICE only</option>
                    </select>

                    <!-- DIL Filter -->
                    <div class="manual-dropdown-container pricing-filter-item" id="dil-filter-wrapper">
                        <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="dilFilterDropdown">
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

                    <!-- PMT Ads Dropdown Filters (inline, hidden by default) -->
                    <div class="dropdown manual-dropdown-container pmt-ads-filter-item" style="display: none;">
                        <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="pmt-dilFilterDropdown">
                            <span class="status-circle default"></span> OV DIL%
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="pmt-dilFilterDropdown">
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_ov_dil" data-color="all">
                                <span class="status-circle default"></span> All OV DIL</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_ov_dil" data-color="red">
                                <span class="status-circle red"></span> Red (&lt;25%)</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_ov_dil" data-color="green">
                                <span class="status-circle green"></span> Green (25–50%)</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_ov_dil" data-color="pink">
                                <span class="status-circle pink"></span> Pink (50%+)</a></li>
                        </ul>
                    </div>
                    <div class="dropdown manual-dropdown-container pmt-ads-filter-item" style="display: none;">
                        <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="pmt-eDilFilterDropdown">
                            <span class="status-circle default"></span> E Dil%
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="pmt-eDilFilterDropdown">
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_e_dil" data-color="all">
                                <span class="status-circle default"></span> All E Dil</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_e_dil" data-color="red">
                                <span class="status-circle red"></span> Red (&lt;25%)</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_e_dil" data-color="green">
                                <span class="status-circle green"></span> Green (25–50%)</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_e_dil" data-color="pink">
                                <span class="status-circle pink"></span> Pink (50%+)</a></li>
                        </ul>
                    </div>
                    <div class="dropdown manual-dropdown-container pmt-ads-filter-item" style="display: none;">
                        <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="pmt-pmtClkL7FilterDropdown">
                            <span class="status-circle default"></span> PmtClkL7
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="pmt-pmtClkL7FilterDropdown">
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_clk_l7" data-color="all">
                                <span class="status-circle default"></span> All PmtClkL7</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_clk_l7" data-color="red">
                                <span class="status-circle red"></span> Red</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_clk_l7" data-color="green">
                                <span class="status-circle green"></span> Green</a></li>
                        </ul>
                    </div>
                    <div class="dropdown manual-dropdown-container pmt-ads-filter-item" style="display: none;">
                        <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="pmt-pmtClkL30FilterDropdown">
                            <span class="status-circle default"></span> PmtClkL30
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="pmt-pmtClkL30FilterDropdown">
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_clk_l30" data-color="all">
                                <span class="status-circle default"></span> All PmtClkL30</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_clk_l30" data-color="red">
                                <span class="status-circle red"></span> Red</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_clk_l30" data-color="green">
                                <span class="status-circle green"></span> Green</a></li>
                        </ul>
                    </div>
                    <div class="dropdown manual-dropdown-container pmt-ads-filter-item" style="display: none;">
                        <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="pmt-pftFilterDropdown">
                            <span class="status-circle default"></span> PFT%
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="pmt-pftFilterDropdown">
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_pft" data-color="all">
                                <span class="status-circle default"></span> All PFT</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_pft" data-color="red">
                                <span class="status-circle red"></span> Red</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_pft" data-color="yellow">
                                <span class="status-circle yellow"></span> Yellow</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_pft" data-color="green">
                                <span class="status-circle green"></span> Green</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_pft" data-color="pink">
                                <span class="status-circle pink"></span> Pink</a></li>
                        </ul>
                    </div>
                    <div class="dropdown manual-dropdown-container pmt-ads-filter-item" style="display: none;">
                        <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="pmt-roiFilterDropdown">
                            <span class="status-circle default"></span> ROI
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="pmt-roiFilterDropdown">
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_roi" data-color="all">
                                <span class="status-circle default"></span> All ROI</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_roi" data-color="red">
                                <span class="status-circle red"></span> Red</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_roi" data-color="yellow">
                                <span class="status-circle yellow"></span> Yellow</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_roi" data-color="green">
                                <span class="status-circle green"></span> Green</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_roi" data-color="pink">
                                <span class="status-circle pink"></span> Pink</a></li>
                        </ul>
                    </div>
                    <div class="dropdown manual-dropdown-container pmt-ads-filter-item" style="display: none;">
                        <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="pmt-tacosFilterDropdown">
                            <span class="status-circle default"></span> Ads%
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="pmt-tacosFilterDropdown">
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_tacos" data-color="all">
                                <span class="status-circle default"></span> All Ads%</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_tacos" data-color="pink">
                                <span class="status-circle pink"></span> Pink</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_tacos" data-color="green">
                                <span class="status-circle green"></span> Green</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_tacos" data-color="yellow">
                                <span class="status-circle yellow"></span> Yellow</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_tacos" data-color="red">
                                <span class="status-circle red"></span> Red</a></li>
                        </ul>
                    </div>
                    <div class="dropdown manual-dropdown-container pmt-ads-filter-item" style="display: none;">
                        <button class="btn btn-light btn-sm dropdown-toggle" type="button" id="pmt-scvrFilterDropdown">
                            <span class="status-circle default"></span> SCVR
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="pmt-scvrFilterDropdown">
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_scvr" data-color="all">
                                <span class="status-circle default"></span> All SCVR</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_scvr" data-color="red">
                                <span class="status-circle red"></span> Red</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_scvr" data-color="yellow">
                                <span class="status-circle yellow"></span> Yellow</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_scvr" data-color="green">
                                <span class="status-circle green"></span> Green</a></li>
                            <li><a class="dropdown-item pmt-column-filter" href="#" data-column="pmt_scvr" data-color="pink">
                                <span class="status-circle pink"></span> Pink</a></li>
                        </ul>
                    </div>

                    <!-- Column Visibility Dropdown -->
                    <div class="dropdown d-inline-block pricing-filter-item">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fa fa-eye"></i> Columns
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu"
                            style="max-height: 400px; overflow-y: auto;">
                            <!-- Columns will be populated by JavaScript -->
                        </ul>
                    </div>
                    <button id="show-all-columns-btn" class="btn btn-sm btn-outline-secondary pricing-filter-item">
                        <i class="fa fa-eye"></i> Show All
                    </button>
                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'ebay2op'])
                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'ebay2op'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'ebay2op', 'amzRuleMode' => 'dec'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'ebay2op', 'amzRuleMode' => 'inc'])

                    <div class="btn-group pricing-filter-item">
                        <button type="button" id="ebay2op-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode"><i class="fas fa-percent"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end" id="ebay2op-price-pct-dropdown">
                            <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                        </ul>
                    </div>

                    <button type="button" class="btn btn-sm btn-success pricing-filter-item" data-bs-toggle="modal" data-bs-target="#exportModal">
                        <i class="fa fa-file-excel"></i> Export
                    </button>

                    <button type="button" class="btn btn-sm btn-primary pricing-filter-item" data-bs-toggle="modal" data-bs-target="#importModal">
                        <i class="fas fa-upload"></i> Import Ratings
                    </button>

                    <a href="{{ url('/ebay-ratings-sample') }}" class="btn btn-sm btn-info pricing-filter-item">
                        <i class="fas fa-download"></i> Sample CSV
                    </a>

                <!-- KW Ads Statistics (shown only when KW Ads is selected) -->
                <div id="kw-ads-stats" style="display: none;">
                    <h6 class="mb-3">KW Ads Statistics</h6>
                    <div class="d-flex flex-wrap gap-2">
                        <span class="badge bg-success fs-6 p-2" style="color: white; font-weight: bold;">Total SKU: <span id="kw-total-sku-count">0</span></span>
                        <span class="badge fs-6 p-2" style="background-color: #8b5cf6; color: white; font-weight: bold;">Ebay SKU: <span id="kw-ebay-sku-count">0</span></span>
                        <span class="badge bg-info fs-6 p-2" id="kw-campaign-card" style="color: white; font-weight: bold; cursor: pointer;">Campaign: <span id="kw-campaign-count">0</span></span>
                        <span class="badge fs-6 p-2" id="kw-zero-inv-card" style="background-color: #f59e0b; color: black; font-weight: bold; cursor: pointer;">Zero E Stock: <span id="kw-zero-inv-count">0</span></span>
                        <span class="badge fs-6 p-2" id="kw-nra-card" style="background-color: #ef4444; color: white; font-weight: bold; cursor: pointer;">NRA: <span id="kw-nra-count">0</span></span>
                        <span class="badge fs-6 p-2" id="kw-nrl-missing-card" style="background-color: #ffc107; color: black; font-weight: bold; cursor: pointer;">NRL MISSING: <span id="kw-nrl-missing-count">0</span></span>
                        <span class="badge fs-6 p-2" id="kw-nrl-card" style="background-color: #ef4444; color: white; font-weight: bold; cursor: pointer;">NRL: <span id="kw-nrl-count">0</span></span>
                        <span class="badge fs-6 p-2" id="kw-ra-card" style="background-color: #22c55e; color: white; font-weight: bold; cursor: pointer;">RA: <span id="kw-ra-count">0</span></span>
                        <span class="badge fs-6 p-2" style="background-color: #14b8a6; color: white; font-weight: bold;">L30 CLICKS: <span id="kw-l30-clicks">0</span></span>
                        <span class="badge fs-6 p-2" style="background-color: #0ea5e9; color: white; font-weight: bold;">L30 SPEND: <span id="kw-l30-spend">0</span></span>
                        <span class="badge fs-6 p-2" style="background-color: #f59e0b; color: black; font-weight: bold;">L30 AD SOLD: <span id="kw-l30-ad-sold">0</span></span>
                        <span class="badge fs-6 p-2" style="background-color: #8b5cf6; color: white; font-weight: bold;">AVG ACOS: <span id="kw-avg-acos">0</span></span>
                        <span class="badge fs-6 p-2" style="background-color: #10b981; color: white; font-weight: bold;">AVG CVR: <span id="kw-avg-cvr">0</span></span>
                        <span class="badge bg-danger fs-6 p-2" id="kw-paused-card" style="color: white; font-weight: bold; cursor: pointer;" title="Click to view paused campaigns">PINK DIL PAUSED: <span id="kw-paused-count">0</span></span>
                    </div>
                </div>

                <!-- Summary Stats -->
                <div id="summary-stats">
                    <h6 class="mb-3">Summary (E Stock &gt; 0)</h6>
                    <div class="e2op-badge-row">
                        <!-- Sold Filter Badges (Clickable) -->
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales & Profit">
                                <!-- Financial Metrics -->
                                <span class="badge bg-success fs-6 p-2 d-none" id="total-pft-amt-badge" style="color: black; font-weight: bold;" aria-hidden="true">Total PFT: $0</span>
                                <span class="badge bg-primary fs-6 p-2" id="total-sales-amt-badge" style="color: black; font-weight: bold;">Sales: $0</span>
                                <!-- Percentage Metrics -->
                                <span class="badge bg-info fs-6 p-2" id="avg-gpft-badge" style="color: black; font-weight: bold;">GPFT: 0%</span>
                                <span class="badge fs-6 p-2 summary-badge-tacos" id="tacos-percent-badge">TACOS: 0.0%</span>
                                <span class="badge bg-info fs-6 p-2" id="avg-pft-badge" style="color: black; font-weight: bold;">NPFT: 0%</span>
                                <span class="badge bg-secondary fs-6 p-2" id="groi-percent-badge" style="color: white; font-weight: bold;">GROI: 0%</span>
                                <span class="badge bg-primary fs-6 p-2" id="nroi-percent-badge" style="color: black; font-weight: bold;">NROI: 0%</span>
                            </x-analytics-card>
                            <x-analytics-card title="Inventory & Listing">
                                <!-- eBay Metrics -->
                                <span class="badge bg-warning fs-6 p-2" id="avg-price-badge" style="color: black; font-weight: bold;">Price: $0.00</span>
                                <span class="badge bg-danger fs-6 p-2" id="avg-cvr-badge" style="color: white; font-weight: bold;">CVR: 0.00%</span>
                                <span class="badge bg-info fs-6 p-2" id="total-views-badge" style="color: black; font-weight: bold;">Views: 0</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'ebay2op'])
                                <span class="badge bg-primary fs-6 p-2" id="total-inv-badge" style="color: black; font-weight: bold;">E Stock: 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Sold">
                                <span class="badge bg-danger fs-6 p-2 sold-filter-badge" data-filter="zero" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter 0 sold items">0 Sold: <span id="zero-sold-count">0</span></span>
                                <span class="badge fs-6 p-2 sold-filter-badge" data-filter="sold" style="background-color: #b6e0fe; color: #0f172a; font-weight: 700; cursor: pointer;" title="Click to filter sold items">> 0 Sold: <span id="more-sold-count">0</span></span>
                                <x-analytics-push-price unavailable="Live price pushes are not available for this channel." />
                            </x-analytics-card>
                        </div>
                    </div>
                </div>
                    <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Parent" autocomplete="off">
                    <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="SKU" autocomplete="off">
                    <span id="custom-pagination-counter"></span>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <!-- Discount Input Box (shown when SKUs are selected) -->
                <div id="discount-input-container" class="p-2 bg-light border-bottom" style="display: none;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span id="ebay2op-discount-type-block" class="d-flex align-items-center gap-2">
                            <label class="mb-0 fw-bold">Type:</label>
                            <select id="discount-type-select" class="form-select form-select-sm" style="width: 130px;">
                                <option value="percentage">Percentage</option>
                                <option value="value">Value ($)</option>
                            </select>
                        </span>
                        <label class="mb-0 fw-bold" id="discount-input-label">Value:</label>
                        <input type="number" id="discount-percentage-input" class="form-control form-control-sm"
                            placeholder="Enter percentage" step="0.01" min="0" style="width: 150px;">
                        <button id="apply-discount-btn" class="btn btn-sm btn-primary">
                            <i class="fas fa-check"></i> Apply
                        </button>
                        <button id="clear-sprice-selected-btn" class="btn btn-sm btn-danger">
                            <i class="fa fa-eraser"></i> Clear SPRICE
                        </button>
                        <span id="selected-skus-count" class="text-muted ms-2"></span>
                    </div>
                </div>
                <!-- KW Ads Range Filters + INC/DEC SBID Section (hidden by default) -->
                <div id="kw-ads-range-section" style="display: none;">
                    <div class="row g-3 align-items-end pt-2 px-2">
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">1UB% Range</label>
                            <div class="d-flex gap-2">
                                <input type="number" id="kw-range-1ub-min" class="form-control form-control-sm" placeholder="Min" step="0.01">
                                <input type="number" id="kw-range-1ub-max" class="form-control form-control-sm" placeholder="Max" step="0.01">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">7UB% Range</label>
                            <div class="d-flex gap-2">
                                <input type="number" id="kw-range-7ub-min" class="form-control form-control-sm" placeholder="Min" step="0.01">
                                <input type="number" id="kw-range-7ub-max" class="form-control form-control-sm" placeholder="Max" step="0.01">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">LBid Range</label>
                            <div class="d-flex gap-2">
                                <input type="number" id="kw-range-lbid-min" class="form-control form-control-sm" placeholder="Min" step="0.01">
                                <input type="number" id="kw-range-lbid-max" class="form-control form-control-sm" placeholder="Max" step="0.01">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">Acos Range</label>
                            <div class="d-flex gap-2">
                                <input type="number" id="kw-range-acos-min" class="form-control form-control-sm" placeholder="Min" step="0.01">
                                <input type="number" id="kw-range-acos-max" class="form-control form-control-sm" placeholder="Max" step="0.01">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">Views Range</label>
                            <div class="d-flex gap-2">
                                <input type="number" id="kw-range-views-min" class="form-control form-control-sm" placeholder="Min" step="1">
                                <input type="number" id="kw-range-views-max" class="form-control form-control-sm" placeholder="Max" step="1">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">L7 Views Range</label>
                            <div class="d-flex gap-2">
                                <input type="number" id="kw-range-l7views-min" class="form-control form-control-sm" placeholder="Min" step="1">
                                <input type="number" id="kw-range-l7views-max" class="form-control form-control-sm" placeholder="Max" step="1">
                            </div>
                        </div>
                    </div>
                    <div class="row g-3 align-items-end pt-3 pb-2 px-2 border-top mt-2">
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">
                                <i class="fa-solid fa-calculator me-1" style="color: #64748b;"></i>INC/DEC SBID
                            </label>
                            <div class="btn-group w-100" role="group">
                                <button type="button" id="kw-inc-dec-btn" class="btn btn-warning btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="fa-solid fa-plus-minus me-1"></i>INC/DEC (By Value)
                                </button>
                                <ul class="dropdown-menu" id="kw-inc-dec-dropdown">
                                    <li><a class="dropdown-item" href="#" data-type="value">By Value</a></li>
                                    <li><a class="dropdown-item" href="#" data-type="percentage">By Percentage</a></li>
                                </ul>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">
                                <span id="kw-inc-dec-label">Value/Percentage</span>
                            </label>
                            <input type="number" id="kw-inc-dec-input" class="form-control form-control-sm" placeholder="Enter value (e.g., +0.5 or -0.5)" step="0.01">
                        </div>
                        <div class="col-md-2 d-flex gap-2 align-items-end">
                            <button id="kw-apply-inc-dec-btn" class="btn btn-success btn-sm flex-fill">
                                <i class="fa-solid fa-check me-1"></i>Apply
                            </button>
                            <button id="kw-clear-inc-dec-btn" class="btn btn-secondary btn-sm flex-fill">
                                <i class="fa-solid fa-times me-1"></i>Clear Input
                            </button>
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button id="kw-clear-sbid-m-btn" class="btn btn-danger btn-sm w-100">
                                <i class="fa-solid fa-trash me-1"></i>Clear SBID M (Selected)
                            </button>
                        </div>
                        <div class="col-md-4 d-flex gap-2 align-items-end" id="kw-sbid-action-btns" style="display: none !important;">
                            <button id="kw-apr-all-sbid-btn" class="btn btn-info btn-sm flex-fill">
                                <i class="fa-solid fa-check-double me-1"></i>APR ALL SBID
                            </button>
                            <button id="kw-save-all-sbid-m-btn" class="btn btn-success btn-sm flex-fill">
                                <i class="fa-solid fa-save me-1"></i>SAVE ALL SBID M
                            </button>
                        </div>
                    </div>
                </div>

                <!-- PMT Ads Range Filters (hidden by default) -->
                <div id="pmt-ads-filter-section" style="display: none;">
                    <div class="row g-3 align-items-end pt-2 px-2 pb-2">
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">T VIEWS Range</label>
                            <div class="d-flex gap-2">
                                <input type="number" id="pmt-t-views-min" class="form-control form-control-sm" placeholder="Min" step="1">
                                <input type="number" id="pmt-t-views-max" class="form-control form-control-sm" placeholder="Max" step="1">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">L7 Views Range</label>
                            <div class="d-flex gap-2">
                                <input type="number" id="pmt-l7-views-min" class="form-control form-control-sm" placeholder="Min" step="1">
                                <input type="number" id="pmt-l7-views-max" class="form-control form-control-sm" placeholder="Max" step="1">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">CBID Range</label>
                            <div class="d-flex gap-2">
                                <input type="number" id="pmt-cbid-min" class="form-control form-control-sm" placeholder="Min" step="0.01">
                                <input type="number" id="pmt-cbid-max" class="form-control form-control-sm" placeholder="Max" step="0.01">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold mb-2" style="color: #475569; font-size: 0.8125rem;">SCVR Range</label>
                            <div class="d-flex gap-2">
                                <input type="number" id="pmt-scvr-min" class="form-control form-control-sm" placeholder="Min" step="0.01">
                                <input type="number" id="pmt-scvr-max" class="form-control form-control-sm" placeholder="Max" step="0.01">
                            </div>
                        </div>
                        <div class="col-md-2 d-flex gap-2 align-items-end">
                            <button id="pmt-apply-range-btn" class="btn btn-primary btn-sm flex-fill">
                                <i class="fa-solid fa-filter me-1"></i>Apply
                            </button>
                            <button id="pmt-clear-range-btn" class="btn btn-secondary btn-sm flex-fill">
                                <i class="fa-solid fa-times me-1"></i>Clear
                            </button>
                        </div>
                    </div>
                </div>

                <div id="ebay2op-table-wrapper" style="height: calc(100vh - 160px); display: flex; flex-direction: column;">
                    <div id="ebay2op-table" style="flex: 1;"></div>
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

    <!-- SKU Metrics Chart Modal -->
    <div class="modal fade" id="skuMetricsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Metrics Chart for <span id="modalSkuName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Date Range:</label>
                        <select id="sku-chart-days-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;">
                            <option value="7">Last 7 Days</option>
                            <option value="14">Last 14 Days</option>
                            <option value="30" selected>Last 30 Days</option>
                        </select>
                    </div>
                    <div id="chart-no-data-message" class="alert alert-info" style="display: none;">
                        No historical data available for this SKU. Data will appear after running the metrics collection command.
                    </div>
                    <div style="height: 400px;">
                        <canvas id="skuMetricsChart"></canvas>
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

    <!-- Campaign Details Modal (ACOS info icon) -->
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
    <div class="modal fade" id="ebay2opEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="ebay2opEditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="ebay2opSellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="ebay2opBuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="ebay2opSaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'ebay2op'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'ebay2op'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'ebay2op', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'ebay2op', 'amzRuleMode' => 'inc'])
@endsection

    @section('script-bottom')
    @include('partials.sprice-lmp-cap-script')
    <script>
        // Cache bust: v2.1 - OPEN BOX items now included with base SKU lookup
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'ebay2op'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'ebay2op'])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'script'])
        const EBAY2OP_TAKEHOME = {{ (float) ($ebayTakeHome ?? 1) }};
        const COLUMN_VIS_KEY = "ebay2op_tabulator_column_visibility";
        let skuMetricsChart = null;
        let currentSku = null;
        let table = null; // Global table reference
        let decreaseModeActive = false;
        let increaseModeActive = false;
        let samePriceModeActive = false;
        let targetSnroiModeActive = false; // S PRC solved so SNROI% = the entered %
        let targetSgroiModeActive = false; // S PRC solved so SGROI% = the entered %
        let selectedSkus = new Set(); // Track selected SKUs across all pages

        /**
         * S PRC that makes SNROI% or SGROI% equal `targetPct` (inverse of the backend SROI / SGROI formulas for eBay 2).
         *   SGROI: price = (LP × (1 + T/100) + ship) / margin
         *   SNROI: price = (LP × (1 + T/100) + ship) / (margin − Ads%/100)
         * margin = the row's take-home (`percentage`), else EBAY2OP_TAKEHOME. Ads% = the row's channel `AD%`. Returns 0 if unsolvable.
         */
        function ebay2opPriceForTargetRoi(rowData, targetPct, kind) {
            const t = parseFloat(targetPct);
            const lp = parseFloat(rowData && rowData.LP_productmaster);
            if (!isFinite(t) || !(lp > 0)) return 0;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const marginRaw = parseFloat(rowData.percentage);
            let margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : EBAY2OP_TAKEHOME;
            if (margin > 1) margin = margin / 100;
            const adsFrac = (kind === 'snroi') ? ((parseFloat(rowData['AD%']) || 0) / 100) : 0;
            const denom = margin - adsFrac;
            if (!(denom > 0)) return 0;
            const price = (lp * (1 + t / 100) + ship) / denom;
            return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
        }
        
        // KW Ads range filter state
        let kwRangeFilters = {
            '1ub': { min: null, max: null },
            '7ub': { min: null, max: null },
            'lbid': { min: null, max: null },
            'acos': { min: null, max: null },
            'views': { min: null, max: null },
            'l7_views': { min: null, max: null }
        };
        let kwRangeFilterTimeout = null;
        let kwIncDecType = 'value';

        // PMT Ads dropdown filter state
        let pmtDropdownFilters = {
            'pmt_ov_dil': 'all',
            'pmt_e_dil': 'all',
            'pmt_clk_l7': 'all',
            'pmt_clk_l30': 'all',
            'pmt_pft': 'all',
            'pmt_roi': 'all',
            'pmt_tacos': 'all',
            'pmt_scvr': 'all'
        };

        // PMT Ads range filter state
        let pmtRangeFilters = {
            't_views': { min: null, max: null },
            'l7_views': { min: null, max: null },
            'cbid': { min: null, max: null },
            'scvr': { min: null, max: null }
        };
        let pmtRangeFilterTimeout = null;

        // Badge filter state variables
        let zeroSoldFilterActive = false;
        let moreSoldFilterActive = false;
        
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
            (table.getRows('all') || table.getRows() || []).forEach(function(r) {
                const d = r.getData();
                if (!d || d.is_parent_summary || d.is_parent_row) return;
                const rowSku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim();
                if (!rowSku) return;
                const rowKey = rowSku.toUpperCase();
                const linked = Array.isArray(d.linked_lmp_skus) ? d.linked_lmp_skus : [];
                const inGroup = appliedSet.has(rowKey)
                    || linked.some(function(s) { return String(s || '').trim().toUpperCase() === target; })
                    || (target && rowKey === target);
                if (!inGroup) return;
                r.update({ STANDARD_PRICE: std });
                if (rowKey === target) primaryRow = r;
            });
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

        // SKU-specific chart
        function initSkuMetricsChart() {
            const canvas = document.getElementById('skuMetricsChart');
            if (!canvas || typeof Chart === 'undefined') {
                return;
            }
            const ctx = canvas.getContext('2d');
            skuMetricsChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: [],
                    datasets: [
                        {
                            label: 'Price (USD)',
                            data: [],
                            borderColor: '#FF0000',
                            backgroundColor: 'rgba(255, 0, 0, 0.1)',
                            borderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            yAxisID: 'y',
                            tension: 0.4
                        },
                        {
                            label: 'Views',
                            data: [],
                            borderColor: '#0000FF',
                            backgroundColor: 'rgba(0, 0, 255, 0.1)',
                            borderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            yAxisID: 'y',
                            tension: 0.4
                        },
                        {
                            label: 'CVR%',
                            data: [],
                            borderColor: '#008000',
                            backgroundColor: 'rgba(0, 128, 0, 0.1)',
                            borderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            yAxisID: 'y1',
                            tension: 0.4
                        },
                        {
                            label: 'AD%',
                            data: [],
                            borderColor: '#FFD700',
                            backgroundColor: 'rgba(255, 215, 0, 0.1)',
                            borderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            yAxisID: 'y1',
                            tension: 0.4
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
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
                                    size: 12
                                }
                            }
                        },
                        title: {
                            display: true,
                            text: 'eBay SKU Metrics',
                            font: {
                                size: 16,
                                weight: 'bold'
                            },
                            padding: {
                                top: 10,
                                bottom: 20
                            }
                        },
                        tooltip: {
                            enabled: true,
                            mode: 'index',
                            intersect: false,
                            callbacks: {
                                label: function(context) {
                                    let label = context.dataset.label || '';
                                    let value = context.parsed.y || 0;
                                    
                                    // Format based on dataset label
                                    if (label.includes('Price')) {
                                        return label + ': $' + value.toFixed(2);
                                    } else if (label.includes('Views')) {
                                        return label + ': ' + value.toLocaleString();
                                    } else if (label.includes('CVR')) {
                                        return label + ': ' + Math.round(value) + '%';
                                    } else if (label.includes('AD')) {
                                        return label + ': ' + Math.round(value) + '%';
                                    }
                                    return label + ': ' + value;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            title: {
                                display: true,
                                text: 'Date',
                                font: {
                                    size: 12,
                                    weight: 'bold'
                                }
                            },
                            ticks: {
                                font: {
                                    size: 11
                                }
                            }
                        },
                        y: {
                            type: 'linear',
                            display: true,
                            position: 'left',
                            title: {
                                display: true,
                                text: 'Price/Views',
                                font: {
                                    size: 12,
                                    weight: 'bold'
                                }
                            },
                            beginAtZero: true,
                            ticks: {
                                font: {
                                    size: 11
                                },
                                callback: function(value, index, values) {
                                    if (values.length > 0 && Math.max(...values.map(v => v.value)) < 1000) {
                                        return '$' + value.toFixed(0);
                                    }
                                    return value.toLocaleString();
                                }
                            }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            title: {
                                display: true,
                                text: 'Percent (%)',
                                font: {
                                    size: 12,
                                    weight: 'bold'
                                }
                            },
                            beginAtZero: true,
                            grid: {
                                drawOnChartArea: false,
                            },
                            ticks: {
                                font: {
                                    size: 11
                                },
                                callback: function(value) {
                                    return value.toFixed(0) + '%';
                                }
                            }
                        }
                    }
                }
            });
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
            console.log('Loading metrics data for SKU:', sku, 'Days:', days);
            fetch(`/ebay-metrics-history?days=${days}&sku=${encodeURIComponent(sku)}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Metrics data received:', data);
                    if (skuMetricsChart) {
                        if (!data || data.length === 0) {
                            console.warn('No data returned for SKU:', sku);
                            $('#chart-no-data-message').show();
                            skuMetricsChart.data.labels = [];
                            skuMetricsChart.data.datasets.forEach(dataset => {
                                dataset.data = [];
                            });
                            skuMetricsChart.options.plugins.title.text = 'eBay Metrics';
                            skuMetricsChart.update();
                            return;
                        }
                        
                        $('#chart-no-data-message').hide();
                        skuMetricsChart.options.plugins.title.text = `eBay Metrics (${days} Days)`;
                        skuMetricsChart.data.labels = data.map(d => d.date_formatted || d.date || '');
                        skuMetricsChart.data.datasets[0].data = data.map(d => d.price || 0);
                        skuMetricsChart.data.datasets[1].data = data.map(d => d.views || 0);
                        skuMetricsChart.data.datasets[2].data = data.map(d => d.cvr_percent || 0);
                        skuMetricsChart.data.datasets[3].data = data.map(d => d.ad_percent || 0);
                        skuMetricsChart.update('active');
                        console.log('Chart updated successfully with', data.length, 'data points');
                    }
                })
                .catch(error => {
                    console.error('Error loading SKU metrics data:', error);
                    alert('Error loading metrics data. Please check console for details.');
                });
        }

        $(document).ready(function() {
            const lmpModalEl = document.getElementById('lmpModal');
            if (lmpModalEl) {
                lmpModalEl.addEventListener('hidden.bs.modal', cleanupLmpModalBackdrop);
            }

            // ---- Edit Links (Buyer / Seller) ----
            function ebay2opLinksNotify(msg, type) {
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

            let ebay2opEditLinksRow = null;
            window.openEbay2opEditLinksModal = function(row) {
                ebay2opEditLinksRow = row;
                const d = row.getData();
                $('#ebay2opEditLinksSku').text(d['(Child) sku'] || '');
                $('#ebay2opSellerLinkInput').val(d['S Link'] || '');
                $('#ebay2opBuyerLinkInput').val(d['B Link'] || '');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('ebay2opEditLinksModal')).show();
            };

            $('#ebay2opSaveLinksBtn').on('click', function() {
                if (!ebay2opEditLinksRow) return;
                const sku = ebay2opEditLinksRow.getData()['(Child) sku'];
                const sellerLink = $('#ebay2opSellerLinkInput').val().trim();
                const buyerLink = $('#ebay2opBuyerLinkInput').val().trim();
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
                            ebay2opEditLinksRow.update({
                                'S Link': res.seller_link || '',
                                'B Link': res.buyer_link || ''
                            }).then(function() {
                                ebay2opEditLinksRow.reformat();
                            }).catch(function() {
                                ebay2opEditLinksRow.reformat();
                            });
                            ebay2opLinksNotify('Links saved successfully', 'success');
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('ebay2opEditLinksModal')).hide();
                        } else {
                            ebay2opLinksNotify((res && res.message) || 'Failed to save links', 'error');
                        }
                    },
                    error: function(xhr) {
                        const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save links';
                        ebay2opLinksNotify(msg, 'error');
                    },
                    complete: function() {
                        $btn.prop('disabled', false).text('Save');
                    }
                });
            });

            (function initEbay2opImageHoverPreview() {
                if (document.getElementById('ebay2op-img-hover-preview')) return;
                const popup = document.createElement('img');
                popup.id = 'ebay2op-img-hover-preview';
                popup.alt = '';
                document.body.appendChild(popup);
                let moveRaf = false;
                let clientX = 0;
                let clientY = 0;
                function positionPopup() {
                    popup.style.top = (clientY + 16) + 'px';
                    popup.style.left = (clientX + 16) + 'px';
                }
                $(document).on('mouseenter', '#ebay2op-table .ebay2op-img-hover-wrap', function(e) {
                    const sm = this.querySelector('.ebay2op-thumb-sm');
                    if (!sm || !sm.getAttribute('src')) return;
                    popup.src = sm.src;
                    popup.style.display = 'block';
                    clientX = e.clientX;
                    clientY = e.clientY;
                    positionPopup();
                });
                $(document).on('mousemove', '#ebay2op-table .ebay2op-img-hover-wrap', function(e) {
                    if (popup.style.display !== 'block') return;
                    clientX = e.clientX;
                    clientY = e.clientY;
                    if (moveRaf) return;
                    moveRaf = true;
                    requestAnimationFrame(function() {
                        moveRaf = false;
                        positionPopup();
                    });
                });
                $(document).on('mouseleave', '#ebay2op-table .ebay2op-img-hover-wrap', function() {
                    popup.style.display = 'none';
                });
            })();

            // Discount type dropdown change handler (Doba-style bar)
            $('#discount-type-select').on('change', function() {
                if (samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) {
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

            function syncEbay2OpDiscountBarForMode() {
                const $inp = $('#discount-percentage-input');
                if (samePriceModeActive) {
                    $('#ebay2op-discount-type-block').addClass('d-none');
                    $('#discount-input-label').text('eBay price:');
                    $inp.attr('placeholder', 'Each row — click Apply');
                    $inp.prop('disabled', true);
                    $inp.removeAttr('max');
                    $inp.val('');
                } else if (targetSnroiModeActive || targetSgroiModeActive) {
                    $('#ebay2op-discount-type-block').addClass('d-none');
                    $('#discount-input-label').text('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):');
                    $inp.attr('placeholder', 'e.g. 25 (can be negative)');
                    $inp.prop('disabled', false);
                    $inp.removeAttr('max');
                    $inp.removeAttr('min');
                } else {
                    $('#ebay2op-discount-type-block').removeClass('d-none');
                    $('#discount-input-label').text('Value:');
                    $inp.prop('disabled', false);
                    $inp.attr('min', '0');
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

            // Prc Mode dropdown (same as /amazon-tabulator-view): pick Decrease / Increase / Same Price / Target SNROI% / Target SGROI% / Cancel
            function ebay2opPrcModeBtnUi($btn) {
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

            function syncEbay2OpPriceModeUi() {
                const $btn = $('#ebay2op-price-mode-btn');
                const selectColumn = table.getColumn('_select');
                syncEbay2OpDiscountBarForMode();
                ebay2opPrcModeBtnUi($btn);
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
                updateSelectAllCheckbox();
            }

            $(document).on('click', '#ebay2op-price-pct-dropdown a[data-mode]', function(e) {
                e.preventDefault();
                const mode = $(this).data('mode');
                decreaseModeActive = (mode === 'decrease');
                increaseModeActive = (mode === 'increase');
                samePriceModeActive = (mode === 'same');
                targetSnroiModeActive = (mode === 'target_snroi');
                targetSgroiModeActive = (mode === 'target_sgroi');
                $('#discount-percentage-input').val('');
                syncEbay2OpPriceModeUi();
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

            // Clear SPRICE button handler
            $('#clear-sprice-selected-btn').on('click', function() {
                if (confirm('Are you sure you want to clear SPRICE for selected SKUs?')) {
                    clearSpriceForSelected();
                }
            });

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

            function clearSpriceForSelected() {
                if (selectedSkus.size === 0) {
                    showToast('Please select SKUs first', 'error');
                    return;
                }

                let clearedCount = 0;

                selectedSkus.forEach(sku => {
                    const rows = table.searchRows("(Child) sku", "=", sku);
                    
                    if (rows.length > 0) {
                        const row = rows[0];
                        row.update({
                            SPRICE: 0,
                            SGPFT: 0,
                            SPFT: 0,
                            SROI: 0
                        });
                        
                        row.reformat();
                        saveSpriceWithRetry(sku, 0, row);
                        clearedCount++;
                    }
                });

                showToast(`SPRICE cleared for ${clearedCount} SKU(s)`, 'success');
            }


            // Chart days filter
            $('#chart-days-filter').on('change', function() {
                const days = $(this).val();
                loadMetricsData(days);
            });

            // SKU chart days filter
            $('#sku-chart-days-filter').on('change', function() {
                const days = $(this).val();
                if (currentSku) {
                    if (skuMetricsChart) {
                        skuMetricsChart.options.plugins.title.text = `eBay Metrics (${days} Days)`;
                        skuMetricsChart.update();
                    }
                    loadSkuMetricsData(currentSku, days);
                }
            });

            // Update selected count display (Doba-style: bar when SKUs selected)
            function updateSelectedCount() {
                const count = selectedSkus.size;
                if (count > 0) {
                    $('#discount-input-container').show();
                    $('#selected-skus-count').text(`(${count} SKU${count !== 1 ? 's' : ''} selected)`);
                } else {
                    $('#discount-input-container').hide();
                }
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
                        : (window.SpriceLmpCap ? SpriceLmpCap.prepare(row.getData(), sprice) : sprice);
                }
                if (!skipClear && retryCount === 0 && Number(sprice) > 0) {
                    if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                    else if (row) row.update({ SPRICE: 0, has_custom_sprice: false, SGPFT: 0, SGROI: 0 });
                    return new Promise((resolve, reject) => {
                        $.ajax({
                            url: '/save-sprice-ebay',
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
                        row.update({ SPRICE_STATUS: 'processing' });
                    }
                    
                    $.ajax({
                        url: '/save-sprice-ebay',
                        method: 'POST',
                        data: {
                            sku: sku,
                            sprice: sprice,
                            skip_push: 1,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(response) {
                            // Update calculated fields instantly
                            if (row) {
                                row.update({
                                    SPRICE: sprice,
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
                                    row.update({ SPRICE_STATUS: 'error' });
                                }
                                reject({ error: true, xhr: xhr });
                            }
                        }
                    });
                });
            }


            // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only, never a push.
            const chRuleAdapter = {
                table: () => table,
                sku: d => d && d['(Child) sku'],
                isParent: d => !!(d && (d.is_parent_summary || d.is_parent_row || String(d['(Child) sku'] || '').toUpperCase().indexOf('PARENT') !== -1)),
                inv: d => parseFloat(d && d['INV']) || 0,
                price: d => parseFloat(d && d['eBay Price']) || 0,
                // The page's Dil column is eBay L30 / views x 100 (not OV L30 / INV). The partial computes DIL = l30 / inv x 100,
                // so hand it l30 = Dil% x INV / 100 to get exactly the number the Dil column shows.
                l30: d => {
                    const inv = parseFloat(d && d['INV']) || 0;
                    const views = parseFloat(d && d.views) || 0;
                    const dil = views > 0 ? ((parseFloat(d['eBay L30']) || 0) / views) * 100 : 0;
                    return dil * inv / 100;
                },
                cvr: d => parseFloat(d && d.SCVR) || 0,
                npft: d => (parseFloat(d && d['GPFT%']) || 0) - (parseFloat(d && d['AD%']) || 0),
                nroi: d => (parseFloat(d && d['ROI%']) || 0) - (parseFloat(d && d['AD%']) || 0),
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
                            : (window.SpriceLmpCap ? SpriceLmpCap.prepare(row.getData(), sprice) : sprice);
                    }
                    if (!(Number(sprice) > 0)) return Promise.reject(new Error('A positive S PRC is required'));
                    const attempt = function(n) {
                        return new Promise(function(resolve, reject) {
                            if (row) row.update({ SPRICE_STATUS: 'processing' });
                            $.ajax({
                                url: '/save-sprice-ebay',
                                method: 'POST',
                                data: { sku: sku, sprice: sprice, skip_push: 1, _token: '{{ csrf_token() }}' },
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
                    const saved = (response && response._chRulePrice) || price;
                    row.update({
                        SPRICE: saved,
                        has_custom_sprice: true,
                        SPFT: response.spft_percent,
                        SROI: response.sroi_percent,
                        SGPFT: response.sgpft_percent,
                        SGROI: response.sgroi_percent,
                        SPRICE_STATUS: 'saved'
                    });
                    try { row.reformat(); } catch (e) { /* row filtered out during save */ }
                },
                toast: (type, message) => showToast(type, message)
            };
            @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'ebay2op', 'amzRuleMode' => 'dec'])
            @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'ebay2op', 'amzRuleMode' => 'inc'])

            // Apply discount to selected SKUs
            function applyDiscount() {
                if (!decreaseModeActive && !increaseModeActive && !samePriceModeActive && !targetSnroiModeActive && !targetSgroiModeActive) {
                    showToast('Turn on Price % (Decrease, Increase, Same Price, Target SNROI% or Target SGROI%)', 'error');
                    return;
                }
                const targetModeOn = targetSnroiModeActive || targetSgroiModeActive;
                const targetLabel = targetSnroiModeActive ? 'SNROI%' : 'SGROI%';

                if (selectedSkus.size === 0) {
                    showToast('Please select at least one SKU', 'error');
                    return;
                }

                const discountValue = parseFloat($('#discount-percentage-input').val());
                const discountType = $('#discount-type-select').val();
                if (targetModeOn) {
                    const rawTarget = $('#discount-percentage-input').val();
                    if (rawTarget === '' || rawTarget == null || !isFinite(discountValue)) {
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
                let skippedCount = 0;

                allData.forEach(row => {
                    const isParent = row.Parent && row.Parent.startsWith('PARENT');
                    if (isParent) return;
                    
                    const sku = row['(Child) sku'];
                    if (selectedSkus.has(sku)) {
                        let newSPrice;
                        if (targetModeOn) {
                            // Exact cents (no .99 rounding) so SNROI% / SGROI% lands on the target.
                            newSPrice = ebay2opPriceForTargetRoi(row, discountValue, targetSnroiModeActive ? 'snroi' : 'sgroi');
                            if (!(newSPrice > 0)) {
                                skippedCount++;
                                errorCount++;
                                if (updatedCount + errorCount === totalSkus) {
                                    showToast(`Target ${targetLabel} set for ${updatedCount} SKU(s), ${skippedCount} skipped (LP missing or not solvable), ${errorCount - skippedCount} failed`, 'error');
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

                        // Store original SPRICE value for potential revert
                        const originalSPrice = parseFloat(row['SPRICE']) || 0;

                        // Find the table row
                        const tableRow = table.getRows().find(r => {
                            const rowData = r.getData();
                            return rowData['(Child) sku'] === sku;
                        });

                        // Update SPRICE instantly in the table
                        if (tableRow) {
                            tableRow.update({
                                SPRICE: newSPrice,
                                SPRICE_STATUS: 'processing'
                            });
                        }

                        // Save SPRICE in database with retry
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
                                            appliedAsTarget
                                                ? `Target ${targetLabel} set for ${updatedCount} SKU(s), ${skippedCount} skipped, ${errorCount - skippedCount} failed`
                                            : appliedAsSamePrice
                                                ? `Updated ${updatedCount} SKU(s), ${errorCount} failed`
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
                                        appliedAsTarget
                                            ? `Target ${targetLabel} set for ${updatedCount} SKU(s), ${skippedCount} skipped, ${errorCount - skippedCount} failed`
                                        : appliedAsSamePrice
                                            ? `Updated ${updatedCount} SKU(s), ${errorCount} failed`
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
            
            @include('partials.tabulator-column-autofit')
            @include('partials.analytics-column-visibility', ['colVisPart' => 'script'])
            table = new Tabulator("#ebay2op-table", {
                ajaxURL: "/ebay2op-data?open_box_only=1",
                ajaxResponse: function(url, params, response) {
                    // Extract the data array from the response object
                    allTableData = response.data || []; // Store unfiltered data
                    if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
                    console.log('API Response - Total rows:', allTableData.length);
                    
                    // Calculate total L30 for verification
                    let totalL30 = 0;
                    let parentCount = 0;
                    allTableData.forEach(row => {
                        const sku = row['(Child) sku'] || '';
                        if (sku.toUpperCase().includes('PARENT')) {
                            parentCount++;
                        } else {
                            totalL30 += parseFloat(row['eBay L30'] || 0);
                        }
                    });
                    console.log('Total eBay L30 from API:', totalL30, '(excluding', parentCount, 'PARENT rows)');
                    
                    return response.data || [];
                },
                ajaxSorting: false,
                layout: "fitData",
                layoutColumnsOnNewData: true,
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [10, 25, 50, 100, 200, true],
                paginationCounter: function(pageSize, currentRow, currentPage, totalRows, totalPages) {
                    var start = currentRow;
                    var end = Math.min(currentRow + pageSize - 1, totalRows);
                    var text = "Showing " + start + "-" + end + " of " + totalRows + " rows";
                    $('#custom-pagination-counter').text(text);
                    return "";
                },
                columnCalcs: "both",
                langs: {
                    "default": {
                        "pagination": {
                            "page_size": "SKU Count"
                        }
                    }
                },
                initialSort: [{
                    column: "SCVR",
                    dir: "asc"
                }],
                rowFormatter: function(row) {
                    if (row.getData().Parent && row.getData().Parent.startsWith('PARENT')) {
                        row.getElement().style.backgroundColor = "#fffef2";
                    }
                },
                columns: [{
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
                    ParentExpand.columnDef(),

                    {
                        field: "_select",
                        hozAlign: "center",
                        headerSort: false,
                        visible: false,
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
                            if (!value) {
                                return '';
                            }
                            const safe = ebay2EscHtmlAttr(value);
                            return '<div class="ebay2op-img-hover-wrap"><img class="ebay2op-thumb-sm" src="' + safe + '" alt="" loading="lazy" style="max-width:50px;max-height:50px;object-fit:contain;"></div>';
                        },
                        headerSort: false,
                        width: 80
                    },
                    {
                        title: "Base SKU",
                        field: "base_sku",
                        sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                        visible: false,
                        headerFilter: "input",
                        headerFilterPlaceholder: "Base SKU...",
                        tooltip: "Product master SKU (strip OPEN BOX from listing SKU)",
                        frozen: true,
                        width: 200,
                        formatter: function(cell) {
                            const v = cell.getValue() || '';
                            if (!v) return '<span class="text-muted">—</span>';
                            return `<span class="text-secondary">${v}</span>`;
                        }
                    },
                    {
                        title: "Base INV",
                        field: "base_inv",
                        visible: false,
                        hozAlign: "center",
                        sorter: "number",
                        width: 72,
                        tooltip: "Shopify INV for base SKU (product master)"
                    },
                    {
                        title: "Open Box SKU",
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
                            
                            // Ratings display with star icon (like FBA/Amazon format)
                            const ratingDisplay = (rowData.rating && rowData.rating > 0) 
                                ? ` <i class="fa fa-star" style="color: orange;"></i> ${rowData.rating}` 
                                : '';
                            
                            let html = `<div class="ebay2op-sku-cell" style="display:flex;align-items:center;gap:6px;min-width:0;max-width:100%;overflow:hidden;">`;
                            html += `<span style="flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${sku}${ratingDisplay}</span>`;
                            
                            // Copy button
                            html += `<i class="fa fa-copy text-secondary copy-sku-btn" 
                                       style="cursor: pointer; font-size: 14px; flex-shrink: 0;" 
                                       data-sku="${sku}"
                                       title="Copy SKU"></i>`;
                            
                            // Metrics chart button
                            html += `<button class="btn btn-sm view-sku-chart" data-sku="${sku}" title="View Metrics Chart" style="border: none; background: none; color: #87CEEB; padding: 2px 6px; flex-shrink: 0;">
                                        <i class="fa fa-info-circle"></i>
                                     </button>`;
                            html += `</div>`;
                            
                            return html;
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
                            const liveItemId = String(rowData.eBay_item_id || rowData.ebay_item_id || rowData.item_id || '').trim();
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
                            openEbay2opEditLinksModal(cell.getRow());
                        }
                    },
                    
                    {
                        title: "INV",
                        field: "INV",
                        hozAlign: "center",
                        width: 50,
                        sorter: "number",
                        visible: false
                    },
                    {
                        title: "OV L30",
                        field: "L30",
                        hozAlign: "center",
                        width: 50,
                        sorter: "number",
                        visible: false
                    },

                    {
                        title: "E Stock",
                        field: "E Stock",
                        hozAlign: "center",
                        width: 60,
                        sorter: "number",
                        formatter: function(cell) {
                            const value = parseFloat(cell.getValue() || 0);
                            const rowData = cell.getRow().getData();
                            const baseInv = parseFloat(rowData['base_inv'] || 0);
                            const rowInv = parseFloat(rowData['INV'] || 0);
                            const invForMap = baseInv > 0 ? baseInv : rowInv;
                            const tip = 'eBay qty; base INV=' + invForMap;
                            const inner = value === 0
                                ? '<span style="color: #dc3545; font-weight: 600;">0</span>'
                                : `<span style="font-weight: 600;">${value}</span>`;
                            return `<span title="${tip.replace(/"/g, '&quot;')}" style="cursor: default;">${inner}</span>`;
                        }
                    },
                    {
                        title: "E L30",
                        field: "eBay L30",
                        hozAlign: "center",
                        width: 30,
                        sorter: "number",
                        formatter: function(cell) {
                            const v = parseFloat(cell.getValue() || 0);
                            const rowData = cell.getRow().getData();
                            const views = parseFloat(rowData.views || 0);
                            const dilFromViews = views > 0 ? Math.round((v / views) * 100) : null;
                            const tip = dilFromViews !== null
                                ? ('eBay L30=' + v + ', views=' + views + ' → Dil ≈ ' + dilFromViews + '%')
                                : ('eBay L30=' + v + ', views=0');
                            return `<span title="${tip.replace(/"/g, '&quot;')}" style="cursor: default;">${v}</span>`;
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
                        title: "Dil",
                        field: "E Dil%",
                        hozAlign: "center",
                        // Sort by the Dil the cell shows (eBay L30 ÷ views × 100).
                        sorter: function(a, b, aRow, bRow) {
                            const dilOf = function(r) {
                                const d = (r && typeof r.getData === 'function') ? (r.getData() || {}) : {};
                                const views = parseFloat(d.views || 0);
                                return views > 0 ? ((parseFloat(d['eBay L30']) || 0) / views) * 100 : 0;
                            };
                            return dilOf(aRow) - dilOf(bRow);
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const el30 = parseFloat(rowData['eBay L30']) || 0;
                            const views = parseFloat(rowData.views || 0);
                            if (views === 0) {
                                return '<span style="color: #a00211; font-weight: 600;">0%</span>';
                            }
                            const dil = (el30 / views) * 100;
                            let color = '';
                            if (dil < 25) color = '#dc3545';
                            else if (dil >= 25 && dil < 50) color = '#28a745';
                            else color = '#e83e8c';
                            return `<span style="color: ${color}; font-weight: 600;" title="Dil = eBay L30 / views">${Math.round(dil)}%</span>`;
                        },
                        width: 50
                    },
                    {
                        title: "Missing Ad",
                        field: "kw_hasCampaign",
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var hasCampaign = row.kw_campaign_id && row.kw_campaign_id !== '';
                            var nrlValue = row.NRL ? row.NRL.trim() : '';

                            var dotColor, title;
                            if (nrlValue === 'NRL') {
                                dotColor = '#ffc107';
                                title = 'NRL - Not Required';
                            } else if (hasCampaign) {
                                dotColor = '#28a745';
                                title = 'Campaign Exists';
                            } else {
                                dotColor = '#dc3545';
                                title = 'Campaign Missing';
                            }

                            return '<div style="display: flex; align-items: center; justify-content: center;">' +
                                '<span style="width: 12px; height: 12px; border-radius: 50%; display: inline-block; background-color: ' + dotColor + ';" title="' + title + '"></span>' +
                                '</div>';
                        },
                        width: 80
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
                            return `<span style="color: ${color}; font-weight: 600;">${Math.round(val)}%</span>`;
                        },
                        width: 60
                    },
                    {
                        title: "CVR 45",
                        field: "CVR_45",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const val = parseFloat(cell.getValue()) || 0;
                            let color = val <= 4 ? '#a00211' : (val > 4 && val <= 7 ? '#ffc107' : (val > 7 && val <= 13 ? '#28a745' : '#e83e8c'));
                            return `<span style="color: ${color}; font-weight: 600;">${Math.round(val)}%</span>`;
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
                                arrowHtml = ` <span title="CVR 30 vs CVR 60: ${Math.round(cvr60)}%" style="vertical-align: middle;"><i class="fas ${arrowIcon}" style="color: ${arrowColor}; font-size: 12px;"></i></span>`;
                            }
                            const color = val <= 4 ? '#a00211' : (val > 4 && val <= 7 ? '#ffc107' : (val > 7 && val <= 13 ? '#28a745' : '#e83e8c'));
                            const sku = rowData['(Child) sku'] || '';
                            const dotBtn = (sku && !isParent) ? `<button type="button" class="btn btn-sm p-0 view-sku-chart align-middle" data-sku="${sku}" title="View CVR chart" style="border: none; background: none; cursor: pointer; padding: 0 2px; line-height: 1; vertical-align: middle;"><span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: ${dotColor};"></span></button>` : '';
                            return `<span style="color: ${color}; font-weight: 600;">${Math.round(val)}%</span>${arrowHtml} ${dotBtn}`.trim();
                        },
                        width: 65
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
                        title: "L7 VIEWS",
                        field: "l7_views",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: function(cell) {
                            var value = parseInt(cell.getValue() || 0);
                            return value.toLocaleString();
                        },
                        width: 70
                    },
                    {
                        title: "CVR",
                        field: "kw_cvr",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: function(cell) {
                            var value = parseFloat(cell.getValue() || 0);
                            return Math.round(value) + '%';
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
                        title: "Price",
                        field: "eBay Price",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const value = parseFloat(cell.getValue() || 0);
                            const rowData = cell.getRow().getData();
                            const lmpPrice = parseFloat(rowData['lmp_price'] || 0);
                            const overLmp = lmpPrice > 0 && value > lmpPrice;
                            const redTri = overLmp
                                ? '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="Price $'
                                    + value.toFixed(2) + ' &gt; LMP $' + lmpPrice.toFixed(2) + '"></i>'
                                : '';
                            if (value === 0) {
                                return `<span style="color: #a00211; font-weight: 600;">$0.00 <i class="fas fa-exclamation-triangle" style="margin-left: 4px;"></i></span>`;
                            }
                            if (overLmp) {
                                return '<span style="color:#dc3545;font-weight:600;white-space:nowrap;">$'
                                    + value.toFixed(2) + redTri + '</span>';
                            }
                            return `$${value.toFixed(2)}`;
                        },
                        width: 80
                    },

                      {
                        title: "GPFT %",
                        field: "GPFT%",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const value = cell.getValue();
                            if (value === null || value === undefined) return '';
                            const percent = parseFloat(value);
                            let color = '';
                            
                            if (percent < 10) color = '#a00211'; // red
                            else if (percent >= 10 && percent < 20) color = '#3591dc'; // blue
                            else if (percent >= 20 && percent < 30) color = '#ffc107'; // yellow
                            else if (percent >= 30 && percent < 50) color = '#28a745'; // green
                            else color = '#e83e8c'; // pink (50% and above)
                            
                            return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                        },
                        width: 50
                    },


                     {
                        title: "AD%",
                        field: "AD%",
                        hozAlign: "center",
                        sorter: function(a, b, aRow, bRow, column, dir, sorterParams) {
                            // Custom sorter to handle the 100% case
                            const aData = aRow.getData();
                            const bData = bRow.getData();
                            
                            const aKwSpend = parseFloat(aData['kw_spend_L30'] || 0);
                            const bKwSpend = parseFloat(bData['kw_spend_L30'] || 0);
                            
                            // Calculate effective AD% (100 if kw_spend > 0 and AD% is 0)
                            let aVal = parseFloat(a || 0);
                            let bVal = parseFloat(b || 0);
                            
                            if (aKwSpend > 0 && aVal === 0) aVal = 100;
                            if (bKwSpend > 0 && bVal === 0) bVal = 100;
                            
                            return aVal - bVal;
                        },
                        formatter: function(cell) {
                            const value = cell.getValue();
                            if (value === null || value === undefined) return '';
                            
                            const rowData = cell.getRow().getData();
                            const kwSpend = parseFloat(rowData['kw_spend_L30'] || 0);
                            const adPercent = parseFloat(value || 0);
                            const sku = rowData["(Child) sku"] || rowData.SKU || rowData.sku || '';
                            const iconHtml = sku ? ` <i class="fas fa-info-circle acos-info-icon" style="cursor: pointer; color: #6c757d; margin-left: 5px;" data-sku="${sku}" title="View Campaign Details"></i>` : '';
                            
                            // If KW ads spend > 0 but AD% is 0, show red alert
                            if (kwSpend > 0 && adPercent === 0) {
                                return `<span style="color: #dc3545; font-weight: 600;">100%</span>${iconHtml}`;
                            }
                            
                            return `${parseFloat(value).toFixed(1)}%${iconHtml}`;
                        },
                        width: 70
                    },

                     {
                        title: "PFT %",
                        field: "PFT %",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const gpft = parseFloat(rowData['GPFT%'] || 0);
                            const ad = parseFloat(rowData['AD%'] || 0);
                            
                            // PFT% = GPFT% - AD%
                            const percent = gpft - ad;
                            let color = '';
                            
                            if (percent < 10) color = '#a00211'; // red
                            else if (percent >= 10 && percent < 20) color = '#3591dc'; // blue
                            else if (percent >= 20 && percent < 30) color = '#ffc107'; // yellow
                            else if (percent >= 30 && percent < 50) color = '#28a745'; // green
                            else color = '#e83e8c'; // pink (50% and above)
                            
                            return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                        },
                        bottomCalc: "avg",
                        bottomCalcFormatter: function(cell) {
                            const value = cell.getValue();
                            return `<strong>${Math.round(parseFloat(value))}%</strong>`;
                        },
                        width: 50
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
                            
                            // getRoiColor logic from inc/dec page
                            if (percent < 40) color = '#a00211'; // red
                            else if (percent < 75) color = '#ffc107'; // yellow
                            else if (percent < 125) color = '#28a745'; // green
                            else color = '#d63384'; // magenta
                            
                            return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                        },
                        bottomCalc: "avg",
                        bottomCalcFormatter: function(cell) {
                            const value = cell.getValue();
                            return `<strong>${Math.round(parseFloat(value))}%</strong>`;
                        },
                        width: 65
                    },
                    {
                        title: "NROI%",
                        field: "NROI%",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const roi = parseFloat(rowData['ROI%'] || 0);
                            const adPercent = parseFloat(rowData['AD%'] || 0);
                            
                            // NROI = GROI - AD%
                            const nroi = roi - adPercent;
                            
                            let color = '';
                            if (nroi < 40) color = '#a00211'; // red
                            else if (nroi < 75) color = '#ffc107'; // yellow
                            else if (nroi < 125) color = '#28a745'; // green
                            else color = '#d63384'; // magenta
                            
                            return `<span style="color: ${color}; font-weight: 600;">${nroi.toFixed(0)}%</span>`;
                        },
                        bottomCalc: "avg",
                        bottomCalcFormatter: function(cell) {
                            const value = cell.getValue();
                            return `<strong>${Math.round(parseFloat(value))}%</strong>`;
                        },
                        width: 65
                    },
                    {
                        title: "eBay2 Ship",
                        field: "ebay2_ship",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        },
                        width: 70
                    },
                    {
                        title: "LP",
                        field: "LP_productmaster",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        },
                        width: 70
                    },

                    {
                        title: "LMP",
                        field: "lmp_price",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (window.ParentExpand) {
                                const avgHtml = ParentExpand.parentAvgLmpHtml(rowData, {
                                    dataset: typeof allTableData !== 'undefined' ? allTableData : undefined
                                });
                                if (avgHtml !== null) return avgHtml;
                            }
                            const lmpPrice = cell.getValue();
                            const sku = rowData['(Child) sku'];
                            const totalCompetitors = rowData.lmp_entries_total || 0;
                            const currentPrice = parseFloat(rowData['eBay Price'] || 0);

                            if (!lmpPrice && totalCompetitors === 0) {
                                return '<span style="color: #999;">N/A</span>';
                            }

                            let html = '<div style="display: flex; flex-direction: column; align-items: center; gap: 4px;">';
                            
                            // Show lowest price OUTSIDE modal
                            if (lmpPrice) {
                                const priceFormatted = '$' + parseFloat(lmpPrice).toFixed(2);
                                const priceColor = (lmpPrice < currentPrice) ? '#dc3545' : '#28a745';
                                html += `<span style="color: ${priceColor}; font-weight: 600; font-size: 14px;">${priceFormatted}</span>`;
                            }
                            
                            // Show link to open modal with all competitors
                            if (totalCompetitors > 0) {
                                html += `<a href="#" class="view-lmp-competitors" data-sku="${sku}" 
                                    style="color: #007bff; text-decoration: none; cursor: pointer; font-size: 11px;">
                                    <i class="fa fa-eye"></i> View ${totalCompetitors}
                                </a>`;
                            }
                            
                            html += '</div>';
                            return html;
                        },
                        width: 70
                    
                    },
                    // {
                    //     title: "AD <br> Spend <br> L30",
                    //     field: "AD_Spend_L30",
                    //     hozAlign: "center",
                    //     sorter: "number",
                    //     formatter: "money",
                    //     formatterParams: {
                    //         decimal: ".",
                    //         thousand: ",",
                    //         symbol: "$",
                    //         precision: 2
                    //     },
                    //     width: 130
                    // },
                    // {
                    //     title: "AD Sales L30",
                    //     field: "AD_Sales_L30",
                    //     hozAlign: "center",
                    //     sorter: "number",
                    //     formatter: "money",
                    //     formatterParams: {
                    //         decimal: ".",
                    //         thousand: ",",
                    //         symbol: "$",
                    //         precision: 2
                    //     },
                    //     width: 130
                    // },
                    // {
                    //     title: "AD Units L30",
                    //     field: "AD_Units_L30",
                    //     hozAlign: "center",
                    //     sorter: "number",
                    //     width: 120
                    // },
                   
                    // {
                    //     title: "TACOS <br> L30",
                    //     field: "TacosL30",
                    //     hozAlign: "center",
                    //     sorter: "number",
                    //     formatter: function(cell) {
                    //         const value = cell.getValue();
                    //         if (value === null || value === undefined) return '';
                    //         const percent = parseFloat(value) * 100;
                    //         let color = '';
                            
                    //         // getTacosColor logic from inc/dec page
                    //         if (percent <= 7) color = '#e83e8c'; // pink
                    //         else if (percent > 7 && percent <= 14) color = '#28a745'; // green
                    //         else if (percent > 14 && percent <= 21) color = '#ffc107'; // yellow
                    //         else color = '#a00211'; // red
                            
                    //         return `<span style="color: ${color}; font-weight: 600;">${parseFloat(value).toFixed(2)}%</span>`;
                    //     },
                    //     width: 80
                    // },
                    // {
                    //     title: "Total Sales L30",
                    //     field: "T_Sale_l30",
                    //     hozAlign: "center",
                    //     sorter: "number",
                    //     formatter: "money",
                    //     formatterParams: {
                    //         decimal: ".",
                    //         thousand: ",",
                    //         symbol: "$",
                    //         precision: 2
                    //     },
                    //     width: 140
                    // },
                    // {
                    //     title: "Total Profit",
                    //     field: "Total_pft",
                    //     hozAlign: "center",
                    //     sorter: "number",
                    //     formatter: "money",
                    //     formatterParams: {
                    //         decimal: ".",
                    //         thousand: ",",
                    //         symbol: "$",
                    //         precision: 2
                    //     },
                    //     width: 130
                    // },
                    //     width: 130
                    // },
                   
                    ...(typeof channelPromoPricingColumns === 'function' ? channelPromoPricingColumns() : []),
                    {
                        title: "S PRC",
                        field: "SPRICE",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        editable: false,
                        formatter: function(cell) {
                            const value = cell.getValue();
                            const rowData = cell.getRow().getData();
                            const hasCustomSprice = rowData.has_custom_sprice;
                            const ebay2Price = parseFloat(rowData['eBay Price']) || 0;
                            let sprice = (typeof chPromoTableSprice === 'function')
                                ? Number(chPromoTableSprice(rowData)) || 0
                                : (parseFloat(value) || 0);
                            if (!(sprice > 0)) sprice = parseFloat(value) || 0;

                            if (!(sprice > 0)) return '';
                            const cap = window.SpriceLmpCap ? SpriceLmpCap.apply(rowData, sprice) : null;
                            
                            // Always show SPRICE when it has a value — even if it equals the eBay price.
                            const formattedValue = `$${Number(sprice).toFixed(2)}`;
                            const lmp = cap ? cap.lmp : (parseFloat(rowData.lmp_price) || 0);
                            const differsFromPrice = ebay2Price > 0
                                && Math.round(sprice * 100) !== Math.round(ebay2Price * 100);
                            const blueTri = differsFromPrice
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + Number(sprice).toFixed(2) + ' ≠ Price $' + ebay2Price.toFixed(2) + '"></i>'
                                : '';
                            const atOrAboveLmp = cap ? cap.alert : (lmp > 0 && sprice + 0.0001 >= lmp);
                            if (atOrAboveLmp) {
                                const redTri = cap ? cap.triangleHtml
                                    : ' <i class="fas fa-exclamation-triangle" style="margin-left:3px;color:#dc3545;" title="S PRC capped at LMP"></i>';
                                return '<span style="color:#dc3545;font-weight:600;white-space:nowrap;">'
                                    + formattedValue + redTri + '</span>'
                                    + blueTri;
                            }
                            // If using default eBay Price (not custom), show in blue
                            if (hasCustomSprice === false) {
                                return `<span style="color: #0d6efd; font-weight: 500; white-space:nowrap;">${formattedValue}</span>` + blueTri;
                            }
                            
                            return '<span style="white-space:nowrap;">' + formattedValue + blueTri + '</span>';
                        },
                        width: 80
                    },
                    {
                        title: "SROI",
                        field: "SROI",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const value = cell.getValue();
                            if (value === null || value === undefined) return '';
                            const percent = parseFloat(value);
                            if (isNaN(percent)) return '';
                            
                            let color = '';
                            // Same as ROI% color logic
                            if (percent < 40) color = '#a00211'; // red
                            else if (percent < 75) color = '#ffc107'; // yellow
                            else if (percent < 125) color = '#28a745'; // green
                            else color = '#d63384'; // magenta
                            
                            return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                        },
                        width: 80
                    },
                    {
                        title: "S GPFT",
                        field: "SGPFT",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        formatter: function(cell) {
                            const value = cell.getValue();
                            if (value === null || value === undefined) return '';
                            const percent = parseFloat(value);
                            if (isNaN(percent)) return '';
                            
                            let color = '';
                            if (percent < 10) color = '#a00211'; // red
                            else if (percent >= 10 && percent < 20) color = '#3591dc'; // blue
                            else if (percent >= 20 && percent < 30) color = '#ffc107'; // yellow
                            else if (percent >= 30 && percent < 50) color = '#28a745'; // green
                            else color = '#e83e8c'; // pink (50% and above)
                            
                            return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                        },
                        width: 80
                    },
                    {
                        title: "S PFT",
                        field: "SPFT",
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const sgpft = parseFloat(rowData.SGPFT || 0);
                            const ad = parseFloat(rowData['AD%'] || 0);
                            
                            // SPFT = SGPFT - AD%
                            const percent = sgpft - ad;
                            if (isNaN(percent)) return '';
                            
                            let color = '';
                            if (percent < 10) color = '#a00211'; // red
                            else if (percent >= 10 && percent < 20) color = '#3591dc'; // blue
                            else if (percent >= 20 && percent < 30) color = '#ffc107'; // yellow
                            else if (percent >= 30 && percent < 50) color = '#28a745'; // green
                            else color = '#e83e8c'; // pink (50% and above)
                            
                            return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                        },
                        width: 80
                    },

                    {
                        title: "PMT %",
                        field: "pmt_percent",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const kwSpend = parseFloat(rowData['kw_spend_L30'] || 0);
                            const pmtSpend = parseFloat(rowData['pmt_spend_L30'] || 0);
                            const total = kwSpend + pmtSpend;
                            const percent = total > 0 ? (pmtSpend / total) * 100 : 0;
                            return `${Math.round(percent)}%`;
                        },
                        width: 70
                    },

                    // ========== KW Ads Section Columns (hidden by default) ==========
                    {
                        title: "BGT",
                        field: "kw_campaignBudgetAmount",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: function(cell) {
                            return parseFloat(cell.getValue() || 0).toFixed(0);
                        },
                        width: 60
                    },
                    {
                        title: "SBGT",
                        field: "kw_sbgt",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: function(cell) {
                            var rowData = cell.getRow().getData();
                            var acos = parseFloat(rowData.kw_acos || 0);
                            if (isNaN(acos) || acos === 0) {
                                acos = 100;
                            }
                            var suggestedBudget = 0;
                            if (acos < 4) {
                                suggestedBudget = 9;
                            } else if (acos >= 4 && acos < 8) {
                                suggestedBudget = 6;
                            } else {
                                suggestedBudget = 3;
                            }
                            return suggestedBudget.toFixed(0);
                        },
                        width: 60
                    },
                    {
                        title: "ACOS",
                        field: "kw_acos",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: function(cell) {
                            var rowData = cell.getRow().getData();
                            var kwSpend = parseFloat(rowData.kw_spend_L30 || 0);
                            var acos = parseFloat(cell.getValue() || 0);
                            var td = cell.getElement();
                            td.classList.remove('green-bg', 'pink-bg', 'red-bg');
                            
                            if (kwSpend === 0) {
                                return '<div style="display: flex; align-items: center; justify-content: center; gap: 5px;">-' +
                                    '<i class="fa-solid fa-info-circle kw-toggle-metrics-btn" style="cursor: pointer; font-size: 12px; margin-left: 5px;" title="Toggle Clicks, Spend, Ad Sold"></i></div>';
                            }
                            
                            var acosValue = "";
                            if (acos === 0) {
                                td.classList.add('red-bg');
                                acosValue = "100%";
                            } else if (acos < 7) {
                                td.classList.add('pink-bg');
                                acosValue = acos.toFixed(0) + "%";
                            } else if (acos >= 7 && acos <= 14) {
                                td.classList.add('green-bg');
                                acosValue = acos.toFixed(0) + "%";
                            } else {
                                td.classList.add('red-bg');
                                acosValue = acos.toFixed(0) + "%";
                            }
                            
                            return '<div style="display: flex; align-items: center; justify-content: center; gap: 5px;">' +
                                acosValue +
                                '<i class="fa-solid fa-info-circle kw-toggle-metrics-btn" style="cursor: pointer; font-size: 12px; margin-left: 5px;" title="Toggle Clicks, Spend, Ad Sold"></i></div>';
                        },
                        cellClick: function(e, cell) {
                            if (e.target.classList.contains('kw-toggle-metrics-btn') || e.target.closest('.kw-toggle-metrics-btn')) {
                                e.stopPropagation();
                                var clicksVisible = table.getColumn('kw_clicks').isVisible();
                                var spendVisible = table.getColumn('kw_spend_L30').isVisible();
                                var adSoldVisible = table.getColumn('kw_ad_sold').isVisible();
                                
                                if (clicksVisible || spendVisible || adSoldVisible) {
                                    table.hideColumn('kw_clicks');
                                    table.hideColumn('kw_spend_L30');
                                    table.hideColumn('kw_ad_sold');
                                } else {
                                    table.showColumn('kw_clicks');
                                    table.showColumn('kw_spend_L30');
                                    table.showColumn('kw_ad_sold');
                                }
                            }
                        },
                        width: 70
                    },
                    {
                        title: "KW CLICKS",
                        field: "kw_clicks",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: function(cell) {
                            return parseInt(cell.getValue() || 0).toLocaleString();
                        },
                        width: 70
                    },
                    {
                        title: "KW SPEND L30",
                        field: "kw_spend_L30",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: function(cell) {
                            const value = parseFloat(cell.getValue() || 0);
                            return Math.round(value);
                        },
                        bottomCalc: "sum",
                        bottomCalcFormatter: function(cell) {
                            const value = cell.getValue();
                            return `<strong>${Math.round(parseFloat(value))}</strong>`;
                        },
                        width: 110
                    },
                    {
                        title: "KW AD SOLD",
                        field: "kw_ad_sold",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: function(cell) {
                            return parseInt(cell.getValue() || 0).toLocaleString();
                        },
                        width: 70
                    },
                    {
                        title: "7UB%",
                        field: "kw_l7_spend",
                        hozAlign: "center",
                        visible: false,
                        sorter: function(a, b, aRow, bRow) {
                            var aData = aRow.getData();
                            var bData = bRow.getData();
                            var aUb7 = parseFloat(aData.kw_campaignBudgetAmount) > 0 ? (parseFloat(aData.kw_l7_spend || 0) / (parseFloat(aData.kw_campaignBudgetAmount) * 7)) * 100 : 0;
                            var bUb7 = parseFloat(bData.kw_campaignBudgetAmount) > 0 ? (parseFloat(bData.kw_l7_spend || 0) / (parseFloat(bData.kw_campaignBudgetAmount) * 7)) * 100 : 0;
                            return aUb7 - bUb7;
                        },
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var l7_spend = parseFloat(row.kw_l7_spend) || 0;
                            var budget = parseFloat(row.kw_campaignBudgetAmount) || 0;
                            var ub7 = budget > 0 ? (l7_spend / (budget * 7)) * 100 : 0;
                            var td = cell.getElement();
                            td.classList.remove('green-bg', 'pink-bg', 'red-bg');
                            if (ub7 >= 66 && ub7 <= 99) {
                                td.classList.add('green-bg');
                            } else if (ub7 > 99) {
                                td.classList.add('pink-bg');
                            } else if (ub7 < 66 && budget > 0) {
                                td.classList.add('red-bg');
                            }
                            return ub7.toFixed(0) + '%';
                        },
                        width: 70
                    },
                    {
                        title: "1UB%",
                        field: "kw_l1_spend",
                        hozAlign: "center",
                        visible: false,
                        sorter: function(a, b, aRow, bRow) {
                            var aData = aRow.getData();
                            var bData = bRow.getData();
                            var aUb1 = parseFloat(aData.kw_campaignBudgetAmount) > 0 ? (parseFloat(aData.kw_l1_spend || 0) / parseFloat(aData.kw_campaignBudgetAmount)) * 100 : 0;
                            var bUb1 = parseFloat(bData.kw_campaignBudgetAmount) > 0 ? (parseFloat(bData.kw_l1_spend || 0) / parseFloat(bData.kw_campaignBudgetAmount)) * 100 : 0;
                            return aUb1 - bUb1;
                        },
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var l1_spend = parseFloat(row.kw_l1_spend) || 0;
                            var budget = parseFloat(row.kw_campaignBudgetAmount) || 0;
                            var ub1 = budget > 0 ? (l1_spend / budget) * 100 : 0;
                            var td = cell.getElement();
                            td.classList.remove('green-bg', 'pink-bg', 'red-bg');
                            if (ub1 >= 66 && ub1 <= 99) {
                                td.classList.add('green-bg');
                            } else if (ub1 > 99) {
                                td.classList.add('pink-bg');
                            } else if (ub1 < 66 && budget > 0) {
                                td.classList.add('red-bg');
                            }
                            return ub1.toFixed(0) + '%';
                        },
                        width: 70
                    },
                    {
                        title: "L7 CPC",
                        field: "kw_l7_cpc",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: function(cell) {
                            var value = parseFloat(cell.getValue() || 0);
                            return value > 0 ? value.toFixed(2) : '-';
                        },
                        width: 70
                    },
                    {
                        title: "L1 CPC",
                        field: "kw_l1_cpc",
                        hozAlign: "center",
                        sorter: "number",
                        visible: false,
                        formatter: function(cell) {
                            var value = parseFloat(cell.getValue() || 0);
                            return value > 0 ? value.toFixed(2) : '-';
                        },
                        width: 70
                    },
                    {
                        title: "LBID",
                        field: "kw_last_sbid",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var value = cell.getValue();
                            if (!value || value === '' || value === '0' || value === 0) {
                                return '-';
                            }
                            return parseFloat(value).toFixed(2);
                        },
                        width: 70
                    },
                    {
                        title: "SBID",
                        field: "kw_sbid_calc",
                        hozAlign: "center",
                        visible: false,
                        sorter: function(a, b, aRow, bRow) {
                            function calcSbid(rowData) {
                                var l1Cpc = parseFloat(rowData.kw_l1_cpc) || 0;
                                var l7Cpc = parseFloat(rowData.kw_l7_cpc) || 0;
                                var budget = parseFloat(rowData.kw_campaignBudgetAmount) || 0;
                                var inv = parseFloat(rowData.base_inv || 0) || parseFloat(rowData.INV || 0);
                                var price = parseFloat(rowData['eBay Price'] || 0);
                                var ub7 = budget > 0 ? (parseFloat(rowData.kw_l7_spend) || 0) / (budget * 7) * 100 : 0;
                                var ub1 = budget > 0 ? (parseFloat(rowData.kw_l1_spend) || 0) / budget * 100 : 0;
                                var lastSbidRaw = rowData.kw_last_sbid;
                                var lastSbid = (!lastSbidRaw || lastSbidRaw === '' || lastSbidRaw === '0') ? 0 : parseFloat(lastSbidRaw) || 0;

                                if (ub7 > 99 && ub1 > 99) {
                                    if (l1Cpc > 1.25) return Math.floor(l1Cpc * 0.80 * 100) / 100;
                                    if (l1Cpc > 0) return Math.floor(l1Cpc * 0.90 * 100) / 100;
                                    if (l7Cpc > 0) return Math.floor(l7Cpc * 0.90 * 100) / 100;
                                    return 0;
                                }
                                var isOver = ub7 > 99 && ub1 > 99;
                                var isUnder = !isOver && budget > 0 && ub7 < 66 && ub1 < 66 && inv > 0;
                                if (isOver) {
                                    var sbid = l1Cpc > 1.25 ? Math.floor(l1Cpc * 0.80 * 100) / 100 : (l1Cpc > 0 ? Math.floor(l1Cpc * 0.90 * 100) / 100 : 0);
                                    if (price < 20 && sbid > 0.20) sbid = 0.20;
                                    return sbid;
                                }
                                if (isUnder) {
                                    var baseBid = lastSbid > 0 ? lastSbid : (l1Cpc > 0 ? l1Cpc : (l7Cpc > 0 ? l7Cpc : 0));
                                    if (ub1 < 33) return Math.floor((baseBid + 0.10) * 100) / 100;
                                    if (ub1 >= 33 && ub1 < 66) return Math.floor(baseBid * 1.10 * 100) / 100;
                                    return Math.floor(baseBid * 100) / 100;
                                }
                                if (l1Cpc > 0) return Math.floor(l1Cpc * 0.90 * 100) / 100;
                                if (l7Cpc > 0) return Math.floor(l7Cpc * 0.90 * 100) / 100;
                                return 0;
                            }
                            return calcSbid(aRow.getData()) - calcSbid(bRow.getData());
                        },
                        formatter: function(cell) {
                            var rowData = cell.getRow().getData();
                            
                            var nrlValue = rowData.NRL ? rowData.NRL.trim() : "";
                            if (nrlValue === 'NRL') {
                                return '-';
                            }
                            
                            var l1Cpc = parseFloat(rowData.kw_l1_cpc) || 0;
                            var l7Cpc = parseFloat(rowData.kw_l7_cpc) || 0;
                            var budget = parseFloat(rowData.kw_campaignBudgetAmount) || 0;
                            var inv = parseFloat(rowData.base_inv || 0) || parseFloat(rowData.INV || 0);
                            var price = parseFloat(rowData['eBay Price'] || 0);
                            var ub7 = budget > 0 ? (parseFloat(rowData.kw_l7_spend) || 0) / (budget * 7) * 100 : 0;
                            var ub1 = budget > 0 ? (parseFloat(rowData.kw_l1_spend) || 0) / budget * 100 : 0;
                            var lastSbidRaw = rowData.kw_last_sbid;
                            var lastSbid = (!lastSbidRaw || lastSbidRaw === '' || lastSbidRaw === '0') ? 0 : parseFloat(lastSbidRaw) || 0;

                            function getUbColor(ub) {
                                if (ub >= 66 && ub <= 99) return 'green';
                                if (ub > 99) return 'pink';
                                return 'red';
                            }
                            
                            var ub7Color = getUbColor(ub7);
                            var ub1Color = getUbColor(ub1);
                            
                            if (ub7Color !== ub1Color) {
                                return '-';
                            }

                            var sbid = 0;
                            
                            if (ub7 > 99 && ub1 > 99) {
                                if (l1Cpc > 0) {
                                    sbid = Math.floor(l1Cpc * 0.90 * 100) / 100;
                                } else if (l7Cpc > 0) {
                                    sbid = Math.floor(l7Cpc * 0.90 * 100) / 100;
                                }
                                if (sbid === 0) return '-';
                                return sbid.toFixed(2);
                            }
                            
                            var isOverUtilized = ub7 > 99 && ub1 > 99;
                            var isUnderUtilized = !isOverUtilized && budget > 0 && ub7 < 66 && ub1 < 66 && inv > 0;
                            
                            if (isOverUtilized) {
                                if (l1Cpc > 1.25) {
                                    sbid = Math.floor(l1Cpc * 0.80 * 100) / 100;
                                } else if (l1Cpc > 0) {
                                    sbid = Math.floor(l1Cpc * 0.90 * 100) / 100;
                                }
                                if (price < 20 && sbid > 0.20) sbid = 0.20;
                            } else if (isUnderUtilized) {
                                var baseBid = lastSbid > 0 ? lastSbid : (l1Cpc > 0 ? l1Cpc : (l7Cpc > 0 ? l7Cpc : 0));
                                if (baseBid > 0) {
                                    if (ub1 < 33) sbid = Math.floor((baseBid + 0.10) * 100) / 100;
                                    else if (ub1 >= 33 && ub1 < 66) sbid = Math.floor(baseBid * 1.10 * 100) / 100;
                                    else sbid = Math.floor(baseBid * 100) / 100;
                                }
                            } else {
                                if (l1Cpc > 0) sbid = Math.floor(l1Cpc * 0.90 * 100) / 100;
                                else if (l7Cpc > 0) sbid = Math.floor(l7Cpc * 0.90 * 100) / 100;
                            }
                            
                            return sbid > 0 ? sbid.toFixed(2) : '-';
                        },
                        width: 70
                    },
                    {
                        title: "SBID M",
                        field: "kw_sbid_m",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        editor: "input",
                        editorParams: {
                            elementAttributes: {
                                maxlength: "10"
                            }
                        },
                        formatter: function(cell) {
                            var value = cell.getValue();
                            if (!value || value === '' || value === '0' || value === 0) {
                                return '-';
                            }
                            return parseFloat(value).toFixed(2);
                        },
                        width: 70
                    },
                    {
                        title: "APR BID",
                        field: "kw_apr_bid",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var rowData = cell.getRow().getData();
                            var apprSbid = rowData.kw_apprSbid || '';
                            if (apprSbid && apprSbid !== '' && parseFloat(apprSbid) > 0) {
                                return `<div style="display: flex; justify-content: center; align-items: center;">
                                    <i class="fa-solid fa-circle-check kw-update-bid-icon" style="color: #28a745; font-size: 20px; cursor: default;" title="Bid pushed: ${apprSbid}"></i>
                                </div>`;
                            } else {
                                return `<div style="display: flex; justify-content: center; align-items: center;">
                                    <i class="fa-solid fa-check kw-update-bid-icon" style="color: #6c757d; font-size: 18px; cursor: pointer;" title="Click to push bid"></i>
                                </div>`;
                            }
                        },
                        cellClick: function(e, cell) {
                            if (e.target.classList.contains("kw-update-bid-icon") || e.target.closest(".kw-update-bid-icon")) {
                                var rowData = cell.getRow().getData();
                                
                                var apprSbid = rowData.kw_apprSbid || '';
                                if (apprSbid && apprSbid !== '' && parseFloat(apprSbid) > 0) {
                                    return;
                                }
                                
                                var nrlValue = rowData.NRL ? rowData.NRL.trim() : "";
                                if (nrlValue === 'NRL') {
                                    showToast('error', 'Cannot update bid for NRL campaigns');
                                    return;
                                }
                                
                                var sbidM = parseFloat(rowData.kw_sbid_m) || 0;
                                
                                if (sbidM <= 0) {
                                    showToast('error', 'SBID M value is required. Please save SBID M first.');
                                    return;
                                }
                                
                                if (!rowData.kw_campaign_id) {
                                    showToast('error', 'Campaign ID not found');
                                    return;
                                }
                                
                                kwUpdateBid(sbidM, rowData.kw_campaign_id, cell);
                            }
                        },
                        width: 70
                    },
                    {
                        title: "Status",
                        field: "kw_campaignStatus",
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var campaignId = row.kw_campaign_id || '';
                            var status = row.kw_campaignStatus || 'PAUSED';
                            var isEnabled = status === 'RUNNING';
                            
                            if (!campaignId || campaignId === '' || campaignId === null || campaignId === undefined) {
                                return '<span style="color: #999;">-</span>';
                            }
                            
                            return `<div class="form-check form-switch d-flex justify-content-center">
                                <input class="form-check-input kw-campaign-status-toggle" 
                                       type="checkbox" 
                                       role="switch" 
                                       data-campaign-id="${campaignId}"
                                       ${isEnabled ? 'checked' : ''}
                                       style="cursor: pointer; width: 3rem; height: 1.5rem;">
                            </div>`;
                        },
                        cellClick: function(e, cell) {
                            if (e.target.classList.contains('kw-campaign-status-toggle')) {
                                e.stopPropagation();
                            }
                        },
                        width: 80
                    },

                    // ========== PMT Ads Section Columns (hidden by default) ==========
                    {
                        title: "PMT CBID",
                        field: "pmt_cbid",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var val = cell.getRow().getData().bid_percentage;
                            if (val === null || val === undefined || val === '') return '-';
                            return parseFloat(val).toFixed(2);
                        },
                        width: 80
                    },
                    {
                        title: "PMT ES BID",
                        field: "pmt_es_bid",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var val = cell.getRow().getData().suggested_bid;
                            if (val === null || val === undefined || val === '') return '-';
                            return parseFloat(val).toFixed(2);
                        },
                        width: 80
                    },
                    {
                        title: "PMT S BID",
                        field: "pmt_s_bid",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var rd = cell.getRow().getData();
                            var sold = parseInt(rd['eBay L30'], 10) || 0;
                            var es = parseFloat(rd.suggested_bid) || 0;
                            var v;
                            // PMT S BID rules: L30 sold = 0 → ESbid; 1-5 → 9; <7 (i.e. 6) → 7; >=7 → ESbid; cap at 12
                            if (sold === 0) v = es;
                            else if (sold >= 1 && sold <= 5) v = 9;
                            else if (sold > 5) v = 7;
                            else v = es;
                            v = Math.min(v, 12);
                            return v > 0 ? Number(v).toFixed(2) : (es > 0 ? es.toFixed(2) : '-');
                        },
                        width: 80
                    },
                    {
                        title: "PMT T Views",
                        field: "pmt_t_views",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var val = cell.getRow().getData().views;
                            return val ? parseInt(val).toLocaleString() : '0';
                        },
                        width: 80
                    },
                    {
                        title: "PMT L7 Views",
                        field: "pmt_l7_views",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var val = cell.getRow().getData().l7_views;
                            return val ? parseInt(val).toLocaleString() : '0';
                        },
                        width: 80
                    },
                    {
                        title: "PMT SCVR",
                        field: "pmt_scvr",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var rd = cell.getRow().getData();
                            var views = parseFloat(rd.views) || 0;
                            var ebayL30 = parseFloat(rd['eBay L30']) || 0;
                            var scvr = views > 0 ? (ebayL30 / views) * 100 : 0;
                            var color;
                            if (scvr <= 4) color = '#a00211';
                            else if (scvr <= 7) color = '#ffc107';
                            else if (scvr <= 13) color = '#28a745';
                            else color = '#e83e8c';
                            return '<span style="color:' + color + '; font-weight: 600;">' + Math.round(scvr) + '%</span>';
                        },
                        width: 80
                    },
                    {
                        title: "PMT ClkL7",
                        field: "pmt_clicks_l7",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var val = cell.getValue();
                            return val ? parseInt(val).toLocaleString() : '0';
                        },
                        width: 80
                    },
                    {
                        title: "PMT Clk30",
                        field: "pmt_clicks_l30",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var val = cell.getValue();
                            return val ? parseInt(val).toLocaleString() : '0';
                        },
                        width: 80
                    },
                    {
                        title: "PMT PFT",
                        field: "pmt_pft",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var rd = cell.getRow().getData();
                            var pft = parseFloat(rd.pmt_pft_val || 0);
                            var pftPercent = Math.round(pft * 100);
                            var color = pftPercent >= 0 ? '#198754' : '#dc3545';
                            return '<span style="color:' + color + '">' + pftPercent + '%</span>';
                        },
                        width: 70
                    },
                    {
                        title: "PMT ROI",
                        field: "pmt_roi",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var rd = cell.getRow().getData();
                            var roi = parseFloat(rd.pmt_roi_val || 0);
                            var roiPercent = Math.round(roi * 100);
                            var color = roiPercent >= 0 ? '#198754' : '#dc3545';
                            return '<span style="color:' + color + '">' + roiPercent + '%</span>';
                        },
                        width: 70
                    },
                    {
                        title: "PMT TPFT%",
                        field: "pmt_tpft",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var rd = cell.getRow().getData();
                            var tpft = parseFloat(rd.pmt_tpft_val || 0);
                            var color = tpft >= 0 ? '#198754' : '#dc3545';
                            return '<span style="color:' + color + '">' + Math.round(tpft) + '</span>';
                        },
                        width: 80
                    },
                    {
                        title: "PMT TROI%",
                        field: "pmt_troi",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var rd = cell.getRow().getData();
                            var troi = parseFloat(rd.pmt_troi_val || 0);
                            var color = troi >= 0 ? '#198754' : '#dc3545';
                            return '<span style="color:' + color + '">' + Math.round(troi) + '</span>';
                        },
                        width: 80
                    },
                    {
                        title: "PMT NRL",
                        field: "pmt_nrl",
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            var sku = cell.getRow().getData()['(Child) sku'];
                            var value = cell.getRow().getData().NRL || 'REQ';
                            var bgColor = value === 'NRL' ? '#dc3545' : '#28a745';
                            var label = value === 'NRL' ? 'NRL' : 'REQ';
                            return `<select class="form-select form-select-sm pmt-nrl-dropdown" 
                                        data-sku="${sku}" data-field="NRL"
                                        style="min-width: 70px; background-color: ${bgColor}; color: #fff; padding: 2px 4px; font-size: 11px; border: none; border-radius: 4px;">
                                    <option value="REQ" ${value === 'REQ' ? 'selected' : ''}>REQ</option>
                                    <option value="NRL" ${value === 'NRL' ? 'selected' : ''}>NRL</option>
                                    </select>`;
                        },
                        cellClick: function(e, cell) { e.stopPropagation(); },
                        width: 80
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
                    // }
                ]
            });

            if (window.ParentExpand) {
                ParentExpand.configure({
                    parentField: 'Parent',
                    skuField: '(Child) sku',
                    getTable: () => table,
                    getDataset: () => allTableData,
                    onAfterExpand: () => {
                        if (typeof updateSummary === 'function') updateSummary();
                        if (typeof updateCalcValues === 'function') updateCalcValues();
                    },
                    onCollapse: () => {
                        if (typeof applyFilters === 'function') applyFilters();
                    },
                });
                ParentExpand.bind();
            }

            syncEbay2OpDiscountBarForMode();

            $(document).on('change', '#ebay2op-table .nrp-nr-select', function() {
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

            // SKU Search functionality
            $('#sku-search, #parent-search').on('keyup', function() {
                table.setFilter([
                    { field: '(Child) sku', type: 'like', value: $('#sku-search').val() || '' },
                    { field: 'Parent', type: 'like', value: $('#parent-search').val() || '' }
                ]);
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
                    row.update({ SPRICE_STATUS: 'processing' });
                    
                    saveSpriceWithRetry(data['(Child) sku'], value, row)
                        .then((response) => {
                            showToast('success', 'SPRICE saved successfully');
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
            function applyFilters() {
                if (window.ParentExpand && ParentExpand.isExpanded()) {
                    ParentExpand.beforeFilters(function() {
                        applyFilters();
                    });
                    return;
                }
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
                const dilFilter = $('.column-filter[data-column="dil_percent"].active')?.data('color') || 'all';

                table.clearFilter(true);

                if (inventoryFilter === 'zero') {
                    table.addFilter(function(data) {
                        return (parseFloat(data['E Stock'] || 0) || 0) === 0;
                    });
                } else if (inventoryFilter === 'more') {
                    table.addFilter(function(data) {
                        return (parseFloat(data['E Stock'] || 0) || 0) > 0;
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
                        if (gpftFilter === '40-50') return gpft >= 40 && gpft < 50;
                        if (gpftFilter === '50plus') return gpft >= 50;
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
                        // Same value the NROI% column shows: GROI% − AD%
                        const net = (parseFloat(data['ROI%']) || 0) - (parseFloat(data['AD%']) || 0);
                        if (nroiFilter === 'lt-40') return net < 40;
                        if (nroiFilter === '40-70') return net >= 40 && net < 70;
                        if (nroiFilter === '70-125') return net >= 70 && net < 125;
                        if (nroiFilter === 'gte-125') return net >= 125;
                        return true;
                    });
                }

                if (npftFilter !== 'all') {
                    table.addFilter(function(data) {
                        // Same value the PFT % (NPFT) column shows: GPFT% − AD%
                        const v = (parseFloat(data['GPFT%']) || 0) - (parseFloat(data['AD%']) || 0);
                        if (npftFilter === 'lte-10') return v <= 10;
                        if (npftFilter === '10-20') return v > 10 && v < 20;
                        if (npftFilter === '20-33') return v >= 20 && v < 33;
                        if (npftFilter === 'gte-33') return v >= 33;
                        return true;
                    });
                }

                if (cvrFilter !== 'all') {
                    table.addFilter(function(data) {
                        // const isParent = data.Parent && data.Parent.startsWith('PARENT');
                        // if (isParent) return true;
                        // Extract CVR from SCVR field
                        const scvrValue = parseFloat(data['SCVR'] || 0);
                        const views = parseFloat(data.views || 0);
                        const l30 = parseFloat(data['eBay L30'] || 0);
                        const cvr = views > 0 ? (l30 / views) * 100 : 0;
                        
                        // Round to 2 decimal places to avoid floating point precision issues
                        const cvrRounded = Math.round(cvr * 100) / 100;
                        
                        if (cvrFilter === '0-0') return cvrRounded === 0;
                        if (cvrFilter === '0-3') return cvrRounded > 0 && cvrRounded <= 3;
                        if (cvrFilter === '3-7') return cvrRounded > 3 && cvrRounded <= 7;
                        if (cvrFilter === '7-13') return cvrRounded > 7 && cvrRounded <= 13;
                        if (cvrFilter === '13plus') return cvrRounded > 13;
                        return true;
                    });
                }

                // CVR trend filter: CVR L30 vs prior L31–L60 (same as Amazon — Down / Up / Same)
                if (cvrTrendFilter !== 'all') {
                    const cvrTrendTol = 0.1;
                    table.addFilter(function(data) {
                        const cvr30 = parseFloat(data['SCVR'] || 0);
                        const cvr60 = parseFloat(data['CVR_60'] || 0);
                        let trend = 'equal';
                        if (cvr30 > cvr60 + cvrTrendTol) trend = 'up';
                        else if (cvr30 < cvr60 - cvrTrendTol) trend = 'down';
                        if (cvrTrendFilter === 'down') return trend === 'down';
                        if (cvrTrendFilter === 'up') return trend === 'up';
                        if (cvrTrendFilter === 'same' || cvrTrendFilter === 'equal') return trend === 'equal';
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

                if (spriceFilter === 'blank') {
                    table.addFilter(function(data) {
                        const sprice = data.SPRICE;
                        if (sprice == null || sprice === '') return true;
                        const num = parseFloat(sprice);
                        return isNaN(num) || num <= 0;
                    });
                }

                // Badge Filters (only E Stock > 0 — Open Box page)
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

                if (dilFilter !== 'all') {
                    table.addFilter(function(data) {
                        const views = parseFloat(data.views || 0);
                        const el30 = parseFloat(data['eBay L30'] || 0);
                        if (views === 0) {
                            return dilFilter === 'red';
                        }
                        const dil = (el30 / views) * 100;
                        if (dilFilter === 'red') return dil < 25;
                        if (dilFilter === 'green') return dil >= 25 && dil < 50;
                        if (dilFilter === 'pink') return dil >= 50;
                        return true;
                    });
                }

                // KW Ads filters (only when kw_ads section is selected)
                var sectionVal = $('#section-filter').val();
                if (sectionVal === 'kw_ads') {
                    var kwUtilization = $('#kw-utilization-filter').val();
                    var kwStatus = $('#kw-status-filter').val();
                    var kwNra = $('#kw-nra-filter').val();
                    var kwNrl = $('#kw-nrl-filter').val();
                    var kwSbidm = $('#kw-sbidm-filter').val();

                    // Utilization color combination filter (7UB color + 1UB color)
                    if (kwUtilization !== 'all') {
                        table.addFilter(function(data) {
                            var hasCampaign = data.kw_campaign_id && data.kw_campaign_id !== '';
                            if (!hasCampaign) return false;

                            var budget = parseFloat(data.kw_campaignBudgetAmount) || 0;
                            if (budget <= 0) return false;

                            var l7Spend = parseFloat(data.kw_l7_spend) || 0;
                            var l1Spend = parseFloat(data.kw_l1_spend) || 0;
                            var ub7 = (l7Spend / (budget * 7)) * 100;
                            var ub1 = (l1Spend / budget) * 100;

                            // Determine colors: green=66-99, pink=>99, red=<66
                            var ub7Color = ub7 >= 66 && ub7 <= 99 ? 'green' : (ub7 > 99 ? 'pink' : 'red');
                            var ub1Color = ub1 >= 66 && ub1 <= 99 ? 'green' : (ub1 > 99 ? 'pink' : 'red');
                            var combo = ub7Color + '-' + ub1Color;

                            return combo === kwUtilization;
                        });
                    }

                    if (kwStatus !== 'all') {
                        table.addFilter(function(data) {
                            return data.kw_campaignStatus === kwStatus;
                        });
                    }
                    if (kwNra !== 'all') {
                        table.addFilter(function(data) {
                            var nr = data.NR || '';
                            if (kwNra === 'NRA') return nr === 'NRA';
                            if (kwNra === 'RA') return nr === 'RA';
                            if (kwNra === 'LATER') return nr === 'LATER';
                            return true;
                        });
                    }
                    if (kwNrl !== 'all') {
                        table.addFilter(function(data) {
                            var nrl = data.NRL || '';
                            if (kwNrl === 'NRL') return nrl === 'NRL';
                            if (kwNrl === 'REQ') return nrl === '' || nrl === 'REQ';
                            return true;
                        });
                    }
                    if (kwSbidm !== 'all') {
                        table.addFilter(function(data) {
                            var sbidm = data.kw_sbid_m || '';
                            if (kwSbidm === 'blank') return sbidm === '';
                            if (kwSbidm === 'data') return sbidm !== '';
                            return true;
                        });
                    }

                    // KW Ads range filters
                    Object.keys(kwRangeFilters).forEach(function(key) {
                        var filter = kwRangeFilters[key];
                        if (filter.min !== null || filter.max !== null) {
                            table.addFilter(function(data) {
                                var value = 0;
                                if (key === '1ub') {
                                    var inv = parseFloat(data.base_inv || 0) || parseFloat(data.INV || 0);
                                    var l30 = parseFloat(data.L30 || 0);
                                    value = inv > 0 ? (l30 / inv) * 100 : 0;
                                } else if (key === '7ub') {
                                    var inv = parseFloat(data.base_inv || 0) || parseFloat(data.INV || 0);
                                    var l7v = parseFloat(data.l7_views || 0);
                                    value = inv > 0 ? (l7v / inv) * 100 : 0;
                                } else if (key === 'lbid') {
                                    value = parseFloat(data.kw_last_sbid || 0);
                                } else if (key === 'acos') {
                                    value = parseFloat(data.kw_acos || 0);
                                } else if (key === 'views') {
                                    value = parseFloat(data.views || 0);
                                } else if (key === 'l7_views') {
                                    value = parseFloat(data.l7_views || 0);
                                }
                                if (filter.min !== null && value < filter.min) return false;
                                if (filter.max !== null && value > filter.max) return false;
                                return true;
                            });
                        }
                    });
                }

                // PMT Ads filters (only when pmt_ads section is selected)
                if (sectionVal === 'pmt_ads') {
                    // PMT dropdown filters
                    Object.keys(pmtDropdownFilters).forEach(function(column) {
                        var colorFilter = pmtDropdownFilters[column];
                        if (colorFilter !== 'all') {
                            table.addFilter(function(data) {
                                var value = 0;
                                if (column === 'pmt_ov_dil') {
                                    var inv = parseFloat(data.base_inv || 0) || parseFloat(data.INV || 0);
                                    var l30 = parseFloat(data.L30 || 0);
                                    value = inv > 0 ? (l30 / inv) * 100 : 0;
                                } else if (column === 'pmt_e_dil') {
                                    var rowInvEd = parseFloat(data['INV'] || 0);
                                    var baseInvEd = parseFloat(data['base_inv'] || 0);
                                    var invForEbayDil = rowInvEd > 0 ? rowInvEd : baseInvEd;
                                    var el30 = parseFloat(data['eBay L30'] || 0);
                                    value = invForEbayDil > 0 ? (el30 / invForEbayDil) * 100 : 0;
                                } else if (column === 'pmt_clk_l7') {
                                    value = parseInt(data.pmt_clicks_l7 || data.PmtClkL7 || 0);
                                } else if (column === 'pmt_clk_l30') {
                                    value = parseInt(data.pmt_clicks_l30 || data.PmtClkL30 || 0);
                                } else if (column === 'pmt_pft') {
                                    value = parseFloat(data['GPFT%'] || 0);
                                } else if (column === 'pmt_roi') {
                                    value = parseFloat(data['ROI%'] || 0);
                                } else if (column === 'pmt_tacos') {
                                    value = parseFloat(data.TacosL30 || 0) * 100;
                                } else if (column === 'pmt_scvr') {
                                    var views = parseFloat(data.views || 0);
                                    var el30 = parseFloat(data['eBay L30'] || 0);
                                    value = views > 0 ? (el30 / views) * 100 : 0;
                                }
                                if (column === 'pmt_ov_dil' || column === 'pmt_e_dil') {
                                    if (colorFilter === 'red') return value < 25;
                                    if (colorFilter === 'green') return value >= 25 && value < 50;
                                    if (colorFilter === 'pink') return value >= 50;
                                    return true;
                                }
                                // Color ranges (generic)
                                if (colorFilter === 'red') return value < 16.66;
                                if (colorFilter === 'yellow') return value >= 16.66 && value < 25;
                                if (colorFilter === 'green') return value >= 25 && value < 50;
                                if (colorFilter === 'pink') return value >= 50;
                                if (colorFilter === 'blue') return value < 5;
                                return true;
                            });
                        }
                    });

                    // PMT range filters
                    Object.keys(pmtRangeFilters).forEach(function(key) {
                        var filter = pmtRangeFilters[key];
                        if (filter.min !== null || filter.max !== null) {
                            table.addFilter(function(data) {
                                var value = 0;
                                if (key === 't_views') value = parseFloat(data.views || 0);
                                else if (key === 'l7_views') value = parseFloat(data.l7_views || 0);
                                else if (key === 'cbid') value = parseFloat(data.bid_percentage || 0);
                                else if (key === 'scvr') {
                                    var views = parseFloat(data.views || 0);
                                    var el30 = parseFloat(data['eBay L30'] || 0);
                                    value = views > 0 ? (el30 / views) * 100 : 0;
                                }
                                if (filter.min !== null && value < filter.min) return false;
                                if (filter.max !== null && value > filter.max) return false;
                                return true;
                            });
                        }
                    });
                }

                updateCalcValues();
                updateSummary();
                // Update select all checkbox after filter is applied (matching Amazon approach)
                setTimeout(function() {
                    updateSelectAllCheckbox();
                }, 100);
            }

            $('#inventory-filter, #el30-filter, #nrl-filter, #gpft-filter, #roi-filter, #nroi-filter, #npft-filter, #cvr-filter, #cvr-trend-filter, #pel7-trend-filter, #sprice-filter').on('change', function() {
                applyFilters();
            });

            // KW Ads filter change handlers
            $('#kw-utilization-filter, #kw-status-filter, #kw-nra-filter, #kw-nrl-filter, #kw-sbidm-filter').on('change', function() {
                applyFilters();
            });

            // KW Ads range filter debounced input
            $('#kw-range-1ub-min, #kw-range-1ub-max, #kw-range-7ub-min, #kw-range-7ub-max, #kw-range-lbid-min, #kw-range-lbid-max, #kw-range-acos-min, #kw-range-acos-max, #kw-range-views-min, #kw-range-views-max, #kw-range-l7views-min, #kw-range-l7views-max').on('keyup change', function() {
                clearTimeout(kwRangeFilterTimeout);
                kwRangeFilterTimeout = setTimeout(function() {
                    kwRangeFilters['1ub'] = { min: parseFloat($('#kw-range-1ub-min').val()) || null, max: parseFloat($('#kw-range-1ub-max').val()) || null };
                    kwRangeFilters['7ub'] = { min: parseFloat($('#kw-range-7ub-min').val()) || null, max: parseFloat($('#kw-range-7ub-max').val()) || null };
                    kwRangeFilters['lbid'] = { min: parseFloat($('#kw-range-lbid-min').val()) || null, max: parseFloat($('#kw-range-lbid-max').val()) || null };
                    kwRangeFilters['acos'] = { min: parseFloat($('#kw-range-acos-min').val()) || null, max: parseFloat($('#kw-range-acos-max').val()) || null };
                    kwRangeFilters['views'] = { min: parseFloat($('#kw-range-views-min').val()) || null, max: parseFloat($('#kw-range-views-max').val()) || null };
                    kwRangeFilters['l7_views'] = { min: parseFloat($('#kw-range-l7views-min').val()) || null, max: parseFloat($('#kw-range-l7views-max').val()) || null };
                    applyFilters();
                }, 300);
            });

            // PMT Ads manual dropdown toggle
            $(document).on('click', '.pmt-ads-filter-item .dropdown-toggle', function(e) {
                e.stopPropagation();
                var $menu = $(this).siblings('.dropdown-menu');
                $('.pmt-ads-filter-item .dropdown-menu').not($menu).removeClass('show');
                $menu.toggleClass('show');
            });
            $(document).on('click', function() {
                $('.pmt-ads-filter-item .dropdown-menu').removeClass('show');
            });

            // PMT Ads column filter click handler
            $(document).on('click', '.pmt-column-filter', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var column = $(this).data('column');
                var color = $(this).data('color');
                pmtDropdownFilters[column] = color;
                var $dropdown = $(this).closest('.pmt-ads-filter-item');
                var $btn = $dropdown.find('.dropdown-toggle');
                $btn.find('.status-circle').attr('class', 'status-circle ' + (color === 'all' ? 'default' : color));
                $dropdown.find('.dropdown-menu').removeClass('show');
                applyFilters();
            });

            // PMT Ads range filter apply
            $('#pmt-apply-range-btn').on('click', function() {
                pmtRangeFilters['t_views'] = { min: parseFloat($('#pmt-t-views-min').val()) || null, max: parseFloat($('#pmt-t-views-max').val()) || null };
                pmtRangeFilters['l7_views'] = { min: parseFloat($('#pmt-l7-views-min').val()) || null, max: parseFloat($('#pmt-l7-views-max').val()) || null };
                pmtRangeFilters['cbid'] = { min: parseFloat($('#pmt-cbid-min').val()) || null, max: parseFloat($('#pmt-cbid-max').val()) || null };
                pmtRangeFilters['scvr'] = { min: parseFloat($('#pmt-scvr-min').val()) || null, max: parseFloat($('#pmt-scvr-max').val()) || null };
                applyFilters();
            });

            // PMT Ads range filter clear
            $('#pmt-clear-range-btn').on('click', function() {
                $('#pmt-t-views-min, #pmt-t-views-max, #pmt-l7-views-min, #pmt-l7-views-max, #pmt-cbid-min, #pmt-cbid-max, #pmt-scvr-min, #pmt-scvr-max').val('');
                pmtRangeFilters = { 't_views': { min: null, max: null }, 'l7_views': { min: null, max: null }, 'cbid': { min: null, max: null }, 'scvr': { min: null, max: null } };
                applyFilters();
            });

            // Section Filter: column visibility groups
            var pricingOnlyColumns = [
                'image_path', 'E Stock', 'nr_req', 'CVR_60', 'CVR_45', 'SCVR',
                'GPFT%', 'AD%', 'PFT %', 'ROI%',
                'lmp_price', 'STANDARD_PRICE',
                'prmt_pct', 'push_prmt', 'cpn_pct', 'zero_sold', 'push_cpn', 'dsc', 'appr', 'push_prc',
                'SPRICE', 'SGPFT', 'SPFT', 'SROI',
                'AD_Spend_L30'
            ];
            var kwAdsOnlyColumns = [
                'kw_hasCampaign', 'NRL', 'l7_views', 'kw_cvr',
                'kw_campaignBudgetAmount', 'kw_sbgt', 'kw_acos', 'kw_clicks',
                'kw_spend_L30', 'kw_ad_sold', 'kw_l7_spend', 'kw_l1_spend', 'kw_l7_cpc', 'kw_l1_cpc',
                'kw_last_sbid', 'kw_sbid_calc', 'kw_sbid_m', 'kw_apr_bid', 'kw_campaignStatus'
            ];
            var pmtAdsOnlyColumns = [
                'pmt_cbid', 'pmt_es_bid', 'pmt_s_bid', 'pmt_t_views', 'pmt_l7_views',
                'pmt_scvr', 'pmt_clicks_l7', 'pmt_clicks_l30',
                'pmt_pft', 'pmt_roi', 'pmt_tpft', 'pmt_troi', 'pmt_nrl'
            ];
            var sharedColumns = [
                '_select', 'E Dil%', 'eBay Price', 'eBay L30', 'views'
            ];

            function applySectionColumnVisibility(sectionVal) {
                if (sectionVal === 'all' || sectionVal === 'pricing') {
                    kwAdsOnlyColumns.forEach(function(col) { try { table.hideColumn(col); } catch(e) {} });
                    pmtAdsOnlyColumns.forEach(function(col) { try { table.hideColumn(col); } catch(e) {} });
                    pricingOnlyColumns.forEach(function(col) { try { table.showColumn(col); } catch(e) {} });
                    sharedColumns.forEach(function(col) { try { table.showColumn(col); } catch(e) {} });
                } else if (sectionVal === 'kw_ads') {
                    pricingOnlyColumns.forEach(function(col) { try { table.hideColumn(col); } catch(e) {} });
                    pmtAdsOnlyColumns.forEach(function(col) { try { table.hideColumn(col); } catch(e) {} });
                    kwAdsOnlyColumns.forEach(function(col) { try { table.showColumn(col); } catch(e) {} });
                    sharedColumns.forEach(function(col) { try { table.showColumn(col); } catch(e) {} });
                } else if (sectionVal === 'pmt_ads') {
                    pricingOnlyColumns.forEach(function(col) { try { table.hideColumn(col); } catch(e) {} });
                    kwAdsOnlyColumns.forEach(function(col) { try { table.hideColumn(col); } catch(e) {} });
                    pmtAdsOnlyColumns.forEach(function(col) { try { table.showColumn(col); } catch(e) {} });
                    sharedColumns.forEach(function(col) { try { table.showColumn(col); } catch(e) {} });
                }
                table.redraw(true);
            }

            $('#section-filter').on('change', function() {
                var sectionVal = $(this).val();
                applySectionColumnVisibility(sectionVal);

                if (sectionVal === 'all' || sectionVal === 'pricing') {
                    $('#kw-ads-stats').hide();
                    $('#kw-ads-range-section').hide();
                    $('.kw-ads-filter-item').hide();
                    $('#pmt-ads-filter-section').hide();
                    $('.pmt-ads-filter-item').hide();
                    $('#dil-filter-wrapper').show();
                    $('.pricing-filter-item').css('display', '');
                    $('#summary-stats').removeClass('e2op-off');
                    applyFilters();
                } else if (sectionVal === 'kw_ads') {
                    $('#kw-ads-stats').show();
                    $('#kw-ads-range-section').show();
                    $('.kw-ads-filter-item').css('display', 'inline-block');
                    $('#pmt-ads-filter-section').hide();
                    $('.pmt-ads-filter-item').hide();
                    $('#dil-filter-wrapper').show();
                    $('.pricing-filter-item').hide();
                    $('#summary-stats').addClass('e2op-off');
                    applyFilters();
                    updateKwAdsStats();
                } else if (sectionVal === 'pmt_ads') {
                    $('#kw-ads-stats').hide();
                    $('#kw-ads-range-section').hide();
                    $('.kw-ads-filter-item').hide();
                    $('.pricing-filter-item').hide();
                    $('#summary-stats').addClass('e2op-off');
                    $('#dil-filter-wrapper').hide();
                    $('.pmt-ads-filter-item').css('display', 'inline-block');
                    $('#pmt-ads-filter-section').show();
                    applyFilters();
                }
            });

            // Update KW Ads Statistics
            function updateKwAdsStats() {
                if (typeof table === 'undefined' || !table) return;
                
                var allData = table.getData('all');
                var totalSkuCount = 0;
                var ebaySkuCount = 0;
                var campaignCount = 0;
                var nrlMissingCount = 0;
                var zeroInvCount = 0;
                var nraCount = 0;
                var nrlCount = 0;
                var raCount = 0;
                var ub7Count = 0;
                var ub7Ub1Count = 0;
                var pausedCount = 0;
                var totalClicks = 0;
                var totalSpend = 0;
                var totalAdSold = 0;
                var totalAcos = 0;
                var acosItems = 0;
                var totalCvr = 0;
                var cvrItems = 0;

                // Color combination counts for utilization filter
                var comboCounts = {
                    'green-green': 0, 'green-pink': 0, 'green-red': 0,
                    'pink-green': 0, 'pink-pink': 0, 'pink-red': 0,
                    'red-green': 0, 'red-pink': 0, 'red-red': 0
                };
                var processedSkusForCombo = new Set();

                var processedSkusTotal = new Set();
                var processedSkusEbay = new Set();
                var processedSkusForNra = new Set();
                var processedSkusForNrl = new Set();
                var processedSkusForCampaign = new Set();
                var processedSkusForNrlMissing = new Set();
                var processedSkusForZeroInv = new Set();

                // Get current inventory / E L30 filter values (match applyFilters)
                var invFilterVal = $('#inventory-filter').val() || 'more';
                var el30FilterVal = $('#el30-filter').val() || 'all';

                allData.forEach(function(row) {
                    if (row.is_parent_summary) return;
                    var sku = row['(Child) sku'] || '';
                    if (!sku) return;

                    var estock = parseFloat(row['E Stock'] || 0) || 0;
                    var ebayL30ForFilter = parseFloat(row['eBay L30'] || 0) || 0;
                    var ebayPrice = parseFloat(row['eBay Price'] || 0);
                    var ebayItemId = row.eBay_item_id || '';
                    var hasCampaign = row.kw_campaign_id && row.kw_campaign_id !== '';
                    var nrlValue = row.NRL ? row.NRL.trim() : '';

                    // === Counts from ALL data (before inventory filter) ===
                    
                    // Total SKU count (unique)
                    if (!processedSkusTotal.has(sku)) {
                        processedSkusTotal.add(sku);
                        totalSkuCount++;
                    }

                    // eBay SKU (has eBay listing)
                    if (!processedSkusEbay.has(sku)) {
                        processedSkusEbay.add(sku);
                        if (ebayItemId || ebayPrice > 0) {
                            ebaySkuCount++;
                        }
                    }

                    // Zero E Stock (unique per SKU)
                    if (estock <= 0 && !processedSkusForZeroInv.has(sku)) {
                        processedSkusForZeroInv.add(sku);
                        zeroInvCount++;
                    }

                    // === Apply E Stock filter for remaining counts ===
                    if (invFilterVal === 'zero') {
                        if (estock > 0) return;
                    } else if (invFilterVal === 'more') {
                        if (estock <= 0) return;
                    }

                    if (el30FilterVal === 'zero') {
                        if (ebayL30ForFilter !== 0) return;
                    } else if (el30FilterVal === 'more') {
                        if (ebayL30ForFilter <= 0) return;
                    }

                    // NRL count (unique per SKU)
                    if (!processedSkusForNrl.has(sku)) {
                        processedSkusForNrl.add(sku);
                        if (nrlValue === 'NRL') {
                            nrlCount++;
                        }
                    }

                    // Campaign counts (unique per SKU)
                    if (hasCampaign) {
                        if (!processedSkusForCampaign.has(sku)) {
                            processedSkusForCampaign.add(sku);
                            campaignCount++;

                            // UB calculations
                            var budget = parseFloat(row.kw_campaignBudgetAmount) || 0;
                            var l7Spend = parseFloat(row.kw_l7_spend) || 0;
                            var l1Spend = parseFloat(row.kw_l1_spend) || 0;
                            var ub7 = budget > 0 ? (l7Spend / (budget * 7)) * 100 : 0;
                            var ub1 = budget > 0 ? (l1Spend / budget) * 100 : 0;

                            if (ub7 >= 66 && ub7 <= 99) ub7Count++;
                            if (ub7 >= 66 && ub7 <= 99 && ub1 >= 66 && ub1 <= 99) ub7Ub1Count++;

                            // Color combination count (unique per SKU)
                            if (!processedSkusForCombo.has(sku) && budget > 0) {
                                processedSkusForCombo.add(sku);
                                var ub7Color = ub7 >= 66 && ub7 <= 99 ? 'green' : (ub7 > 99 ? 'pink' : 'red');
                                var ub1Color = ub1 >= 66 && ub1 <= 99 ? 'green' : (ub1 > 99 ? 'pink' : 'red');
                                var combo = ub7Color + '-' + ub1Color;
                                if (comboCounts.hasOwnProperty(combo)) {
                                    comboCounts[combo]++;
                                }
                            }

                            // Paused campaigns
                            var status = row.kw_campaignStatus || '';
                            if (status === 'PAUSED') pausedCount++;

                            // L30 totals
                            totalClicks += parseInt(row.kw_clicks || 0);
                            totalSpend += parseFloat(row.kw_spend_L30 || 0);
                            totalAdSold += parseInt(row.kw_ad_sold || 0);

                            // ACOS average (only for items with spend)
                            var kwSpend = parseFloat(row.kw_spend_L30 || 0);
                            if (kwSpend > 0) {
                                var acos = parseFloat(row.kw_acos || 0);
                                totalAcos += acos;
                                acosItems++;
                            }

                            // CVR average (only for items with clicks)
                            var clicks = parseInt(row.kw_clicks || 0);
                            if (clicks > 0) {
                                var cvr = parseFloat(row.kw_cvr || 0);
                                totalCvr += cvr;
                                cvrItems++;
                            }
                        }
                    } else if (nrlValue === 'NRL') {
                        if (!processedSkusForNrlMissing.has(sku)) {
                            processedSkusForNrlMissing.add(sku);
                            nrlMissingCount++;
                        }
                    }
                });

                // Update DOM
                $('#kw-total-sku-count').text(totalSkuCount.toLocaleString());
                $('#kw-ebay-sku-count').text(ebaySkuCount.toLocaleString());
                $('#kw-campaign-count').text(campaignCount.toLocaleString());
                $('#kw-nrl-missing-count').text(nrlMissingCount.toLocaleString());
                $('#kw-zero-inv-count').text(zeroInvCount.toLocaleString());
                $('#kw-nra-count').text(nraCount.toLocaleString());
                $('#kw-nrl-count').text(nrlCount.toLocaleString());
                $('#kw-ra-count').text(raCount.toLocaleString());
                $('#kw-paused-count').text(pausedCount.toLocaleString());
                $('#kw-l30-clicks').text(totalClicks.toLocaleString());
                $('#kw-l30-spend').text(Math.round(totalSpend).toLocaleString());
                $('#kw-l30-ad-sold').text(totalAdSold.toLocaleString());
                $('#kw-avg-acos').text(acosItems > 0 ? Math.round(totalAcos / acosItems) + '%' : '0%');
                $('#kw-avg-cvr').text(cvrItems > 0 ? Math.round(totalCvr / cvrItems) + '%' : '0%');

                // Update utilization filter dropdown with counts
                var comboLabels = {
                    'green-green': 'Green + Green',
                    'green-pink': 'Green + Pink',
                    'green-red': 'Green + Red',
                    'pink-green': 'Pink + Green',
                    'pink-pink': 'Pink + Pink',
                    'pink-red': 'Pink + Red',
                    'red-green': 'Red + Green',
                    'red-pink': 'Red + Pink',
                    'red-red': 'Red + Red'
                };
                $('#kw-utilization-filter option').each(function() {
                    var val = $(this).val();
                    if (val !== 'all' && comboLabels[val] !== undefined) {
                        $(this).text(comboLabels[val] + ' (' + comboCounts[val] + ')');
                    }
                });
            }

            // DIL Filter Dropdown Button Handlers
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
                
                // PFT% and ROI% calculations removed - display elements removed
                // const avgPft = totalSales > 0 ? (totalProfit / totalSales) * 100 : 0;
                // const avgRoi = sumLp > 0 ? (totalProfit / sumLp) * 100 : 0;
            }

            // Update summary badges - use filtered data for accurate counts
            function updateSummary() {
                // Use active (filtered) data for all counts to match what's actually visible
                const data = table.getData('active');
                
                let totalPmtSpendL30 = 0;
                let totalPftAmt = 0;
                let totalSalesAmt = 0;
                let totalLpAmt = 0;
                let totalFbaInv = 0;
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
                        totalFbaInv += estock;
                        totalFbaL30 += ebayL30;
                        totalPmtSpendL30 += parseFloat(row['pmt_spend_L30'] || 0);
                        
                        // Count sold
                        if (ebayL30 === 0) zeroSoldCount++;
                        else moreSoldCount++;
                    }
                });

                // Calculate weighted average price
                let totalWeightedPrice = 0;
                let totalL30 = 0;
                data.forEach(row => {
                    if ((parseFloat(row['E Stock'] || 0) || 0) > 0) {
                        const price = parseFloat(row['eBay Price'] || 0);
                        const l30 = parseFloat(row['eBay L30'] || 0);
                        totalWeightedPrice += price * l30;
                        totalL30 += l30;
                    }
                });
                const avgPrice = totalL30 > 0 ? totalWeightedPrice / totalL30 : 0;

                // Calculate views and CVR
                let totalViews = 0;
                data.forEach(row => {
                    if ((parseFloat(row['E Stock'] || 0) || 0) > 0) {
                        totalViews += parseFloat(row.views || 0);
                    }
                });
                const avgCVR = totalViews > 0 ? (totalL30 / totalViews * 100) : 0;
                
                // Ads% summary badge = same basis as AD% column (channel-level on Open Box); NPFT uses GPFT − this
                let adsPctForTacos = null;
                for (let i = 0; i < data.length; i++) {
                    const row = data[i];
                    const kwSpend = parseFloat(row.kw_spend_L30 || 0);
                    let ad = parseFloat(row['AD%']);
                    if (row['AD%'] === null || row['AD%'] === undefined || row['AD%'] === '') {
                        continue;
                    }
                    if (isNaN(ad)) {
                        continue;
                    }
                    if (kwSpend > 0 && ad === 0) {
                        ad = 100;
                    }
                    adsPctForTacos = ad;
                    break;
                }
                const tacosPercent = adsPctForTacos !== null
                    ? adsPctForTacos
                    : (totalSalesAmt > 0 ? ((totalPmtSpendL30 / totalSalesAmt) * 100) : 0);
                const groiPercent = totalLpAmt > 0 ? ((totalPftAmt / totalLpAmt) * 100) : 0;
                const avgGpft = totalSalesAmt > 0 ? ((totalPftAmt / totalSalesAmt) * 100) : 0;
                const npftPercent = avgGpft - tacosPercent;
                const nroiPercent = groiPercent - tacosPercent;
                
                // Update all badges
                $('#zero-sold-count').text(zeroSoldCount.toLocaleString());
                $('#more-sold-count').text(moreSoldCount.toLocaleString());
                
                $('#total-pft-amt-badge').text('Total PFT: $' + Math.round(totalPftAmt).toLocaleString());
                $('#total-sales-amt-badge').text('Sales: $' + Math.round(totalSalesAmt).toLocaleString());
                
                $('#avg-gpft-badge').text('GPFT: ' + Math.round(avgGpft) + '%');
                $('#avg-pft-badge').text('NPFT: ' + Math.round(npftPercent) + '%');
                $('#groi-percent-badge').text('GROI: ' + Math.round(groiPercent) + '%');
                $('#nroi-percent-badge').text('NROI: ' + Math.round(nroiPercent) + '%');
                $('#tacos-percent-badge').text('TACOS: ' + tacosPercent.toFixed(1) + '%');
                
                $('#avg-price-badge').text('Price: $' + avgPrice.toFixed(2));
                $('#avg-cvr-badge').text('CVR: ' + Math.round(avgCVR) + '%');
                $('#total-views-badge').text('Views: ' + totalViews.toLocaleString());
                $('#total-inv-badge').text('E Stock: ' + Math.round(totalFbaInv).toLocaleString());
            
                if (window.AnalyticsDilBadge) {
                    var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                        : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                        : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                        : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                    AnalyticsDilBadge.paintFromRows(__dilRows);
                }
            }

            function fetchEbay2opColumnVisibility() {
                return fetch('/get-ebay2op-column-visibility', {
                    method: 'GET',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                }).then(response => response.json());
            }

            /** Apply saved visibility; only overrides defaults when the field exists in savedVisibility. */
            function applyColumnVisibilityPayload(savedVisibility) {
                const vis = savedVisibility && typeof savedVisibility === 'object' ? savedVisibility : {};
                table.getColumns().forEach(col => {
                    const def = col.getDefinition();
                    if (!def.field || !Object.prototype.hasOwnProperty.call(vis, def.field)) {
                        return;
                    }
                    if (vis[def.field] === false) {
                        col.hide();
                    } else {
                        col.show();
                    }
                });
            }

            // Build Column Visibility Dropdown (optional savedVisibility from same fetch as apply)
            function buildColumnDropdown(savedVisibility) {
                if (window.AnalyticsColVis) {
                    window.AnalyticsColVis.install({
                        getTable: function() { return table; },
                        menuId: 'column-dropdown-menu',
                        storageKey: 'ebay2op_col_cats_v1',
                        skipFields: ['_select'],
                        onSave: function() {
                            if (typeof saveColumnVisibilityToServer === 'function') saveColumnVisibilityToServer();
                        }
                    });
                    window.AnalyticsColVis.rebuild(savedVisibility || null);
                    return;
                }
                const menu = document.getElementById("column-dropdown-menu");
                menu.innerHTML = '';

                const renderMenu = (sv) => {
                    const saved = sv && typeof sv === 'object' ? sv : {};
                    table.getColumns().forEach(col => {
                        const def = col.getDefinition();
                        if (!def.field) return;

                        const li = document.createElement("li");
                        const label = document.createElement("label");
                        label.style.display = "block";
                        label.style.padding = "5px 10px";
                        label.style.cursor = "pointer";

                        const checkbox = document.createElement("input");
                        checkbox.type = "checkbox";
                        checkbox.value = def.field;
                        // Match Tabulator: hidden-by-default columns stay unchecked until user saves show:true
                        const defVisible = def.visible !== false;
                        checkbox.checked = Object.prototype.hasOwnProperty.call(saved, def.field)
                            ? saved[def.field] !== false
                            : defVisible;
                        checkbox.style.marginRight = "8px";

                        label.appendChild(checkbox);
                        label.appendChild(document.createTextNode(def.title));
                        li.appendChild(label);
                        menu.appendChild(li);
                    });
                };

                if (savedVisibility !== undefined) {
                    renderMenu(savedVisibility);
                    return Promise.resolve();
                }
                return fetchEbay2opColumnVisibility().then(renderMenu);
            }

            function saveColumnVisibilityToServer() {
                const visibility = {};
                table.getColumns().forEach(col => {
                    const def = col.getDefinition();
                    if (def.field) {
                        visibility[def.field] = col.isVisible();
                    }
                });

                fetch('/set-ebay2op-column-visibility', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        visibility: visibility
                    })
                });
            }

            // Wait for table to be built
            table.on('tableBuilt', function() {
                fetchEbay2opColumnVisibility()
                    .then(function(savedVisibility) {
                        applyColumnVisibilityPayload(savedVisibility);
                        return savedVisibility;
                    })
                    .then(function(savedVisibility) {
                        buildColumnDropdown(savedVisibility);
                        applyFilters();
                    });
                
            });

            table.on('dataLoaded', function() {
                updateCalcValues();
                updateSummary();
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

            // Toggle column from dropdown
            document.getElementById("column-dropdown-menu").addEventListener("change", function(e) {
                if (e.target.type === 'checkbox') {
                    const field = e.target.value;
                    let col = null;
                    try {
                        col = table.getColumn(field);
                    } catch (err) {
                        col = null;
                    }
                    if (!col) return;
                    if (e.target.checked) {
                        col.show();
                    } else {
                        col.hide();
                    }
                    saveColumnVisibilityToServer();
                }
            });

            // Show All Columns button
            document.getElementById("show-all-columns-btn").addEventListener("click", function() {
                table.getColumns().forEach(col => {
                    col.show();
                });
                buildColumnDropdown().then(function() {
                    saveColumnVisibilityToServer();
                });
            });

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

                // View SKU chart
                if (e.target.closest('.view-sku-chart')) {
                    e.preventDefault();
                    e.stopPropagation();
                    const sku = e.target.closest('.view-sku-chart').getAttribute('data-sku');
                    currentSku = sku;
                    $('#modalSkuName').text(sku);
                    $('#sku-chart-days-filter').val('30');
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
                'base_sku': 'Base SKU (PM)',
                'base_inv': 'Base INV',
                '(Child) sku': 'Open Box SKU',
                'INV': 'INV',
                'L30': 'L30',
                'E Dil%': 'Dil%',
                'eBay L30': 'eBay L30',
                'eBay L7': 'EL7 Sold',
                'p_el7': 'PEL30',
                'eBay L60': 'eBay L60',
                'eBay Price': 'eBay Price',
                'lmp_price': 'LMP',
                'AD_Spend_L30': 'AD Spend L30',
                'AD_Sales_L30': 'AD Sales L30',
                'AD_Units_L30': 'AD Units L30',
                'AD%': 'AD%',
                'TacosL30': 'TACOS L30',
                'T_Sale_l30': 'Total Sales L30',
                'Total_pft': 'Total Profit',
                'PFT %': 'PFT %',
                'ROI%': 'ROI%',
                'GPFT%': 'GPFT%',
                'views': 'Views',
                'nr_req': 'NR/REQ',
                'SPRICE': 'SPRICE',
                'SPFT': 'SPFT',
                'SROI': 'SROI',
                'SGPFT': 'SGPFT',
                'Listed': 'Listed',
                'Live': 'Live',
                'SCVR': 'SCVR',
                'kw_spend_L30': 'KW Spend L30',
                'ebay2_ship': 'eBay2 Ship',
                'LP_productmaster': 'LP'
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
                const exportUrl = `/export-ebay2-pricing-data?open_box_only=1&columns=${columnsParam}`;
                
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
                            table.setData('/ebay-data-json');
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
            lowestPrice: null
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

        function loadEbayCompetitorsModal(sku) {
            $('#lmpSku').text(sku);
            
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
                data: { sku: sku },
                success: function(response) {
                    if (response.success && response.competitors && response.competitors.length > 0) {
                        currentLmpData.sku = sku;
                        currentLmpData.competitors = response.competitors;
                        currentLmpData.lowestPrice = response.lowest_price;
                        
                        renderEbayCompetitorsList(response.competitors, response.lowest_price);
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
                        <td style="max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                            ${item.title || 'N/A'}
                        </td>
                        <td class="text-center align-middle">${LmpIgnore.checkbox(item, 'ebay', skuEsc)}</td>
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
        LmpIgnore.bind({
            marketplace: 'ebay',
            sku: function() { return currentLmpData.sku || ''; },
            onToggled: function(id, ignored) {
                (currentLmpData.competitors || []).forEach(function(c) {
                    if (String(c.id) === String(id)) c.ignored = ignored;
                });
                currentLmpData.lowestPrice = LmpIgnore.l1(currentLmpData.competitors);
                renderEbayCompetitorsList(currentLmpData.competitors, currentLmpData.lowestPrice);
            }
        });

        // View Competitors Modal Event Listener
        $(document).on('click', '.view-lmp-competitors', function(e) {
            e.preventDefault();
            const sku = $(this).data('sku');
            loadEbayCompetitorsModal(sku);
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
                        loadEbayCompetitorsModal(sku);
                        
                        // Reload main table data
                        table.replaceData();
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
                        loadEbayCompetitorsModal(sku);
                        
                        // Reload main table data
                        table.replaceData();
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

        // ACOS Info Icon Click Handler – show KW/PMT campaign modal
        $(document).on('click', '.acos-info-icon', function(e) {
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
                url: '/ebay2-campaign-data-by-sku',
                type: 'GET',
                data: { sku: sku },
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function(response) {
                    function getAcosColorClass(acos) {
                        if (acos === 0) return '';
                        if (acos < 7) return 'pink-bg';
                        if (acos >= 7 && acos <= 14) return 'green-bg';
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
                    function fmtBid(val) {
                        if (val == null || val === '' || val === '0') return '-';
                        const n = parseFloat(val);
                        return (n > 0) ? n.toFixed(2) : '-';
                    }
                    function getUbColorClass(ub) {
                        if (ub == null || ub === '' || (typeof ub === 'number' && isNaN(ub))) return '';
                        const n = parseFloat(ub);
                        if (n >= 66 && n <= 99) return 'green-bg';
                        if (n > 99) return 'pink-bg';
                        return 'red-bg';
                    }

                    let html = '';

                    if (response.kw_campaigns && response.kw_campaigns.length > 0) {
                        response.kw_campaigns.forEach(function(c) {
                            const acos = parseFloat(c.acos || 0);
                            html += '<h5 class="mb-3">KW Campaign - ' + (c.campaign_name || 'N/A') + '</h5>';
                            html += '<div class="table-responsive mb-4"><table class="table table-bordered table-sm">';
                            html += '<thead><tr><th>BGT</th><th>SBGT</th><th>ACOS</th><th>Clicks</th><th>Ad Spend</th><th>Ad Sales</th><th>Ad Sold</th>';
                            html += '<th>AD CVR</th><th>7UB%</th><th>1UB%</th><th>L7CPC</th><th>L1CPC</th><th>L BID</th><th>SBID</th></tr></thead><tbody><tr>';
                            html += '<td>' + fmt(c.bgt, 0) + '</td><td>' + fmt(c.sbgt, 0) + '</td>';
                            html += '<td class="' + getAcosColorClass(acos) + '">' + fmtPct(acos) + '</td>';
                            html += '<td>' + fmt(c.clicks) + '</td><td>' + fmt(c.ad_spend, 2) + '</td><td>' + fmt(c.ad_sales, 2) + '</td><td>' + fmt(c.ad_sold) + '</td>';
                            html += '<td>' + fmtPct(c.ad_cvr) + '</td>';
                            html += '<td class="' + getUbColorClass(c['7ub']) + '">' + (c['7ub'] != null ? fmtPct(c['7ub']) : '-') + '</td>';
                            html += '<td class="' + getUbColorClass(c['1ub']) + '">' + (c['1ub'] != null ? fmtPct(c['1ub']) : '-') + '</td>';
                            html += '<td>' + (c.l7cpc != null && !isNaN(c.l7cpc) ? fmt(c.l7cpc, 2) : '-') + '</td><td>' + (c.l1cpc != null && !isNaN(c.l1cpc) ? fmt(c.l1cpc, 2) : '-') + '</td>';
                            html += '<td>' + fmtBid(c.l_bid) + '</td><td>' + (c.sbid != null && c.sbid > 0 ? fmt(c.sbid, 2) : '-') + '</td>';
                            html += '</tr></tbody></table></div>';
                        });
                    } else {
                        html += '<h5 class="mb-3">KW Campaigns</h5><p class="text-muted">No KW campaigns found</p>';
                    }

                    function calcSbid(l7Views, esBid) {
                        const l7 = Number(l7Views || 0) || 0;
                        const es = parseFloat(esBid) || 0;
                        let v;
                        if (l7 >= 0 && l7 < 50) v = es;
                        else if (l7 >= 50 && l7 < 100) v = 9;
                        else if (l7 >= 100 && l7 < 150) v = 8;
                        else if (l7 >= 150 && l7 < 200) v = 7;
                        else if (l7 >= 200 && l7 < 250) v = 6;
                        else if (l7 >= 250 && l7 < 300) v = 5;
                        else if (l7 >= 300 && l7 < 350) v = 4;
                        else if (l7 >= 350 && l7 < 400) v = 3;
                        else if (l7 >= 400) v = 2;
                        else v = es;
                        return Math.min(v, 15);
                    }
                    // SCVR coloring – same rule as ebay/pmp/ads getCvrColor
                    function getScvrColor(scvr) {
                        if (scvr == null || scvr === '' || (typeof scvr === 'number' && isNaN(scvr))) return '#6c757d';
                        const percent = parseFloat(scvr);
                        if (percent <= 4) return 'red';
                        if (percent > 4 && percent <= 7) return 'yellow';
                        if (percent > 7 && percent <= 10) return 'green';
                        return '#E83E8C';
                    }
                    if (response.pt_campaigns && response.pt_campaigns.length > 0) {
                        response.pt_campaigns.forEach(function(c) {
                            // Use backend calculated s_bid if available, otherwise calculate in frontend
                            const sBid = (c.s_bid !== null && c.s_bid !== undefined) ? c.s_bid : calcSbid(c.l7_views, c.es_bid);
                            const scvrVal = c.scvr != null ? parseFloat(c.scvr) : null;
                            const scvrHtml = scvrVal != null && !isNaN(scvrVal)
                                ? '<span style="color:' + getScvrColor(scvrVal) + '; font-weight: 600;">' + fmt(scvrVal, 1) + '%</span>'
                                : '-';
                            html += '<h5 class="mb-3">PMT Campaign - ' + (c.campaign_name || 'N/A') + '</h5>';
                            html += '<div class="table-responsive mb-4"><table class="table table-bordered table-sm">';
                            html += '<thead><tr><th>CBID</th><th>ES BID</th><th>S BID</th><th>T VIEWS</th><th>L7 VIEWS</th><th>SCVR</th></tr></thead><tbody><tr>';
                            html += '<td>' + fmt(c.cbid, 2) + '</td><td>' + fmt(c.es_bid, 2) + '</td><td>' + fmt(sBid, 2) + '</td>';
                            html += '<td>' + fmt(c.t_views, 0) + '</td><td>' + fmt(c.l7_views, 0) + '</td><td>' + scvrHtml + '</td>';
                            html += '</tr></tbody></table></div>';
                        });
                    } else {
                        html += '<h5 class="mb-3">PMT Campaigns</h5><p class="text-muted">No PMT campaigns found</p>';
                    }

                    if (!(response.kw_campaigns && response.kw_campaigns.length > 0) && !(response.pt_campaigns && response.pt_campaigns.length > 0)) {
                        html = '<p class="text-muted">No campaigns found for this SKU</p>';
                    }
                    $('#campaignModalBody').html(html);
                },
                error: function(xhr) {
                    const err = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Failed to load campaign data';
                    $('#campaignModalBody').html('<div class="alert alert-danger">' + err + '</div>');
                }
            });
        });
    </script>
@endsection
