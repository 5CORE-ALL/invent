@extends('layouts.vertical', ['title' => 'PLS - Analytics', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter { display: none !important; }
        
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

        .tabulator-paginator label {
            margin-right: 5px;
        }
        
        .copy-sku-btn:hover {
            color: #0d6efd !important;
        }

        /* Filter + summary badges — same UI as /ebay-tabulator-view */
        #pls-filter-bar .form-select {
            width: auto !important;
            max-width: 140px;
            padding-right: 1.35rem !important;
            padding-left: 0.5rem !important;
            background-position: right 0.35rem center !important;
        }
        #pls-filter-bar {
            gap: 8px 10px !important;
            position: relative;
            z-index: 30;
        }
        #pls-filter-bar .dropdown,
        #pls-filter-bar .btn-group {
            position: relative;
        }
        #pls-filter-bar .dropdown.show,
        #pls-filter-bar .btn-group.show {
            z-index: 40;
        }
        #pls-filter-bar .dropdown-menu {
            z-index: 41;
        }
        #pls-table-wrapper,
        #pls-table-wrapper .tabulator {
            position: relative;
            z-index: 1;
        }
        #summary-stats {
            order: -1;
            padding: 0.5rem 0.7rem !important;
            margin-top: 0 !important;
            margin-bottom: 0.5rem !important;
        }
        #summary-stats .ebay2-summary-badge-row,
        #summary-stats .d-flex { gap: 8px !important; }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'pls'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'pls'])
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    <script src="{{ asset('js/npft-coupon-column.js') }}?v={{ file_exists(public_path('js/npft-coupon-column.js')) ? filemtime(public_path('js/npft-coupon-column.js')) : '1' }}"></script>
    @include('partials.lazy-chart-js')
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'PLS - Analytics',
        'sub_title' => '',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2 d-flex flex-column">
                <div class="d-flex align-items-center flex-wrap gap-2" id="pls-filter-bar">
                    <select id="inventory-filter" class="form-select form-select-sm" style="width: auto;">
                        <option value="all">INV</option>
                        <option value="zero">0 INV</option>
                        <option value="more" selected>INV &gt; 0</option>
                    </select>

                    <select id="sold-filter" class="form-select form-select-sm" style="width: auto;" title="Filter by sold (L30) quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>

                    <select id="pl30-trend-filter" class="form-select form-select-sm" style="width: auto;"
                        title="PPLS L30 arrow: Up = PPLS L30 &gt; PLS L30, Down = PPLS L30 &lt; PLS L30, Equal = same">
                        <option value="all" selected>PPLS L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>

                    <select id="gpft-filter" class="form-select form-select-sm" style="width: auto;">
                        <option value="all">GPFT%</option>
                        <option value="negative">Negative</option>
                        <option value="0-10">0-10%</option>
                        <option value="10-20">10-20%</option>
                        <option value="20-30">20-30%</option>
                        <option value="30-40">30-40%</option>
                        <option value="40plus">Above 40%</option>
                    </select>

                    <select id="roi-filter" class="form-select form-select-sm" style="width: auto;">
                        <option value="all">ROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-75">40–75%</option>
                        <option value="75-125">75–125%</option>
                        <option value="gt125">125%+</option>
                    </select>

                    <select id="nroi-filter" class="form-select form-select-sm" style="width: auto;" title="NROI% band">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>

                    <select id="npft-filter" class="form-select form-select-sm" style="width: auto;" title="NPFT% band">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>

                    <select id="dil-filter" class="form-select form-select-sm" style="width: auto;">
                        <option value="all">DIL%</option>
                        <option value="red">Red &lt;25%</option>
                        <option value="green">Green 25-50%</option>
                        <option value="pink">Pink 50%+</option>
                    </select>

                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                            aria-expanded="false" title="Columns">
                            <i class="fa fa-eye"></i>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu"></ul>
                    </div>

                    <button id="export-btn" class="btn btn-sm btn-info" title="Export CSV">
                        <i class="fas fa-file-excel"></i>
                    </button>

                    <div class="btn-group">
                        <button type="button" id="pls-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode"><i class="fas fa-percent"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end" id="pls-price-pct-dropdown">
                            <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="amz"><i class="fab fa-amazon text-warning"></i> Amz Prc</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                        </ul>
                    </div>
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'pls', 'amzRuleMode' => 'dec'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'pls', 'amzRuleMode' => 'inc'])
                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'pls'])
                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'pls'])
                    @include('partials.pls-zero-sold-coupon', ['plsCpnPart' => 'button'])

                    <button id="pls-clear-sprice-btn" class="btn btn-sm btn-danger" style="display: none;">
                        <i class="fas fa-eraser"></i> Clear SPRICE
                    </button>

                    <!-- Play / Pause parent navigation -->
                    <div class="btn-group align-items-center ms-2" role="group" aria-label="Parent navigation">
                        <button type="button" id="play-backward" class="btn btn-sm btn-light rounded-circle shadow-sm" title="Previous parent" disabled>
                            <i class="fas fa-step-backward"></i>
                        </button>
                        <button type="button" id="play-auto" class="btn btn-sm btn-primary rounded-circle shadow-sm" title="Start parent navigation">
                            <i class="fas fa-play"></i>
                        </button>
                        <button type="button" id="play-pause" class="btn btn-sm btn-warning rounded-circle shadow-sm" style="display: none;" title="Stop navigation and show all">
                            <i class="fas fa-pause"></i>
                        </button>
                        <button type="button" id="play-forward" class="btn btn-sm btn-light rounded-circle shadow-sm" title="Next parent" disabled>
                            <i class="fas fa-step-forward"></i>
                        </button>
                    </div>
                </div>

                {{-- Summary badges — names + UI match /ebay-tabulator-view --}}
                <div id="summary-stats" class="mt-2 p-3 bg-light rounded">
                    <div class="ebay2-summary-badge-row" role="group" aria-label="Summary metrics">
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales & Profit">
                                <span class="badge bg-primary fs-6 p-2" id="total-sales-amt-badge"
                                    style="color: black; font-weight: bold;"
                                    title="Σ (Price × PLS L30) across filtered rows">Sales: $0</span>
                                <span class="badge fs-6 p-2" id="qty-sold-badge"
                                    style="background-color: #6f42c1; color: white; font-weight: bold;"
                                    title="Σ PLS L30 units sold on filtered rows">Qty: 0</span>
                                <span class="badge bg-info fs-6 p-2" id="avg-gpft-badge"
                                    style="color: black; font-weight: bold;"
                                    title="Weighted GPFT% = Σ Profit / Σ Sales × 100">GPFT: 0%</span>
                                <span class="badge bg-secondary fs-6 p-2" id="groi-percent-badge"
                                    style="color: white; font-weight: bold;"
                                    title="Weighted GROI% = Σ Profit / Σ COGS × 100">GROI: 0%</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing">
                                <span class="badge bg-warning fs-6 p-2" id="avg-price-badge"
                                    style="color: black; font-weight: bold;">Prc: $0.00</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'pls'])
                            </x-analytics-card>
                            <x-analytics-card title="Rows & Sold">
                                <span class="badge bg-dark fs-6 p-2" id="rows-count-badge"
                                    style="color: white; font-weight: bold;"
                                    title="Number of rows currently shown after filters">Rows: 0</span>
                                <span class="badge bg-danger fs-6 p-2" id="zero-sold-count-badge"
                                    style="color: white; font-weight: bold; cursor: pointer;"
                                    title="Click to filter 0 sold items (INV&gt;0)">0 Sold: 0</span>
                                <span class="badge fs-6 p-2" id="more-sold-count-badge"
                                    style="background-color: #b6e0fe; color: #0f172a; font-weight: 700; cursor: pointer;"
                                    title="Click to filter items with sales (INV&gt;0)">&gt; 0 Sold: 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Price & LMP Alerts">
                                <span class="badge fs-6 p-2" id="pls-blue-triangle-badge"
                                    style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Blue triangle: S PRC ≠ Price. Click to show only those rows. Click again to clear.">
                                    <i class="fas fa-exclamation-triangle"></i> 0</span>
                                @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'pls-price-gt-lmp-badge', 'pglChannelKey' => 'pls', 'pglPriceField' => 'price'])
                                @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'pls-price-lt80-lmp-badge', 'pltChannelKey' => 'pls', 'pltPriceField' => 'price'])
                                <x-analytics-push-price />
                            </x-analytics-card>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-body" style="padding: 0;">
                <!-- Discount Input Box (shown when Price % mode is active and SKUs are selected) -->
                <div id="pls-discount-input-container" class="p-2 bg-light border-bottom" style="display: none;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span id="pls-selected-skus-count" class="fw-bold"></span>
                        <span id="pls-discount-controls" class="d-flex align-items-center gap-2">
                            <select id="pls-discount-type-select" class="form-select form-select-sm" style="width: 120px;">
                                <option value="percentage">Percentage</option>
                                <option value="value">Value ($)</option>
                            </select>
                            <label class="mb-0 fw-bold" id="pls-discount-label">Value:</label>
                            <input type="number" id="pls-discount-input" class="form-control form-control-sm"
                                placeholder="Enter %" step="0.01" style="width: 100px;">
                        </span>
                        <span id="pls-amz-mode-hint" class="text-muted small d-none">
                            <i class="fab fa-amazon text-warning"></i> Apply sets SPRICE = Amz price
                        </span>
                        <button id="pls-apply-discount-btn" class="btn btn-primary btn-sm">Apply</button>
                        <button id="pls-clear-sprice-selected-btn" class="btn btn-sm btn-danger">
                            <i class="fa fa-trash"></i> Clear SPRICE
                        </button>
                    </div>
                </div>
                <div id="pls-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column;">
                    <div class="p-2 bg-light border-bottom d-flex flex-wrap gap-2 align-items-center">
                        <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Search Parent..." style="max-width: 220px;">
                        <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search SKU..." style="max-width: 220px;">
                    </div>
                    <div id="pls-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Links Modal -->
    <div class="modal fade" id="plsEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="plsEditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="plsSellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="plsBuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="plsSaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'pls', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'pls', 'amzRuleMode' => 'inc'])
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'pls'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'pls'])
    @include('partials.pls-zero-sold-coupon', ['plsCpnPart' => 'modal'])
@endsection

@section('script-bottom')
<script>
    // S PRC is saved + pushed by the server (pls:sprc-dil-auto-push). The page only shows it.
    window.CH_STD_SERVER_OWNED = true;
    // The server job pushes every S PRC. The page never queues a push on open (no client-side push queue).
    window.CH_PUSH_SPRICE_SERVER_ONLY = true;
    // A clearance SKU is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in both modes.
    window.CH_CLEARANCE_KEEPS_RULES = true;
    // The SNROI% column here is (S PRC x PLS% - Ship - LP) / LP with no Ads%, so the SNROI Cap judges the same number.
    window.CH_PROMO_ADS_FN = function() { return 0; };
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'pls'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'pls'])
    @include('partials.pls-zero-sold-coupon', ['plsCpnPart' => 'script'])
    @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
    @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'pls', 'temuRuleLiveLabel' => 'Price'])
    const COLUMN_VIS_KEY = "pls_tabulator_column_visibility";
    const PLS_PERCENTAGE = {{ (float) ($plsTakeHome ?? (($plsPercentage ?? 100) / 100)) }};
    let table = null;
    let allTableData = [];

    // Play / Pause parent navigation state
    let plsUniqueParents = [];
    let isPlsPlayActive = false;
    let currentPlsParentIndex = -1;

    // Badge filter toggles (same pattern as /ebay-tabulator-view)
    let zeroSoldFilterActive = false;
    let moreSoldFilterActive = false;
    let priceGtLmpFilterActive = false;
    let priceLt80LmpFilterActive = false;
    let blueTriangleFilterActive = false;

    function plsIsParentRow(d) {
        return !!(d && (d.is_parent || d.is_parent_summary || (d.parent && String(d.parent).toUpperCase().indexOf('PARENT') === 0 && String(d.sku || '').toUpperCase().indexOf('PARENT') !== -1)));
    }
    /** Saved S PRC (what the server holds). Shown even when it equals Price. */
    function plsSavedSprice(data) {
        if (!data || plsIsParentRow(data)) return 0;
        if (typeof chPromoTableSprice === 'function') {
            const saved = Number(chPromoTableSprice(data)) || 0;
            if (saved > 0) return saved;
        }
        const stored = parseFloat(data.sprice != null ? data.sprice : data.SPRICE) || 0;
        return stored > 0 ? stored : 0;
    }
    function plsSpriceRule() {
        return (typeof window.spriceActiveRule === 'function') ? window.spriceActiveRule() : 'std';
    }
    /** Std Prc of the row. */
    function plsStdPrice(d) {
        const n = parseFloat(d && (d.STANDARD_PRICE != null && d.STANDARD_PRICE !== '' ? d.STANDARD_PRICE : d.standard_price));
        return (isFinite(n) && n > 0) ? n : 0;
    }
    /** PLS has no LMP data, so no LMP rule applies on this page. */
    function plsRowLmp() { return 0; }
    /** No A Price / Amz cap on PLS. */
    function plsAmzPrice() { return 0; }
    /** Sprc Dil price before the Std Prc maximum: Dil slab + Diff points, with Ship in the price (no Ads, no CVR overlay). 0 when the rule gives none. */
    function plsDilRawSprice(data) {
        if (typeof ebayDilGroiMetaForRow !== 'function') return 0;
        const meta = ebayDilGroiMetaForRow(data);
        const n = meta ? Number(meta.rawSprc > 0 ? meta.rawSprc : meta.sprc) : 0;
        return n > 0 ? Math.round(n * 100) / 100 : 0;
    }
    /** Sprc Dil switch ON: the Dil price with Std Prc as the maximum. No LMP cap. */
    function plsCapDilSprice(data, raw) {
        let out = Math.round((parseFloat(raw) || 0) * 100) / 100;
        if (!(out > 0)) return 0;
        const std = plsStdPrice(data);
        if (std > 0 && out > std + 0.0001) out = Math.round(std * 100) / 100;
        return out;
    }
    /** The rule price of the ON switch, with its caps, worked out live. 0 while the rules load or when the row has none. */
    function plsLiveRuleSprice(data) {
        if (!data || plsIsParentRow(data)) return 0;
        try {
            // Both switches OFF: no rule prices anything, the saved S PRC stays as it is.
            if (plsSpriceRule() === 'none') return 0;
            // Clearance (Inv days clearance = YES): only the Clearance Target NROI% prices it, in either mode. No slab, Diff or Std rule.
            if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) {
                return typeof window.ebayClearancePriceForRow === 'function' ? (Number(window.ebayClearancePriceForRow(data)) || 0) : 0;
            }
            if (plsSpriceRule() === 'dil') {
                if (window._ebayDilRulesLoaded !== true) return 0;
                const raw = plsDilRawSprice(data);
                return raw > 0 ? plsCapDilSprice(data, raw) : 0;
            }
            if (window.__chStdSettled !== true) return 0;
            if (typeof window.chStdPriceForRow === 'function') {
                const std = Number(window.chStdPriceForRow(data)) || 0;
                if (std > 0) return Math.round(std * 100) / 100;
            }
        } catch (e) { /* rules not loaded yet */ }
        return 0;
    }
    window.plsLiveRuleSprice = plsLiveRuleSprice;
    /** Live rule price first (so a switch or rule edit repaints at once), else the saved S PRC. */
    function plsVisibleSprice(data) {
        // The S PRC shown, compared with Price for the blue triangle and pushed, is ONLY the one the server saved
        // (pls:sprc-dil-auto-push / pls:push-blue-prices). The page used to work out its own rule price in the browser;
        // any difference from the server's maths (it once read Dil as 0) made ~500 SKUs blue and queued ~500 pushes on
        // every open that fought the server. One calculation, one owner: the server.
        if (!data || plsIsParentRow(data)) return 0;
        return plsSavedSprice(data);
    }
    function plsShownSprice(d) { return plsVisibleSprice(d); }
    /** SGROI at a price: ((price x PLS% - Ship - LP) / LP) x 100. null without LP or price. */
    function plsSgroiAtPrice(d, price) {
        const p = parseFloat(price);
        const lp = parseFloat(d && d.lp) || 0;
        if (!(p > 0) || !(lp > 0)) return null;
        const ship = parseFloat(d && d.ship) || 0;
        return (((p * PLS_PERCENTAGE) - ship - lp) / lp) * 100;
    }
    /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
    function plsDiffCfgNow() {
        const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
        return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
    }
    /** Std Diff % = (Std Prc - Price) / Price x 100, same as /amazon-tabulator-view. null when either is missing. */
    function plsStdPrcDiffPct(rowData) {
        if (!rowData || plsIsParentRow(rowData)) return null;
        const std = plsStdPrice(rowData);
        const price = parseFloat(rowData.price) || 0;
        if (!(std > 0) || !(price > 0)) return null;
        return ((std - price) / price) * 100;
    }
    /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
    function plsRenderStdPrcDiff(el, rowData) {
        const pct = plsStdPrcDiffPct(rowData);
        let html = '';
        let bg = '';
        let color = '';
        if (pct !== null) {
            if (pct > plsDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
    // The Sprc Dil Diff rule reads Std Prc and the PLS price from these two columns.
    window.ebayDiffStdPrice = function(d) { return plsStdPrice(d); };
    window.ebayDiffLivePrice = function(d) { return parseFloat(d && d.price) || 0; };
    /** Repaint every S PRC dependent cell from the rule now ON (switch, or a rule edit). No row writes, no scroll jump. */
    function plsRefreshSpriceCells() {
        if (typeof table === 'undefined' || !table || typeof table.getRows !== 'function') return;
        try {
            (table.getRows('visible') || []).forEach(function(row) {
                try { if (row && typeof row.reformat === 'function') row.reformat(); } catch (e) { /* ignore */ }
            });
        } catch (e) { /* ignore */ }
        try { if (typeof updateSummary === 'function') updateSummary(); } catch (e2) { /* ignore */ }
    }
    window.plsRefreshSpriceCells = plsRefreshSpriceCells;
    // Switch Sprc Dil <-> Std prc vs dil: repaint at once from the ON rule. The server saves the same S PRC right after the response.
    window.spriceOnRuleSwitched = function() { plsRefreshSpriceCells(); };
    // A Sprc Dil edit (slab, Diff) was saved: the cells repaint from the new rule; the server saves it too.
    window.ebayOnDilRulesSaved = function() { plsRefreshSpriceCells(); };
    // Rules and the clearance list finish loading after the first paint: repaint once so no S PRC stays blank.
    $(document).on('chStd:settled', function() { plsRefreshSpriceCells(); });
    /** The cell dollar. */
    function ebayDisplayedSprice(data) {
        return plsVisibleSprice(data);
    }
    window.ebayDisplayedSprice = ebayDisplayedSprice;
    function plsRowSpriceForAlert(data) {
        return plsVisibleSprice(data);
    }
    /** Live SGROI / SGPFT from the same S PRC the cell paints.  */
    function plsSMetrics(data) {
        const sprice = plsVisibleSprice(data);
        if (!(sprice > 0) || !data) return { sroi: null, sgpft: null };
        const lp = parseFloat(data.lp) || 0;
        const ship = parseFloat(data.ship) || 0;
        if (!(lp > 0)) return { sroi: null, sgpft: null };
        const gross = sprice * PLS_PERCENTAGE - ship - lp;
        return {
            sroi: (gross / lp) * 100,
            sgpft: (gross / sprice) * 100,
        };
    }
    function plsMetricSpan(field, percent) {
        if (percent == null || !isFinite(percent)) return '';
        const st = (window.MetricPctColors && typeof MetricPctColors.styleForField === 'function')
            ? (MetricPctColors.styleForField(field, percent) || '')
            : '';
        const text = Math.round(percent) + '%';
        return st ? '<span style="' + st + '">' + text + '</span>' : text;
    }
    function plsInv(data) {
        if (!data) return 0;
        const raw = data.inventory != null ? data.inventory : (data.INV != null ? data.INV : data.inv);
        return parseFloat(raw) || 0;
    }
    function plsHasBlueTriangle(data) {
        if (plsIsParentRow(data)) return false;
        if (!(plsInv(data) > 0)) return false;
        const sprice = plsRowSpriceForAlert(data);
        const price = parseFloat(data && data.price) || 0;
        return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
    }
    window.plsHasBlueTriangle = plsHasBlueTriangle;
    // Blue triangles on screen: ask the server to start its push in the background now (same as Amazon's auto-start
    // Push Prc), not at the next 10-minute tick. The page pushes nothing itself; the server also throttles and never
    // runs two pushes at once. At most one request per 3 minutes from this tab.
    let plsLastKickAt = 0;
    function plsKickBluePush(blueCount) {
        if (!(blueCount > 0)) return;
        const now = Date.now();
        if (now - plsLastKickAt < 180000) return;
        plsLastKickAt = now;
        $.ajax({
            url: '/pls-kick-blue-push',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
        });
    }
    function syncPlsTriangleBadgeState() {
        $('#pls-blue-triangle-badge').css({
            outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
            outlineOffset: blueTriangleFilterActive ? '2px' : ''
        });
    }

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

    $(document).ready(function() {

        // ---- Edit Links (Buyer / Seller) ----
        let plsEditLinksRow = null;
        window.openPlsEditLinksModal = function(row) {
            plsEditLinksRow = row;
            const d = row.getData();
            $('#plsEditLinksSku').text(d.sku || '');
            $('#plsSellerLinkInput').val(d.seller_link || '');
            $('#plsBuyerLinkInput').val(d.buyer_link || '');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('plsEditLinksModal')).show();
        };
        $('#plsSaveLinksBtn').on('click', function() {
            if (!plsEditLinksRow) return;
            const sku = plsEditLinksRow.getData().sku;
            const sellerLink = $('#plsSellerLinkInput').val().trim();
            const buyerLink = $('#plsBuyerLinkInput').val().trim();
            const $btn = $(this);
            $btn.prop('disabled', true).text('Saving...');
            $.ajax({
                url: '/pls/save-links',
                method: 'POST',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    sku: sku,
                    seller_link: sellerLink,
                    buyer_link: buyerLink
                },
                success: function(res) {
                    if (res && res.success) {
                        plsEditLinksRow.update({
                            seller_link: res.seller_link || '',
                            buyer_link: res.buyer_link || ''
                        }).then(function() {
                            plsEditLinksRow.reformat();
                        }).catch(function() {
                            plsEditLinksRow.reformat();
                        });
                        showToast('Links saved successfully', 'success');
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('plsEditLinksModal')).hide();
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

        $('#inventory-filter, #pl30-trend-filter, #gpft-filter, #roi-filter, #nroi-filter, #npft-filter, #dil-filter').on('change', function () { applyFilters(); });
        $('#sku-search, #parent-search').on('keyup', function () { applyFilters(); });

        function applyFilters() {
            if (window.ParentExpand && ParentExpand.isExpanded()) {
                ParentExpand.beforeFilters(function(){ applyFilters(); });
                return;
            }
            if (!table) return;
            table.clearFilter();

            // When Play navigation is active, only show rows matching the current parent
            if (isPlsPlayActive && plsUniqueParents.length > 0 && currentPlsParentIndex >= 0) {
                const currentKey = plsUniqueParents[currentPlsParentIndex];
                if (currentKey) {
                    table.addFilter(function(data) {
                        const p = normalizePlsParentKey(data.parent);
                        return p === currentKey || p === ('PARENT ' + currentKey);
                    });
                }
                if (priceGtLmpFilterActive && window.PriceGtLmpBadge) {
                    table.addFilter(function(data) {
                        return PriceGtLmpBadge.hasRedTriangle(data, 'price');
                    });
                }
                if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
                    table.addFilter(function(data) {
                        return PriceLt80LmpBadge.hasPurpleTriangle(data, 'price');
                    });
                }
                if (blueTriangleFilterActive) {
                    table.addFilter(function(data) {
                        return plsHasBlueTriangle(data);
                    });
                }
                updateSummary();
                return;
            }
            
            const invFilter = $('#inventory-filter').val();
            const gpftFilter = $('#gpft-filter').val();
            const roiFilter = $('#roi-filter').val();
            const nroiFilter = $('#nroi-filter').val();
            const npftFilter = $('#npft-filter').val();
            const dilFilter = $('#dil-filter').val();
            const pl30TrendFilter = $('#pl30-trend-filter').val();
            const skuSearch = ($('#sku-search').val() || '').toString().trim().toLowerCase();
            const parentSearch = ($('#parent-search').val() || '').toString().trim().toLowerCase();
            
            table.addFilter(function(data) {
                if (skuSearch && !((data.sku || '').toString().toLowerCase().includes(skuSearch))) return false;
                if (parentSearch && !((data.parent || '').toString().toLowerCase().includes(parentSearch))) return false;

                const inv = parseInt(data.inventory) || 0;
                if (invFilter === 'zero' && inv !== 0) return false;
                if (invFilter === 'more' && inv <= 0) return false;

                // PPLS L30 arrow (projected 30-day units vs PLS L30)
                if (pl30TrendFilter && pl30TrendFilter !== 'all' && !plsIsParentRow(data)) {
                    const p = Math.round(((parseFloat(data['PLS L7']) || 0) / 7) * 30);
                    const l30 = Math.round(parseFloat(data.pls_l30) || 0);
                    if (pl30TrendFilter === 'up' && !(p > l30)) return false;
                    if (pl30TrendFilter === 'down' && !(p < l30)) return false;
                    if (pl30TrendFilter === 'equal' && !(p === l30)) return false;
                }

                // GPFT slabs — same as /ebay-tabulator-view (Above 40%)
                if (gpftFilter !== 'all') {
                    const gpft = parseFloat(data.gpft_pct) || 0;
                    if (gpftFilter === 'negative' && gpft >= 0) return false;
                    if (gpftFilter === '0-10' && (gpft < 0 || gpft >= 10)) return false;
                    if (gpftFilter === '10-20' && (gpft < 10 || gpft >= 20)) return false;
                    if (gpftFilter === '20-30' && (gpft < 20 || gpft >= 30)) return false;
                    if (gpftFilter === '30-40' && (gpft < 30 || gpft >= 40)) return false;
                    if (gpftFilter === '40plus' && gpft < 40) return false;
                }
                
                if (roiFilter !== 'all') {
                    const roi = parseFloat(data.roi_pct) || 0;
                    if (roiFilter === 'lt40' && roi >= 40) return false;
                    if (roiFilter === '40-75' && (roi < 40 || roi >= 75)) return false;
                    if (roiFilter === '75-125' && (roi < 75 || roi >= 125)) return false;
                    if (roiFilter === 'gt125' && roi < 125) return false;
                }

                // NROI% bands (value shown in NROI% column; PLS has no ads so NROI = GROI)
                if (nroiFilter !== 'all') {
                    const nroi = parseFloat(data.nroi_pct != null ? data.nroi_pct : data.roi_pct) || 0;
                    if (nroiFilter === 'lt-40' && !(nroi < 40)) return false;
                    if (nroiFilter === '40-70' && !(nroi >= 40 && nroi < 70)) return false;
                    if (nroiFilter === '70-125' && !(nroi >= 70 && nroi < 125)) return false;
                    if (nroiFilter === 'gte-125' && !(nroi >= 125)) return false;
                }

                // NPFT% bands (value shown in NPFT% column)
                if (npftFilter !== 'all') {
                    const npft = parseFloat(data.gpft_pct) || 0;
                    if (npftFilter === 'lte-10' && !(npft <= 10)) return false;
                    if (npftFilter === '10-20' && !(npft > 10 && npft < 20)) return false;
                    if (npftFilter === '20-33' && !(npft >= 20 && npft < 33)) return false;
                    if (npftFilter === 'gte-33' && !(npft >= 33)) return false;
                }
                
                // DIL slabs — same as /ebay-tabulator-view (Red <25%, Green 25-50%, Pink 50%+)
                if (dilFilter !== 'all') {
                    const dil = parseFloat(data.dil_pct) || 0;
                    if (dilFilter === 'red' && dil >= 25) return false;
                    if (dilFilter === 'green' && (dil < 25 || dil >= 50)) return false;
                    if (dilFilter === 'pink' && dil < 50) return false;
                }

                // Badge toggles (INV > 0 for sold counts — mirrors eBay E Stock > 0)
                if (zeroSoldFilterActive) {
                    const soldQty = parseInt(data.pls_l30) || 0;
                    if (!(soldQty === 0 && inv > 0)) return false;
                }
                if (moreSoldFilterActive) {
                    const soldQty = parseInt(data.pls_l30) || 0;
                    if (!(soldQty > 0 && inv > 0)) return false;
                }
                if (priceGtLmpFilterActive && window.PriceGtLmpBadge && !PriceGtLmpBadge.hasRedTriangle(data, 'price')) return false;
                if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge && !PriceLt80LmpBadge.hasPurpleTriangle(data, 'price')) return false;
                if (blueTriangleFilterActive && !plsHasBlueTriangle(data)) return false;

                return true;
            });
            
            updateSummary();
        }

        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.bind({
                badge: '#pls-price-gt-lmp-badge',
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
                badge: '#pls-price-lt80-lmp-badge',
                getActive: function() { return priceLt80LmpFilterActive; },
                onToggle: function(on) {
                    priceLt80LmpFilterActive = on;
                    if (on) blueTriangleFilterActive = false;
                    applyFilters();
                }
            });
        }
        $('#pls-blue-triangle-badge').on('click', function() {
            blueTriangleFilterActive = !blueTriangleFilterActive;
            if (blueTriangleFilterActive) {
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
            }
            applyFilters();
        });

        // ========== Play / Pause parent navigation ==========
        function normalizePlsParentKey(val) {
            if (val == null || val === '') return '';
            return String(val).trim().replace(/\s+/g, ' ').replace(/^PARENT\s+/i, '');
        }
        function buildPlsUniqueParents() {
            if (!table) return [];
            const allRows = table.getData('all') || [];
            const seen = {};
            const list = [];
            allRows.forEach(function(r) {
                const p = normalizePlsParentKey(r.parent);
                if (p && !seen[p]) {
                    seen[p] = true;
                    list.push(p);
                }
            });
            list.sort(function(a, b) { return String(a).localeCompare(String(b)); });
            return list;
        }
        function updatePlsPlayButtonStates() {
            $('#play-backward').prop('disabled', !isPlsPlayActive || currentPlsParentIndex <= 0);
            $('#play-forward').prop('disabled', !isPlsPlayActive || currentPlsParentIndex >= plsUniqueParents.length - 1);
        }
        function startPlsPlay() {
            plsUniqueParents = buildPlsUniqueParents();
            if (plsUniqueParents.length === 0) {
                showToast('No parent groups found in data', 'info');
                return;
            }
            isPlsPlayActive = true;
            currentPlsParentIndex = 0;
            $('#play-auto').hide();
            $('#play-pause').show();
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updatePlsPlayButtonStates();
        }
        function stopPlsPlay() {
            isPlsPlayActive = false;
            currentPlsParentIndex = -1;
            $('#play-pause').hide();
            $('#play-auto').show();
            applyFilters();
            updatePlsPlayButtonStates();
        }
        function nextPlsParent() {
            if (!isPlsPlayActive) return;
            if (currentPlsParentIndex >= plsUniqueParents.length - 1) return;
            currentPlsParentIndex++;
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updatePlsPlayButtonStates();
        }
        function previousPlsParent() {
            if (!isPlsPlayActive) return;
            if (currentPlsParentIndex <= 0) return;
            currentPlsParentIndex--;
            applyFilters();
            try { table.setPage(1); } catch (e) {}
            updatePlsPlayButtonStates();
        }
        $('#play-auto').on('click', startPlsPlay);
        $('#play-pause').on('click', stopPlsPlay);
        $('#play-forward').on('click', nextPlsParent);
        $('#play-backward').on('click', previousPlsParent);

        // Initialize Tabulator
        table = new Tabulator('#pls-table', {
            ajaxURL: '/pls-pricing-data-json',
            ajaxResponse: function (url, params, resp) {
                // NPFT% = GPFT% on this page (no Ads%); give it its own field.
                if (Array.isArray(resp)) resp.forEach(function (r) { if (r && r.npft_pct === undefined) r.npft_pct = r.gpft_pct; });
                return resp;
            },
            ajaxSorting: false,
            layout: 'fitDataStretch',
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200, true],
            paginationCounter: 'rows',
            initialSort: [
                {column: "sku", dir: "asc"}
            ],
            columnCalcs: 'both',
            langs: {
                "default": {
                    "pagination": {
                        "page_size": "SKU Count"
                    }
                }
            },
            rowFormatter: function(row) {
                if (row.getData().parent && row.getData().parent.startsWith('PARENT')) {
                    row.getElement().style.backgroundColor = "#fffef2";
                }
            },
            columns: [
                {
                    title: "Select",
                    field: "_select",
                    hozAlign: "center",
                    headerSort: false,
                    visible: false,
                    titleFormatter: function(column) {
                        return `<div style="display:flex;align-items:center;justify-content:center;gap:5px;">
                            <span>Select</span>
                            <input type="checkbox" id="pls-select-all-checkbox" style="cursor:pointer;" title="Select All">
                        </div>`;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sku = rowData.sku;
                        if (!sku) return '';
                        const isChecked = plsSelectedSkus.has(sku) ? 'checked' : '';
                        return `<input type="checkbox" class="pls-sku-select-checkbox" data-sku="${sku}" ${isChecked} style="cursor:pointer;">`;
                    },
                    width: 60
                },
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
                    width: 70
                },
                ParentExpand.columnDef(),
                {
                    title: "SKU",
                    field: "sku",
                    headerFilter: "input",
                    headerFilterPlaceholder: "Search SKU...",
                    frozen: true,
                    width: 200,
                    sorter: function(a, b, aRow, bRow, column, dir, sorterParams) {
                        // Case-insensitive alphabetical sorting
                        const aVal = (a || '').toString().toUpperCase();
                        const bVal = (b || '').toString().toUpperCase();
                        return aVal.localeCompare(bVal);
                    },
                    formatter: function(cell) {
                        // Same layout as /amazon-tabulator-view: SKU (ellipsis) + copy button on one line.
                        const sku = cell.getValue() || '';
                        const rowData = cell.getRow().getData();
                        const escAttr = (s) => String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;')
                            .replace(/</g, '&lt;').replace(/>/g, '&gt;');

                        // No copy button on parent rows
                        if (plsIsParentRow(rowData)) {
                            return `<span style="font-weight: bold;">${sku}</span>`;
                        }

                        return `<div style="display: flex; align-items: center; gap: 4px; flex-wrap: nowrap; min-width: 0; max-width: 100%;">
                            <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0;" title="${escAttr(sku)}">${sku}</span>
                            <button class="btn btn-sm btn-link copy-sku-btn p-0 flex-shrink-0" data-sku="${escAttr(sku)}" title="Copy SKU">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>`;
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
                        const buyerLink = d.buyer_link || '';
                        const sellerLink = d.seller_link || '';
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
                        openPlsEditLinksModal(cell.getRow());
                    }
                },
                {
                    title: "INV",
                    field: "inventory",
                    hozAlign: "center",
                    width: 50,
                    sorter: "number",
                    formatter: function(cell) {
                        const v = parseInt(cell.getValue() || 0);
                        return `<span style="font-weight:600;">${v}</span>`;
                    }
                },
                {
                    title: "OV L30",
                    field: "l30",
                    hozAlign: "center",
                    width: 50,
                    sorter: "number",
                    formatter: function(cell) {
                        const v = parseInt(cell.getValue() || 0);
                        return `<span style="font-weight:600;">${v}</span>`;
                    }
                },
                {
                    title: "Dil",
                    field: "dil_pct",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const INV = parseFloat(rowData.inventory) || 0;
                        const OVL30 = parseFloat(rowData.l30) || 0;
                        
                        if (INV === 0) return '<span style="color: #6c757d;">0%</span>';
                        
                        const dil = (OVL30 / INV) * 100;
                        let color = '';
                        // Same bands as /ebay-tabulator-view (red absorbs former yellow)
                        if (dil < 25) color = '#a00211';
                        else if (dil >= 25 && dil < 50) color = '#28a745';
                        else color = '#e83e8c';
                        
                        return `<span style="color: ${color}; font-weight: 600;">${Math.round(dil)}%</span>`;
                    },
                    width: 50
                },
                {
                    title: "PLS INV",
                    field: "pls_inventory",
                    hozAlign: "center",
                    width: 80,
                    sorter: "number",
                    formatter: function(cell) {
                        const v = parseInt(cell.getValue() || 0);
                        return `<span style="font-weight:600; color: #28a745;">${v}</span>`;
                    }
                },
                {
                    title: "PLS L30",
                    field: "pls_l30",
                    hozAlign: "center",
                    width: 80,
                    sorter: "number",
                    visible: true,
                    formatter: function(cell) {
                        const v = parseInt(cell.getValue() || 0);
                        return `<span style="font-weight:600; color: #17a2b8;">${v}</span>`;
                    }
                },
                {
                    title: "PLS L7 Sold",
                    field: "PLS L7",
                    hozAlign: "center",
                    width: 60,
                    sorter: "number",
                    headerTooltip: "Units sold in the last 7 Pacific days (through today), from marketplace order lines.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (plsIsParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                        return Math.round(parseFloat(cell.getValue()) || 0);
                    }
                },
                {
                    title: "PPLS L30",
                    field: "p_pls_l30",
                    hozAlign: "center",
                    width: 70,
                    sorter: "number",
                    headerTooltip: "Projected units sold (30-day pace) = PLS L7 Sold \u00f7 7 \u00d7 30. Arrow compares PPLS L30 vs PLS L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                    mutator: function(value, data) {
                        return ((parseFloat(data["PLS L7"]) || 0) / 7) * 30;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (plsIsParentRow(rowData)) return '<span style="color:#6c757d;">-</span>';
                        const p = Math.round(parseFloat(cell.getValue()) || 0);
                        const l30 = Math.round(parseFloat(rowData.pls_l30) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                        const tip = 'PPLS L30 ' + p + ' vs PLS L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + p +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                {
                    title: "Std Diff",
                    field: "std_prc_diff",
                    hozAlign: "center",
                    width: 62,
                    headerTooltip: "Std Diff = (Std Prc − Price) / Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target SNROI), red = below −5%, green = the rest.",
                    sorter: tabSortBlankLast(function(d) { return plsStdPrcDiffPct(d); }),
                    formatter: function(cell) {
                        return plsRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                    }
                },
                {
                    title: "Price",
                    field: "price",
                    hozAlign: "center",
                    sorter: "number",
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        const rowData = cell.getRow().getData();
                        const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                        const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                        
                        if (value === 0) {
                            return `<span style="color: #a00211; font-weight: 600;">$0.00 <i class="fas fa-exclamation-triangle" style="margin-left: 4px;"></i></span>`;
                        }
                        
                        return `<span style="font-weight: 600;">$${value.toFixed(2)}</span>${lmpTri}${purpleTri}`;
                    },
                    width: 70
                },
                {
                    title: "A Prc",
                    field: "amazon_price",
                    hozAlign: "center",
                    sorter: "number",
                    tooltip: "Amz price",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        if (value === 0) {
                            return `<span style="color: #adb5bd;">-</span>`;
                        }
                        return `<span style="font-weight: 600; color: #ff9900;">$${value.toFixed(2)}</span>`;
                    },
                    width: 70
                },
                {
                    title: "Parent",
                    field: "parent",
                    headerFilter: "input",
                    headerFilterPlaceholder: "Search Parent...",
                    cssClass: "text-primary",
                    tooltip: true,
                    width: 150,
                    visible: false,
                    sorter: function(a, b, aRow, bRow, column, dir, sorterParams) {
                        // Case-insensitive alphabetical sorting
                        const aVal = (a || '').toString().toUpperCase();
                        const bVal = (b || '').toString().toUpperCase();
                        return aVal.localeCompare(bVal);
                    }
                },
                {
                    title: "PLS L60",
                    field: "pls_l60",
                    hozAlign: "center",
                    width: 80,
                    sorter: "number",
                    visible: false,
                    formatter: function(cell) {
                        const v = parseInt(cell.getValue() || 0);
                        return `<span style="font-weight:600; color: #6f42c1;">${v}</span>`;
                    }
                },
                {
                    title: "GROI%",
                    field: "roi_pct",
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
                    width: 60
                },
                {
                    title: "GPFT%",
                    field: "gpft_pct",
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
                        else if (percent >= 20 && percent < 30) color = '#28a745';
                        else color = '#20c997';

                        return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                    },
                    width: 60
                },
                {
                    title: "NROI%",
                    field: "nroi_pct",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "NROI% = GROI%. PLS has no ads. (Price × PLS% − Ship − LP) / LP × 100.",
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
                    width: 60
                },
                {
                    title: "NPFT%",
                    field: "npft_pct",   // own field (copy of gpft_pct, set in ajaxResponse) so the Columns box can tell it from GPFT%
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
                        else if (percent >= 20 && percent < 30) color = '#28a745';
                        else color = '#20c997';

                        return `<span style="color: ${color}; font-weight: 600;">${percent.toFixed(0)}%</span>`;
                    },
                    width: 60
                },
                window.npftCouponColumn({
                    pct: function(r) { return parseFloat(r.coupon_pct) || 0; },
                    price: function(r) { return parseFloat(r.price); },
                    margin: function(r) { const m = parseFloat(r.percentage); return (isFinite(m) && m > 0) ? m : PLS_PERCENTAGE; },
                    ads: function() { return 0; }
                }),
                window.npftCouponColumn({
                    title: 'SNPFT C', field: '_snpft_c', tipLabel: 'SNPFT',
                    tooltip: 'SNPFT% after the coupon discount, on S PRC: (S PRC × (1 − coupon%) × PLS% − Ship − LP) ÷ (S PRC × (1 − coupon%)). Only rows with a coupon running and an S PRC show a value.',
                    pct: function(r) { return parseFloat(r.coupon_pct) || 0; },
                    price: function(r) { return plsVisibleSprice(r); },
                    margin: function() { return PLS_PERCENTAGE; },
                    ads: function() { return 0; }
                }),
                @include('partials.pls-zero-sold-coupon', ['plsCpnPart' => 'column'])
                ...(typeof channelPromoAnalyticsColumns === 'function' ? channelPromoAnalyticsColumns() : (typeof channelPromoPricingColumns === 'function' ? channelPromoPricingColumns() : [])),
                {
                    title: "S PRC",
                    field: "sprice",
                    hozAlign: "center",
                    editable: false,
                    sorter: tabSortBlankLast(function(d) { if (plsIsParentRow(d)) return null; const v = plsVisibleSprice(d); return v > 0 ? v : null; }),
                    visible: true,
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    headerTooltip: "Not editable. The ON switch fills this column: Sprc Dil (Dil slab Target SNROI with Diff, Ship in the price, Std Prc as the maximum) or Std prc vs dil (Std × (1 − (Age + Dil + B + 0 Sold + CVR + Rev Disc)/100), Std Prc is the maximum). Turning one ON turns the other OFF. The server saves it right after a switch or rule edit and pushes twice daily (and every 10 min for blue triangles). LMP and Amz are not used. Brown triangle = capped at Std Prc. Blue triangle = S PRC ≠ Price. Hover for every rule used.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (plsIsParentRow(rowData)) return '';
                        // Clearance SKU: price from the Clearance Target NROI% followed by the red C (blue triangle when it differs from Price). No cap marks.
                        if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(rowData)) {
                            const cv = plsVisibleSprice(rowData);
                            const cMark = (window.chClr && chClr.markHtml) ? chClr.markHtml(rowData) : '';
                            if (!(cv > 0)) return cMark;
                            const cLive = parseFloat(rowData.price) || 0;
                            const cBlue = (cLive > 0 && Math.round(cv * 100) !== Math.round(cLive * 100))
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $' + cv.toFixed(2) + ' ≠ Price $' + cLive.toFixed(2) + '"></i>'
                                : '';
                            return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;"><span style="font-weight:600;">$' + cv.toFixed(2) + '</span>' + cMark + cBlue + '</span>';
                        }
                        const value = plsVisibleSprice(rowData);
                        if (!(value > 0)) return '';
                        const live = parseFloat(rowData.price) || 0;
                        const lmp = parseFloat(rowData.lmp_price || rowData.lmp || rowData.LMP) || 0;
                        const cap = window.SpriceLmpCap ? SpriceLmpCap.apply(rowData, value) : null;
                        const overLmp = cap ? cap.alert : (lmp > 0 && value + 0.0001 >= lmp);
                        const redTri = overLmp ? (cap ? cap.triangleHtml : '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="S PRC capped at LMP"></i>') : '';
                        // Brown triangle: Sprc Dil price capped at Std Prc (no LMP on PLS).
                        let capTris = '';
                        let capColor = '';
                        if (plsSpriceRule() === 'dil' && window.chClr && typeof chClr.capFlags === 'function') {
                            const rawDil = plsDilRawSprice(rowData);
                            if (rawDil > 0) {
                                const flags = chClr.capFlags({ raw: rawDil, shown: value, lmp: 0, std: plsStdPrice(rowData), sgroiAtLmp: null });
                                capTris = flags ? (flags.reviewTri + flags.stdTri) : '';
                                capColor = flags && flags.color ? flags.color : '';
                            }
                        }
                        const formatted = '$' + value.toFixed(2);
                        const priceHtml = overLmp
                            ? `<span style="color:#dc3545;font-weight:600;">${formatted}</span>`
                            : capColor
                            ? `<span style="color:${capColor};font-weight:600;">${formatted}</span>`
                            : (rowData.has_custom_sprice === false
                                ? `<span style="color: #0d6efd; font-weight: 500;">${formatted}</span>`
                                : formatted);
                        const blueTri = plsHasBlueTriangle(rowData)
                            ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                + value.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                            : '';
                        return `<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">${priceHtml}${redTri}${blueTri}${capTris}</span>`;
                    },
                    width: 92
                },
                {
                    title: "SGROI%",
                    field: "sroi",
                    hozAlign: "center",
                    visible: true,
                    headerTooltip: "Live from the S PRC cell: ((S PRC × PLS% − ship − LP) / LP) × 100.",
                    sorter: tabSortBlankLast(function(d) { return plsIsParentRow(d) ? null : plsSMetrics(d).sroi; }),
                    formatter: function(cell) {
                        return plsMetricSpan('SGROI', plsSMetrics(cell.getRow().getData()).sroi);
                    },
                    width: 60
                },
                {
                    title: "SGPFT%",
                    field: "sgpft",
                    hozAlign: "center",
                    visible: true,
                    headerTooltip: "Live from the S PRC cell: ((S PRC × PLS% − ship − LP) / S PRC) × 100.",
                    sorter: tabSortBlankLast(function(d) { return plsIsParentRow(d) ? null : plsSMetrics(d).sgpft; }),
                    formatter: function(cell) {
                        return plsMetricSpan('SGPFT', plsSMetrics(cell.getRow().getData()).sgpft);
                    },
                    width: 60
                },
                {
                    title: "P STS",
                    field: "pls_status",
                    hozAlign: "center",
                    headerSort: false,
                    tooltip: "PLS push status: ✓✓ pushed, ✗ failed, — not pushed",
                    formatter: function(cell) {
                        const st = cell.getValue();
                        if (st === 'pushed' || st === 'applied') {
                            return '<span style="color:#28a745;" title="PLS: price pushed"><i class="fa-solid fa-check-double"></i></span>';
                        }
                        if (st === 'error') {
                            return '<span style="color:#dc3545;" title="PLS: push failed"><i class="fa-solid fa-xmark"></i></span>';
                        }
                        if (st === 'processing') {
                            return '<span style="color:#ffc107;" title="PLS: processing..."><i class="fas fa-spinner fa-spin"></i></span>';
                        }
                        return '<span style="color:#adb5bd;" title="PLS: not pushed">—</span>';
                    },
                    width: 50
                },
                {
                    title: "Push",
                    field: "_push",
                    hozAlign: "center",
                    headerSort: false,
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sku = rowData.sku || '';
                        const sprice = plsVisibleSprice(rowData);
                        const spriceRaw = sprice > 0 ? sprice : '';
                        const plsStatus = rowData.pls_status || null;
                        
                        if (!sku || !sprice || sprice <= 0) {
                            return '<span style="color: #adb5bd;">N/A</span>';
                        }
                        
                        // Determine PLS button icon and color
                        let plsIcon = '<i class="fas fa-check"></i>';
                        let plsColor = '#28a745'; // Green
                        let plsTitle = 'Push to PLS';
                        
                        if (plsStatus === 'pushed' || plsStatus === 'applied') {
                            plsIcon = '<i class="fa-solid fa-check-double"></i>';
                            plsColor = '#28a745'; // Green when pushed
                            plsTitle = 'Price pushed to PLS';
                        } else if (plsStatus === 'error') {
                            plsIcon = '<i class="fa-solid fa-x"></i>';
                            plsColor = '#dc3545'; // Red
                            plsTitle = 'Error pushing to PLS';
                        } else if (plsStatus === 'processing') {
                            plsIcon = '<i class="fas fa-spinner fa-spin"></i>';
                            plsColor = '#ffc107'; // Yellow
                            plsTitle = 'Pushing to PLS...';
                        }
                        
                        return `<button type="button" class="btn btn-sm push-price-btn btn-circle" 
                                       data-sku="${sku}" 
                                       data-price="${spriceRaw}" 
                                       data-status="${plsStatus || ''}" 
                                       title="${plsTitle}" 
                                       style="border: none; background: none; color: ${plsColor}; padding: 0; cursor: pointer; font-size: 1.3em;">
                                    ${plsIcon}
                                </button>`;
                    },
                    cellClick: function(e, cell) {
                        // Handle button click
                        const $target = $(e.target);
                        
                        if ($target.hasClass('push-price-btn') || $target.closest('.push-price-btn').length) {
                            e.stopPropagation();
                            const $btn = $target.hasClass('push-price-btn') ? $target : $target.closest('.push-price-btn');
                            
                            // Read price from fresh row data
                            const rowData = cell.getRow().getData();
                            const sku = rowData.sku;
                            const price = plsVisibleSprice(rowData);
                            
                            if (!sku || !price || price <= 0 || isNaN(price)) {
                                showToast('Invalid SKU or price', 'error');
                                return;
                            }
                            
                            // Disable button and show loading state
                            $btn.prop('disabled', true);
                            $btn.html('<i class="fas fa-clock fa-spin" style="color: #ffc107;"></i>');
                            
                            // Update row status to processing
                            const row = cell.getRow();
                            const updatedData = row.getData();
                            updatedData.pls_status = 'processing';
                            row.update(updatedData);
                            
                            // Push to PLS
                            $.ajax({
                                url: '/push-pls-price',
                                method: 'POST',
                                timeout: 120000,
                                headers: {
                                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                                },
                                data: {
                                    sku: sku,
                                    price: price
                                },
                                success: function(response) {
                                    // Check for errors in response
                                    if (response.errors && response.errors.length > 0) {
                                        const errorMsg = response.errors[0].message || 'Unknown error';
                                        const row = cell.getRow();
                                        const rowData = row.getData();
                                        rowData.pls_status = 'error';
                                        row.update(rowData);
                                        
                                        $btn.prop('disabled', false);
                                        $btn.html('<i class="fas fa-times" style="color: #dc3545;"></i>');
                                        showToast(`PLS push failed: ${errorMsg}`, 'error');
                                        return;
                                    }
                                    
                                    // Success - update row data with pushed status
                                    const row = cell.getRow();
                                    const rowData = row.getData();
                                    const plsPush = response.pls_push || {};
                                    rowData.pls_status = (plsPush.ok) ? 'pushed' : 'error';
                                    row.update(rowData);
                                    
                                    $btn.prop('disabled', false);
                                    if (plsPush.ok) {
                                        $btn.html('<i class="fas fa-check-double" style="color: #28a745;"></i>');
                                        const msg = plsPush.message || 'Price pushed to PLS successfully';
                                        showToast(`${msg} for SKU: ${sku}`, 'success');
                                    } else {
                                        $btn.html('<i class="fas fa-times" style="color: #dc3545;"></i>');
                                        const msg = plsPush.message || 'PLS push failed';
                                        showToast(msg, 'error');
                                    }
                                    
                                    // Update summary
                                    updateSummary();
                                },
                                error: function(xhr) {
                                    const row = cell.getRow();
                                    const rowData = row.getData();
                                    rowData.pls_status = 'error';
                                    row.update(rowData);
                                    
                                    $btn.prop('disabled', false);
                                    $btn.html('<i class="fas fa-times" style="color: #dc3545;"></i>');
                                    
                                    const errorMsg = xhr.responseJSON?.message || xhr.responseJSON?.errors?.[0]?.message || 'Unknown error';
                                    showToast(`PLS push failed: ${errorMsg}`, 'error');
                                    
                                    // Update summary
                                    updateSummary();
                                }
                            });
                        }
                    },
                    width: 60
                },
            ]
        });

        // Copy SKU functionality
        $(document).on('click', '.copy-sku-btn', function(e) {
            e.stopPropagation();
            const sku = $(this).data('sku');
            navigator.clipboard.writeText(sku).then(function() {
                showToast(`SKU "${sku}" copied to clipboard`, 'success');
            }).catch(function() {
                showToast('Failed to copy SKU', 'error');
            });
        });

        function updateSummary() {
            if (!table) return;
            const allData = table.getData('all') || [];
            const data = table.getData('active') || [];
            let totalPlsL30 = 0;
            let totalWeightedPrice = 0;
            let weightedL30 = 0;
            let zeroSoldCount = 0;
            let moreSoldCount = 0;
            let totalSales = 0;
            let totalProfit = 0;
            let totalCogs = 0;

            data.forEach(row => {
                const inv = parseInt(row.inventory) || 0;
                const plsL30 = parseInt(row.pls_l30) || 0;
                const price = parseFloat(row.price) || 0;
                const lp = parseFloat(row.lp) || 0;
                const ship = parseFloat(row.ship) || 0;

                totalPlsL30 += plsL30;

                if (inv > 0) {
                    if (plsL30 === 0) zeroSoldCount++;
                    else moreSoldCount++;
                    if (price > 0 && plsL30 > 0) {
                        totalWeightedPrice += price * plsL30;
                        weightedL30 += plsL30;
                    }
                }

                if (plsL30 > 0 && price > 0) {
                    const sales = price * plsL30;
                    const profit = ((price * PLS_PERCENTAGE) - lp - ship) * plsL30;
                    const cogs = lp * plsL30;
                    totalSales += sales;
                    totalProfit += profit;
                    totalCogs += cogs;
                }
            });

            const avgPrice = weightedL30 > 0 ? totalWeightedPrice / weightedL30 : 0;
            const avgGpft = totalSales > 0 ? (totalProfit / totalSales) * 100 : 0;
            const avgGroi = totalCogs > 0 ? (totalProfit / totalCogs) * 100 : 0;

            $('#rows-count-badge').text('Rows: ' + data.length.toLocaleString());
            $('#zero-sold-count-badge').text('0 Sold: ' + zeroSoldCount.toLocaleString());
            $('#more-sold-count-badge').text('> 0 Sold: ' + moreSoldCount.toLocaleString());
            $('#total-sales-amt-badge').text('Sales: $' + Math.round(totalSales).toLocaleString());
            $('#qty-sold-badge').text('Qty: ' + totalPlsL30.toLocaleString());
            $('#avg-price-badge').text('Prc: $' + avgPrice.toFixed(2));
            $('#avg-gpft-badge').text('GPFT: ' + Math.round(avgGpft) + '%');
            $('#groi-percent-badge').text('GROI: ' + Math.round(avgGroi) + '%');
            if (window.PriceGtLmpBadge && table) {
                PriceGtLmpBadge.update('#pls-price-gt-lmp-badge', table.getData(), 'pls', 'price');
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.update('#pls-price-lt80-lmp-badge', table.getData(), 'pls', 'price');
                }
            }
            let blueTriangleCount = 0;
            allData.forEach(function(row) {
                if (plsHasBlueTriangle(row)) blueTriangleCount++;
            });
            $('#pls-blue-triangle-badge').html(
                '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
            );
            if (typeof syncPlsTriangleBadgeState === 'function') syncPlsTriangleBadgeState();
            plsKickBluePush(blueTriangleCount);

            fitSummaryBadges();
        
            if (window.AnalyticsDilBadge) {
                var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                    : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                    : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                    : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                AnalyticsDilBadge.paintFromRows(__dilRows);
            }
        }

        function fitSummaryBadges() {
            const row = document.querySelector('#summary-stats .ebay2-summary-badge-row');
            if (!row) return;
            const MAX_FS = 0.7;
            const MIN_FS = 0.4;
            let fs = MAX_FS;
            row.style.setProperty('--summary-badge-fs', fs + 'rem');
            let guard = 0;
            while (row.scrollWidth > row.clientWidth && fs > MIN_FS && guard < 40) {
                fs = Math.max(MIN_FS, fs - 0.02);
                row.style.setProperty('--summary-badge-fs', fs + 'rem');
                guard++;
            }
        }

        let _fitBadgesTimer = null;
        $(window).on('resize', function() {
            clearTimeout(_fitBadgesTimer);
            _fitBadgesTimer = setTimeout(fitSummaryBadges, 150);
        });

        table.on('dataLoaded', function (data) {
            // ParentExpand.expand() replaces the table data with a single parent's
            // children, which fires dataLoaded again. Without this guard allTableData would
            // be overwritten by that subset and later filters would run against only
            // those rows, leaving the table stuck on the expanded group.
            if (window.ParentExpand && ParentExpand.isExpanded()) return;
            allTableData = Array.isArray(data) ? data : [];
            if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
            // Same default as /amazon-tabulator-view: INV > 0 only (0-INV / dead SKUs hidden until INV is set to All).
            if (!window._plsDefaultFilterApplied && allTableData.length) {
                window._plsDefaultFilterApplied = true;
                setTimeout(applyFilters, 0);
            }
            setTimeout(updateSummary, 100);
        });
        table.on('dataFiltered', function () { setTimeout(updateSummary, 100); });
        table.on('renderComplete', function () { setTimeout(updateSummary, 100); });

        if (window.ParentExpand) {
            ParentExpand.configure({
                parentField: 'parent',
                skuField: 'sku',
                getTable: () => table,
                getDataset: () => allTableData,
                onAfterExpand: () => { if (typeof updateSummary === 'function') updateSummary(); },
                onCollapse: () => { if (typeof applyFilters === 'function') applyFilters(); },
            });
            ParentExpand.bind();
        }

        // Cell edited event for SPRICE
        table.on('cellEdited', function(cell) {
            const field = cell.getField();
            const row = cell.getRow();
            const data = row.getData();
            
            if (field === 'STANDARD_PRICE' || field === 'standard_price') {
                if (typeof applyChannelSpriceFromStdChange === 'function') {
                    applyChannelSpriceFromStdChange(row);
                }
                return;
            }
            if (field === 'sprice') {
                const sku = data.sku;
                const value = parseFloat(cell.getValue());
                
                if (!sku || !value || value <= 0) {
                    showToast('error', 'Invalid SPRICE value');
                    return;
                }
                
                // Save SPRICE to server
                $.ajax({
                    url: '/save-pls-sprice',
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    data: {
                        sku: sku,
                        sprice: value
                    },
                    success: function(response) {
                        showToast('success', 'SPRICE updated successfully');
                        // Update SGPFT% and SROI% from response
                        const updates = { 'sprice': response.data || value };
                        if (response.sgpft_percent !== undefined) {
                            updates['sgpft'] = response.sgpft_percent;
                        }
                        if (response.sroi_percent !== undefined) {
                            updates['sroi'] = response.sroi_percent;
                        }
                        if (response.has_custom_sprice !== undefined) {
                            updates['has_custom_sprice'] = response.has_custom_sprice;
                        }
                        row.update(updates);
                    },
                    error: function(xhr) {
                        showToast('error', 'Failed to update SPRICE');
                        console.error('SPRICE save error:', xhr);
                    }
                });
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

        // Badge click toggles (same pattern as /ebay-tabulator-view)
        $('#zero-sold-count-badge').on('click', function() {
            zeroSoldFilterActive = !zeroSoldFilterActive;
            moreSoldFilterActive = false;
            applyFilters();
        });

        $('#more-sold-count-badge').on('click', function() {
            moreSoldFilterActive = !moreSoldFilterActive;
            zeroSoldFilterActive = false;
            applyFilters();
        });

        // Columns box: shared with every Tabulator page (same box as /amazon-tabulator-view).
        // Saved per user on the shared /tabulator-column-visibility endpoint (channel pls_pricing).
        function plsClassifyColumn(field, title) {
            const s = (String(field || '') + ' ' + String(title || '')).toLowerCase();
            if (/disc/.test(s)) return 'discounts';
            if (/price|prc|sprice|sgpft|sgroi|sroi|gpft|groi|nroi|npft|roi|pft|profit|std|amz|amazon|promo|pef/.test(s)) return 'price';
            if (/image|sku|link|parent|inv|l30|l60|l7|dil|status|sts/.test(s)) return 'basic';
            return 'other';
        }
        const tcmConfig = {
            channel: 'pls_pricing',
            visibilityUrl: '/tabulator-column-visibility',
            orderUrl: '/tabulator-column-order',
            groups: [
                { key: 'basic', label: 'Basic' },
                { key: 'price', label: 'Price' },
                { key: 'discounts', label: 'Discounts' },
                { key: 'other', label: 'Other' }
            ],
            fallbackGroup: 'other',
            showAll: true
        };
        const tcmHooks = {
            classify: function (field, title) { return plsClassifyColumn(field, title); },
            skip: function (field, title, def) {
                return field === '_select' || field === '_parent_expand' || !(def && def.title);
            },
            afterVisibilityChange: function () {
                try { const sc = table.getColumn('_select'); if (sc) sc.show(); } catch (e) {}
            }
        };
        @include('partials.tabulator-column-manager')

        // Std Diff follows the row when Std Prc or the Price changes.
        table.on('rowUpdated', function(row) {
            try {
                const c = row.getCell('std_prc_diff');
                if (!c) return;
                const el = c.getElement();
                el.innerHTML = plsRenderStdPrcDiff(el, row.getData());
            } catch (e) { /* ignore */ }
        });
        window.table = table;
        table.on('tableBuilt', function () {
            Promise.resolve(applyColumnVisibilityFromServer()).finally(function () { buildColumnDropdown(); });
        });
        // Clearance SKUs show "C" in S PRC: repaint once the Inv days clearance list is loaded.
        function plsRepaintClearance() {
            try { table.getRows('active').forEach(function(r) { try { r.reformat(); } catch (e) { /* ignore */ } }); } catch (e) { /* ignore */ }
        }
        (function loadClearanceMarks(tries) {
            if (typeof window.chStdLoadClearance !== 'function') {
                if (tries < 40) setTimeout(function() { loadClearanceMarks(tries + 1); }, 250);
                return;
            }
            window.chStdLoadClearance().always(function() {
                plsRepaintClearance();
                setTimeout(plsRepaintClearance, 2500);
            });
        })(0);
        $(document).off('chStd:settled.plsClearance').on('chStd:settled.plsClearance', plsRepaintClearance);

        // Export CSV
        document.getElementById('export-btn').addEventListener('click', function () {
            const visibleCols = (window.tabDownloadColumns ? window.tabDownloadColumns(table) : table.getColumns().filter(c => c.isVisible()));
            // ^ every column of the page (shown or hidden), see js/tabulator-download-all-columns.js
            const headers = visibleCols.map(c => c.getDefinition().title || c.getField()).map(h => h.replace(/<[^>]*>/g, ''));
            const rows = table.getData('active').map(row =>
                visibleCols.map(col => {
                    let v = row[col.getField()];
                    if (v === null || v === undefined) return '';
                    if (typeof v === 'number') return parseFloat(v.toFixed(2));
                    if (typeof v === 'string' && (v.includes(',') || v.includes('"')))
                        return '"' + v.replace(/"/g, '""') + '"';
                    return v;
                })
            );
            const csv = [headers, ...rows].map(r => r.join(',')).join('\n');
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
            link.download = 'pls_pricing_' + new Date().toISOString().slice(0, 10) + '.csv';
            link.style.visibility = 'hidden';
            document.body.appendChild(link); link.click(); document.body.removeChild(link);
            showToast('Export downloaded!', 'success');
        });

        // ─── Price % (Decrease → Increase → Same Price → Amz Prc → Off) ───────
        let plsDecreaseModeActive = false;
        let plsIncreaseModeActive = false;
        let plsSamePriceModeActive = false;
        let plsAmzPriceModeActive = false;
        let targetSnroiModeActive = false;
        let targetSgroiModeActive = false;
        let plsSelectedSkus = new Set();
        window.AnalyticsPricePush?.useGrid(plsSelectedSkus, d => plsVisibleSprice(d));

        function roundToRetailPrice(price) {
            if (price < 20.99) return +price.toFixed(2);
            const roundedDollar = Math.ceil(price);
            return +(roundedDollar - 0.01).toFixed(2);
        }

        function roundToRetailPrice49(price) {
            if (price < 20.99) return +price.toFixed(2);
            const roundedDollar = Math.ceil(price);
            return +(roundedDollar - 0.51).toFixed(2);
        }

        function plsAnyPriceModeActive() {
            return plsDecreaseModeActive || plsIncreaseModeActive || plsSamePriceModeActive || plsAmzPriceModeActive || targetSnroiModeActive || targetSgroiModeActive;
        }

        function plsTargetModeActive() {
            return targetSnroiModeActive || targetSgroiModeActive;
        }

        function plsUpdateSelectedCount() {
            window.AnalyticsPricePush?.setSelection(plsSelectedSkus);
            const count = plsSelectedSkus.size;
            $('#pls-selected-skus-count').text(`${count} SKU${count !== 1 ? 's' : ''} selected`);
            $('#pls-discount-input-container').toggle(count > 0 || plsAnyPriceModeActive());
            $('#pls-clear-sprice-btn').toggle(count > 0);
        }

        function plsUpdateSelectAllCheckbox() {
            if (!table) return;
            const activeData = table.getData('active').filter(r => !r.parent || !String(r.parent).toUpperCase().startsWith('PARENT'));
            if (!activeData.length) { $('#pls-select-all-checkbox').prop('checked', false); return; }
            const allSelected = activeData.every(r => r.sku && plsSelectedSkus.has(r.sku));
            $('#pls-select-all-checkbox').prop('checked', allSelected);
        }

        function syncPlsDiscountBarForMode() {
            const amz = plsAmzPriceModeActive;
            $('#pls-discount-controls').toggleClass('d-none', amz);
            $('#pls-amz-mode-hint').toggleClass('d-none', !amz);
            $('#pls-apply-discount-btn').text(amz ? 'Apply Amz Prc' : 'Apply');

            const $input = $('#pls-discount-input');
            const $label = $('#pls-discount-label');
            if (plsTargetModeActive()) {
                $('#pls-discount-type-select').addClass('d-none');
                $label.text(targetSnroiModeActive ? 'Target SNROI (%):' : 'Target SGROI (%):');
                $input.attr('placeholder', 'e.g. 25 (can be negative)').removeAttr('min').removeAttr('max').css('width', '170px');
            } else {
                $('#pls-discount-type-select').removeClass('d-none');
                $label.text('Value:');
                $input.css('width', '100px');
                if ($('#pls-discount-type-select').val() === 'percentage') {
                    $input.attr('placeholder', 'Enter %').attr('max', '100');
                } else {
                    $input.attr('placeholder', 'Enter value ($)').removeAttr('max');
                }
            }
        }

        function syncPlsPriceModeUi() {
            if (!table || !table.getColumn) return;
            const $btn = $('#pls-price-mode-btn');
            const selectColumn = table.getColumn('_select');
            $btn.removeClass('btn-primary btn-secondary btn-danger btn-success btn-info btn-outline-primary btn-outline-secondary btn-outline-danger btn-outline-success btn-warning');

            if (plsDecreaseModeActive) {
                $btn.addClass('btn-warning')
                    .html('<i class="fas fa-minus-circle"></i> Decrease')
                    .attr('title', 'Prc Mode: Decrease');
                if (selectColumn) selectColumn.show();
                syncPlsDiscountBarForMode();
                plsUpdateSelectedCount();
                return;
            }
            if (plsIncreaseModeActive) {
                $btn.addClass('btn-success')
                    .html('<i class="fas fa-plus-circle"></i> Increase')
                    .attr('title', 'Prc Mode: Increase');
                if (selectColumn) selectColumn.show();
                syncPlsDiscountBarForMode();
                plsUpdateSelectedCount();
                return;
            }
            if (plsSamePriceModeActive) {
                $btn.addClass('btn-info')
                    .html('<i class="fas fa-equals"></i> Same Price')
                    .attr('title', 'Prc Mode: Same Price');
                if (selectColumn) selectColumn.show();
                syncPlsDiscountBarForMode();
                plsUpdateSelectedCount();
                return;
            }
            if (targetSnroiModeActive || targetSgroiModeActive) {
                $btn.addClass('btn-info')
                    .html('<i class="fas fa-bullseye"></i> ' + (targetSnroiModeActive ? 'Target SNROI%' : 'Target SGROI%'))
                    .attr('title', 'Prc Mode: ' + (targetSnroiModeActive ? 'Target SNROI%' : 'Target SGROI%'));
                if (selectColumn) selectColumn.show();
                syncPlsDiscountBarForMode();
                plsUpdateSelectedCount();
                return;
            }
            if (plsAmzPriceModeActive) {
                $btn.addClass('btn-warning')
                    .html('<i class="fab fa-amazon"></i> Amz Prc')
                    .attr('title', 'Amz Prc ON — select SKUs, then Apply to set SPRICE = Amz price');
                if (selectColumn) selectColumn.show();
                syncPlsDiscountBarForMode();
                plsUpdateSelectedCount();
                return;
            }
            // All modes off
            $btn.addClass('btn-primary')
                .html('<i class="fas fa-percent"></i>')
                .attr('title', 'Prc Mode');
            if (selectColumn) selectColumn.hide();
            plsSelectedSkus.clear();
            $('.pls-sku-select-checkbox').prop('checked', false);
            $('#pls-select-all-checkbox').prop('checked', false);
            $('#pls-discount-input-container').hide();
            syncPlsDiscountBarForMode();
            plsUpdateSelectedCount();
        }

        // Prc Mode dropdown (Decrease / Increase / Same Price / Amz Prc / Target SNROI% / Target SGROI% / Cancel)
        $(document).on('click', '#pls-price-pct-dropdown a[data-mode]', function(e) {
            e.preventDefault();
            const mode = $(this).data('mode');
            plsDecreaseModeActive = (mode === 'decrease');
            plsIncreaseModeActive = (mode === 'increase');
            plsSamePriceModeActive = (mode === 'same');
            plsAmzPriceModeActive = (mode === 'amz');
            targetSnroiModeActive = (mode === 'target_snroi');
            targetSgroiModeActive = (mode === 'target_sgroi');
            $('#pls-discount-input').val('');
            syncPlsPriceModeUi();
        });

        // Discount type dropdown change
        $('#pls-discount-type-select').on('change', function() {
            if (plsTargetModeActive()) return;
            const type = $(this).val();
            const $input = $('#pls-discount-input');
            if (type === 'percentage') {
                $input.attr('placeholder', 'Enter %').attr('max', '100');
            } else {
                $input.attr('placeholder', 'Enter value ($)').removeAttr('max');
            }
        });

        // Select-all checkbox
        $(document).on('change', '#pls-select-all-checkbox', function() {
            const isChecked = $(this).prop('checked');
            const activeData = table ? table.getData('active') : [];
            activeData.forEach(function(row) {
                if (row.parent && String(row.parent).toUpperCase().startsWith('PARENT')) return;
                if (row.sku) {
                    if (isChecked) plsSelectedSkus.add(row.sku);
                    else plsSelectedSkus.delete(row.sku);
                }
            });
            $('.pls-sku-select-checkbox').each(function() {
                const sku = $(this).data('sku');
                $(this).prop('checked', plsSelectedSkus.has(sku));
            });
            plsUpdateSelectedCount();
        });

        // Individual checkbox
        $(document).on('change', '.pls-sku-select-checkbox', function() {
            const sku = $(this).data('sku');
            if ($(this).prop('checked')) plsSelectedSkus.add(sku);
            else plsSelectedSkus.delete(sku);
            plsUpdateSelectedCount();
            plsUpdateSelectAllCheckbox();
        });

        // saveSpriceWithRetry for PLS
        function plsSaveSpriceWithRetry(sku, sprice, row, retryCount = 0, skipClear) {
            if (row && Number(sprice) > 0 && typeof chPromoFinalSpriceToSave === 'function') {
                sprice = chPromoFinalSpriceToSave(row.getData(), sprice);
            }
            if (!skipClear && retryCount === 0 && Number(sprice) > 0) {
                if (typeof chPromoWipeSpriceRow === 'function') chPromoWipeSpriceRow(row);
                else if (row) row.update({ sprice: 0, sgpft: 0, sroi: 0, has_custom_sprice: false });
                return new Promise(function(resolve, reject) {
                    $.ajax({
                        url: '/save-pls-sprice',
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                        data: { sku: sku, sprice: 0 }
                    }).always(function() {
                        plsSaveSpriceWithRetry(sku, sprice, row, 0, true).then(resolve).catch(reject);
                    });
                });
            }
            return new Promise(function(resolve, reject) {
                if (row) row.update({ sprice: sprice });

                $.ajax({
                    url: '/save-pls-sprice',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: { sku: sku, sprice: sprice },
                    success: function(response) {
                        // Re-find row in case table redrew
                        let targetRow = row;
                        if (table && table.getRows) {
                            table.getRows().forEach(function(r) {
                                if (r.getData().sku === sku) targetRow = r;
                            });
                        }
                        if (targetRow) {
                            targetRow.update({
                                sprice: parseFloat(sprice),
                                sgpft: response.sgpft_percent != null ? response.sgpft_percent : 0,
                                sroi:  response.sroi_percent  != null ? response.sroi_percent  : 0,
                                has_custom_sprice: true
                            });
                            targetRow.reformat();
                        }
                        resolve(response);
                    },
                    error: function(xhr) {
                        if (retryCount < 1) {
                            setTimeout(function() {
                                plsSaveSpriceWithRetry(sku, sprice, row, retryCount + 1, true).then(resolve).catch(reject);
                            }, 2000);
                        } else {
                            reject({ error: true, xhr: xhr });
                        }
                    }
                });
            });
        }

        // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only (/save-pls-sprice), never the push.
        const chRuleAdapter = {
            table: () => table,
            sku: d => d && d.sku,
            isParent: d => plsIsParentRow(d),
            inv: d => plsInv(d),
            // same base the page's own Prc Mode Decrease / Increase Apply takes the % off (Price column)
            price: d => parseFloat(d && d.price) || 0,
            // DIL column = OV L30 / INV
            l30: d => parseFloat(d && d.l30) || 0,
            // no CVR and no CVR trend on this page (the PPLS L30 arrow is a sales pace, not a CVR trend)
            npft: d => parseFloat(d && d.npft_pct != null ? d.npft_pct : (d && d.gpft_pct)) || 0,
            nroi: d => parseFloat(d && d.nroi_pct != null ? d.nroi_pct : (d && d.roi_pct)) || 0,
            // sold L30 = PLS L30 (same number the 0 Sold / > 0 Sold badges use)
            sold: d => parseInt(d && d.pls_l30, 10) || 0,
            save: (sku, price, row) => plsSaveSpriceWithRetry(sku, price, row),
            applySaved: (row, sku, price, response) => {
                const saved = (response && parseFloat(response.data) > 0) ? parseFloat(response.data) : parseFloat(price);
                row.update({
                    sprice: saved,
                    sgpft: response && response.sgpft_percent != null ? response.sgpft_percent : 0,
                    sroi: response && response.sroi_percent != null ? response.sroi_percent : 0,
                    has_custom_sprice: true
                });
                try { row.reformat(); } catch (e) { /* ignore */ }
            },
            // page showToast(message, type): types success | error | info
            toast: (type, message) => showToast(message, type === 'warning' ? 'info' : type)
        };
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'pls', 'amzRuleMode' => 'dec'])
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'pls', 'amzRuleMode' => 'inc'])

        // Target SNROI% / SGROI%: S = (LP*(1+T/100) + ship) / PLS_PERCENTAGE (PLS has no ads, SNROI = SGROI).
        // Exact price (2 decimals, no .99 retail rounding), saved through plsSaveSpriceWithRetry.
        function plsApplyTargetPrice(target) {
            if (!isFinite(target)) {
                showToast('Please enter a valid number for the target %', 'error');
                return;
            }
            const label = targetSnroiModeActive ? 'SNROI%' : 'SGROI%';
            const allData = table.getData('all');
            let updatedCount = 0, errorCount = 0, skippedCount = 0;
            const jobs = [];

            allData.forEach(function(row) {
                if (row.parent && String(row.parent).toUpperCase().startsWith('PARENT')) return;
                const sku = row.sku;
                if (!sku || !plsSelectedSkus.has(sku)) return;

                const lp = parseFloat(row.lp) || 0;
                const ship = parseFloat(row.ship) || 0;
                const margin = PLS_PERCENTAGE;
                if (!(lp > 0) || !(margin > 0)) { skippedCount++; return; }
                const newPrice = (lp * (1 + target / 100) + ship) / margin;
                if (!isFinite(newPrice) || newPrice <= 0) { skippedCount++; return; }
                jobs.push({ sku: sku, price: parseFloat(newPrice.toFixed(2)), originalSprice: parseFloat(row.sprice) || 0 });
            });

            if (jobs.length === 0) {
                showToast(skippedCount > 0 ? `No SKUs updated (${skippedCount} skipped: LP <= 0 or invalid price)` : 'No SKUs to update', 'error');
                return;
            }

            const finish = function() {
                if (updatedCount + errorCount !== jobs.length) return;
                let msg = `Target ${label} ${target}% applied to ${updatedCount} SKU(s)`;
                if (skippedCount > 0) msg += `, ${skippedCount} skipped`;
                if (errorCount > 0) msg += `, ${errorCount} failed`;
                showToast(msg, errorCount > 0 ? 'error' : 'success');
            };

            jobs.forEach(function(job) {
                const tableRow = table.getRows().find(function(r) { return r.getData().sku === job.sku; });
                if (tableRow) tableRow.update({ sprice: job.price });
                plsSaveSpriceWithRetry(job.sku, job.price, tableRow)
                    .then(function() { updatedCount++; finish(); })
                    .catch(function() {
                        errorCount++;
                        if (tableRow) tableRow.update({ sprice: job.originalSprice });
                        finish();
                    });
            });
        }

        // Apply discount/increase/same-price/Amazon price to selected SKUs
        function plsApplyDiscount() {
            if (!plsAnyPriceModeActive()) {
                showToast('Turn on Prc Mode (Decrease, Increase, Same Price, Amz Prc, Target SNROI% or Target SGROI%)', 'error');
                return;
            }
            if (plsAmzPriceModeActive) {
                plsApplySuggestAmazonPrice();
                return;
            }
            if (plsSelectedSkus.size === 0) {
                showToast('Please select at least one SKU', 'error');
                return;
            }

            const rawInput   = $('#pls-discount-input').val();
            const inputValue = parseFloat(String(rawInput || '').replace(',', '.'));
            const discountType = $('#pls-discount-type-select').val();

            if (plsTargetModeActive()) {
                plsApplyTargetPrice(inputValue);
                return;
            }

            if (!plsSamePriceModeActive) {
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
            let updatedCount = 0, errorCount = 0;
            const totalSkus = plsSelectedSkus.size;
            const appliedAsSamePrice = plsSamePriceModeActive;

            allData.forEach(function(row) {
                if (row.parent && String(row.parent).toUpperCase().startsWith('PARENT')) return;
                const sku = row.sku;
                if (!plsSelectedSkus.has(sku)) return;

                const originalPrice = parseFloat(row.price) || 0;
                if (originalPrice <= 0) return;

                let newPriceNum;
                if (plsSamePriceModeActive) {
                    let newSPrice = roundToRetailPrice(originalPrice);
                    if (newSPrice.toFixed(2) === originalPrice.toFixed(2)) {
                        newSPrice = roundToRetailPrice49(newSPrice);
                    }
                    newPriceNum = parseFloat(newSPrice.toFixed(2));
                } else {
                    let newSPrice;
                    if (discountType === 'percentage') {
                        const decimal = inputValue / 100;
                        newSPrice = plsIncreaseModeActive
                            ? originalPrice * (1 + decimal)
                            : originalPrice * (1 - decimal);
                    } else {
                        newSPrice = plsIncreaseModeActive
                            ? originalPrice + inputValue
                            : Math.max(0.01, originalPrice - inputValue);
                    }
                    newSPrice = Math.max(0.01, newSPrice);
                    newSPrice = roundToRetailPrice(newSPrice);
                    if (newSPrice.toFixed(2) === originalPrice.toFixed(2)) {
                        newSPrice = roundToRetailPrice49(newSPrice);
                    }
                    newPriceNum = parseFloat(newSPrice.toFixed(2));
                }

                const originalSprice = parseFloat(row.sprice) || 0;
                const tableRow = table.getRows().find(function(r) { return r.getData().sku === sku; });

                if (tableRow) tableRow.update({ sprice: newPriceNum });

                plsSaveSpriceWithRetry(sku, newPriceNum, tableRow)
                    .then(function() {
                        updatedCount++;
                        if (updatedCount + errorCount === totalSkus) {
                            showToast(
                                appliedAsSamePrice
                                    ? `SPRICE set to price for ${updatedCount} SKU(s)`
                                    : `Applied to ${updatedCount} SKU(s)`,
                                'success'
                            );
                        }
                    })
                    .catch(function() {
                        errorCount++;
                        if (tableRow) tableRow.update({ sprice: originalSprice });
                        if (updatedCount + errorCount === totalSkus) {
                            showToast(`Applied to ${updatedCount} SKU(s), ${errorCount} failed`, 'error');
                        }
                    });
            });
        }

        $('#pls-apply-discount-btn').on('click', function() { plsApplyDiscount(); });
        $('#pls-discount-input').on('keypress', function(e) {
            if (e.which === 13) plsApplyDiscount();
        });

        // Clear SPRICE for selected SKUs. The cell reads SPRICE first (then sprice), so both must go to 0
        // and the row must reformat now — a reload used to be the only way the blank showed.
        function plsBlankSpricePatch() {
            return {
                sprice: 0,
                SPRICE: 0,
                SPRICE_SERVER: 0,
                sgpft: 0,
                sroi: 0,
                SGPFT: 0,
                SROI: 0,
                SGROI: 0,
                has_custom_sprice: false
            };
        }
        function plsClearSpriceForSelected() {
            if (plsSelectedSkus.size === 0) {
                showToast('Please select SKUs first', 'error');
                return;
            }
            if (!confirm(`Clear SPRICE for ${plsSelectedSkus.size} selected SKU(s)?`)) return;

            const blank = plsBlankSpricePatch();
            const rowsBySku = {};
            (table.getRows('all') || []).forEach(function(row) {
                const sku = row.getData() && row.getData().sku;
                if (sku) rowsBySku[String(sku)] = row;
            });

            const updates = [];
            plsSelectedSkus.forEach(function(sku) {
                const key = String(sku);
                const tableRow = rowsBySku[key];
                const rowData = tableRow
                    ? tableRow.getData()
                    : (allTableData || []).find(function(r) { return r && String(r.sku) === key; });
                if (!rowData) return;
                if (rowData.parent && String(rowData.parent).toUpperCase().startsWith('PARENT')) return;

                if (tableRow && typeof chPromoWipeSpriceRow === 'function') {
                    chPromoWipeSpriceRow(tableRow);
                    tableRow.update({ SPRICE_SERVER: 0 });
                } else if (tableRow) {
                    tableRow.update(blank);
                    try { tableRow.reformat(); } catch (e) { /* ignore */ }
                }
                (allTableData || []).forEach(function(r) {
                    if (r && String(r.sku) === key) Object.assign(r, blank);
                });
                updates.push({ sku: sku });
            });

            if (typeof updateSummary === 'function') updateSummary();

            if (updates.length === 0) {
                showToast('No SPRICE values to clear', 'error');
                return;
            }

            $.ajax({
                url: '/pls-clear-sprice',
                method: 'POST',
                contentType: 'application/json',
                dataType: 'json',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    'Accept': 'application/json'
                },
                data: JSON.stringify({ updates: updates }),
                success: function(response) {
                    showToast(response.message || `SPRICE cleared for ${updates.length} SKU(s)`, 'success');
                },
                error: function(xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Failed to clear SPRICE';
                    showToast(msg, 'error');
                }
            });
        }

        $('#pls-clear-sprice-selected-btn').on('click', function() { plsClearSpriceForSelected(); });
        $('#pls-clear-sprice-btn').on('click', function() { plsClearSpriceForSelected(); });

        // Suggest Amazon Price - copy Amazon price into SPRICE for selected SKUs (like Macy's)
        function plsApplySuggestAmazonPrice() {
            if (plsSelectedSkus.size === 0) {
                showToast('Please select at least one SKU', 'error');
                return;
            }

            const allData = table.getData('all');
            const eligibleRows = allData.filter(function(row) {
                if (row.parent && String(row.parent).toUpperCase().startsWith('PARENT')) return false;
                if (!plsSelectedSkus.has(row.sku)) return false;
                return (parseFloat(row.amazon_price) || 0) > 0;
            });

            const totalSkus = eligibleRows.length;
            const noAmazonPriceCount = plsSelectedSkus.size - totalSkus;

            if (totalSkus === 0) {
                showToast('No selected SKUs have an Amz price', 'error');
                return;
            }

            // Apply optimistically and recalc SGPFT% / SROI% locally (server is source of truth on save)
            let updatedCount = 0;
            eligibleRows.forEach(function(row) {
                const sku = row.sku;
                const newPriceNum = parseFloat((parseFloat(row.amazon_price) || 0).toFixed(2));
                const lp = parseFloat(row.lp) || 0;
                const ship = parseFloat(row.ship) || 0;
                const sgpft = newPriceNum > 0 ? Math.round(((newPriceNum * PLS_PERCENTAGE - lp - ship) / newPriceNum) * 100 * 100) / 100 : 0;
                const sroi = lp > 0 ? Math.round(((newPriceNum * PLS_PERCENTAGE - lp - ship) / lp) * 100 * 100) / 100 : 0;

                const tableRow = table.getRows().find(function(r) { return r.getData().sku === sku; });
                if (tableRow) {
                    tableRow.update({ sprice: newPriceNum, sgpft: sgpft, sroi: sroi, has_custom_sprice: true });
                    tableRow.reformat();
                }

                // Persist in background; failures are logged, not shown as a danger toast
                plsSaveSpriceWithRetry(sku, newPriceNum, tableRow).catch(function(err) {
                    console.error('Failed to save SPRICE for', sku, err);
                });

                updatedCount++;
            });

            let message = `SPRICE set to Amz price for ${updatedCount} SKU(s)`;
            if (noAmazonPriceCount > 0) {
                message += ` (${noAmazonPriceCount} had no Amz price)`;
            }
            showToast(message, updatedCount > 0 ? 'success' : 'info');
        }

    });
</script>
@endsection
