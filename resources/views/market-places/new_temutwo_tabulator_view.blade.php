@extends('layouts.vertical', ['title' => 'Temu 2 Analytics', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        /* Vertical column headers — scoped to this grid only so LMP / other modals stay horizontal */
        #new-temu2-table.tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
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

        #new-temu2-table.tabulator .tabulator-header .tabulator-col {
            height: 80px !important;
        }

        #new-temu2-table.tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0px !important;
        }
        #new-temu2-table.tabulator .tabulator-cell[tabulator-field="(Child) sku"] {
            white-space: normal !important;
            overflow: visible !important;
            text-overflow: clip !important;
            text-align: left;
            line-height: 1.25;
        }

        .tabulator-paginator label {
            margin-right: 5px;
        }

        .lmp-eye-btn {
            line-height: 1;
            vertical-align: middle;
        }
        #lmpModal #lmpListTable,
        #lmpModal #lmpListTable th,
        #lmpModal #lmpListTable td,
        #lmpModal #lmpListTable .badge,
        #lmpModal #lmpListTable .form-control,
        #lmpModal h6 {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            height: auto !important;
            min-height: 0 !important;
        }
        #lmpModal #lmpListTable {
            width: 100%;
            table-layout: auto;
        }
        #lmpModal #lmpListTable th,
        #lmpModal #lmpListTable td {
            display: table-cell !important;
            vertical-align: middle;
            white-space: nowrap;
        }
        #lmpModal #lmpListTable thead th {
            font-size: 13px;
            font-weight: 600;
        }
        #lmpModal #lmpListTable .lmp-price,
        #lmpModal #lmpListTable .lmp-delivery {
            width: 5.5rem;
            max-width: 100%;
            display: inline-block;
        }
        #lmpModal #lmpListTable .lmp-link {
            flex: 1 1 auto;
            min-width: 8rem;
            max-width: none;
        }
        #lmpModal #lmpListTable .lmp-cell-flex {
            display: flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }
        #lmpModal input[type=number] {
            -moz-appearance: textfield;
        }
        #lmpModal input[type=number]::-webkit-inner-spin-button,
        #lmpModal input[type=number]::-webkit-outer-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        #lmpModal tr.lmp-lowest-row,
        #lmpModal tr.lmp-lowest-row > td {
            background-color: #d1ecf1 !important;
        }
        #lmpModal tr.lmp-ignored-row,
        #lmpModal tr.lmp-ignored-row > td {
            opacity: 0.7;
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

        .toast-container {
            position: fixed;
            top: 16px;
            right: 16px;
            z-index: 1080;
        }

        #newtemutwo-cvr-vs-cpn-btn {
            background: #20c997;
            border-color: #20c997;
            color: #fff;
        }
        #newtemutwo-cvr-vs-cpn-btn:hover,
        #newtemutwo-cvr-vs-cpn-btn:focus {
            background: #1aa179;
            border-color: #1aa179;
            color: #fff;
        }
        #newtemutwo-cvr-cpn-table .newtemutwo-cvr-cpn-input {
            max-width: 90px;
            margin-left: auto;
            text-align: right;
            font-weight: 600;
            background: #198754;
            border-color: #198754;
            color: #fff;
        }
        #column-dropdown-menu.show {
            min-width: min(92vw, 900px);
            max-width: min(96vw, 960px);
            max-height: 70vh;
            overflow-y: auto;
            padding: 0.4rem 0.5rem 0.55rem;
        }
        #column-dropdown-menu > li.col-vis-full { list-style: none; }
        #column-dropdown-menu .col-vis-groups {
            display: grid;
            grid-template-columns: repeat(5, minmax(130px, 1fr));
            gap: 8px;
            list-style: none;
            margin: 0;
            padding: 0;
        }
        #column-dropdown-menu .col-vis-group {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 6px;
            padding: 6px;
            min-height: 120px;
            display: flex;
            flex-direction: column;
        }
        #column-dropdown-menu .col-vis-group-title {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #495057;
            margin: 0 0 6px;
            padding: 2px 4px;
            border-bottom: 1px solid #dee2e6;
            user-select: none;
            cursor: pointer;
        }
        #column-dropdown-menu .col-vis-group-title input[type="checkbox"] {
            margin: 0;
            flex-shrink: 0;
            cursor: pointer;
        }
        #column-dropdown-menu .col-vis-group-list {
            flex: 1;
            min-height: 60px;
            max-height: 280px;
            overflow-y: auto;
            margin: 0;
            padding: 0;
            list-style: none;
        }
        #column-dropdown-menu .col-vis-item { list-style: none; margin: 0; padding: 0; border-radius: 4px; }
        #column-dropdown-menu .col-vis-item > label {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 3px 5px;
            cursor: pointer;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin: 0;
            font-size: 0.8rem;
            user-select: none;
        }
        #column-dropdown-menu .col-vis-item > label input[type="checkbox"] {
            margin: 0;
            flex-shrink: 0;
            width: 14px;
            height: 14px;
        }
        #column-dropdown-menu .col-vis-item > label:hover { background: #e9ecef; }
        @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'css', 'channelPromoChannel' => 'newtemutwo'])
        @include('partials.ebay-sprc-dil', [
            'ebaySprcDilPart' => 'css',
            'ebaySprcDilChannel' => 'newtemutwo',
            'ebaySprcDilClampToNearest' => true,
        ])
        .nto-server-push-note {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex: 0 0 auto;
            white-space: nowrap;
            padding: 4px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 999px;
            background: #f1f5f9;
            font-size: 12px;
            font-weight: 700;
            color: #475569;
            line-height: 1.2;
            margin: 0;
        }
        .nto-reload-push-cluster {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex: 1 1 auto;
            min-width: 0;
            max-width: 100%;
        }
        .nto-reload-push-progress {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex: 1 1 180px;
            min-width: 160px;
            max-width: 320px;
            padding: 4px 10px;
            border: 1px solid #bfdbfe;
            border-radius: 999px;
            background: #eff6ff;
            font-size: 11px;
            font-weight: 700;
            color: #1d4ed8;
            line-height: 1.2;
        }
        .nto-reload-push-progress.is-busy { border-color: #93c5fd; }
        .nto-reload-push-progress.is-done {
            border-color: #86efac;
            background: #f0fdf4;
            color: #15803d;
        }
        .nto-reload-push-progress.is-fail {
            border-color: #fcd34d;
            background: #fffbeb;
            color: #b45309;
        }
        .nto-reload-push-progress-track {
            flex: 1 1 72px;
            height: 8px;
            min-width: 64px;
            border-radius: 999px;
            background: #bfdbfe;
            overflow: hidden;
        }
        .nto-reload-push-progress-track > span {
            display: block;
            height: 100%;
            width: 0;
            background: #93c5fd;
            border-radius: 999px;
            transition: width .25s ease;
        }
        .nto-reload-push-progress.is-done .nto-reload-push-progress-track > span { background: #22c55e; }
        .nto-reload-push-progress.is-fail .nto-reload-push-progress-track > span {
            background: linear-gradient(90deg, #22c55e 70%, #f59e0b 100%);
        }
        .nto-reload-push-progress-pct {
            flex: 0 0 auto;
            min-width: 2.4em;
            text-align: right;
        }
        .nto-reload-push-progress-msg {
            flex: 0 1 auto;
            min-width: 0;
            max-width: 9.5rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-weight: 600;
            color: #64748b;
        }
        .nto-reload-push-progress.is-done .nto-reload-push-progress-msg { color: #15803d; }
        .nto-reload-push-progress-cancel {
            display: none;
            flex: 0 0 auto;
            padding: 0 6px;
            border: 1px solid #fca5a5;
            border-radius: 999px;
            background: #fff;
            color: #dc2626;
            font-size: 10px;
            font-weight: 800;
            line-height: 16px;
            cursor: pointer;
        }
        .nto-reload-push-progress.is-busy .nto-reload-push-progress-cancel { display: inline-block; }
        .nto-push-single-btn {
            border: none;
            background: none;
            color: #0d6efd;
            cursor: pointer;
            padding: 0 2px;
            line-height: 1;
            font-size: 11px;
        }
        .nto-push-single-btn:hover,
        .nto-push-single-btn:focus {
            color: #0a58ca;
        }
        .nto-push-single-btn:disabled,
        .nto-push-single-btn.is-busy {
            color: #6c757d;
            cursor: wait;
        }
        .nto-push-ok {
            color: #28a745;
            font-size: 13px;
            line-height: 1;
        }
        .nto-push-fail {
            color: #dc3545;
            font-size: 12px;
            line-height: 1;
        }
        #new-temu2-table.tabulator .tabulator-header .tabulator-col[tabulator-field="_select"] .tabulator-col-title,
        #new-temu2-table.tabulator .tabulator-header .tabulator-col[tabulator-field="_push"] .tabulator-col-title {
            writing-mode: horizontal-tb;
            text-orientation: mixed;
            transform: none;
            height: auto;
        }
    </style>
    @push('page-title-after')
        <div class="nto-reload-push-cluster" id="nto-reload-push-cluster">
            <div id="nto-reload-push-progress" class="nto-reload-push-progress"
                aria-live="polite" title="Blue-triangle S Base Prc push progress">
                <div class="nto-reload-push-progress-track">
                    <span id="nto-reload-push-progress-bar"></span>
                </div>
                <span class="nto-reload-push-progress-pct" id="nto-reload-push-progress-pct">0%</span>
                <span class="nto-reload-push-progress-msg" id="nto-reload-push-progress-msg">Ready</span>
                <button type="button" class="nto-reload-push-progress-cancel" id="nto-reload-push-progress-cancel">Cancel</button>
            </div>
        </div>
    @endpush
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    <script src="{{ asset('js/temu-view-data-upload.js') }}?v={{ @filemtime(public_path('js/temu-view-data-upload.js')) ?: 1 }}"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Temu 2 Analytics',
        'sub_title' => 'Temu 2 Analytics',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div id="summary-stats" class="d-flex align-items-center flex-wrap gap-1">
                    <select id="inventory-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">All INV</option>
                        <option value="zero">INV = 0</option>
                        <option value="more" selected>INV &gt; 0</option>
                    </select>

                    <select id="dil-filter" class="form-select form-select-sm"
                        style="width: 90px; display: inline-block;">
                        <option value="all">DIL%</option>
                        <option value="red">Red (&lt;25%)</option>
                        <option value="green">Green (25-50%)</option>
                        <option value="pink">Pink (50%+)</option>
                    </select>
                    <select id="cvr-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by CVR% = (Temu L30 / Views) × 100.">
                        <option value="all">CVR%</option>
                        <option value="0-0">0%</option>
                        <option value="0-3">0-3%</option>
                        <option value="3-7">3-7%</option>
                        <option value="7-13">7-13%</option>
                        <option value="13plus">13%+</option>
                    </select>
                    <select id="gpft-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by GPFT% = Gpft ÷ Price (recovery ÷ 0.88).">
                        <option value="all">GPFT%</option>
                        <option value="negative">Negative</option>
                        <option value="0-10">0-10%</option>
                        <option value="10-20">10-20%</option>
                        <option value="20-30">20-30%</option>
                        <option value="30-40">30-40%</option>
                        <option value="40plus">Above 40%</option>
                    </select>
                    <select id="groi-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by GROI% = Gpft ÷ LP.">
                        <option value="all">GROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-75">40–75%</option>
                        <option value="75-125">75–125%</option>
                        <option value="gt125">125%+</option>
                    </select>
                    <select id="cvr-trend-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Compare CVR 30 (Temu L30 / Views) with CVR 60. ±0.1pp is treated as equal.">
                        <option value="all">CVR trend</option>
                        <option value="l60_gt_l30">CVR60 &gt; CVR30</option>
                        <option value="l30_gt_l60">CVR30 &gt; CVR60</option>
                        <option value="equal">CVR60 = CVR30</option>
                    </select>
                    @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'buttons', 'channelPromoChannel' => 'newtemutwo'])
                    @include('partials.ebay-sprc-dil', [
                        'ebaySprcDilPart' => 'buttons',
                        'ebaySprcDilChannel' => 'newtemutwo',
                        'ebaySprcDilZeroSoldUsesMinGroi' => true,
                        'ebaySprcDilClampToNearest' => true,
                    ])
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                            aria-expanded="false" title="Show / hide columns">
                            <i class="fa fa-eye"></i>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu"></ul>
                    </div>
                    <div class="dropdown d-inline-block">
                        <button type="button" class="btn btn-sm btn-success" id="export-btn"
                            data-bs-toggle="dropdown" aria-expanded="false" title="Download sheet">
                            <i class="fa fa-download"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="export-btn">
                            <li>
                                <a class="dropdown-item" href="#" id="export-l30-btn">
                                    <i class="fa fa-download me-1"></i> Export L30
                                </a>
                            </li>
                        </ul>
                    </div>
                    <div class="dropdown d-inline-block">
                        <button type="button" class="btn btn-sm btn-success" id="upload-actions-btn"
                            data-bs-toggle="dropdown" aria-expanded="false" title="Upload">
                            <i class="fa fa-upload"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="upload-actions-btn">
                            <li>
                                <a class="dropdown-item" href="#" id="sync-temu2-api-pricing">
                                    <i class="fa fa-cloud-download-alt me-1 text-info"></i> Sync Pricing (API)
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#uploadPricingModal">
                                    <i class="fa fa-dollar-sign me-1 text-info"></i> Up Pricing (Goods ID)
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#uploadViewDataModal">
                                    <i class="fa fa-eye me-1 text-success"></i> Up View Data
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#uploadLmpModal">
                                    <i class="fa fa-link me-1 text-warning"></i> Up LMP
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
                <div id="newtemutwo-badge-row" class="d-flex flex-wrap gap-1 mt-2" role="group" aria-label="Summary metrics">
                    <span class="badge bg-dark fs-6 p-2" id="rows-count-badge"
                        style="color: white; font-weight: bold;"
                        title="Number of rows currently shown after filters">Rows: 0</span>
                    <span class="badge bg-danger fs-6 p-2" id="zero-sold-count-badge"
                        style="color: white; font-weight: bold; cursor: pointer;"
                        title="Temu L30 = 0 with INV &gt; 0. Click to filter.">0 Sold: 0</span>
                    <span class="badge fs-6 p-2" id="more-sold-count-badge"
                        style="background-color: #b6e0fe; color: #0f172a; font-weight: 700; cursor: pointer;"
                        title="Temu L30 &gt; 0 with INV &gt; 0. Click to filter.">&gt; 0 Sold: 0</span>
                    <span class="badge fs-6 p-2" id="total-l30-badge"
                        style="background-color: #6f42c1; color: white; font-weight: bold;"
                        title="Σ Temu L30 qty of the rows shown">L30: 0</span>
                    @php
                        $l30Sales = (float) ($temuAds['sales'] ?? 0);
                    @endphp
                    <span class="badge bg-secondary fs-6 p-2" id="l30-sales-badge"
                        style="color: white; font-weight: bold;"
                        title="L30 Sales = Σ official line sales (base + freight) — same dollars as the API Line Sales badge on /temu2-tabulator ({{ $temuAds['window'] ?? 'L30' }}). SKU match = normalize + no-space. Channel total, not the filtered rows.">
                        L30 Sales: ${{ number_format($l30Sales, 0) }}<a
                            href="{{ url('temu2-tabulator') }}" target="_blank" rel="noopener noreferrer"
                            style="color: white; margin-left: 4px;" title="Open Temu 2 sales data"
                            onclick="event.stopPropagation();"><i class="fas fa-arrow-up-right-from-square"></i></a></span>
                    <span class="badge bg-info fs-6 p-2" id="total-views-badge"
                        style="color: black; font-weight: bold;"
                        title="Σ Views once per Parent. Variations of the same parent share one listing, so CS04 2W and CS04 2W G both at 154 count as 154, not 308.">Views: 0</span>
                    @include('partials.analytics-dil-badge', ['dilChannel' => 'temu2'])
                    <span class="badge bg-danger fs-6 p-2" id="avg-cvr-badge"
                        style="color: white; font-weight: bold;"
                        title="CVR = (Σ Temu L30 ÷ Σ Views) × 100. Views are unique per Parent; L30 is still every child SKU.">CVR: 0%</span>
                    <span class="badge bg-info fs-6 p-2" id="avg-gpft-badge"
                        style="color: black; font-weight: bold;"
                        title="GPFT% = Σ Gpft ÷ Σ T Price × 100 (margin from marketplace_percentages &quot;Temu&quot;)">GPFT: 0%</span>
                    <span class="badge bg-secondary fs-6 p-2" id="avg-groi-badge"
                        style="color: white; font-weight: bold;"
                        title="GROI% = Σ Gpft ÷ Σ LP × 100 (margin from marketplace_percentages &quot;Temu&quot;)">GROI: 0%</span>
                    @php
                        $adsPct = (float) ($temuAds['percent'] ?? 0);
                        // Same Ads% bands as the /channel-master Ads % column.
                        $adsColor = $adsPct < 5 ? '#e83e8c' : ($adsPct <= 10 ? '#28a745' : '#a00211');
                    @endphp
                    <span class="badge fs-6 p-2" id="ads-percent-badge"
                        style="background-color: {{ $adsColor }}; color: white; font-weight: bold;"
                        title="Ads% = L30 Ad Spend ${{ number_format((float) ($temuAds['spend'] ?? 0), 2) }} ÷ L30 Sales ${{ number_format((float) ($temuAds['sales'] ?? 0), 2) }} × 100. Same source as the /channel-master Temu 2 row: spend from temu2_campaign_reports, sales from temu2_orders ({{ $temuAds['window'] ?? 'L30' }}).">Ads: {{ number_format($adsPct, 1) }}%<a
                            href="/temu2/ads" target="_blank" rel="noopener noreferrer"
                            style="color: white; margin-left: 4px;" title="Open Temu 2 ads page"
                            onclick="event.stopPropagation();"><i class="fas fa-arrow-up-right-from-square"></i></a></span>
                    <span class="badge fs-6 p-2" id="newtemutwo-missing-lmp-badge"
                        style="background-color:#28a745;color:#fff;font-weight:700;cursor:pointer;"
                        title="M LMP: SKUs with INV &gt; 0 and no LMP. Green = none missing. Click to filter.">M LMP: 0</span>
                    <span class="badge fs-6 p-2" id="newtemutwo-lmp-alert-badge"
                        style="background-color:#dc3545;color:#fff;font-weight:700;cursor:pointer;"
                        title="LMP Alert Prc with INV &gt; 0. Click to filter."><i class="fas fa-exclamation-triangle"></i> 0</span>
                    @include('partials.price-gt-lmp-badge-script')
                    @include('partials.price-lt80-lmp-badge', [
                        'pltBadgeId' => 'newtemutwo-price-lt80-lmp-badge',
                        'pltChannelKey' => '',
                        'pltPriceField' => 'temu_price',
                    ])
                    <span class="badge fs-6 p-2" id="newtemutwo-blue-triangle-badge"
                        style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                        title="Blue triangle: S PRC ≠ T Price. Click to filter."><i class="fas fa-exclamation-triangle"></i> 0</span>
                    @include('partials.channel-clearance-badge', ['chClrPart' => 'badge', 'chClrBadgeId' => 'newtemutwo-clearance-badge'])
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="new-temu2-table-wrapper" style="height: calc(100vh - 160px); display: flex; flex-direction: column;">
                    <div class="px-2 py-1 bg-light border-bottom d-flex flex-wrap gap-2 align-items-center">
                        <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Search Parent..." style="max-width: 220px;">
                        <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search SKU..." style="max-width: 220px;">
                    </div>
                    <div id="new-temu2-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="newTemuoneEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="newTemuoneEditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="newTemuoneSellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="newTemuoneBuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="newTemuoneSaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="lmpModal" tabindex="-1" aria-labelledby="lmpModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="lmpModalLabel"><i class="fas fa-link me-2"></i>LMP for <span id="lmpModalSku"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="border rounded p-3 mb-3 bg-light">
                        <h6 class="mb-3"><i class="fas fa-plus text-success me-1"></i> Add New LMP</h6>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-2">
                                <label class="form-label small mb-0">Price <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="lmpNewPrice" placeholder="e.g. 29.99">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-0">Delivery</label>
                                <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="lmpNewDelivery" placeholder="0.00">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small mb-0">Product Link</label>
                                <input type="text" class="form-control form-control-sm" id="lmpNewLink" placeholder="https://...">
                            </div>
                            <div class="col-md-3 d-flex gap-1">
                                <button type="button" class="btn btn-sm btn-primary" id="lmpAddRowBtn"><i class="fas fa-plus me-1"></i> Add LMP</button>
                            </div>
                        </div>
                    </div>
                    <h6 class="mb-2">LMP List</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" id="lmpListTable">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th>Price</th>
                                    <th style="width: 90px;">Delivery</th>
                                    <th style="width: 90px;">Price+D</th>
                                    <th>Link</th>
                                    <th class="text-center" style="width: 70px;">Ignore</th>
                                    <th style="width: 80px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="lmpEntriesContainer"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'modals', 'channelPromoChannel' => 'newtemutwo'])
    @include('partials.ebay-sprc-dil', [
        'ebaySprcDilPart' => 'modals',
        'ebaySprcDilChannel' => 'newtemutwo',
        'ebaySprcDilZeroSoldUsesMinGroi' => true,
        'ebaySprcDilClampToNearest' => true,
    ])

    <div class="modal fade" id="uploadPricingModal" tabindex="-1" aria-labelledby="uploadPricingModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="uploadPricingModalLabel">
                        <i class="fa fa-dollar-sign me-2"></i>Upload Temu 2 Pricing Data
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="uploadPricingForm" method="POST" action="{{ route('temu2.pricing.upload') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label for="pricingFile" class="form-label fw-bold">
                                <i class="fa fa-file-excel text-success me-1"></i>Temu 2 listing / pricing export
                            </label>
                            <input type="file" class="form-control" name="pricing_file" id="pricingFile"
                                   accept=".xlsx,.xls,.csv,.tsv,.txt" required>
                            <div class="form-text">
                                Accepts .xlsx, .xls, .csv, or .tsv (Max: 20MB)
                            </div>
                        </div>
                        <div class="alert alert-info mb-2">
                            <strong>Format:</strong> Category, Category id, Product name, Contribution Goods,
                            SKU, <strong>Goods ID</strong>, SKU ID, Variation, Quantity, Base price, …
                            <br>
                            Same upload as /temu2-decrease. Each upload <strong>replaces</strong> all previous Temu 2 price-sheet rows.
                            <br>
                            Prices match by <strong>SKU</strong> to CP Master and fill Base Price / Temu Price.
                            <br>
                            <a href="{{ route('temu2.pricing.sample') }}" class="alert-link">
                                <i class="fa fa-download"></i> Download Sample File
                            </a>
                        </div>
                        <div id="pricingUploadResult" class="alert" style="display:none;"></div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-info" id="startPricingUploadBtn">
                        <i class="fa fa-upload me-1"></i>Up Pricing
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="uploadLmpModal" tabindex="-1" aria-labelledby="uploadLmpModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title" id="uploadLmpModalLabel">
                        <i class="fa fa-link me-2"></i>Upload Temu LMP
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="uploadLmpForm" method="POST" action="{{ route('temu.lmp.upload') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label for="lmp_file" class="form-label fw-bold">File (Excel or CSV/TSV)</label>
                            <input type="file" class="form-control" id="lmp_file" name="lmp_file"
                                   accept=".xlsx,.xls,.csv,.txt" required>
                            <div class="form-text">
                                Writes to shared <code>temu_lmp</code>.
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" form="uploadLmpForm" class="btn btn-warning">
                        <i class="fa fa-upload me-1"></i>Upload LMP
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="uploadViewDataModal" tabindex="-1" aria-labelledby="uploadViewDataModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="uploadViewDataModalLabel">
                        <i class="fa fa-eye me-2"></i>Upload Temu 2 View Data
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            {{ session('error') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif
                    <form id="uploadViewDataForm" action="{{ route('temu2.viewdata.upload') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @if(isset($errors) && $errors->any())
                            <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
                        @endif
                        <div class="mb-3">
                            <label for="viewDataFile" class="form-label fw-bold">
                                <i class="fa fa-file-excel text-success me-1"></i>Choose View File(s)
                            </label>
                            <input type="file" class="form-control" id="viewDataFile" name="files[]" accept=".xlsx,.xls,.csv,.tsv,.txt" multiple>
                            <div class="form-text">
                                Select multiple Seller Center daily exports. Writes to <code>temu2_view_data</code>.
                            </div>
                            <div id="viewDataFileList" class="small mt-2"></div>
                            <div id="viewDataUploadStatus" class="alert py-2 px-3 mb-0 mt-2" style="display:none;"></div>
                        </div>
                        <div class="alert alert-warning">
                            First batch replaces existing rows in <code>temu2_view_data</code>. Extra files merge.
                            <a href="{{ route('temu2.viewdata.sample') }}" class="alert-link">
                                <i class="fa fa-download"></i> Download Sample File
                            </a>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" form="uploadViewDataForm" class="btn btn-success">
                        <i class="fa fa-upload me-1"></i>Up View Data
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
    @include('partials.lazy-chart-js')
<script>
    let table = null;
    let newTemuoneEditLinksRow = null;

    function chPromoRound2(n) {
        return Math.round((Number(n) || 0) * 100) / 100;
    }
    function chPromoTemuInvertSgroiAtSprice(sprice, lp, ship) {
        const s = Number(sprice);
        const cost = Number(lp);
        const shipN = Number(ship);
        if (!(s > 0) || !(cost > 0) || !isFinite(s) || !isFinite(cost)) return null;
        const shipUse = isFinite(shipN) && shipN > 0 ? shipN : 0;
        const mult = 1.1364;
        const candidates = [(s - 2.99) / mult, s / mult];
        let best = 0;
        let bestErr = Infinity;
        candidates.forEach(function(base) {
            if (!(base > 0)) return;
            let full = base * mult;
            if (full <= 26.99) full += 2.99;
            const err = Math.abs(full - s);
            if (err < bestErr - 1e-6) {
                bestErr = err;
                best = base;
            } else if (Math.abs(err - bestErr) <= 1e-6 && base < best) {
                best = base;
            }
        });
        // Reject base×1.1364 with the $2.99 missing ($1.63 when Temu Price is $4.62).
        if (!(best > 0) || bestErr > 0.05) return null;
        const sR = best <= 26.99 ? best + 2.99 : best;
        return ((sR * 0.95 - shipUse - cost) / cost) * 100;
    }
    function chPromoTemuAdsPct() {
        if (typeof temuAdsPercentForNet === 'function') {
            const n = parseFloat(temuAdsPercentForNet());
            if (isFinite(n) && n > 0) return n;
        }
        return 0;
    }
    /** Live SNROI at S PRC: SGROI − (S PRC × Ads%) / LP. Dil + CVR target this, not SGROI. */
    function chPromoTemuInvertSnroiAtSprice(sprice, lp, ship) {
        const sgroi = chPromoTemuInvertSgroiAtSprice(sprice, lp, ship);
        if (sgroi == null) return null;
        const ads = chPromoTemuAdsPct();
        const s = Number(sprice);
        const cost = Number(lp);
        if (!(ads > 0) || !(s > 0) || !(cost > 0)) return sgroi;
        return sgroi - ((s * ads / 100) / cost) * 100;
    }
    /** Inverted S R of a full Temu price. Same base pick as S Base Prc / the PHP save. */
    function chPromoTemuInvertSrAtSprice(sprice) {
        const s = Number(sprice);
        if (!(s > 0) || !isFinite(s)) return 0;
        const mult = 1.1364;
        const candidates = [(s - 2.99) / mult, s / mult];
        let best = 0;
        let bestErr = Infinity;
        candidates.forEach(function(base) {
            if (!(base > 0)) return;
            let full = base * mult;
            if (full <= 26.99) full += 2.99;
            const err = Math.abs(full - s);
            if (err < bestErr - 1e-6) {
                bestErr = err;
                best = base;
            } else if (Math.abs(err - bestErr) <= 1e-6 && (best <= 0 || base < best)) {
                best = base;
            }
        });
        if (!(best > 0) || bestErr > 0.05) return 0;
        return best <= 26.99 ? best + 2.99 : best;
    }
    /** Full Temu Price whose inverted S R matches the target (same as PHP spriceFromTargetSR). */
    function chPromoTemuSpriceFromTargetSR(targetSR) {
        const sr = Number(targetSR);
        if (!(sr > 0) || !isFinite(sr)) return 0;
        const mult = 1.1364;
        const base = sr > 26.99 ? sr : Math.max(0.01, sr - 2.99);
        let official = base * mult;
        if (official <= 26.99) official += 2.99;
        const cands = [chPromoRound2(official), chPromoRound2(base * mult + 2.99), chPromoRound2(base * mult)];
        let best = 0;
        let bestErr = Infinity;
        cands.forEach(function(full) {
            if (!(full > 0)) return;
            const inv = chPromoTemuInvertSrAtSprice(full);
            if (!(inv > 0)) return;
            const err = Math.abs(inv - sr);
            if (err < bestErr - 0.001) {
                bestErr = err;
                best = full;
            }
        });
        return best > 0 ? best : 0;
    }
    const chPromoSnroiPriceCache = {};
    /** Back-solve S PRC so the measured SNROI (same invert as SGROI) equals the target. */
    function chPromoSpriceFromTargetRoi(d, roiPct) {
        const lp = parseFloat(d && (d.LP_productmaster != null ? d.LP_productmaster : d.lp)) || 0;
        if (!(lp > 0)) return 0;
        const ship = parseFloat(d && (d.temu_ship != null ? d.temu_ship : d.Ship_productmaster)) || 0;
        const roi = isFinite(Number(roiPct)) ? Number(roiPct) : 0;
        const ads = chPromoTemuAdsPct();
        const key = lp.toFixed(2) + '|' + ship.toFixed(2) + '|' + roi.toFixed(2) + '|' + ads.toFixed(2);
        if (chPromoSnroiPriceCache[key] != null) return chPromoSnroiPriceCache[key];
        let best = 0;
        let bestErr = Infinity;
        function consider(price) {
            const p = chPromoRound2(price);
            if (!(p >= 0.01)) return;
            const sn = chPromoTemuInvertSnroiAtSprice(p, lp, ship);
            if (sn == null || !isFinite(sn)) return;
            const err = Math.abs(sn - roi);
            if (err < bestErr - 0.0001) {
                bestErr = err;
                best = p;
            }
        }
        const seedSr = (lp * (1 + roi / 100) + ship) / 0.95;
        const seed = chPromoTemuSpriceFromTargetSR(seedSr);
        if (seed > 0) consider(seed);
        const hi = Math.max(80, lp * 6 + ship * 4 + 20);
        for (let cents = 50; cents <= Math.round(hi * 100); cents += 5) consider(cents / 100);
        if (best > 0) {
            const start = Math.max(1, Math.round((best - 0.08) * 100));
            const end = Math.round((best + 0.08) * 100);
            for (let cents = start; cents <= end; cents++) consider(cents / 100);
        }
        chPromoSnroiPriceCache[key] = best > 0 ? best : 0;
        return chPromoSnroiPriceCache[key];
    }
    window.chPromoSpriceFromTargetRoi = chPromoSpriceFromTargetRoi;

    function chPromoIsChildRow(d) {
        return !!(d && !d.is_parent_summary && d['(Child) sku']
            && String(d['(Child) sku']).indexOf('PARENT') === -1);
    }
    function chPromoInv(d) {
        return Number(d && (d.INV != null ? d.INV : d.inventory)) || 0;
    }
    /** Same Dil% as the Dil column and PHP sprc Dil: OV L30 ÷ INV. */
    function chPromoDil(d) {
        const inv = chPromoInv(d);
        if (!(inv > 0)) return 0;
        const l30 = Number(d && (d.L30 != null ? d.L30 : d.ovl30)) || 0;
        return (l30 / inv) * 100;
    }
    function chPromoListingDil(d) {
        return chPromoDil(d);
    }
    window.chPromoIsChildRow = chPromoIsChildRow;
    window.chPromoInv = chPromoInv;
    window.chPromoDil = chPromoDil;
    window.chPromoListingDil = chPromoListingDil;

    function chPromoSku(d) {
        return String((d && (d['(Child) sku'] || d.sku || d.SKU)) || '').trim();
    }
    function chPromoGetSprice(d) {
        return ntoSavedSprice(d);
    }
    function chPromoSpricePatch(price) {
        const n = +Number(price || 0).toFixed(2);
        return {
            SPRICE: n,
            sprice: n,
            has_custom_sprice: n > 0,
            nto_use_saved: n > 0
        };
    }
    function chPromoEachTableRow(fn) {
        if (!table || typeof table.getRows !== 'function') return;
        (table.getRows('all') || []).forEach(function(row) {
            fn(row, row.getData() || {});
        });
    }
    const CH_PROMO_RULES_BASE = '/channel-promo-pricing/newtemutwo';
    function chPromoCsrf() {
        return (typeof ntoPushCsrf === 'function') ? ntoPushCsrf() : '';
    }
    function chPromoStdBase(d) {
        const raw = d && (d.STANDARD_PRICE != null && d.STANDARD_PRICE !== '' ? d.STANDARD_PRICE : d.standard_price);
        const n = Number(raw);
        return (isFinite(n) && n > 0) ? Math.round(n * 100) / 100 : 0;
    }
    function chPromoLp(d) {
        const n = Number(d && (d.LP_productmaster != null ? d.LP_productmaster : d.lp));
        return isFinite(n) ? n : 0;
    }
    function chPromoShipCost(d) {
        const n = Number(d && (d.Ship_productmaster != null ? d.Ship_productmaster : (d.temu_ship != null ? d.temu_ship : d.ship)));
        return (isFinite(n) && n > 0) ? n : 0;
    }
    function chPromoOvL30(d) {
        const n = Number(d && d.L30);
        return isFinite(n) ? n : 0;
    }
    function chPromoTakehomeMargin(d) {
        const n = Number(d && d.percentage);
        if (!isFinite(n) || n <= 0) return 0.95;
        return n > 1 ? n / 100 : n;
    }
    function chPromoAdsFrac() {
        if (typeof temuAdsPercentForNet !== 'function') return 0;
        const pct = Number(temuAdsPercentForNet()) || 0;
        return pct > 1 ? pct / 100 : pct;
    }
    function chPromoToast(type, msg) {
        if (typeof showToast === 'function') showToast(msg, type || 'info');
    }
    function chPromoPatchRowData(row, patch) {
        if (!row || typeof row.update !== 'function' || !patch) return;
        try { row.update(patch); } catch (e) { /* ignore */ }
    }
    // The browser never writes S PRC. The server job (newtemutwo:sprc-dil-auto-push) saves + pushes it.
    function saveChannelSpriceBatch() {
        return $.Deferred().resolve().promise();
    }
    // S PRC is saved + pushed by the server (newtemutwo:sprc-dil-auto-push). The page only shows it.
    window.CH_STD_SERVER_OWNED = true;
    // After Save and Apply succeeds, reload the page so S PRC, S Promo Prc, SNROI% and Push show the new rules.
    window.CH_STD_RELOAD_AFTER_APPLY = true;
    @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'script', 'channelPromoChannel' => 'newtemutwo'])
    window.chPromoSku = chPromoSku;
    window.chPromoGetSprice = chPromoGetSprice;
    window.chPromoSpricePatch = chPromoSpricePatch;
    window.chPromoEachTableRow = chPromoEachTableRow;

    @include('partials.ebay-sprc-dil', [
        'ebaySprcDilPart' => 'script',
        'ebaySprcDilChannel' => 'newtemutwo',
        'ebaySprcDilZeroSoldUsesMinGroi' => true,
        'ebaySprcDilClampToNearest' => true,
    ])

    const NTO2_SAVE_SPRICE_URL = '{{ route("newtemutwo.save.sprice") }}';
    function ntoCsrf2() {
        return (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    }
    /** Repaint the grid with the active rule right now. Keeps the scroll position. */
    function ntoRepaintNow() {
        if (!table) return;
        temuClearCapMemo();
        const holder = document.querySelector('#new-temu2-table .tabulator-tableholder');
        const top = holder ? holder.scrollTop : 0;
        const left = holder ? holder.scrollLeft : 0;
        try { table.redraw(true); } catch (e) { /* ignore */ }
        if (holder) { holder.scrollTop = top; holder.scrollLeft = left; }
        if (typeof updateSummary === 'function') {
            try { updateSummary(); } catch (e) { /* ignore */ }
        }
    }
    /**
     * Save the painted S Promo Base Prc as the SKU's S PRC (NT2_SPRICE) so the page and the 04:20 / 20:20 server job
     * agree. Only SKUs whose painted price differs from the saved one are written. Nothing is pushed.
     */
    async function ntoPersistDisplayedSprice() {
        // Sprc Dil and Std prc vs dil both switched OFF: no rule prices anything, nothing is saved.
        if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'none') return 0;
        temuClearCapMemo();
        const updates = [];
        const rows = [];
        chPromoEachTableRow(function(row, d) {
            if (!chPromoIsChildRow(d) || !(chPromoInv(d) > 0)) return;
            const sku = chPromoSku(d);
            if (!sku) return;
            const price = typeof ntoRowPushPrice === 'function' ? ntoRowPushPrice(d) : 0;
            if (!(price > 0)) return;
            if (Math.abs(ntoSavedSprice(d) - price) < 0.005) return;
            updates.push({
                sku: sku,
                sprice: price,
                lp: parseFloat(d.lp) || 0,
                ship: parseFloat(d.temu_ship) || 0,
                sprc_dil: price,
                labels: [],
                lmp_alert: typeof ntoRowLmpAlertPrc === 'function' && ntoRowLmpAlertPrc(d) != null
            });
            rows.push({ row: row, price: price });
        });
        if (!updates.length) return 0;
        const size = 200;
        for (let i = 0; i < updates.length; i += size) {
            await $.ajax({
                url: NTO2_SAVE_SPRICE_URL,
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': ntoCsrf2(), 'Accept': 'application/json' },
                data: { updates: updates.slice(i, i + size), _token: ntoCsrf2() }
            });
        }
        const blocked = table && typeof table.blockRedraw === 'function';
        if (blocked) table.blockRedraw();
        try {
            rows.forEach(function(item) {
                if (item.row && typeof item.row.update === 'function') {
                    item.row.update(chPromoSpricePatch(item.price));
                }
            });
        } finally {
            if (blocked) table.restoreRedraw();
        }
        temuClearCapMemo();
        if (typeof updateSummary === 'function') {
            try { updateSummary(); } catch (e) { /* ignore */ }
        }
        return updates.length;
    }
    /**
     * The Sprc Dil / Std prc vs dil switch was flipped. Same steps as Amazon, with the Temu formula:
     * 1) repaint every S column from the ON rule at once (S Promo Prc, S Promo Base Prc, SNROI% ...),
     * 2) save the new S PRC in the background (no push).
     */
    let ntoRuleSwitchSeq = 0;
    window.spriceOnRuleSwitched = function(rule) {
        const seq = ++ntoRuleSwitchSeq;
        ntoRepaintNow();
        (async function() {
            try {
                if (seq !== ntoRuleSwitchSeq) return;
                await ntoPersistDisplayedSprice();
            } catch (e) {
                if (typeof showToast === 'function') showToast('Could not save the recalculated prices', 'error');
            }
        })();
    };
    // Sprc Dil slab / CVR edit or Save and Apply: repaint first, then save the painted prices.
    window.chPromoClearThenApplyAllRules = async function(opts) {
        opts = opts || {};
        if (opts.persist !== true) return 0;
        ntoRepaintNow();
        return await ntoPersistDisplayedSprice();
    };

    function temuParseMoney(v) {
        const n = parseFloat(v);
        return (isFinite(n) && n > 0) ? n : 0;
    }

    function temuLmpRefPrice(row) {
        return temuParseMoney(row && (row.lmp_raw != null ? row.lmp_raw : row.lmp));
    }

    function temuStdPrc(row) {
        return temuParseMoney(row && (row.temu_price != null ? row.temu_price : row.t_price));
    }

    function ntoRowUsesSaved(row) {
        if (!row) return false;
        const flag = row.nto_use_saved;
        return flag === true || flag === 1 || flag === '1';
    }

    function ntoSavedSprice(row) {
        const n = parseFloat(row && (row.sprice != null ? row.sprice : row.SPRICE));
        return (isFinite(n) && n > 0) ? +n.toFixed(2) : 0;
    }

    function ntoSavedSgroi(row) {
        if (!row || row.sgroi_percent == null || row.sgroi_percent === '') return null;
        const n = Number(row.sgroi_percent);
        return isFinite(n) ? n : null;
    }

    // The cap chain runs a GROI bisection per call, and a dozen formatters plus the badge
    // pass ask for the same row's cap. Memoize per render pass; every event that can change
    // a cap (new data, refilter, LMP edit) clears it first.
    const temuCapMemo = new Map();

    // Sprc Dil Target SNROI and its price, once per row per render pass (the Dil slab match is not free).
    let ntoDilMemoMap = new WeakMap();
    function ntoDilMemo(d, key, fn) {
        if (!d || typeof d !== 'object') return fn();
        let m = ntoDilMemoMap.get(d);
        if (!m) { m = Object.create(null); ntoDilMemoMap.set(d, m); }
        if (key in m) return m[key];
        return (m[key] = fn());
    }
    function temuClearCapMemo() {
        temuCapMemo.clear();
        ntoDilMemoMap = new WeakMap();
    }

    /** Memoized entry point. Callers passing an ad-hoc row must use temuSpriceCapCompute. */
    function temuSpriceCapResult(row, rawSprice, extra) {
        if (rawSprice !== undefined || extra !== undefined) {
            return temuSpriceCapCompute(row, rawSprice, extra);
        }
        const key = row && (row['(Child) sku'] || row.sku);
        if (!key) return temuSpriceCapCompute(row);
        if (temuCapMemo.has(key)) return temuCapMemo.get(key);
        const cap = temuSpriceCapCompute(row);
        temuCapMemo.set(key, cap);
        return cap;
    }

    /**
     * S PRC is set by the server (newtemutwo:sprc-dil-auto-push): Std prc vs dil, then the LMP cap.
     * The page only shows the saved dollar and the LMP reference. No Amazon / eBay cap.
     */
    function temuSpriceCapCompute(row, rawSprice, extra) {
        extra = extra || {};
        const passed = parseFloat(rawSprice);
        const saved = (extra.use_passed_as_discounted && passed > 0) ? +passed.toFixed(2) : ntoSavedSprice(row);
        const lmp = extra.skip_lmp_cap ? 0 : +temuLmpRefPrice(row).toFixed(2);
        if (!(saved > 0)) return { sprice: 0, labels: [], lmpAlert: false, lmp: lmp };
        // Capped only when S PRC is the LMP. A higher price is not a cap.
        const lmpAlert = lmp > 0 && !ntoIsClearance(row) && Math.abs(+saved.toFixed(2) - lmp) < 0.02;
        return { sprice: saved, labels: [], lmpAlert: lmpAlert, lmp: lmp };
    }

    function temuSpriceCellModel(row) {
        if (!row) return { value: 0, lmpAlert: false, lmp: 0 };
        const cap = temuSpriceCapResult(row);
        const value = (cap && cap.sprice > 0) ? cap.sprice : ntoSavedSprice(row);
        return {
            value: value,
            lmpAlert: !!(cap && cap.lmpAlert),
            lmp: (cap && cap.lmp) || 0,
        };
    }

    function temuDisplayedSprice(row) {
        const cap = typeof temuSpriceCapResult === 'function' ? temuSpriceCapResult(row) : null;
        if (cap && cap.sprice > 0) return cap.sprice;
        return ntoSavedSprice(row);
    }

    /**
     * S R Prc = S PRC × 0.88. When S PRC is showing the LMP (capped at LMP), S PRC is the LMP,
     * so the same rule applies to it. Mirrors TemuShopifySalesService::newTemuoneSRPrice().
     */
    function temuSRPriceFromSprice(sprice) {
        const s = parseFloat(sprice) || 0;
        if (!(s > 0)) return 0;
        return +(Math.round(s * 0.88 * 100) / 100).toFixed(2);
    }

    /**
     * S Base Prc = S R Prc; when S R Prc < $30 it is S R Prc − $2.99.
     * Mirrors TemuShopifySalesService::newTemuoneSBasePrice().
     */
    function temuSBaseFromSprice(sprice) {
        const sR = temuSRPriceFromSprice(sprice);
        if (!(sR > 0)) return 0;
        const base = sR < 30 ? Math.round((sR - 2.99) * 100) / 100 : sR;
        return base > 0 ? +base.toFixed(2) : 0;
    }
    window.temuSBaseFromSprice = temuSBaseFromSprice;
    window.temuSRPriceFromSprice = temuSRPriceFromSprice;

    const TEMU_MARGIN_FALLBACK = {{ (float) $temuMargin }};

    /** Take-home margin from marketplace_percentages "Temu" (passed per row). */
    function temuRowMargin(row) {
        const raw = parseFloat(row && row.percentage);
        if (isFinite(raw) && raw > 0) return raw > 1 ? raw / 100 : raw;
        return TEMU_MARGIN_FALLBACK;
    }

    /**
     * Same as /new-temuone: what Temu pays the seller for the live base = exact inverse of S Base Prc
     * (base + $2.99 when that is under $30, else base).
     */
    function ntoRecoveryFromBase(base) {
        const b = parseFloat(base);
        if (!isFinite(b) || b <= 0) return null;
        const sR = Math.round((b + 2.99) * 100) / 100;
        return sR < 30 ? sR : b;
    }
    function temuPriceRecovery(row) {
        if (!row || row.is_parent_summary) return null;
        const sku = (typeof ntoRowSku === 'function') ? ntoRowSku(row) : String(row.sku || '');
        if (sku && sku.toUpperCase().indexOf('PARENT') === 0) return null;
        return ntoRecoveryFromBase(row.base_price);
    }
    /** The Price the Gpft / Npft percentages and the Ads cut are taken on: recovery ÷ 0.88. Falls back to Temu Price. */
    function temuPriceBasis(row) {
        const recovery = temuPriceRecovery(row);
        if (recovery > 0) return recovery / 0.88;
        return parseFloat(row && row.t_price) || 0;
    }

    /** Gpft$ = recovery of the live Temu base × margin − Temu Ship − LP (same as /new-temuone). */
    function temuGpftDollars(row) {
        const recovery = temuPriceRecovery(row);
        if (recovery == null) return null;
        const lp = parseFloat(row && row.lp) || 0;
        const ship = parseFloat(row && row.temu_ship) || 0;
        return (recovery * temuRowMargin(row)) - ship - lp;
    }

    /** SPFT$ = (S Promo Prc × 0.95) − Temu Ship − LP. S Promo Prc is the overwritten price when LMP Alert Prc is set. */
    function temuSpftDollars(row) {
        const pad = (typeof ntoRowSPriceAfterDisc === 'function') ? ntoRowSPriceAfterDisc(row) : null;
        if (pad == null || !(pad > 0)) return null;
        const lp = parseFloat(row && row.lp) || 0;
        const ship = parseFloat(row && row.temu_ship) || 0;
        return (pad * 0.95) - ship - lp;
    }

    function temuGpftPercent(row) {
        const gpft = temuGpftDollars(row);
        const basis = temuPriceBasis(row);
        if (gpft == null || !(basis > 0)) return null;
        return (gpft / basis) * 100;
    }

    function temuGroiPercent(row) {
        const gpft = temuGpftDollars(row);
        const lp = parseFloat(row && row.lp) || 0;
        if (gpft == null || !(lp > 0)) return null;
        return (gpft / lp) * 100;
    }

    function temuSgpftPercent(row) {
        const sprice = ntoRowSpriceStart(row);
        const spft = temuSpftDollars(row);
        if (spft == null || !(sprice > 0)) return null;
        return (spft / sprice) * 100;
    }

    /** SROI% = live SPFT ÷ LP (not the Dil/CVR SGROI target). */
    function temuSroiPercent(row) {
        const spft = temuSpftDollars(row);
        const lp = parseFloat(row && row.lp) || 0;
        if (spft == null || !(lp > 0)) return null;
        return (spft / lp) * 100;
    }

    /** SGROI% = live SPFT ÷ LP at the displayed S PRC (not the Dil target). */
    function temuSgroiPercent(row) {
        return temuSroiPercent(row);
    }

    // Channel-level Ads% (same value as the Ads badge) — Temu 2 nets every row against
    // the one channel Ads%, not a per-SKU spend.
    const TEMU_ADS_PERCENT = {{ (float) ($temuAds['percent'] ?? 0) }};

    function temuAdsPercentForNet() {
        const n = parseFloat(TEMU_ADS_PERCENT);
        return Number.isFinite(n) ? n : 0;
    }

    /** NPFT$ = Gpft$ − (Price basis × Ads%). */
    function temuNpftDollars(row) {
        const gpft = temuGpftDollars(row);
        if (gpft == null) return null;
        return gpft - (temuPriceBasis(row) * (temuAdsPercentForNet() / 100));
    }

    /** SNPFT$ = SPFT$ − (Std Prc × Ads%). */
    function temuSnpftDollars(row, spriceOverride) {
        const spft = temuSpftDollars(row, spriceOverride);
        if (spft == null) return null;
        const sprice = spriceOverride != null
            ? (parseFloat(spriceOverride) || 0)
            : (ntoRowSpriceStart(row) || 0);
        return spft - ((sprice > 0 ? sprice : 0) * (temuAdsPercentForNet() / 100));
    }

    function temuNpftPercent(row) {
        const npft = temuNpftDollars(row);
        const basis = temuPriceBasis(row);
        if (npft == null || !(basis > 0)) return null;
        return (npft / basis) * 100;
    }

    function temuNroiPercent(row) {
        const npft = temuNpftDollars(row);
        const lp = parseFloat(row && row.lp) || 0;
        if (npft == null || !(lp > 0)) return null;
        return (npft / lp) * 100;
    }

    function temuSnpftPercent(row) {
        const sprice = ntoRowSpriceStart(row);
        const snpft = temuSnpftDollars(row, sprice);
        if (snpft == null || !(sprice > 0)) return null;
        return (snpft / sprice) * 100;
    }

    function temuSnroiPercent(row) {
        const snpft = temuSnpftDollars(row);
        const lp = parseFloat(row && row.lp) || 0;
        if (snpft == null || !(lp > 0)) return null;
        return (snpft / lp) * 100;
    }

    // CVR 30 vs CVR 60, ±0.1pp dead band. Same rule the Amazon tabulator uses for its
    // CVR arrow, and the same trend the Std prc vs dil CVR Disc uses.
    const TEMU_CVR_TREND_TOL = 0.1;

    function temuCvrTrend(cvr, cvrPrior) {
        const val = parseFloat(cvr) || 0;
        const prior = parseFloat(cvrPrior) || 0;
        if (val === 0 || val < prior - TEMU_CVR_TREND_TOL) return 'down';
        if (val > prior + TEMU_CVR_TREND_TOL) return 'up';
        return 'flat';
    }

    function temuCvrTrendArrowHtml(cvr, cvrPrior) {
        const val = parseFloat(cvr) || 0;
        const prior = parseFloat(cvrPrior) || 0;
        const trend = temuCvrTrend(val, prior);
        const priorLabel = prior.toFixed(1) + '%';
        let icon = 'fa-minus';
        let color = '#ffc107';
        let tip = 'Flat vs CVR 60 ' + priorLabel;
        if (trend === 'down') {
            icon = 'fa-arrow-down';
            color = '#a00211';
            tip = val === 0 ? 'CVR 30 is 0 → Down' : 'Down vs CVR 60 ' + priorLabel;
        } else if (trend === 'up') {
            icon = 'fa-arrow-up';
            color = '#28a745';
            tip = 'Up vs CVR 60 ' + priorLabel;
        }
        return ' <span title="' + tip + '" style="vertical-align: middle;">'
            + '<i class="fas ' + icon + '" style="color: ' + color + '; font-size: 12px;"></i></span>';
    }

    // Same CVR% → CPN% slabs as /temu1-data (channel-pef-promo). Stored as temu_cvr_vs_cpn.
    const TEMU_CVR_CPN_URL = '{{ url("/channel-promo-pricing/temu/cvr-cpn") }}';
    const TEMU_CVR_CPN_DEFAULTS = [
        { key: '0.01-1', label: '0.01–1%', cpn: 9 },
        { key: '1-1.5', label: '1–1.5%', cpn: 8 },
        { key: '1.5-2', label: '1.5–2%', cpn: 7 },
        { key: '2-3', label: '2–3%', cpn: 6 },
        { key: '3-4', label: '3–4%', cpn: 5 },
        { key: '4-5', label: '4–5%', cpn: 4 },
        { key: '5-6', label: '5–6%', cpn: 3 },
        { key: '6-6.5', label: '6–6.5%', cpn: 2 },
        { key: '6.5-7', label: '6.5–7%', cpn: 1 },
        { key: 'gt-7', label: '> 7%', cpn: 0 },
    ];
    let temuCvrCpnRules = TEMU_CVR_CPN_DEFAULTS.map(function(r) { return Object.assign({}, r); });

    function temuCvrCpnCsrf() {
        return (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    }

    function temuCvrSlabKey(cvr) {
        const n = Number(cvr);
        if (!isFinite(n) || n <= 0) return 'eq-0';
        if (n > 7) return 'gt-7';
        if (n >= 6.5) return '6.5-7';
        if (n >= 6) return '6-6.5';
        if (n >= 5) return '5-6';
        if (n >= 4) return '4-5';
        if (n >= 3) return '3-4';
        if (n >= 2) return '2-3';
        if (n >= 1.5) return '1.5-2';
        if (n >= 1) return '1-1.5';
        return '0.01-1';
    }

    function temuCpnForCvr(cvr) {
        const key = temuCvrSlabKey(cvr);
        const rule = temuCvrCpnRules.find(function(r) { return r.key === key; });
        if (!rule) return 0;
        const n = Number(rule.cpn);
        return isFinite(n) && n >= 0 ? n : 0;
    }

    /** INV = 0 or CVR = 0 → 0. Same as New Temu One. */
    function temuCpnForRow(row) {
        if (!row || row.is_parent_summary) return 0;
        const inv = parseFloat(row.INV != null ? row.INV : row.inventory) || 0;
        const cvr = parseFloat(row.cvr_percent != null ? row.cvr_percent : row.cvr_30) || 0;
        if (!(inv > 0) || !(cvr > 0)) return 0;
        return temuCpnForCvr(cvr);
    }

    function temuRenderCvrCpnModalTable() {
        const $tb = $('#newtemutwo-cvr-cpn-tbody').empty();
        temuCvrCpnRules.forEach(function(r, idx) {
            const cpn = isFinite(Number(r.cpn)) ? Number(r.cpn) : 0;
            $tb.append(
                '<tr data-key="' + String(r.key).replace(/"/g, '&quot;') + '">'
                + '<td>' + String(r.label || r.key) + '</td>'
                + '<td class="text-end">'
                + '<input type="number" class="form-control form-control-sm newtemutwo-cvr-cpn-input" '
                + 'min="0" step="0.1" value="' + cpn + '" data-idx="' + idx + '">'
                + '</td></tr>'
            );
        });
    }

    function temuReadCvrCpnRulesFromModal() {
        $('#newtemutwo-cvr-cpn-tbody tr').each(function() {
            const key = String($(this).attr('data-key') || '');
            const val = parseFloat($(this).find('.newtemutwo-cvr-cpn-input').val());
            const rule = temuCvrCpnRules.find(function(r) { return r.key === key; });
            if (!rule) return;
            rule.cpn = (isFinite(val) && val >= 0) ? val : 0;
        });
        return temuCvrCpnRules.map(function(r) {
            return { key: r.key, label: r.label, cpn: Number(r.cpn) || 0 };
        });
    }

    function temuCascadeCvrCpnFromInput(inputEl) {
        const $inputs = $('#newtemutwo-cvr-cpn-tbody .newtemutwo-cvr-cpn-input');
        const start = $inputs.index(inputEl);
        if (start < 0) return;
        const startVal = parseFloat($(inputEl).val());
        if (!isFinite(startVal)) return;
        $inputs.each(function(i) {
            if (i < start) return;
            const cpn = Math.max(0, startVal - (i - start));
            $(this).val(cpn);
            const key = String($(this).closest('tr').attr('data-key') || '');
            const rule = temuCvrCpnRules.find(function(r) { return r.key === key; });
            if (rule) rule.cpn = cpn;
        });
        if (table) {
            try { table.redraw(true); } catch (e) { /* ignore */ }
        }
    }

    function temuApplyCvrCpnRules(list) {
        if (!Array.isArray(list) || !list.length) return;
        temuCvrCpnRules = list
            .filter(function(r) { return r && r.key !== 'eq-0'; })
            .map(function(r) {
                const cpn = r.cpn != null ? r.cpn : r.disc;
                return { key: r.key, label: r.label, cpn: Number(cpn) || 0 };
            });
    }

    function temuLoadCvrCpnRules() {
        $('#newtemutwo-cvr-cpn-status').text('Loading…');
        return $.ajax({
            url: TEMU_CVR_CPN_URL,
            method: 'GET',
            dataType: 'json',
        }).done(function(res) {
            if (res && Array.isArray(res.rules) && res.rules.length) {
                temuApplyCvrCpnRules(res.rules);
            }
            temuRenderCvrCpnModalTable();
            $('#newtemutwo-cvr-cpn-status').text(res && res.is_default
                ? 'Using first-time defaults (0.01–1% → 9 … > 7% → 0, no 0% slab). Save Rule to store.'
                : 'Loaded saved CVR → CPN slabs (same as New Temu One).');
            if (table) {
                try { table.redraw(true); } catch (e) { /* ignore */ }
            }
        }).fail(function() {
            temuRenderCvrCpnModalTable();
            $('#newtemutwo-cvr-cpn-status').text('Could not load saved rules — showing defaults.');
        });
    }

    function temuSaveCvrCpnRules() {
        const rules = temuReadCvrCpnRulesFromModal();
        const $btn = $('#newtemutwo-cvr-cpn-save-btn');
        const html = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving…');
        return $.ajax({
            url: TEMU_CVR_CPN_URL,
            method: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            headers: {
                'X-CSRF-TOKEN': temuCvrCpnCsrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            data: JSON.stringify({ rules: rules }),
        }).done(function(res) {
            if (res && Array.isArray(res.rules) && res.rules.length) {
                temuApplyCvrCpnRules(res.rules);
            }
            temuRenderCvrCpnModalTable();
            $('#newtemutwo-cvr-cpn-status').text('Saved.');
            showToast('CVR → CPN rules saved', 'success');
            if (table) {
                try { table.redraw(true); } catch (e) { /* ignore */ }
            }
        }).fail(function() {
            $('#newtemutwo-cvr-cpn-status').text('Save failed. Slabs still apply on this page.');
            showToast('Could not save CVR → CPN rules', 'error');
        }).always(function() {
            $btn.prop('disabled', false).html(html);
        });
    }

    /** Band + hex for a metric. kind 'pft' = GPFT/SGPFT slabs, 'roi' = GROI/SGROI slabs. */
    function temuPercentBand(value, kind) {
        if (!window.MetricPctColors) return { band: '', color: '' };
        const band = kind === 'pft'
            ? MetricPctColors.gpftBand(value)
            : MetricPctColors.groiBand(value);
        const color = kind === 'pft'
            ? MetricPctColors.gpftColor(value)
            : MetricPctColors.groiColor(value);
        return { band: band || '', color: color || '' };
    }

    /** Colored text only. Yellow keeps a filled pill — yellow text is unreadable on white. */
    function temuPercentCell(value, kind, tip) {
        if (value == null || !isFinite(value)) return '<span style="color: #6c757d;">—</span>';
        const meta = temuPercentBand(value, kind);
        const label = Math.round(value) + '%';
        const titleAttr = ' title="' + String(tip).replace(/"/g, '&quot;') + '"';
        if (meta.band === 'yellow') {
            return '<span class="dil-percent-value yellow"' + titleAttr + '>' + label + '</span>';
        }
        return '<span style="color: ' + (meta.color || '#6c757d') + '; font-weight: 700;"' + titleAttr + '>'
            + label + '</span>';
    }
    window.temuDisplayedSprice = temuDisplayedSprice;
    window.temuSpriceCapResult = temuSpriceCapResult;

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

    function temuLmpRecovery(price) {
        const p = parseFloat(price);
        if (!(p > 0)) return null;
        if (p <= 27) return +((p * 0.85) + 2.99).toFixed(2);
        return +(p * 0.85).toFixed(2);
    }

    function temuLmpEntryEffective(entry) {
        if (!entry || entry.ignored) return null;
        const base = parseFloat(entry.price);
        if (!(base > 0)) return null;
        const dRaw = parseFloat(entry.delivery);
        let delivery = (isFinite(dRaw) && dRaw > 0) ? dRaw : 0;
        if (delivery <= 0 && base < 27) delivery = 2.99;
        return { raw: +(base + delivery).toFixed(2) };
    }

    let lmpModalSku = '';
    let lmpSaveTimer = null;
    let lmpSaveInFlight = false;
    let lmpSaveQueued = false;

    function openLmpModal(sku, entries) {
        lmpModalSku = sku || '';
        document.getElementById('lmpModalSku').textContent = lmpModalSku;
        $('#lmpNewPrice').val('');
        $('#lmpNewDelivery').val('');
        $('#lmpNewLink').val('');
        const tbody = $('#lmpEntriesContainer');
        tbody.empty();
        (Array.isArray(entries) ? entries : []).forEach(function(entry) {
            appendLmpTableRow(
                tbody,
                entry.price !== undefined && entry.price !== null ? entry.price : '',
                entry.delivery !== undefined && entry.delivery !== null ? entry.delivery : '',
                entry.link || '',
                !!entry.ignored,
                entry.source_sku || ''
            );
        });
        updateLmpLowestHighlight();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('lmpModal')).show();
    }

    function getLmpRowEffectivePrice(tr) {
        const num = parseFloat($(tr).find('.lmp-price').val());
        if (isNaN(num)) return null;
        let delivery = parseFloat($(tr).find('.lmp-delivery').val());
        if (isNaN(delivery) || delivery < 0) delivery = 0;
        if (delivery <= 0 && num < 27) delivery = 2.99;
        return num + delivery;
    }

    function appendLmpTableRow(tbody, price, delivery, link, ignored, sourceSku) {
        const tr = $('<tr class="lmp-entry-row">' +
            '<td class="lmp-num text-center align-middle"></td>' +
            '<td class="align-middle"><div class="lmp-cell-flex">' +
            '<input type="number" step="0.01" min="0" class="form-control form-control-sm lmp-price border-0 bg-transparent" placeholder="Price">' +
            '<span class="lmp-lowest-badge"></span></div></td>' +
            '<td class="align-middle"><input type="number" step="0.01" min="0" class="form-control form-control-sm lmp-delivery border-0 bg-transparent" placeholder="0.00"></td>' +
            '<td class="align-middle text-center"><span class="lmp-price-d text-muted">—</span></td>' +
            '<td class="align-middle"><div class="lmp-cell-flex">' +
            '<input type="text" class="form-control form-control-sm lmp-link border-0 bg-transparent" placeholder="https://...">' +
            '<a href="#" class="btn btn-sm btn-outline-primary lmp-open-link" target="_blank" rel="noopener" title="Open link"><i class="fas fa-external-link-alt"></i></a></div></td>' +
            '<td class="align-middle text-center"><input type="checkbox" class="form-check-input lmp-ignore-cb" title="Ignore for L1"></td>' +
            '<td class="align-middle text-nowrap"><button type="button" class="btn btn-sm btn-outline-warning lmp-edit-row me-1" title="Edit Price / Delivery / Link"><i class="fas fa-pencil-alt"></i></button>' +
            '<button type="button" class="btn btn-sm btn-outline-danger lmp-remove-row" title="Remove"><i class="fas fa-trash-alt"></i></button></td></tr>');
        tr.find('.lmp-price').val(price !== '' && price != null ? price : '');
        tr.find('.lmp-delivery').val(delivery !== '' && delivery != null ? delivery : '');
        tr.find('.lmp-link').val(link || '');
        tr.data('source-sku', sourceSku || lmpModalSku || '');
        tr.data('ignored', ignored ? 1 : 0);
        if (ignored) {
            tr.addClass('lmp-ignored-row');
            tr.find('.lmp-ignore-cb').prop('checked', true);
        }
        tbody.append(tr);
        updateLmpPriceD(tr);
        renumberLmpRows();
    }

    function updateLmpPriceD(tr) {
        const total = getLmpRowEffectivePrice(tr);
        const $el = $(tr).find('.lmp-price-d');
        if (total === null) $el.text('—').addClass('text-muted');
        else $el.text('$' + Number(total).toFixed(2)).removeClass('text-muted');
    }

    function renumberLmpRows() {
        $('#lmpEntriesContainer .lmp-entry-row').each(function(i) {
            $(this).find('.lmp-num').text(i + 1);
        });
    }

    function updateLmpLowestHighlight() {
        let minVal = null;
        let minTr = null;
        $('#lmpEntriesContainer .lmp-entry-row').each(function() {
            const tr = $(this);
            tr.removeClass('lmp-lowest-row');
            tr.find('.lmp-lowest-badge').empty();
            if (tr.hasClass('lmp-ignored-row') || tr.data('ignored') == 1) return;
            const total = getLmpRowEffectivePrice(tr);
            if (total === null) return;
            if (minVal === null || total < minVal) {
                minVal = total;
                minTr = tr;
            }
        });
        if (minTr) {
            minTr.addClass('lmp-lowest-row');
            minTr.find('.lmp-lowest-badge').html(' <span class="badge bg-info">LOWEST</span>');
        }
    }

    function collectLmpModalEntries() {
        const entries = [];
        $('#lmpEntriesContainer .lmp-entry-row').each(function() {
            const $tr = $(this);
            const price = $tr.find('.lmp-price').val();
            const delivery = $tr.find('.lmp-delivery').val();
            const link = $tr.find('.lmp-link').val();
            if (!price && !link && !delivery) return;
            const deliveryNum = delivery !== '' && delivery != null ? parseFloat(delivery) : 0;
            entries.push({
                price: price ? parseFloat(price) : null,
                delivery: (!isNaN(deliveryNum) && deliveryNum > 0) ? deliveryNum : 0,
                link: link ? String(link).trim() : null,
                ignored: $tr.hasClass('lmp-ignored-row') || $tr.data('ignored') == 1,
                source_sku: $tr.data('source-sku') || lmpModalSku
            });
        });
        return entries;
    }

    function syncLmpModalToTable(entries) {
        if (!table || !lmpModalSku) return;
        // A new LMP changes this SKU's cap, so the memoized value is no longer valid.
        temuClearCapMemo();
        let best = null;
        (entries || []).forEach(function(e) {
            const meta = temuLmpEntryEffective(e);
            if (!meta) return;
            if (!best || meta.raw < best.raw) best = meta;
        });
        const raw = best ? best.raw : null;
        const recovery = raw != null ? temuLmpRecovery(raw) : null;
        let lowestLink = null;
        (entries || []).forEach(function(e) {
            const meta = temuLmpEntryEffective(e);
            if (meta && raw != null && +Number(meta.raw).toFixed(2) === +Number(raw).toFixed(2) && !lowestLink) {
                lowestLink = e.link || null;
            }
        });
        table.getRows().forEach(function(row) {
            const d = row.getData() || {};
            const sku = String(d.sku || d['(Child) sku'] || '');
            if (sku !== String(lmpModalSku)) return;
            const next = {
                lmp_entries: entries,
                lmp_raw: raw,
                lmp: recovery,
                lmp_link: lowestLink,
                nto_use_saved: false
            };
            const cap = typeof temuSpriceCapCompute === 'function'
                ? temuSpriceCapCompute(Object.assign({}, d, next))
                : null;
            if (cap && cap.sprice > 0) {
                next.sprice = cap.sprice;
                next.SPRICE = cap.sprice;
                next.sprice_labels = [];
                next.sprice_lmp_alert = cap.lmpAlert;
                next.s_base_price = temuSBaseFromSprice(cap.sprice) || null;
                next.s_r_price = temuSRPriceFromSprice(cap.sprice) || null;
                const merged = Object.assign({}, d, next);
                const sgpft = temuSgpftPercent(merged);
                const sroi = temuSroiPercent(merged);
                const sgroi = temuSgroiPercent(merged);
                const snpft = temuSnpftPercent(merged);
                const snroi = temuSnroiPercent(merged);
                next.sgpft_percent = sgpft != null ? +sgpft.toFixed(2) : null;
                next.sroi_percent = sroi != null ? +sroi.toFixed(2) : null;
                next.sgroi_percent = sgroi != null ? +sgroi.toFixed(2) : null;
                next.snpft_percent = snpft != null ? +snpft.toFixed(2) : null;
                next.snroi_percent = snroi != null ? +snroi.toFixed(2) : null;
            }
            row.update(next);
            row.reformat();
        });
        if (typeof updateSummary === 'function') updateSummary();
    }

    function saveLmpEntriesNow() {
        if (!lmpModalSku) return;
        if (lmpSaveInFlight) {
            lmpSaveQueued = true;
            return;
        }
        const entries = collectLmpModalEntries();
        lmpSaveInFlight = true;
        $.ajax({
            url: '{{ route("temu.lmp.save") }}',
            method: 'POST',
            contentType: 'application/json',
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            data: JSON.stringify({
                sku: lmpModalSku,
                lmp_entries: entries
            }),
            success: function(response) {
                if (response && response.success) {
                    syncLmpModalToTable(entries);
                } else {
                    showToast((response && (response.message || response.error)) || 'Failed to save LMP', 'error');
                }
            },
            error: function(xhr) {
                const msg = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error)) || 'Failed to save LMP';
                showToast(msg, 'error');
            },
            complete: function() {
                lmpSaveInFlight = false;
                if (lmpSaveQueued) {
                    lmpSaveQueued = false;
                    saveLmpEntriesNow();
                }
            }
        });
    }

    function scheduleLmpAutosave() {
        clearTimeout(lmpSaveTimer);
        lmpSaveTimer = setTimeout(saveLmpEntriesNow, 400);
    }

    function openNewTemutwoEditLinksModal(row) {
        newTemuoneEditLinksRow = row;
        const d = row.getData();
        const sku = d['(Child) sku'] || d.sku || '';
        document.getElementById('newTemuoneEditLinksSku').textContent = sku;
        document.getElementById('newTemuoneSellerLinkInput').value = d['S Link'] || '';
        document.getElementById('newTemuoneBuyerLinkInput').value = d['B Link'] || '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('newTemuoneEditLinksModal')).show();
    }

    let blueTriangleFilterActive = false;
    let lmpCapFilterActive = false;
    let zeroSoldFilterActive = false;
    let moreSoldFilterActive = false;
    let priceLt80LmpFilterActive = false;
    let missingLmpFilterActive = false;
    let lmpAlertFilterActive = false;

    // Same LMP basis /temu2-decrease passes in: lmp is the recovery price, lmp_raw the landed one.
    function temuBadgeLmpValue(row) {
        return parseFloat(row && (row.lmp_price || row.lmp || row.LMP)) || 0;
    }

    function temuLmpEntryIgnored(entry) {
        if (!entry) return false;
        const v = entry.ignored;
        if (v === true || v === 1 || v === '1') return true;
        if (typeof v === 'string') {
            return ['true', 'yes', 'on'].indexOf(v.toLowerCase().trim()) !== -1;
        }
        return false;
    }

    function temuHasLmp(row) {
        if (!row || row.is_parent_summary) return false;
        if (Array.isArray(row.lmp_entries) && row.lmp_entries.length) {
            for (let i = 0; i < row.lmp_entries.length; i++) {
                const e = row.lmp_entries[i] || {};
                if (temuLmpEntryIgnored(e)) continue;
                const p = parseFloat(e.total_price != null ? e.total_price : (e.price != null ? e.price : e.lmp));
                if (isFinite(p) && p > 0) return true;
            }
            return false;
        }
        const raw = parseFloat(row.lmp_raw != null ? row.lmp_raw : (row.lmp_price != null ? row.lmp_price : row.lmp));
        return isFinite(raw) && raw > 0;
    }

    function temuIsMissingLmp(row) {
        if (!row || row.is_parent_summary) return false;
        if (!((parseFloat(row.INV) || 0) > 0)) return false;
        return !temuHasLmp(row);
    }

    function temuHasLmpAlert(row) {
        if (!row || row.is_parent_summary) return false;
        if (!((parseFloat(row.INV) || 0) > 0)) return false;
        return typeof ntoRowLmpAlertPrc === 'function' && ntoRowLmpAlertPrc(row) != null;
    }

    function temuHasPriceLt80Lmp(row) {
        return !!(window.PriceLt80LmpBadge
            && PriceLt80LmpBadge.hasPurpleTriangle(row, 'temu_price'));
    }

    function temuHasLmpCap(row) {
        const cap = temuSpriceCapResult(row);
        if (!cap || !(cap.sprice > 0)) return false;
        return !!cap.lmpAlert;
    }

    /** Blue triangle: INV > 0 and S PRC differs from the live T Price (same as Amazon). */
    function temuHasBlueTriangle(row) {
        if (!(parseFloat(row && row.INV) > 0)) return false;
        const sprice = temuDisplayedSprice(row);
        const live = parseFloat(row && (row.temu_price || row.t_price)) || 0;
        return sprice > 0 && live > 0 && Math.round(sprice * 100) !== Math.round(live * 100);
    }
    window.temuHasBlueTriangle = temuHasBlueTriangle;

    const NTO_PUSH_SPRICE_URL = '/channel-push-sprice/newtemutwo';
    const NTO_PUSH_SPRICE_LIVE = @json(!empty($newtemutwoPushSpriceLive));
    const NTO_PUSH_SPRICE_CHUNK = 200;
    let ntoPushSpricePollTimer = null;
    let ntoPushSpriceExpecting = false;
    let ntoPushSpriceLastToastKey = '';

    function ntoPushCsrf() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }
    function setNtoPushSpriceProgress(opts) {
        opts = opts || {};
        const $pill = $('#nto-reload-push-progress');
        if (!$pill.length) return;
        const total = Number(opts.total) || 0;
        const done = Number(opts.done) || 0;
        const ok = Number(opts.ok) || 0;
        const fail = Number(opts.fail) || 0;
        const active = !!opts.active;
        const pct = (opts.pct != null)
            ? Math.min(100, Number(opts.pct) || 0)
            : (total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0);
        const finished = !active && total > 0 && (done >= total || pct >= 100);

        $pill.toggleClass('is-busy', !!active);
        $pill.toggleClass('is-done', !!(finished || (!active && pct >= 100)));
        $pill.toggleClass('is-fail', fail > 0);
        $('#nto-reload-push-progress-pct').text(pct + '%');
        $('#nto-reload-push-progress-bar').css('width', pct + '%');

        let msg = opts.msg || '';
        if (!msg && total) {
            msg = done + '/' + total + ' jobs · ' + ok + ' ok'
                + (fail ? (' · ' + fail + ' failed') : '');
        }
        $('#nto-reload-push-progress-msg').text(msg || 'Ready');

        if (finished) {
            clearTimeout(setNtoPushSpriceProgress._hideTimer);
            setNtoPushSpriceProgress._hideTimer = setTimeout(function() {
                if (!$pill.hasClass('is-done')) return;
                $pill.removeClass('is-busy is-done is-fail');
                $('#nto-reload-push-progress-bar').css('width', '0%');
                $('#nto-reload-push-progress-pct').text('0%');
                $('#nto-reload-push-progress-msg').text('Ready');
            }, 8000);
        }
    }
    @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'nto'])
    @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
    function ntoRowSku(d) {
        return String((d && (d['(Child) sku'] || d.SKU || d.sku)) || '').trim();
    }
    /** Promo base = S PRC (the Promo Price) as a Temu base: S R Prc, − $2.99 under $30. Sent as the Temu promotion price. */
    function ntoRowPromoBase(d) {
        if (!d || d.is_parent_summary) return 0;
        const sku = ntoRowSku(d);
        if (!sku || sku.toUpperCase().indexOf('PARENT') === 0) return 0;
        const sprice = typeof temuDisplayedSprice === 'function' ? temuDisplayedSprice(d) : 0;
        return typeof temuSBaseFromSprice === 'function' ? temuSBaseFromSprice(sprice) : 0;
    }
    /** Full (regular) price base = Std Price as a Temu base. Used by the promotion check, not the Push column. */
    function ntoRowSBase(d) {
        if (!d || d.is_parent_summary) return 0;
        const sku = ntoRowSku(d);
        if (!sku || sku.toUpperCase().indexOf('PARENT') === 0) return 0;
        const std = temuParseMoney(d.STANDARD_PRICE != null ? d.STANDARD_PRICE : d.standard_price);
        return (std > 0 && typeof temuSBaseFromSprice === 'function') ? temuSBaseFromSprice(std) : 0;
    }
    /** Price the Push column sends: the S Promo Base Prc cell. */
    function ntoRowPushPrice(d) {
        const n = typeof ntoRowSPromoBasePrc === 'function' ? ntoRowSPromoBasePrc(d) : null;
        return (n != null && n > 0) ? n : 0;
    }
    function ntoMoneyEq(a, b) {
        return Math.round((Number(a) || 0) * 100) === Math.round((Number(b) || 0) * 100);
    }
    function ntoRowPushState(d) {
        if (!d || d.is_parent_summary) return '';
        const queued = String(d.nto_push_status || '');
        if (queued === 'pushing') return 'pushing';
        if (queued === 'error') return 'error';
        const sBase = ntoRowPushPrice(d);
        const pushed = parseFloat(d.nto_pushed_base);
        if (sBase > 0 && pushed > 0 && ntoMoneyEq(sBase, pushed)) return 'pushed';
        return '';
    }
    function ntoPushCellHtml(d) {
        const sBase = ntoRowPushPrice(d);
        if (!(sBase > 0)) return '';
        const sku = ntoRowSku(d);
        const esc = String(sku).replace(/"/g, '&quot;');
        const state = ntoRowPushState(d);
        if (state === 'pushing') {
            return '<i class="fas fa-spinner fa-spin" style="color:#ffc107;" title="Pushing S Promo Base Prc $'
                + sBase.toFixed(2) + '…"></i>';
        }
        if (state === 'pushed') {
            const when = d.nto_pushed_at ? String(d.nto_pushed_at) : '';
            const tip = 'Pushed S Promo Base Prc $' + sBase.toFixed(2)
                + (when ? ' at ' + when : '');
            return '<i class="fa-solid fa-check-double nto-push-ok" title="'
                + tip.replace(/"/g, '&quot;') + '"></i>';
        }
        if (state === 'error') {
            return '<button type="button" class="nto-push-single-btn" data-sku="' + esc
                + '" data-price="' + sBase + '" title="Push failed — click to retry S Promo Base Prc $' + sBase.toFixed(2) + '">'
                + '<i class="fas fa-times nto-push-fail"></i></button>';
        }
        return '<button type="button" class="nto-push-single-btn" data-sku="' + esc
            + '" data-price="' + sBase + '" title="Push S Promo Base Prc $' + sBase.toFixed(2)
            + ' — or all checked SKUs"><i class="fas fa-upload"></i></button>';
    }
    function ntoPatchPushRows(skus, patch) {
        if (!table || typeof table.getRows !== 'function' || !skus || !skus.length) return;
        const want = {};
        skus.forEach(function(sku) { want[String(sku).toUpperCase()] = true; });
        table.getRows().forEach(function(row) {
            const d = row.getData() || {};
            if (!want[ntoRowSku(d).toUpperCase()]) return;
            row.update(patch);
            try { row.reformat(); } catch (e) { /* ignore */ }
        });
    }
    function ntoApplyPushTaskResults(tasks) {
        if (!table || typeof table.getRows !== 'function' || !Array.isArray(tasks)) return;
        const bySku = {};
        tasks.forEach(function(task) {
            const sku = String((task && task.sku) || '').trim();
            if (sku) bySku[sku.toUpperCase()] = task;
        });
        table.getRows().forEach(function(row) {
            const d = row.getData() || {};
            const task = bySku[ntoRowSku(d).toUpperCase()];
            if (!task) return;
            const st = String(task.status || '');
            const price = parseFloat(task.price) || 0;
            const next = {};
            if (st === 'ok' || st === 'pushed') {
                next.nto_push_status = 'pushed';
                if (price > 0) next.nto_pushed_base = +price.toFixed(2);
                next.nto_pushed_at = new Date().toISOString().slice(0, 19).replace('T', ' ');
            } else if (st === 'pushing') {
                next.nto_push_status = 'pushing';
            } else if (st === 'failed' || st === 'error') {
                next.nto_push_status = 'error';
            }
            if (Object.keys(next).length) {
                row.update(next);
                try { row.reformat(); } catch (e) { /* ignore */ }
            }
        });
    }
    function collectNtoPushItemsFromRows(rows) {
        const seen = {};
        const items = [];
        (rows || []).forEach(function(d) {
            if (!d) return;
            const sku = ntoRowSku(d);
            const key = sku.toUpperCase();
            if (!sku || seen[key] || key.indexOf('PARENT') === 0) return;
            const base = ntoRowPushPrice(d);
            if (!(base > 0)) return;
            seen[key] = true;
            items.push({ sku: sku, price: base });
        });
        return items;
    }
    function collectNtoSelectedPushItems() {
        if (typeof table === 'undefined' || !table || typeof table.getSelectedData !== 'function') return [];
        return collectNtoPushItemsFromRows(table.getSelectedData() || []);
    }
    function stopNtoPushSpricePoll() {
        if (ntoPushSpricePollTimer) {
            clearInterval(ntoPushSpricePollTimer);
            ntoPushSpricePollTimer = null;
        }
        ntoPushStartedAt = 0;
    }
    let ntoPushPollFails = 0;
    let ntoPushStartedAt = 0;
    const NTO_PUSH_SPINNER_MAX_MS = 3 * 60 * 1000;
    /**
     * A row can only keep the spinner while a push job is really running. Anything still "pushing" after the job
     * finished (or the status call keeps failing) is settled here so it never spins forever.
     * outcome: 'ok' = job finished with no failures, 'error' = failed or unknown.
     */
    function ntoSettleStuckPushing(outcome) {
        if (!table || typeof table.getRows !== 'function') return;
        table.getRows().forEach(function(row) {
            const d = row.getData() || {};
            if (String(d.nto_push_status || '') !== 'pushing') return;
            const next = {};
            if (outcome === 'ok') {
                const price = ntoRowPushPrice(d);
                next.nto_push_status = 'pushed';
                if (price > 0) next.nto_pushed_base = +price.toFixed(2);
                next.nto_pushed_at = new Date().toISOString().slice(0, 19).replace('T', ' ');
            } else {
                next.nto_push_status = 'error';
            }
            row.update(next);
            try { row.reformat(); } catch (e) { /* ignore */ }
        });
    }
    function pollNtoPushSpriceStatus() {
        $.ajax({
            url: NTO_PUSH_SPRICE_URL + '/status',
            method: 'GET',
            headers: { 'Accept': 'application/json' },
            timeout: 20000,
        }).fail(function() {
            ntoPushPollFails++;
            const tooLong = ntoPushStartedAt > 0 && (Date.now() - ntoPushStartedAt) > NTO_PUSH_SPINNER_MAX_MS;
            if (ntoPushPollFails >= 3 || tooLong) {
                stopNtoPushSpricePoll();
                ntoSettleStuckPushing('error');
                setNtoPushSpriceProgress({ active: false, done: 0, total: 0, pct: 0, msg: 'Push status unavailable' });
                showToast('Push status could not be read (server error). Reload the page to check what was pushed.', 'error');
            }
        }).done(function(resp) {
            ntoPushPollFails = 0;
            if (!resp) return;
            const elapsed = ntoPushStartedAt > 0 ? (Date.now() - ntoPushStartedAt) : 0;
            if ((resp.active && elapsed > NTO_PUSH_SPINNER_MAX_MS * 3)
                || (!resp.active && elapsed > NTO_PUSH_SPINNER_MAX_MS)) {
                stopNtoPushSpricePoll();
                ntoSettleStuckPushing('error');
                setNtoPushSpriceProgress({ active: false, done: 0, total: 0, pct: 0, msg: 'Ready' });
                return;
            }
            if (ntoPushSpriceExpecting && !resp.active && !(Number(resp.total) > 0)) {
                return;
            }
            const active = !!resp.active;
            setNtoPushSpriceProgress({
                active: active,
                done: Number(resp.done_count) || 0,
                total: Number(resp.total) || 0,
                ok: Number(resp.ok_count) || 0,
                fail: Number(resp.fail_count) || 0,
                pct: Number(resp.pct) || 0,
                msg: active ? '' : (resp.message || ''),
            });
            if (Array.isArray(resp.tasks) && resp.tasks.length) {
                ntoApplyPushTaskResults(resp.tasks);
            }
            if (!active) {
                stopNtoPushSpricePoll();
                // Rows the task list did not settle (no task for them, or an old job) must not keep spinning.
                ntoSettleStuckPushing(
                    (Number(resp.total) || 0) > 0 && !(Number(resp.fail_count) || 0) && (Number(resp.ok_count) || 0) > 0
                        ? 'ok' : 'error'
                );
                const jobStatus = resp.job && resp.job.status ? String(resp.job.status) : '';
                const toastKey = jobStatus + '|' + resp.ok_count + '|' + resp.fail_count + '|' + resp.total;
                if (toastKey !== ntoPushSpriceLastToastKey && (Number(resp.total) || 0) > 0) {
                    ntoPushSpriceLastToastKey = toastKey;
                    showToast(
                        resp.message || ('S Base Prc: ' + (resp.ok_count || 0) + ' ok'),
                        (Number(resp.fail_count) || 0) && !(Number(resp.ok_count) || 0) ? 'error' : 'success'
                    );
                }
                // Follow-up of a push a person started: apply the promotion for the SKUs just pushed.
                if (typeof ntoApplyPromotions === 'function') setTimeout(function() { ntoApplyPromotions({ manual: true }); }, 2500);
            }
        });
    }
    function startNtoPushSpricePoll() {
        stopNtoPushSpricePoll();
        ntoPushPollFails = 0;
        if (!ntoPushStartedAt) ntoPushStartedAt = Date.now();
        ntoPushSpricePollTimer = setInterval(pollNtoPushSpriceStatus, 1500);
        pollNtoPushSpriceStatus();
    }
    function postNtoPushSpriceItems(items) {
        if (!items || !items.length) return $.Deferred().resolve(null).promise();
        setNtoPushSpriceProgress({
            active: true,
            done: 0,
            total: items.length,
            ok: 0,
            fail: 0,
            pct: 0,
        });
        return $.ajax({
            url: NTO_PUSH_SPRICE_URL,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': ntoPushCsrf(), 'Accept': 'application/json' },
            data: { _token: ntoPushCsrf(), items: items },
            timeout: 60000,
        }).done(function(resp) {
            ntoPushSpriceExpecting = false;
            startNtoPushSpricePoll();
            if (resp) {
                setNtoPushSpriceProgress({
                    active: !!resp.active,
                    done: Number(resp.done_count) || 0,
                    total: Number(resp.total) || items.length,
                    ok: Number(resp.ok_count) || 0,
                    fail: Number(resp.fail_count) || 0,
                    pct: Number(resp.pct) || 0,
                });
            }
        }).fail(function(xhr) {
            ntoPushSpriceExpecting = false;
            showToast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not queue blue-triangle prices', 'error');
            setNtoPushSpriceProgress({
                active: false,
                done: 0,
                total: items.length,
                pct: 0,
                msg: 'Queue failed',
            });
        });
    }
    function queueNtoPushSpriceItems(items, opts) {
        opts = opts || {};
        if (!NTO_PUSH_SPRICE_LIVE) {
            if (!opts.silent) {
                showToast('Live S Promo Base Prc push is disabled on this environment', 'error');
            }
            return;
        }
        if (!items || !items.length) return;
        ntoPushSpriceExpecting = true;
        if (!opts.silent) {
            setNtoPushSpriceProgress({
                active: true,
                done: 0,
                total: items.length,
                ok: 0,
                fail: 0,
                pct: 0,
            });
        }
        let i = 0;
        function nextChunk() {
            if (i >= items.length) return;
            const chunk = items.slice(i, i + NTO_PUSH_SPRICE_CHUNK);
            i += chunk.length;
            postNtoPushSpriceItems(chunk).always(nextChunk);
        }
        nextChunk();
    }
    function cancelNtoPushSpriceJob() {
        $.ajax({
            url: NTO_PUSH_SPRICE_URL + '/cancel',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': ntoPushCsrf(), 'Accept': 'application/json' },
            data: { _token: ntoPushCsrf() },
        }).done(function(resp) {
            showToast((resp && resp.message) || 'Price push cancelled', 'success');
            pollNtoPushSpriceStatus();
        }).fail(function(xhr) {
            showToast((xhr.responseJSON && xhr.responseJSON.message) || 'Cancel failed', 'error');
        });
    }
    // ---- Temu 2 Promotion API (PM column) -------------------------------------------------
    // PM = Sum disc. Sum disc 2 → promotion 2%. Promotion is always ON: every SKU with a Sum disc is enrolled. Nothing is applied on page load (manual-push only, same as Temu 1).
    const NTO_PROMO_PUSH_URL = '/new-temu2-promotion-push';
    const NTO_PROMO_SETTING_URL = '/new-temu2-promotion-setting';
    const NTO_PROMO_CHUNK = 10;
    const NTO_PROMO_FAIL_KEY = 'nt2PromoFailed';
    const NTO_PROMO_FAIL_TTL_MS = 6 * 60 * 60 * 1000;
    // Temu 2 is manual-push only (same as Temu 1): no Auto-push switch, nothing runs on page load.
    const ntoAutoPaused = true;
    let ntoPromoBusy = false;

    /** PM = Sum disc of the row (child SKUs with stock only). */
    function ntoRowPm(d) {
        if (!d || d.is_parent_summary) return 0;
        const sku = ntoRowSku(d);
        if (!sku || sku.toUpperCase().indexOf('PARENT') === 0) return 0;
        if (typeof chStdSumDisc !== 'function') return 0;
        const n = Number(chStdSumDisc(d)) || 0;
        return n > 0 ? +n.toFixed(2) : 0;
    }
    /** Disc $ = Std Price × Disc % (Disc % = Sum disc = PM). */
    function ntoRowDiscAmt(d) {
        const pm = ntoRowPm(d);
        const std = parseFloat(d && d.STANDARD_PRICE) || 0;
        if (!(pm > 0) || !(std > 0)) return 0;
        return +(std * pm / 100).toFixed(2);
    }
    /** 12% $ = Temu Price × 12%. */
    function ntoRowTwelvePct(d) {
        const t = parseFloat(d && d.t_price) || 0;
        return t > 0 ? +(t * 0.12).toFixed(2) : 0;
    }
    /** Price After Discount = Std Price − 12% $ − Disc $. Child SKUs with a Std Price only. */
    function ntoRowPriceAfterDisc(d) {
        if (!d || d.is_parent_summary) return null;
        const sku = ntoRowSku(d);
        if (!sku || sku.toUpperCase().indexOf('PARENT') === 0) return null;
        const std = temuParseMoney(d.STANDARD_PRICE != null ? d.STANDARD_PRICE : d.standard_price);
        if (!(std > 0)) return null;
        return +(std - ntoRowTwelvePct(d) - ntoRowDiscAmt(d)).toFixed(2);
    }
    /** Ship Disc = $2.99 when Price After Discount is $30 or less, otherwise 0. */
    function ntoRowShipDisc(d) {
        const p = ntoRowPriceAfterDisc(d);
        if (p == null) return null;
        return p <= 30 ? 2.99 : 0;
    }
    /** Promo Base Prc = Price After Discount − Ship Disc. */
    function ntoRowPromoBasePrc(d) {
        const p = ntoRowPriceAfterDisc(d);
        if (p == null) return null;
        return +(p - (ntoRowShipDisc(d) || 0)).toFixed(2);
    }
    /** Std Prc for the S breakup. Same STANDARD_PRICE as the Std Price column. */
    function ntoRowSpriceStart(d) {
        if (!d || d.is_parent_summary) return null;
        const sku = ntoRowSku(d);
        if (!sku || sku.toUpperCase().indexOf('PARENT') === 0) return null;
        const std = temuParseMoney(d.STANDARD_PRICE != null ? d.STANDARD_PRICE : d.standard_price);
        return std > 0 ? +Number(std).toFixed(2) : null;
    }
    /** S 12% $ = Std Prc × 12%. */
    function ntoRowSTwelvePct(d) {
        const s = ntoRowSpriceStart(d);
        return s > 0 ? +(s * 0.12).toFixed(2) : 0;
    }
    /**
     * Highest S Promo Prc the SNROI Cap allows. Solves the SNROI% column for the price:
     *   SNROI = ((S Promo Prc × 0.95 − Temu Ship − LP) − Std Prc × Ads%) / LP × 100
     * so S Promo Prc = (LP × (1 + target/100) + Ship + Std × Ads%) / 0.95, rounded down to the cent.
     * Null when the SKU's Dil slab has no cap (or LP is missing). Same math as NewTemutwoSprcDilAutoPushService.
     */
    function ntoRowSnroiCapPrc(d) {
        if (typeof window.chStdSnroiCapTarget !== 'function') return null;
        const std = ntoRowSpriceStart(d);
        const lp = parseFloat(d && d.lp) || 0;
        if (!(std > 0) || !(lp > 0)) return null;
        const target = window.chStdSnroiCapTarget(d);
        if (target == null) return null;
        const ship = parseFloat(d && d.temu_ship) || 0;
        const adsFrac = (typeof temuAdsPercentForNet === 'function' ? temuAdsPercentForNet() : 0) / 100;
        const cap = Math.floor((((lp * (1 + target / 100)) + ship + (std * adsFrac)) / 0.95) * 100 + 0.00001) / 100;
        return cap > 0 ? cap : null;
    }
    /**
     * S Disc $ = Std Prc × Disc % (Disc % = Sum disc = PM).
     * SNROI Cap (same as Amazon): when the SKU's Dil slab has a Target SNROI %, S Promo Prc is the price that lands on that
     * target and the Dil / Age / CVR ... discounts are not used. Std Prc less S 12% $ is the highest it can be, so a target
     * that needs more than that holds there with no discount.
     */
    /** The Sprc Dil switch is ON: S Promo Prc comes from the Sprc Dil Target SNROI, not from Std prc vs dil. */
    function ntoDilRuleOn() {
        return typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'dil';
    }
    /** Target SNROI% for the row: its Dil slab (INV > 0 child SKUs) plus the CVR up / down overlay. Null when none. */
    /**
     * A SKU under clearance (Inv days clearance = YES): only the Clearance Target NROI% (last row of the Sprc Dil modal) prices it,
     * in Std prc vs dil and Sprc Dil alike. No slab, CVR, Diff, discount or LMP rule applies. The server saves the price;
     * this keeps the S Promo chain on the page in step with it. The shared hover reads the flag.
     */
    window.NTO_CLEARANCE_NROI_PRICED = true;
    function ntoIsClearance(d) {
        return !!d && !d.is_parent_summary && typeof window.chStdIsClearance === 'function' && !!window.chStdIsClearance(d);
    }
    function ntoRowSprcDilTarget(d) {
        if (ntoIsClearance(d)) {
            if (typeof ebayDgIsChild !== 'function' || !ebayDgIsChild(d) || !(ebayDgInv(d) > 0)) return null;
            const c = typeof window.ebayClearanceNroiValue === 'function' ? window.ebayClearanceNroiValue() : null;
            return (c != null && isFinite(Number(c))) ? Number(c) : null;
        }
        if (typeof ebayDilGroiResolve !== 'function' || typeof ebayDilGroiApplyCvrAdj !== 'function'
            || typeof ebayDgIsChild !== 'function' || typeof ebayDgInv !== 'function') return null;
        return ntoDilMemo(d, 'target', function() {
            if (!d || d.is_parent_summary || !ebayDgIsChild(d) || !(ebayDgInv(d) > 0)) return null;
            const dil = ebayDgDil(d);
            const rule = ebayDilGroiMatch(dil) || ebayDilGroiResolve(dil);
            if (!rule) return null;
            const t = Number(ebayDilGroiApplyCvrAdj(rule.groi, d));
            return isFinite(t) ? t : null;
        });
    }
    /**
     * S Promo Prc that lands exactly on the Sprc Dil Target SNROI (Temu formula, same as the SNROI% column):
     *   SNROI = ((S Promo Prc × 0.95 − Temu Ship − LP) − Std Prc × Ads%) / LP × 100
     *   S Promo Prc = (LP × (1 + target/100) + Ship + Std × Ads%) / 0.95, rounded to the nearest cent (same as Amazon).
     */
    function ntoRowDilTargetPrc(d) {
        return ntoDilMemo(d, ntoIsClearance(d) ? 'prcClr' : 'prc', function() {
            const target = ntoRowSprcDilTarget(d);
            if (target == null) return null;
            const std = ntoRowSpriceStart(d);
            const lp = parseFloat(d && d.lp) || 0;
            if (!(std > 0) || !(lp > 0)) return null;
            const ship = parseFloat(d && d.temu_ship) || 0;
            const adsFrac = (typeof temuAdsPercentForNet === 'function' ? temuAdsPercentForNet() : 0) / 100;
            const prc = Math.round(((((lp * (1 + target / 100)) + ship + (std * adsFrac)) / 0.95) * 100) - 0.00001) / 100;
            return prc > 0 ? prc : null;
        });
    }
    function ntoRowSDiscAmt(d) {
        const s = ntoRowSpriceStart(d);
        if (!(s > 0)) return 0;
        if (ntoDilRuleOn() || ntoIsClearance(d)) {
            // Same as Amazon: with Sprc Dil ON the Std prc vs dil discounts are not used. The target price replaces them.
            // Std Prc less S 12% $ is the most it can be, so a target that needs more holds there with no discount.
            const dilPrc = ntoRowDilTargetPrc(d);
            if (dilPrc == null) return 0;
            const maxPromoDil = s - ntoRowSTwelvePct(d);
            return dilPrc >= maxPromoDil ? 0 : +(maxPromoDil - dilPrc).toFixed(2);
        }
        const pm = ntoRowPm(d);
        let amt = pm > 0 ? +(s * pm / 100).toFixed(2) : 0;
        const capPrc = ntoRowSnroiCapPrc(d);
        if (capPrc != null) {
            // Same as Amazon: the capped price replaces the discount price. Std Prc less S 12% $ is the most it can be.
            const maxPromo = s - ntoRowSTwelvePct(d);
            amt = capPrc >= maxPromo ? 0 : +(maxPromo - capPrc).toFixed(2);
        }
        return amt;
    }
    /** S Promo Prc before the LMP alert overwrite: Std Prc − S 12% $ − S Disc $. */
    function ntoRowSPromoPrcBase(d) {
        const s = ntoRowSpriceStart(d);
        if (s == null) return null;
        return +(s - ntoRowSTwelvePct(d) - ntoRowSDiscAmt(d)).toFixed(2);
    }
    /** Same as Amazon (AMZ_DIL_LMP_REDUCE_PCT): when the price reaches LMP it lands on LMP × 0.98. */
    const NTO_LMP_REDUCE_PCT = 3;
    /** Same as eBay: the LMP reduce % follows the SKU's Dil band set in the Sprc Dil modal (LMP cap table; default 2%). */
    function ntoLmpReducePct(d) {
        const n = (typeof window.ebayLmpReducePctForRow === 'function') ? Number(window.ebayLmpReducePctForRow(d)) : NaN;
        return isFinite(n) && n >= 0 ? n : NTO_LMP_REDUCE_PCT;
    }
    /** Diff rule (same as eBay 1): Diff = (Std Prc − Price) / Price above 20% adds +10 to the Target SNROI. Price = Temu Price. */
    window.ebayDiffStdPrice = function(d) { return (typeof ntoRowSpriceStart === 'function' ? ntoRowSpriceStart(d) : null) || parseFloat(d && d.STANDARD_PRICE) || 0; };
    window.ebayDiffLivePrice = function(d) { return parseFloat(d && d.t_price) || 0; };
    /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
    function ntoDiffCfgNow() {
        const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
        return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
    }
    /** Std Diff % = (Std Prc - Temu Price) / Temu Price x 100, same as /amazon-tabulator-view. null when either is missing or on a parent row. */
    function ntoStdPrcDiffPct(d) {
        if (!d || (typeof chPromoIsChildRow === 'function' && !chPromoIsChildRow(d))) return null;
        const std = window.ebayDiffStdPrice(d);
        const price = window.ebayDiffLivePrice(d);
        if (!(std > 0) || !(price > 0)) return null;
        return ((std - price) / price) * 100;
    }
    /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
    function ntoRenderStdPrcDiff(el, d) {
        const pct = ntoStdPrcDiffPct(d);
        let html = '';
        let bg = '';
        let color = '';
        if (pct !== null) {
            if (pct > ntoDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
    /**
     * LMP Alert Prc = LMP × (1 − x%), x from the Dil band (default 2% = LMP × 0.98). Same rule as Amazon (amazonShouldCapSpriceToLmp / amazonCapSpriceToLmp):
     * it applies when the base S Promo Prc is at or above LMP, and SNROI at LMP is at least 20%
     * (Temu take-home 0.95: (LMP × 0.95 − Temu Ship − LP) / LP). Otherwise blank, S Promo Prc stays as calculated.
     */
    function ntoRowLmpAlertPrc(d) {
        if (ntoIsClearance(d)) return null;
        const promo = ntoRowSPromoPrcBase(d);
        const lmp = typeof temuLmpRefPrice === 'function' ? temuLmpRefPrice(d) : 0;
        if (promo == null || !(lmp > 0) || promo + 0.0001 < lmp) return null;
        const lp = parseFloat(d && d.lp) || 0;
        if (lp > 0) {
            const ship = parseFloat(d && d.temu_ship) || 0;
            const sgroiAtLmp = ((lmp * 0.95 - ship - lp) / lp) * 100;
            if (sgroiAtLmp < 20) return null;
        }
        return +(lmp * (1 - ntoLmpReducePct(d) / 100)).toFixed(2);
    }
    /** Shown S Promo Prc. When the LMP rule applies it is LMP × 0.98 (the LMP Alert Prc), as on Amazon. */
    function ntoRowSPriceAfterDisc(d) {
        const base = ntoRowSPromoPrcBase(d);
        if (base == null) return null;
        const alert = ntoRowLmpAlertPrc(d);
        if (alert == null) return base;
        return alert;
    }
    /** S Ship Disc = $2.99 when S Price After Discount is $30 or less, otherwise 0. */
    function ntoRowSShipDisc(d) {
        const p = ntoRowSPriceAfterDisc(d);
        if (p == null) return null;
        return p <= 30 ? 2.99 : 0;
    }
    /** S Promo Base Prc = S Price After Discount − S Ship Disc. */
    function ntoRowSPromoBasePrc(d) {
        const p = ntoRowSPriceAfterDisc(d);
        if (p == null) return null;
        return +(p - (ntoRowSShipDisc(d) || 0)).toFixed(2);
    }
    function ntoRowPmApplied(d) {
        const n = Number(d && d.pm_applied_pct) || 0;
        return n > 0 ? n : 0;
    }
    function ntoRowPmIsApplied(d) {
        const pm = ntoRowPm(d);
        const applied = ntoRowPmApplied(d);
        if (!(pm > 0 && applied > 0 && Math.abs(applied - pm) < 0.01)) return false;
        // S PRC (the promo price) changed since the promotion was sent → send it again.
        const promoBase = ntoRowPromoBase(d);
        const appliedPrice = Number(d && d.pm_applied_price) || 0;
        if (promoBase > 0 && appliedPrice > 0 && !ntoMoneyEq(promoBase, appliedPrice)) return false;
        return true;
    }
    function ntoPmCellHtml(d) {
        const pm = ntoRowPm(d);
        if (!(pm > 0)) return '<span style="color:#adb5bd;font-weight:600;">—</span>';
        const shown = Math.round(pm * 10) / 10;
        const esc = function(s) { return String(s || '').replace(/"/g, '&quot;'); };
        if (d.pm_push_status === 'pushing') {
            return '<i class="fas fa-spinner fa-spin" style="color:#ffc107;" title="Applying ' + shown + '% promotion…"></i>';
        }
        if (d.pm_push_status === 'error') {
            return '<span style="color:#dc3545;font-weight:700;" title="' + esc('Promotion failed: ' + (d.pm_error || 'unknown error')) + '">'
                + shown + ' <i class="fas fa-times"></i></span>';
        }
        if (ntoRowPmIsApplied(d)) {
            const when = d.pm_applied_at ? (' at ' + d.pm_applied_at) : '';
            const act = d.pm_activity_id ? (' · activity ' + d.pm_activity_id) : '';
            return '<span style="color:#15803d;font-weight:700;" title="' + esc('Promotion ' + shown + '% applied (= Sum disc)' + when + act) + '">'
                + shown + ' <i class="fa-solid fa-check-double"></i></span>';
        }
        const applied = ntoRowPmApplied(d);
        if (ntoRowPushState(d) !== 'pushed') {
            return '<span style="color:#b45309;font-weight:700;" title="' + esc('Promotion ' + shown + '% waits until the full price (Std base) is pushed to Temu.') + '">' + shown + '</span>';
        }
        return '<span style="color:#0f172a;font-weight:700;" title="' + esc('Promotion ' + shown + '% waiting to be applied (= Sum disc)'
            + (applied > 0 ? (' · last applied ' + applied + '%') : '')) + '">' + shown + '</span>';
    }
    // Eligibility = Temu lists the goods as a candidate for the promotion activity.
    // state: null = not loaded / Temu unavailable, otherwise { goods: {goodsId: {allowed, skus}}, activity_id, activity_name }
    let ntoPromoEligibility = null;
    let ntoPromoEligibilityError = '';
    function ntoRowPromoEligible(d) {
        // true = eligible, false = not eligible, null = unknown (not loaded yet / Temu unreachable)
        if (!d || d.is_parent_summary) return null;
        if (!ntoPromoEligibility || !ntoPromoEligibility.goods) return null;
        const gid = String(d.temu_goods_id || '');
        if (!gid) return false;
        const g = ntoPromoEligibility.goods[gid];
        return !!(g && g.allowed);
    }
    function ntoPromoEligibleHtml(d) {
        if (!d || d.is_parent_summary) return '';
        const sku = ntoRowSku(d);
        if (!sku || sku.toUpperCase().indexOf('PARENT') === 0) return '';
        const esc = function(t) { return String(t || '').replace(/"/g, '&quot;'); };
        const el = ntoRowPromoEligible(d);
        if (el === null) {
            const why = ntoPromoEligibilityError || 'Eligibility not loaded yet.';
            return '<span style="color:#94a3b8;font-weight:600;" title="' + esc(why) + '">—</span>';
        }
        const act = ntoPromoEligibility.activity_name
            ? (ntoPromoEligibility.activity_name + ' (' + ntoPromoEligibility.activity_id + ')')
            : String(ntoPromoEligibility.activity_id || '');
        if (el) {
            const g = ntoPromoEligibility.goods[String(d.temu_goods_id)] || {};
            const rec = Number((g.skus || {})[String(d.temu_sku_id || '')]) || 0;
            const base = Number(d.base_price) || 0;
            let tip = 'Eligible — Temu lists this goods as a candidate for ' + act + '.';
            if (rec > 0) {
                tip += ' Temu recommended promotion price $' + rec.toFixed(2)
                    + (base > 0 ? (' (' + (Math.round((1 - rec / base) * 1000) / 10) + '% off base $' + base.toFixed(2) + ')') : '') + '.';
            }
            return '<span style="color:#15803d;font-weight:700;" title="' + esc(tip) + '"><i class="fas fa-check-circle"></i> Eligible</span>';
        }
        return '<span style="color:#dc3545;font-weight:700;" title="'
            + esc('Not eligible — this goods is not on Temu\'s candidate list for ' + act + '. A promotion would be rejected.')
            + '"><i class="fas fa-times-circle"></i> NE</span>';
    }
    function loadNtoPromoEligibility(refresh) {
        return $.ajax({
            url: '/new-temu2-promotion-eligibility' + (refresh ? '?refresh=1' : ''),
            method: 'GET',
            headers: { 'Accept': 'application/json' },
            timeout: 120000,
        }).done(function(resp) {
            if (resp && resp.success && resp.goods) {
                ntoPromoEligibility = resp;
                ntoPromoEligibilityError = '';
            } else {
                ntoPromoEligibility = null;
                ntoPromoEligibilityError = (resp && resp.message) || 'Could not load Temu eligibility.';
            }
        }).fail(function(xhr) {
            ntoPromoEligibility = null;
            ntoPromoEligibilityError = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not load Temu eligibility.';
        }).always(function() {
            if (typeof table !== 'undefined' && table && typeof table.getRows === 'function') {
                try { table.getRows().forEach(function(r) { r.reformat(); }); } catch (e) { /* ignore */ }
            }
        });
    }
    function ntoPromoFailedMap() {
        try { return JSON.parse(localStorage.getItem(NTO_PROMO_FAIL_KEY) || '{}') || {}; } catch (e) { return {}; }
    }
    function ntoPromoRememberFailure(sku, pct, on) {
        try {
            const map = ntoPromoFailedMap();
            const key = String(sku).toUpperCase();
            if (on) map[key] = { pct: pct, t: Date.now() };
            else delete map[key];
            localStorage.setItem(NTO_PROMO_FAIL_KEY, JSON.stringify(map));
        } catch (e) { /* storage unavailable */ }
    }
    /**
     * With the switch ON the server saves S PRC = Std price (or the LMP cap of it). Until it has,
     * the saved S PRC is still Std − Sum disc and a promotion on top would discount twice.
     */
    function ntoPromoSpriceReady(d) {
        const sp = ntoSavedSprice(d);
        if (!(sp > 0)) return false;
        const std = temuParseMoney(d.STANDARD_PRICE != null ? d.STANDARD_PRICE : d.standard_price);
        if (!(std > 0)) return false;
        if (sp >= std - 0.01) return true;
        const lmp = temuLmpRefPrice(d);
        return lmp > 0 && Math.abs(sp - lmp) < 0.01;
    }
    /** The server re-saves S PRC in the background after a switch flip; reload the rows as it lands. */
    function ntoReloadAfterRecompute() {
        [20000, 60000, 120000, 240000].forEach(function(ms) {
            setTimeout(function() {
                if (typeof table !== 'undefined' && table && typeof table.setData === 'function') {
                    table.setData('{{ route("newtemutwo.data.json") }}');
                }
            }, ms);
        });
    }
    /** Rows whose Sum disc differs from what Temu was last given. */
    function collectNtoPromotionItems(opts) {
        opts = opts || {};
        const failed = opts.manual ? {} : ntoPromoFailedMap();
        const seen = {};
        const items = [];
        if (typeof table === 'undefined' || !table || typeof table.getRows !== 'function') return items;
        table.getRows().forEach(function(row) {
            const d = row.getData() || {};
            const sku = ntoRowSku(d);
            const key = sku.toUpperCase();
            if (!sku || seen[key]) return;
            const pm = ntoRowPm(d);
            if (!(pm > 0) || pm >= 100) return;
            if (!((parseFloat(d.INV) || 0) >= 1)) return;
            if (ntoRowPmIsApplied(d)) return;
            // The promotion sits on the pushed Std price, so the S Base push has to be done first.
            if (ntoRowPushState(d) !== 'pushed') return;
            // S PRC is the Promo Price (saved by the server). It has to be a real discount under the Std (full) price.
            const promoBase = ntoRowPromoBase(d);
            const fullBase = ntoRowSBase(d);
            if (!(promoBase > 0) || !(fullBase > 0) || promoBase >= fullBase - 0.001) return;
            // Temu would reject a goods that is not on its candidate list, so don't call it.
            if (ntoRowPromoEligible(d) === false) return;
            const f = failed[key];
            if (f && Math.abs((Number(f.pct) || 0) - pm) < 0.01 && (Date.now() - (Number(f.t) || 0)) < NTO_PROMO_FAIL_TTL_MS) return;
            seen[key] = true;
            // The promotion price is S PRC (Promo Price). The server turns it into the Temu promo base.
            let sp = 0;
            try { sp = Number(temuDisplayedSprice(d)) || 0; } catch (e) { sp = 0; }
            const stdPrice = temuParseMoney(d.STANDARD_PRICE != null ? d.STANDARD_PRICE : d.standard_price);
            items.push({ sku: sku, pct: pm, std: stdPrice > 0 ? +stdPrice.toFixed(2) : 0, sprice: sp > 0 ? +sp.toFixed(2) : 0 });
        });
        return items;
    }
    function ntoApplyPromotions(opts) {
        opts = opts || {};
        if (ntoPromoBusy) return;
        // Paused: no automatic promotion pushes. A person clicking (opts.manual) still goes through.
        if (ntoAutoPaused && !opts.manual) return;
        const items = collectNtoPromotionItems(opts);
        if (!items.length) {
            if (opts.manual) showToast('Promotion: every SKU already has its Sum disc applied.', 'success');
            return;
        }
        ntoPromoBusy = true;
        ntoPatchPushRows(items.map(function(i) { return i.sku; }), { pm_push_status: 'pushing', pm_error: null });
        showToast('Promotion: applying Sum disc to ' + items.length + ' SKU(s)…', 'info');
        let i = 0, ok = 0, fail = 0, lastError = '';
        function finish() {
            ntoPromoBusy = false;
            showToast(
                'Promotion: ' + ok + ' applied' + (fail ? (', ' + fail + ' failed' + (lastError ? (' — ' + lastError) : '')) : ''),
                fail && !ok ? 'error' : 'success'
            );
        }
        function failChunk(chunk, message, remember) {
            if (remember !== false) chunk.forEach(function(it) { ntoPromoRememberFailure(it.sku, it.pct, true); });
            ntoPatchPushRows(chunk.map(function(c) { return c.sku; }), { pm_push_status: 'error', pm_error: message });
            fail += chunk.length;
            lastError = message;
        }
        function next() {
            if (i >= items.length) {
                if (i < items.length) {
                    ntoPatchPushRows(items.slice(i).map(function(it) { return it.sku; }), { pm_push_status: null });
                }
                return finish();
            }
            const chunk = items.slice(i, i + NTO_PROMO_CHUNK);
            i += chunk.length;
            $.ajax({
                url: NTO_PROMO_PUSH_URL,
                method: 'POST',
                contentType: 'application/json',
                dataType: 'json',
                headers: { 'X-CSRF-TOKEN': ntoPushCsrf(), 'Accept': 'application/json' },
                data: JSON.stringify({ items: chunk, manual: opts.manual ? 1 : 0 }),
                timeout: 180000,
            }).done(function(resp) {
                const byKey = {};
                ((resp && resp.results) || []).forEach(function(r) { byKey[String(r.sku).toUpperCase()] = r; });
                chunk.forEach(function(it) {
                    const r = byKey[String(it.sku).toUpperCase()];
                    if (r && r.status === 'ok') {
                        ok++;
                        ntoPromoRememberFailure(it.sku, it.pct, false);
                        ntoPatchPushRows([it.sku], {
                            pm_applied_pct: Number(r.pct) || it.pct,
                            pm_applied_price: Number(r.price) || null,
                            pm_applied_at: r.applied_at || '',
                            pm_activity_id: r.activity_id || null,
                            pm_push_status: null,
                            pm_error: null,
                        });
                    } else {
                        failChunk([it], (r && r.message) || 'No result returned');
                    }
                });
                next();
            }).fail(function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Promotion request failed';
                const blocked = xhr.status === 409 || xhr.status === 502;
                failChunk(chunk, msg, !blocked);
                // Auto-push paused (409) or no open Temu activity (502): the rest would fail the same way.
                if (blocked) {
                    ntoPatchPushRows(items.slice(i).map(function(it) { return it.sku; }), { pm_push_status: null });
                    i = items.length;
                }
                next();
            });
        }
        next();
    }
    window.ntoApplyPromotions = ntoApplyPromotions;
    function initNtoPromotionUi() {
        // Eligibility only (PM column display). Promotions are applied by hand, never on page load.
        loadNtoPromoEligibility(false);
    }
    function initNtoReloadPushUi() {
        $('#nto-reload-push-progress-cancel').off('click.ntoReload').on('click.ntoReload', function(e) {
            e.preventDefault();
            cancelNtoPushSpriceJob();
        });
        $(document).off('click.ntoSinglePush', '.nto-push-single-btn').on('click.ntoSinglePush', '.nto-push-single-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const $btn = $(this).closest('.nto-push-single-btn');
            if ($btn.prop('disabled') || $btn.hasClass('is-busy')) return;
            const selected = collectNtoSelectedPushItems();
            if (selected.length) {
                ntoPatchPushRows(selected.map(function(i) { return i.sku; }), { nto_push_status: 'pushing' });
                queueNtoPushSpriceItems(selected);
                showToast('Queued S Promo Base Prc for ' + selected.length + ' selected SKU(s)', 'success');
                return;
            }
            const sku = String($btn.attr('data-sku') || '').trim();
            if (!sku) return;
            let rowData = null;
            if (typeof table !== 'undefined' && table && typeof table.getRows === 'function') {
                table.getRows().some(function(row) {
                    const d = row.getData();
                    if (ntoRowSku(d).toUpperCase() === sku.toUpperCase()) {
                        rowData = d;
                        return true;
                    }
                    return false;
                });
            }
            const base = rowData ? ntoRowPushPrice(rowData) : (parseFloat($btn.attr('data-price')) || 0);
            if (!(base > 0)) {
                showToast('No S Promo Base Prc to push for ' + sku, 'error');
                return;
            }
            ntoPatchPushRows([sku], { nto_push_status: 'pushing' });
            queueNtoPushSpriceItems([{ sku: sku, price: base }]);
        });
        if (NTO_PUSH_SPRICE_LIVE) {
            $.ajax({
                url: NTO_PUSH_SPRICE_URL + '/status',
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                timeout: 15000,
            }).done(function(resp) {
                if (resp && resp.active) startNtoPushSpricePoll();
                else if (resp && Number(resp.total) > 0) {
                    setNtoPushSpriceProgress({
                        active: false,
                        done: Number(resp.done_count) || 0,
                        total: Number(resp.total) || 0,
                        ok: Number(resp.ok_count) || 0,
                        fail: Number(resp.fail_count) || 0,
                        pct: Number(resp.pct) || 0,
                        msg: resp.message || '',
                    });
                }
            });
        }
    }

    function syncBadgeOutlines() {
        const pairs = [
            ['#zero-sold-count-badge', zeroSoldFilterActive],
            ['#more-sold-count-badge', moreSoldFilterActive],
            ['#newtemutwo-blue-triangle-badge', blueTriangleFilterActive],
            ['#newtemutwo-missing-lmp-badge', missingLmpFilterActive],
            ['#newtemutwo-lmp-alert-badge', lmpAlertFilterActive]
        ];
        pairs.forEach(function(p) {
            $(p[0]).css('box-shadow', p[1] ? '0 0 0 3px rgba(13,110,253,0.55)' : 'none');
        });
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.setOutline(
                document.getElementById('newtemutwo-price-lt80-lmp-badge'), priceLt80LmpFilterActive
            );
        }
    }

    function ntoSummaryRows() {
        if (!table || typeof table.getData !== 'function') return [];
        const active = table.getData('active');
        if (Array.isArray(active) && active.length) return active;
        const all = table.getData();
        return Array.isArray(all) ? all : [];
    }

    function ntoBadgeInt(n) {
        const v = Math.round(Number(n) || 0);
        return (v === 0 ? 0 : v).toLocaleString();
    }

    function ntoRowViews(row) {
        const n = parseInt(row && row.views, 10);
        return (isFinite(n) && n > 0) ? n : 0;
    }

    function ntoParentKey(row) {
        const parent = String((row && (row.Parent || row.parent)) || '').replace(/^PARENT\s+/i, '').trim();
        const sku = String((row && (row.sku || row['(Child) sku'])) || '').trim();
        return (parent || sku).toUpperCase();
    }

    /**
     * Views are Goods ID level (variants of one listing share the same clicks), so each Goods ID counts once.
     * Same as /temu2-decrease. A Parent can hold several listings, so counting once per Parent under-counts Views
     * and pushes CVR too high. Rows with no Goods ID add their own Views.
     */
    function ntoViewsForBadge(rows) {
        const byGoods = {};
        let noGoods = 0;
        (rows || []).forEach(function(row) {
            if (!row || row.is_parent_summary) return;
            const v = ntoRowViews(row);
            const gid = String((row.temu_goods_id != null ? row.temu_goods_id : row.goods_id) || '').trim();
            if (gid === '') {
                noGoods += v;
                return;
            }
            if (!(gid in byGoods) || v > byGoods[gid]) byGoods[gid] = v;
        });
        let total = noGoods;
        Object.keys(byGoods).forEach(function(k) { total += byGoods[k]; });
        return total;
    }

    /** Badge row — all totals follow the filters currently applied to the table. */
    function updateSummary() {
        try { if (window.chClr) chClr.refresh(); } catch (e) { /* ignore */ }
        if (!table) return;
        const rows = ntoSummaryRows();

        let rowsCount = 0;
        let zeroSold = 0;
        let moreSold = 0;
        let totalL30 = 0;
        let totalViews = 0;
        let gpftSum = 0;
        let gpftBase = 0;
        let gpftLp = 0;
        let blueTriangle = 0;
        rows.forEach(function(row) {
            rowsCount++;
            const inv = parseFloat(row.INV) || 0;
            const l30 = parseInt(row.temu_l30, 10) || 0;
            const lp = parseFloat(row.lp) || 0;
            const tPrice = parseFloat(row.t_price) || 0;

            totalL30 += l30;
            if (inv > 0 && l30 === 0) zeroSold++;
            if (inv > 0 && l30 > 0) moreSold++;

            const gpft = temuGpftDollars(row);
            if (gpft != null && tPrice > 0) {
                gpftSum += gpft;
                gpftBase += tPrice;
                gpftLp += lp;
            }

            if (temuHasBlueTriangle(row)) blueTriangle++;
        });

        totalViews = ntoViewsForBadge(rows);
        const cvr = totalViews > 0 ? (totalL30 / totalViews) * 100 : 0;
        const gpftPct = gpftBase > 0 ? (gpftSum / gpftBase) * 100 : 0;
        const groiPct = gpftLp > 0 ? (gpftSum / gpftLp) * 100 : 0;
        $('#rows-count-badge').text('Rows: ' + rowsCount.toLocaleString());
        $('#zero-sold-count-badge').text('0 Sold: ' + zeroSold.toLocaleString());
        $('#more-sold-count-badge').text('> 0 Sold: ' + moreSold.toLocaleString());
        $('#total-l30-badge').text('L30: ' + ntoBadgeInt(totalL30));
        $('#total-views-badge').text('Views: ' + ntoBadgeInt(totalViews));
        $('#avg-cvr-badge').text('CVR: ' + cvr.toFixed(1) + '%');
        $('#avg-gpft-badge').text('GPFT: ' + Math.round(gpftPct) + '%');
        $('#avg-groi-badge').text('GROI: ' + Math.round(groiPct) + '%');
        $('#newtemutwo-blue-triangle-badge').html(
            '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangle.toLocaleString()
        );
        // Counted over the whole dataset, not the filtered view — same as /temu2-decrease.
        const allRows = table.getData();
        ntoRefreshLmpAlertBadge(true);
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.update('#newtemutwo-price-lt80-lmp-badge', allRows, '', 'temu_price');
        }
        let missingLmp = 0;
        (allRows || []).forEach(function(row) {
            if (temuIsMissingLmp(row)) missingLmp++;
        });
        const missingEl = $('#newtemutwo-missing-lmp-badge');
        missingEl.text('M LMP: ' + missingLmp.toLocaleString());
        missingEl.css({
            'background-color': missingLmp === 0 ? '#28a745' : '#dc3545',
            color: '#fff',
            'font-weight': '700'
        });
        syncBadgeOutlines();
    
        if (window.AnalyticsDilBadge) {
            var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
            AnalyticsDilBadge.paintFromRows(__dilRows);
        }
    }
    window.updateSummary = updateSummary;

    /**
     * Red alert badge = rows showing in the grid that have a LMP Alert Prc, INV > 0.
     * The alert depends on Sum disc, so it is only counted once the discount rules are loaded; counting
     * earlier gives a bigger number (every discount is 0). Safe to call often: it is independent of updateSummary.
     */
    let ntoLmpAlertReadyFallback = false;
    let ntoLmpAlertTimer = null;
    function ntoLmpAlertRulesReady() {
        if (ntoLmpAlertReadyFallback) return true;
        return (typeof chStdAutoApplied === 'undefined') || chStdAutoApplied === true;
    }
    function ntoRefreshLmpAlertBadge(now) {
        if (!now) {
            clearTimeout(ntoLmpAlertTimer);
            ntoLmpAlertTimer = setTimeout(function() { ntoRefreshLmpAlertBadge(true); }, 120);
            return;
        }
        try {
            if (!table || typeof table.getData !== 'function') return;
            const $badge = $('#newtemutwo-lmp-alert-badge');
            if (!ntoLmpAlertRulesReady()) {
                $badge.html('<i class="fas fa-exclamation-triangle"></i> …');
                return;
            }
            let rows = [];
            try { rows = table.getData('active') || []; } catch (e) { rows = []; }
            let count = 0;
            rows.forEach(function(row) {
                if (temuHasLmpAlert(row)) count++;
            });
            $badge.html('<i class="fas fa-exclamation-triangle"></i> ' + count.toLocaleString());
        } catch (err) {
            if (window.console && console.warn) console.warn('LMP alert badge', err);
        }
    }
    window.ntoRefreshLmpAlertBadge = ntoRefreshLmpAlertBadge;
    $(document).off('chStd:settled.ntoLmpAlert').on('chStd:settled.ntoLmpAlert', function() {
        // The grid is redrawn right after this event, so count again once it has settled.
        ntoRefreshLmpAlertBadge(true);
        [300, 1200, 3000].forEach(function(ms) { setTimeout(function() { ntoRefreshLmpAlertBadge(true); }, ms); });
        if (typeof updateSummary === 'function') updateSummary();
    });
    // If the rules event never arrives, still show a count instead of staying on "…".
    setTimeout(function() { ntoLmpAlertReadyFallback = true; ntoRefreshLmpAlertBadge(true); }, 8000);

    // Clearance "C" badge: count + click-to-filter (partials/channel-clearance-badge).
    if (window.chClr) chClr.init({ badgeId: 'newtemutwo-clearance-badge', getTable: function() { return table; }, applyFilters: function() { applyFilters(); } });
    function applyFilters() {
        if (!table) return;

        const inventoryFilter = $('#inventory-filter').val();
        const dilFilter = $('#dil-filter').val();
        const cvrFilter = $('#cvr-filter').val();
        const gpftFilter = $('#gpft-filter').val();
        const groiFilter = $('#groi-filter').val();
        const cvrTrendFilter = $('#cvr-trend-filter').val();
        const skuSearch = $('#sku-search').val() || '';
        const parentSearch = $('#parent-search').val() || '';

        table.clearFilter();
        if (window.chClr && chClr.filterOn()) table.addFilter(chClr.filterFn);

        if (inventoryFilter === 'zero') {
            table.addFilter('INV', '=', 0);
        } else if (inventoryFilter === 'more') {
            table.addFilter('INV', '>', 0);
        }

        if (skuSearch) {
            table.addFilter('(Child) sku', 'like', skuSearch);
        }
        if (parentSearch) {
            table.addFilter('Parent', 'like', parentSearch);
        }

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

        if (cvrFilter && cvrFilter !== 'all') {
            table.addFilter(function(data) {
                const cvrRounded = Math.round((parseFloat(data.cvr_percent != null ? data.cvr_percent : data.cvr_30) || 0) * 100) / 100;
                if (cvrFilter === '0-0') return cvrRounded === 0;
                if (cvrFilter === '0-3') return cvrRounded > 0 && cvrRounded <= 3;
                if (cvrFilter === '3-7') return cvrRounded > 3 && cvrRounded <= 7;
                if (cvrFilter === '7-13') return cvrRounded > 7 && cvrRounded <= 13;
                if (cvrFilter === '13plus') return cvrRounded > 13;
                return true;
            });
        }

        if (gpftFilter && gpftFilter !== 'all') {
            table.addFilter(function(data) {
                const gpft = (typeof temuGpftPercent === 'function') ? temuGpftPercent(data) : null;
                const n = (gpft == null || !isFinite(gpft)) ? 0 : gpft;
                if (gpftFilter === 'negative') return n < 0;
                if (gpftFilter === '0-10') return n >= 0 && n < 10;
                if (gpftFilter === '10-20') return n >= 10 && n < 20;
                if (gpftFilter === '20-30') return n >= 20 && n < 30;
                if (gpftFilter === '30-40') return n >= 30 && n < 40;
                if (gpftFilter === '40plus') return n >= 40;
                return true;
            });
        }

        if (groiFilter && groiFilter !== 'all') {
            table.addFilter(function(data) {
                const groi = (typeof temuGroiPercent === 'function') ? temuGroiPercent(data) : null;
                const n = (groi == null || !isFinite(groi)) ? 0 : groi;
                if (groiFilter === 'lt40') return n < 40;
                if (groiFilter === '40-75') return n >= 40 && n < 75;
                if (groiFilter === '75-125') return n >= 75 && n < 125;
                if (groiFilter === 'gt125') return n >= 125;
                return true;
            });
        }

        if (cvrTrendFilter && cvrTrendFilter !== 'all') {
            table.addFilter(function(data) {
                const cvr30 = parseFloat(data.cvr_30 != null ? data.cvr_30 : data.cvr_percent) || 0;
                const cvr60 = parseFloat(data.cvr_60) || 0;
                const tol = (typeof TEMU_CVR_TREND_TOL === 'number') ? TEMU_CVR_TREND_TOL : 0.1;
                if (cvrTrendFilter === 'l60_gt_l30') return cvr60 > cvr30 + tol;
                if (cvrTrendFilter === 'l30_gt_l60') return cvr30 > cvr60 + tol;
                if (cvrTrendFilter === 'equal') return Math.abs(cvr30 - cvr60) <= tol;
                return true;
            });
        }

        if (zeroSoldFilterActive) {
            table.addFilter(function(data) {
                return (parseFloat(data.INV) || 0) > 0 && (parseInt(data.temu_l30, 10) || 0) === 0;
            });
        }
        if (moreSoldFilterActive) {
            table.addFilter(function(data) {
                return (parseFloat(data.INV) || 0) > 0 && (parseInt(data.temu_l30, 10) || 0) > 0;
            });
        }
        if (blueTriangleFilterActive) {
            table.addFilter(function(data) { return temuHasBlueTriangle(data); });
        }
        if (lmpCapFilterActive) {
            table.addFilter(function(data) { return temuHasLmpCap(data); });
        }
        if (priceLt80LmpFilterActive) {
            table.addFilter(function(data) { return temuHasPriceLt80Lmp(data); });
        }
        if (missingLmpFilterActive) {
            table.addFilter(function(data) { return temuIsMissingLmp(data); });
        }
        if (lmpAlertFilterActive) {
            table.addFilter(function(data) { return temuHasLmpAlert(data); });
        }

        updateSummary();
    }

    // Same hide/show + persist as /temu1-data, stored under this page's channel (newtemu2).
    const TABULATOR_COLUMN_CHANNEL = 'newtemutwo';
    const TABULATOR_COLUMN_VISIBILITY_URL = '{{ url("/tabulator-column-visibility") }}';
    const COL_VIS_CATEGORY_KEYS = ['basics', 'pricing', 'discounts', 'advertisement', 'others'];
    const COL_VIS_CATEGORY_LABELS = {
        basics: 'Basics',
        pricing: 'Pricing',
        discounts: 'Discounts',
        advertisement: 'Advertisement',
        others: 'Others'
    };
    const alwaysHiddenColumns = [];

    function classifyTemuoneColumn(field, title) {
        const f = String(field || '');
        // Every discount column goes under one Discounts header.
        if (/^(age|dil|lmp|moq_m|buss|pricing|roi|zero_sold|cvr|review|sum)_discount(_amt)?$|^t_discounts$/i.test(f)) return 'discounts';
        const t = String(title || field || '').replace(/<[^>]*>/g, '');
        const fl = f.toLowerCase();
        const tl = t.toLowerCase();
        if (
            /^(spend|spend_l30|ad_sold_l30|acos_ad|ad_clicks|t_clicks|impressions|ads_percent)$/i.test(f) ||
            /\b(spend|ad\s*sold|acos|ad\s*clicks|impressions|roas|ads\s*%)\b/i.test(tl)
        ) {
            return 'advertisement';
        }
        if (
            /^(_select|parent|\(child\) sku|links_column|inv|inventory|l30|temu_l30|moq|req_m|dil_moq|views|dil%)$/i.test(f) ||
            /\b(sku|links|inv|stock|ovl|dil|temu\s*l\d+|views|parent)\b/i.test(tl)
        ) {
            return 'basics';
        }
        if (
            /^(_push|cvr_percent|cvr_30|cvr_pct|cpn_pct|base_price|r_price|t_price|temu_price|standard_price|lmp_raw|lmp|lmp_alert_prc|sprice|s_twelve|s_disc_amt|s_price_after_disc|s_ship_disc|s_promo_base_prc|s_base_price|s_r_price|profit_percent|roi_percent|sgpft_percent|sroi_percent|sgroi_percent|npft_percent|nroi_percent|snpft_percent|snroi_percent)$/i.test(f) ||
            /\b(cvr|cpn|price|prc|gpft|npft|groi|nroi|lmp|sprc\s*dil|s\s*prc|sgpft|sgroi|snpft|snroi)\b/i.test(tl)
        ) {
            return 'pricing';
        }
        return 'others';
    }

    function enforceAlwaysHiddenColumns() {
        alwaysHiddenColumns.forEach(function(col) {
            try { table.hideColumn(col); } catch (e) {}
        });
    }

    function syncGroupHeaderCheckbox(groupEl) {
        if (!groupEl) return;
        const headerCb = groupEl.querySelector('.col-vis-group-toggle');
        const itemCbs = groupEl.querySelectorAll('.col-vis-item input[type="checkbox"]');
        if (!headerCb || !itemCbs.length) return;
        let checked = 0;
        itemCbs.forEach(function(cb) { if (cb.checked) checked++; });
        headerCb.checked = checked === itemCbs.length;
        headerCb.indeterminate = checked > 0 && checked < itemCbs.length;
    }

    function saveColumnVisibilityToServer() {
        if (!table) return;
        const visibility = {};
        table.getColumns().forEach(function(col) {
            const def = col.getDefinition();
            if (def.field) visibility[def.field] = col.isVisible();
        });
        // The latest choice is the one to re-apply when columns are added after the table is built.
        savedColumnVisibility = Object.assign({}, visibility);
        fetch(TABULATOR_COLUMN_VISIBILITY_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({
                channel: TABULATOR_COLUMN_CHANNEL,
                visibility: visibility,
            }),
        }).then(function(response) {
            if (!response.ok) console.error('Column visibility was not saved (HTTP ' + response.status + ')');
        }).catch(function(err) { console.error('Error saving column visibility:', err); });
    }

    // The saved column choices (field -> shown). Columns the Std prc vs dil partial adds after the table is built
    // (Age / Dil / B / 0 Sold ... Disc) come up visible, so the saved choice is applied again once they exist.
    let savedColumnVisibility = null;
    let savedVisibilityPasses = 0;

    function applySavedColumnVisibility() {
        if (!table || !savedColumnVisibility) return;
        table.getColumns().forEach(function(col) {
            const def = col.getDefinition();
            if (!def.field || !Object.prototype.hasOwnProperty.call(savedColumnVisibility, def.field)) return;
            const want = savedColumnVisibility[def.field] !== false;
            if (col.isVisible() === want) return;
            if (want) col.show();
            else col.hide();
        });
        enforceAlwaysHiddenColumns();
        // Keep the column box in step with what the table shows.
        document.querySelectorAll('#column-dropdown-menu .col-vis-field-toggle').forEach(function(cb) {
            const col = table.getColumn(cb.value);
            if (col) cb.checked = col.isVisible();
        });
        document.querySelectorAll('#column-dropdown-menu .col-vis-group').forEach(syncGroupHeaderCheckbox);
    }

    function scheduleSavedColumnVisibility() {
        if (savedVisibilityPasses >= 3) return;
        savedVisibilityPasses++;
        [200, 1900, 4000].forEach(function(ms) { setTimeout(applySavedColumnVisibility, ms); });
    }

    function applyColumnVisibilityFromServer() {
        if (!table) return;
        fetch(TABULATOR_COLUMN_VISIBILITY_URL + '?channel=' + encodeURIComponent(TABULATOR_COLUMN_CHANNEL), {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function(response) { return response.json(); })
            .then(function(savedVisibility) {
                if (savedVisibility && typeof savedVisibility === 'object' && !Array.isArray(savedVisibility)
                    && savedColumnVisibility === null) {
                    savedColumnVisibility = savedVisibility;
                }
                applySavedColumnVisibility();
                enforceAlwaysHiddenColumns();
                scheduleSavedColumnVisibility();
            })
            .catch(function(err) { console.error('Error applying column visibility:', err); });
    }

    function buildColumnDropdown() {
        const menu = document.getElementById('column-dropdown-menu');
        if (!menu || !table) return;
        menu.innerHTML = '';
        fetch(TABULATOR_COLUMN_VISIBILITY_URL + '?channel=' + encodeURIComponent(TABULATOR_COLUMN_CHANNEL), {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function(response) { return response.json(); })
            .then(function(savedVisibility) {
                const map = (savedVisibility && typeof savedVisibility === 'object') ? savedVisibility : {};
                const showAllLi = document.createElement('li');
                showAllLi.className = 'col-vis-full';
                showAllLi.innerHTML = '<a class="dropdown-item py-1" href="#" id="show-all-columns-btn"><i class="fa fa-eye"></i> Show All</a>';
                menu.appendChild(showAllLi);

                const groupsLi = document.createElement('li');
                groupsLi.className = 'col-vis-full';
                const groupsWrap = document.createElement('div');
                groupsWrap.className = 'col-vis-groups';
                const lists = {};
                const groupEls = {};
                COL_VIS_CATEGORY_KEYS.forEach(function(cat) {
                    const group = document.createElement('div');
                    group.className = 'col-vis-group';
                    group.dataset.category = cat;
                    const titleEl = document.createElement('label');
                    titleEl.className = 'col-vis-group-title';
                    const groupCb = document.createElement('input');
                    groupCb.type = 'checkbox';
                    groupCb.className = 'col-vis-group-toggle';
                    groupCb.dataset.group = cat;
                    groupCb.title = 'Select / deselect all in ' + COL_VIS_CATEGORY_LABELS[cat];
                    titleEl.appendChild(groupCb);
                    titleEl.appendChild(document.createTextNode(COL_VIS_CATEGORY_LABELS[cat]));
                    group.appendChild(titleEl);
                    const list = document.createElement('ul');
                    list.className = 'col-vis-group-list';
                    group.appendChild(list);
                    groupsWrap.appendChild(group);
                    lists[cat] = list;
                    groupEls[cat] = group;
                });

                table.getColumns().forEach(function(col) {
                    const def = col.getDefinition();
                    if (!def.field) return;
                    if (alwaysHiddenColumns.indexOf(def.field) !== -1) return;
                    const rawTitle = def.title || def.field;
                    const title = String(rawTitle).replace(/<[^>]*>/g, '').trim() || def.field;
                    const cat = classifyTemuoneColumn(def.field, title);
                    const li = document.createElement('li');
                    li.className = 'col-vis-item';
                    const label = document.createElement('label');
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.value = def.field;
                    checkbox.className = 'col-vis-field-toggle';
                    checkbox.dataset.group = cat;
                    checkbox.checked = map.hasOwnProperty(def.field) ? (map[def.field] !== false) : col.isVisible();
                    label.appendChild(checkbox);
                    label.appendChild(document.createTextNode(title));
                    label.title = title;
                    li.appendChild(label);
                    lists[cat].appendChild(li);
                });

                COL_VIS_CATEGORY_KEYS.forEach(function(cat) {
                    syncGroupHeaderCheckbox(groupEls[cat]);
                });
                groupsLi.appendChild(groupsWrap);
                menu.appendChild(groupsLi);
            })
            .catch(function(err) { console.error('Error loading column visibility:', err); });
    }

    function temuCsvEscape(v) {
        if (v == null) return '';
        const s = String(v);
        if (/[",\n\r]/.test(s)) return '"' + s.replace(/"/g, '""') + '"';
        return s;
    }

    function ntoRowMoq(d) {
        const n = Number(d && d.moq);
        return isFinite(n) ? n : null;
    }
    /** Req M = MOQ ÷ 4. */
    function ntoRowReqM(d) {
        const moq = ntoRowMoq(d);
        if (moq == null) return null;
        return +(moq / 4).toFixed(2);
    }
    /** Dil MOQ % = OV L30 ÷ Req M. */
    function ntoRowDilMoq(d) {
        const req = ntoRowReqM(d);
        if (!(req > 0)) return null;
        const ov = parseFloat(d && d.L30) || 0;
        return Math.round((ov / req) * 100);
    }
    function temuDownloadSheet(filename) {
        if (!table) return;
        // Every column of the page (shown or hidden): js/tabulator-download-all-columns.js
        const cols = (window.tabDownloadColumns ? window.tabDownloadColumns(table) : table.getColumns().filter(function(col) { return col.isVisible(); })).filter(function(col) {
            const def = col.getDefinition();
            return def.field && def.field !== '_select' && alwaysHiddenColumns.indexOf(def.field) === -1;
        });
        const headers = cols.map(function(col) {
            const def = col.getDefinition();
            return String(def.title || def.field).replace(/<[^>]*>/g, '').trim();
        });
        const rows = table.getData('active') || [];
        const lines = [headers.map(temuCsvEscape).join(',')];
        rows.forEach(function(row) {
            lines.push(cols.map(function(col) {
                const field = col.getDefinition().field;
                let v = row[field];
                if (field === 'links_column') {
                    v = [row['B Link'] || '', row['S Link'] || ''].filter(Boolean).join(' | ');
                } else if (field === 'cpn_pct') {
                    v = temuCpnForRow(row);
                } else if (field === 'sprice') {
                    const std = (typeof ntoRowSpriceStart === 'function') ? ntoRowSpriceStart(row) : 0;
                    v = std > 0 ? std : '';
                } else if (field === 's_twelve') {
                    const amt = ntoRowSTwelvePct(row);
                    v = amt > 0 ? amt : '';
                } else if (field === 's_disc_amt') {
                    const amt = ntoRowSDiscAmt(row);
                    v = amt > 0 ? amt : '';
                } else if (field === 's_price_after_disc') {
                    const amt = ntoRowSPriceAfterDisc(row);
                    v = amt == null ? '' : amt;
                } else if (field === 'lmp_alert_prc') {
                    const amt = ntoRowLmpAlertPrc(row);
                    v = amt == null ? '' : amt;
                } else if (field === 's_ship_disc') {
                    const amt = ntoRowSShipDisc(row);
                    v = amt > 0 ? amt : '';
                } else if (field === 's_promo_base_prc') {
                    const amt = ntoRowSPromoBasePrc(row);
                    v = amt == null ? '' : amt;
                } else if (field === 's_base_price') {
                    const base = (typeof ntoRowPromoBase === 'function') ? ntoRowPromoBase(row) : 0;
                    v = base > 0 ? base : '';
                } else if (field === 's_r_price') {
                    const sprice = (typeof temuDisplayedSprice === 'function') ? temuDisplayedSprice(row) : 0;
                    const sR = (typeof temuSRPriceFromSprice === 'function') ? temuSRPriceFromSprice(sprice) : 0;
                    v = sR > 0 ? sR : '';
                } else if (field === 'req_m') {
                    const n = ntoRowReqM(row);
                    v = n == null ? '' : n;
                } else if (field === 'dil_moq') {
                    const n = ntoRowDilMoq(row);
                    v = n == null ? '' : n;
                } else if (field === 'Dil%') {
                    const inv = parseFloat(row.INV) || 0;
                    const ov = parseFloat(row.L30) || 0;
                    v = inv > 0 ? Math.round((ov / inv) * 100) : 0;
                }
                return temuCsvEscape(v == null ? '' : v);
            }).join(','));
        });
        const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = filename || 'new_temuone_l30.csv';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function() { URL.revokeObjectURL(a.href); }, 1000);
    }

    // Same SKU sequence as Listing Temu: Parent group, then SKU (not A–Z across the catalog).
    function temuListingSkuSequence(a, b) {
        const parentA = String((a && (a.Parent || a.parent)) || '').replace(/^PARENT\s+/i, '').trim();
        const parentB = String((b && (b.Parent || b.parent)) || '').replace(/^PARENT\s+/i, '').trim();
        const parentCmp = parentA.localeCompare(parentB, undefined, { sensitivity: 'base' });
        if (parentCmp !== 0) return parentCmp;
        const skuA = String((a && (a['(Child) sku'] || a.sku)) || '');
        const skuB = String((b && (b['(Child) sku'] || b.sku)) || '');
        return skuA.localeCompare(skuB, undefined, { sensitivity: 'base', numeric: false });
    }

    $(document).ready(function() {
        table = new Tabulator('#new-temu2-table', {
            ajaxURL: '{{ route("newtemutwo.data.json") }}',
            ajaxSorting: false,
            layout: 'fitData',
            layoutColumnsOnNewData: true,
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200],
            paginationCounter: 'rows',
            langs: {
                default: {
                    pagination: {
                        page_size: 'SKU Count'
                    }
                }
            },
            selectableRows: true,
            selectableRowsCheck: function(row) {
                const d = row.getData();
                const sku = ntoRowSku(d);
                return !!(sku && !d.is_parent_summary && sku.toUpperCase().indexOf('PARENT') !== 0);
            },
            ajaxResponse: function(url, params, response) {
                const rows = Array.isArray(response) ? response : [];
                rows.forEach(function(r) {
                    if (!r) return;
                    if (r.Parent && !r.parent) r.parent = r.Parent;
                });
                rows.sort(temuListingSkuSequence);
                return rows;
            },
            columns: [
                {
                    title: '',
                    field: '_select',
                    formatter: 'rowSelection',
                    titleFormatter: 'rowSelection',
                    titleFormatterParams: { rowRange: 'active' },
                    hozAlign: 'center',
                    headerSort: false,
                    frozen: true,
                    width: 36,
                    headerTooltip: 'Select SKUs, then click any upload icon to push S Base Prc for all checked rows'
                },
                {
                    title: 'Parent',
                    field: 'Parent',
                    sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                    headerFilter: 'input',
                    headerFilterPlaceholder: 'Search Parent...',
                    frozen: true,
                    width: 130,
                    tooltip: true,
                    formatter: function(cell) {
                        const value = String(cell.getValue() || '').replace(/^PARENT\s+/i, '').trim();
                        return value || '';
                    }
                },
                {
                    title: 'SKU',
                    field: '(Child) sku',
                    headerFilter: 'input',
                    headerFilterPlaceholder: 'Search SKU...',
                    cssClass: 'text-primary fw-bold',
                    tooltip: false,
                    frozen: true,
                    width: 220,
                    hozAlign: 'left',
                    sorter: function(a, b, aRow, bRow) {
                        return temuListingSkuSequence(aRow.getData(), bRow.getData());
                    },
                    formatter: function(cell) {
                        const sku = cell.getValue() || '';
                        if (!sku) return '';
                        const esc = String(sku).replace(/"/g, '&quot;');
                        return '<span>' + String(sku).replace(/</g, '&lt;') + '</span>'
                            + ' <button type="button" class="btn btn-sm ms-1 copy-sku-btn" data-sku="' + esc
                            + '" title="Copy SKU" style="border:none;background:none;color:#87CEEB;padding:2px 6px;">'
                            + '<i class="fa fa-copy"></i></button>';
                    }
                },
                {
                    title: 'Links',
                    field: 'links_column',
                    accessorDownload: function(value, data) {
                        return [data['B Link'] || '', data['S Link'] || ''].filter(Boolean).join(' | ');
                    },
                    frozen: true,
                    width: 55,
                    hozAlign: 'center',
                    visible: true,
                    headerSort: false,
                    tooltip: 'Double-click to add / edit links',
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const buyerLink = rowData['B Link'] || '';
                        const sellerLink = rowData['S Link'] || '';

                        let html = '<div style="display:flex;flex-direction:column;gap:1px;line-height:1.1;">';
                        if (sellerLink) {
                            html += '<a href="' + String(sellerLink).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" class="text-info" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> S</a>';
                        }
                        if (buyerLink) {
                            html += '<a href="' + String(buyerLink).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" class="text-success" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> B</a>';
                        }
                        if (!sellerLink && !buyerLink) {
                            html += '<span class="text-muted" style="font-size:12px;">-</span>';
                        }
                        html += '</div>';
                        return html;
                    },
                    cellDblClick: function(e, cell) {
                        openNewTemutwoEditLinksModal(cell.getRow());
                    }
                },
                {
                    title: 'INV',
                    field: 'INV',
                    hozAlign: 'center',
                    width: 50,
                    sorter: 'number'
                },
                {
                    title: 'OV L30',
                    field: 'L30',
                    hozAlign: 'center',
                    width: 50,
                    sorter: 'number'
                },
                {
                    title: 'Dil',
                    field: 'Dil%',
                    hozAlign: 'center',
                    sorter: 'number',
                    headerTooltip: 'Dil% = OV L30 ÷ INV. Same Dil the Std prc vs dil Dil Disc uses.',
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const INV = parseFloat(rowData.INV) || 0;
                        const dil = typeof chPromoDil === 'function'
                            ? chPromoDil(rowData)
                            : (INV > 0 ? ((parseFloat(rowData.L30) || 0) / INV) * 100 : 0);

                        if (INV === 0) return '<span style="color: #6c757d;">0%</span>';

                        let color = '';

                        if (dil < 25) color = '#dc3545';
                        else if (dil >= 25 && dil < 50) color = '#28a745';
                        else color = '#e83e8c';

                        return `<span style="color: ${color}; font-weight: 600;">${Math.round(dil)}%</span>`;
                    },
                    width: 50
                },
                {
                    title: 'L30',
                    field: 'temu_l30',
                    hozAlign: 'center',
                    width: 50,
                    sorter: 'number',
                    headerTooltip: 'Temu L30 qty from temu2_orders — same sales table, Pacific L30 window, and SKU match (normalize + no-space) as /temu2-tabulator'
                },
                {
                    title: 'MOQ',
                    field: 'moq',
                    hozAlign: 'center',
                    width: 56,
                    sorter: 'number',
                    headerTooltip: 'MOQ from Forecast Analysis (/forecast.analysis). Approved qty when it is set, otherwise the product master MOQ.',
                    formatter: function(cell) {
                        const raw = cell.getValue();
                        if (raw === null || raw === undefined || raw === '' || !isFinite(Number(raw))) {
                            return '<span style="color: #6c757d;">—</span>';
                        }
                        const n = Number(raw);
                        const shown = Math.abs(n - Math.round(n)) < 0.001 ? String(Math.round(n)) : n.toFixed(2);
                        return '<span style="font-weight: 600;">' + shown + '</span>';
                    }
                },
                {
                    title: 'Req M',
                    field: 'req_m',
                    hozAlign: 'center',
                    width: 56,
                    sorter: function(a, b, aRow, bRow) {
                        const x = ntoRowReqM(aRow.getData() || {});
                        const y = ntoRowReqM(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'Req M = MOQ ÷ 4.',
                    formatter: function(cell) {
                        const n = ntoRowReqM(cell.getRow().getData() || {});
                        if (n == null) return '<span style="color: #6c757d;">—</span>';
                        const shown = Math.abs(n - Math.round(n)) < 0.001 ? String(Math.round(n)) : String(n);
                        const moq = ntoRowMoq(cell.getRow().getData() || {});
                        const tip = 'MOQ ' + moq + ' ÷ 4 = ' + shown;
                        return '<span style="font-weight: 600;" title="' + tip + '">' + shown + '</span>';
                    }
                },
                {
                    title: 'Dil MOQ',
                    field: 'dil_moq',
                    hozAlign: 'center',
                    width: 62,
                    sorter: function(a, b, aRow, bRow) {
                        const x = ntoRowDilMoq(aRow.getData() || {});
                        const y = ntoRowDilMoq(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'Dil MOQ = OV L30 ÷ Req M, as a percent.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const pct = ntoRowDilMoq(row);
                        if (pct == null) return '<span style="color: #6c757d;">—</span>';
                        const ov = parseFloat(row.L30) || 0;
                        const req = ntoRowReqM(row);
                        const tip = 'OV L30 ' + ov + ' ÷ Req M ' + req + ' = ' + pct + '%';
                        return '<span style="font-weight: 600;" title="' + tip + '">' + pct + '%</span>';
                    }
                },
                {
                    title: 'Views',
                    field: 'views',
                    hozAlign: 'center',
                    width: 60,
                    sorter: 'number',
                    headerTooltip: 'Same as New Temu One Views: SUM(temu2_view_data.product_clicks) by Goods ID; Ads API fallback when the sheet has no row',
                    formatter: function(cell) {
                        return ntoBadgeInt(ntoRowViews(cell.getRow().getData()));
                    }
                },
                @include('partials.analytics-sku-reviews-column', ['marketplace' => 'temu2'])
                {
                    title: 'CVR',
                    field: 'cvr_percent',
                    hozAlign: 'center',
                    width: 78,
                    sorter: 'number',
                    headerTooltip: 'CVR = (Temu L30 / Views) × 100 — same as New Temu One. Arrow compares CVR 30 against CVR 60 (prior 30 days), the same up/down rule as the Amazon tabulator. The server S PRC job uses the same trend for the CVR Disc.',
                    formatter: function(cell) {
                        const val = parseFloat(cell.getValue()) || 0;
                        const color = val <= 4 ? '#a00211' : (val > 4 && val <= 7 ? '#ffc107' : (val > 7 && val <= 13 ? '#28a745' : '#e83e8c'));
                        const label = (val > 3.5 ? String(Math.round(val)) : val.toFixed(1)) + '%';
                        const cell1 = '<span style="color: ' + color + '; font-weight: 600;">' + label + '</span>';
                        const row = cell.getRow().getData() || {};
                        if (row.is_parent_summary) return cell1;
                        return cell1 + temuCvrTrendArrowHtml(val, parseFloat(row.cvr_60) || 0);
                    }
                },
                {
                    title: 'Std Price',
                    field: 'STANDARD_PRICE',
                    hozAlign: 'center',
                    width: 70,
                    sorter: 'number',
                    headerTooltip: 'Standard Price — same amazon_data_view.STANDARD_PRICE source as /temu2-decrease',
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue());
                        if (value === null || value === undefined || isNaN(value) || value <= 0) {
                            return '<span style="color: #6c757d;">—</span>';
                        }
                        return '<span style="font-weight: 600;">$' + value.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Std Diff',
                    field: 'std_prc_diff',
                    hozAlign: 'center',
                    width: 62,
                    headerTooltip: 'Std Diff = (Std Prc − Temu Price) / Temu Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target SNROI), red = below −5%, green = the rest.',
                    sorter: tabSortBlankLast(function(d) { return ntoStdPrcDiffPct(d); }),
                    formatter: function(cell) {
                        return ntoRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                    }
                },
                {
                    title: 'B Price',
                    field: 'base_price',
                    hozAlign: 'center',
                    width: 66,
                    sorter: 'number',
                    headerTooltip: 'B Price = the Base Price Temu holds now. Temu Price = (Base + $2.99) ÷ 0.88 when that is under $30, else Base ÷ 0.88.',
                    formatter: function(cell) {
                        const base = parseFloat(cell.getValue()) || 0;
                        if (!(base > 0)) {
                            return '<span style="color: #6c757d;">—</span>';
                        }
                        return '<span style="font-weight: 600;">$' + base.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Temu Price',
                    field: 't_price',
                    hozAlign: 'center',
                    cellMouseEnter: function(e, cell) { temuRuleTipShow('price', cell); },
                    cellMouseLeave: function() { temuRuleTipScheduleHide(); },
                    width: 70,
                    sorter: 'number',
                    headerTooltip: 'Temu Price = the S PRC that gives this base = (Base + $2.99) ÷ 0.88 when that is under $30, else Base ÷ 0.88. Exact inverse of S Base Prc (same as New Temu One).',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const base = parseFloat(row.base_price) || 0;
                        const tPrice = parseFloat(cell.getValue()) || 0;
                        if (!(tPrice > 0) || !(base > 0)) {
                            return '<span style="color: #6c757d;">—</span>';
                        }
                        const withShip = +(base + 2.99).toFixed(2);
                        const tip = withShip < 30
                            ? ('Temu Price = (Base + $2.99) ÷ 0.88 → ($' + base.toFixed(2) + ' + $2.99) ÷ 0.88 = $' + tPrice.toFixed(2))
                            : ('Temu Price = Base ÷ 0.88 → $' + base.toFixed(2) + ' ÷ 0.88 = $' + tPrice.toFixed(2) + ' (S R prc $30 or more, no $2.99)');
                        const live = parseFloat(row.temu_price || tPrice) || tPrice;
                        const lmp = temuBadgeLmpValue(row);
                        const redTri = (window.PriceGtLmpBadge
                            ? PriceGtLmpBadge.triangleHtml(live, lmp) : '');
                        const purpleTri = (window.PriceLt80LmpBadge
                            ? PriceLt80LmpBadge.triangleHtml(live, lmp) : '');
                        return '<span style="font-weight: 600;">$' + tPrice.toFixed(2) + '</span>'
                            + redTri + purpleTri;
                    }
                },
                {
                    title: '12% $',
                    field: 'temu_price_12',
                    hozAlign: 'center',
                    width: 66,
                    sorter: function(a, b, aRow, bRow) {
                        return ((parseFloat((aRow.getData() || {}).t_price) || 0) * 0.12)
                            - ((parseFloat((bRow.getData() || {}).t_price) || 0) * 0.12);
                    },
                    headerTooltip: '12% $ = Temu Price × 12%',
                    formatter: function(cell) {
                        const tPrice = parseFloat((cell.getRow().getData() || {}).t_price) || 0;
                        if (!(tPrice > 0)) return '<span style="color: #6c757d;">—</span>';
                        const amt = +(tPrice * 0.12).toFixed(2);
                        const tip = '12% of Temu Price → $' + tPrice.toFixed(2) + ' × 12% = $' + amt.toFixed(2);
                        return '<span style="font-weight: 600;" title="' + tip + '">$' + amt.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Disc $',
                    field: 'disc_amt',
                    hozAlign: 'center',
                    vertAlign: 'middle',
                    width: 66,
                    headerSort: true,
                    sorter: function(a, b, aRow, bRow) {
                        return ntoRowDiscAmt(aRow.getData() || {}) - ntoRowDiscAmt(bRow.getData() || {});
                    },
                    headerTooltip: 'Disc $ = Std Price × Disc % (Disc % = Sum disc = PM). Promo Price pushed to Temu = (Std × 0.88) − Disc $; Base = Price − $2.99 when Price is under $30.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const amt = ntoRowDiscAmt(row);
                        if (!(amt > 0)) return '<span style="color: #6c757d;">—</span>';
                        const std = parseFloat(row.STANDARD_PRICE) || 0;
                        const pm = ntoRowPm(row);
                        const tip = 'Disc $ = Std Price × Disc % → $' + std.toFixed(2) + ' × ' + pm + '% = $' + amt.toFixed(2);
                        return '<span style="font-weight: 600;" title="' + tip.replace(/"/g, '&quot;') + '">$' + amt.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Price After Discount',
                    field: 'price_after_disc',
                    hozAlign: 'center',
                    width: 80,
                    sorter: function(a, b, aRow, bRow) {
                        const x = ntoRowPriceAfterDisc(aRow.getData() || {});
                        const y = ntoRowPriceAfterDisc(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'Price After Discount = Std Price − 12% $ − Disc $.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const p = ntoRowPriceAfterDisc(row);
                        if (p == null) return '<span style="color: #6c757d;">—</span>';
                        const std = temuParseMoney(row.STANDARD_PRICE != null ? row.STANDARD_PRICE : row.standard_price);
                        const tip = 'Std $' + std.toFixed(2) + ' − 12% $' + ntoRowTwelvePct(row).toFixed(2)
                            + ' − Disc $' + ntoRowDiscAmt(row).toFixed(2) + ' = $' + p.toFixed(2);
                        return '<span style="font-weight: 600;" title="' + tip + '">$' + p.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Ship Disc',
                    field: 'ship_disc',
                    hozAlign: 'center',
                    width: 66,
                    sorter: function(a, b, aRow, bRow) {
                        const x = ntoRowShipDisc(aRow.getData() || {});
                        const y = ntoRowShipDisc(bRow.getData() || {});
                        return (x == null ? -1 : x) - (y == null ? -1 : y);
                    },
                    headerTooltip: 'Ship Disc = $2.99 when Price After Discount is $30 or less. Otherwise blank.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = ntoRowShipDisc(row);
                        if (!(v > 0)) return '<span style="color: #6c757d;">—</span>';
                        const p = ntoRowPriceAfterDisc(row);
                        const tip = 'Price After Discount $' + p.toFixed(2) + ' ≤ $30 → Ship Disc $' + v.toFixed(2);
                        return '<span style="font-weight: 600;" title="' + tip + '">$' + v.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Promo Base Prc',
                    field: 'promo_base_prc',
                    hozAlign: 'center',
                    width: 80,
                    sorter: function(a, b, aRow, bRow) {
                        const x = ntoRowPromoBasePrc(aRow.getData() || {});
                        const y = ntoRowPromoBasePrc(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'Promo Base Prc = Price After Discount − Ship Disc.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = ntoRowPromoBasePrc(row);
                        if (v == null) return '<span style="color: #6c757d;">—</span>';
                        const tip = 'Price After Discount $' + ntoRowPriceAfterDisc(row).toFixed(2)
                            + ' − Ship Disc $' + (ntoRowShipDisc(row) || 0).toFixed(2) + ' = $' + v.toFixed(2);
                        return '<span style="font-weight: 600;" title="' + tip + '">$' + v.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'LP',
                    field: 'lp',
                    hozAlign: 'center',
                    width: 60,
                    sorter: 'number',
                    headerTooltip: 'LP from Product Master.',
                    formatter: function(cell) {
                        const v = parseFloat(cell.getValue());
                        if (!(v > 0)) return '<span style="color: #6c757d;">—</span>';
                        return '<span style="font-weight: 600;">$' + v.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Temu Ship',
                    field: 'temu_ship',
                    hozAlign: 'center',
                    width: 70,
                    sorter: 'number',
                    headerTooltip: 'Temu Ship from Product Master.',
                    formatter: function(cell) {
                        const v = parseFloat(cell.getValue());
                        if (!(v > 0)) return '<span style="color: #6c757d;">—</span>';
                        return '<span style="font-weight: 600;">$' + v.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Pft $',
                    field: 'pft_dollars',
                    hozAlign: 'center',
                    width: 66,
                    sorter: function(a, b, aRow, bRow) {
                        const x = temuGpftDollars(aRow.getData() || {});
                        const y = temuGpftDollars(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'Pft $ = Gpft $ = (recovery of the live base × Temu margin) − Temu Ship − LP. Recovery = Base + $2.99 when under $30, else Base. Same as New Temu One.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = temuGpftDollars(row);
                        if (v == null) return '<span style="color: #6c757d;">—</span>';
                        const pad = ntoRowPriceAfterDisc(row);
                        const tip = '($' + pad.toFixed(2) + ' × ' + Math.round(temuRowMargin(row) * 100) + '%) − Ship $'
                            + (parseFloat(row.temu_ship) || 0).toFixed(2) + ' − LP $' + (parseFloat(row.lp) || 0).toFixed(2)
                            + ' = $' + v.toFixed(2);
                        const color = v < 0 ? '#dc3545' : '#198754';
                        return '<span style="font-weight: 600; color: ' + color + ';" title="' + tip + '">$' + v.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'PM',
                    field: 'pm_discount',
                    hozAlign: 'center',
                    vertAlign: 'middle',
                    width: 58,
                    headerSort: true,
                    sorter: function(a, b, aRow, bRow) {
                        return ntoRowPm(aRow.getData() || {}) - ntoRowPm(bRow.getData() || {});
                    },
                    headerTooltip: 'PM = Promotion % sent to the Temu 2 Promotion API. Same as Sum disc (Sum disc 2 → promotion 2). Green with a double tick = applied on Temu. Black/orange = waiting to be applied (auto-push paused or S Base Prc not pushed yet).',
                    formatter: function(cell) {
                        return ntoPmCellHtml(cell.getRow().getData() || {});
                    }
                },
                {
                    title: 'GROI%',
                    field: 'roi_percent',
                    hozAlign: 'center',
                    width: 60,
                    sorter: function(a, b, aRow, bRow) {
                        const x = temuGroiPercent(aRow.getData() || {});
                        const y = temuGroiPercent(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'GROI% = Gpft ÷ LP. Gpft = (recovery of the live base × Temu margin) − Temu Ship − LP. Same as New Temu One.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const value = temuGroiPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const gpft = temuGpftDollars(row);
                        const tip = 'Gpft $' + gpft.toFixed(2)
                            + ' ÷ LP $' + (parseFloat(row.lp) || 0).toFixed(2)
                            + ' (margin ' + Math.round(temuRowMargin(row) * 100) + '%)';
                        return temuPercentCell(value, 'roi', tip);
                    }
                },
                {
                    title: 'GPFT%',
                    field: 'profit_percent',
                    hozAlign: 'center',
                    width: 60,
                    sorter: function(a, b, aRow, bRow) {
                        const x = temuGpftPercent(aRow.getData() || {});
                        const y = temuGpftPercent(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'GPFT% = Gpft ÷ Price (recovery ÷ 0.88). Gpft = (recovery of the live base × Temu margin) − Temu Ship − LP. Same as New Temu One.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const value = temuGpftPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const gpft = temuGpftDollars(row);
                        const tip = 'Gpft $' + gpft.toFixed(2)
                            + ' ÷ Price $' + temuPriceBasis(row).toFixed(2)
                            + ' (margin ' + Math.round(temuRowMargin(row) * 100) + '%)';
                        return temuPercentCell(value, 'pft', tip);
                    }
                },
                {
                    title: 'GNROI%',
                    field: 'nroi_percent',
                    hozAlign: 'center',
                    width: 60,
                    sorter: function(a, b, aRow, bRow) {
                        const x = temuNroiPercent(aRow.getData() || {});
                        const y = temuNroiPercent(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'GNROI% = GNPFT ÷ LP. GNPFT = Gpft − (Price × Ads%). Same as New Temu One.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const value = temuNroiPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const npft = temuNpftDollars(row);
                        const tip = 'GNPFT $' + npft.toFixed(2)
                            + ' ÷ LP $' + (parseFloat(row.lp) || 0).toFixed(2)
                            + ' (Ads ' + temuAdsPercentForNet().toFixed(2) + '%)';
                        return temuPercentCell(value, 'roi', tip);
                    }
                },
                {
                    title: 'GNPFT%',
                    field: 'npft_percent',
                    hozAlign: 'center',
                    width: 60,
                    sorter: function(a, b, aRow, bRow) {
                        const x = temuNpftPercent(aRow.getData() || {});
                        const y = temuNpftPercent(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'GNPFT% = GNPFT ÷ Price. GNPFT = Gpft − (Price × Ads%). Ads% is the channel Ads badge. Same as New Temu One.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const value = temuNpftPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const npft = temuNpftDollars(row);
                        const tip = 'GNPFT $' + npft.toFixed(2)
                            + ' ÷ Price $' + temuPriceBasis(row).toFixed(2)
                            + ' (Ads ' + temuAdsPercentForNet().toFixed(2) + '%)';
                        return temuPercentCell(value, 'pft', tip);
                    }
                },
                {
                    title: 'LMP',
                    field: 'lmp_raw',
                    hozAlign: 'center',
                    width: 88,
                    sorter: 'number',
                    headerTooltip: 'Lowest LMP from the modal: Price + Delivery (Del $2.99 when Price < $27). Same as Temu 2.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const raw = parseFloat(cell.getValue());
                        const displayVal = raw > 0 ? raw : null;
                        const display = displayVal != null
                            ? (displayVal % 1 === 0 ? displayVal.toLocaleString() : displayVal.toFixed(2))
                            : '-';
                        const sku = String(row.sku || row['(Child) sku'] || '').replace(/"/g, '&quot;');
                        const count = Array.isArray(row.lmp_entries) ? row.lmp_entries.length : 0;
                        const title = count > 0
                            ? ('Lowest LMP $' + (displayVal != null ? Number(displayVal).toFixed(2) : '-') + ' (' + count + ' entries) - click to edit')
                            : 'Click to add LMP';
                        return '<span class="lmp-display" title="' + title.replace(/"/g, '&quot;') + '">'
                            + (display !== '-' ? display : '<span style="color: #999;">-</span>')
                            + '</span> <button type="button" class="btn btn-sm btn-link p-0 lmp-eye-btn" data-sku="' + sku + '" title="' + title.replace(/"/g, '&quot;') + '"><i class="fas fa-info-circle text-info"></i></button>';
                    },
                    cellClick: function(e, cell) {
                        if (e.target.closest('.lmp-eye-btn')) {
                            e.stopPropagation();
                            const row = cell.getRow().getData();
                            openLmpModal(row.sku || row['(Child) sku'], row.lmp_entries || []);
                        }
                    }
                },
                {
                    title: 'Std Prc',
                    field: 'sprice',
                    hozAlign: 'center',
                    width: 78,
                    sorter: function(a, b, aRow, bRow) {
                        const x = ntoRowSpriceStart(aRow.getData() || {}) || 0;
                        const y = ntoRowSpriceStart(bRow.getData() || {}) || 0;
                        return x - y;
                    },
                    headerTooltip: 'Std Prc — same Standard Price as the Std Price column (amazon_data_view.STANDARD_PRICE).',
                    formatter: function(cell) {
                        const stdRow = cell.getRow().getData() || {};
                        const value = ntoRowSpriceStart(stdRow);
                        if (!(value > 0)) return '<span style="color: #6c757d;">—</span>';
                        // Orange triangle when LMP is above Std Prc: review the Std price (same as Amazon / eBay).
                        const reviewTri = (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function')
                            ? SpriceLmpCap.reviewStdTriangleHtml(stdRow)
                            : '';
                        return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;font-weight:600;">$' + value.toFixed(2) + reviewTri + '</span>';
                    }
                },
                {
                    title: 'S 12% $',
                    field: 's_twelve',
                    hozAlign: 'center',
                    width: 66,
                    sorter: function(a, b, aRow, bRow) {
                        return ntoRowSTwelvePct(aRow.getData() || {}) - ntoRowSTwelvePct(bRow.getData() || {});
                    },
                    headerTooltip: 'S 12% $ = Std Prc × 12%. Std Prc is the same Standard Price as the Std Price column.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const s = ntoRowSpriceStart(row);
                        if (!(s > 0)) return '<span style="color: #6c757d;">—</span>';
                        const amt = ntoRowSTwelvePct(row);
                        const tip = '12% of Std Prc → $' + s.toFixed(2) + ' × 12% = $' + amt.toFixed(2);
                        return '<span style="font-weight: 600;" title="' + tip + '">$' + amt.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'S Disc $',
                    field: 's_disc_amt',
                    hozAlign: 'center',
                    width: 66,
                    sorter: function(a, b, aRow, bRow) {
                        return ntoRowSDiscAmt(aRow.getData() || {}) - ntoRowSDiscAmt(bRow.getData() || {});
                    },
                    headerTooltip: 'S Disc $ = Std Prc × Disc % (Disc % = Sum disc).',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const amt = ntoRowSDiscAmt(row);
                        if (!(amt > 0)) return '<span style="color: #6c757d;">—</span>';
                        const s = ntoRowSpriceStart(row) || 0;
                        const pm = ntoRowPm(row);
                        const tip = 'S Disc $ = Std Prc × Disc % → $' + s.toFixed(2) + ' × ' + pm + '% = $' + amt.toFixed(2);
                        return '<span style="font-weight: 600;" title="' + tip.replace(/"/g, '&quot;') + '">$' + amt.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'S Promo Prc',
                    field: 's_price_after_disc',
                    hozAlign: 'center',
                    cellMouseEnter: function(e, cell) { temuRuleTipShow('sprice', cell); },
                    cellMouseLeave: function() { temuRuleTipScheduleHide(); },
                    width: 100,
                    sorter: function(a, b, aRow, bRow) {
                        const x = ntoRowSPriceAfterDisc(aRow.getData() || {});
                        const y = ntoRowSPriceAfterDisc(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'S Promo Prc = Std Prc − S 12% $ − S Disc $. When LMP Alert Prc is showing, this cell is that price (LMP − x% by Dil band, default LMP × 0.98). SPFT, SGROI%, SGPFT%, SNROI%, and SNPFT% use this price.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const p = ntoRowSPriceAfterDisc(row);
                        if (p == null) return '<span style="color: #6c757d;">—</span>';
                        const alert = ntoRowLmpAlertPrc(row);
                        let tip;
                        if (ntoIsClearance(row)) {
                            tip = 'Clearance: only the Clearance Target NROI% applies. S Promo Prc = $' + p.toFixed(2);
                        } else if (alert != null) {
                            tip = 'LMP $' + (temuLmpRefPrice(row) || 0).toFixed(2) + ' × ' + (1 - ntoLmpReducePct(row) / 100).toFixed(3).replace(/0+$/, '') + ' = $' + p.toFixed(2);
                        } else {
                            const s = ntoRowSpriceStart(row) || 0;
                            tip = 'Std Prc $' + s.toFixed(2) + ' − S 12% $' + ntoRowSTwelvePct(row).toFixed(2)
                                + ' − S Disc $' + ntoRowSDiscAmt(row).toFixed(2) + ' = $' + p.toFixed(2);
                        }
                        // Red "C" when the SKU is on the clearance list (same as Amazon).
                        const clrMark = (window.chClr && chClr.markHtml) ? chClr.markHtml(row) : '';
                        return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;font-weight:600;">$' + p.toFixed(2) + clrMark + '</span>';
                    }
                },
                {
                    title: 'LMP Alert Prc',
                    field: 'lmp_alert_prc',
                    hozAlign: 'center',
                    width: 110,
                    sorter: function(a, b, aRow, bRow) {
                        const x = ntoRowLmpAlertPrc(aRow.getData() || {});
                        const y = ntoRowLmpAlertPrc(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'LMP Alert Prc = LMP − x% (x by Dil band in Sprc Dil, default 2% = LMP × 0.98) when S Promo Prc is at or above LMP and SNROI at LMP is at least 20%. A red triangle marks that alert.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const alert = ntoRowLmpAlertPrc(row);
                        if (alert == null) return '<span style="color: #6c757d;">—</span>';
                        const lmp = temuLmpRefPrice(row);
                        const promo = ntoRowSPromoPrcBase(row) || 0;
                        const tip = 'S Promo Prc $' + promo.toFixed(2) + ' reaches LMP $' + lmp.toFixed(2)
                            + ' → $' + lmp.toFixed(2) + ' × ' + (1 - ntoLmpReducePct(row) / 100).toFixed(3).replace(/0+$/, '') + ' = $' + alert.toFixed(2);
                        return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;font-weight:600;" title="' + tip + '">$'
                            + alert.toFixed(2)
                            + '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="'
                            + tip.replace(/"/g, '&quot;') + '"></i></span>';
                    }
                },
                {
                    title: 'S Ship Disc',
                    field: 's_ship_disc',
                    hozAlign: 'center',
                    width: 66,
                    sorter: function(a, b, aRow, bRow) {
                        const x = ntoRowSShipDisc(aRow.getData() || {});
                        const y = ntoRowSShipDisc(bRow.getData() || {});
                        return (x == null ? -1 : x) - (y == null ? -1 : y);
                    },
                    headerTooltip: 'S Ship Disc = $2.99 when S Promo Prc is $30 or less. Otherwise blank.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = ntoRowSShipDisc(row);
                        if (!(v > 0)) return '<span style="color: #6c757d;">—</span>';
                        const p = ntoRowSPriceAfterDisc(row);
                        const tip = 'S Promo Prc $' + p.toFixed(2) + ' ≤ $30 → S Ship Disc $' + v.toFixed(2);
                        return '<span style="font-weight: 600;" title="' + tip + '">$' + v.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'S Promo Base Prc',
                    field: 's_promo_base_prc',
                    hozAlign: 'center',
                    width: 96,
                    sorter: function(a, b, aRow, bRow) {
                        const x = ntoRowSPromoBasePrc(aRow.getData() || {});
                        const y = ntoRowSPromoBasePrc(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'S Promo Base Prc = S Promo Prc − S Ship Disc. A blue triangle means this price still has to be pushed to Temu (same test as the blue-triangle badge).',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = ntoRowSPromoBasePrc(row);
                        if (v == null) return '<span style="color: #6c757d;">—</span>';
                        const tip = 'S Promo Prc $' + ntoRowSPriceAfterDisc(row).toFixed(2)
                            + ' − S Ship Disc $' + (ntoRowSShipDisc(row) || 0).toFixed(2) + ' = $' + v.toFixed(2);
                        let blueTri = '';
                        // Same state as the blue upload arrow in the Push column: not pushed yet / price changed / failed.
                        const pushSt = ntoRowPushState(row);
                        if (v > 0 && (pushSt === '' || pushSt === 'error')) {
                            const pushedBase = parseFloat(row.nto_pushed_base) || 0;
                            const blueTip = 'S Promo Base Prc $' + v.toFixed(2)
                                + (pushedBase > 0 ? ' ≠ last pushed $' + pushedBase.toFixed(2) : ' — not pushed yet')
                                + ' — push needed';
                            blueTri = '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="'
                                + blueTip.replace(/"/g, '&quot;') + '"></i>';
                        }
                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:2px;">'
                            + '<span style="font-weight: 600;" title="' + tip + '">$' + v.toFixed(2) + '</span>'
                            + blueTri + '</span>';
                    }
                },
                {
                    title: 'Push',
                    field: '_push',
                    hozAlign: 'center',
                    width: 44,
                    headerSort: true,
                    sorter: function(a, b, aRow, bRow) {
                        const rank = function(d) {
                            const st = ntoRowPushState(d);
                            if (st === 'pushed') return 4;
                            if (st === 'pushing') return 3;
                            if (st === 'error') return 2;
                            return ntoRowPushPrice(d) > 0 ? 1 : 0;
                        };
                        return rank(aRow.getData()) - rank(bRow.getData());
                    },
                    headerTooltip: 'Push S Promo Base Prc to Temu. Double tick = that price is already pushed. Checked rows push together.',
                    formatter: function(cell) {
                        return ntoPushCellHtml(cell.getRow().getData());
                    }
                },
                {
                    title: 'PM Elig',
                    field: 'pm_eligible',
                    hozAlign: 'center',
                    vertAlign: 'middle',
                    width: 96,
                    headerSort: true,
                    sorter: function(a, b, aRow, bRow) {
                        const rank = function(d) {
                            const e = ntoRowPromoEligible(d);
                            return e === true ? 2 : (e === false ? 1 : 0);
                        };
                        return rank(aRow.getData() || {}) - rank(bRow.getData() || {});
                    },
                    headerTooltip: 'Is this SKU eligible for the Temu promotion? Eligible = Temu lists the goods as a candidate for the open promotion activity (hover for its recommended price). Not eligible = a promotion would be rejected, so none is sent.',
                    formatter: function(cell) {
                        return ntoPromoEligibleHtml(cell.getRow().getData() || {});
                    }
                },
                {
                    title: 'SGROI%',
                    field: 'sgroi_percent',
                    hozAlign: 'center',
                    width: 65,
                    sorter: function(a, b, aRow, bRow) {
                        const x = temuSgroiPercent(aRow.getData() || {});
                        const y = temuSgroiPercent(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'SGROI% = SPFT ÷ LP. SPFT = (S Promo Prc × 0.95) − Temu Ship − LP.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const value = temuSgroiPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const spft = temuSpftDollars(row);
                        const tip = 'SPFT $' + (spft != null ? spft.toFixed(2) : '—')
                            + ' ÷ LP $' + (parseFloat(row.lp) || 0).toFixed(2);
                        return temuPercentCell(value, 'roi', tip);
                    }
                },
                {
                    title: 'SGPFT%',
                    field: 'sgpft_percent',
                    hozAlign: 'center',
                    width: 65,
                    sorter: function(a, b, aRow, bRow) {
                        const x = temuSgpftPercent(aRow.getData() || {});
                        const y = temuSgpftPercent(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'SGPFT% = SPFT ÷ Std Prc. SPFT = (S Promo Prc × 0.95) − Temu Ship − LP.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const value = temuSgpftPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const spft = temuSpftDollars(row);
                        const pad = ntoRowSPriceAfterDisc(row);
                        const tip = 'SPFT $' + spft.toFixed(2)
                            + ' = S Promo Prc $' + (pad == null ? '—' : pad.toFixed(2)) + ' × 0.95 − Temu Ship − LP'
                            + ' ÷ Std Prc $' + (ntoRowSpriceStart(row) || 0).toFixed(2);
                        return temuPercentCell(value, 'pft', tip);
                    }
                },
                {
                    title: 'SNROI%',
                    field: 'snroi_percent',
                    hozAlign: 'center',
                    width: 70,
                    sorter: function(a, b, aRow, bRow) {
                        const x = temuSnroiPercent(aRow.getData() || {});
                        const y = temuSnroiPercent(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'SNROI% = live SNPFT ÷ LP. SNPFT uses Std Prc. SGROI is the gross ROI on that same price.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const value = temuSnroiPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const snpft = temuSnpftDollars(row);
                        const tip = 'SNPFT $' + (snpft != null ? snpft.toFixed(2) : '—')
                            + ' ÷ LP $' + (parseFloat(row.lp) || 0).toFixed(2);
                        return temuPercentCell(value, 'roi', tip);
                    }
                },
                {
                    title: 'SNPFT%',
                    field: 'snpft_percent',
                    hozAlign: 'center',
                    width: 65,
                    sorter: function(a, b, aRow, bRow) {
                        const x = temuSnpftPercent(aRow.getData() || {});
                        const y = temuSnpftPercent(bRow.getData() || {});
                        return (x == null ? -Infinity : x) - (y == null ? -Infinity : y);
                    },
                    headerTooltip: 'SNPFT% = SNPFT ÷ Std Prc. SNPFT = SPFT − (Std Prc × Ads%). Same formula as /temu2-decrease.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const value = temuSnpftPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const sprice = ntoRowSpriceStart(row) || 0;
                        const snpft = temuSnpftDollars(row, sprice);
                        const tip = 'SNPFT $' + snpft.toFixed(2)
                            + ' ÷ Std Prc $' + sprice.toFixed(2)
                            + ' (Ads ' + temuAdsPercentForNet().toFixed(2) + '%)';
                        return temuPercentCell(value, 'pft', tip);
                    }
                }
            ]
        });

        table.on('tableBuilt', function() {
            applyColumnVisibilityFromServer();
            buildColumnDropdown();
        });

        // Std Diff follows the row when Std Prc or the Temu Price changes.
        table.on('rowUpdated', function(row) {
            try {
                const c = row.getCell('std_prc_diff');
                if (!c) return;
                const el = c.getElement();
                el.innerHTML = ntoRenderStdPrcDiff(el, row.getData());
            } catch (e) { /* ignore */ }
        });

        table.on('dataLoaded', function() {
            temuClearCapMemo();
            setTimeout(applySavedColumnVisibility, 2000);
            applyFilters();
            setTimeout(function() {
                temuClearCapMemo();
                if (typeof updateSummary === 'function') updateSummary();
            }, 800);
        });

        initNtoReloadPushUi();
        initNtoPromotionUi();

        // Every render starts from a clean memo, so a stale cap is never served.
        table.on('renderStarted', temuClearCapMemo);
        table.on('dataChanged', temuClearCapMemo);

        // Authoritative badge refresh: fires after Tabulator finishes filtering.
        table.on('dataFiltered', function() {
            updateSummary();
        });
        ['dataSorted', 'renderComplete', 'dataLoaded'].forEach(function(evt) {
            table.on(evt, function() { ntoRefreshLmpAlertBadge(); });
        });

        $('#sku-search, #parent-search').on('keyup', applyFilters);
        $('#inventory-filter, #dil-filter, #cvr-filter, #gpft-filter, #groi-filter, #cvr-trend-filter').on('change', applyFilters);

        temuLoadCvrCpnRules();

        (function() {
            const colMenu = document.getElementById('column-dropdown-menu');
            if (!colMenu) return;
            colMenu.addEventListener('change', function(e) {
                if (e.target.type !== 'checkbox') return;
                if (e.target.classList.contains('col-vis-group-toggle')) {
                    const checked = e.target.checked;
                    const groupEl = e.target.closest('.col-vis-group');
                    const itemCbs = groupEl
                        ? groupEl.querySelectorAll('.col-vis-item input[type="checkbox"]')
                        : [];
                    itemCbs.forEach(function(cb) {
                        const field = cb.value;
                        if (alwaysHiddenColumns.indexOf(field) !== -1) return;
                        cb.checked = checked;
                        const col = table.getColumn(field);
                        if (!col) return;
                        if (checked) col.show();
                        else col.hide();
                    });
                    e.target.indeterminate = false;
                    enforceAlwaysHiddenColumns();
                    saveColumnVisibilityToServer();
                    return;
                }
                const field = e.target.value;
                const col = table.getColumn(field);
                if (!col) return;
                if (e.target.checked) col.show();
                else col.hide();
                syncGroupHeaderCheckbox(e.target.closest('.col-vis-group'));
                saveColumnVisibilityToServer();
            });
            colMenu.addEventListener('click', function(e) {
                const showAll = e.target.closest('#show-all-columns-btn');
                if (!showAll) return;
                e.preventDefault();
                e.stopPropagation();
                table.getColumns().forEach(function(col) { col.show(); });
                enforceAlwaysHiddenColumns();
                buildColumnDropdown();
                saveColumnVisibilityToServer();
            });
        })();

        $('#export-l30-btn').on('click', function(e) {
            e.preventDefault();
            temuDownloadSheet('new_temuone_l30.csv');
        });

        if (window.TemuViewDataUpload) {
            TemuViewDataUpload.init({
                formId: 'uploadViewDataForm',
                inputId: 'viewDataFile',
                listId: 'viewDataFileList',
                statusId: 'viewDataUploadStatus',
                onSuccess: function() {
                    if (table) table.setData('{{ route("newtemutwo.data.json") }}');
                }
            });
        }

        $('#startPricingUploadBtn').on('click', function() {
            const fileInput = document.getElementById('pricingFile');
            const file = fileInput && fileInput.files && fileInput.files[0];
            if (!file) {
                showToast('Choose a Temu 2 pricing file first', 'error');
                return;
            }
            const $btn = $(this);
            const $result = $('#pricingUploadResult');
            $result.hide().removeClass('alert-success alert-danger');
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin me-1"></i>Uploading…');

            const fd = new FormData();
            fd.append('pricing_file', file);
            fd.append('_token', '{{ csrf_token() }}');

            $.ajax({
                url: '{{ route("temu2.pricing.upload") }}',
                method: 'POST',
                data: fd,
                processData: false,
                contentType: false,
                timeout: 180000,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                success: function(res) {
                    const msg = (res && res.message) || 'Pricing uploaded';
                    $result.addClass(res && res.success === false ? 'alert-danger' : 'alert-success')
                        .text(msg).show();
                    showToast(msg, res && res.success === false ? 'error' : 'success');
                    if (res && res.success !== false) {
                        setTimeout(function() { location.reload(); }, 900);
                    }
                },
                error: function(xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message)
                        || 'Temu 2 pricing upload failed';
                    $result.addClass('alert-danger').text(msg).show();
                    showToast(msg, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).html('<i class="fa fa-upload me-1"></i>Up Pricing');
                }
            });
        });

        $('#sync-temu2-api-pricing').on('click', function(e) {
            e.preventDefault();
            if (!confirm('Sync Temu 2 listings/prices/stock from Open API into temu2_metrics?')) {
                return;
            }
            const $link = $(this);
            $link.addClass('disabled').css('pointer-events', 'none');
            showToast('Syncing Temu 2 from API…', 'info');
            $.ajax({
                url: '{{ route("temu2.sync.metrics") }}',
                method: 'POST',
                data: { _token: '{{ csrf_token() }}' },
                success: function(res) {
                    showToast((res && res.message) || 'Temu 2 sync complete', res && res.success === false ? 'error' : 'success');
                    location.reload();
                },
                error: function(xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Temu 2 API sync failed';
                    showToast(msg, 'error');
                },
                complete: function() {
                    $link.removeClass('disabled').css('pointer-events', '');
                }
            });
        });
        @if(session('success'))
        showToast(@json(session('success')), 'success');
        @endif
        @if(session('error'))
        showToast(@json(session('error')), 'error');
        @endif
        @if(session('success') || session('error') || (isset($errors) && $errors->any()))
        try {
            const uploadViewModalEl = document.getElementById('uploadViewDataModal');
            if (uploadViewModalEl && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(uploadViewModalEl).show();
            }
        } catch (e) {}
        @endif
        $('#newtemutwo-cvr-vs-cpn-btn').on('click', function(e) {
            e.preventDefault();
            temuRenderCvrCpnModalTable();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('newTemuoneCvrVsCpnModal')).show();
        });
        $('#newtemutwo-cvr-cpn-save-btn').on('click', function(e) {
            e.preventDefault();
            temuSaveCvrCpnRules();
        });
        $(document).on('input change', '#newtemutwo-cvr-cpn-tbody .newtemutwo-cvr-cpn-input', function() {
            temuCascadeCvrCpnFromInput(this);
        });

        // Badge filters — one at a time, click again to clear (same as /temu2-decrease).
        const badgeFilters = [
            ['#zero-sold-count-badge', 'zeroSold'],
            ['#more-sold-count-badge', 'moreSold'],
            ['#newtemutwo-blue-triangle-badge', 'blueTriangle'],
            ['#newtemutwo-price-lt80-lmp-badge', 'priceLt80Lmp'],
            ['#newtemutwo-missing-lmp-badge', 'missingLmp'],
            ['#newtemutwo-lmp-alert-badge', 'lmpAlert']
        ];
        badgeFilters.forEach(function(pair) {
            $(document).on('click', pair[0], function(e) {
                // The trend dot belongs to rolling history, not the filter.
                if (e.target && e.target.closest && e.target.closest('.summary-trend-dot')) return;
                const want = pair[1];
                const next = {
                    zeroSold: false,
                    moreSold: false,
                    blueTriangle: false,
                    lmpCap: false,
                    priceLt80Lmp: false,
                    missingLmp: false,
                    lmpAlert: false
                };
                const current = {
                    zeroSold: zeroSoldFilterActive,
                    moreSold: moreSoldFilterActive,
                    blueTriangle: blueTriangleFilterActive,
                    lmpCap: lmpCapFilterActive,
                    priceLt80Lmp: priceLt80LmpFilterActive,
                    missingLmp: missingLmpFilterActive,
                    lmpAlert: lmpAlertFilterActive
                };
                next[want] = !current[want];
                zeroSoldFilterActive = next.zeroSold;
                moreSoldFilterActive = next.moreSold;
                blueTriangleFilterActive = next.blueTriangle;
                lmpCapFilterActive = next.lmpCap;
                priceLt80LmpFilterActive = next.priceLt80Lmp;
                missingLmpFilterActive = next.missingLmp;
                lmpAlertFilterActive = next.lmpAlert;
                applyFilters();
            });
        });

        $(document).on('click', '.copy-sku-btn', function(e) {
            e.stopPropagation();
            const sku = $(this).data('sku');
            navigator.clipboard.writeText(sku).then(() => {
                showToast(`Copied: ${sku}`, 'success');
            });
        });

        $(document).on('click', '#newTemuoneSaveLinksBtn', function() {
            if (!newTemuoneEditLinksRow) return;
            const d = newTemuoneEditLinksRow.getData();
            const sku = d['(Child) sku'] || d.sku || '';
            const sellerLink = document.getElementById('newTemuoneSellerLinkInput').value.trim();
            const buyerLink = document.getElementById('newTemuoneBuyerLinkInput').value.trim();
            const $btn = $(this);
            $btn.prop('disabled', true).text('Saving...');

            $.ajax({
                url: '{{ route("newtemutwo.save.links") }}',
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
                        newTemuoneEditLinksRow.update({
                            'S Link': res.seller_link || '',
                            'B Link': res.buyer_link || ''
                        }).then(function() {
                            newTemuoneEditLinksRow.reformat();
                        }).catch(function() {
                            newTemuoneEditLinksRow.reformat();
                        });
                        showToast('Links saved', 'success');
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('newTemuoneEditLinksModal')).hide();
                    } else {
                        showToast((res && res.message) || 'Error saving links', 'error');
                    }
                },
                error: function(xhr) {
                    let msg = 'Error saving links';
                    if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                    showToast(msg, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).text('Save');
                }
            });
        });

        $(document).on('click', '#lmpAddRowBtn', function() {
            const price = $('#lmpNewPrice').val();
            if (!price) {
                showToast('Price is required', 'error');
                return;
            }
            appendLmpTableRow(
                $('#lmpEntriesContainer'),
                price,
                $('#lmpNewDelivery').val(),
                $('#lmpNewLink').val(),
                false,
                lmpModalSku
            );
            $('#lmpNewPrice').val('');
            $('#lmpNewDelivery').val('');
            $('#lmpNewLink').val('');
            updateLmpLowestHighlight();
            scheduleLmpAutosave();
        });

        $(document).on('input change', '#lmpEntriesContainer .lmp-price, #lmpEntriesContainer .lmp-delivery, #lmpEntriesContainer .lmp-link', function() {
            updateLmpPriceD($(this).closest('tr'));
            updateLmpLowestHighlight();
            scheduleLmpAutosave();
        });

        $(document).on('change', '#lmpEntriesContainer .lmp-ignore-cb', function() {
            const $tr = $(this).closest('tr');
            if (this.checked) {
                $tr.addClass('lmp-ignored-row').data('ignored', 1);
            } else {
                $tr.removeClass('lmp-ignored-row').data('ignored', 0);
            }
            updateLmpLowestHighlight();
            scheduleLmpAutosave();
        });

        $(document).on('click', '#lmpEntriesContainer .lmp-edit-row', function() {
            // Price/Delivery/Link are always-live inputs — Edit just focuses Price so typing starts right away.
            $(this).closest('tr').find('.lmp-price').trigger('focus').select();
        });
        $(document).on('click', '#lmpEntriesContainer .lmp-remove-row', function() {
            $(this).closest('tr').remove();
            renumberLmpRows();
            updateLmpLowestHighlight();
            scheduleLmpAutosave();
        });

        $(document).on('click', '#lmpEntriesContainer .lmp-open-link', function(e) {
            const href = $(this).closest('tr').find('.lmp-link').val();
            if (!href) {
                e.preventDefault();
                return;
            }
            $(this).attr('href', href);
        });
    });
</script>
@endsection
