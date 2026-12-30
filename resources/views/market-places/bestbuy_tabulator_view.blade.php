@extends('layouts.vertical', ['title' => 'Best Buy Pricing', 'sidenav' => 'condensed'])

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
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'bestbuy'])
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'css'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'bestbuy'])
        .sprice-lmp-alert {
            color: #dc3545;
            font-size: 11px;
            line-height: 1;
            margin-left: 4px;
            cursor: help;
        }
        /* Sku Link LMP: keep every row the same height (no wrapping badges). */
        .tabulator-cell.linked-sku-col { overflow: hidden; }
        .bestbuy-linked-skus {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            overflow-x: auto;
            overflow-y: hidden;
            white-space: nowrap;
            line-height: 1.4;
            padding: 2px 0;
            scrollbar-width: thin;
        }
        .bestbuy-linked-skus .linked-sku-badge-wrap { flex: 0 0 auto; margin-bottom: 0 !important; }
        .bestbuy-sprice-amz-lbl {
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
    @include('partials.lazy-chart-js')
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Best Buy Pricing',
        'sub_title' => 'Best Buy Pricing',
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
                                <span class="badge bg-info fs-6 p-2" id="avg-gpft-badge" style="color: black; font-weight: bold;">GPFT: 0%</span>
                                <span class="badge bg-secondary fs-6 p-2" id="roi-percent-badge" style="color: black; font-weight: bold;">ROI%: 0%</span>
                                <span class="badge bg-success fs-6 p-2" id="total-l30-badge" style="color: black; font-weight: bold;">BB L30: 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing & Sold">
                                <span class="badge fs-6 p-2" id="bestbuy-rows-badge"
                                    style="background-color:#343a40;color:#fff;font-weight:700;"
                                    title="Rows shown (SKUs, parent rows excluded). When a filter is on it reads shown / total.">Rows: 0</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'bestbuy'])
                                <span class="badge bg-danger fs-6 p-2" id="zero-sold-count-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter 0 sold items">0 Sold: 0</span>
                                <span class="badge fs-6 p-2" id="more-sold-count-badge" style="background-color: #28a745; color: white; font-weight: bold; cursor: pointer;" title="Click to filter items with sales">&gt; 0 Sold</span>
                                <span class="badge bg-danger fs-6 p-2" id="missing-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter missing prices">Miss: 0</span>
                                <span class="badge bg-danger fs-6 p-2" id="mapping-badge" style="color: white; font-weight: bold; cursor: pointer;" title="N Map: INV vs BB INV mismatch &gt; 3 units (same tolerance as Temu/Macys/eBay)">N Map: 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Amazon Comparison">
                                <span class="badge fs-6 p-2" id="bestbuy-amz-cap-badge"
                                    style="background-color:#fd7e14;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Amz: Dil S PRC was below A Price and was raised to Amz. Click to filter. Click again to clear."
                                    aria-label="S PRC raised to Amazon">Amz 0</span>
                                <span class="badge bg-danger fs-6 p-2" id="less-amz-badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter prices less than Amz">&lt; Amz</span>
                                <span class="badge fs-6 p-2" id="more-amz-badge" style="background-color: #28a745; color: white; font-weight: bold; cursor: pointer;" title="Click to filter prices greater than Amz">&gt; Amz</span>
                            </x-analytics-card>
                            <x-analytics-card title="Price & LMP Alerts">
                                <span class="badge bg-warning fs-6 p-2" id="avg-price-badge" style="color: black; font-weight: bold; display: none;">Price: $0</span>
                                @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'bestbuy-price-gt-lmp-badge', 'pglChannelKey' => 'bestbuy', 'pglPriceField' => 'BB Price'])
                                @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'bestbuy-price-lt80-lmp-badge', 'pltChannelKey' => 'bestbuy', 'pltPriceField' => 'BB Price'])
                                <span class="badge fs-6 p-2" id="bestbuy-blue-triangle-badge"
                                    style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Blue triangle: S PRC ≠ BB Price. Click to show only those rows. Click again to clear.">
                                    <i class="fas fa-exclamation-triangle"></i> 0</span>
                                <span class="badge fs-6 p-2" id="bestbuy-clearance-badge"
                                    style="background-color:#dc3545;color:#fff;font-weight:700;cursor:pointer;"
                                    title="C = Clearance SKUs (Inv days clearance = YES). Click to filter. Click again to clear."
                                    aria-label="Clearance SKUs">C 0</span>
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

                    <div class="d-flex gap-1" style="width: auto;" title="CVR = BB L30 ÷ OV L30">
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
                        <select id="cvr-filter" class="form-select form-select-sm"
                            style="width: auto; display: inline-block;">
                            <option value="all">CVR%</option>
                            <option value="0-0">0%</option>
                            <option value="0-3">0-3%</option>
                            <option value="3-7">3-7%</option>
                            <option value="7-13">7-13%</option>
                            <option value="13plus">13%+</option>
                        </select>
                    </div>

                    {{-- Sold dropdown (mirrors Amazon tabulator + every other /pricing page).
                         Backed by `BB L30`:
                           all  → no filter
                           sold → BB L30 > 0
                           zero → BB L30 = 0
                         Single source of truth — the existing #zero-sold-count-badge and
                         #more-sold-count-badge click handlers just toggle this dropdown so
                         badges + dropdown can never disagree. --}}
                    <select id="sold-filter" class="form-select form-select-sm"
                            style="width: auto; display: inline-block;"
                            title="Filter by BB L30 sold quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>

                    <select id="roi-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">ROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-75">40–75%</option>
                        <option value="75-125">75–125%</option>
                        <option value="gt125">125%+</option>
                    </select>

                    <select id="l30-trend-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;"
                        title="BB L30 arrow: Up = BB L30 &gt; BB L60 Sold, Down = BB L30 &lt; BB L60 Sold, Equal = same">
                        <option value="all" selected>BB L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>
                    <select id="pl30-trend-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;"
                        title="PBB L30 arrow: Up = PBB L30 &gt; BB L30, Down = PBB L30 &lt; BB L30, Equal = same">
                        <option value="all" selected>PBB L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>
                    <select id="nroi-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;" title="Filter by NROI% band">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>

                    <select id="npft-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;" title="Filter by NPFT% band">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>

                    {{-- DIL% multi-select: tick one or more bands (OR logic). None ticked = all. --}}
                    <div class="dropdown d-inline-block" id="dil-filter">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle bg-white text-dark" type="button"
                            id="dil-filter-btn" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                            aria-expanded="false" style="min-width: 90px;" title="Filter by DIL% (multiple selection)">
                            <span id="dil-filter-label">DIL%</span>
                        </button>
                        <ul class="dropdown-menu p-2" aria-labelledby="dil-filter-btn" style="min-width: 190px; white-space: nowrap;">
                            <li>
                                <label class="dropdown-item d-flex align-items-center gap-2 mb-0">
                                    <input type="checkbox" class="form-check-input mt-0 dil-filter-cb" value="red"> Red (&lt;25%)
                                </label>
                            </li>
                            <li>
                                <label class="dropdown-item d-flex align-items-center gap-2 mb-0">
                                    <input type="checkbox" class="form-check-input mt-0 dil-filter-cb" value="green"> Green (25-50%)
                                </label>
                            </li>
                            <li>
                                <label class="dropdown-item d-flex align-items-center gap-2 mb-0">
                                    <input type="checkbox" class="form-check-input mt-0 dil-filter-cb" value="pink"> Pink (50%+)
                                </label>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <button type="button" class="btn btn-sm btn-link w-100 text-decoration-none" id="dil-filter-clear">Clear</button>
                            </li>
                        </ul>
                    </div>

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

                    <div class="form-check form-switch d-inline-flex align-items-center gap-1 mb-0 ms-1"
                        title="Promotion ON/OFF. OFF = PRMT % and other promo values are not applied on this page.">
                        <input class="form-check-input" type="checkbox" role="switch" id="bestbuy-promo-switch"
                            {{ \App\Http\Controllers\MarketPlace\BestBuyPricingController::isPromoEnabled() ? 'checked' : '' }}>
                        <label class="form-check-label small fw-semibold" for="bestbuy-promo-switch">
                            Promotion <span id="bestbuy-promo-state">{{ \App\Http\Controllers\MarketPlace\BestBuyPricingController::isPromoEnabled() ? 'On' : 'Off' }}</span>
                        </label>
                    </div>

                    <button id="export-btn" class="btn btn-sm btn-info" title="Export CSV">
                        <i class="fas fa-file-excel"></i>
                    </button>
                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'bestbuy'])
                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'bestbuy'])
                    @include('partials.mirakl-zero-sold-automation', ['zsPart' => 'button', 'zsChannel' => 'bestbuy'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'bestbuy', 'amzRuleMode' => 'dec'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'bestbuy', 'amzRuleMode' => 'inc'])

                    <div class="btn-group">
                        <button type="button" id="mode-toggle-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode"><i class="fas fa-percent"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end" id="bestbuy-price-pct-dropdown">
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
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <!-- Discount Input Box (shown when SKUs are selected) -->
                <div id="discount-input-container" class="p-2 bg-light border-bottom" style="display: none;">
                    <div class="d-flex align-items-center gap-2">
                        <span id="selected-skus-count" class="fw-bold"></span>
                        <span id="discount-input-label" class="text-muted small d-none">Same Price ($):</span>
                        <span id="discount-type-select-wrap">
                        <select id="discount-type-select" class="form-select form-select-sm" style="width: 120px;">
                            <option value="percentage">Percentage</option>
                            <option value="value">Value ($)</option>
                        </select>
                        </span>
                        <input type="number" id="discount-percentage-input" class="form-control form-control-sm" 
                            placeholder="Enter %" step="0.01" style="width: 150px;">
                        <button id="apply-discount-btn" class="btn btn-primary btn-sm">Apply</button>
                        <button id="sugg-amz-prc-btn" class="btn btn-sm btn-info">
                            <i class="fas fa-copy"></i> Sugg Amz Prc
                        </button>
                        <button id="clear-sprice-btn" class="btn btn-danger btn-sm">
                            <i class="fas fa-eraser"></i> Clear SPRICE
                        </button>
                    </div>
                </div>
                <div id="bestbuy-table-wrapper" style="height: calc(100vh - 160px); display: flex; flex-direction: column;">
                    <!-- SKU & Parent Search -->
                    <div class="px-2 py-1 bg-light border-bottom d-flex flex-wrap gap-2 align-items-center">
                        <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Search Parent..." style="max-width: 220px;">
                        <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search SKU..." style="max-width: 220px;">
                    </div>
                    <!-- Table body -->
                    <div id="bestbuy-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Links Modal -->
    <div class="modal fade" id="bestbuyEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="bestbuyEditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="bestbuySellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="bestbuyBuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="bestbuySaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    <!-- LMP Competitors Modal (BestbuySkuCompetitor source) -->
    <div class="modal fade" id="lmpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fa fa-shopping-cart"></i> Best Buy Competitors for SKU: <span id="lmpSku"></span>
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
                                        <label class="form-label">Best Buy Item ID *</label>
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
                                            placeholder="https://www.bestbuy.com/...">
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
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'bestbuy'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'bestbuy'])
    @include('partials.mirakl-zero-sold-automation', ['zsPart' => 'modal', 'zsChannel' => 'bestbuy'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'bestbuy', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'bestbuy', 'amzRuleMode' => 'inc'])
@endsection

@section('script-bottom')
<script>
    // S PRC is saved + pushed by the server (bestbuy:sprc-dil-auto-push). The page only shows it.
    window.CH_STD_SERVER_OWNED = true;
    // A clearance SKU is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in both modes.
    window.CH_CLEARANCE_KEEPS_RULES = true;
    // The SNROI% column here is (S PRC x take-home - Ship BB - LP) / LP with no Ads%, so the SNROI Cap judges the same number.
    window.CH_PROMO_ADS_FN = function() { return 0; };
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'bestbuy'])
    @include('partials.lmp-ignore', ['lmpIgnorePart' => 'script'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'bestbuy'])
    @include('partials.mirakl-zero-sold-automation', ['zsPart' => 'script', 'zsChannel' => 'bestbuy'])
    @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
    @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'bestbuy', 'temuRuleLiveLabel' => 'Price'])
    let table = null;
    let allTableData = [];
    const COLUMN_VIS_KEY = "bestbuy_tabulator_column_visibility";
    /** Same as Temu / Macys / eBay: |INV − BB INV| ≤ this counts as MAP, not a mapping issue. */
    const BB_INV_MAP_TOLERANCE = 3;
    function bestbuyInvMappingDiff(ourInv, bbInv) {
        return Math.abs((parseFloat(ourInv) || 0) - (parseFloat(bbInv) || 0));
    }
    function isBestbuyInvMappingMismatch(ourInv, bbInv) {
        return bestbuyInvMappingDiff(ourInv, bbInv) > BB_INV_MAP_TOLERANCE;
    }

    let decreaseModeActive = false;
    let increaseModeActive = false;
    let samePriceModeActive = false;
    let targetSnroiModeActive = false;
    let targetSgroiModeActive = false;
    let selectedSkus = new Set();
    window.AnalyticsPricePush?.useGrid(selectedSkus, d => bestbuyDisplayedSprice(d));
    let priceGtLmpFilterActive = false;
    let priceLt80LmpFilterActive = false;
    let blueTriangleFilterActive = false;
    let amzCapFilterActive = false;
    let clearanceFilterActive = false;

    function isBbListed(rowData) {
        if (!rowData || isBestbuyParentRow(rowData)) return false;
        if (rowData.is_bb_inactive === true) return false;
        if (typeof rowData.is_missing_bb !== 'undefined') {
            return !rowData.is_missing_bb;
        }
        return (parseFloat(rowData['BB Price']) || 0) > 0;
    }
    function isBbInactive(rowData) {
        if (!rowData) return false;
        if (rowData.is_bb_inactive === true) return true;
        const flag = String(rowData.live_inactive || rowData.listing_status || '').toLowerCase();
        return ['inactive', 'offline', 'ended', 'disabled'].indexOf(flag) !== -1;
    }
    function bestbuyFindRowBySku(sku) {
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
    function bestbuyApplyLivePriceToRow(row, price) {
        if (!row || typeof row.getData !== 'function') return;
        const live = Number(price) || 0;
        if (!(live > 0)) return;
        const d = row.getData() || {};
        const percentage = parseFloat(d.percentage) || 0.80;
        const lp = parseFloat(d.LP_productmaster) || 0;
        const ship = parseFloat(d.Ship_productmaster) || 0;
        const units = parseFloat(d['BB L30']) || 0;
        const gpft = ((live * percentage - ship - lp) / live) * 100;
        const profit = (live * percentage - lp - ship) * units;
        const patch = {
            SPRICE_STATUS: 'pushed',
            push_status: 'pushed',
            SPRICE_PUSHED_VALUE: live,
            SPRICE: live,
            price: live,
            is_missing_bb: false,
            'Price Source': 'pushed',
            'GPFT%': Math.round(gpft * 100) / 100,
            'PFT %': Math.round(gpft * 100) / 100,
            'ROI%': lp > 0 ? Math.round(((live * percentage - lp - ship) / lp) * 100 * 100) / 100 : 0,
            Profit: Math.round(profit * 100) / 100,
            Total_pft: Math.round(profit * 100) / 100,
            'Sales L30': Math.round(live * units * 100) / 100,
            T_Sale_l30: Math.round(live * units * 100) / 100,
        };
        patch['BB Price'] = live;
        try { row.update(patch); } catch (e) { /* ignore */ }
        try { if (row.reformat) row.reformat(); } catch (e) { /* ignore */ }
    }
    window.bestbuyApplyLivePriceToRow = bestbuyApplyLivePriceToRow;

    function isBestbuyParentRow(row) {
        if (!row) return false;
        if (row.is_parent_summary || row.is_parent) return true;
        if (row.Parent && String(row.Parent).startsWith('PARENT')) return true;
        return false;
    }
    function bestbuyAmazonPrice(data) {
        return Math.round((Number(data && (data['A Price'] != null ? data['A Price'] : (data.a_price || data.amazon_price))) || 0) * 100) / 100;
    }
    function bestbuyRowLmp(data) {
        const entries = data && Array.isArray(data.lmp_entries) ? data.lmp_entries : [];
        if (entries.length && window.LmpIgnore && typeof LmpIgnore.l1 === 'function') {
            const n = Number(LmpIgnore.l1(entries));
            return (isFinite(n) && n > 0) ? Math.round(n * 100) / 100 : 0;
        }
        if (window.LmpIgnore && typeof LmpIgnore.effectiveLmp === 'function') {
            const n = Number(LmpIgnore.effectiveLmp(data));
            if (n > 0) return Math.round(n * 100) / 100;
            if (entries.length) return 0;
        }
        if (window.SpriceLmpCap && typeof SpriceLmpCap.lmpOf === 'function') {
            const n = Number(SpriceLmpCap.lmpOf(data));
            if (n > 0) return Math.round(n * 100) / 100;
        }
        const raw = parseFloat(data && data.lmp_price) || 0;
        return raw > 0 ? Math.round(raw * 100) / 100 : 0;
    }
    /** Saved S PRC (server job). */
    function bestbuyRawSavedSprice(data) {
        if (!data || isBestbuyParentRow(data)) return 0;
        const v = parseFloat(data.SPRICE);
        return isFinite(v) && v > 0 ? Math.round(v * 100) / 100 : 0;
    }
    /** Amz rule on display: a saved S PRC under A Price shows A Price right away, before the next server run re-saves it. */
    function bestbuySavedSprice(data) {
        const v = bestbuyRawSavedSprice(data);
        const amz = bestbuyAmazonPrice(data);
        if (v > 0 && amz > 0 && v + 0.0001 < amz) return amz;
        return v;
    }
    function bestbuySpriceRule() {
        return (typeof window.spriceActiveRule === 'function') ? window.spriceActiveRule() : 'std';
    }
    /** Amz rule: S PRC is never below A Price (it wins over the LMP cap; there is no Std max). */
    function bestbuyAmzFloor(data, price) {
        const p = Math.round((parseFloat(price) || 0) * 100) / 100;
        const amz = bestbuyAmazonPrice(data);
        return (p > 0 && amz > 0 && p + 0.0001 < amz) ? amz : p;
    }
    /** SGROI at a price: ((price x take-home - Ship BB - LP) / LP) x 100. null without LP or price. */
    function bestbuySgroiAtPrice(data, price) {
        const p = parseFloat(price);
        const lp = (typeof ebayDgLp === 'function') ? ebayDgLp(data) : (parseFloat(data && data.LP_productmaster) || 0);
        if (!(p > 0) || !(lp > 0)) return null;
        const ship = (typeof ebayDgShip === 'function') ? ebayDgShip(data) : (parseFloat(data && data.Ship_productmaster) || 0);
        const margin = (typeof ebayDilTakehomeMargin === 'function') ? ebayDilTakehomeMargin(data) : 0.80;
        return (((p * margin) - ship - lp) / lp) * 100;
    }
    /** Sprc Dil price before the LMP cap and the Amz floor: Dil slab + Diff points, with Ship BB (no Ads, no CVR overlay). 0 when the rule gives none. */
    function bestbuyDilRawSprice(data) {
        if (typeof ebayDilGroiMetaForRow !== 'function') return 0;
        const meta = ebayDilGroiMetaForRow(data);
        const n = meta ? Number(meta.rawSprc > 0 ? meta.rawSprc : meta.sprc) : 0;
        return n > 0 ? Math.round(n * 100) / 100 : 0;
    }
    /**
     * LMP cap, same as /amazon-tabulator-view: price at/above LMP and SNROI at LMP >= 20% -> S PRC = LMP x (1 - x%).
     * x = the SKU's Dil band (Sprc Dil modal, LMP cap table) for Sprc Dil; 0 for Std prc vs dil (S PRC = LMP).
     */
    function bestbuyApplyLmpCap(data, price, reducePct) {
        let out = Math.round((parseFloat(price) || 0) * 100) / 100;
        if (!(out > 0)) return 0;
        const lmp = bestbuyRowLmp(data);
        if (lmp > 0 && out + 0.0001 >= lmp) {
            const sg = bestbuySgroiAtPrice(data, lmp);
            if (sg === null || sg >= 20) {
                const pct = isFinite(Number(reducePct)) ? Number(reducePct) : 0;
                out = Math.round(lmp * (1 - pct / 100) * 100) / 100;
            }
        }
        return out;
    }
    /** Sprc Dil switch ON: the Dil price, then the LMP cap by Dil band. No Std Prc maximum. (The Amz floor runs after.) */
    function bestbuyCapDilSprice(data, raw) {
        const pct = (typeof window.ebayLmpReducePctForRow === 'function') ? Number(window.ebayLmpReducePctForRow(data)) : 3;
        return bestbuyApplyLmpCap(data, raw, isFinite(pct) ? pct : 3);
    }
    /**
     * The rule price of the ON switch worked out live: { pre, final }. pre = after the LMP cap (no Std max),
     * final = after the Amz floor. null while the rules load or when the row has none.
     */
    function bestbuyLiveRuleParts(data) {
        if (!data || isBestbuyParentRow(data)) return null;
        try {
            // Both switches OFF: no rule prices anything, the saved S PRC stays as it is.
            if (bestbuySpriceRule() === 'none') return null;
            // Hand-set S PRC (manual increase / decrease, Price Increase modal): shown exactly as saved. The rule price and its
            // Amz floor do not replace it; bestbuySavedSprice() lifts it to A Price only when it is BELOW A Price.
            if (data.sprice_manual && bestbuyRawSavedSprice(data) > 0) return null;
            // Clearance (Inv days clearance = YES): only the Clearance Target NROI% prices it, in either mode. No slab, Diff, LMP, Std or A Price rule.
            if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) {
                const cp = typeof window.ebayClearancePriceForRow === 'function' ? (Number(window.ebayClearancePriceForRow(data)) || 0) : 0;
                return cp > 0 ? { pre: cp, final: cp } : null;
            }
            let pre = 0;
            if (bestbuySpriceRule() === 'dil') {
                if (window._ebayDilRulesLoaded !== true) return null;
                const raw = bestbuyDilRawSprice(data);
                pre = raw > 0 ? bestbuyCapDilSprice(data, raw) : 0;
            } else {
                if (window.__chStdSettled !== true) return null;
                const std = (typeof window.chStdPriceForRow === 'function') ? (Number(window.chStdPriceForRow(data)) || 0) : 0;
                pre = std > 0 ? bestbuyApplyLmpCap(data, std, 0) : 0;
            }
            if (!(pre > 0)) return null;
            return { pre: pre, final: bestbuyAmzFloor(data, pre) };
        } catch (e) { /* rules not loaded yet */ }
        return null;
    }
    function bestbuyLiveRuleSprice(data) {
        const parts = bestbuyLiveRuleParts(data);
        return parts ? parts.final : 0;
    }
    window.bestbuyLiveRuleSprice = bestbuyLiveRuleSprice;
    /** Live rule price first (so a switch or rule edit repaints at once), else the saved S PRC. */
    function bestbuyDisplayedSprice(data) {
        const live = bestbuyLiveRuleSprice(data);
        if (live > 0) return live;
        return bestbuySavedSprice(data);
    }
    function bestbuyShownSprice(data) { return bestbuyDisplayedSprice(data); }
    function bestbuyAmzPrice(data) { return bestbuyAmazonPrice(data); }
    /**
     * Same as /macys-pricing: the S PRC the cell shows. Rule / saved price first; if that is blank and the
     * row was applied, pushed, or hand-set, use the live BB Price so SGPFT / SGROI are not computed from $0.
     */
    function bestbuySpriceForMetrics(rowData) {
        if (!rowData || isBestbuyParentRow(rowData)) return 0;
        const v = bestbuyDisplayedSprice(rowData);
        if (v > 0) return v;
        const live = parseFloat(rowData['BB Price']) || 0;
        const status = rowData.SPRICE_STATUS;
        if (live > 0 && (rowData.has_custom_sprice || status === 'applied' || status === 'pushed')) return live;
        return 0;
    }
    window.bestbuySpriceForMetrics = bestbuySpriceForMetrics;
    /** SGPFT / SGROI from the S PRC the cell shows. Blank S PRC stays blank — a $0 price is not a −ROI. */
    function bestbuySMetrics(rowData) {
        if (!rowData || isBestbuyParentRow(rowData)) return { sgpft: null, sroi: null };
        const p = bestbuySpriceForMetrics(rowData);
        if (!(p > 0)) return { sgpft: null, sroi: null };
        const lp = parseFloat(rowData.LP_productmaster) || 0;
        const ship = parseFloat(rowData.Ship_productmaster) || 0;
        const margin = parseFloat(rowData.percentage) || 0.80;
        const gross = p * margin - ship - lp;
        return {
            sgpft: (gross / p) * 100,
            sroi: lp > 0 ? (gross / lp) * 100 : null
        };
    }
    window.bestbuySMetrics = bestbuySMetrics;
    /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
    function bestbuyDiffCfgNow() {
        const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
        return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
    }
    /** Std Diff % = (Std Prc - Price) / Price x 100, same as /amazon-tabulator-view. null when either is missing. */
    function bestbuyStdPrcDiffPct(rowData) {
        if (!rowData || isBestbuyParentRow(rowData)) return null;
        const std = parseFloat(rowData.STANDARD_PRICE) || 0;
        const price = parseFloat(rowData['BB Price']) || 0;
        if (!(std > 0) || !(price > 0)) return null;
        return ((std - price) / price) * 100;
    }
    /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
    function bestbuyRenderStdPrcDiff(el, rowData) {
        const pct = bestbuyStdPrcDiffPct(rowData);
        let html = '';
        let bg = '';
        let color = '';
        if (pct !== null) {
            if (pct > bestbuyDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
    // The Sprc Dil Diff rule reads Std Prc and the Best Buy price from these two columns.
    window.ebayDiffStdPrice = function(d) { return parseFloat(d && d.STANDARD_PRICE) || 0; };
    window.ebayDiffLivePrice = function(d) { return parseFloat(d && d['BB Price']) || 0; };
    /** Repaint every S PRC dependent cell from the rule now ON (switch, or a rule edit). No row writes, no scroll jump. */
    function bestbuyRefreshSpriceCells() {
        if (typeof table === 'undefined' || !table || typeof table.getRows !== 'function') return;
        try {
            (table.getRows('visible') || []).forEach(function(row) {
                try { if (row && typeof row.reformat === 'function') row.reformat(); } catch (e) { /* ignore */ }
            });
        } catch (e) { /* ignore */ }
        try { if (typeof updateSummary === 'function') updateSummary(); } catch (e2) { /* ignore */ }
    }
    window.bestbuyRefreshSpriceCells = bestbuyRefreshSpriceCells;
    // Switch Sprc Dil <-> Std prc vs dil: repaint at once from the ON rule. The server saves the same S PRC right after the response.
    window.spriceOnRuleSwitched = function() { bestbuyRefreshSpriceCells(); };
    // A Sprc Dil edit (slab, Diff, LMP cap) was saved: the cells repaint from the new rule; the server saves it too.
    window.ebayOnDilRulesSaved = function() { bestbuyRefreshSpriceCells(); };
    // Rules and the clearance list finish loading after the first paint: repaint once so no S PRC stays blank.
    $(document).on('chStd:settled', function() { bestbuyRefreshSpriceCells(); });
    function bestbuyRowSpriceForAlert(data) {
        return bestbuyDisplayedSprice(data);
    }
    window.bestbuyDisplayedSprice = bestbuyDisplayedSprice;

    /** Amz rule: S PRC was raised to A Price (server flag AMZ_CAPPED, or a saved S PRC still under A Price). */
    function bestbuyHasAmzCap(data) {
        if (isBestbuyParentRow(data)) return false;
        if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) return false;
        const amz = bestbuyAmazonPrice(data);
        const shown = bestbuyDisplayedSprice(data);
        if (!(amz > 0) || !(shown > 0) || Math.abs(shown - amz) > 0.015) return false;
        const liveParts = bestbuyLiveRuleParts(data);
        if (liveParts) return liveParts.pre + 0.0001 < amz;
        const flag = data && (data.AMZ_CAPPED === true || data.AMZ_CAPPED === 1 || data.AMZ_CAPPED === '1');
        if (bestbuyRawSavedSprice(data) + 0.0001 < amz) return true;
        if (!flag) return false;
        // Stale flag guard: the rule price (before the Amz floor) is already at or above A Price and no LMP is
        // pulling it under A Price, so S PRC only equals A Price. Equal is not "raised", so no Amz label.
        const uncapped = parseFloat(data && data.SPRICE_UNCAPPED);
        const lmp = bestbuyRowLmp(data);
        const lmpBelowAmz = lmp > 0 && lmp + 0.0001 < amz;
        if (isFinite(uncapped) && uncapped > 0 && uncapped + 0.0001 >= amz && !lmpBelowAmz) return false;
        return true;
    }
    function bestbuyHasBlueTriangle(data) {
        if (isBestbuyParentRow(data) || !isBbListed(data)) return false;
        if (!(parseFloat(data && data.INV) > 0)) return false;
        const sprice = bestbuyRowSpriceForAlert(data);
        const price = parseFloat(data && data['BB Price']) || 0;
        return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
    }
    window.bestbuyHasBlueTriangle = bestbuyHasBlueTriangle;
    function syncBestbuyTriangleBadgeState() {
        $('#bestbuy-blue-triangle-badge').css({
            outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
            outlineOffset: blueTriangleFilterActive ? '2px' : ''
        });
        $('#bestbuy-amz-cap-badge').css({
            outline: amzCapFilterActive ? '3px solid #ffc107' : '',
            outlineOffset: amzCapFilterActive ? '2px' : ''
        });
        $('#bestbuy-clearance-badge').css({
            outline: clearanceFilterActive ? '3px solid #ffc107' : '',
            outlineOffset: clearanceFilterActive ? '2px' : ''
        });
    }

    /** Std Prc vs Amz/channel price: reduce / hold / increase → red / yellow / green. */
    function bestbuyStdPrcChangeDotMeta(stdPrc, comparePrice) {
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

    function bestbuyStdPrcChangeDotHtml(stdPrc, comparePrice) {
        const meta = bestbuyStdPrcChangeDotMeta(stdPrc, comparePrice);
        if (!meta) return '';
        return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
            'background:' + meta.color + ';flex-shrink:0;" title="' + meta.title + ' — Std Prc (shared with Amazon)"></span>';
    }

    function applyBestbuyStandardPriceToLinkedRows(sku, std, appliedSkus) {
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
            if (!d || d.is_parent_summary || d.is_parent) return;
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
        applyBestbuyStandardPriceToLinkedRows(sku, saved, detail.applied_skus);
    });
    
    // Toast notification function
    function showToast(message, type = 'info') {
        const toastContainer = document.querySelector('.toast-container');
        if (!toastContainer) return;
        
        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-white bg-${type === 'error' ? 'danger' : type === 'success' ? 'success' : type === 'warning' ? 'warning' : 'info'} border-0`;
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

    $(document).ready(function() {
        function bestbuyAnyPriceModeActive() {
            return decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive;
        }
        function bestbuyTargetModeActive() {
            return targetSnroiModeActive || targetSgroiModeActive;
        }

        // Prc Mode button look (Amazon style)
        function bestbuyPrcModeBtnUi() {
            const $b = $('#mode-toggle-btn');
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
            if (bestbuyTargetModeActive()) {
                $('#discount-type-select-wrap').hide();
                $('#discount-input-label').removeClass('d-none').text(targetSnroiModeActive ? 'Target SNROI (%):' : 'Target SGROI (%):');
                $input.attr('placeholder', 'e.g. 25 (can be negative)').attr('step', '0.01').removeAttr('min').removeAttr('max');
            } else if (samePriceModeActive) {
                $('#discount-type-select-wrap').hide();
                $('#discount-input-label').removeClass('d-none').text('Same Price ($):');
                $input.attr('placeholder', 'Enter price (e.g. 19.99)').attr('step', '0.01');
            } else {
                $('#discount-type-select-wrap').show();
                $('#discount-input-label').addClass('d-none');
                $input.attr('placeholder', $('#discount-type-select').val() === 'percentage' ? 'Enter %' : 'Enter $');
            }
        }

        // Discount type dropdown change handler
        $('#discount-type-select').on('change', function() {
            if (samePriceModeActive || bestbuyTargetModeActive()) return;
            syncDiscountInputUi();
        });

        // Prc Mode dropdown: Decrease / Increase / Same Price / Target SNROI% / Target SGROI% / Cancel
        $(document).on('click', '#bestbuy-price-pct-dropdown a[data-mode]', function(e) {
            e.preventDefault();
            const mode = $(this).data('mode');
            const selectColumn = table.getColumn('_select');
            decreaseModeActive = (mode === 'decrease');
            increaseModeActive = (mode === 'increase');
            samePriceModeActive = (mode === 'same');
            targetSnroiModeActive = (mode === 'target_snroi');
            targetSgroiModeActive = (mode === 'target_sgroi');
            $('#discount-percentage-input').val('');

            if (bestbuyAnyPriceModeActive()) {
                selectColumn.show();
            } else {
                selectColumn.hide();
                selectedSkus.clear();
                updateSelectedCount();
            }
            bestbuyPrcModeBtnUi();
            syncDiscountInputUi();
        });

        // Prc Mode menu: Clear SPRICE. With SKUs selected it clears them; otherwise it shows the select column so SKUs can be picked.
        $(document).on('click', '#menu-clear-sprice-btn', function(e) {
            e.preventDefault();
            if (selectedSkus.size > 0) {
                clearSpriceForSelected();
                return;
            }
            const selectColumn = table.getColumn('_select');
            if (selectColumn) selectColumn.show();
            showToast('Select SKUs, then click Clear SPRICE', 'info');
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

        // Sugg Amz Prc button
        $('#sugg-amz-prc-btn').on('click', function() {
            applySuggestAmazonPrice();
        });

        // Clear SPRICE button
        $('#clear-sprice-btn').on('click', function() {
            clearSpriceForSelected();
        });

        // Sold badges just toggle the #sold-filter dropdown so the dropdown stays the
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

        // < Amz badge click handler - filter prices less than Amazon
        let lessAmzFilterActive = false;
        $('#less-amz-badge').on('click', function() {
            lessAmzFilterActive = !lessAmzFilterActive;
            moreAmzFilterActive = false; // Deactivate the other filter
            applyFilters();
        });

        // > Amz badge click handler - filter prices greater than Amazon
        let moreAmzFilterActive = false;
        $('#more-amz-badge').on('click', function() {
            moreAmzFilterActive = !moreAmzFilterActive;
            lessAmzFilterActive = false; // Deactivate the other filter
            applyFilters();
        });

        // MISSING badge click handler - filter only (no column hiding)
        let missingFilterActive = false;
        $('#missing-badge').on('click', function() {
            missingFilterActive = !missingFilterActive;
            mappingFilterActive = false; // Deactivate N Map filter
            applyFilters();
        });

        // N Map badge click handler - filter only (no column hiding)
        let mappingFilterActive = false;
        $('#mapping-badge').on('click', function() {
            mappingFilterActive = !mappingFilterActive;
            missingFilterActive = false; // Deactivate missing filter
            applyFilters();
        });

        // Update selected count display
        function updateSelectedCount() {
            window.AnalyticsPricePush?.setSelection(selectedSkus);
            const count = selectedSkus.size;
            $('#selected-skus-count').text(`${count} SKU${count !== 1 ? 's' : ''} selected`);
            $('#discount-input-container').toggle(count > 0);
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

        // Custom price rounding function to round to .99 endings
        function roundToRetailPrice(price) {
            if (price < 20.99) {
                return +price.toFixed(2);
            }
            // Round to the nearest dollar and subtract 0.01 to make it .99
            const roundedDollar = Math.ceil(price);
            return roundedDollar - 0.01;
        }

        // Target SNROI% / SGROI%: exact S PRC (2 decimals, no .99 rounding).
        // This page's SNROI% has no Ads% (CH_PROMO_ADS_FN = 0), so SNROI = SGROI = (S*takehome - Ship BB - LP) / LP * 100
        //   => S = (LP*(1+T/100) + Ship) / takehome   (same helpers as bestbuySgroiAtPrice)
        function applyTargetPrice(target, kind) {
            let updatedCount = 0;
            let skippedCount = 0;
            const updates = [];

            selectedSkus.forEach(sku => {
                const rows = table.searchRows("(Child) sku", "=", sku);
                if (!rows.length) { skippedCount++; return; }
                const row = rows[0];
                const rowData = row.getData();
                const lp = (typeof ebayDgLp === 'function') ? ebayDgLp(rowData) : (parseFloat(rowData.LP_productmaster) || 0);
                const ship = (typeof ebayDgShip === 'function') ? ebayDgShip(rowData) : (parseFloat(rowData.Ship_productmaster) || 0);
                const margin = (typeof ebayDilTakehomeMargin === 'function') ? ebayDilTakehomeMargin(rowData) : 0.80;
                if (!(lp > 0) || !(margin > 0)) { skippedCount++; return; }
                let newSprice = parseFloat(((lp * (1 + target / 100) + ship) / margin).toFixed(2));
                if (!isFinite(newSprice) || newSprice <= 0) { skippedCount++; return; }
                // A Price floor: the higher of the target price and A Price.
                if (!(typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData))) newSprice = bestbuyAmzFloor(rowData, newSprice);

                const gross = (newSprice * margin) - ship - lp;
                const sgpft = (gross / newSprice) * 100;
                row.update({
                    SPRICE: newSprice,
                    SGPFT: sgpft,
                    SPFT: sgpft,
                    SROI: (gross / lp) * 100,
                    has_custom_sprice: true,
                    sprice_manual: true
                });
                updates.push({ sku: sku, sprice: newSprice });
                updatedCount++;
            });

            if (updates.length > 0) {
                saveSpriceUpdates(updates);
            }
            let msg = `Target ${kind === 'snroi' ? 'SNROI%' : 'SGROI%'} applied to ${updatedCount} SKU(s)`;
            if (skippedCount > 0) msg += `, ${skippedCount} skipped (LP <= 0 / invalid)`;
            showToast(msg, updatedCount > 0 ? 'success' : 'warning');
            $('#discount-percentage-input').val('');
        }

        // Apply discount to selected SKUs (based on BB Price)
        function applyDiscount() {
            const discountType = $('#discount-type-select').val();
            const discountValue = parseFloat($('#discount-percentage-input').val());

            if (bestbuyTargetModeActive()) {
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
            
            if (isNaN(discountValue) || discountValue === 0) {
                showToast(samePriceModeActive ? 'Please enter a price (e.g. 19.99)' : 'Please enter a valid discount value', 'error');
                return;
            }

            if (selectedSkus.size === 0) {
                showToast('Please select at least one SKU', 'error');
                return;
            }
            
            let updatedCount = 0;
            const updates = []; // Store updates for backend saving
            
            // Loop through selected SKUs
            selectedSkus.forEach(sku => {
                const rows = table.searchRows("(Child) sku", "=", sku);
                
                if (rows.length > 0) {
                    const row = rows[0];
                    const rowData = row.getData();
                    const currentPrice = parseFloat(rowData['BB Price']) || 0;
                    
                    if (samePriceModeActive || currentPrice > 0) {
                        let newSprice;
                        
                        if (samePriceModeActive) {
                            // The ONE price the user typed, applied to every selected SKU.
                            newSprice = Math.max(0.99, +discountValue.toFixed(2));
                        } else if (discountType === 'percentage') {
                            if (increaseModeActive) {
                                newSprice = currentPrice * (1 + discountValue / 100);
                            } else {
                                newSprice = currentPrice * (1 - discountValue / 100);
                            }
                        } else {
                            if (increaseModeActive) {
                                newSprice = currentPrice + discountValue;
                            } else {
                                newSprice = currentPrice - discountValue;
                            }
                        }
                        
                        // Apply retail price rounding (round to .99 endings)
                        if (!samePriceModeActive) newSprice = roundToRetailPrice(newSprice);
                        
                        // Ensure minimum price
                        newSprice = Math.max(0.99, newSprice);
                        // A Price floor: the higher of the computed price and A Price.
                        if (!(typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData))) newSprice = bestbuyAmzFloor(rowData, newSprice);
                        
                        // Update SPRICE in table
                        row.update({
                            SPRICE: newSprice,
                            has_custom_sprice: true,
                            sprice_manual: true
                        });
                        const metrics = bestbuySMetrics(row.getData());
                        row.update({ SGPFT: metrics.sgpft, SPFT: metrics.sgpft, SROI: metrics.sroi });
                        row.reformat();
                        
                        // Store update for backend saving
                        updates.push({
                            sku: sku,
                            sprice: newSprice
                        });
                        
                        updatedCount++;
                    }
                }
            });
            
            // Save to backend if there are updates.
            // Same Price saves the typed price exactly, like /macys-pricing: clearFirst:false skips the
            // LMP / Std Prc rule caps, which would give each SKU a different price. A Price stays the floor.
            if (updates.length > 0) {
                saveSpriceUpdates(updates, samePriceModeActive ? { clearFirst: false } : {});
            }
            
            showToast(samePriceModeActive
                ? `Same Price applied to ${updatedCount} SKU(s)`
                : `${increaseModeActive ? 'Increase' : 'Discount'} applied to ${updatedCount} SKU(s) based on BB Price`, 'success');
            $('#discount-percentage-input').val('');
        }

        // Apply Amazon suggested price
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
                const rows = table.searchRows("(Child) sku", "=", sku);
                
                if (rows.length > 0) {
                    const row = rows[0];
                    const rowData = row.getData();
                    const amazonPrice = parseFloat(rowData['A Price']);
                    
                    if (amazonPrice && amazonPrice > 0) {
                        // Update the row
                        row.update({
                            SPRICE: amazonPrice,
                            sprice_manual: true
                        });
                        
                        // Store update for backend saving
                        updates.push({
                            sku: sku,
                            sprice: amazonPrice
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
                saveSpriceUpdates(updates);
            }
            
            let message = `Amz price applied to ${updatedCount} SKU(s)`;
            if (noAmazonPriceCount > 0) {
                message += ` (${noAmazonPriceCount} SKU(s) had no Amz price or not found)`;
            }
            
            showToast(message, updatedCount > 0 ? 'success' : 'warning');
        }

        // Save SPRICE updates to backend (unified function for all SPRICE updates)
        function saveSpriceUpdates(updates, opts) {
            opts = opts || {};
            if (typeof chPromoBatchClearThenSave === 'function' && opts.clearFirst !== false) {
                chPromoBatchClearThenSave(updates, function(next) {
                    saveSpriceUpdates(next, Object.assign({}, opts, { clearFirst: false }));
                }, {
                    paint: true,
                    wipeFn: function(zeros) {
                        return $.ajax({
                            url: '/bestbuy-save-sprice',
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                            data: { updates: zeros }
                        });
                    }
                });
                return;
            }
            $.ajax({
                url: '/bestbuy-save-sprice',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: {
                    updates: updates
                },
                success: function(response) {
                    if (response.success) {
                        console.log('SPRICE updates saved successfully:', response.updated, 'records');
                        // Show subtle success notification
                        if (response.errors && response.errors.length > 0) {
                            console.warn('Some updates had errors:', response.errors);
                        }
                        if (typeof updateSummary === 'function') {
                            try { updateSummary(); } catch (e) { /* ignore */ }
                        }
                    }
                },
                error: function(xhr) {
                    console.error('Error saving SPRICE updates:', xhr);
                    let errorMessage = 'Error saving SPRICE updates to database';
                    if (xhr.responseJSON && xhr.responseJSON.error) {
                        errorMessage += ': ' + xhr.responseJSON.error;
                    }
                    showToast(errorMessage, 'error');
                }
            });
        }

        // Clear SPRICE for selected SKUs
        function clearSpriceForSelected() {
            if (selectedSkus.size === 0) {
                showToast('Please select SKUs first', 'error');
                return;
            }

            if (!confirm(`Are you sure you want to clear SPRICE for ${selectedSkus.size} selected SKU(s)?`)) {
                return;
            }

            let clearedCount = 0;
            const updates = [];

            // Get all rows and filter by selected SKUs
            table.getRows().forEach(row => {
                const rowData = row.getData();
                const sku = rowData['(Child) sku'];
                
                if (selectedSkus.has(sku)) {
                    // Clear SPRICE in table
                    row.update({
                        SPRICE: 0,
                        SGPFT: 0,
                        SPFT: 0,
                        SROI: 0,
                        sprice_manual: false
                    });
                    
                    // Store update for backend saving
                    updates.push({
                        sku: sku,
                        sprice: 0
                    });
                    
                    clearedCount++;
                }
            });

            // Save to backend if there are updates
            if (updates.length > 0) {
                saveSpriceUpdates(updates);
            }

            showToast(`SPRICE cleared for ${clearedCount} SKU(s)`, 'success');
        }

        // ========== Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only, never a push ==========
        // Best Buy has no CVR column / CVR trend, so those rule options are hidden. NPFT% = the "PFT %" column, NROI% = the GROI% ("ROI%") column (no ads on Best Buy).
        const chRuleAdapter = {
            table: () => table,
            sku: d => d && d['(Child) sku'],
            isParent: d => isBestbuyParentRow(d),
            inv: d => parseFloat(d && d.INV) || 0,
            price: d => parseFloat(d && d['BB Price']) || 0,
            l30: d => parseFloat(d && d.L30) || 0,
            npft: d => parseFloat(d && d['PFT %']) || 0,
            nroi: d => parseFloat(d && d['ROI%']) || 0,
            sold: d => parseFloat(d && d['BB L30']) || 0,
            save: (sku, price, row) => new Promise(function(resolve, reject) {
                const rd = row ? row.getData() : null;
                // Same caps as the Apply button (LMP cap, Std cap, never below A Price); exact save, saved only (the server pushes S PRC, never this page).
                let sprice = price;
                if (rd) {
                    sprice = (typeof chPromoFinalSpriceToSave === 'function')
                        ? chPromoFinalSpriceToSave(rd, price)
                        : bestbuyAmzFloor(rd, price);
                }
                if (!(Number(sprice) > 0)) { reject(new Error('A positive S PRC is required')); return; }
                $.ajax({
                    url: '/bestbuy-save-sprice',
                    method: 'POST',
                    dataType: 'json',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: { updates: [{ sku: sku, sprice: sprice }] },
                    success: function(response) {
                        const errs = (response && Array.isArray(response.errors)) ? response.errors.map(String) : [];
                        if (response && response.success && !errs.length) {
                            resolve(Object.assign({}, response, { _chRulePrice: sprice }));
                        } else {
                            reject(new Error(errs.length ? errs[0] : ((response && response.error) || 'save failed')));
                        }
                    },
                    error: function(xhr) { reject({ error: true, xhr: xhr }); }
                });
            }),
            applySaved: (row, sku, price, response) => {
                const p = (response && response._chRulePrice) || price;
                // Same paint as the Apply button's save path: SPRICE + SGPFT/SPFT/SROI, pinned as a hand-set price.
                if (typeof chPromoPaintSpriceRows === 'function') {
                    chPromoPaintSpriceRows([{ sku: sku, sprice: p }], function() { return row; }, {});
                } else {
                    row.update({ SPRICE: p, has_custom_sprice: true });
                    const m = bestbuySMetrics(row.getData());
                    row.update({ SGPFT: m.sgpft, SPFT: m.sgpft, SROI: m.sroi });
                }
                try { row.update({ SPRICE: p, has_custom_sprice: true, sprice_manual: true }); } catch (e) { /* ignore */ }
                try { row.reformat(); } catch (e) { /* ignore */ }
            },
            toast: (type, message) => showToast(message, type)
        };
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'bestbuy', 'amzRuleMode' => 'dec'])
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'bestbuy', 'amzRuleMode' => 'inc'])

        // ========== LMP + Sku Link LMP (BestbuySkuCompetitor source) ==========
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

            // One line, scrolls sideways: wrapping many linked SKUs made some rows much taller than the rest.
            return `<div class="bestbuy-linked-skus" title="${escapeHtmlAttr(skus.join(', '))}">${badges}</div>`;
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

        function loadBestbuyCompetitorsModal(sku, linkedLmpSkus) {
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
                url: '/bestbuy-lmp-data',
                method: 'GET',
                traditional: true,
                data: { sku: sku, linked_lmp_skus: currentLmpData.linkedLmpSkus },
                success: function(response) {
                    if (response.success && response.competitors && response.competitors.length > 0) {
                        currentLmpData.competitors = response.competitors;
                        currentLmpData.lowestPrice = response.lowest_price;
                        renderBestbuyCompetitorsList(response.competitors, response.lowest_price);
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

        function renderBestbuyCompetitorsList(competitors, lowestPrice) {
            if (!competitors || competitors.length === 0) {
                $('#lmpDataList').html(`
                    <div class="alert alert-info"><i class="fa fa-info-circle"></i> No competitors found for this SKU</div>
                `);
                return;
            }
            let l1Price = (window.LmpIgnore && LmpIgnore.l1) ? LmpIgnore.l1(competitors) : null;
            if (l1Price === null && lowestPrice != null && !(window.LmpIgnore && LmpIgnore.l1)) {
                l1Price = parseFloat(lowestPrice);
            }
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
                const productLink = item.link || `https://www.bestbuy.com/site/searchpage.jsp?st=${encodeURIComponent(item.item_id || '')}`;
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
                    <td class="text-center align-middle">${LmpIgnore.checkbox(item, 'bestbuy', currentLmpData.sku || '')}</td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            <a href="${escAttr(productLink)}" target="_blank" class="btn btn-sm btn-info" title="View on Best Buy"><i class="fa fa-external-link"></i></a>
                            <button class="btn btn-sm btn-danger delete-bestbuy-lmp-btn"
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
        function refreshBestbuySpriceAfterLmpIgnore() {
            // S PRC is server-owned: the next bestbuy:sprc-dil-auto-push run re-prices with the new LMP.
            if (typeof table === 'undefined' || !table || !table.getRows) return;
            (table.getRows('all') || table.getRows() || []).forEach(function(row) {
                try { row.reformat(); } catch (e) { /* ignore */ }
            });
        }
        function patchBestbuyGridLmp() {
            if (!window.LmpIgnore) return;
            LmpIgnore.patchGrid({
                table: typeof table !== 'undefined' ? table : null,
                dataset: typeof allTableData !== 'undefined' ? allTableData : [],
                sku: currentLmpData.sku,
                linkedSkus: currentLmpData.linkedLmpSkus || [],
                competitors: currentLmpData.competitors || []
            });
            refreshBestbuySpriceAfterLmpIgnore();
        }
        LmpIgnore.bind({
            marketplace: 'bestbuy',
            sku: function() { return currentLmpData.sku || ''; },
            competitors: function() { return currentLmpData.competitors || []; },
            onToggled: function(id, ignored) {
                (currentLmpData.competitors || []).forEach(function(c) {
                    if (String(c.id) === String(id)) c.ignored = ignored;
                });
                currentLmpData.lowestPrice = LmpIgnore.l1(currentLmpData.competitors);
                renderBestbuyCompetitorsList(currentLmpData.competitors, currentLmpData.lowestPrice);
                patchBestbuyGridLmp();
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
            loadBestbuyCompetitorsModal(sku, linkedSkus);
        });

        $('#addCompetitorForm').on('submit', function(e) {
            e.preventDefault();
            const $submitBtn = $(this).find('button[type="submit"]');
            const originalHtml = $submitBtn.html();
            $submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Adding...');
            $.ajax({
                url: '/bestbuy-lmp-add',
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
                        loadBestbuyCompetitorsModal($('#addCompSku').val(), currentLmpData.linkedLmpSkus);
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

        $(document).on('click', '.delete-bestbuy-lmp-btn', function() {
            const $btn = $(this);
            const id = $btn.data('id');
            const itemId = $btn.data('item-id');
            const price = $btn.data('price');
            if (!confirm(`Delete competitor ${itemId} ($${price})?`)) return;
            const originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
            $.ajax({
                url: '/bestbuy-lmp-delete',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { id: id },
                success: function(response) {
                    if (response.success) {
                        showToast('Competitor deleted successfully', 'success');
                        loadBestbuyCompetitorsModal(currentLmpData.sku, currentLmpData.linkedLmpSkus);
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

        // Promotion ON/OFF switch (saved on server, table reloads so PRMT % etc. update)
        document.getElementById('bestbuy-promo-switch')?.addEventListener('change', function () {
            const sw = this;
            const enabled = sw.checked;
            if (!enabled && !confirm('Switch Promotion OFF?\n\nThis also ENDS the live Best Buy promotions Prmt% created (regular prices come back). Promotions made by hand are not touched.')) {
                sw.checked = true;
                return;
            }
            sw.disabled = true;
            fetch('/bestbuy-promotion-setting', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                body: JSON.stringify({ enabled: enabled })
            })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res || !res.success) throw new Error('save failed');
                    const label = document.getElementById('bestbuy-promo-state');
                    if (label) label.textContent = res.enabled ? 'On' : 'Off';
                    if (res.ending_live) alert('Promotion is OFF. Ending the live Best Buy promotions in the background — regular prices come back in a few minutes.');
                    if (table) table.replaceData();
                })
                .catch(function () {
                    sw.checked = !enabled;
                    alert('Could not save the Promotion setting. Please try again.');
                })
                .finally(function () { sw.disabled = false; });
        });

        // Initialize Tabulator
        table = new Tabulator("#bestbuy-table", {
            ajaxURL: "/bestbuy-data-json",
            ajaxSorting: false,
            layout: "fitData",
            layoutColumnsOnNewData: true,
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200, true],
            paginationCounter: "rows",
            columnCalcs: "both",
            langs: {
                "default": {
                    "pagination": {
                        "page_size": "SKU Count"
                    }
                }
            },
            initialSort: [{
                column: "BB L30",
                dir: "desc"
            }],
            rowFormatter: function(row) {
                if (row.getData().Parent && row.getData().Parent.startsWith('PARENT')) {
                    row.getElement().style.backgroundColor = "#fffef2";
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
                    visible: false
                },
                (window.ParentExpand ? ParentExpand.columnDef() : { title: 'P', field: '_parent_expand', width: 36, frozen: true, headerSort: false }),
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
                    headerSort: false,
                    tooltip: "Double-click to add / edit links",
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
                        openBestbuyEditLinksModal(cell.getRow());
                    }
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
                    field: "BB Dil%",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const INV = parseFloat(rowData.INV) || 0;
                        const OVL30 = parseFloat(rowData['L30']) || 0;
                        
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
                    title: "BB L60 Sold",
                    field: "BB L60",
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
                    title: "BB L30",
                    field: "BB L30",
                    hozAlign: "center",
                    width: 70,
                    sorter: "number",
                    headerTooltip: "Arrow compares BB L30 vs BB L60 Sold: green up = L30 is higher, red down = L30 is lower, grey = equal.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        const num = Math.round(parseFloat(cell.getValue()) || 0);
                        if (false) return '<span style="font-weight:600;">' + num + '</span>';
                        const l60 = Math.round(parseFloat(rowData["BB L60"]) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (num > l60) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (num < l60) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l60 > 0 ? Math.round(((num - l60) / l60) * 100) : (num > 0 ? 100 : 0);
                        const tip = 'BB L30 ' + num + ' vs BB L60 ' + l60 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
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
                    title: "BB L7 Sold",
                    field: "BB L7",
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
                    title: "PBB L30",
                    field: "p_bb_l30",
                    hozAlign: "center",
                    width: 70,
                    sorter: "number",
                    headerTooltip: "Projected units sold (30-day pace) = BB L7 Sold \u00f7 7 \u00d7 30. Arrow compares PBB L30 vs BB L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                    mutator: function(value, data) {
                        return ((parseFloat(data["BB L7"]) || 0) / 7) * 30;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (false) return '<span style="color:#6c757d;">-</span>';
                        const p = Math.round(parseFloat(cell.getValue()) || 0);
                        const l30 = Math.round(parseFloat(rowData["BB L30"]) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                        const tip = 'PBB L30 ' + p + ' vs BB L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + p +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                {
                    title: "BB Stock",
                    field: "BB INV",
                    hozAlign: "center",
                    width: 60,
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        if (value === 0) {
                            return '<span style="color: #6c757d;">0</span>';
                        }
                        return `<span style="font-weight: 600;">${value}</span>`;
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
                        if (d.is_parent_summary || d.is_parent) return false;
                        const sku = String(d['(Child) sku'] || d.sku || d.SKU || '');
                        return !!sku && !String(d.Parent || '').toUpperCase().startsWith('PARENT');
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary || rowData.is_parent) return '';
                        const value = cell.getValue();
                        const std = parseFloat(value) || 0;
                        if (!value || std <= 0) return '';
                        const amzPrice = parseFloat(rowData['A Price'] || rowData.a_price || rowData.amazon_price || 0) || 0;
                        const channelPrice = parseFloat(rowData['BB Price'] || rowData.price || 0) || 0;
                        const comparePrice = amzPrice > 0 ? amzPrice : channelPrice;
                        const dot = bestbuyStdPrcChangeDotHtml(std, comparePrice);

                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' +
                            dot + ('$' + std.toFixed(2)) + (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(rowData) : '') + '</span>';
                    }
                },
                {
                    title: "Std Diff",
                    field: "std_prc_diff",
                    hozAlign: "center",
                    width: 62,
                    headerTooltip: "Std Diff = (Std Prc − Price) / Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target SNROI), red = below −5%, green = the rest.",
                    sorter: tabSortBlankLast(function(d) { return bestbuyStdPrcDiffPct(d); }),
                    formatter: function(cell) {
                        return bestbuyRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                    }
                },
                {
                    title: "Price",
                    field: "BB Price",
                    hozAlign: "center",
                    sorter: "number",
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    headerTooltip: "Best Buy listed price from MCM OF21 (bestbuy_usa_products). Leftover Connect/sheet prices show 0.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isBestbuyParentRow(rowData)) return '';
                        if (!isBbListed(rowData)) {
                            return '<span style="color:#6c757d;">0</span>';
                        }
                        const value = parseFloat(cell.getValue() || 0);
                        const amazonPrice = parseFloat(rowData['A Price']) || 0;
                        
                        if (value === 0) {
                            return `<span style="color: #a00211; font-weight: 600;">$0.00 <i class="fas fa-exclamation-triangle" style="margin-left: 4px;"></i></span>`;
                        }
                        const lmpCmp = rowData.lmp_price || rowData.lmp || rowData.LMP;
                        const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(value, lmpCmp) : '');
                        const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(value, lmpCmp) : '');
                        
                        // Show red if BB Price is less than Amazon Price
                        if (amazonPrice > 0 && value < amazonPrice) {
                            return `<span style="color: #a00211; font-weight: 600;">$${value.toFixed(2)}</span>${lmpTri}${purpleTri}`;
                        }
                        
                        // Show green if BB Price is greater than Amazon Price
                        if (amazonPrice > 0 && value > amazonPrice) {
                            return `<span style="color: #28a745; font-weight: 600;">$${value.toFixed(2)}</span>${lmpTri}${purpleTri}`;
                        }
                        
                        return `$${value.toFixed(2)}${lmpTri}${purpleTri}`;
                    },
                    width: 70
                },
                {
                    title: "A Prc",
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
                        const lmpPrice = bestbuyRowLmp(rowData);
                        const sku = rowData['(Child) sku'] || '';
                        const entryCount = Array.isArray(rowData.lmp_entries) ? rowData.lmp_entries.length : 0;
                        const totalCompetitors = entryCount || rowData.lmp_entries_total || 0;
                        const ignoredOnly = (!lmpPrice && window.LmpIgnore && entryCount)
                            ? (Number(LmpIgnore.ignoredPrice(rowData.lmp_entries)) || 0)
                            : 0;
                        const linkedSkus = Array.isArray(rowData.linked_lmp_skus) ? rowData.linked_lmp_skus : [];
                        const linkedSkusAttr = escAttr(JSON.stringify(linkedSkus));
                        const bbPrice = parseFloat(rowData['BB Price']) || 0;

                        let html = '<div style="display: flex; flex-direction: column; align-items: center; gap: 4px;">';

                        if (!lmpPrice && totalCompetitors === 0) {
                            html += `<a href="#" class="view-lmp-competitors" data-sku="${escAttr(sku)}" data-linked-skus="${linkedSkusAttr}"
                                style="color: #999; text-decoration: none; cursor: pointer; font-size: 12px;" title="Add competitors">N/A</a>`;
                        } else if (lmpPrice) {
                            const finalPrice = parseFloat(lmpPrice) || 0;
                            const priceColor = (bbPrice > 0 && finalPrice < bbPrice) ? '#dc3545' : '#28a745';
                            html += `<span style="color: ${priceColor}; font-weight: 600; font-size: 14px;">$${finalPrice.toFixed(2)}</span>`;
                        } else if (ignoredOnly > 0) {
                            html += '<span style="text-decoration:line-through;color:#94a3b8;font-weight:600;font-size:14px;" title="Ignored — not used for S PRC">$'
                                + Number(ignoredOnly).toFixed(2) + '</span>';
                        }

                        if (totalCompetitors > 0) {
                            html += `<a href="#" class="view-lmp-competitors" data-sku="${escAttr(sku)}" data-linked-skus="${linkedSkusAttr}"
                                style="color: #007bff; text-decoration: none; cursor: pointer; font-size: 11px;">
                                <i class="fa fa-eye"></i> View ${totalCompetitors}
                            </a>`;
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
                        const price = parseFloat(rowData['BB Price']) || 0;
                        const inv = parseFloat(rowData['INV']) || 0;
                        const nrReq = rowData['nr_req'] || 'REQ';
                        
                        // Don't show for NR items or INV = 0
                        if (nrReq === 'NR' || inv === 0) {
                            return '';
                        }
                        
                        if (price === 0) {
                            return '<span style="color: #a00211; font-weight: 600;">M</span>';
                        }
                        return '';
                    },
                    width: 60
                },
                {
                    title: "MAP",
                    field: "Mapping",
                    hozAlign: "center",
                    sorter: "string",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const ourInv = parseFloat(rowData['INV']) || 0;
                        const bbInv = parseFloat(rowData['BB INV']) || 0; // Marketplace inventory from BestBuy
                        const price = parseFloat(rowData['BB Price']) || 0;
                        const nrReq = rowData['nr_req'] || 'REQ';
                        
                        // Don't show for NR items, INV = 0, or Missing items (price = 0)
                        if (nrReq === 'NR' || ourInv === 0 || price === 0) {
                            return '';
                        }
                        
                        // Mapped (green) when within tolerance — same plain-text style as the eBay MAP column
                        if (!isBestbuyInvMappingMismatch(ourInv, bbInv)) {
                            return '<span style="color: #28a745; font-weight: bold;">MP</span>';
                        }
                        const diff = ourInv - bbInv;
                        const sign = diff > 0 ? '+' : '';
                        return `<span style="color: #dc3545; font-weight: bold;">N MP<br>(${sign}${diff})</span>`;
                    },
                    width: 90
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
                    title: "O-Size Charge",
                    field: "o_size_charge",
                    sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                    headerTooltip: "O-Size Charge saved on Shipping Master (included in Ship BB)",
                    hozAlign: "center",
                    width: 90,
                    formatter: function(cell) {
                        const v = cell.getValue();
                        return (v === null || v === undefined || v === '') ? '' : v;
                    }
                },
                {
                    title: "Ship BB",
                    field: "Ship_productmaster",
                    headerTooltip: "Saved Ship BB = slab + O-Size Charge",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        return `$${value.toFixed(2)}`;
                    },
                    tooltip: function(e, cell) {
                        const d = cell.getRow().getData() || {};
                        const ship = parseFloat(d.Ship_productmaster) || 0;
                        const osc = d.o_size_charge ?? 0;
                        return `Ship BB $${ship.toFixed(2)} = slab + O-Size ${osc || 0}`;
                    },
                    width: 80
                },
                 {
                    title: "<input type='checkbox' id='select-all-checkbox'>",
                    field: "_select",
                    hozAlign: "center",
                    headerSort: false,
                    width: 40,
                    visible: false,
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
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
                    editable: false,
                    sorter: function(a, b, aRow, bRow) {
                        const val = function(row) {
                            if (isBestbuyParentRow(row)) return 0;
                            return (typeof bestbuyDilRawSprice === 'function') ? (bestbuyDilRawSprice(row) || 0) : 0;
                        };
                        return val(aRow.getData()) - val(bRow.getData());
                    },
                    headerTooltip: "Dil suggestion only (display). Dil = OV L30 ÷ INV. The Dil slab Target SNROI plus the Diff points, with Ship BB in the price, before the LMP cap and the Amz floor. Hover for the Dil, slab and GROI used.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isBestbuyParentRow(rowData)) return '';
                        if (typeof ebayDilGroiMetaForRow !== 'function') return '';
                        const meta = ebayDilGroiMetaForRow(rowData);
                        if (!meta) return '';
                        const shown = Number(meta.rawSprc > 0 ? meta.rawSprc : meta.sprc) || 0;
                        if (!(shown > 0)) return '';
                        const tip = 'Dil ' + (isFinite(meta.dil) ? meta.dil.toFixed(1) : '0') + '%'
                            + ' → ' + meta.label
                            + ' → GROI ' + meta.groi + '%'
                            + ' → $' + shown.toFixed(2);
                        return '<span title="' + String(tip).replace(/"/g, '&quot;') + '" style="font-weight:600;color:#6f42c1;">$'
                            + shown.toFixed(2) + '</span>';
                    },
                    width: 78
                },
                {
                    title: "SPRICE",
                    field: "SPRICE",
                    hozAlign: "center",
                    headerTooltip: "Not editable. The ON switch fills this column: Sprc Dil (Dil slab Target SNROI with Diff, Ship BB in the price, LMP cap by Dil band, no Std Prc maximum) or Std prc vs dil. Both end with the Amz rule: never below A Price. Hover for every rule used. Std prc vs dil: Std Prc − Age − Dil − B Disc − Pricing − ROI − 0 Sold (BB L30 = 0). CVR Disc is off (Best Buy has no session CVR). No Std Prc maximum, capped at LMP, never below A Price (Amz). A Dil slab with a Target SNROI % prices S PRC from that SNROI. Clearance SKUs (red C) are priced only from the Clearance Target NROI% (Sprc Dil modal, last row): no slab, Diff, LMP, Std or A Price rule. Saved and pushed by the server twice a day (4:40 AM / 8:40 PM IST) and every 10 min for blue triangles, page not required. Blue triangle = S PRC ≠ BB Price. Red text = S PRC at or above LMP.",
                    editable: false,
                    sorter: tabSortBlankLast(function(d) { if (isBestbuyParentRow(d)) return null; const v = bestbuySpriceForMetrics(d); return v > 0 ? v : null; }),
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isBestbuyParentRow(rowData)) return '';
                        // Clearance SKU: price from the Clearance Target NROI% followed by the red C (blue triangle when it differs from BB Price). No cap marks.
                        if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData)) {
                            const cv = bestbuySpriceForMetrics(rowData);
                            const cMark = (window.chClr && chClr.markHtml) ? chClr.markHtml(rowData) : '';
                            if (!(cv > 0)) return cMark;
                            const cLive = parseFloat(rowData['BB Price']) || 0;
                            const cBlue = (cLive > 0 && Math.round(cv * 100) !== Math.round(cLive * 100))
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $' + cv.toFixed(2) + ' ≠ BB Price $' + cLive.toFixed(2) + '"></i>'
                                : '';
                            return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;"><span style="font-weight:600;padding:2px 6px;">$' + cv.toFixed(2) + '</span>' + cMark + cBlue + '</span>';
                        }
                        let value = bestbuyDisplayedSprice(rowData);
                        const hasCustom = rowData.has_custom_sprice;
                        const status = rowData.SPRICE_STATUS;
                        const live = parseFloat(rowData['BB Price']) || 0;
                        if (!(value > 0) && live > 0 && (hasCustom || status === 'applied' || status === 'pushed')) {
                            value = live;
                        }
                        const lmp = bestbuyRowLmp(rowData);

                        let bgColor = '';
                        if (status === 'pushed') bgColor = 'background-color: #fff3cd;';
                        else if (status === 'applied') bgColor = 'background-color: #d4edda;';
                        else if (status === 'error') bgColor = 'background-color: #f8d7da;';
                        else if (hasCustom) bgColor = 'background-color: #e7f1ff;';

                        if (!(value > 0)) return '';
                        const amzNow = bestbuyAmazonPrice(rowData);
                        const lmpBelowAmz = amzNow > 0 && lmp > 0 && lmp + 0.0001 < amzNow;
                        // Cap marks (same rules as /amazon-tabulator-view), Sprc Dil only: red = LMP (no Std Prc marks: Best Buy has no Std max).
                        // Skipped when the Amz floor set the price (A Price wins).
                        let flags = null;
                        if (bestbuySpriceRule() === 'dil' && window.chClr && typeof chClr.capFlags === 'function' && !bestbuyHasAmzCap(rowData)) {
                            const rawDil = bestbuyDilRawSprice(rowData);
                            if (rawDil > 0) {
                                flags = chClr.capFlags({ raw: rawDil, shown: value, lmp: lmp, std: 0, sgroiAtLmp: bestbuySgroiAtPrice(rowData, lmp) });
                            }
                        }
                        const overLmp = flags ? false : (!lmpBelowAmz && lmp > 0 && value + 0.0001 >= lmp);
                        const capTris = flags ? (flags.redTri + flags.reviewTri + flags.stdTri) : '';
                        const capColor = flags && flags.color ? flags.color : '';
                        const redTri = overLmp
                            ? '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="S PRC at LMP $' + lmp.toFixed(2) + '"></i>'
                            : '';
                        const formatted = '$' + value.toFixed(2);
                        const priceHtml = (overLmp || capColor)
                            ? `<span style="color:${capColor || '#dc3545'};font-weight:600;${bgColor} padding: 2px 6px; border-radius: 3px;">${formatted}</span>`
                            : `<span style="font-weight: 600; ${bgColor} padding: 2px 6px; border-radius: 3px;">${formatted}</span>`;
                        const blueTri = (live > 0 && Math.round(value * 100) !== Math.round(live * 100))
                            ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                + value.toFixed(2) + ' ≠ BB Price $' + live.toFixed(2) + '"></i>'
                            : '';
                        // Clearance SKUs keep the discount price. Red "C" after the value.
                        const isClearance = typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData);
                        const clearanceMark = isClearance
                            ? '<span class="bestbuy-sprice-clearance" title="Clearance" style="font-weight:800;color:#dc3545;margin-left:2px;">C</span>'
                            : '';
                        return `<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">${priceHtml}${clearanceMark}${redTri}${blueTri}${capTris}</span>`;
                    },
                    width: 120
                },
                {
                    title: "SGROI%",
                    field: "SROI",
                    hozAlign: "center",
                    sorter: function(a, b, aRow, bRow) {
                        return (bestbuySMetrics(aRow.getData()).sroi ?? -1e9) - (bestbuySMetrics(bRow.getData()).sroi ?? -1e9);
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isBestbuyParentRow(rowData)) return '';
                        const value = bestbuySMetrics(rowData).sroi;
                        if (value === null || value === undefined) return '';
                        const percent = parseFloat(value);
                        if (!isFinite(percent)) return '';
                        const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'NROI', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 50
                },
                {
                    title: "SGPFT%",
                    field: "SGPFT",
                    hozAlign: "center",
                    sorter: function(a, b, aRow, bRow) {
                        return (bestbuySMetrics(aRow.getData()).sgpft ?? -1e9) - (bestbuySMetrics(bRow.getData()).sgpft ?? -1e9);
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isBestbuyParentRow(rowData)) return '';
                        const value = bestbuySMetrics(rowData).sgpft;
                        if (value === null || value === undefined) return '';
                        const percent = parseFloat(value);
                        if (!isFinite(percent)) return '';
                        const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'GPFT%', percent)) || '';
                        return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 50
                },
                {
                    title: "SNPFT%",
                    field: "SPFT",
                    hozAlign: "center",
                    sorter: function(a, b, aRow, bRow) {
                        return (bestbuySMetrics(aRow.getData()).sgpft ?? -1e9) - (bestbuySMetrics(bRow.getData()).sgpft ?? -1e9);
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (isBestbuyParentRow(rowData)) return '';
                        const value = bestbuySMetrics(rowData).sgpft;
                        if (value === null || value === undefined) return '';
                        const percent = parseFloat(value);
                        if (!isFinite(percent)) return '';
                        const _st = (window.MetricPctColors && MetricPctColors.styleForField((typeof cell !== 'undefined' && cell.getField) ? cell.getField() : 'GPFT%', percent)) || '';
                        return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                    },
                    width: 50
                }
            ]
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
            const $cell = $(this).closest('.tabulator-cell');
            const $rowEl = $cell.closest('.tabulator-row');
            const row = table.getRow($rowEl[0]); // Pass DOM element, not jQuery object
            const rowData = row.getData();
            const sku = rowData['(Child) sku'];
            const newValue = $(this).val();
            
            $.ajax({
                url: '{{ url("/bestbuy-update-listed-live") }}',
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

        // SPRICE cell edited - recalculate metrics and persist to DB.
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
                        applyBestbuyStandardPriceToLinkedRows(sku, saved, response.applied_skus);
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
                const row = cell.getRow();
                const rowData = row.getData();
                const sku = rowData['(Child) sku'];
                const newSprice = parseFloat(cell.getValue()) || 0;
                
                // Recalculate SGPFT, SPFT, SROI
                const percentage = rowData['percentage'] || 0.80;
                const lp = rowData['LP_productmaster'] || 0;
                const ship = rowData['Ship_productmaster'] || 0;
                
                const sgpft = newSprice > 0 ? Math.round(((newSprice * percentage - ship - lp) / newSprice) * 100 * 100) / 100 : 0;
                const spft = sgpft;
                const sroi = (newSprice > 0 && lp > 0) ? Math.round(((newSprice * percentage - lp - ship) / lp) * 100 * 100) / 100 : 0;
                
                row.update({
                    SGPFT: sgpft,
                    SPFT: spft,
                    SROI: sroi,
                    has_custom_sprice: true,
                    sprice_manual: true
                });
                saveSpriceUpdates([{ sku: sku, sprice: newSprice }]);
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

        // Apply filters
        function applyFilters() {
            if (window.ParentExpand && ParentExpand.isExpanded()) {
                ParentExpand.beforeFilters(function(){ applyFilters(); });
                return;
            }
            const inventoryFilter = $('#inventory-filter').val();
            const nrlFilter = $('#nrl-filter').val();
            const gpftFilter = $('#gpft-filter').val();
            const cvrFilter = $('#cvr-filter').val();
            const roiFilter = $('#roi-filter').val();
            const nroiFilter = $('#nroi-filter').val();
            const npftFilter = $('#npft-filter').val();
            const dilSelected = $('.dil-filter-cb:checked').map(function() { return this.value; }).get();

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

            if (cvrFilter !== 'all') {
                table.addFilter(function(data) {
                    const ov = parseFloat(data['L30']) || 0;
                    const sold = parseFloat(data['BB L30']) || 0;
                    const cvrPercent = ov > 0 ? (sold / ov) * 100 : 0;
                    const cvrRounded = Math.round(cvrPercent * 100) / 100;
                    if (cvrFilter === '0-0') return cvrRounded === 0;
                    if (cvrFilter === '0-3') return cvrRounded > 0 && cvrRounded <= 3;
                    if (cvrFilter === '3-7') return cvrRounded > 3 && cvrRounded <= 7;
                    if (cvrFilter === '7-13') return cvrRounded > 7 && cvrRounded <= 13;
                    if (cvrFilter === '13plus') return cvrRounded > 13;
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

            // NROI% filter — this page has no Ads%, so NROI = GROI% (ROI% column)
            if (nroiFilter !== 'all') {
                table.addFilter(function(data) {
                    const nroi = parseFloat(data['ROI%']) || 0;
                    if (nroiFilter === 'lt-40') return nroi < 40;
                    if (nroiFilter === '40-70') return nroi >= 40 && nroi < 70;
                    if (nroiFilter === '70-125') return nroi >= 70 && nroi < 125;
                    if (nroiFilter === 'gte-125') return nroi >= 125;
                    return true;
                });
            }

            // NPFT% filter — value of the NPFT% column ("PFT %")
            if (npftFilter !== 'all') {
                table.addFilter(function(data) {
                    const npft = parseFloat(data['PFT %']) || 0;
                    if (npftFilter === 'lte-10') return npft <= 10;
                    if (npftFilter === '10-20') return npft > 10 && npft < 20;
                    if (npftFilter === '20-33') return npft >= 20 && npft < 33;
                    if (npftFilter === 'gte-33') return npft >= 33;
                    return true;
                });
            }

            // DIL filter (calculated as L30 / INV * 100)
            // Multi-select: a row passes if it matches ANY ticked band
            $('#dil-filter-label').text(
                dilSelected.length === 0 ? 'DIL%' :
                (dilSelected.length === 1
                    ? ({red: 'Red', green: 'Green', pink: 'Pink'}[dilSelected[0]])
                    : dilSelected.length + ' selected')
            );
            if (dilSelected.length > 0) {
                table.addFilter(function(data) {
                    const inv = parseFloat(data['INV']) || 0;
                    const l30 = parseFloat(data['L30']) || 0;
                    const dil = inv === 0 ? 0 : (l30 / inv) * 100;

                    if (dilSelected.indexOf('red') !== -1 && dil < 25) return true;
                    if (dilSelected.indexOf('green') !== -1 && dil >= 25 && dil < 50) return true;
                    if (dilSelected.indexOf('pink') !== -1 && dil >= 50) return true;
                    return false;
                });
            }

            // L30 / P-L30 arrow filters (same rounded rule as the column arrows)
            const l30TrendFilter = $('#l30-trend-filter').val();
            if (l30TrendFilter && l30TrendFilter !== 'all') {
                table.addFilter(function(data) {
                    if (false) return true;
                    const l30 = Math.round(parseFloat(data["BB L30"]) || 0);
                    const l60 = Math.round(parseFloat(data["BB L60"]) || 0);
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
                    const p = Math.round(((parseFloat(data["BB L7"]) || 0) / 7) * 30);
                    const l30 = Math.round(parseFloat(data["BB L30"]) || 0);
                    if (pl30TrendFilter === 'up') return p > l30;
                    if (pl30TrendFilter === 'down') return p < l30;
                    if (pl30TrendFilter === 'equal') return p === l30;
                    return true;
                });
            }

            // Sold filter (based on BB L30) — driven by the #sold-filter dropdown.
            // The legacy 0 Sold / > 0 Sold badges just toggle this dropdown value so
            // there is exactly one source of truth (mirrors Amazon tabulator behavior).
            const soldFilter = $('#sold-filter').val();
            if (soldFilter === 'zero') {
                table.addFilter("BB L30", "=", 0);
            } else if (soldFilter === 'sold') {
                table.addFilter("BB L30", ">", 0);
            }

            // < Amz filter - show prices less than Amazon price
            if (lessAmzFilterActive) {
                table.addFilter(function(data) {
                    const bbPrice = parseFloat(data['BB Price']) || 0;
                    const amazonPrice = parseFloat(data['A Price']) || 0;
                    return amazonPrice > 0 && bbPrice > 0 && bbPrice < amazonPrice;
                });
            }

            // > Amz filter - show prices greater than Amazon price
            if (moreAmzFilterActive) {
                table.addFilter(function(data) {
                    const bbPrice = parseFloat(data['BB Price']) || 0;
                    const amazonPrice = parseFloat(data['A Price']) || 0;
                    return amazonPrice > 0 && bbPrice > 0 && bbPrice > amazonPrice;
                });
            }

            // MISSING filter - show rows with price = 0 or null (excluding NR items and INV = 0)
            if (missingFilterActive) {
                table.addFilter(function(data) {
                    const price = parseFloat(data['BB Price']) || 0;
                    const inv = parseFloat(data['INV']) || 0;
                    const nrReq = data['nr_req'] || 'REQ';
                    // Only show REQ items with INV > 0 and missing prices
                    return nrReq === 'REQ' && inv > 0 && price === 0;
                });
            }

            // N Map filter — rows with |INV - BB INV| > tolerance (excluding NR, INV = 0, missing price)
            if (mappingFilterActive) {
                table.addFilter(function(data) {
                    const ourInv = parseFloat(data['INV']) || 0;
                    const bbInv = parseFloat(data['BB INV']) || 0;
                    const price = parseFloat(data['BB Price']) || 0;
                    const nrReq = data['nr_req'] || 'REQ';
                    const isMissing = (price === 0);
                    // REQ, INV > 0, priced: mapping issue only if |INV - BB INV| > tolerance (same as other channels)
                    return nrReq === 'REQ' && ourInv > 0 && !isMissing && isBestbuyInvMappingMismatch(ourInv, bbInv);
                });
            }
            if (priceGtLmpFilterActive && window.PriceGtLmpBadge) {
                table.addFilter(function(data) {
                    return PriceGtLmpBadge.hasRedTriangle(data, 'BB Price');
                });
            }
            if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
                table.addFilter(function(data) {
                    return PriceLt80LmpBadge.hasPurpleTriangle(data, 'BB Price');
                });
            }
            if (blueTriangleFilterActive) {
                table.addFilter(function(data) {
                    return bestbuyHasBlueTriangle(data);
                });
            }
            if (amzCapFilterActive) {
                table.addFilter(function(data) {
                    return bestbuyHasAmzCap(data);
                });
            }
            if (clearanceFilterActive) {
                table.addFilter(function(data) {
                    return !isBestbuyParentRow(data) && typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data);
                });
            }

            updateSummary();
        }

        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.bind({
                badge: '#bestbuy-price-gt-lmp-badge',
                getActive: function() { return priceGtLmpFilterActive; },
                onToggle: function(on) {
                    priceGtLmpFilterActive = on;
                    if (on) {
                        priceLt80LmpFilterActive = false;
                        blueTriangleFilterActive = false;
                        amzCapFilterActive = false;
                        clearanceFilterActive = false;
                        if (window.PriceLt80LmpBadge) {
                            PriceLt80LmpBadge.setOutline(document.getElementById('bestbuy-price-lt80-lmp-badge'), false);
                        }
                    }
                    applyFilters();
                }
            });
        }
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.bind({
                badge: '#bestbuy-price-lt80-lmp-badge',
                getActive: function() { return priceLt80LmpFilterActive; },
                onToggle: function(on) {
                    priceLt80LmpFilterActive = on;
                    if (on) {
                        priceGtLmpFilterActive = false;
                        blueTriangleFilterActive = false;
                        amzCapFilterActive = false;
                        clearanceFilterActive = false;
                        if (window.PriceGtLmpBadge) {
                            PriceGtLmpBadge.setOutline(document.getElementById('bestbuy-price-gt-lmp-badge'), false);
                        }
                    }
                    applyFilters();
                }
            });
        }

        $('#inventory-filter, #nrl-filter, #gpft-filter, #cvr-filter, #roi-filter, #nroi-filter, #npft-filter, #sold-filter, #l30-trend-filter, #pl30-trend-filter').on('change', function() {
            applyFilters();
        });

        $(document).on('change', '.dil-filter-cb', function() {
            applyFilters();
        });
        $('#dil-filter-clear').on('click', function() {
            $('.dil-filter-cb').prop('checked', false);
            applyFilters();
        });

        $('#bestbuy-blue-triangle-badge').on('click', function() {
            blueTriangleFilterActive = !blueTriangleFilterActive;
            if (blueTriangleFilterActive) {
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
                amzCapFilterActive = false;
                clearanceFilterActive = false;
                if (window.PriceGtLmpBadge) {
                    PriceGtLmpBadge.setOutline(document.getElementById('bestbuy-price-gt-lmp-badge'), false);
                }
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.setOutline(document.getElementById('bestbuy-price-lt80-lmp-badge'), false);
                }
            }
            applyFilters();
        });
        $('#bestbuy-clearance-badge').on('click', function() {
            clearanceFilterActive = !clearanceFilterActive;
            if (clearanceFilterActive) {
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
                blueTriangleFilterActive = false;
                amzCapFilterActive = false;
                if (window.PriceGtLmpBadge) { PriceGtLmpBadge.setOutline(document.querySelector('[id$="-price-gt-lmp-badge"]'), false); }
                if (window.PriceLt80LmpBadge) { PriceLt80LmpBadge.setOutline(document.querySelector('[id$="-price-lt80-lmp-badge"]'), false); }
            }
            applyFilters();
        });

        // Std prc vs dil rule + clearance all loaded: repaint the "C" marks, recount the badges.
        $(document).off('chStd:settled.bestbuy').on('chStd:settled.bestbuy', function() {
            try { if (table && table.getRows) table.getRows('active').forEach(function(r) { try { r.reformat(); } catch (e) { /* ignore */ } }); } catch (e) { /* ignore */ }
            try { if (typeof updateSummary === 'function') updateSummary(); } catch (e) { /* ignore */ }
        });
        // Clearance SKU list (Inv days clearance = YES) loads once, then the C badge count refreshes.
        (function loadClearanceForBadge(tries) {
            if (typeof window.chStdLoadClearance !== 'function') {
                if (tries < 40) setTimeout(function() { loadClearanceForBadge(tries + 1); }, 250);
                return;
            }
            window.chStdLoadClearance().always(function() {
                // The S PRC cells painted before the clearance list arrived: repaint so the "C" shows.
                try { if (table && table.getRows) table.getRows('active').forEach(function(r) { try { r.reformat(); } catch (e) { /* ignore */ } }); } catch (e) { /* ignore */ }
                setTimeout(function() {
                    try { if (table && table.getRows) table.getRows('active').forEach(function(r) { try { r.reformat(); } catch (e) { /* ignore */ } }); } catch (e) { /* ignore */ }
                    try { if (typeof updateSummary === 'function') updateSummary(); } catch (e) { /* ignore */ }
                }, 2500);
                try { if (typeof updateSummary === 'function') updateSummary(); } catch (e) { /* ignore */ }
            });
        })(0);
        $('#bestbuy-amz-cap-badge').on('click', function() {
            amzCapFilterActive = !amzCapFilterActive;
            if (amzCapFilterActive) {
                clearanceFilterActive = false;
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
                blueTriangleFilterActive = false;
                if (window.PriceGtLmpBadge) {
                    PriceGtLmpBadge.setOutline(document.getElementById('bestbuy-price-gt-lmp-badge'), false);
                }
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.setOutline(document.getElementById('bestbuy-price-lt80-lmp-badge'), false);
                }
            }
            applyFilters();
        });

        // Update summary badges
        function updateSummary() {
            const inventoryFilter = $('#inventory-filter').val();
            const data = table.getData('active').filter(row => {
                // Don't filter by INV for summary - respect the dropdown filter instead
                return !(row.Parent && row.Parent.startsWith('PARENT'));
            });

            let totalPft = 0, totalSales = 0, totalGpft = 0, totalPrice = 0, priceCount = 0;
            let totalInv = 0, totalL30 = 0, zeroSoldCount = 0, totalDil = 0, dilCount = 0;
            let totalCogs = 0, totalRoi = 0, roiCount = 0;
            let missingCount = 0, mappingCount = 0;

            data.forEach(row => {
                totalPft += parseFloat(row.Profit) || 0;
                totalSales += parseFloat(row['Sales L30']) || 0;
                totalGpft += parseFloat(row['GPFT%']) || 0;
                
                const price = parseFloat(row['BB Price']) || 0;
                const inv = parseFloat(row.INV) || 0;
                const nrReq = row['nr_req'] || 'REQ';
                const isMissing = (price === 0);
                
                if (price > 0) {
                    totalPrice += price;
                    priceCount++;
                } else {
                    // Only count missing prices for REQ items with INV > 0
                    if (nrReq === 'REQ' && inv > 0) {
                        missingCount++;
                    }
                }
                
                totalInv += inv;
                totalL30 += parseFloat(row['BB L30']) || 0;
                
                if ((parseFloat(row['BB L30']) || 0) === 0) {
                    zeroSoldCount++;
                }
                
                const dil = parseFloat(row['BB Dil%']) || 0;
                if (dil > 0) {
                    totalDil += dil;
                    dilCount++;
                }
                
                const lp = parseFloat(row['LP_productmaster']) || 0;
                const l30 = parseFloat(row['BB L30']) || 0;
                totalCogs += lp * l30;
                
                const roi = parseFloat(row['ROI%']) || 0;
                if (roi !== 0) {
                    totalRoi += roi;
                    roiCount++;
                }

                // Count mapping issues (|INV - BB INV| > tolerance), REQ + priced only — same rule as Temu/Macys/eBay
                if (nrReq === 'REQ' && inv > 0 && !isMissing) {
                    const bbInv = parseFloat(row['BB INV']) || 0;
                    if (isBestbuyInvMappingMismatch(inv, bbInv)) {
                        mappingCount++;
                    }
                }
            });

            // GPFT% = (Total PFT / Total Sales) * 100 — same aggregate formula as the eBay page.
            // Profit/Sales already use BestBuy's bbship (ship_bb) from the controller.
            const avgGpft = totalSales > 0 ? (totalPft / totalSales) * 100 : 0;
            const avgPrice = priceCount > 0 ? totalPrice / priceCount : 0;
            const avgDil = dilCount > 0 ? totalDil / dilCount : 0;
            const avgRoi = roiCount > 0 ? totalRoi / roiCount : 0;

            $('#total-pft-amt-badge').text(`PFT: $${Math.round(totalPft).toLocaleString()}`);
            $('#total-sales-amt-badge').text(`Sales: $${Math.round(totalSales).toLocaleString()}`);
            $('#avg-gpft-badge').text(`GPFT: ${Math.round(avgGpft)}%`);
            $('#avg-price-badge').text(`Price: $${avgPrice.toFixed(2)}`);
            $('#total-l30-badge').text(`BB L30: ${totalL30.toLocaleString()}`);
            $('#zero-sold-count-badge').text(`0 Sold: ${zeroSoldCount}`);
            if (window.PriceGtLmpBadge && table) {
                PriceGtLmpBadge.update('#bestbuy-price-gt-lmp-badge', table.getData(), 'bestbuy', 'BB Price');
                PriceGtLmpBadge.setOutline(document.getElementById('bestbuy-price-gt-lmp-badge'), priceGtLmpFilterActive);
            }
            if (window.PriceLt80LmpBadge && table) {
                PriceLt80LmpBadge.update('#bestbuy-price-lt80-lmp-badge', table.getData(), 'bestbuy', 'BB Price');
                PriceLt80LmpBadge.setOutline(document.getElementById('bestbuy-price-lt80-lmp-badge'), priceLt80LmpFilterActive);
            }
            let blueTriangleCount = 0;
            let amzCapCount = 0;
            let clearanceCount = 0;
            let clearanceInv = 0;
            (table ? table.getData() : []).forEach(function(row) {
                if (bestbuyHasBlueTriangle(row)) blueTriangleCount++;
                if (bestbuyHasAmzCap(row)) amzCapCount++;
                if (!isBestbuyParentRow(row) && typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(row)) {
                    clearanceCount++;
                    clearanceInv += parseFloat(row.INV != null ? row.INV : row.inv) || 0;
                }
            });
            $('#bestbuy-blue-triangle-badge').html(
                '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
            );
            $('#bestbuy-amz-cap-badge').text('Amz ' + amzCapCount.toLocaleString());
            $('#bestbuy-clearance-badge').text('C ' + clearanceCount.toLocaleString() + ' · INV ' + Math.round(clearanceInv).toLocaleString());
            (function() {
                let shown = 0, total = 0;
                try {
                    total = table.getData().filter(function(r) { return !isBestbuyParentRow(r); }).length;
                    shown = table.getData('active').filter(function(r) { return !isBestbuyParentRow(r); }).length;
                } catch (e) { /* ignore */ }
                $('#bestbuy-rows-badge').text('Rows: ' + shown.toLocaleString() + (shown !== total ? ' / ' + total.toLocaleString() : ''));
            })();
            if (typeof syncBestbuyTriangleBadgeState === 'function') syncBestbuyTriangleBadgeState();
            $('#roi-percent-badge').text(`ROI%: ${avgRoi.toFixed(1)}%`);
            $('#missing-badge').text(`Miss: ${missingCount}`);
            $('#mapping-badge').text('N Map: ' + mappingCount.toLocaleString());
        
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
                    storageKey: 'bestbuy_col_cats_v1',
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
                if (field && field !== '_select' && title) {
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
                url: '/bestbuy-pricing-column-visibility',
                method: 'POST',
                data: {
                    visibility: visibility,
                    _token: '{{ csrf_token() }}'
                }
            });
        }

        function applyColumnVisibilityFromServer() {
            $.ajax({
                url: '/bestbuy-pricing-column-visibility',
                method: 'GET',
                success: function(visibility) {
                    if (visibility && Object.keys(visibility).length > 0) {
                        Object.keys(visibility).forEach(field => {
                            if (field === 'links_column') return; // always keep Links visible
                            const col = table.getColumn(field);
                            if (col) {
                                if (visibility[field]) {
                                    col.show();
                                } else {
                                    col.hide();
                                }
                            }
                        });
                        const linksCol = table.getColumn('links_column');
                        if (linksCol) linksCol.show();
                        buildColumnDropdown();
                    }
                }
            });
        }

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

        // Std Diff follows the row when Std Prc or the Price changes.
        table.on('rowUpdated', function(row) {
            try {
                const c = row.getCell('std_prc_diff');
                if (!c) return;
                const el = c.getElement();
                el.innerHTML = bestbuyRenderStdPrcDiff(el, row.getData());
            } catch (e) { /* ignore */ }
        });

        // Wait for table to be built
        table.on('tableBuilt', function() {
            buildColumnDropdown();
            applyColumnVisibilityFromServer();
        });

        table.on('dataLoaded', function(data) {
            // ParentExpand.expand() replaces the table data with a single parent's
            // children, which fires dataLoaded again. Without this guard allTableData would
            // be overwritten by that subset and later filters would run against only
            // those rows, leaving the table stuck on the expanded group.
            if (window.ParentExpand && ParentExpand.isExpanded()) return;
            allTableData = Array.isArray(data) ? data : [];
            if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
            setTimeout(function() {
                applyFilters();
                updateSummary();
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
                if (col.getField() !== '_select') {
                    col.show();
                }
            });
            buildColumnDropdown();
            saveColumnVisibilityToServer();
        });

        function bestbuyExportRound(value) {
            const n = Number(value);
            return isFinite(n) ? Math.round(n * 100) / 100 : '';
        }

        function bestbuyExportText(value) {
            if (value === null || value === undefined) return '';
            if (Array.isArray(value)) return value.filter(Boolean).join('; ');
            if (typeof value === 'object') return '';
            return String(value).replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').trim();
        }

        function bestbuyExportDiscount(row, field) {
            try {
                if (field === 'age_discount' && typeof chStdAgeDisc === 'function') return bestbuyExportRound(chStdAgeDisc(row));
                if (field === 'dil_discount' && typeof chStdDilDisc === 'function') return bestbuyExportRound(chStdDilDisc(row));
                if (field === 'lmp_discount' && typeof chStdLmpDiscRaw === 'function' && typeof chStdLmpRulesLive === 'function') {
                    return bestbuyExportRound(chStdScaleDisc(chStdRowStd(row), chStdLmpDiscRaw(row, chStdLmpRulesLive())));
                }
                if (field === 'moq_m_discount' && typeof chStdMoqMDiscRaw === 'function' && typeof chStdMoqMRulesLive === 'function') {
                    return bestbuyExportRound(chStdScaleDisc(chStdRowStd(row), chStdMoqMDiscRaw(row, chStdMoqMRulesLive())));
                }
                if (field === 'buss_discount' && typeof chStdBussDiscPct === 'function') return bestbuyExportRound(chStdBussDiscPct(row) || 0);
                if (field === 'pricing_discount' && typeof chStdPricingDiscPct === 'function') return bestbuyExportRound(chStdPricingDiscPct(row) || 0);
                if (field === 'roi_discount' && typeof chStdRoiDiscPct === 'function') return bestbuyExportRound(chStdRoiDiscPct(row) || 0);
                if (field === 'zero_sold_discount' && typeof chStdZeroSoldDiscPct === 'function') return bestbuyExportRound(chStdZeroSoldDiscPct(row) || 0);
                if (field === 'cvr_discount' && typeof chStdCvrDiscPct === 'function') {
                    return bestbuyExportRound(chStdScaleDisc(chStdRowStd(row), chStdCvrDiscPct(row)));
                }
                if (field === 'review_discount' && typeof chStdRevDiscPct === 'function') return bestbuyExportRound(chStdRevDiscPct(row));
                if (field === 'sum_discount' && typeof chStdSumDisc === 'function') return bestbuyExportRound(chStdSumDisc(row, undefined, true));
                if (field === 'sum_discount_amt' && typeof chStdSumDiscAmt === 'function') return bestbuyExportRound(chStdSumDiscAmt(row));
            } catch (e) { /* rule helpers not ready */ }
            return '';
        }

        /** Same number or label the Best Buy pricing cell shows. Raw row fields miss calculated columns and linked SKU lists. */
        function bestbuyExportValue(row, field) {
            const parent = isBestbuyParentRow(row);
            if (field === 'linked_lmp_skus') {
                return Array.isArray(row.linked_lmp_skus) ? row.linked_lmp_skus.filter(Boolean).join('; ') : '';
            }
            if (field === 'linked_lmp_sku_add' || field === 'links_column') {
                if (field === 'linked_lmp_sku_add') return '';
                return [row['S Link'], row['B Link']].filter(Boolean).join(' | ');
            }
            if (field === 'BB Dil%') {
                const inv = parseFloat(row.INV) || 0;
                const ov = parseFloat(row['L30']) || 0;
                return inv > 0 ? Math.round((ov / inv) * 100) : 0;
            }
            if (field === 'lmp_price') {
                const lmp = bestbuyRowLmp(row);
                return lmp > 0 ? bestbuyExportRound(lmp) : '';
            }
            if (field === 'nr_req') {
                const nr = String(row.nr_req || '').trim();
                return nr === '' ? 'REQ' : nr;
            }
            if (field === 'std_prc_diff') {
                const pct = bestbuyStdPrcDiffPct(row);
                return pct === null ? '' : bestbuyExportRound(pct);
            }
            if (field === 'Missing') {
                const price = parseFloat(row['BB Price']) || 0;
                const inv = parseFloat(row.INV) || 0;
                const nrReq = row.nr_req || 'REQ';
                if (nrReq === 'NR' || inv === 0 || price !== 0) return '';
                return 'M';
            }
            if (field === 'Mapping') {
                const ourInv = parseFloat(row.INV) || 0;
                const bbInv = parseFloat(row['BB INV']) || 0;
                const price = parseFloat(row['BB Price']) || 0;
                const nrReq = row.nr_req || 'REQ';
                if (nrReq === 'NR' || ourInv === 0 || price === 0) return '';
                if (!isBestbuyInvMappingMismatch(ourInv, bbInv)) return 'MP';
                const diff = ourInv - bbInv;
                return 'N MP (' + (diff > 0 ? '+' : '') + diff + ')';
            }
            if (field === 'zs_discount') {
                if (!window.MZS || typeof window.MZS.cellHtml !== 'function') return '';
                const sku = String(row.sku || row['(Child) sku'] || '');
                return bestbuyExportText(window.MZS.cellHtml(row, parent || /PARENT/i.test(sku)));
            }
            if (['age_discount', 'dil_discount', 'lmp_discount', 'moq_m_discount', 'buss_discount', 'pricing_discount', 'roi_discount', 'zero_sold_discount', 'cvr_discount', 'review_discount', 'sum_discount', 'sum_discount_amt'].indexOf(field) !== -1) {
                return bestbuyExportDiscount(row, field);
            }
            if (field === 'SPRC_DIL') {
                if (parent) return '';
                const shown = bestbuyDilRawSprice(row);
                return shown > 0 ? bestbuyExportRound(shown) : '';
            }
            if (field === 'SPRICE' || field === 'sprice') {
                const shown = bestbuySpriceForMetrics(row);
                return shown > 0 ? bestbuyExportRound(shown) : '';
            }
            if (field === 'SROI' || field === 'SNROI' || field === 'SGPFT' || field === 'SPFT') {
                if (parent) return '';
                const metrics = bestbuySMetrics(row);
                const value = (field === 'SGPFT' || field === 'SPFT') ? metrics.sgpft : metrics.sroi;
                return (value === null || value === undefined || !isFinite(value)) ? '' : bestbuyExportRound(value);
            }
            let value = row[field];
            if (value === null || value === undefined) return '';
            if (typeof value === 'number') return bestbuyExportRound(value);
            return bestbuyExportText(value);
        }

        function bestbuyCsvCell(value) {
            const text = value === null || value === undefined ? '' : String(value);
            return '"' + text.replace(/"/g, '""') + '"';
        }

        // Export CSV button
        $('#export-btn').on('click', function() {
            const exportData = [];
            const visibleColumns = (window.tabDownloadColumns ? window.tabDownloadColumns(table) : table.getColumns().filter(col => col.isVisible() && col.getField() !== '_select'));
            // ^ every column of the page (shown or hidden), see js/tabulator-download-all-columns.js
            
            // Get headers
            const headers = visibleColumns.map(col => {
                let title = col.getDefinition().title || col.getField();
                // Remove HTML tags from header
                return title.replace(/<[^>]*>/g, '');
            });
            exportData.push(headers);
            
            // Get filtered data (all visible rows)
            const data = table.getData("active");
            data.forEach(row => {
                const rowData = [];
                visibleColumns.forEach(col => {
                    rowData.push(bestbuyExportValue(row, col.getField()));
                });
                exportData.push(rowData);
            });
            
            // Quote every cell. Linked SKU lists and other text can contain commas, which used to shift later columns.
            let csv = '';
            exportData.forEach(row => {
                csv += row.map(bestbuyCsvCell).join(',') + '\n';
            });
            
            // Download
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            link.setAttribute('href', url);
            link.setAttribute('download', 'bestbuy_pricing_export_' + new Date().toISOString().slice(0,10) + '.csv');
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            
            showToast('Export downloaded successfully!', 'success');
        });
    });

    // ===== Edit Links (Buyer / Seller) =====
    let bestbuyEditLinksRow = null;

    function openBestbuyEditLinksModal(row) {
        bestbuyEditLinksRow = row;
        const d = row.getData();
        const sku = d['(Child) sku'] || d['sku'] || '';
        document.getElementById('bestbuyEditLinksSku').textContent = sku;
        document.getElementById('bestbuySellerLinkInput').value = d['S Link'] || '';
        document.getElementById('bestbuyBuyerLinkInput').value = d['B Link'] || '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('bestbuyEditLinksModal')).show();
    }

    $(document).on('click', '#bestbuySaveLinksBtn', function() {
        if (!bestbuyEditLinksRow) return;
        const d = bestbuyEditLinksRow.getData();
        const sku = d['(Child) sku'] || d['sku'] || '';
        const sellerLink = document.getElementById('bestbuySellerLinkInput').value.trim();
        const buyerLink = document.getElementById('bestbuyBuyerLinkInput').value.trim();
        const $btn = $(this);
        $btn.prop('disabled', true).text('Saving...');

        $.ajax({
            url: "{{ route('bestbuy.save.links') }}",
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
                    bestbuyEditLinksRow.update({
                        'S Link': res.seller_link || '',
                        'B Link': res.buyer_link || ''
                    }).then(function() {
                        bestbuyEditLinksRow.reformat();
                    }).catch(function() {
                        bestbuyEditLinksRow.reformat();
                    });
                    showToast('Links saved', 'success');
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('bestbuyEditLinksModal')).hide();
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
</script>
@endsection
