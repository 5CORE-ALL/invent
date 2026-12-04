@extends('layouts.vertical', ['title' => 'Mercari With Ship Daily Sales', 'sidenav' => 'condensed'])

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
    
        /* Column visibility — 3 groups (Basic / Price / Other), same headers as /amazon-tabulator-view */
        #column-dropdown-menu.show {
            min-width: min(92vw, 560px);
            max-width: min(96vw, 640px);
            max-height: 70vh;
            overflow-y: auto;
            padding: 0.4rem 0.5rem 0.55rem;
        }
        #column-dropdown-menu > li.col-vis-full {
            list-style: none;
        }
        #column-dropdown-menu .col-vis-groups {
            display: grid;
            grid-template-columns: repeat(3, minmax(140px, 1fr));
            gap: 8px;
            list-style: none;
            margin: 0;
            padding: 0;
        }
        #column-dropdown-menu .col-vis-group {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 6px;
            padding: 6px;
            min-height: 120px;
            display: flex;
            flex-direction: column;
        }
        #column-dropdown-menu .col-vis-group-title {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #495057;
            margin: 0 0 6px;
            padding: 2px 4px;
            border-bottom: 1px solid #dee2e6;
            user-select: none;
            cursor: pointer;
        }
        #column-dropdown-menu .col-vis-group-title input[type="checkbox"] {
            margin: 0;
            flex-shrink: 0;
            cursor: pointer;
        }
        #column-dropdown-menu .col-vis-group-list {
            flex: 1;
            min-height: 60px;
            max-height: 320px;
            overflow-y: auto;
            margin: 0;
            padding: 0;
            list-style: none;
        }
        #column-dropdown-menu .col-vis-item {
            list-style: none;
            margin: 0;
            padding: 0;
        }
        #column-dropdown-menu .col-vis-item > label {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 3px 5px;
            margin: 0;
            font-size: 0.8rem;
            cursor: pointer;
            border-radius: 4px;
        }
        #column-dropdown-menu .col-vis-item > label:hover {
            background: #e9ecef;
        }
        #column-dropdown-menu .col-vis-item > label input[type="checkbox"] {
            margin: 0;
            flex-shrink: 0;
        }
        @media (max-width: 576px) {
            #column-dropdown-menu .col-vis-groups {
                grid-template-columns: 1fr;
            }
        }
        /* sales-center-align: headers + cells */
        .tabulator .tabulator-header .tabulator-col,
        .tabulator .tabulator-header .tabulator-col .tabulator-col-content {
            text-align: center !important;
        }
        .tabulator .tabulator-header .tabulator-col .tabulator-col-title {
            text-align: center !important;
            justify-content: center !important;
        }
        .tabulator .tabulator-cell {
            text-align: center !important;
            justify-content: center !important;
        }
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Mercari With Ship Daily Sales',
        'sub_title' => 'All Mercari orders except cancelled. Margin 88%. COGS Ship is the weight slab, once.',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-3">
                <h4>Mercari With Ship Daily Sales <span class="badge bg-success">All orders</span></h4>
                <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
                    <!-- Upload Button -->
                    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#uploadModal">
                        <i class="fa fa-upload"></i> Upload CSV
                    </button>

                    <!-- Column Visibility Dropdown -->
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fa fa-eye"></i> Columns
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu">
                        </ul>
                    </div>
                    <button id="show-all-columns-btn" class="btn btn-sm btn-outline-secondary">
                        <i class="fa fa-eye"></i> Show All
                    </button>

                    <button type="button" class="btn btn-sm btn-success" id="export-btn">
                        <i class="fa fa-file-excel"></i> Export
                    </button>

                    <a href="/mercari-without-ship" class="btn btn-sm btn-warning">
                        <i class="fa fa-money-bill"></i> View Without Ship
                    </a>
                </div>

                <!-- Summary Stats -->
                <div id="summary-stats" class="mt-2 p-3 bg-light rounded">
                    <h6 class="mb-3">Summary Statistics</h6>
                    <div class="d-flex flex-wrap gap-2">
                        <span class="badge bg-primary fs-6 p-2" id="total-orders-badge"
                            style="color: white; font-weight: bold;">Total Orders: 0</span>
                        <span class="badge bg-success fs-6 p-2" id="total-sales-badge"
                            style="color: white; font-weight: bold;">Total Sales: $0.00</span>
                        @include('sales.partials.y-sales-badge', ['yhPage' => 'mercari_with_ship', 'ySalesNote' => 'Mercari orders — item price, excl. cancelled.'])
                        <span class="badge bg-info fs-6 p-2" id="total-revenue-badge"
                            style="color: white; font-weight: bold;">Total Revenue: $0.00</span>
                        <span class="badge bg-danger fs-6 p-2" id="pft-percentage-badge"
                            style="color: white; font-weight: bold;" title="GPFT % = rounded PFT ÷ rounded sales. PFT = (item price × 88%) − COGS − COGS Ship.">GPFT: 0%</span>
                        <span class="badge fs-6 p-2" id="roi-percentage-badge"
                            style="background-color: purple; color: white; font-weight: bold;" title="GROI % = rounded PFT ÷ rounded COGS. COGS = LP × Qty.">GROI: 0%</span>
                        <span class="badge bg-warning fs-6 p-2" id="avg-price-badge"
                            style="color: black; font-weight: bold;">Avg Price: $0.00</span>
                        <span class="badge bg-dark fs-6 p-2" id="pft-total-badge"
                            style="color: white; font-weight: bold;">GPFT Total: $0.00</span>
                        <span class="badge bg-secondary fs-6 p-2" id="total-cogs-badge"
                            style="color: white; font-weight: bold;">Total COGS: $0</span>
                        <span class="badge fs-6 p-2" id="cogs-ship-badge"
                            style="background-color: #b45309; color: white; font-weight: bold;" title="Σ COGS Ship. One Shipping Master slab for T Weight, subtracted once. A combo with Label Qty 2 or more adds one slab per package. An empty band uses that package's SKU weight.">COGS Ship: $0</span>
                        <span class="badge fs-6 p-2" id="net-proceeds-badge"
                            style="background-color: #17a2b8; color: white; font-weight: bold;">Net Proceeds: $0.00</span>
                        <span class="badge fs-6 p-2" id="total-fees-badge"
                            style="background-color: #28a745; color: white; font-weight: bold;">Total Fees: $0.00</span>
                    </div>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="mercari-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column;">
                    <!-- Item ID Search -->
                    <div class="p-2 bg-light border-bottom">
                        <input type="text" id="item-search" class="form-control form-control-sm"
                            placeholder="Search by Item ID or Title...">
                    </div>
                    <!-- Table body (scrollable section) -->
                    <div id="mercari-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Upload Modal -->
    <div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="uploadModalLabel">Upload Mercari Daily Data</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="upload-form" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label for="file-input" class="form-label">Select CSV/Excel File</label>
                            <input type="file" class="form-control" id="file-input" name="file" accept=".csv,.xlsx,.xls,.txt" required>
                            <div class="form-text">Accepted formats: CSV, XLSX, XLS, TXT (tab-separated)</div>
                        </div>
                        <div id="upload-progress" class="mb-3" style="display: none;">
                            <div class="progress">
                                <div id="upload-progress-bar" class="progress-bar progress-bar-striped progress-bar-animated" 
                                     role="progressbar" style="width: 0%"></div>
                            </div>
                            <small id="upload-status" class="text-muted"></small>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="upload-btn">
                        <i class="fa fa-upload"></i> Upload
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        const COLUMN_VIS_KEY = "mercari_sales_column_visibility";
        let table = null;

        // Toast notification function
        function showToast(message, type = 'info') {
            const toastContainer = document.querySelector('.toast-container');
            if (!toastContainer) return;

            const toast = document.createElement('div');
            toast.className =
                `toast align-items-center text-white bg-${type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info'} border-0`;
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
            console.log("Initializing Tabulator for Mercari With Ship Daily Sales...");
            table = new Tabulator("#mercari-table", {
                columnDefaults: { hozAlign: "center", headerHozAlign: "center" },
                ajaxURL: "/mercari/daily-data-with-ship",
                ajaxSorting: false,
                layout: "fitDataStretch",
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [10, 25, 50, 100, 200],
                paginationCounter: "rows",
                ajaxResponse: function(url, params, response) {
                    console.log("AJAX Response received:", response);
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
                    column: "sold_date",
                    dir: "desc"
                }],
                columns: [{
                        title: "Item ID",
                        field: "item_id",
                        width: 150,
                        frozen: true,
                        headerFilter: "input",
                        headerFilterPlaceholder: "Search Item ID...",
                    },
                    {
                        title: "Item Title",
                        field: "item_title",
                        width: 300,
                        headerFilter: "input",
                        headerFilterPlaceholder: "Search Title...",
                    },
                    {
                        title: "SKU",
                        field: "sku",
                        width: 150,
                        headerFilter: "input",
                        headerFilterPlaceholder: "Search SKU...",
                        cssClass: "text-primary fw-bold"
                    },
                    {
                        title: "Order Status",
                        field: "order_status",
                        width: 120,
                        formatter: function(cell) {
                            const value = cell.getValue();
                            if (!value) return '';
                            let color = 'secondary';
                            if (value.toLowerCase().includes('completed')) color = 'success';
                            else if (value.toLowerCase().includes('cancelled')) color = 'danger';
                            else if (value.toLowerCase().includes('wait')) color = 'warning';
                            return `<span class="badge bg-${color}">${value}</span>`;
                        }
                    },
                    {
                        title: "Sold Date",
                        field: "sold_date",
                        sorter: "datetime",
                        width: 120,
                        formatter: function(cell) {
                            const value = cell.getValue();
                            if (!value) return '';
                            const date = new Date(value);
                            return date.toLocaleDateString();
                        }
                    },
                    {
                        title: "Canceled Date",
                        field: "canceled_date",
                        sorter: "datetime",
                        width: 120,
                        visible: false,
                        formatter: function(cell) {
                            const value = cell.getValue();
                            if (!value) return '';
                            const date = new Date(value);
                            return date.toLocaleDateString();
                        }
                    },
                    {
                        title: "Completed Date",
                        field: "completed_date",
                        sorter: "datetime",
                        width: 120,
                        visible: false,
                        formatter: function(cell) {
                            const value = cell.getValue();
                            if (!value) return '';
                            const date = new Date(value);
                            return date.toLocaleDateString();
                        }
                    },
                    {
                        title: "Shipped To State",
                        field: "shipped_to_state",
                        width: 120,
                        visible: false,
                    },
                    {
                        title: "Shipped From State",
                        field: "shipped_from_state",
                        width: 120,
                        visible: false,
                    },
                    {
                        title: "Item Price",
                        field: "item_price",
                        hozAlign: "center",
                        sorter: "number",
                        width: 100,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    },
                    {
                        title: "Buyer Shipping Fee",
                        field: "buyer_shipping_fee",
                        hozAlign: "center",
                        sorter: "number",
                        width: 120,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    },
                    {
                        title: "Seller Shipping Fee",
                        field: "seller_shipping_fee",
                        hozAlign: "center",
                        sorter: "number",
                        width: 120,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    },
                    {
                        title: "Mercari Selling Fee",
                        field: "mercari_selling_fee",
                        hozAlign: "center",
                        sorter: "number",
                        width: 120,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    },
                    {
                        title: "Payment Processing Fee (Seller)",
                        field: "payment_processing_fee_charged_to_seller",
                        hozAlign: "center",
                        sorter: "number",
                        width: 150,
                        visible: false,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    },
                    {
                        title: "Shipping Adjustment Fee",
                        field: "shipping_adjustment_fee",
                        hozAlign: "center",
                        sorter: "number",
                        width: 150,
                        visible: false,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    },
                    {
                        title: "Penalty Fee",
                        field: "penalty_fee",
                        hozAlign: "center",
                        sorter: "number",
                        width: 100,
                        visible: false,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    },
                    {
                        title: "Net Seller Proceeds",
                        field: "net_seller_proceeds",
                        hozAlign: "center",
                        sorter: "number",
                        width: 140,
                        formatter: function(cell) {
                            const value = cell.getValue();
                            const color = value >= 0 ? '#28a745' : '#dc3545';
                            return `<span style="color: ${color}; font-weight: bold;">$${parseFloat(value || 0).toFixed(2)}</span>`;
                        }
                    },
                    {
                        title: "Sales Tax (Buyer)",
                        field: "sales_tax_charged_to_buyer",
                        hozAlign: "center",
                        sorter: "number",
                        width: 120,
                        visible: false,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    },
                    {
                        title: "Merchant Fees (Buyer)",
                        field: "merchant_fees_charged_to_buyer",
                        hozAlign: "center",
                        sorter: "number",
                        width: 140,
                        visible: false,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    },
                    {
                        title: "Service Fee (Buyer)",
                        field: "service_fee_charged_to_buyer",
                        hozAlign: "center",
                        sorter: "number",
                        width: 120,
                        visible: false,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    },
                    {
                        title: "Buyer Protection (Buyer)",
                        field: "buyer_protection_charged_to_buyer",
                        hozAlign: "center",
                        sorter: "number",
                        width: 150,
                        visible: false,
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    },
                    {
                        title: "Payment Processing Fee (Buyer)",
                        field: "payment_processing_fee_charged_to_buyer",
                        hozAlign: "center",
                        sorter: "number",
                        width: 180,
                        visible: false,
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
                        hozAlign: "center",
                        sorter: "number",
                        width: 100,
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
                        hozAlign: "center",
                        sorter: "number",
                        width: 80,
                        headerTooltip: "T Weight = Dim & Wt ACT lb × Qty"
                    },
                    {
                        title: "Ship",
                        field: "ship",
                        hozAlign: "center",
                        sorter: "number",
                        width: 100,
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
                        hozAlign: "center",
                        sorter: "number",
                        width: 110,
                        headerTooltip: "One slab for T Weight. A combo adds one slab per package.",
                        formatter: "money",
                        formatterParams: {
                            decimal: ".",
                            thousand: ",",
                            symbol: "$",
                            precision: 2
                        }
                    }
                ]
            });

            // Item Search functionality
            $('#item-search').on('keyup', function() {
                const value = $(this).val();
                // Search in both item_id and item_title
                table.setFilter(function(data) {
                    if (!value) return true;
                    const searchValue = value.toLowerCase();
                    return (data.item_id && data.item_id.toLowerCase().includes(searchValue)) ||
                           (data.item_title && data.item_title.toLowerCase().includes(searchValue));
                });
                setTimeout(function() {
                    updateSummary();
                }, 100);
            });

            // Update summary stats
            function updateSummary() {
                const data = table.getData("active");
                let totalOrders = 0;
                let totalSales = 0;
                let totalRevenue = 0;
                let totalPft = 0;
                let totalCogs = 0;
                let totalCogsShip = 0;
                let totalNetProceeds = 0;
                let totalFees = 0;

                data.forEach(row => {
                    if (!row.item_id || row.item_id === '') {
                        return;
                    }

                    const orderStatus = (row.order_status || '').toLowerCase();
                    const isCancelled = orderStatus.includes('cancelled') || orderStatus.includes('canceled');
                    if (isCancelled) {
                        return;
                    }

                    totalOrders++;
                    const itemPrice = parseFloat(row.item_price) || 0;
                    const netProceeds = parseFloat(row.net_seller_proceeds) || 0;
                    const mercariFee = parseFloat(row.mercari_selling_fee) || 0;
                    const paymentFee = parseFloat(row.payment_processing_fee_charged_to_seller) || 0;
                    const shippingAdj = parseFloat(row.shipping_adjustment_fee) || 0;
                    const penalty = parseFloat(row.penalty_fee) || 0;
                    totalSales += itemPrice;
                    totalRevenue += itemPrice;
                    totalNetProceeds += netProceeds;
                    totalFees += mercariFee + paymentFee + shippingAdj + penalty;

                    totalPft += parseFloat(row.pft) || 0;
                    totalCogs += parseFloat(row.cogs) || 0;
                    totalCogsShip += parseFloat(row.ship_cost) || 0;
                });

                // Calculate average price
                const avgPrice = totalOrders > 0 ? totalSales / totalOrders : 0;

                const gpftDollars = Math.round(totalPft);
                const salesDollars = Math.round(totalSales);
                const cogsDollars = Math.round(totalCogs);
                const pftPercentage = salesDollars !== 0 ? (gpftDollars / salesDollars) * 100 : 0;
                const roiPercentage = cogsDollars !== 0 ? (gpftDollars / cogsDollars) * 100 : 0;

                // Update badges
                $('#total-orders-badge').text('Total Orders: ' + totalOrders.toLocaleString());
                $('#total-sales-badge').text('Total Sales: $' + totalSales.toFixed(2));
                $('#total-revenue-badge').text('Total Revenue: $' + totalRevenue.toFixed(2));
                $('#pft-percentage-badge').text('GPFT: ' + Math.round(pftPercentage) + '%');
                $('#roi-percentage-badge').text('GROI: ' + Math.round(roiPercentage) + '%');
                $('#avg-price-badge').text('Avg Price: $' + avgPrice.toFixed(2));
                $('#pft-total-badge').text('GPFT Total: $' + totalPft.toFixed(2));
                $('#total-cogs-badge').text('Total COGS: $' + cogsDollars.toLocaleString());
                $('#cogs-ship-badge').text('COGS Ship: $' + Math.round(totalCogsShip).toLocaleString());
                $('#net-proceeds-badge').text('Net Proceeds: $' + totalNetProceeds.toFixed(2));
                $('#total-fees-badge').text('Total Fees: $' + totalFees.toFixed(2));

                // Color code PFT Total badge
                const pftBadge = $('#pft-total-badge');
                if (totalPft >= 0) {
                    pftBadge.removeClass('bg-danger').addClass('bg-dark');
                } else {
                    pftBadge.removeClass('bg-dark').addClass('bg-danger');
                }
            }

            // Column visibility — 3 groups (Basic / Price / Other), same box as /amazon/daily-sales
            const COL_VIS_CATEGORY_KEYS = ['basic', 'price', 'other'];
            const COL_VIS_CATEGORY_LABELS = {
                basic: 'Basic',
                price: 'Price',
                other: 'Other'
            };
            const COL_VIS_BASIC_FIELDS = ['order_id', 'order_number', 'channel_order_id', 'order_line_id', 'po_number', 'po_date', 'asin', 'sku', 'title', 'description', 'quantity', 'order_date', 'item_id', 'item_title', 'sold_date', 'customer', 'customer_name'];
            const COL_VIS_PRICE_FIELDS = ['price', 'unit_price', 'original_price', 'discount_amount', 'total_amount', 'total_price', 'sale_amount', 'final_settlement', 'item_price', 'buyer_shipping_fee', 'seller_shipping_fee', 'mercari_selling_fee', 'payment_processing_fee_charged_to_seller', 'shipping_adjustment_fee', 'penalty_fee', 'net_seller_proceeds', 'sales_tax_charged_to_buyer', 'merchant_fees_charged_to_buyer', 'service_fee_charged_to_buyer', 'buyer_protection_charged_to_buyer', 'payment_processing_fee_charged_to_buyer', 'lp', 'ship', 'ship_cost', 'cogs', 'pft_each', 'pft_each_pct', 'pft', 'roi', 'l30_sales', 'google_spent'];

            function classifyDailySalesColumn(field) {
                const f = String(field || '');
                if (COL_VIS_PRICE_FIELDS.indexOf(f) !== -1) return 'price';
                if (COL_VIS_BASIC_FIELDS.indexOf(f) !== -1) return 'basic';
                return 'other';
            }

            function syncDailySalesGroupHeaderCheckbox(groupEl) {
                if (!groupEl) return;
                const headerCb = groupEl.querySelector('.col-vis-group-toggle');
                const itemCbs = groupEl.querySelectorAll('.col-vis-item input[type="checkbox"]');
                if (!headerCb || !itemCbs.length) return;
                const checked = Array.from(itemCbs).filter(function(cb) { return cb.checked; }).length;
                headerCb.checked = checked === itemCbs.length;
                headerCb.indeterminate = checked > 0 && checked < itemCbs.length;
            }

            // Build Column Visibility Dropdown — 3 groups (Basic / Price / Other)
            function buildColumnDropdown() {
                const menu = document.getElementById("column-dropdown-menu");
                menu.innerHTML = '';

                fetch('/mercari-column-visibility', {
                        method: 'GET',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        }
                    })
                    .then(response => response.json())
                    .then(savedVisibility => {
                        const map = (savedVisibility && typeof savedVisibility === 'object') ? savedVisibility : {};

                        const groupsLi = document.createElement("li");
                        groupsLi.className = "col-vis-full";
                        const groupsWrap = document.createElement("div");
                        groupsWrap.className = "col-vis-groups";

                        const lists = {};
                        const groupEls = {};
                        COL_VIS_CATEGORY_KEYS.forEach(function(cat) {
                            const group = document.createElement("div");
                            group.className = "col-vis-group";
                            group.dataset.category = cat;

                            const titleEl = document.createElement("label");
                            titleEl.className = "col-vis-group-title";
                            const groupCb = document.createElement("input");
                            groupCb.type = "checkbox";
                            groupCb.className = "col-vis-group-toggle";
                            groupCb.dataset.group = cat;
                            groupCb.title = "Select / deselect all in " + COL_VIS_CATEGORY_LABELS[cat];
                            titleEl.appendChild(groupCb);
                            titleEl.appendChild(document.createTextNode(COL_VIS_CATEGORY_LABELS[cat]));
                            group.appendChild(titleEl);

                            const list = document.createElement("ul");
                            list.className = "col-vis-group-list";
                            list.dataset.category = cat;
                            group.appendChild(list);
                            groupsWrap.appendChild(group);
                            lists[cat] = list;
                            groupEls[cat] = group;
                        });

                        table.getColumns().forEach(function(col) {
                            const def = col.getDefinition();
                            if (!def.field) return;

                            const title = String(def.title || def.field);
                            const cat = classifyDailySalesColumn(def.field);
                            const isVisible = map.hasOwnProperty(def.field)
                                ? (map[def.field] !== false)
                                : col.isVisible();

                            const li = document.createElement("li");
                            li.className = "col-vis-item";
                            li.dataset.field = def.field;

                            const label = document.createElement("label");
                            const checkbox = document.createElement("input");
                            checkbox.type = "checkbox";
                            checkbox.value = def.field;
                            checkbox.className = "col-vis-field-toggle";
                            checkbox.checked = isVisible;

                            label.appendChild(checkbox);
                            label.appendChild(document.createTextNode(' ' + title));
                            li.appendChild(label);
                            lists[cat].appendChild(li);
                        });

                        COL_VIS_CATEGORY_KEYS.forEach(function(cat) {
                            syncDailySalesGroupHeaderCheckbox(groupEls[cat]);
                        });

                        groupsLi.appendChild(groupsWrap);
                        menu.appendChild(groupsLi);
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

                fetch('/mercari-column-visibility', {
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
                fetch('/mercari-column-visibility', {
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

            // Update summary when filters change
            table.on('dataFiltered', function() {
                updateSummary();
            });

            // Toggle column / group from dropdown
            document.getElementById("column-dropdown-menu").addEventListener("change", function(e) {
                if (e.target.type !== 'checkbox') return;

                if (e.target.classList.contains('col-vis-group-toggle')) {
                    const groupEl = e.target.closest('.col-vis-group');
                    const itemCbs = groupEl
                        ? groupEl.querySelectorAll('.col-vis-item input[type="checkbox"]')
                        : [];
                    itemCbs.forEach(function(cb) {
                        cb.checked = e.target.checked;
                        const col = table.getColumn(cb.value);
                        if (!col) return;
                        if (e.target.checked) col.show();
                        else col.hide();
                    });
                    e.target.indeterminate = false;
                    saveColumnVisibilityToServer();
                    return;
                }

                const field = e.target.value;
                const col = table.getColumn(field);
                if (col) {
                    if (e.target.checked) col.show();
                    else col.hide();
                }
                syncDailySalesGroupHeaderCheckbox(e.target.closest('.col-vis-group'));
                saveColumnVisibilityToServer();
            });

            // Keep the menu open while ticking columns
            document.getElementById("column-dropdown-menu").addEventListener("click", function(e) {
                if (e.target.closest('label') || e.target.type === 'checkbox') {
                    e.stopPropagation();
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
                table.download("csv", "mercari_with_ship_daily_sales_data.csv");
            });

            // Upload functionality
            $('#upload-btn').on('click', function() {
                const fileInput = document.getElementById('file-input');
                const file = fileInput.files[0];
                
                if (!file) {
                    showToast('Please select a file', 'error');
                    return;
                }

                const uploadId = 'mercari_' + Date.now();
                const totalChunks = 1; // Process in single chunk for simplicity
                
                $('#upload-progress').show();
                $('#upload-btn').prop('disabled', true);
                
                uploadChunk(file, 0, totalChunks, uploadId);
            });

            function uploadChunk(file, chunk, totalChunks, uploadId) {
                const formData = new FormData();
                formData.append('file', file);
                formData.append('chunk', chunk);
                formData.append('totalChunks', totalChunks);
                formData.append('uploadId', uploadId);

                $.ajax({
                    url: '/mercari/upload-daily-data',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    xhr: function() {
                        const xhr = new window.XMLHttpRequest();
                        xhr.upload.addEventListener("progress", function(evt) {
                            if (evt.lengthComputable) {
                                const percentComplete = Math.round((evt.loaded / evt.total) * 100);
                                $('#upload-progress-bar').css('width', percentComplete + '%');
                                $('#upload-status').text('Uploading: ' + percentComplete + '%');
                            }
                        }, false);
                        return xhr;
                    },
                    success: function(response) {
                        if (response.success) {
                            const progress = response.progress || 0;
                            $('#upload-progress-bar').css('width', progress + '%');
                            $('#upload-status').text(`Processing: ${response.imported} imported, ${response.skipped} skipped`);

                            if (chunk === totalChunks - 1) {
                                // Last chunk completed
                                showToast(`Successfully imported ${response.imported} records!`, 'success');
                                $('#upload-progress').hide();
                                $('#upload-btn').prop('disabled', false);
                                $('#uploadModal').modal('hide');
                                $('#file-input').val('');
                                
                                // Reload table data
                                table.replaceData();
                            }
                        } else {
                            showToast('Upload failed: ' + (response.message || 'Unknown error'), 'error');
                            $('#upload-progress').hide();
                            $('#upload-btn').prop('disabled', false);
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Upload error:', error);
                        showToast('Upload failed: ' + (xhr.responseJSON?.message || error), 'error');
                        $('#upload-progress').hide();
                        $('#upload-btn').prop('disabled', false);
                    }
                });
            }
        });
    </script>
@endsection

