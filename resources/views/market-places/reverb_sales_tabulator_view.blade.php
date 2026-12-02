@extends('layouts.vertical', ['title' => 'Reverb Daily Sales Data', 'sidenav' => 'condensed'])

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

        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0px !important;
        }

        /* Custom pagination label */
        .tabulator-paginator label {
            margin-right: 5px;
        }

        #rvb-toolbar { display: flex; flex-direction: column; gap: .35rem; margin-bottom: .35rem; }
        #rvb-toolbar .rvb-row { display: flex; flex-wrap: nowrap; align-items: center; gap: .35rem; min-width: 0; }
        #rvb-toolbar .btn {
            flex: 0 0 auto; height: 31px; padding: .2rem .45rem; white-space: nowrap;
            display: inline-flex; align-items: center; gap: .25rem;
        }
        #rvb-toolbar #sku-search { flex: 0 0 140px; width: 140px; min-width: 0; height: 31px; font-size: 12px; }
        #rvb-toolbar #summary-stats { display: contents; }
        #rvb-toolbar .badge {
            flex: 0 0 auto; font-size: 12px !important; font-weight: 700;
            padding: .25rem .4rem !important; white-space: nowrap;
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
        'page_title' => 'Reverb Daily Sales Data (Last 30 Days)',
        'sub_title' => 'Reverb Daily Sales Analysis - Last 30 Days',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div id="rvb-toolbar" title="Last 30 days, live from Reverb. Purchase margin {{ (int) ($marginPercent ?? 85) }}%.">
                    <div id="summary-stats">
                        <h6 class="mb-0">Summary Statistics (Last 30 Days)</h6>
                        <h6 class="mb-0">L60 Statistics (Last 60 Days)</h6>
                    </div>
                    <div class="rvb-row">
                        <div class="dropdown d-inline-block">
                            <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                                id="columnVisibilityDropdown" data-bs-toggle="dropdown" aria-expanded="false"
                                title="Columns" aria-label="Columns">
                                <i class="fas fa-table-columns"></i>
                            </button>
                            <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu"
                                style="max-height: 400px; overflow-y: auto;">
                            </ul>
                        </div>
                        <button id="show-all-columns-btn" class="btn btn-sm btn-outline-secondary" title="Show All" aria-label="Show All">
                            <i class="fa fa-eye"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-success" id="export-btn" title="Export" aria-label="Export">
                            <i class="fa fa-file-excel"></i>
                        </button>
                        <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="SKU" aria-label="Search by SKU">
                        <span class="badge bg-primary fs-6 p-2" id="total-orders-badge" style="color: #000; font-weight: bold;">Orders: 0</span>
                        <span class="badge bg-success fs-6 p-2" id="total-quantity-badge" style="color: #000; font-weight: bold;">Quantity: 0</span>
                        <span class="badge bg-info fs-6 p-2" id="total-revenue-badge" style="color: white; font-weight: bold;">Sales: $0</span>
                        <span class="badge fs-6 p-2" id="y-sales-badge" style="background-color: #fd7e14; color: white; font-weight: bold;" title="Yesterday's sales (UTC) = Σ order total for yesterday">Y Sales: $0</span>
                        @include('partials.y-badge-history', ['yhPage' => 'reverb_sales_tabulator'])
                        <span class="badge fs-6 p-2" id="l7-sales-badge" style="background-color: #6610f2; color: white; font-weight: bold;" title="Last 7 days sales (UTC) = Σ order total for the last 7 days">L7 Sales: $0</span>
                        <span class="badge bg-danger fs-6 p-2" id="pft-percentage-badge" style="color: white; font-weight: bold;" title="GPFT % = rounded T PFT ÷ rounded product sales. T PFT = (product sales × {{ (int) ($marginPercent ?? 85) }}%) − COGS − COGS Ship.">GPFT: 0%</span>
                        <span class="badge fs-6 p-2" id="roi-percentage-badge" style="background-color: purple; color: white; font-weight: bold;" title="GROI % = rounded T PFT ÷ rounded COGS. COGS = LP × Qty.">GROI: 0%</span>
                        <span class="badge fs-6 p-2" id="tacos-percentage-badge"
                            title="Ads%/TACOS on master = Bump fees ÷ Sales × 100. Bump is shown here but not cut from N PFT/N ROI (same as /all-marketplace-master)."
                            style="background-color: #6f42c1; color: white; font-weight: bold;">TACOS %: 0.0%</span>
                        <span class="badge fs-6 p-2" id="m-pft-badge"
                            title="N PFT matches GPFT. Bump is not cut from it."
                            style="background-color: #fd7e14; color: white; font-weight: bold;">N PFT: 0%</span>
                        <span class="badge fs-6 p-2" id="n-roi-badge"
                            title="N ROI matches GROI. Bump is not cut from it."
                            style="background-color: #e83e8c; color: white; font-weight: bold;">N ROI: 0%</span>
                    </div>
                    <div class="rvb-row">
                        <span class="badge bg-warning fs-6 p-2" id="avg-price-badge" style="color: black; font-weight: bold;">Avg Price: $0</span>
                        @include('partials.analytics-dil-badge', ['dilChannel' => 'reverb'])
                        <span class="badge bg-dark fs-6 p-2" id="pft-total-badge" style="color: white; font-weight: bold;">PFT: $0</span>
                        <span class="badge bg-secondary fs-6 p-2" id="total-cogs-badge" style="color: white; font-weight: bold;">COGS: $0</span>
                        <span class="badge fs-6 p-2" id="cogs-ship-badge" style="background-color: #b45309; color: white; font-weight: bold;" title="Σ COGS Ship. One Shipping Master slab for T Weight, subtracted once. A combo with Label Qty 2 or more adds one slab per package. An empty band uses that package's SKU weight.">COGS Ship: $0</span>
                        <span class="badge bg-info fs-6 p-2" id="total-fees-badge" style="color: white; font-weight: bold;">T Fees: $0</span>
                        <span class="badge fs-6 p-2" id="fee-percentage-badge" style="background-color: #6c757d; color: white; font-weight: bold;">Fee: 0%</span>
                        <span class="badge fs-6 p-2" id="bump-fees-badge" style="background-color: #e83e8c; color: white; font-weight: bold;">Bump Fees: $0</span>
                        <span class="badge fs-6 p-2" id="bump-percentage-badge" style="background-color: #d63384; color: white; font-weight: bold;">Bump: 0%</span>
                    </div>
                    <div class="rvb-row">
                        <span class="badge fs-6 p-2" id="selling-fees-badge" style="background-color: #20c997; color: white; font-weight: bold;">Selling Fees: $0</span>
                        <span class="badge fs-6 p-2" id="selling-percentage-badge" style="background-color: #198754; color: white; font-weight: bold;">Selling: 0%</span>
                        <span class="badge fs-6 p-2" id="checkout-fees-badge" style="background-color: #0dcaf0; color: white; font-weight: bold;">Checkout Fees: $0</span>
                        <span class="badge fs-6 p-2" id="checkout-percentage-badge" style="background-color: #0d6efd; color: white; font-weight: bold;">Checkout: 0%</span>
                        <span class="badge fs-6 p-2" id="l60-sales-badge" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; font-weight: bold;">
                            <i class="fa fa-chart-line"></i> L60 Sales: $0
                        </span>
                        <span class="badge fs-6 p-2" id="l60-orders-badge" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); color: white; font-weight: bold;">
                            <i class="fa fa-shopping-cart"></i> L60 Orders: 0
                        </span>
                        <span class="badge fs-6 p-2" id="l60-quantity-badge" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); color: white; font-weight: bold;">
                            <i class="fa fa-box"></i> L60 Quantity: 0
                        </span>
                        <span class="badge fs-6 p-2" id="l60-pft-badge" style="background: linear-gradient(135deg, #fa709a 0%, #fee140 100%); color: white; font-weight: bold;">
                            <i class="fa fa-dollar-sign"></i> L60 PFT: $0
                        </span>
                    </div>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="reverb-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column;">
                    <div id="reverb-table" style="flex: 1;"></div>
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
    const COLUMN_VIS_KEY = "reverb_sales_tabulator_column_visibility";
    const CA_YESTERDAY = @json(\Carbon\Carbon::now('America/Los_Angeles')->subDay()->toDateString());
    const L7_START = @json(\Carbon\Carbon::now('America/Los_Angeles')->subDays(7)->toDateString());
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
        
        // Load L60 sales statistics
        function loadL60Sales() {
            $.ajax({
                url: '/reverb/sales/l60-sales',
                type: 'GET',
                success: function(response) {
                    if (response.success && response.data) {
                        const data = response.data;
                        $('#l60-sales-badge').html(`<i class="fa fa-chart-line"></i> L60 Sales: $${parseFloat(data.total_sales).toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 0})}`);
                        $('#l60-orders-badge').html(`<i class="fa fa-shopping-cart"></i> L60 Orders: ${parseInt(data.total_orders).toLocaleString()}`);
                        $('#l60-quantity-badge').html(`<i class="fa fa-box"></i> L60 Quantity: ${parseInt(data.total_quantity).toLocaleString()}`);
                        $('#l60-pft-badge').html(`<i class="fa fa-dollar-sign"></i> L60 PFT: $${parseFloat(data.total_pft).toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 0})}`);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error loading L60 sales:', error);
                }
            });
        }

        // Load L60 sales on page load
        loadL60Sales();
        
        // Initialize Tabulator
        console.log("Initializing Tabulator for Reverb Daily Sales Data...");
        table = new Tabulator("#reverb-table", {
            ajaxURL: "/reverb/sales/daily-data",
            ajaxSorting: false,
            layout: "fitDataStretch",
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200],
            paginationCounter: "rows",
            ajaxResponse: function(url, params, response) {
                console.log("AJAX Response received:", response);
                if (Array.isArray(response)) {
                    console.log("Number of records:", response.length);
                }
                return response;
            },
            ajaxError: function(error) {
                console.error("AJAX Error:", error);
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
            initialSort: [{
                column: "order_date",
                dir: "desc"
            }],
            columns: [
                {
                    title: "Order Number",
                    field: "order_number",
                    width: 180,
                    frozen: true,
                    headerFilter: "input",
                    headerFilterPlaceholder: "Search..."
                },
                {
                    title: "SKU",
                    field: "sku",
                    sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                    width: 150,
                    frozen: true,
                    headerFilter: "input",
                    headerFilterPlaceholder: "Search SKU...",
                    cssClass: "text-primary fw-bold"
                },
                {
                    title: "Quantity",
                    field: "quantity",
                    width: 80,
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        return cell.getValue() || 1;
                    }
                },
                {
                    title: "Order Date",
                    field: "order_date",
                    width: 120,
                    sorter: "date"
                },
                {
                    title: "Status",
                    field: "status",
                    width: 120,
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (!value) return '';
                        let color = 'secondary';
                        if (value.toLowerCase().includes('paid')) color = 'success';
                        else if (value.toLowerCase().includes('shipped')) color = 'info';
                        else if (value.toLowerCase().includes('cancelled') || value.toLowerCase().includes('cancel')) color = 'danger';
                        else if (value.toLowerCase().includes('pending')) color = 'warning';
                        return `<span class="badge bg-${color}">${value}</span>`;
                    }
                },
                {
                    title: "Product Subtotal",
                    field: "product_subtotal",
                    width: 120,
                    hozAlign: "right",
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
                    title: "Unit Price",
                    field: "unit_price",
                    width: 100,
                    hozAlign: "right",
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
                    title: "Amount",
                    field: "amount",
                    width: 100,
                    hozAlign: "right",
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
                    title: "Shipping",
                    field: "shipping_amount",
                    width: 100,
                    hozAlign: "right",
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
                    title: "Tax",
                    field: "tax_amount",
                    width: 80,
                    hozAlign: "right",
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
                    title: "Selling Fee",
                    field: "selling_fee",
                    width: 100,
                    hozAlign: "right",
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
                    title: "Bump Fee",
                    field: "bump_fee",
                    width: 100,
                    hozAlign: "right",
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
                    title: "Checkout Fee",
                    field: "direct_checkout_fee",
                    width: 110,
                    hozAlign: "right",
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
                    title: "Total Fees",
                    field: "total_fees",
                    width: 100,
                    hozAlign: "right",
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
                    title: "Payout",
                    field: "payout_amount",
                    width: 100,
                    hozAlign: "right",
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
                    title: "LP",
                    field: "lp",
                    width: 80,
                    hozAlign: "right",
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
                    title: "T Wt",
                    field: "t_weight",
                    width: 70,
                    hozAlign: "right",
                    sorter: "number",
                    headerTooltip: "T Weight = Dim & Wt ACT lb × Qty"
                },
                {
                    title: "Ship",
                    field: "ship",
                    width: 80,
                    hozAlign: "right",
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
                    field: "ship_cost",
                    width: 90,
                    hozAlign: "right",
                    sorter: "number",
                    headerTooltip: "One slab for T Weight. A combo adds one slab per package.",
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
                    width: 80,
                    hozAlign: "right",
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
                    title: "PFT Each",
                    field: "pft_each",
                    width: 100,
                    hozAlign: "right",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        const color = value >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color: ${color}; font-weight: bold;">$${value.toFixed(2)}</span>`;
                    }
                },
                {
                    title: "PFT Each %",
                    field: "pft_each_pct",
                    width: 100,
                    hozAlign: "right",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        const color = value >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color: ${color}; font-weight: bold;">${value.toFixed(2)}%</span>`;
                    }
                },
                {
                    title: "T PFT",
                    field: "pft",
                    width: 100,
                    hozAlign: "right",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        const color = value >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color: ${color}; font-weight: bold;">$${value.toFixed(2)}</span>`;
                    }
                },
                {
                    title: "GROI %",
                    field: "roi",
                    headerTooltip: "GROI % = T PFT ÷ COGS × 100.",
                    width: 80,
                    hozAlign: "right",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        const color = value >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color: ${color}; font-weight: bold;">${value.toFixed(2)}%</span>`;
                    }
                },
                {
                    title: "Buyer Name",
                    field: "buyer_name",
                    width: 150
                },
                {
                    title: "Buyer Email",
                    field: "buyer_email",
                    width: 180
                },
                {
                    title: "City",
                    field: "shipping_city",
                    width: 120
                },
                {
                    title: "State",
                    field: "shipping_state",
                    width: 100
                },
                {
                    title: "Country",
                    field: "shipping_country",
                    width: 100
                },
                {
                    title: "Payment Method",
                    field: "payment_method",
                    width: 120
                },
                {
                    title: "Order Type",
                    field: "order_type",
                    width: 120
                },
                {
                    title: "Shipment Status",
                    field: "shipment_status",
                    width: 120
                },
                {
                    title: "Paid At",
                    field: "paid_at",
                    width: 140
                },
                {
                    title: "Shipped At",
                    field: "shipped_at",
                    width: 140
                },
                {
                    title: "Title",
                    field: "title",
                    width: 250
                }
            ]
        });

        // SKU Search functionality
        $('#sku-search').on('keyup', function() {
            const value = $(this).val();
            table.setFilter("sku", "like", value);
        });

        // Update summary stats
        function updateSummary() {
            const data = table.getData("active");
            let totalOrders = 0;
            let totalQuantity = 0;
            let totalRevenue = 0;
            let totalFees = 0;
            let totalPft = 0;
            let totalWeightedPrice = 0;
            let totalQuantityForPrice = 0;
            let totalCogs = 0;
            let totalCogsShip = 0;
            let l30Sales = 0; // Sales for last 30 days only
            let ySales = 0;   // Yesterday's sales (UTC)
            let l7Sales = 0;  // Last 7 days sales (UTC)
            let totalBumpFees = 0; // Sum of bump fees
            let totalSellingFees = 0; // Sum of selling fees
            let totalCheckoutFees = 0; // Sum of checkout fees

            // NOTE: The server already restricts the response to the California L30 window
            // (see ReverbSalesController::getDailyData). We must NOT re-filter here using the
            // browser's local timezone (IST for us) — that previously shifted the window and
            // dropped the most recent day, undercounting Sales vs Reverb.

            data.forEach(row => {
                // Skip rows with empty SKU or order_number
                const rowSku = row.sku || row.display_sku || '';
                if (!rowSku || !row.order_number || row.order_number === '') {
                    return;
                }
                
                // Skip cancelled orders
                const status = (row.status || '').toLowerCase();
                if (status.includes('cancel') || status.includes('refund')) {
                    return;
                }
                
                // Skip orders without a date (server already applied the L30 window)
                if (!row.order_date) {
                    return;
                }
                
                // All calculations below are for the server-provided L30 window
                totalOrders++;
                
                const quantity = parseInt(row.quantity) || 1;
                totalQuantity += quantity;
                
                // Profit-side revenue = product_subtotal (margin applies to the item price).
                const lineRevenue = parseFloat(row.product_subtotal) || parseFloat(row.amount) || 0;
                totalRevenue += lineRevenue;
                // Displayed "Sales" = Reverb order total (product + shipping + tax) to match
                // Reverb's dashboard. Shipping is usually FREE and tax is included in `amount`.
                const lineSales = parseFloat(row.amount) || parseFloat(row.product_subtotal) || 0;
                l30Sales += lineSales;

                // Yesterday's sales (UTC), by stored UTC order_date
                if (row.order_date === CA_YESTERDAY) {
                    ySales += lineSales;
                }
                // Last 7 days sales (UTC): order_date within [L7_START .. today]
                if (row.order_date >= L7_START) {
                    l7Sales += lineSales;
                }
                
                // Fees
                totalFees += parseFloat(row.total_fees) || 0;
                
                // Bump Fees
                totalBumpFees += parseFloat(row.bump_fee) || 0;
                
                // Selling Fees
                totalSellingFees += parseFloat(row.selling_fee) || 0;
                
                // Checkout Fees
                totalCheckoutFees += parseFloat(row.direct_checkout_fee) || 0;
                
                // For weighted average price
                const unitPrice = parseFloat(row.unit_price) || 0;
                if (quantity > 0 && unitPrice > 0) {
                    totalWeightedPrice += unitPrice * quantity;
                    totalQuantityForPrice += quantity;
                }
                
                // Use backend-calculated values
                const pft = parseFloat(row.pft) || 0;
                const cogs = parseFloat(row.cogs) || 0;
                
                totalPft += pft;
                totalCogs += cogs;
                totalCogsShip += parseFloat(row.ship_cost) || 0;
            });

            // Calculate average price (weighted by quantity)
            const avgPrice = totalQuantityForPrice > 0 ? totalWeightedPrice / totalQuantityForPrice : 0;

            const gpftDollars = Math.round(totalPft);
            const salesDollars = Math.round(totalRevenue);
            const cogsDollars = Math.round(totalCogs);
            const pftPercentage = salesDollars !== 0 ? (gpftDollars / salesDollars) * 100 : 0;
            const roiPercentage = cogsDollars !== 0 ? (gpftDollars / cogsDollars) * 100 : 0;
            
            // Calculate Fee Percentage: (Total Fees / Total Revenue) * 100
            const feePercentage = totalRevenue > 0 ? (totalFees / totalRevenue) * 100 : 0;
            
            // Bump % / TACOS (Ads%) = Bump Fees ÷ displayed Sales (amount) — same basis as master Ads%.
            const bumpPercentage = l30Sales > 0 ? (totalBumpFees / l30Sales) * 100 : 0;
            
            // Calculate Selling Percentage: (Selling Fees / Total Revenue) * 100
            const sellingPercentage = totalRevenue > 0 ? (totalSellingFees / totalRevenue) * 100 : 0;
            
            // Calculate Checkout Percentage: (Checkout Fees / Total Revenue) * 100
            const checkoutPercentage = totalRevenue > 0 ? (totalCheckoutFees / totalRevenue) * 100 : 0;

            $('#total-orders-badge').text('Orders: ' + totalOrders.toLocaleString());
            $('#total-quantity-badge').text('Quantity: ' + totalQuantity.toLocaleString());
            // Show Reverb order total (matches Reverb dashboard "Sales")
            $('#total-revenue-badge').text('Sales: $' + Math.round(l30Sales).toLocaleString());
            if (window.ChBadgeHistory) {
                // setText keeps the history dot; setLive paints it and reports today's value for the history.
                ChBadgeHistory.setText('#y-sales-badge', 'Y Sales: $' + Math.round(ySales).toLocaleString());
                ChBadgeHistory.setLive('y_sales', ySales);
            } else {
                $('#y-sales-badge').text('Y Sales: $' + Math.round(ySales).toLocaleString());
            }
            $('#l7-sales-badge').text('L7 Sales: $' + Math.round(l7Sales).toLocaleString());
            $('#pft-percentage-badge').text('GPFT: ' + Math.round(pftPercentage) + '%');
            $('#roi-percentage-badge').text('GROI: ' + Math.round(roiPercentage) + '%');
            $('#tacos-percentage-badge').text('TACOS %: ' + bumpPercentage.toFixed(1) + '%');
            $('#m-pft-badge').text('N PFT: ' + Math.round(pftPercentage) + '%');
            $('#n-roi-badge').text('N ROI: ' + Math.round(roiPercentage) + '%');
            $('#avg-price-badge').text('Avg Price: $' + Math.round(avgPrice).toLocaleString());
            $('#pft-total-badge').text('PFT: $' + Math.round(totalPft).toLocaleString());
            
            // Color code PFT Total badge
            const pftBadge = $('#pft-total-badge');
            if (totalPft >= 0) {
                pftBadge.removeClass('bg-danger').addClass('bg-dark');
            } else {
                pftBadge.removeClass('bg-dark').addClass('bg-danger');
            }
            
            $('#total-cogs-badge').text('COGS: $' + cogsDollars.toLocaleString());
            $('#cogs-ship-badge').text('COGS Ship: $' + Math.round(totalCogsShip).toLocaleString());
            $('#total-fees-badge').text('T Fees: $' + Math.round(totalFees).toLocaleString());
            $('#fee-percentage-badge').text('Fee: ' + Math.round(feePercentage) + '%');
            $('#bump-fees-badge').text('Bump Fees: $' + Math.round(totalBumpFees).toLocaleString());
            $('#bump-percentage-badge').text('Bump: ' + Math.round(bumpPercentage) + '%');
            $('#selling-fees-badge').text('Selling Fees: $' + Math.round(totalSellingFees).toLocaleString());
            $('#selling-percentage-badge').text('Selling: ' + Math.round(sellingPercentage) + '%');
            $('#checkout-fees-badge').text('Checkout Fees: $' + Math.round(totalCheckoutFees).toLocaleString());
            $('#checkout-percentage-badge').text('Checkout: ' + Math.round(checkoutPercentage) + '%');
        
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
            const menu = document.getElementById("column-dropdown-menu");
            menu.innerHTML = '';

            fetch('/reverb/sales/column-visibility', {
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
                if (def.field) {
                    visibility[def.field] = col.isVisible();
                }
            });

            fetch('/reverb/sales/column-visibility', {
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
            fetch('/reverb/sales/column-visibility', {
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

        // Export functionality
        $('#export-btn').on('click', function() {
            table.download("csv", "reverb_sales_data.csv");
        });
    });
</script>
@endsection
