@extends('layouts.vertical', ['title' => 'TikTok 2 Daily Sales Data', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }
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
        .tabulator-paginator label { margin-right: 5px; }
    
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
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'TikTok 2 Daily Sales Data',
        'sub_title' => 'TikTok Shop Orders API (L30) — same source as TikTok 1',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-3">
                <h4>TikTok 2 Daily Sales Data (L30)</h4>
                <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button" id="columnVisibilityDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fa fa-eye"></i> Columns
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu"></ul>
                    </div>
                    <button id="show-all-columns-btn" class="btn btn-sm btn-outline-secondary"><i class="fa fa-eye"></i> Show All</button>
                    <button type="button" class="btn btn-sm btn-success" id="export-btn"><i class="fa fa-file-excel"></i> Export</button>
                </div>
                <div id="summary-stats" class="mt-2 p-3 bg-light rounded">
                    <h6 class="mb-3">Summary Statistics</h6>
                    <div class="d-flex flex-wrap gap-2">
                        <span class="badge bg-primary fs-6 p-2" id="total-orders-badge" style="color: white; font-weight: bold;">Total Orders: 0</span>
                        <span class="badge bg-success fs-6 p-2" id="total-quantity-badge" style="color: white; font-weight: bold;">Total Quantity: 0</span>
                        <span class="badge fs-6 p-2" id="total-sales-badge" style="background-color: #17a2b8; color: white; font-weight: bold;">Total Sales: $0.00</span>
                        @include('sales.partials.y-sales-badge', ['yhPage' => 'tiktok_two_daily_sales', 'ySalesNote' => 'TikTok 2 orders — sale price × qty.'])
                        <span class="badge bg-danger fs-6 p-2" id="pft-percentage-badge" style="color: white; font-weight: bold;" title="GPFT % = rounded PFT ÷ rounded sales. PFT = (sale price × Qty × TikTok Shop margin) − COGS − COGS Ship.">GPFT: 0%</span>
                        <span class="badge fs-6 p-2" id="roi-percentage-badge" style="background-color: purple; color: white; font-weight: bold;" title="GROI % = rounded PFT ÷ rounded COGS. COGS = LP × Qty.">GROI: 0%</span>
                        <span class="badge bg-warning fs-6 p-2" id="avg-price-badge" style="color: black; font-weight: bold;">Avg Price: $0.00</span>
                        <span class="badge bg-dark fs-6 p-2" id="pft-total-badge" style="color: white; font-weight: bold;">GPFT Total: $0.00</span>
                        <span class="badge bg-primary fs-6 p-2" id="total-cogs-badge" style="color: white; font-weight: bold;">Total COGS: $0</span>
                        <span class="badge fs-6 p-2" id="cogs-ship-badge" style="background-color: #b45309; color: white; font-weight: bold;" title="Σ COGS Ship. One Shipping Master slab for T Weight, subtracted once. A combo with Label Qty 2 or more adds one slab per package. An empty band uses that package's SKU weight.">COGS Ship: $0</span>
                    </div>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="tiktok-two-table-wrapper" style="height: calc(100vh - 220px); display: flex; flex-direction: column;">
                    <div class="p-2 bg-light border-bottom">
                        <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search by SKU...">
                    </div>
                    <div id="tiktok-two-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
<script>
    let table = null;

    function showToast(message, type) {
        type = type || 'info';
        const toastContainer = document.querySelector('.toast-container');
        if (!toastContainer) return;
        const toast = document.createElement('div');
        toast.className = 'toast align-items-center text-white bg-' + (type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info') + ' border-0';
        toast.setAttribute('role', 'alert');
        toast.innerHTML = '<div class="d-flex"><div class="toast-body">' + message + '</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
        toastContainer.appendChild(toast);
        const bsToast = new bootstrap.Toast(toast);
        bsToast.show();
        toast.addEventListener('hidden.bs.toast', function() { toast.remove(); });
    }

    $(document).ready(function() {
        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

        table = new Tabulator("#tiktok-two-table", {
                columnDefaults: { hozAlign: "center", headerHozAlign: "center" },
            ajaxURL: "{{ url('/tiktok-two/daily-sales-data') }}",
            ajaxSorting: false,
            layout: "fitDataStretch",
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200],
            paginationCounter: "rows",
            ajaxResponse: function(url, params, response) {
                return Array.isArray(response) ? response : [];
            },
            ajaxError: function(error) {
                showToast("Error loading data: " + (error.message || "Unknown error"), "error");
            },
            dataLoaded: function(data) { updateSummary(); },
            langs: {
                "default": {
                    "pagination": {
                        "page_size": "Show", "first": "First", "first_title": "First Page",
                        "last": "Last", "last_title": "Last Page", "prev": "Prev", "prev_title": "Prev Page",
                        "next": "Next", "next_title": "Next Page",
                        "counter": { "showing": "Showing", "of": "of", "rows": "rows" }
                    }
                }
            },
            initialSort: [{ column: "order_date", dir: "desc" }],
            columns: [
                { title: "Order ID", field: "order_id", width: 180, frozen: true },
                { title: "ASIN", field: "asin", width: 120, frozen: true },
                { title: "SKU", field: "sku", headerFilter: "input", headerFilterPlaceholder: "Search SKU...", width: 150, cssClass: "text-primary fw-bold" },
                { title: "Quantity", field: "quantity", hozAlign: "center", sorter: "number", width: 50 },
                { title: "Price", field: "price", hozAlign: "center", sorter: "number", width: 70, formatter: "money", formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 } },
                { title: "Sales AMT", field: "sale_amount", hozAlign: "center", sorter: "number", width: 70, formatter: "money", formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 } },
                { title: "Order Date", field: "order_date", sorter: "datetime", width: 20, formatter: function(cell) {
                    const value = cell.getValue();
                    if (!value) return '';
                    return new Date(value).toLocaleDateString() + ' ' + new Date(value).toLocaleTimeString();
                }},
                { title: "Status", field: "status", width: 120, formatter: function(cell) {
                    const value = cell.getValue();
                    if (!value) return '';
                    var color = 'secondary';
                    if (value.toLowerCase().indexOf('shipped') !== -1) color = 'success';
                    else if (value.toLowerCase().indexOf('cancel') !== -1) color = 'danger';
                    else if (value.toLowerCase().indexOf('pending') !== -1) color = 'warning';
                    return '<span class="badge bg-' + color + '">' + value + '</span>';
                }},
                { title: "Period", field: "period", width: 80 },
                { title: "LP", field: "lp", hozAlign: "center", sorter: "number", width: 100, formatter: "money", formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 } },
                { title: "Ship", field: "ship", hozAlign: "center", sorter: "number", width: 100, formatter: "money", formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 } },
                { title: "T Wt", field: "t_weight", hozAlign: "center", sorter: "number", headerTooltip: "T Weight = Dim & Wt ACT lb × Qty", width: 80 },
                { title: "COGS Ship", field: "ship_cost", hozAlign: "center", sorter: "number", headerTooltip: "One slab for T Weight. A combo adds one slab per package.", width: 110, formatter: "money", formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 } },
                { title: "COGS", field: "cogs", hozAlign: "center", sorter: "number", width: 100, formatter: "money", formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 } },
                { title: "PFT Each", field: "pft_each", hozAlign: "center", sorter: "number", width: 100, formatter: function(cell) {
                    var v = cell.getValue();
                    var color = v >= 0 ? '#28a745' : '#dc3545';
                    return '<span style="color:' + color + ';font-weight:bold;">$' + parseFloat(v).toFixed(2) + '</span>';
                }},
                { title: "PFT Each %", field: "pft_each_pct", hozAlign: "center", sorter: "number", width: 100, formatter: function(cell) {
                    var v = cell.getValue();
                    if (v === null || v === undefined || isNaN(v)) return '0.00%';
                    var color = parseFloat(v) >= 0 ? '#28a745' : '#dc3545';
                    return '<span style="color:' + color + ';font-weight:bold;">' + parseFloat(v).toFixed(2) + '%</span>';
                }},
                { title: "GROI %", field: "roi", hozAlign: "center", sorter: "number", width: 100, formatter: function(cell) {
                    var v = cell.getValue();
                    var color = '#6c757d';
                    if (v < 50) color = '#dc3545';
                    else if (v >= 50 && v < 75) color = '#ffc107';
                    else if (v >= 75 && v <= 125) color = '#28a745';
                    else if (v > 125) color = '#e83e8c';
                    return '<span style="color:' + color + ';font-weight:bold;">' + parseFloat(v).toFixed(0) + '%</span>';
                }}
            ]
        });

        $('#sku-search').on('keyup', function() {
            table.setFilter("sku", "like", $(this).val());
            setTimeout(updateSummary, 100);
        });

        function updateSummary() {
            var data = table.getData("active");
            var totalOrders = 0, totalQuantity = 0, totalRevenue = 0, totalPft = 0, totalL30Sales = 0, totalWeightedPrice = 0, totalQuantityForPrice = 0, totalCogs = 0, totalCogsShip = 0;
            data.forEach(function(row) {
                if (!row.sku || !row.order_id) return;
                var quantity = parseInt(row.quantity, 10) || 0;
                if (quantity === 0) return;
                var unitPrice = parseFloat(row.price) || 0;
                totalOrders++;
                totalQuantity += quantity;
                totalRevenue += unitPrice * quantity;
                if (quantity > 0 && unitPrice > 0) {
                    totalWeightedPrice += unitPrice * quantity;
                    totalQuantityForPrice += quantity;
                }
                totalPft += parseFloat(row.t_pft) || 0;
                totalCogs += parseFloat(row.cogs) || 0;
                totalCogsShip += parseFloat(row.ship_cost) || 0;
                totalL30Sales += quantity * unitPrice;
            });
            var avgPrice = totalQuantityForPrice > 0 ? totalWeightedPrice / totalQuantityForPrice : 0;
            var gpftDollars = Math.round(totalPft);
            var salesDollars = Math.round(totalL30Sales);
            var cogsDollars = Math.round(totalCogs);
            var pftPercentage = salesDollars !== 0 ? (gpftDollars / salesDollars) * 100 : 0;
            var roiPercentage = cogsDollars !== 0 ? (gpftDollars / cogsDollars) * 100 : 0;

            $('#total-orders-badge').text('Total Orders: ' + totalOrders.toLocaleString());
            $('#total-quantity-badge').text('Total Quantity: ' + totalQuantity.toLocaleString());
            $('#total-sales-badge').text('Total Sales: $' + Math.round(totalRevenue).toLocaleString());
            $('#pft-percentage-badge').text('GPFT: ' + Math.round(pftPercentage) + '%');
            $('#roi-percentage-badge').text('GROI: ' + Math.round(roiPercentage) + '%');
            $('#avg-price-badge').text('Avg Price: $' + Math.round(avgPrice).toLocaleString());
            $('#pft-total-badge').text('GPFT Total: $' + gpftDollars.toLocaleString());
            $('#total-cogs-badge').text('Total COGS: $' + cogsDollars.toLocaleString());
            $('#cogs-ship-badge').text('COGS Ship: $' + Math.round(totalCogsShip).toLocaleString());
            $('#pft-total-badge').removeClass('bg-danger').addClass(totalPft >= 0 ? 'bg-dark' : 'bg-danger');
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

            fetch("{{ url('/tiktok-two-column-visibility') }}", {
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
            var visibility = {};
            table.getColumns().forEach(function(col) {
                var def = col.getDefinition();
                if (def.field) visibility[def.field] = col.isVisible();
            });
            fetch("{{ url('/tiktok-two-column-visibility') }}", {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify({ visibility: visibility })
            });
        }

        function applyColumnVisibilityFromServer() {
            fetch("{{ url('/tiktok-two-column-visibility') }}", { method: 'GET', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } })
                .then(function(r) { return r.json(); })
                .then(function(savedVisibility) {
                    table.getColumns().forEach(function(col) {
                        var def = col.getDefinition();
                        if (def.field && savedVisibility[def.field] === false) col.hide();
                    });
                });
        }

        table.on('tableBuilt', function() {
            applyColumnVisibilityFromServer();
            buildColumnDropdown();
        });
        table.on('dataLoaded', updateSummary);
        table.on('dataProcessed', updateSummary);
        table.on('renderComplete', updateSummary);
        table.on('dataFiltered', updateSummary);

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

        document.getElementById("show-all-columns-btn").addEventListener("click", function() {
            table.getColumns().forEach(function(col) { col.show(); });
            buildColumnDropdown();
            saveColumnVisibilityToServer();
        });

        $('#export-btn').on('click', function() {
            table.download("csv", "tiktok_two_daily_sales_data.csv");
        });
    });
</script>
@endsection
