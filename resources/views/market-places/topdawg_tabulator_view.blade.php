@extends('layouts.vertical', ['title' => 'TopDawg - Analytics', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter { display: none !important; }
        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl; text-orientation: mixed; white-space: nowrap;
            transform: rotate(180deg); height: 80px; display: flex; align-items: center;
            justify-content: center; font-size: 11px; font-weight: 600;
        }
        .tabulator .tabulator-header .tabulator-col { height: 80px !important; }
        #summary-stats .badge.active-filter {
            box-shadow: 0 0 0 3px rgba(255,255,255,.85), 0 0 0 5px currentColor;
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'topdawg'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'topdawg'])
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'TopDawg - Analytics',
        'sub_title' => '',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-1">
                {{-- Summary badges — each badge gets flex:1 + text-align:center so the
                     row of badges spans the FULL width of the card from left → right,
                     each one occupying an equal slice. flex-nowrap keeps it as a
                     single visual band. Padding kept tight (p-1 / py-1 px-2) so the
                     strip doesn't dominate the screen. --}}
                <div id="summary-stats" class="p-1 bg-light rounded">
                    <div class="d-flex flex-nowrap gap-1 w-100" style="overflow-x:auto;">
                        {{-- Badges are intentionally ~1.5× the default `.badge` height:
                             custom padding (8px vert / 10px horiz) + font-size 14px
                             gives a visible, easy-to-read pill while still keeping
                             everything on a single horizontal strip. The flex:1 1 0
                             rule still distributes them equally across the row. --}}
                        {{-- Rows — count of SKUs visible after all current filters
                             apply. Matches the row count rendered in the table /
                             feeding every other summary badge. PARENT rows are
                             excluded (same shape as everything else here). --}}
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales & Profit">
                                <span class="badge text-center" id="total-sales-badge"
                                      style="background:#198754;color:#fff;font-weight:bold;flex:1 1 0;min-width:90px;font-size:14px;padding:8px 10px;"
                                      title="Exact Total Revenue from /topdawg/sales-dashboard (Σ amount on all topdawg_order_metrics rows)">Sales: ${{ number_format($topdawgSalesDashboardRevenue ?? 0, 2, '.', ',') }}</span>
                                <span class="badge bg-success text-center" id="total-td-l30-badge" style="color:#000;font-weight:bold;flex:1 1 0;min-width:90px;font-size:14px;padding:8px 10px;" title="Sum of TD L30 qty from topdawg_order_metrics (L30) on filtered rows">TD L30: 0</span>
                                {{-- GPFT / GROI pinned to /topdawg/sales-dashboard. --}}
                                <span class="badge text-center" id="gpft-pct-badge"
                                      style="background:#6f42c1;color:#fff;font-weight:bold;flex:1 1 0;min-width:90px;font-size:14px;padding:8px 10px;"
                                      title="Exact GPFT from /topdawg/sales-dashboard: rounded PFT ÷ rounded Amount. PFT = (Amount × margin) − COGS − COGS Ship.">GPFT: {{ (int) round((float) ($topdawgSalesDashboardGpft ?? 0)) }}%</span>
                                <span class="badge text-center" id="groi-pct-badge"
                                      style="background:#0d6efd;color:#fff;font-weight:bold;flex:1 1 0;min-width:90px;font-size:14px;padding:8px 10px;"
                                      title="Exact GROI from /topdawg/sales-dashboard: rounded PFT ÷ rounded COGS. COGS = LP × Qty.">GROI: {{ (int) round((float) ($topdawgSalesDashboardRoi ?? 0)) }}%</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing & Sold">
                                <span class="badge text-center" id="total-rows-badge"
                                      style="background:#343a40;color:#fff;font-weight:bold;flex:1 1 0;min-width:90px;font-size:14px;padding:8px 10px;"
                                      title="Number of SKU rows currently passing the filters">Rows: 0</span>
                                <span class="badge bg-danger text-center" id="zero-sold-badge" style="color:#fff;font-weight:bold;cursor:pointer;flex:1 1 0;min-width:90px;font-size:14px;padding:8px 10px;" title="SKUs with TD L30 = 0">0 Sold: 0</span>
                                <span class="badge text-center" id="more-sold-badge" style="background:#28a745;color:#fff;font-weight:bold;cursor:pointer;flex:1 1 0;min-width:90px;font-size:14px;padding:8px 10px;" title="SKUs with TD L30 &gt; 0">&gt; 0 Sold: 0</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'topdawg'])
                            </x-analytics-card>
                            <x-analytics-card title="Price & LMP Alerts">
                                <span class="badge bg-danger text-center" id="missing-badge" style="color:#fff;font-weight:bold;cursor:pointer;flex:1 1 0;min-width:90px;font-size:14px;padding:8px 10px;" title="REQ + INV&gt;0 + TD Price=0">Missing L: 0</span>
                                <span class="badge text-center" id="topdawg-blue-triangle-badge"
                                    style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;flex:1 1 0;min-width:90px;font-size:14px;padding:8px 10px;"
                                    title="Blue triangle: S PRC ≠ Price and not yet submitted at this S PRC. Click to show only those rows. Already-pushed SKUs stay yellow until TopDawg approves the review (1–24h).">
                                    <i class="fas fa-exclamation-triangle"></i> 0</span>
                                @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'topdawg-price-gt-lmp-badge', 'pglChannelKey' => 'topdawg', 'pglPriceField' => 'TD Price'])
                                @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'topdawg-price-lt80-lmp-badge', 'pltChannelKey' => 'topdawg', 'pltPriceField' => 'TD Price'])
                                <x-analytics-push-price />
                            </x-analytics-card>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body p-0">
                <!-- Pricing-mode input bar (shown when a mode is active + SKUs selected) -->
                <div id="discount-input-container" class="p-2 bg-light border-bottom" style="display:none;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span id="selected-skus-count" class="fw-bold"></span>
                        <span id="discount-input-label" class="text-muted small d-none">Same Price ($):</span>
                        <span id="discount-type-select-wrap">
                            <select id="discount-type-select" class="form-select form-select-sm" style="width:120px;">
                                <option value="percentage">Percentage</option>
                                <option value="value">Value ($)</option>
                            </select>
                        </span>
                        <input type="number" id="discount-percentage-input" class="form-control form-control-sm"
                            placeholder="Enter %" step="0.01" style="width:140px;">
                        <button id="apply-discount-btn" class="btn btn-primary btn-sm">Apply</button>
                        <button id="clear-sprice-selected-btn" class="btn btn-danger btn-sm">
                            <i class="fas fa-eraser"></i> Clear SPRICE
                        </button>
                    </div>
                </div>
                <div id="topdawg-table-wrapper" style="height:calc(100vh - 240px);display:flex;flex-direction:column;">
                    {{-- Filter / action row — lives ABOVE the search row.
                         flex-wrap keeps everything on one line on wide screens
                         and falls back to wrapping (no horizontal scrollbar)
                         on narrower viewports. Tight px-2 py-1 + gap-1 keeps
                         the strip vertically compact. --}}
                    <div class="px-2 py-1 bg-light border-bottom d-flex flex-wrap gap-1 align-items-center">
                        <select id="inventory-filter" class="form-select form-select-sm" style="width:90px;">
                            <option value="all">ALL</option>
                            <option value="zero">0 Inv</option>
                            <option value="more" selected>&gt; 0</option>
                        </select>
                        <select id="nrl-filter" class="form-select form-select-sm" style="width:100px;">
                            <option value="all">All Status</option>
                            <option value="REQ" selected>REQ Only</option>
                            <option value="NR">NR Only</option>
                        </select>
                        <select id="gpft-filter" class="form-select form-select-sm" style="width:95px;">
                            <option value="all">GPFT%</option>
                            <option value="negative">Negative</option>
                            <option value="0-10">0-10%</option>
                            <option value="10-20">10-20%</option>
                            <option value="20-30">20-30%</option>
                            <option value="30plus">30%+</option>
                        </select>
                        {{-- GROI / ROI% bracket filter — backed by the per-row `ROI%` field
                             (((TD Price × {{ $topdawgPercentage }}% − LP) / LP) × 100 — no ship).
                             Brackets match the column's existing color thresholds
                             (red < 40, yellow 40–75, green 75–125, pink ≥ 125) so the
                             dropdown options stay visually consistent with the cell colors. --}}
                        <select id="groi-filter" class="form-select form-select-sm" style="width:90px;"
                                title="Filter by per-row GROI% (matches GROI badge bracketing)">
                            <option value="all">GROI%</option>
                            <option value="lt40">&lt; 40%</option>
                            <option value="40-75">40–75%</option>
                            <option value="75-125">75–125%</option>
                            <option value="125plus">125%+</option>
                        </select>
                        <select id="l30-trend-filter" class="form-select form-select-sm" style="width:100px;"
                            title="TD L30 arrow: Up = TD L30 &gt; TD L60 Sold, Down = TD L30 &lt; TD L60 Sold, Equal = same">
                            <option value="all" selected>TD L30 &#8593;&#8595;</option>
                            <option value="up">&#8593; Up</option>
                            <option value="down">&#8595; Down</option>
                            <option value="equal">&ndash; Equal</option>
                        </select>
                        <select id="pl30-trend-filter" class="form-select form-select-sm" style="width:100px;"
                            title="PTD L30 arrow: Up = PTD L30 &gt; TD L30, Down = PTD L30 &lt; TD L30, Equal = same">
                            <option value="all" selected>PTD L30 &#8593;&#8595;</option>
                            <option value="up">&#8593; Up</option>
                            <option value="down">&#8595; Down</option>
                            <option value="equal">&ndash; Equal</option>
                        </select>
                        {{-- NROI% / NPFT% band filters (TopDawg has no Ads% — NROI% = GROI%, NPFT% = GPFT%). --}}
                        <select id="nroi-filter" class="form-select form-select-sm" style="width:90px;"
                                title="NROI% — same bands as the NROI% colours">
                            <option value="all">NROI%</option>
                            <option value="lt-40">&lt; 40%</option>
                            <option value="40-70">40–70%</option>
                            <option value="70-125">70–125%</option>
                            <option value="gte-125">≥ 125%</option>
                        </select>
                        <select id="npft-filter" class="form-select form-select-sm" style="width:90px;"
                                title="NPFT% — same bands as the NPFT% colours">
                            <option value="all">NPFT%</option>
                            <option value="lte-10">≤ 10%</option>
                            <option value="10-20">10–20%</option>
                            <option value="20-33">20–33%</option>
                            <option value="gte-33">≥ 33%</option>
                        </select>
                        {{-- DIL% bracket filter — backed by the per-row `Dil` field
                             ((L30 ÷ INV) × 100, controller-computed at fetch time).
                             Buckets were 4 (red / yellow / green / pink) but the
                             yellow band (16.7–25%) was merged into red, so the
                             filter — and the cell color formatter below — now use
                             three buckets: red < 25, green 25–50, pink ≥ 50. --}}
                        <select id="dil-filter" class="form-select form-select-sm" style="width:95px;"
                                title="Filter by per-row DIL% (matches Dil column color buckets)">
                            <option value="all">All DIL%</option>
                            <option value="red">Red (&lt;25%)</option>
                            <option value="green">Green (25–50%)</option>
                            <option value="pink">Pink (50%+)</option>
                        </select>
                        {{-- Sold dropdown (mirrors Amazon tabulator + every other /pricing page).
                             Backed by `TD L30`:
                               all  → no filter
                               sold → TD L30 > 0
                               zero → TD L30 = 0
                             Single source of truth — the #zero-sold-badge / #more-sold-badge clicks
                             and the ?badge=zero_sold|more_sold URL deep-link all write into this
                             dropdown so badges + dropdown + URL stay in sync. --}}
                        <select id="sold-filter" class="form-select form-select-sm" style="width:90px;"
                                title="Filter by TD L30 sold quantity">
                            <option value="all">Sold</option>
                            <option value="sold">Sold &gt; 0</option>
                            <option value="zero">0 Sold</option>
                        </select>
                        {{-- Column-visibility controls — same UX as /purchasing-power-pricing.
                             • Dropdown shows a checkbox per data column; toggling persists
                               immediately to /topdawg-pricing-column-visibility (server-side
                               cache, keyed per user, 1-year TTL).
                             • "Show All" resets every column to visible and saves. --}}
                        <div class="dropdown d-inline-block">
                            <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                                id="columnVisibilityDropdown" data-bs-toggle="dropdown" aria-expanded="false"
                                title="Show / hide columns (saved per user)">
                                <i class="fa fa-eye"></i>
                            </button>
                            <ul class="dropdown-menu" id="column-dropdown-menu"
                                style="max-height: 400px; overflow-y: auto;"></ul>
                        </div>
                        <button id="show-all-columns-btn" class="btn btn-sm btn-outline-secondary"
                                title="Show all columns" aria-label="Show all columns">
                            <i class="fa fa-eye"></i>
                        </button>
                        <button id="export-btn" class="btn btn-sm btn-info" title="Export CSV" aria-label="Export CSV"><i class="fas fa-download"></i></button>

                        {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view) --}}
                        <div class="btn-group">
                            <button type="button" id="td-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode"><i class="fas fa-percent"></i></button>
                            <ul class="dropdown-menu dropdown-menu-end" id="td-price-pct-dropdown">
                                <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                                <li><a class="dropdown-item" href="#" id="menu-clear-sprice-btn" title="Clear S PRC of the selected SKUs"><i class="fas fa-eraser text-danger"></i> Clear SPRICE</a></li>
                                <li><a class="dropdown-item" href="#" id="td-resume-rules-btn" title="Allow pricing rules again on selected cleared SKUs"><i class="fas fa-play text-success"></i> Resume rules</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                            </ul>
                        </div>
                    </div>

                    {{-- Second (and last) toolbar row — search boxes, Search button and the
                         action buttons (Ship / Sprc Dil / Std prc vs dil / Clear SPRICE) share one
                         line, so the whole toolbar is two rows. The search boxes take the free
                         width (flex-grow) and the buttons keep their natural size. --}}
                    <div class="px-2 py-1 bg-light border-bottom d-flex flex-wrap gap-1 align-items-center">
                        <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Search Parent..." style="flex:1 1 160px;min-width:120px;width:auto;">
                        <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search SKU..." style="flex:1 1 160px;min-width:120px;width:auto;">
                        <button type="button" id="td-search-btn" class="btn btn-sm btn-primary" title="Search Parent / SKU">
                            <i class="fas fa-search"></i> Search
                        </button>
                        @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'topdawg'])
                        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'topdawg'])
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'topdawg', 'amzRuleMode' => 'dec'])
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'topdawg', 'amzRuleMode' => 'inc'])
                        <button id="clear-sprice-btn" class="btn btn-danger btn-sm">
                            <i class="fas fa-eraser"></i> Clear SPRICE
                        </button>
                    </div>
                    <div id="topdawg-pricing-table" style="flex:1;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Links Modal -->
    <div class="modal fade" id="tdEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="tdEditLinksSku">
                    <p class="mb-3"><strong>SKU:</strong> <span id="tdEditLinksSkuDisplay"></span></p>
                    <div class="mb-3">
                        <label for="tdEditSellerLink" class="form-label">S Link (Seller)</label>
                        <input type="url" class="form-control" id="tdEditSellerLink" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label for="tdEditBuyerLink" class="form-label">B Link (Buyer)</label>
                        <input type="url" class="form-control" id="tdEditBuyerLink" placeholder="https://...">
                    </div>
                    <div id="tdEditLinksError" class="text-danger small" style="display:none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="tdSaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'topdawg'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'topdawg'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'topdawg', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'topdawg', 'amzRuleMode' => 'inc'])
@endsection

@section('script-bottom')
    @include('partials.lazy-chart-js')
<script>
    // S PRC is saved + pushed by the server (topdawg:sprc-dil-auto-push). The page only shows it.
    window.CH_STD_SERVER_OWNED = true;
    // A clearance SKU is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in both modes; the cell shows the price and a red C.
    window.CH_CLEARANCE_KEEPS_RULES = true;
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'topdawg'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'topdawg'])
    @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
    @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'topdawg', 'temuRuleLiveLabel' => 'Price'])
    const TD_MAP_TOLERANCE = 3;
    const TD_PERCENTAGE    = {{ $topdawgPercentage }} / 100;
    // Pinned to /topdawg/sales-dashboard Total Revenue / PFT% / ROI%.
    const TD_SALES_DASHBOARD_REVENUE = {{ number_format((float) ($topdawgSalesDashboardRevenue ?? 0), 2, '.', '') }};
    const TD_SALES_DASHBOARD_GPFT = {{ (int) round((float) ($topdawgSalesDashboardGpft ?? 0)) }};
    const TD_SALES_DASHBOARD_ROI = {{ (int) round((float) ($topdawgSalesDashboardRoi ?? 0)) }};
    let table = null;
    let allTableData = [];
    // zeroSoldFilter / moreSoldFilter removed — Sold filter is now owned by the
    // #sold-filter dropdown (driven by badge clicks and the ?badge=zero_sold|more_sold URL).
    let missingFilter = false;
    let priceGtLmpFilterActive = false;
    let priceLt80LmpFilterActive = false;
    let blueTriangleFilterActive = false;

    function tdIsParentRow(d) {
        return !!(d && (d.is_parent_summary || d.is_parent || (d.Parent && String(d.Parent).toUpperCase().indexOf('PARENT') === 0)));
    }
    /** Saved S PRC (what the server holds). */
    function tdSavedSprice(data) {
        if (!data || tdIsParentRow(data)) return 0;
        if (typeof chPromoTableSprice === 'function') {
            const saved = Number(chPromoTableSprice(data)) || 0;
            if (saved > 0) return saved;
        }
        if (typeof chPromoSavedOrLiveSprice === 'function') {
            return Number(chPromoSavedOrLiveSprice(data)) || 0;
        }
        return parseFloat(data.SPRICE) || 0;
    }
    function tdSpriceRule() {
        return (typeof window.spriceActiveRule === 'function') ? window.spriceActiveRule() : 'std';
    }
    /** Sprc Dil price before the Std Prc maximum: Dil slab + Diff points. 0 when the rule gives none. */
    function tdDilRawSprice(data) {
        if (typeof ebayDilGroiMetaForRow !== 'function') return 0;
        const meta = ebayDilGroiMetaForRow(data);
        const n = meta ? Number(meta.rawSprc > 0 ? meta.rawSprc : meta.sprc) : 0;
        return n > 0 ? Math.round(n * 100) / 100 : 0;
    }
    /** TopDawg has no LMP data, so no LMP rule applies on this page. */
    function tdRowLmp() { return 0; }
    /** No A Price / Amz cap on TopDawg. */
    function tdAmzPrice() { return 0; }
    /** Sprc Dil switch ON: the Dil price (Dil slab + Diff points) with Std Prc as the maximum. No LMP cap. */
    function tdCapDilSprice(data, raw) {
        let out = Math.round((parseFloat(raw) || 0) * 100) / 100;
        if (!(out > 0)) return 0;
        const std = parseFloat(data && data.STANDARD_PRICE) || 0;
        if (std > 0 && out > std + 0.0001) out = Math.round(std * 100) / 100;
        return out;
    }
    function tdSpriceIsCleared(data) {
        return !!data?.SPRICE_CLEARED;
    }
    /** A saved clear takes precedence over both rule switches, including after reload. */
    function tdLiveRuleSprice(data) {
        if (!data || tdIsParentRow(data)) return 0;
        if (tdSpriceIsCleared(data)) return 0;
        try {
            // Both switches OFF: no rule prices anything, the saved S PRC stays as it is.
            if (tdSpriceRule() === 'none') return 0;
            // Clearance (Inv days clearance = YES): only the Clearance Target NROI% prices it, in either mode. No Diff or Std rule.
            if (window.chStdIsClearance && window.chStdIsClearance(data)) {
                return typeof window.ebayClearancePriceForRow === 'function' ? window.ebayClearancePriceForRow(data) : 0;
            }
            if (tdSpriceRule() === 'dil') {
                if (window._ebayDilRulesLoaded !== true) return 0;
                const raw = tdDilRawSprice(data);
                return raw > 0 ? tdCapDilSprice(data, raw) : 0;
            }
            if (window.__chStdSettled !== true) return 0;
            if (typeof window.chStdPriceForRow === 'function') {
                const std = Number(window.chStdPriceForRow(data)) || 0;
                if (std > 0) return Math.round(std * 100) / 100;
            }
        } catch (e) { /* rules not loaded yet */ }
        return 0;
    }
    window.tdLiveRuleSprice = tdLiveRuleSprice;
    /** Live rule price first (so a switch or rule edit repaints at once), else the saved S PRC. */
    function tdRawSprice(data) {
        if (!data || tdIsParentRow(data) || tdSpriceIsCleared(data)) return 0;
        const live = tdLiveRuleSprice(data);
        if (live > 0) return live;
        return tdSavedSprice(data);
    }
    function tdDisplayedSprice(data) {
        return tdRawSprice(data);
    }
    function tdRowSpriceForAlert(data) {
        return tdDisplayedSprice(data);
    }
    const tdShownSprice = tdDisplayedSprice;
    /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
    function tdDiffCfgNow() {
        const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
        return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
    }
    /** Std Diff % = (Std Prc - Price) / Price x 100, same as /amazon-tabulator-view. null when either is missing. */
    function tdStdPrcDiffPct(rowData) {
        if (!rowData || tdIsParentRow(rowData)) return null;
        const std = parseFloat(rowData.STANDARD_PRICE) || 0;
        const price = parseFloat(rowData['TD Price']) || 0;
        if (!(std > 0) || !(price > 0)) return null;
        return ((std - price) / price) * 100;
    }
    /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
    function tdRenderStdPrcDiff(el, rowData) {
        const pct = tdStdPrcDiffPct(rowData);
        let html = '';
        let bg = '';
        let color = '';
        if (pct !== null) {
            if (pct > tdDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
    // The Sprc Dil Diff rule reads Std Prc and the TopDawg price from these two columns.
    window.ebayDiffStdPrice = function(d) { return parseFloat(d && d.STANDARD_PRICE) || 0; };
    window.ebayDiffLivePrice = function(d) { return parseFloat(d && d['TD Price']) || 0; };
    /** GPFT% / GROI% at the shown S PRC (no ship, no ads on TopDawg). null when there is no S PRC. */
    function tdLiveSpriceMetrics(d) {
        const sp = tdDisplayedSprice(d);
        const lp = parseFloat(d && d.LP_productmaster) || 0;
        const m = parseFloat(d && d.percentage) || 0;
        if (!(sp > 0) || !(m > 0)) return { sgpft: null, sroi: null };
        const profit = sp * m - lp;
        return { sgpft: (profit / sp) * 100, sroi: lp > 0 ? (profit / lp) * 100 : 0 };
    }
    /** Repaint every S PRC dependent cell from the rule now ON (switch, or a rule edit). No row writes, no scroll jump. */
    function tdRefreshSpriceCells() {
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
    window.tdRefreshSpriceCells = tdRefreshSpriceCells;
    // Switch Sprc Dil <-> Std prc vs dil: repaint at once from the ON rule. The server saves the same S PRC right after the response.
    window.spriceOnRuleSwitched = function() {
        tdRefreshSpriceCells();
        if (typeof tdShowToast === 'function') tdShowToast((tdSpriceRule() === 'none' ? 'S PRC rules are OFF, S PRC is left as it is' : 'S PRC now follows ' + (tdSpriceRule() === 'dil' ? 'Sprc Dil' : 'Std prc vs dil')), 'info');
    };
    // A Sprc Dil edit (slab, Diff) was saved: the cells repaint from the new rule; the server saves it too.
    window.ebayOnDilRulesSaved = function() { tdRefreshSpriceCells(); };
    // Rules and the clearance list finish loading after the first paint: repaint once so no S PRC stays blank.
    $(document).on('chStd:settled', function() { tdRefreshSpriceCells(); });
    window.tdDisplayedSprice = tdDisplayedSprice;
    function tdHasBlueTriangle(data) {
        if (tdIsParentRow(data)) return false;
        if (!(parseFloat(data && data.INV) > 0)) return false;
        const sprice = tdRowSpriceForAlert(data);
        const price = parseFloat(data && data['TD Price']) || 0;
        if (!(sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100))) {
            return false;
        }
        // Already submitted to TopDawg review at this S PRC — waiting on TD,
        // not another push. Yellow SPRICE cell shows "queued in review".
        const status = String((data && (data.SPRICE_STATUS || data.push_status)) || '').toLowerCase();
        const pushed = parseFloat(data && (data.SPRICE_PUSHED_VALUE != null ? data.SPRICE_PUSHED_VALUE : data.CHANNEL_PUSHED_PRICE)) || 0;
        if (status === 'pushed' && pushed > 0 && Math.round(pushed * 100) === Math.round(sprice * 100)) {
            return false;
        }
        return true;
    }
    window.tdHasBlueTriangle = tdHasBlueTriangle;
    function syncTdTriangleBadgeState() {
        $('#topdawg-blue-triangle-badge').css({
            outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
            outlineOffset: blueTriangleFilterActive ? '2px' : ''
        });
    }

    // Pricing-mode state
    let tdDecreaseModeActive = false;
    let tdIncreaseModeActive = false;
    let tdSamePriceModeActive = false;
    let tdTargetSnroiModeActive = false; // Prc Mode: S PRC set so SNROI% = typed target
    let tdTargetSgroiModeActive = false; // Prc Mode: S PRC set so SGROI% = typed target
    let tdSelectedSkus = new Set();
    window.AnalyticsPricePush?.useGrid(tdSelectedSkus, d => tdDisplayedSprice(d));

    /** Std Prc vs channel price: reduce / hold / increase → red / yellow / green. */
    function tdStdPrcChangeDotMeta(stdPrc, comparePrice) {
        const sp = parseFloat(stdPrc);
        const ap = parseFloat(comparePrice);
        if (!isFinite(sp) || sp <= 0 || !isFinite(ap) || ap <= 0) return null;
        const sp2 = sp.toFixed(2);
        const ap2 = ap.toFixed(2);
        if (parseFloat(sp2) < parseFloat(ap2)) {
            return { kind: 'reduce', color: '#dc3545', title: 'Reduce vs channel price' };
        }
        if (parseFloat(sp2) > parseFloat(ap2)) {
            return { kind: 'increase', color: '#28a745', title: 'Increase vs channel price' };
        }
        return null;
    }

    function tdStdPrcChangeDotHtml(stdPrc, comparePrice) {
        const meta = tdStdPrcChangeDotMeta(stdPrc, comparePrice);
        if (!meta) return '';
        return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
            'background:' + meta.color + ';flex-shrink:0;" title="' + meta.title + ' — Std Prc (shared with Amazon)"></span>';
    }

    function applyTdStandardPriceToLinkedRows(sku, std, appliedSkus) {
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
        applyTdStandardPriceToLinkedRows(sku, saved, detail.applied_skus);
    });

    function tdIsTargetModeActive() {
        return tdTargetSnroiModeActive || tdTargetSgroiModeActive;
    }

    function tdAnyModeActive() {
        return tdDecreaseModeActive || tdIncreaseModeActive || tdSamePriceModeActive || tdIsTargetModeActive();
    }

    /**
     * S PRC that makes the displayed SGROI% (= SNROI%, TopDawg has no Ads% / ship) equal targetPct.
     * Inverts tdLiveSpriceMetrics: SGROI% = (S*margin - LP) / LP * 100  =>  S = LP*(1+T/100) / margin,
     * margin = row.percentage (fallback TD_PERCENTAGE). Exact 2 decimals, no retail rounding.
     * Returns 0 when LP <= 0 / margin <= 0 / resulting price <= 0.
     */
    function tdPriceForTargetRoi(d, targetPct) {
        const lp = parseFloat(d && d.LP_productmaster) || 0;
        let margin = parseFloat(d && d.percentage) || 0;
        if (!(margin > 0)) margin = TD_PERCENTAGE;
        if (!(lp > 0) || !(margin > 0) || !isFinite(targetPct)) return 0;
        const price = (lp * (1 + targetPct / 100)) / margin;
        if (!isFinite(price) || price <= 0) return 0;
        const rounded = parseFloat(price.toFixed(2));
        return rounded > 0 ? rounded : 0;
    }

    // Update the #td-price-mode-btn (Prc Mode dropdown toggle) look — same as /amazon-tabulator-view.
    function tdSyncPriceModeUi() {
        const $btn = $('#td-price-mode-btn');
        if (!$btn.length) return;
        $btn.removeClass('btn-primary btn-secondary btn-danger btn-warning btn-success btn-info btn-outline-primary btn-outline-secondary btn-outline-danger');
        if (tdDecreaseModeActive) {
            $btn.addClass('btn-warning').html('<i class="fas fa-minus-circle"></i> Decrease');
        } else if (tdIncreaseModeActive) {
            $btn.addClass('btn-success').html('<i class="fas fa-plus-circle"></i> Increase');
        } else if (tdSamePriceModeActive) {
            $btn.addClass('btn-info').html('<i class="fas fa-equals"></i> Same Price');
        } else if (tdIsTargetModeActive()) {
            $btn.addClass('btn-info').html('<i class="fas fa-bullseye"></i> Target ' + (tdTargetSnroiModeActive ? 'SNROI%' : 'SGROI%'));
        } else {
            $btn.addClass('btn-primary').html('<i class="fas fa-percent"></i>');
        }
    }

    function tdSyncDiscountInputUi() {
        const $input = $('#discount-percentage-input');
        if (tdIsTargetModeActive()) {
            $('#discount-type-select-wrap').hide();
            $('#discount-input-label').removeClass('d-none').text('Target ' + (tdTargetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):');
            $input.attr('placeholder', 'e.g. 25 (can be negative)').attr('step', '0.01').removeAttr('min').removeAttr('max');
            $('#apply-discount-btn').text('Apply');
        } else if (tdSamePriceModeActive) {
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

    function tdShowSelectColumn(show) {
        // Selection column is always visible now (see column definition above).
        // Kept as a no-op so existing mode-toggle handlers don't need editing —
        // they call this with `false` when a mode is turned off, but we no longer
        // want to hide the column in that case.
        if (!table) return;
        const col = table.getColumn('_select');
        if (col && !col.isVisible()) col.show();
    }

    function tdUpdateSelectedCount() {
        window.AnalyticsPricePush?.setSelection(tdSelectedSkus);
        const count = tdSelectedSkus.size;
        $('#selected-skus-count').text(`${count} SKU${count !== 1 ? 's' : ''} selected`);
        $('#discount-input-container').toggle(tdAnyModeActive() && count > 0);
    }

    // Returns the rows on the *current* pagination page (excluding PARENT rows).
    //
    // IMPORTANT: do NOT use Tabulator's getRows('visible') here — that returns
    // only the rows currently rendered to the DOM viewport (virtual-scroll
    // window), which is usually just ~7-15 rows depending on table height.
    // With a paginationSize of 100, that means the header "select all" would
    // miss the other ~85 rows on the same page.
    //
    // Instead, fetch ALL active (filter-passing) rows and slice them by the
    // current page bounds. That way "select all" always selects every row on
    // the current pagination page, regardless of scroll position.
    //
    // Tabulator's "All" page size is the boolean true (getPageSize() === true).
    // true is truthy, and `0 + true === 1`, so slicing with it selects only the
    // first SKU. "All" must return every eligible row on the page.
    function tdGetCurrentPageRows() {
        if (!table) return [];
        let allActive = [];
        try {
            allActive = (table.getRows('active') || []).filter(r => {
                const p = (r.getData().Parent || '');
                return !(p && String(p).toUpperCase().startsWith('PARENT'));
            });
        } catch (e) {
            return [];
        }
        let pageSize = (typeof table.getPageSize === 'function' ? table.getPageSize() : 0);
        const currentPage = (typeof table.getPage === 'function' ? table.getPage() : 1) || 1;
        if (pageSize === true || pageSize === 'true') {
            return allActive;
        }
        pageSize = Number(pageSize) || 100;
        if (pageSize >= allActive.length && allActive.length > 0) {
            return allActive;
        }
        const start = (currentPage - 1) * pageSize;
        return allActive.slice(start, start + pageSize);
    }

    function tdUpdateSelectAllHeaderCheckbox() {
        const el = document.getElementById('td-select-all');
        if (!el || !table) return;
        const rows = tdGetCurrentPageRows();
        if (!rows.length) { el.checked = false; el.indeterminate = false; return; }
        let selected = 0;
        rows.forEach(r => {
            const sku = String(r.getData()['(Child) sku'] || '');
            if (sku && tdSelectedSkus.has(sku)) selected++;
        });
        el.checked = selected === rows.length && rows.length > 0;
        el.indeterminate = selected > 0 && selected < rows.length;
    }

    function tdRoundToRetailPrice(price) {
        const p = parseFloat(price) || 0;
        if (p < 20.99) return +p.toFixed(2);
        return +(Math.ceil(p) - 0.01).toFixed(2);
    }

    function tdShowToast(msg, type) {
        type = type || 'success';
        if (window.toastr) { toastr[type === 'error' ? 'error' : type === 'warning' ? 'warning' : 'success'](msg); return; }
        let c = document.querySelector('.toast-container');
        if (!c) { c = document.createElement('div'); c.className = 'toast-container'; document.body.appendChild(c); }
        const bg = type === 'error' ? '#dc3545' : type === 'warning' ? '#ffc107' : '#198754';
        const t = document.createElement('div');
        t.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;min-width:240px;color:#fff;background:' + bg + ';padding:12px 16px;border-radius:6px;box-shadow:0 4px 12px rgba(0,0,0,0.18);font-size:14px;';
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(() => t.remove(), 3500);
    }

    let tdSavingSprice = false;
    function tdSaveSpriceUpdates(updates, resume = false) {
        if (tdSavingSprice) return tdShowToast('Please wait for the current SPRICE save to finish.', 'info');
        // A zero is a persistent clear, never an intermediate step in saving a positive price.
        const rows = table.getRows();
        const bySku = new Map(rows.map(row => [String(row.getData()['(Child) sku']), row]));
        const changes = new Map();
        for (const u of updates) {
            const data = bySku.get(u.sku)?.getData();
            if (u.sprice > 0 && typeof chPromoFinalSpriceToSave === 'function') {
                u.sprice = chPromoFinalSpriceToSave(data || {}, u.sprice);
                if (!(u.sprice > 0)) continue;
            }
            changes.set(u.sku, u);
        }
        if (!changes.size) return;
        tdSavingSprice = true;
        return $.ajax({
            url: "{{ route('topdawg.save.sprice') }}",
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', Accept: 'application/json' },
            contentType: 'application/json',
            data: JSON.stringify({ updates: [...changes.values()], resume_rules: resume }),
            success: function(res) {
                if (!res || res.success !== true) {
                    tdShowToast((res && res.message) || 'Failed to save SPRICE', 'error');
                    return;
                }
                // Parent expansion can replace the current grid with a subset; update its full dataset too.
                const patchFor = d => {
                    const change = changes.get(String(d['(Child) sku']));
                    if (!change) return null;
                    if (resume) return { SPRICE_CLEARED: false };
                    const price = change.sprice > 0 ? change.sprice : null;
                    const margin = Number(d.percentage) || TD_PERCENTAGE;
                    const lp = Number(d.LP_productmaster) || 0;
                    const profit = price * margin - lp;
                    return {
                        SPRICE_CLEARED: price === null, SPRICE: price, sprice: price, has_custom_sprice: price !== null,
                        SPRICE_STATUS: price ? 'applied' : null, push_status: null,
                        SGPFT: price ? Math.round(profit / price * 100) : null,
                        SROI: price && lp > 0 ? Math.round(profit / lp * 100) : null
                    };
                };
                for (const d of allTableData) {
                    const patch = patchFor(d);
                    if (patch) Object.assign(d, patch);
                }
                for (const row of table.getRows()) {
                    const patch = patchFor(row.getData());
                    if (patch) row.update(patch);
                }
                tdRefreshSpriceCells();
                const action = resume ? 'Resumed rules' : updates[0].sprice > 0 ? 'Saved SPRICE' : 'Cleared SPRICE';
                tdShowToast(`${action} for ${res.updated} SKU(s)`, 'success');
                if (!resume && updates[0].sprice > 0) $('#discount-percentage-input').val('');
            },
            error: function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to save SPRICE';
                tdShowToast(msg, 'error');
            }
        }).always(() => { tdSavingSprice = false; });
    }

    function tdApplyDiscount() {
        const discountType = $('#discount-type-select').val();
        const discountValue = parseFloat($('#discount-percentage-input').val());

        if (!tdAnyModeActive()) { tdShowToast('Pick a Prc Mode (Decrease, Increase, Same Price, Target SNROI% or Target SGROI%) first', 'error'); return; }
        if (tdIsTargetModeActive()) {
            const targetLbl = tdTargetSnroiModeActive ? 'SNROI' : 'SGROI';
            if (!isFinite(discountValue)) { tdShowToast('Please enter the target ' + targetLbl + ' % (e.g. 25)', 'error'); return; }
            if (tdSelectedSkus.size === 0) { tdShowToast('Please select at least one SKU', 'error'); return; }
            const tUpdates = [];
            table.getRows('active').forEach(function(row) {
                const d = row.getData();
                const sku = d && d['(Child) sku'] != null ? String(d['(Child) sku']) : '';
                if (!sku || !tdSelectedSkus.has(sku)) return;
                const newSprice = tdPriceForTargetRoi(d, discountValue);
                if (!(newSprice > 0)) return;
                tUpdates.push({ sku: sku, sprice: newSprice });
            });
            if (!tUpdates.length) {
                tdShowToast('No SKUs updated. Check LP and target price.', 'warning');
                return;
            }
            tdSaveSpriceUpdates(tUpdates);
            return;
        }
        if (isNaN(discountValue) || discountValue <= 0) {
            tdShowToast(tdSamePriceModeActive ? 'Please enter a price (e.g. 19.99)' : 'Please enter a valid value', 'error');
            return;
        }
        if (tdSelectedSkus.size === 0) { tdShowToast('Please select at least one SKU', 'error'); return; }

        const updates = [];

        table.getRows('active').forEach(function(row) {
            const d = row.getData();
            const sku = d && d['(Child) sku'] != null ? String(d['(Child) sku']) : '';
            if (!sku || !tdSelectedSkus.has(sku)) return;

            const currentPrice = parseFloat(d['TD Price']) || 0;
            if (!tdSamePriceModeActive && currentPrice <= 0) return;

            let newSprice;
            if (tdSamePriceModeActive) {
                newSprice = Math.max(0.99, discountValue);
            } else if (discountType === 'percentage') {
                newSprice = tdIncreaseModeActive
                    ? currentPrice * (1 + discountValue / 100)
                    : currentPrice * (1 - discountValue / 100);
            } else {
                newSprice = tdIncreaseModeActive
                    ? currentPrice + discountValue
                    : currentPrice - discountValue;
            }

            newSprice = Math.max(0.99, tdRoundToRetailPrice(newSprice));

            updates.push({ sku: sku, sprice: newSprice });
        });

        if (!updates.length) { tdShowToast('No matching selected rows in the current view.', 'warning'); return; }

        tdSaveSpriceUpdates(updates);
    }

    function tdApplyRuleSpriceToRow(row, price) {
        const d = row.getData() || {};
        const lp = parseFloat(d.LP_productmaster) || 0;
        const sgpft = price > 0 ? Math.round(((price * TD_PERCENTAGE - lp) / price) * 100) : 0;
        const sroi = lp > 0 ? Math.round(((price * TD_PERCENTAGE - lp) / lp) * 100) : 0;
        const patch = (typeof chPromoSpricePatch === 'function')
            ? chPromoSpricePatch(price)
            : { SPRICE: price, sprice: price, has_custom_sprice: true };
        row.update(Object.assign({}, patch, {
            SPRICE: price,
            SGPFT: sgpft,
            SROI: sroi,
            SPRICE_STATUS: 'applied',
            push_status: null,
        }));
    }

    function tdClearSpriceForSelected() {
        if (tdSelectedSkus.size === 0) { tdShowToast('Select SKUs first', 'error'); return; }
        if (!confirm(`Clear SPRICE and pause automatic pricing for ${tdSelectedSkus.size} SKU(s)? Use Prc Mode → Resume rules to restart.`)) return;
        tdSaveSpriceUpdates(Array.from(tdSelectedSkus, sku => ({ sku, sprice: 0 })));
    }

    // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only, never a push.
    // TopDawg has no Views / CVR data (so no CVR column or CVR trend) and no Ads% (NPFT% = GPFT%, NROI% = GROI%).
    const chRuleAdapter = {
        table: () => table,
        sku: d => d && d['(Child) sku'],
        isParent: d => tdIsParentRow(d),
        inv: d => parseFloat(d && d.INV) || 0,
        price: d => parseFloat(d && d['TD Price']) || 0,
        l30: d => parseFloat(d && d.L30) || 0,
        npft: d => {
            const pv = parseFloat(d && d['PFT %']);
            return isNaN(pv) ? (parseFloat(d && d['GPFT%']) || 0) : pv;
        },
        nroi: d => parseFloat(d && d['ROI%']) || 0,
        sold: d => parseFloat(d && d['TD L30']) || 0,
        save: (sku, price, row) => {
            let sprice = price;
            // Same Std Prc cap the page's own Apply uses before it saves.
            if (row && Number(sprice) > 0 && typeof chPromoFinalSpriceToSave === 'function') {
                sprice = chPromoFinalSpriceToSave(row.getData(), sprice);
            }
            if (!(Number(sprice) > 0)) return Promise.reject(new Error('A positive S PRC is required'));
            return new Promise(function(resolve, reject) {
                $.ajax({
                    url: "{{ route('topdawg.save.sprice') }}",
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', Accept: 'application/json' },
                    contentType: 'application/json',
                    dataType: 'json',
                    data: JSON.stringify({ updates: [{ sku: String(sku), sprice: sprice }], resume_rules: false }),
                    success: function(res) {
                        if (!res || res.success !== true || !(Number(res.updated) > 0)) {
                            reject({ message: (res && res.message) || 'S PRC was not saved' });
                            return;
                        }
                        resolve(Object.assign({}, res, { _chRulePrice: sprice }));
                    },
                    error: function(xhr) { reject({ error: true, xhr: xhr }); }
                });
            });
        },
        applySaved: (row, sku, price, response) => {
            const saved = (response && Number(response._chRulePrice) > 0) ? Number(response._chRulePrice) : price;
            const d = row.getData() || {};
            const margin = Number(d.percentage) || TD_PERCENTAGE;
            const lp = Number(d.LP_productmaster) || 0;
            const profit = saved * margin - lp;
            const patch = {
                SPRICE_CLEARED: false, SPRICE: saved, sprice: saved, has_custom_sprice: true,
                SPRICE_STATUS: 'applied', push_status: null,
                SGPFT: Math.round(profit / saved * 100),
                SROI: lp > 0 ? Math.round(profit / lp * 100) : null
            };
            // Parent expansion can swap the grid for a subset: keep the full dataset in step as the page's own save does.
            for (const r of allTableData) {
                if (r && String(r['(Child) sku']) === String(sku)) Object.assign(r, patch);
            }
            row.update(patch);
            try { row.reformat(); } catch (e) { /* ignore */ }
        },
        // tdShowToast(message, type): error / warning / success.
        toast: (type, message) => tdShowToast(message, type)
    };
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'topdawg', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'topdawg', 'amzRuleMode' => 'inc'])

    function applyUrlBadgeFilter() {
        const p = new URLSearchParams(window.location.search).get('badge');
        // Reset every badge-style filter (including the dropdown-backed Sold filter)
        // before honoring the URL deep-link, so only one filter is active afterwards.
        missingFilter = false;
        $('#sold-filter').val('all');
        if (p === 'missing') missingFilter = true;
        else if (p === 'zero_sold') $('#sold-filter').val('zero');
        else if (p === 'more_sold') $('#sold-filter').val('sold');
    }

    function setActiveBadges() {
        $('#missing-badge').toggleClass('active-filter', missingFilter);
        // Sold-badge active state is now derived from the #sold-filter dropdown value,
        // which is the single source of truth for the Sold filter.
        const sold = $('#sold-filter').val();
        $('#zero-sold-badge').toggleClass('active-filter', sold === 'zero');
        $('#more-sold-badge').toggleClass('active-filter', sold === 'sold');
    }

    function getSummaryRows() {
        if (!table) return [];
        const rows = table.getRows('active');
        const data = (rows && rows.length)
            ? rows.map(r => r.getData())
            : (table.getData() || []);
        return data.filter(r => !(r.Parent && String(r.Parent).toUpperCase().startsWith('PARENT')));
    }

    function updateSummary() {
        const data = getSummaryRows();
        let totalTdL30 = 0;
        let zeroSold = 0, moreSold = 0, missing = 0;
        data.forEach(row => {
            const tdL30 = parseInt(row['TD L30'], 10) || 0;
            totalTdL30 += tdL30;
            tdL30 === 0 ? zeroSold++ : moreSold++;

            const inv = parseFloat(row.INV) || 0;
            const nrReq = row.nr_req || 'REQ';
            const isMissing = row.Missing === 'M';
            if (isMissing && nrReq === 'REQ' && inv > 0) missing++;
        });

        // Sales / GPFT / GROI pinned to /topdawg/sales-dashboard (not filter-dependent).
        $('#total-rows-badge').text('Rows: ' + data.length.toLocaleString());
        $('#total-td-l30-badge').text('TD L30: ' + totalTdL30.toLocaleString());
        $('#total-sales-badge').text('Sales: $' + Number(TD_SALES_DASHBOARD_REVENUE).toFixed(2));
        $('#zero-sold-badge').text('0 Sold: ' + zeroSold.toLocaleString());
        $('#more-sold-badge').text('> 0 Sold: ' + moreSold.toLocaleString());
        $('#gpft-pct-badge').text('GPFT: ' + Math.round(Number(TD_SALES_DASHBOARD_GPFT)) + '%');
        $('#groi-pct-badge').text('GROI: ' + Math.round(Number(TD_SALES_DASHBOARD_ROI)) + '%');
        $('#missing-badge').text('Missing L: ' + missing.toLocaleString());
        if (window.PriceGtLmpBadge && table) {
            PriceGtLmpBadge.update('#topdawg-price-gt-lmp-badge', table.getData(), 'topdawg', 'TD Price');
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.update('#topdawg-price-lt80-lmp-badge', table.getData(), 'topdawg', 'TD Price');
                }
        }
        let blueTriangleCount = 0;
        (table ? table.getData() : []).forEach(function(row) {
            if (tdHasBlueTriangle(row)) blueTriangleCount++;
        });
        $('#topdawg-blue-triangle-badge').html(
            '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
        );
        if (typeof syncTdTriangleBadgeState === 'function') syncTdTriangleBadgeState();
    
        if (window.AnalyticsDilBadge) {
            var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
            AnalyticsDilBadge.paintFromRows(__dilRows);
        }
    }

    function applyFilters() {
        if (!table) return;
        if (window.ParentExpand && ParentExpand.isExpanded()) {
            ParentExpand.beforeFilters(function(){ applyFilters(); });
            return;
        }
        table.clearFilter();

        const skuSearch = ($('#sku-search').val() || '').trim().toLowerCase();
        const parentSearch = ($('#parent-search').val() || '').trim().toLowerCase();
        if (skuSearch) {
            table.addFilter(function(data) {
                const sku = String(data['(Child) sku'] || data.sku || '').toLowerCase();
                return sku.indexOf(skuSearch) !== -1;
            });
        }
        if (parentSearch) {
            table.addFilter(function(data) {
                const parent = String(data.Parent || data.parent || '').toLowerCase();
                return parent.indexOf(parentSearch) !== -1;
            });
        }

        // Searching a published SKU should find it even when INV is 0 / NRL is REQ.
        const invF = (skuSearch || parentSearch) ? 'all' : $('#inventory-filter').val();
        if (invF === 'zero') table.addFilter('INV', '=', 0);
        if (invF === 'more') table.addFilter('INV', '>', 0);

        const nrl = (skuSearch || parentSearch) ? 'all' : $('#nrl-filter').val();
        if (nrl !== 'all') table.addFilter('nr_req', '=', nrl);

        const gpft = $('#gpft-filter').val();
        if (gpft !== 'all') {
            table.addFilter(data => {
                const g = parseFloat(data['GPFT%']) || 0;
                if (gpft === 'negative') return g < 0;
                if (gpft === '0-10') return g >= 0 && g < 10;
                if (gpft === '10-20') return g >= 10 && g < 20;
                if (gpft === '20-30') return g >= 20 && g < 30;
                if (gpft === '30plus') return g >= 30;
                return true;
            });
        }

        // GROI / ROI% bracket filter — buckets match the ROI% column's color thresholds
        // (red < 40, yellow 40–75, green 75–125, pink ≥ 125).
        const groi = $('#groi-filter').val();
        if (groi !== 'all') {
            table.addFilter(data => {
                const r = parseFloat(data['ROI%']) || 0;
                if (groi === 'lt40')    return r < 40;
                if (groi === '40-75')   return r >= 40  && r < 75;
                if (groi === '75-125')  return r >= 75  && r < 125;
                if (groi === '125plus') return r >= 125;
                return true;
            });
        }

        // NROI% / NPFT% band filters (TopDawg has no Ads% — NROI% = GROI% (`ROI%`), NPFT% = GPFT% (`PFT %`)).
        const nroiBand = $('#nroi-filter').val();
        if (nroiBand && nroiBand !== 'all') {
            table.addFilter(data => {
                if (tdIsParentRow(data)) return true;
                const n = parseFloat(data['ROI%']) || 0;
                if (nroiBand === 'lt-40') return n < 40;
                if (nroiBand === '40-70') return n >= 40 && n < 70;
                if (nroiBand === '70-125') return n >= 70 && n < 125;
                if (nroiBand === 'gte-125') return n >= 125;
                return true;
            });
        }
        const npftBand = $('#npft-filter').val();
        if (npftBand && npftBand !== 'all') {
            table.addFilter(data => {
                if (tdIsParentRow(data)) return true;
                const pv = parseFloat(data['PFT %']);
                const n = isNaN(pv) ? (parseFloat(data['GPFT%']) || 0) : pv;
                if (npftBand === 'lte-10') return n <= 10;
                if (npftBand === '10-20') return n > 10 && n < 20;
                if (npftBand === '20-33') return n >= 20 && n < 33;
                if (npftBand === 'gte-33') return n >= 33;
                return true;
            });
        }

        // DIL% bracket filter — three buckets after merging yellow into red:
        // red < 25, green 25–50, pink ≥ 50. Computes DIL live from INV + L30
        // so the filter always agrees with the cell-color formatter (no
        // rounding-drift surprises at bucket boundaries).
        const dil = $('#dil-filter').val();
        if (dil !== 'all') {
            table.addFilter(data => {
                const inv   = parseFloat(data.INV) || 0;
                const ovL30 = parseFloat(data.L30) || 0;
                if (inv <= 0) return dil === 'red'; // INV=0 falls into the lowest bucket
                const pct = (ovL30 / inv) * 100;
                if (dil === 'red')   return pct < 25;
                if (dil === 'green') return pct >= 25 && pct < 50;
                if (dil === 'pink')  return pct >= 50;
                return true;
            });
        }

        // L30 / P-L30 arrow filters (same rounded rule as the column arrows)
        const l30TrendFilter = $('#l30-trend-filter').val();
        if (l30TrendFilter && l30TrendFilter !== 'all') {
            table.addFilter(function(data) {
                if (false) return true;
                const l30 = Math.round(parseFloat(data["TD L30"]) || 0);
                const l60 = Math.round(parseFloat(data["TD L60 Sold"]) || 0);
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
                const p = Math.round(((parseFloat(data["TD L7"]) || 0) / 7) * 30);
                const l30 = Math.round(parseFloat(data["TD L30"]) || 0);
                if (pl30TrendFilter === 'up') return p > l30;
                if (pl30TrendFilter === 'down') return p < l30;
                if (pl30TrendFilter === 'equal') return p === l30;
                return true;
            });
        }

        // Sold filter — driven by the #sold-filter dropdown (single source of truth).
        const soldFilter = $('#sold-filter').val();
        if (soldFilter === 'zero') {
            table.addFilter(data => (parseInt(data['TD L30'], 10) || 0) === 0);
        } else if (soldFilter === 'sold') {
            table.addFilter(data => (parseInt(data['TD L30'], 10) || 0) > 0);
        }
        if (missingFilter) table.addFilter(data => data.Missing === 'M' && data.nr_req === 'REQ' && (parseFloat(data.INV) || 0) > 0);
        if (priceGtLmpFilterActive && window.PriceGtLmpBadge) {
            table.addFilter(function(data) {
                return PriceGtLmpBadge.hasRedTriangle(data, 'TD Price');
            });
        }
        if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
            table.addFilter(function(data) {
                return PriceLt80LmpBadge.hasPurpleTriangle(data, 'TD Price');
            });
        }
        if (blueTriangleFilterActive) {
            table.addFilter(function(data) {
                return tdHasBlueTriangle(data);
            });
        }

        setActiveBadges();
        updateSummary();
    }

    if (window.PriceGtLmpBadge) {
        PriceGtLmpBadge.bind({
            badge: '#topdawg-price-gt-lmp-badge',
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
            badge: '#topdawg-price-lt80-lmp-badge',
            getActive: function() { return priceLt80LmpFilterActive; },
            onToggle: function(on) {
                priceLt80LmpFilterActive = on;
                if (on) blueTriangleFilterActive = false;
                applyFilters();
            }
        });
    }
    $('#topdawg-blue-triangle-badge').on('click', function() {
        blueTriangleFilterActive = !blueTriangleFilterActive;
        if (blueTriangleFilterActive) {
            priceGtLmpFilterActive = false;
            priceLt80LmpFilterActive = false;
        }
        applyFilters();
    });

    $(document).ready(function() {
        applyUrlBadgeFilter();

        table = new Tabulator('#topdawg-pricing-table', {
            ajaxURL: '/topdawg-data-json',
            layout: 'fitDataStretch',
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [50, 100, 200, 500, 1000, true],
            initialSort: [{ column: 'TD L30', dir: 'desc' }],
            columns: [
                {
                    // Selection column — always visible. Checkboxes let the user
                    // pre-select SKUs before turning on Decrease / Increase / Same Price
                    // / Target SNROI% / Target SGROI% (instead of having to toggle a mode
                    // first just to reveal the checkbox column).
                    title: '<div style="display:flex;align-items:center;justify-content:center;"><input type="checkbox" id="td-select-all" title="Select / clear all filtered SKUs"></div>',
                    field: '_select',
                    width: 50,
                    frozen: true,
                    headerSort: false,
                    visible: true,
                    hozAlign: 'center',
                    formatter: function(cell) {
                        const sku = cell.getRow().getData()['(Child) sku'];
                        if (!sku) return '';
                        const safe = String(sku).replace(/&/g, '&amp;').replace(/"/g, '&quot;');
                        const checked = tdSelectedSkus.has(String(sku)) ? 'checked' : '';
                        return `<input type="checkbox" class="td-sku-chk" data-sku="${safe}" ${checked}>`;
                    }
                },
                { title: 'Parent', field: 'Parent', sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" }, frozen: true, width: 150, visible: false },
                (window.ParentExpand ? ParentExpand.columnDef() : { title: 'P', field: '_parent_expand', width: 36, frozen: true, headerSort: false }),
                { title: 'Image', field: 'image_path', width: 80, headerSort: false,
                    formatter: c => {
                        const v = c.getValue();
                        return v ? `<img src="${v}" alt="Product" style="width:50px;height:50px;object-fit:cover;">` : '';
                    }},
                { title: 'SKU', field: '(Child) sku', sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" }, frozen: true, width: 250, headerFilter: 'input',
                    cssClass: 'text-primary fw-bold' },
                {
                    title: 'Links', field: 'links_column', frozen: true, width: 55, hozAlign: 'center', headerSort: false, visible: true,
                    tooltip: 'Double-click to add / edit links',
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const buyerLink = d['B Link'] || '';
                        const sellerLink = d['S Link'] || '';
                        let html = '<div style="display:flex;flex-direction:column;gap:4px;align-items:center;">';
                        if (sellerLink) {
                            html += `<a href="${sellerLink}" target="_blank" class="text-info" style="font-size:12px;text-decoration:none;"><i class="fa fa-link"></i> S</a>`;
                        }
                        if (buyerLink) {
                            html += `<a href="${buyerLink}" target="_blank" class="text-success" style="font-size:12px;text-decoration:none;"><i class="fa fa-link"></i> B</a>`;
                        }
                        if (!sellerLink && !buyerLink) {
                            html += '<span class="text-muted" style="font-size:12px;">-</span>';
                        }
                        html += '</div>';
                        return html;
                    },
                    cellDblClick: function(e, cell) {
                        e.stopPropagation();
                        openTdEditLinksModal(cell.getRow());
                    }
                },
                { title: 'INV', field: 'INV', hozAlign: 'center', width: 50, sorter: 'number' },
                { title: 'OV L30', field: 'L30', hozAlign: 'center', width: 50, sorter: 'number' },
                { title: 'Dil', field: 'Dil', hozAlign: 'center', width: 50, sorter: 'number',
                    // DIL color buckets: red < 25, green 25–50, pink ≥ 50.
                    // (The old yellow band 16.7–25 was merged into red so the
                    // dropdown filter and cell color stay in lockstep.)
                    formatter: c => {
                        const row = c.getRow().getData();
                        const inv = parseFloat(row.INV) || 0;
                        const ovL30 = parseFloat(row.L30) || 0;
                        if (inv === 0) return '<span style="color:#6c757d;">0%</span>';
                        const dil = (ovL30 / inv) * 100;
                        let color = '';
                        if (dil < 25) color = '#a00211';
                        else if (dil < 50) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color:${color};font-weight:600;">${Math.round(dil)}%</span>`;
                    }},
                {
                    title: "TD L60 Sold",
                    field: "TD L60 Sold",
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
                    title: "TD L30",
                    field: "TD L30",
                    hozAlign: "center",
                    width: 70,
                    sorter: "number",
                    headerTooltip: "Arrow compares TD L30 vs TD L60 Sold: green up = L30 is higher, red down = L30 is lower, grey = equal.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        const num = Math.round(parseFloat(cell.getValue()) || 0);
                        if (false) return '<span style="font-weight:600;">' + num + '</span>';
                        const l60 = Math.round(parseFloat(rowData["TD L60 Sold"]) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (num > l60) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (num < l60) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l60 > 0 ? Math.round(((num - l60) / l60) * 100) : (num > 0 ? 100 : 0);
                        const tip = 'TD L30 ' + num + ' vs TD L60 ' + l60 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + num +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                {
                    title: "TD L7 Sold",
                    field: "TD L7",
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
                    title: "PTD L30",
                    field: "p_td_l30",
                    hozAlign: "center",
                    width: 70,
                    sorter: "number",
                    headerTooltip: "Projected units sold (30-day pace) = TD L7 Sold \u00f7 7 \u00d7 30. Arrow compares PTD L30 vs TD L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                    mutator: function(value, data) {
                        return ((parseFloat(data["TD L7"]) || 0) / 7) * 30;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (false) return '<span style="color:#6c757d;">-</span>';
                        const p = Math.round(parseFloat(cell.getValue()) || 0);
                        const l30 = Math.round(parseFloat(rowData["TD L30"]) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                        const tip = 'PTD L30 ' + p + ' vs TD L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + p +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                { title: 'TD L60', field: 'TD L60', hozAlign: 'center', width: 50, sorter: 'number', visible: false },
                { title: 'TD Stock', field: 'TD Stock', hozAlign: 'center', width: 60, sorter: 'number',
                    formatter: c => {
                        const inv = parseFloat(c.getRow().getData().INV) || 0;
                        const td = parseFloat(c.getValue()) || 0;
                        const diff = Math.abs(inv - td);
                        const color = diff > TD_MAP_TOLERANCE ? '#dc3545' : '#28a745';
                        return `<span style="color:${color};font-weight:600;">${td}</span>`;
                    }},
                { title: 'Missing L', field: 'Missing', hozAlign: 'center', width: 70,
                    formatter: c => c.getValue() === 'M'
                        ? '<span style="color:#dc3545;font-weight:bold;background:#ffe6e6;padding:2px 6px;border-radius:3px;">M</span>'
                        : '' },
                { title: 'NR/REQ', field: 'nr_req', hozAlign: 'center', width: 60, headerSort: false,
                    formatter: c => {
                        let value = c.getValue();
                        if (!value || String(value).trim() === '') value = 'REQ';
                        return `<select class="form-select form-select-sm nr-req-dropdown"
                            style="border:1px solid #ddd;text-align:center;cursor:pointer;padding:2px 4px;font-size:16px;width:50px;height:28px;">
                            <option value="REQ" ${value === 'REQ' ? 'selected' : ''}>🟢</option>
                            <option value="NR" ${value === 'NR' ? 'selected' : ''}>🔴</option>
                        </select>`;
                    },
                    cellClick: (e) => e.stopPropagation() },
                { title: 'Std Prc', field: 'STANDARD_PRICE', hozAlign: 'center', width: 70, sorter: 'number',
                    headerTooltip: 'Standard Price (Std Prc) — same shared value as /amazon-tabulator-view. Editable; saves to all Sku Link LMP siblings. Dot vs TD Price.',
                    editor: 'input',
                    editable: function(cell) {
                        const d = cell.getRow().getData();
                        if (d.is_parent_summary || d.is_parent) return false;
                        const sku = String(d['(Child) sku'] || d.sku || d.SKU || '');
                        return !!sku && !String(d.Parent || '').toUpperCase().startsWith('PARENT');
                    },
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (d.is_parent_summary || d.is_parent) return '';
                        const value = cell.getValue();
                        const std = parseFloat(value) || 0;
                        if (!value || std <= 0) return '';
                        const channelPrice = parseFloat(d['TD Price'] || d.price || 0) || 0;
                        const dot = tdStdPrcChangeDotHtml(std, channelPrice);

                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' +
                            dot + ('$' + std.toFixed(2)) + (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(d) : '') + '</span>';
                    }},
                { title: 'Std Diff', field: 'std_prc_diff', hozAlign: 'center', width: 62,
                    headerTooltip: 'Std Diff = (Std Prc − Price) / Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target GROI), red = below −5%, green = the rest.',
                    sorter: tabSortBlankLast(function(d) { return tdStdPrcDiffPct(d); }),
                    formatter: function(cell) { return tdRenderStdPrcDiff(cell.getElement(), cell.getRow().getData()); } },
                { title: 'Price', field: 'TD Price', hozAlign: 'center', width: 70, sorter: 'number',
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    formatter: c => {
                        const v = parseFloat(c.getValue()) || 0;
                        const rowData = c.getRow().getData();
                        const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(v, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                        const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(v, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                        if (v === 0) {
                            return '<span style="color:#a00211;font-weight:600;">$0.00 <i class="fas fa-exclamation-triangle" style="margin-left:4px;"></i></span>';
                        }
                        return `$${v.toFixed(2)}${lmpTri}${purpleTri}`;
                    }},
                {
                    title: 'Sales', field: 'Sales', hozAlign: 'center', width: 80, sorter: 'number',
                    tooltip: 'L30 order sales $ from topdawg_order_metrics (same source as sales-dashboard)',
                    formatter: c => {
                        const sales = parseFloat(c.getValue()) || 0;
                        if (sales <= 0) return '<span class="text-muted">-</span>';
                        return `<strong style="color:#198754;">$${Math.round(sales).toLocaleString()}</strong>`;
                    }
                },
                { title: 'GPFT%', field: 'GPFT%', hozAlign: 'center', width: 50, sorter: 'number',
                    formatter: c => {
                        const percent = parseFloat(c.getValue());
                        if (isNaN(percent)) return '';
                        let color = '';
                        if (percent < 10) color = '#a00211';
                        else if (percent < 15) color = '#ffc107';
                        else if (percent < 20) color = '#3591dc';
                        else if (percent <= 40) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color:${color};font-weight:600;">${percent.toFixed(0)}%</span>`;
                    }},
                { title: 'NPFT%', field: 'PFT %', hozAlign: 'center', width: 50, sorter: 'number', visible: false,
                    formatter: c => {
                        const percent = parseFloat(c.getValue());
                        if (isNaN(percent)) return '';
                        let color = '';
                        if (percent < 10) color = '#a00211';
                        else if (percent < 15) color = '#ffc107';
                        else if (percent < 20) color = '#3591dc';
                        else if (percent <= 40) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color:${color};font-weight:600;">${percent.toFixed(0)}%</span>`;
                    }},
                { title: 'GROI%', field: 'ROI%', hozAlign: 'center', width: 50, sorter: 'number',
                    formatter: c => {
                        const percent = parseFloat(c.getValue());
                        if (isNaN(percent)) return '';
                        let color = '';
                        if (percent < 40) color = '#a00211';
                        else if (percent < 75) color = '#ffc107';
                        else if (percent < 125) color = '#28a745';
                        else color = '#d63384';
                        return `<span style="color:${color};font-weight:600;">${percent.toFixed(0)}%</span>`;
                    }},
                { title: 'NROI%', field: 'NROI', hozAlign: 'center', width: 50, sorter: 'number',
                    headerTooltip: 'TopDawg has no Ads% — NROI% = GROI%.',
                    formatter: c => {
                        const percent = parseFloat(c.getRow().getData()['ROI%']);
                        if (isNaN(percent)) return '';
                        let color = '';
                        if (percent < 40) color = '#a00211';
                        else if (percent < 75) color = '#ffc107';
                        else if (percent < 125) color = '#28a745';
                        else color = '#d63384';
                        return `<span style="color:${color};font-weight:600;">${percent.toFixed(0)}%</span>`;
                    }},
                ...(typeof channelPromoAnalyticsColumns === 'function' ? channelPromoAnalyticsColumns() : (typeof channelPromoPricingColumns === 'function' ? channelPromoPricingColumns() : [])),
                {
                    title: 'SPRICE', field: 'SPRICE', hozAlign: 'center', width: 92,
                    sorter: tabSortBlankLast(function(d) { if (tdIsParentRow(d)) return null; const v = tdDisplayedSprice(d); return v > 0 ? v : null; }),
                    editable: false,
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    headerTooltip: 'Not editable. The ON switch fills this column: Sprc Dil (Dil slab Target GROI with Diff, Std Prc as the maximum; no LMP rule, TopDawg has no LMP) or Std prc vs dil (Ship taken off). Turning one ON turns the other OFF. The server saves it at 4:30 AM and 8:30 PM IST and pushes it to TopDawg, which queues each price for review (1–24h). Blue triangle = S PRC ≠ Price. Brown = capped at Std Prc. Hover for every rule used.',
                    formatter: c => {
                        const rowData = c.getRow().getData();
                        if (tdIsParentRow(rowData)) return '';
                        const clrMark = window.chClr ? chClr.markHtml(rowData) : '';
                        const value = tdDisplayedSprice(rowData);
                        const status = rowData.SPRICE_STATUS || '';
                        const live = parseFloat(rowData['TD Price']) || 0;
                        const cap = window.SpriceLmpCap ? SpriceLmpCap.apply(rowData, value) : null;
                        const lmp = cap ? cap.lmp : (parseFloat(rowData.lmp_price || rowData.lmp || rowData.LMP) || 0);
                        let bg = '';
                        let tip = '';
                        if (status === 'pushing') { bg = 'background-color:#ffe5b4;'; tip = ' title="Pushing to TopDawg…"'; }
                        else if (status === 'pushed') { bg = 'background-color:#fff3cd;'; tip = ' title="Pushed — queued in TopDawg review"'; }
                        else if (status === 'failed') { bg = 'background-color:#f8d7da;'; tip = ' title="Push failed — see console / Laravel log"'; }
                        else if (status === 'applied' || value > 0) { bg = 'background-color:#d4edda;'; }
                        if (!(value > 0)) return clrMark;
                        // Clearance: the Clearance Target NROI% price, no cap marks. The red C follows the price.
                        if (window.chClr && chClr.isClearance(rowData)) {
                            const cBlue = (live > 0 && Math.round(value * 100) !== Math.round(live * 100))
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + value.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                                : '';
                            return `<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;"><strong${tip} style="${bg}padding:2px 6px;border-radius:3px;">$${value.toFixed(2)}</strong>${clrMark}${cBlue}</span>`;
                        }
                        const overLmp = cap ? cap.alert : (lmp > 0 && value + 0.0001 >= lmp);
                        const formatted = '$' + value.toFixed(2);
                        const priceHtml = overLmp
                            ? `<strong${tip} style="color:#dc3545;${bg}padding:2px 6px;border-radius:3px;">${formatted}</strong>`
                            : `<strong${tip} style="${bg}padding:2px 6px;border-radius:3px;">${formatted}</strong>`;
                        const redTri = overLmp
                            ? '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="Saved S PRC ≥ LMP $'
                                + Number(lmp).toFixed(2) + '"></i>'
                            : '';
                        // Cap mark (same rule as /amazon-tabulator-view), Sprc Dil only. TopDawg has no LMP, so only the brown Std Prc maximum applies.
                        let capTris = '';
                        if (tdSpriceRule() === 'dil' && window.chClr && typeof chClr.capFlags === 'function') {
                            const rawDil = tdDilRawSprice(rowData);
                            if (rawDil > 0) {
                                const flags = chClr.capFlags({ raw: rawDil, shown: value, lmp: 0, std: parseFloat(rowData.STANDARD_PRICE) || 0, sgroiAtLmp: null });
                                capTris = flags ? flags.stdTri : '';
                            }
                        }
                        const blueTri = (live > 0 && Math.round(value * 100) !== Math.round(live * 100))
                            ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                + value.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                            : '';
                        return `<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">${priceHtml}${clrMark}${redTri}${blueTri}${capTris}</span>`;
                    }
                },
                {
                    title: 'SGPFT%', field: 'SGPFT', hozAlign: 'center', width: 55,
                    headerTooltip: 'GPFT% at S PRC (no ship): ((S PRC × margin − LP) / S PRC) × 100.',
                    sorter: tabSortBlankLast(function(d) { return tdLiveSpriceMetrics(d).sgpft; }),
                    formatter: c => {
                        const v = tdLiveSpriceMetrics(c.getRow().getData()).sgpft;
                        if (v === null || v === undefined || v === '') return '<span class="text-muted">-</span>';
                        const percent = parseFloat(v);
                        if (isNaN(percent)) return '';
                        let color = '';
                        if (percent < 10) color = '#a00211';
                        else if (percent < 15) color = '#ffc107';
                        else if (percent < 20) color = '#3591dc';
                        else if (percent <= 40) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color:${color};font-weight:600;">${percent.toFixed(0)}%</span>`;
                    }
                },
                {
                    title: 'SNPFT%', field: 'SNPFT', hozAlign: 'center', width: 55,
                    headerTooltip: 'TopDawg has no Ads% — SNPFT% = SGPFT%.',
                    sorter: tabSortBlankLast(function(d) { return tdLiveSpriceMetrics(d).sgpft; }),
                    formatter: c => {
                        const percent = tdLiveSpriceMetrics(c.getRow().getData()).sgpft;
                        if (percent === null || isNaN(percent)) return '<span class="text-muted">-</span>';
                        let color = '';
                        if (percent < 10) color = '#a00211';
                        else if (percent < 15) color = '#ffc107';
                        else if (percent < 20) color = '#3591dc';
                        else if (percent <= 40) color = '#28a745';
                        else color = '#e83e8c';
                        return `<span style="color:${color};font-weight:600;">${percent.toFixed(0)}%</span>`;
                    }
                },
                {
                    title: 'SROI%', field: 'SROI', hozAlign: 'center', width: 55,
                    tooltip: 'GROI % at SPRICE (same formula as GROI%, no ship)',
                    sorter: tabSortBlankLast(function(d) { return tdLiveSpriceMetrics(d).sroi; }),
                    formatter: c => {
                        const v = tdLiveSpriceMetrics(c.getRow().getData()).sroi;
                        if (v === null || v === undefined || v === '') return '<span class="text-muted">-</span>';
                        const percent = parseFloat(v);
                        if (isNaN(percent)) return '';
                        let color = '';
                        if (percent < 40) color = '#a00211';
                        else if (percent < 75) color = '#ffc107';
                        else if (percent < 125) color = '#28a745';
                        else color = '#d63384';
                        return `<span style="color:${color};font-weight:600;">${percent.toFixed(0)}%</span>`;
                    }
                },
                {
                    title: 'SNROI%', field: 'SNROI', hozAlign: 'center', width: 55,
                    headerTooltip: 'TopDawg has no Ads% — SNROI% = SROI%.',
                    sorter: tabSortBlankLast(function(d) { return tdLiveSpriceMetrics(d).sroi; }),
                    formatter: c => {
                        const percent = tdLiveSpriceMetrics(c.getRow().getData()).sroi;
                        if (percent === null || isNaN(percent)) return '<span class="text-muted">-</span>';
                        let color = '';
                        if (percent < 40) color = '#a00211';
                        else if (percent < 75) color = '#ffc107';
                        else if (percent < 125) color = '#28a745';
                        else color = '#d63384';
                        return `<span style="color:${color};font-weight:600;">${percent.toFixed(0)}%</span>`;
                    }
                },
                { title: 'Profit', field: 'Profit', hozAlign: 'center', width: 70, sorter: 'number', visible: false,
                    formatter: c => {
                        const v = parseFloat(c.getValue()) || 0;
                        const color = v >= 0 ? '#28a745' : '#a00211';
                        return `<span style="color:${color};font-weight:600;">$${v.toFixed(2)}</span>`;
                    }},
                { title: 'LP', field: 'LP_productmaster', hozAlign: 'center', width: 60, sorter: 'number', visible: false,
                    formatter: c => '$' + (parseFloat(c.getValue()) || 0).toFixed(2) },
                { title: 'Ship', field: 'Ship_productmaster', hozAlign: 'center', width: 60, sorter: 'number', visible: false,
                    formatter: c => '$' + (parseFloat(c.getValue()) || 0).toFixed(2) },
                { title: 'TDID', field: 'TDID', width: 120, visible: false },
                { title: 'State', field: 'listing_state', width: 70, visible: false },
            ],
            ajaxResponse: function(url, params, response) {
                const rows = Array.isArray(response) ? response : (response.data || []);
                allTableData = rows;
                if (window.ParentExpand) ParentExpand.captureDataset(rows);
                return rows;
            },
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
                    setTimeout(function() {
                        applyTdColumnVisibilityMap(tdColumnVisibilityMap);
                        tdBuildColumnDropdown(tdColumnVisibilityMap);
                    }, 800);
                    return;
                }
                allTableData = data;
                if (window.ParentExpand) ParentExpand.captureDataset(data);
            }
            setTimeout(function() {
                applyTdColumnVisibilityMap(tdColumnVisibilityMap);
                tdBuildColumnDropdown(tdColumnVisibilityMap);
            }, 800);
            setTimeout(function() {
                applyFilters();
                updateSummary();
            }, 100);
        });
        table.on('renderComplete', function() {
            setTimeout(updateSummary, 100);
        });
        table.on('dataFiltered', updateSummary);

        // ─── Column visibility ───────────────────────────────────────────
        // Persists in the shared `channel_tabulator_column_settings` DB table
        // (same store eBay1/eBay2/eBay3/Amazon/mfrg use) via the shared
        // /tabulator-column-visibility endpoint. The `channel` param is what
        // makes the row unique — every page that uses this endpoint owns one
        // channel string and one row in the table.
        const TD_TABULATOR_COLUMN_CHANNEL = 'topdawg_tabulator';
        const TD_TABULATOR_COLUMN_VISIBILITY_URL = '{{ url('/tabulator-column-visibility') }}';
        const TD_COLUMN_VIS_KEY = 'topdawg_tabulator_col_vis_v1';
        let tdColumnVisibilityMap = {};

        function tdColumnField(col) {
            if (!col) return '';
            const def = (typeof col.getDefinition === 'function') ? (col.getDefinition() || {}) : {};
            return def.field || (typeof col.getField === 'function' ? col.getField() : '') || '';
        }
        function tdVisibilityIsOn(v) {
            return v === true || v === 1 || v === '1' || v === 'true';
        }
        function readTdColumnVisibilityLocal() {
            try {
                const raw = localStorage.getItem(TD_COLUMN_VIS_KEY);
                const parsed = raw ? JSON.parse(raw) : {};
                return (parsed && typeof parsed === 'object') ? parsed : {};
            } catch (e) {
                return {};
            }
        }
        function writeTdColumnVisibilityLocal(map) {
            try { localStorage.setItem(TD_COLUMN_VIS_KEY, JSON.stringify(map || {})); } catch (e) {}
        }
        function applyTdColumnVisibilityMap(map) {
            if (!table || !map || typeof map !== 'object') return;
            tdColumnVisibilityMap = map;
            table.getColumns().forEach(function(col) {
                const field = tdColumnField(col);
                if (!field || field === '_select') return;
                if (!Object.prototype.hasOwnProperty.call(map, field)) return;
                if (tdVisibilityIsOn(map[field])) col.show();
                else col.hide();
            });
        }
        function collectTdColumnVisibility() {
            const visibility = {};
            if (!table) return visibility;
            table.getColumns().forEach(function(col) {
                const field = tdColumnField(col);
                if (!field || field === '_select') return;
                visibility[field] = !!col.isVisible();
            });
            return visibility;
        }

        function tdBuildColumnDropdown(savedVisibility) {
            if (window.AnalyticsColVis) {
                window.AnalyticsColVis.install({
                    getTable: function() { return table; },
                    menuId: 'column-dropdown-menu',
                    storageKey: 'topdawg_col_cats_v1',
                    skipFields: ['_select'],
                    onSave: function() {
                        if (typeof tdSaveColumnVisibilityToServer === 'function') tdSaveColumnVisibilityToServer();
                    }
                });
                window.AnalyticsColVis.rebuild(savedVisibility || tdColumnVisibilityMap || null);
                return;
            }
            let html = '';
            const map = (savedVisibility && typeof savedVisibility === 'object')
                ? savedVisibility
                : tdColumnVisibilityMap;
            table.getColumns().forEach(col => {
                const field = tdColumnField(col);
                const title = col.getDefinition().title;
                if (field && field !== '_select' && title) {
                    const safeLabel = String(title).replace(/<[^>]*>/g, '').trim() || field;
                    const isVisible = Object.prototype.hasOwnProperty.call(map, field)
                        ? tdVisibilityIsOn(map[field])
                        : col.isVisible();
                    html += `<li class="dropdown-item"><label style="cursor:pointer;display:flex;align-items:center;gap:8px;">
                        <input type="checkbox" class="td-column-toggle" data-field="${field}" ${isVisible ? 'checked' : ''}>
                        ${safeLabel}
                    </label></li>`;
                }
            });
            $('#column-dropdown-menu').html(html);
        }

        function tdSaveColumnVisibilityToServer() {
            const visibility = collectTdColumnVisibility();
            tdColumnVisibilityMap = visibility;
            writeTdColumnVisibilityLocal(visibility);
            fetch(TD_TABULATOR_COLUMN_VISIBILITY_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    channel: TD_TABULATOR_COLUMN_CHANNEL,
                    visibility: visibility
                })
            }).catch(err => console.error('Error saving TopDawg column visibility:', err));
        }

        function tdApplyColumnVisibilityFromServer() {
            const localMap = readTdColumnVisibilityLocal();
            if (localMap && Object.keys(localMap).length) {
                applyTdColumnVisibilityMap(localMap);
                tdBuildColumnDropdown(localMap);
            }
            fetch(TD_TABULATOR_COLUMN_VISIBILITY_URL + '?channel=' + encodeURIComponent(TD_TABULATOR_COLUMN_CHANNEL), {
                method: 'GET',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(r => r.json())
            .then(savedVisibility => {
                if (savedVisibility && typeof savedVisibility === 'object' && Object.keys(savedVisibility).length > 0) {
                    const merged = Object.assign({}, localMap, savedVisibility);
                    applyTdColumnVisibilityMap(merged);
                    writeTdColumnVisibilityLocal(merged);
                    tdBuildColumnDropdown(merged);
                }
            })
            .catch(err => console.error('Error loading TopDawg column visibility:', err));
        }

        table.on('tableBuilt', function() {
            tdBuildColumnDropdown();
            tdApplyColumnVisibilityFromServer();
        });

        // Std Diff follows the row when Std Prc or the Price changes.
        table.on('rowUpdated', function(row) {
            try {
                const c = row.getCell('std_prc_diff');
                if (!c) return;
                const el = c.getElement();
                el.innerHTML = tdRenderStdPrcDiff(el, row.getData());
            } catch (e) { /* ignore */ }
        });

        // Per-column checkbox toggle — save instantly after every change.
        document.getElementById('column-dropdown-menu').addEventListener('change', function(e) {
            if (e.target.classList.contains('td-column-toggle')) {
                const col = table.getColumn(e.target.dataset.field);
                if (col) {
                    e.target.checked ? col.show() : col.hide();
                    tdSaveColumnVisibilityToServer();
                }
            }
        });

        // "Show All" — un-hide every data column and persist.
        document.getElementById('show-all-columns-btn').addEventListener('click', function() {
            table.getColumns().forEach(col => {
                if (col.getField() && col.getField() !== '_select') col.show();
            });
            tdSaveColumnVisibilityToServer();
            tdBuildColumnDropdown(tdColumnVisibilityMap);
        });

        // Inline SPRICE edit — same UX as /purchasing-power-pricing. Live-recompute
        // SGPFT / SROI from the new SPRICE (LP only — no ship, same as sales-dashboard),
        // then auto-save via the existing
        // /topdawg-save-sprice endpoint. Empty value → null (clear SPRICE).
        table.on('cellEdited', function(cell) {
            const field = cell.getField();
            const row = cell.getRow();
            const d = row.getData();
            const value = cell.getValue();

            if (field === 'STANDARD_PRICE') {
                const sku = d['(Child) sku'] || d.sku || d.SKU;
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
                        applyTdStandardPriceToLinkedRows(sku, saved, response.applied_skus);
                        const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                        tdShowToast(n > 1
                            ? ('Std Prc saved for ' + n + ' linked SKUs')
                            : 'Std Prc saved', 'success');
                    },
                    error: function() {
                        tdShowToast('Failed to save Std Prc', 'error');
                    }
                });
                return;
            }

            // SPRICE is not editable — auto-saved from Sprc Dil (same as TikTok).
        });

        $('#inventory-filter, #nrl-filter, #gpft-filter, #groi-filter, #nroi-filter, #npft-filter, #dil-filter, #sold-filter, #l30-trend-filter, #pl30-trend-filter').on('change', function() {
            // Keep badge "active-filter" styling in sync when the Sold dropdown changes
            // directly (not via badge click). Other handlers call setActiveBadges() themselves.
            setActiveBadges();
            applyFilters();
        });
        $('#sku-search, #parent-search').on('keyup input', function(e) {
            if (e.type === 'keyup' && e.key === 'Enter') {
                e.preventDefault();
            }
            applyFilters();
        });
        $('#td-search-btn').on('click', function() {
            applyFilters();
        });

        // Sold badges just toggle the #sold-filter dropdown so the dropdown stays the
        // single source of truth (mirrors Amazon tabulator). Click again to clear.
        $('#zero-sold-badge').on('click', function() {
            const next = $('#sold-filter').val() === 'zero' ? 'all' : 'zero';
            $('#sold-filter').val(next);
            setActiveBadges();
            applyFilters();
        });
        $('#more-sold-badge').on('click', function() {
            const next = $('#sold-filter').val() === 'sold' ? 'all' : 'sold';
            $('#sold-filter').val(next);
            setActiveBadges();
            applyFilters();
        });
        $('#missing-badge').on('click', function() { missingFilter = !missingFilter; applyFilters(); });

        $('#export-btn').on('click', () => table.download('csv', 'topdawg_pricing.csv'));

        // ─── Pricing-mode toggles ─────────────────────────────────────────
        $('#discount-type-select').on('change', function() { tdSyncDiscountInputUi(); });

        // Prc Mode dropdown (same as /amazon-tabulator-view). Switching modes keeps the
        // selection; "Cancel" turns the mode off and clears the selected SKUs.
        $(document).on('click', '#td-price-pct-dropdown a[data-mode]', function(e) {
            e.preventDefault();
            const mode = $(this).data('mode');
            tdDecreaseModeActive = (mode === 'decrease');
            tdIncreaseModeActive = (mode === 'increase');
            tdSamePriceModeActive = (mode === 'same');
            tdTargetSnroiModeActive = (mode === 'target_snroi');
            tdTargetSgroiModeActive = (mode === 'target_sgroi');
            if (mode === 'cancel') tdSelectedSkus.clear();
            $('#discount-percentage-input').val('');
            tdShowSelectColumn(true);
            tdUpdateSelectedCount();
            tdSyncPriceModeUi();
            tdSyncDiscountInputUi();
        });

        // ─── Selection handlers ───────────────────────────────────────────
        // Select-all is scoped to the *current pagination page* (not the entire
        // filtered set). SKUs that were selected on other pages stay selected,
        // so you can page-by-page accumulate a selection without losing rows
        // when you move forward / backward.
        $(document).on('change', '#td-select-all', function() {
            const checked = $(this).prop('checked');
            const rows = tdGetCurrentPageRows();
            rows.forEach(r => {
                const sku = String(r.getData()['(Child) sku'] || '');
                if (!sku) return;
                if (checked) tdSelectedSkus.add(sku); else tdSelectedSkus.delete(sku);
            });
            $('.td-sku-chk').each(function() {
                const sku = String($(this).attr('data-sku'));
                $(this).prop('checked', tdSelectedSkus.has(sku));
            });
            tdUpdateSelectedCount();
            tdUpdateSelectAllHeaderCheckbox();
        });

        $(document).on('change', '.td-sku-chk', function() {
            const sku = String($(this).attr('data-sku'));
            if (!sku) return;
            if ($(this).prop('checked')) tdSelectedSkus.add(sku); else tdSelectedSkus.delete(sku);
            tdUpdateSelectedCount();
            tdUpdateSelectAllHeaderCheckbox();
        });

        // ─── Apply / Clear handlers ───────────────────────────────────────
        $('#apply-discount-btn').on('click', tdApplyDiscount);
        $('#discount-percentage-input').on('keypress', function(e) {
            if (e.which === 13) tdApplyDiscount();
        });
        // Prc Mode menu: Clear SPRICE. With SKUs ticked it clears them (same as the Clear SPRICE button); otherwise it shows the checkbox column so SKUs can be ticked.
        $(document).on('click', '#menu-clear-sprice-btn', function(e) {
            e.preventDefault();
            if (tdSelectedSkus.size > 0) {
                $('#clear-sprice-btn').first().trigger('click');
                return;
            }
            try { const selCol = table.getColumn('_select'); if (selCol) selCol.show(); } catch (err) { /* column always visible */ }
            const clrMsg = 'Select SKUs, then click Clear SPRICE';
            if (typeof tdShowToast === 'function') tdShowToast(clrMsg, 'info'); else if (window.toastr) toastr.info(clrMsg); else alert(clrMsg);
        });

        $('#clear-sprice-btn, #clear-sprice-selected-btn').on('click', tdClearSpriceForSelected);
        $('#td-resume-rules-btn').on('click', function(e) {
            e.preventDefault();
            tdShowSelectColumn(true);
            const items = allTableData.filter(d => d.SPRICE_CLEARED && tdSelectedSkus.has(String(d['(Child) sku'])))
                .map(d => ({ sku: String(d['(Child) sku']) }));
            if (!items.length) return tdShowToast('Select cleared SKUs first', 'warning');
            if (confirm(`Resume automatic pricing and scheduled pushes for ${items.length} SKU(s)?`)) {
                tdSaveSpriceUpdates(items, true);
            }
        });

        table.on('renderComplete', tdUpdateSelectAllHeaderCheckbox);

        // ---- Edit B/S Links (double-click on Links cell) ----
        let tdEditLinksRow = null;
        window.openTdEditLinksModal = function(row) {
            if (!row) return;
            tdEditLinksRow = row;
            const d = row.getData();
            $('#tdEditLinksSku').val(d['(Child) sku']);
            $('#tdEditLinksSkuDisplay').text(d['(Child) sku']);
            $('#tdEditSellerLink').val(d['S Link'] || '');
            $('#tdEditBuyerLink').val(d['B Link'] || '');
            $('#tdEditLinksError').hide().text('');
            new bootstrap.Modal(document.getElementById('tdEditLinksModal')).show();
        };

        function tdNotify(msg, type) {
            if (window.toastr) { toastr[type === 'error' ? 'error' : 'success'](msg); return; }
            let c = document.getElementById('tdToastContainer');
            if (!c) {
                c = document.createElement('div');
                c.id = 'tdToastContainer';
                c.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;';
                document.body.appendChild(c);
            }
            const t = document.createElement('div');
            t.style.cssText = 'min-width:220px;max-width:340px;color:#fff;background:' + (type === 'error' ? '#dc3545' : '#198754') + ';padding:12px 16px;border-radius:6px;box-shadow:0 4px 12px rgba(0,0,0,0.18);font-size:14px;opacity:0;transition:opacity .25s ease;';
            t.textContent = msg;
            c.appendChild(t);
            requestAnimationFrame(function() { t.style.opacity = '1'; });
            setTimeout(function() { t.style.opacity = '0'; setTimeout(function() { t.remove(); }, 300); }, 2600);
        }

        $(document).on('click', '#tdSaveLinksBtn', function() {
            const sku = $('#tdEditLinksSku').val();
            const sellerLink = $('#tdEditSellerLink').val().trim();
            const buyerLink = $('#tdEditBuyerLink').val().trim();
            const $err = $('#tdEditLinksError');
            $err.hide().text('');
            const $btn = $(this).prop('disabled', true);
            $.ajax({
                url: '{{ url("/topdawg-save-links") }}',
                method: 'POST',
                data: { sku: sku, seller_link: sellerLink, buyer_link: buyerLink, _token: '{{ csrf_token() }}' },
                success: function(res) {
                    if (tdEditLinksRow) {
                        tdEditLinksRow.update({ 'S Link': res.seller_link || '', 'B Link': res.buyer_link || '' })
                            .then(function() { tdEditLinksRow.reformat(); })
                            .catch(function() { tdEditLinksRow.reformat(); });
                    }
                    tdNotify(sku + ': links saved', 'success');
                    bootstrap.Modal.getInstance(document.getElementById('tdEditLinksModal'))?.hide();
                },
                error: function(xhr) {
                    const msg = xhr.responseJSON?.message || 'Failed to save links.';
                    $err.text(msg).show();
                },
                complete: function() { $btn.prop('disabled', false); }
            });
        });
    });
</script>
@endsection
