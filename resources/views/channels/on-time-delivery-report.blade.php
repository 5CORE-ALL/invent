@extends('layouts.vertical', ['title' => 'On Time Delivery Rate'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .otd-stat { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 18px; min-width: 120px; text-align: center; }
        .otd-stat small { display: block; color: #6b7280; font-weight: 600; }
        .otd-stat strong { font-size: 1.4rem; }
        .otd-order { position: relative; display: inline-flex; }
        .otd-dot { width: 12px; height: 12px; border-radius: 50%; background: #198754; }
        .otd-pop { display: none; position: absolute; left: 100%; top: 50%; transform: translateY(-50%); z-index: 50;
            align-items: center; gap: 8px; white-space: nowrap; padding: 4px 6px 4px 10px; background: #fff;
            border: 1px solid #cbd5e1; border-radius: 6px; box-shadow: 0 6px 18px rgba(15, 23, 42, 0.12); }
        .otd-order:hover .otd-pop { display: flex; }
        /* Let the hover box spill out of its cell and sit above the rows below. */
        #otd-report-table .tabulator-cell[tabulator-field="order_id"] { overflow: visible; }
        #otd-report-table .tabulator-row:has(.otd-order:hover) { z-index: 12; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'On Time Delivery Rate',
        'sub_title' => 'Account Health Master',
    ])

    <div class="card shadow-sm">
        <div class="card-body">
            @php
                $latest = $history->first();
                $percent = fn ($rate) => $rate === null ? '—' : number_format($rate * 100, 2) . '%';
            @endphp
            <div class="mb-3">
                <h5 class="mb-2">Official Amazon rate</h5>
                @if ($latest)
                    <div class="d-flex flex-wrap gap-2">
                        <div class="otd-stat">
                            <small>On Time Delivery Rate</small>
                            <strong class="{{ ['GOOD' => 'text-success', 'BAD' => 'text-danger'][$latest->unit_status] ?? '' }}">{{ $percent($latest->unit_rate) }}</strong>
                        </div>
                        <div class="otd-stat">
                            <small>On-time units</small>
                            <strong>{{ $latest->unit_on_time_count ?? '—' }} / {{ $latest->unit_total_count ?? '—' }}</strong>
                        </div>
                        <div class="otd-stat"><small>Target</small><strong>{{ $percent($latest->unit_target) }}</strong></div>
                        <div class="otd-stat"><small>By shipment (longer window)</small><strong>{{ $percent($latest->shipment_rate) }}</strong></div>
                    </div>
                    <p class="text-muted small mt-2 mb-1">
                        Units promised {{ $latest->unit_from?->format('j M') ?? '—' }} to {{ $latest->unit_to?->format('j M') ?? '—' }}.
                        Fetched {{ $latest->snapshot_date->format('j M') }}.
                    </p>
                    <details>
                        <summary class="small">History (last {{ $history->count() }} saved days)</summary>
                        <table class="table table-sm w-auto mt-2 mb-0">
                            <thead><tr><th>Fetched</th><th>Rate</th><th>On-time units</th><th>Total units</th><th>By shipment</th></tr></thead>
                            <tbody>
                                @foreach ($history as $day)
                                    <tr>
                                        <td>{{ $day->snapshot_date->format('j M') }}</td>
                                        <td>{{ $percent($day->unit_rate) }}</td>
                                        <td>{{ $day->unit_on_time_count ?? '—' }}</td>
                                        <td>{{ $day->unit_total_count ?? '—' }}</td>
                                        <td>{{ $percent($day->shipment_rate) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                @else
                    <p class="text-muted small mb-0">Not fetched yet. It is collected from Amazon once a day.</p>
                @endif
            </div>
            <hr>
            <h5 class="mb-2">Late deliveries (uploaded report)</h5>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="d-flex flex-wrap gap-2">
                    <div class="otd-stat"><small>Late units</small><strong id="otdUnits" class="text-danger">0</strong></div>
                    <div class="otd-stat"><small>Late orders</small><strong id="otdOrders">0</strong></div>
                    <div class="otd-stat"><small>Units late even with extension</small><strong id="otdExtended">0</strong></div>
                    <div class="otd-stat"><small>Shipped late</small><strong id="otdShippedRed" class="text-danger">0</strong></div>
                    <div class="otd-stat"><small>Scan late</small><strong id="otdScanRed" class="text-danger">0</strong></div>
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
                View Details → Download Report). It lists late deliveries only. The totals here cover every
                uploaded row unless you filter them.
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
            // The data stays as "2027-04-01 21:35" so it sorts correctly; it is shown and searched as "1 Apr 21:35".
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            const shortDate = value => {
                const [, month, day, time] = String(value || '').match(/^\d{4}-(\d{2})-(\d{2})(?: (\d{2}:\d{2}))?/) || [];
                return month ? [Number(day), months[month - 1], time].filter(Boolean).join(' ') : '';
            };
            const date = (title, field) => ({
                title, field, headerFilter: 'input', sorter: 'string',
                formatter: cell => shortDate(cell.getValue()),
                headerFilterFunc: (term, value) => (' ' + shortDate(value).toLowerCase()).includes(' ' + term.trim().toLowerCase()),
            });
            // Shipped is late after the promised time; Scan is late more than 24 hours after Shipped.
            const hours = value => Date.parse(value.replace(' ', 'T') + 'Z') / 3600000;
            const lateRules = {
                ship_confirm_date: ['promised_ship_date', (shipped, promised) => shipped > promised],
                carrier_first_scan_date: ['ship_confirm_date', (scan, shipped) => hours(scan) - hours(shipped) > 24],
            };
            // true = red, false = green, null = no colour because a date is missing.
            const isLate = (row, field) => {
                const [against, rule] = lateRules[field];
                return row[field] && row[against] ? rule(row[field], row[against]) : null;
            };
            const judged = (title, field) => Object.assign(date(title, field), {
                formatter: cell => {
                    const late = isLate(cell.getData(), field);
                    if (late !== null) cell.getElement().style.backgroundColor = late ? '#f8d7da' : '#d1e7dd';
                    return shortDate(cell.getValue());
                },
            });
            const list = (title, field, extra) => Object.assign({
                title, field, headerFilter: 'list',
                headerFilterParams: { valuesLookup: true, clearable: true },
                headerFilterFunc: '=',
            }, extra);

            const copyButton = (value, label) => {
                const button = document.createElement('button');
                const icon = '<i class="fas fa-copy"></i>';
                button.type = 'button';
                button.className = 'btn btn-sm btn-light py-0 px-2';
                button.title = 'Copy ' + label;
                button.setAttribute('aria-label', button.title);
                button.innerHTML = icon;
                button.addEventListener('click', async () => {
                    await navigator.clipboard.writeText(value);
                    button.innerHTML = '<i class="fas fa-check text-success"></i>';
                    setTimeout(() => button.innerHTML = icon, 1200);
                });
                return button;
            };
            const trackingId = cell => {
                const id = String(cell.getValue() || '');
                const wrap = document.createElement('span');
                if (!id) return wrap;
                const number = document.createElement('span');
                number.className = 'me-2';
                number.textContent = id;
                wrap.append(number, copyButton(id, 'Tracking ID'));
                return wrap;
            };

            // Order ID is a green dot: hovering it shows the ID with a copy button.
            const orderDot = cell => {
                const id = String(cell.getValue() || '');
                const wrap = document.createElement('span');
                if (!id) return wrap;
                wrap.className = 'otd-order';
                wrap.innerHTML = '<span class="otd-dot"></span><span class="otd-pop"><strong></strong></span>';
                wrap.querySelector('strong').textContent = id;
                wrap.querySelector('.otd-pop').append(copyButton(id, 'Order ID'));
                return wrap;
            };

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
                    text('Order ID', 'order_id', { frozen: true, width: 100, hozAlign: 'center', formatter: orderDot }),
                    text('SKU', 'sku'),
                    { title: 'Unit', field: 'unit_count', hozAlign: 'right', sorter: 'number' },
                    date('Order date', 'order_date'),
                    date('Promised', 'promised_ship_date'),
                    judged('Shipped', 'ship_confirm_date'),
                    judged('Scan', 'carrier_first_scan_date'),
                    Object.assign(date('Deliver By', 'promised_delivery_date'), { headerTooltip: 'Deliver by, without a promise extension' }),
                    Object.assign(date('Deliver Ext', 'promised_delivery_extended_date'), { headerTooltip: 'Deliver by, with a promise extension' }),
                    date('Delivery', 'actual_delivery_date'),
                    list('Ext', 'late_with_extension', { headerTooltip: 'Late with extension too' }),
                    list('Carrier', 'carrier_name'),
                    list('Ship method', 'ship_method'),
                    list('Shipping option', 'shipping_option'),
                    text('Tracking ID', 'tracking_id', { formatter: trackingId }),
                    list('Origin country', 'origin_country', { visible: false }),
                    date('Last uploaded', 'last_uploaded'),
                ],
            });

            // The totals follow the search box and column filters. Amazon counts OTDR in units, not shipments.
            function summarise(rows) {
                const units = list => list.reduce((sum, row) => sum + Number(row.unit_count || 0), 0);

                document.getElementById('otdUnits').textContent = units(rows);
                document.getElementById('otdOrders').textContent = new Set(rows.map(row => row.order_id)).size;
                document.getElementById('otdExtended').textContent =
                    units(rows.filter(row => row.late_with_extension === 'Yes'));

                // Red cells and their share of the coloured cells.
                [['otdShippedRed', 'ship_confirm_date'], ['otdScanRed', 'carrier_first_scan_date']].forEach(([id, field]) => {
                    const coloured = rows.map(row => isLate(row, field)).filter(late => late !== null);
                    const red = coloured.filter(Boolean).length;
                    document.getElementById(id).textContent =
                        coloured.length ? `${red} (${(red * 100 / coloured.length).toFixed(1)}%)` : '0';
                });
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
