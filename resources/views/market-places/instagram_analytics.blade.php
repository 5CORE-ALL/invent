@extends('layouts.vertical', ['title' => 'Instagram Shop - Analytics', 'sidenav' => 'condensed'])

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
        .instagram-select-header { display: flex; align-items: center; justify-content: center; }
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'instagram'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'instagram'])
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Instagram Shop - Analytics',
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
                                        title="Σ Instagram sheet Sale AMT (item price × qty) in last 30 sale days">Sales: $0</span>
                                    <span class="badge bg-info fs-6 p-2" id="dp-avg-gpft-badge"
                                        title="L30 GPFT % = PFT ÷ Sales. PFT = (sheet sales × margin) − (LP × I L30). Price $0 is skipped (not −LP). No ship.">GPFT: 0%</span>
                                    <span class="badge bg-success fs-6 p-2" id="dp-total-profit-badge"
                                        title="PFT = Σ ((Instagram sheet sales × marketplace margin) − LP × I L30). Unpriced SKUs do not subtract LP. No ship.">PFT: $0</span>
                                    <span class="badge fs-6 p-2" id="dp-avg-roi-badge"
                                        style="background-color:#6f42c1;color:#fff;"
                                        title="L30 GROI % = PFT ÷ COGS. COGS = Σ (LP × I L30) only on SKUs with sheet sales. No ship.">GROI: 0%</span>
                                </x-analytics-card>
                                <x-analytics-card title="Rows & Sold">
                                    <span class="badge bg-dark fs-6 p-2" id="dp-rows-count-badge" title="Rows after filters">Row: 0</span>
                                    <span class="badge bg-success fs-6 p-2 dp-filter-badge" id="dp-sold-pct-badge"
                                        data-filter="more_sold" style="cursor:pointer;"
                                        title="Click to filter I L30 &gt; 0 (INV &gt; 0)">
                                        Sold &gt;0: <span id="dp-more-sold-count">0</span>
                                    </span>
                                    <span class="badge bg-danger fs-6 p-2 dp-filter-badge" id="dp-zero-sold-badge"
                                        data-filter="zero_sold" style="cursor:pointer;"
                                        title="Click to filter I L30 = 0 (INV &gt; 0)">
                                        0 Sold: <span id="dp-zero-sold-count">0</span>
                                    </span>
                                </x-analytics-card>
                                <x-analytics-card title="Listing">
                                    @include('partials.analytics-dil-badge', ['dilChannel' => 'instagram'])
                                    <span class="badge bg-secondary fs-6 p-2"
                                        title="marketplace_percentages.percentage (marketplace = Instagram Shop). Ship is not used.">
                                        Margin: {{ number_format((float) ($marginPercent ?? 100), 2) }}%
                                    </span>
                                </x-analytics-card>
                                <x-analytics-card title="Price & LMP Alerts">
                                    @include('partials.lmp-missing-badge', ['lmpBadgeId' => 'instagram-lmp-missing-badge', 'lmpChannelKey' => 'instagram'])
                                    @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'instagram-price-gt-lmp-badge', 'pglChannelKey' => 'instagram', 'pglPriceField' => 'price'])
                                    @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'instagram-price-lt80-lmp-badge', 'pltChannelKey' => 'instagram', 'pltPriceField' => 'price'])
                                    <span class="badge fs-6 p-2" id="instagram-blue-triangle-badge"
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
                            title="Filter by Instagram sheet I L30. 0 / &gt; 0 require INV &gt; 0.">
                            <option value="all">Sold</option>
                            <option value="more">Sold &gt; 0</option>
                            <option value="zero">0 Sold</option>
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
                            title="CVR = I L30 ÷ OV L30">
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
                        <a href="{{ route('instagram.analytics.export') }}" class="btn btn-sm btn-success" id="export-btn">
                            <i class="fa fa-file-csv"></i>
                        </a>
                        <a href="{{ route('instagram.analytics.sample') }}" class="btn btn-sm btn-outline-success" title="Download CSV template (parent, sku, price, l30)">
                            <i class="fa fa-download"></i> Template
                        </a>
                        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'instagram'])
                        @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'instagram'])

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
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'instagram', 'amzRuleMode' => 'dec'])
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'instagram', 'amzRuleMode' => 'inc'])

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

                    <div id="instagram-table-wrapper" style="height: calc(100vh - 220px); display: flex; flex-direction: column;">
                        <div id="instagram-analytics-table" style="flex: 1;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'instagram'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'instagram'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'instagram', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'instagram', 'amzRuleMode' => 'inc'])
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'instagram'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'instagram'])
    @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'generic', 'temuRuleLiveLabel' => 'Price'])

    const DP_MARGIN = {{ (float) ($marginPercent ?? 100) }} / 100;
    let table = null;
    let allTableData = [];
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
    function dpSpriceMetrics(data, spriceOpt) {
        const sprice = spriceOpt != null ? Number(spriceOpt) : dpRowSprice(data);
        if (!(sprice > 0)) return { sgpft: 0, sroi: 0 };
        const margin = (typeof chPromoTakehomeMargin === 'function')
            ? chPromoTakehomeMargin(data)
            : (parseFloat(data && data._margin) || DP_MARGIN);
        const lp = parseFloat(data && (data.lp != null ? data.lp : data.LP_productmaster)) || 0;
        return {
            sgpft: Math.round(((sprice * margin - lp) / sprice) * 100),
            sroi: lp > 0 ? Math.round(((sprice * margin - lp) / lp) * 100) : 0
        };
    }
    function syncDpTriangleBadgeState() {
        $('#instagram-blue-triangle-badge').css({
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
        const el = document.getElementById('instagram-select-all');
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
    // Instagram has no ship / Ads%: SGROI = SNROI = (S*margin - LP) / LP * 100  =>  S = LP*(1+T/100)/margin
    function dpPriceForTargetRoi(d, targetPct) {
        const lp = parseFloat(d && (d.lp != null ? d.lp : d.LP_productmaster)) || 0;
        const margin = (typeof chPromoTakehomeMargin === 'function')
            ? chPromoTakehomeMargin(d)
            : (parseFloat(d && d._margin) || DP_MARGIN);
        if (!(lp > 0) || !(margin > 0) || !isFinite(targetPct)) return null;
        const s = +((lp * (1 + targetPct / 100)) / margin).toFixed(2);
        return s > 0 ? s : null;
    }
    function enterPriceMode(which, flagsAlreadySet) {
        if (!flagsAlreadySet) {
            decreaseModeActive = which === 'decrease';
            increaseModeActive = which === 'increase';
            samePriceModeActive = which === 'same';
            targetSnroiModeActive = which === 'target_snroi';
            targetSgroiModeActive = which === 'target_sgroi';
        }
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

        let totalSales = 0, totalProfit = 0, totalCogs = 0, zeroSold = 0, moreSold = 0, visible = 0;
        rows.forEach(function(row) {
            if (dpIsParentRow(row)) return;
            visible++;
            const al30 = dpSoldQty(row);
            const sales = parseFloat(row.sales) || 0;
            const lp = parseFloat(row.lp) || 0;
            const margin = parseFloat(row._margin) || DP_MARGIN;
            // L30 PFT from the Instagram sheet: (sales × margin) − (LP × qty).
            // Never do (Price $0 × margin) − LP — that made GROI −100%.
            if (sales > 0 && al30 > 0) {
                totalSales += sales;
                totalProfit += (sales * margin) - (lp * al30);
                totalCogs += lp * al30;
            }
            if (dpInv(row) <= 0) return;
            if (al30 === 0) zeroSold++; else moreSold++;
        });
        const gpft = totalSales > 0 ? Math.round((totalProfit / totalSales) * 100) : 0;
        const groi = totalCogs > 0 ? Math.round((totalProfit / totalCogs) * 100) : 0;
        $('#dp-rows-count-badge').text('Row: ' + visible.toLocaleString());
        $('#dp-total-sales-badge').text('Sales: $' + Math.round(totalSales).toLocaleString());
        $('#dp-total-profit-badge').text('PFT: $' + Math.round(totalProfit).toLocaleString());
        $('#dp-avg-gpft-badge').text('GPFT: ' + gpft + '%');
        $('#dp-avg-roi-badge').text('GROI: ' + groi + '%');
        $('#dp-more-sold-count').text(moreSold.toLocaleString());
        $('#dp-zero-sold-count').text(zeroSold.toLocaleString());
        const lmpRows = (allTableData && allTableData.length) ? allTableData : rows;
        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.update('#instagram-price-gt-lmp-badge', lmpRows, 'instagram', 'price');
            if (window.PriceLt80LmpBadge) {
                PriceLt80LmpBadge.update('#instagram-price-lt80-lmp-badge', lmpRows, 'instagram', 'price');
            }
        }
        if (window.LmpMissingBadge) {
            LmpMissingBadge.update('#instagram-lmp-missing-badge', lmpRows, 'instagram');
        }
        let blue = 0;
        rows.forEach(function(row) { if (dpHasBlueTriangle(row)) blue++; });
        $('#instagram-blue-triangle-badge').html('<i class="fas fa-exclamation-triangle"></i> ' + blue.toLocaleString());
        syncDpTriangleBadgeState();
    
        if (window.AnalyticsDilBadge) {
            var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
            AnalyticsDilBadge.paintFromRows(__dilRows);
        }
    }

    $(document).ready(function() {
        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

        table = new Tabulator("#instagram-analytics-table", {
            ajaxURL: "{{ route('instagram.analytics.data') }}",
            ajaxResponse: function(_url, _params, response) {
                const data = (response && response.data) ? response.data : [];
                allTableData = data;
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
                    title: '<div class="instagram-select-header"><input type="checkbox" id="instagram-select-all"></div>',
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
                        return `<input type="checkbox" class="instagram-sku-chk" data-sku="${safe}" ${checked}>`;
                    }
                },
                {
                    title: "Parent",
                    field: "parent",
                    width: 120,
                    frozen: true,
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
                    title: "I L30",
                    field: "al30",
                    sorter: "number",
                    hozAlign: "center",
                    width: 55,
                    headerTooltip: "Instagram units sold (sheet I L30 / uploaded template)",
                    formatter: function(cell) {
                        return `<span style="font-weight:700;">${parseInt(cell.getValue(), 10) || 0}</span>`;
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
                    title: "GROI",
                    field: "groi",
                    sorter: "number",
                    hozAlign: "right",
                    headerTooltip: "GROI = ((Price × margin) − LP) ÷ LP. No ship. Margin from marketplace Instagram Shop.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        return dpPctHtml(parseFloat(cell.getValue()) || 0, 'groi');
                    }
                },
                {
                    title: "GPFT",
                    field: "gpft",
                    sorter: "number",
                    hozAlign: "right",
                    headerTooltip: "GPFT = ((Price × margin) − LP) ÷ Price. No ship.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const v = parseFloat(cell.getValue());
                        if (isNaN(v) || (v === 0 && dpIsParentRow(d))) return '<span style="color:#6c757d;">–</span>';
                        return dpPctHtml(v, 'gpft');
                    }
                },
                {
                    title: "Profit",
                    field: "profit",
                    sorter: "number",
                    hozAlign: "right",
                    headerTooltip: "Unit profit = (Price × margin) − LP. No ship.",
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
                    hozAlign: "right",
                    headerTooltip: "Σ item_price × qty from Instagram shop sheet (L30 window)",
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
                    title: "Sprc Dil",
                    field: "SPRC_DIL",
                    hozAlign: "center",
                    headerSort: true,
                    headerTooltip: "S PRC from OV Dil % → Target SNROI. Dil = OV L30 ÷ INV, including when I L30 = 0. Dil = 0 uses the 0–0 slab. Formula: (LP × (1 + SNROI%/100)) / margin. No ship.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (dpIsParentRow(rowData) || typeof ebayDilGroiMetaForRow !== 'function') return '';
                        const meta = ebayDilGroiMetaForRow(rowData);
                        if (!meta || !(meta.sprc > 0)) return '<span style="color:#adb5bd;">–</span>';
                        return '<span style="font-weight:600;color:#6f42c1;">$' + meta.sprc.toFixed(2) + '</span>';
                    },
                    width: 78
                },
                {
                    title: "Sprice",
                    field: "sprice", cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); }, cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                    sorter: "number",
                    hozAlign: "right",
                    headerTooltip: "S PRC. Blue triangle = S PRC ≠ Price. Red text = S PRC ≥ LMP. No ship in SGROI/SGPFT.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        let value = dpRowSprice(d);
                        if (!(value > 0)) return '<span class="text-muted">–</span>';
                        const live = parseFloat(d.price) || 0;
                        const lmp = parseFloat(d.lmp_price || d.lmp || d.LMP) || 0;
                        const cap = window.SpriceLmpCap ? SpriceLmpCap.apply(d, value) : null;
                        const overLmp = cap ? cap.alert : (lmp > 0 && value + 0.0001 >= lmp);
                        const formatted = '$' + value.toFixed(2);
                        const priceHtml = overLmp
                            ? '<span style="color:#dc3545;font-weight:600;">' + formatted + '</span>'
                            : '<span style="font-weight:600;">' + formatted + '</span>';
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
                    title: "SGROI",
                    field: "sroi",
                    sorter: "number",
                    hozAlign: "right",
                    headerTooltip: "SGROI = ((S PRC × margin) − LP) ÷ LP. No ship.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        return dpPctHtml(dpSpriceMetrics(d).sroi, 'groi');
                    }
                },
                {
                    title: "SGPFT",
                    field: "sgpft",
                    sorter: "number",
                    hozAlign: "right",
                    headerTooltip: "SGPFT = ((S PRC × margin) − LP) ÷ S PRC. No ship.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        if (dpIsParentRow(d)) return '<span style="color:#6c757d;">–</span>';
                        return dpPctHtml(dpSpriceMetrics(d).sgpft, 'gpft');
                    }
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

        table.on('tableBuilt', function() {
            setTimeout(function() {
                if (!dpApplyingFilters && allTableData.length) applyDepopFilters();
            }, 100);
        });

        $('#dp-inv-filter, #dp-sold-filter, #dp-gpft-filter, #dp-cvr-filter, #dp-roi-filter, #dp-nroi-filter, #dp-npft-filter').on('change', applyDepopFilters);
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
                badge: '#instagram-price-gt-lmp-badge',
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
                badge: '#instagram-price-lt80-lmp-badge',
                getActive: function() { return priceLt80LmpFilterActive; },
                onToggle: function(on) {
                    priceLt80LmpFilterActive = on;
                    if (on) blueTriangleFilterActive = false;
                    applyDepopFilters();
                }
            });
        }
        $('#instagram-blue-triangle-badge').on('click', function() {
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
            decreaseModeActive = (mode === 'decrease');
            increaseModeActive = (mode === 'increase');
            samePriceModeActive = (mode === 'same');
            targetSnroiModeActive = (mode === 'target_snroi');
            targetSgroiModeActive = (mode === 'target_sgroi');
            $('#discount-percentage-input').val('');
            enterPriceMode(mode === 'cancel' ? '' : mode, true);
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

        $(document).on('change', '#instagram-select-all', function() {
            const checked = $(this).prop('checked');
            table.getRows('active').forEach(r => {
                const d = r.getData();
                if (!d.sku || dpIsParentRow(d)) return;
                if (checked) selectedSkus.add(String(d.sku));
                else selectedSkus.delete(String(d.sku));
            });
            $('.instagram-sku-chk').each(function() {
                $(this).prop('checked', selectedSkus.has(String($(this).attr('data-sku'))));
            });
            updateSelectedCount();
        });
        $(document).on('change', '.instagram-sku-chk', function() {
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
                url: "{{ route('instagram.analytics.import') }}",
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
            // Instagram page has no Ads% / ship: SNROI = SGROI = (S*margin - LP) / LP * 100
            // => S = LP * (1 + T/100) / margin. Exact 2-decimal price, no retail rounding.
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
                        url: "{{ route('instagram.analytics.save.sprice') }}",
                        method: 'POST',
                        data: { _token: '{{ csrf_token() }}', updates: zeros }
                    });
                }
            });
            return;
        }
        $.ajax({
            url: "{{ route('instagram.analytics.save.sprice') }}",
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
    // No CVR trend (L30 vs prior period) on this page, so the trend option is left out (the modal hides it).
    const chRuleAdapter = {
        table: () => table,
        sku: d => d && d.sku,
        isParent: d => dpIsParentRow(d),
        inv: d => dpInv(d),
        price: d => parseFloat(d && d.price) || 0,          // same base as the Prc Mode Apply
        l30: d => parseFloat(d && d.ov_l30) || 0,           // OV L30, same as the Dil column
        cvr: d => parseFloat(d && d.cvr) || 0,              // same field as the CVR% filter
        npft: d => parseFloat(d && d.gpft) || 0,            // NPFT = GPFT (no ads), same as the NPFT filter
        nroi: d => parseFloat(d && d.groi) || 0,            // NROI = GROI (no ads), same as the NROI filter
        sold: d => dpSoldQty(d),                            // sold L30 (al30), same as the Sold filter
        save: (sku, price, row) => new Promise(function(resolve, reject) {
            // Same LMP cap as the Prc Mode Apply (saveSpriceUpdates), S PRC save only, no wipe, no push.
            const rd = row ? row.getData() : null;
            const val = (rd && typeof chPromoFinalSpriceToSave === 'function') ? chPromoFinalSpriceToSave(rd, price) : price;
            if (!(Number(val) > 0)) { reject(new Error('A positive S PRC is required')); return; }
            $.ajax({
                url: "{{ route('instagram.analytics.save.sprice') }}",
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
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'instagram', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'instagram', 'amzRuleMode' => 'inc'])
</script>
@endsection
