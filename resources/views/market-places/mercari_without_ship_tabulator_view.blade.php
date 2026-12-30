@extends('layouts.vertical', ['title' => 'Mercari w/o Ship - Analytics', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        /* Toolbar: compact controls, wrap to next row if needed (matches ebay2 tabulator). */
        .ebay2-toolbar-row {
            row-gap: 4px;
        }
        .ebay2-toolbar-row > .form-select,
        .ebay2-toolbar-row > .btn,
        .ebay2-toolbar-row > .dropdown > .btn {
            padding: 3px 10px;
            font-size: 0.8125rem;
            line-height: 1.3;
            min-height: 30px;
        }
        .ebay2-toolbar-row .form-select {
            padding-right: 24px;
            background-position: right 6px center;
        }
        /* Dropdowns + search share one row: narrower selects, search takes the remaining width. */
        .ebay2-toolbar-row { column-gap: 4px !important; }
        .ebay2-toolbar-row > select.form-select { width: 92px !important; font-size: 0.78rem; padding: 3px 20px 3px 6px; background-position: right 4px center; }
        .ebay2-toolbar-row > #sku-search { flex: 1 1 160px; min-width: 140px; max-width: 280px; width: auto !important; font-size: 0.8125rem; min-height: 30px; margin: 0 !important; }

        @include('partials.channel-pef-promo', ['channelPromoPart' => 'css', 'channelPromoChannel' => 'mercari_woship'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'css', 'ebaySprcDilChannel' => 'mercari_woship'])

        /* Keep SKU text selection inside the cell. Row click-select would otherwise highlight the whole row. */
        #mercari-without-ship-table .tabulator-row {
            -webkit-user-select: none;
            user-select: none;
        }
        #mercari-without-ship-table .tabulator-cell[tabulator-field="sku"] {
            -webkit-user-select: text;
            user-select: text;
            cursor: text;
        }

        #mercWosOpSpriceModal.modal {
            align-items: flex-start;
            padding-top: 1.5rem;
        }
        #mercWosOpSpriceModal .merc-wos-op-modal-dialog {
            margin-top: 0;
        }
        #mercWosOpSpriceModal .merc-wos-op-drag-header {
            cursor: move;
            user-select: none;
            gap: 30px;
            padding: 2.4rem 1.5rem;
        }
        #mercWosOpSpriceModal .merc-wos-op-header-title {
            display: flex;
            align-items: center;
            gap: 30px;
            min-width: 0;
            font-size: 1.24rem;
            line-height: 1.2;
            white-space: nowrap;
        }
        #mercWosOpSpriceModal .merc-wos-op-header-img-wrap {
            flex: 0 0 auto;
            width: 120px;
            height: 120px;
            border-radius: 12px;
            overflow: hidden;
            background: #fff;
            cursor: zoom-in;
        }
        #mercWosOpSpriceModal .merc-wos-op-header-thumb {
            width: 120px !important;
            height: 120px !important;
            max-width: 120px !important;
            max-height: 120px !important;
            object-fit: cover !important;
            display: block;
        }
        #mercWosOpSpriceModal .merc-wos-op-metric-cell {
            text-align: center;
            font-weight: 700;
            vertical-align: middle;
        }
        #mercWosOpSpriceModal .merc-wos-op-price-row {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 6px;
            flex-wrap: wrap;
        }
        #mercWosOpSpriceModal .merc-wos-sop-icon-btn {
            border: 0;
            background: transparent;
            padding: 0;
            line-height: 0;
            cursor: pointer;
        }
        #mercWosOpSpriceModal .merc-wos-sop-icon-btn img {
            width: 36px;
            height: 36px;
            object-fit: contain;
            display: block;
        }
        #mercWosOpSpriceModal .merc-wos-sop-edit-btn {
            border: 0;
            background: transparent;
            padding: 0 2px;
            color: #6c757d;
            line-height: 1;
            cursor: pointer;
        }
        #mercWosOpSpriceModal .merc-wos-sop-edit-btn:hover {
            color: #0d6efd;
        }
        #mercWosOpSpriceModal .merc-wos-sop-sheet-input {
            width: 220px;
            display: none;
        }
        #mercWosOpSpriceModal .merc-wos-sop-sheet-input.is-open {
            display: inline-block;
        }
        #mercWosOpImgHoverPreview {
            position: fixed;
            display: none;
            z-index: 200080;
            pointer-events: none;
            max-width: min(640px, 90vw);
            max-height: 80vh;
            object-fit: contain;
            background: #fff;
            border-radius: 10px;
            padding: 6px;
            box-shadow: 0 8px 28px rgba(0,0,0,.25);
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
        'page_title' => 'Mercari w/o Ship - Analytics',
        'sub_title' => '',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif
                @if (session('error'))
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                <div class="d-flex align-items-center flex-wrap gap-2 ebay2-toolbar-row" data-tcb-toolbar>
                    {{-- INV filter (0 INV / INV > 0) --}}
                    <select id="inv-filter" class="form-select form-select-sm" style="width: 120px;"
                        title="Filter rows by inventory">
                        <option value="all">All INV</option>
                        <option value="zero">0 INV</option>
                        <option value="more">INV &gt; 0</option>
                    </select>

                    {{-- GPFT% slabs — match /ebay-tabulator-view --}}
                    <select id="gpft-filter" class="form-select form-select-sm" style="width: 120px;"
                        title="Filter rows by PFT% (gross profit margin)">
                        <option value="all">GPFT%</option>
                        <option value="negative">Negative</option>
                        <option value="0-10">0-10%</option>
                        <option value="10-20">10-20%</option>
                        <option value="20-30">20-30%</option>
                        <option value="30-40">30-40%</option>
                        <option value="40plus">Above 40%</option>
                    </select>

                    {{-- ROI% slabs — match /ebay-tabulator-view --}}
                    <select id="roi-filter" class="form-select form-select-sm" style="width: 120px;"
                        title="Filter rows by ROI%">
                        <option value="all">ROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-75">40–75%</option>
                        <option value="75-125">75–125%</option>
                        <option value="gt125">125%+</option>
                    </select>

                    <select id="nroi-filter" class="form-select form-select-sm" style="width: 120px;"
                        title="Filter rows by NROI% band (no Ads% on this page: NROI = ROI%)">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>

                    <select id="npft-filter" class="form-select form-select-sm" style="width: 120px;"
                        title="Filter rows by NPFT% band (NPFT = GPFT%)">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>

                    {{-- DIL% slabs — match /ebay-tabulator-view: red &lt;25, green 25–50, pink 50%+ --}}
                    <select id="dil-filter" class="form-select form-select-sm" style="width: 120px;"
                        title="Filter rows by Dil% (OV L30 / INV × 100)">
                        <option value="all">DIL%</option>
                        <option value="red">Red &lt;25%</option>
                        <option value="green">Green 25-50%</option>
                        <option value="pink">Pink 50%+</option>
                    </select>

                    {{-- Sold dropdown (mirrors Amazon tabulator + Mercari w/Ship + every other /pricing page).
                         Backed by the `sold` field (Mercari w/o Ship L30 sold qty — shown in the
                         "L30" column on this page; OV L30 lives in the `L30` field). --}}
                    <select id="sold-filter" class="form-select form-select-sm" style="width: 120px;"
                            title="Filter by Mercari L30 sold quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>
                    <select id="pl30-trend-filter" class="form-select form-select-sm flex-shrink-0" style="width: 110px;"
                        title="PMM L30 arrow: Up = PMM L30 &gt; MM L30, Down = PMM L30 &lt; MM L30, Equal = same">
                        <option value="all" selected>PMM L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>
                    <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search by Parent or SKU...">

                    <!-- Increase / Decrease / Same Price S Price controls -->
                    <div class="btn-group">
                        <button type="button" id="price-mode-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode"><i class="fas fa-percent"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end" id="mercwoship-price-pct-dropdown">
                            <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                        </ul>
                    </div>
                    <button id="clear-sprice-btn" class="btn btn-sm btn-danger" title="Clear SPRICE for selected SKUs (use the left checkbox column)" aria-label="Clear SPRICE"><i class="fas fa-eraser"></i></button>
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'mercari_without_ship', 'amzRuleMode' => 'dec'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'mercari_without_ship', 'amzRuleMode' => 'inc'])
                    <div id="discount-input-container" class="align-items-center gap-2" style="display: none;">
                        <span id="adjust-input-label" class="text-muted small d-none">Same Price ($):</span>
                        <span id="adjust-type-select-wrap">
                        <select id="adjust-type-select" class="form-select form-select-sm" style="width: 130px;">
                            <option value="percentage">Percentage (%)</option>
                            <option value="value">Value ($)</option>
                        </select>
                        </span>
                        <input type="number" id="adjust-amount-input" class="form-control form-control-sm"
                            placeholder="e.g. 10 or 2.50" step="0.1" min="0" style="width: 160px;">
                        <button id="apply-adjust-btn" class="btn btn-sm btn-success">
                            <i class="fas fa-check"></i> Apply
                        </button>
                        <span id="adjust-selected-count" class="text-muted small"></span>
                    </div>

                    <button type="button" id="export-btn" class="btn btn-sm btn-warning ms-auto"
                        title="Export current (filtered) rows to CSV">
                        <i class="fas fa-file-export"></i> Export
                    </button>
                    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'buttons', 'ebaySprcDilChannel' => 'mercari_woship'])
                    @include('partials.channel-pef-promo', ['channelPromoPart' => 'buttons', 'channelPromoChannel' => 'mercari_woship'])
                    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal"
                        data-bs-target="#priceSoldUploadModal" title="Upload Price &amp; Sold">
                        <i class="fas fa-upload"></i>
                    </button>
                </div>

                <!-- Summary Stats -->
                <div id="summary-stats" class="mt-1 p-2 bg-light rounded">
                    <div class="ebay2-summary-badge-row">
                        <div id="analytics-cards">
                            <x-analytics-card title="L30 · Sales & Profit">
                                <span class="badge bg-warning fs-6 p-2" id="revenue-badge" style="color: #000; font-weight: bold;" title="Total sales (Price × L30 sold)">Revenue: $0.00</span>
                                <span class="badge bg-success fs-6 p-2" id="avg-pft-badge" style="color: #fff; font-weight: bold;">PFT: 0%</span>
                                <span class="badge bg-primary fs-6 p-2" id="avg-roi-badge" style="color: #fff; font-weight: bold;">ROI: 0%</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing">
                                <span class="badge bg-secondary fs-6 p-2" id="missing-l-badge" style="color: #fff; font-weight: bold; cursor: pointer;" title="Click to filter: Price = 0 and NR/REQ = REQ">Missing L: 0</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'mercariwoship'])
                            </x-analytics-card>
                            <x-analytics-card title="Price & LMP Alerts">
                                @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'mercariwoship-price-gt-lmp-badge', 'pglChannelKey' => 'mercariwoship', 'pglPriceField' => 'price'])
                                @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'mercariwoship-price-lt80-lmp-badge', 'pltChannelKey' => 'mercariwoship', 'pltPriceField' => 'price'])
                                <span class="badge fs-6 p-2" id="mercariwoship-blue-triangle-badge"
                                    style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                    title="Blue triangle: S PRC ≠ Price. Click to show only those rows. Click again to clear.">
                                    <i class="fas fa-exclamation-triangle"></i> 0</span>
                                <x-analytics-push-price unavailable="Live price pushes are not available for this channel." />
                            </x-analytics-card>
                        </div>
                    </div>
                </div>

                <!-- Price & Sold Upload Modal -->
                <div class="modal fade" id="priceSoldUploadModal" tabindex="-1"
                    aria-labelledby="priceSoldUploadModalLabel" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <form action="{{ route('mercari.woship.price-sold.import') }}" method="POST"
                                enctype="multipart/form-data">
                                @csrf
                                <div class="modal-header">
                                    <h5 class="modal-title" id="priceSoldUploadModalLabel">Upload Price &amp; Sold</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label for="woshipPriceSoldFile" class="form-label">Select file (.xlsx, .xls, .csv)</label>
                                        <input type="file" id="woshipPriceSoldFile" name="excel_file"
                                            class="form-control" accept=".xlsx,.xls,.csv" required>
                                    </div>
                                    <a href="{{ route('mercari.woship.price-sold.sample') }}"
                                        class="btn btn-sm btn-outline-secondary">
                                        <i class="fas fa-download"></i> Download Sample
                                    </a>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-upload"></i> Upload
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div id="mercari-without-ship-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column;">
                    <div id="mercari-without-ship-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>
    @include('partials.channel-pef-promo', ['channelPromoPart' => 'modals', 'channelPromoChannel' => 'mercari_woship'])
    @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'modals', 'ebaySprcDilChannel' => 'mercari_woship'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'mercari_without_ship', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'mercari_without_ship', 'amzRuleMode' => 'inc'])

    <div class="modal fade" id="mercWosOpSpriceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog merc-wos-op-modal-dialog">
            <div class="modal-content">
                <div class="modal-header merc-wos-op-drag-header" style="background-color: #0d6efd;">
                    <h5 class="modal-title text-white merc-wos-op-header-title">
                        <span class="merc-wos-op-header-img-wrap" id="mercWosOpModalImgWrap" style="display:none;">
                            <img id="mercWosOpModalImg" class="merc-wos-op-header-thumb no-img-hover" data-no-img-hover alt="Product">
                        </span>
                        <span>Offer Sprice – <span id="mercWosOpModalSku"></span></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <table class="table table-bordered mb-0">
                        <tbody>
                            <tr>
                                <th style="width: 40%;">Offer Sprice</th>
                                <td>
                                    <div class="merc-wos-op-price-row">
                                        <span class="text-muted">$</span>
                                        <input type="number" class="form-control form-control-sm d-inline-block"
                                            id="mercWosOpSpriceInput" value="" step="0.01" min="0" placeholder="0.00"
                                            style="width: 90px; text-align: right;">
                                        <button type="button" class="merc-wos-sop-icon-btn" id="mercWosSopBtn"
                                            title="Double-click to open SOP sheet">
                                            <img src="{{ asset('images/sop-icon.png') }}" alt="SOP" class="no-img-hover" data-no-img-hover>
                                        </button>
                                        <button type="button" class="merc-wos-sop-edit-btn" id="mercWosSopEditBtn"
                                            title="Add / edit SOP sheet link">
                                            <i class="fas fa-pencil-alt"></i>
                                        </button>
                                        <input type="url" class="form-control form-control-sm merc-wos-sop-sheet-input"
                                            id="mercWosSopSheetInput" placeholder="Google Sheet URL"
                                            value="{{ $sopSheetUrl ?? '' }}"
                                            autocomplete="off" spellcheck="false">
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <th title="SGPFT% = ((price × factor − LP) / price) × 100 — without-ship (no Ship)">SGPFT%</th>
                                <td class="merc-wos-op-metric-cell" id="mercWosOpSgpft">-</td>
                            </tr>
                            <tr>
                                <th title="SGROI% = ((price × factor − LP) / LP) × 100 — without-ship (no Ship)">SGROI%</th>
                                <td class="merc-wos-op-metric-cell" id="mercWosOpSgroi">-</td>
                            </tr>
                            <tr>
                                <th title="SPFT% = SGPFT% − Ads%">SPFT%</th>
                                <td class="merc-wos-op-metric-cell" id="mercWosOpSpft">-</td>
                            </tr>
                            <tr>
                                <th title="SNROI% = ((price × factor − LP − price × Ads%) / LP) × 100">SNROI%</th>
                                <td class="merc-wos-op-metric-cell" id="mercWosOpSnroi">-</td>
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
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
    <script>
        @include('partials.channel-pef-promo', ['channelPromoPart' => 'script', 'channelPromoChannel' => 'mercari_woship'])
        @include('partials.ebay-sprc-dil', ['ebaySprcDilPart' => 'script', 'ebaySprcDilChannel' => 'mercari_woship'])
        @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'generic', 'temuRuleLiveLabel' => 'Price'])
        let table;
        let allTableData = [];

    /** Std Prc vs channel price: reduce / hold / increase → red / yellow / green. */
    function mercWosStdPrcChangeDotMeta(stdPrc, comparePrice) {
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

    function mercWosStdPrcChangeDotHtml(stdPrc, comparePrice) {
        const meta = mercWosStdPrcChangeDotMeta(stdPrc, comparePrice);
        if (!meta) return '';
        return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
            'background:' + meta.color + ';flex-shrink:0;" title="' + meta.title + ' — Std Prc (shared with Amazon)"></span>';
    }

    function applyMercWosStandardPriceToLinkedRows(sku, std, appliedSkus) {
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
            const rowSku = String(d.sku || d['(Child) sku'] || d.SKU).trim();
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
        applyMercWosStandardPriceToLinkedRows(sku, saved, detail.applied_skus);
    });


        // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only, never a push.
        // No CVR column / CVR trend on this page, so those options are left out (the modal hides them).
        const chRuleAdapter = {
            table: () => table,
            sku: d => d && d.sku,
            isParent: d => !!(d && (d.is_parent_summary || d.is_parent || String(d.sku || '').toUpperCase().indexOf('PARENT') === 0)),
            inv: d => parseFloat(d && d.INV) || 0,
            price: d => parseFloat(d && d.price) || 0,
            l30: d => parseFloat(d && d.L30) || 0,
            npft: d => parseFloat(d && d.PFT) || 0,   // page filter: NPFT = PFT column (PFT field)
            nroi: d => parseFloat(d && d.ROI) || 0,   // page filter: NROI = ROI column (ROI field)
            sold: d => parseFloat(d && d.sold) || 0,  // "L30" column (Mercari L30 sold)
            save: (sku, price, row) => {
                // Same endpoint + field the page's own Prc Mode Apply uses (saveMercariStatus: { sku, sprice }). No push.
                return new Promise(function(resolve, reject) {
                    $.ajax({
                        url: "{{ route('mercari.woship.tabulator.save-status') }}",
                        method: 'POST',
                        dataType: 'json',
                        data: { sku: sku, sprice: price, _token: '{{ csrf_token() }}' },
                        success: function(response) {
                            if (response && response.success === false) { reject(new Error('S PRC save failed')); return; }
                            resolve(Object.assign({}, response || {}));
                        },
                        error: function(xhr) { reject({ error: true, xhr: xhr }); }
                    });
                });
            },
            applySaved: (row, sku, price, response) => {
                const d = row.getData() || {};
                const lp = parseFloat(d.lp) || 0;
                let factor = parseFloat(d.factor != null ? d.factor : d._margin);
                if (!(factor > 0)) factor = 1;
                if (factor > 1) factor = factor / 100;
                const spft = price > 0 ? ((price * factor - lp) / price) * 100 : 0;   // no Ship on this page
                const sroi = lp > 0 ? ((price * factor - lp) / lp) * 100 : 0;
                try { if (window.amzSpriceClearedSkus) window.amzSpriceClearedSkus.delete(String(sku || '').trim().toUpperCase()); } catch (e) { /* ignore */ }
                const patch = (typeof chPromoSpricePatch === 'function') ? chPromoSpricePatch(price) : { SPRICE: price, sprice: price };
                patch.SPFT = Math.round(spft * 100) / 100;
                patch.SROI = Math.round(sroi * 100) / 100;
                patch.SPRICE_STATUS = null;
                row.update(patch);
                if (typeof chPromoPatchDatasetSprice === 'function') chPromoPatchDatasetSprice(sku, patch);
                try { row.reformat(); } catch (e) { /* ignore */ }
            },
            toast: (type, message) => {
                if (typeof chPromoToast === 'function') return chPromoToast(type, message);   // handles the page's showToast argument order
                if (window.toastr && typeof toastr[type] === 'function') return toastr[type](message);
                console.log(type, message);
            }
        };
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'mercari_without_ship', 'amzRuleMode' => 'dec'])
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'mercari_without_ship', 'amzRuleMode' => 'inc'])

        document.addEventListener('DOMContentLoaded', function() {
            table = new Tabulator("#mercari-without-ship-table", {
                ajaxURL: "{{ route('mercari.woship.tabulator.data') }}",
                ajaxResponse: function(url, params, response) {
                    const payload = response.data || response;
                    allTableData = Array.isArray(payload) ? payload : [];
                    if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
                    updateBadges(payload);
                    return payload;
                },
                layout: "fitData",
                layoutColumnsOnNewData: true,
                columnDefaults: { minWidth: 64 },
                pagination: true,
                paginationSize: 100,
                placeholder: "No Data Available",
                selectableRows: true,
                columns: [
                    {
                        field: "_select",
                        formatter: "rowSelection",
                        titleFormatter: "rowSelection",
                        titleFormatterParams: { rowRange: "active" },
                        headerSort: false,
                        hozAlign: "center",
                        width: 40,
                        frozen: true,
                        visible: true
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
                        visible: false,
                        formatter: function(cell) {
                            const val = cell.getValue();
                            return (val != null && String(val).trim() !== '') ? String(val).trim() : '—';
                        }
                    },
                    ParentExpand.columnDef(),
                    {
                        title: "Image",
                        field: "image_path",
                        hozAlign: "center",
                        width: 80,
                        headerSort: false,
                        formatter: function(cell) {
                            const imagePath = cell.getValue();
                            if (imagePath) {
                                return `<img src="${imagePath}" style="width: 40px; height: 40px; object-fit: cover; border-radius: 4px;" />`;
                            }
                            return '';
                        }
                    },
                    {
                        title: "SKU",
                        field: "sku",
                        sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                        frozen: true,
                        width: 200
                    },
                    {
                        title: "INV",
                        field: "INV",
                        hozAlign: "center",
                        width: 70,
                        sorter: "number",
                        formatter: function(cell) {
                            return Math.round(parseFloat(cell.getValue()) || 0);
                        }
                    },
                    {
                        title: "OV L30",
                        field: "L30",
                        hozAlign: "center",
                        width: 70,
                        sorter: "number",
                        formatter: function(cell) {
                            return Math.round(parseFloat(cell.getValue()) || 0);
                        }
                    },
                    {
                        title: "Dil",
                        field: "Dil",
                        hozAlign: "center",
                        width: 60,
                        sorter: function(a, b, aRow, bRow) {
                            const calcDil = (row) => {
                                const inv = parseFloat(row.INV) || 0;
                                const l30 = parseFloat(row.L30) || 0;
                                return inv === 0 ? 0 : (l30 / inv) * 100;
                            };
                            return calcDil(aRow.getData()) - calcDil(bRow.getData());
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const INV = parseFloat(rowData.INV) || 0;
                            const OVL30 = parseFloat(rowData.L30) || 0;

                            if (INV === 0) return '<span style="color: #a00211; font-weight: 600;">0%</span>';

                            const dil = (OVL30 / INV) * 100;
                            let color = '';
                            // Match /ebay-tabulator-view Dil slabs (red absorbs former yellow)
                            if (dil < 25) color = '#a00211';
                            else if (dil < 50) color = '#28a745';
                            else color = '#e83e8c';

                            return `<span style="color: ${color}; font-weight: 600;">${Math.round(dil)}%</span>`;
                        }
                    },
                    {
                        title: "L30",
                        field: "sold",
                        hozAlign: "center",
                        width: 70,
                        sorter: "number",
                        formatter: function(cell) {
                            return Math.round(parseFloat(cell.getValue()) || 0);
                        }
                    },
                    {
                        title: "MM L7 Sold",
                        field: "MM L7",
                        hozAlign: "center",
                        width: 60,
                        sorter: "number",
                        headerTooltip: "Units sold in the last 7 Pacific days (through today), from Mercari orders.",
                        formatter: function(cell) {
                            return Math.round(parseFloat(cell.getValue()) || 0);
                        }
                    },
                    {
                        title: "PMM L30",
                        field: "p_mm_l30",
                        hozAlign: "center",
                        width: 70,
                        sorter: "number",
                        headerTooltip: "Projected units sold (30-day pace) = MM L7 Sold \u00f7 7 \u00d7 30. Arrow compares PMM L30 vs MM L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                        mutator: function(value, data) {
                            return ((parseFloat(data["MM L7"]) || 0) / 7) * 30;
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData() || {};
                            const p = Math.round(parseFloat(cell.getValue()) || 0);
                            const l30 = Math.round(parseFloat(rowData["sold"]) || 0);
                            let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                            if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                            else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                            const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                            const tip = 'PMM L30 ' + p + ' vs MM L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                            return '<span style="white-space:nowrap;">' + p +
                                ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                        }
                    },
                    {
                        title: "Std Prc",
                        field: "STANDARD_PRICE",
                        hozAlign: "center",
                        headerTooltip: "Standard Price (Std Prc) — same shared value as /amazon-tabulator-view. Editable; saves to all Sku Link LMP siblings. Dot vs channel price.",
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
                            const comparePrice = parseFloat(d.price || 0) || 0;
                            const dot = mercWosStdPrcChangeDotHtml(std, comparePrice);

                            return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' + dot + ('$' + std.toFixed(2)) + (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(d) : '') + '</span>';
                        }
                    },
                    ...(typeof channelPromoAnalyticsColumns === 'function' ? channelPromoAnalyticsColumns() : (typeof channelPromoPricingColumns === 'function' ? channelPromoPricingColumns() : [])),
                    {
                        title: "Price",
                        field: "price",
                        hozAlign: "center",
                        width: 80,
                        sorter: "number",
                        formatter: function(cell) {
                            const value = parseFloat(cell.getValue()) || 0;
                            const rowData = cell.getRow().getData();
                            const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                            const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(value, rowData.lmp_price || rowData.lmp || rowData.LMP) : '');
                            return '$' + value.toFixed(2) + lmpTri + purpleTri;
                        }
                    },
                    {
                        title: "Missing L",
                        field: "missing_l",
                        hozAlign: "center",
                        headerSort: false,
                        width: 90,
                        visible: false,
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const price = parseFloat(row.price) || 0;
                            const nr = row.nr_req || '';
                            if (price === 0 && nr === 'REQ') {
                                return '<span style="color: #dc3545; font-weight: bold; background-color: #ffe6e6; padding: 2px 6px; border-radius: 3px;">M</span>';
                            }
                            return '';
                        }
                    },
                    {
                        title: "PFT",
                        field: "PFT",
                        hozAlign: "center",
                        width: 70,
                        sorter: "number",
                        formatter: function(cell) {
                            const value = parseFloat(cell.getValue()) || 0;
                            const color = value < 0 ? '#dc3545' : (value < 10 ? '#ffc107' : '#28a745');
                            return `<span style="color: ${color}; font-weight: 600;">${Math.round(value)}%</span>`;
                        }
                    },
                    {
                        title: "ROI",
                        field: "ROI",
                        hozAlign: "center",
                        width: 70,
                        sorter: "number",
                        formatter: function(cell) {
                            const value = parseFloat(cell.getValue()) || 0;
                            const color = value < 0 ? '#dc3545' : (value < 40 ? '#ffc107' : '#28a745');
                            return `<span style="color: ${color}; font-weight: 600;">${Math.round(value)}%</span>`;
                        }
                    },
                    {
                        title: "S PRC",
                        field: "SPRICE", cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); }, cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        hozAlign: "center",
                        width: 92,
                        sorter: function(a, b, aRow, bRow) {
                            const n = function(row) {
                                return (typeof mercWosDisplayedSprice === 'function') ? (mercWosDisplayedSprice(row.getData()) || 0) : 0;
                            };
                            return n(aRow) - n(bRow);
                        },
                        headerTooltip: "Std prc vs dil ON: S PRC = Std × (1 − discounts). Sprc Dil ON: (LP × (1 + target%/100)) / factor. Ship not used. Blue triangle = S PRC ≠ Price. Red text = S PRC > LMP.",
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            let value = (typeof mercWosDisplayedSprice === 'function')
                                ? Number(mercWosDisplayedSprice(d)) || 0
                                : 0;
                            if (!(value > 0)) return '';
                            const live = parseFloat(d.price) || 0;
                            const lmp = parseFloat(d.lmp_price || d.lmp || d.LMP) || 0;
                            const cap = window.SpriceLmpCap ? SpriceLmpCap.apply(d, value) : null;
                            const overLmp = cap ? cap.alert : (lmp > 0 && value + 0.0001 >= lmp);
                            const redTri = overLmp ? (cap ? cap.triangleHtml : '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="S PRC capped at LMP"></i>') : '';
                            const formatted = '$' + value.toFixed(2);
                            const priceHtml = overLmp
                                ? '<span style="color:#dc3545;font-weight:600;">' + formatted + '</span>'
                                : '<span style="font-weight:600;">' + formatted + '</span>';
                            const blueTri = (live > 0 && Math.round(value * 100) !== Math.round(live * 100))
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + value.toFixed(2) + ' ≠ Price $' + live.toFixed(2) + '"></i>'
                                : '';
                            return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">' + priceHtml + blueTri + '</span>';
                        }
                    },
                    {
                        title: "OP",
                        field: "op_sprice",
                        hozAlign: "center",
                        width: 50,
                        headerSort: true,
                        sorter: "number",
                        headerTooltip: "Offer Sprice calculator — stored on mercari_wo_ship tables, separate from S Price. Click to view Offer Sprice and SGPFT / SGROI / SPFT / SNROI.",
                        formatter: function(cell) {
                            return '<i class="fas fa-question-circle merc-wos-op-btn" title="Offer Sprice"'
                                + ' style="color:#0d6efd;font-size:15px;cursor:pointer;line-height:1;"></i>';
                        },
                        cellClick: function(e, cell) {
                            openMercWosOpSpriceModal(cell.getRow());
                        }
                    },
                    {
                        title: "SROI",
                        field: "SROI",
                        hozAlign: "center",
                        width: 70,
                        sorter: function(a, b, aRow, bRow) {
                            const n = function(row) {
                                const d = row.getData();
                                const p = (typeof mercWosDisplayedSprice === 'function') ? mercWosDisplayedSprice(d) : 0;
                                return p > 0 ? mercWosSpriceMetrics(d, p).sroi : 0;
                            };
                            return n(aRow) - n(bRow);
                        },
                        headerTooltip: "SROI of the S PRC column. ((S PRC × factor − LP) / LP) × 100. Ship not used.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const sprice = (typeof mercWosDisplayedSprice === 'function') ? mercWosDisplayedSprice(row) : 0;
                            if (!(sprice > 0)) return '—';
                            const value = mercWosSpriceMetrics(row, sprice).sroi;
                            const color = value < 0 ? '#dc3545' : (value < 40 ? '#ffc107' : '#28a745');
                            return `<span style="color: ${color}; font-weight: 600;">${Math.round(value)}%</span>`;
                        }
                    },
                    {
                        title: "NR",
                        field: "nr_req",
                        hozAlign: "center",
                        width: 90,
                        editor: "list",
                        editorParams: { values: { "REQ": "REQ", "NR": "NR" } },
                        formatter: function(cell) {
                            const v = cell.getValue();
                            if (!v) return '—';
                            const color = v === 'REQ' ? '#28a745' : '#dc3545';
                            return `<span title="${v}" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:${color};"></span>`;
                        },
                        cellEdited: function(cell) {
                            const d = cell.getRow().getData();
                            saveMercariStatus(d.sku, { nr_req: cell.getValue() });
                        }
                    },
                    {
                        title: "B/S",
                        field: "buyer_link",
                        hozAlign: "center",
                        headerSort: false,
                        width: 90,
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            let html = '';
                            if (row.buyer_link) {
                                html += `<a href="${row.buyer_link}" target="_blank" style="color:#007bff;text-decoration:underline;margin-right:6px;">B</a>`;
                            }
                            if (row.seller_link) {
                                html += `<a href="${row.seller_link}" target="_blank" style="color:#28a745;text-decoration:underline;">S</a>`;
                            }
                            return html || '—';
                        }
                    }
                ],
            });

            // Copying the SKU must not select the row. Tabulator's row click clears the
            // text selection and toggles the whole row; stop that click on the SKU cell.
            document.getElementById('mercari-without-ship-table').addEventListener('click', function(e) {
                if (e.target.closest && e.target.closest('.tabulator-cell[tabulator-field="sku"]')) {
                    e.stopPropagation();
                }
            }, true);

            if (typeof window.chPromoBindTableAutofit === 'function') {
                window.chPromoBindTableAutofit(table);
            }
            table.on('dataLoaded', function() {
                if (typeof window.chPromoAutofitColumns === 'function') {
                    window.chPromoAutofitColumns(table);
                }
            });

            table.on('cellEdited', function(cell) {
                const field = cell.getField();
                const row = cell.getRow();
                const data = row.getData();
                const value = cell.getValue();

                if (field === 'STANDARD_PRICE') {
                    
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
                            applyMercWosStandardPriceToLinkedRows(sku, saved, response.applied_skus);
                            const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                            if (typeof showToast === 'function') showToast(n > 1 ? ('Std Prc saved for ' + n + ' linked SKUs') : 'Std Prc saved', 'success');
                        },
                        error: function() {
                            if (typeof showToast === 'function') showToast('Failed to save Std Prc', 'error');
                        }
                    });
                    return;
                }
            });

            if (window.ParentExpand) {
                ParentExpand.configure({
                    parentField: 'Parent',
                    skuField: 'sku',
                    getTable: () => table,
                    getDataset: () => allTableData,
                    onAfterExpand: () => { if (typeof updateSummary === 'function') updateSummary(); },
                    onCollapse: () => { if (typeof applyAllFilters === 'function') applyAllFilters(); },
                });
                ParentExpand.bind();
            }

            // Update the adjust panel whenever row selection changes
            table.on("rowSelectionChanged", function(data, rows) {
                updateAdjustPanel();
            });

            const searchInput = document.getElementById('sku-search');
            if (searchInput) {
                // Funnel into applyAllFilters() so SKU search stacks with the Missing L
                // badge and the Sold dropdown (used to overwrite them with setFilter).
                searchInput.addEventListener('keyup', applyAllFilters);
            }

            // INV / GPFT% / ROI% / DIL% / Sold dropdowns — all funnel into applyAllFilters
            const invFilterEl = document.getElementById('inv-filter');
            if (invFilterEl) invFilterEl.addEventListener('change', applyAllFilters);

            const gpftFilterEl = document.getElementById('gpft-filter');
            if (gpftFilterEl) gpftFilterEl.addEventListener('change', applyAllFilters);

            const roiFilterEl = document.getElementById('roi-filter');
            if (roiFilterEl) roiFilterEl.addEventListener('change', applyAllFilters);
            const nroiFilterEl = document.getElementById('nroi-filter');
            if (nroiFilterEl) nroiFilterEl.addEventListener('change', applyAllFilters);
            const npftFilterEl = document.getElementById('npft-filter');
            if (npftFilterEl) npftFilterEl.addEventListener('change', applyAllFilters);

            const dilFilterEl = document.getElementById('dil-filter');
            if (dilFilterEl) dilFilterEl.addEventListener('change', applyAllFilters);

            const soldFilterEl = document.getElementById('sold-filter');
            if (soldFilterEl) soldFilterEl.addEventListener('change', applyAllFilters);
            const pl30TrendFilterEl = document.getElementById('pl30-trend-filter');
            if (pl30TrendFilterEl) pl30TrendFilterEl.addEventListener('change', applyAllFilters);

            // Export current (filtered) rows to CSV
            const exportBtn = document.getElementById('export-btn');
            if (exportBtn) {
                exportBtn.addEventListener('click', function() {
                    if (typeof table !== 'undefined' && table.download) {
                        table.download('csv', 'mercari-without-ship.csv');
                    }
                });
            }

            // Prc Mode dropdown: Decrease / Increase / Same Price / Target SNROI% / Target SGROI% / Cancel
            $(document).on('click', '#mercwoship-price-pct-dropdown a[data-mode]', function(e) {
                e.preventDefault();
                const m = $(this).data('mode');
                decreaseModeActive = (m === 'decrease');
                increaseModeActive = (m === 'increase');
                samePriceModeActive = (m === 'same');
                targetSnroiModeActive = (m === 'target_snroi');
                targetSgroiModeActive = (m === 'target_sgroi');
                const amtEl = document.getElementById('adjust-amount-input');
                if (amtEl) amtEl.value = '';
                syncPriceModeUi();
            });

            // Increase / Decrease / Same Price S Price — apply to selected rows
            const applyBtn = document.getElementById('apply-adjust-btn');
            if (applyBtn) {
                applyBtn.addEventListener('click', function() {
                    if (!decreaseModeActive && !increaseModeActive && !samePriceModeActive && !targetSnroiModeActive && !targetSgroiModeActive) {
                        alert('Turn on a Prc Mode first.');
                        return;
                    }
                    if (targetSnroiModeActive || targetSgroiModeActive) {
                        applyMercWosTargetPrice();
                        return;
                    }
                    const mode = samePriceModeActive ? 'same' : (increaseModeActive ? 'increase' : 'decrease');
                    const type = document.getElementById('adjust-type-select').value;
                    const amount = parseFloat(document.getElementById('adjust-amount-input').value);

                    const selectedRows = table.getSelectedRows();
                    if (selectedRows.length === 0) {
                        alert('Please select at least one row.');
                        return;
                    }
                    if (isNaN(amount) || amount <= 0) {
                        alert(samePriceModeActive ? 'Please enter a valid price.' : 'Please enter a valid amount.');
                        return;
                    }

                    selectedRows.forEach(function(row) {
                        const d = row.getData();
                        const basePrice = parseFloat(d.price) || 0;

                        // Decrease / Increase need a positive base Price; Same Price applies regardless.
                        if (mode !== 'same' && basePrice <= 0) return;

                        let newPrice;
                        if (mode === 'same') {
                            newPrice = Math.max(0.01, amount);
                        } else if (type === 'percentage') {
                            const decimal = amount / 100;
                            newPrice = mode === 'decrease' ? basePrice * (1 - decimal) : basePrice * (1 + decimal);
                        } else {
                            newPrice = mode === 'decrease' ? Math.max(0.01, basePrice - amount) : basePrice + amount;
                        }
                        newPrice = Math.max(0.01, newPrice);
                        newPrice = roundToRetailPrice(newPrice);
                        // Auto-bump to .49 only when Decrease/Increase would equal the source.
                        // Same Price honors the typed value exactly.
                        if (mode !== 'same' && newPrice.toFixed(2) === basePrice.toFixed(2)) {
                            newPrice = roundToRetailPrice49(newPrice);
                        }
                        newPrice = parseFloat(newPrice.toFixed(2));

                        // recompute SPFT/SROI from new sprice
                        const lp = parseFloat(d.lp) || 0;
                        const factor = parseFloat(d.factor) || 1;
                        const spft = newPrice > 0 ? ((newPrice * factor - lp) / newPrice) * 100 : 0;
                        const sroi = lp > 0 ? ((newPrice * factor - lp) / lp) * 100 : 0;

                        row.update({
                            sprice: newPrice,
                            SPFT: Math.round(spft * 100) / 100,
                            SROI: Math.round(sroi * 100) / 100
                        });
                        saveMercariStatus(d.sku, { sprice: newPrice });
                    });
                });
            }

            /** Clear SPRICE for the rows ticked in the checkbox column (same selection as Prc Mode Apply). */
            function clearSpriceForSelected() {
                const selectedRows = table.getSelectedRows().filter(function(row) {
                    const d = row.getData() || {};
                    if (!d.sku || d.is_parent || String(d.sku).toUpperCase().indexOf('PARENT') === 0) return false;
                    return !(typeof chPromoIsChildRow === 'function') || chPromoIsChildRow(d);
                });
                if (selectedRows.length === 0) {
                    const m = 'Please select SKUs first (pick a Prc Mode to show the checkboxes)';
                    if (window.toastr) toastr.error(m); else alert(m);
                    return;
                }
                if (!confirm('Are you sure you want to clear SPRICE for ' + selectedRows.length + ' selected SKU(s)?')) return;

                // The S PRC cell repaints the live rule price when nothing is stored, so remember the cleared SKUs
                // (shared Set, cleared by the rule switch): they stay blank until a rule switch or reload.
                const clearedSet = window.amzSpriceClearedSkus || (window.amzSpriceClearedSkus = new Set());
                const updates = [];
                selectedRows.forEach(function(row) {
                    const sku = row.getData().sku;
                    clearedSet.add(String(sku).trim().toUpperCase());
                    row.update({
                        sprice: 0, SPRICE: 0, has_custom_sprice: false,
                        SPFT: null, SROI: null, SGPFT: null, SGROI: null, SNROI: null,
                        SPRICE_STATUS: null, SPRICE_PUSHED_VALUE: null
                    });
                    try { row.reformat(); } catch (e) { /* ignore */ }
                    updates.push({ sku: sku, sprice: 0 });
                });

                const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                fetch("{{ route('mercari.woship.tabulator.save-status') }}", {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ updates: updates })
                }).then(function(res) {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    const m = 'SPRICE cleared for ' + updates.length + ' SKU(s)';
                    if (window.toastr) toastr.success(m); else console.info(m);
                }).catch(function(err) {
                    console.error('Failed to clear SPRICE', err);
                    if (window.toastr) toastr.error('Failed to clear SPRICE data'); else alert('Failed to clear SPRICE data');
                });
                if (typeof mercWosRefreshSpriceCells === 'function') mercWosRefreshSpriceCells();
            }
            const clearSpriceBtn = document.getElementById('clear-sprice-btn');
            if (clearSpriceBtn) clearSpriceBtn.addEventListener('click', clearSpriceForSelected);

            /*
             * Target SNROI% / Target SGROI% (Prc Mode dropdown). Inverts this page's S ROI formula
             * (mercWosSpriceMetrics: ship is NOT used): SGROI% = (S*factor - LP) / LP * 100
             *   -> S = LP*(1+T/100) / factor
             * SNROI% = SGROI% - Ads% * S / LP (Ads% = row ads_pct, else chPromoAdsFrac()*100, as in the Offer Sprice modal)
             *   -> S = LP*(1+T/100) / (factor - Ads/100)
             * Exact 2-decimal price (no .99 retail snapping), saved via saveMercariStatus(sku, { sprice }).
             */
            function applyMercWosTargetPrice() {
                const isSnroi = targetSnroiModeActive;
                const label = isSnroi ? 'SNROI%' : 'SGROI%';
                const rawInput = document.getElementById('adjust-amount-input').value;
                const target = parseFloat(String(rawInput).replace(',', '.'));
                const selectedRows = table.getSelectedRows();
                if (selectedRows.length === 0) {
                    alert('Please select at least one row.');
                    return;
                }
                if (rawInput === '' || rawInput == null || !isFinite(target)) {
                    alert('Please enter a valid Target ' + label + ' (a number, can be negative).');
                    return;
                }
                let updatedCount = 0, skippedCount = 0;
                selectedRows.forEach(function(row) {
                    const d = row.getData();
                    const lp = parseFloat(d.lp != null && d.lp !== '' ? d.lp : d.LP) || 0;
                    let factor = parseFloat(d.factor != null ? d.factor : d._margin);
                    if (!(factor > 0)) factor = 1;
                    if (factor > 1) factor = factor / 100;
                    let ads = 0;
                    if (isSnroi) {
                        ads = parseFloat(d.ads_pct)
                            || (typeof chPromoAdsFrac === 'function' ? ((chPromoAdsFrac() || 0) * 100) : 0)
                            || 0;
                    }
                    const denom = factor - ads / 100;
                    if (!(lp > 0) || !(denom > 0)) { skippedCount++; return; }
                    const newPrice = +((lp * (1 + target / 100)) / denom).toFixed(2);
                    if (!isFinite(newPrice) || newPrice <= 0) { skippedCount++; return; }

                    const spft = ((newPrice * factor - lp) / newPrice) * 100;
                    const sroi = ((newPrice * factor - lp) / lp) * 100;
                    row.update({
                        sprice: newPrice,
                        SPFT: Math.round(spft * 100) / 100,
                        SROI: Math.round(sroi * 100) / 100
                    });
                    saveMercariStatus(d.sku, { sprice: newPrice });
                    updatedCount++;
                });

                if (updatedCount === 0) {
                    alert('No selected rows have a usable LP > 0 (' + skippedCount + ' skipped).');
                    return;
                }
                const msg = 'Target ' + label + ' ' + target + '% applied to ' + updatedCount + ' SKU(s)'
                    + (skippedCount > 0 ? ' (' + skippedCount + ' skipped)' : '');
                if (window.toastr) toastr.success(msg); else console.info(msg);
            }

            // Missing L badge — click to toggle. Filter logic now lives in applyAllFilters()
            // so Missing L stacks with the SKU search and the Sold dropdown (used to
            // overwrite them via direct setFilter/clearFilter calls).
            const missingLBadge = document.getElementById('missing-l-badge');
            if (missingLBadge) {
                missingLBadge.addEventListener('click', function() {
                    missingLFilterActive = !missingLFilterActive;
                    const mCol = table.getColumn('missing_l');
                    if (missingLFilterActive) {
                        if (mCol) mCol.show();
                        missingLBadge.classList.remove('bg-secondary');
                        missingLBadge.classList.add('bg-dark');
                    } else {
                        if (mCol) mCol.hide();
                        missingLBadge.classList.remove('bg-dark');
                        missingLBadge.classList.add('bg-secondary');
                    }
                    applyAllFilters();
                });
            }
        });

        // Round to retail pricing (same as ebay-tabulator-view)
        function roundToRetailPrice(price) {
            price = parseFloat(price) || 0;
            if (price < 20.99) {
                return +price.toFixed(2);
            }
            const roundedDollar = Math.ceil(price);
            return +(roundedDollar - 0.01).toFixed(2);
        }
        // .49 endings fallback — used when .99 would match the current price
        function roundToRetailPrice49(price) {
            price = parseFloat(price) || 0;
            if (price < 20.99) {
                return +price.toFixed(2);
            }
            const roundedDollar = Math.ceil(price);
            return +(roundedDollar - 0.51).toFixed(2);
        }

        let missingLFilterActive = false;
        let priceGtLmpFilterActive = false;
        let priceLt80LmpFilterActive = false;
        let blueTriangleFilterActive = false;

        function mercWosSpriceRule() {
            if (typeof window.spriceActiveRule === 'function') return window.spriceActiveRule();
            return 'std';
        }
        function mercWosDisplayedSprice(data) {
            if (!data) return 0;
            if (typeof chPromoIsChildRow === 'function' && !chPromoIsChildRow(data)) return 0;
            // SKUs cleared with the Clear SPRICE button stay blank (no rule repaint) until a rule switch / reload,
            // or until a new S PRC is saved for them.
            if (window.amzSpriceClearedSkus && window.amzSpriceClearedSkus.size
                && window.amzSpriceClearedSkus.has(String(data.sku || '').trim().toUpperCase())
                && !(parseFloat(data.sprice != null ? data.sprice : data.SPRICE) > 0)) return 0;
            // Both switches OFF: no rule prices anything, the page shows the saved S PRC as it is.
            if (mercWosSpriceRule() === 'none') {
                if (typeof chPromoTableSprice === 'function') {
                    const savedNone = Number(chPromoTableSprice(data)) || 0;
                    if (savedNone > 0) return savedNone;
                }
                return parseFloat(data.sprice != null ? data.sprice : data.SPRICE) || 0;
            }
            if (mercWosSpriceRule() === 'dil') {
                if (typeof ebaySprcDilForRow === 'function') {
                    const dil = Number(ebaySprcDilForRow(data)) || 0;
                    if (dil > 0) return +dil.toFixed(2);
                }
                return 0;
            }
            if (typeof window.chStdPriceForRow === 'function') {
                const stdRule = Number(window.chStdPriceForRow(data)) || 0;
                if (stdRule > 0) return +stdRule.toFixed(2);
            }
            return 0;
        }
        function mercWosSpriceMetrics(data, sprice) {
            const lp = parseFloat(data && (data.lp != null && data.lp !== '' ? data.lp : data.LP)) || 0;
            let factor = parseFloat(data && (data.factor != null ? data.factor : data._margin));
            if (!(factor > 0)) factor = 1;
            if (factor > 1) factor = factor / 100;
            const s = parseFloat(sprice) || 0;
            const profit = (s * factor) - lp;
            return {
                spft: s > 0 ? Math.round((profit / s) * 100) : 0,
                sroi: lp > 0 ? Math.round((profit / lp) * 100) : 0,
            };
        }
        function mercWosRowSpriceForAlert(data) {
            return mercWosDisplayedSprice(data);
        }
        function mercWosRefreshSpriceCells() {
            if (typeof table === 'undefined' || !table || typeof table.getRows !== 'function') return;
            try {
                (table.getRows('visible') || []).forEach(function(row) {
                    try { if (row && typeof row.reformat === 'function') row.reformat(); } catch (e) { /* ignore */ }
                });
            } catch (e2) { /* ignore */ }
        }
        window.mercWosDisplayedSprice = mercWosDisplayedSprice;
        window.mercWosRefreshSpriceCells = mercWosRefreshSpriceCells;
        function mercWosHasBlueTriangle(data) {
            if (!data) return false;
            if (!(parseFloat(data.INV) > 0)) return false;
            const sprice = mercWosRowSpriceForAlert(data);
            const price = parseFloat(data.price) || 0;
            return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
        }
        window.mercWosHasBlueTriangle = mercWosHasBlueTriangle;
        function syncMercWosTriangleBadgeState() {
            $('#mercariwoship-blue-triangle-badge').css({
                outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: blueTriangleFilterActive ? '2px' : ''
            });
        }

        let decreaseModeActive = false;
        let increaseModeActive = false;
        let samePriceModeActive = false;
        let targetSnroiModeActive = false;
        let targetSgroiModeActive = false;

        // Show the adjust panel only when a mode is active AND rows are selected
        function updateAdjustPanel() {
            const container = document.getElementById('discount-input-container');
            const countEl = document.getElementById('adjust-selected-count');
            const selectedCount = (typeof table !== 'undefined' && table.getSelectedRows)
                ? table.getSelectedRows().length
                : 0;
            const modeOn = decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive;
            if (countEl) countEl.textContent = selectedCount ? (selectedCount + ' selected') : '';
            if (container) container.style.display = (modeOn && selectedCount > 0) ? 'flex' : 'none';
        }

        // Swap the adjust-input panel between %/$ and Same Price modes.
        function syncAdjustInputUi() {
            const wrap = document.getElementById('adjust-type-select-wrap');
            const label = document.getElementById('adjust-input-label');
            const input = document.getElementById('adjust-amount-input');
            const applyBtn = document.getElementById('apply-adjust-btn');
            if (targetSnroiModeActive || targetSgroiModeActive) {
                if (wrap) wrap.style.display = 'none';
                if (label) {
                    label.classList.remove('d-none');
                    label.textContent = targetSnroiModeActive ? 'Target SNROI (%):' : 'Target SGROI (%):';
                }
                if (input) {
                    input.setAttribute('placeholder', 'e.g. 25 (can be negative)');
                    input.setAttribute('step', '0.1');
                    input.removeAttribute('min');
                    input.removeAttribute('max');
                }
                if (applyBtn) applyBtn.innerHTML = '<i class="fas fa-check"></i> Apply ' + (targetSnroiModeActive ? 'SNROI%' : 'SGROI%');
            } else if (samePriceModeActive) {
                if (wrap) wrap.style.display = 'none';
                if (label) { label.classList.remove('d-none'); label.textContent = 'Same Price ($):'; }
                if (input) {
                    input.setAttribute('placeholder', 'Enter price (e.g. 19.99)');
                    input.setAttribute('step', '0.01');
                }
                if (applyBtn) applyBtn.innerHTML = '<i class="fas fa-check"></i> Apply Same Price';
            } else {
                if (wrap) wrap.style.display = '';
                if (label) label.classList.add('d-none');
                if (input) {
                    input.setAttribute('placeholder', 'e.g. 10 or 2.50');
                    input.setAttribute('step', '0.1');
                    input.setAttribute('min', '0');
                }
                if (applyBtn) applyBtn.innerHTML = '<i class="fas fa-check"></i> Apply';
            }
        }

        function syncPriceModeUi() {
            const btn = document.getElementById('price-mode-btn');
            const selectCol = (typeof table !== 'undefined' && table.getColumn) ? table.getColumn('_select') : null;

            btn.classList.remove('btn-primary', 'btn-secondary', 'btn-danger', 'btn-success', 'btn-info', 'btn-warning',
                'btn-outline-primary', 'btn-outline-secondary', 'btn-outline-danger', 'btn-outline-success');

            if (decreaseModeActive) {
                btn.classList.add('btn-warning');
                btn.innerHTML = '<i class="fas fa-minus-circle"></i> Decrease';
                if (selectCol) selectCol.show();
            } else if (increaseModeActive) {
                btn.classList.add('btn-success');
                btn.innerHTML = '<i class="fas fa-plus-circle"></i> Increase';
                if (selectCol) selectCol.show();
            } else if (samePriceModeActive) {
                btn.classList.add('btn-info');
                btn.innerHTML = '<i class="fas fa-equals"></i> Same Price';
                if (selectCol) selectCol.show();
            } else if (targetSnroiModeActive || targetSgroiModeActive) {
                btn.classList.add('btn-info');
                btn.innerHTML = '<i class="fas fa-bullseye"></i> ' + (targetSnroiModeActive ? 'Target SNROI%' : 'Target SGROI%');
                if (selectCol) selectCol.show();
            } else {
                btn.classList.add('btn-primary');
                btn.innerHTML = '<i class="fas fa-percent"></i>';
                // Keep the selection checkbox column always visible (do not hide or clear selection).
                if (selectCol) selectCol.show();
            }
            syncAdjustInputUi();
            updateAdjustPanel();
        }

        function missingLFilter(row) {
            const price = parseFloat(row.price) || 0;
            const nr = row.nr_req || '';
            return price === 0 && nr === 'REQ';
        }

        // Unified filter — combines SKU/Parent search, the Missing L badge toggle, and
        // the Sold dropdown into one Tabulator filter so they STACK instead of
        // overwriting each other (matches the Mercari w/Ship pattern). All three filter
        // entry points (search keyup, badge click, Sold dropdown change) call this.
        function applyAllFilters() {
            if (window.ParentExpand && ParentExpand.isExpanded()) {
                ParentExpand.beforeFilters(function(){ applyAllFilters(); });
                return;
            }
            if (typeof table === 'undefined' || !table || !table.setFilter) return;

            const searchEl = document.getElementById('sku-search');
            const skuSearch = (searchEl ? (searchEl.value || '') : '').trim().toLowerCase();

            const invEl = document.getElementById('inv-filter');
            const invFilter = invEl ? invEl.value : 'all';

            const gpftEl = document.getElementById('gpft-filter');
            const gpftFilter = gpftEl ? gpftEl.value : 'all';

            const roiEl = document.getElementById('roi-filter');
            const roiFilter = roiEl ? roiEl.value : 'all';

            const nroiEl = document.getElementById('nroi-filter');
            const nroiFilter = nroiEl ? nroiEl.value : 'all';

            const npftEl = document.getElementById('npft-filter');
            const npftFilter = npftEl ? npftEl.value : 'all';

            const dilEl = document.getElementById('dil-filter');
            const dilFilter = dilEl ? dilEl.value : 'all';

            const soldEl = document.getElementById('sold-filter');
            const soldFilter = soldEl ? soldEl.value : 'all';

            const pl30TrendEl = document.getElementById('pl30-trend-filter');
            const pl30TrendFilter = pl30TrendEl ? pl30TrendEl.value : 'all';

            table.setFilter(function(row) {
                // SKU / Parent search
                if (skuSearch) {
                    const sku = String(row.sku || '').toLowerCase();
                    const parent = String(row.Parent || '').toLowerCase();
                    if (sku.indexOf(skuSearch) === -1 && parent.indexOf(skuSearch) === -1) return false;
                }

                // Missing L (price = 0 and NR/REQ = REQ) — only when the badge is toggled on
                if (missingLFilterActive && !missingLFilter(row)) return false;
                if (priceGtLmpFilterActive && window.PriceGtLmpBadge && !PriceGtLmpBadge.hasRedTriangle(row, 'price')) {
                    return false;
                }
                if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge && !PriceLt80LmpBadge.hasPurpleTriangle(row, 'price')) {
                    return false;
                }
                if (blueTriangleFilterActive && !mercWosHasBlueTriangle(row)) {
                    return false;
                }

                // INV filter (0 INV / INV > 0)
                if (invFilter && invFilter !== 'all') {
                    const inv = parseFloat(row.INV) || 0;
                    if (invFilter === 'zero' && !(inv === 0)) return false;
                    if (invFilter === 'more' && !(inv > 0))   return false;
                }

                // GPFT% (PFT column) — ebay slabs
                if (gpftFilter && gpftFilter !== 'all') {
                    const gpft = parseFloat(row.PFT) || 0;
                    if (gpftFilter === 'negative' && !(gpft < 0)) return false;
                    if (gpftFilter === '0-10'    && !(gpft >= 0 && gpft < 10))  return false;
                    if (gpftFilter === '10-20'   && !(gpft >= 10 && gpft < 20)) return false;
                    if (gpftFilter === '20-30'   && !(gpft >= 20 && gpft < 30)) return false;
                    if (gpftFilter === '30-40'   && !(gpft >= 30 && gpft < 40)) return false;
                    if (gpftFilter === '40plus'  && !(gpft >= 40))              return false;
                }

                // ROI% — ebay slabs
                if (roiFilter && roiFilter !== 'all') {
                    const roiVal = parseFloat(row.ROI) || 0;
                    if (roiFilter === 'lt40'   && !(roiVal < 40))                 return false;
                    if (roiFilter === '40-75'  && !(roiVal >= 40 && roiVal < 75))  return false;
                    if (roiFilter === '75-125' && !(roiVal >= 75 && roiVal < 125)) return false;
                    if (roiFilter === 'gt125'  && !(roiVal >= 125))                return false;
                }

                // NROI% bands — no Ads% on this page, so NROI = ROI column (ROI field)
                if (nroiFilter && nroiFilter !== 'all') {
                    const nroi = parseFloat(row.ROI) || 0;
                    if (nroiFilter === 'lt-40'   && !(nroi < 40))                 return false;
                    if (nroiFilter === '40-70'   && !(nroi >= 40 && nroi < 70))   return false;
                    if (nroiFilter === '70-125'  && !(nroi >= 70 && nroi < 125))  return false;
                    if (nroiFilter === 'gte-125' && !(nroi >= 125))               return false;
                }

                // NPFT% bands — NPFT = PFT column (PFT field)
                if (npftFilter && npftFilter !== 'all') {
                    const npft = parseFloat(row.PFT) || 0;
                    if (npftFilter === 'lte-10' && !(npft <= 10))                 return false;
                    if (npftFilter === '10-20'  && !(npft > 10 && npft < 20))     return false;
                    if (npftFilter === '20-33'  && !(npft >= 20 && npft < 33))    return false;
                    if (npftFilter === 'gte-33' && !(npft >= 33))                 return false;
                }

                // DIL% — ebay slabs: red <25, green 25–50, pink 50%+
                if (dilFilter && dilFilter !== 'all') {
                    const inv = parseFloat(row.INV) || 0;
                    const l30 = parseFloat(row.L30) || 0;
                    const dil = inv === 0 ? 0 : (l30 / inv) * 100;
                    if (dilFilter === 'red'   && !(dil < 25))             return false;
                    if (dilFilter === 'green' && !(dil >= 25 && dil < 50)) return false;
                    if (dilFilter === 'pink'  && !(dil >= 50))             return false;
                }

                // Sold filter (Mercari w/o Ship L30 sold qty — `sold` field).
                if (soldFilter && soldFilter !== 'all') {
                    const soldQty = parseFloat(row.sold) || 0;
                    if (soldFilter === 'sold' && !(soldQty > 0))   return false;
                    if (soldFilter === 'zero' && !(soldQty === 0)) return false;
                }

                // PMM L30 arrow filter (same rounded rule as the PMM L30 column arrow)
                if (pl30TrendFilter && pl30TrendFilter !== 'all') {
                    const p = Math.round(((parseFloat(row["MM L7"]) || 0) / 7) * 30);
                    const l30 = Math.round(parseFloat(row.sold) || 0);
                    if (pl30TrendFilter === 'up'    && !(p > l30))   return false;
                    if (pl30TrendFilter === 'down'  && !(p < l30))   return false;
                    if (pl30TrendFilter === 'equal' && !(p === l30)) return false;
                }

                return true;
            });
        }

        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.bind({
                badge: '#mercariwoship-price-gt-lmp-badge',
                getActive: function() { return priceGtLmpFilterActive; },
                onToggle: function(on) {
                    priceGtLmpFilterActive = on;
                    if (on) blueTriangleFilterActive = false;
                    applyAllFilters();
                }
            });
        }
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.bind({
                badge: '#mercariwoship-price-lt80-lmp-badge',
                getActive: function() { return priceLt80LmpFilterActive; },
                onToggle: function(on) {
                    priceLt80LmpFilterActive = on;
                    if (on) blueTriangleFilterActive = false;
                    applyAllFilters();
                }
            });
        }
        $('#mercariwoship-blue-triangle-badge').on('click', function() {
            blueTriangleFilterActive = !blueTriangleFilterActive;
            if (blueTriangleFilterActive) {
                priceGtLmpFilterActive = false;
                priceLt80LmpFilterActive = false;
            }
            applyAllFilters();
            syncMercWosTriangleBadgeState();
        });

        function updateBadges(data) {
            data = data || [];
            let pftSum = 0, roiSum = 0, count = 0, missingL = 0, revenue = 0;
            data.forEach(function(row) {
                // Missing L: price = 0 and NR/REQ = REQ
                const nr = row.nr_req || '';
                const price = parseFloat(row.price) || 0;
                if (price === 0 && nr === 'REQ') {
                    missingL++;
                }

                // Revenue: price × L30 sold units
                revenue += price * (parseFloat(row.sold) || 0);

                if (price <= 0) return; // only rows with a price contribute
                pftSum += parseFloat(row.PFT) || 0;
                roiSum += parseFloat(row.ROI) || 0;
                count++;
            });
            const avgPft = count > 0 ? pftSum / count : 0;
            const avgRoi = count > 0 ? roiSum / count : 0;
            document.getElementById('avg-pft-badge').textContent = 'PFT: ' + Math.round(avgPft) + '%';
            document.getElementById('avg-roi-badge').textContent = 'ROI: ' + Math.round(avgRoi) + '%';
            document.getElementById('missing-l-badge').textContent = 'Missing L: ' + missingL;
            if (window.PriceGtLmpBadge && table) {
                PriceGtLmpBadge.update('#mercariwoship-price-gt-lmp-badge', table.getData(), 'mercariwoship', 'price');
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.update('#mercariwoship-price-lt80-lmp-badge', table.getData(), 'mercariwoship', 'price');
                }
            }
            let blueTriangleCount = 0;
            (table ? table.getData() : data).forEach(function(row) {
                if (mercWosHasBlueTriangle(row)) blueTriangleCount++;
            });
            $('#mercariwoship-blue-triangle-badge').html(
                '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
            );
            if (typeof syncMercWosTriangleBadgeState === 'function') syncMercWosTriangleBadgeState();
            document.getElementById('revenue-badge').textContent = 'Revenue: $' + revenue.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        
            if (window.AnalyticsDilBadge) {
                var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                    : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                    : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                    : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                AnalyticsDilBadge.paintFromRows(__dilRows);
            }
        }

        function saveMercariStatus(sku, payload) {
            const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            fetch("{{ route('mercari.woship.tabulator.save-status') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token
                },
                body: JSON.stringify(Object.assign({ sku: sku }, payload))
            }).catch(function(err) {
                console.error('Failed to save status', err);
            });
        }

        function mercWosRowSpriceForOffer(data) {
            if (!data) return 0;
            if (typeof chPromoTableSprice === 'function') {
                const saved = Number(chPromoTableSprice(data)) || 0;
                if (saved > 0) return saved;
            }
            return parseFloat(data.SPRICE != null ? data.SPRICE : data.sprice) || 0;
        }

        let mercWosOpModalRow = null;
        let mercWosOpModalCalc = { lp: 0, factor: 1, ads: 0 };

        function mercWosPaintOpMetric(sel, value, field) {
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

        function mercWosOpSpriceMetrics(opSprice, lp, factor, adsPct) {
            opSprice = parseFloat(opSprice) || 0;
            lp = parseFloat(lp) || 0;
            factor = parseFloat(factor) || 1;
            adsPct = parseFloat(adsPct) || 0;
            if (opSprice <= 0) {
                return { sgpft: null, sgroi: null, spft: null, snroi: null };
            }
            const sgpft = ((opSprice * factor - lp) / opSprice) * 100;
            const sgroi = lp > 0 ? ((opSprice * factor - lp) / lp) * 100 : 0;
            const spft = sgpft - adsPct;
            const snroi = lp > 0
                ? ((opSprice * factor - lp - opSprice * (adsPct / 100)) / lp) * 100
                : 0;
            return { sgpft: sgpft, sgroi: sgroi, spft: spft, snroi: snroi };
        }

        function mercWosRefreshOpModalMetrics() {
            const modal = document.getElementById('mercWosOpSpriceModal');
            if (!modal) return;
            const c = mercWosOpModalCalc || {};
            const metrics = mercWosOpSpriceMetrics(
                parseFloat((document.getElementById('mercWosOpSpriceInput') || {}).value) || 0,
                c.lp != null ? c.lp : modal.getAttribute('data-lp'),
                c.factor != null ? c.factor : modal.getAttribute('data-factor'),
                c.ads != null ? c.ads : modal.getAttribute('data-ads')
            );
            mercWosPaintOpMetric('#mercWosOpSgpft', metrics.sgpft, 'SGPFT');
            mercWosPaintOpMetric('#mercWosOpSgroi', metrics.sgroi, 'SGROI');
            mercWosPaintOpMetric('#mercWosOpSpft', metrics.spft, 'SPFT');
            mercWosPaintOpMetric('#mercWosOpSnroi', metrics.snroi, 'SNROI');
        }

        function openMercWosOpSpriceModal(row) {
            if (!row) return;
            mercWosOpModalRow = row;
            const d = row.getData() || {};
            const sku = d.sku || '';
            const lp = parseFloat(d.lp) || 0;
            const factor = parseFloat(d.factor) || 1;
            const ads = parseFloat(d.ads_pct)
                || (typeof chPromoAdsFrac === 'function' ? ((chPromoAdsFrac() || 0) * 100) : 0)
                || 0;
            mercWosOpModalCalc = { lp: lp, factor: factor, ads: ads };
            const sVal = mercWosRowSpriceForOffer(d);
            const modalEl = document.getElementById('mercWosOpSpriceModal');
            const skuEl = document.getElementById('mercWosOpModalSku');
            const input = document.getElementById('mercWosOpSpriceInput');
            if (!modalEl || !input) return;
            if (skuEl) skuEl.textContent = sku || '—';
            const imgWrap = document.getElementById('mercWosOpModalImgWrap');
            const imgEl = document.getElementById('mercWosOpModalImg');
            const imgSrc = String(d.image_path || '').trim();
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
            modalEl.setAttribute('data-factor', String(factor));
            modalEl.setAttribute('data-ads', String(ads));
            input.value = (isFinite(sVal) && sVal > 0) ? Number(sVal).toFixed(2) : '';
            mercWosRefreshOpModalMetrics();
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        (function initMercWosOpSpriceModal() {
            const modal = document.getElementById('mercWosOpSpriceModal');
            const input = document.getElementById('mercWosOpSpriceInput');
            const sopBtn = document.getElementById('mercWosSopBtn');
            const sopEditBtn = document.getElementById('mercWosSopEditBtn');
            const sopSheetInput = document.getElementById('mercWosSopSheetInput');
            if (!modal || !input) return;

            function mercWosSopSheetUrl() {
                return String((sopSheetInput && sopSheetInput.value) || '').trim();
            }
            function mercWosOpenSopSheetEditor() {
                if (!sopSheetInput) return;
                sopSheetInput.classList.add('is-open');
                sopSheetInput.focus();
                sopSheetInput.select();
            }
            function mercWosSaveSopSheetUrl() {
                if (!sopSheetInput) return;
                const url = mercWosSopSheetUrl();
                const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                fetch("{{ route('mercari.woship.tabulator.sop-sheet') }}", {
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

            input.addEventListener('input', mercWosRefreshOpModalMetrics);
            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    mercWosRefreshOpModalMetrics();
                }
            });
            if (sopBtn) {
                sopBtn.addEventListener('click', function(e) { e.preventDefault(); });
                sopBtn.addEventListener('dblclick', function(e) {
                    e.preventDefault();
                    const url = mercWosSopSheetUrl();
                    if (!url) {
                        mercWosOpenSopSheetEditor();
                        return;
                    }
                    window.open(url, '_blank', 'noopener,noreferrer');
                });
            }
            if (sopEditBtn) {
                sopEditBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    if (sopSheetInput && sopSheetInput.classList.contains('is-open')) {
                        mercWosSaveSopSheetUrl();
                    } else {
                        mercWosOpenSopSheetEditor();
                    }
                });
            }
            if (sopSheetInput) {
                sopSheetInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        mercWosSaveSopSheetUrl();
                    } else if (e.key === 'Escape') {
                        e.preventDefault();
                        sopSheetInput.classList.remove('is-open');
                    }
                });
                sopSheetInput.addEventListener('blur', function() {
                    if (sopSheetInput.classList.contains('is-open')) {
                        mercWosSaveSopSheetUrl();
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
                mercWosRefreshOpModalMetrics();
                input.focus();
                input.select();
            });

            let startX = 0, startY = 0, startLeft = 0, startTop = 0;
            const header = modal.querySelector('.merc-wos-op-drag-header');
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
            function mercWosOpImgPreview() {
                let el = document.getElementById('mercWosOpImgHoverPreview');
                if (el) return el;
                el = document.createElement('img');
                el.id = 'mercWosOpImgHoverPreview';
                el.alt = '';
                document.body.appendChild(el);
                return el;
            }
            function mercWosOpPlacePreview(e) {
                const preview = mercWosOpImgPreview();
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
            const imgWrap = document.getElementById('mercWosOpModalImgWrap');
            if (imgWrap) {
                imgWrap.addEventListener('mouseenter', function(e) {
                    const img = document.getElementById('mercWosOpModalImg');
                    const src = img && (img.currentSrc || img.src);
                    if (!src) return;
                    const preview = mercWosOpImgPreview();
                    preview.src = src;
                    preview.style.display = 'block';
                    mercWosOpPlacePreview(e);
                });
                imgWrap.addEventListener('mousemove', mercWosOpPlacePreview);
                imgWrap.addEventListener('mouseleave', function() {
                    const preview = document.getElementById('mercWosOpImgHoverPreview');
                    if (preview) preview.style.display = 'none';
                });
            }
            modal.addEventListener('hidden.bs.modal', function() {
                const preview = document.getElementById('mercWosOpImgHoverPreview');
                if (preview) preview.style.display = 'none';
            });
            header.addEventListener('mousedown', function(e) {
                if (e.target.closest('.btn-close, .merc-wos-op-header-img-wrap')) return;
                const r = dialog.getBoundingClientRect();
                startLeft = r.left;
                startTop = r.top;
                startX = e.clientX;
                startY = e.clientY;
                document.addEventListener('mousemove', onMove);
                document.addEventListener('mouseup', onUp);
            });
        })();
    </script>
@endsection
