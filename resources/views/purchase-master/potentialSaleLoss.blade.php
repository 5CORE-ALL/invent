@extends('layouts.vertical', ['title' => 'Potential Sale Loss', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #psl-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        #psl-toolbar .psl-badge {
            font-size: 0.85rem;
            font-weight: 700;
            border: 0;
            white-space: nowrap;
        }
        #psl-monthly-badge { background: #b91c1c; color: #fff; }
        #psl-daily-badge { background: #9f1239; color: #fff; }
        #psl-count-badge { background: #111827; color: #fff; }
        #psl-monthly-inr-badge { background: #b45309; color: #fff; }
        #psl-daily-inr-badge { background: #92400e; color: #fff; }
        #psl-search {
            min-width: 220px;
            max-width: 320px;
        }
        #psl-price-note { font-size: 0.78rem; color: #64748b; }

        #psl-table.tabulator {
            border: 1px solid #244a7c;
            background: #fff;
            font-size: 13px;
        }
        #psl-table .tabulator-header {
            background-color: #315c95 !important;
            border-bottom: 1px solid #244a7c;
            color: #fff !important;
        }
        #psl-table .tabulator-header .tabulator-col {
            background-color: #315c95 !important;
            border-right: 1px solid rgba(255, 255, 255, 0.28);
        }
        #psl-table .tabulator-header .tabulator-col .tabulator-col-content {
            padding: 6px 4px 4px;
        }
        #psl-table .tabulator-col .tabulator-col-title {
            color: #fff !important;
            font-weight: 700;
            font-size: 13px;
        }
        #psl-table .tabulator-col .tabulator-arrow {
            border-bottom-color: #fff !important;
        }
        #psl-table .tabulator-col[aria-sort="descending"] .tabulator-arrow,
        #psl-table .tabulator-col[aria-sort="desc"] .tabulator-arrow {
            border-bottom-color: transparent !important;
            border-top-color: #fff !important;
        }
        #psl-table .tabulator-header-filter {
            margin-top: 4px;
        }
        #psl-table .tabulator-header-filter select,
        #psl-table .tabulator-header-filter input {
            background: #fff;
            color: #111827;
            border: 0;
            border-radius: 8px;
            height: 26px;
            font-size: 12px;
            font-weight: 600;
            padding: 0 8px;
            width: 100%;
        }
        #psl-table .tabulator-row .tabulator-cell {
            border-right: 1px solid #e8eef8;
        }
        #psl-table .tabulator-row.tabulator-row-even {
            background-color: #eef3fb;
        }
        #psl-table .tabulator-row.tabulator-row-odd {
            background-color: #fff;
        }
        #psl-table .tabulator-row.tabulator-selected {
            background-color: #fef9c3;
        }
        .psl-sku {
            color: #2563eb;
            font-weight: 700;
            cursor: pointer;
        }
        .psl-parent {
            font-weight: 700;
            color: #111827;
        }
        .psl-loss-chart {
            cursor: pointer;
            color: #22c55e;
            font-size: 8px;
            margin-left: 5px;
            vertical-align: middle;
        }
        .psl-loss-chart:hover { color: #15803d; }
        #psl-img-preview {
            position: fixed;
            z-index: 2000;
            display: none;
            pointer-events: none;
            background: #fff;
            border: 1px solid #dbe3f0;
            border-radius: 8px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.18);
            padding: 6px;
        }
        #psl-img-preview img {
            width: 180px;
            height: 180px;
            object-fit: contain;
            display: block;
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Potential Sale Loss',
        'sub_title' => 'Purchase Master',
    ])

    <div class="d-flex align-items-start justify-content-between flex-wrap gap-2 mb-2">
        <div>
            <div id="psl-price-note">Zero inventory only. Monthly sale is MSL ÷ 4 from Forecast Analysis. Avg price is from Price Increase. Monthly loss = avg price × monthly sale.</div>
        </div>
    </div>

    <div id="psl-toolbar" class="mb-2">
        <span id="psl-count-badge" class="badge psl-badge" title="Visible SKUs">0</span>
        <button type="button" id="psl-monthly-badge" class="btn btn-sm psl-badge" title="Sum of monthly loss on the rows shown. Click the dot for the rolling graph.">
            Monthly loss: <span id="psl-monthly-total">$0</span>
            <i class="fas fa-circle psl-loss-chart" data-scope="total" title="Rolling graph"></i>
        </button>
        <button type="button" id="psl-daily-badge" class="btn btn-sm psl-badge" title="Monthly loss ÷ 30">
            Daily loss: <span id="psl-daily-total">$0</span>
        </button>
        <span id="psl-monthly-inr-badge" class="badge psl-badge" title="Monthly loss in rupees{{ $usdInrRate ? ' (1 USD = ₹'.number_format($usdInrRate, 2).')' : '' }}">
            Monthly loss (₹): <span id="psl-monthly-inr">₹0</span>
        </span>
        <span id="psl-daily-inr-badge" class="badge psl-badge" title="Daily loss in rupees{{ $usdInrRate ? ' (1 USD = ₹'.number_format($usdInrRate, 2).')' : '' }}">
            Daily loss (₹): <span id="psl-daily-inr">₹0</span>
        </span>
        <input id="psl-search" type="search" class="form-control form-control-sm ms-auto" placeholder="Search parent or SKU" autocomplete="off">
    </div>

    <div id="psl-table"></div>

    <div id="psl-img-preview"><img alt=""></div>

    <div class="modal fade p-0" id="pslLossChartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="pslLossChartTitle">Monthly loss</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="pslLossChartRange" class="form-select form-select-sm bg-white" style="width: 120px; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="6">6 Months</option>
                            <option value="12" selected>12 Months</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="pslLossChartCaption" class="text-muted px-1 pb-1" style="font-size: 11px;">Each point is units sold that month × current avg price.</div>
                    <div id="pslLossChartContainer" style="height: 22vh; display: none; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="pslLossChart"></canvas>
                        </div>
                        <div style="width: 110px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa;">
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #dc3545;">Highest</div>
                                <div id="pslLossChartHighest" style="font-size: 13px; font-weight: 700; color: #dc3545;">-</div>
                            </div>
                            <div style="text-align: center; border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d;">Median</div>
                                <div id="pslLossChartMedian" style="font-size: 13px; font-weight: 700; color: #6c757d;">-</div>
                            </div>
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #198754;">Lowest</div>
                                <div id="pslLossChartLowest" style="font-size: 13px; font-weight: 700; color: #198754;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="pslLossChartEmpty" class="text-center py-3" style="display: none;">
                        <p class="text-muted small mb-0">No monthly sales in this range.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
    <script>
        const PSL_DATA_URL = @json(route('potential.sale.loss.data'));
        let monthWindow = [];
        let pslChart = null;
        let pslChartState = { scope: 'row', sku: '', months: 12 };
        let searchQuery = '';

        function esc(value) {
            return String(value == null ? '' : value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function money(value, digits) {
            const n = Number(value);
            const v = Number.isFinite(n) ? n : 0;
            return '$' + v.toLocaleString('en-US', {
                minimumFractionDigits: digits,
                maximumFractionDigits: digits
            });
        }

        const USD_INR_RATE = {{ $usdInrRate ? (float) $usdInrRate : 'null' }};

        function rupees(usdValue) {
            if (!USD_INR_RATE) return '—';
            const n = (Number(usdValue) || 0) * USD_INR_RATE;
            return '₹' + Math.round(n).toLocaleString('en-IN');
        }

        function lossDigits(value) {
            return Math.abs(Number(value) || 0) >= 100 ? 0 : 2;
        }

        function qtyOrDash(value) {
            const n = parseFloat(value);
            if (!Number.isFinite(n) || n === 0) {
                return '<span style="color:#6c757d;">-</span>';
            }
            return String(n);
        }

        function dilColor(ratio) {
            const percent = ratio * 100;
            if (percent < 25) return '#dc3545';
            if (percent < 50) return '#1b5e20';
            return '#ad1457';
        }

        function stockFilter(headerValue, rowValue) {
            if (headerValue === '' || headerValue == null) return true;
            const n = parseFloat(rowValue) || 0;
            if (String(headerValue) === '0') return n === 0;
            if (headerValue === 'gt0') return n > 0;
            return true;
        }

        function activeRows() {
            return table.getRows('active').map(function(row) { return row.getData(); });
        }

        function refreshBadges() {
            const rows = activeRows();
            let monthly = 0;
            rows.forEach(function(row) {
                monthly += Number(row.monthly_loss) || 0;
            });
            const daily = monthly / 30;
            document.getElementById('psl-count-badge').textContent = rows.length.toLocaleString('en-US');
            document.getElementById('psl-monthly-total').textContent = money(monthly, lossDigits(monthly));
            document.getElementById('psl-daily-total').textContent = money(daily, 2);
            document.getElementById('psl-monthly-inr').textContent = rupees(monthly);
            document.getElementById('psl-daily-inr').textContent = rupees(daily);
        }

        function showImagePreview(event, url) {
            const box = document.getElementById('psl-img-preview');
            const img = box.querySelector('img');
            if (!url) {
                box.style.display = 'none';
                return;
            }
            img.src = url;
            box.style.display = 'block';
            const pad = 16;
            let x = event.clientX + pad;
            let y = event.clientY + pad;
            if (x + 200 > window.innerWidth) x = event.clientX - 200;
            if (y + 200 > window.innerHeight) y = event.clientY - 200;
            box.style.left = Math.max(8, x) + 'px';
            box.style.top = Math.max(8, y) + 'px';
        }

        function hideImagePreview() {
            const box = document.getElementById('psl-img-preview');
            box.style.display = 'none';
            box.querySelector('img').src = '';
        }

        const table = new Tabulator('#psl-table', {
            height: 'calc(100vh - 210px)',
            layout: 'fitColumns',
            placeholder: 'Loading forecast data…',
            ajaxURL: PSL_DATA_URL,
            ajaxResponse: function(url, params, response) {
                monthWindow = Array.isArray(response && response.month_window) ? response.month_window : [];
                const note = document.getElementById('psl-price-note');
                if (note) {
                    const asOf = response && response.price_as_of ? String(response.price_as_of) : '';
                    note.textContent = asOf
                        ? 'Showing INV = 0. Monthly sale is MSL ÷ 4 from Forecast Analysis. Avg price is the Price Increase snapshot from ' + asOf + '. Monthly loss = avg price × monthly sale. Daily loss = monthly loss ÷ 30.'
                        : 'Showing INV = 0. Monthly sale is MSL ÷ 4 from Forecast Analysis. No Price Increase avg-price snapshot yet, so loss stays $0 until /price-increase has saved one.';
                }
                return Array.isArray(response && response.data) ? response.data : [];
            },
            ajaxError: function() {
                const note = document.getElementById('psl-price-note');
                if (note) note.textContent = 'Could not load forecast data.';
            },
            initialHeaderFilter: [{ field: 'INV', value: '0' }],
            initialSort: [{ column: 'monthly_loss', dir: 'desc' }],
            columnDefaults: {
                hozAlign: 'center',
                headerHozAlign: 'center',
                headerSort: true,
                vertAlign: 'middle'
            },
            columns: [
                {
                    title: 'IMG',
                    field: 'Image',
                    width: 78,
                    minWidth: 72,
                    widthGrow: 0,
                    headerSort: false,
                    headerFilter: 'list',
                    headerFilterParams: {
                        values: { '': 'All', '1': 'Has image', '0': 'No image' },
                        clearable: false
                    },
                    headerFilterFunc: function(headerValue, rowValue, rowData) {
                        if (!headerValue) return true;
                        return String(rowData.has_image) === String(headerValue);
                    },
                    formatter: function(cell) {
                        const url = String(cell.getValue() || '');
                        if (!url) return '<span class="text-muted">—</span>';
                        return '<img src="' + esc(url) + '" alt="" class="psl-thumb" style="width:34px;height:34px;object-fit:contain;border-radius:6px;cursor:pointer;">';
                    }
                },
                {
                    title: 'PARENT',
                    field: 'Parent',
                    minWidth: 110,
                    hozAlign: 'left',
                    formatter: function(cell) {
                        const value = String(cell.getValue() || '');
                        if (!value) return '<span class="text-muted">-</span>';
                        return '<span class="psl-parent" title="' + esc(value) + '">' + esc(value) + '</span>';
                    }
                },
                {
                    title: 'SKU',
                    field: 'SKU',
                    minWidth: 140,
                    hozAlign: 'left',
                    formatter: function(cell) {
                        const value = String(cell.getValue() || '');
                        return '<span class="psl-sku" title="Click to copy">' + esc(value) + '</span>';
                    },
                    cellClick: function(event, cell) {
                        const value = String(cell.getValue() || '');
                        if (!value || !navigator.clipboard) return;
                        navigator.clipboard.writeText(value);
                    }
                },
                {
                    title: 'INV',
                    field: 'INV',
                    width: 96,
                    minWidth: 88,
                    widthGrow: 0,
                    sorter: 'number',
                    headerFilter: 'list',
                    headerFilterParams: {
                        values: { '': 'All', '0': '0 Inv', 'gt0': '> 0' },
                        clearable: false
                    },
                    headerFilterFunc: stockFilter,
                    formatter: function(cell) {
                        return '<span style="font-weight:700;">' + (parseFloat(cell.getValue()) || 0) + '</span>';
                    }
                },
                {
                    title: 'L30',
                    field: 'L30',
                    width: 96,
                    minWidth: 88,
                    widthGrow: 0,
                    sorter: 'number',
                    headerFilter: 'list',
                    headerFilterParams: {
                        values: { '': 'All', '0': '0', 'gt0': '> 0' },
                        clearable: false
                    },
                    headerFilterFunc: stockFilter,
                    formatter: function(cell) {
                        return '<span style="font-weight:600;">' + (parseFloat(cell.getValue()) || 0) + '</span>';
                    }
                },
                {
                    title: 'DIL',
                    field: 'dil',
                    width: 78,
                    minWidth: 68,
                    widthGrow: 0,
                    headerSort: true,
                    sorter: function(a, b, aRow, bRow) {
                        const ratio = function(row) {
                            const data = row.getData();
                            const inv = parseFloat(data.INV);
                            const l30 = parseFloat(data.L30);
                            if (!Number.isFinite(inv) || inv === 0 || !Number.isFinite(l30)) return -1;
                            return l30 / inv;
                        };
                        return ratio(aRow) - ratio(bRow);
                    },
                    formatter: function(cell) {
                        const data = cell.getRow().getData();
                        const inv = parseFloat(data.INV);
                        const l30 = parseFloat(data.L30);
                        if (!Number.isFinite(inv) || inv === 0 || !Number.isFinite(l30)) {
                            return '<span style="color:#6c757d;">-</span>';
                        }
                        const ratio = l30 / inv;
                        return '<span style="font-weight:700;color:' + dilColor(ratio) + ';">' + Math.round(ratio * 100) + '%</span>';
                    }
                },
                {
                    title: 'Monthly Sale',
                    field: 'monthly_sale',
                    minWidth: 100,
                    sorter: 'number',
                    headerTooltip: 'Monthly Sale = MSL / 4, same as Forecast Analysis',
                    formatter: function(cell) {
                        const value = Number(cell.getValue()) || 0;
                        return '<span style="font-weight:600;">' + Math.round(value) + '</span>';
                    }
                },
                {
                    title: 'Avg Price',
                    field: 'avg_price',
                    minWidth: 90,
                    sorter: 'number',
                    headerTooltip: 'Average price from Price Increase',
                    formatter: function(cell) {
                        const value = Number(cell.getValue()) || 0;
                        if (value <= 0) return '<span class="text-muted">-</span>';
                        return '<span style="font-weight:700;">' + money(value, 2) + '</span>';
                    }
                },
                {
                    title: 'Monthly Loss',
                    field: 'monthly_loss',
                    minWidth: 120,
                    sorter: 'number',
                    headerTooltip: 'Avg price × monthly sale',
                    formatter: function(cell) {
                        const data = cell.getRow().getData();
                        const value = Number(cell.getValue()) || 0;
                        const shown = value > 0
                            ? '<span style="font-weight:700;color:#b91c1c;">' + money(value, lossDigits(value)) + '</span>'
                            : '<span class="text-muted">-</span>';
                        return shown + '<i class="fas fa-circle psl-loss-chart" data-scope="row" data-sku="' + esc(data.SKU) + '" title="Rolling graph"></i>';
                    }
                },
                {
                    title: 'Transit',
                    field: 'transit',
                    minWidth: 80,
                    sorter: 'number',
                    formatter: function(cell) {
                        const data = cell.getRow().getData();
                        const name = String(data.containerName || '').trim();
                        const sub = name ? '<br><small class="text-info">' + esc(name) + '</small>' : '';
                        return '<div style="line-height:1.3;font-weight:700;">' + qtyOrDash(cell.getValue()) + sub + '</div>';
                    }
                },
                {
                    title: 'R2S',
                    field: 'readyToShipQty',
                    minWidth: 70,
                    sorter: 'number',
                    formatter: function(cell) {
                        return '<span style="font-weight:700;">' + qtyOrDash(cell.getValue()) + '</span>';
                    }
                },
                {
                    title: 'MIP',
                    field: 'order_given',
                    minWidth: 70,
                    sorter: 'number',
                    formatter: function(cell) {
                        return '<span style="font-weight:700;">' + qtyOrDash(cell.getValue()) + '</span>';
                    }
                },
                {
                    title: '2 Ord',
                    field: 'to_order',
                    minWidth: 72,
                    sorter: 'number',
                    headerTooltip: 'Same as Forecast: MSL − INV − Transit − MIP − R2S',
                    formatter: function(cell) {
                        const n = parseFloat(cell.getValue());
                        const value = Number.isFinite(n) ? n : 0;
                        const color = value < 0 ? '#b71c1c' : '#e6aa19';
                        return '<span style="font-weight:700;color:' + color + ';">' + value + '</span>';
                    }
                }
            ]
        });

        table.on('dataFiltered', refreshBadges);
        table.on('dataProcessed', refreshBadges);
        table.on('renderComplete', refreshBadges);

        let searchFilter = null;
        document.getElementById('psl-search').addEventListener('input', function() {
            searchQuery = this.value.trim().toLowerCase();
            if (searchFilter) {
                table.removeFilter(searchFilter);
                searchFilter = null;
            }
            if (!searchQuery) return;
            searchFilter = function(data) {
                return String(data.SKU || '').toLowerCase().indexOf(searchQuery) !== -1
                    || String(data.Parent || '').toLowerCase().indexOf(searchQuery) !== -1;
            };
            table.addFilter(searchFilter);
        });

        document.getElementById('psl-table').addEventListener('mouseover', function(event) {
            const thumb = event.target.closest('.psl-thumb');
            if (!thumb) return;
            showImagePreview(event, thumb.getAttribute('src'));
        });
        document.getElementById('psl-table').addEventListener('mousemove', function(event) {
            const thumb = event.target.closest('.psl-thumb');
            if (!thumb) return;
            showImagePreview(event, thumb.getAttribute('src'));
        });
        document.getElementById('psl-table').addEventListener('mouseout', function(event) {
            if (event.target.closest('.psl-thumb')) hideImagePreview();
        });

        document.addEventListener('click', function(event) {
            const button = event.target.closest('.psl-loss-chart');
            if (!button) return;
            event.preventDefault();
            event.stopPropagation();
            openLossChart(button.getAttribute('data-scope') || 'row', button.getAttribute('data-sku') || '');
        }, true);

        document.getElementById('pslLossChartRange').addEventListener('change', function() {
            pslChartState.months = parseInt(this.value, 10) || 12;
            renderLossChart();
        });

        function openLossChart(scope, sku) {
            pslChartState.scope = scope === 'total' ? 'total' : 'row';
            pslChartState.sku = sku || '';
            pslChartState.months = parseInt(document.getElementById('pslLossChartRange').value, 10) || 12;
            const modalEl = document.getElementById('pslLossChartModal');
            const draw = function() {
                modalEl.removeEventListener('shown.bs.modal', draw);
                renderLossChart();
            };
            modalEl.addEventListener('shown.bs.modal', draw);
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            if (modalEl.classList.contains('show')) draw();
        }

        function chartRows() {
            if (pslChartState.scope === 'total') return activeRows();
            const sku = pslChartState.sku;
            return (table.getData() || []).filter(function(row) { return row.SKU === sku; });
        }

        function lossPoints(rows, count) {
            const slots = monthWindow.slice(-count);
            return slots.map(function(slot) {
                let sum = 0;
                rows.forEach(function(row) {
                    const qty = Number((row.months || {})[slot.name] || 0);
                    const price = Number(row.avg_price || 0);
                    sum += qty * price;
                });
                return { date: slot.label || slot.name, value: Math.round(sum) };
            });
        }

        function renderLossChart() {
            const container = document.getElementById('pslLossChartContainer');
            const empty = document.getElementById('pslLossChartEmpty');
            const title = document.getElementById('pslLossChartTitle');
            const rows = chartRows();
            const points = lossPoints(rows, pslChartState.months);
            const current = rows.reduce(function(sum, row) { return sum + (Number(row.monthly_loss) || 0); }, 0);
            const who = pslChartState.scope === 'total'
                ? 'Visible SKUs'
                : (pslChartState.sku || '');
            if (title) {
                title.textContent = 'Monthly loss — ' + who + ' (Rolling ' + pslChartState.months + ' months)';
            }
            const caption = document.getElementById('pslLossChartCaption');
            if (caption) {
                caption.textContent = 'Each point is units sold that month × current avg price. Current monthly loss (MSL ÷ 4 × avg price) is ' + money(current, lossDigits(current)) + '.';
            }

            const numeric = points.filter(function(point) { return Number.isFinite(point.value); });
            const hasSignal = numeric.some(function(point) { return point.value !== 0; });
            if (!numeric.length || !hasSignal) {
                if (container) container.style.display = 'none';
                if (empty) empty.style.display = '';
                if (pslChart) {
                    pslChart.destroy();
                    pslChart = null;
                }
                return;
            }
            if (empty) empty.style.display = 'none';
            if (container) container.style.display = 'flex';

            const labels = points.map(function(point) { return point.date; });
            const values = points.map(function(point) { return point.value; });
            const sorted = values.slice().sort(function(a, b) { return a - b; });
            const mid = Math.floor(sorted.length / 2);
            const median = sorted.length % 2 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
            const dataMin = sorted[0];
            const dataMax = sorted[sorted.length - 1];
            const range = (dataMax - dataMin) || 1;
            const hi = document.getElementById('pslLossChartHighest');
            const md = document.getElementById('pslLossChartMedian');
            const lo = document.getElementById('pslLossChartLowest');
            if (hi) hi.textContent = money(dataMax, 0);
            if (md) md.textContent = money(median, 0);
            if (lo) lo.textContent = money(dataMin, 0);

            let previous = null;
            const dotColors = values.map(function(value) {
                const color = previous === null ? '#6c757d' : (value > previous ? '#28a745' : value < previous ? '#dc3545' : '#6c757d');
                previous = value;
                return color;
            });

            const canvas = document.getElementById('pslLossChart');
            if (pslChart) {
                pslChart.destroy();
                pslChart = null;
            }
            pslChart = new Chart(canvas, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Monthly loss',
                        data: values,
                        backgroundColor: 'rgba(185, 28, 28, 0.08)',
                        borderColor: '#adb5bd',
                        borderWidth: 1.5,
                        fill: true,
                        tension: 0.3,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        pointBackgroundColor: dotColors,
                        pointBorderColor: dotColors,
                        pointBorderWidth: 1.5
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 16, left: 2, right: 8, bottom: 2 } },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(item) { return money(item.parsed.y, 0); }
                            }
                        }
                    },
                    scales: {
                        y: {
                            min: Math.max(0, dataMin - range * 0.1),
                            max: dataMax + range * 0.2,
                            ticks: {
                                font: { size: 9 },
                                callback: function(value) { return money(value, 0); }
                            }
                        },
                        x: {
                            ticks: { font: { size: 9 }, maxRotation: 45, autoSkip: true, maxTicksLimit: 12 }
                        }
                    }
                }
            });
        }
    </script>
@endsection
