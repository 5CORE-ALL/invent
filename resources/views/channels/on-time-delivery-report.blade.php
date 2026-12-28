@extends('layouts.vertical', ['title' => 'On Time Delivery Rate'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .otd-stat { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 18px; min-width: 120px; text-align: center; }
        .otd-stat small { display: block; color: #6b7280; font-weight: 600; }
        .otd-stat strong { font-size: 1.4rem; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'On Time Delivery Rate',
        'sub_title' => 'Account Health Master',
    ])

    <div class="card shadow-sm">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="d-flex flex-wrap gap-2">
                    <div class="otd-stat"><small>Late units</small><strong id="otdUnits" class="text-danger">0</strong></div>
                    <div class="otd-stat"><small>Late orders</small><strong id="otdOrders">0</strong></div>
                    <div class="otd-stat"><small>Units late even with extension</small><strong id="otdExtended">0</strong></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <input type="search" id="otdSearch" class="form-control" placeholder="Search order, SKU, tracking"
                        style="width: 240px;">
                    <input type="file" id="otdFile" class="d-none" accept=".csv,.tsv,.txt,.xlsx,.xls">
                    <button type="button" id="otdUpload" class="btn btn-primary text-nowrap">
                        <i class="fas fa-upload me-1"></i> Upload
                    </button>
                </div>
            </div>
            <p class="text-muted small mb-2">
                Upload Amazon's defect report (Account Health → Shipping Performance → On-time delivery rate →
                View Details → Download Report). It lists late deliveries only, so the on-time rate itself is shown
                in Seller Central, not here. Totals cover every uploaded row unless you filter them.
            </p>
            <div id="otdMessage" class="alert d-none" role="alert"></div>
            <div id="otd-report-table"></div>
        </div>
    </div>

    @include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const text = (title, field, extra) => Object.assign({ title, field, headerFilter: 'input' }, extra);
            const date = (title, field) => ({ title, field, headerFilter: 'input', sorter: 'string' });
            const list = (title, field, extra) => Object.assign({
                title, field, headerFilter: 'list',
                headerFilterParams: { valuesLookup: true, clearable: true },
                headerFilterFunc: '=',
            }, extra);

            const table = new Tabulator('#otd-report-table', {
                ajaxURL: @json(route('otd.report.data')),
                layout: 'fitDataFill',
                height: '600px',
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [50, 100, 250, 500],
                paginationCounter: 'rows',
                placeholder: 'No data. Upload a report to begin.',
                columns: [
                    text('Order ID', 'order_id', { frozen: true }),
                    text('SKU', 'sku'),
                    { title: 'Unit count', field: 'unit_count', hozAlign: 'right', sorter: 'number' },
                    date('Order date', 'order_date'),
                    date('Promised ship date', 'promised_ship_date'),
                    date('Ship confirmation', 'ship_confirm_date'),
                    date('Carrier first scan', 'carrier_first_scan_date'),
                    date('Deliver by (no extension)', 'promised_delivery_date'),
                    date('Deliver by (with extension)', 'promised_delivery_extended_date'),
                    date('Actual delivery', 'actual_delivery_date'),
                    list('Late with extension too', 'late_with_extension'),
                    list('Carrier', 'carrier_name'),
                    list('Ship method', 'ship_method'),
                    list('Shipping option', 'shipping_option'),
                    text('Tracking ID', 'tracking_id'),
                    list('Origin country', 'origin_country'),
                    list('Last uploaded', 'last_uploaded'),
                ],
            });

            // The totals follow the search box and column filters. Amazon counts OTDR in units, not shipments.
            function summarise(rows) {
                const units = list => list.reduce((sum, row) => sum + Number(row.unit_count || 0), 0);

                document.getElementById('otdUnits').textContent = units(rows);
                document.getElementById('otdOrders').textContent = new Set(rows.map(row => row.order_id)).size;
                document.getElementById('otdExtended').textContent =
                    units(rows.filter(row => row.late_with_extension === 'Yes'));
            }

            table.on('dataProcessed', () => summarise(table.getData('active')));
            table.on('dataFiltered', (filters, rows) => summarise(rows.map(row => row.getData())));

            document.getElementById('otdSearch').addEventListener('input', function () {
                const term = this.value.trim().toLowerCase();
                if (!term) {
                    table.clearFilter();
                    return;
                }
                table.setFilter(row => [row.order_id, row.sku, row.tracking_id]
                    .some(value => String(value || '').toLowerCase().includes(term)));
            });

            const fileInput = document.getElementById('otdFile');
            const button = document.getElementById('otdUpload');
            const message = document.getElementById('otdMessage');

            function say(type, content) {
                message.className = 'alert alert-' + type;
                message.textContent = content;
            }

            button.addEventListener('click', () => fileInput.click());

            fileInput.addEventListener('change', async function () {
                const file = fileInput.files[0];
                if (!file) return;

                const body = new FormData();
                body.append('file', file);
                button.disabled = true;
                say('info', 'Uploading ' + file.name + '…');

                try {
                    const response = await fetch(@json(route('otd.report.upload')), {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        body,
                    });
                    const result = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        throw new Error(result.message || 'Upload failed (HTTP ' + response.status + ').');
                    }
                    say('success', result.message);
                    await table.replaceData();
                } catch (error) {
                    say('danger', error.message);
                } finally {
                    button.disabled = false;
                    fileInput.value = '';
                }
            });
        });
    </script>
@endsection
