@extends('layouts.vertical', ['title' => 'Macys - Analytics', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }
        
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

        /* Sku Link LMP badges (same as amazon/reverb tabulator) */
        .linked-sku-badge-wrap .sku-link-lmp-remove {
            font-size: 0.55rem;
            margin-left: 4px;
            opacity: 0.7;
        }
        .linked-sku-badge-wrap .sku-link-lmp-remove:hover {
            opacity: 1;
        }
        .sku-link-lmp-suggestion-item {
            cursor: pointer;
        }
        .sku-link-lmp-suggestion-item .form-check-input {
            margin-top: 0.2rem;
        }
        .sku-link-lmp-selected-chip {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #e7f1ff;
            border: 1px solid #b6d4fe;
            border-radius: 999px;
            padding: 2px 8px;
            margin: 0 4px 4px 0;
            font-size: 12px;
        }
        .sku-link-lmp-selected-chip button {
            border: 0;
            background: transparent;
            line-height: 1;
            padding: 0 2px;
            cursor: pointer;
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'macys'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'macys'])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'css'])
        .sprice-lmp-alert {
            color: #dc3545;
            font-size: 11px;
            line-height: 1;
            margin-left: 4px;
            cursor: help;
        }
        .macys-sprice-cap-lbl {
            color: #fd7e14;
            font-weight: 800;
            font-size: 10px;
            line-height: 1;
            margin-left: 3px;
            cursor: help;
        }
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Macys - Analytics',
        'sub_title' => '',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <!-- Summary Stats + filters (single wrapping row) -->
                <div id="summary-stats" class="d-flex align-items-center flex-wrap gap-1">
                    <div id="analytics-cards">
                        <x-analytics-card title="L30 · Sales & Profit">
                            <span class="badge bg-success fs-6 p-2" id="total-pft-amt-badge" style="color: black; font-weight: bold; display: none;">PFT: $0</span>
                            <span class="badge bg-primary fs-6 p-2" id="total-sales-amt-badge" style="color: black; font-weight: bold;">Sales: $0</span>
                            <span class="badge bg-info fs-6 p-2" id="avg-gpft-badge" style="color: black; font-weight: bold;" title="GPFT% from visible rows (same aggregate as /macys/daily-sales).">GPFT: 0%</span>
                            <span class="badge bg-secondary fs-6 p-2" id="roi-percent-badge" style="color: white; font-weight: bold;" title="GROI% / ROI% from visible rows.">GROI: 0%</span>
                        </x-analytics-card>
                        <x-analytics-card title="Listing & Sold">
                            <span class="badge bg-warning fs-6 p-2" id="avg-price-badge" style="color: black; font-weight: bold; display: none;">Price: $0</span>
                            <span class="badge bg-danger fs-6 p-2" id="zero-sold-count-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter 0 sold items">0 Sold: 0</span>
                            <span class="badge fs-6 p-2" id="more-sold-count-badge" style="background-color: #28a745; color: white; font-weight: bold; cursor: pointer;" title="Click to filter items with sales">&gt; 0 Sold: 0</span>
                            @include('partials.analytics-dil-badge', ['dilChannel' => 'macys'])
                            <span class="badge bg-danger fs-6 p-2" id="missing-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter missing prices">Miss: 0</span>
                        </x-analytics-card>
                        <x-analytics-card title="Amazon Comparison">
                            <span class="badge fs-6 p-2" id="macys-amz-cap-badge"
                                style="background-color:#fd7e14;color:#fff;font-weight:700;cursor:pointer;"
                                title="S PRC raised to Amazon. Click to show only Amz rows."
                                aria-label="S PRC raised to Amazon">Amz 0</span>
                            <span class="badge bg-danger fs-6 p-2" id="less-amz-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter prices less than Amz">&lt; Amz: 0</span>
                            <span class="badge fs-6 p-2" id="more-amz-badge" style="background-color: #28a745; color: white; font-weight: bold; cursor: pointer;" title="Click to filter prices greater than Amz">&gt; Amz: 0</span>
                        </x-analytics-card>
                        <x-analytics-card title="Price & LMP Alerts">
                            @include('partials.channel-clearance-badge', ['chClrPart' => 'badge', 'chClrBadgeId' => 'macys-clearance-badge'])
                            @include('partials.lmp-missing-badge', ['lmpBadgeId' => 'macys-lmp-missing-badge', 'lmpChannelKey' => 'macys'])
                            @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'macys-price-gt-lmp-badge', 'pglChannelKey' => 'macys', 'pglPriceField' => 'MC Price'])
                            @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'macys-price-lt80-lmp-badge', 'pltChannelKey' => 'macys', 'pltPriceField' => 'MC Price'])
                            <span class="badge fs-6 p-2" id="macys-blue-triangle-badge"
                                style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                title="Blue triangle: S PRC ≠ MC Price (INV &gt; 0, including NR). Click to show only those rows. Click again to clear.">
                                <i class="fas fa-exclamation-triangle"></i> 0</span>
                            <x-analytics-push-price />
                        </x-analytics-card>
                    </div>

                    <select id="inventory-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">All INV</option>
                        <option value="zero">INV = 0</option>
                        <option value="more" selected>INV &gt; 0</option>
                    </select>

                    <select id="nrl-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">Status</option>
                        <option value="REQ" selected>REQ</option>
                        <option value="NR">NR</option>
                    </select>

                    <select id="gpft-filter" class="form-select form-select-sm"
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

                    {{-- Sold dropdown (mirrors Amazon tabulator + /doba + /shopify-b2c-pricing).
                         Backed by `MC L30`:
                           all  → no filter
                           sold → MC L30 > 0
                           zero → MC L30 = 0
                         The dropdown is the single source of truth — the existing
                         #zero-sold-count-badge / #more-sold-count-badge click handlers
                         just write into this dropdown so badges + dropdown can never disagree. --}}
                    <select id="sold-filter" class="form-select form-select-sm"
                            style="width: auto; display: inline-block;"
                            title="Filter by MC L30 sold quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>

                    <select id="l30-trend-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;"
                        title="MC L30 arrow: Up = MC L30 &gt; MC L60 Sold, Down = MC L30 &lt; MC L60 Sold, Equal = same">
                        <option value="all" selected>MC L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>
                    <select id="pl30-trend-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;"
                        title="PMC L30 arrow: Up = PMC L30 &gt; MC L30, Down = PMC L30 &lt; MC L30, Equal = same">
                        <option value="all" selected>PMC L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>
                    <select id="roi-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">ROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-75">40–75%</option>
                        <option value="75-125">75–125%</option>
                        <option value="gt125">125%+</option>
                    </select>

                    <select id="nroi-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by NROI% band (same bands as the NROI% colours; Macys has no Ads%, so NROI = GROI)">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>

                    <select id="npft-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by NPFT% band (same bands as the NPFT% colours; Macys has no Ads%, so NPFT = GPFT)">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>

                    <select id="dil-filter" class="form-select form-select-sm"
                        style="width: 90px; display: inline-block;">
                        <option value="all">DIL%</option>
                        <option value="red">Red (&lt;25%)</option>
                        <option value="green">Green (25-50%)</option>
                        <option value="pink">Pink (50%+)</option>
                    </select>

                    <!-- Column Visibility Dropdown -->
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" aria-expanded="false"
                            title="Columns">
                            <i class="fa fa-eye"></i>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu"
                            style="max-height: 400px; overflow-y: auto;">
                            <!-- Columns will be populated by JavaScript -->
                        </ul>
                    </div>

                    <button id="export-btn" class="btn btn-sm btn-info" title="Export CSV">
                        <i class="fas fa-file-excel"></i>
                    </button>
                    {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view) --}}
                    <div class="btn-group">
                        <button type="button" id="macys-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                            <i class="fas fa-percent"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" id="macys-price-pct-dropdown">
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
                    <button id="sugg-amz-prc-btn" class="btn btn-sm btn-info" title="Sugg Amz Prc: set S PRC to the Amazon price for the ticked SKUs (use the left checkbox column)" aria-label="Sugg Amz Prc"><i class="fas fa-copy"></i> Sugg Amz Prc</button>
                    <button id="clear-sprice-btn" class="btn btn-sm btn-danger" title="Clear SPRICE for selected SKUs (use the left checkbox column)" aria-label="Clear SPRICE"><i class="fas fa-eraser"></i></button>
                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'macys'])
                    @include('partials.mirakl-zero-sold-automation', ['zsPart' => 'button', 'zsChannel' => 'macys'])
                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'macys'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'macys', 'amzRuleMode' => 'dec'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'macys', 'amzRuleMode' => 'inc'])
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <!-- Prc Mode apply bar (hidden until a mode is picked) -->
                <div id="discount-input-container" class="px-2 py-2 bg-light border-bottom" style="display: none;">
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <span id="macys-discount-type-block">
                            <label class="mb-0 fw-bold me-1" for="discount-type-select">Type:</label>
                            <select id="discount-type-select" class="form-select form-select-sm" style="width: 130px; display: inline-block;">
                                <option value="percentage">Percent (%)</option>
                                <option value="value">Value ($)</option>
                            </select>
                        </span>
                        <label class="mb-0 fw-bold" id="discount-input-label" for="discount-percentage-input">Value:</label>
                        <input type="number" id="discount-percentage-input" class="form-control form-control-sm"
                            placeholder="Enter percentage" step="0.01" min="0"
                            style="width: 170px; display: inline-block;">
                        <button type="button" id="apply-discount-btn" class="btn btn-sm btn-primary">
                            <i class="fas fa-check"></i> Apply
                        </button>
                        <span id="selected-skus-count" class="text-muted ms-2">0 SKUs selected</span>
                    </div>
                </div>
                <div id="macys-table-wrapper" style="height: calc(100vh - 160px); display: flex; flex-direction: column;">
                    <!-- SKU & Parent Search -->
                    <div class="px-2 py-1 bg-light border-bottom d-flex flex-wrap gap-2 align-items-center">
                        <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Search Parent..." style="max-width: 220px;">
                        <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search SKU..." style="max-width: 220px;">
                    </div>
                    <!-- Table body -->
                    <div id="macys-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- LMP Competitors Modal (MacySkuCompetitor source) -->
    <div class="modal fade" id="lmpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fa fa-shopping-cart"></i> Macy's Competitors for SKU: <span id="lmpSku"></span>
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
                                        <label class="form-label">Macy Item ID *</label>
                                        <input type="text" class="form-control" id="addCompItemId" name="item_id"
                                            required placeholder="e.g., product id">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Price *</label>
                                        <input type="number" class="form-control" id="addCompPrice" name="price"
                                            step="0.01" min="0" required placeholder="0.00">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Shipping</label>
                                        <input type="number" class="form-control" id="addCompShipping"
                                            name="shipping_cost" step="0.01" min="0" placeholder="0.00">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Product Link</label>
                                        <input type="url" class="form-control" id="addCompLink" name="product_link"
                                            placeholder="https://www.macys.com/shop/product/...">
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
                                        <input type="text" class="form-control" id="addCompTitle"
                                            name="product_title" placeholder="Product title">
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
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
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'macys'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'macys'])
    @include('partials.mirakl-zero-sold-automation', ['zsPart' => 'modal', 'zsChannel' => 'macys'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'macys', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'macys', 'amzRuleMode' => 'inc'])
@endsection

@section('script-bottom')
    @include('partials.lazy-chart-js')
<script>
    // The SNROI% column here is (S PRC x take-home - Ship - LP) / LP with no Ads%, so the SNROI Cap judges the same number.
    window.CH_PROMO_ADS_FN = function() { return 0; };
    // A clearance SKU is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in both modes; the cell shows the price and a red C.
    window.CH_CLEARANCE_KEEPS_RULES = true;
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'macys'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'macys'])
    @include('partials.mirakl-zero-sold-automation', ['zsPart' => 'script', 'zsChannel' => 'macys'])
    @include('partials.lmp-ignore', ['lmpIgnorePart' => 'script'])
    @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
    @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'macys', 'temuRuleLiveLabel' => 'MC Price'])
    const COLUMN_VIS_KEY = "macys_tabulator_column_visibility";
    let table = null;
    let lmpMissingFilterActive = false;
    let priceGtLmpFilterActive = false;
    let priceLt80LmpFilterActive = false;
    let blueTriangleFilterActive = false;
    let amzCapFilterActive = false;
    let allTableData = []; // Full dataset for ParentExpand
    // Prc Mode dropdown: none active until one is picked (then the checkbox column + apply bar show).
    let decreaseModeActive = false;
    let increaseModeActive = false;
    let samePriceModeActive = false;
    let targetSnroiModeActive = false;
    let targetSgroiModeActive = false;
    let selectedSkus = new Set();
    window.AnalyticsPricePush?.useGrid(selectedSkus, d => macysDisplayedSprice(d));
    // Must match MarketplacePercentage for Macys (and row.percentage from API) — NOT a hardcoded 0.80.
    // Using 0.80 here while GPFT uses 0.75 made SPFT ≠ GPFT when SPRICE === MC Price.
    const MACYS_DEFAULT_MARGIN = {{ number_format(((float) ($macysPercentage ?? 80)) / 100, 4, '.', '') }};

    function isMacysParentRow(row) {
        if (!row) return false;
        if (row.is_parent_summary) return true;
        if (row.Parent && String(row.Parent).startsWith('PARENT')) return true;
        return false;
    }
    function macysRowSpriceForAlert(data) {
        return macysDisplayedSprice(data);
    }
    /** Switch ON = Sprc Dil. */
    function macysDilOn() {
        return typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'dil';
    }
    /** LMP (non-ignored) for the caps and the hover. */
    function macysRowLmp(data) {
        if (window.SpriceLmpCap && typeof SpriceLmpCap.lmpOf === 'function') {
            const n = Number(SpriceLmpCap.lmpOf(data));
            if (n > 0) return Math.round(n * 100) / 100;
        }
        const raw = parseFloat(data && data.lmp_price) || 0;
        return raw > 0 ? Math.round(raw * 100) / 100 : 0;
    }
    /** SGROI at a price: ((price x take-home - LP - Ship) / LP) x 100. null without LP or price. */
    function macysSgroiAtPrice(data, price) {
        const p = parseFloat(price);
        const lp = parseFloat(data && data.LP_productmaster);
        if (!(p > 0) || !(lp > 0)) return null;
        const ship = parseFloat(data.Ship_productmaster) || 0;
        return ((p * getMacysMargin(data) - lp - ship) / lp) * 100;
    }
    /**
     * Sprc Dil switch ON, same as /amazon-tabulator-view:
     *  - Dil price at/above LMP and SNROI at LMP >= 20%: S PRC = LMP x (1 - x%), x by the SKU's Dil band (Sprc Dil modal, LMP cap table).
     *  - Std Prc is the maximum when it is set.
     * The A Price floor (S PRC never below A Price) runs after this, as before.
     */
    function macysCapDilSprice(data, raw) {
        let out = Math.round((parseFloat(raw) || 0) * 100) / 100;
        if (!(out > 0)) return 0;
        const lmp = macysRowLmp(data);
        if (lmp > 0 && out + 0.0001 >= lmp) {
            const sg = macysSgroiAtPrice(data, lmp);
            if (sg === null || sg >= 20) {
                const pct = (typeof window.ebayLmpReducePctForRow === 'function') ? Number(window.ebayLmpReducePctForRow(data)) : 3;
                out = Math.round(lmp * (1 - (isFinite(pct) ? pct : 3) / 100) * 100) / 100;
            }
        }
        const std = parseFloat(data && data.STANDARD_PRICE) || 0;
        if (std > 0 && out > std + 0.0001) out = Math.round(std * 100) / 100;
        return out;
    }
    /** The rule price of the ON switch, with its caps, worked out live. 0 while the rules are loading or the row has none. */
    function macysLiveRuleSprice(data) {
        if (!data || isMacysParentRow(data)) return 0;
        try {
            // Both switches OFF: no rule prices anything, the saved S PRC stays as it is.
            if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'none') return 0;
            // Clearance (Inv days clearance = YES): only the Clearance Target NROI% prices it, in either mode. No Diff, LMP, Std or Amz rule.
            if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) {
                return typeof window.ebayClearancePriceForRow === 'function' ? window.ebayClearancePriceForRow(data) : 0;
            }
            if (macysDilOn()) {
                if (window._ebayDilRulesLoaded !== true) return 0;
                const raw = macysUncappedDil(data);
                if (!(raw > 0)) return 0;
                let out = macysCapDilSprice(data, raw);
                const amz = macysAmazonPriceForRow(data);
                if (amz > 0 && out < amz) out = amz;
                return out;
            }
            if (window.__chStdSettled !== true) return 0;
            if (typeof window.chStdPriceForRow === 'function') {
                const std = Number(window.chStdPriceForRow(data)) || 0;
                if (std > 0) {
                    const f = (typeof chPromoFinalSpriceToSave === 'function') ? Number(chPromoFinalSpriceToSave(data, std)) : std;
                    return f > 0 ? Math.round(f * 100) / 100 : 0;
                }
            }
        } catch (e) { /* rules not loaded yet */ }
        return 0;
    }
    window.macysLiveRuleSprice = macysLiveRuleSprice;
    /**
     * Cell / triangle / SGROI / push: the LIVE rule price with its caps, like Amazon, so a rule change repaints at once.
     * The server saves the same price right after (MacysRuleSpriceApply). Falls back to the saved S PRC while the rules
     * are loading or the row has no rule price.
     */
    function macysDisplayedSprice(data) {
        if (!data || isMacysParentRow(data)) return 0;
        // Prc Mode Apply (Decrease / Increase / Same Price / Target %): the hand-saved S PRC is shown exactly, the rule price does not hide it.
        // A Price floor: S PRC is the higher of the set price and A Price (never below Amazon).
        if (data.sprice_manual) {
            const manual = parseFloat(data.SPRICE != null && data.SPRICE !== '' ? data.SPRICE : data.sprice) || 0;
            if (manual > 0) return macysAmzFloor(data, Math.round(manual * 100) / 100);
        }
        // Cleared with the Clear SPRICE button: stays blank (no rule repaint) until reload or a rule switch.
        if (window.macysSpriceClearedSkus && window.macysSpriceClearedSkus.size > 0
            && window.macysSpriceClearedSkus.has(String(data['(Child) sku'] || '').trim().toUpperCase())) return 0;
        const live = macysLiveRuleSprice(data);
        if (live > 0) return live;
        if (typeof chPromoTableSprice === 'function') {
            const saved = Number(chPromoTableSprice(data)) || 0;
            if (saved > 0) return macysAmzFloor(data, saved);
        }
        const value = parseFloat(data.SPRICE) || 0;
        if (!(value > 0)) return 0;
        return macysAmzFloor(data, Math.round(value * 100) / 100);
    }
    window.macysDisplayedSprice = macysDisplayedSprice;
    /** S PRC = the higher of the price and A Price (A Price when the price is lower). Clearance SKUs keep their own price. */
    function macysAmzFloor(data, price) {
        const p = Math.round((parseFloat(price) || 0) * 100) / 100;
        if (!(p > 0)) return p;
        if (data && typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) return p;
        const amz = macysAmazonPriceForRow(data);
        return (amz > 0 && p + 0.0001 < amz) ? amz : p;
    }
    window.macysAmzFloor = macysAmzFloor;
    function macysAmazonPriceForRow(data) {
        return Math.round((Number(data && (data['A Price'] != null ? data['A Price'] : (data.a_price || data.amazon_price))) || 0) * 100) / 100;
    }
    function macysUncappedDil(data) {
        if (data && !isMacysParentRow(data) && typeof ebayDilGroiMetaForRow === 'function') {
            const meta = ebayDilGroiMetaForRow(data);
            const raw = Number(meta && meta.rawSprc);
            if (raw > 0) return Math.round(raw * 100) / 100;
        }
        if (typeof ebaySprcDilForRow === 'function' && data && !isMacysParentRow(data)) {
            const dil = Number(ebaySprcDilForRow(data));
            if (dil > 0) return Math.round(dil * 100) / 100;
        }
        return 0;
    }
    /** Dil / rule S PRC is below A Price and the shown S PRC was raised to Amazon. */
    function macysHasAmzCap(data) {
        if (isMacysParentRow(data)) return false;
        if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) return false;
        let discounted = macysUncappedDil(data);
        if (discounted > 0 && macysDilOn()) discounted = macysCapDilSprice(data, discounted);
        const amz = macysAmazonPriceForRow(data);
        if (!(discounted > 0) || !(amz > 0) || discounted >= amz - 0.0001) return false;
        const shown = macysRowSpriceForAlert(data);
        return shown > 0 && Math.abs(shown - amz) <= 0.015;
    }
    function macysHasBlueTriangle(data) {
        if (isMacysParentRow(data)) return false;
        if (!(parseFloat(data && data.INV) > 0)) return false;
        const sprice = macysRowSpriceForAlert(data);
        const price = parseFloat(data && data['MC Price']) || 0;
        return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
    }
    window.macysHasBlueTriangle = macysHasBlueTriangle;
    /**
     * Badge counts every INV>0 SKU with S PRC ≠ MC Price, including NR.
     * Default Status=REQ (and Sold / INV=0) would hide those rows, so the click looked empty.
     */
    function macysRevealBlueTriangleRows() {
        const rows = (typeof table !== 'undefined' && table && typeof table.getData === 'function')
            ? (table.getData() || [])
            : [];
        const blues = rows.filter(function(r) { return macysHasBlueTriangle(r); });
        if (!blues.length) return;
        const nrl = $('#nrl-filter').val();
        if (nrl && nrl !== 'all') {
            const hiddenByStatus = blues.some(function(r) {
                return String((r && r.nr_req) || 'REQ') !== nrl;
            });
            if (hiddenByStatus) $('#nrl-filter').val('all');
        }
        if ($('#inventory-filter').val() === 'zero') {
            $('#inventory-filter').val('more');
        }
        const sold = $('#sold-filter').val();
        if (sold === 'sold' && blues.some(function(r) { return !(parseFloat(r['MC L30']) > 0); })) {
            $('#sold-filter').val('all');
        } else if (sold === 'zero' && blues.some(function(r) { return parseFloat(r['MC L30']) > 0; })) {
            $('#sold-filter').val('all');
        }
    }
    // Names the shared rule hover card uses (partials/temu-rule-hover, kind 'macys').
    const macysShownSprice = macysDisplayedSprice;
    function macysAmzPrice(data) { return macysAmazonPriceForRow(data); }

    /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
    function macysDiffCfgNow() {
        const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
        return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
    }
    /** Std Diff % = (Std Prc - MC Price) / MC Price x 100, same as /amazon-tabulator-view. null when either is missing. */
    function macysStdPrcDiffPct(rowData) {
        if (!rowData || isMacysParentRow(rowData)) return null;
        const std = parseFloat(rowData.STANDARD_PRICE) || 0;
        const price = parseFloat(rowData['MC Price']) || 0;
        if (!(std > 0) || !(price > 0)) return null;
        return ((std - price) / price) * 100;
    }
    /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
    function macysRenderStdPrcDiff(el, rowData) {
        const pct = macysStdPrcDiffPct(rowData);
        let html = '';
        let bg = '';
        let color = '';
        if (pct !== null) {
            if (pct > macysDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
    // The Sprc Dil Diff rule reads Std Prc and the live Macy's price from these two columns.
    window.ebayDiffStdPrice = function(d) { return parseFloat(d && d.STANDARD_PRICE) || 0; };
    window.ebayDiffLivePrice = function(d) { return parseFloat(d && d['MC Price']) || 0; };

    /** S GPFT / S GROI from the shown S PRC (no Ads on Macys): same take-home, Ship and LP as the GPFT / GROI columns. */
    /**
     * The S PRC the SPRICE cell actually shows: the rule / saved price, or the live MC Price for rows that were applied,
     * pushed or hand-set when no rule price is available. SGPFT / SNPFT / SNROI must use this same price so they are not blank
     * while SPRICE is filled.
     */
    function macysSpriceForMetrics(rowData) {
        if (!rowData || isMacysParentRow(rowData)) return 0;
        const v = macysDisplayedSprice(rowData);
        if (v > 0) return v;
        const live = parseFloat(rowData['MC Price']) || 0;
        const status = rowData.SPRICE_STATUS;
        if (live > 0 && (rowData.has_custom_sprice || status === 'applied' || status === 'pushed')) return live;
        return 0;
    }
    window.macysSpriceForMetrics = macysSpriceForMetrics;

    function macysSMetrics(rowData) {
        const p = macysSpriceForMetrics(rowData);
        const lp = parseFloat(rowData && rowData.LP_productmaster) || 0;
        const ship = parseFloat(rowData && rowData.Ship_productmaster) || 0;
        if (!(p > 0)) return { sgpft: null, sroi: null };
        const gross = p * getMacysMargin(rowData) - ship - lp;
        return { sgpft: (gross / p) * 100, sroi: lp > 0 ? (gross / lp) * 100 : null };
    }

    /** Repaint every S PRC dependent cell from the rule now ON (switch, or a rule edit). No row writes, no scroll jump. */
    function macysRefreshSpriceCells() {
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
    window.macysRefreshSpriceCells = macysRefreshSpriceCells;
    // Switch Sprc Dil <-> Std prc vs dil: repaint at once from the ON rule. The server re-saves S PRC right after the switch is saved.
    window.spriceOnRuleSwitched = function() {
        // A rule switch refills S PRC: SKUs cleared with the Clear SPRICE button are included again.
        if (window.macysSpriceClearedSkus) window.macysSpriceClearedSkus.clear();
        macysRefreshSpriceCells();
        if (typeof showToast === 'function') showToast((typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'none') ? 'S PRC rules are OFF, S PRC is left as it is' : 'S PRC now follows ' + (macysDilOn() ? 'Sprc Dil' : 'Std prc vs dil'), 'info');
    };
    // Rules and the clearance list finish loading after the first paint: repaint once so no S PRC stays blank.
    $(document).on('chStd:settled', function() { macysRefreshSpriceCells(); });
    function syncMacysTriangleBadgeState() {
        $('#macys-blue-triangle-badge').css({
            outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
            outlineOffset: blueTriangleFilterActive ? '2px' : ''
        });
        $('#macys-amz-cap-badge').css({
            outline: amzCapFilterActive ? '3px solid #ffc107' : '',
            outlineOffset: amzCapFilterActive ? '2px' : ''
        });
    }

    /** Listed = MCM OF21 price on macy_products (row.is_missing_macy from API). */
    function isMacysListed(rowData) {
        if (!rowData || rowData.is_parent_summary) return false;
        if (typeof rowData.is_missing_macy !== 'undefined') {
            return !rowData.is_missing_macy;
        }
        return (parseFloat(rowData['MC Price']) || 0) > 0;
    }

    /** Take-home margin for a row (same value used for GPFT% on the server). */
    function getMacysMargin(rowData) {
        const m = parseFloat(rowData && rowData.percentage);
        if (isFinite(m) && m > 0) {
            return m > 1 ? m / 100 : m;
        }
        return MACYS_DEFAULT_MARGIN;
    }

    /** Std Prc vs Amz/channel price: reduce / hold / increase → red / yellow / green. */
    function macysStdPrcChangeDotMeta(stdPrc, comparePrice) {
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

    function macysStdPrcChangeDotHtml(stdPrc, comparePrice) {
        const meta = macysStdPrcChangeDotMeta(stdPrc, comparePrice);
        if (!meta) return '';
        return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
            'background:' + meta.color + ';flex-shrink:0;" title="' + meta.title + ' — Std Prc (shared with Amazon)"></span>';
    }

    function applyMacysStandardPriceToLinkedRows(sku, std, appliedSkus) {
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
            if (!d || d.is_parent_summary || (d.Parent && String(d.Parent).startsWith('PARENT'))) return;
            const rowSku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim();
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
        applyMacysStandardPriceToLinkedRows(sku, saved, detail.applied_skus);
    });

    // Toast notification function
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

    /** Same aggregation as macys_daily_sales_data.blade.php updateSummary() — uses /macys/daily-sales-data */
    function applyMacysDailySalesSummary(rows) {
        if (!Array.isArray(rows)) {
            rows = [];
        }
        let totalOrders = 0;
        let totalQuantity = 0;
        let totalRevenue = 0;
        let totalPft = 0;
        let totalL30Sales = 0;
        let totalWeightedPrice = 0;
        let totalQuantityForPrice = 0;
        let totalCogs = 0;

        rows.forEach(row => {
            if (!row.sku || row.sku === '' || !row.order_id || row.order_id === '') {
                return;
            }

            totalOrders++;
            const quantity = parseInt(row.quantity, 10) || 0;
            const unitPrice = parseFloat(row.unit_price) || 0;

            if (quantity === 0) {
                return;
            }

            totalQuantity += quantity;
            totalRevenue += unitPrice * quantity;

            if (quantity > 0 && unitPrice > 0) {
                totalWeightedPrice += unitPrice * quantity;
                totalQuantityForPrice += quantity;
            }

            const pft = parseFloat(row.pft) || 0;
            const cogs = parseFloat(row.cogs) || 0;

            totalPft += pft;
            totalCogs += cogs;

            totalL30Sales += quantity * unitPrice;
        });

        const avgPrice = totalQuantityForPrice > 0 ? totalWeightedPrice / totalQuantityForPrice : 0;
        const gpftDollars = Math.round(totalPft);
        const salesDollars = Math.round(totalL30Sales);
        const cogsDollars = Math.round(totalCogs);
        const pftPercentage = salesDollars !== 0 ? (gpftDollars / salesDollars) * 100 : 0;
        const roiPercentage = cogsDollars !== 0 ? (gpftDollars / cogsDollars) * 100 : 0;

        function setMacysDsRole(role, text) {
            $('.macys-ds-aggregate[data-role="' + role + '"]').text(text);
        }

        setMacysDsRole('orders', 'Orders: ' + totalOrders.toLocaleString());
        setMacysDsRole('quantity', 'Quantity: ' + totalQuantity.toLocaleString());
        setMacysDsRole('sales', 'Sales: $' + Math.round(totalRevenue).toLocaleString());
        setMacysDsRole('gpft-pct', 'GPFT: ' + Math.round(pftPercentage) + '%');
        setMacysDsRole('roi-pct', 'GROI: ' + Math.round(roiPercentage) + '%');
        setMacysDsRole('avg-price', 'Avg Price: $' + Math.round(avgPrice).toLocaleString());
        setMacysDsRole('pft-total', 'GPFT Total: $' + Math.round(totalPft).toLocaleString());
        setMacysDsRole('cogs', 'Total COGS: $' + cogsDollars.toLocaleString());

        $('.macys-ds-aggregate[data-role="pft-total"]').each(function() {
            const el = $(this);
            if (totalPft >= 0) {
                el.removeClass('bg-danger').addClass('bg-dark');
            } else {
                el.removeClass('bg-dark').addClass('bg-danger');
            }
        });
    }

    function loadMacysDailySalesSummary() {
        $.getJSON('/macys/daily-sales-data')
            .done(function(rows) {
                applyMacysDailySalesSummary(rows);
            })
            .fail(function() {
                const roles = ['orders', 'quantity', 'sales', 'gpft-pct', 'roi-pct', 'avg-price', 'pft-total', 'cogs'];
                const labels = ['Orders', 'Quantity', 'Sales', 'GPFT', 'GROI', 'Avg Price', 'GPFT Total', 'Total COGS'];
                roles.forEach(function(role, i) {
                    $('.macys-ds-aggregate[data-role="' + role + '"]').text(labels[i] + ': —');
                });
                showToast('Could not load L30 daily sales summary', 'error');
            });
    }

    $(document).ready(function() {
        // Aggregate daily-sales badge row was removed (badges now match BestBuy); no fetch needed.
        // loadMacysDailySalesSummary();

        // ========== Prc Mode dropdown (same UI as /amazon-tabulator-view) ==========
        function macysAnyPriceModeActive() {
            return decreaseModeActive || increaseModeActive || samePriceModeActive
                || targetSnroiModeActive || targetSgroiModeActive;
        }

        // Discount type (Percent / Value) change: keep the placeholder in step. Ignored in Same Price / Target modes.
        $('#discount-type-select').on('change', function() {
            if (samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) return;
            syncMacysDiscountBarForMode();
        });

        function syncMacysDiscountBarForMode() {
            const $inp = $('#discount-percentage-input');
            if (samePriceModeActive) {
                $('#macys-discount-type-block').addClass('d-none');
                $('#discount-input-label').text('Price ($):');
                $inp.attr('placeholder', 'Enter SPRICE for all selected').attr('min', '0');
                $inp.removeAttr('max');
            } else if (targetSnroiModeActive || targetSgroiModeActive) {
                $('#macys-discount-type-block').addClass('d-none');
                $('#discount-input-label').text('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):');
                $inp.attr('placeholder', 'e.g. 25 (can be negative)');
                $inp.removeAttr('min').removeAttr('max');
            } else {
                $('#macys-discount-type-block').removeClass('d-none');
                $('#discount-input-label').text('Value:');
                $inp.attr('min', '0');
                if ($('#discount-type-select').val() === 'percentage') {
                    $inp.attr('placeholder', 'Enter percentage').attr('max', '100');
                } else {
                    $inp.attr('placeholder', 'Enter value').removeAttr('max');
                }
            }
        }

        // Prc Mode button look: none = primary percent icon, otherwise the active mode.
        function macysPrcModeBtnUi($btn) {
            $btn.removeClass('btn-primary btn-secondary btn-danger btn-warning btn-success btn-info btn-outline-primary btn-outline-secondary btn-outline-danger btn-outline-success btn-outline-warning btn-outline-info');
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

        // Shows / hides the checkbox column and the apply bar for the active mode.
        function syncMacysPriceModeUi() {
            const $btn = $('#macys-price-mode-btn');
            const selectColumn = table ? table.getColumn('_select') : null;
            syncMacysDiscountBarForMode();
            macysPrcModeBtnUi($btn);
            if (macysAnyPriceModeActive()) {
                if (selectColumn) selectColumn.show();
                $('#discount-input-container').show();
                updateSelectedCount();
                updateSelectAllCheckbox();
                return;
            }
            if (selectColumn) selectColumn.hide();
            selectedSkus.clear();
            $('.sku-select-checkbox').prop('checked', false);
            $('#select-all-checkbox').prop('checked', false);
            $('#discount-input-container').hide();
            updateSelectedCount();
        }

        $(document).on('click', '#macys-price-pct-dropdown a[data-mode]', function(e) {
            e.preventDefault();
            const mode = $(this).data('mode');
            decreaseModeActive = (mode === 'decrease');
            increaseModeActive = (mode === 'increase');
            samePriceModeActive = (mode === 'same');
            targetSnroiModeActive = (mode === 'target_snroi');
            targetSgroiModeActive = (mode === 'target_sgroi');
            $('#discount-percentage-input').val('');
            syncMacysPriceModeUi();
        });

        // Select all checkbox handler
        $(document).on('change', '#select-all-checkbox', function() {
            const isChecked = $(this).prop('checked');
            const filteredData = table.getData('active').filter(row => !(row.Parent && row.Parent.startsWith('PARENT')));
            
            filteredData.forEach(row => {
                if (isChecked) {
                    selectedSkus.add(row['(Child) sku']);
                } else {
                    selectedSkus.delete(row['(Child) sku']);
                }
            });
            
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

        // Badge clicks just toggle the #sold-filter dropdown so the dropdown stays the
        // single source of truth for the Sold filter (mirrors Amazon tabulator behavior).
        // Clicking the same badge twice clears the filter (toggle semantics preserved).
        $('#zero-sold-count-badge').on('click', function() {
            const next = $('#sold-filter').val() === 'zero' ? 'all' : 'zero';
            $('#sold-filter').val(next);
            applyFilters();
        });
        $('#more-sold-count-badge').on('click', function() {
            const next = $('#sold-filter').val() === 'sold' ? 'all' : 'sold';
            $('#sold-filter').val(next);
            applyFilters();
        });

        let lessAmzFilterActive = false;
        $('#less-amz-badge').on('click', function() {
            lessAmzFilterActive = !lessAmzFilterActive;
            moreAmzFilterActive = false;
            applyFilters();
        });

        let moreAmzFilterActive = false;
        $('#more-amz-badge').on('click', function() {
            moreAmzFilterActive = !moreAmzFilterActive;
            lessAmzFilterActive = false;
            applyFilters();
        });

        let missingFilterActive = false;
        $('#missing-badge').on('click', function() {
            missingFilterActive = !missingFilterActive;
            applyFilters();
        });

        // Update selected count display
        function updateSelectedCount() {
            window.AnalyticsPricePush?.setSelection(selectedSkus);
            const count = selectedSkus.size;
            $('#selected-skus-count').text(`${count} SKU${count !== 1 ? 's' : ''} selected`);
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
                [...filteredSkus].every(sku => selectedSkus.has(sku));
            
            $('#select-all-checkbox').prop('checked', allFilteredSelected);
        }

        function isMacysParentRow(rowData) {
            return !!(rowData && (rowData.is_parent_summary
                || (rowData.Parent && String(rowData.Parent).startsWith('PARENT'))));
        }

        function macysAmazonPrice(rowData) {
            return macysAmazonPriceForRow(rowData);
        }

        function macysPaintSavedSprice(sku, sprice) {
            const row = macysFindRowBySku(sku);
            if (!row) return;
            const d = row.getData() || {};
            const val = Number(sprice) || 0;
            if (!(val > 0)) {
                if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                else row.update({ SPRICE: 0, sprice: 0, has_custom_sprice: false, SGPFT: 0, SPFT: 0, SROI: 0 });
                try { row.update({ sprice_manual: false }); } catch (e) { /* ignore */ }
                return;
            }
            const percentage = getMacysMargin(d);
            const lp = parseFloat(d.LP_productmaster) || 0;
            const ship = parseFloat(d.Ship_productmaster) || 0;
            const sgpft = Math.round(((val * percentage - ship - lp) / val) * 10000) / 100;
            const sroi = lp > 0 ? Math.round(((val * percentage - lp - ship) / lp) * 10000) / 100 : 0;
            const patch = typeof chPromoSpricePatch === 'function'
                ? chPromoSpricePatch(val)
                : { SPRICE: val, sprice: val, has_custom_sprice: true };
            row.update(Object.assign({}, patch, {
                SGPFT: sgpft,
                SPFT: sgpft,
                SROI: sroi,
                SPRICE_STATUS: 'applied',
            }));
        }

        function macysCappedPushPrice(rowData) {
            return macysDisplayedSprice(rowData);
        }

        function macysFindRowBySku(sku) {
            const want = String(sku || '').trim().toUpperCase();
            if (!want || typeof table === 'undefined' || !table) return null;
            try {
                const exact = table.searchRows('(Child) sku', '=', sku);
                if (exact && exact.length) return exact[0];
            } catch (e) { /* ignore */ }
            let found = null;
            try {
                (table.getRows() || []).forEach(function(row) {
                    if (found) return;
                    const d = row.getData() || {};
                    if (String(d['(Child) sku'] || '').trim().toUpperCase() === want) found = row;
                });
            } catch (e) { /* ignore */ }
            return found;
        }

        function macysApplyLivePriceToRow(row, price) {
            if (!row || typeof row.getData !== 'function') return;
            const live = Number(price) || 0;
            if (!(live > 0)) return;
            const patch = {
                SPRICE_STATUS: 'pushed',
                push_status: 'pushed',
                SPRICE_PUSHED_VALUE: live,
                SPRICE: live,
            };
            patch['MC Price'] = live;
            patch.price = live;
            patch.is_missing_macy = false;
            try { row.update(patch); } catch (e) { /* ignore */ }
            try { if (row.reformat) row.reformat(); } catch (e) { /* ignore */ }
        }
        window.macysApplyLivePriceToRow = macysApplyLivePriceToRow;

        function macysApplyPushResults(results) {
            const okSkus = [];
            (results || []).forEach(function(r) {
                if (!r || !r.sku) return;
                const ok = !!r.success;
                if (ok) okSkus.push(r.sku);
                const row = macysFindRowBySku(r.sku);
                if (!row) return;
                const live = Number(r.price) || 0;
                const patch = {
                    SPRICE_STATUS: ok ? 'pushed' : 'error',
                    push_status: ok ? 'pushed' : 'error',
                };
                if (ok && live > 0) {
                    patch.SPRICE_PUSHED_VALUE = live;
                    patch.SPRICE = live;
                    patch['MC Price'] = live;
                    patch.price = live;
                    patch.is_missing_macy = false;
                }
                try { row.update(patch); } catch (e) { /* ignore */ }
                try { if (row.reformat) row.reformat(); } catch (e) { /* ignore */ }
            });
            if (typeof updateSummary === 'function') updateSummary();
        }

        function macysPushPriceForRow(row) {
            if (!row || typeof row.getData !== 'function') return;
            const d = row.getData() || {};
            if (isMacysParentRow(d)) return;
            const sku = String(d['(Child) sku'] || '').trim();
            const price = macysCappedPushPrice(d);
            const status = String(d.push_status || d.SPRICE_STATUS || '');
            if (!sku || !(price > 0)) {
                showToast('Set a valid SPRICE before pushing', 'error');
                return;
            }
            if (status === 'pushing' || status === 'processing' || status === 'queued') return;
            try { row.update({ SPRICE_STATUS: 'queued', push_status: 'queued' }); } catch (e) { /* ignore */ }
            if (typeof enqueueChannelPushSpriceAfterSave === 'function'
                && typeof chPushSpriceAutoPushAllowed === 'function'
                && chPushSpriceAutoPushAllowed()) {
                enqueueChannelPushSpriceAfterSave(sku, price, row, { force: true });
                return;
            }
            $.ajax({
                url: '/macys-push-price',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    'Accept': 'application/json'
                },
                data: { sku: sku, price: price }
            }).done(function(resp) {
                macysApplyPushResults([{
                    sku: sku,
                    success: !!(resp && resp.success),
                    price: (resp && resp.price != null) ? resp.price : price,
                    message: (resp && resp.message) || ''
                }]);
                if (resp && resp.success) {
                    showToast(resp.capped
                        ? (sku + ': pushed $' + Number(resp.price).toFixed(2) + ' (raised to A Price)')
                        : (sku + ': price pushed'), 'success');
                } else {
                    showToast((resp && resp.message) || 'Macy price push failed', 'error');
                }
            }).fail(function(xhr) {
                macysApplyPushResults([{ sku: sku, success: false, price: price }]);
                showToast((xhr.responseJSON && xhr.responseJSON.message) || 'Macy price push failed', 'error');
            });
        }

        function macysAmazonToSpricePatch(rowData, amazonPrice) {
            const percentage = getMacysMargin(rowData);
            const lp = parseFloat(rowData['LP_productmaster']) || 0;
            const ship = parseFloat(rowData['Ship_productmaster']) || 0;
            const sgpft = amazonPrice > 0
                ? Math.round(((amazonPrice * percentage - ship - lp) / amazonPrice) * 100 * 100) / 100
                : 0;
            const sroi = lp > 0
                ? Math.round(((amazonPrice * percentage - lp - ship) / lp) * 100 * 100) / 100
                : 0;
            return {
                SPRICE: amazonPrice,
                SGPFT: sgpft,
                SPFT: sgpft,
                SROI: sroi,
                has_custom_sprice: true,
            };
        }

        // Save SPRICE updates to backend (unified function for all SPRICE updates)
        function saveSpriceUpdates(updates, opts) {
            opts = opts || {};
            if (typeof chPromoBatchClearThenSave === 'function' && opts.clearFirst !== false) {
                chPromoBatchClearThenSave(updates, function(next) {
                    (next || []).forEach(function(u) {
                        macysPaintSavedSprice(u.sku, u.sprice);
                    });
                    saveSpriceUpdates(next, Object.assign({}, opts, { clearFirst: false }));
                }, {
                    paint: true,
                    wipeFn: function(zeros) {
                        const wipeData = { updates: zeros };
                        if (opts.skip_push) wipeData.skip_push = 1;
                        return $.ajax({
                            url: '/macys-save-sprice-batch',
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                            data: wipeData
                        });
                    }
                });
                return;
            }
            const data = {
                updates: updates
            };
            if (opts.skip_push) data.skip_push = 1;
            $.ajax({
                url: '/macys-save-sprice-batch',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: data,
                success: function(response) {
                    if (response.success) {
                        console.log('SPRICE updates saved successfully:', response.updated, 'records');
                        // Show subtle success notification
                        if (response.errors && response.errors.length > 0) {
                            console.warn('Some updates had errors:', response.errors);
                        }
                        if (typeof opts.done === 'function') opts.done(response);
                        if (response.price_push_success_count !== undefined || response.price_push_failed_count !== undefined) {
                            const pushOk = Number(response.price_push_success_count || 0);
                            const pushFail = Number(response.price_push_failed_count || 0);
                            if (pushFail > 0) {
                                let pushMsg = `Macy price push: ${pushOk} success, ${pushFail} failed`;
                                if (response.price_push_errors && response.price_push_errors.length > 0) {
                                    pushMsg += ` (${response.price_push_errors[0]})`;
                                }
                                showToast(pushMsg, 'warning');
                            } else if (pushOk > 0) {
                                showToast(`Macy price push successful for ${pushOk} SKU(s)`, 'success');
                            }
                        }
                        if (Array.isArray(response.price_push_results)) {
                            macysApplyPushResults(response.price_push_results);
                        }
                    } else if (typeof opts.fail === 'function') {
                        opts.fail(null);
                    }
                },
                error: function(xhr) {
                    console.error('Error saving SPRICE updates:', xhr);
                    if (typeof opts.fail === 'function') opts.fail(xhr);
                    let errorMessage = 'Error saving SPRICE updates to database';
                    if (xhr.responseJSON && xhr.responseJSON.error) {
                        errorMessage += ': ' + xhr.responseJSON.error;
                    }
                    showToast(errorMessage, 'error');
                }
            });
        }

        // ========== Prc Mode Apply (Decrease / Increase / Same Price / Target SNROI% / Target SGROI%) ==========
        /** Retail rounding (same as other pages): below $20.99 as is, else the next dollar minus 1 cent. */
        function macysRoundToRetailPrice(price) {
            price = parseFloat(price) || 0;
            if (price < 20.99) return +price.toFixed(2);
            return +(Math.ceil(price) - 0.01).toFixed(2);
        }
        /** .49-style fallback, used when the .99 price equals the current price. */
        function macysRoundToRetailPrice49(price) {
            price = parseFloat(price) || 0;
            if (price < 20.99) return +price.toFixed(2);
            return +(Math.ceil(price) - 0.51).toFixed(2);
        }
        /**
         * Target SNROI% / SGROI%: exact S PRC (2 decimals, no retail rounding). Macys has no Ads%, so SNROI = SGROI:
         *   SGROI% = (S x take-home - Ship - LP) / LP x 100  =>  S = (LP x (1 + T/100) + Ship) / take-home
         * Same take-home (getMacysMargin), Ship and LP as macysSMetrics / the SNROI + SGROI columns. 0 when it cannot be solved.
         */
        function macysPriceForTargetRoi(d, targetPct) {
            const t = parseFloat(targetPct);
            const lp = parseFloat(d && d.LP_productmaster) || 0;
            if (!isFinite(t) || !(lp > 0)) return 0;
            const ship = parseFloat(d && d.Ship_productmaster) || 0;
            const denom = getMacysMargin(d);
            if (!(denom > 0)) return 0;
            const price = (lp * (1 + t / 100) + ship) / denom;
            return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
        }
        window.macysPriceForTargetRoi = macysPriceForTargetRoi;

        $('#apply-discount-btn').on('click', function() {
            const $applyBtn = $(this);
            if ($applyBtn.prop('disabled')) return;

            if (!macysAnyPriceModeActive()) {
                showToast('Pick a Prc Mode (Decrease, Increase, Same Price, Target SNROI% or Target SGROI%)', 'error');
                return;
            }
            if (selectedSkus.size === 0) {
                showToast('Please select at least one SKU', 'error');
                return;
            }

            const isTargetMode = targetSnroiModeActive || targetSgroiModeActive;
            const isSameMode = samePriceModeActive;
            const inputValue = parseFloat($('#discount-percentage-input').val());
            if (!isFinite(inputValue)) {
                showToast(isTargetMode ? 'Please enter the target %' : (isSameMode ? 'Please enter a valid price' : 'Please enter a valid number'), 'error');
                return;
            }
            if (isSameMode && !(inputValue > 0)) {
                showToast('Please enter a valid price', 'error');
                return;
            }
            if (!isTargetMode && !isSameMode && inputValue < 0) {
                showToast('Please enter a valid positive number', 'error');
                return;
            }
            const discountType = $('#discount-type-select').val();
            const isIncrease = increaseModeActive;

            // Work out the new S PRC for every selected child row.
            const updates = [];
            let skipped = 0;
            Array.from(selectedSkus).forEach(function(sku) {
                const row = macysFindRowBySku(sku);
                if (!row) { skipped++; return; }
                const rowData = row.getData() || {};
                if (isMacysParentRow(rowData)) { skipped++; return; }
                let newPrice = 0;
                if (isTargetMode) {
                    newPrice = macysPriceForTargetRoi(rowData, inputValue);
                } else if (isSameMode) {
                    newPrice = +inputValue.toFixed(2);
                } else {
                    const currentPrice = parseFloat(rowData['MC Price']) || 0;
                    if (!(currentPrice > 0)) { skipped++; return; }
                    let raw = discountType === 'percentage'
                        ? currentPrice * (1 + (isIncrease ? 1 : -1) * inputValue / 100)
                        : currentPrice + (isIncrease ? 1 : -1) * inputValue;
                    raw = Math.max(0.01, raw);
                    newPrice = macysRoundToRetailPrice(raw);
                    if (Math.round(newPrice * 100) === Math.round(currentPrice * 100)) {
                        newPrice = macysRoundToRetailPrice49(raw);
                    }
                    newPrice = Math.max(0.01, +newPrice.toFixed(2));
                }
                if (!(newPrice > 0)) { skipped++; return; }
                // A Price floor: the higher of the computed price and A Price.
                newPrice = macysAmzFloor(rowData, newPrice);
                updates.push({ sku: sku, sprice: newPrice });
            });

            if (!updates.length) {
                showToast(`Nothing to apply${skipped ? ` (${skipped} SKU(s) skipped)` : ''}`, 'error');
                return;
            }

            const label = isTargetMode
                ? ('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' ' + inputValue + '%')
                : (isSameMode ? ('Same price $' + inputValue.toFixed(2)) : (isIncrease ? 'Increase' : 'Decrease'));
            const BATCH = 50;
            let index = 0;
            let successCount = 0;
            let errorCount = 0;
            $applyBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Applying...');

            function finish() {
                $applyBtn.prop('disabled', false).html('<i class="fas fa-check"></i> Apply');
                if (typeof updateSummary === 'function') { try { updateSummary(); } catch (e) { /* ignore */ } }
                if (successCount > 0) {
                    showToast(`${label} applied to ${successCount} SKU(s)` + (skipped ? ` (${skipped} skipped)` : ''), 'success');
                } else if (skipped > 0) {
                    showToast(`${skipped} SKU(s) skipped`, 'info');
                }
                if (errorCount > 0) showToast(`${errorCount} SKU(s) could not be saved`, 'error');
                // Selections stay checked (like Amazon) so the next mode can be applied to the same rows.
            }

            function runNextBatch() {
                if (index >= updates.length) { finish(); return; }
                const batch = updates.slice(index, index + BATCH);
                index += BATCH;
                batch.forEach(function(u) {
                    const row = macysFindRowBySku(u.sku);
                    if (row) { try { row.update({ SPRICE_STATUS: 'applying' }); } catch (e) { /* ignore */ } }
                });
                // Exact save (clearFirst:false skips the rule caps). skip_push: saved only, the Push column pushes it to Macy.
                saveSpriceUpdates(batch, {
                    clearFirst: false,
                    skip_push: true,
                    done: function(response) {
                        const errs = (response && Array.isArray(response.errors)) ? response.errors.map(String) : [];
                        batch.forEach(function(u) {
                            const failed = errs.some(function(msg) { return msg.toUpperCase().indexOf(String(u.sku).toUpperCase()) !== -1; });
                            const row = macysFindRowBySku(u.sku);
                            if (failed) {
                                errorCount++;
                                if (row) { try { row.update({ SPRICE_STATUS: 'error' }); } catch (e) { /* ignore */ } }
                                return;
                            }
                            successCount++;
                            // Paint SPRICE + SGPFT/SPFT/SROI, then pin the hand-saved price so the rule price does not hide it.
                            macysPaintSavedSprice(u.sku, u.sprice);
                            if (row) {
                                try { row.update({ sprice_manual: true, SPRICE: u.sprice, sprice: u.sprice }); } catch (e) { /* ignore */ }
                                try { row.reformat(); } catch (e) { /* ignore */ }
                            }
                        });
                        setTimeout(runNextBatch, 50);
                    },
                    fail: function() {
                        batch.forEach(function(u) {
                            errorCount++;
                            const row = macysFindRowBySku(u.sku);
                            if (row) { try { row.update({ SPRICE_STATUS: 'error' }); } catch (e) { /* ignore */ } }
                        });
                        setTimeout(runNextBatch, 50);
                    }
                });
            }
            runNextBatch();
        });

        // ========== Sugg Amz Prc: S PRC = Amazon price for the ticked rows (same as /bestbuy-tabulator-view) ==========
        $('#sugg-amz-prc-btn').on('click', function() {
            const $btn = $(this);
            if ($btn.prop('disabled')) return;
            if (selectedSkus.size === 0) {
                const selCol = table ? table.getColumn('_select') : null;
                if (selCol) { try { selCol.show(); } catch (e) { /* ignore */ } }
                showToast('Tick the SKUs in the left checkbox column first, then click Sugg Amz Prc', 'error');
                return;
            }
            const updates = [];
            let noAmz = 0;
            Array.from(selectedSkus).forEach(function(sku) {
                const row = macysFindRowBySku(sku);
                const d = row ? (row.getData() || {}) : null;
                if (!d || isMacysParentRow(d)) { noAmz++; return; }
                const amz = Number(macysAmazonPriceForRow(d)) || 0;
                if (amz > 0) updates.push({ sku: sku, sprice: +amz.toFixed(2) }); else noAmz++;
            });
            if (!updates.length) {
                showToast('No Amz price found for the selected SKU(s)', 'warning');
                return;
            }
            const origHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
            updates.forEach(function(u) {
                const row = macysFindRowBySku(u.sku);
                if (row) { try { row.update({ SPRICE_STATUS: 'applying' }); } catch (e) { /* ignore */ } }
            });
            // Exact save (clearFirst:false skips the rule caps). skip_push: saved only, the Push column pushes it to Macy.
            saveSpriceUpdates(updates, {
                clearFirst: false,
                skip_push: true,
                done: function(response) {
                    const errs = (response && Array.isArray(response.errors)) ? response.errors.map(String) : [];
                    let ok = 0;
                    updates.forEach(function(u) {
                        const failed = errs.some(function(msg) { return msg.toUpperCase().indexOf(String(u.sku).toUpperCase()) !== -1; });
                        const row = macysFindRowBySku(u.sku);
                        if (failed) {
                            if (row) { try { row.update({ SPRICE_STATUS: 'error' }); } catch (e) { /* ignore */ } }
                            return;
                        }
                        ok++;
                        macysPaintSavedSprice(u.sku, u.sprice);
                        if (row) {
                            try { row.update({ sprice_manual: true, SPRICE: u.sprice, sprice: u.sprice }); } catch (e) { /* ignore */ }
                            try { row.reformat(); } catch (e) { /* ignore */ }
                        }
                    });
                    $btn.prop('disabled', false).html(origHtml);
                    if (typeof updateSummary === 'function') { try { updateSummary(); } catch (e) { /* ignore */ } }
                    showToast('Amz price applied to ' + ok + ' SKU(s)' + (noAmz ? ' (' + noAmz + ' had no Amz price or not found)' : ''), ok > 0 ? 'success' : 'warning');
                },
                fail: function() {
                    $btn.prop('disabled', false).html(origHtml);
                    updates.forEach(function(u) {
                        const row = macysFindRowBySku(u.sku);
                        if (row) { try { row.update({ SPRICE_STATUS: 'error' }); } catch (e) { /* ignore */ } }
                    });
                }
            });
        });

        // ========== Clear SPRICE for the ticked rows (same as /amazon-tabulator-view) ==========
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

        $('#clear-sprice-btn').on('click', function() {
            clearSpriceForSelected();
        });

        function clearSpriceForSelected() {
            const skus = Array.from(selectedSkus).filter(function(sku) {
                if (!sku) return false;
                const row = macysFindRowBySku(sku);
                return !(row && isMacysParentRow(row.getData() || {}));
            });
            if (skus.length === 0) {
                showToast('Please select SKUs first (pick a Prc Mode to show the checkboxes)', 'error');
                return;
            }
            if (!confirm('Are you sure you want to clear SPRICE for ' + skus.length + ' selected SKU(s)?')) return;

            // The S PRC cell repaints the live rule price when nothing is stored, so remember the cleared SKUs:
            // they stay blank until the page reloads or the ON rule is switched.
            const clearedSet = window.macysSpriceClearedSkus || (window.macysSpriceClearedSkus = new Set());
            const updates = [];
            skus.forEach(function(sku) {
                const key = String(sku).trim().toUpperCase();
                clearedSet.add(key);
                // The full-data copy the page re-reads (ParentExpand / redraws).
                (allTableData || []).some(function(r) {
                    if (String((r && r['(Child) sku']) || '').trim().toUpperCase() !== key) return false;
                    r.SPRICE = 0; r.sprice = 0; r.has_custom_sprice = false; r.sprice_manual = false;
                    r.SGPFT = 0; r.SPFT = 0; r.SROI = 0; r.SPRICE_STATUS = null;
                    return true;
                });
                const row = macysFindRowBySku(sku);
                if (row) {
                    if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                    try {
                        row.update({
                            SPRICE: 0, sprice: 0, has_custom_sprice: false, sprice_manual: false,
                            SGPFT: 0, SPFT: 0, SROI: 0, SGROI: 0, SNROI: 0, SNPFT: 0,
                            SPRICE_STATUS: null, push_status: null
                        });
                    } catch (e) { /* ignore */ }
                    try { row.reformat(); } catch (e) { /* ignore */ }
                }
                updates.push({ sku: sku, sprice: 0 });
            });
            if (typeof updateSummary === 'function') { try { updateSummary(); } catch (e) { /* ignore */ } }

            // Persist: sprice 0 clears the saved S PRC. Exact save (no rule caps), saved only, no push to Macy.
            const BATCH = 50;
            let okCount = 0;
            let failCount = 0;
            let index = 0;
            function next() {
                if (index >= updates.length) {
                    if (okCount > 0) showToast('SPRICE cleared for ' + okCount + ' SKU(s)', 'success');
                    if (failCount > 0) showToast('Failed to clear SPRICE for ' + failCount + ' SKU(s)', 'error');
                    return;
                }
                const batch = updates.slice(index, index + BATCH);
                index += BATCH;
                saveSpriceUpdates(batch, {
                    clearFirst: false,
                    skip_push: true,
                    done: function() { okCount += batch.length; setTimeout(next, 50); },
                    fail: function() { failCount += batch.length; setTimeout(next, 50); }
                });
            }
            next();
        }

        // ========== Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only, never a push ==========
        // Macys has no CVR column / CVR trend, so those rule options are hidden. NPFT% = GPFT% and NROI% = GROI% (no ads on Macys).
        const chRuleAdapter = {
            table: () => table,
            sku: d => d && d['(Child) sku'],
            isParent: d => isMacysParentRow(d),
            inv: d => parseFloat(d && d.INV) || 0,
            price: d => parseFloat(d && d['MC Price']) || 0,
            l30: d => parseFloat(d && d.L30) || 0,
            npft: d => { const v = parseFloat(d && (d['GPFT%'] != null ? d['GPFT%'] : d['PFT %'])); return isFinite(v) ? v : 0; },
            nroi: d => { const v = parseFloat(d && d['ROI%']); return isFinite(v) ? v : 0; },
            sold: d => parseFloat(d && d['MC L30']) || 0,
            save: (sku, price, row) => new Promise(function(resolve, reject) {
                const rd = row ? row.getData() : null;
                // Same as the Prc Mode Apply: never below A Price (clearance SKUs excepted), exact save, saved only (skip_push).
                const sprice = (rd && typeof macysAmzFloor === 'function') ? macysAmzFloor(rd, price) : price;
                if (!(Number(sprice) > 0)) { reject(new Error('A positive S PRC is required')); return; }
                if (row) { try { row.update({ SPRICE_STATUS: 'applying' }); } catch (e) { /* ignore */ } }
                $.ajax({
                    url: '/macys-save-sprice-batch',
                    method: 'POST',
                    dataType: 'json',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: { updates: [{ sku: sku, sprice: sprice }], skip_push: 1 },
                    success: function(response) {
                        const errs = (response && Array.isArray(response.errors)) ? response.errors.map(String) : [];
                        if (response && response.success && !errs.length) {
                            resolve(Object.assign({}, response, { _chRulePrice: sprice }));
                        } else {
                            if (row) { try { row.update({ SPRICE_STATUS: 'error' }); } catch (e) { /* ignore */ } }
                            reject(new Error(errs.length ? errs[0] : ((response && response.error) || 'save failed')));
                        }
                    },
                    error: function(xhr) {
                        if (row) { try { row.update({ SPRICE_STATUS: 'error' }); } catch (e) { /* ignore */ } }
                        reject({ error: true, xhr: xhr });
                    }
                });
            }),
            applySaved: (row, sku, price, response) => {
                const p = (response && response._chRulePrice) || price;
                // Same post-save code as the Prc Mode Apply: paint SPRICE + SGPFT/SPFT/SROI, then pin the hand-saved price.
                macysPaintSavedSprice(sku, p);
                try { row.update({ sprice_manual: true, SPRICE: p, sprice: p }); } catch (e) { /* ignore */ }
                try { row.reformat(); } catch (e) { /* ignore */ }
            },
            toast: (type, message) => showToast(message, type)
        };
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'macys', 'amzRuleMode' => 'dec'])
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'macys', 'amzRuleMode' => 'inc'])

        // ========== LMP + Sku Link LMP (MacySkuCompetitor source) ==========
        let currentLmpData = { sku: null, competitors: [], lowestPrice: null, linkedLmpSkus: [] };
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

        function escAttr(text) {
            return String(text == null ? '' : text)
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text == null ? '' : String(text);
            return div.innerHTML;
        }

        function escapeHtmlAttr(text) {
            return escapeHtml(text).replace(/"/g, '&quot;');
        }

        function rowSkuForLinkLmp(rowData) {
            return String(rowData?.['(Child) sku'] || rowData?.sku || '').trim();
        }

        function linkedLmpSkuFormatter(cell) {
            const row = cell.getRow().getData();
            const rowSku = rowSkuForLinkLmp(row);
            let skus = row.linked_lmp_skus || [];
            if (typeof skus === 'string') {
                try { skus = JSON.parse(skus) || []; } catch (e) { skus = []; }
            }
            if (!Array.isArray(skus)) skus = [];
            if (!skus.length && rowSku) skus = [rowSku];

            const seen = new Set();
            skus = skus.filter(function (sku) {
                const norm = String(sku || '').trim().toUpperCase();
                if (!norm || seen.has(norm)) return false;
                seen.add(norm);
                return true;
            });

            const badges = skus.length
                ? skus.map(function (sku) {
                    const skuText = String(sku || '').trim();
                    const isSelf = skuText.toUpperCase() === rowSku.toUpperCase();
                    const removeBtn = isSelf
                        ? ''
                        : `<button type="button" class="btn-close sku-link-lmp-remove"
                            data-linked-sku="${escapeHtmlAttr(skuText)}" aria-label="Remove link"></button>`;
                    return `<span class="linked-sku-badge-wrap badge bg-info-subtle text-dark border me-1 mb-1">
                        <span class="linked-sku-badge">${escapeHtml(skuText)}</span>${removeBtn}
                    </span>`;
                }).join('')
                : '<span class="text-muted fst-italic">No SKUs</span>';

            return `<div class="d-flex flex-wrap align-items-start py-1" style="line-height:1.6;">${badges}</div>`;
        }

        function linkedLmpSkuAddFormatter(cell) {
            const row = cell.getRow().getData();
            const rowSku = rowSkuForLinkLmp(row);
            if (!rowSku) return '';
            return `<div class="d-flex align-items-center justify-content-center py-1">
                <button type="button" class="btn btn-sm btn-outline-primary sku-link-lmp-add-btn"
                    title="Link another SKU" style="padding:2px 8px;" data-sku="${escapeHtmlAttr(rowSku)}">
                    <i class="mdi mdi-plus"></i> +
                </button>
            </div>`;
        }

        function applyAffectedLinkedSkuRows(affected) {
            if (!table || !Array.isArray(affected)) return;
            const bySku = {};
            affected.forEach(function (item) {
                if (item?.sku) bySku[item.sku] = item.linked_lmp_skus || [];
            });
            table.getRows().forEach(function (row) {
                const data = row.getData();
                const sku = rowSkuForLinkLmp(data);
                if (Object.prototype.hasOwnProperty.call(bySku, sku)) {
                    row.update({ linked_lmp_skus: bySku[sku] });
                }
            });
            table.replaceData();
        }

        function removeLinkedSkuFromRow(rowData, linkedSku) {
            const sku = rowSkuForLinkLmp(rowData);
            const target = String(linkedSku || '').trim();
            if (!sku || !target) return;
            if (!confirm(`Remove LMP link between "${sku}" and "${target}"?`)) return;

            fetch(linkedSkuRemoveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': skuLinkLmpCsrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ sku: sku, linked_sku: target }),
            })
            .then(function (res) { return res.json(); })
            .then(function (response) {
                if (!response.success) throw new Error(response.message || 'Could not remove linked SKU.');
                applyAffectedLinkedSkuRows(response.affected);
            })
            .catch(function (err) {
                alert(err.message || 'Could not remove linked SKU.');
            });
        }

        function updateLinkedSkuSelectedSummary() {
            const wrap = document.getElementById('sku-link-lmp-selected-wrap');
            const listEl = document.getElementById('sku-link-lmp-selected-skus');
            const countEl = document.getElementById('sku-link-lmp-selected-count');
            const saveLabel = document.getElementById('sku-link-lmp-save-btn-label');
            const selected = Array.from(linkedSkuModalSelectedSkus);
            if (countEl) countEl.textContent = String(selected.length);
            if (saveLabel) {
                saveLabel.textContent = selected.length > 1 ? ('Link ' + selected.length + ' SKUs') : 'Link SKU(s)';
            }
            if (!wrap || !listEl) return;
            if (!selected.length) {
                wrap.classList.add('d-none');
                listEl.innerHTML = '';
                return;
            }
            wrap.classList.remove('d-none');
            listEl.innerHTML = selected.map(function (sku) {
                return `<span class="sku-link-lmp-selected-chip">
                    ${escapeHtml(sku)}
                    <button type="button" class="sku-link-lmp-selected-remove" data-sku="${escapeHtmlAttr(sku)}" title="Remove">&times;</button>
                </span>`;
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
                fetch(`${filteredSkusUrl}?sku=${encodeURIComponent(query)}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                })
                .then(function (res) { return res.json(); })
                .then(function (response) {
                    if (requestId !== linkedSkuSuggestionRequestId) return;
                    if (!response.success) throw new Error(response.message || 'Could not search SKUs.');
                    const currentSku = rowSkuForLinkLmp(linkedSkuModalRow).toUpperCase();
                    const existing = new Set(
                        (Array.isArray(linkedSkuModalRow?.linked_lmp_skus) ? linkedSkuModalRow.linked_lmp_skus : [])
                            .map(function (sku) { return String(sku || '').trim().toUpperCase(); })
                    );
                    const matches = (Array.isArray(response.skus) ? response.skus : [])
                        .map(function (sku) { return String(sku || '').trim(); })
                        .filter(function (sku) {
                            const norm = sku.toUpperCase();
                            return sku && norm !== currentSku && !existing.has(norm);
                        })
                        .slice(0, 12);
                    if (!matches.length) {
                        wrap.classList.add('d-none');
                        wrap.innerHTML = '';
                        return;
                    }
                    wrap.classList.remove('d-none');
                    wrap.innerHTML = matches.map(function (sku) {
                        const checked = linkedSkuModalSelectedSkus.has(sku);
                        return `<label class="list-group-item list-group-item-action py-2 sku-link-lmp-suggestion-item d-flex align-items-center gap-2 mb-0">
                            <input type="checkbox" class="form-check-input sku-link-lmp-suggestion-cb"
                                value="${escapeHtmlAttr(sku)}" ${checked ? 'checked' : ''}>
                            <span class="flex-grow-1">${escapeHtml(sku)}</span>
                        </label>`;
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
                const already = selected.some(function (sku) { return sku.toUpperCase() === inputVal.toUpperCase(); });
                if (!already) selected.push(inputVal);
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
            if (!toLink.length) {
                alert('Select one or more SKUs from the list, or enter a SKU to link.');
                return;
            }
            const allSkus = [sourceSku].concat(toLink);
            const uniqueSkus = [];
            const seen = new Set();
            allSkus.forEach(function (sku) {
                const norm = String(sku || '').trim().toUpperCase();
                if (!norm || seen.has(norm)) return;
                seen.add(norm);
                uniqueSkus.push(String(sku).trim());
            });
            if (uniqueSkus.length < 2) {
                alert('Select at least one SKU to link.');
                return;
            }
            const btn = document.getElementById('sku-link-lmp-save-btn');
            const original = btn?.innerHTML || '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Linking...';
            }
            const isBulk = uniqueSkus.length > 2 || toLink.length > 1;
            const fetchPromise = isBulk
                ? fetch(linkedSkuBulkLinkUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': skuLinkLmpCsrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ skus: uniqueSkus }),
                })
                : fetch(linkedSkuAddUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': skuLinkLmpCsrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ sku: sourceSku, linked_sku: toLink[0] }),
                });

            fetchPromise
            .then(function (res) { return res.json(); })
            .then(function (response) {
                if (!response.success) throw new Error(response.message || 'Could not link SKU(s).');
                linkedSkuModalSelectedSkus = new Set();
                linkedSkuModal?.hide();
                applyAffectedLinkedSkuRows(response.affected);
            })
            .catch(function (err) {
                alert(err.message || 'Could not link SKU(s).');
            })
            .finally(function () {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = original;
                }
            });
        }

        function loadMacyCompetitorsModal(sku, linkedLmpSkus) {
            $('#lmpSku').text(sku);
            $('#addCompSku').val(sku);
            $('#addCompItemId').val('');
            $('#addCompPrice').val('');
            $('#addCompShipping').val('');
            $('#addCompLink').val('');
            $('#addCompTitle').val('');
            currentLmpData.sku = sku;
            currentLmpData.linkedLmpSkus = Array.isArray(linkedLmpSkus) ? linkedLmpSkus : [];
            $('#lmpModal').modal('show');
            $('#lmpDataList').html(`
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>
                    <p class="mt-2">Loading competitors...</p>
                </div>
            `);
            $.ajax({
                url: '/macy-lmp-data',
                method: 'GET',
                traditional: true,
                data: { sku: sku, linked_lmp_skus: currentLmpData.linkedLmpSkus },
                success: function(response) {
                    if (response.success && response.competitors && response.competitors.length > 0) {
                        currentLmpData.competitors = response.competitors;
                        currentLmpData.lowestPrice = response.lowest_price;
                        renderMacyCompetitorsList(response.competitors, response.lowest_price);
                    } else {
                        $('#lmpDataList').html(`
                            <div class="alert alert-warning">
                                <i class="fa fa-info-circle"></i> No competitors found yet. Add your first competitor above!
                            </div>
                        `);
                    }
                },
                error: function() {
                    $('#lmpDataList').html(`
                        <div class="alert alert-danger">
                            <i class="fa fa-exclamation-triangle"></i> Could not load competitors. Please try again.
                        </div>
                    `);
                }
            });
        }

        function renderMacyCompetitorsList(competitors, lowestPrice) {
            if (!competitors || competitors.length === 0) {
                $('#lmpDataList').html(`
                    <div class="alert alert-info"><i class="fa fa-info-circle"></i> No competitors found for this SKU</div>
                `);
                return;
            }
            let l1Price = (window.LmpIgnore && LmpIgnore.l1) ? LmpIgnore.l1(competitors) : null;
            if (l1Price === null && lowestPrice != null) l1Price = parseFloat(lowestPrice);
            let html = '<div class="table-responsive"><table class="table table-striped table-hover">';
            html += `<thead class="table-dark"><tr>
                <th>Image</th><th>Item ID</th><th>Price</th><th>Shipping</th><th>Total</th><th>Title</th>${LmpIgnore.header()}<th>Actions</th>
            </tr></thead><tbody>`;
            competitors.forEach(function(item) {
                const ignored = !!item.ignored;
                const total = parseFloat(item.total_price || 0);
                const isLowest = !ignored && l1Price != null && Math.abs(total - l1Price) < 0.01;
                const rowClass = (ignored ? 'lmp-ignored-row ' : '') + (isLowest ? 'table-success' : '');
                const badge = isLowest ? '<span class="badge bg-success ms-2">Lowest</span>'
                    : (ignored ? '<span class="badge bg-secondary ms-2">Ignored</span>' : '');
                const productLink = item.link || `https://www.macys.com/shop/featured/${encodeURIComponent(item.item_id || '')}`;
                const imageCell = item.image
                    ? `<img src="${escAttr(item.image)}" alt="" style="width:48px;height:48px;object-fit:contain;border-radius:4px;" loading="lazy">`
                    : '<span class="text-muted">—</span>';
                html += `<tr class="${rowClass}">
                    <td>${imageCell}</td>
                    <td><span class="text-primary" style="font-weight:600;font-size:11px;">${escAttr(item.item_id || 'N/A')}</span></td>
                    <td>$${parseFloat(item.price || 0).toFixed(2)}</td>
                    <td>${parseFloat(item.shipping_cost || 0) === 0 ? '<span class="badge bg-info">FREE</span>' : '$' + parseFloat(item.shipping_cost).toFixed(2)}</td>
                    <td><strong>$${total.toFixed(2)}</strong> ${badge}</td>
                    <td style="max-width:250px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escAttr(item.title || 'N/A')}</td>
                    <td class="text-center align-middle">${LmpIgnore.checkbox(item, 'macy', currentLmpData.sku || '')}</td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <a href="${escAttr(productLink)}" target="_blank" class="btn btn-sm btn-info" title="View on Macy's"><i class="fa fa-external-link"></i></a>
                            <button class="btn btn-sm btn-danger delete-macy-lmp-btn"
                                data-id="${item.id}" data-item-id="${escAttr(item.item_id)}" data-price="${item.total_price}" title="Delete">
                                <i class="fa fa-trash"></i>
                            </button>
                        </div>
                    </td>
                </tr>`;
            });
            html += '</tbody></table></div>';
            if (l1Price != null) {
                html = '<div class="small text-muted mb-2">L1 (lowest non-ignored): <strong>$' + Number(l1Price).toFixed(2) + '</strong></div>' + html;
            }
            $('#lmpDataList').html(html);
        }
        LmpIgnore.bind({
            marketplace: 'macy',
            sku: function() { return currentLmpData.sku || ''; },
            onToggled: function(id, ignored) {
                (currentLmpData.competitors || []).forEach(function(c) {
                    if (String(c.id) === String(id)) c.ignored = ignored;
                });
                currentLmpData.lowestPrice = LmpIgnore.l1(currentLmpData.competitors);
                renderMacyCompetitorsList(currentLmpData.competitors, currentLmpData.lowestPrice);
            }
        });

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
            loadMacyCompetitorsModal(sku, linkedSkus);
        });

        $('#addCompetitorForm').on('submit', function(e) {
            e.preventDefault();
            const $submitBtn = $(this).find('button[type="submit"]');
            const originalHtml = $submitBtn.html();
            $submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Adding...');
            $.ajax({
                url: '/macy-lmp-add',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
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
                        $('#addCompItemId').val('');
                        $('#addCompPrice').val('');
                        $('#addCompShipping').val('');
                        $('#addCompLink').val('');
                        $('#addCompTitle').val('');
                        loadMacyCompetitorsModal($('#addCompSku').val(), currentLmpData.linkedLmpSkus);
                        if (table) table.replaceData();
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

        $(document).on('click', '.delete-macy-lmp-btn', function() {
            const $btn = $(this);
            const id = $btn.data('id');
            const itemId = $btn.data('item-id');
            const price = $btn.data('price');
            if (!confirm(`Delete competitor ${itemId} ($${price})?`)) return;
            const originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
            $.ajax({
                url: '/macy-lmp-delete',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { id: id },
                success: function(response) {
                    if (response.success) {
                        showToast('Competitor deleted successfully', 'success');
                        loadMacyCompetitorsModal(currentLmpData.sku, currentLmpData.linkedLmpSkus);
                        if (table) table.replaceData();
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

        const skuLinkLmpModalEl = document.getElementById('skuLinkLmpModal');
        if (skuLinkLmpModalEl) {
            linkedSkuModal = bootstrap.Modal.getOrCreateInstance(skuLinkLmpModalEl);
        }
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
            const sku = String(cb.value || '').trim();
            if (!sku) return;
            if (cb.checked) linkedSkuModalSelectedSkus.add(sku);
            else linkedSkuModalSelectedSkus.delete(sku);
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
        document.getElementById('sku-link-lmp-save-btn')?.addEventListener('click', function () {
            saveLinkedSkuFromModal();
        });

        // Initialize Tabulator
        table = new Tabulator("#macys-table", {
            ajaxURL: "/macys-data-json",
            ajaxSorting: false,
            layout: "fitData",
            layoutColumnsOnNewData: true,
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [25, 50, 100, 200, true],
            paginationCounter: "rows",
            columnCalcs: "both",
            langs: {
                "default": {
                    "pagination": {
                        "page_size": "SKU Count"
                    }
                }
            },
            ajaxResponse: function(url, params, response) {
                var payload = (response && response.data) ? response.data : response;
                if (Array.isArray(payload)) {
                    allTableData = payload;
                    if (window.ParentExpand) ParentExpand.captureDataset(payload);
                }
                return payload;
            },
            initialSort: [{
                column: "MC L30",
                dir: "desc"
            }],
            rowFormatter: function(row) {
                if (row.getData().Parent && row.getData().Parent.startsWith('PARENT')) {
                    row.getElement().style.backgroundColor = "#fffef2";
                }
            },
            columns: [
                {
                    title: "Image",
                    field: "image_path",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value) {
                            return `<img src="${value}" alt="Product" style="width: 50px; height: 50px; object-fit: cover;">`;
                        }
                        return '';
                    },
                    headerSort: false,
                    width: 80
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
                    title: "SKU",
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
                    field: "links_column",
                    frozen: true,
                    width: 55,
                    hozAlign: "center",
                    visible: true,
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const buyerLink = rowData['B Link'] || '';
                        const sellerLink = rowData['S Link'] || '';
                        
                        let html = '<div style="display: flex; flex-direction: column; gap: 4px; align-items: center;">';
                        
                        if (sellerLink) {
                            html += `<a href="${sellerLink}" target="_blank" class="text-info" style="font-size: 12px; text-decoration: none;">
                                <i class="fa fa-link"></i> S
                            </a>`;
                        }
                        
                        if (buyerLink) {
                            html += `<a href="${buyerLink}" target="_blank" class="text-success" style="font-size: 12px; text-decoration: none;">
                                <i class="fa fa-link"></i> B
                            </a>`;
                        }
                        
                        if (!sellerLink && !buyerLink) {
                            html += '<span class="text-muted" style="font-size: 12px;">-</span>';
                        }
                        
                        html += '</div>';
                        return html;
                    },
                    headerSort: false
                },
                {
                    title: "INV",
                    field: "INV",
                    hozAlign: "center",
                    width: 50,
                    sorter: "number"
                },
                {
                    title: "OV L30",
                    field: "L30",
                    hozAlign: "center",
                    width: 50,
                    sorter: "number"
                },
                {
                    title: "Dil",
                    field: "MC Dil%",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const INV = parseFloat(rowData.INV) || 0;
                        const OVL30 = parseFloat(rowData.L30) || 0;
                        
                        if (INV === 0) return '<span style="color: #6c757d;">0%</span>';
                        
                        const dil = (OVL30 / INV) * 100;
                        let color = '';
                        
                        if (dil < 25) color = '#dc3545'; // red
                        else if (dil >= 25 && dil < 50) color = '#28a745';
                        else color = '#e83e8c';
                        
                        return `<span style="color: ${color}; font-weight: 600;">${Math.round(dil)}%</span>`;
                    },
                    width: 50
                },
                {
                    title: "MC L60 Sold",
                    field: "MC L60",
                    hozAlign: "center",
                    width: 60,
                    sorter: "number",
                    headerTooltip: "Units sold in the prior 30 days (days 31-60), from marketplace order lines.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (false) return '<span style="color:#6c757d;">-</span>';
                        return Math.round(parseFloat(cell.getValue()) || 0);
                    }
                },
                {
                    title: "MC L30",
                    field: "MC L30",
                    hozAlign: "center",
                    width: 70,
                    sorter: "number",
                    headerTooltip: "Arrow compares MC L30 vs MC L60 Sold: green up = L30 is higher, red down = L30 is lower, grey = equal.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        const num = Math.round(parseFloat(cell.getValue()) || 0);
                        if (false) return '<span style="font-weight:600;">' + num + '</span>';
                        const l60 = Math.round(parseFloat(rowData["MC L60"]) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (num > l60) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (num < l60) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l60 > 0 ? Math.round(((num - l60) / l60) * 100) : (num > 0 ? 100 : 0);
                        const tip = 'MC L30 ' + num + ' vs MC L60 ' + l60 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + num +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                {
                    title: "0 Sold",
                    field: "zs_discount",
                    hozAlign: "center",
                    width: 78,
                    headerSort: true,
                    headerTooltip: "0 Sold Automation: green % OFF = a discount price is live on this SKU (no sale in 30 days; it is taken off when the SKU sells). 'queued' = 0 sold with stock, the next 10-minute run will discount it. Blank = no discount.",
                    sorter: function(a, b, aRow, bRow) { return window.MZS ? window.MZS.sorter(a, b, aRow, bRow) : 0; },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (!window.MZS) return '';
                        const sku = String(rowData.sku || rowData['(Child) sku'] || '');
                        return window.MZS.cellHtml(rowData, !!rowData.is_parent || /PARENT/i.test(sku));
                    }
                },
                {
                    title: "MC L7 Sold",
                    field: "MC L7",
                    hozAlign: "center",
                    width: 60,
                    sorter: "number",
                    headerTooltip: "Units sold in the last 7 Pacific days (through today), from marketplace order lines.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (false) return '<span style="color:#6c757d;">-</span>';
                        return Math.round(parseFloat(cell.getValue()) || 0);
                    }
                },
                {
                    title: "PMC L30",
                    field: "p_mc_l30",
                    hozAlign: "center",
                    width: 70,
                    sorter: "number",
                    headerTooltip: "Projected units sold (30-day pace) = MC L7 Sold \u00f7 7 \u00d7 30. Arrow compares PMC L30 vs MC L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                    mutator: function(value, data) {
                        return ((parseFloat(data["MC L7"]) || 0) / 7) * 30;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (false) return '<span style="color:#6c757d;">-</span>';
                        const p = Math.round(parseFloat(cell.getValue()) || 0);
                        const l30 = Math.round(parseFloat(rowData["MC L30"]) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                        const tip = 'PMC L30 ' + p + ' vs MC L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + p +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                {
                    title: "MC SQty",
                    field: "MC Sales Qty",
                    hozAlign: "center",
                    width: 60,
                    sorter: "number",
                    formatter: function(cell) {
                        let val = parseFloat(cell.getValue()) || 0;
                        return `<span style="font-weight: 600; color: #6f42c1;">${val}</span>`;
                    }
                },
                {
                    title: "NR/REQ",
                    field: "nr_req",
                    hozAlign: "center",
                    headerSort: false,
                    formatter: function(cell) {
                        let value = cell.getValue();
                        if (value === null || value === undefined || value === '' || value.trim() === '') {
                            value = 'REQ';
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
                        if (d.is_parent_summary || (d.Parent && String(d.Parent).startsWith('PARENT'))) return false;
                        const sku = String(d['(Child) sku'] || d.sku || d.SKU || '');
                        return !!sku && !String(d.Parent || '').toUpperCase().startsWith('PARENT');
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary || (rowData.Parent && String(rowData.Parent).startsWith('PARENT'))) return '';
                        const value = cell.getValue();
                        const std = parseFloat(value) || 0;
                        if (!value || std <= 0) return '';
                        const amzPrice = parseFloat(rowData['A Price'] || rowData.a_price || rowData.amazon_price || 0) || 0;
                        const channelPrice = parseFloat(rowData['MC Price'] || rowData.price || 0) || 0;
                        const comparePrice = amzPrice > 0 ? amzPrice : channelPrice;
                        const dot = macysStdPrcChangeDotHtml(std, comparePrice);
                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' +
                            dot + ('$' + std.toFixed(2)) + (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(rowData) : '') + '</span>';
                    }
                },
                {
                    title: "Std Diff",
                    field: "std_prc_diff",
                    hozAlign: "center",
                    width: 62,
                    headerTooltip: "Std Diff = (Std Prc - MC Price) / MC Price x 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target GROI), red = below -5%, green = the rest.",
                    sorter: function(a, b, aRow, bRow) {
                        const va = macysStdPrcDiffPct(aRow.getData());
                        const vb = macysStdPrcDiffPct(bRow.getData());
                        if (va === null && vb === null) return 0;
                        if (va === null) return 1;
                        if (vb === null) return -1;
                        return va - vb;
                    },
                    formatter: function(cell) {
                        return macysRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                    }
                },
                {
                    title: "Price",
                    field: "MC Price",
                    hozAlign: "center",
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary || (rowData.Parent && String(rowData.Parent).startsWith('PARENT'))) return '';
                        if (!isMacysListed(rowData)) {
                            return '<span style="color: #6c757d;">0</span>';
                        }
                        const value = parseFloat(cell.getValue() || 0);
                        const amazonPrice = parseFloat(rowData['A Price']) || 0;
                        
                        if (value === 0) {
                            return `<span style="color: #a00211; font-weight: 600;">$0.00 <i class="fas fa-exclamation-triangle" style="margin-left: 4px;"></i></span>`;
                        }
                        const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                        const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                        
                        // Show red if MC Price is less than Amazon Price
                        if (amazonPrice > 0 && value < amazonPrice) {
                            return `<span style="color: #a00211; font-weight: 600;">$${value.toFixed(2)}</span>${lmpTri}${purpleTri}`;
                        }
                        
                        // Show green if MC Price is greater than Amazon Price
                        if (amazonPrice > 0 && value > amazonPrice) {
                            return `<span style="color: #28a745; font-weight: 600;">$${value.toFixed(2)}</span>${lmpTri}${purpleTri}`;
                        }
                        
                        return `$${value.toFixed(2)}${lmpTri}${purpleTri}`;
                    },
                    width: 70
                },
                {
                    title: "A Price",
                    field: "A Price",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue());
                        if (value === null || value === 0 || isNaN(value)) {
                            return '<span style="color: #6c757d;">-</span>';
                        }
                        return `$${value.toFixed(2)}`;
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
                        const sku = rowData['(Child) sku'] || '';
                        const totalCompetitors = rowData.lmp_entries_total || 0;
                        const linkedSkus = Array.isArray(rowData.linked_lmp_skus) ? rowData.linked_lmp_skus : [];
                        const linkedSkusAttr = escAttr(JSON.stringify(linkedSkus));
                        const mcPrice = parseFloat(rowData['MC Price']) || 0;

                        let html = '<div style="display: flex; flex-direction: row; align-items: center; justify-content: center; gap: 4px; flex-wrap: nowrap;">';

                        if (!lmpPrice && totalCompetitors === 0) {
                            html += `<a href="#" class="view-lmp-competitors" data-sku="${escAttr(sku)}" data-linked-skus="${linkedSkusAttr}"
                                style="color: #999; text-decoration: none; cursor: pointer; font-size: 12px;" title="Add competitors">N/A</a>`;
                        } else if (lmpPrice) {
                            const finalPrice = parseFloat(lmpPrice) || 0;
                            const priceColor = (mcPrice > 0 && finalPrice < mcPrice) ? '#dc3545' : '#28a745';
                            html += `<span style="color: ${priceColor}; font-weight: 600; font-size: 14px;">$${finalPrice.toFixed(2)}</span>`;
                        }

                        if (totalCompetitors > 0) {
                            html += `<a href="#" class="view-lmp-competitors" data-sku="${escAttr(sku)}" data-linked-skus="${linkedSkusAttr}"
                                style="color: #007bff; text-decoration: none; cursor: pointer; font-size: 12px; font-weight: 600;" title="View competitors">${totalCompetitors}</a>`;
                        } else if (lmpPrice) {
                            html += `<a href="#" class="view-lmp-competitors" data-sku="${escAttr(sku)}" data-linked-skus="${linkedSkusAttr}"
                                style="color: #007bff; text-decoration: none; cursor: pointer; font-size: 11px;">
                                <i class="fa fa-plus"></i> Add
                            </a>`;
                        }

                        html += '</div>';
                        return html;
                    },
                    width: 100
                },
                {
                    title: "Sku Link LMP",
                    field: "linked_lmp_skus",
                    hozAlign: "left",
                    headerHozAlign: "center",
                    width: 220,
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
                    width: 52,
                    headerSort: false,
                    cssClass: "linked-sku-add-col",
                    formatter: linkedLmpSkuAddFormatter,
                    cellClick: function (e, cell) {
                        if (e.target.closest('.sku-link-lmp-add-btn')) {
                            e.preventDefault();
                            e.stopPropagation();
                            openLinkedSkuModal(cell.getRow().getData());
                        }
                    },
                },
                {
                    title: "<span style='color: #a00211;'>Missing</span>",
                    field: "Missing",
                    hozAlign: "center",
                    sorter: "string",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const inv = parseFloat(rowData['INV']) || 0;
                        const nrReq = rowData['nr_req'] || 'REQ';
                        
                        // Don't show for NR items or INV = 0
                        if (nrReq === 'NR' || inv === 0) {
                            return '';
                        }
                        
                        if (!isMacysListed(rowData)) {
                            return '<span style="color: #a00211; font-weight: 600;">M</span>';
                        }
                        return '';
                    },
                    width: 60
                },
                {
                    title: "GPFT%",
                    field: "GPFT%",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        if (!isMacysListed(cell.getRow().getData())) return '<span style="color: #6c757d;">-</span>';
                        const value = cell.getValue();
                        if (value === null || value === undefined) return '';
                        const percent = parseFloat(value);
                        const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'GPFT%', percent)) || '';
                        return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 50
                },
                {
                    title: "NPFT",
                    field: "PFT %",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        // Macys has no ads — NPFT% = GPFT%
                        const rowData = cell.getRow().getData();
                        if (!isMacysListed(rowData)) return '<span style="color: #6c757d;">-</span>';
                        const percent = parseFloat(rowData['GPFT%'] ?? cell.getValue());
                        if (!isFinite(percent)) return '';
                        const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'GPFT%', percent)) || '';
                        return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 50
                },
                {
                    title: "GROI%",
                    field: "ROI%",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        if (!isMacysListed(cell.getRow().getData())) return '<span style="color: #6c757d;">-</span>';
                        const value = cell.getValue();
                        if (value === null || value === undefined) return '';
                        const percent = parseFloat(value);
                        const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'NROI', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 50
                },
                {
                    title: "NROI",
                    field: "NROI",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        // Macys has no ads — NROI% = GROI% (ROI%)
                        if (!isMacysListed(cell.getRow().getData())) return '<span style="color: #6c757d;">-</span>';
                        const percent = parseFloat(cell.getRow().getData()['ROI%']);
                        if (!isFinite(percent)) return '';
                        const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'NROI', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 50
                },
                {
                    title: "Profit",
                    field: "Profit",
                    hozAlign: "center",
                    sorter: "number",
                    visible: false,
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        let color = value >= 0 ? '#28a745' : '#a00211';
                        return `<span style="color: ${color}; font-weight: 600;">$${value.toFixed(2)}</span>`;
                    },
                    width: 70
                },
                {
                    title: "Sales",
                    field: "Sales L30",
                    hozAlign: "center",
                    sorter: "number",
                    visible: false,
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        return `$${value.toFixed(2)}`;
                    },
                    width: 80
                },
                {
                    title: "LP",
                    field: "LP_productmaster",
                    hozAlign: "center",
                    sorter: "number",
                    visible: false,
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        return `$${value.toFixed(2)}`;
                    },
                    width: 60
                },
                {
                    title: "Ship",
                    field: "Ship_productmaster",
                    hozAlign: "center",
                    sorter: "number",
                    visible: false,
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        return `$${value.toFixed(2)}`;
                    },
                    width: 60
                },
                {
                    title: "<input type='checkbox' id='select-all-checkbox'>",
                    field: "_select",
                    hozAlign: "center",
                    headerSort: false,
                    width: 40,
                    visible: false, // shown while a Prc Mode is active
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isMacysParentRow(rowData)) return '';
                        const sku = rowData['(Child) sku'];
                        const isChecked = selectedSkus.has(sku) ? 'checked' : '';
                        return `<input type='checkbox' class='sku-select-checkbox' data-sku='${sku}' ${isChecked}>`;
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
                    headerTooltip: "Dil → Target GROI slabs (same rule as /amazon-tabulator-view). MC L30 = 0 still uses the Dil-matching slab (Dil = OV L30 ÷ Shopify INV). Diff above the threshold adds its points. If that S PRC < A Price, S PRC = A Price. This is the S PRC when the switch is on Sprc Dil (after the LMP cap and Std Prc maximum).",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isMacysParentRow(rowData)) return '';
                        if (typeof ebayDilGroiMetaForRow !== 'function') return '';
                        const meta = ebayDilGroiMetaForRow(rowData);
                        if (!meta || !(meta.sprc > 0)) return '';
                        const dilShown = (meta.rawSprc > 0) ? meta.rawSprc : meta.sprc;
                        let tip = 'Dil ' + (isFinite(meta.dil) ? meta.dil.toFixed(1) : '0') + '%'
                            + ' → ' + meta.label
                            + ' → GROI ' + meta.groi + '%'
                            + ' → $' + Number(dilShown).toFixed(2);
                        if (meta.amzApplied) {
                            tip += ' → A Price $' + Number(meta.sprc).toFixed(2);
                        }
                        return '<span title="' + String(tip).replace(/"/g, '&quot;') + '" style="font-weight:600;color:#6f42c1;">$'
                            + Number(dilShown).toFixed(2) + '</span>';
                    },
                    width: 78
                },
                {
                    title: "SPRICE",
                    field: "SPRICE",
                    hozAlign: "center",
                    headerTooltip: "The switch picks the rule and S PRC follows it at once. Sprc Dil: Dil slab Target GROI (OV L30 ÷ Shopify INV) when MC L30 > 0, or min GROI when MC L30 = 0, plus the Diff rule; at/above LMP (SNROI at LMP ≥ 20%) it becomes LMP × (1 − x%) by Dil band; Std Prc is the maximum. Std prc vs dil: Std Prc less its discounts. Out of box + sold uses Std Prc. If the price < A Price, S PRC = A Price. Clearance SKUs show C. Blue triangle = S PRC ≠ MC Price. Red = at/above LMP, orange = LMP above Std Prc, brown = capped at Std Prc. Hover for every rule used. Saved by the server right after a rule change.",
                    editable: false,
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    sorter: function(a, b, aRow, bRow) {
                        const va = macysDisplayedSprice(aRow.getData());
                        const vb = macysDisplayedSprice(bRow.getData());
                        if (!(va > 0) && !(vb > 0)) return 0;
                        if (!(va > 0)) return 1;
                        if (!(vb > 0)) return -1;
                        return va - vb;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isMacysParentRow(rowData)) return '';
                        let value = macysDisplayedSprice(rowData);
                        const hasCustom = rowData.has_custom_sprice;
                        const status = rowData.SPRICE_STATUS;
                        const live = parseFloat(rowData['MC Price']) || 0;
                        if (!(value > 0) && live > 0 && (hasCustom || status === 'applied' || status === 'pushed')) {
                            value = live;
                        }
                        const lmp = parseFloat(rowData.lmp_price) || 0;

                        let bgColor = '';
                        if (status === 'pushed') bgColor = 'background-color: #fff3cd;';
                        else if (status === 'applied') bgColor = 'background-color: #d4edda;';
                        else if (status === 'error') bgColor = 'background-color: #f8d7da;';
                        else if (hasCustom) bgColor = 'background-color: #e7f1ff;';

                        const clrMark = window.chClr ? chClr.markHtml(rowData) : '';
                        if (!(value > 0)) return clrMark;
                        // Sprc Dil: cap marks like /amazon-tabulator-view (red = LMP, orange = LMP above Std Prc, brown = Std Prc max).
                        // Std prc vs dil keeps the existing LMP mark.
                        let flags = null;
                        if (macysDilOn() && window.chClr && typeof chClr.capFlags === 'function' && !macysHasAmzCap(rowData)) {
                            const rawDil = macysUncappedDil(rowData);
                            if (rawDil > 0) {
                                const lmpNow = macysRowLmp(rowData);
                                flags = chClr.capFlags({
                                    raw: rawDil,
                                    shown: value,
                                    lmp: lmpNow,
                                    std: parseFloat(rowData.STANDARD_PRICE) || 0,
                                    sgroiAtLmp: macysSgroiAtPrice(rowData, lmpNow)
                                });
                            }
                        }
                        const cap = (!flags && window.SpriceLmpCap) ? SpriceLmpCap.apply(rowData, value) : null;
                        const overLmp = flags ? !!flags.color : (cap ? cap.alert : (lmp > 0 && value + 0.0001 >= lmp));
                        const redTri = flags
                            ? (flags.redTri + flags.reviewTri + flags.stdTri)
                            : (overLmp ? (cap ? cap.triangleHtml : '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="S PRC capped at LMP"></i>') : '');
                        const capColor = flags ? flags.color : (overLmp ? '#dc3545' : '');
                        const formatted = '$' + value.toFixed(2);
                        const priceHtml = capColor
                            ? `<span style="color:${capColor};font-weight:600;${bgColor} padding: 2px 6px; border-radius: 3px;">${formatted}</span>`
                            : `<span style="font-weight: 600; ${bgColor} padding: 2px 6px; border-radius: 3px;">${formatted}</span>`;
                        const amz = macysAmazonPriceForRow(rowData);
                        const amzLbl = macysHasAmzCap(rowData)
                            ? '<span class="macys-sprice-cap-lbl" title="S PRC raised to Amazon $'
                                + Number(amz).toFixed(2) + '">Amz</span>'
                            : '';
                        const blueTri = (live > 0 && Math.round(value * 100) !== Math.round(live * 100))
                            ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                + value.toFixed(2) + ' ≠ MC Price $' + live.toFixed(2) + '"></i>'
                            : '';
                        return `<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">${priceHtml}${amzLbl}${clrMark}${redTri}${blueTri}</span>`;
                    },
                    width: 118
                },
                {
                    title: "Push",
                    field: "push_status",
                    hozAlign: "center",
                    headerSort: true,
                    width: 52,
                    headerTooltip: "Price push status. Double tick = pushed to Macy. Cross = failed. Click to push or retry. If S PRC is below A Price, push uses A Price.",
                    sorter: function(a, b, aRow, bRow) {
                        const rank = function(d) {
                            const status = String((d && (d.push_status || d.SPRICE_STATUS)) || '');
                            if (status === 'pushed') return 4;
                            if (status === 'queued' || status === 'pushing' || status === 'processing') return 3;
                            if (status === 'error' || status === 'failed') return 2;
                            return macysCappedPushPrice(d) > 0 ? 1 : 0;
                        };
                        return rank(aRow.getData()) - rank(bRow.getData());
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isMacysParentRow(rowData)) return '';
                        const sku = String(rowData['(Child) sku'] || '');
                        const price = macysCappedPushPrice(rowData);
                        if (!sku || !(price > 0)) return '';
                        const status = String(rowData.push_status || rowData.SPRICE_STATUS || '');
                        const amz = macysAmazonPrice(rowData);
                        const pushedValue = rowData.SPRICE_PUSHED_VALUE;
                        const updatedAt = rowData.SPRICE_STATUS_UPDATED_AT || '';
                        const pushedBy = rowData.SPRICE_PUSHED_BY || '';
                        let icon = '<i class="fas fa-upload"></i>';
                        let color = '#0d6efd';
                        let tip = 'Push $' + price.toFixed(2) + ' to Macy';
                        if (amz > 0 && Math.abs(price - amz) <= 0.015 && (parseFloat(rowData.SPRICE) || 0) < amz - 0.0001) {
                            tip += ' (raised to A Price $' + amz.toFixed(2) + ')';
                        }
                        if (status === 'pushing' || status === 'processing' || status === 'queued') {
                            icon = '<i class="fas fa-spinner fa-spin"></i>';
                            color = '#ffc107';
                            tip = 'Pushing to Macy…';
                        } else if (status === 'pushed') {
                            icon = '<i class="fa-solid fa-check-double"></i>';
                            color = '#28a745';
                            tip = 'Pushed to Macy';
                        } else if (status === 'error' || status === 'failed') {
                            icon = '<i class="fa-solid fa-x"></i>';
                            color = '#dc3545';
                            tip = 'Push failed — click to retry';
                        }
                        if (pushedValue != null && pushedValue !== '') {
                            tip += ' | Last $' + (parseFloat(pushedValue) || 0).toFixed(2);
                        }
                        if (updatedAt) tip += ' | ' + updatedAt;
                        if (pushedBy) tip += ' | by ' + pushedBy;
                        return '<button type="button" class="macys-push-single-btn" data-sku="'
                            + sku.replace(/"/g, '&quot;') + '" data-price="' + price.toFixed(2)
                            + '" data-status="' + status.replace(/"/g, '&quot;')
                            + '" title="' + String(tip).replace(/"/g, '&quot;')
                            + '" style="border:none;background:none;color:' + color
                            + ';padding:0;cursor:pointer;font-size:16px;">' + icon + '</button>';
                    },
                    cellClick: function(e, cell) {
                        const t = e.target;
                        if (!t || typeof t.closest !== 'function') return;
                        const btn = t.closest('.macys-push-single-btn');
                        if (!btn) return;
                        e.preventDefault();
                        e.stopPropagation();
                        macysPushPriceForRow(cell.getRow());
                    }
                },
                {
                    title: "SGPFT",
                    field: "SGPFT",
                    hozAlign: "center",
                    sorter: function(a, b, aRow, bRow) {
                        return (macysSMetrics(aRow.getData()).sgpft ?? -1e9) - (macysSMetrics(bRow.getData()).sgpft ?? -1e9);
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isMacysParentRow(rowData)) return '';
                        const value = macysSMetrics(rowData).sgpft;
                        if (value === null || value === undefined) return '';
                        const percent = parseFloat(value);
                        const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'GPFT%', percent)) || '';
                        return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 50
                },
                {
                    title: "SNPFT",
                    field: "SPFT",
                    hozAlign: "center",
                    sorter: function(a, b, aRow, bRow) {
                        return (macysSMetrics(aRow.getData()).sgpft ?? -1e9) - (macysSMetrics(bRow.getData()).sgpft ?? -1e9);
                    },
                    formatter: function(cell) {
                        // Macys has no ads — SNPFT = SGPFT
                        const rowData = cell.getRow().getData();
                        if (isMacysParentRow(rowData)) return '';
                        const percent = parseFloat(macysSMetrics(rowData).sgpft);
                        if (!isFinite(percent)) return '';
                        const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'GPFT%', percent)) || '';
                        return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 50
                },
                {
                    title: "SNROI",
                    field: "SROI",
                    hozAlign: "center",
                    sorter: function(a, b, aRow, bRow) {
                        return (macysSMetrics(aRow.getData()).sroi ?? -1e9) - (macysSMetrics(bRow.getData()).sroi ?? -1e9);
                    },
                    formatter: function(cell) {
                        // Macys has no ads — SNROI = gross SROI (no Ads% cut)
                        const rowData = cell.getRow().getData();
                        if (isMacysParentRow(rowData)) return '';
                        const value = macysSMetrics(rowData).sroi;
                        if (value === null || value === undefined) return '';
                        const percent = parseFloat(value);
                        if (!isFinite(percent)) return '';
                        const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'NROI', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 50
                }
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

        // SKU Search functionality
        $('#sku-search, #parent-search').on('keyup', function() {
            table.setFilter([
                { field: '(Child) sku', type: 'like', value: $('#sku-search').val() || '' },
                { field: 'Parent', type: 'like', value: $('#parent-search').val() || '' }
            ]);
        });

        // NR/REQ dropdown change handler
        $(document).on('change', '.nr-req-dropdown', function() {
            const $cell = $(this).closest('.tabulator-cell');
            const $rowEl = $cell.closest('.tabulator-row');
            const row = table.getRow($rowEl[0]);
            const rowData = row.getData();
            const sku = rowData['(Child) sku'];
            const newValue = $(this).val();
            
            $.ajax({
                url: '{{ url("/macys-update-nr-req") }}',
                method: 'POST',
                data: {
                    sku: sku,
                    nr_req: newValue,
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    showToast(`${sku}: Status updated to ${newValue}`, 'success');
                    row.update({ nr_req: newValue });
                },
                error: function(xhr) {
                    showToast(`Failed to update status for ${sku}`, 'error');
                }
            });
        });

        // SPRICE cell edited - recalculate metrics only.
        table.on('cellEdited', function(cell) {
            const field = cell.getField();
            const row = cell.getRow();
            const data = row.getData();
            const value = cell.getValue();

            if (field === 'STANDARD_PRICE') {
                const sku = data['(Child) sku'] || data.sku || data.SKU;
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
                        applyMacysStandardPriceToLinkedRows(sku, saved, response.applied_skus);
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
        });

        // Copy SKU button handler
        $(document).on('click', '.copy-sku-btn', function(e) {
            e.stopPropagation();
            const sku = $(this).data('sku');
            navigator.clipboard.writeText(sku).then(() => {
                showToast(`Copied: ${sku}`, 'success');
            });
        });

        // Std Diff follows the row when Std Prc or the live Price changes.
        table.on('rowUpdated', function(row) {
            try {
                const c = row.getCell('std_prc_diff');
                if (!c) return;
                const el = c.getElement();
                el.innerHTML = macysRenderStdPrcDiff(el, row.getData());
            } catch (e) { /* ignore */ }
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
            const nrlFilter = $('#nrl-filter').val();
            const gpftFilter = $('#gpft-filter').val();
            const roiFilter = $('#roi-filter').val();
            const nroiFilter = $('#nroi-filter').val() || 'all';
            const npftFilter = $('#npft-filter').val() || 'all';
            const dilFilter = $('#dil-filter').val();

            // Clear all filters first
            table.clearFilter();

            // Inventory filter
            if (inventoryFilter === 'zero') {
                table.addFilter("INV", "=", 0);
            } else if (inventoryFilter === 'more') {
                table.addFilter("INV", ">", 0);
            }

            // NRL filter
            if (nrlFilter === 'REQ') {
                table.addFilter("nr_req", "=", "REQ");
            } else if (nrlFilter === 'NR') {
                table.addFilter("nr_req", "=", "NR");
            }

            // GPFT filter
            if (gpftFilter !== 'all') {
                if (gpftFilter === 'negative') {
                    table.addFilter("GPFT%", "<", 0);
                } else if (gpftFilter === '50plus') {
                    table.addFilter("GPFT%", ">=", 50);
                } else {
                    const [min, max] = gpftFilter.split('-').map(Number);
                    table.addFilter("GPFT%", ">=", min);
                    table.addFilter("GPFT%", "<", max);
                }
            }

            // ROI filter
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

            // NROI% filter — the NROI% column shows ROI% (no Ads% on Macys). Missing/NaN counts as 0.
            if (nroiFilter !== 'all') {
                table.addFilter(function(data) {
                    const net = parseFloat(data['ROI%']) || 0;
                    if (nroiFilter === 'lt-40') return net < 40;
                    if (nroiFilter === '40-70') return net >= 40 && net < 70;
                    if (nroiFilter === '70-125') return net >= 70 && net < 125;
                    if (nroiFilter === 'gte-125') return net >= 125;
                    return true;
                });
            }

            // NPFT% filter — the NPFT column shows GPFT% (no Ads% on Macys). Missing/NaN counts as 0.
            if (npftFilter !== 'all') {
                table.addFilter(function(data) {
                    const v = parseFloat(data['GPFT%']) || 0;
                    if (npftFilter === 'lte-10') return v <= 10;
                    if (npftFilter === '10-20') return v > 10 && v < 20;
                    if (npftFilter === '20-33') return v >= 20 && v < 33;
                    if (npftFilter === 'gte-33') return v >= 33;
                    return true;
                });
            }

            // DIL filter (OV L30 / Shopify INV * 100)
            if (dilFilter !== 'all') {
                table.addFilter(function(data) {
                    const inv = parseFloat(data['INV']) || 0;
                    const l30 = parseFloat(data.L30) || 0;
                    const dil = inv === 0 ? 0 : (l30 / inv) * 100;
                    
                    if (dilFilter === 'red') return dil < 25;
                    if (dilFilter === 'green') return dil >= 25 && dil < 50;
                    if (dilFilter === 'pink') return dil >= 50;
                    return true;
                });
            }

            // L30 / P-L30 arrow filters (same rounded rule as the column arrows)
            const l30TrendFilter = $('#l30-trend-filter').val();
            if (l30TrendFilter && l30TrendFilter !== 'all') {
                table.addFilter(function(data) {
                    if (false) return true;
                    const l30 = Math.round(parseFloat(data["MC L30"]) || 0);
                    const l60 = Math.round(parseFloat(data["MC L60"]) || 0);
                    if (l30TrendFilter === 'up') return l30 > l60;
                    if (l30TrendFilter === 'down') return l30 < l60;
                    if (l30TrendFilter === 'equal') return l30 === l60;
                    return true;
                });
            }
            const pl30TrendFilter = $('#pl30-trend-filter').val();
            if (pl30TrendFilter && pl30TrendFilter !== 'all') {
                table.addFilter(function(data) {
                    if (false) return true;
                    const p = Math.round(((parseFloat(data["MC L7"]) || 0) / 7) * 30);
                    const l30 = Math.round(parseFloat(data["MC L30"]) || 0);
                    if (pl30TrendFilter === 'up') return p > l30;
                    if (pl30TrendFilter === 'down') return p < l30;
                    if (pl30TrendFilter === 'equal') return p === l30;
                    return true;
                });
            }

            // Sold filter (based on MC L30). Driven by the #sold-filter dropdown — the
            // legacy 0 Sold / > 0 Sold badge clicks just toggle this dropdown value so
            // there is exactly one source of truth (mirrors Amazon tabulator behavior).
            const soldFilter = $('#sold-filter').val();
            if (soldFilter === 'zero') {
                table.addFilter("MC L30", "=", 0);
            } else if (soldFilter === 'sold') {
                table.addFilter("MC L30", ">", 0);
            }

            if (lessAmzFilterActive) {
                table.addFilter(function(data) {
                    const mcPrice = parseFloat(data['MC Price']) || 0;
                    const amazonPrice = parseFloat(data['A Price']) || 0;
                    return amazonPrice > 0 && mcPrice > 0 && mcPrice < amazonPrice;
                });
            }

            if (moreAmzFilterActive) {
                table.addFilter(function(data) {
                    const mcPrice = parseFloat(data['MC Price']) || 0;
                    const amazonPrice = parseFloat(data['A Price']) || 0;
                    return amazonPrice > 0 && mcPrice > 0 && mcPrice > amazonPrice;
                });
            }

            if (missingFilterActive) {
                table.addFilter(function(data) {
                    const inv = parseFloat(data['INV']) || 0;
                    const nrReq = data['nr_req'] || 'REQ';
                    return nrReq === 'REQ' && inv > 0 && !isMacysListed(data);
                });
            }
            if (lmpMissingFilterActive && window.LmpMissingBadge) {
                table.addFilter(function(data) {
                    return LmpMissingBadge.isMissingLmp(data);
                });
            }
            if (priceGtLmpFilterActive && window.PriceGtLmpBadge) {
                table.addFilter(function(data) {
                    return PriceGtLmpBadge.hasRedTriangle(data, 'MC Price');
                });
            }
            if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
                table.addFilter(function(data) {
                    return PriceLt80LmpBadge.hasPurpleTriangle(data, 'MC Price');
                });
            }
            if (blueTriangleFilterActive) {
                table.addFilter(function(data) {
                    return macysHasBlueTriangle(data);
                });
            }
            if (amzCapFilterActive) {
                table.addFilter(function(data) {
                    return macysHasAmzCap(data);
                });
            }

            // Clearance "C" header badge filter (Inv days clearance = YES)
            if (window.chClr && chClr.filterOn()) {
                table.addFilter(chClr.filterFn);
            }

            updateSummary();
        }

        if (window.LmpMissingBadge) {
            LmpMissingBadge.bind({
                badge: '#macys-lmp-missing-badge',
                getActive: function() { return lmpMissingFilterActive; },
                onToggle: function(on) {
                    lmpMissingFilterActive = on;
                    if (on) {
                        blueTriangleFilterActive = false;
                        amzCapFilterActive = false;
                    }
                    applyFilters();
                }
            });
        }
        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.bind({
                badge: '#macys-price-gt-lmp-badge',
                getActive: function() { return priceGtLmpFilterActive; },
                onToggle: function(on) {
                    priceGtLmpFilterActive = on;
                    if (on) {
                        blueTriangleFilterActive = false;
                        amzCapFilterActive = false;
                    }
                    applyFilters();
                }
            });
        }
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.bind({
                badge: '#macys-price-lt80-lmp-badge',
                getActive: function() { return priceLt80LmpFilterActive; },
                onToggle: function(on) {
                    priceLt80LmpFilterActive = on;
                    if (on) {
                        blueTriangleFilterActive = false;
                        amzCapFilterActive = false;
                    }
                    applyFilters();
                }
            });
        }

        $('#macys-blue-triangle-badge').on('click', function() {
            blueTriangleFilterActive = !blueTriangleFilterActive;
            if (blueTriangleFilterActive) {
                lmpMissingFilterActive = false;
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
                amzCapFilterActive = false;
                macysRevealBlueTriangleRows();
            }
            applyFilters();
        });
        $('#macys-amz-cap-badge').on('click', function() {
            amzCapFilterActive = !amzCapFilterActive;
            if (amzCapFilterActive) {
                lmpMissingFilterActive = false;
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
                blueTriangleFilterActive = false;
            }
            applyFilters();
        });

        $('#inventory-filter, #nrl-filter, #gpft-filter, #roi-filter, #nroi-filter, #npft-filter, #dil-filter, #sold-filter, #l30-trend-filter, #pl30-trend-filter').on('change', function() {
            applyFilters();
        });

        function updateSummary() {
            const data = table.getData('active').filter(row => {
                return !(row.Parent && row.Parent.startsWith('PARENT'));
            });

            let totalPft = 0, totalSales = 0, totalPrice = 0, priceCount = 0;
            let totalInv = 0, zeroSoldCount = 0, moreSoldCount = 0, totalDil = 0, dilCount = 0;
            let totalCogs = 0, totalRoi = 0, roiCount = 0;
            let missingCount = 0;
            let lessAmzCount = 0, moreAmzCount = 0;

            data.forEach(row => {
                totalPft += parseFloat(row.Profit) || 0;
                totalSales += parseFloat(row['Sales L30']) || 0;

                const roi = parseFloat(row['ROI%']) || 0;
                if (roi !== 0) {
                    totalRoi += roi;
                    roiCount++;
                }

                const price = parseFloat(row['MC Price']) || 0;
                const amazonPrice = parseFloat(row['A Price']) || 0;
                if (amazonPrice > 0 && price > 0 && price < amazonPrice) {
                    lessAmzCount++;
                }
                if (amazonPrice > 0 && price > 0 && price > amazonPrice) {
                    moreAmzCount++;
                }
                const inv = parseFloat(row.INV) || 0;
                const nrReq = row['nr_req'] || 'REQ';
                const isMissing = !isMacysListed(row);

                if (!isMissing && price > 0) {
                    totalPrice += price;
                    priceCount++;
                } else {
                    if (nrReq === 'REQ' && inv > 0) {
                        missingCount++;
                    }
                }

                totalInv += inv;
                const mcL30 = parseFloat(row['MC L30']) || 0;

                if (mcL30 === 0) {
                    zeroSoldCount++;
                } else if (mcL30 > 0) {
                    moreSoldCount++;
                }

                const dil = parseFloat(row['MC Dil%']) || 0;
                if (dil > 0) {
                    totalDil += dil;
                    dilCount++;
                }

                const lp = parseFloat(row['LP_productmaster']) || 0;
                totalCogs += lp * mcL30;

            });

            const avgPrice = priceCount > 0 ? totalPrice / priceCount : 0;
            const avgDil = dilCount > 0 ? totalDil / dilCount : 0;
            // ROI% = average of per-row ROI% — same formula as the BestBuy page (per-row ROI%
            // is computed with the Normal ship: (price*margin − lp − ship) / lp * 100).
            const avgRoi = roiCount > 0 ? totalRoi / roiCount : 0;
            // GPFT% = (Total PFT / Total Sales) * 100 — same aggregate formula as the eBay/BestBuy pages.
            const avgGpft = totalSales > 0 ? (totalPft / totalSales) * 100 : 0;
            $('#total-pft-amt-badge').text(`PFT: $${Math.round(totalPft).toLocaleString()}`);
            $('#total-sales-amt-badge').text(`Sales: $${Math.round(totalSales).toLocaleString()}`);
            $('#avg-gpft-badge').text(`GPFT: ${Math.round(avgGpft)}%`);
            // GROI from dollar totals when possible (matches /macys/daily-sales + master); else avg of row ROI%
            const groiBadge = totalCogs > 0 ? (totalPft / totalCogs) * 100 : avgRoi;
            $('#roi-percent-badge').text(`GROI: ${Math.round(groiBadge)}%`);
            $('#avg-price-badge').text(`Price: $${Math.round(avgPrice).toLocaleString()}`);
            $('#total-inv-badge').text(`Total INV: ${Math.round(totalInv).toLocaleString()}`);
            $('#zero-sold-count-badge').text(`0 Sold: ${zeroSoldCount}`);
            if (window.LmpMissingBadge && table) {
                LmpMissingBadge.update('#macys-lmp-missing-badge', table.getData(), 'macys');
            }
            if (window.PriceGtLmpBadge && table) {
                PriceGtLmpBadge.update('#macys-price-gt-lmp-badge', table.getData(), 'macys', 'MC Price');
            }
            if (window.PriceLt80LmpBadge && table) {
                PriceLt80LmpBadge.update('#macys-price-lt80-lmp-badge', table.getData(), 'macys', 'MC Price');
            }
            let blueTriangleCount = 0;
            let amzCapCount = 0;
            (table ? table.getData() : []).forEach(function(row) {
                if (macysHasBlueTriangle(row)) blueTriangleCount++;
                if (macysHasAmzCap(row)) amzCapCount++;
            });
            $('#macys-blue-triangle-badge').html(
                '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
            );
            $('#macys-amz-cap-badge').text('Amz ' + amzCapCount.toLocaleString());
            if (typeof syncMacysTriangleBadgeState === 'function') syncMacysTriangleBadgeState();
            $('#more-sold-count-badge').text(`> 0 Sold: ${moreSoldCount.toLocaleString()}`);
            $('#avg-dil-badge').text(`DIL%: ${Math.round(avgDil * 100)}%`);
            $('#total-cogs-badge').text(`COGS: $${Math.round(totalCogs).toLocaleString()}`);
            $('#missing-badge').text(`Miss: ${missingCount}`);
            $('#less-amz-badge').text(`< Amz: ${lessAmzCount.toLocaleString()}`);
            $('#more-amz-badge').text(`> Amz: ${moreAmzCount.toLocaleString()}`);
        
            if (window.AnalyticsDilBadge) {
                var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                    : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                    : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                    : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                AnalyticsDilBadge.paintFromRows(__dilRows);
            }
        }

        // Build Column Visibility Dropdown
        function buildColumnDropdown() {
            if (window.AnalyticsColVis) {
                window.AnalyticsColVis.install({
                    getTable: function() { return table; },
                    menuId: 'column-dropdown-menu',
                    storageKey: 'macys_col_cats_v1',
                    skipFields: ['_select'],
                    onSave: function() {
                        if (typeof saveColumnVisibilityToServer === 'function') saveColumnVisibilityToServer();
                    }
                });
                window.AnalyticsColVis.rebuild();
                return;
            }
            const columns = table.getColumns();
            let html = `<li>
                    <button type="button" id="show-all-columns-item" class="dropdown-item fw-bold">
                        <i class="fa fa-eye"></i> Show All Columns
                    </button>
                </li>
                <li><hr class="dropdown-divider"></li>`;
            
            columns.forEach(col => {
                const field = col.getField();
                const title = col.getDefinition().title;
                if (field && field !== '_select' && title && FORCED_HIDDEN_COLUMNS.indexOf(field) === -1) {
                    const isVisible = col.isVisible();
                    html += `<li class="dropdown-item">
                        <label style="cursor: pointer; display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" class="column-toggle" data-field="${field}" ${isVisible ? 'checked' : ''}>
                            ${title.replace(/<[^>]*>/g, '')}
                        </label>
                    </li>`;
                }
            });
            
            $('#column-dropdown-menu').html(html);
        }

        function saveColumnVisibilityToServer() {
            const visibility = {};
            table.getColumns().forEach(col => {
                const field = col.getField();
                if (field && field !== '_select') {
                    visibility[field] = col.isVisible();
                }
            });
            
            $.ajax({
                url: '/macys-pricing-column-visibility',
                method: 'POST',
                data: {
                    visibility: visibility,
                    _token: '{{ csrf_token() }}'
                }
            });
        }

        // Columns that must always stay hidden, regardless of saved state.
        const FORCED_HIDDEN_COLUMNS = ['Parent'];
        function enforceForcedHiddenColumns() {
            FORCED_HIDDEN_COLUMNS.forEach(field => {
                const col = table.getColumn(field);
                if (col) {
                    try { col.hide(); } catch (e) {}
                }
            });
        }

        function applyColumnVisibilityFromServer() {
            $.ajax({
                url: '/macys-pricing-column-visibility',
                method: 'GET',
                success: function(visibility) {
                    if (visibility && Object.keys(visibility).length > 0) {
                        Object.keys(visibility).forEach(field => {
                            const col = table.getColumn(field);
                            if (col) {
                                if (visibility[field]) {
                                    col.show();
                                } else {
                                    col.hide();
                                }
                            }
                        });
                    }
                    enforceForcedHiddenColumns();
                    buildColumnDropdown();
                }
            });
        }

        // Wait for table to be built
        table.on('tableBuilt', function() {
            buildColumnDropdown();
            applyColumnVisibilityFromServer();
            // Header "C n" badge: count of clearance SKUs, click to filter them. Cells repaint once the clearance list is loaded.
            if (window.chClr && typeof chClr.init === 'function') {
                chClr.init({
                    badgeId: 'macys-clearance-badge',
                    getTable: function() { return table; },
                    applyFilters: applyFilters
                });
            }
        });

        function macysWipeAllSpriceCells() {
            function wipeData(d) {
                if (!d || isMacysParentRow(d)) return;
                d.sprice_manual = false;
                if (typeof chPromoSpricePatch === 'function') {
                    Object.assign(d, chPromoSpricePatch(0), {
                        has_custom_sprice: false,
                        SGPFT: 0,
                        SPFT: 0,
                        SROI: 0,
                        sgpft: 0,
                        sroi: 0,
                    });
                } else {
                    d.SPRICE = 0;
                    d.sprice = 0;
                    d.has_custom_sprice = false;
                }
            }
            if (Array.isArray(allTableData)) allTableData.forEach(wipeData);
            if (!table) return;
            const blocked = typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                (table.getRows() || []).forEach(function(row) {
                    const d = row.getData() || {};
                    if (isMacysParentRow(d)) return;
                    if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                    else wipeData(d);
                    if (d.sprice_manual) { try { row.update({ sprice_manual: false }); } catch (e) { /* ignore */ } }
                });
            } finally {
                if (blocked) table.restoreRedraw();
            }
        }

        table.on('dataLoaded', function() {
            if (window.chClr && typeof chClr.refresh === 'function') chClr.refresh();
            setTimeout(function() {
                applyFilters();
            }, 100);
        });

        table.on('renderComplete', function() {
            setTimeout(function() {
                updateSummary();
            }, 100);
        });

        // Toggle column from dropdown
        document.getElementById("column-dropdown-menu").addEventListener("change", function(e) {
            if (e.target.classList.contains('column-toggle')) {
                const field = e.target.dataset.field;
                const col = table.getColumn(field);
                if (col) {
                    if (e.target.checked) {
                        col.show();
                    } else {
                        col.hide();
                    }
                    saveColumnVisibilityToServer();
                }
            }
        });

        // Show All Columns — now an item inside the Columns dropdown (delegated, menu is rebuilt dynamically)
        document.getElementById("column-dropdown-menu").addEventListener("click", function(e) {
            const showAll = e.target.closest('#show-all-columns-item');
            if (!showAll) return;
            e.preventDefault();
            table.getColumns().forEach(col => {
                if (col.getField() !== '_select' && FORCED_HIDDEN_COLUMNS.indexOf(col.getField()) === -1) {
                    col.show();
                }
            });
            enforceForcedHiddenColumns();
            buildColumnDropdown();
            saveColumnVisibilityToServer();
        });

        // Export Sheet button
        document.getElementById("export-btn").addEventListener("click", function() {
            const exportData = [];
            const visibleColumns = (window.tabDownloadColumns ? window.tabDownloadColumns(table) : table.getColumns().filter(col => col.isVisible() && col.getField() !== '_select'));
            // ^ every column of the page (shown or hidden), see js/tabulator-download-all-columns.js
            
            // Get headers
            const headers = visibleColumns.map(col => col.getDefinition().title || col.getField());
            exportData.push(headers);
            
            // Get filtered data
            const data = table.getData("active");
            data.forEach(row => {
                const rowData = [];
                visibleColumns.forEach(col => {
                    const field = col.getField();
                    let value = row[field];
                    
                    // Clean up values
                    if (value === null || value === undefined) {
                        value = '';
                    } else if (typeof value === 'number') {
                        value = parseFloat(value.toFixed(2));
                    }
                    rowData.push(value);
                });
                exportData.push(rowData);
            });
            
            // Create CSV
            let csv = '';
            exportData.forEach(row => {
                csv += row.map(cell => {
                    if (typeof cell === 'string' && (cell.includes(',') || cell.includes('"') || cell.includes('\n'))) {
                        return '"' + cell.replace(/"/g, '""') + '"';
                    }
                    return cell;
                }).join(',') + '\n';
            });
            
            // Download
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            link.setAttribute('href', url);
            link.setAttribute('download', 'macys_pricing_export_' + new Date().toISOString().slice(0,10) + '.csv');
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            
            showToast('Export downloaded successfully!', 'success');
        });
    });
</script>
@endsection

