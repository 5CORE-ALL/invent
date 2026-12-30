@extends('layouts.vertical', ['title' => 'Vinted - Analytics', 'sidenav' => 'condensed'])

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
        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title { padding-right: 0 !important; }
        .tabulator-row.dp-parent-row,
        .tabulator-row.dp-parent-row .tabulator-cell {
            background-color: #fffef2 !important;
            font-weight: 700 !important;
            min-height: 48px !important;
        }
        .tabulator-paginator label { margin-right: 5px; }
        .dp-sc { display:inline-block; width:12px; height:12px; border-radius:50%; margin-right:6px; border:1px solid #ddd; }
        .dp-sc.def { background:#6c757d; }
        .dp-sc.red { background:#dc3545; }
        .dp-sc.green { background:#28a745; }
        .dp-sc.pink { background:#e83e8c; }
        .dp-manual-dropdown { position: relative; display: inline-block; }
        .dp-manual-dropdown .dropdown-menu {
            position: absolute; top: 100%; left: 0; z-index: 1050;
            display: none; min-width: 200px; padding: .5rem 0; margin: 0;
            background: #fff; border: 1px solid #dee2e6; border-radius: .375rem;
            box-shadow: 0 .125rem .25rem rgba(0,0,0,.075);
        }
        .dp-manual-dropdown.show .dropdown-menu { display: block; }
        .dp-dropdown-item {
            display: block; width: 100%; padding: .5rem 1rem; clear: both;
            font-weight: 400; color: #212529; text-decoration: none;
            background: transparent; border: 0; cursor: pointer; white-space: nowrap;
        }
        .dp-dropdown-item:hover { background: #e9ecef; }
        #summary-stats .d-flex { gap: 8px !important; }
        #summary-stats .badge {
            font-size: 1rem; white-space: nowrap; font-weight: bold;
            display: inline-flex; align-items: center; justify-content: center;
        }
        #summary-stats .dp-filter-badge.active-filter {
            outline: 3px solid #0d6efd;
            outline-offset: 2px;
        }
        .vinted-select-header { display: flex; align-items: center; justify-content: center; }
        #vnOpSpriceModal.modal { align-items: flex-start; padding-top: 1.5rem; }
        #vnOpSpriceModal .vn-op-modal-dialog { margin-top: 0; }
        #vnOpSpriceModal .vn-op-drag-header {
            cursor: move; user-select: none; gap: 30px; padding: 2.4rem 1.5rem;
        }
        #vnOpSpriceModal .vn-op-header-title {
            display: flex; align-items: center; gap: 30px; min-width: 0;
            font-size: 1.24rem; line-height: 1.2; white-space: nowrap;
        }
        #vnOpSpriceModal .vn-op-header-img-wrap {
            flex: 0 0 auto; width: 120px; height: 120px; border-radius: 12px;
            overflow: hidden; background: #fff; cursor: zoom-in;
        }
        #vnOpSpriceModal .vn-op-header-thumb {
            width: 120px !important; height: 120px !important;
            max-width: 120px !important; max-height: 120px !important;
            object-fit: cover !important; display: block;
        }
        #vnOpSpriceModal .vn-op-metric-cell { text-align: center; font-weight: 700; vertical-align: middle; }
        #vnOpSpriceModal .vn-op-price-row {
            display: flex; align-items: center; justify-content: flex-end; gap: 6px; flex-wrap: wrap;
        }
        #vnOpSpriceModal .vn-sop-icon-btn { border: 0; background: transparent; padding: 0; line-height: 0; cursor: pointer; }
        #vnOpSpriceModal .vn-sop-icon-btn img { width: 36px; height: 36px; object-fit: contain; display: block; }
        #vnOpSpriceModal .vn-sop-edit-btn {
            border: 0; background: transparent; padding: 0 2px; color: #6c757d; line-height: 1; cursor: pointer;
        }
        #vnOpSpriceModal .vn-sop-edit-btn:hover { color: #0d6efd; }
        #vnOpSpriceModal .vn-sop-sheet-input { width: 220px; display: none; }
        #vnOpSpriceModal .vn-sop-sheet-input.is-open { display: inline-block; }
        #vnOpImgHoverPreview {
            position: fixed; display: none; z-index: 200080; pointer-events: none;
            max-width: min(640px, 90vw); max-height: 80vh; object-fit: contain;
            background: #fff; border-radius: 10px; padding: 6px;
            box-shadow: 0 8px 28px rgba(0,0,0,.25);
        }
        /* Sku Link LMP badges (same as macys / reverb tabulator) */
        .linked-sku-badge-wrap .sku-link-lmp-remove { font-size: 0.55rem; margin-left: 4px; opacity: 0.7; }
        .linked-sku-badge-wrap .sku-link-lmp-remove:hover { opacity: 1; }
        .sku-link-lmp-suggestion-item { cursor: pointer; }
        .sku-link-lmp-suggestion-item .form-check-input { margin-top: 0.2rem; }
        .sku-link-lmp-selected-chip {
            display: inline-flex; align-items: center; gap: 4px; background: #e7f1ff;
            border: 1px solid #b6d4fe; border-radius: 999px; padding: 2px 8px; margin: 0 4px 4px 0; font-size: 12px;
        }
        .sku-link-lmp-selected-chip button { border: 0; background: transparent; line-height: 1; padding: 0 2px; cursor: pointer; }
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'css'])
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'vinted'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'vinted'])
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Vinted - Analytics',
        'sub_title'  => '',
    ])

    <div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1080;"></div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div id="summary-stats" class="mb-2 p-3 bg-light rounded">
                        <div class="d-flex flex-wrap gap-2" role="group" aria-label="Summary metrics">
                            <div id="analytics-cards">
                                <x-analytics-card title="L30 · Sales & Profit">
                                    <span class="badge bg-primary fs-6 p-2" id="dp-total-sales-badge"
                                        title="Σ Vinted sheet Sale AMT (item price × qty) in last 30 sale days">Sales: $0</span>
                                    <span class="badge bg-warning text-dark fs-6 p-2" id="dp-total-vl30-badge"
                                        title="Σ quantity sold in the last 30 days (Pacific yesterday back 30 days) from /vinted/sheet, all rows">V L30: 0</span>
                                    <span class="badge bg-info fs-6 p-2" id="dp-avg-gpft-badge"
                                        title="L30 GPFT % = PFT ÷ Sales. PFT = (sheet sales × margin) − (LP × V L30). Price $0 is skipped (not −LP).">GPFT: 0%</span>
                                    <span class="badge bg-success fs-6 p-2" id="dp-total-profit-badge"
                                        title="PFT = Σ ((Vinted sheet sales × marketplace margin) − LP × V L30). Unpriced SKUs do not subtract LP.">PFT: $0</span>
                                    <span class="badge fs-6 p-2" id="dp-avg-roi-badge"
                                        style="background-color:#6f42c1;color:#fff;"
                                        title="L30 GROI % = PFT ÷ COGS. COGS = Σ (LP × V L30) only on SKUs with sheet sales.">GROI: 0%</span>
                                </x-analytics-card>
                                <x-analytics-card title="Rows & Sold">
                                    <span class="badge bg-dark fs-6 p-2" id="dp-rows-count-badge" title="Rows after filters">Row: 0</span>
                                    <span class="badge bg-success fs-6 p-2 dp-filter-badge" id="dp-sold-pct-badge"
                                        data-filter="more_sold" style="cursor:pointer;"
                                        title="Click to filter V L30 &gt; 0 (INV &gt; 0)">
                                        Sold &gt;0: <span id="dp-more-sold-count">0</span>
                                    </span>
                                    <span class="badge bg-danger fs-6 p-2 dp-filter-badge" id="dp-zero-sold-badge"
                                        data-filter="zero_sold" style="cursor:pointer;"
                                        title="Click to filter V L30 = 0 (INV &gt; 0)">
                                        0 Sold: <span id="dp-zero-sold-count">0</span>
                                    </span>
                                </x-analytics-card>
                                <x-analytics-card title="Listing">
                                    @include('partials.analytics-dil-badge', ['dilChannel' => 'vinted'])
                                    <span class="badge bg-secondary fs-6 p-2"
                                        title="marketplace_percentages.percentage (marketplace = Vinted). Ship is not used.">
                                        Margin: {{ number_format((float) ($marginPercent ?? 95), 2) }}%
                                    </span>
                                </x-analytics-card>
                                <x-analytics-card title="Price & LMP Alerts">
                                    @include('partials.lmp-missing-badge', ['lmpBadgeId' => 'vinted-analytics-lmp-missing-badge', 'lmpChannelKey' => 'vinted'])
                                    @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'vinted-analytics-price-gt-lmp-badge', 'pglChannelKey' => 'vinted', 'pglPriceField' => 'price'])
                                    @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'vinted-analytics-price-lt80-lmp-badge', 'pltChannelKey' => 'vinted', 'pltPriceField' => 'price'])
                                    <span class="badge fs-6 p-2" id="vinted-analytics-blue-triangle-badge"
                                        style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                        title="Blue triangle: S PRC ≠ Price. Click to filter.">
                                        <i class="fas fa-exclamation-triangle"></i> 0</span>
                                    <x-analytics-push-price unavailable="Live price pushes are not available for this channel." />
                                </x-analytics-card>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <select id="dp-inv-filter" class="form-select form-select-sm" style="width:140px;">
                            <option value="all">All Inventory</option>
                            <option value="zero">0 Inventory</option>
                            <option value="more" selected>More than 0</option>
                        </select>
                        <select id="dp-sold-filter" class="form-select form-select-sm" style="width:120px;"
                            title="Filter by Vinted sheet V L30. 0 / &gt; 0 require INV &gt; 0.">
                            <option value="all">Sold</option>
                            <option value="more">Sold &gt; 0</option>
                            <option value="zero">0 Sold</option>
                        </select>
                        <select id="pl30-trend-filter" class="form-select form-select-sm" style="width:110px;"
                            title="PV L30 arrow: Up = PV L30 &gt; V L30, Down = PV L30 &lt; V L30, Equal = same">
                            <option value="all" selected>PV L30 &#8593;&#8595;</option>
                            <option value="up">&#8593; Up</option>
                            <option value="down">&#8595; Down</option>
                            <option value="equal">&ndash; Equal</option>
                        </select>
                        <select id="dp-gpft-filter" class="form-select form-select-sm" style="width:130px;">
                            <option value="all">GPFT%</option>
                            <option value="negative">Negative</option>
                            <option value="0-10">0–10%</option>
                            <option value="10-20">10–20%</option>
                            <option value="20-30">20–30%</option>
                            <option value="30-40">30–40%</option>
                            <option value="40-50">40–50%</option>
                            <option value="50plus">Above 50%</option>
                        </select>
                        <select id="dp-cvr-filter" class="form-select form-select-sm" style="width:130px;"
                            title="CVR = V L30 ÷ OV L30">
                            <option value="all">All CVR%</option>
                            <option value="0-0">0%</option>
                            <option value="0-3">0-3%</option>
                            <option value="3-7">3-7%</option>
                            <option value="7-13">7-13%</option>
                            <option value="13plus">13%+</option>
                        </select>
                        <select id="dp-roi-filter" class="form-select form-select-sm" style="width:130px;">
                            <option value="all">ROI%</option>
                            <option value="lt40">&lt; 40%</option>
                            <option value="40-75">40–75%</option>
                            <option value="75-125">75–125%</option>
                            <option value="gt125">125%+</option>
                        </select>
                        <select id="dp-nroi-filter" class="form-select form-select-sm" style="width:130px;" title="Filter by NROI% (= GROI% on this page, no Ads%)">
                            <option value="all">NROI%</option>
                            <option value="lt-40">&lt; 40%</option>
                            <option value="40-70">40–70%</option>
                            <option value="70-125">70–125%</option>
                            <option value="gte-125">≥ 125%</option>
                        </select>
                        <select id="dp-npft-filter" class="form-select form-select-sm" style="width:130px;" title="Filter by NPFT% (= GPFT% on this page, no Ads%)">
                            <option value="all">NPFT%</option>
                            <option value="lte-10">≤ 10%</option>
                            <option value="10-20">10–20%</option>
                            <option value="20-33">20–33%</option>
                            <option value="gte-33">≥ 33%</option>
                        </select>
                        <div class="dp-manual-dropdown">
                            <button class="btn btn-light btn-sm dp-dil-toggle" type="button" id="dp-dil-btn">
                                <span class="dp-sc def"></span>DIL%
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="dp-dropdown-item dp-dil-item active" href="#" data-color="all"><span class="dp-sc def"></span>All DIL</a></li>
                                <li><a class="dp-dropdown-item dp-dil-item" href="#" data-color="red"><span class="dp-sc red"></span>Red (&lt;25%)</a></li>
                                <li><a class="dp-dropdown-item dp-dil-item" href="#" data-color="green"><span class="dp-sc green"></span>Green (25–50%)</a></li>
                                <li><a class="dp-dropdown-item dp-dil-item" href="#" data-color="pink"><span class="dp-sc pink"></span>Pink (50%+)</a></li>
                            </ul>
                        </div>

                        <input type="text" id="sku-search" class="form-control form-control-sm"
                            style="max-width:220px;" placeholder="Search Parent or SKU...">
                        <button type="button" id="refresh-pricing-table" class="btn btn-sm btn-outline-primary" title="Refresh">
                            <i class="fa fa-refresh"></i>
                        </button>
                        <div class="dropdown d-inline-block">
                            <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                                id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                                aria-expanded="false" aria-controls="column-dropdown-menu"
                                title="Show or hide columns" aria-label="Columns">
                                <i class="fa fa-eye"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end" id="column-dropdown-menu"></ul>
                        </div>
                        <a href="{{ route('vinted.analytics.export') }}" class="btn btn-sm btn-success" id="export-btn">
                            <i class="fa fa-file-csv"></i>
                        </a>
                        <a href="{{ route('vinted.analytics.sample') }}" class="btn btn-sm btn-outline-success" title="Download CSV template (parent, sku, price, l30)">
                            <i class="fa fa-download"></i> Template
                        </a>
                        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'vinted'])
                        @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'vinted', 'channelShipHide' => true])

                        <div class="btn-group">
                            <button type="button" id="sprice-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode"><i class="fas fa-percent"></i></button>
                            <ul class="dropdown-menu dropdown-menu-end" id="dp-price-pct-dropdown">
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
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'vinted', 'amzRuleMode' => 'dec'])
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'vinted', 'amzRuleMode' => 'inc'])

                        <form id="import-form" class="d-flex align-items-center gap-1 mb-0">
                            @csrf
                            <input type="file" name="file" id="import-file" accept=".csv,.txt"
                                class="form-control form-control-sm" style="max-width: 180px;" required>
                            <button type="submit" class="btn btn-sm btn-primary" id="import-btn">
                                <i class="fa fa-upload"></i>
                            </button>
                        </form>

                        <div class="btn-group align-items-center" role="group" aria-label="Parent navigation">
                            <button type="button" id="play-backward" class="btn btn-sm btn-light rounded-circle shadow-sm" title="Previous parent" disabled>
                                <i class="fas fa-step-backward"></i>
                            </button>
                            <button type="button" id="play-auto" class="btn btn-sm btn-primary rounded-circle shadow-sm" title="Start parent navigation">
                                <i class="fas fa-play"></i>
                            </button>
                            <button type="button" id="play-pause" class="btn btn-sm btn-warning rounded-circle shadow-sm" style="display: none;" title="Stop navigation">
                                <i class="fas fa-pause"></i>
                            </button>
                            <button type="button" id="play-forward" class="btn btn-sm btn-light rounded-circle shadow-sm" title="Next parent" disabled>
                                <i class="fas fa-step-forward"></i>
                            </button>
                        </div>
                    </div>

                    <div id="discount-input-container" class="p-2 bg-light border rounded mb-2" style="display: none;">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span id="selected-skus-count" class="fw-bold"></span>
                            <span id="discount-input-label" class="text-muted small d-none">Same Price ($):</span>
                            <span id="discount-type-select-wrap">
                                <select id="discount-type-select" class="form-select form-select-sm" style="width: 120px;">
                                    <option value="percentage">Percentage</option>
                                    <option value="value">Value ($)</option>
                                </select>
                            </span>
                            <input type="number" id="discount-percentage-input" class="form-control form-control-sm"
                                placeholder="Enter %" step="0.01" style="width: 140px;">
                            <button id="apply-discount-btn" class="btn btn-primary btn-sm">Apply</button>
                            <button id="clear-sprice-btn" class="btn btn-danger btn-sm">
                                <i class="fas fa-eraser"></i> Clear SPRICE
                            </button>
                        </div>
                    </div>

                    <div id="vinted-table-wrapper" style="height: calc(100vh - 220px); display: flex; flex-direction: column;">
                        <div id="vinted-analytics-table" style="flex: 1;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'vinted', 'channelShipHide' => true])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'vinted'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'vinted', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'vinted', 'amzRuleMode' => 'inc'])

    <div class="modal fade" id="vnOpSpriceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog vn-op-modal-dialog">
            <div class="modal-content">
                <div class="modal-header vn-op-drag-header" style="background-color: #0d6efd;">
                    <h5 class="modal-title text-white vn-op-header-title">
                        <span class="vn-op-header-img-wrap" id="vnOpModalImgWrap" style="display:none;">
                            <img id="vnOpModalImg" class="vn-op-header-thumb no-img-hover" data-no-img-hover alt="Product">
                        </span>
                        <span>Offer Sprice – <span id="vnOpModalSku"></span></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <table class="table table-bordered mb-0">
                        <tbody>
                            <tr>
                                <th style="width: 40%;">Offer Sprice</th>
                                <td>
                                    <div class="vn-op-price-row">
                                        <span class="text-muted">$</span>
                                        <input type="number" class="form-control form-control-sm d-inline-block"
                                            id="vnOpSpriceInput" value="" step="0.01" min="0" placeholder="0.00"
                                            style="width: 90px; text-align: right;">
                                        <button type="button" class="vn-sop-icon-btn" id="vnSopBtn"
                                            title="Double-click to open SOP sheet">
                                            <img src="{{ asset('images/sop-icon.png') }}" alt="SOP" class="no-img-hover" data-no-img-hover>
                                        </button>
                                        <button type="button" class="vn-sop-edit-btn" id="vnSopEditBtn"
                                            title="Add / edit SOP sheet link">
                                            <i class="fas fa-pencil-alt"></i>
                                        </button>
                                        <input type="url" class="form-control form-control-sm vn-sop-sheet-input"
                                            id="vnSopSheetInput" placeholder="Google Sheet URL"
                                            value="{{ $sopSheetUrl ?? '' }}"
                                            autocomplete="off" spellcheck="false">
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <th title="SGPFT% = ((price × margin − LP) / price) × 100.">SGPFT%</th>
                                <td class="vn-op-metric-cell" id="vnOpSgpft">-</td>
                            </tr>
                            <tr>
                                <th title="SGROI% = ((price × margin − LP) / LP) × 100.">SGROI%</th>
                                <td class="vn-op-metric-cell" id="vnOpSgroi">-</td>
                            </tr>
                            <tr>
                                <th title="SPFT% = SGPFT% − Ads%.">SPFT%</th>
                                <td class="vn-op-metric-cell" id="vnOpSpft">-</td>
                            </tr>
                            <tr>
                                <th title="SNROI% = ((price × margin − LP − price × Ads%) / LP) × 100.">SNROI%</th>
                                <td class="vn-op-metric-cell" id="vnOpSnroi">-</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- LMP Competitors Modal (VintedSkuCompetitor source) -->
    <div class="modal fade" id="lmpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fa fa-shopping-cart"></i> Vinted Competitors for SKU: <span id="lmpSku"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="card mb-4">
                        <div class="card-header bg-success text-white">
                            <h6 class="mb-0"><i class="fa fa-plus-circle"></i> Add New Competitor</h6>
                        </div>
                        <div class="card-body">
                            <form id="addCompetitorForm">
                                <input type="hidden" id="addCompSku" name="sku">
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label">Vinted Item ID *</label>
                                        <input type="text" class="form-control" id="addCompItemId" name="item_id" required placeholder="e.g., item id">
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
                                        <input type="url" class="form-control" id="addCompLink" name="product_link" placeholder="https://www.vinted.com/items/...">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">&nbsp;</label>
                                        <button type="submit" class="btn btn-success w-100"><i class="fa fa-plus"></i> Add</button>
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
                    <div id="lmpDataList">
                        <div class="text-center py-5">
                            <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>
                            <p class="mt-2">Loading competitors...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Sku Link LMP Modal -->
    <div class="modal fade" id="skuLinkLmpModal" tabindex="-1" aria-labelledby="skuLinkLmpModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="skuLinkLmpModalLabel">Sku Link LMP</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-2">Link one or more SKUs to <strong id="sku-link-lmp-source"></strong>. All linked SKUs will share LMP competitors.</p>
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
                        <i class="mdi mdi-link"></i> <span id="sku-link-lmp-save-btn-label">Link SKU(s)</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'vinted'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'vinted'])
    @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'generic', 'temuRuleLiveLabel' => 'Price'])
    @include('partials.lmp-ignore', ['lmpIgnorePart' => 'script'])

    const DP_MARGIN = {{ (float) ($marginPercent ?? 95) }} / 100;
    let table = null;
    let allTableData = [];
    let sheetL30Qty = null; // total L30 units from /vinted/sheet
    let decreaseModeActive = false;
    let increaseModeActive = false;
    let samePriceModeActive = false;
    let targetSnroiModeActive = false;
    let targetSgroiModeActive = false;
    let selectedSkus = new Set();
    let priceGtLmpFilterActive = false;
    let priceLt80LmpFilterActive = false;
    let blueTriangleFilterActive = false;
    let dpDilFilter = 'all';
    let dpUniqueParents = [];
    let isDpPlayActive = false;
    let currentDpParentIndex = -1;
    let dpApplyingFilters = false;
    let dpFilterSeq = 0;

    function showToast(message, type) {
        type = type || 'info';
        const container = document.querySelector('.toast-container');
        if (!container) return;
        const bg = type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info';
        const el = document.createElement('div');
        el.className = `toast align-items-center text-white bg-${bg} border-0 mb-2`;
        el.setAttribute('role', 'alert');
        el.innerHTML = `<div class="d-flex"><div class="toast-body">${message}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>`;
        container.appendChild(el);
        new bootstrap.Toast(el, { delay: 6000 }).show();
        el.addEventListener('hidden.bs.toast', () => el.remove());
    }

    function money(value) {
        const n = parseFloat(value);
        if (!isFinite(n)) return '<span class="text-muted">–</span>';
        return '$' + n.toFixed(2);
    }
    function dpPctStyle(color) {
        if (window.MetricPctColors && typeof MetricPctColors.styleForCellColor === 'function') {
            return MetricPctColors.styleForCellColor(color);
        }
        if (color === '#ffc107') {
            return 'color:#000;background-color:#ffc107;font-weight:700;padding:1px 5px;border-radius:3px;';
        }
        return 'color:' + color + ';font-weight:600;';
    }
    function dpRoiColor(v) {
        if (v < 40) return '#a00211';
        if (v < 75) return '#ffc107';
        if (v < 125) return '#28a745';
        return '#d63384';
    }
    function dpGpftColor(v) {
        return v < 10 ? '#a00211' : v < 15 ? '#ffc107' : v < 20 ? '#3591dc' : v <= 40 ? '#28a745' : '#e83e8c';
    }
    function dpPctHtml(v, kind) {
        const color = kind === 'gpft' ? dpGpftColor(v) : dpRoiColor(v);
        return '<span style="' + dpPctStyle(color) + '">' + Math.round(v) + '%</span>';
    }
    function dpIsParentRow(d) {
        return !!(d && (d.is_parent || d.is_parent_summary || String(d.sku || '').toUpperCase().indexOf('PARENT') === 0));
    }
    function dpSoldQty(d) {
        return parseInt(d && (d.al30 != null ? d.al30 : d.l30), 10) || 0;
    }
    function dpInv(d) {
        if (!d) return 0;
        const raw = (d.inv != null && d.inv !== '') ? d.inv : d.INV;
        const n = parseInt(raw, 10);
        // Shopify untracked / negative stock displays as 0 and is not "more than 0".
        if (!Number.isFinite(n) || n < 0) return 0;
        return n;
    }
    function dpRowMatchesFilters(d) {
        if (!d) return false;
        if (typeof d.getData === 'function') {
            try { d = d.getData() || {}; } catch (e) { /* use original */ }
        }
        if (!d) return false;

        if (isDpPlayActive && dpUniqueParents.length > 0 && currentDpParentIndex >= 0) {
            const currentKey = dpUniqueParents[currentDpParentIndex];
            if (currentKey) {
                const p = normalizeDpParentKey(d.parent);
                if (p !== currentKey && p !== ('PARENT ' + currentKey)) return false;
            }
        }

        const invF = $('#dp-inv-filter').val() || 'more';
        const inv = dpInv(d);
        if (invF === 'zero' && inv !== 0) return false;
        if (invF === 'more' && inv <= 0) return false;

        const soldF = $('#dp-sold-filter').val();
        if (soldF === 'zero' && !(inv > 0 && dpSoldQty(d) === 0)) return false;
        if (soldF === 'more' && !(inv > 0 && dpSoldQty(d) > 0)) return false;

        const pl30F = $('#pl30-trend-filter').val();
        if (pl30F && pl30F !== 'all' && !dpIsParentRow(d)) {
            const p = Math.round(((parseFloat(d['V L7']) || 0) / 7) * 30);
            const l30 = Math.round(parseFloat(d.al30) || 0);
            if (pl30F === 'up' && !(p > l30)) return false;
            if (pl30F === 'down' && !(p < l30)) return false;
            if (pl30F === 'equal' && !(p === l30)) return false;
        }

        const gpftF = $('#dp-gpft-filter').val();
        if (gpftF && gpftF !== 'all') {
            const v = parseFloat(d.gpft) || 0;
            if (gpftF === 'negative' && !(v < 0)) return false;
            else if (gpftF === '0-10' && !(v >= 0 && v < 10)) return false;
            else if (gpftF === '10-20' && !(v >= 10 && v < 20)) return false;
            else if (gpftF === '20-30' && !(v >= 20 && v < 30)) return false;
            else if (gpftF === '30-40' && !(v >= 30 && v < 40)) return false;
            else if (gpftF === '40-50' && !(v >= 40 && v < 50)) return false;
            else if (gpftF === '50plus' && !(v >= 50)) return false;
        }

        const cvrF = $('#dp-cvr-filter').val();
        if (cvrF && cvrF !== 'all') {
            const v = parseFloat(d.cvr) || 0;
            if (cvrF === '0-0' && v !== 0) return false;
            else if (cvrF === '0-3' && !(v > 0 && v < 3)) return false;
            else if (cvrF === '3-7' && !(v >= 3 && v < 7)) return false;
            else if (cvrF === '7-13' && !(v >= 7 && v < 13)) return false;
            else if (cvrF === '13plus' && !(v >= 13)) return false;
        }

        const roiF = $('#dp-roi-filter').val();
        if (roiF && roiF !== 'all') {
            const v = parseFloat(d.groi) || 0;
            if (roiF === 'lt40' && !(v < 40)) return false;
            else if (roiF === '40-75' && !(v >= 40 && v < 75)) return false;
            else if (roiF === '75-125' && !(v >= 75 && v < 125)) return false;
            else if (roiF === 'gt125' && !(v >= 125)) return false;
        }

        const nroiF = $('#dp-nroi-filter').val();
        if (nroiF && nroiF !== 'all') {
            const v = parseFloat(d.groi) || 0;
            if (nroiF === 'lt-40' && !(v < 40)) return false;
            else if (nroiF === '40-70' && !(v >= 40 && v < 70)) return false;
            else if (nroiF === '70-125' && !(v >= 70 && v < 125)) return false;
            else if (nroiF === 'gte-125' && !(v >= 125)) return false;
        }

        const npftF = $('#dp-npft-filter').val();
        if (npftF && npftF !== 'all') {
            const v = parseFloat(d.gpft) || 0;
            if (npftF === 'lte-10' && !(v <= 10)) return false;
            else if (npftF === '10-20' && !(v > 10 && v < 20)) return false;
            else if (npftF === '20-33' && !(v >= 20 && v < 33)) return false;
            else if (npftF === 'gte-33' && !(v >= 33)) return false;
        }

        if (dpDilFilter !== 'all') {
            const ov = parseFloat(d.ov_l30) || 0;
            const dil = inv > 0 ? (ov / inv) * 100 : 0;
            if (dpDilFilter === 'red' && !(dil < 25)) return false;
            else if (dpDilFilter === 'green' && !(dil >= 25 && dil < 50)) return false;
            else if (dpDilFilter === 'pink' && !(dil >= 50)) return false;
        }

        const q = ($('#sku-search').val() || '').trim().toLowerCase();
        if (q) {
            const hay = (String(d.parent || '') + ' ' + String(d.sku || '')).toLowerCase();
            if (!hay.includes(q)) return false;
        }
        if (priceGtLmpFilterActive && window.PriceGtLmpBadge && !PriceGtLmpBadge.hasRedTriangle(d, 'price')) {
            return false;
        }
        if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge && !PriceLt80LmpBadge.hasPurpleTriangle(d, 'price')) {
            return false;
        }
        if (blueTriangleFilterActive && !dpHasBlueTriangle(d)) return false;
        return true;
    }
    function dpRowSprice(data) {
        if (!data) return 0;
        if (typeof chPromoTableSprice === 'function') {
            const saved = Number(chPromoTableSprice(data)) || 0;
            if (saved > 0) return saved;
        }
        return parseFloat(data.SPRICE != null ? data.SPRICE : data.sprice) || 0;
    }
    function dpHasBlueTriangle(data) {
        if (!data || dpIsParentRow(data)) return false;
        if (!(dpInv(data) > 0)) return false;
        const sprice = dpRowSprice(data);
        const price = parseFloat(data.price) || 0;
        return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
    }
    window.dpHasBlueTriangle = dpHasBlueTriangle;
    function dpShip(data) {
        // Ship is not used on Vinted analytics.
        return 0;
    }
    function dpSpriceMetrics(data, spriceOpt) {
        const sprice = spriceOpt != null ? Number(spriceOpt) : dpRowSprice(data);
        if (!(sprice > 0)) return { sgpft: 0, sroi: 0 };
        const margin = (typeof chPromoTakehomeMargin === 'function')
            ? chPromoTakehomeMargin(data)
            : (parseFloat(data && data._margin) || DP_MARGIN);
        const lp = parseFloat(data && (data.lp != null ? data.lp : data.LP_productmaster)) || 0;
        const ship = dpShip(data);
        return {
            sgpft: Math.round(((sprice * margin - ship - lp) / sprice) * 100),
            sroi: lp > 0 ? Math.round(((sprice * margin - lp - ship) / lp) * 100) : 0
        };
    }
    function syncDpTriangleBadgeState() {
        $('#vinted-analytics-blue-triangle-badge').css({
            outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
            outlineOffset: blueTriangleFilterActive ? '2px' : ''
        });
    }
    function anyModeActive() {
        return decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive;
    }
    function updateSelectedCount() {
        const count = selectedSkus.size;
        $('#selected-skus-count').text(`${count} SKU${count !== 1 ? 's' : ''} selected`);
        $('#discount-input-container').toggle(anyModeActive() && count > 0);
    }
    function updateSelectAllHeaderCheckbox() {
        const el = document.getElementById('vinted-select-all');
        if (!el || !table) return;
        const rows = table.getRows('active');
        if (!rows.length) {
            el.checked = false;
            el.indeterminate = false;
            return;
        }
        let selected = 0;
        rows.forEach(r => {
            const d = r.getData();
            if (d.sku && !dpIsParentRow(d) && selectedSkus.has(String(d.sku))) selected++;
        });
        const kids = rows.filter(r => !dpIsParentRow(r.getData())).length;
        el.checked = selected === kids && kids > 0;
        el.indeterminate = selected > 0 && selected < kids;
    }
    function syncSpriceModeBtn() {
        const $btn = $('#sprice-mode-btn');
        $btn.removeClass('btn-primary btn-secondary btn-warning btn-success btn-info btn-danger btn-outline-primary btn-outline-secondary btn-outline-danger btn-outline-warning btn-outline-success btn-outline-info');
        if (decreaseModeActive) {
            $btn.addClass('btn-warning').html('<i class="fas fa-minus-circle"></i> Decrease');
        } else if (increaseModeActive) {
            $btn.addClass('btn-success').html('<i class="fas fa-plus-circle"></i> Increase');
        } else if (samePriceModeActive) {
            $btn.addClass('btn-info').html('<i class="fas fa-equals"></i> Same Price');
        } else if (targetSnroiModeActive) {
            $btn.addClass('btn-info').html('<i class="fas fa-bullseye"></i> Target SNROI%');
        } else if (targetSgroiModeActive) {
            $btn.addClass('btn-info').html('<i class="fas fa-bullseye"></i> Target SGROI%');
        } else {
            $btn.addClass('btn-primary').html('<i class="fas fa-percent"></i>');
        }
    }
    function syncDiscountInputUi() {
        const $input = $('#discount-percentage-input');
        const isTarget = targetSnroiModeActive || targetSgroiModeActive;
        if (isTarget) {
            $('#discount-type-select-wrap').hide();
            $('#discount-input-label').removeClass('d-none').text(targetSgroiModeActive ? 'Target SGROI (%):' : 'Target SNROI (%):');
            $input.attr('placeholder', 'e.g. 25 (can be negative)').attr('step', '0.01').removeAttr('min').removeAttr('max');
            $('#apply-discount-btn').text(targetSgroiModeActive ? 'Apply Target SGROI%' : 'Apply Target SNROI%');
        } else if (samePriceModeActive) {
            $('#discount-type-select-wrap').hide();
            $('#discount-input-label').removeClass('d-none').text('Same Price ($):');
            $input.attr('placeholder', 'Enter price (e.g. 19.99)').attr('step', '0.01');
            $('#apply-discount-btn').text('Apply Same Price');
        } else {
            $('#discount-type-select-wrap').show();
            $('#discount-input-label').addClass('d-none');
            const t = $('#discount-type-select').val();
            $input.attr('placeholder', t === 'percentage' ? 'Enter %' : 'Enter $');
            $('#apply-discount-btn').text('Apply');
        }
    }
    // Vinted has no Ads% in S columns: SNROI = SGROI = (S*margin - ship - LP) / LP * 100
    // => S = (LP*(1+T/100) + ship) / margin   (ship = dpShip = 0)
    function dpPriceForTargetRoi(d, targetPct) {
        const lp = parseFloat(d && (d.lp != null ? d.lp : d.LP_productmaster)) || 0;
        const margin = (typeof chPromoTakehomeMargin === 'function')
            ? chPromoTakehomeMargin(d)
            : (parseFloat(d && d._margin) || DP_MARGIN);
        if (!(lp > 0) || !(margin > 0) || !isFinite(targetPct)) return null;
        const s = +(((lp * (1 + targetPct / 100)) + dpShip(d)) / margin).toFixed(2);
        return s > 0 ? s : null;
    }
    function enterPriceMode(which) {
        decreaseModeActive = which === 'decrease';
        increaseModeActive = which === 'increase';
        samePriceModeActive = which === 'same';
        targetSnroiModeActive = which === 'target_snroi';
        targetSgroiModeActive = which === 'target_sgroi';
        syncSpriceModeBtn();
        if (!anyModeActive()) {
            selectedSkus.clear();
        }
        updateSelectedCount();
        syncDiscountInputUi();
        if (table) table.redraw(true);
    }
    function roundToRetailPrice(price) {
        if (price < 20.99) return +price.toFixed(2);
        return +(Math.ceil(price) - 0.01).toFixed(2);
    }
    function normalizeDpParentKey(val) {
        if (val == null || val === '') return '';
        return String(val).trim().replace(/\s+/g, ' ').replace(/^PARENT\s+/i, '');
    }
    function buildDpUniqueParents() {
        const seen = {};
        const list = [];
        const rows = (Array.isArray(allTableData) && allTableData.length)
            ? allTableData
            : ((table && typeof table.getData === 'function' ? table.getData('all') : []) || []);
        rows.forEach(function(r) {
            const p = normalizeDpParentKey(r.parent);
            if (p && !seen[p]) { seen[p] = true; list.push(p); }
        });
        list.sort(function(a, b) { return String(a).localeCompare(String(b)); });
        return list;
    }
    function updateDpPlayButtonStates() {
        $('#play-backward').prop('disabled', !isDpPlayActive || currentDpParentIndex <= 0);
        $('#play-forward').prop('disabled', !isDpPlayActive || currentDpParentIndex >= dpUniqueParents.length - 1);
    }
    function applyDepopFilters() {
        if (!table || dpApplyingFilters) return;
        if (window.ParentExpand && ParentExpand.isExpanded()) {
            ParentExpand.beforeFilters(function() { applyDepopFilters(); });
            return;
        }

        const source = (Array.isArray(allTableData) && allTableData.length)
            ? allTableData
            : ((typeof table.getData === 'function' ? table.getData('all') : []) || []);
        if (!source.length) return;

        const filtered = source.filter(dpRowMatchesFilters);
        const soldF = $('#dp-sold-filter').val();
        $('.dp-filter-badge').removeClass('active-filter');
        if (soldF === 'more') $('#dp-sold-pct-badge').addClass('active-filter');
        if (soldF === 'zero') $('#dp-zero-sold-badge').addClass('active-filter');

        const seq = ++dpFilterSeq;
        dpApplyingFilters = true;
        Promise.resolve(table.setData(filtered)).then(function() {
            if (seq !== dpFilterSeq) return;
            try { table.clearFilter(true); } catch (e) { /* ignore */ }
            try { table.setPage(1); } catch (e) { /* ignore */ }
            updateSummary(filtered);
        }).catch(function() {
            /* keep last good view */
        }).then(function() {
            if (seq === dpFilterSeq) dpApplyingFilters = false;
        });
    }
    function updateSummary(rowsInput) {
        let rows = Array.isArray(rowsInput) ? rowsInput.slice() : [];
        if (!rows.length && table) {
            try {
                rows = table.getData('active') || table.getData() || [];
            } catch (e) {
                rows = [];
            }
        }

        let totalSales = 0, totalProfit = 0, totalCogs = 0, zeroSold = 0, moreSold = 0, visible = 0, totalVl30 = 0;
        rows.forEach(function(row) {
            if (dpIsParentRow(row)) return;
            visible++;
            const al30 = dpSoldQty(row);
            totalVl30 += al30;
            const sales = parseFloat(row.sales) || 0;
            const lp = parseFloat(row.lp) || 0;
            const ship = dpShip(row);
            const margin = parseFloat(row._margin) || DP_MARGIN;
            // L30 PFT from the Vinted sheet: (sales × margin) − (LP × qty).
            // Never do (Price $0 × margin) − LP — that made GROI −100%.
            if (sales > 0 && al30 > 0) {
                totalSales += sales;
                totalProfit += (sales * margin) - ((lp + ship) * al30);
                totalCogs += lp * al30;
            }
            if (dpInv(row) <= 0) return;
            if (al30 === 0) zeroSold++; else moreSold++;
        });
        const gpft = totalSales > 0 ? Math.round((totalProfit / totalSales) * 100) : 0;
        const groi = totalCogs > 0 ? Math.round((totalProfit / totalCogs) * 100) : 0;
        $('#dp-rows-count-badge').text('Row: ' + visible.toLocaleString());
        $('#dp-total-sales-badge').text('Sales: $' + Math.round(totalSales).toLocaleString());
        // Prefer the /vinted/sheet total (all rows in the L30 window); fall back to the visible rows.
        $('#dp-total-vl30-badge').text('V L30: ' + (sheetL30Qty !== null ? sheetL30Qty : totalVl30).toLocaleString());
        $('#dp-total-profit-badge').text('PFT: $' + Math.round(totalProfit).toLocaleString());
        $('#dp-avg-gpft-badge').text('GPFT: ' + gpft + '%');
        $('#dp-avg-roi-badge').text('GROI: ' + groi + '%');
        $('#dp-more-sold-count').text(moreSold.toLocaleString());
        $('#dp-zero-sold-count').text(zeroSold.toLocaleString());
        const lmpRows = (allTableData && allTableData.length) ? allTableData : rows;
        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.update('#vinted-analytics-price-gt-lmp-badge', lmpRows, 'vinted', 'price');
            if (window.PriceLt80LmpBadge) {
                PriceLt80LmpBadge.update('#vinted-analytics-price-lt80-lmp-badge', lmpRows, 'vinted', 'price');
            }
        }
        if (window.LmpMissingBadge) {
            LmpMissingBadge.update('#vinted-analytics-lmp-missing-badge', lmpRows, 'vinted');
        }
        let blue = 0;
        rows.forEach(function(row) { if (dpHasBlueTriangle(row)) blue++; });
        $('#vinted-analytics-blue-triangle-badge').html('<i class="fas fa-exclamation-triangle"></i> ' + blue.toLocaleString());
        syncDpTriangleBadgeState();
    
        if (window.AnalyticsDilBadge) {
            var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
            AnalyticsDilBadge.paintFromRows(__dilRows);
        }
    }

    // ========== LMP + Sku Link LMP (VintedSkuCompetitor source, same as /macys-pricing) ==========
    const LMP_DATA_URL = @json(route('vinted.analytics.lmp.data'));
    const LMP_ADD_URL = @json(route('vinted.analytics.lmp.add'));
    const LMP_DELETE_URL = @json(route('vinted.analytics.lmp.delete'));
    const linkedSkuAddUrl = @json(route('sku.link.lmp.linked-skus.add'));
    const linkedSkuBulkLinkUrl = @json(route('sku.link.lmp.linked-skus.bulk-link'));
    const linkedSkuRemoveUrl = @json(route('sku.link.lmp.linked-skus.remove'));
    const filteredSkusUrl = @json(route('sku.link.lmp.filtered-skus'));
    const lmpCsrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    let currentLmpData = { sku: null, competitors: [], lowestPrice: null, linkedLmpSkus: [] };
    let linkedSkuModalRow = null;
    let linkedSkuModalSelectedSkus = new Set();
    let linkedSkuSuggestionTimer = null;
    let linkedSkuSuggestionRequestId = 0;

    function lmpEsc(text) {
        return String(text == null ? '' : text)
            .replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
    function lmpModalShow(id) {
        const el = document.getElementById(id);
        if (el) bootstrap.Modal.getOrCreateInstance(el).show();
    }
    function lmpModalHide(id) {
        const el = document.getElementById(id);
        if (el) bootstrap.Modal.getOrCreateInstance(el).hide();
    }
    function rowSkuForLinkLmp(rowData) {
        return String(rowData && rowData.sku || '').trim();
    }

    function lmpColumnFormatter(cell) {
        const rowData = cell.getRow().getData();
        if (window.ParentExpand) {
            const avgHtml = ParentExpand.parentAvgLmpHtml(rowData, {
                dataset: typeof allTableData !== 'undefined' ? allTableData : undefined
            });
            if (avgHtml !== null) return avgHtml;
        }
        if (dpIsParentRow(rowData)) return '';
        const lmpPrice = cell.getValue();
        const sku = rowSkuForLinkLmp(rowData);
        const total = rowData.lmp_entries_total || 0;
        const linked = Array.isArray(rowData.linked_lmp_skus) ? rowData.linked_lmp_skus : [];
        const linkedAttr = lmpEsc(JSON.stringify(linked));
        const price = parseFloat(rowData.price) || 0;

        let html = '<div style="display:flex;flex-direction:row;align-items:center;justify-content:center;gap:4px;flex-wrap:nowrap;">';
        if (!lmpPrice && total === 0) {
            html += '<a href="#" class="view-lmp-competitors" data-sku="' + lmpEsc(sku) + '" data-linked-skus="' + linkedAttr
                + '" style="color:#999;text-decoration:none;cursor:pointer;font-size:12px;" title="Add competitors">N/A</a>';
        } else if (lmpPrice) {
            const finalPrice = parseFloat(lmpPrice) || 0;
            const color = (price > 0 && finalPrice < price) ? '#dc3545' : '#28a745';
            html += '<span style="color:' + color + ';font-weight:600;font-size:14px;">$' + finalPrice.toFixed(2) + '</span>';
        }
        if (total > 0) {
            html += '<a href="#" class="view-lmp-competitors" data-sku="' + lmpEsc(sku) + '" data-linked-skus="' + linkedAttr
                + '" style="color:#007bff;text-decoration:none;cursor:pointer;font-size:12px;font-weight:600;" title="View competitors">' + total + '</a>';
        } else if (lmpPrice) {
            html += '<a href="#" class="view-lmp-competitors" data-sku="' + lmpEsc(sku) + '" data-linked-skus="' + linkedAttr
                + '" style="color:#007bff;text-decoration:none;cursor:pointer;font-size:11px;"><i class="fa fa-plus"></i> Add</a>';
        }
        return html + '</div>';
    }

    function linkedLmpSkuFormatter(cell) {
        const row = cell.getRow().getData();
        if (dpIsParentRow(row)) return '';
        const rowSku = rowSkuForLinkLmp(row);
        let skus = row.linked_lmp_skus || [];
        if (typeof skus === 'string') {
            try { skus = JSON.parse(skus) || []; } catch (e) { skus = []; }
        }
        if (!Array.isArray(skus)) skus = [];
        if (!skus.length && rowSku) skus = [rowSku];
        const seen = new Set();
        skus = skus.filter(function (s) {
            const norm = String(s || '').trim().toUpperCase();
            if (!norm || seen.has(norm)) return false;
            seen.add(norm);
            return true;
        });
        const badges = skus.length
            ? skus.map(function (s) {
                const text = String(s || '').trim();
                const isSelf = text.toUpperCase() === rowSku.toUpperCase();
                const removeBtn = isSelf ? '' : '<button type="button" class="btn-close sku-link-lmp-remove" data-linked-sku="'
                    + lmpEsc(text) + '" aria-label="Remove link"></button>';
                return '<span class="linked-sku-badge-wrap badge bg-info-subtle text-dark border me-1 mb-1"><span class="linked-sku-badge">'
                    + lmpEsc(text) + '</span>' + removeBtn + '</span>';
            }).join('')
            : '<span class="text-muted fst-italic">No SKUs</span>';
        return '<div class="d-flex flex-wrap align-items-start py-1" style="line-height:1.6;">' + badges + '</div>';
    }

    function linkedLmpSkuAddFormatter(cell) {
        const row = cell.getRow().getData();
        const rowSku = rowSkuForLinkLmp(row);
        if (dpIsParentRow(row) || !rowSku) return '';
        return '<div class="d-flex align-items-center justify-content-center py-1">'
            + '<button type="button" class="btn btn-sm btn-outline-primary sku-link-lmp-add-btn" title="Link another SKU" style="padding:2px 8px;" data-sku="'
            + lmpEsc(rowSku) + '"><i class="mdi mdi-plus"></i> +</button></div>';
    }

    function applyAffectedLinkedSkuRows(affected) {
        if (!table || !Array.isArray(affected)) return;
        const bySku = {};
        affected.forEach(function (item) { if (item && item.sku) bySku[item.sku] = item.linked_lmp_skus || []; });
        table.getRows().forEach(function (row) {
            const sku = rowSkuForLinkLmp(row.getData());
            if (Object.prototype.hasOwnProperty.call(bySku, sku)) row.update({ linked_lmp_skus: bySku[sku] });
        });
        table.replaceData();
    }

    function lmpPostJson(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': lmpCsrf,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
            body: JSON.stringify(body),
        }).then(function (res) { return res.json(); });
    }

    function removeLinkedSkuFromRow(rowData, linkedSku) {
        const sku = rowSkuForLinkLmp(rowData);
        const target = String(linkedSku || '').trim();
        if (!sku || !target) return;
        if (!confirm('Remove LMP link between "' + sku + '" and "' + target + '"?')) return;
        lmpPostJson(linkedSkuRemoveUrl, { sku: sku, linked_sku: target })
            .then(function (response) {
                if (!response.success) throw new Error(response.message || 'Could not remove linked SKU.');
                applyAffectedLinkedSkuRows(response.affected);
            })
            .catch(function (err) { alert(err.message || 'Could not remove linked SKU.'); });
    }

    function updateLinkedSkuSelectedSummary() {
        const wrap = document.getElementById('sku-link-lmp-selected-wrap');
        const listEl = document.getElementById('sku-link-lmp-selected-skus');
        const countEl = document.getElementById('sku-link-lmp-selected-count');
        const saveLabel = document.getElementById('sku-link-lmp-save-btn-label');
        const selected = Array.from(linkedSkuModalSelectedSkus);
        if (countEl) countEl.textContent = String(selected.length);
        if (saveLabel) saveLabel.textContent = selected.length > 1 ? ('Link ' + selected.length + ' SKUs') : 'Link SKU(s)';
        if (!wrap || !listEl) return;
        if (!selected.length) {
            wrap.classList.add('d-none');
            listEl.innerHTML = '';
            return;
        }
        wrap.classList.remove('d-none');
        listEl.innerHTML = selected.map(function (s) {
            return '<span class="sku-link-lmp-selected-chip">' + lmpEsc(s)
                + '<button type="button" class="sku-link-lmp-selected-remove" data-sku="' + lmpEsc(s) + '" title="Remove">&times;</button></span>';
        }).join('');
    }

    function renderLinkedSkuSuggestions(term) {
        const wrap = document.getElementById('sku-link-lmp-suggestions');
        if (!wrap) return;
        const query = String(term || '').trim();
        if (!query) {
            wrap.classList.add('d-none');
            wrap.innerHTML = '';
            return;
        }
        clearTimeout(linkedSkuSuggestionTimer);
        linkedSkuSuggestionTimer = setTimeout(function () {
            const requestId = ++linkedSkuSuggestionRequestId;
            fetch(filteredSkusUrl + '?sku=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            })
                .then(function (res) { return res.json(); })
                .then(function (response) {
                    if (requestId !== linkedSkuSuggestionRequestId) return;
                    if (!response.success) throw new Error(response.message || 'Could not search SKUs.');
                    const currentSku = rowSkuForLinkLmp(linkedSkuModalRow).toUpperCase();
                    const existing = new Set(
                        (Array.isArray(linkedSkuModalRow && linkedSkuModalRow.linked_lmp_skus) ? linkedSkuModalRow.linked_lmp_skus : [])
                            .map(function (s) { return String(s || '').trim().toUpperCase(); })
                    );
                    const matches = (Array.isArray(response.skus) ? response.skus : [])
                        .map(function (s) { return String(s || '').trim(); })
                        .filter(function (s) { const n = s.toUpperCase(); return s && n !== currentSku && !existing.has(n); })
                        .slice(0, 12);
                    if (!matches.length) {
                        wrap.classList.add('d-none');
                        wrap.innerHTML = '';
                        return;
                    }
                    wrap.classList.remove('d-none');
                    wrap.innerHTML = matches.map(function (s) {
                        const checked = linkedSkuModalSelectedSkus.has(s) ? 'checked' : '';
                        return '<label class="list-group-item list-group-item-action py-2 sku-link-lmp-suggestion-item d-flex align-items-center gap-2 mb-0">'
                            + '<input type="checkbox" class="form-check-input sku-link-lmp-suggestion-cb" value="' + lmpEsc(s) + '" ' + checked + '>'
                            + '<span class="flex-grow-1">' + lmpEsc(s) + '</span></label>';
                    }).join('');
                })
                .catch(function () {
                    if (requestId !== linkedSkuSuggestionRequestId) return;
                    wrap.classList.add('d-none');
                    wrap.innerHTML = '';
                });
        }, 200);
    }

    function getLinkedSkuModalSelections() {
        const selected = Array.from(linkedSkuModalSelectedSkus);
        const inputVal = String(document.getElementById('sku-link-lmp-input')?.value || '').trim();
        const sourceNorm = rowSkuForLinkLmp(linkedSkuModalRow).toUpperCase();
        if (inputVal && inputVal.toUpperCase() !== sourceNorm) {
            if (!selected.some(function (s) { return s.toUpperCase() === inputVal.toUpperCase(); })) selected.push(inputVal);
        }
        return selected;
    }

    function openLinkedSkuModal(rowData) {
        if (!rowSkuForLinkLmp(rowData)) return;
        linkedSkuModalRow = rowData;
        linkedSkuModalSelectedSkus = new Set();
        document.getElementById('sku-link-lmp-source').textContent = rowSkuForLinkLmp(rowData);
        const input = document.getElementById('sku-link-lmp-input');
        input.value = '';
        renderLinkedSkuSuggestions('');
        updateLinkedSkuSelectedSummary();
        lmpModalShow('skuLinkLmpModal');
        setTimeout(function () { input && input.focus(); }, 200);
    }

    function saveLinkedSkuFromModal() {
        const sourceSku = rowSkuForLinkLmp(linkedSkuModalRow);
        if (!sourceSku) return;
        const toLink = getLinkedSkuModalSelections();
        if (!toLink.length) {
            alert('Select one or more SKUs from the list, or enter a SKU to link.');
            return;
        }
        const unique = [];
        const seen = new Set();
        [sourceSku].concat(toLink).forEach(function (s) {
            const norm = String(s || '').trim().toUpperCase();
            if (!norm || seen.has(norm)) return;
            seen.add(norm);
            unique.push(String(s).trim());
        });
        if (unique.length < 2) {
            alert('Select at least one SKU to link.');
            return;
        }
        const btn = document.getElementById('sku-link-lmp-save-btn');
        const original = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Linking...';
        }
        const isBulk = unique.length > 2 || toLink.length > 1;
        lmpPostJson(isBulk ? linkedSkuBulkLinkUrl : linkedSkuAddUrl,
            isBulk ? { skus: unique } : { sku: sourceSku, linked_sku: toLink[0] })
            .then(function (response) {
                if (!response.success) throw new Error(response.message || 'Could not link SKU(s).');
                linkedSkuModalSelectedSkus = new Set();
                lmpModalHide('skuLinkLmpModal');
                applyAffectedLinkedSkuRows(response.affected);
            })
            .catch(function (err) { alert(err.message || 'Could not link SKU(s).'); })
            .finally(function () {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = original;
                }
            });
    }

    function loadVintedCompetitorsModal(sku, linkedLmpSkus) {
        $('#lmpSku').text(sku);
        $('#addCompSku').val(sku);
        $('#addCompItemId, #addCompPrice, #addCompShipping, #addCompLink, #addCompTitle').val('');
        currentLmpData.sku = sku;
        currentLmpData.linkedLmpSkus = Array.isArray(linkedLmpSkus) ? linkedLmpSkus : [];
        lmpModalShow('lmpModal');
        $('#lmpDataList').html('<div class="text-center py-5"><div class="spinner-border text-primary" role="status">'
            + '<span class="visually-hidden">Loading...</span></div><p class="mt-2">Loading competitors...</p></div>');
        $.ajax({
            url: LMP_DATA_URL,
            method: 'GET',
            traditional: true,
            data: { sku: sku, linked_lmp_skus: currentLmpData.linkedLmpSkus },
            success: function (response) {
                if (response.success && response.competitors && response.competitors.length > 0) {
                    currentLmpData.competitors = response.competitors;
                    currentLmpData.lowestPrice = response.lowest_price;
                    renderVintedCompetitorsList(response.competitors, response.lowest_price);
                } else {
                    currentLmpData.competitors = [];
                    $('#lmpDataList').html('<div class="alert alert-warning"><i class="fa fa-info-circle"></i> No competitors found yet. Add your first competitor above!</div>');
                }
            },
            error: function () {
                $('#lmpDataList').html('<div class="alert alert-danger"><i class="fa fa-exclamation-triangle"></i> Could not load competitors. Please try again.</div>');
            }
        });
    }

    function renderVintedCompetitorsList(competitors, lowestPrice) {
        if (!competitors || competitors.length === 0) {
            $('#lmpDataList').html('<div class="alert alert-info"><i class="fa fa-info-circle"></i> No competitors found for this SKU</div>');
            return;
        }
        let l1Price = (window.LmpIgnore && LmpIgnore.l1) ? LmpIgnore.l1(competitors) : null;
        if (l1Price === null && lowestPrice != null) l1Price = parseFloat(lowestPrice);
        let html = '<div class="table-responsive"><table class="table table-striped table-hover">';
        html += '<thead class="table-dark"><tr><th>Image</th><th>Item ID</th><th>Price</th><th>Shipping</th><th>Total</th><th>Title</th>'
            + LmpIgnore.header() + '<th>Actions</th></tr></thead><tbody>';
        competitors.forEach(function (item) {
            const ignored = !!item.ignored;
            const total = parseFloat(item.total_price || 0);
            const isLowest = !ignored && l1Price != null && Math.abs(total - l1Price) < 0.01;
            const rowClass = (ignored ? 'lmp-ignored-row ' : '') + (isLowest ? 'table-success' : '');
            const badge = isLowest ? '<span class="badge bg-success ms-2">Lowest</span>'
                : (ignored ? '<span class="badge bg-secondary ms-2">Ignored</span>' : '');
            const link = item.link || '';
            const imageCell = item.image
                ? '<img src="' + lmpEsc(item.image) + '" alt="" style="width:48px;height:48px;object-fit:contain;border-radius:4px;" loading="lazy">'
                : '<span class="text-muted">—</span>';
            const ship = parseFloat(item.shipping_cost || 0);
            html += '<tr class="' + rowClass + '">'
                + '<td>' + imageCell + '</td>'
                + '<td><span class="text-primary" style="font-weight:600;font-size:11px;">' + lmpEsc(item.item_id || 'N/A') + '</span></td>'
                + '<td>$' + parseFloat(item.price || 0).toFixed(2) + '</td>'
                + '<td>' + (ship === 0 ? '<span class="badge bg-info">FREE</span>' : '$' + ship.toFixed(2)) + '</td>'
                + '<td><strong>$' + total.toFixed(2) + '</strong> ' + badge + '</td>'
                + '<td style="max-width:250px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + lmpEsc(item.title || 'N/A') + '</td>'
                + '<td class="text-center align-middle">' + LmpIgnore.checkbox(item, 'vinted', currentLmpData.sku || '') + '</td>'
                + '<td><div class="btn-group btn-group-sm">'
                + (link ? '<a href="' + lmpEsc(link) + '" target="_blank" rel="noopener" class="btn btn-sm btn-info" title="Open listing"><i class="fa fa-external-link"></i></a>' : '')
                + '<button class="btn btn-sm btn-danger delete-vinted-lmp-btn" data-id="' + item.id + '" data-item-id="' + lmpEsc(item.item_id)
                + '" data-price="' + item.total_price + '" title="Delete"><i class="fa fa-trash"></i></button>'
                + '</div></td></tr>';
        });
        html += '</tbody></table></div>';
        if (l1Price != null) {
            html = '<div class="small text-muted mb-2">L1 (lowest non-ignored): <strong>$' + Number(l1Price).toFixed(2) + '</strong></div>' + html;
        }
        $('#lmpDataList').html(html);
    }

    LmpIgnore.bind({
        marketplace: 'vinted',
        sku: function () { return currentLmpData.sku || ''; },
        onToggled: function (id, ignored) {
            (currentLmpData.competitors || []).forEach(function (c) {
                if (String(c.id) === String(id)) c.ignored = ignored;
            });
            currentLmpData.lowestPrice = LmpIgnore.l1(currentLmpData.competitors);
            renderVintedCompetitorsList(currentLmpData.competitors, currentLmpData.lowestPrice);
            if (table) table.replaceData();
        }
    });

    $(document).on('click', '.view-lmp-competitors', function (e) {
        e.preventDefault();
        const sku = $(this).data('sku');
        let linkedSkus = $(this).data('linked-skus') || [];
        if (typeof linkedSkus === 'string') {
            try { linkedSkus = JSON.parse(linkedSkus) || []; } catch (err) { linkedSkus = []; }
        }
        if ((!Array.isArray(linkedSkus) || !linkedSkus.length) && table) {
            const r = table.getRows().find(function (row) { return row.getData().sku === sku; });
            const fromRow = r ? r.getData().linked_lmp_skus : null;
            if (Array.isArray(fromRow)) linkedSkus = fromRow;
        }
        loadVintedCompetitorsModal(sku, linkedSkus);
    });

    $(document).on('submit', '#addCompetitorForm', function (e) {
        e.preventDefault();
        const $btn = $(this).find('button[type="submit"]');
        const originalHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Adding...');
        $.ajax({
            url: LMP_ADD_URL,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': lmpCsrf },
            data: {
                sku: $('#addCompSku').val(),
                item_id: $('#addCompItemId').val(),
                price: $('#addCompPrice').val(),
                shipping_cost: $('#addCompShipping').val() || 0,
                product_link: $('#addCompLink').val(),
                product_title: $('#addCompTitle').val()
            },
            success: function (response) {
                if (response.success) {
                    showToast('Competitor added successfully', 'success');
                    loadVintedCompetitorsModal($('#addCompSku').val(), currentLmpData.linkedLmpSkus);
                    if (table) table.replaceData();
                } else {
                    showToast(response.error || 'Failed to add competitor', 'error');
                }
            },
            error: function (xhr) {
                showToast((xhr.responseJSON && xhr.responseJSON.error) || 'Failed to add competitor', 'error');
            },
            complete: function () { $btn.prop('disabled', false).html(originalHtml); }
        });
    });

    $(document).on('click', '.delete-vinted-lmp-btn', function () {
        const $btn = $(this);
        if (!confirm('Delete competitor ' + $btn.data('item-id') + ' ($' + $btn.data('price') + ')?')) return;
        const originalHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
        $.ajax({
            url: LMP_DELETE_URL,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': lmpCsrf },
            data: { id: $btn.data('id') },
            success: function (response) {
                if (response.success) {
                    showToast('Competitor deleted successfully', 'success');
                    loadVintedCompetitorsModal(currentLmpData.sku, currentLmpData.linkedLmpSkus);
                    if (table) table.replaceData();
                } else {
                    showToast(response.error || 'Failed to delete competitor', 'error');
                }
            },
            error: function (xhr) {
                showToast((xhr.responseJSON && xhr.responseJSON.error) || 'Failed to delete competitor', 'error');
            },
            complete: function () { $btn.prop('disabled', false).html(originalHtml); }
        });
    });

    document.getElementById('sku-link-lmp-input')?.addEventListener('input', function () {
        renderLinkedSkuSuggestions(this.value);
    });
    document.getElementById('sku-link-lmp-suggestions')?.addEventListener('click', function (e) {
        const item = e.target.closest('.sku-link-lmp-suggestion-item');
        if (!item) return;
        const cb = item.querySelector('.sku-link-lmp-suggestion-cb');
        if (!cb || e.target === cb) return;
        cb.checked = !cb.checked;
        cb.dispatchEvent(new Event('change', { bubbles: true }));
    });
    document.getElementById('sku-link-lmp-suggestions')?.addEventListener('change', function (e) {
        const cb = e.target.closest('.sku-link-lmp-suggestion-cb');
        if (!cb) return;
        const s = String(cb.value || '').trim();
        if (!s) return;
        if (cb.checked) linkedSkuModalSelectedSkus.add(s); else linkedSkuModalSelectedSkus.delete(s);
        updateLinkedSkuSelectedSummary();
    });
    document.getElementById('sku-link-lmp-selected-skus')?.addEventListener('click', function (e) {
        const btn = e.target.closest('.sku-link-lmp-selected-remove');
        if (!btn) return;
        linkedSkuModalSelectedSkus.delete(String(btn.dataset.sku || '').trim());
        document.querySelectorAll('.sku-link-lmp-suggestion-cb').forEach(function (cb) {
            if (cb.value === btn.dataset.sku) cb.checked = false;
        });
        updateLinkedSkuSelectedSummary();
    });
    document.getElementById('sku-link-lmp-save-btn')?.addEventListener('click', saveLinkedSkuFromModal);

    $(document).ready(function() {
        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

        table = new Tabulator("#vinted-analytics-table", {
            ajaxURL: "{{ route('vinted.analytics.data') }}",
            ajaxResponse: function(_url, _params, response) {
                const data = (response && response.data) ? response.data : [];
                allTableData = data;
                sheetL30Qty = parseInt(response && response.sheet_l30_qty, 10) || 0;
                $('#dp-total-vl30-badge').text('V L30: ' + sheetL30Qty.toLocaleString());
                if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
                return data;
            },
            layout: "fitDataStretch",
            pagination: true,
            paginationSize: 50,
            paginationSizeSelector: [25, 50, 100, 200, 500, true],
            placeholder: "No SKUs found.",
            rowFormatter: function(row) {
                if (dpIsParentRow(row.getData())) row.getElement().classList.add('dp-parent-row');
            },
            columns: [
                {
                    title: '<div class="vinted-select-header"><input type="checkbox" id="vinted-select-all"></div>',
                    field: "_select",
                    width: 38,
                    headerSort: false,
                    frozen: true,
                    hozAlign: "center",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d) || !d.sku) return '';
                        const safe = String(d.sku).replace(/&/g, '&amp;').replace(/"/g, '&quot;');
                        const checked = selectedSkus.has(String(d.sku)) ? 'checked' : '';
                        return `<input type="checkbox" class="vinted-sku-chk" data-sku="${safe}" ${checked}>`;
                    }
                },
                {
                    title: "Parent",
                    field: "parent",
                    width: 120,
                    frozen: true,
                    visible: false,
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '';
                        const v = cell.getValue() || '';
                        if (!v) return '<span style="color:#adb5bd;">–</span>';
                        return `<span style="color:#0d6efd;font-size:11px;font-weight:600;">${v}</span>`;
                    }
                },
                (window.ParentExpand ? ParentExpand.columnDef() : { title: "P", field: "_parent_expand", width: 36, headerSort: false }),
                {
                    title: "Image",
                    field: "image",
                    width: 60,
                    headerSort: false,
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const v = cell.getValue();
                        if (dpIsParentRow(d) || !v) return '';
                        return `<img src="${v}" alt="" style="width:44px;height:44px;object-fit:cover;border-radius:4px;">`;
                    }
                },
                {
                    title: "SKU",
                    field: "sku",
                    minWidth: 200,
                    frozen: true,
                    cssClass: "fw-bold text-primary",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const val = cell.getValue() || '';
                        if (dpIsParentRow(d)) return `<span style="color:#1e40af;font-weight:700;">${val}</span>`;
                        return `<span class="fw-bold">${String(val).replace(/</g,'&lt;')}</span>`;
                    }
                },
                {
                    title: "INV",
                    field: "inv",
                    sorter: "number",
                    hozAlign: "center",
                    width: 55,
                    formatter: function(cell) {
                        const val = dpInv(cell.getRow().getData());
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
                        const inv = parseFloat(row.inv) || 0;
                        const ovL30 = parseFloat(row.ov_l30) || 0;
                        if (inv === 0) return `<span style="color:#6c757d;">0%</span>`;
                        const dil = (ovL30 / inv) * 100;
                        const color = dil < 25 ? '#dc3545' : dil < 50 ? '#28a745' : '#e83e8c';
                        return `<span style="color:${color};font-weight:600;">${Math.round(dil)}%</span>`;
                    }
                },
                {
                    title: "V L30",
                    field: "al30",
                    sorter: "number",
                    hozAlign: "center",
                    width: 55,
                    headerTooltip: "Vinted units sold from /vinted/sheet last 30 sale days",
                    formatter: function(cell) {
                        return `<span style="font-weight:700;">${parseInt(cell.getValue(), 10) || 0}</span>`;
                    }
                },
                {
                    title: "V L7 Sold",
                    field: "V L7",
                    hozAlign: "center",
                    width: 60,
                    sorter: "number",
                    headerTooltip: "Units sold in the last 7 Pacific days (through today), from marketplace order lines.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (dpIsParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                        return Math.round(parseFloat(cell.getValue()) || 0);
                    }
                },
                {
                    title: "PV L30",
                    field: "p_v_l30",
                    hozAlign: "center",
                    width: 70,
                    sorter: "number",
                    headerTooltip: "Projected units sold (30-day pace) = V L7 Sold \u00f7 7 \u00d7 30. Arrow compares PV L30 vs V L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                    mutator: function(value, data) {
                        return ((parseFloat(data["V L7"]) || 0) / 7) * 30;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (dpIsParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                        const p = Math.round(parseFloat(cell.getValue()) || 0);
                        const l30 = Math.round(parseFloat(rowData.al30) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                        const tip = 'PV L30 ' + p + ' vs V L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + p +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                {
                    title: "Order Status",
                    field: "order_status",
                    hozAlign: "center",
                    width: 95,
                    headerTooltip: "Status of the latest order for this SKU on /vinted/sheet: Delivered (Delivery Conf = Yes), Paid (Pmt Recd Conf = Yes), otherwise Pending.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const v = String(cell.getValue() || '');
                        if (dpIsParentRow(d) || !v) return '<span style="color:#6c757d;">–</span>';
                        const color = v === 'Delivered' ? 'success' : (v === 'Paid' ? 'info' : 'warning');
                        return '<span class="badge bg-' + color + (color === 'warning' ? ' text-dark' : '') + '">' + v + '</span>';
                    }
                },
                {
                    title: "Std Prc",
                    field: "STANDARD_PRICE",
                    sorter: "number",
                    hozAlign: "center",
                    width: 75,
                    headerTooltip: "Amazon STANDARD_PRICE for this SKU (same as /alibaba-analytics STD Price). A SKU with none uses its Sku Link group's Std Prc.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        const v = parseFloat(cell.getValue()) || 0;
                        return v > 0 ? money(v) : '<span style="color:#6c757d;">–</span>';
                    }
                },
                {
                    title: "Price",
                    field: "price",
                    sorter: "number",
                    hozAlign: "right",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(cell.getValue(), d.lmp_price || d.lmp || d.LMP) : '');
                        const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(cell.getValue(), d.lmp_price || d.lmp || d.LMP) : '');
                        return money(cell.getValue()) + lmpTri + purpleTri;
                    }
                },
                {
                    title: "LMP",
                    field: "lmp_price",
                    hozAlign: "center",
                    sorter: "number",
                    width: 100,
                    headerTooltip: "Lowest market price across the SKU's Sku Link LMP group (non-ignored competitors). Green = Price at or below LMP, red = LMP below Price. Click to view / add competitors.",
                    formatter: lmpColumnFormatter
                },
                {
                    title: "Sku Link LMP",
                    field: "linked_lmp_skus",
                    hozAlign: "left",
                    headerHozAlign: "center",
                    width: 220,
                    headerSort: false,
                    cssClass: "linked-sku-col",
                    headerTooltip: "SKUs that share LMP competitors with this SKU.",
                    formatter: linkedLmpSkuFormatter,
                    cellClick: function (e, cell) {
                        const btn = e.target.closest('.sku-link-lmp-remove');
                        if (!btn) return;
                        e.preventDefault();
                        e.stopPropagation();
                        removeLinkedSkuFromRow(cell.getRow().getData(), btn.dataset.linkedSku || '');
                    }
                },
                {
                    title: "+",
                    field: "linked_lmp_sku_add",
                    hozAlign: "center",
                    headerHozAlign: "center",
                    width: 52,
                    headerSort: false,
                    cssClass: "linked-sku-add-col",
                    headerTooltip: "Link another SKU to share its LMP competitors.",
                    formatter: linkedLmpSkuAddFormatter,
                    cellClick: function (e, cell) {
                        if (!e.target.closest('.sku-link-lmp-add-btn')) return;
                        e.preventDefault();
                        e.stopPropagation();
                        openLinkedSkuModal(cell.getRow().getData());
                    }
                },
                {
                    title: "GPFT%",
                    field: "gpft",
                    sorter: "number",
                    hozAlign: "center",
                    width: 55,
                    headerTooltip: "GPFT = ((Price × margin) − LP) ÷ Price.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const v = parseFloat(cell.getValue());
                        if (isNaN(v) || (v === 0 && dpIsParentRow(d))) return '<span style="color:#6c757d;">–</span>';
                        return dpPctHtml(v, 'gpft');
                    }
                },
                {
                    title: "NPFT",
                    field: "npft",
                    sorter: "number",
                    hozAlign: "center",
                    width: 55,
                    headerTooltip: "Vinted has no ads. NPFT = GPFT.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const v = parseFloat(d.gpft);
                        if (isNaN(v) || (v === 0 && dpIsParentRow(d))) return '<span style="color:#6c757d;">–</span>';
                        return dpPctHtml(v, 'gpft');
                    }
                },
                {
                    title: "GROI%",
                    field: "groi",
                    sorter: "number",
                    hozAlign: "center",
                    width: 55,
                    headerTooltip: "GROI = ((Price × margin) − LP) ÷ LP. Margin from marketplace Vinted.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        return dpPctHtml(parseFloat(cell.getValue()) || 0, 'groi');
                    }
                },
                {
                    title: "NROI",
                    field: "nroi",
                    sorter: "number",
                    hozAlign: "center",
                    width: 55,
                    headerTooltip: "Vinted has no ads. NROI = GROI.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        return dpPctHtml(parseFloat(d.groi) || 0, 'groi');
                    }
                },
                {
                    title: "Profit",
                    field: "profit",
                    sorter: "number",
                    hozAlign: "center",
                    visible: false,
                    width: 70,
                    headerTooltip: "Unit profit = (Price × margin) − LP.",
                    formatter: function(cell) {
                        const v = parseFloat(cell.getValue()) || 0;
                        const color = v >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color:${color};font-weight:600;">${money(v)}</span>`;
                    }
                },
                {
                    title: "Sales",
                    field: "sales",
                    sorter: "number",
                    hozAlign: "center",
                    visible: false,
                    width: 80,
                    headerTooltip: "Σ item_price × qty from Vinted sales sheet (L30 window)",
                    formatter: function(cell) { return money(cell.getValue()); }
                },
                {
                    title: "LP",
                    field: "lp",
                    sorter: "number",
                    hozAlign: "right",
                    visible: false,
                    formatter: function(cell) { return money(cell.getValue()); }
                },
                ...(typeof channelPromoAnalyticsColumns === 'function' ? channelPromoAnalyticsColumns() : (typeof channelPromoPricingColumns === 'function' ? channelPromoPricingColumns() : [])),
                {
                    title: "SPRICE",
                    field: "SPRICE", cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); }, cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    sorter: "number",
                    hozAlign: "center",
                    width: 88,
                    headerTooltip: "S PRC. Blue triangle = S PRC ≠ Price. Red text = S PRC ≥ LMP. Final S PRC, no ship.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        let value = dpRowSprice(d);
                        if (!(value > 0)) return '<span class="text-muted">–</span>';
                        const live = parseFloat(d.price) || 0;
                        const lmp = parseFloat(d.lmp_price || d.lmp || d.LMP) || 0;
                        const cap = window.SpriceLmpCap ? SpriceLmpCap.apply(d, value) : null;
                        const overLmp = cap ? cap.alert : (lmp > 0 && value + 0.0001 >= lmp);
                        const status = String(d.SPRICE_STATUS || '');
                        let bg = '';
                        if (status === 'pushed') bg = 'background-color:#fff3cd;';
                        else if (status === 'applied') bg = 'background-color:#d4edda;';
                        else if (status === 'error') bg = 'background-color:#f8d7da;';
                        else if (d.has_custom_sprice) bg = 'background-color:#e7f1ff;';
                        const formatted = '$' + value.toFixed(2);
                        const priceHtml = overLmp
                            ? '<span style="color:#dc3545;font-weight:600;' + bg + 'padding:2px 6px;border-radius:3px;">' + formatted + '</span>'
                            : '<span style="font-weight:600;' + bg + 'padding:2px 6px;border-radius:3px;">' + formatted + '</span>';
                        const blueTri = (live > 0 && Math.round(value * 100) !== Math.round(live * 100))
                            ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                + value.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                            : '';
                        const redTri = overLmp
                            ? (cap ? cap.triangleHtml : '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;"></i>')
                            : '';
                        return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">'
                            + priceHtml + blueTri + redTri + '</span>';
                    }
                },
                {
                    title: "OP",
                    field: "op_sprice",
                    hozAlign: "center",
                    width: 50,
                    headerSort: true,
                    sorter: "number",
                    headerTooltip: "Offer Sprice calculator — separate from S PRC. Click to view Offer Sprice and SGPFT / SGROI / SPFT / SNROI. Ship is not used.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '';
                        return '<i class="fas fa-question-circle vn-op-btn" title="Offer Sprice"'
                            + ' style="color:#0d6efd;font-size:15px;cursor:pointer;line-height:1;"></i>';
                    },
                    cellClick: function(e, cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return;
                        openVnOpSpriceModal(cell.getRow());
                    }
                },
                {
                    title: "SGPFT",
                    field: "sgpft",
                    sorter: "number",
                    hozAlign: "center",
                    width: 55,
                    headerTooltip: "SGPFT = ((S PRC × margin) − LP) ÷ S PRC.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        return dpPctHtml(dpSpriceMetrics(d).sgpft, 'gpft');
                    }
                },
                {
                    title: "SNPFT",
                    field: "snpft",
                    sorter: "number",
                    hozAlign: "center",
                    width: 55,
                    headerTooltip: "Vinted has no ads. SNPFT = SGPFT.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        return dpPctHtml(dpSpriceMetrics(d).sgpft, 'gpft');
                    }
                },
                {
                    title: "SNROI",
                    field: "sroi",
                    sorter: "number",
                    hozAlign: "center",
                    width: 55,
                    headerTooltip: "SNROI = ((S PRC × margin) − LP) ÷ LP.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        return dpPctHtml(dpSpriceMetrics(d).sroi, 'groi');
                    }
                },
                {
                    title: "Sprc Dil",
                    field: "SPRC_DIL",
                    hozAlign: "center",
                    headerSort: true,
                    headerTooltip: "S PRC from OV Dil % → Target SNROI. Dil = OV L30 ÷ INV, including when V L30 = 0. Dil = 0 uses the 0–0 slab. Formula: (LP × (1 + SNROI%/100)) / margin.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (dpIsParentRow(rowData) || typeof ebayDilGroiMetaForRow !== 'function') return '';
                        const meta = ebayDilGroiMetaForRow(rowData);
                        if (!meta || !(meta.sprc > 0)) return '<span style="color:#adb5bd;">–</span>';
                        return '<span style="font-weight:600;color:#6f42c1;">$' + meta.sprc.toFixed(2) + '</span>';
                    },
                    width: 78
                },
            ],
            dataLoaded: function() {
                if (dpApplyingFilters) return;
                if (window.ParentExpand && ParentExpand.isExpanded()) return;
                if (typeof ebayScheduleSprcDilAutoApply === 'function') ebayScheduleSprcDilAutoApply();
                setTimeout(function() {
                    applyDepopFilters();
                    if (typeof window.chPromoAutofitColumns === 'function') window.chPromoAutofitColumns(table);
                }, 100);
            },
            dataFiltered: function(_f, rows) {
                updateSummary((rows || []).map(function(r) { return r.getData ? r.getData() : r; }));
            },
            renderComplete: function() {
                updateSummary();
                updateSelectAllHeaderCheckbox();
            }
        });

        if (window.ParentExpand) {
            ParentExpand.configure({
                parentField: 'parent',
                skuField: 'sku',
                getTable: function() { return table; },
                getDataset: function() { return allTableData; },
                onAfterExpand: function() { updateSummary(table.getData()); },
                onCollapse: function() { applyDepopFilters(); }
            });
            ParentExpand.bind();
        }

        function buildColumnDropdown() {
            if (window.AnalyticsColVis) {
                window.AnalyticsColVis.install({
                    getTable: function() { return table; },
                    menuId: 'column-dropdown-menu',
                    storageKey: 'vinted_analytics_col_cats_v1',
                    skipFields: ['_select', '_parent_expand'],
                    onSave: function() { saveColumnVisibilityToServer(); }
                });
                window.AnalyticsColVis.rebuild();
                return;
            }
            let html = '';
            table.getColumns().forEach(function(col) {
                const field = col.getField();
                const title = col.getDefinition().title;
                if (!field || field === '_select' || field === '_parent_expand' || !title) return;
                const label = String(title).replace(/<[^>]*>/g, '').trim();
                html += '<li class="dropdown-item"><label style="cursor:pointer;display:flex;align-items:center;gap:8px;">'
                    + '<input type="checkbox" class="column-toggle" data-field="' + field + '" '
                    + (col.isVisible() ? 'checked' : '') + '> ' + label + '</label></li>';
            });
            $('#column-dropdown-menu').html(html);
        }

        function saveColumnVisibilityToServer() {
            if (!table) return;
            const visibility = {};
            table.getColumns().forEach(function(col) {
                const field = col.getField();
                if (field && field !== '_select' && field !== '_parent_expand') visibility[field] = col.isVisible();
            });
            $.ajax({
                url: '{{ route("vinted.analytics.column.set") }}',
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({ visibility: visibility })
            });
        }

        function columnIsShown(value) {
            return value === true || value === 1 || value === '1' || value === 'true';
        }

        function applyColumnVisibilityFromServer() {
            $.ajax({
                url: '{{ route("vinted.analytics.column.get") }}',
                method: 'GET',
                success: function(visibility) {
                    if (!table || !visibility || !Object.keys(visibility).length) return;
                    Object.keys(visibility).forEach(function(field) {
                        const col = table.getColumn(field);
                        if (col) columnIsShown(visibility[field]) ? col.show() : col.hide();
                    });
                    buildColumnDropdown();
                }
            });
        }

        table.on('tableBuilt', function() {
            buildColumnDropdown();
            applyColumnVisibilityFromServer();
            setTimeout(function() {
                if (!dpApplyingFilters && allTableData.length) applyDepopFilters();
            }, 100);
        });

        document.getElementById('column-dropdown-menu').addEventListener('change', function(e) {
            if (!e.target.classList.contains('column-toggle')) return;
            const col = table.getColumn(e.target.dataset.field);
            if (!col) return;
            e.target.checked ? col.show() : col.hide();
            saveColumnVisibilityToServer();
        });

        $('#dp-inv-filter, #dp-sold-filter, #pl30-trend-filter, #dp-gpft-filter, #dp-cvr-filter, #dp-roi-filter, #dp-nroi-filter, #dp-npft-filter').on('change', applyDepopFilters);
        $('#sku-search').on('input', applyDepopFilters);
        $('#refresh-pricing-table').on('click', function() { if (table) table.setData(); });

        $(document).on('click', '.dp-dil-toggle', function(e) {
            e.preventDefault();
            $(this).closest('.dp-manual-dropdown').toggleClass('show');
        });
        $(document).on('click', '.dp-dil-item', function(e) {
            e.preventDefault();
            dpDilFilter = $(this).data('color') || 'all';
            $('.dp-dil-item').removeClass('active');
            $(this).addClass('active');
            const label = $(this).text().trim();
            const cls = dpDilFilter === 'red' ? 'red' : dpDilFilter === 'green' ? 'green' : dpDilFilter === 'pink' ? 'pink' : 'def';
            $('#dp-dil-btn').html('<span class="dp-sc ' + cls + '"></span>' + (dpDilFilter === 'all' ? 'DIL%' : label));
            $(this).closest('.dp-manual-dropdown').removeClass('show');
            applyDepopFilters();
        });
        $(document).on('click', function(e) {
            if (!$(e.target).closest('.dp-manual-dropdown').length) $('.dp-manual-dropdown').removeClass('show');
        });

        $('#dp-sold-pct-badge').on('click', function() {
            const next = $('#dp-sold-filter').val() === 'more' ? 'all' : 'more';
            $('#dp-sold-filter').val(next);
            applyDepopFilters();
        });
        $('#dp-zero-sold-badge').on('click', function() {
            const next = $('#dp-sold-filter').val() === 'zero' ? 'all' : 'zero';
            $('#dp-sold-filter').val(next);
            applyDepopFilters();
        });

        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.bind({
                badge: '#vinted-analytics-price-gt-lmp-badge',
                getActive: function() { return priceGtLmpFilterActive; },
                onToggle: function(on) {
                    priceGtLmpFilterActive = on;
                    if (on) blueTriangleFilterActive = false;
                    applyDepopFilters();
                }
            });
        }
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.bind({
                badge: '#vinted-analytics-price-lt80-lmp-badge',
                getActive: function() { return priceLt80LmpFilterActive; },
                onToggle: function(on) {
                    priceLt80LmpFilterActive = on;
                    if (on) blueTriangleFilterActive = false;
                    applyDepopFilters();
                }
            });
        }
        $('#vinted-analytics-blue-triangle-badge').on('click', function() {
            blueTriangleFilterActive = !blueTriangleFilterActive;
            if (blueTriangleFilterActive) {
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
            }
            applyDepopFilters();
            syncDpTriangleBadgeState();
        });

        $(document).on('click', '#dp-price-pct-dropdown a[data-mode]', function(e) {
            e.preventDefault();
            const mode = String($(this).data('mode') || '');
            $('#discount-percentage-input').val('');
            enterPriceMode(mode === 'cancel' ? '' : mode);
        });
        $('#discount-type-select').on('change', function() {
            if (samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) return;
            syncDiscountInputUi();
        });
        $('#apply-discount-btn').on('click', applyDiscount);
        $('#discount-percentage-input').on('keypress', function(e) { if (e.which === 13) applyDiscount(); });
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

        $('#clear-sprice-btn').on('click', clearSpriceForSelected);

        $(document).on('change', '#vinted-select-all', function() {
            const checked = $(this).prop('checked');
            table.getRows('active').forEach(r => {
                const d = r.getData();
                if (!d.sku || dpIsParentRow(d)) return;
                if (checked) selectedSkus.add(String(d.sku));
                else selectedSkus.delete(String(d.sku));
            });
            $('.vinted-sku-chk').each(function() {
                $(this).prop('checked', selectedSkus.has(String($(this).attr('data-sku'))));
            });
            updateSelectedCount();
        });
        $(document).on('change', '.vinted-sku-chk', function() {
            const sku = String($(this).attr('data-sku'));
            if (!sku) return;
            if ($(this).prop('checked')) selectedSkus.add(sku);
            else selectedSkus.delete(sku);
            updateSelectedCount();
            updateSelectAllHeaderCheckbox();
        });

        function startDpPlay() {
            dpUniqueParents = buildDpUniqueParents();
            if (!dpUniqueParents.length) return;
            isDpPlayActive = true;
            currentDpParentIndex = 0;
            $('#play-auto').hide();
            $('#play-pause').show();
            applyDepopFilters();
            try { table.setPage(1); } catch (e) {}
            updateDpPlayButtonStates();
        }
        function stopDpPlay() {
            isDpPlayActive = false;
            currentDpParentIndex = -1;
            $('#play-pause').hide();
            $('#play-auto').show();
            applyDepopFilters();
            updateDpPlayButtonStates();
        }
        $('#play-auto').on('click', startDpPlay);
        $('#play-pause').on('click', stopDpPlay);
        $('#play-forward').on('click', function() {
            if (!isDpPlayActive || currentDpParentIndex >= dpUniqueParents.length - 1) return;
            currentDpParentIndex++;
            applyDepopFilters();
            try { table.setPage(1); } catch (e) {}
            updateDpPlayButtonStates();
        });
        $('#play-backward').on('click', function() {
            if (!isDpPlayActive || currentDpParentIndex <= 0) return;
            currentDpParentIndex--;
            applyDepopFilters();
            try { table.setPage(1); } catch (e) {}
            updateDpPlayButtonStates();
        });

        $('#import-form').on('submit', function(e) {
            e.preventDefault();
            const fileInput = $('#import-file')[0];
            if (!fileInput.files || !fileInput.files[0]) {
                showToast('Choose a CSV file first.', 'error');
                return;
            }
            const formData = new FormData();
            formData.append('file', fileInput.files[0]);
            const $btn = $('#import-btn');
            const original = $btn.html();
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
            $.ajax({
                url: "{{ route('vinted.analytics.import') }}",
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(res) {
                    if (res.success) {
                        showToast(res.message || 'Import complete', 'success');
                        $('#import-file').val('');
                        table.setData();
                    } else {
                        showToast(res.message || 'Import failed', 'error');
                    }
                },
                error: function(xhr) {
                    showToast((xhr.responseJSON && xhr.responseJSON.message) || 'Import failed', 'error');
                },
                complete: function() { $btn.prop('disabled', false).html(original); }
            });
        });
    });

    function applyDiscount() {
        const discountType = $('#discount-type-select').val();
        const discountValue = parseFloat($('#discount-percentage-input').val());
        if (!anyModeActive()) {
            showToast('Select a Prc Mode (Decrease, Increase, Same Price, Target SNROI% or Target SGROI%) first', 'error');
            return;
        }
        const isTargetMode = targetSnroiModeActive || targetSgroiModeActive;
        if (isTargetMode) {
            if (!isFinite(discountValue)) {
                showToast('Please enter a finite target % (e.g. 25, negative allowed)', 'error');
                return;
            }
        } else if (isNaN(discountValue) || discountValue <= 0) {
            showToast(samePriceModeActive ? 'Please enter a price (e.g. 19.99)' : 'Please enter a valid value', 'error');
            return;
        }
        if (selectedSkus.size === 0) {
            showToast('Please select at least one SKU', 'error');
            return;
        }
        const updates = [];
        if (isTargetMode) {
            let skipped = 0;
            table.getRows('active').forEach(function(row) {
                const d = row.getData();
                const sku = d && d.sku != null ? String(d.sku) : '';
                if (!sku || dpIsParentRow(d) || !selectedSkus.has(sku)) return;
                const newSprice = dpPriceForTargetRoi(d, discountValue);
                if (!(newSprice > 0)) { skipped++; return; }
                const m = dpSpriceMetrics(d, newSprice);
                row.update({ sprice: newSprice, SPRICE: newSprice, sgpft: m.sgpft, SGPFT: m.sgpft, sroi: m.sroi, SROI: m.sroi });
                updates.push({ sku: sku, sprice: newSprice });
            });
            if (!updates.length) {
                showToast('No selected rows could be priced (LP <= 0 or invalid margin)' + (skipped ? ' — ' + skipped + ' skipped' : ''), 'error');
                return;
            }
            saveSpriceUpdates(updates);
            showToast((targetSgroiModeActive ? 'Target SGROI ' : 'Target SNROI ') + discountValue + '% applied to ' + updates.length + ' SKU(s)'
                + (skipped ? ' (' + skipped + ' skipped — LP <= 0)' : ''), 'success');
            $('#discount-percentage-input').val('');
            return;
        }
        table.getRows('active').forEach(function(row) {
            const d = row.getData();
            const sku = d && d.sku != null ? String(d.sku) : '';
            if (!sku || dpIsParentRow(d) || !selectedSkus.has(sku)) return;
            const currentPrice = parseFloat(d.price) || 0;
            if (!samePriceModeActive && currentPrice <= 0) return;
            let newSprice;
            if (samePriceModeActive) {
                newSprice = Math.max(0.99, discountValue);
            } else if (discountType === 'percentage') {
                newSprice = increaseModeActive
                    ? currentPrice * (1 + discountValue / 100)
                    : currentPrice * (1 - discountValue / 100);
            } else {
                newSprice = increaseModeActive
                    ? currentPrice + discountValue
                    : currentPrice - discountValue;
            }
            newSprice = Math.max(0.99, roundToRetailPrice(newSprice));
            const m = dpSpriceMetrics(d, newSprice);
            row.update({ sprice: newSprice, SPRICE: newSprice, sgpft: m.sgpft, SGPFT: m.sgpft, sroi: m.sroi, SROI: m.sroi });
            updates.push({ sku: sku, sprice: newSprice });
        });
        if (!updates.length) {
            showToast('No matching selected rows in the current view.', 'error');
            return;
        }
        saveSpriceUpdates(updates);
        const action = samePriceModeActive ? 'Same Price' : (increaseModeActive ? 'Increase' : 'Decrease');
        showToast(action + ' applied to ' + updates.length + ' SKU(s)', 'success');
        $('#discount-percentage-input').val('');
    }

    function clearSpriceForSelected() {
        if (selectedSkus.size === 0) {
            showToast('Select SKUs first', 'error');
            return;
        }
        if (!confirm('Clear SPRICE for ' + selectedSkus.size + ' SKU(s)?')) return;
        const updates = [];
        table.getRows('active').forEach(function(row) {
            const d = row.getData();
            const sku = d && d.sku != null ? String(d.sku) : '';
            if (!sku || !selectedSkus.has(sku)) return;
            row.update({ sprice: null, SPRICE: null, sgpft: 0, SGPFT: 0, sroi: 0, SROI: 0 });
            updates.push({ sku: sku, sprice: null });
        });
        if (!updates.length) return;
        saveSpriceUpdates(updates);
        showToast('Cleared SPRICE for ' + updates.length + ' SKU(s)', 'success');
    }

    function saveSpriceUpdates(updates, opts) {
        opts = opts || {};
        if (typeof chPromoBatchClearThenSave === 'function' && opts.clearFirst !== false) {
            chPromoBatchClearThenSave(updates, function(next) {
                saveSpriceUpdates(next, Object.assign({}, opts, { clearFirst: false }));
            }, {
                paint: true,
                wipeFn: function(zeros) {
                    return $.ajax({
                        url: "{{ route('vinted.analytics.save.sprice') }}",
                        method: 'POST',
                        data: { _token: '{{ csrf_token() }}', updates: zeros }
                    });
                }
            });
            return;
        }
        $.ajax({
            url: "{{ route('vinted.analytics.save.sprice') }}",
            method: 'POST',
            data: { _token: '{{ csrf_token() }}', updates: updates },
            success: function(res) {
                if (!res || res.success !== true) {
                    showToast((res && res.message) || 'Failed to save SPRICE', 'error');
                }
            },
            error: function(xhr) {
                showToast((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save SPRICE', 'error');
            }
        });
    }

    // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only, never a push.
    // No CVR trend (L30 vs prior period) on this page (PV L30 is a sales-pace arrow, not a CVR trend), so the trend option is left out.
    const chRuleAdapter = {
        table: () => table,
        sku: d => d && d.sku,
        isParent: d => dpIsParentRow(d),
        inv: d => dpInv(d),
        price: d => parseFloat(d && d.price) || 0,          // same base as the Prc Mode Apply
        l30: d => parseFloat(d && d.ov_l30) || 0,           // OV L30, same as the Dil column
        cvr: d => parseFloat(d && d.cvr) || 0,              // same field as the CVR% filter
        npft: d => parseFloat(d && d.gpft) || 0,            // NPFT = GPFT (no ads), same as the NPFT column / filter
        nroi: d => parseFloat(d && d.groi) || 0,            // NROI = GROI (no ads), same as the NROI column / filter
        sold: d => dpSoldQty(d),                            // V L30 column (al30)
        save: (sku, price, row) => new Promise(function(resolve, reject) {
            // Same LMP cap as the Prc Mode Apply (saveSpriceUpdates), S PRC save only, no wipe, no push.
            const rd = row ? row.getData() : null;
            const val = (rd && typeof chPromoFinalSpriceToSave === 'function') ? chPromoFinalSpriceToSave(rd, price) : price;
            if (!(Number(val) > 0)) { reject(new Error('A positive S PRC is required')); return; }
            $.ajax({
                url: "{{ route('vinted.analytics.save.sprice') }}",
                method: 'POST',
                dataType: 'json',
                data: { _token: '{{ csrf_token() }}', updates: [{ sku: sku, sprice: val }] },
                success: function(res) {
                    if (res && res.success === true) resolve(Object.assign({}, res, { _chRulePrice: val }));
                    else reject(new Error((res && res.message) || 'Failed to save SPRICE'));
                },
                error: function(xhr) { reject({ error: true, xhr: xhr }); }
            });
        }),
        applySaved: (row, sku, price, response) => {
            const p = (response && response._chRulePrice) || price;
            const d = row.getData() || {};
            const m = dpSpriceMetrics(d, p);
            const patch = (typeof chPromoSpricePatch === 'function') ? chPromoSpricePatch(p) : { sprice: p, SPRICE: p, has_custom_sprice: true };
            Object.assign(patch, { sgpft: m.sgpft, SGPFT: m.sgpft, sroi: m.sroi, SROI: m.sroi });
            row.update(patch);
            if (typeof chPromoPatchDatasetSprice === 'function') chPromoPatchDatasetSprice(sku, patch);
            try { row.reformat(); } catch (e) { /* ignore */ }
        },
        toast: (type, message) => showToast(message, type === 'warning' ? 'info' : type)   // page toast: showToast(message, type)
    };
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'vinted', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'vinted', 'amzRuleMode' => 'inc'])

    let vnOpModalRow = null;
    let vnOpModalCalc = { lp: 0, margin: DP_MARGIN, ads: 0, ship: 0 };
    let vnOpDirty = false;
    let vnOpSaveTimer = null;

    function vnPaintOpMetric(sel, value, field) {
        const el = document.querySelector(sel);
        if (!el) return;
        el.style.backgroundColor = '';
        el.style.color = '';
        el.style.padding = '0';
        if (value == null || !isFinite(value)) {
            el.innerHTML = '<span style="color:#6c757d;font-weight:700;">-</span>';
            return;
        }
        const label = Math.round(value) + '%';
        let bg = '';
        let fg = '#212529';
        if (window.MetricPctColors) {
            const kind = MetricPctColors.kindFromField(field);
            const band = MetricPctColors.bandFor(kind, value);
            bg = MetricPctColors.colorFor(kind, value) || '';
            if (bg) fg = (band === 'yellow') ? '#000' : '#fff';
        } else {
            const isPft = field === 'SGPFT' || field === 'SPFT';
            bg = isPft
                ? (value < 0 ? '#dc3545' : (value < 10 ? '#ffc107' : '#28a745'))
                : (value < 0 ? '#dc3545' : (value < 40 ? '#ffc107' : '#28a745'));
            fg = (bg === '#ffc107') ? '#000' : '#fff';
        }
        el.innerHTML = '<span style="display:block;padding:6px 8px;font-weight:700;background:'
            + bg + ';color:' + fg + ';">' + label + '</span>';
    }

    function vnOpSpriceMetrics(opSprice, lp, margin, adsPct, ship) {
        opSprice = parseFloat(opSprice) || 0;
        lp = parseFloat(lp) || 0;
        margin = parseFloat(margin) || 0;
        adsPct = parseFloat(adsPct) || 0;
        ship = parseFloat(ship) || 0;
        if (opSprice <= 0) {
            return { sgpft: null, sgroi: null, spft: null, snroi: null };
        }
        const sgpft = ((opSprice * margin - ship - lp) / opSprice) * 100;
        const sgroi = lp > 0 ? ((opSprice * margin - lp - ship) / lp) * 100 : 0;
        const spft = sgpft - adsPct;
        const snroi = lp > 0
            ? ((opSprice * margin - lp - ship - opSprice * (adsPct / 100)) / lp) * 100
            : 0;
        return { sgpft: sgpft, sgroi: sgroi, spft: spft, snroi: snroi };
    }

    function vnRefreshOpModalMetrics() {
        const modal = document.getElementById('vnOpSpriceModal');
        if (!modal) return;
        const c = vnOpModalCalc || {};
        const metrics = vnOpSpriceMetrics(
            parseFloat((document.getElementById('vnOpSpriceInput') || {}).value) || 0,
            c.lp != null ? c.lp : modal.getAttribute('data-lp'),
            c.margin != null ? c.margin : modal.getAttribute('data-margin'),
            c.ads != null ? c.ads : modal.getAttribute('data-ads'),
            c.ship != null ? c.ship : modal.getAttribute('data-ship')
        );
        vnPaintOpMetric('#vnOpSgpft', metrics.sgpft, 'SGPFT');
        vnPaintOpMetric('#vnOpSgroi', metrics.sgroi, 'SGROI');
        vnPaintOpMetric('#vnOpSpft', metrics.spft, 'SPFT');
        vnPaintOpMetric('#vnOpSnroi', metrics.snroi, 'SNROI');
    }

    function vnApplyOpToSku(sku, op) {
        const key = String(sku || '').trim().toUpperCase();
        (allTableData || []).forEach(function(d) {
            if (!d || String(d.sku || '').trim().toUpperCase() !== key) return;
            d.op_sprice = op;
            d.OP_SPRICE = op;
        });
        if (vnOpModalRow) {
            try { vnOpModalRow.update({ op_sprice: op, OP_SPRICE: op }); } catch (e) {}
        }
    }

    function vnSaveOpSprice(immediate) {
        const modal = document.getElementById('vnOpSpriceModal');
        const input = document.getElementById('vnOpSpriceInput');
        if (!modal || !input || !vnOpDirty) return;
        const sku = String(modal.getAttribute('data-sku') || '').trim();
        if (!sku) return;
        const raw = String(input.value || '').trim();
        const num = parseFloat(raw);
        const op = (raw === '' || !isFinite(num) || num <= 0) ? null : Math.round(num * 100) / 100;
        const send = function() {
            vnOpDirty = false;
            fetch("{{ route('vinted.analytics.save.op') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ sku: sku, op_sprice: op })
            }).then(function(res) {
                if (!res.ok) throw new Error('save failed');
                vnApplyOpToSku(sku, op);
            }).catch(function() {
                vnOpDirty = true;
                if (typeof showToast === 'function') showToast('Failed to save Offer Sprice', 'error');
            });
        };
        if (vnOpSaveTimer) clearTimeout(vnOpSaveTimer);
        if (immediate) send();
        else vnOpSaveTimer = setTimeout(send, 400);
    }

    function openVnOpSpriceModal(row) {
        if (!row) return;
        vnOpModalRow = row;
        const d = row.getData() || {};
        if (dpIsParentRow(d)) return;
        const sku = d.sku || '';
        const lp = parseFloat(d.lp != null ? d.lp : d.LP_productmaster) || 0;
        const margin = (typeof chPromoTakehomeMargin === 'function')
            ? chPromoTakehomeMargin(d)
            : (parseFloat(d._margin) || DP_MARGIN);
        const ads = parseFloat(d.ads_pct)
            || (typeof chPromoAdsFrac === 'function' ? ((chPromoAdsFrac() || 0) * 100) : 0)
            || 0;
        const ship = dpShip(d);
        vnOpModalCalc = { lp: lp, margin: margin, ads: ads, ship: ship };
        const stored = parseFloat(d.op_sprice != null ? d.op_sprice : d.OP_SPRICE);
        const sVal = (isFinite(stored) && stored > 0) ? stored : dpRowSprice(d);
        const modalEl = document.getElementById('vnOpSpriceModal');
        const skuEl = document.getElementById('vnOpModalSku');
        const input = document.getElementById('vnOpSpriceInput');
        if (!modalEl || !input) return;
        if (skuEl) skuEl.textContent = sku || '—';
        const imgWrap = document.getElementById('vnOpModalImgWrap');
        const imgEl = document.getElementById('vnOpModalImg');
        const imgSrc = String(d.image_path || d.image || '').trim();
        if (imgWrap && imgEl) {
            if (imgSrc) {
                imgEl.src = imgSrc;
                imgWrap.style.display = '';
            } else {
                imgEl.removeAttribute('src');
                imgWrap.style.display = 'none';
            }
        }
        modalEl.setAttribute('data-sku', sku);
        modalEl.setAttribute('data-lp', String(lp));
        modalEl.setAttribute('data-margin', String(margin));
        modalEl.setAttribute('data-ads', String(ads));
        modalEl.setAttribute('data-ship', String(ship));
        vnOpDirty = false;
        input.value = (isFinite(sVal) && sVal > 0) ? Number(sVal).toFixed(2) : '';
        vnRefreshOpModalMetrics();
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    (function initVnOpSpriceModal() {
        const modal = document.getElementById('vnOpSpriceModal');
        const input = document.getElementById('vnOpSpriceInput');
        const sopBtn = document.getElementById('vnSopBtn');
        const sopEditBtn = document.getElementById('vnSopEditBtn');
        const sopSheetInput = document.getElementById('vnSopSheetInput');
        if (!modal || !input) return;

        function vnSopSheetUrl() {
            return String((sopSheetInput && sopSheetInput.value) || '').trim();
        }
        function vnOpenSopSheetEditor() {
            if (!sopSheetInput) return;
            sopSheetInput.classList.add('is-open');
            sopSheetInput.focus();
            sopSheetInput.select();
        }
        function vnSaveSopSheetUrl() {
            if (!sopSheetInput) return;
            const url = vnSopSheetUrl();
            const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            fetch("{{ route('vinted.analytics.sop-sheet') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token
                },
                body: JSON.stringify({ url: url })
            }).then(function(res) {
                if (!res.ok) throw new Error('save failed');
                sopSheetInput.classList.remove('is-open');
                if (typeof showToast === 'function') {
                    showToast(url ? 'SOP sheet link saved' : 'SOP sheet link cleared', 'success');
                }
            }).catch(function() {
                if (typeof showToast === 'function') showToast('Failed to save SOP sheet link', 'error');
            });
        }

        input.addEventListener('input', function() {
            vnOpDirty = true;
            vnRefreshOpModalMetrics();
            vnSaveOpSprice(false);
        });
        input.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                vnOpDirty = true;
                vnRefreshOpModalMetrics();
                vnSaveOpSprice(true);
            }
        });
        if (sopBtn) {
            sopBtn.addEventListener('click', function(e) { e.preventDefault(); });
            sopBtn.addEventListener('dblclick', function(e) {
                e.preventDefault();
                const url = vnSopSheetUrl();
                if (!url) {
                    vnOpenSopSheetEditor();
                    return;
                }
                window.open(url, '_blank', 'noopener,noreferrer');
            });
        }
        if (sopEditBtn) {
            sopEditBtn.addEventListener('click', function(e) {
                e.preventDefault();
                if (sopSheetInput && sopSheetInput.classList.contains('is-open')) {
                    vnSaveSopSheetUrl();
                } else {
                    vnOpenSopSheetEditor();
                }
            });
        }
        if (sopSheetInput) {
            sopSheetInput.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    vnSaveSopSheetUrl();
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    sopSheetInput.classList.remove('is-open');
                }
            });
            sopSheetInput.addEventListener('blur', function() {
                if (sopSheetInput.classList.contains('is-open')) {
                    vnSaveSopSheetUrl();
                }
            });
        }

        modal.addEventListener('shown.bs.modal', function() {
            const dialog = modal.querySelector('.modal-dialog');
            if (dialog) {
                dialog.style.position = 'fixed';
                dialog.style.left = '50%';
                dialog.style.top = '1.5rem';
                dialog.style.transform = 'translateX(-50%)';
                dialog.style.margin = '0';
            }
            vnRefreshOpModalMetrics();
            input.focus();
            input.select();
        });
        modal.addEventListener('hide.bs.modal', function() {
            vnSaveOpSprice(true);
        });

        let startX = 0, startY = 0, startLeft = 0, startTop = 0;
        const header = modal.querySelector('.vn-op-drag-header');
        const dialog = modal.querySelector('.modal-dialog');
        if (!header || !dialog) return;
        function onMove(e) {
            dialog.style.left = (startLeft + (e.clientX - startX)) + 'px';
            dialog.style.top = (startTop + (e.clientY - startY)) + 'px';
            dialog.style.transform = 'none';
        }
        function onUp() {
            document.removeEventListener('mousemove', onMove);
            document.removeEventListener('mouseup', onUp);
        }
        function vnOpImgPreview() {
            let el = document.getElementById('vnOpImgHoverPreview');
            if (el) return el;
            el = document.createElement('img');
            el.id = 'vnOpImgHoverPreview';
            el.alt = '';
            document.body.appendChild(el);
            return el;
        }
        function vnOpPlacePreview(e) {
            const preview = vnOpImgPreview();
            const pad = 16;
            const w = preview.offsetWidth || 320;
            const h = preview.offsetHeight || 320;
            let left = e.clientX + pad;
            let top = e.clientY + pad;
            if (left + w > window.innerWidth - 8) left = Math.max(8, e.clientX - w - pad);
            if (top + h > window.innerHeight - 8) top = Math.max(8, window.innerHeight - h - 8);
            preview.style.left = left + 'px';
            preview.style.top = top + 'px';
        }
        const imgWrap = document.getElementById('vnOpModalImgWrap');
        if (imgWrap) {
            imgWrap.addEventListener('mouseenter', function(e) {
                const img = document.getElementById('vnOpModalImg');
                const src = img && (img.currentSrc || img.src);
                if (!src) return;
                const preview = vnOpImgPreview();
                preview.src = src;
                preview.style.display = 'block';
                vnOpPlacePreview(e);
            });
            imgWrap.addEventListener('mousemove', vnOpPlacePreview);
            imgWrap.addEventListener('mouseleave', function() {
                const preview = document.getElementById('vnOpImgHoverPreview');
                if (preview) preview.style.display = 'none';
            });
        }
        modal.addEventListener('hidden.bs.modal', function() {
            const preview = document.getElementById('vnOpImgHoverPreview');
            if (preview) preview.style.display = 'none';
        });
        header.addEventListener('mousedown', function(e) {
            if (e.target.closest('.btn-close, .vn-op-header-img-wrap')) return;
            const r = dialog.getBoundingClientRect();
            startLeft = r.left;
            startTop = r.top;
            startX = e.clientX;
            startY = e.clientY;
            document.addEventListener('mousemove', onMove);
            document.addEventListener('mouseup', onUp);
            e.preventDefault();
        });
    })();
</script>
@endsection
