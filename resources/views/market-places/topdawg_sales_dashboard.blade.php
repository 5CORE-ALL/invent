@extends('layouts.vertical', ['title' => 'TopDawg Sales Dashboard', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter { display: none !important; }
        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl; text-orientation: mixed; white-space: nowrap; transform: rotate(180deg);
            height: 80px; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 600;
        }
        .tabulator .tabulator-header .tabulator-col { height: 80px !important; }
        .tabulator-paginator label { margin-right: 5px; }

        #td-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; margin-bottom: .35rem; }
        #td-toolbar .btn {
            flex: 0 0 auto; height: 31px; padding: .2rem .45rem; white-space: nowrap;
            display: inline-flex; align-items: center; gap: .25rem;
        }
        #td-toolbar #sku-search { flex: 1 1 160px; min-width: 120px; max-width: 220px; width: auto; height: 31px; font-size: 12px; }
        #td-toolbar #summary-stats,
        #td-toolbar #summary-stats > .d-flex { display: contents; }
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'TopDawg Sales Dashboard',
        'sub_title' => 'Orders from topdawg_order_metrics',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div id="td-toolbar" title="Orders from topdawg_order_metrics. Purchase margin {{ (int) ($topdawgPercentage ?? 0) }}%.">
                    <button type="button" class="btn btn-sm btn-success" id="export-btn" title="Export" aria-label="Export">
                        <i class="fa fa-file-excel"></i>
                    </button>
                    <a href="{{ url('marketplace/topdawg/orders') }}" class="btn btn-sm btn-outline-primary" title="Orders" aria-label="Orders">
                        <i class="fa fa-list"></i>
                    </a>
                    <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="SKU / order" aria-label="Search by SKU or order number">
                    <div id="summary-stats">
                        <h6 class="mb-0">Summary Statistics</h6>
                        <div class="d-flex flex-wrap gap-2">
                            <span class="badge bg-primary fs-6 p-2" id="total-orders-badge" style="color: white; font-weight: bold;">Orders: 0</span>
                            <span class="badge bg-success fs-6 p-2" id="total-quantity-badge" style="color: white; font-weight: bold;">Quantity: 0</span>
                            <span class="badge bg-info fs-6 p-2" id="total-revenue-badge" style="color: white; font-weight: bold;">Sales: $0.00</span>
                            <span class="badge bg-danger fs-6 p-2" id="pft-percentage-badge" style="color: white; font-weight: bold;" title="GPFT % = rounded PFT ÷ rounded Amount. PFT = (Amount × {{ (int) ($topdawgPercentage ?? 0) }}%) − COGS − COGS Ship.">GPFT: 0%</span>
                            <span class="badge fs-6 p-2" id="roi-percentage-badge" style="background-color: purple; color: white; font-weight: bold;" title="GROI % = rounded PFT ÷ rounded COGS. COGS = LP × Qty.">GROI: 0%</span>
                            <span class="badge bg-warning fs-6 p-2" id="avg-price-badge" style="color: black; font-weight: bold;">Avg Price: $0.00</span>
                            <span class="badge bg-dark fs-6 p-2" id="pft-total-badge" style="color: white; font-weight: bold;">PFT: $0.00</span>
                            <span class="badge bg-secondary fs-6 p-2" id="l30-sales-badge" style="color: white; font-weight: bold;">L30 Sales: $0.00</span>
                            <span class="badge bg-primary fs-6 p-2" id="total-cogs-badge" style="color: white; font-weight: bold;">COGS: $0</span>
                            <span class="badge fs-6 p-2" id="cogs-ship-badge" style="background-color: #b45309; color: white; font-weight: bold;" title="Σ COGS Ship. One Shipping Master slab for T Weight, subtracted once. A combo with Label Qty 2 or more adds one slab per package. An empty band uses that package's SKU weight.">COGS Ship: $0</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="topdawg-table-wrapper" style="height: calc(100vh - 160px); display: flex; flex-direction: column;">
                    <div id="topdawg-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
    let table = null;
    const MARGIN = {{ ($topdawgPercentage ?? 95) }} / 100;

    function showToast(message, type) {
        const c = document.querySelector('.toast-container');
        if (!c) return;
        const toast = document.createElement('div');
        toast.className = 'toast align-items-center text-white bg-' + (type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info') + ' border-0';
        toast.setAttribute('role', 'alert');
        toast.innerHTML = '<div class="d-flex"><div class="toast-body">' + message + '</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
        c.appendChild(toast);
        const bs = new bootstrap.Toast(toast);
        bs.show();
        toast.addEventListener('hidden.bs.toast', function() { toast.remove(); });
    }

    $(document).ready(function() {
        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

        table = new Tabulator("#topdawg-table", {
            ajaxURL: "/topdawg/sales-data",
            ajaxSorting: false,
            layout: "fitDataStretch",
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200, true],
            paginationCounter: "rows",
            ajaxError: function(err) {
                showToast("Error loading data: " + (err.message || "Unknown error"), "error");
            },
            dataLoaded: function() { updateSummary(); },
            initialSort: [{ column: "order_date", dir: "desc" }, { column: "id", dir: "desc" }],
            columns: [
                { title: "Order #", field: "order_number", width: 140, headerFilter: "input" },
                { title: "Order Date", field: "order_date", width: 120, sorter: "date" },
                { title: "SKU", field: "sku", width: 150, headerFilter: "input", cssClass: "text-primary fw-bold" },
                { title: "Display SKU", field: "display_sku", width: 220, tooltip: true },
                { title: "Qty", field: "quantity", width: 70, hozAlign: "center", sorter: "number" },
                { title: "Amount", field: "amount", width: 100, hozAlign: "right", sorter: "number", formatter: "money", formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 } },
                { title: "LP", field: "lp", width: 80, hozAlign: "right", sorter: "number", formatter: "money", formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 } },
                { title: "T Wt", field: "t_weight", width: 70, hozAlign: "center", sorter: "number", headerTooltip: "T Weight = Dim & Wt ACT lb × Qty" },
                { title: "COGS Ship", field: "ship_cost", width: 100, hozAlign: "right", sorter: "number", headerTooltip: "One slab for T Weight. A combo adds one slab per package.", formatter: "money", formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 } },
                { title: "COGS", field: "cogs", width: 100, hozAlign: "right", sorter: "number", formatter: "money", formatterParams: { decimal: ".", thousand: ",", symbol: "$", precision: 2 } },
                { title: "PFT", field: "pft", width: 100, hozAlign: "right", sorter: "number",
                    formatter: function(cell) {
                        var v = cell.getValue();
                        var color = v >= 0 ? '#28a745' : '#dc3545';
                        return '<span style="color:' + color + ';font-weight:bold;">$' + parseFloat(v).toFixed(2) + '</span>';
                    }
                },
                { title: "Status", field: "status", width: 110,
                    formatter: function(cell) {
                        var v = (cell.getValue() || '').toLowerCase();
                        if (!v) return '';
                        var color = 'secondary';
                        if (v.indexOf('delivered') !== -1 || v.indexOf('complete') !== -1) color = 'success';
                        else if (v.indexOf('ship') !== -1) color = 'info';
                        else if (v.indexOf('cancel') !== -1) color = 'danger';
                        else if (v.indexOf('pending') !== -1) color = 'warning';
                        return '<span class="badge bg-' + color + '">' + cell.getRow().getData().status + '</span>';
                    }
                },
            ]
        });

        $("#sku-search").on("keyup", function() {
            var val = ($(this).val() || "").toLowerCase();
            if (!val) {
                table.clearFilter();
                return;
            }
            table.setFilter(function(data) {
                var sku = (data.sku || "").toLowerCase();
                var orderNumber = (data.order_number || "").toLowerCase();
                return sku.indexOf(val) !== -1 || orderNumber.indexOf(val) !== -1;
            });
        });

        function updateSummary() {
            var data = table.getData("active");
            var totalOrders = 0, totalQuantity = 0, totalRevenue = 0, totalPft = 0, totalCogs = 0, totalCogsShip = 0, totalWeighted = 0, qtyForPrice = 0;
            data.forEach(function(row) {
                totalOrders++;
                var qty = parseInt(row.quantity, 10) || 0;
                var amt = parseFloat(row.amount) || 0;
                totalQuantity += qty;
                totalRevenue += amt;
                if (qty > 0 && amt > 0) {
                    totalWeighted += amt;
                    qtyForPrice += qty;
                }
                totalPft += parseFloat(row.pft) || 0;
                totalCogs += parseFloat(row.cogs) || 0;
                totalCogsShip += parseFloat(row.ship_cost) || 0;
            });
            var avgPrice = qtyForPrice > 0 ? totalWeighted / qtyForPrice : 0;
            var gpftDollars = Math.round(totalPft);
            var salesDollars = Math.round(totalRevenue);
            var cogsDollars = Math.round(totalCogs);
            var pftPct = salesDollars !== 0 ? (gpftDollars / salesDollars) * 100 : 0;
            var roiPct = cogsDollars !== 0 ? (gpftDollars / cogsDollars) * 100 : 0;

            $("#total-orders-badge").text("Orders: " + totalOrders.toLocaleString());
            $("#total-quantity-badge").text("Quantity: " + totalQuantity.toLocaleString());
            $("#total-revenue-badge").text("Sales: $" + totalRevenue.toFixed(2));
            $("#pft-percentage-badge").text("GPFT: " + Math.round(pftPct) + "%");
            $("#roi-percentage-badge").text("GROI: " + Math.round(roiPct) + "%");
            $("#avg-price-badge").text("Avg Price: $" + avgPrice.toFixed(2));
            $("#pft-total-badge").text("PFT: $" + totalPft.toFixed(2));
            $("#pft-total-badge").toggleClass("bg-danger", totalPft < 0).toggleClass("bg-dark", totalPft >= 0);
            $("#l30-sales-badge").text("L30 Sales: $" + Math.round(totalRevenue).toLocaleString());
            $("#total-cogs-badge").text("COGS: $" + cogsDollars.toLocaleString());
            $("#cogs-ship-badge").text("COGS Ship: $" + Math.round(totalCogsShip).toLocaleString());
        }

        table.on("dataProcessed", updateSummary);
        table.on("renderComplete", updateSummary);

        $("#export-btn").on("click", function() {
            table.download("csv", "topdawg_sales.csv");
        });
    });
</script>
@endsection
