@extends('layouts.vertical', ['title' => 'Temu Daily Data', 'sidenav' => 'condensed'])

@section('css')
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

        /* Pack columns to their content; leftover space stays on the right */
        #temu-table .tabulator-header .tabulator-col {
            padding: 2px 0 !important;
        }

        #temu-table .tabulator-header .tabulator-col .tabulator-col-content {
            padding: 2px 4px !important;
        }

        #temu-table .tabulator-row .tabulator-cell {
            padding: 4px 6px !important;
            white-space: nowrap !important;
        }

        #temu-table .tabulator-header-filter input {
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
            box-sizing: border-box;
        }

        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0px !important;
        }

        /* Custom pagination label */
        .tabulator-paginator label {
            margin-right: 5px;
        }

        /* Link tooltip styling */
        .link-tooltip {
            position: absolute;
            background-color: #333;
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 11px;
            white-space: nowrap;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.3);
        }

        .link-tooltip a {
            text-decoration: none;
        }

        .link-tooltip a:hover {
            text-decoration: underline;
        }

        /* Order ID — green dot; full id on hover */
        .temu-order-id-hit {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 22px;
            cursor: default;
        }

        .temu-order-id-dot {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background-color: #22c55e;
            box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.28);
        }

        .temu-order-id-tip {
            display: none;
            position: fixed;
            z-index: 10050;
            background: #fff;
            color: #111827;
            border: 1px solid #22c55e;
            border-radius: 6px;
            padding: 4px 8px;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.3;
            white-space: nowrap;
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.16);
            pointer-events: none;
        }

        /* Same four-block summary as Active Channel */
        #summary-stats {
            max-width: 100%;
            min-width: 0;
            display: grid;
            grid-template-columns: minmax(0, 1.5fr) minmax(0, 1.35fr) minmax(0, 1.2fr) minmax(0, 0.75fr);
            gap: 0.5rem;
            background: transparent !important;
            padding: 0 !important;
        }
        #summary-stats .amm-badge-block {
            min-width: 0;
            border-radius: 10px;
            padding: 0.4rem 0.5rem 0.5rem;
            border: 1px solid transparent;
        }
        #summary-stats .amm-badge-block-title {
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            line-height: 1;
            margin: 0 0 0.35rem;
        }
        #summary-stats .amm-badge-block--l30 { background: #dbeafe; border-color: #93c5fd; }
        #summary-stats .amm-badge-block--l30 .amm-badge-block-title { color: #1e40af; }
        #summary-stats .amm-badge-block--yesterday { background: #ccfbf1; border-color: #5eead4; }
        #summary-stats .amm-badge-block--yesterday .amm-badge-block-title { color: #115e59; }
        #summary-stats .amm-badge-block--projected { background: #ede9fe; border-color: #c4b5fd; }
        #summary-stats .amm-badge-block--projected .amm-badge-block-title { color: #5b21b6; }
        #summary-stats .amm-badge-block--others { background: #ffedd5; border-color: #fdba74; }
        #summary-stats .amm-badge-block--others .amm-badge-block-title { color: #9a3412; }
        #summary-stats .ebay2-summary-badge-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.4rem;
            width: 100%;
        }
        #summary-stats .ebay2-summary-badge-row > .badge {
            flex: 0 0 auto;
            font-size: 0.8125rem;
            padding: 0.4rem 0.55rem;
            font-weight: bold;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            white-space: nowrap;
        }
        @media (max-width: 1199.98px) {
            #summary-stats { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 767.98px) {
            #summary-stats { grid-template-columns: 1fr; }
        }
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Temu Daily Data',
        'sub_title' => 'Temu Daily Data Analysis',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-3">
                <h4>Temu Daily Data</h4>
                <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
                    <!-- Column Visibility Dropdown -->
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fa fa-eye"></i> Columns
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu"
                            style="max-height: 400px; overflow-y: auto;">
                        </ul>
                    </div>
                    <button id="show-all-columns-btn" class="btn btn-sm btn-outline-secondary">
                        <i class="fa fa-eye"></i> Show All
                    </button>

                    <button type="button" class="btn btn-sm btn-primary" id="export-l30-btn">
                        <i class="fa fa-download"></i> Export L30
                    </button>
                    <button type="button" class="btn btn-sm btn-info" id="export-l7-btn">
                        <i class="fa fa-download"></i> Export L7
                    </button>
                    <a href="{{ route('newtemuone.index') }}" class="btn btn-sm btn-outline-primary" title="View SKU analytics (DIL%, CVR, pricing, ads)">
                        <i class="fa fa-chart-line"></i> Temu 1 Analytics
                    </a>
                </div>

                <!-- Summary Stats — four blocks, same layout as Active Channel -->
                <div id="summary-stats" class="mt-2">
                    <div class="amm-badge-block amm-badge-block--l30">
                        <div class="amm-badge-block-title">L30</div>
                        <div class="ebay2-summary-badge-row" role="group" aria-label="L30 metrics">
                            <span class="badge bg-primary fs-6 p-2" id="total-orders-badge" style="color: white; font-weight: bold;">Total Orders: 0</span>
                            <span class="badge bg-success fs-6 p-2" id="total-quantity-badge" style="color: white; font-weight: bold;">Total Quantity: 0</span>
                            <span class="badge fs-6 p-2" id="api-line-sales-badge"
                                style="background-color: #0f766e; color: white; font-weight: bold;"
                                title="Σ Line Sales for the rows on this page: the closed L30 window plus today's Pacific orders. API line sales = basePrice + shipAmountTotal (same as the Line Sales column).">API Line Sales: $0</span>
                            <span class="badge bg-info fs-6 p-2" id="temu-full-price-sales-badge"
                                style="color: white; font-weight: bold;"
                                title="Temu Full Price Sales = Σ Line Sales × 1.1364">Temu Full Price Sales: $0</span>
                            <span class="badge bg-danger fs-6 p-2" id="pft-percentage-badge"
                                style="color: white; font-weight: bold;"
                                title="GPFT % = GPFT$ badge ÷ Temu Full Price Sales badge × 100">GPFT: 0%</span>
                            <span class="badge fs-6 p-2" id="roi-percentage-badge"
                                style="background-color: purple; color: white; font-weight: bold;"
                                title="GROI % = GPFT$ badge ÷ Total COGS badge × 100">GROI: 0%</span>
                            <span class="badge bg-dark fs-6 p-2" id="pft-total-badge" style="color: white; font-weight: bold;"
                                title="GPFT$ = Σ (Line Sales × Temu margin) − COGS − COGS Ship">GPFT$: $0</span>
                        </div>
                    </div>
                    <div class="amm-badge-block amm-badge-block--yesterday">
                        <div class="amm-badge-block-title">Yesterday</div>
                        <div class="ebay2-summary-badge-row" role="group" aria-label="Yesterday metrics">
                            <span class="badge fs-6 p-2" id="y-sales-badge"
                                style="background-color: #6f42c1; color: white; font-weight: bold;"
                                title="Y Line Sales = Σ Line Sales for yesterday (Pacific). Line Sales = basePrice + shipAmountTotal.">Y Line Sales: ${{ number_format((float) ($temuYSales ?? 0), 0) }}</span>
                            @include('partials.y-badge-history', ['yhPage' => 'temu_tabulator', 'yhFields' => [['sel' => '#y-sales-badge', 'metric' => 'y_sales', 'format' => 'money', 'label' => 'Y Line Sales', 'value' => (float) ($temuYSales ?? 0)], ['sel' => '#y-sales-gpft-badge', 'metric' => 'y_sales_gpft', 'format' => 'money', 'label' => 'Y Sales GPFT$'], ['sel' => '#y-sales-roi-badge', 'metric' => 'y_sales_roi', 'format' => 'pct', 'label' => 'Y Sales ROI%'], ['sel' => '#y-sales-gpft-pct-badge', 'metric' => 'y_sales_gpft_pct', 'format' => 'pct', 'label' => 'Y Sales GPFT%']]])
                            <span class="badge fs-6 p-2" id="l30-full-sales-badge"
                                style="background-color: #0e7490; color: white; font-weight: bold;"
                                title="L30 Full Sales = Y Line Sales badge × 1.1364">L30 Full Sales: ${{ number_format((float) ($temuL30FullSales ?? 0), 0) }}</span>
                            <span class="badge fs-6 p-2" id="y-sales-gpft-badge"
                                style="background-color: #1d4ed8; color: white; font-weight: bold;"
                                title="Y Sales GPFT$ = Σ (Line Sales − COGS − COGS Ship)">Y Sales GPFT$: $0</span>
                            <span class="badge fs-6 p-2" id="y-sales-roi-badge"
                                style="background-color: #6d28d9; color: white; font-weight: bold;"
                                title="Y Sales ROI% = Y Sales GPFT$ badge ÷ Σ COGS × 100">Y Sales ROI%: 0%</span>
                            <span class="badge fs-6 p-2" id="y-sales-gpft-pct-badge"
                                style="background-color: #0369a1; color: white; font-weight: bold;"
                                title="Y Sales GPFT% = Y Sales GPFT$ badge ÷ (Σ Line Sales × 1.1364) × 100">Y Sales GPFT%: 0%</span>
                        </div>
                    </div>
                    <div class="amm-badge-block amm-badge-block--projected">
                        <div class="amm-badge-block-title">Projected</div>
                        <div class="ebay2-summary-badge-row" role="group" aria-label="Projected metrics">
                            <span class="badge fs-6 p-2" id="p-sales-badge"
                                style="background-color: #0d6efd; color: white; font-weight: bold;"
                                title="P-Sales = (L7 Line Sales ÷ 7) × 30. L7 is the last 7 complete Pacific days. % is P-Sales vs API Line Sales.">P-Sales: $0<span id="p-sales-vs"></span></span>
                            <span class="badge fs-6 p-2" id="p-full-price-badge"
                                style="background-color: #0d6efd; color: white; font-weight: bold;"
                                title="P Full Price = P-Sales × 1.1364">P Full Price: $0</span>
                            <span class="badge fs-6 p-2" id="p-gpft-badge"
                                style="background-color: #0d6efd; color: white; font-weight: bold;"
                                title="P GPFT$ = (L7 GPFT$ ÷ 7) × 30. Same pace as P-Sales. GPFT$ = (Line Sales × Temu margin) − COGS − COGS Ship.">P GPFT$: $0</span>
                            <span class="badge fs-6 p-2" id="p-gpft-pct-badge"
                                style="background-color: #0d6efd; color: white; font-weight: bold;"
                                title="P GPFT% = P GPFT$ ÷ P Full Price × 100">P GPFT%: 0%</span>
                            <span class="badge fs-6 p-2" id="p-groi-badge"
                                style="background-color: #0d6efd; color: white; font-weight: bold;"
                                title="P GROI% = P GPFT$ ÷ P COGS × 100. P COGS = (L7 COGS ÷ 7) × 30.">P GROI%: 0%</span>
                        </div>
                    </div>
                    <div class="amm-badge-block amm-badge-block--others">
                        <div class="amm-badge-block-title">Others</div>
                        <div class="ebay2-summary-badge-row" role="group" aria-label="Cost metrics">
                            <span class="badge bg-primary fs-6 p-2" id="total-cogs-badge" style="color: white; font-weight: bold;">Total COGS: $0.00</span>
                            <span class="badge fs-6 p-2" id="cogs-ship-badge"
                                style="background-color: #b45309; color: white; font-weight: bold;"
                                title="Σ COGS Ship. Each line is the Shipping Master Ship slab rate for Weight Order (Dim &amp; Wt ACT lb × Qty).">COGS Ship: $0</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="temu-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column;">
                    <!-- SKU & Parent Search -->
                    <div class="p-2 bg-light border-bottom d-flex flex-wrap gap-2 align-items-center">
                        <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Search Parent..." style="max-width: 220px;">
                        <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search by SKU..." style="max-width: 220px;">
                    </div>
                    <!-- Table body (scrollable section) -->
                    <div id="temu-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
<script>
    const COLUMN_VIS_KEY = "temu_tabulator_column_visibility";
    // Same margin + formulas as /temu2-tabulator (marketplace_percentages.Temu).
    const TEMU_MARGIN = {{ (float) $temuMargin }};
    const TEMU_PRICE_MULT = 1.1364;

    function pacificYmd(date) {
        const parts = new Intl.DateTimeFormat('en-US', {
            timeZone: 'America/Los_Angeles',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit'
        }).formatToParts(date);
        const get = type => parts.find(p => p.type === type).value;
        return get('year') + '-' + get('month') + '-' + get('day');
    }

    function addDaysYmd(ymd, delta) {
        const parts = ymd.split('-').map(Number);
        const dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + delta));
        const mm = String(dt.getUTCMonth() + 1).padStart(2, '0');
        const dd = String(dt.getUTCDate()).padStart(2, '0');
        return dt.getUTCFullYear() + '-' + mm + '-' + dd;
    }

    function temuL7DateKeys() {
        const yesterday = addDaysYmd(pacificYmd(new Date()), -1);
        const keys = new Set();
        for (let i = 0; i < 7; i++) keys.add(addDaysYmd(yesterday, -i));
        return keys;
    }
    const TEMU_FREIGHT = 2.99;
    const TEMU_FREIGHT_CAP = 26.99;
    /** Same as /temu2-tabulator: Base = stored/API unit as-is (do not subtract $2.99). */
    function temuGoodsBase(rawUnit) {
        const b = parseFloat(rawUnit) || 0;
        if (b <= 0) return 0;
        return +b.toFixed(2);
    }
    /**
     * Goods-only unit, same meaning as /temu2-tabulator's Base. With the amount API,
     * base_price_total is goods + the $2.99 Temu pays on top, and R Price / Temu Price add
     * that freight themselves, so they must start from goods_base_price. Rows without it
     * (L60 / L7 uploads) keep using base_price_total.
     */
    function temuRowBase(row) {
        const goods = parseFloat(row && row.goods_base_price) || 0;
        return temuGoodsBase(goods > 0 ? goods : (row && row.base_price_total));
    }
    function temuPriceFromBase(basePrice) {
        const b = parseFloat(basePrice) || 0;
        if (b <= 0) return 0;
        let price = b * TEMU_PRICE_MULT;
        if (price <= TEMU_FREIGHT_CAP) price += TEMU_FREIGHT;
        return price;
    }
    function temuPriceHoverText(row) {
        const base = temuRowBase(row);
        if (!(base > 0)) {
            return 'Temu Price = (Base × 1.1364); +$2.99 if that result ≤ $26.99';
        }
        const afterMult = +(base * TEMU_PRICE_MULT).toFixed(4);
        const temuPrice = temuPriceFromBase(base);
        if (afterMult <= TEMU_FREIGHT_CAP) {
            return 'Temu Price = (Base × 1.1364) + $2.99\n$'
                + base.toFixed(2) + ' × 1.1364 = $' + afterMult.toFixed(2)
                + ' + $2.99 = $' + temuPrice.toFixed(2);
        }
        return 'Temu Price = (Base × 1.1364)\n$'
            + base.toFixed(2) + ' × 1.1364 = $' + temuPrice.toFixed(2)
            + ' (no +$2.99, result > $26.99)';
    }
    function temuFbPrice(basePrice, quantity) {
        const base = parseFloat(basePrice) || 0;
        const qty = parseInt(quantity) || 0;
        if (qty <= 0 || base <= 0) return 0;
        return base <= TEMU_FREIGHT_CAP ? base + TEMU_FREIGHT : base;
    }
    function temuRowTemuPrice(row) {
        return temuPriceFromBase(temuRowBase(row));
    }
    function temuRowRPrice(row) {
        const qty = parseInt(row && row.quantity_purchased) || 0;
        return temuFbPrice(temuRowBase(row), qty);
    }
    function temuRowCogs(row) {
        const qty = parseInt(row && row.quantity_purchased) || 0;
        return qty * (parseFloat(row && row.lp) || 0);
    }
    /** Y Sales GPFT$ = Line Sales − COGS − COGS Ship. COGS = LP × Qty. */
    function temuRowYSalesGpftDollar(row) {
        const lineSales = parseFloat(row && row.line_sales) || 0;
        const ship = parseFloat(row && row.cogs_ship) || 0;
        return lineSales - temuRowCogs(row) - ship;
    }
    /** Y Sales ROI% = Y Sales GPFT$ ÷ COGS × 100. */
    function temuRowYSalesRoiPercent(row) {
        const cogs = temuRowCogs(row);
        if (!(cogs > 0)) return null;
        return (temuRowYSalesGpftDollar(row) / cogs) * 100;
    }
    /** Y Sales GPFT% = Y Sales GPFT$ ÷ (Line Sales × 1.1364) × 100. */
    function temuRowYSalesGpftPercent(row) {
        const lineSales = parseFloat(row && row.line_sales) || 0;
        const denom = lineSales * TEMU_PRICE_MULT;
        if (!(denom > 0)) return null;
        return (temuRowYSalesGpftDollar(row) / denom) * 100;
    }
    /** Line GPFT$ = (Line Sales × Temu margin) − COGS − COGS Ship. COGS = LP × Qty. */
    function temuRowGpftDollar(row) {
        const lineSales = parseFloat(row && row.line_sales) || 0;
        const qty = parseInt(row && row.quantity_purchased) || 0;
        const cogs = qty * (parseFloat(row && row.lp) || 0);
        const ship = parseFloat(row && row.cogs_ship) || 0;
        return lineSales * TEMU_MARGIN - cogs - ship;
    }
    function temuRowGpftPercent(row) {
        const lineSales = parseFloat(row && row.line_sales) || 0;
        const denom = lineSales * TEMU_PRICE_MULT;
        if (!(denom > 0)) return 0;
        return (temuRowGpftDollar(row) / denom) * 100;
    }
    function temuRowGroiPercent(row) {
        const qty = parseInt(row && row.quantity_purchased) || 0;
        const cogs = qty * (parseFloat(row && row.lp) || 0);
        if (!(cogs > 0)) return 0;
        return (temuRowGpftDollar(row) / cogs) * 100;
    }
    let table = null;
    
    // Toast notification function
    function showToast(message, type = 'info') {
        const toastContainer = document.querySelector('.toast-container');
        if (!toastContainer) return;
        
        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-white bg-${type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info'} border-0`;
        toast.setAttribute('role', 'alert');
        toast.setAttribute('aria-live', 'assertive');
        toast.setAttribute('aria-atomic', 'true');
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
        // Set CSRF token for AJAX requests
        $.ajaxSetup({
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        });
        
        // Initialize Tabulator
        console.log("Initializing Tabulator for Temu Daily Data...");
        table = new Tabulator("#temu-table", {
            ajaxURL: "/temu/daily-data",
            ajaxSorting: false,
            layout: "fitData",
            columnDefaults: {
                hozAlign: "center",
                vertAlign: "middle",
                widthGrow: 0
            },
            tooltip: true,
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200, true],
            paginationCounter: "rows",
            ajaxResponse: function(url, params, response) {
                console.log("AJAX Response received:", response);
                console.log("Response type:", typeof response);
                console.log("Is array:", Array.isArray(response));
                if (Array.isArray(response)) {
                    console.log("Number of records:", response.length);
                    if (response.length > 0) {
                        console.log("First record:", response[0]);
                    }
                }
                // Return the response as-is (should be an array)
                return response;
            },
            ajaxError: function(error) {
                console.error("AJAX Error:", error);
                console.error("Error details:", JSON.stringify(error));
                showToast("Error loading data: " + (error.message || "Unknown error"), "error");
            },
            dataLoaded: function(data) {
                console.log("Data loaded:", data.length, "rows");
                updateSummary();
            },
            langs: {
                "default": {
                    "pagination": {
                        "page_size": "Show",
                        "first": "First",
                        "first_title": "First Page",
                        "last": "Last",
                        "last_title": "Last Page",
                        "prev": "Prev",
                        "prev_title": "Prev Page",
                        "next": "Next",
                        "next_title": "Next Page",
                        "counter": {
                            "showing": "Showing",
                            "of": "of",
                            "rows": "rows"
                        }
                    }
                }
            },
            rowFormatter: function(row) {
                const sku = String(row.getData().contribution_sku || '');
                if (sku.toUpperCase().indexOf('PARENT') !== -1) {
                    row.getElement().style.backgroundColor = "#fffef2";
                }
            },
            initialSort: [{
                column: "created_at",
                dir: "desc"
            }],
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
                    visible: false
                },
                {
                    title: "Order ID",
                    field: "order_id",
                    width: 56,
                    hozAlign: "center",
                    headerTooltip: "Hover the green dot to see the full Order ID",
                    tooltip: false,
                    frozen: true,
                    accessorDownload: function(value) {
                        return value == null ? '' : String(value);
                    },
                    formatter: function(cell) {
                        const id = String(cell.getValue() || '').trim();
                        if (!id) return '';
                        const safe = id
                            .replace(/&/g, '&amp;')
                            .replace(/"/g, '&quot;')
                            .replace(/'/g, '&#39;')
                            .replace(/</g, '&lt;');
                        return '<span class="temu-order-id-hit" data-full="' + safe + '" aria-label="' + safe + '"><span class="temu-order-id-dot"></span></span>';
                    }
                },
                {
                    title: "Image",
                    field: "image_path",
                    width: 56,
                    hozAlign: "center",
                    headerSort: false,
                    headerTooltip: "Product photo from CP Master",
                    tooltip: false,
                    frozen: true,
                    formatter: function(cell) {
                        const value = String(cell.getValue() || '').trim();
                        if (!value) return '';
                        const safe = value
                            .replace(/&/g, '&amp;')
                            .replace(/"/g, '&quot;')
                            .replace(/'/g, '&#39;')
                            .replace(/</g, '&lt;');
                        return '<img src="' + safe + '" alt="Product" class="hover-thumb" style="width:32px;height:32px;object-fit:cover;border-radius:4px;">';
                    }
                },
                {
                    title: "SKU",
                    field: "contribution_sku",
                    headerFilter: "input",
                    headerFilterPlaceholder: "Search SKU...",
                    frozen: true,
                    cssClass: "text-primary fw-bold",
                    formatter: function(cell) {
                        const sku = cell.getValue();
                        const rowData = cell.getRow().getData();
                        const isParentSku = String(rowData.contribution_sku || '').toUpperCase().indexOf('PARENT') !== -1;
                        if (isParentSku) return '';
                        return sku || '';
                    }
                },
                {
                    title: "Qty Purchased",
                    field: "quantity_purchased",
                    hozAlign: "center",
                    sorter: "number",
                },
                {
                    title: "Weight",
                    field: "weight",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Item WT ACT (lb) from Dim & Wt Master",
                    formatter: function(cell) {
                        const n = parseFloat(cell.getValue());
                        if (!(n > 0)) return '';
                        return n.toFixed(2);
                    }
                },
                {
                    title: "Weight Order",
                    field: "weight_order",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Weight Order = Weight × Qty Purchased",
                    formatter: function(cell) {
                        const n = parseFloat(cell.getValue());
                        if (!(n > 0)) return '';
                        return n.toFixed(2);
                    }
                },
                {
                    title: "Listing Base",
                    field: "listing_base_price",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Catalog base from bg.local.goods.sku.list.price.query (temu_metrics)",
                    formatter: "money",
                    formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 }
                },
                {
                    title: "Line Sales",
                    field: "line_sales",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "API line sales = basePrice + shipAmountTotal",
                    formatter: "money",
                    formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 }
                },
                {
                    title: "Base Price",
                    field: "goods_base_price",
                    hozAlign: "center",
                    sorter: function(a, b) {
                        return temuGoodsBase(a) - temuGoodsBase(b);
                    },
                    headerTooltip: "Base = goods price without the $2.99 freight (R Price and Temu Price add it once, same as /temu2-tabulator).",
                    accessorDownload: function(value) {
                        const n = temuGoodsBase(value);
                        return n > 0 ? n.toFixed(2) : '';
                    },
                    formatter: function(cell) {
                        const raw = parseFloat(cell.getValue()) || 0;
                        const base = temuGoodsBase(raw);
                        if (!(base > 0)) return '';
                        return `<span title="Base = stored/API unit (no −$2.99)">$${base.toFixed(2)}</span>`;
                    }
                },
                {
                    title: "R Price",
                    field: "fb_price",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "R Price = Base; +$2.99 if Base ≤ $26.99",
                    mutator: function(value, data) {
                        const quantity = parseInt(data.quantity_purchased) || 0;
                        return temuFbPrice(temuRowBase(data), quantity).toFixed(2);
                    },
                    tooltip: function(e, cell) {
                        const data = cell.getRow().getData();
                        const base = temuRowBase(data);
                        const rPrice = parseFloat(cell.getValue()) || 0;
                        if (!(rPrice > 0) || !(base > 0)) return '';
                        if (base <= TEMU_FREIGHT_CAP) {
                            return 'R Price = Base + $2.99\n$' + base.toFixed(2) + ' + $2.99 = $' + rPrice.toFixed(2);
                        }
                        return 'R Price = Base (no +$2.99, base > $26.99)\n$' + base.toFixed(2);
                    },
                    formatter: function(cell) {
                        const data = cell.getRow().getData();
                        const base = temuRowBase(data);
                        const rPrice = parseFloat(cell.getValue()) || 0;
                        if (!(rPrice > 0)) return '';
                        const tip = base <= TEMU_FREIGHT_CAP
                            ? ('R Price = Base + $2.99 → $' + base.toFixed(2) + ' + $2.99 = $' + rPrice.toFixed(2))
                            : ('R Price = Base (no +$2.99, base > $26.99) → $' + base.toFixed(2));
                        return `<span title="${tip}">$${rPrice.toFixed(2)}</span>`;
                    }
                },
                {
                    title: "Temu Price",
                    field: "temu_price",
                    hozAlign: "center",
                    sorter: "number",
                    visible: true,
                    headerTooltip: "Temu Price = (Base × 1.1364); +$2.99 if that result ≤ $26.99",
                    mutator: function(value, data) {
                        return temuPriceFromBase(temuRowBase(data));
                    },
                    tooltip: function(e, cell) {
                        return temuPriceHoverText(cell.getRow().getData());
                    },
                    formatter: function(cell) {
                        const data = cell.getRow().getData();
                        const temuPrice = temuRowTemuPrice(data);
                        if (!(temuPrice > 0)) return '';
                        return `<span title="${temuPriceHoverText(data).replace(/\n/g, ' — ')}">$${temuPrice.toFixed(2)}</span>`;
                    }
                },
                {
                    title: "LP",
                    field: "lp",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: "money",
                    formatterParams: {
                        decimal: ".",
                        thousand: ",",
                        symbol: "$",
                        precision: 2
                    }
                },
                {
                    title: "COGS",
                    field: "cogs",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: "money",
                    formatterParams: {
                        decimal: ".",
                        thousand: ",",
                        symbol: "$",
                        precision: 2
                    },
                    mutator: function(value, data, type, params, component) {
                        const quantity = parseInt(data.quantity_purchased) || 0;
                        const lp = parseFloat(data.lp) || 0;
                        const cogs = quantity * lp;
                        return cogs.toFixed(2);
                    }
                },
                {
                    title: "O-Size Charge",
                    field: "o_size_charge",
                    sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                    headerTooltip: "O-Size Charge saved on Shipping Master (included in Temu Ship)",
                    hozAlign: "center",
                    visible: false
                },
                {
                    title: "Temu Ship",
                    field: "temu_ship",
                    headerTooltip: "Saved Temu ship = slab + O-Size Charge",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: "money",
                    formatterParams: {
                        decimal: ".",
                        thousand: ",",
                        symbol: "$",
                        precision: 2
                    }
                },
                {
                    title: "COGS Ship",
                    field: "cogs_ship",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Shipping Master Ship slab rate for Weight Order",
                    formatter: function(cell) {
                        const raw = cell.getValue();
                        if (raw === null || raw === undefined || raw === '') return '';
                        const n = parseFloat(raw);
                        if (!isFinite(n)) return '';
                        return '$' + n.toFixed(2);
                    }
                },
                {
                    title: "Y Sales GPFT$",
                    field: "y_sales_gpft",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Y Sales GPFT$ = Line Sales − COGS − COGS Ship",
                    mutator: function(value, data) {
                        return temuRowYSalesGpftDollar(data);
                    },
                    formatter: function(cell) {
                        const n = parseFloat(cell.getValue());
                        if (!isFinite(n)) return '';
                        const color = n >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color: ${color}; font-weight: bold;">$${n.toFixed(2)}</span>`;
                    }
                },
                {
                    title: "Y Sales ROI%",
                    field: "y_sales_roi",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Y Sales ROI% = Y Sales GPFT$ ÷ COGS × 100",
                    mutator: function(value, data) {
                        const n = temuRowYSalesRoiPercent(data);
                        return n === null ? '' : n;
                    },
                    formatter: function(cell) {
                        const raw = cell.getValue();
                        if (raw === '' || raw === null || raw === undefined) return '';
                        const n = parseFloat(raw);
                        if (!isFinite(n)) return '';
                        const color = n >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color: ${color}; font-weight: bold;">${Math.round(n)}%</span>`;
                    }
                },
                {
                    title: "Y Sales GPFT%",
                    field: "y_sales_gpft_pct",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Y Sales GPFT% = Y Sales GPFT$ ÷ (Line Sales × 1.1364) × 100",
                    mutator: function(value, data) {
                        const n = temuRowYSalesGpftPercent(data);
                        return n === null ? '' : n;
                    },
                    formatter: function(cell) {
                        const raw = cell.getValue();
                        if (raw === '' || raw === null || raw === undefined) return '';
                        const n = parseFloat(raw);
                        if (!isFinite(n)) return '';
                        const color = n >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color: ${color}; font-weight: bold;">${Math.round(n)}%</span>`;
                    }
                },
                {
                    title: "GPFT$",
                    field: "pft",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        const color = value >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color: ${color}; font-weight: bold;">$${parseFloat(value).toFixed(2)}</span>`;
                    },
                    headerTooltip: "GPFT$ = (Line Sales × Temu margin) − COGS − COGS Ship",
                    mutator: function(value, data) {
                        return temuRowGpftDollar(data).toFixed(2);
                    }
                },
                {
                    title: "GPFT %",
                    field: "gpft_percent",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "GPFT % = GPFT$ ÷ (Line Sales × 1.1364) × 100",
                    mutator: function(value, data) {
                        return temuRowGpftPercent(data);
                    },
                    formatter: function(cell) {
                        const n = parseFloat(cell.getValue());
                        if (!isFinite(n)) return '';
                        const color = n >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color: ${color}; font-weight: bold;">${Math.round(n)}%</span>`;
                    }
                },
                {
                    title: "GROI %",
                    field: "groi_percent",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "GROI % = GPFT$ ÷ COGS × 100",
                    mutator: function(value, data) {
                        return temuRowGroiPercent(data);
                    },
                    formatter: function(cell) {
                        const n = parseFloat(cell.getValue());
                        if (!isFinite(n)) return '';
                        const color = n >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color: ${color}; font-weight: bold;">${Math.round(n)}%</span>`;
                    }
                },
                {
                    title: "L30 Sales",
                    field: "l30_sales",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "L30 Sales = Temu Price × Qty. Temu Price = (Base × 1.1364); +$2.99 if that result ≤ $26.99",
                    formatter: "money",
                    formatterParams: {
                        decimal: ".",
                        thousand: ",",
                        symbol: "$",
                        precision: 2
                    },
                    mutator: function(value, data) {
                        const quantity = parseInt(data.quantity_purchased) || 0;
                        return (quantity * temuRowTemuPrice(data)).toFixed(2);
                    }
                },
                {
                    title: "Order Status",
                    field: "order_status",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (!value) return '';
                        let color = 'secondary';
                        if (value.toLowerCase().includes('delivered')) color = 'success';
                        else if (value.toLowerCase().includes('shipped')) color = 'info';
                        else if (value.toLowerCase().includes('cancelled') || value.toLowerCase().includes('cancel')) color = 'danger';
                        else if (value.toLowerCase().includes('pending')) color = 'warning';
                        return `<span class="badge bg-${color}">${value}</span>`;
                    }
                },
                {
                    title: "Tracking",
                    field: "tracking_number",
                    width: 56,
                    hozAlign: "center",
                    headerTooltip: "Hover the green dot to see the full tracking number",
                    tooltip: false,
                    accessorDownload: function(value) {
                        return value == null ? '' : String(value);
                    },
                    formatter: function(cell) {
                        const id = String(cell.getValue() || '').trim();
                        if (!id) return '';
                        const safe = id
                            .replace(/&/g, '&amp;')
                            .replace(/"/g, '&quot;')
                            .replace(/'/g, '&#39;')
                            .replace(/</g, '&lt;');
                        return '<span class="temu-order-id-hit" data-full="' + safe + '" aria-label="' + safe + '"><span class="temu-order-id-dot"></span></span>';
                    }
                },
                {
                    title: "Carrier",
                    field: "carrier",
                    visible: false
                },
                {
                    title: "Created At",
                    field: "created_at",
                    sorter: "datetime",
                    headerTooltip: "Shown as day and month. Hover a date for the full timestamp.",
                    accessorDownload: function(value) {
                        return value == null ? '' : String(value);
                    },
                    formatter: function(cell) {
                        const value = String(cell.getValue() || '').trim();
                        if (!value) return '';
                        const match = value.match(/^(\d{4})-(\d{2})-(\d{2})/);
                        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                        let day = 0;
                        let month = 0;
                        if (match) {
                            day = parseInt(match[3], 10);
                            month = parseInt(match[2], 10) - 1;
                        } else {
                            const parsed = new Date(value);
                            if (isNaN(parsed.getTime())) return value;
                            day = parsed.getDate();
                            month = parsed.getMonth();
                        }
                        if (month < 0 || month > 11 || !(day > 0)) return value;
                        const short = day + ' ' + months[month];
                        const safeShort = short.replace(/&/g, '&amp;').replace(/</g, '&lt;');
                        const safeFull = value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                        return '<span title="' + safeFull + '">' + safeShort + '</span>';
                    }
                }
            ]
        });

        const orderIdTip = document.createElement('div');
        orderIdTip.className = 'temu-order-id-tip';
        document.body.appendChild(orderIdTip);

        function hideOrderIdTip() {
            orderIdTip.style.display = 'none';
        }

        function showOrderIdTip(dot) {
            const id = dot.getAttribute('data-full') || '';
            if (!id) {
                hideOrderIdTip();
                return;
            }
            orderIdTip.textContent = id;
            orderIdTip.style.display = 'block';
            const rect = dot.getBoundingClientRect();
            let left = rect.right + 8;
            let top = rect.top + (rect.height / 2) - (orderIdTip.offsetHeight / 2);
            if (left + orderIdTip.offsetWidth > window.innerWidth - 8) {
                left = Math.max(8, rect.left - orderIdTip.offsetWidth - 8);
            }
            if (top + orderIdTip.offsetHeight > window.innerHeight - 8) {
                top = window.innerHeight - orderIdTip.offsetHeight - 8;
            }
            orderIdTip.style.left = left + 'px';
            orderIdTip.style.top = Math.max(8, top) + 'px';
        }

        $('#temu-table').on('mouseenter', '.temu-order-id-hit', function() {
            showOrderIdTip(this);
        }).on('mouseleave', '.temu-order-id-hit', hideOrderIdTip);

        document.getElementById('temu-table').addEventListener('scroll', hideOrderIdTip, true);

        // SKU Search functionality
        $('#sku-search, #parent-search').on('keyup', function() {
            table.setFilter([
                { field: 'contribution_sku', type: 'like', value: $('#sku-search').val() || '' },
                { field: 'Parent', type: 'like', value: $('#parent-search').val() || '' }
            ]);
        });

        function updateSummary() {
            const data = table.getData("active");
            let totalOrders = 0, totalQuantity = 0, totalPft = 0;
            let totalApiLineSales = 0, totalCogs = 0, totalCogsShip = 0;
            let totalYSalesGpft = 0, totalYSalesCogs = 0;
            let l7LineSales = 0, l7Gpft = 0, l7Cogs = 0;
            const l7Keys = temuL7DateKeys();

            data.forEach(row => {
                const sku = String(row.contribution_sku || '');
                if (!sku || !row.order_id || row.order_id === '') return;
                if (sku.toUpperCase().indexOf('PARENT') !== -1) return;
                if (row.pm_matched === false) return;
                totalOrders++;
                const quantity = parseInt(row.quantity_purchased) || 0;
                const basePrice = temuRowBase(row);
                const lp = parseFloat(row.lp) || 0;
                const lineSales = parseFloat(row.line_sales) || 0;
                totalQuantity += quantity;
                totalApiLineSales += lineSales;
                totalCogsShip += parseFloat(row.cogs_ship) || 0;
                totalYSalesGpft += temuRowYSalesGpftDollar(row);
                totalYSalesCogs += temuRowCogs(row);
                const inL7 = l7Keys.has(String(row.created_at || '').slice(0, 10));
                if (inL7) l7LineSales += lineSales;
                if (quantity > 0 && basePrice > 0) {
                    const gpft = temuRowGpftDollar(row);
                    totalPft += gpft;
                    totalCogs += lp * quantity;
                    if (inL7) {
                        l7Gpft += gpft;
                        l7Cogs += lp * quantity;
                    }
                }
            });

            const totalTemuFullPriceSales = totalApiLineSales * TEMU_PRICE_MULT;
            const gpftBadge = Math.round(totalPft);
            const fullSalesBadge = Math.round(totalTemuFullPriceSales);
            const pftPercentage = fullSalesBadge !== 0
                ? (gpftBadge / fullSalesBadge) * 100
                : 0;
            const cogsBadge = Math.round(totalCogs);
            const roiPercentage = cogsBadge !== 0 ? (gpftBadge / cogsBadge) * 100 : 0;

            $('#total-orders-badge').text('Total Orders: ' + totalOrders.toLocaleString());
            $('#total-quantity-badge').text('Total Quantity: ' + totalQuantity.toLocaleString());
            $('#pft-percentage-badge').text('GPFT: ' + Math.round(pftPercentage) + '%');
            $('#roi-percentage-badge').text('GROI: ' + Math.round(roiPercentage) + '%');
            $('#pft-total-badge').text('GPFT$: $' + Math.round(totalPft).toLocaleString());
            $('#pft-total-badge').toggleClass('bg-danger', totalPft < 0).toggleClass('bg-dark', totalPft >= 0);
            $('#api-line-sales-badge').text('API Line Sales: $' + Math.round(totalApiLineSales).toLocaleString());
            $('#temu-full-price-sales-badge').text('Temu Full Price Sales: $' + Math.round(totalTemuFullPriceSales).toLocaleString());
            $('#total-cogs-badge').text('Total COGS: $' + Math.round(totalCogs).toLocaleString());
            $('#cogs-ship-badge').text('COGS Ship: $' + Math.round(totalCogsShip).toLocaleString());

            const ySalesFull = totalApiLineSales * TEMU_PRICE_MULT;
            const ySalesRoi = totalYSalesCogs !== 0 ? (totalYSalesGpft / totalYSalesCogs) * 100 : 0;
            const ySalesGpftPct = ySalesFull !== 0 ? (totalYSalesGpft / ySalesFull) * 100 : 0;
            ybhSet('#y-sales-gpft-badge', 'Y Sales GPFT$: $' + Math.round(totalYSalesGpft).toLocaleString(), 'y_sales_gpft', totalYSalesGpft);
            $('#y-sales-gpft-badge').css('background-color', totalYSalesGpft < 0 ? '#dc3545' : '#1d4ed8');
            ybhSet('#y-sales-roi-badge', 'Y Sales ROI%: ' + Math.round(ySalesRoi) + '%', 'y_sales_roi', ySalesRoi);
            ybhSet('#y-sales-gpft-pct-badge', 'Y Sales GPFT%: ' + Math.round(ySalesGpftPct) + '%', 'y_sales_gpft_pct', ySalesGpftPct);

            const pSales = (l7LineSales / 7) * 30;
            const pFull = pSales * TEMU_PRICE_MULT;
            const pGpft = (l7Gpft / 7) * 30;
            const pCogs = (l7Cogs / 7) * 30;
            const pGpftPct = pFull !== 0 ? (pGpft / pFull) * 100 : 0;
            const pGroi = pCogs !== 0 ? (pGpft / pCogs) * 100 : 0;
            const pVs = totalApiLineSales > 0 ? ((pSales - totalApiLineSales) / totalApiLineSales) * 100 : null;
            $('#p-sales-badge').attr('title',
                'P-Sales = (L7 Line Sales ÷ 7) × 30. L7 Line Sales $' + Math.round(l7LineSales).toLocaleString() + '.');
            $('#p-sales-badge').contents().filter(function() { return this.nodeType === 3; }).first()
                .replaceWith('P-Sales: $' + Math.round(pSales).toLocaleString());
            if (pVs == null || !isFinite(pVs)) {
                $('#p-sales-vs').text('');
            } else if (Math.abs(pVs) < 0.1) {
                $('#p-sales-vs').text(' 0%').css('color', '#e5e7eb');
            } else {
                const up = pVs > 0;
                $('#p-sales-vs').text(' ' + (up ? '+' : '−') + Math.abs(Math.round(pVs)) + '%')
                    .css('color', up ? '#86efac' : '#fecaca');
            }
            $('#p-full-price-badge').text('P Full Price: $' + Math.round(pFull).toLocaleString());
            $('#p-gpft-badge')
                .text('P GPFT$: $' + Math.round(pGpft).toLocaleString())
                .css('background-color', pGpft < 0 ? '#dc3545' : '#0d6efd');
            $('#p-gpft-pct-badge').text('P GPFT%: ' + Math.round(pGpftPct) + '%');
            $('#p-groi-badge').text('P GROI%: ' + Math.round(pGroi) + '%');
        }

        // Build Column Visibility Dropdown
        function buildColumnDropdown() {
            const menu = document.getElementById("column-dropdown-menu");
            menu.innerHTML = '';

            fetch('/temu-column-visibility', {
                    method: 'GET',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                })
                .then(response => response.json())
                .then(savedVisibility => {
                    table.getColumns().forEach(col => {
                        const def = col.getDefinition();
                        if (!def.field) return;

                        const li = document.createElement("li");
                        const label = document.createElement("label");
                        label.style.display = "block";
                        label.style.padding = "5px 10px";
                        label.style.cursor = "pointer";

                        const checkbox = document.createElement("input");
                        checkbox.type = "checkbox";
                        checkbox.value = def.field;
                        checkbox.checked = (def.field === 'o_size_charge' || def.field === 'carrier')
                            ? false
                            : savedVisibility[def.field] !== false;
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
                if (def.field) {
                    visibility[def.field] = col.isVisible();
                }
            });

            fetch('/temu-column-visibility', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    visibility: visibility
                })
            });
        }

        function applyColumnVisibilityFromServer() {
            fetch('/temu-column-visibility', {
                    method: 'GET',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                })
                .then(response => response.json())
                .then(savedVisibility => {
                    table.getColumns().forEach(col => {
                        const def = col.getDefinition();
                        if (def.field === 'temu_price') {
                            col.show();
                            return;
                        }
                        if (def.field === 'o_size_charge' || def.field === 'carrier') {
                            col.hide();
                            return;
                        }
                        if (def.field && savedVisibility[def.field] === false) {
                            col.hide();
                        }
                    });
                });
        }

        // Wait for table to be built
        table.on('tableBuilt', function() {
            applyColumnVisibilityFromServer();
            buildColumnDropdown();
        });

        table.on('dataLoaded', function() {
            updateSummary();
        });

        // Update summary when data changes (filters, pagination, etc.)
        table.on('dataProcessed', function() {
            updateSummary();
        });

        // Update summary when table is rendered
        table.on('renderComplete', function() {
            updateSummary();
        });

        // Toggle column from dropdown
        document.getElementById("column-dropdown-menu").addEventListener("change", function(e) {
            if (e.target.type === 'checkbox') {
                const field = e.target.value;
                const col = table.getColumn(field);
                if (e.target.checked) {
                    col.show();
                } else {
                    col.hide();
                }
                saveColumnVisibilityToServer();
            }
        });

        // Show All Columns button
        document.getElementById("show-all-columns-btn").addEventListener("click", function() {
            table.getColumns().forEach(col => {
                col.show();
            });
            buildColumnDropdown();
            saveColumnVisibilityToServer();
        });

        // Export L30 (current table data)
        $('#export-l30-btn').on('click', function() {
            table.download("csv", "temu_l30_data.csv");
            showToast('Exporting L30 data...', 'info');
        });

        // Export L7 data from API
        $('#export-l7-btn').on('click', function() {
            const $btn = $(this);
            const originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Loading...');

            $.ajax({
                url: '{{ url("/temu/daily-data-l7") }}',
                method: 'GET',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                success: function(data) {
                    if (!Array.isArray(data)) {
                        showToast('Invalid response from L7 endpoint', 'error');
                        return;
                    }
                    const columns = table.getColumns().map(function(col) {
                        return col.getField();
                    }).filter(Boolean);
                    const headers = columns.join(',');
                    const escapeCsv = function(val) {
                        if (val === null || val === undefined) return '""';
                        const s = String(val);
                        if (s.includes(',') || s.includes('"') || s.includes('\n')) {
                            return '"' + s.replace(/"/g, '""') + '"';
                        }
                        return '"' + s + '"';
                    };
                    const rows = data.map(function(row) {
                        const qty = parseInt(row.quantity_purchased) || 0;
                        const temuPrice = temuRowTemuPrice(row);
                        const l7Sales = (qty * temuPrice).toFixed(2);
                        const rowData = {
                            ...row,
                            base_price_total: temuRowBase(row),
                            temu_price: temuPrice,
                            pft: temuRowGpftDollar(row).toFixed(2),
                            y_sales_gpft: temuRowYSalesGpftDollar(row).toFixed(2),
                            y_sales_roi: temuRowYSalesRoiPercent(row),
                            y_sales_gpft_pct: temuRowYSalesGpftPercent(row),
                            gpft_percent: temuRowGpftPercent(row),
                            groi_percent: temuRowGroiPercent(row),
                            l30_sales: l7Sales
                        };
                        return columns.map(function(col) {
                            return escapeCsv(rowData[col] ?? '');
                        }).join(',');
                    });
                    const csv = [headers, ...rows].join('\n');
                    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                    const link = document.createElement('a');
                    link.href = URL.createObjectURL(blob);
                    link.download = 'temu_l7_daily_data.csv';
                    link.click();
                    URL.revokeObjectURL(link.href);
                    showToast('L7 data exported successfully', 'success');
                },
                error: function(xhr) {
                    const err = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Failed to fetch L7 data';
                    showToast('Failed to export L7 data: ' + err, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });
    });
</script>
@endsection
