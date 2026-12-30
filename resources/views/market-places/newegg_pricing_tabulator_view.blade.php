@extends('layouts.vertical', ['title' => 'Newegg Pricing', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        /* Global CSS hides Tabulator sort arrows. Whole header must stay clickable. */
        #newegg-pricing-table .tabulator-header .tabulator-col.tabulator-sortable,
        #newegg-pricing-table .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-content,
        #newegg-pricing-table .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            cursor: pointer;
            pointer-events: auto;
        }
        #newegg-pricing-table .tabulator-header .tabulator-col.tabulator-sortable[aria-sort="asc"] .tabulator-col-title,
        #newegg-pricing-table .tabulator-header .tabulator-col.tabulator-sortable[aria-sort="desc"] .tabulator-col-title {
            text-decoration: underline;
        }
        .editable-cell {
            cursor: pointer;
        }
        .ne-thumb {
            width: 40px;
            height: 40px;
            object-fit: cover;
            border-radius: 4px;
            border: 1px solid #ddd;
            cursor: zoom-in;
        }
        #ne-img-preview {
            position: fixed;
            display: none;
            z-index: 99999;
            pointer-events: none;
            border: 2px solid #0d6efd;
            border-radius: 6px;
            box-shadow: 0 6px 24px rgba(0, 0, 0, 0.35);
            background: #fff;
            padding: 3px;
        }
        #ne-img-preview img {
            display: block;
            max-width: 320px;
            max-height: 320px;
            object-fit: contain;
        }

        /* Sku Link LMP (same as TikTok / Shein) */
        .linked-sku-badge-wrap { display: inline-flex; align-items: center; gap: 2px; }
        .linked-sku-badge-wrap .sku-link-lmp-remove { font-size: 0.55rem; opacity: 0.65; padding: 0; margin-left: 2px; }
        .linked-sku-badge-wrap .sku-link-lmp-remove:hover { opacity: 1; }
        .sku-link-lmp-selected-chip {
            display: inline-flex; align-items: center; gap: 4px;
            padding: 2px 8px; border-radius: 999px; background: #f1f5f9;
            border: 1px solid #e2e8f0; font-size: 12px; margin: 2px;
        }
        .sku-link-lmp-selected-chip button {
            border: 0; background: transparent; padding: 0; line-height: 1; font-size: 14px; color: #64748b;
        }

        /* Summary badges — equal-width slab (same as /tiktok-pricing / ebay2) */
        #summary-stats {
            order: -1;
            padding: 0.5rem 0.7rem !important;
            margin-top: 0 !important;
            margin-bottom: 0.5rem !important;
        }
        .ne-toolbar-row {
            position: relative;
            z-index: 5;
        }
        /* Keep Tabulator's own scroller — page/window scroll must not resize the grid. */
        #newegg-table-wrapper {
            overflow: hidden;
        }
        #newegg-pricing-table {
            overflow: hidden;
        }
        /* Always reserve the vertical scrollbar so the first scroll does not
           change width and force Tabulator to rebuild the grid. */
        #newegg-pricing-table .tabulator-tableholder {
            overflow-y: scroll !important;
        }
        .newegg-sprice-amz-lbl {
            color: #0d6efd;
            font-weight: 800;
            font-size: 10px;
            line-height: 1;
            margin-left: 3px;
            cursor: help;
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'newegg'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'newegg'])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'css', 'lmpIgnoreModal' => '#neLmpModal'])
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
        'page_title' => 'Newegg Pricing',
        'sub_title' => 'Newegg Pricing & Inventory',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-3 d-flex flex-column">
                {{-- Summary badges above filters (same slab layout as /tiktok-pricing) --}}
                <div id="summary-stats" class="mt-2 p-3 bg-light rounded">
                    <div class="ebay2-summary-badge-row" role="group" aria-label="Summary metrics">
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales & Profit">
                                <span class="badge bg-primary fs-6 p-2" id="total-sales-amt-badge"
                                    style="color: black; font-weight: bold;" title="Σ (Price × L30)">Sales: $0</span>
                                <span class="badge bg-info fs-6 p-2" id="avg-gpft-badge"
                                    style="color: black; font-weight: bold;" title="Overall PFT% = Σ profit / Σ sales">GPFT: 0%</span>
                                <span class="badge bg-secondary fs-6 p-2" id="roi-percent-badge"
                                    style="color: black; font-weight: bold;" title="Overall ROI% = Σ profit / Σ COGS">ROI%: 0%</span>
                                <span class="badge fs-6 p-2" id="avg-npft-badge"
                                    style="background-color: #fd7e14; color: white; font-weight: bold;" title="NPFT% = GPFT% − Ads%. Newegg has no ad spend, so NPFT% = GPFT%.">NPFT: 0%</span>
                                <span class="badge fs-6 p-2" id="nroi-percent-badge"
                                    style="background-color: #e83e8c; color: white; font-weight: bold;" title="NROI% = (profit − ad spend) / Σ COGS. Newegg has no ad spend, so NROI% = ROI%.">NROI: 0%</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing">
                                <span class="badge bg-success fs-6 p-2" id="total-l30-badge"
                                    style="color: black; font-weight: bold;">L30: 0</span>
                                <span class="badge bg-info fs-6 p-2" id="total-views-badge"
                                    style="color: black; font-weight: bold;" title="Σ uploaded Page Views (fallback Sessions)">Views: 0</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'newegg'])
                                <span class="badge bg-danger fs-6 p-2" id="avg-cvr-badge"
                                    style="color: black; font-weight: bold;" title="CVR = Σ L30 ÷ Σ Views × 100">CVR: 0%</span>
                            </x-analytics-card>
                            <x-analytics-card title="Sold">
                                <span class="badge bg-danger fs-6 p-2" id="zero-sold-count-badge"
                                    style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter 0 sold">0 Sold: 0</span>
                                <span class="badge fs-6 p-2" id="more-sold-count-badge"
                                    style="background-color: #b6e0fe; color: #0f172a; font-weight: 700; cursor: pointer;" title="Click to filter sold items">&gt; 0 Sold: 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Price Alerts">
                                <span class="badge fs-6 p-2" id="newegg-blue-triangle-badge"
                                    style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Blue triangle: S PRC ≠ Price. Click to show only those rows. Click again to clear.">
                                    <i class="fas fa-exclamation-triangle"></i> 0</span>
                                <span class="badge fs-6 p-2" id="newegg-amz-triangle-badge"
                                    style="background-color:#6f42c1;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Amz: S PRC was below A Price and was raised to Amz. Click to filter. Click again to clear.">
                                    Amz 0</span>
                                <x-analytics-push-price />
                            </x-analytics-card>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center flex-wrap gap-2 ne-toolbar-row mb-1">
                    <input type="text" id="sku-search" class="form-control form-control-sm flex-shrink-0"
                        placeholder="Search SKU..." style="width: 150px;">

                    <select id="inventory-filter" class="form-select form-select-sm flex-shrink-0" style="width: 110px;">
                        <option value="all" selected>All INV</option>
                        <option value="zero">0 INV</option>
                        <option value="more">More than 0</option>
                    </select>

                    <select id="sold-filter" class="form-select form-select-sm flex-shrink-0" style="width: 110px;" title="Filter by sold (L30) quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>

                    <select id="n-stock-filter" class="form-select form-select-sm flex-shrink-0" style="width: 110px;"
                        title="Newegg listing stock (N INV)">
                        <option value="all">N Stock</option>
                        <option value="zero">0 N Stock</option>
                        <option value="more">More than 0</option>
                    </select>

                    <select id="l30-filter" class="form-select form-select-sm flex-shrink-0" style="width: 90px;"
                        title="Excludes 0 inventory items">
                        <option value="all">N L30</option>
                        <option value="0">0</option>
                        <option value="0-10">0-10</option>
                        <option value="10+">10+</option>
                    </select>

                    <select id="nr-filter" class="form-select form-select-sm flex-shrink-0" style="width: 110px;">
                        <option value="all">Status</option>
                        <option value="REQ">REQ Only</option>
                        <option value="NR">NR Only</option>
                    </select>

                    <select id="status-filter" class="form-select form-select-sm flex-shrink-0" style="width: 110px;"
                        title="Newegg listing status">
                        <option value="all">All Listings</option>
                        <option value="Active">Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>

                    {{-- GPFT/PFT slabs — same cutoffs as /ebay pricing --}}
                    <select id="pft-filter" class="form-select form-select-sm flex-shrink-0" style="width: 110px;">
                        <option value="all">GPFT%</option>
                        <option value="negative">Negative</option>
                        <option value="0-10">0-10%</option>
                        <option value="10-20">10-20%</option>
                        <option value="20-30">20-30%</option>
                        <option value="30-40">30-40%</option>
                        <option value="40plus">Above 40%</option>
                    </select>

                    {{-- ROI slabs — same cutoffs as /ebay pricing --}}
                    <select id="roi-filter" class="form-select form-select-sm flex-shrink-0" style="width: 100px;">
                        <option value="all">ROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-75">40–75%</option>
                        <option value="75-125">75–125%</option>
                        <option value="gt125">125%+</option>
                    </select>

                    {{-- NROI% / NPFT% bands (Newegg has no Ads%, so NROI = GROI and NPFT = GPFT) --}}
                    <select id="nroi-filter" class="form-select form-select-sm flex-shrink-0" style="width: 100px;"
                        title="Filter by NROI% band (same bands as the NROI% colours)">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>

                    <select id="npft-filter" class="form-select form-select-sm flex-shrink-0" style="width: 100px;"
                        title="Filter by NPFT% band (same bands as the NPFT% colours)">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>

                    {{-- DIL Filter (plain select — matches /ebay pricing) --}}
                    <select id="dil-filter" class="form-select form-select-sm flex-shrink-0" style="width: 120px;">
                        <option value="all">DIL%</option>
                        <option value="red">Red &lt;25%</option>
                        <option value="green">Green 25-50%</option>
                        <option value="pink">Pink 50%+</option>
                    </select>

                    <select id="cvr-filter" class="form-select form-select-sm flex-shrink-0" style="width: 110px;"
                        title="CVR = L30 ÷ Views × 100">
                        <option value="all">CVR</option>
                        <option value="red">Red &lt;4%</option>
                        <option value="yellow">Yellow 4-7%</option>
                        <option value="green">Green 7-13%</option>
                        <option value="pink">Pink 13%+</option>
                    </select>
                    <select id="cvr-trend-filter" class="form-select form-select-sm flex-shrink-0" style="width: 110px;"
                        title="CVR 30 vs prior 30 days (L60 sold ÷ current views). Unlisted SKUs show Create.">
                        <option value="all">CVR trend</option>
                        <option value="down">Down</option>
                        <option value="up">Up</option>
                        <option value="same">Same</option>
                    </select>
                    <select id="pl30-trend-filter" class="form-select form-select-sm flex-shrink-0" style="width: 110px;"
                        title="PN L30 arrow: Up = PN L30 &gt; N L30, Down = PN L30 &lt; N L30, Equal = same">
                        <option value="all" selected>PN L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>

                    <div class="dropdown d-inline-block flex-shrink-0">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                            aria-expanded="false" title="Columns">
                            <i class="fa fa-eye"></i>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu"
                            style="max-height: 400px; overflow-y: auto;">
                        </ul>
                    </div>
                    <button id="show-all-columns-btn" class="btn btn-sm btn-outline-secondary flex-shrink-0" title="Show All Columns">
                        <i class="fa fa-eye"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-success flex-shrink-0" id="export-btn" title="Export">
                        <i class="fa fa-file-excel"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-primary flex-shrink-0" data-bs-toggle="modal"
                        data-bs-target="#uploadViewsModal" title="Upload Newegg Views sheet (replaces previous upload)">
                        <i class="fa fa-upload"></i> Views
                    </button>
                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'newegg'])
                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'newegg'])
                    <span class="d-inline-flex align-items-center gap-1 flex-shrink-0">
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'newegg', 'amzRuleMode' => 'dec'])
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'newegg', 'amzRuleMode' => 'inc'])
                    </span>

                    <button type="button" id="sugg-amz-prc-btn" class="btn btn-sm btn-info flex-shrink-0"
                        title="Suggest Amazon Price: copy A Prc to S PRC for checked SKUs. Skips clearance and missing prices.">
                        <i class="fas fa-copy"></i> Sugg Amz Prc
                    </button>
                    <div class="btn-group flex-shrink-0" id="sprice-mode-dropdown">
                        <button type="button" id="sprice-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode"><i class="fas fa-percent"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end" id="newegg-price-pct-dropdown">
                            <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="increase" title="Increase from Newegg Price without matching Amazon. Clear or replace S PRC to resume rule pricing."><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                            <li><a class="dropdown-item" href="#" id="menu-clear-sprice-btn" title="Clear S PRC of the selected SKUs"><i class="fas fa-eraser text-danger"></i> Clear SPRICE</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                        </ul>
                    </div>
                    <button id="push-all-sprice-btn" class="btn btn-sm btn-dark flex-shrink-0"
                        title="Queue visible blue-triangle S PRC, including rows raised to Amz. Same background push as Temu 1 analytics.">
                        <i class="fas fa-cloud-upload-alt"></i> Push All
                    </button>

                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <!-- Discount / Same Price input (shown when at least one SKU is selected) -->
                <div id="discount-input-container" class="p-2 bg-light border-bottom" style="display: none;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span id="selected-skus-count" class="fw-bold"></span>
                        <span id="discount-input-label" class="text-muted small d-none">Same Price ($):</span>
                        <span id="discount-type-select-wrap">
                            <select id="discount-type-select" class="form-select form-select-sm" style="width: 120px;">
                                <option value="percentage">Percentage</option>
                                <option value="value">Value ($)</option>
                            </select>
                        </span>
                        <input type="number" id="discount-percentage-input"
                            class="form-control form-control-sm" placeholder="Enter %" step="0.01"
                            style="width: 140px;">
                        <button id="apply-discount-btn" class="btn btn-primary btn-sm">Apply</button>
                        <button id="clear-sprice-btn" class="btn btn-danger btn-sm">
                            <i class="fas fa-eraser"></i> Clear SPRICE
                        </button>
                        <button id="push-newegg-btn" class="btn btn-dark btn-sm"
                            title="Push each selected SKU's SPRICE (or Price if no SPRICE) live to Newegg">
                            <i class="fas fa-cloud-upload-alt"></i> Push to Newegg
                        </button>
                    </div>
                </div>
                <div id="newegg-table-wrapper" style="height: calc(100vh - 280px); min-height: 480px; max-height: calc(100vh - 280px); display: flex; flex-direction: column; overflow: hidden;">
                    <div id="newegg-pricing-table" style="flex: 1; min-height: 0; width: 100%; overflow: hidden;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Floating image preview -->
    <div id="ne-img-preview"><img src="" alt="preview"></div>

    <!-- Buyer / Seller link modal -->
    <div class="modal fade" id="bsLinkModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Buyer / Seller Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="bs-sku">
                    <div class="mb-2"><small class="text-muted">SKU: <span id="bs-sku-label" class="fw-bold"></span></small></div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link</label>
                        <input type="url" class="form-control" id="bs-buyer-link" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link</label>
                        <input type="url" class="form-control" id="bs-seller-link" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="bs-save-btn">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Manual LMP modal (mirrors TikTok competitors modal) --}}
    <div class="modal fade" id="neLmpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background:#F06C00;color:#fff;">
                    <h5 class="modal-title">
                        <i class="fa fa-shopping-cart"></i> Newegg Competitors for SKU: <span id="neLmpSku"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="card mb-3 border-success" id="neCompFormCard">
                        <div class="card-header bg-success text-white" id="neCompFormHeader">
                            <strong><i class="fa fa-plus-circle" id="neCompFormHeaderIcon"></i> <span id="neCompFormHeaderText">Add New Competitor</span></strong>
                        </div>
                        <div class="card-body">
                            <form id="neAddCompetitorForm" class="row g-3" action="javascript:void(0)" method="post" onsubmit="return false;">
                                <input type="hidden" id="neEditCompId" value="">
                                <div class="col-md-2">
                                    <label class="form-label"><strong>SKU</strong></label>
                                    <input type="text" class="form-control" id="neAddCompSku" readonly>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label"><strong>Item #</strong> <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="neAddCompProductId" placeholder="N82E168..." required>
                                </div>
                                <div class="col-md-1">
                                    <label class="form-label"><strong>Price</strong> <span class="text-danger">*</span></label>
                                    <input type="number" class="form-control" id="neAddCompPrice" placeholder="29.99" step="0.01" min="0.01" required>
                                </div>
                                <div class="col-md-1">
                                    <label class="form-label"><strong>Ship</strong></label>
                                    <input type="number" class="form-control" id="neAddCompShip" placeholder="0.00" step="0.01" min="0">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label"><strong>Product Title</strong></label>
                                    <input type="text" class="form-control" id="neAddCompTitle" placeholder="Optional">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label"><strong>Product Link</strong></label>
                                    <input type="url" class="form-control" id="neAddCompLink" placeholder="https://www.newegg.com/...">
                                </div>
                                <div class="col-md-1 d-flex align-items-end flex-wrap gap-1">
                                    <button type="button" class="btn btn-success" id="neCompSubmitBtn" style="background:#F06C00;border-color:#F06C00;">
                                        <i class="fa fa-plus"></i> <span id="neCompSubmitBtnText">Add</span>
                                    </button>
                                    <button type="button" class="btn btn-secondary" id="neCompClearBtn">
                                        <i class="fa fa-undo"></i> Clear
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <div id="neLmpDataList">
                        <div class="text-center py-5 text-muted">Open a SKU to load competitors.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Sku Link LMP Modal (shared sku.link.lmp.* routes) --}}
    <div class="modal fade" id="skuLinkLmpModal" tabindex="-1" aria-labelledby="skuLinkLmpModalLabel" aria-hidden="true">
        <div class="modal-dialog">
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
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'newegg'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'newegg'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'newegg', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'newegg', 'amzRuleMode' => 'inc'])

    <div class="modal fade" id="uploadViewsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fa fa-chart-line me-2"></i>Upload Newegg Views</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="uploadViewsForm" action="{{ route('newegg.pricing.upload.views') }}" method="POST" enctype="multipart/form-data" onsubmit="return false;">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label fw-bold"><i class="fa fa-file-excel text-success me-1"></i>Seller Portal sheet</label>
                            <input type="file" class="form-control" name="views_file" accept=".xlsx,.xls,.csv,.txt" required>
                        </div>
                        <div class="alert alert-info mb-2">
                            <small>
                                Use Newegg Seller Portal <strong>Item Performance</strong> (not a product catalog).
                                Required: <strong>Seller Part #</strong> (or Item #) plus <strong>Sessions</strong> or <strong>Page Views</strong>.
                                <a href="{{ route('newegg.pricing.views.sample') }}" class="alert-link">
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
                    <button type="button" class="btn btn-primary" id="upload-views-submit-btn">
                        <i class="fa fa-upload me-1"></i>Upload
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
    <script>
        // The SGROI/SNROI column here is (S PRC x take-home - Ship - LP) / LP with no Ads%, so the SNROI Cap judges the same number.
        window.CH_PROMO_ADS_FN = function() { return 0; };
        // A SKU under clearance (Inv days clearance = YES) is priced only from the Clearance Target NROI% (Sprc Dil modal, last row),
        // in Std and Dil mode alike. No other rule applies. The S PRC cell shows the price with a red C.
        // channel-std-prc-vs-dil and ebay-sprc-dil read CH_CLEARANCE_NO_RULES to skip their own rules for these rows.
        window.CH_CLEARANCE_NO_RULES = true;
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'newegg'])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'script'])
        let table = null;
        let allTableData = [];
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'newegg'])
        @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'newegg', 'temuRuleLiveLabel' => 'Price'])
        let decreaseModeActive  = false;
        let increaseModeActive  = false;
        let samePriceModeActive = false;
        let targetSnroiModeActive = false; // S PRC solved so SNROI% = the entered %
        let targetSgroiModeActive = false; // S PRC solved so SGROI% = the entered %
        let selectedSkus        = new Set();
        window.AnalyticsPricePush?.useGrid(selectedSkus, d => neShownSprice(d));

        // Filters — same slabs as /tiktok-pricing
        let inventoryFilter = 'all';
        let nStockFilter = 'all';   // 'all' | 'zero' | 'more'  (Newegg listing stock)
        let l30Filter    = 'all';   // 'all' | '0' | '0-10' | '10+'
        let nrFilter     = 'all';   // 'all' | 'REQ' | 'NR'
        let statusFilter = 'all';   // 'all' | 'Active' | 'Inactive'
        let pftFilter    = 'all';   // 'all' | 'negative' | '0-10'…'30-40' | '40plus'
        let roiFilter    = 'all';   // 'all' | 'lt40' | '40-75' | '75-125' | 'gt125'
        let nroiFilter   = 'all';   // 'all' | 'lt-40' | '40-70' | '70-125' | 'gte-125'
        let npftFilter   = 'all';   // 'all' | 'lte-10' | '10-20' | '20-33' | 'gte-33'
        let dilFilter    = 'all';   // 'all' | 'red' | 'green' | 'pink'
        let cvrFilter    = 'all';   // 'all' | 'red' | 'yellow' | 'green' | 'pink'
        let cvrTrendFilter = 'all'; // 'all' | 'down' | 'up' | 'same'
        let pl30TrendFilter = 'all'; // 'all' | 'up' | 'down' | 'equal'  (PN L30 vs N L30)

        // Range helper for numeric bucket filters.
        function inRange(n, lo, hi) { return n >= lo && n < hi; }

        // GPFT%/PFT% slabs — same as /ebay #gpft-filter
        function pftMatches(pct, bucket) {
            if (bucket === 'all') return true;
            const n = parseFloat(pct);
            if (isNaN(n)) return false;
            switch (bucket) {
                case 'negative': return n < 0;
                case '0-10':     return inRange(n, 0, 10);
                case '10-20':    return inRange(n, 10, 20);
                case '20-30':    return inRange(n, 20, 30);
                case '30-40':    return inRange(n, 30, 40);
                case '40plus':   return n >= 40;
                default:         return true;
            }
        }

        // ROI% slabs — same as /ebay #roi-filter (125% lands in 125%+)
        function roiMatches(pct, bucket) {
            if (bucket === 'all') return true;
            const n = parseFloat(pct);
            if (isNaN(n)) return false;
            switch (bucket) {
                case 'lt40':    return n < 40;
                case '40-75':   return inRange(n, 40, 75);
                case '75-125':  return inRange(n, 75, 125);
                case 'gt125':   return n >= 125;
                default:        return true;
            }
        }

        // NROI% bands (Newegg has no Ads%, so NROI = the GROI% the NROI% column shows). Missing/NaN counts as 0.
        function nroiBandMatches(row, bucket) {
            if (bucket === 'all') return true;
            const m = neLivePriceMetrics(row);
            const n = (m.groi !== null && isFinite(m.groi)) ? m.groi : 0;
            switch (bucket) {
                case 'lt-40':   return n < 40;
                case '40-70':   return n >= 40 && n < 70;
                case '70-125':  return n >= 70 && n < 125;
                case 'gte-125': return n >= 125;
                default:        return true;
            }
        }

        // NPFT% bands (NPFT = GPFT on Newegg, the value the NPFT% column shows). Missing/NaN counts as 0.
        function npftBandMatches(row, bucket) {
            if (bucket === 'all') return true;
            const m = neLivePriceMetrics(row);
            const n = (m.gpft !== null && isFinite(m.gpft)) ? m.gpft : 0;
            switch (bucket) {
                case 'lte-10':  return n <= 10;
                case '10-20':   return n > 10 && n < 20;
                case '20-33':   return n >= 20 && n < 33;
                case 'gte-33':  return n >= 33;
                default:        return true;
            }
        }

        /**
         * S PRC that makes SGROI% (= SNROI%, Newegg has no Ads%) equal `targetPct` — inverse of neTakehomeMetrics' groi:
         *   price = (LP × (1 + T/100) + ship) / factor     (factor = neRowFactor(row), the row's take-home)
         * Exact cents (no .99 rounding). Returns 0 when LP <= 0 or it can't be solved.
         */
        function nePriceForTargetRoi(rowData, targetPct) {
            const t = parseFloat(targetPct);
            const lp = parseFloat(rowData && rowData.lp) || 0;
            if (!isFinite(t) || !(lp > 0)) return 0;
            const ship = parseFloat(rowData.ship) || 0;
            const factor = neRowFactor(rowData);
            if (!(factor > 0)) return 0;
            const price = (lp * (1 + t / 100) + ship) / factor;
            return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
        }

        // N L30 slabs — same as /tiktok-pricing #tl30-filter (excludes 0 INV)
        function l30Matches(l30, inv, bucket) {
            if (bucket === 'all') return true;
            const invVal = parseInt(inv) || 0;
            if (invVal <= 0) return false;
            const n = parseInt(l30) || 0;
            switch (bucket) {
                case '0':    return n === 0;
                case '0-10': return n > 0 && n <= 10;
                case '10+':  return n > 10;
                default:     return true;
            }
        }

        // DIL% color buckets — same thresholds as dilFormatter() / ebay (no yellow).
        function dilMatches(pct, color) {
            if (color === 'all') return true;
            const n = parseFloat(pct) || 0;
            switch (color) {
                case 'red':   return n < 25;          // absorbs former yellow band
                case 'green': return n >= 25 && n < 50;
                case 'pink':  return n >= 50;
                default:      return true;
            }
        }

        // CVR color buckets — same bands as the CVR column (Shein / AliExpress).
        function cvrMatches(pct, color) {
            if (color === 'all') return true;
            const n = parseFloat(pct) || 0;
            switch (color) {
                case 'red':    return n <= 4;
                case 'yellow': return n > 4 && n <= 7;
                case 'green':  return n > 7 && n <= 13;
                case 'pink':   return n > 13;
                default:       return true;
            }
        }

        function neCvrValue(row) {
            const views = parseFloat(row && row.views) || 0;
            const l30 = parseFloat(row && row.l30) || 0;
            if (views > 0) return (l30 / views) * 100;
            return parseFloat(row && row.cvr) || 0;
        }
        function neCvr60Value(row) {
            const raw = row && row.cvr_60;
            if (raw !== undefined && raw !== null && raw !== '') {
                const n = parseFloat(raw);
                if (isFinite(n)) return n;
            }
            const views = parseFloat(row && row.views) || 0;
            const l60 = parseFloat(row && row.l60) || 0;
            return views > 0 ? (l60 / views) * 100 : null;
        }
        function neHasCvr60(row) {
            const n = neCvr60Value(row);
            return n !== null && isFinite(n);
        }
        // Same ±0.1 rule as Amazon / eBay. No prior window → Dil overlay bands (<7 down, >10 up).
        function neCvrTrend(row) {
            const cvr = neCvrValue(row);
            if (neHasCvr60(row)) {
                const prior = neCvr60Value(row) || 0;
                const tol = 0.1;
                if (cvr === 0 || cvr < prior - tol) return 'down';
                if (cvr > prior + tol) return 'up';
                return 'flat';
            }
            if (cvr === 0 || cvr < 7) return 'down';
            if (cvr > 10) return 'up';
            return 'flat';
        }
        function neCvrColor(cvr) {
            if (cvr <= 4) return '#a00211';
            if (cvr <= 7) return '#ffc107';
            if (cvr <= 13) return '#28a745';
            return '#e83e8c';
        }
        function neCvrTrendArrowHtml(row) {
            const cvr = neCvrValue(row);
            const trend = neCvrTrend(row);
            const hasPrior = neHasCvr60(row);
            const prior = hasPrior ? (neCvr60Value(row) || 0) : null;
            const priorLabel = hasPrior ? prior.toFixed(1) + '%' : 'level';
            let icon = 'fa-minus';
            let color = '#ffc107';
            let tip = hasPrior ? ('Same as CVR 60 ' + priorLabel) : 'Same (CVR 7–10%)';
            if (trend === 'down') {
                icon = 'fa-arrow-down';
                color = '#a00211';
                tip = cvr === 0
                    ? 'CVR 30 is 0 → Down'
                    : (hasPrior ? ('Down vs CVR 60 ' + priorLabel) : 'Down (CVR < 7%)');
            } else if (trend === 'up') {
                icon = 'fa-arrow-up';
                color = '#28a745';
                tip = hasPrior ? ('Up vs CVR 60 ' + priorLabel) : 'Up (CVR > 10%)';
            }
            return ' <span title="' + tip + '" style="vertical-align:middle;">'
                + '<i class="fas ' + icon + '" style="color:' + color + ';font-size:12px;"></i></span>';
        }

        /** Std Prc vs Amz/channel price: reduce / hold / increase → red / yellow / green. */
        function neStdPrcChangeDotMeta(stdPrc, comparePrice) {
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

        function neStdPrcChangeDotHtml(stdPrc, comparePrice) {
            const meta = neStdPrcChangeDotMeta(stdPrc, comparePrice);
            if (!meta) return '';
            return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
                'background:' + meta.color + ';flex-shrink:0;" title="' + meta.title + ' — Std Prc (shared with Amazon)"></span>';
        }

        function applyNeStandardPriceToLinkedRows(sku, std, appliedSkus) {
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
                if (!d) return;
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
            applyNeStandardPriceToLinkedRows(sku, saved, detail.applied_skus);
        });

        // Bootstrap-toast helper — same UX as reverb-pricing.
        function showToast(message, type = 'info') {
            const toastContainer = document.querySelector('.toast-container');
            if (!toastContainer) {
                console[type === 'error' ? 'error' : 'log'](message);
                return;
            }
            const toast = document.createElement('div');
            const bg = type === 'error' ? 'danger' : (type === 'success' ? 'success' : (type === 'warning' ? 'warning' : 'info'));
            toast.className = `toast align-items-center text-white bg-${bg} border-0`;
            toast.setAttribute('role', 'alert');
            toast.innerHTML = `
                <div class="d-flex">
                    <div class="toast-body">${message}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>`;
            toastContainer.appendChild(toast);
            new bootstrap.Toast(toast).show();
            toast.addEventListener('hidden.bs.toast', () => toast.remove());
        }

        // Round to retail .99 endings (Reverb's rule: only above $20.99).
        function roundToRetailPrice(price) {
            if (price < 20.99) return +price.toFixed(2);
            return Math.ceil(price) - 0.01;
        }

        function moneyCol(title, field, visible = true) {
            return {
                title, field, visible,
                hozAlign: "right", sorter: "number", headerSort: true,
                formatter: "money",
                formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 }
            };
        }

        // DIL% = sell-through (OVL30 / INV). Same buckets as ebay (red absorbs former yellow).
        function dilFormatter(cell) {
            const v = cell.getValue();
            if (v === null || v === undefined) return '<span style="color:#a00211;font-weight:bold;">0%</span>';
            const n = parseFloat(v);
            let color = '#a00211';
            if (n < 25) color = '#a00211';
            else if (n < 50) color = '#28a745';
            else color = '#e83e8c';
            return `<span style="color:${color}; font-weight:bold;">${n.toFixed(0)}%</span>`;
        }

        let neZeroSoldActive = false, neMoreSoldActive = false;
        let blueTriangleFilterActive = false;
        let amzTriangleFilterActive = false;

        function neAmzPrice(data) {
            return parseFloat(data && (data.a_price != null ? data.a_price : (data['A Price'] || data.amazon_price))) || 0;
        }

        function neApplyAmzFloor(data, sprice) {
            const s = Math.round((parseFloat(sprice) || 0) * 100) / 100;
            const amz = Math.round(neAmzPrice(data) * 100) / 100;
            if (s > 0 && amz > 0 && s < amz) return amz;
            return s > 0 ? s : 0;
        }

        function neDisplayedSpriceRaw(data) {
            if (!data) return 0;
            if (typeof chPromoTableSprice === 'function') {
                const saved = Number(chPromoTableSprice(data)) || 0;
                if (saved > 0) return saved;
            }
            return parseFloat(data.sprice || data.SPRICE) || 0;
        }

        /** Uncapped Dil $. The Sprc Dil cell shows this; S PRC raises it to A Price when it is lower. */
        function neRawSprcDil(data) {
            if (!data) return 0;
            if (typeof ebayDilGroiMetaForRow === 'function') {
                const meta = ebayDilGroiMetaForRow(data);
                const raw = Number(meta && meta.rawSprc) || 0;
                if (raw > 0) return Math.round(raw * 100) / 100;
            }
            return 0;
        }

        function nePriceBeforeAmzFloor(data) {
            if (!data) return 0;
            const raw = neRawSprcDil(data);
            if (raw > 0) return raw;
            const value = neDisplayedSpriceRaw(data);
            return value > 0 ? Math.round(value * 100) / 100 : 0;
        }

        function neIsClearance(data) {
            return typeof window.chStdIsClearance === 'function' && !!window.chStdIsClearance(data);
        }
        function neIsSavedIncrease(data, price) {
            const amount = Number(data?.increase_sprice);
            return amount > 0 && !neIsClearance(data)
                && Math.round(amount * 100) === Math.round(neDisplayedSpriceRaw(data) * 100)
                && (price === undefined || Math.round(amount * 100) === Math.round(price * 100));
        }
        window.neIsSavedIncrease = neIsSavedIncrease;
        function neShownSprice(data) {
            // Clearance SKUs: only the Clearance Target NROI% applies (last row of the Sprc Dil modal), in either rule mode.
            // No slab, Diff, LMP, Std or A Price rule touches it. The cell shows the price with the red C.
            if (neIsClearance(data)) {
                return typeof window.ebayClearancePriceForRow === 'function' ? window.ebayClearancePriceForRow(data) : 0;
            }
            if (neIsSavedIncrease(data)) return Number(data.increase_sprice);
            return neApplyAmzFloor(data, neDisplayedSpriceRaw(data));
        }
        window.neShownSprice = neShownSprice;

        function neRowFactor(data) {
            const fromRow = parseFloat(data && (data.factor != null ? data.factor : data._margin));
            if (isFinite(fromRow) && fromRow > 0) return fromRow > 1 ? fromRow / 100 : fromRow;
            if (typeof chPromoTakehomeMargin === 'function') {
                const m = Number(chPromoTakehomeMargin(data));
                if (isFinite(m) && m > 0) return m > 1 ? m / 100 : m;
            }
            return 0.80;
        }

        /** Same take-home math as backend GPFT / GROI: (price × factor − LP − Ship). */
        function neTakehomeMetrics(data, price) {
            const p = Math.round((Number(price) || 0) * 100) / 100;
            if (!(p > 0)) return { gpft: null, groi: null };
            const lp = parseFloat(data && data.lp) || 0;
            const ship = parseFloat(data && data.ship) || 0;
            const factor = neRowFactor(data);
            const profit = (p * factor) - lp - ship;
            return {
                gpft: Math.round((profit / p) * 1000) / 10,
                groi: lp > 0 ? Math.round((profit / lp) * 100) : 0
            };
        }

        function neLivePriceMetrics(data) {
            return neTakehomeMetrics(data, parseFloat(data && data.price) || 0);
        }

        /** SGPFT / SGROI from the visible S PRC. Same $ as Price → same GPFT / GROI. */
        function neSpriceMetrics(data, spriceOpt) {
            const sprice = spriceOpt != null ? Number(spriceOpt) : neShownSprice(data);
            if (!(sprice > 0)) return { spft: null, sroi: null };
            const live = parseFloat(data && data.price) || 0;
            const m = (live > 0 && Math.round(sprice * 100) === Math.round(live * 100))
                ? neLivePriceMetrics(data)
                : neTakehomeMetrics(data, sprice);
            return { spft: m.gpft, sroi: m.groi };
        }

        function neHasAmzFloor(data) {
            if (!data || !data.sku) return false;
            if (neIsClearance(data) || neIsSavedIncrease(data)) return false;
            let discounted = 0;
            if (typeof ebayDilGroiMetaForRow === 'function') {
                const meta = ebayDilGroiMetaForRow(data);
                const raw = Number(meta && meta.rawSprc);
                if (raw > 0) discounted = Math.round(raw * 100) / 100;
            }
            if (!(discounted > 0)) discounted = nePriceBeforeAmzFloor(data);
            const amz = neAmzPrice(data);
            if (!(discounted > 0) || !(amz > 0) || discounted >= amz - 0.0001) return false;
            return Math.round(neShownSprice(data) * 100) === Math.round(amz * 100);
        }

        function neShowAmzLabel(data) {
            return neHasAmzFloor(data);
        }

        function neAmzLabelHtml(data) {
            if (!neShowAmzLabel(data)) return '';
            const amz = neAmzPrice(data);
            let before = 0;
            if (typeof ebayDilGroiMetaForRow === 'function') {
                const meta = ebayDilGroiMetaForRow(data);
                before = Number(meta && meta.rawSprc) || 0;
            }
            if (!(before > 0)) before = nePriceBeforeAmzFloor(data);
            const title = 'S PRC $' + before.toFixed(2) + ' &lt; A Price $' + amz.toFixed(2) + ' — raised to Amz';
            return '<span class="newegg-sprice-amz-lbl" title="' + title + '">Amz</span>';
        }

        /** LMP the page caps against (competitor LMP with ignored entries left out). */
        function neRowLmp(data) {
            if (typeof chPromoLmp === 'function') {
                const n = Number(chPromoLmp(data));
                if (isFinite(n) && n > 0) return Math.round(n * 100) / 100;
            }
            const raw = parseFloat(data && (data.lmp_price || data.lmp || data.LMP)) || 0;
            return raw > 0 ? Math.round(raw * 100) / 100 : 0;
        }
        function neIsParentRow(row) {
            return (typeof chPromoIsParentRow === 'function') ? !!chPromoIsParentRow(row) : false;
        }
        /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
        function neDiffCfgNow() {
            const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
            return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20 };
        }
        /** Std Diff % = (Std Prc - Price) / Price x 100, same as /amazon-tabulator-view. null when either is missing or on a parent row. */
        function neStdPrcDiffPct(row) {
            if (!row || neIsParentRow(row)) return null;
            const std = parseFloat(row.STANDARD_PRICE) || 0;
            const price = parseFloat(row.price) || 0;
            if (!(std > 0) || !(price > 0)) return null;
            return ((std - price) / price) * 100;
        }
        /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
        function neRenderStdPrcDiff(el, row) {
            const pct = neStdPrcDiffPct(row);
            let html = '';
            let bg = '';
            let color = '';
            if (pct !== null) {
                if (pct > neDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
        // The Sprc Dil Diff rule reads Std Prc and the Newegg price from these two.
        window.ebayDiffStdPrice = function(d) { return parseFloat(d && d.STANDARD_PRICE) || 0; };
        window.ebayDiffLivePrice = function(d) { return parseFloat(d && d.price) || 0; };
        function neRowSpriceForAlert(data) {
            return neShownSprice(data);
        }
        function neHasBlueTriangle(data) {
            if (!data || !data.sku) return false;
            // Row payload uses `inv` (Shopify stock). `INV` is only a leftover alias.
            const inv = parseFloat(data.inv != null ? data.inv : data.INV);
            if (!(inv > 0)) return false;
            // Amz label means the shown S PRC was raised to A Price. Queue that
            // shown price the same way Temu 1 analytics queues a blue triangle.
            const sprice = neRowSpriceForAlert(data);
            const price = parseFloat(data.price) || 0;
            return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
        }
        window.neHasBlueTriangle = neHasBlueTriangle;
        function syncNeAmzTriangleBadgeState() {
            $('#newegg-amz-triangle-badge').css({
                outline: amzTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: amzTriangleFilterActive ? '2px' : ''
            });
        }
        function syncNeTriangleBadgeState() {
            $('#newegg-blue-triangle-badge').css({
                outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: blueTriangleFilterActive ? '2px' : ''
            });
            syncNeAmzTriangleBadgeState();
        }

        // ── Sku Link LMP (shared sku.link.lmp.* routes — same as TikTok / Shein) ──
        const linkedSkuAddUrl = @json(route('sku.link.lmp.linked-skus.add'));
        const linkedSkuBulkLinkUrl = @json(route('sku.link.lmp.linked-skus.bulk-link'));
        const linkedSkuRemoveUrl = @json(route('sku.link.lmp.linked-skus.remove'));
        const filteredSkusUrl = @json(route('sku.link.lmp.filtered-skus'));
        const skuLinkLmpCsrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

        let linkedSkuModal = null;
        let linkedSkuModalRow = null;
        let linkedSkuModalSelectedSkus = new Set();
        let linkedSkuSuggestionTimer = null;
        let linkedSkuSuggestionRequestId = 0;

        function rowSkuForLinkLmp(rowData) {
            return String(rowData?.sku || '').trim();
        }
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text == null ? '' : String(text);
            return div.innerHTML;
        }
        function escapeHtmlAttr(text) {
            return escapeHtml(text).replace(/"/g, '&quot;');
        }
        function neEscAttr(text) { return escapeHtmlAttr(text); }

        function linkedLmpSkuFormatter(cell) {
            const row = cell.getRow().getData();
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
            const rowSku = rowSkuForLinkLmp(row);
            if (!rowSku) return '';
            return `<div class="d-flex align-items-center justify-content-center py-1">
                <button type="button" class="btn btn-sm btn-outline-primary sku-link-lmp-add-btn" title="Link another SKU" style="padding:2px 8px;" data-sku="${escapeHtmlAttr(rowSku)}"><i class="fas fa-plus"></i></button>
            </div>`;
        }

        function neSkuKeyExact(sku) {
            return String(sku || '').replace(/[\u00A0\u202F\u2007]/g, ' ').trim().toUpperCase().replace(/\s+/g, ' ');
        }
        function neSkuKeyNorm(sku) {
            return String(sku || '').replace(/[\u00A0\u202F\u2007]/g, ' ').toUpperCase().replace(/[^A-Z0-9.]/g, '');
        }
        function neCaptureTableView() {
            let scrollTop = 0, scrollLeft = 0, page = 1;
            try {
                const holder = document.querySelector('#newegg-pricing-table .tabulator-tableholder');
                if (holder) {
                    scrollTop = holder.scrollTop;
                    scrollLeft = holder.scrollLeft;
                }
                if (table && typeof table.getPage === 'function') page = table.getPage() || 1;
            } catch (e) { /* ignore */ }
            return { scrollTop: scrollTop, scrollLeft: scrollLeft, page: page };
        }
        function neRestoreTableView(state) {
            if (!state) return;
            const restore = function() {
                try {
                    if (table && state.page && typeof table.setPage === 'function' && table.getPage() !== state.page) {
                        table.setPage(state.page);
                    }
                } catch (e) { /* ignore */ }
                try {
                    const holder = document.querySelector('#newegg-pricing-table .tabulator-tableholder');
                    if (holder) {
                        holder.scrollTop = state.scrollTop;
                        holder.scrollLeft = state.scrollLeft;
                    }
                } catch (e) { /* ignore */ }
            };
            requestAnimationFrame(function() { requestAnimationFrame(restore); });
        }
        function nePatchLinkedSkuList(sku, mutator) {
            if (!table || !sku) return;
            const rows = table.searchRows('sku', '=', sku);
            rows.forEach(function(row) {
                const d = row.getData() || {};
                let skus = Array.isArray(d.linked_lmp_skus) ? d.linked_lmp_skus.slice() : [];
                row.update({ linked_lmp_skus: mutator(skus, d) });
            });
        }
        function nePatchRowLmpFromList(sku) {
            if (!table || !sku) return;
            const rows = table.searchRows('sku', '=', sku);
            if (!rows.length) return;
            const list = Array.isArray(neCurrentLmpList) ? neCurrentLmpList : [];
            let l1 = (window.LmpIgnore && LmpIgnore.l1) ? LmpIgnore.l1(list) : null;
            if (l1 === null) {
                list.forEach(function(c) {
                    if (c && c.ignored) return;
                    const landed = (parseFloat(c.price) || 0) + (parseFloat(c.shipping_cost) || 0);
                    if (landed > 0 && (l1 === null || landed < l1)) l1 = landed;
                });
            }
            const lowest = list.find(function(c) {
                if (!c || c.ignored) return false;
                const landed = (parseFloat(c.price) || 0) + (parseFloat(c.shipping_cost) || 0);
                return l1 != null && Math.abs(landed - l1) < 0.01;
            });
            rows[0].update({
                lmp_price: l1,
                lmp_base_price: lowest ? (parseFloat(lowest.price) || l1) : l1,
                lmp_shipping: lowest ? (parseFloat(lowest.shipping_cost) || 0) : 0,
                lmp_entries_total: list.length,
            });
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
                const source = String(sku || '').trim();
                nePatchLinkedSkuList(source, function(skus) {
                    return skus.filter(function(s) { return String(s || '').trim().toUpperCase() !== target.toUpperCase(); });
                });
                nePatchLinkedSkuList(target, function(skus) {
                    return skus.filter(function(s) { return String(s || '').trim().toUpperCase() !== source.toUpperCase(); });
                });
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
                uniqueSkus.forEach(function(s) {
                    nePatchLinkedSkuList(s, function(skus) {
                        const seen = new Set(skus.map(function(x) { return String(x || '').trim().toUpperCase(); }));
                        uniqueSkus.forEach(function(u) {
                            const norm = String(u || '').trim().toUpperCase();
                            if (norm && !seen.has(norm)) { skus.push(String(u).trim()); seen.add(norm); }
                        });
                        return skus;
                    });
                });
            }).catch(function (err) { alert(err.message || 'Could not link SKU(s).'); })
            .finally(function () { if (btn) { btn.disabled = false; btn.innerHTML = original; } });
        }

        function initSkuLinkLmpModal() {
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
                document.querySelectorAll('.sku-link-lmp-suggestion-cb').forEach(function (cb) {
                    if (cb.value === btn.dataset.sku) cb.checked = false;
                });
                updateLinkedSkuSelectedSummary();
            });
            document.getElementById('sku-link-lmp-save-btn')?.addEventListener('click', function () { saveLinkedSkuFromModal(); });
        }

        // ── Manual LMP competitors modal ──
        let neCurrentLmpSku = '';
        let neCurrentLinkedLmpSkus = [];
        let neEditCompetitorId = null;

        function neResetCompetitorForm(keepSku) {
            neEditCompetitorId = null;
            $('#neEditCompId').val('');
            $('#neAddCompSku').val(keepSku || neCurrentLmpSku || '');
            $('#neAddCompProductId').val('');
            $('#neAddCompPrice').val('');
            $('#neAddCompShip').val('');
            $('#neAddCompTitle').val('');
            $('#neAddCompLink').val('');
            $('#neCompFormHeaderText').text('Add New Competitor');
            $('#neCompFormHeaderIcon').attr('class', 'fa fa-plus-circle');
            $('#neCompFormHeader').removeClass('bg-warning text-dark').addClass('bg-success text-white');
            $('#neCompFormCard').removeClass('border-warning').addClass('border-success');
            $('#neCompSubmitBtnText').text('Add');
            $('#neCompSubmitBtn').find('i').attr('class', 'fa fa-plus');
            $('#neCompSubmitBtn').css({ background: '#F06C00', borderColor: '#F06C00', color: '#fff' });
        }

        function neEnterEditCompetitorMode(item) {
            if (!item || !item.id) return;
            neEditCompetitorId = item.id;
            $('#neEditCompId').val(item.id);
            $('#neAddCompSku').val(item.sku || neCurrentLmpSku || '');
            $('#neAddCompProductId').val(item.product_id || '');
            $('#neAddCompPrice').val(item.price != null ? parseFloat(item.price) : '');
            $('#neAddCompShip').val(item.shipping_cost != null ? parseFloat(item.shipping_cost) : 0);
            $('#neAddCompTitle').val(item.product_title || item.title || '');
            $('#neAddCompLink').val(item.product_link || item.link || '');
            $('#neCompFormHeaderText').text('Edit Competitor');
            $('#neCompFormHeaderIcon').attr('class', 'fa fa-edit');
            $('#neCompFormHeader').removeClass('bg-success text-white').addClass('bg-warning text-dark');
            $('#neCompFormCard').removeClass('border-success').addClass('border-warning');
            $('#neCompSubmitBtnText').text('Update');
            $('#neCompSubmitBtn').find('i').attr('class', 'fa fa-save');
            $('#neCompSubmitBtn').css({ background: '#ffc107', borderColor: '#ffc107', color: '#212529' });
            const formCard = document.getElementById('neCompFormCard');
            if (formCard) formCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        function neLoadCompetitorsModal(sku, linkedLmpSkus) {
            neCurrentLmpSku = sku;
            neCurrentLinkedLmpSkus = Array.isArray(linkedLmpSkus) ? linkedLmpSkus : [];
            $('#neLmpSku').text(sku);
            neResetCompetitorForm(sku);

            const modalEl = document.getElementById('neLmpModal');
            bootstrap.Modal.getOrCreateInstance(modalEl).show();

            $('#neLmpDataList').html(`
                <div class="text-center py-5">
                    <div class="spinner-border" role="status" style="color:#F06C00;">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading competitors...</p>
                </div>
            `);

            const query = { sku: sku };
            (neCurrentLinkedLmpSkus || []).forEach(function (linkedSku, idx) {
                query['linked_lmp_skus[' + idx + ']'] = linkedSku;
            });
            $.ajax({
                url: '{{ route('newegg.competitors.get') }}',
                method: 'GET',
                data: query,
                success: function(response) {
                    neRenderCompetitorsList(response.success ? response.competitors : [], response.lowest_price || null);
                },
                error: function() {
                    neRenderCompetitorsList([], null);
                }
            });
        }

        let neCurrentLmpList = [];
        function neRenderCompetitorsList(competitors, lowestPrice) {
            competitors = Array.isArray(competitors) ? competitors : [];
            neCurrentLmpList = competitors;
            if (!competitors.length) {
                $('#neLmpDataList').html(`
                    <div class="alert alert-info mb-0">
                        <i class="fa fa-info-circle"></i> No competitors found for this SKU. Add your first one above.
                    </div>
                `);
                return;
            }

            let l1Price = (window.LmpIgnore && LmpIgnore.l1) ? LmpIgnore.l1(competitors) : null;
            if (l1Price === null && lowestPrice != null) l1Price = parseFloat(lowestPrice);

            let html = '<div class="table-responsive"><table class="table table-hover table-bordered table-sm align-middle">';
            html += `
                <thead class="table-light">
                    <tr>
                        <th style="width:30px;">#</th>
                        <th style="width:140px;">Item #</th>
                        <th>Title</th>
                        <th>Seller</th>
                        <th style="width:80px;">Price</th>
                        <th style="width:70px;">Ship</th>
                        <th style="width:60px;">Link</th>
                        ${LmpIgnore.header()}
                        <th style="width:90px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
            `;

            competitors.forEach(function(item, index) {
                const basePrice = parseFloat(item.price) || 0;
                const shipCost = parseFloat(item.shipping_cost) || 0;
                const landedPrice = basePrice + shipCost;
                const ignored = !!item.ignored;
                const isLowest = !ignored && l1Price != null && Math.abs(landedPrice - l1Price) < 0.01;
                const rowClass = (ignored ? 'lmp-ignored-row ' : '') + (isLowest ? 'table-success' : '');
                const priceFormatted = '$' + basePrice.toFixed(2);
                const priceBadge = isLowest
                    ? `<span class="badge bg-success">${priceFormatted} <i class="fa fa-trophy"></i></span>`
                    : (ignored ? `<strong>${priceFormatted}</strong> <span class="badge bg-secondary ms-1">Ignored</span>` : `<strong>${priceFormatted}</strong>`);
                const shipHtml = shipCost === 0
                    ? '<span class="badge bg-info">FREE</span>'
                    : '$' + shipCost.toFixed(2);

                const productLink = item.link || item.product_link || '#';
                const title = item.title || item.product_title || 'N/A';
                const seller = item.seller_name || '—';

                html += `
                    <tr class="${rowClass}">
                        <td class="text-center"><strong>${index + 1}</strong></td>
                        <td><span class="text-primary" style="font-weight:600;font-size:11px;font-family:monospace;">${neEscAttr(item.product_id || 'N/A')}</span></td>
                        <td style="font-size:11px;" title="${neEscAttr(title)}">${neEscAttr(String(title).substring(0, 80))}${String(title).length > 80 ? '…' : ''}</td>
                        <td style="font-size:11px;">${neEscAttr(seller)}</td>
                        <td>${priceBadge}</td>
                        <td class="text-center">${shipHtml}</td>
                        <td class="text-center">
                            <a href="${neEscAttr(productLink)}" target="_blank" class="btn btn-sm btn-info" title="Open on Newegg">
                                <i class="fa fa-external-link-alt"></i>
                            </a>
                        </td>
                        <td class="text-center align-middle">${LmpIgnore.checkbox(item, 'newegg', item.sku || neCurrentLmpSku || '')}</td>
                        <td class="text-center text-nowrap">
                            <button type="button" class="btn btn-sm btn-warning ne-edit-lmp-btn"
                                data-id="${item.id}"
                                data-sku="${neEscAttr(item.sku || '')}"
                                data-product-id="${neEscAttr(item.product_id || '')}"
                                data-price="${neEscAttr(basePrice)}"
                                data-shipping="${neEscAttr(shipCost)}"
                                data-title="${neEscAttr(title === 'N/A' ? '' : title)}"
                                data-link="${neEscAttr(productLink === '#' ? '' : productLink)}"
                                title="Edit this competitor">
                                <i class="fa fa-edit"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-danger ne-delete-lmp-btn"
                                data-id="${item.id}"
                                title="Delete this competitor">
                                <i class="fa fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                `;
            });

            html += '</tbody></table></div>';
            if (l1Price != null && isFinite(l1Price)) {
                html = '<div class="small text-muted mb-2">L1 (lowest non-ignored): <strong>$' + Number(l1Price).toFixed(2) + '</strong></div>' + html;
            }
            $('#neLmpDataList').html(html);
            nePatchRowLmpFromList(neCurrentLmpSku);
        }
        LmpIgnore.bind({
            modal: '#neLmpModal',
            marketplace: 'newegg',
            sku: function() { return neCurrentLmpSku; },
            onToggled: function(id, ignored) {
                neCurrentLmpList.forEach(function(c) {
                    if (String(c.id) === String(id)) c.ignored = ignored;
                });
                neRenderCompetitorsList(neCurrentLmpList, LmpIgnore.l1(neCurrentLmpList));
            }
        });

        $(document).ready(function() {
            $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });
            initSkuLinkLmpModal();

            table = new Tabulator("#newegg-pricing-table", {
                ajaxURL: "/newegg-pricing-data",
                ajaxConfig: {
                    method: "GET",
                    headers: {
                        "X-Requested-With": "XMLHttpRequest",
                        "Accept": "application/json"
                    }
                },
                ajaxSorting: false,
                sortMode: "local",
                filterMode: "local",
                /* Icons are hidden globally — native header sort is wired below via click. */
                headerSortClickElement: "icon",
                columnDefaults: { headerSort: true, headerSortStartingDir: "desc" },
                height: "100%",
                layout: "fitDataStretch",
                responsiveLayout: false,
                pagination: true,
                paginationMode: "local",
                paginationSize: 100,
                paginationSizeSelector: [10, 25, 50, 100, 200, true],
                paginationCounter: "rows",
                placeholder: "No Data Available",
                ajaxResponse: function(url, params, response) {
                    let rows = [];
                    if (Array.isArray(response)) rows = response;
                    else if (response && Array.isArray(response.data)) rows = response.data;
                    else if (response && response.data && Array.isArray(response.data.data)) rows = response.data.data;
                    else console.warn('Newegg pricing: unexpected ajax payload', response);
                    allTableData = rows;
                    return rows;
                },
                ajaxError: function(error) {
                    const msg = (error && error.statusText) ? error.statusText : 'Failed to load Newegg pricing data';
                    showToast(msg, 'error');
                },
                initialSort: [{ column: "l30", dir: "desc" }],
                columns: [
                    {
                        title: `<input type="checkbox" id="select-all-checkbox">`,
                        field: "_select",
                        hozAlign: "center",
                        headerSort: false,
                        frozen: true,
                        visible: false,
                        width: 50,
                        formatter: function(cell) {
                            const sku = cell.getRow().getData().sku;
                            if (!sku) return '';
                            const isChecked = selectedSkus.has(sku);
                            return `<input type="checkbox" class="sku-select-checkbox" data-sku="${escapeHtmlAttr(sku)}" ${isChecked ? 'checked' : ''}>`;
                        }
                    },
                    {
                        title: "Image", field: "image", hozAlign: "center", sorter: "string", headerSort: true, frozen: true,
                        formatter: function(cell) {
                            const v = cell.getValue();
                            if (!v) return '';
                            return `<img src="${v}" class="ne-thumb" alt="img" loading="lazy">`;
                        }
                    },
                    { title: "SKU", field: "sku", frozen: true, sorter: "string", headerSort: true, cssClass: "text-primary fw-bold" },
                    {
                        title: "B/S", field: "bs", hozAlign: "center", frozen: true,
                        headerSort: true,
                        sorter: function(a, b, aRow, bRow) {
                            const score = function(row) {
                                const d = row && row.getData ? (row.getData() || {}) : {};
                                return (d.buyer_link ? 1 : 0) + (d.seller_link ? 1 : 0);
                            };
                            return score(aRow) - score(bRow);
                        },
                        cssClass: "editable-cell",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const parts = [];
                            if (d.buyer_link) {
                                parts.push(`<a href="${d.buyer_link}" target="_blank" title="Buyer link" style="font-weight:bold;color:#0d6efd;text-decoration:none;">B</a>`);
                            }
                            if (d.seller_link) {
                                parts.push(`<a href="${d.seller_link}" target="_blank" title="Seller link" style="font-weight:bold;color:#198754;text-decoration:none;">S</a>`);
                            }
                            return parts.join(' / ');
                        },
                        cellClick: function(e, cell) {
                            if (e.target && e.target.tagName === 'A') return; // let links open
                            openBsModal(cell.getRow().getData());
                        }
                    },
                    { title: "Title", field: "title", visible: false, tooltip: true, sorter: "string" },
                    { title: "INV", field: "inv", hozAlign: "center", sorter: "number" },
                    { title: "N INV", field: "available_quantity", hozAlign: "center", sorter: "number" },
                    { title: "OVL30", field: "ovl30", hozAlign: "center", sorter: "number" },
                    { title: "DIL %", field: "dil", hozAlign: "center", sorter: "number", formatter: dilFormatter },
                    { title: "L30", field: "l30", hozAlign: "center", sorter: "number",
                        formatter: function(cell) {
                            const v = parseInt(cell.getValue()) || 0;
                            return v > 0 ? `<span style="color:#28a745;font-weight:bold;">${v}</span>` : '0';
                        }
                    },
                    { title: "N L7 Sold", field: "l7", hozAlign: "center", width: 60, sorter: "number",
                        headerTooltip: "Units sold in the last 7 Pacific days (through today), from Newegg order lines (voided excluded).",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            if (neIsParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                            return Math.round(parseFloat(cell.getValue()) || 0);
                        }
                    },
                    { title: "PN L30", field: "p_n_l30", hozAlign: "center", width: 70, sorter: "number",
                        headerTooltip: "Projected units sold (30-day pace) = N L7 Sold \u00f7 7 \u00d7 30. Arrow compares PN L30 vs N L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                        mutator: function(value, data) {
                            return ((parseFloat(data["l7"]) || 0) / 7) * 30;
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            if (neIsParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                            const p = Math.round(parseFloat(cell.getValue()) || 0);
                            const l30 = Math.round(parseFloat(rowData["l30"]) || 0);
                            let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                            if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                            else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                            const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                            const tip = 'PN L30 ' + p + ' vs N L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                            return '<span style="white-space:nowrap;">' + p +
                                ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                        }
                    },
                    { title: "Views", field: "views", hozAlign: "center", sorter: "number", width: 70,
                        headerTooltip: "Uploaded Page Views (fallback Sessions). Replaced on each Views sheet upload.",
                        formatter: function(cell) {
                            const v = parseInt(cell.getValue()) || 0;
                            return v > 0 ? `<span style="font-weight:700;">${v.toLocaleString()}</span>` : '0';
                        }
                    },
                    @include('partials.analytics-sku-reviews-column', ['marketplace' => 'newegg'])
                    {
                        title: "CVR",
                        field: "cvr",
                        hozAlign: "center",
                        sorter: "number",
                        width: 86,
                        headerTooltip: "CVR = L30 ÷ Views × 100. Unlisted SKUs show Create. Arrow is CVR 30 vs L60 sold ÷ current views (same up/down rule as Amazon / eBay).",
                        formatter: function(cell) {
                            const row = cell.getRow().getData() || {};
                            const listed = row.on_newegg === true || row.on_newegg === 1 || row.on_newegg === '1';
                            const cvr = neCvrValue(row);
                            const color = neCvrColor(cvr);
                            const arrow = neCvrTrendArrowHtml(row);
                            if (!listed) {
                                return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">'
                                    + '<span style="color:#eab308;font-weight:700;" title="Not listed on Newegg — create the listing">Create</span>'
                                    + arrow + '</span>';
                            }
                            const label = (cvr > 3.5 ? String(Math.round(cvr)) : cvr.toFixed(1)) + '%';
                            return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">'
                                + '<span style="color:' + color + ';font-weight:600;">' + label + '</span>'
                                + arrow + '</span>';
                        }
                    },
                    {
                        title: "Std Prc",
                        field: "STANDARD_PRICE",
                        hozAlign: "center",
                        headerTooltip: "Standard Price (Std Prc) — same shared value as /amazon-tabulator-view. Editable; saves to all Sku Link LMP siblings. Dot vs Amz/Newegg price.",
                        editor: "input",
                        width: 70,
                        sorter: "number",
                        editable: function(cell) {
                            const d = cell.getRow().getData();
                            const sku = String(d.sku || d['(Child) sku'] || d.SKU || '');
                            return !!sku;
                        },
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const value = cell.getValue();
                            const std = parseFloat(value) || 0;
                            if (!value || std <= 0) return '';
                            const amzPrice = parseFloat(d.a_price || d['A Price'] || d.amazon_price || 0) || 0;
                            const channelPrice = parseFloat(d.price || d['Price'] || 0) || 0;
                            const comparePrice = amzPrice > 0 ? amzPrice : channelPrice;
                            const dot = neStdPrcChangeDotHtml(std, comparePrice);

                            return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' +
                                dot + ('$' + std.toFixed(2)) + (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(d) : '') + '</span>';
                        }
                    },
                    {
                        title: "Std Diff",
                        field: "std_prc_diff",
                        hozAlign: "center",
                        width: 62,
                        headerTooltip: "Std Diff = (Std Prc − Price) / Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target SNROI), red = below −5%, green = the rest.",
                        sorter: tabSortBlankLast(function(d) { return neStdPrcDiffPct(d); }),
                        formatter: function(cell) {
                            return neRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                        }
                    },
                    Object.assign(moneyCol("Price", "price"), {
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); }
                    }),
                    {
                        title: "A Prc", field: "a_price", hozAlign: "right", sorter: "number",
                        tooltip: "Amz live selling price (from amazon_datasheet)",
                        formatter: function(cell) {
                            const v = cell.getValue();
                            if (v === null || v === undefined || v === '') return '<span style="color:#bbb;">—</span>';
                            const n = parseFloat(v) || 0;
                            if (n <= 0) return '<span style="color:#bbb;">—</span>';
                            const row = cell.getRow().getData();
                            const ne  = parseFloat(row.price) || 0;
                            // Color compared to Newegg price: green = Newegg is cheaper, red = Newegg is more expensive.
                            let color = '#212529';
                            if (ne > 0 && Math.abs(ne - n) > 0.01) {
                                color = ne < n ? '#28a745' : '#dc3545';
                            }
                            return `<span style="color:${color};font-weight:600;">$${n.toFixed(2)}</span>`;
                        }
                    },
                    {
                        title: "LMP",
                        field: "lmp_price",
                        hozAlign: "center",
                        sorter: "number",
                        width: 100,
                        tooltip: "Lowest Newegg competitor price (manual LMP)",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (window.ParentExpand) {
                                const avgHtml = ParentExpand.parentAvgLmpHtml(rowData, {
                                    dataset: typeof allTableData !== 'undefined' ? allTableData : undefined,
                                    field: 'lmp_price'
                                });
                                if (avgHtml !== null) return avgHtml;
                            }
                            const lmpPrice = parseFloat(cell.getValue() || 0);
                            const totalCompetitors = parseInt(rowData.lmp_entries_total, 10) || 0;
                            const sku = rowData.sku || '';
                            const skuAttr = String(sku).replace(/"/g, '&quot;');
                            const linkedSkus = Array.isArray(rowData.linked_lmp_skus) ? rowData.linked_lmp_skus : [];
                            const linkedSkusAttr = escapeHtmlAttr(JSON.stringify(linkedSkus));

                            if (!lmpPrice && totalCompetitors === 0) {
                                return `<button type="button" class="view-ne-lmp-competitors btn btn-link p-0" data-sku="${skuAttr}" data-linked-skus="${linkedSkusAttr}"
                                    style="color:#6c757d;text-decoration:none;font-size:11px;cursor:pointer;line-height:1;"
                                    title="No competitors — click to add one">
                                    <i class="fa fa-plus-circle"></i> Add
                                </button>`;
                            }

                            const currentPrice = parseFloat(rowData.price || 0);
                            const priceColor = (lmpPrice > 0 && lmpPrice < currentPrice) ? '#dc3545' : '#28a745';
                            const lmpBase = parseFloat(rowData.lmp_base_price || 0) || lmpPrice;
                            const lmpShip = parseFloat(rowData.lmp_shipping || 0) || 0;
                            const shipTip = lmpShip > 0
                                ? ` title="$${lmpBase.toFixed(2)} + $${lmpShip.toFixed(2)} ship"`
                                : '';

                            let html = '<div style="display:flex;flex-direction:column;align-items:center;gap:2px;line-height:1.1;">';
                            if (lmpPrice) {
                                html += `<span style="color:${priceColor};font-weight:700;font-size:14px;"${shipTip}>$${lmpPrice.toFixed(2)}</span>`;
                            }
                            if (totalCompetitors > 0) {
                                html += `<button type="button" class="view-ne-lmp-competitors btn btn-link p-0" data-sku="${skuAttr}" data-linked-skus="${linkedSkusAttr}"
                                    style="color:#F06C00;text-decoration:none;font-size:11px;cursor:pointer;line-height:1;">
                                    <i class="fa fa-eye"></i> View ${totalCompetitors}
                                </button>`;
                            }
                            html += '</div>';
                            return html;
                        }
                    },
                    {
                        title: "Diff",
                        field: "lmp_diff_pct",
                        hozAlign: "center",
                        width: 70,
                        headerSortStartingDir: "desc",
                        headerSort: true,
                        sorter: tabSortBlankLast(function(rd) { const lmp = parseFloat(rd.lmp_price || 0); const price = parseFloat(rd.price || 0); return (!lmp || lmp <= 0) ? null : ((lmp - price) / lmp) * 100; }),
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const lmp = parseFloat(rowData.lmp_price || 0);
                            const price = parseFloat(rowData.price || 0);
                            if (!lmp || lmp <= 0) return '<span style="color:#999;">N/A</span>';
                            const diff = ((lmp - price) / lmp) * 100;
                            const color = diff < 0 ? '#dc3545' : '#28a745';
                            return `<span style="color:${color};font-weight:600;">${diff.toFixed(1)}%</span>`;
                        }
                    },
                    {
                        title: "Sku Link LMP",
                        field: "linked_lmp_skus",
                        hozAlign: "left",
                        headerHozAlign: "center",
                        width: 200,
                        headerSort: true,
                        sorter: function(a, b) {
                            const n = (v) => Array.isArray(v) ? v.length : 0;
                            return n(a) - n(b);
                        },
                        formatter: linkedLmpSkuFormatter,
                        cellClick: function(e, cell) {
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
                        width: 52,
                        headerSort: false,
                        formatter: linkedLmpSkuAddFormatter,
                        cellClick: function(e, cell) {
                            if (e.target.closest('.sku-link-lmp-add-btn')) {
                                e.preventDefault();
                                e.stopPropagation();
                                openLinkedSkuModal(cell.getRow().getData());
                            }
                        },
                    },
                    {
                        title: "GROI%", field: "roi", hozAlign: "right", sorter: "number",
                        formatter: function(cell) {
                            const m = neLivePriceMetrics(cell.getRow().getData());
                            const n = m.groi;
                            if (n === null || !isFinite(n)) return '';
                            // Same ROI color bands as /ebay
                            let color = '#d63384';
                            if (n < 40) color = '#a00211';
                            else if (n < 75) color = '#ffc107';
                            else if (n < 125) color = '#28a745';
                            return `<span style="color:${color};font-weight:bold;">${n.toFixed(0)}%</span>`;
                        }
                    },
                    {
                        title: "GPFT%", field: "pft_pct", hozAlign: "right", sorter: "number",
                        formatter: function(cell) {
                            const m = neLivePriceMetrics(cell.getRow().getData());
                            const n = m.gpft;
                            if (n === null || !isFinite(n)) return '';
                            // Same GPFT color bands as /ebay
                            let color = '#e83e8c';
                            if (n < 10) color = '#a00211';
                            else if (n < 20) color = '#3591dc';
                            else if (n < 30) color = '#ffc107';
                            else if (n < 50) color = '#28a745';
                            return `<span style="color:${color};font-weight:bold;">${Math.round(n)}%</span>`;
                        }
                    },
                    {
                        // Newegg has no ad spend in the margin math (Ads% = 0), so NROI% = GROI% (same as /all-marketplace-master).
                        title: "NROI%", field: "nroi", hozAlign: "right", sorter: "number",
                        headerTooltip: "NROI% = (profit − ad spend) / LP × 100. Newegg has no ad spend, so NROI% = GROI%.",
                        formatter: function(cell) {
                            const m = neLivePriceMetrics(cell.getRow().getData());
                            const n = m.groi;
                            if (n === null || !isFinite(n)) return '';
                            let color = '#d63384';
                            if (n < 40) color = '#a00211';
                            else if (n < 75) color = '#ffc107';
                            else if (n < 125) color = '#28a745';
                            return `<span style="color:${color};font-weight:bold;">${n.toFixed(0)}%</span>`;
                        }
                    },
                    {
                        // Newegg has no ad spend (Ads% = 0), so NPFT% = GPFT%.
                        title: "NPFT%", field: "npft", hozAlign: "right", sorter: "number",
                        headerTooltip: "NPFT% = GPFT% − Ads%. Newegg has no ad spend, so NPFT% = GPFT%.",
                        formatter: function(cell) {
                            const m = neLivePriceMetrics(cell.getRow().getData());
                            const n = m.gpft;
                            if (n === null || !isFinite(n)) return '';
                            let color = '#e83e8c';
                            if (n < 10) color = '#a00211';
                            else if (n < 20) color = '#3591dc';
                            else if (n < 30) color = '#ffc107';
                            else if (n < 50) color = '#28a745';
                            return `<span style="color:${color};font-weight:bold;">${Math.round(n)}%</span>`;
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
                                if (typeof neRawSprcDil === 'function') {
                                    const raw = neRawSprcDil(row);
                                    if (raw > 0) return raw;
                                }
                                return (typeof ebaySprcDilForRow === 'function')
                                    ? (ebaySprcDilForRow(row) || 0)
                                    : 0;
                            };
                            return val(aRow.getData()) - val(bRow.getData());
                        },
                        headerTooltip: "Dil suggestion only. Dil = OV L30 ÷ INV. Dil = 0 uses the 0–0 slab. L30 = 0 still uses the Dil-matching slab. If this price is below A Price, S PRC uses A Price. If it is at or above A Price, S PRC keeps this Sprc Dil. Formula: (LP × (1 + NROI%/100) + Ship) / margin.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (typeof chPromoIsParentRow === 'function' && chPromoIsParentRow(rowData)) return '';
                            if (typeof ebayDilGroiMetaForRow !== 'function') return '';
                            const meta = ebayDilGroiMetaForRow(rowData);
                            if (!meta) return '';
                            const shown = Number(meta.rawSprc > 0 ? meta.rawSprc : meta.sprc) || 0;
                            if (!(shown > 0)) return '';
                            let tip = 'Dil ' + (isFinite(meta.dil) ? meta.dil.toFixed(1) : '0') + '%'
                                + ' → ' + meta.label
                                + ' → GROI ' + meta.groi + '%'
                                + ' → $' + shown.toFixed(2);
                            if (meta.amzApplied) {
                                tip += ' → A Price $' + Number(meta.sprc).toFixed(2);
                            }
                            return '<span title="' + String(tip).replace(/"/g, '&quot;') + '" style="font-weight:600;color:#6f42c1;">$'
                                + shown.toFixed(2) + '</span>';
                        },
                        width: 78
                    },
                    {
                        title: "SPrice", field: "sprice", hozAlign: "right", headerSort: true,
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        sorter: tabSortBlankLast(function(rd) { return neShownSprice(rd || {}); }, true),
                        editable: false,
                        headerTooltip: "Manual Increase uses Newegg Price without matching Amazon. Rule prices below A Price use A Price. Blue triangle = S PRC ≠ Price. Red triangle = S PRC raised to Amz or capped at LMP.",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (!neIsParentRow(d) && neIsClearance(d)) {
                                const cMark = '<span class="newegg-sprice-clearance" title="Clearance (Inv days clearance = YES): only the Clearance Target NROI% applies" style="display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:50%;background:#dc3545;color:#fff;font-size:10px;font-weight:800;line-height:1;">C</span>';
                                const cPrice = neShownSprice(d);
                                if (!(cPrice > 0)) return cMark;
                                const cLive = parseFloat(d.price) || 0;
                                const cBlue = (cLive > 0 && Math.round(cPrice * 100) !== Math.round(cLive * 100))
                                    ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $' + cPrice.toFixed(2) + ' ≠ Price $' + cLive.toFixed(2) + '"></i>'
                                    : '';
                                return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:3px;">'
                                    + '<span style="font-weight:600;padding:2px 6px;border-radius:3px;">$' + cPrice.toFixed(2) + '</span>'
                                    + cMark + cBlue + '</span>';
                            }
                            let value = neShownSprice(d);
                            if (!isFinite(value) || !(value > 0)) return '<span style="color:#bbb;">—</span>';
                            const live = parseFloat(d.price) || 0;
                            const lmp = parseFloat(d.lmp_price || d.lmp || d.LMP) || 0;
                            const cap = window.SpriceLmpCap ? SpriceLmpCap.apply(d, value) : null;
                            let overLmp = !neIsSavedIncrease(d) && (cap ? cap.alert : (lmp > 0 && value + 0.0001 >= lmp));
                            let redTri = overLmp ? (cap ? cap.triangleHtml : '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="S PRC capped at LMP"></i>') : '';
                            const amzFloor = neHasAmzFloor(d);
                            value = neShownSprice(d);
                            if (!(value > 0)) return '<span style="color:#bbb;">—</span>';
                            if (amzFloor) {
                                if (lmp > 0 && value + 0.0001 >= lmp) overLmp = true;
                                const before = nePriceBeforeAmzFloor(d);
                                const amz = neAmzPrice(d);
                                redTri = '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + before.toFixed(2) + ' &lt; A Price $' + amz.toFixed(2)
                                    + (overLmp && lmp > 0
                                        ? ' — raised to Amz $' + value.toFixed(2) + ' (at/above LMP $' + lmp.toFixed(2) + ')'
                                        : ' — raised to Amz')
                                    + '"></i>';
                            }
                            const formatted = '$' + value.toFixed(2);
                            let priceHtml;
                            if (amzFloor) {
                                priceHtml = '<span style="background-color:#fff3cd;color:#b02a37;font-weight:600;padding:2px 6px;border-radius:3px;">'
                                    + formatted + '</span>';
                            } else if (overLmp) {
                                priceHtml = '<span style="color:#dc3545;font-weight:600;padding:2px 6px;border-radius:3px;">'
                                    + formatted + '</span>';
                            } else {
                                priceHtml = '<span style="font-weight:600;padding:2px 6px;border-radius:3px;">'
                                    + formatted + '</span>';
                            }
                            const amzLbl = neAmzLabelHtml(d);
                            const blueTri = (live > 0 && Math.round(value * 100) !== Math.round(live * 100))
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + value.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                                : '';
                            return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">'
                                + priceHtml + redTri + amzLbl + blueTri + '</span>';
                        }
                    },
                    {
                        title: "Push",
                        field: "push_status",
                        hozAlign: "center",
                        headerSort: true,
                        width: 52,
                        headerTooltip: "Queues the shown S PRC (Amz-raised price included) on the same background push as Temu 1 analytics. Double tick = S PRC matches Price. Upload = needs push. Cross = last push failed. Click to queue this SKU. Checked rows queue together.",
                        sorter: function(a, b, aRow, bRow) {
                            const rank = function(d) {
                                const status = String((d && (d.push_status || d.SPRICE_STATUS)) || '');
                                const shown = neShownSprice(d);
                                const live = parseFloat(d && d.price) || 0;
                                const matched = shown > 0 && live > 0 && Math.round(shown * 100) === Math.round(live * 100);
                                if (status === 'queued' || status === 'processing' || status === 'pushing') return 3;
                                if (!matched && (status === 'error' || status === 'failed')) return 2;
                                if (matched) return 4;
                                return shown > 0 ? 1 : 0;
                            };
                            return rank(aRow.getData()) - rank(bRow.getData());
                        },
                        formatter: function(cell) {
                            const d = cell.getRow().getData() || {};
                            if (!d.sku) return '';
                            const price = neShownSprice(d);
                            const live = parseFloat(d.price) || 0;
                            const status = String(d.push_status || d.SPRICE_STATUS || '');
                            if (!(price > 0)) {
                                return '<span style="color:#adb5bd;" title="No S PRC">—</span>';
                            }
                            const matched = live > 0 && Math.round(price * 100) === Math.round(live * 100);
                            let icon = '<i class="fas fa-upload"></i>';
                            let color = '#0d6efd';
                            let tip = 'Push $' + price.toFixed(2) + ' to Newegg'
                                + (live > 0 ? ' (Price is $' + live.toFixed(2) + ')' : '');
                            if (status === 'queued' || status === 'processing' || status === 'pushing') {
                                icon = '<i class="fas fa-spinner fa-spin"></i>';
                                color = '#ffc107';
                                tip = 'Pushing $' + price.toFixed(2) + ' to Newegg…';
                            } else if (!matched && (status === 'error' || status === 'failed')) {
                                icon = '<i class="fa-solid fa-x"></i>';
                                color = '#dc3545';
                                tip = 'Last push failed — click to retry $' + price.toFixed(2)
                                    + (d.SPRICE_ERROR ? ('\nNewegg: ' + d.SPRICE_ERROR) : '');
                            } else if (matched) {
                                icon = '<i class="fa-solid fa-check-double"></i>';
                                color = '#28a745';
                                tip = 'S PRC $' + price.toFixed(2) + ' matches Newegg Price';
                            }
                            return '<button type="button" class="ne-push-ind-btn" data-sku="'
                                + String(d.sku).replace(/"/g, '&quot;')
                                + '" title="' + tip.replace(/"/g, '&quot;')
                                + '" style="border:none;background:none;color:' + color
                                + ';padding:0;cursor:pointer;font-size:16px;">' + icon + '</button>';
                        },
                        cellClick: function(e, cell) {
                            const t = e.target;
                            if (!t || typeof t.closest !== 'function' || !t.closest('.ne-push-ind-btn')) return;
                            e.preventDefault();
                            e.stopPropagation();
                            pushOneNeweggRow(cell.getRow());
                        }
                    },
                    {
                        title: "SGROI%", field: "sroi", hozAlign: "right", headerSort: true,
                        accessor: function(value, data) {
                            return neSpriceMetrics(data).sroi;
                        },
                        sorter: tabSortBlankLast(function(rd) { return neSpriceMetrics(rd || {}).sroi; }),
                        formatter: function(cell) {
                            const m = neSpriceMetrics(cell.getRow().getData());
                            if (m.sroi === null || !isFinite(m.sroi)) return '';
                            const n = m.sroi;
                            // Same ROI color bands as /ebay
                            let color = '#d63384';
                            if (n < 40) color = '#a00211';
                            else if (n < 75) color = '#ffc107';
                            else if (n < 125) color = '#28a745';
                            return `<span style="color:${color};font-weight:bold;">${n.toFixed(0)}%</span>`;
                        }
                    },
                    {
                        title: "SGPFT%", field: "spft", hozAlign: "right", headerSort: true,
                        accessor: function(value, data) {
                            return neSpriceMetrics(data).spft;
                        },
                        sorter: tabSortBlankLast(function(rd) { return neSpriceMetrics(rd || {}).spft; }),
                        formatter: function(cell) {
                            const m = neSpriceMetrics(cell.getRow().getData());
                            if (m.spft === null || !isFinite(m.spft)) return '';
                            const n = m.spft;
                            // Same GPFT color bands as /ebay
                            let color = '#e83e8c';
                            if (n < 10) color = '#a00211';
                            else if (n < 20) color = '#3591dc';
                            else if (n < 30) color = '#ffc107';
                            else if (n < 50) color = '#28a745';
                            return `<span style="color:${color};font-weight:bold;">${n.toFixed(1)}%</span>`;
                        }
                    },
                    {
                        title: "NR/REQ", field: "nr", hozAlign: "center",
                        sorter: "string", cssClass: "editable-cell",
                        formatter: function(cell) {
                            const v = cell.getValue() || 'REQ';
                            const color = v === 'NR' ? '#dc3545' : '#28a745';
                            return `<span title="Click to toggle" style="display:inline-block;width:14px;height:14px;border-radius:50%;background:${color};"></span>`;
                        },
                        cellClick: function(e, cell) {
                            const row = cell.getRow();
                            const data = row.getData();
                            const next = (data.nr === 'NR') ? 'REQ' : 'NR';
                            row.update({ nr: next });
                            fetch("{{ route('newegg.pricing.save.nr') }}", {
                                method: "POST",
                                headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": "{{ csrf_token() }}" },
                                body: JSON.stringify({ sku: data.sku, nr: next })
                            })
                            .then(r => r.json())
                            .then(res => { if (!res.success) alert(res.error || "Failed to save NR"); })
                            .catch(() => alert("Failed to save NR"));
                        }
                    },
                    {
                        title: "Status", field: "status", hozAlign: "center", sorter: "string",
                        formatter: function(cell) {
                            const v = cell.getValue() || '';
                            if (!v) return '';
                            const isActive = v === 'Active';
                            const color = isActive ? '#28a745' : '#dc3545';
                            const letter = isActive ? 'A' : 'I';
                            return `<span title="${v}" style="display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;background:${color};color:#fff;font-weight:bold;font-size:12px;">${letter}</span>`;
                        }
                    },
                    moneyCol("LP", "lp", false),
                    moneyCol("Ship", "ship", false),
                    { title: "Currency", field: "currency", visible: false, sorter: "string" }
                ]
            });
            window.table = table;
            (function preserveNeweggScrollOnRedraw() {
                if (!table || table._neRedrawWrapped) return;
                table._neRedrawWrapped = true;
                const origRedraw = table.redraw.bind(table);
                let guard = false;
                let ignoreForceUntil = Date.now() + 8000;
                function lockHeight() {
                    const wrap = document.getElementById('newegg-table-wrapper');
                    if (!wrap || !table || typeof table.setHeight !== 'function') return;
                    const h = wrap.clientHeight;
                    if (h > 200) table.setHeight(h);
                }
                table.redraw = function(force) {
                    if (guard) return origRedraw(false);
                    if (force && Date.now() < ignoreForceUntil) {
                        return origRedraw(false);
                    }
                    const state = neCaptureTableView();
                    guard = true;
                    try {
                        const result = origRedraw(!!force);
                        neRestoreTableView(state);
                        return result;
                    } finally {
                        guard = false;
                    }
                };
                table.on('tableBuilt', function() {
                    lockHeight();
                    const holder = document.querySelector('#newegg-pricing-table .tabulator-tableholder');
                    if (holder && !holder._neScrollGuard) {
                        holder._neScrollGuard = true;
                        holder.addEventListener('scroll', function() {
                            ignoreForceUntil = Date.now() + 1500;
                        }, { passive: true });
                    }
                });
                window.addEventListener('resize', function() {
                    ignoreForceUntil = Date.now() + 300;
                    lockHeight();
                });
            })();

            (function bindNeweggHeaderSort() {
                const root = document.getElementById('newegg-pricing-table');
                if (!root || root._neHeaderSortBound) return;
                root._neHeaderSortBound = true;
                const skip = { _select: 1, linked_lmp_sku_add: 1 };
                root.addEventListener('click', function(e) {
                    if (e.target.closest('.tabulator-header-filter, .tabulator-col-resize-handle, input, select, textarea, button, a')) return;
                    const colEl = e.target.closest('.tabulator-header .tabulator-col');
                    if (!colEl) return;
                    const field = colEl.getAttribute('tabulator-field');
                    if (!field || skip[field]) return;
                    let col;
                    try { col = table.getColumn(field); } catch (err) { return; }
                    if (!col) return;
                    const cur = (table.getSorters() || []).find(function(s) { return s.field === field; });
                    const dir = (cur && cur.dir === 'desc') ? 'asc' : 'desc';
                    try {
                        table.setSort([{ column: field, dir: dir }]);
                    } catch (err) {
                        console.warn('Newegg header sort failed for', field, err);
                    }
                });
            })();

            // Floating image preview on thumbnail hover.
            const imgPreview = document.getElementById('ne-img-preview');
            const imgPreviewImg = imgPreview ? imgPreview.querySelector('img') : null;
            const tableEl = document.getElementById('newegg-pricing-table');

            function positionPreview(e) {
                const pad = 16;
                let x = e.clientX + pad;
                let y = e.clientY + pad;
                const w = imgPreview.offsetWidth || 326;
                const h = imgPreview.offsetHeight || 326;
                if (x + w > window.innerWidth) x = e.clientX - w - pad;
                if (y + h > window.innerHeight) y = window.innerHeight - h - pad;
                if (y < 0) y = pad;
                imgPreview.style.left = x + 'px';
                imgPreview.style.top = y + 'px';
            }

            if (tableEl && imgPreview && imgPreviewImg) {
                tableEl.addEventListener('mouseover', function(e) {
                    const thumb = e.target.closest('.ne-thumb');
                    if (!thumb) return;
                    imgPreviewImg.src = thumb.getAttribute('src');
                    imgPreview.style.display = 'block';
                    positionPreview(e);
                });
                tableEl.addEventListener('mousemove', function(e) {
                    if (imgPreview.style.display === 'block') positionPreview(e);
                });
                tableEl.addEventListener('mouseout', function(e) {
                    if (e.target.closest('.ne-thumb')) imgPreview.style.display = 'none';
                });
            }

            // Save SPRICE / NR on edit.
            // Clearance list loads after the first paint: repaint once so C shows and no clearance SKU keeps a rule price on screen.
            $(document).on('chStd:settled', function() {
                try { (table.getRows() || []).forEach(function(r) { try { r.reformat(); } catch (e) { /* ignore */ } }); } catch (e2) { /* ignore */ }
                try { if (typeof updateSummary === 'function') updateSummary(); } catch (e3) { /* ignore */ }
            });

            // Std Diff follows the row when Std Prc or the Price changes.
            table.on('rowUpdated', function(row) {
                try {
                    const c = row.getCell('std_prc_diff');
                    if (!c) return;
                    const el = c.getElement();
                    el.innerHTML = neRenderStdPrcDiff(el, row.getData());
                } catch (e) { /* ignore */ }
            });

            table.on("cellEdited", function(cell) {
                const field = cell.getField();
                const row = cell.getRow();
                const data = row.getData();
                const value = cell.getValue();

                if (field === "STANDARD_PRICE") {
                    const sku = data.sku || data['(Child) sku'] || data.SKU;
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
                            applyNeStandardPriceToLinkedRows(sku, saved, response.applied_skus);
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

                if (field === "sprice") {
                    let savePrice = parseFloat(cell.getValue()) || 0;
                    if (!neIsSavedIncrease(data, savePrice)) {
                        savePrice = neApplyAmzFloor(data, savePrice);
                    }
                    fetch("{{ route('newegg.pricing.save.sprice') }}", {
                        method: "POST",
                        headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": "{{ csrf_token() }}" },
                        body: JSON.stringify({ sku: data.sku, sprice: savePrice })
                    })
                    .then(r => r.json())
                    .then(res => {
                        if (res.success) {
                            row.update({ spft: res.spft, sroi: res.sroi, sprice: res.sprice, SPRICE: res.sprice, increase_sprice: res.increase_sprice ?? null });
                        } else {
                            alert(res.error || "Failed to save SPrice");
                        }
                    })
                    .catch(() => alert("Failed to save SPrice"));
                }
            });

            // Open Buyer/Seller link modal by clicking the B/S cell.
            let bsModal = null;
            function openBsModal(d) {
                d = d || {};
                document.getElementById('bs-sku').value = d.sku || '';
                document.getElementById('bs-sku-label').textContent = d.sku || '';
                document.getElementById('bs-buyer-link').value = d.buyer_link || '';
                document.getElementById('bs-seller-link').value = d.seller_link || '';
                if (!bsModal) bsModal = new bootstrap.Modal(document.getElementById('bsLinkModal'));
                bsModal.show();
            }

            document.getElementById('bs-save-btn').addEventListener('click', function() {
                const sku = document.getElementById('bs-sku').value;
                const buyer = document.getElementById('bs-buyer-link').value.trim();
                const seller = document.getElementById('bs-seller-link').value.trim();
                fetch("{{ route('newegg.pricing.save.links') }}", {
                    method: "POST",
                    headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": "{{ csrf_token() }}" },
                    body: JSON.stringify({ sku: sku, buyer_link: buyer, seller_link: seller })
                })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        const rows = table.searchRows('sku', '=', sku);
                        if (rows.length) {
                            rows[0].update({ buyer_link: res.buyer_link, seller_link: res.seller_link })
                                .then(() => rows[0].reformat());
                        }
                        if (bsModal) bsModal.hide();
                    } else {
                        alert(res.error || "Failed to save links");
                    }
                })
                .catch(() => alert("Failed to save links"));
            });

            // Combined filter: SKU/Title search + INV / N Stock / NR / Status / PFT / ROI / DIL
            // dropdowns + sold / triangle badges.
            function applyNeFilters(opts) {
                opts = opts || {};
                const keepView = !!opts.keepView;
                const state = keepView ? neCaptureTableView() : null;
                const search = ($('#sku-search').val() || '').trim().toLowerCase();
                table.setFilter(function(row) {
                    if (search) {
                        const sku = String(row.sku || '').toLowerCase();
                        const title = String(row.title || '').toLowerCase();
                        if (sku.indexOf(search) === -1 && title.indexOf(search) === -1) return false;
                    }

                    // INV (Shopify inventory)
                    const invVal = parseInt(row.inv) || 0;
                    if (inventoryFilter === 'zero' && invVal !== 0) return false;
                    if (inventoryFilter === 'more' && invVal <= 0) return false;

                    // N Stock (Newegg listing stock)
                    const nStock = parseInt(row.available_quantity) || 0;
                    if (nStockFilter === 'zero' && nStock !== 0) return false;
                    if (nStockFilter === 'more' && nStock <= 0) return false;

                    // N L30 slabs (same as TikTok T L30 — excludes 0 INV)
                    if (!l30Matches(row.l30, row.inv, l30Filter)) return false;

                    // NR / REQ flag
                    if (nrFilter !== 'all') {
                        const nr = String(row.nr || 'REQ').toUpperCase();
                        if (nrFilter === 'REQ' && nr !== 'REQ') return false;
                        if (nrFilter === 'NR'  && nr !== 'NR')  return false;
                    }

                    // Listing status
                    if (statusFilter !== 'all') {
                        const st = String(row.status || '');
                        if (st !== statusFilter) return false;
                    }

                    // GPFT / ROI / DIL bucket filters
                    if (!pftMatches(row.pft_pct, pftFilter)) return false;
                    if (!roiMatches(row.roi,     roiFilter)) return false;
                    if (!nroiBandMatches(row, nroiFilter)) return false;
                    if (!npftBandMatches(row, npftFilter)) return false;
                    if (!dilMatches(row.dil,     dilFilter)) return false;
                    if (!cvrMatches(row.cvr,     cvrFilter)) return false;
                    if (cvrTrendFilter !== 'all') {
                        const trend = neCvrTrend(row);
                        if (cvrTrendFilter === 'down' && trend !== 'down') return false;
                        if (cvrTrendFilter === 'up' && trend !== 'up') return false;
                        if ((cvrTrendFilter === 'same' || cvrTrendFilter === 'equal') && trend !== 'flat') return false;
                    }

                    // PN L30 trend (projected 30-day units from N L7 vs N L30, rounded like the column arrow)
                    if (pl30TrendFilter !== 'all' && !neIsParentRow(row)) {
                        const p = Math.round(((parseFloat(row.l7) || 0) / 7) * 30);
                        const l30Round = Math.round(parseFloat(row.l30) || 0);
                        if (pl30TrendFilter === 'up' && !(p > l30Round)) return false;
                        if (pl30TrendFilter === 'down' && !(p < l30Round)) return false;
                        if (pl30TrendFilter === 'equal' && p !== l30Round) return false;
                    }

                    // Sold badge filters
                    const l30Val = parseInt(row.l30) || 0;
                    if (neZeroSoldActive && l30Val !== 0) return false;
                    if (neMoreSoldActive && l30Val <= 0) return false;
                    if (blueTriangleFilterActive && !neHasBlueTriangle(row)) return false;
                    if (amzTriangleFilterActive && !neHasAmzFloor(row)) return false;

                    return true;
                });
                updateBadgeStyles();
                if (keepView) neRestoreTableView(state);
                setTimeout(updateSummary, 100);
            }

            $('.ne-toolbar-row').on('wheel', 'select', function(e) {
                e.preventDefault();
            });

            function setNeBadgeActive($el, active) {
                $el.toggleClass('border border-3 border-dark', !!active);
                if (active) {
                    $el.css('box-shadow', '0 0 0 2px rgba(0,0,0,0.25)');
                } else {
                    $el.css('box-shadow', '');
                }
            }

            function updateBadgeStyles() {
                setNeBadgeActive($('#zero-sold-count-badge'), neZeroSoldActive);
                setNeBadgeActive($('#more-sold-count-badge'), neMoreSoldActive);
            }

            function neOnSummaryFilterBadgeClick(type) {
                if (type === 'zero-sold') {
                    neZeroSoldActive = !neZeroSoldActive;
                    neMoreSoldActive = false;
                } else if (type === 'more-sold') {
                    neMoreSoldActive = !neMoreSoldActive;
                    neZeroSoldActive = false;
                }
                if (blueTriangleFilterActive) blueTriangleFilterActive = false;
                if (amzTriangleFilterActive) amzTriangleFilterActive = false;
                applyNeFilters();
                syncNeTriangleBadgeState();
            }

            $('#sku-search').on('keyup', applyNeFilters);

            // Sold dropdown (Sold / Sold > 0 / 0 Sold): drives the same filter as the 0 Sold / > 0 Sold badges
            (function() {
                function soldDdSync() { $('#sold-filter').val((neZeroSoldActive ? 'zero' : (neMoreSoldActive ? 'sold' : 'all'))); }
                $('#sold-filter').on('change', function() {
                    const v = $(this).val();
                    neZeroSoldActive = (v === 'zero'); neMoreSoldActive = (v === 'sold');
                    applyNeFilters();
                    soldDdSync();
                });
                // Badge clicks (and other badges that reset the sold flags) re-sync the dropdown
                document.addEventListener('click', function(ev) {
                    if (ev.target && ev.target.closest && ev.target.closest('.badge')) setTimeout(soldDdSync, 0);
                }, true);
                soldDdSync();
            })();

            $('#zero-sold-count-badge').on('click', function() { neOnSummaryFilterBadgeClick('zero-sold'); });
            $('#more-sold-count-badge').on('click', function() { neOnSummaryFilterBadgeClick('more-sold'); });
            $('#newegg-blue-triangle-badge').on('click', function() {
                blueTriangleFilterActive = !blueTriangleFilterActive;
                if (blueTriangleFilterActive) {
                    neZeroSoldActive = neMoreSoldActive = false;
                    amzTriangleFilterActive = false;
                }
                applyNeFilters();
                syncNeTriangleBadgeState();
            });
            $('#newegg-amz-triangle-badge').on('click', function() {
                amzTriangleFilterActive = !amzTriangleFilterActive;
                if (amzTriangleFilterActive) {
                    neZeroSoldActive = neMoreSoldActive = false;
                    blueTriangleFilterActive = false;
                }
                applyNeFilters();
                syncNeTriangleBadgeState();
            });

            // ── Toolbar filter wiring ──────────────────────────────────────────
            $('#inventory-filter').on('change', function() { inventoryFilter = $(this).val(); applyNeFilters(); });
            $('#n-stock-filter')  .on('change', function() { nStockFilter    = $(this).val(); applyNeFilters(); });
            $('#l30-filter')      .on('change', function() { l30Filter       = $(this).val(); applyNeFilters(); });
            $('#nr-filter')       .on('change', function() { nrFilter        = $(this).val(); applyNeFilters(); });
            $('#status-filter')   .on('change', function() { statusFilter    = $(this).val(); applyNeFilters(); });
            $('#pft-filter')      .on('change', function() { pftFilter       = $(this).val(); applyNeFilters(); });
            $('#roi-filter')      .on('change', function() { roiFilter       = $(this).val(); applyNeFilters(); });
            $('#nroi-filter')     .on('change', function() { nroiFilter      = $(this).val(); applyNeFilters(); });
            $('#npft-filter')     .on('change', function() { npftFilter      = $(this).val(); applyNeFilters(); });
            $('#dil-filter')      .on('change', function() { dilFilter       = $(this).val(); applyNeFilters(); });
            $('#cvr-filter')      .on('change', function() { cvrFilter       = $(this).val(); applyNeFilters(); });
            $('#cvr-trend-filter').on('change', function() { cvrTrendFilter  = $(this).val(); applyNeFilters(); });
            $('#pl30-trend-filter').on('change', function() { pl30TrendFilter = $(this).val(); applyNeFilters(); });

            // ── SPRICE bulk tools (single Price Mode dropdown) ────────────────
            // Prc Mode dropdown (same as /amazon-tabulator-view): Decrease / Increase / Same Price / Target SNROI% / Target SGROI% / Cancel
            function syncSpriceModeBtn() {
                const $btn = $('#sprice-mode-btn');
                $btn.removeClass('btn-primary btn-secondary btn-danger btn-warning btn-success btn-info btn-outline-primary btn-outline-secondary');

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

            // Swap the input panel between %/$ entry (Increase/Decrease) and a flat $ price (Same Price).
            function syncDiscountInputUi() {
                const $input = $('#discount-percentage-input');
                if (targetSnroiModeActive || targetSgroiModeActive) {
                    $('#discount-type-select-wrap').hide();
                    $('#discount-input-label').removeClass('d-none').text('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):');
                    $input.attr('placeholder', 'e.g. 25 (can be negative)').attr('step', '0.01').removeAttr('min').removeAttr('max');
                    $('#apply-discount-btn').text('Apply');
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

            function updateSelectedCount() {
                window.AnalyticsPricePush?.setSelection(selectedSkus);
                const count = selectedSkus.size;
                $('#selected-skus-count').text(`${count} SKU${count !== 1 ? 's' : ''} selected`);
                $('#discount-input-container').toggle(count > 0);
                const editing = decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive;
                $('#discount-percentage-input, #apply-discount-btn').toggle(editing);
                if (!editing) $('#discount-type-select-wrap').hide();
            }

            function updateSelectAllCheckbox() {
                if (!table) return;
                const visible = table.getData('active').filter(r => r.sku);
                if (visible.length === 0) { $('#select-all-checkbox').prop('checked', false); return; }
                const allSelected = visible.every(r => selectedSkus.has(r.sku));
                $('#select-all-checkbox').prop('checked', allSelected);
            }

            function enterMode(which) {
                // Dropdown picks an exact mode; Cancel (or anything else) turns every mode off.
                decreaseModeActive    = (which === 'decrease');
                increaseModeActive    = (which === 'increase');
                samePriceModeActive   = (which === 'same');
                targetSnroiModeActive = (which === 'target_snroi');
                targetSgroiModeActive = (which === 'target_sgroi');

                const anyOn = decreaseModeActive || increaseModeActive || samePriceModeActive
                    || targetSnroiModeActive || targetSgroiModeActive;
                syncSpriceModeBtn();

                const selCol = table.getColumn('_select');
                if (selCol) {
                    if (anyOn) {
                        selCol.show();
                    } else {
                        selCol.hide();
                        selectedSkus.clear();
                    }
                }
                syncDiscountInputUi();
                updateSelectedCount();
                table.redraw(true);
            }

            $(document).on('click', '#newegg-price-pct-dropdown a[data-mode]', function(e) {
                e.preventDefault();
                const mode = $(this).data('mode');
                $('#discount-percentage-input').val('');
                enterMode(mode === 'cancel' ? '' : mode);
            });
            $('#push-all-sprice-btn').on('click', pushAllSpriceVisible);
            $('#discount-type-select').on('change', syncDiscountInputUi);

            // Header "select all" — selects every currently-visible SKU.
            $(document).on('change', '#select-all-checkbox', function() {
                const checked = $(this).prop('checked');
                table.getData('active').forEach(r => {
                    if (!r.sku) return;
                    if (checked) selectedSkus.add(r.sku); else selectedSkus.delete(r.sku);
                });
                table.redraw(true);
                updateSelectedCount();
            });

            // Per-row checkbox.
            $(document).on('change', '.sku-select-checkbox', function() {
                const sku = $(this).attr('data-sku');
                if ($(this).prop('checked')) selectedSkus.add(sku); else selectedSkus.delete(sku);
                updateSelectedCount();
                updateSelectAllCheckbox();
            });

            $('#sugg-amz-prc-btn').on('click', function() {
                if (!table || this.disabled) return;
                if (!selectedSkus.size) {
                    table.getColumn('_select')?.show();
                    showToast('Check SKUs in the left column, then click Sugg Amz Prc again.', 'info');
                    return;
                }
                const updates = [];
                for (const row of table.getRows()) {
                    const d = row.getData();
                    if (!selectedSkus.has(d.sku) || neIsParentRow(d) || neIsClearance(d)) continue;
                    const price = Math.round(neAmzPrice(d) * 100) / 100;
                    if (Number.isFinite(price) && price > 0) updates.push({ sku: d.sku, sprice: price });
                }
                if (!updates.length) {
                    showToast('No selected non-clearance SKUs have a valid Amazon price.', 'warning');
                    return;
                }

                const skipped = selectedSkus.size - updates.length;
                const $btn = $(this);
                const label = $btn.html();
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving…');
                // Copy exact cents without clearing S PRC first, applying retail rounding, or queuing a push.
                saveSpriceUpdates(updates, { clearFirst: false, suggestAmazon: true })
                    .done(function(res) {
                        if (!res || !res.success) return;
                        const saved = res.updated;
                        const failed = updates.length - saved;
                        let message = `Amazon price saved to S PRC for ${saved} SKU(s).`;
                        if (skipped) message += ` ${skipped} skipped (missing A Prc, clearance or unavailable).`;
                        if (failed) message += ` ${failed} not saved. Refresh and check A Prc before retrying.`;
                        showToast(message, failed || skipped ? 'warning' : 'success');
                        updateSummary();
                    })
                    .always(() => $btn.prop('disabled', false).html(label));
            });

            // Apply on click / Enter.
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
            $('#push-newegg-btn').on('click', pushSelectedToNewegg);

            // Compute and apply Increase / Decrease / Same Price to the selected SKUs.
            function applyDiscount() {
                if (!decreaseModeActive && !increaseModeActive && !samePriceModeActive && !targetSnroiModeActive && !targetSgroiModeActive) {
                    showToast('Choose a Price Mode first (Decrease / Increase / Same Price / Target SNROI% / Target SGROI%)', 'error');
                    return;
                }
                const targetModeOn  = targetSnroiModeActive || targetSgroiModeActive;
                const targetLabel   = targetSnroiModeActive ? 'SNROI%' : 'SGROI%';
                const discountType  = $('#discount-type-select').val();
                const rawDiscount   = $('#discount-percentage-input').val();
                const discountValue = parseFloat(String(rawDiscount == null ? '' : rawDiscount).replace(',', '.'));
                if (targetModeOn) {
                    // Negative targets are allowed; just need a finite number.
                    if (String(rawDiscount == null ? '' : rawDiscount).trim() === '' || !isFinite(discountValue)) {
                        showToast('Please enter a valid target % (e.g. 25)', 'error');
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

                if (increaseModeActive) {
                    const $apply = $('#apply-discount-btn');
                    if ($apply.prop('disabled')) return;
                    const updates = [];
                    const selected = selectedSkus.size;
                    for (const row of table.getRows()) {
                        const d = row.getData();
                        if (!selectedSkus.has(d.sku) || neIsParentRow(d) || neIsClearance(d)) continue;
                        const current = Number(d.price);
                        if (!(current > 0)) continue;
                        const delta = discountType === 'percentage' ? current * discountValue / 100 : discountValue;
                        const sprice = roundToRetailPrice(current + delta);
                        if (Number.isFinite(sprice) && sprice > current) updates.push({ sku: d.sku, sprice, from_price: current });
                    }
                    if (!updates.length) {
                        showToast('No eligible Newegg prices to increase. Check price, clearance and increase amount.', 'warning');
                        return;
                    }
                    // No wipe or rule caps. Paint only prices the server verified against the listing.
                    $apply.prop('disabled', true);
                    saveSpriceUpdates(updates, { clearFirst: false, increase: true })
                        .done(function(res) {
                            if (!res?.success) return;
                            const skipped = selected - res.updated;
                            showToast(`Increase saved for ${res.updated} SKU(s) based on Newegg Price.`
                                + (skipped ? ` ${skipped} skipped or not saved.` : ''), skipped ? 'warning' : 'success');
                            if (res.updated) $('#discount-percentage-input').val('');
                            updateSummary();
                        })
                        .always(() => $apply.prop('disabled', false));
                    return;
                }

                let updatedCount = 0;
                let skippedCount = 0;
                const updates = [];

                selectedSkus.forEach(sku => {
                    const rows = table.searchRows('sku', '=', sku);
                    if (rows.length === 0) return;
                    const row = rows[0];
                    const d   = row.getData();
                    const currentPrice = parseFloat(d.price) || 0;

                    if (targetModeOn) {
                        // Exact cents (no .99 rounding) so SGROI% / SNROI% lands on the target; saved like Same Price.
                        const exactPrice = nePriceForTargetRoi(d, discountValue);
                        if (!(exactPrice > 0)) { skippedCount++; return; }
                        const tFactor = neRowFactor(d);
                        const tLp     = parseFloat(d.lp)   || 0;
                        const tShip   = parseFloat(d.ship) || 0;
                        const tProfit = (exactPrice * tFactor) - tLp - tShip;
                        row.update({
                            sprice: exactPrice,
                            spft: Math.round((tProfit / exactPrice) * 100 * 10) / 10,
                            sroi: tLp > 0 ? Math.round((tProfit / tLp) * 100) : 0
                        });
                        updates.push({ sku: sku, sprice: exactPrice });
                        updatedCount++;
                        return;
                    }

                    // %/$ modes need a positive Newegg price to compute against;
                    // Same Price mode works regardless of current Newegg price.
                    if (!samePriceModeActive && !(currentPrice > 0)) return;

                    let newSprice;
                    if (samePriceModeActive) {
                        newSprice = discountValue;
                    } else if (discountType === 'percentage') {
                        newSprice = currentPrice * (1 - discountValue / 100);
                    } else {
                        newSprice = currentPrice - discountValue;
                    }
                    newSprice = Math.max(0.99, roundToRetailPrice(newSprice));

                    // Optimistic SPFT / SROI using the row's server-provided factor (~0.80 by default).
                    const factor = parseFloat(d.factor) || 0.80;
                    const lp     = parseFloat(d.lp)     || 0;
                    const ship   = parseFloat(d.ship)   || 0;
                    const profit = (newSprice * factor) - lp - ship;
                    const spft   = newSprice > 0 ? Math.round((profit / newSprice) * 100 * 10) / 10 : 0;
                    const sroi   = lp > 0 ? Math.round((profit / lp) * 100) : 0;

                    row.update({ sprice: newSprice, spft: spft, sroi: sroi });
                    updates.push({ sku: sku, sprice: newSprice });
                    updatedCount++;
                });

                if (updates.length > 0) saveSpriceUpdates(updates);

                if (targetModeOn) {
                    const skipNote = skippedCount > 0 ? `, ${skippedCount} skipped (LP missing or not solvable)` : '';
                    showToast(`Target ${targetLabel} ${discountValue}% applied to ${updatedCount} SKU(s)${skipNote}`,
                        updatedCount > 0 ? 'success' : 'error');
                    if (updatedCount > 0) $('#discount-percentage-input').val('');
                    return;
                }

                const action = samePriceModeActive ? 'Same Price' : 'Decrease';
                const suffix = samePriceModeActive ? '' : ' based on Newegg Price';
                showToast(`${action} applied to ${updatedCount} SKU(s)${suffix}`, 'success');
                $('#discount-percentage-input').val('');
            }

            function clearSpriceForSelected() {
                if (selectedSkus.size === 0) { showToast('Please select SKUs first', 'error'); return; }
                if (!confirm(`Clear SPRICE for ${selectedSkus.size} selected SKU(s)?`)) return;

                const updates = [];
                selectedSkus.forEach(sku => {
                    const rows = table.searchRows('sku', '=', sku);
                    if (rows.length === 0) return;
                    rows[0].update({ sprice: null, spft: null, sroi: null });
                    updates.push({ sku: sku, sprice: null });
                });
                if (updates.length > 0) saveSpriceUpdates(updates);
                showToast(`SPRICE cleared for ${updates.length} SKU(s)`, 'success');
            }

            // Newegg's price update endpoint accepts many items per PUT but very
            // large bodies can be rejected by the edge — chunk client-side.
            const PUSH_CHUNK_SIZE = 100;

            // Shared push pipeline: chunks updates, calls /newegg-pricing-push for each
            // chunk sequentially, reconciles per-row Price cells, and summarises in one toast.
            function neMarkPushStatus(sku, status) {
                if (!table || !sku) return;
                table.searchRows('sku', '=', sku).forEach(function(row) {
                    try { row.update({ push_status: status, SPRICE_STATUS: status }); } catch (e) { /* ignore */ }
                });
            }

            function neShownPushPrice(d) {
                const shown = typeof neShownSprice === 'function' ? neShownSprice(d) : 0;
                return shown > 0 ? +shown.toFixed(2) : 0;
            }

            // Same queue as Temu 1 analytics: POST /channel-push-sprice/newegg, then poll.
            // The shown S PRC already includes the Amazon floor, so an Amz row sends A Price.
            function neQueueShownSprice(items) {
                if (!items || !items.length) {
                    showToast('Nothing to push', 'error');
                    return;
                }
                if (window._chPushSpriceLiveAllowed === false) {
                    showToast('Live S PRC push is disabled on this environment', 'error');
                    return;
                }
                if (typeof enqueueChannelPushSprice !== 'function') {
                    pushUpdatesInChunks(items, null);
                    return;
                }
                items.forEach(function(item) { neMarkPushStatus(item.sku, 'queued'); });
                enqueueChannelPushSprice(items, { immediate: true });
            }

            function pushOneNeweggRow(row) {
                const d = row && typeof row.getData === 'function' ? (row.getData() || {}) : {};
                const sku = String(d.sku || '').trim();
                const price = neShownPushPrice(d);
                if (!sku || !(price > 0)) {
                    showToast('No S PRC to push', 'error');
                    return;
                }
                const selected = [];
                if (selectedSkus && selectedSkus.size) {
                    selectedSkus.forEach(function(sel) {
                        const rows = table.searchRows('sku', '=', sel);
                        if (!rows.length) return;
                        const rowData = rows[0].getData() || {};
                        const rowPrice = neShownPushPrice(rowData);
                        if (rowData.sku && rowPrice > 0) {
                            selected.push({ sku: rowData.sku, price: rowPrice });
                        }
                    });
                }
                if (selected.length) {
                    neQueueShownSprice(selected);
                    showToast('Queued S PRC for ' + selected.length + ' selected SKU(s)', 'success');
                    return;
                }
                neQueueShownSprice([{ sku: sku, price: price }]);
            }

            function pushUpdatesInChunks(updates, $btn) {
                if (!updates || updates.length === 0) {
                    showToast('Nothing to push', 'error');
                    return;
                }

                const origHtml = $btn ? $btn.html() : null;
                if ($btn) $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Pushing 0/' + updates.length + '...');

                const chunks = [];
                for (let i = 0; i < updates.length; i += PUSH_CHUNK_SIZE) {
                    chunks.push(updates.slice(i, i + PUSH_CHUNK_SIZE));
                }

                let totalPushed = 0;
                let totalFailed = 0;
                const allFails  = [];
                let done = 0;

                function next(idx) {
                    if (idx >= chunks.length) {
                        if ($btn) $btn.prop('disabled', false).html(origHtml);
                        const msgType = totalFailed > 0 ? (totalPushed > 0 ? 'warning' : 'error') : 'success';
                        showToast(`Newegg push complete: ${totalPushed} ok, ${totalFailed} failed`, msgType);
                        if (allFails.length) {
                            console.warn('Newegg push failures:', allFails);
                            const sample = allFails.slice(0, 3).map(f => `• ${f.sku}: ${f.error}`).join('\n');
                            const more   = allFails.length > 3 ? `\n…and ${allFails.length - 3} more (see console)` : '';
                            showToast(`Failed:\n${sample}${more}`, 'error');
                        }
                        if (typeof updateSummary === 'function') {
                            try { updateSummary(); } catch (e) { /* ignore */ }
                        }
                        return;
                    }

                    chunks[idx].forEach(u => neMarkPushStatus(u.sku, 'queued'));
                    $.ajax({
                        url: "{{ route('newegg.pricing.push') }}",
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        data: { updates: chunks[idx] },
                        success: function(res) {
                            if (!res || (res.success === false && !(res.pushed > 0))) {
                                chunks[idx].forEach(u => {
                                    allFails.push({
                                        sku: u.sku,
                                        error: (res && (res.error || res.message)) || 'Newegg did not confirm the price',
                                    });
                                    neMarkPushStatus(u.sku, 'error');
                                });
                                totalFailed += chunks[idx].length;
                                return;
                            }
                            totalPushed += (res.pushed || 0);
                            totalFailed += (res.failed || 0);
                            (res.results || []).forEach(r => {
                                if (r.success && r.price > 0) {
                                    const rows = table.searchRows('sku', '=', r.sku);
                                    if (rows.length) {
                                        try { rows[0].update({ price: r.price, push_status: 'pushed', SPRICE_STATUS: 'pushed' }); } catch (e) { /* ignore */ }
                                    }
                                } else if (!r.success) {
                                    neMarkPushStatus(r.sku, 'error');
                                }
                            });
                            if (typeof updateSummary === 'function') {
                                try { updateSummary(); } catch (e) { /* ignore */ }
                            }
                            (res.results || []).filter(r => !r.success).forEach(r => allFails.push(r));
                        },
                        error: function(xhr) {
                            const r = xhr.responseJSON || {};
                            // Whole chunk failed (e.g. Cloudflare 502). Count each row as failed.
                            chunks[idx].forEach(u => {
                                allFails.push({
                                    sku: u.sku, error: (r.error || `HTTP ${xhr.status}`)
                                });
                                neMarkPushStatus(u.sku, 'error');
                            });
                            totalFailed += chunks[idx].length;
                        },
                        complete: function() {
                            done++;
                            if ($btn) $btn.html(`<i class="fas fa-spinner fa-spin"></i> Pushing ${done * PUSH_CHUNK_SIZE > updates.length ? updates.length : done * PUSH_CHUNK_SIZE}/${updates.length}...`);
                            next(idx + 1);
                        }
                    });
                }

                next(0);
            }

            // Queue each selected SKU's shown S PRC, including the Amazon floor.
            function pushSelectedToNewegg() {
                if (selectedSkus.size === 0) { showToast('Please select SKUs first', 'error'); return; }

                const updates = [];
                const skipped = [];
                selectedSkus.forEach(sku => {
                    const rows = table.searchRows('sku', '=', sku);
                    if (rows.length === 0) return;
                    const d = rows[0].getData();
                    const price = neShownPushPrice(d);
                    if (price <= 0) { skipped.push(sku); return; }
                    updates.push({ sku: sku, price: price });
                });

                if (updates.length === 0) {
                    showToast('No selected SKU has a positive S PRC to push', 'error');
                    return;
                }
                neQueueShownSprice(updates);
                showToast('Queued S PRC for ' + updates.length + ' selected SKU(s)'
                    + (skipped.length ? ' (' + skipped.length + ' skipped)' : ''), 'success');
            }

            // Queue every visible row whose shown S PRC differs from live Price.
            // Same set Temu 1 analytics queues on reload: blue triangle, including Amz.
            function pushAllSpriceVisible() {
                const visible = table.getData('active');
                const updates = [];
                visible.forEach(d => {
                    if (!d.sku || !neHasBlueTriangle(d)) return;
                    const price = neShownPushPrice(d);
                    if (!(price > 0)) return;
                    updates.push({ sku: d.sku, price: price });
                });

                if (updates.length === 0) {
                    showToast('No visible row has an S PRC that differs from Price', 'error');
                    return;
                }
                neQueueShownSprice(updates);
                showToast('Queued S PRC for ' + updates.length + ' SKU(s)', 'success');
            }

            // Bulk save through one HTTP request (mirrors reverb-save-sprice pattern).
            function saveSpriceUpdates(updates, opts) {
                opts = opts || {};
                if (typeof chPromoBatchClearThenSave === 'function' && opts.clearFirst !== false) {
                    chPromoBatchClearThenSave(updates, function(next) {
                        saveSpriceUpdates(next, Object.assign({}, opts, { clearFirst: false }));
                    }, {
                        paint: true,
                        wipeFn: function(zeros) {
                            return $.ajax({
                                url: "{{ route('newegg.pricing.save.sprice.bulk') }}",
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                                contentType: 'application/json',
                                data: JSON.stringify({ updates: zeros })
                            });
                        }
                    });
                    return;
                }
                return $.ajax({
                    url: "{{ route('newegg.pricing.save.sprice.bulk') }}",
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    contentType: 'application/json',
                    data: JSON.stringify({ updates, suggest_amazon: !!opts.suggestAmazon, increase: !!opts.increase }),
                    success: function(res) {
                        if (!res || !res.success) {
                            showToast(res?.error || 'Failed to save SPRICE updates', 'error');
                            return;
                        }
                        // Reconcile each row with the server's authoritative SPFT/SROI/SPRICE.
                        const rows = new Map(table.getRows().map(row => [row.getData().sku, row]));
                        (res.results || []).forEach(r => {
                            const row = rows.get(r.sku);
                            if (!row) return;
                            const patch = { SPRICE: r.sprice, sprice: r.sprice, spft: r.spft, sroi: r.sroi, increase_sprice: r.increase_sprice ?? null };
                            if (opts.suggestAmazon || opts.increase) Object.assign(patch, {
                                push_status: 'saved', SPRICE_STATUS: 'saved', SPRICE_ERROR: null,
                            });
                            row.update(patch);
                            if (opts.suggestAmazon || opts.increase) row.reformat();
                        });
                        if (res.errors && res.errors.length) {
                            console.warn('Newegg SPRICE bulk save partial errors:', res.errors);
                        }
                    },
                    error: function(xhr) {
                        const msg = (xhr.responseJSON && xhr.responseJSON.error) || 'Error saving SPRICE updates';
                        showToast(msg, 'error');
                    }
                });
            }

            // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only, never a push.
            // NPFT% / NROI% are what the NPFT% / NROI% columns show (neLivePriceMetrics: GPFT / GROI, Newegg has no ads).
            const chRuleAdapter = {
                table: () => table,
                sku: d => d && d.sku,
                isParent: d => neIsParentRow(d),
                inv: d => parseFloat(d && (d.inv != null ? d.inv : d.INV)) || 0,
                price: d => parseFloat(d && d.price) || 0,
                l30: d => parseFloat(d && d.ovl30) || 0, // DIL% column = OVL30 / INV
                cvr: d => { const v = neCvrValue(d); return isFinite(v) ? v : 0; },
                npft: d => { const m = neLivePriceMetrics(d); return (m.gpft !== null && isFinite(m.gpft)) ? m.gpft : 0; },
                nroi: d => { const m = neLivePriceMetrics(d); return (m.groi !== null && isFinite(m.groi)) ? m.groi : 0; },
                sold: d => parseFloat(d && d.l30) || 0,
                trend: d => { const t = neCvrTrend(d); return t === 'flat' ? 'equal' : t; },
                save: (sku, price, row) => new Promise(function(resolve, reject) {
                    const rd = row ? row.getData() : null;
                    const live = rd ? (Math.round((Number(rd.price) || 0) * 100) / 100) : 0;
                    // Above the live Newegg price = the page's Increase mode (no rule caps, from_price check, increase flag).
                    // Below it = the page's Decrease mode (LMP / Std caps, A Price floor).
                    const isInc = live > 0 && Number(price) > live + 0.004;
                    let item;
                    if (isInc) {
                        item = { sku: sku, sprice: Math.round(Number(price) * 100) / 100, from_price: live };
                    } else {
                        const capped = rd
                            ? ((typeof chPromoFinalSpriceToSave === 'function') ? chPromoFinalSpriceToSave(rd, price) : neApplyAmzFloor(rd, price))
                            : price;
                        item = { sku: sku, sprice: capped };
                    }
                    if (!(Number(item.sprice) > 0)) { reject(new Error('A positive S PRC is required')); return; }
                    $.ajax({
                        url: "{{ route('newegg.pricing.save.sprice.bulk') }}",
                        method: 'POST',
                        dataType: 'json',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                        contentType: 'application/json',
                        data: JSON.stringify({ updates: [item], suggest_amazon: false, increase: isInc }),
                        success: function(res) {
                            const errs = (res && Array.isArray(res.errors)) ? res.errors : [];
                            const results = (res && Array.isArray(res.results)) ? res.results : [];
                            const hit = results.find(function(r) { return r && r.sku === sku; }) || results[0];
                            if (!res || !res.success || errs.length || !hit) {
                                const first = errs[0];
                                reject(new Error(first ? (first.error || String(first)) : ((res && res.error) || 'save failed')));
                                return;
                            }
                            resolve({ _chRuleResult: hit, _chRuleIncrease: isInc, _chRulePrice: item.sprice });
                        },
                        error: function(xhr) { reject({ error: true, xhr: xhr }); }
                    });
                }),
                applySaved: (row, sku, price, response) => {
                    // Same reconcile as saveSpriceUpdates: the server's authoritative SPRICE / SPFT / SROI.
                    const r = (response && response._chRuleResult) || {};
                    const sp = (r.sprice != null) ? r.sprice : ((response && response._chRulePrice) || price);
                    const patch = { SPRICE: sp, sprice: sp, spft: r.spft, sroi: r.sroi, increase_sprice: r.increase_sprice ?? null };
                    if (response && response._chRuleIncrease) Object.assign(patch, { push_status: 'saved', SPRICE_STATUS: 'saved', SPRICE_ERROR: null });
                    row.update(patch);
                    try { row.reformat(); } catch (e) { /* ignore */ }
                },
                toast: (type, message) => showToast(message, type)
            };
            @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'newegg', 'amzRuleMode' => 'dec'])
            @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'newegg', 'amzRuleMode' => 'inc'])

            function updateSummary() {
                const data = table.getData("active");
                let totalL30 = 0;
                let totalViews = 0;
                let totalPftAmt = 0, totalSalesAmt = 0, totalCogsAmt = 0;

                data.forEach(row => {
                    if (!row.sku) return;
                    const l30 = parseInt(row.l30) || 0;
                    totalL30 += l30;
                    totalViews += parseInt(row.views) || 0;
                    const price = parseFloat(row.price);
                    if (!isNaN(price) && price > 0) {
                        const pftEach = parseFloat(row.pft) || 0;
                        const lp = parseFloat(row.lp) || 0;
                        totalPftAmt += pftEach * l30;
                        totalSalesAmt += price * l30;
                        totalCogsAmt += lp * l30;
                    }
                });

                const pftPct = totalSalesAmt > 0 ? (totalPftAmt / totalSalesAmt) * 100 : 0;
                const roiPct = totalCogsAmt > 0 ? (totalPftAmt / totalCogsAmt) * 100 : 0;
                const avgCvr = totalViews > 0 ? (totalL30 / totalViews) * 100 : 0;

                $('#total-sales-amt-badge').text('Sales: $' + totalSalesAmt.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 }));
                $('#avg-gpft-badge').text('GPFT: ' + Math.round(pftPct) + '%');
                $('#total-l30-badge').text('L30: ' + totalL30.toLocaleString());
                $('#total-views-badge').text('Views: ' + totalViews.toLocaleString());
                $('#avg-cvr-badge').text('CVR: ' + avgCvr.toFixed(1) + '%');
                $('#roi-percent-badge').text('ROI%: ' + Math.round(roiPct) + '%');
                // Newegg has no ad spend, so net = gross.
                $('#avg-npft-badge').text('NPFT: ' + Math.round(pftPct) + '%');
                $('#nroi-percent-badge').text('NROI: ' + Math.round(roiPct) + '%');

                // Sold counted over full dataset (stable regardless of active filter).
                let zeroSold = 0, moreSold = 0;
                table.getData().forEach(row => {
                    if (!row.sku) return;
                    const l30 = parseInt(row.l30) || 0;
                    if (l30 === 0) zeroSold++;
                    else moreSold++;
                });
                $('#zero-sold-count-badge').text('0 Sold: ' + zeroSold.toLocaleString());
                $('#more-sold-count-badge').text('> 0 Sold: ' + moreSold.toLocaleString());
                let blueTriangleCount = 0;
                let amzTriangleCount = 0;
                table.getData().forEach(function(row) {
                    if (neHasBlueTriangle(row)) blueTriangleCount++;
                    if (neHasAmzFloor(row)) amzTriangleCount++;
                });
                $('#newegg-blue-triangle-badge').html(
                    '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
                );
                $('#newegg-amz-triangle-badge').text('Amz ' + amzTriangleCount.toLocaleString());
                if (typeof syncNeTriangleBadgeState === 'function') syncNeTriangleBadgeState();
            
                if (window.AnalyticsDilBadge) {
                    var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                        : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                        : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                        : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                    AnalyticsDilBadge.paintFromRows(__dilRows);
                }
            }

            const COL_URL = '/newegg-pricing-column-visibility';

            function buildColumnDropdown() {
                if (window.AnalyticsColVis) {
                    window.AnalyticsColVis.install({
                        getTable: function() { return table; },
                        menuId: 'column-dropdown-menu',
                        storageKey: 'newegg_col_cats_v1',
                        skipFields: ['_select'],
                        onSave: function() {
                            if (typeof saveColumnVisibilityToServer === 'function') saveColumnVisibilityToServer();
                        }
                    });
                    window.AnalyticsColVis.rebuild();
                    return;
                }
                const menu = document.getElementById("column-dropdown-menu");
                menu.innerHTML = '';
                fetch(COL_URL, { headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' } })
                    .then(r => r.json())
                    .then(savedVisibility => {
                        table.getColumns().forEach(col => {
                            const def = col.getDefinition();
                            if (!def.field) return;
                            // Internal toolbar columns (selection checkbox) are not user-toggleable.
                            if (def.field === '_select') return;
                            const li = document.createElement("li");
                            const label = document.createElement("label");
                            label.style.cssText = "display:block;padding:5px 10px;cursor:pointer;";
                            const checkbox = document.createElement("input");
                            checkbox.type = "checkbox";
                            checkbox.value = def.field;
                            checkbox.checked = savedVisibility[def.field] !== false;
                            checkbox.style.marginRight = "8px";
                            label.appendChild(checkbox);
                            label.appendChild(document.createTextNode(def.title));
                            li.appendChild(label);
                            menu.appendChild(li);
                        });
                    });
            }

            function saveColumnVisibilityToServer() {
                const visibility = {};
                table.getColumns().forEach(col => {
                    const def = col.getDefinition();
                    // _select is controlled by the toolbar mode buttons, not user preference.
                    if (!def.field || def.field === '_select') return;
                    visibility[def.field] = col.isVisible();
                });
                fetch(COL_URL, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: JSON.stringify({ visibility })
                });
            }

            function applyColumnVisibilityFromServer() {
                fetch(COL_URL, { headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' } })
                    .then(r => r.json())
                    .then(savedVisibility => {
                        table.getColumns().forEach(col => {
                            const def = col.getDefinition();
                            if (!def.field) return;
                            if (def.field === '_select') return; // toolbar-controlled
                            if (savedVisibility[def.field] === false) col.hide();
                        });
                    });
            }

            table.on('tableBuilt', function() {
                applyColumnVisibilityFromServer();
                buildColumnDropdown();
            });
            table.on('dataLoaded', function(data) {
                if (!allTableData.length && Array.isArray(data)) allTableData = data;
                if (typeof ebayScheduleSprcDilAutoApply === 'function') {
                    ebayScheduleSprcDilAutoApply();
                }
                const searchOn = !!($('#sku-search').val() || '').trim();
                const filtered = searchOn
                    || inventoryFilter !== 'all' || nStockFilter !== 'all' || l30Filter !== 'all'
                    || nrFilter !== 'all' || statusFilter !== 'all' || pftFilter !== 'all'
                    || roiFilter !== 'all' || dilFilter !== 'all' || cvrFilter !== 'all'
                    || cvrTrendFilter !== 'all' || pl30TrendFilter !== 'all'
                    || neZeroSoldActive || neMoreSoldActive
                    || blueTriangleFilterActive || amzTriangleFilterActive;
                if (filtered) applyNeFilters({ keepView: true });
                updateSummary();
            });
            table.on('dataProcessed', updateSummary);
            table.on('dataFiltered', function() { updateSummary(); updateSelectAllCheckbox(); });
            table.on('renderComplete', updateSelectAllCheckbox);

            document.getElementById("column-dropdown-menu").addEventListener("change", function(e) {
                if (e.target.type === 'checkbox') {
                    const col = table.getColumn(e.target.value);
                    if (e.target.checked) col.show(); else col.hide();
                    saveColumnVisibilityToServer();
                }
            });

            document.getElementById("show-all-columns-btn").addEventListener("click", function() {
                table.getColumns().forEach(col => {
                    const def = col.getDefinition();
                    if (def.field === '_select') return; // toolbar-controlled, leave hidden
                    col.show();
                });
                buildColumnDropdown();
                saveColumnVisibilityToServer();
            });

            $('#export-btn').on('click', function() {
                table.download("csv", "newegg_pricing.csv");
            });

            function applyViewsUploadToTable(viewsRows) {
                if (!table) return;
                const list = Array.isArray(viewsRows) ? viewsRows : [];
                const byExact = {};
                const byNorm = {};
                const byItem = {};
                list.forEach(function(v) {
                    if (!v) return;
                    const exact = neSkuKeyExact(v.seller_part_number);
                    const norm = neSkuKeyNorm(v.seller_part_number);
                    const item = String(v.item_number || '').trim().toUpperCase();
                    if (exact) byExact[exact] = v;
                    if (norm) byNorm[norm] = v;
                    if (item) byItem[item] = v;
                });
                const blocked = typeof table.blockRedraw === 'function';
                if (blocked) table.blockRedraw();
                try {
                    table.getRows().forEach(function(row) {
                        const d = row.getData() || {};
                        const exact = neSkuKeyExact(d.sku);
                        const norm = neSkuKeyNorm(d.sku);
                        const item = String(d.newegg_item_number || '').trim().toUpperCase();
                        const hit = (exact && byExact[exact]) || (norm && byNorm[norm]) || (item && byItem[item]) || null;
                        const views = hit ? (parseInt(hit.views, 10) || 0) : 0;
                        const sessions = hit ? (parseInt(hit.sessions, 10) || 0) : 0;
                        const l30 = parseInt(d.l30, 10) || 0;
                        const cvr = views > 0 ? Math.round((l30 / views) * 10000) / 100 : 0;
                        const l60 = parseInt(d.l60, 10) || 0;
                        const cvr60 = views > 0 ? Math.round((l60 / views) * 10000) / 100 : null;
                        if ((parseInt(d.views, 10) || 0) === views
                            && (parseFloat(d.cvr) || 0) === cvr
                            && (d.cvr_60 == null ? null : parseFloat(d.cvr_60)) === cvr60) return;
                        row.update({ views: views, sessions: sessions, cvr: cvr, cvr_60: cvr60 });
                    });
                } finally {
                    if (blocked) table.restoreRedraw();
                }
                if (typeof updateSummary === 'function') updateSummary();
            }

            function uploadNeweggViewsSheet() {
                const form = document.getElementById('uploadViewsForm');
                if (!form) return;
                const fileInput = form.querySelector('input[name="views_file"]');
                if (!fileInput || !fileInput.files || !fileInput.files.length) {
                    showToast('Choose a Views sheet first', 'error');
                    return;
                }
                const formData = new FormData(form);
                const $btn = $('#upload-views-submit-btn');
                const original = $btn.html();
                $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin me-1"></i>Uploading...');
                $.ajax({
                    url: $(form).attr('action'),
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    success: function(res) {
                        showToast(res.success || 'Views uploaded.', 'success');
                        $('#uploadViewsModal').modal('hide');
                        form.reset();
                        applyViewsUploadToTable(res && res.views);
                    },
                    error: function(xhr) {
                        const msg = (xhr.responseJSON && xhr.responseJSON.error) || 'Error uploading Views sheet';
                        showToast(msg, 'error');
                    },
                    complete: function() {
                        $btn.prop('disabled', false).html(original);
                    }
                });
            }

            const uploadViewsForm = document.getElementById('uploadViewsForm');
            if (uploadViewsForm) {
                uploadViewsForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    uploadNeweggViewsSheet();
                }, true);
            }
            $('#upload-views-submit-btn').on('click', function(e) {
                e.preventDefault();
                uploadNeweggViewsSheet();
            });

            // LMP column: View N / + Add
            $(document).on('click', '.view-ne-lmp-competitors', function(e) {
                e.preventDefault();
                const sku = $(this).attr('data-sku') || $(this).data('sku');
                if (!sku) return;
                let linkedSkus = [];
                const rawLinked = $(this).attr('data-linked-skus');
                if (rawLinked) {
                    try { linkedSkus = JSON.parse(rawLinked) || []; } catch (err) { linkedSkus = []; }
                }
                if (!Array.isArray(linkedSkus)) linkedSkus = [];
                neLoadCompetitorsModal(sku, linkedSkus);
            });

            function saveNeLmpCompetitor() {
                const editId = neEditCompetitorId || $('#neEditCompId').val();
                const isEdit = !!editId;
                const payload = {
                    product_id: $('#neAddCompProductId').val().trim(),
                    price: parseFloat($('#neAddCompPrice').val()) || 0,
                    shipping_cost: parseFloat($('#neAddCompShip').val()) || 0,
                    product_title: $('#neAddCompTitle').val().trim() || null,
                    product_link: $('#neAddCompLink').val().trim() || null,
                    marketplace: 'newegg',
                    _token: '{{ csrf_token() }}',
                };
                if (!isEdit) {
                    payload.sku = $('#neAddCompSku').val();
                } else {
                    payload.id = editId;
                }
                if (!payload.product_id || !payload.price) {
                    alert('Item # and Price are required.');
                    return;
                }
                const $btn = $('#neCompSubmitBtn');
                const orig = $btn.html();
                $btn.prop('disabled', true);
                $.ajax({
                    url: isEdit
                        ? '{{ route('newegg.competitors.update') }}'
                        : '{{ route('newegg.competitors.add') }}',
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    data: payload,
                    success: function(resp) {
                        if (resp.success) {
                            neResetCompetitorForm(neCurrentLmpSku);
                            neLoadCompetitorsModal(neCurrentLmpSku, neCurrentLinkedLmpSkus);
                        } else {
                            alert(resp.error || (isEdit ? 'Failed to update competitor' : 'Failed to add competitor'));
                        }
                    },
                    error: function(xhr) {
                        const msg = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message))
                            || (isEdit ? 'Failed to update competitor' : 'Failed to add competitor');
                        alert(msg);
                    },
                    complete: function() {
                        $btn.prop('disabled', false).html(orig);
                    }
                });
            }

            const neAddForm = document.getElementById('neAddCompetitorForm');
            if (neAddForm) {
                neAddForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    saveNeLmpCompetitor();
                }, true);
            }
            $('#neCompSubmitBtn').on('click', function(e) {
                e.preventDefault();
                saveNeLmpCompetitor();
            });

            $('#neCompClearBtn').on('click', function() {
                neResetCompetitorForm(neCurrentLmpSku);
            });

            $(document).on('click', '.ne-edit-lmp-btn', function() {
                const $btn = $(this);
                neEnterEditCompetitorMode({
                    id: $btn.data('id'),
                    sku: $btn.attr('data-sku') || $btn.data('sku') || neCurrentLmpSku,
                    product_id: $btn.attr('data-product-id') || $btn.data('product-id') || '',
                    price: $btn.data('price'),
                    shipping_cost: $btn.data('shipping'),
                    product_title: $btn.attr('data-title') || '',
                    product_link: $btn.attr('data-link') || '',
                });
            });

            $(document).on('click', '.ne-delete-lmp-btn', function() {
                const id = $(this).data('id');
                if (!id) return;
                if (!confirm('Delete this competitor mapping?')) return;
                $.ajax({
                    url: '{{ route('newegg.competitors.delete') }}',
                    method: 'POST',
                    data: { id: id, _token: '{{ csrf_token() }}' },
                    success: function(resp) {
                        if (resp.success) {
                            neResetCompetitorForm(neCurrentLmpSku);
                            neLoadCompetitorsModal(neCurrentLmpSku, neCurrentLinkedLmpSkus);
                        } else {
                            alert(resp.error || 'Failed to delete');
                        }
                    },
                    error: function(xhr) {
                        const msg = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || 'Failed to delete';
                        alert(msg);
                    }
                });
            });
        });
    </script>
@endsection
