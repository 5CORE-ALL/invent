@extends('layouts.vertical', ['title' => 'Faire Daily Data', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        .tabulator {
            border: 1px solid #dee2e6;
            font-size: 12px;
        }

        .tabulator .tabulator-header {
            background: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
        }

        .tabulator .tabulator-header .tabulator-col {
            background: #f8f9fa;
            border-right: 1px solid #e9ecef;
        }

        .tabulator .tabulator-header .tabulator-col .tabulator-col-content {
            padding: 6px 4px;
        }

        .tabulator .tabulator-header .tabulator-col .tabulator-col-title {
            font-weight: 600;
            color: #212529;
            white-space: nowrap;
        }

        .tabulator .tabulator-row {
            min-height: 32px;
        }

        .tabulator .tabulator-row:nth-child(even) {
            background-color: #fcfcfd;
        }

        .tabulator .tabulator-row:hover {
            background-color: #f1f5ff;
        }

        .tabulator .tabulator-cell {
            padding: 6px 8px;
            border-right: 1px solid #f1f3f5;
            white-space: nowrap;
        }

        .tabulator .tabulator-footer {
            border-top: 1px solid #dee2e6;
            background: #f8f9fa;
        }

        .tabulator-paginator label {
            margin-right: 5px;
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
        'page_title' => 'Faire Daily Data',
        'sub_title' => 'Last 30 days of Faire orders from faire_order_metrics (Faire API).',
    ])

    <div class="toast-container"></div>

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-3">
                <h4>Faire Daily Data</h4>
                <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
                    <button type="button" class="btn btn-sm btn-success" id="export-btn">
                        <i class="fa fa-file-excel"></i> Export
                    </button>
                    <a href="{{ route('faire.pricing.view') }}" class="btn btn-sm btn-outline-warning">
                        <i class="fa fa-tags"></i> Faire Analytics
                    </a>
                </div>

                <div id="summary-stats" class="mt-2 p-3 bg-light rounded">
                    <h6 class="mb-3">Summary Statistics</h6>
                    <div class="d-flex flex-wrap gap-2">
                        <span class="badge bg-primary fs-6 p-2" id="total-orders-badge" style="color: white; font-weight: bold;">Total Orders: 0</span>
                        <span class="badge bg-success fs-6 p-2" id="total-quantity-badge" style="color: white; font-weight: bold;">Sold: 0</span>
                        <span class="badge bg-info fs-6 p-2" id="total-sales-badge" style="color: white; font-weight: bold;">Total Sales: $0.00</span>
                        <span class="badge bg-danger fs-6 p-2" id="pft-percentage-badge" style="color: white; font-weight: bold;" title="GPFT % = rounded PFT ÷ rounded sales. PFT = (unit price × Qty × Faire margin) − COGS. Faire has no ship.">GPFT: 0%</span>
                        <span class="badge fs-6 p-2" id="roi-percentage-badge" style="background-color: purple; color: white; font-weight: bold;" title="GROI % = rounded PFT ÷ rounded COGS. COGS = LP × Qty.">GROI: 0%</span>
                        <span class="badge bg-warning fs-6 p-2" id="avg-price-badge" style="color: black; font-weight: bold;">Avg Price: $0.00</span>
                        @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'faire-price-gt-lmp-badge', 'pglChannelKey' => 'faire', 'pglPriceField' => 'price'])
                        @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'faire-price-lt80-lmp-badge', 'pltChannelKey' => 'faire', 'pltPriceField' => 'price'])
                        <span class="badge bg-dark fs-6 p-2" id="pft-total-badge" style="color: white; font-weight: bold;">PFT Total: $0.00</span>
                        <span class="badge bg-primary fs-6 p-2" id="total-cogs-badge" style="color: white; font-weight: bold;">Total COGS: $0.00</span>
                        @include('partials.analytics-dil-badge', ['dilChannel' => 'faire'])
                    </div>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="faire-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column;">
                    <div class="p-2 bg-light border-bottom d-flex flex-wrap gap-2 align-items-center">
                        <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Search Parent..." style="max-width: 220px;">
                        <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search by SKU..." style="max-width: 220px;">
                    </div>
                    <div id="faire-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
<script>
    let table = null;
    let priceGtLmpFilterActive = false;
    let priceLt80LmpFilterActive = false;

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
        $.ajaxSetup({
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        });

        table = new Tabulator("#faire-table", {
            ajaxURL: "/faire/daily-data",
            ajaxSorting: false,
            layout: "fitDataStretch",
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200, true],
            paginationCounter: "rows",
            initialSort: [{
                column: "order_date",
                dir: "desc"
            }],
            columns: [
                { title: "Order Date", field: "order_date", width: 120 },
                { title: "Order Number", field: "order_number", width: 150 },
                { title: "PO Number", field: "purchase_order_number", width: 150, visible: false },
                { title: "Retailer Name", field: "retailer_name", width: 180, visible: false },
                { title: "Address 1", field: "address_1", width: 180, visible: false },
                { title: "Address 2", field: "address_2", width: 150, visible: false },
                { title: "City", field: "city", width: 120, visible: false },
                { title: "State", field: "state", width: 90, visible: false },
                { title: "Zip Code", field: "zip_code", width: 110, visible: false },
                { title: "Country", field: "country", width: 130, visible: false },
                { title: "Product Name", field: "product_name", width: 250, visible: false },
                { title: "Option Name", field: "option_name", width: 120, visible: false },
                { title: "SKU", field: "sku", sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" }, width: 150 },
                { title: "GTIN", field: "gtin", width: 130, visible: false },
                { title: "Status", field: "status", width: 110 },
                { title: "Sold", field: "quantity", width: 90, hozAlign: "center", sorter: "number" },
                {
                    title: "Price",
                    field: "price",
                    width: 130,
                    hozAlign: "right",
                    sorter: "number",
                    formatter: function(cell) {
                        const v = parseFloat(cell.getValue()) || 0;
                        const row = cell.getRow().getData();
                        const lmpTri = (window.PriceGtLmpBadge ? PriceGtLmpBadge.triangleHtml(v, row.lmp_price || row.lmp || row.LMP) : '');
                        const purpleTri = (window.PriceLt80LmpBadge ? PriceLt80LmpBadge.triangleHtml(v, row.lmp_price || row.lmp || row.LMP) : '');
                        return '$' + v.toFixed(2) + lmpTri + purpleTri;
                    }
                },
                {
                    title: "LP",
                    field: "lp",
                    width: 120,
                    hozAlign: "right",
                    sorter: "number",
                    formatter: "money",
                    formatterParams: { symbol: "$", precision: 2 }
                },
                {
                    title: "PFT Each",
                    field: "pft_each",
                    width: 120,
                    hozAlign: "right",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        const color = value >= 0 ? '#28a745' : '#dc3545';
                        return `<span style="color: ${color}; font-weight: bold;">$${value.toFixed(2)}</span>`;
                    }
                },
                {
                    title: "PFT %",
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
                    width: 100,
                    hozAlign: "right",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue()) || 0;
                        let color = '#6c757d';
                        if (value < 50) color = '#dc3545';
                        else if (value >= 50 && value < 75) color = '#ffc107';
                        else if (value >= 75 && value <= 125) color = '#28a745';
                        else if (value > 125) color = '#e83e8c';
                        return `<span style="color: ${color}; font-weight: bold;">${value.toFixed(0)}%</span>`;
                    }
                },
                { title: "Ship Date", field: "ship_date", width: 120 },
                { title: "Scheduled Order Date", field: "scheduled_order_date", width: 170, visible: false },
                { title: "Notes", field: "notes", width: 150, visible: false },
            ]
        });

        function updateSummary() {
            const data = table.getData("active");
            const uniqueOrders = new Set();
            let totalQuantity = 0;
            let totalSales = 0;
            let totalPft = 0;
            let totalCogs = 0;
            let totalWeightedPrice = 0;
            let totalQuantityForPrice = 0;

            data.forEach(row => {
                const orderNumber = (row.order_number || '').toString().trim();
                if (orderNumber !== '') {
                    uniqueOrders.add(orderNumber);
                }

                const quantity = parseInt(row.quantity, 10) || 0;
                // Faire-via-Shopify payload exposes a single `price` field (no separate
                // wholesale/retail split), so use it directly. The old wholesale/retail
                // fallback was leaving Total Sales and Avg Price at $0.
                const unitPrice = parseFloat(row.price) || 0;
                const pft = parseFloat(row.pft) || 0;
                const cogs = parseFloat(row.cogs) || 0;

                totalQuantity += quantity;
                totalSales += unitPrice * quantity;
                totalPft += pft;
                totalCogs += cogs;

                if (quantity > 0 && unitPrice > 0) {
                    totalWeightedPrice += unitPrice * quantity;
                    totalQuantityForPrice += quantity;
                }
            });

            const avgPrice = totalQuantityForPrice > 0 ? totalWeightedPrice / totalQuantityForPrice : 0;
            const gpftDollars = Math.round(totalPft);
            const salesDollars = Math.round(totalSales);
            const cogsDollars = Math.round(totalCogs);
            const pftPercentage = salesDollars !== 0 ? (gpftDollars / salesDollars) * 100 : 0;
            const roiPercentage = cogsDollars !== 0 ? (gpftDollars / cogsDollars) * 100 : 0;

            $('#total-orders-badge').text('Total Orders: ' + uniqueOrders.size.toLocaleString());
            $('#total-quantity-badge').text('Sold: ' + totalQuantity.toLocaleString());
            $('#total-sales-badge').text('Total Sales: $' + salesDollars.toLocaleString());
            $('#pft-percentage-badge').text('GPFT: ' + Math.round(pftPercentage) + '%');
            $('#roi-percentage-badge').text('GROI: ' + Math.round(roiPercentage) + '%');
            $('#avg-price-badge').text('Avg Price: $' + avgPrice.toFixed(2));
            $('#pft-total-badge').text('PFT Total: $' + gpftDollars.toLocaleString());
            $('#total-cogs-badge').text('Total COGS: $' + cogsDollars.toLocaleString());
            if (window.PriceGtLmpBadge && table) {
                PriceGtLmpBadge.update('#faire-price-gt-lmp-badge', table.getData(), 'faire', 'price');
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.update('#faire-price-lt80-lmp-badge', table.getData(), 'faire', 'price');
                }
            }

            const pftPctBadge = $('#pft-percentage-badge');
            if (pftPercentage >= 0) {
                pftPctBadge.removeClass('bg-danger').addClass('bg-success');
            } else {
                pftPctBadge.removeClass('bg-success').addClass('bg-danger');
            }

            const roiPctBadge = $('#roi-percentage-badge');
            if (roiPercentage < 50) {
                roiPctBadge.css('background-color', '#dc3545');
                roiPctBadge.css('color', '#fff');
            } else if (roiPercentage >= 50 && roiPercentage < 75) {
                roiPctBadge.css('background-color', '#ffc107');
                roiPctBadge.css('color', '#111');
            } else if (roiPercentage >= 75 && roiPercentage <= 125) {
                roiPctBadge.css('background-color', '#28a745');
                roiPctBadge.css('color', '#fff');
            } else {
                roiPctBadge.css('background-color', '#e83e8c');
                roiPctBadge.css('color', '#fff');
            }

            const pftBadge = $('#pft-total-badge');
            if (totalPft >= 0) {
                pftBadge.removeClass('bg-danger').addClass('bg-dark');
            } else {
                pftBadge.removeClass('bg-dark').addClass('bg-danger');
            }
        
            if (window.AnalyticsDilBadge) {
                var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                    : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                    : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                    : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                AnalyticsDilBadge.paintFromRows(__dilRows);
            }
        }

        table.on('dataLoaded', function() {
            updateSummary();
        });

        table.on('dataProcessed', function() {
            updateSummary();
        });

        table.on('renderComplete', function() {
            updateSummary();
        });

        function applyFilters() {
            if (!table) return;
            table.clearFilter();
            const sku = ($('#sku-search').val() || '').trim();
            const parent = ($('#parent-search').val() || '').trim();
            if (sku) table.addFilter('sku', 'like', sku);
            if (parent) table.addFilter('Parent', 'like', parent);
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
            updateSummary();
        }

        if (window.PriceGtLmpBadge) {
            PriceGtLmpBadge.bind({
                badge: '#faire-price-gt-lmp-badge',
                getActive: function() { return priceGtLmpFilterActive; },
                onToggle: function(on) {
                    priceGtLmpFilterActive = on;
                    applyFilters();
                }
            });
        }
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.bind({
                badge: '#faire-price-lt80-lmp-badge',
                getActive: function() { return priceLt80LmpFilterActive; },
                onToggle: function(on) {
                    priceLt80LmpFilterActive = on;
                                        applyFilters();
                }
            });
        }

        $('#sku-search, #parent-search').on('keyup', function() {
            applyFilters();
        });

        $('#export-btn').on('click', function() {
            table.download("csv", "faire_daily_data.csv");
        });
    });
</script>
@endsection
