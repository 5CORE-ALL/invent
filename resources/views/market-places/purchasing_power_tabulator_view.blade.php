@extends('layouts.vertical', ['title' => 'Purchasing Power - Analytics', 'sidenav' => 'condensed'])

@section('css')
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
        .tabulator .tabulator-header .tabulator-col { height: 80px !important; }
        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title { padding-right: 0px !important; }
        .tabulator-paginator label { margin-right: 5px; }
        #pp-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; }
        #pp-toolbar .form-select,
        #pp-toolbar .form-control { height: 31px; font-size: 12px; }
        #pp-toolbar .form-select { flex: 0 0 auto; width: auto; }
        #pp-toolbar .btn {
            flex: 0 0 auto; height: 31px; padding: .2rem .45rem; white-space: nowrap;
            display: inline-flex; align-items: center; gap: .25rem;
        }
        #pp-toolbar #parent-search,
        #pp-toolbar #sku-search { flex: 1 1 140px; min-width: 110px; max-width: 220px; width: auto; }
        /* Bootstrap's .d-flex is !important, so the wrapper needs !important too or it shrinks the cards to their content. */
        #pp-toolbar #summary-stats,
        #pp-toolbar #summary-stats > .d-flex { display: contents !important; }
        /* Cards take the whole toolbar row (4 equal cards), kept below the filters as before. */
        #pp-toolbar #analytics-cards { order: 0; flex: 0 0 100%; width: 100%; }
        .pp-sprice-amz-lbl {
            color: #fd7e14;
            font-weight: 800;
            font-size: 10px;
            line-height: 1;
            margin-left: 3px;
            cursor: help;
        }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'purchasing_power'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'purchasing_power'])
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Purchasing Power - Analytics',
        'sub_title'  => '',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div id="pp-toolbar">
                    <select id="inventory-filter" class="form-select form-select-sm" title="Inventory">
                        <option value="all">INV</option>
                        <option value="zero">0</option>
                        <option value="more" selected>&gt; 0</option>
                    </select>

                    <select id="sold-filter" class="form-select form-select-sm" title="Filter by sold (L30) quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>

                    <select id="gpft-filter" class="form-select form-select-sm" title="GPFT%">
                        <option value="all">GPFT%</option>
                        <option value="negative">Negative</option>
                        <option value="0-10">0-10%</option>
                        <option value="10-20">10-20%</option>
                        <option value="20-30">20-30%</option>
                        <option value="30-40">30-40%</option>
                        <option value="40-50">40-50%</option>
                        <option value="50plus">Above 50%</option>
                    </select>
                    <select id="cvr-filter" class="form-select form-select-sm" title="CVR = PP L30 ÷ OV L30">
                        <option value="all">CVR%</option>
                        <option value="0-0">0%</option>
                        <option value="0-3">0-3%</option>
                        <option value="3-7">3-7%</option>
                        <option value="7-13">7-13%</option>
                        <option value="13plus">13%+</option>
                    </select>

                    <select id="roi-filter" class="form-select form-select-sm" title="ROI%">
                        <option value="all">ROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-75">40–75%</option>
                        <option value="75-125">75–125%</option>
                        <option value="gt125">125%+</option>
                    </select>

                    <select id="l30-trend-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;"
                        title="PP L30 arrow: Up = PP L30 &gt; PP L60 Sold, Down = PP L30 &lt; PP L60 Sold, Equal = same">
                        <option value="all" selected>PP L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>
                    <select id="pl30-trend-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;"
                        title="PPP L30 arrow: Up = PPP L30 &gt; PP L30, Down = PPP L30 &lt; PP L30, Equal = same">
                        <option value="all" selected>PPP L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>
                    <select id="nroi-filter" class="form-select form-select-sm" title="NROI% — same bands as the NROI% colours">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>
                    <select id="npft-filter" class="form-select form-select-sm" title="NPFT% — same bands as the NPFT% colours">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>

                    <select id="dil-filter" class="form-select form-select-sm" title="DIL%">
                        <option value="all">DIL%</option>
                        <option value="red">Red (&lt;25%)</option>
                        <option value="green">Green (25-50%)</option>
                        <option value="pink">Pink (50%+)</option>
                    </select>

                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" aria-expanded="false"
                            title="Columns" aria-label="Columns">
                            <i class="fa fa-table-columns"></i>
                        </button>
                        <ul class="dropdown-menu" id="column-dropdown-menu"
                            style="max-height: 400px; overflow-y: auto;"></ul>
                    </div>
                    <button id="show-all-columns-btn" class="btn btn-sm btn-outline-secondary" title="Show All" aria-label="Show All">
                        <i class="fa fa-eye"></i>
                    </button>
                    <button id="export-btn" class="btn btn-sm btn-info" title="Export CSV" aria-label="Export CSV">
                        <i class="fas fa-file-excel"></i>
                    </button>
                    {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view) --}}
                    <div class="btn-group">
                        <button type="button" id="pp-price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                            <i class="fas fa-percent"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" id="pp-price-pct-dropdown">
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
                    <button type="button" id="sugg-amz-prc-btn" class="btn btn-sm btn-info" title="Sugg Amz Prc: set S PRC to the Amazon price for the ticked SKUs (use the left checkbox column)" aria-label="Sugg Amz Prc"><i class="fas fa-copy"></i> Sugg Amz Prc</button>
                    <button type="button" id="pp-clear-sprice-top-btn" class="btn btn-sm btn-danger" title="Clear SPRICE for selected SKUs (use the left checkbox column)" aria-label="Clear SPRICE"><i class="fas fa-eraser"></i></button>
                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'purchasing_power'])
                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'purchasing_power'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'purchasing_power', 'amzRuleMode' => 'dec'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'purchasing_power', 'amzRuleMode' => 'inc'])
                    <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Search Parent..." title="Search Parent">
                    <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search SKU..." title="Search SKU">

                <div id="summary-stats" title="Summary ({{ $ppPercentage }}% Margin)">
                    <h6 class="mb-0">Summary ({{ $ppPercentage }}% Margin)</h6>
                    <div class="d-flex flex-wrap gap-2">
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales & Profit">
                                <span class="badge bg-success fs-6 p-2" id="total-pft-amt-badge" style="color:black;font-weight:bold;display:none;">Total PFT: $0</span>
                                <span class="badge bg-primary fs-6 p-2" id="total-sales-amt-badge" style="color:black;font-weight:bold;" title="Last 30 days actual order revenue — same MCM OR11 lines as /purchasing-power-sales L30 Sales.">Total Sales: $0</span>
                                <span class="badge fs-6 p-2" id="gpft-pct-badge"
                                      style="background:#6f42c1;color:#fff;font-weight:bold;"
                                      title="Weighted Gross Profit %: (Σ Profit ÷ Σ Sales L30) × 100. Matches /all-marketplace-master Gprofit% formula and /purchasing-power-sales GPFT % (rev) badge.">GPFT: 0%</span>
                                <span class="badge bg-secondary fs-6 p-2" id="roi-percent-badge" style="color:white;font-weight:bold;" title="Weighted GROI% = (Σ Profit ÷ Σ COGS) × 100.">GROI: 0%</span>
                                <span class="badge bg-info fs-6 p-2" id="total-cogs-badge" style="color:black;font-weight:bold;display:none;">COGS: $0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Rows & Sold">
                                <span class="badge fs-6 p-2" id="pp-rows-badge"
                                    style="background-color:#343a40;color:#fff;font-weight:700;"
                                    title="Rows shown (SKUs, parent rows excluded). When a filter is on it reads shown / total.">Rows: 0</span>
                                <span class="badge bg-danger fs-6 p-2" id="zero-sold-count-badge" style="color:white;font-weight:bold;cursor:pointer;" title="Click to filter 0 sold">0 Sold: 0</span>
                                <span class="badge fs-6 p-2" id="more-sold-count-badge" style="background-color:#28a745;color:white;font-weight:bold;cursor:pointer;">&gt; 0 Sold</span>
                                <span class="badge bg-warning fs-6 p-2" id="avg-dil-badge" style="color:black;font-weight:bold;display:none;">DIL%: 0%</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'purchasingpower'])
                            </x-analytics-card>
                            <x-analytics-card title="Amazon Comparison">
                                <span class="badge bg-danger fs-6 p-2" id="less-amz-badge" style="color:white;font-weight:bold;cursor:pointer;">&lt; Amz</span>
                                <span class="badge fs-6 p-2" id="more-amz-badge" style="background-color:#28a745;color:white;font-weight:bold;cursor:pointer;">&gt; Amz</span>
                                <span class="badge fs-6 p-2" id="pp-amz-cap-badge"
                                    style="background-color:#fd7e14;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Amz: Dil S PRC was below A Price and was raised to Amz. Click to filter. Click again to clear."
                                    aria-label="S PRC raised to Amazon">Amz 0</span>
                            </x-analytics-card>
                            <x-analytics-card title="Price & LMP Alerts">
                                <span class="badge fs-6 p-2" id="pp-blue-triangle-badge"
                                    style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Blue triangle: S PRC ≠ Price. Click to show only those rows. Click again to clear.">
                                    <i class="fas fa-exclamation-triangle"></i> 0</span>
                                <span class="badge fs-6 p-2" id="pp-clearance-badge"
                                    style="background-color:#dc3545;color:#fff;font-weight:700;cursor:pointer;"
                                    title="C = Clearance SKUs (Inv days clearance = YES). Click to filter. Click again to clear."
                                    aria-label="Clearance SKUs">C 0</span>
                                @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'purchasingpower-price-gt-lmp-badge', 'pglChannelKey' => 'purchasingpower', 'pglPriceField' => 'PP Price'])
                                @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'purchasingpower-price-lt80-lmp-badge', 'pltChannelKey' => 'purchasingpower', 'pltPriceField' => 'PP Price'])
                                <x-analytics-push-price />
                            </x-analytics-card>
                        </div>
                    </div>
                </div>
                </div>
            </div>

            <div class="card-body" style="padding:0;">
                {{-- Prc Mode apply bar (hidden until a mode is picked) --}}
                <div id="pp-prc-bar" class="d-none p-2 bg-light border-bottom">
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <span id="pp-prc-type-block" class="d-flex align-items-center gap-2">
                            <label class="mb-0 fw-bold" for="pp-prc-type-select">Type:</label>
                            <select id="pp-prc-type-select" class="form-select form-select-sm" style="width: 130px;">
                                <option value="percentage">Percent (%)</option>
                                <option value="value">Value ($)</option>
                            </select>
                        </span>
                        <label class="mb-0 fw-bold" id="pp-prc-label" for="pp-prc-input">Value:</label>
                        <input type="number" id="pp-prc-input" class="form-control form-control-sm"
                               placeholder="Enter percentage" step="0.01" min="0" style="width: 170px;">
                        <button type="button" id="pp-prc-apply-btn" class="btn btn-sm btn-primary">
                            <i class="fas fa-check"></i> Apply
                        </button>
                        <span id="pp-prc-selected-count" class="text-muted ms-2">(0 SKUs selected)</span>
                    </div>
                </div>
                <div id="discount-input-container" class="p-2 bg-light border-bottom" style="display:none;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span id="selected-skus-count" class="fw-bold"></span>
                        <button id="clear-sprice-btn" class="btn btn-danger btn-sm">
                            <i class="fas fa-eraser"></i> Clear SPRICE
                        </button>
                    </div>
                </div>
                <div id="pp-table-wrapper" style="height:calc(100vh - 150px);display:flex;flex-direction:column;">
                    <div id="pp-table" style="flex:1;"></div>
                </div>
            </div>
        </div>
    </div>

    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'purchasing_power'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'purchasing_power'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'purchasing_power', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'purchasing_power', 'amzRuleMode' => 'inc'])
@endsection

@section('script-bottom')
    @include('partials.lazy-chart-js')
<script>
    // S PRC is saved + pushed by the server (purchasing-power:sprc-dil-auto-push). The page only shows it.
    window.CH_STD_SERVER_OWNED = true;
    // The SNROI% column here is (S PRC x take-home - Ship BB - LP) / LP with no Ads%, so the SNROI Cap judges the same number.
    window.CH_PROMO_ADS_FN = function() { return 0; };
    // A clearance SKU is priced only from the Clearance Target NROI% (Sprc Dil modal, last row), in both modes; the cell shows the price and a red C.
    window.CH_CLEARANCE_KEEPS_RULES = true;
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'purchasing_power'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'purchasing_power'])
    @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
    @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'purchasing_power', 'temuRuleLiveLabel' => 'PP Price'])
    const COLUMN_VIS_KEY = "pp_tabulator_column_visibility";
    let table = null;
    let allTableData = [];
    let selectedSkus = new Set();
    const PP_MARGIN = {{ $ppPercentage }} / 100;
    // Prc Mode (Amazon style dropdown): only one is true at a time
    let decreaseModeActive = false;
    let increaseModeActive = false;
    let samePriceModeActive = false;
    let targetSnroiModeActive = false; // S PRC set so SNROI% = typed target
    let targetSgroiModeActive = false; // S PRC set so SGROI% = typed target

    /**
     * Prc Mode target: exact S PRC (to the cent) that makes SGROI% or SNROI% equal the target.
     * Inverts this page's S columns (take-home PP_MARGIN, Ship BB, no Ads%, so SNROI% = SGROI%):
     *   SGROI% = (S x margin - Ship - LP) / LP x 100  =>  S = (LP x (1 + T/100) + Ship) / margin
     * Returns 0 when LP <= 0, the target is not finite or margin <= 0.
     */
    function ppPriceForTarget(d, targetPct) {
        const t = parseFloat(targetPct);
        const lp = parseFloat(d && (d.LP_productmaster != null ? d.LP_productmaster : d.lp)) || 0;
        if (!isFinite(t) || !(lp > 0)) return 0;
        const ship = parseFloat(d && d.Ship_productmaster) || 0;
        const margin = PP_MARGIN > 0 ? PP_MARGIN : 0.65;
        const price = (lp * (1 + t / 100) + ship) / margin;
        return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
    }
    /** Retail rounding for Decrease / Increase: < 20.99 as is; else ceil(price) - 0.01 (or ceil - 0.51 when that equals the current price). */
    function ppRetailRound(price, current) {
        price = Math.max(0.01, parseFloat(price) || 0);
        if (price < 20.99) return +price.toFixed(2);
        let r = Math.ceil(price) - 0.01;
        if (Math.abs(r - (parseFloat(current) || 0)) < 0.005) r = Math.ceil(price) - 0.51;
        return +Math.max(0.01, r).toFixed(2);
    }

    /** Std Prc vs Amz/channel price: reduce / hold / increase → red / yellow / green. */
    function ppStdPrcChangeDotMeta(stdPrc, comparePrice) {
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

    function ppStdPrcChangeDotHtml(stdPrc, comparePrice) {
        const meta = ppStdPrcChangeDotMeta(stdPrc, comparePrice);
        if (!meta) return '';
        return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
            'background:' + meta.color + ';flex-shrink:0;" title="' + meta.title + ' — Std Prc (shared with Amazon)"></span>';
    }

    function applyPpStandardPriceToLinkedRows(sku, std, appliedSkus) {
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
            const rowSku = String(d['(Child) sku'] || d.sku || d.SKU || '').trim();
            if (!rowSku) return;
            const rowKey = rowSku.toUpperCase();
            const linked = Array.isArray(d.linked_lmp_skus) ? d.linked_lmp_skus : [];
            const inGroup = appliedSet.has(rowKey)
                || linked.some(function(s) { return String(s || '').trim().toUpperCase() === target; })
                || (target && rowKey === target);
            if (!inGroup) return;
            r.update({ STANDARD_PRICE: std, standard_price: std });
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
        applyPpStandardPriceToLinkedRows(sku, saved, detail.applied_skus);
    });

    function showToast(message, type = 'info') {
        const toastContainer = document.querySelector('.toast-container');
        if (!toastContainer) return;
        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-white bg-${type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info'} border-0`;
        toast.setAttribute('role', 'alert');
        toast.innerHTML = `<div class="d-flex"><div class="toast-body">${message}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>`;
        toastContainer.appendChild(toast);
        const bsToast = new bootstrap.Toast(toast);
        bsToast.show();
        toast.addEventListener('hidden.bs.toast', () => toast.remove());
    }

    $(document).ready(function() {

        $(document).on('change', '#select-all-checkbox', function() {
            const isChecked = $(this).prop('checked');
            table.getData('active').filter(r => !(r.Parent && r.Parent.startsWith('PARENT'))).forEach(r => {
                isChecked ? selectedSkus.add(r['(Child) sku']) : selectedSkus.delete(r['(Child) sku']);
            });
            $('.sku-select-checkbox').each(function() { $(this).prop('checked', selectedSkus.has($(this).data('sku'))); });
            updateSelectedCount();
        });

        $(document).on('change', '.sku-select-checkbox', function() {
            const sku = $(this).data('sku');
            $(this).prop('checked') ? selectedSkus.add(sku) : selectedSkus.delete(sku);
            updateSelectedCount(); updateSelectAllCheckbox();
        });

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

        $('#clear-sprice-btn, #pp-clear-sprice-top-btn').on('click', function() { clearSpriceForSelected(); });

        // Sugg Amz Prc: S PRC = Amazon price for the ticked rows (same as /bestbuy-tabulator-view)
        $('#sugg-amz-prc-btn').on('click', function() {
            const $btn = $(this);
            if ($btn.prop('disabled')) return;
            if (selectedSkus.size === 0) { showToast('Tick the SKUs in the left checkbox column first, then click Sugg Amz Prc', 'error'); return; }
            const planned = [];
            let noAmz = 0;
            Array.from(selectedSkus).forEach(function(sku) {
                const found = table.searchRows('(Child) sku', '=', sku);
                const row = found && found.length ? found[0] : null;
                const d = row ? row.getData() : null;
                if (!d || ppIsParentRow(d)) { noAmz++; return; }
                const amz = parseFloat(d['A Price']) || 0;
                if (amz > 0) planned.push({ sku: sku, row: row, price: +amz.toFixed(2) }); else noAmz++;
            });
            if (!planned.length) { showToast('No Amz price found for the selected SKU(s)', 'warning'); return; }
            const origHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
            $.ajax({
                url: '/pp-save-sprice-batch',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { updates: planned.map(function(p) { return { sku: p.sku, sprice: p.price }; }) }
            }).done(function(resp) {
                if (!resp || resp.success === false) {
                    showToast((resp && (resp.message || resp.error)) || 'Error saving S PRC', 'error');
                    return;
                }
                planned.forEach(function(p) {
                    ppForgetClearedSprice(p.sku);
                    const m = ppSpriceMetrics(p.row.getData(), p.price);
                    const patch = (typeof chPromoSpricePatch === 'function')
                        ? chPromoSpricePatch(p.price)
                        : { SPRICE: p.price, sprice: p.price, has_custom_sprice: true };
                    p.row.update(Object.assign(patch, {
                        SGPFT: m.sgpft, SPFT: m.sgpft, SROI: m.sroi, SNROI: m.sroi, SGROI: m.sroi,
                        sprice_manual: true, SPRICE_STATUS: 'applied', push_status: 'applied'
                    }));
                    try { p.row.reformat(); } catch (e) { /* ignore */ }
                });
                showToast('Amz price applied to ' + planned.length + ' SKU(s)' + (noAmz ? ' (' + noAmz + ' had no Amz price or not found)' : ''), 'success');
                if (typeof updateSummary === 'function') { try { updateSummary(); } catch (e2) { /* ignore */ } }
            }).fail(function(xhr) {
                showToast('Error saving S PRC: ' + ((xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error)) || 'Unknown'), 'error');
            }).always(function() {
                $btn.prop('disabled', false).html(origHtml);
            });
        });

        let soldFilter = 'all';
        let lessAmzFilterActive = false, moreAmzFilterActive = false;
        let priceGtLmpFilterActive = false;
        let priceLt80LmpFilterActive = false;
        let blueTriangleFilterActive = false;
        let amzCapFilterActive = false;
        let clearanceFilterActive = false;

        function ppIsParentRow(d) {
            return !!(d && (d.is_parent_summary || d.is_parent || (d.Parent && String(d.Parent).toUpperCase().indexOf('PARENT') === 0)));
        }
        function isPpListed(rowData) {
            if (!rowData || ppIsParentRow(rowData)) return false;
            if (rowData.is_pp_inactive === true) return false;
            const price = parseFloat(rowData['PP Price']) || 0;
            if (price > 0) return true;
            if (typeof rowData.is_missing_pp !== 'undefined') {
                return rowData.is_missing_pp === false || rowData.is_missing_pp === 0 || rowData.is_missing_pp === 'false';
            }
            return false;
        }
        function isPpInactive(rowData) {
            if (!rowData) return false;
            if (rowData.is_pp_inactive === true) return true;
            const flag = String(rowData.live_inactive || rowData.listing_status || '').toLowerCase();
            return ['inactive', 'offline', 'ended', 'disabled'].indexOf(flag) !== -1;
        }
        function ppAmazonPrice(data) {
            return Math.round((Number(data && (data['A Price'] != null ? data['A Price'] : (data.a_price || data.amazon_price))) || 0) * 100) / 100;
        }
        // Set by the server job when the Amz rule raised S PRC to A Price (AMZ_CAPPED on the saved row).
        // Amz rule: S PRC is never below A Price. A saved S PRC under A Price (the server job has not caught up yet)
        // is shown as A Price with the Amz cap applied. The server saves the same value on its next run.
        function ppSavedSprice(data) {
            if (!data || ppIsParentRow(data)) return 0;
            if (typeof chPromoTableSprice === 'function') {
                const saved = Number(chPromoTableSprice(data)) || 0;
                if (saved > 0) return saved;
            }
            return parseFloat(data.SPRICE) || 0;
        }
        function ppSkuKey(sku) {
            return String(sku || '').trim().toUpperCase();
        }
        /** Clear SPRICE: the saved price is gone, so S PRC stays blank even for a Clearance (C) SKU. */
        function ppSpriceWasCleared(data) {
            if (!data || ppIsParentRow(data)) return false;
            const key = ppSkuKey(data['(Child) sku'] || data.sku || data.SKU);
            if (key && window.ppSpriceClearedSkus && window.ppSpriceClearedSkus.has(key)) return true;
            return String(data.SPRICE_STATUS || data.push_status || '').toLowerCase() === 'cleared';
        }
        function ppRememberClearedSprice(sku) {
            const key = ppSkuKey(sku);
            if (!key) return;
            (window.ppSpriceClearedSkus || (window.ppSpriceClearedSkus = new Set())).add(key);
        }
        function ppForgetClearedSprice(sku) {
            const key = ppSkuKey(sku);
            if (key && window.ppSpriceClearedSkus) window.ppSpriceClearedSkus.delete(key);
        }
        function ppHasAmzCap(data) {
            if (ppIsParentRow(data)) return false;
            if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) return false;
            const amz = ppAmazonPrice(data);
            const saved = ppSavedSprice(data);
            if (!(amz > 0) || !(saved > 0)) return false;
            // S PRC lower than A Price: the cap applies.
            if (saved < amz - 0.015) return true;
            // Server already raised it: flag set and S PRC = A Price.
            const flag = data && data.AMZ_CAPPED;
            return (flag === true || flag === 1 || flag === '1' || flag === 'true') && Math.abs(saved - amz) <= 0.015;
        }
        function ppDilOn() {
            return typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'dil';
        }
        /** Take-home % for the Dil price: the page's Purchasing Power margin. */
        function ppMarginOf() { return PP_MARGIN > 0 ? PP_MARGIN : 0.65; }
        /** Sprc Dil price before the A Price floor (no Std Prc maximum): Dil slab + Diff points. 0 when the rule gives none. */
        function ppDilRawSprice(data) {
            if (typeof ebayDilGroiMetaForRow !== 'function') return 0;
            const meta = ebayDilGroiMetaForRow(data);
            const n = meta ? Number(meta.rawSprc > 0 ? meta.rawSprc : meta.sprc) : 0;
            return n > 0 ? Math.round(n * 100) / 100 : 0;
        }
        /** Sprc Dil, no LMP (Purchasing Power has no LMP data) and no Std Prc maximum: the Dil price as is (the A Price floor runs after). */
        function ppCapDilSprice(data, raw) {
            const out = Math.round((parseFloat(raw) || 0) * 100) / 100;
            return out > 0 ? out : 0;
        }
        /** The rule price of the ON switch with the A Price floor (no Std max), live. 0 while rules load. */
        function ppLiveRuleSprice(data) {
            if (!data || ppIsParentRow(data)) return 0;
            // Cleared with Clear SPRICE: leave S PRC blank. Clearance (C) must not paint the NROI price back on.
            if (ppSpriceWasCleared(data)) return 0;
            try {
                // Clearance (Inv days clearance = YES): only the Clearance Target NROI% prices it, in either mode.
                // No slab, Diff, Std or A Price floor, same as the server.
                if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) {
                    return typeof window.ebayClearancePriceForRow === 'function' ? (Number(window.ebayClearancePriceForRow(data)) || 0) : 0;
                }
                // Both switches OFF: no rule prices anything, the saved S PRC stays as it is.
                if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'none') return 0;
                let out = 0;
                if (ppDilOn()) {
                    if (window._ebayDilRulesLoaded !== true) return 0;
                    const raw = ppDilRawSprice(data);
                    out = raw > 0 ? ppCapDilSprice(data, raw) : 0;
                } else {
                    if (window.__chStdSettled !== true) return 0;
                    out = (typeof window.chStdPriceForRow === 'function') ? (Number(window.chStdPriceForRow(data)) || 0) : 0;
                    out = out > 0 ? Math.round(out * 100) / 100 : 0;
                }
                if (!(out > 0)) return 0;
                const amz = ppAmazonPrice(data);
                return (amz > 0 && out < amz - 0.0001) ? amz : out;
            } catch (e) { /* rules not loaded yet */ }
            return 0;
        }
        window.ppLiveRuleSprice = ppLiveRuleSprice;
        /**
         * The LIVE rule price with its caps, like Amazon, so a switch or rule edit repaints at once. The server saves and pushes
         * the same price right after. Falls back to the saved S PRC (with the A Price floor) while the rules load.
         */
        function ppDisplayedSprice(data) {
            if (ppSpriceWasCleared(data)) return 0;
            // Set by hand with Prc Mode: the page shows the saved price, not the rule price, but never below A Price (the higher of the two).
            if (data && !ppIsParentRow(data) && data.sprice_manual && (parseFloat(data.SPRICE) || 0) > 0) return ppAmzFloor(data, parseFloat(data.SPRICE));
            const live = ppLiveRuleSprice(data);
            if (live > 0) return live;
            const saved = ppSavedSprice(data);
            if (!(saved > 0)) return 0;
            if (typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) return saved;
            const amz = ppAmazonPrice(data);
            return (amz > 0 && saved < amz - 0.015) ? amz : saved;
        }
        /** S PRC = the higher of the price and A Price (A Price when the price is lower). Clearance SKUs keep their own price. */
        function ppAmzFloor(data, price) {
            const p = Math.round((parseFloat(price) || 0) * 100) / 100;
            if (!(p > 0)) return p;
            if (data && typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data)) return p;
            const amz = ppAmazonPrice(data);
            return (amz > 0 && p + 0.0001 < amz) ? amz : p;
        }
        // Names the shared rule hover card uses (partials/temu-rule-hover, kind 'purchasing_power').
        function ppShownSprice(data) { return ppDisplayedSprice(data); }
        function ppAmzPrice(data) { return ppAmazonPrice(data); }
        /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
        function ppDiffCfgNow() {
            const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
            return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
        }
        /** Std Diff % = (Std Prc - PP Price) / PP Price x 100, same as /amazon-tabulator-view. null when either is missing. */
        function ppStdPrcDiffPct(rowData) {
            if (!rowData || ppIsParentRow(rowData)) return null;
            const std = parseFloat(rowData.STANDARD_PRICE) || 0;
            const price = parseFloat(rowData['PP Price']) || 0;
            if (!(std > 0) || !(price > 0)) return null;
            return ((std - price) / price) * 100;
        }
        /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
        function ppRenderStdPrcDiff(el, rowData) {
            const pct = ppStdPrcDiffPct(rowData);
            let html = '';
            let bg = '';
            let color = '';
            if (pct !== null) {
                if (pct > ppDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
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
        // The Sprc Dil Diff rule reads Std Prc and the Purchasing Power listing price from these two columns.
        window.ebayDiffStdPrice = function(d) { return parseFloat(d && d.STANDARD_PRICE) || 0; };
        window.ebayDiffLivePrice = function(d) { return parseFloat(d && d['PP Price']) || 0; };
        /** Repaint every S PRC dependent cell from the rule now ON (switch, or a rule edit). No row writes, no scroll jump. */
        function ppRefreshSpriceCells() {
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
        window.ppRefreshSpriceCells = ppRefreshSpriceCells;
        // The rule hover card (partials/temu-rule-hover) lives outside this closure and reads these by name.
        window.ppDilOn = ppDilOn;
        window.ppShownSprice = ppShownSprice;
        window.ppAmzPrice = ppAmzPrice;
        window.ppMarginOf = ppMarginOf;
        window.ppStdPrcDiffPct = ppStdPrcDiffPct;
        // Switch Sprc Dil <-> Std prc vs dil: repaint at once from the ON rule. The server re-saves S PRC right after the switch is saved.
        window.spriceOnRuleSwitched = function() {
            ppRefreshSpriceCells();
            const rule = typeof window.spriceActiveRule === 'function' ? window.spriceActiveRule() : 'std';
            if (typeof showToast === 'function') showToast(rule === 'none' ? 'S PRC rules are OFF, S PRC is left as it is' : 'S PRC now follows ' + (rule === 'dil' ? 'Sprc Dil' : 'Std prc vs dil'), 'info');
        };
        // A Sprc Dil edit (slab, Diff) was saved: the cells repaint from it; the server saves the same price right after.
        window.ebayOnDilRulesSaved = function() { ppRefreshSpriceCells(); };
        // Rules and the clearance list finish loading after the first paint: repaint once so no S PRC stays blank.
        $(document).on('chStd:settled', function() { ppRefreshSpriceCells(); });
        window.ppDisplayedSprice = ppDisplayedSprice;
        window.AnalyticsPricePush?.useGrid(selectedSkus, ppDisplayedSprice);
        function ppSpriceMetrics(data, sprice) {
            const price = (sprice != null && sprice !== '') ? Number(sprice) : ppDisplayedSprice(data);
            if (!(price > 0) || !data || ppIsParentRow(data)) return { sgpft: 0, sroi: 0 };
            const lp = Number(data.LP_productmaster != null ? data.LP_productmaster : data.lp) || 0;
            // Ship BB only (Ship_productmaster) — never another ship column
            const ship = Number(data.Ship_productmaster) || 0;
            const sgpft = Math.round(((price * PP_MARGIN - lp - ship) / price) * 10000) / 100;
            const sroi = lp > 0 ? Math.round(((price * PP_MARGIN - lp - ship) / lp) * 10000) / 100 : 0;
            return { sgpft: sgpft, sroi: sroi };
        }
        function ppRowSpriceForAlert(data) {
            return ppDisplayedSprice(data);
        }
        function ppHasBlueTriangle(data) {
            if (ppIsParentRow(data) || !isPpListed(data)) return false;
            if (!(parseFloat(data && data.INV) > 0)) return false;
            const sprice = ppRowSpriceForAlert(data);
            const price = parseFloat(data && data['PP Price']) || 0;
            return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
        }
        window.ppHasBlueTriangle = ppHasBlueTriangle;
    function syncPpTriangleBadgeState() {
            $('#pp-blue-triangle-badge').css({
                outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: blueTriangleFilterActive ? '2px' : ''
            });
            $('#pp-amz-cap-badge').css({
                outline: amzCapFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: amzCapFilterActive ? '2px' : ''
            });
            $('#pp-clearance-badge').css({
                outline: clearanceFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: clearanceFilterActive ? '2px' : ''
            });
        }

        // Sold dropdown (Sold / Sold > 0 / 0 Sold): drives the same filter as the 0 Sold / > 0 Sold badges
        (function() {
            function soldDdSync() { $('#sold-filter').val(soldFilter); }
            $('#sold-filter').on('change', function() {
                const v = $(this).val();
                soldFilter = v;
                applyFilters();
                soldDdSync();
            });
            // Badge clicks (and other badges that reset the sold flags) re-sync the dropdown
            document.addEventListener('click', function(ev) {
                if (ev.target && ev.target.closest && ev.target.closest('.badge')) setTimeout(soldDdSync, 0);
            }, true);
            soldDdSync();
        })();

        $('#zero-sold-count-badge').on('click', function() {
            soldFilter = soldFilter === 'zero' ? 'all' : 'zero';
            applyFilters();
        });
        $('#more-sold-count-badge').on('click', function() {
            soldFilter = soldFilter === 'sold' ? 'all' : 'sold';
            applyFilters();
        });
        $('#less-amz-badge').on('click', function() { lessAmzFilterActive = !lessAmzFilterActive; moreAmzFilterActive = false; applyFilters(); });
        $('#more-amz-badge').on('click', function() { moreAmzFilterActive = !moreAmzFilterActive; lessAmzFilterActive = false; applyFilters(); });

        function updateSelectedCount() {
            window.AnalyticsPricePush?.setSelection(selectedSkus);
            const count = selectedSkus.size;
            $('#selected-skus-count').text(`${count} SKU${count !== 1 ? 's' : ''} selected`);
            $('#discount-input-container').toggle(count > 0);
            $('#pp-prc-selected-count').text('(' + count + ' SKU' + (count === 1 ? '' : 's') + ' selected)');
        }

        // ========== PRC MODE (Decrease / Increase / Same Price / Target SNROI% / Target SGROI%) ==========
        // Note: S PRC is server-owned on this page (purchasing-power:sprc-dil-auto-push re-saves it). A hand-saved price is
        // shown and persisted via /pp-save-sprice-batch, but the server job may overwrite it on its next run.
        function ppAnyPrcModeActive() {
            return decreaseModeActive || increaseModeActive || samePriceModeActive
                || targetSnroiModeActive || targetSgroiModeActive;
        }

        function ppPrcModeBtnUi($btn) {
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

        function ppSyncPrcBarForMode() {
            const $inp = $('#pp-prc-input');
            if (samePriceModeActive) {
                $('#pp-prc-type-block').addClass('d-none');
                $('#pp-prc-label').text('Price ($):');
                $inp.attr('placeholder', 'Enter S PRC for all selected').attr('min', '0').removeAttr('max');
            } else if (targetSnroiModeActive || targetSgroiModeActive) {
                $('#pp-prc-type-block').addClass('d-none');
                $('#pp-prc-label').text('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' (%):');
                $inp.attr('placeholder', 'e.g. 25 (can be negative)').removeAttr('min').removeAttr('max');
            } else {
                $('#pp-prc-type-block').removeClass('d-none');
                $('#pp-prc-label').text('Value:');
                $inp.attr('min', '0');
                if ($('#pp-prc-type-select').val() === 'percentage') {
                    $inp.attr('placeholder', 'Enter percentage').attr('max', '100');
                } else {
                    $inp.attr('placeholder', 'Enter value').removeAttr('max');
                }
            }
        }

        function syncPpPriceModeUi() {
            ppPrcModeBtnUi($('#pp-price-mode-btn'));
            ppSyncPrcBarForMode();
            const selectColumn = table ? table.getColumn('_select') : null;
            if (ppAnyPrcModeActive()) {
                if (selectColumn) selectColumn.show();
                $('#pp-prc-bar').removeClass('d-none');
                updateSelectedCount();
                return;
            }
            // Cancel: hide the apply bar. The checkbox column stays (Clear SPRICE uses the same selection).
            $('#pp-prc-bar').addClass('d-none');
        }

        $('#pp-prc-type-select').on('change', function() {
            if (samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) return;
            ppSyncPrcBarForMode();
        });

        $(document).on('click', '#pp-price-pct-dropdown a[data-mode]', function(e) {
            e.preventDefault();
            const mode = $(this).data('mode');
            decreaseModeActive = (mode === 'decrease');
            increaseModeActive = (mode === 'increase');
            samePriceModeActive = (mode === 'same');
            targetSnroiModeActive = (mode === 'target_snroi');
            targetSgroiModeActive = (mode === 'target_sgroi');
            $('#pp-prc-input').val('');
            syncPpPriceModeUi();
        });

        $('#pp-prc-apply-btn').on('click', function() {
            const $applyBtn = $(this);
            if (!table) return;
            if (!ppAnyPrcModeActive()) {
                showToast('Pick a Prc Mode (Decrease, Increase, Same Price, Target SNROI% or Target SGROI%)', 'error');
                return;
            }
            if (selectedSkus.size === 0) {
                showToast('Please select at least one SKU', 'error');
                return;
            }
            const isTargetMode = targetSnroiModeActive || targetSgroiModeActive;
            const inputValue = parseFloat($('#pp-prc-input').val());
            if (!isFinite(inputValue)) {
                showToast(isTargetMode ? 'Please enter the target %' : 'Please enter a valid number', 'error');
                return;
            }
            if (!isTargetMode && inputValue < 0) {
                showToast('Please enter a valid positive number', 'error');
                return;
            }
            const discountType = $('#pp-prc-type-select').val();

            const planned = []; // { sku, row, price }
            let skipped = 0;
            Array.from(selectedSkus).forEach(function(sku) {
                const found = table.searchRows('(Child) sku', '=', sku);
                const row = found && found.length ? found[0] : null;
                const d = row ? row.getData() : null;
                if (!d || ppIsParentRow(d)) { skipped++; return; }
                let newPrice = 0;
                if (isTargetMode) {
                    newPrice = ppPriceForTarget(d, inputValue);
                } else if (samePriceModeActive) {
                    newPrice = +inputValue.toFixed(2);
                } else {
                    const current = parseFloat(d['PP Price']) || 0;
                    if (!(current > 0)) { skipped++; return; }
                    const raw = discountType === 'percentage'
                        ? (increaseModeActive ? current * (1 + inputValue / 100) : current * (1 - inputValue / 100))
                        : (increaseModeActive ? current + inputValue : current - inputValue);
                    newPrice = ppRetailRound(raw, current);
                }
                if (!(newPrice > 0)) { skipped++; return; }
                // A Price floor: the higher of the computed price and A Price.
                newPrice = ppAmzFloor(d, newPrice);
                planned.push({ sku: sku, row: row, price: newPrice });
            });

            if (!planned.length) {
                showToast('No SKUs could be updated' + (skipped ? ' (' + skipped + ' skipped: LP/price missing)' : ''), 'error');
                return;
            }

            const applyHtml = '<i class="fas fa-check"></i> Apply';
            $applyBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Applying...');
            $.ajax({
                url: '/pp-save-sprice-batch',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { updates: planned.map(function(p) { return { sku: p.sku, sprice: p.price }; }) }
            }).done(function(resp) {
                if (!resp || resp.success === false) {
                    showToast((resp && (resp.message || resp.error)) || 'Error saving S PRC', 'error');
                    return;
                }
                planned.forEach(function(p) {
                    ppForgetClearedSprice(p.sku);
                    const m = ppSpriceMetrics(p.row.getData(), p.price);
                    const patch = (typeof chPromoSpricePatch === 'function')
                        ? chPromoSpricePatch(p.price)
                        : { SPRICE: p.price, sprice: p.price, has_custom_sprice: true };
                    p.row.update(Object.assign(patch, {
                        SGPFT: m.sgpft,
                        SPFT: m.sgpft,
                        SROI: m.sroi,
                        SNROI: m.sroi,
                        SGROI: m.sroi,
                        sprice_manual: true, // shown exactly as saved, not replaced by the rule price
                        SPRICE_STATUS: 'applied',
                        push_status: 'applied'
                    }));
                    try { p.row.reformat(); } catch (e) { /* ignore */ }
                });
                const label = isTargetMode
                    ? ('Target ' + (targetSnroiModeActive ? 'SNROI' : 'SGROI') + ' ' + inputValue + '%')
                    : (samePriceModeActive ? ('Same price $' + inputValue.toFixed(2))
                        : (increaseModeActive ? 'Increase' : 'Decrease'));
                showToast(label + ' applied to ' + planned.length + ' SKU(s)'
                    + (skipped ? ' · ' + skipped + ' skipped' : ''), 'success');
                if (typeof updateSummary === 'function') { try { updateSummary(); } catch (e2) { /* ignore */ } }
            }).fail(function(xhr) {
                showToast('Error saving S PRC: ' + ((xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error)) || 'Unknown'), 'error');
            }).always(function() {
                $applyBtn.prop('disabled', false).html(applyHtml);
            });
        });

        // Decrease / Increase Rule (generic partial): the same S PRC batch save the Prc Mode Apply uses (a batch of one SKU, no push).
        const chRuleAdapter = {
            table: () => table,
            sku: d => d && d['(Child) sku'],
            isParent: d => ppIsParentRow(d),
            inv: d => parseFloat(d && d.INV) || 0,
            price: d => parseFloat(d && d['PP Price']) || 0,
            // Dil column: OV L30 / INV
            l30: d => parseFloat(d && d['L30']) || 0,
            // CVR filter on this page: PP L30 / OV L30 x 100 (the page has no Views / CVR column)
            cvr: d => {
                const ov = parseFloat(d && d['L30']) || 0;
                return ov > 0 ? ((parseFloat(d && d['PP L30']) || 0) / ov) * 100 : 0;
            },
            // NPFT% column: no ads on Purchasing Power, so NPFT% = GPFT%
            npft: d => { const p = parseFloat(d && d['GPFT%']); return isFinite(p) ? p : 0; },
            // NROI% column: no ads, so NROI% = ROI% (GROI%)
            nroi: d => { const p = parseFloat(d && d['ROI%']); return isFinite(p) ? p : 0; },
            sold: d => parseFloat(d && d['PP L30']) || 0,
            save: (sku, price, row) => new Promise(function(resolve, reject) {
                // A Price floor, as in Prc Mode Apply
                const p = row ? ppAmzFloor(row.getData(), price) : price;
                $.ajax({
                    url: '/pp-save-sprice-batch',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: { updates: [{ sku: sku, sprice: p }] }
                }).done(function(resp) {
                    if (!resp || resp.success === false || !(Number(resp.updated) >= 1)) {
                        reject({ message: (resp && (resp.message || resp.error)) || 'S PRC was not saved' });
                        return;
                    }
                    resolve(Object.assign({}, resp, { _chRulePrice: p }));
                }).fail(function(xhr) {
                    reject({ xhr: xhr });
                });
            }),
            applySaved: (row, sku, price, response) => {
                const p = Number((response && response._chRulePrice) || price);
                ppForgetClearedSprice(sku);
                const m = ppSpriceMetrics(row.getData(), p);
                const patch = (typeof chPromoSpricePatch === 'function')
                    ? chPromoSpricePatch(p)
                    : { SPRICE: p, sprice: p, has_custom_sprice: true };
                row.update(Object.assign(patch, {
                    SGPFT: m.sgpft, SPFT: m.sgpft, SROI: m.sroi, SNROI: m.sroi, SGROI: m.sroi,
                    sprice_manual: true, SPRICE_STATUS: 'applied', push_status: 'applied'
                }));
                try { row.reformat(); } catch (e) { /* ignore */ }
            },
            // showToast(message, type): no warning colour, so a warning is shown as an error (red)
            toast: (type, message) => showToast(message, type === 'success' ? 'success' : 'error')
        };
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'purchasing_power', 'amzRuleMode' => 'dec'])
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'purchasing_power', 'amzRuleMode' => 'inc'])

        function updateSelectAllCheckbox() {
            if (!table) return;
            const filteredSkus = new Set(table.getData('active').filter(r => !(r.Parent && r.Parent.startsWith('PARENT'))).map(r => r['(Child) sku']).filter(s => s));
            $('#select-all-checkbox').prop('checked', filteredSkus.size > 0 && [...filteredSkus].every(s => selectedSkus.has(s)));
        }

        function roundToRetailPrice(price) { 
            if (price < 20.99) {
                return +price.toFixed(2);
            }
            return Math.ceil(price) - 0.01; 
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
                            url: '/pp-save-sprice-batch',
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                            data: { updates: zeros }
                        });
                    }
                });
                return;
            }
            $.ajax({
                url: '/pp-save-sprice-batch',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { updates },
                success: function(response) {
                    if (response.success) {
                        console.log('PP SPRICE saved:', response.updated, 'records');
                    }
                },
                error: function(xhr) {
                    showToast('Error saving SPRICE: ' + (xhr.responseJSON?.error || 'Unknown'), 'error');
                }
            });
        }

        function clearSpriceForSelected() {
            if (selectedSkus.size === 0) { showToast('Select SKUs first', 'error'); return; }
            if (!confirm(`Clear SPRICE for ${selectedSkus.size} SKU(s)?`)) return;

            let clearedCount = 0;
            const updates = [];
            table.getRows().forEach(row => {
                const sku = row.getData()['(Child) sku'];
                if (!selectedSkus.has(sku)) return;
                // Remember the clear before the cell repaints: clearance still has a live NROI price, and that must not come back.
                ppRememberClearedSprice(sku);
                row.update({
                    SPRICE: 0, sprice: 0, SGPFT: 0, SPFT: 0, SROI: 0, SNROI: 0, SGROI: 0,
                    sprice_manual: false, has_custom_sprice: false,
                    SPRICE_STATUS: 'cleared', push_status: 'cleared'
                });
                try { row.reformat(); } catch (e) { /* ignore */ }
                updates.push({ sku, sprice: 0 });
                clearedCount++;
            });
            if (updates.length) saveSpriceUpdates(updates);
            if (typeof updateSummary === 'function') { try { updateSummary(); } catch (e2) { /* ignore */ } }
            showToast(`SPRICE cleared for ${clearedCount} SKU(s)`, 'success');
        }

        // Initialize Tabulator
        table = new Tabulator('#pp-table', {
            ajaxURL: '/pp-data-json',
            ajaxSorting: false,
            layout: 'fitDataStretch',
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200, true],
            paginationCounter: 'rows',
            columnCalcs: 'both',
            langs: { default: { pagination: { page_size: 'SKU Count' } } },
            initialSort: [{ column: 'PP L30', dir: 'desc' }],
            rowFormatter: function(row) {
                if (row.getData().Parent && row.getData().Parent.startsWith('PARENT'))
                    row.getElement().style.backgroundColor = '#fffef2';
            },
            columns: [
                { title: 'Parent', field: 'Parent', sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" }, headerFilter: 'input', headerFilterPlaceholder: 'Search Parent...', cssClass: 'text-primary', tooltip: true, frozen: true, width: 150, visible: false },
                {
                    title: 'Image', field: 'image_path', headerSort: false, width: 80,
                    formatter: function(cell) {
                        const v = cell.getValue();
                        return v ? `<img src="${v}" style="width:50px;height:50px;object-fit:cover;">` : '';
                    }
                },
                {
                    title: 'SKU', field: '(Child) sku', sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" }, headerFilter: 'input', headerFilterPlaceholder: 'Search SKU...',
                    cssClass: 'text-primary fw-bold', tooltip: true, frozen: true, width: 250,
                    formatter: function(cell) {
                        const sku = cell.getValue();
                        return `<span>${sku}</span><i class="fa fa-copy text-secondary copy-sku-btn" style="cursor:pointer;margin-left:8px;font-size:14px;" data-sku="${sku}" title="Copy SKU"></i>`;
                    }
                },
                { title: 'INV',  field: 'INV',  hozAlign: 'center', width: 50, sorter: 'number' },
                { title: 'OV L30', field: 'L30', hozAlign: 'center', width: 50, sorter: 'number' },
                {
                    title: 'Dil', field: 'PP Dil%', hozAlign: 'center', sorter: 'number', width: 50,
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const inv = parseFloat(d.INV) || 0;
                        if (inv === 0) return '<span style="color:#6c757d;">0%</span>';
                        const dil = (parseFloat(d['L30']) || 0) / inv * 100;
                        const color = dil < 25 ? '#dc3545' : dil < 50 ? '#28a745' : '#e83e8c';
                        return `<span style="color:${color};font-weight:600;">${Math.round(dil)}%</span>`;
                    }
                },
                {
                    title: "PP L60 Sold",
                    field: "PP L60",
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
                    title: "PP L30",
                    field: "PP L30",
                    hozAlign: "center",
                    width: 70,
                    sorter: "number",
                    headerTooltip: "Arrow compares PP L30 vs PP L60 Sold: green up = L30 is higher, red down = L30 is lower, grey = equal.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        const num = Math.round(parseFloat(cell.getValue()) || 0);
                        if (false) return '<span style="font-weight:600;">' + num + '</span>';
                        const l60 = Math.round(parseFloat(rowData["PP L60"]) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (num > l60) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (num < l60) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l60 > 0 ? Math.round(((num - l60) / l60) * 100) : (num > 0 ? 100 : 0);
                        const tip = 'PP L30 ' + num + ' vs PP L60 ' + l60 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + num +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                {
                    title: "PP L7 Sold",
                    field: "PP L7",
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
                    title: "PPP L30",
                    field: "p_pp_l30",
                    hozAlign: "center",
                    width: 70,
                    sorter: "number",
                    headerTooltip: "Projected units sold (30-day pace) = PP L7 Sold \u00f7 7 \u00d7 30. Arrow compares PPP L30 vs PP L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                    mutator: function(value, data) {
                        return ((parseFloat(data["PP L7"]) || 0) / 7) * 30;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        if (false) return '<span style="color:#6c757d;">-</span>';
                        const p = Math.round(parseFloat(cell.getValue()) || 0);
                        const l30 = Math.round(parseFloat(rowData["PP L30"]) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                        const tip = 'PPP L30 ' + p + ' vs PP L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + p +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                { title: 'PP Stock', field: 'PP INV',  hozAlign: 'center', width: 60, sorter: 'number',
                    headerTooltip: 'Purchasing Power stock from MCM OF21 (purchasing_power_products.stock). Hover a cell for its source.',
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const v = parseInt(cell.getValue()) || 0;
                        const source = d['PP Stock Source'] || 'unknown';
                        const color = v === 0 ? '#a00211' : v < 5 ? '#ffc107' : '#28a745';
                        return `<span title="Source: ${source}" style="color:${color};font-weight:600;">${v}</span>`;
                    }
                },
                {
                    title: 'NR/REQ', field: 'nr_req', hozAlign: 'center', headerSort: false, width: 60,
                    formatter: function(cell) {
                        const v = cell.getValue() || 'REQ';
                        return `<select class="form-select form-select-sm nr-req-dropdown" style="border:1px solid #ddd;text-align:center;cursor:pointer;padding:2px 4px;font-size:16px;width:50px;height:28px;">
                            <option value="REQ" ${v === 'REQ' ? 'selected' : ''}>🟢</option>
                            <option value="NR"  ${v === 'NR'  ? 'selected' : ''}>🔴</option>
                        </select>`;
                    },
                    cellClick: function(e) { e.stopPropagation(); }
                },
                {
                    title: 'Std Prc', field: 'STANDARD_PRICE', hozAlign: 'center', sorter: 'number', width: 70,
                    headerTooltip: 'Standard Price (Std Prc) — same shared value as /amazon-tabulator-view. Editable; saves to all Sku Link LMP siblings. Dot vs Amz price.',
                    editor: 'input',
                    editable: function(cell) {
                        const d = cell.getRow().getData();
                        const sku = String(d['(Child) sku'] || d.sku || d.SKU || '');
                        return !!sku && !String(d.Parent || '').toUpperCase().startsWith('PARENT');
                    },
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const value = cell.getValue();
                        const std = parseFloat(value) || 0;
                        if (!value || std <= 0) return '';
                        const amzPrice = parseFloat(d['A Price'] || d.a_price || d.amazon_price || 0) || 0;
                        const channelPrice = parseFloat(d['PP Price'] || d.price || 0) || 0;
                        const comparePrice = amzPrice > 0 ? amzPrice : channelPrice;
                        const dot = ppStdPrcChangeDotHtml(std, comparePrice);

                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' + dot + ('$' + std.toFixed(2)) + (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(d) : '') + '</span>';
                    }
                },
                {
                    title: 'Std Diff', field: 'std_prc_diff', hozAlign: 'center', width: 62,
                    headerTooltip: 'Std Diff = (Std Prc − PP Price) / PP Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target SNROI), red = below −5%, green = the rest.',
                    sorter: tabSortBlankLast(function(d) { return ppStdPrcDiffPct(d); }),
                    formatter: function(cell) { return ppRenderStdPrcDiff(cell.getElement(), cell.getRow().getData()); }
                },
                {
                    title: 'Price', field: 'PP Price', hozAlign: 'center', sorter: 'number', width: 70,
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    headerTooltip: 'Purchasing Power listed price from MCM OF21 (purchasing_power_products). Hover a cell for its source.',
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (ppIsParentRow(d)) return '';
                        if (!isPpListed(d)) {
                            return '<span style="color:#6c757d;">0</span>';
                        }
                        const v = parseFloat(cell.getValue() || 0);
                        const amz = parseFloat(d['A Price']) || 0;
                        const source = d['PP Price Source'] || 'unknown';
                        const tip = `Source: ${source}`;
                        if (v === 0) {
                            return `<span title="${tip}" style="color:#a00211;font-weight:600;">$0.00 <i class="fas fa-exclamation-triangle"></i></span>`;
                        }
                        const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(v, d.lmp_price || d.lmp || d.LMP) : '');
                        const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(v, d.lmp_price || d.lmp || d.LMP) : '');
                        const color = amz > 0 ? (v < amz ? '#a00211' : v > amz ? '#28a745' : '') : '';
                        return `<span title="${tip}" style="color:${color};font-weight:${color ? '600' : 'normal'};">$${v.toFixed(2)}</span>${lmpTri}${purpleTri}`;
                    }
                },
                {
                    title: 'A Price', field: 'A Price', hozAlign: 'center', sorter: 'number', width: 70,
                    formatter: function(cell) {
                        const v = parseFloat(cell.getValue());
                        return (!v || isNaN(v)) ? '<span style="color:#6c757d;">-</span>' : `$${v.toFixed(2)}`;
                    }
                },
                {
                    title: 'GPFT%', field: 'GPFT%', hozAlign: 'center', sorter: 'number', width: 50,
                    formatter: function(cell) {
                        const p = parseFloat(cell.getValue());
                        const color = p < 10 ? '#a00211' : p < 15 ? '#ffc107' : p < 20 ? '#3591dc' : p <= 40 ? '#28a745' : '#e83e8c';
                        return `<span style="color:${color};font-weight:600;">${p.toFixed(0)}%</span>`;
                    }
                },
                {
                    title: 'NPFT%', field: 'PFT %', hozAlign: 'center', sorter: 'number', width: 50,
                    formatter: function(cell) {
                        // Purchasing Power has no ads — NPFT% = GPFT%
                        const p = parseFloat(cell.getRow().getData()['GPFT%'] ?? cell.getValue());
                        if (!isFinite(p)) return '';
                        const color = p < 10 ? '#a00211' : p < 15 ? '#ffc107' : p < 20 ? '#3591dc' : p <= 40 ? '#28a745' : '#e83e8c';
                        return `<span style="color:${color};font-weight:600;">${p.toFixed(0)}%</span>`;
                    }
                },
                {
                    title: 'GROI%', field: 'ROI%', hozAlign: 'center', sorter: 'number', width: 50,
                    formatter: function(cell) {
                        const p = parseFloat(cell.getValue());
                        if (!isFinite(p)) return '';
                        const color = p < 40 ? '#a00211' : p < 75 ? '#ffc107' : p < 125 ? '#28a745' : '#d63384';
                        return `<span style="color:${color};font-weight:600;">${p.toFixed(0)}%</span>`;
                    }
                },
                {
                    title: 'NROI%', field: 'NROI', hozAlign: 'center', sorter: 'number', width: 50,
                    formatter: function(cell) {
                        // Purchasing Power has no ads — NROI% = GROI% (ROI%)
                        const p = parseFloat(cell.getRow().getData()['ROI%']);
                        if (!isFinite(p)) return '';
                        const color = p < 40 ? '#a00211' : p < 75 ? '#ffc107' : p < 125 ? '#28a745' : '#d63384';
                        return `<span style="color:${color};font-weight:600;">${p.toFixed(0)}%</span>`;
                    }
                },
                {
                    title: 'Profit', field: 'Profit', hozAlign: 'center', sorter: 'number', visible: false, width: 70,
                    formatter: function(cell) {
                        const v = parseFloat(cell.getValue() || 0);
                        return `<span style="color:${v >= 0 ? '#28a745' : '#a00211'};font-weight:600;">$${v.toFixed(2)}</span>`;
                    }
                },
                {
                    title: 'Sales', field: 'Sales L30', hozAlign: 'center', sorter: 'number', visible: false, width: 80,
                    formatter: function(cell) { return `$${parseFloat(cell.getValue() || 0).toFixed(2)}`; }
                },
                {
                    title: 'LP', field: 'LP_productmaster', hozAlign: 'center', sorter: 'number', visible: false, width: 60,
                    formatter: function(cell) { return `$${parseFloat(cell.getValue() || 0).toFixed(2)}`; }
                },
                {
                    title: 'Ship BB', field: 'Ship_productmaster', hozAlign: 'center', sorter: 'number', visible: false, width: 70,
                    headerTooltip: 'Shipping Master Ship BB (slab + Handling + O-Size)',
                    formatter: function(cell) { return `$${parseFloat(cell.getValue() || 0).toFixed(2)}`; }
                },
                {
                    title: "<input type='checkbox' id='select-all-checkbox'>",
                    field: '_select', hozAlign: 'center', headerSort: false, width: 40, visible: true,
                    formatter: function(cell) {
                        const sku = cell.getRow().getData()['(Child) sku'];
                        return `<input type='checkbox' class='sku-select-checkbox' data-sku='${sku}' ${selectedSkus.has(sku) ? 'checked' : ''}>`;
                    }
                },
                ...(typeof channelPromoAnalyticsColumns === 'function' ? channelPromoAnalyticsColumns() : (typeof channelPromoPricingColumns === 'function' ? channelPromoPricingColumns() : [])),
                {
                    title: 'SPRICE', field: 'SPRICE', hozAlign: 'center',
                    editable: false, width: 120,
                    cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                    cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    sorter: tabSortBlankLast(function(d) { if (ppIsParentRow(d)) return null; const v = ppDisplayedSprice(d); return v > 0 ? v : null; }),
                    headerTooltip: 'The ON switch fills this column. Sprc Dil: Dil slab Target SNROI (+ Diff points when Std Diff is above the threshold), no Std Prc maximum. Std prc vs dil: Std Prc − Age − Dil − B Disc − 0 Sold (PP L30 = 0) − CVR − Reviews (or the SNROI Cap price). Either way never below A Price (Amz). No LMP rule: Purchasing Power has no LMP. Clearance SKUs (C) are priced only from the Clearance Target NROI% (Sprc Dil modal, last row), with no A Price floor, and pushed like any SKU. Clear SPRICE blanks S PRC, including a Clearance (C) SKU, until a new price is saved. Repaints at once on a switch or rule edit; the server saves it right after, and saves and pushes twice a day (4:35 AM / 8:35 PM IST) and every 10 min for blue triangles, page not required. Blue triangle = S PRC ≠ Price. Hover for every rule used.',
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (ppIsParentRow(d)) return '';
                        let value = ppDisplayedSprice(d);
                        let bg = '';
                        if (d.SPRICE_STATUS === 'pushed') bg = 'background-color:#fff3cd;';
                        else if (d.SPRICE_STATUS === 'applied') bg = 'background-color:#d4edda;';
                        else if (d.SPRICE_STATUS === 'error') bg = 'background-color:#f8d7da;';
                        else if (d.has_custom_sprice) bg = 'background-color:#e7f1ff;';
                        if (!(value > 0)) return '';
                        const live = parseFloat(d['PP Price']) || 0;
                        const lmp = parseFloat(d.lmp_price || d.lmp || d.LMP) || 0;
                        const cap = window.SpriceLmpCap ? SpriceLmpCap.apply(d, value) : null;
                        const overLmp = cap ? cap.alert : (lmp > 0 && value + 0.0001 >= lmp);
                        const redTri = overLmp ? (cap ? cap.triangleHtml : '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="S PRC capped at LMP"></i>') : '';
                        const formatted = '$' + value.toFixed(2);
                        const priceHtml = overLmp
                            ? `<span style="color:#dc3545;font-weight:600;${bg}padding:2px 6px;border-radius:3px;">${formatted}</span>`
                            : `<span style="font-weight:600;${bg}padding:2px 6px;border-radius:3px;">${formatted}</span>`;
                        const amz = ppAmazonPrice(d);
                        const amzLbl = ppHasAmzCap(d)
                            ? '<span class="pp-sprice-amz-lbl" title="S PRC raised to Amazon $'
                                + Number(amz).toFixed(2) + '">Amz</span>'
                            : '';
                        const blueTri = (isPpListed(d) && live > 0 && Math.round(value * 100) !== Math.round(live * 100))
                            ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                + value.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                            : '';
                        // Clearance SKUs show the Clearance NROI price, saved and pushed like any SKU. Red "C" after the value.
                        const isClearance = typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(d);
                        const clearanceMark = isClearance
                            ? '<span class="pp-sprice-clearance" title="Clearance" style="font-weight:800;color:#dc3545;margin-left:2px;">C</span>'
                            : '';
                        // No Std Prc cap mark: Purchasing Power has no Std Prc maximum, and no LMP triangles (no LMP data).
                        const stdTri = '';
                        return `<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">${priceHtml}${clearanceMark}${amzLbl}${redTri}${blueTri}${stdTri}</span>`;
                    }
                },
                {
                    title: 'SGPFT%', field: 'SGPFT', hozAlign: 'center', width: 50,
                    sorter: tabSortBlankLast(function(d) { return (!ppIsParentRow(d) && ppDisplayedSprice(d) > 0) ? ppSpriceMetrics(d).sgpft : null; }),
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const live = ppSpriceMetrics(d);
                        const stored = parseFloat(cell.getValue());
                        const p = (live.sgpft || stored || 0);
                        if (!isFinite(p)) return '';
                        const color = p < 10 ? '#a00211' : p < 15 ? '#ffc107' : p < 20 ? '#3591dc' : p <= 40 ? '#28a745' : '#e83e8c';
                        return `<span style="color:${color};font-weight:600;">${p.toFixed(0)}%</span>`;
                    }
                },
                {
                    title: 'SNPFT%', field: 'SPFT', hozAlign: 'center', width: 50,
                    sorter: tabSortBlankLast(function(d) { return (!ppIsParentRow(d) && ppDisplayedSprice(d) > 0) ? ppSpriceMetrics(d).sgpft : null; }),
                    formatter: function(cell) {
                        // Purchasing Power has no ads — SNPFT% = SGPFT%
                        const d = cell.getRow().getData();
                        const live = ppSpriceMetrics(d);
                        const stored = parseFloat(d.SGPFT ?? cell.getValue());
                        const p = (live.sgpft || stored || 0);
                        if (!isFinite(p)) return '';
                        const color = p < 10 ? '#a00211' : p < 15 ? '#ffc107' : p < 20 ? '#3591dc' : p <= 40 ? '#28a745' : '#e83e8c';
                        return `<span style="color:${color};font-weight:600;">${p.toFixed(0)}%</span>`;
                    }
                },
                {
                    title: 'SROI%', field: 'SROI', hozAlign: 'center', width: 50,
                    sorter: tabSortBlankLast(function(d) { return (!ppIsParentRow(d) && ppDisplayedSprice(d) > 0) ? ppSpriceMetrics(d).sroi : null; }),
                    headerTooltip: 'Gross S ROI from S PRC. Same $ as GROI% using S PRC + Ship BB.',
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const live = ppSpriceMetrics(d);
                        const stored = parseFloat(cell.getValue());
                        const p = (live.sroi || stored || 0);
                        if (!isFinite(p)) return '';
                        const color = p < 40 ? '#a00211' : p < 75 ? '#ffc107' : p < 125 ? '#28a745' : '#d63384';
                        return `<span style="color:${color};font-weight:600;">${p.toFixed(0)}%</span>`;
                    }
                },
                {
                    title: 'SNROI%', field: 'SNROI', hozAlign: 'center', width: 50,
                    sorter: tabSortBlankLast(function(d) { return (!ppIsParentRow(d) && ppDisplayedSprice(d) > 0) ? ppSpriceMetrics(d).sroi : null; }),
                    headerTooltip: 'Dil Target Rule. SNROI% from S PRC so SNROI = slab Target SNROI. Purchasing Power has no Ads% — SNROI% = SROI%.',
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const live = ppSpriceMetrics(d);
                        const stored = parseFloat(d.SROI ?? cell.getValue());
                        const p = (live.sroi || stored || 0);
                        if (!isFinite(p)) return '';
                        const color = p < 40 ? '#a00211' : p < 75 ? '#ffc107' : p < 125 ? '#28a745' : '#d63384';
                        return `<span style="color:${color};font-weight:600;">${p.toFixed(0)}%</span>`;
                    }
                }
            ]
        });

        $('#sku-search, #parent-search').on('keyup', function() {
            table.setFilter([
                { field: '(Child) sku', type: 'like', value: $('#sku-search').val() || '' },
                { field: 'Parent', type: 'like', value: $('#parent-search').val() || '' }
            ]);
        });

        $(document).on('change', '.nr-req-dropdown', function() {
            const $cell = $(this).closest('.tabulator-cell');
            const row = table.getRow($cell.closest('.tabulator-row')[0]);
            const sku = row.getData()['(Child) sku'];
            const newValue = $(this).val();
            $.ajax({
                url: '{{ url("/pp-update-nr-req") }}',
                method: 'POST',
                data: { sku, nr_req: newValue, _token: '{{ csrf_token() }}' },
                success: function() { showToast(`${sku}: updated to ${newValue}`, 'success'); row.update({ nr_req: newValue }); },
                error: function() { showToast(`Failed to update ${sku}`, 'error'); }
            });
        });

        table.on('cellEdited', function(cell) {
            const field = cell.getField();
            const row = cell.getRow();
            const d = row.getData();
            const value = cell.getValue();

            if (field === 'STANDARD_PRICE') {
                const sku = d['(Child) sku'] || d.sku || d.SKU;
                const std = parseFloat(value);
                if (!sku || !isFinite(std) || std <= 0) {
                    row.update({ STANDARD_PRICE: null, standard_price: null });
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
                        applyPpStandardPriceToLinkedRows(sku, saved, response.applied_skus);
                        const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                        showToast(n > 1 ? ('Std Prc saved for ' + n + ' linked SKUs') : 'Std Prc saved', 'success');
                    },
                    error: function() {
                        showToast('Failed to save Std Prc', 'error');
                    }
                });
                return;
            }

            // S PRC is server-owned (read-only on this page). Only Std Prc is editable.
        });

        $(document).on('click', '.copy-sku-btn', function(e) {
            e.stopPropagation();
            navigator.clipboard.writeText($(this).data('sku')).then(() => showToast(`Copied: ${$(this).data('sku')}`, 'success'));
        });

        function applyFilters() {
            if (window.ParentExpand && ParentExpand.isExpanded()) {
                ParentExpand.beforeFilters(function(){ applyFilters(); });
                return;
            }
            const inv   = $('#inventory-filter').val();
            const gpft  = $('#gpft-filter').val();
            const cvrF  = $('#cvr-filter').val();
            const dil   = $('#dil-filter').val();
            const roi   = $('#roi-filter').val();
            table.clearFilter();

            if (inv === 'zero') table.addFilter('INV', '=', 0);
            else if (inv === 'more') table.addFilter('INV', '>', 0);

            if (gpft !== 'all') {
                if (gpft === 'negative') table.addFilter('GPFT%', '<', 0);
                else if (gpft === '50plus') table.addFilter('GPFT%', '>=', 50);
                else { const [min, max] = gpft.split('-').map(Number); table.addFilter('GPFT%', '>=', min); table.addFilter('GPFT%', '<', max); }
            }

            if (cvrF !== 'all') {
                table.addFilter(function(d) {
                    const ov = parseFloat(d.L30) || 0;
                    const sold = parseFloat(d['PP L30']) || 0;
                    const cvrPercent = ov > 0 ? (sold / ov) * 100 : 0;
                    const cvrRounded = Math.round(cvrPercent * 100) / 100;
                    if (cvrF === '0-0') return cvrRounded === 0;
                    if (cvrF === '0-3') return cvrRounded > 0 && cvrRounded <= 3;
                    if (cvrF === '3-7') return cvrRounded > 3 && cvrRounded <= 7;
                    if (cvrF === '7-13') return cvrRounded > 7 && cvrRounded <= 13;
                    if (cvrF === '13plus') return cvrRounded > 13;
                    return true;
                });
            }

            // ROI% filter (same as AliExpress)
            if (roi !== 'all') {
                table.addFilter(function(d) {
                    const roiVal = parseFloat(d['ROI%']) || 0;
                    if (roi === 'lt40')  return roiVal < 40;
                    if (roi === '40-75') return roiVal >= 40 && roiVal < 75;
                    if (roi === '75-125') return roiVal >= 75 && roiVal < 125;
                    if (roi === 'gt125') return roiVal >= 125;
                    return true;
                });
            }

            // NROI% / NPFT% band filters (no Ads% on this page: NROI = GROI%, NPFT = GPFT%)
            const nroiBand = $('#nroi-filter').val();
            if (nroiBand && nroiBand !== 'all') {
                table.addFilter(function(d) {
                    const n = parseFloat(d['ROI%']) || 0;
                    if (nroiBand === 'lt-40') return n < 40;
                    if (nroiBand === '40-70') return n >= 40 && n < 70;
                    if (nroiBand === '70-125') return n >= 70 && n < 125;
                    if (nroiBand === 'gte-125') return n >= 125;
                    return true;
                });
            }
            const npftBand = $('#npft-filter').val();
            if (npftBand && npftBand !== 'all') {
                table.addFilter(function(d) {
                    const n = parseFloat(d['GPFT%']) || 0;
                    if (npftBand === 'lte-10') return n <= 10;
                    if (npftBand === '10-20') return n > 10 && n < 20;
                    if (npftBand === '20-33') return n >= 20 && n < 33;
                    if (npftBand === 'gte-33') return n >= 33;
                    return true;
                });
            }

            if (dil !== 'all') {
                table.addFilter(function(data) {
                    const inv2 = parseFloat(data.INV) || 0, l30 = parseFloat(data.L30) || 0;
                    const d2 = inv2 === 0 ? 0 : (l30 / inv2) * 100;
                    if (dil === 'red') return d2 < 25;
                    if (dil === 'green') return d2 >= 25 && d2 < 50;
                    if (dil === 'pink') return d2 >= 50;
                    return true;
                });
            }

            // L30 / P-L30 arrow filters (same rounded rule as the column arrows)
            const l30TrendFilter = $('#l30-trend-filter').val();
            if (l30TrendFilter && l30TrendFilter !== 'all') {
                table.addFilter(function(data) {
                    if (false) return true;
                    const l30 = Math.round(parseFloat(data["PP L30"]) || 0);
                    const l60 = Math.round(parseFloat(data["PP L60"]) || 0);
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
                    const p = Math.round(((parseFloat(data["PP L7"]) || 0) / 7) * 30);
                    const l30 = Math.round(parseFloat(data["PP L30"]) || 0);
                    if (pl30TrendFilter === 'up') return p > l30;
                    if (pl30TrendFilter === 'down') return p < l30;
                    if (pl30TrendFilter === 'equal') return p === l30;
                    return true;
                });
            }

            if (soldFilter === 'zero') table.addFilter('PP L30', '=', 0);
            else if (soldFilter === 'sold') table.addFilter('PP L30', '>', 0);
            if (lessAmzFilterActive) table.addFilter(d => { const mc = parseFloat(d['PP Price']) || 0, amz = parseFloat(d['A Price']) || 0; return amz > 0 && mc > 0 && mc < amz; });
            if (moreAmzFilterActive) table.addFilter(d => { const mc = parseFloat(d['PP Price']) || 0, amz = parseFloat(d['A Price']) || 0; return amz > 0 && mc > 0 && mc > amz; });
            if (priceGtLmpFilterActive && window.PriceGtLmpBadge) {
                table.addFilter(function(data) {
                    return PriceGtLmpBadge.hasRedTriangle(data, 'PP Price');
                });
            }
            if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
                table.addFilter(function(data) {
                    return PriceLt80LmpBadge.hasPurpleTriangle(data, 'PP Price');
                });
            }
            if (blueTriangleFilterActive) {
                table.addFilter(function(data) {
                    return ppHasBlueTriangle(data);
                });
            }
            if (amzCapFilterActive) {
                table.addFilter(function(data) {
                    return ppHasAmzCap(data);
                });
            }
            if (clearanceFilterActive) {
                table.addFilter(function(data) {
                    return !ppIsParentRow(data) && typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(data);
                });
            }

            updateSummary();
        }

        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.bind({
                badge: '#purchasingpower-price-gt-lmp-badge',
                getActive: function() { return priceGtLmpFilterActive; },
                onToggle: function(on) {
                    priceGtLmpFilterActive = on;
                    if (on) {
                        blueTriangleFilterActive = false;
                        amzCapFilterActive = false;
                        clearanceFilterActive = false;
                    }
                    applyFilters();
                }
            });
        }
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.bind({
                badge: '#purchasingpower-price-lt80-lmp-badge',
                getActive: function() { return priceLt80LmpFilterActive; },
                onToggle: function(on) {
                    priceLt80LmpFilterActive = on;
                    if (on) {
                        blueTriangleFilterActive = false;
                        amzCapFilterActive = false;
                        clearanceFilterActive = false;
                    }
                    applyFilters();
                }
            });
        }
        $('#pp-blue-triangle-badge').on('click', function() {
            blueTriangleFilterActive = !blueTriangleFilterActive;
            if (blueTriangleFilterActive) {
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
                amzCapFilterActive = false;
                clearanceFilterActive = false;
            }
            applyFilters();
        });
        $('#pp-clearance-badge').on('click', function() {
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
        $(document).off('chStd:settled.pp').on('chStd:settled.pp', function() {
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
        $('#pp-amz-cap-badge').on('click', function() {
            amzCapFilterActive = !amzCapFilterActive;
            if (amzCapFilterActive) {
                clearanceFilterActive = false;
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
                blueTriangleFilterActive = false;
            }
            applyFilters();
        });

        $('#inventory-filter, #gpft-filter, #cvr-filter, #dil-filter, #roi-filter, #nroi-filter, #npft-filter, #l30-trend-filter, #pl30-trend-filter').on('change', function() { applyFilters(); });

        function updateSummary() {
            const data = table.getData('active').filter(r => !(r.Parent && r.Parent.startsWith('PARENT')));
            let totalPft = 0, totalSales = 0, zeroSold = 0, totalDil = 0, dilCount = 0;
            let totalCogs = 0;

            data.forEach(row => {
                totalPft   += parseFloat(row.Profit) || 0;
                totalSales += parseFloat(row['Sales L30']) || 0;

                if ((parseFloat(row['PP L30']) || 0) === 0) zeroSold++;

                const dil = parseFloat(row['PP Dil%']) || 0;
                if (dil > 0) { totalDil += dil; dilCount++; }

                const lp = parseFloat(row.LP_productmaster) || 0, l30 = parseFloat(row['PP L30']) || 0;
                totalCogs += lp * l30;
            });

            const avgDil = dilCount > 0 ? totalDil / dilCount : 0;
            // Weighted ROI % = (Σ Profit ÷ Σ COGS) × 100.
            // Matches /all-marketplace-master's G ROI cell exactly (same formula
            // /bestbuy/daily-sales & /aliexpress-tabulator use). The simple-average
            // version that lived here (Σ ROI% ÷ count) was misleading — a single
            // SKU with $1 COGS and 800% ROI swung the badge a lot even though it
            // contributed almost no profit. Weighted = the right number for
            // leadership and matches the channel master row.
            const roiPctWeighted = totalCogs > 0 ? (totalPft / totalCogs) * 100 : 0;

            $('#total-pft-amt-badge').text(`Total PFT: $${Math.round(totalPft).toLocaleString()}`);
            $('#total-sales-amt-badge').text(`Total Sales: $${Math.round(totalSales).toLocaleString()}`);
            // PFT $ (sum of Profit) and GPFT % weighted by sales — same shape as
            // /all-marketplace-master's Total PFT + Gprofit% cells and the
            // /purchasing-power-sales page badges. Weighted GPFT respects sales
            // volume per SKU (industry-standard margin), unlike a simple per-row
            // average that lets low-sales SKUs swing the % unfairly.
            const gpftPctWeighted = totalSales > 0 ? (totalPft / totalSales) * 100 : 0;
            $('#gpft-pct-badge').text(`GPFT: ${gpftPctWeighted.toFixed(1)}%`);
            $('#zero-sold-count-badge').text(`0 Sold: ${zeroSold}`);
            $('#avg-dil-badge').text(`DIL%: ${(avgDil * 100).toFixed(1)}%`);
            $('#total-cogs-badge').text(`COGS: $${Math.round(totalCogs).toLocaleString()}`);
            $('#roi-percent-badge').text(`GROI: ${roiPctWeighted.toFixed(1)}%`);
            if (window.PriceGtLmpBadge && table) {
                PriceGtLmpBadge.update('#purchasingpower-price-gt-lmp-badge', table.getData(), 'purchasingpower', 'PP Price');
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.update('#purchasingpower-price-lt80-lmp-badge', table.getData(), 'purchasingpower', 'PP Price');
                }
            }
            let blueTriangleCount = 0;
            let amzCapCount = 0;
            let clearanceCount = 0;
            let clearanceInv = 0;
            (table ? table.getData() : []).forEach(function(row) {
                if (ppHasBlueTriangle(row)) blueTriangleCount++;
                if (ppHasAmzCap(row)) amzCapCount++;
                if (!ppIsParentRow(row) && typeof window.chStdIsClearance === 'function' && window.chStdIsClearance(row)) {
                    clearanceCount++;
                    clearanceInv += parseFloat(row.INV != null ? row.INV : row.inv) || 0;
                }
            });
            $('#pp-blue-triangle-badge').html(
                '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
            );
            $('#pp-amz-cap-badge').text('Amz ' + amzCapCount.toLocaleString());
            $('#pp-clearance-badge').text('C ' + clearanceCount.toLocaleString() + ' · INV ' + Math.round(clearanceInv).toLocaleString());
            (function() {
                let shown = 0, total = 0;
                try {
                    total = table.getData().filter(function(r) { return !ppIsParentRow(r); }).length;
                    shown = table.getData('active').filter(function(r) { return !ppIsParentRow(r); }).length;
                } catch (e) { /* ignore */ }
                $('#pp-rows-badge').text('Rows: ' + shown.toLocaleString() + (shown !== total ? ' / ' + total.toLocaleString() : ''));
            })();
            if (typeof syncPpTriangleBadgeState === 'function') syncPpTriangleBadgeState();
        
            if (window.AnalyticsDilBadge) {
                var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                    : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                    : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                    : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                AnalyticsDilBadge.paintFromRows(__dilRows);
            }
        }

        function buildColumnDropdown() {
            if (window.AnalyticsColVis) {
                window.AnalyticsColVis.install({
                    getTable: function() { return table; },
                    menuId: 'column-dropdown-menu',
                    storageKey: 'purchasing_power_col_cats_v1',
                    skipFields: ['_select'],
                    onSave: function() {
                        if (typeof saveColumnVisibilityToServer === 'function') saveColumnVisibilityToServer();
                    }
                });
                window.AnalyticsColVis.rebuild();
                return;
            }
            let html = '';
            table.getColumns().forEach(col => {
                const field = col.getField(), title = col.getDefinition().title;
                if (field && field !== '_select' && title) {
                    html += `<li class="dropdown-item"><label style="cursor:pointer;display:flex;align-items:center;gap:8px;">
                        <input type="checkbox" class="column-toggle" data-field="${field}" ${col.isVisible() ? 'checked' : ''}>
                        ${title.replace(/<[^>]*>/g, '')}
                    </label></li>`;
                }
            });
            $('#column-dropdown-menu').html(html);
        }

        function saveColumnVisibilityToServer() {
            const visibility = {};
            table.getColumns().forEach(col => { if (col.getField() && col.getField() !== '_select') visibility[col.getField()] = col.isVisible(); });
            $.ajax({ url: '/pp-pricing-column-visibility', method: 'POST', data: { visibility, _token: '{{ csrf_token() }}' } });
        }

        function applyColumnVisibilityFromServer() {
            $.ajax({
                url: '/pp-pricing-column-visibility', method: 'GET',
                success: function(visibility) {
                    if (visibility && Object.keys(visibility).length > 0) {
                        Object.keys(visibility).forEach(field => {
                            const col = table.getColumn(field);
                            if (col) visibility[field] ? col.show() : col.hide();
                        });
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

        table.on('tableBuilt', function() { buildColumnDropdown(); applyColumnVisibilityFromServer(); });
        // Std Diff follows the row when Std Prc or the PP Price changes.
        table.on('rowUpdated', function(row) {
            try {
                const c = row.getCell('std_prc_diff');
                if (!c) return;
                const el = c.getElement();
                el.innerHTML = ppRenderStdPrcDiff(el, row.getData());
            } catch (e) { /* ignore */ }
        });
        table.on('dataLoaded', function(data) {
            // ParentExpand.expand() replaces the table data with a single parent's
            // children, which fires dataLoaded again. Without this guard allTableData would
            // be overwritten by that subset and later filters would run against only
            // those rows, leaving the table stuck on the expanded group.
            if (window.ParentExpand && ParentExpand.isExpanded()) return;
            allTableData = Array.isArray(data) ? data : [];
            if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
            setTimeout(function() { applyFilters(); updateSummary(); }, 100);
        });
        table.on('renderComplete', function() { setTimeout(function() { updateSummary(); }, 100); });

        document.getElementById('column-dropdown-menu').addEventListener('change', function(e) {
            if (e.target.classList.contains('column-toggle')) {
                const col = table.getColumn(e.target.dataset.field);
                if (col) { e.target.checked ? col.show() : col.hide(); saveColumnVisibilityToServer(); }
            }
        });

        document.getElementById('show-all-columns-btn').addEventListener('click', function() {
            table.getColumns().forEach(col => { if (col.getField() !== '_select') col.show(); });
            buildColumnDropdown(); saveColumnVisibilityToServer();
        });

        document.getElementById('export-btn').addEventListener('click', function() {
            const visibleCols = (window.tabDownloadColumns ? window.tabDownloadColumns(table) : table.getColumns().filter(c => c.isVisible() && c.getField() !== '_select'));
            // ^ every column of the page (shown or hidden), see js/tabulator-download-all-columns.js
            const headers = visibleCols.map(c => c.getDefinition().title || c.getField());
            const rows = table.getData('active').map(row => visibleCols.map(col => {
                let v = row[col.getField()];
                if (v === null || v === undefined) return '';
                if (typeof v === 'number') return parseFloat(v.toFixed(2));
                return v;
            }));
            let csv = [headers, ...rows].map(row => row.map(cell => {
                if (typeof cell === 'string' && (cell.includes(',') || cell.includes('"') || cell.includes('\n')))
                    return '"' + cell.replace(/"/g, '""') + '"';
                return cell;
            }).join(',')).join('\n');
            const link = document.createElement('a');
            link.setAttribute('href', URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' })));
            link.setAttribute('download', 'purchasing_power_pricing_' + new Date().toISOString().slice(0,10) + '.csv');
            link.style.visibility = 'hidden';
            document.body.appendChild(link); link.click(); document.body.removeChild(link);
            showToast('Export downloaded!', 'success');
        });

    });
</script>
@endsection
