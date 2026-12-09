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
        #psl-count-badge { background: #111827; color: #fff; }
        /* Loss badges: all four share one size; colour follows the day-over-day trend dot
           (same standard as the Active channel / all-marketplace-master badges). */
        #psl-toolbar .psl-hist-badge {
            width: 250px;
            height: 31.5px;
            padding: 0.1rem 0.4rem;
            border-radius: 0.375rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            line-height: 1;
            cursor: pointer;
            background: #d1d5db;
            color: #111827;
            box-sizing: border-box;
        }
        #psl-toolbar .psl-hist-badge:hover { filter: brightness(0.96); }
        #psl-toolbar .psl-hist-badge.amm-dot-down { -webkit-text-fill-color: #fff; }
        .psl-trend-dot {
            display: inline-block;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            margin-right: 0.3rem;
            flex-shrink: 0;
            box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.85);
        }
        .psl-trend-dot.up { background: #22c55e; }
        .psl-trend-dot.down { background: #ef4444; }
        .psl-trend-dot.flat { background: #eab308; }
        .psl-trend-dot.none { background: #9ca3af; }

        /* History graph — same full-width layout as /all-marketplace-master */
        #pslHistoryModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #pslHistoryModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #pslHistoryModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }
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
        <button type="button" id="psl-monthly-badge" class="btn btn-sm psl-badge psl-hist-badge" data-field="monthly_loss" title="Sum of monthly loss on the rows shown. Click for daily history.">
            <span class="psl-trend-dot none" data-field="monthly_loss"></span>Monthly loss: <span id="psl-monthly-total">$0</span>
        </button>
        <button type="button" id="psl-daily-badge" class="btn btn-sm psl-badge psl-hist-badge" data-field="daily_loss" title="Monthly loss ÷ 30. Click for daily history.">
            <span class="psl-trend-dot none" data-field="daily_loss"></span>Daily loss: <span id="psl-daily-total">$0</span>
        </button>
        <button type="button" id="psl-monthly-inr-badge" class="btn btn-sm psl-badge psl-hist-badge" data-field="monthly_loss_inr" title="Monthly loss in rupees{{ $usdInrRate ? ' (1 USD = ₹'.number_format($usdInrRate, 2).')' : '' }}. Click for daily history.">
            <span class="psl-trend-dot none" data-field="monthly_loss_inr"></span>Monthly loss (₹): <span id="psl-monthly-inr">₹0</span>
        </button>
        <button type="button" id="psl-daily-inr-badge" class="btn btn-sm psl-badge psl-hist-badge" data-field="daily_loss_inr" title="Daily loss in rupees{{ $usdInrRate ? ' (1 USD = ₹'.number_format($usdInrRate, 2).')' : '' }}. Click for daily history.">
            <span class="psl-trend-dot none" data-field="daily_loss_inr"></span>Daily loss (₹): <span id="psl-daily-inr">₹0</span>
        </button>
        <input id="psl-search" type="search" class="form-control form-control-sm ms-auto" placeholder="Search parent or SKU" autocomplete="off">
    </div>

    <div id="psl-table"></div>

    <div id="psl-img-preview"><img alt=""></div>

    {{-- Badge daily history (same format as the Active channel / all-marketplace-master metric chart) --}}
    <div class="modal fade p-0" id="pslHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="pslHistoryTitle">Potential Sale Loss</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="pslHistoryRange" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="31">31 Days</option>
                            <option value="32">32 Days</option>
                            <option value="35">35 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="pslHistoryContainer" style="height: 20vh; display: flex; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="pslHistoryChart"></canvas>
                        </div>
                        <div style="width: 100px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0;">
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #dc3545; margin-bottom: 1px;">Highest</div>
                                <div id="pslHistoryHighest" style="font-size: 13px; font-weight: 700; color: #dc3545;">-</div>
                            </div>
                            <div style="text-align: center; border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d; margin-bottom: 1px;">Median</div>
                                <div id="pslHistoryMedian" style="font-size: 13px; font-weight: 700; color: #6c757d;">-</div>
                            </div>
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #198754; margin-bottom: 1px;">Lowest</div>
                                <div id="pslHistoryLowest" style="font-size: 13px; font-weight: 700; color: #198754;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="pslHistoryLoading" class="text-center py-3" style="display: none;">
                        <div class="spinner-border spinner-border-sm text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data...</p>
                    </div>
                    <div id="pslHistoryNoData" class="text-center py-3" style="display: none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">Daily history is not available yet. It is saved once a day.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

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

        /* ---------- Badge daily history (Active channel standard) ---------- */
        const PSL_HISTORY_URL = @json(route('potential.sale.loss.history'));
        const PSL_TONES_URL = @json(route('potential.sale.loss.tones'));
        const PSL_HIST_LABELS = {
            monthly_loss: 'Monthly loss',
            daily_loss: 'Daily loss',
            monthly_loss_inr: 'Monthly loss (₹)',
            daily_loss_inr: 'Daily loss (₹)'
        };
        const PSL_TONE_STYLE = {
            green: { cls: 'up', bg: '#22c55e', fg: '#052e16', down: false },
            red: { cls: 'down', bg: '#ef4444', fg: '#fff', down: true },
            gray: { cls: 'none', bg: '#d1d5db', fg: '#111827', down: false }
        };
        let pslHistChart = null;
        let pslHistAbort = null;
        let pslHistState = { field: 'monthly_loss', days: 30 };
        let pslTrendTimer = null;
        let pslTrendSig = '';

        // Zero-inventory totals = what badges:save-all snapshots each day (independent of search / filters).
        function zeroInvTotals() {
            let monthly = 0;
            (table.getData() || []).forEach(function(row) {
                if ((Number(row.INV) || 0) === 0) monthly += Number(row.monthly_loss) || 0;
            });
            monthly = Math.round(monthly * 100) / 100;
            const daily = Math.round(monthly / 30 * 100) / 100;
            const totals = { monthly_loss: monthly, daily_loss: daily };
            if (USD_INR_RATE) {
                totals.monthly_loss_inr = Math.round(monthly * USD_INR_RATE * 100) / 100;
                totals.daily_loss_inr = Math.round(daily * USD_INR_RATE * 100) / 100;
            }
            return totals;
        }

        function pslFmt(field, value) {
            const n = Number(value) || 0;
            if (/_inr$/.test(field)) return '₹' + Math.round(n).toLocaleString('en-IN');
            return money(n, 0);
        }

        function paintTrend(tones) {
            document.querySelectorAll('#psl-toolbar .psl-hist-badge').forEach(function(badge) {
                const style = PSL_TONE_STYLE[tones[badge.getAttribute('data-field')]] || PSL_TONE_STYLE.gray;
                const dot = badge.querySelector('.psl-trend-dot');
                if (dot) dot.className = 'psl-trend-dot ' + style.cls;
                badge.style.setProperty('background-color', style.bg, 'important');
                badge.style.setProperty('color', style.fg, 'important');
                badge.classList.toggle('amm-dot-down', style.down);
                if (style.down) {
                    badge.style.setProperty('-webkit-text-fill-color', '#fff', 'important');
                } else {
                    badge.style.removeProperty('-webkit-text-fill-color');
                }
            });
        }

        function scheduleTrendRefresh() {
            clearTimeout(pslTrendTimer);
            pslTrendTimer = setTimeout(function() {
                if (!(table.getData() || []).length) return;
                const totals = zeroInvTotals();
                const sig = JSON.stringify(totals);
                if (sig === pslTrendSig) return;
                pslTrendSig = sig;
                const params = new URLSearchParams();
                Object.keys(totals).forEach(function(key) { params.set(key, String(totals[key])); });
                fetch(PSL_TONES_URL + '?' + params.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                    .then(function(r) { return r.json(); })
                    .then(function(res) { if (res && res.success) paintTrend(res.tones || {}); })
                    .catch(function() {});
            }, 400);
        }
        table.on('dataLoaded', scheduleTrendRefresh);
        table.on('dataProcessed', scheduleTrendRefresh);

        function pslRangeLabel(days) {
            return (!days || days <= 0) ? 'Lifetime' : days + ' Days';
        }

        function pslHistTitle() {
            return 'Potential Sale Loss — ' + (PSL_HIST_LABELS[pslHistState.field] || '') +
                ' (Rolling ' + pslRangeLabel(pslHistState.days) + ')';
        }

        function openHistory(field) {
            pslHistState = { field: field, days: 30 };
            document.getElementById('pslHistoryRange').value = '30';
            document.getElementById('pslHistoryTitle').textContent = pslHistTitle();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('pslHistoryModal')).show();
            loadHistory();
        }

        function loadHistory() {
            const loading = document.getElementById('pslHistoryLoading');
            const container = document.getElementById('pslHistoryContainer');
            const noData = document.getElementById('pslHistoryNoData');
            if (pslHistAbort) { try { pslHistAbort.abort(); } catch (e) {} }
            loading.style.display = 'block';
            container.style.display = 'none';
            noData.style.display = 'none';

            const params = new URLSearchParams();
            params.set('field', pslHistState.field);
            params.set('days', String(pslHistState.days));
            const live = zeroInvTotals()[pslHistState.field];
            if (Number.isFinite(live) && (table.getData() || []).length) params.set('badge_value', String(live));

            const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
            pslHistAbort = controller;
            fetch(PSL_HISTORY_URL + '?' + params.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                signal: controller ? controller.signal : undefined
            })
                .then(function(r) { return r.json(); })
                .then(function(res) {
                    pslHistAbort = null;
                    loading.style.display = 'none';
                    if (res && res.success && res.data && res.data.length) {
                        container.style.display = 'flex';
                        renderHistory(res.data);
                    } else {
                        noData.style.display = 'block';
                    }
                })
                .catch(function(err) {
                    if (err && err.name === 'AbortError') return;
                    pslHistAbort = null;
                    loading.style.display = 'none';
                    noData.style.display = 'block';
                });
        }

        function renderHistory(data) {
            const field = pslHistState.field;
            const labels = data.map(function(d) { return d.date; });
            const values = data.map(function(d) { return Number(d.value) || 0; });
            const sorted = values.slice().sort(function(a, b) { return a - b; });
            const mid = Math.floor(sorted.length / 2);
            const median = sorted.length % 2 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
            const dataMin = sorted[0];
            const dataMax = sorted[sorted.length - 1];
            const range = dataMax - dataMin || 1;
            const yMin = Math.max(0, dataMin - range * 0.12);
            const yMax = dataMax + Math.max(range * 0.28, Math.abs(dataMax) * 0.08);
            const fmt = function(v) { return pslFmt(field, v); };

            // A loss going down is good: green = down vs yesterday, red = up (same as lower-is-better badges).
            const dotColors = values.map(function(v, i) {
                if (i === 0) return '#6c757d';
                return v < values[i - 1] ? '#28a745' : v > values[i - 1] ? '#dc3545' : '#6c757d';
            });
            let maxIdx = 0, minIdx = 0;
            values.forEach(function(v, i) {
                if (v >= values[maxIdx]) maxIdx = i;
                if (v <= values[minIdx]) minIdx = i;
            });
            const refGray = '#6c757d';
            const hi = document.getElementById('pslHistoryHighest');
            const md = document.getElementById('pslHistoryMedian');
            const lo = document.getElementById('pslHistoryLowest');
            hi.textContent = fmt(dataMax);
            hi.style.color = dotColors[maxIdx] || refGray;
            md.textContent = fmt(median);
            md.style.color = refGray;
            lo.textContent = fmt(dataMin);
            lo.style.color = dotColors[minIdx] || refGray;
            if (hi.previousElementSibling) hi.previousElementSibling.style.color = hi.style.color;
            if (lo.previousElementSibling) lo.previousElementSibling.style.color = lo.style.color;

            if (pslHistChart) { pslHistChart.destroy(); pslHistChart = null; }
            const canvas = document.getElementById('pslHistoryChart');

            const medianLinePlugin = {
                id: 'pslMedianLine',
                afterDraw: function(chart) {
                    const y = chart.scales.y.getPixelForValue(median);
                    const c = chart.ctx;
                    c.save();
                    c.setLineDash([6, 4]);
                    c.strokeStyle = refGray;
                    c.lineWidth = 1.2;
                    c.beginPath();
                    c.moveTo(chart.scales.x.left, y);
                    c.lineTo(chart.scales.x.right, y);
                    c.stroke();
                    c.restore();
                }
            };
            const valueLabelsPlugin = {
                id: 'pslValueLabels',
                afterDatasetsDraw: function(chart) {
                    const dataset = chart.data.datasets[0];
                    const meta = chart.getDatasetMeta(0);
                    const c = chart.ctx;
                    c.save();
                    c.font = 'bold 11px Inter, system-ui, sans-serif';
                    c.textAlign = 'center';
                    c.textBaseline = 'bottom';
                    meta.data.forEach(function(point, i) {
                        c.fillStyle = dotColors[i];
                        c.fillText(fmt(dataset.data[i]), point.x, point.y + ((i % 2 === 0) ? -10 : -20));
                    });
                    c.restore();
                }
            };

            pslHistChart = new Chart(canvas.getContext('2d'), {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: PSL_HIST_LABELS[field],
                        data: values,
                        backgroundColor: 'rgba(108,117,125,0.08)',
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
                plugins: [medianLinePlugin, valueLabelsPlugin],
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 26, left: 2, right: 2, bottom: 2 } },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            titleFont: { size: 10 },
                            bodyFont: { size: 10 },
                            padding: 6,
                            callbacks: {
                                label: function(context) {
                                    const idx = context.dataIndex;
                                    const parts = ['Value: ' + fmt(context.raw)];
                                    if (idx > 0) {
                                        const diff = context.raw - values[idx - 1];
                                        parts.push('vs Yesterday: ' + (diff < 0 ? '▼' : diff > 0 ? '▲' : '▬') + ' ' + fmt(Math.abs(diff)));
                                    }
                                    if (idx >= 7) {
                                        const diff7 = context.raw - values[idx - 7];
                                        parts.push('vs 7d Ago: ' + (diff7 < 0 ? '▼' : diff7 > 0 ? '▲' : '▬') + ' ' + fmt(Math.abs(diff7)));
                                    }
                                    return parts;
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            min: yMin,
                            max: yMax,
                            ticks: { font: { size: 9 }, callback: function(value) { return fmt(value); } }
                        },
                        x: {
                            ticks: {
                                maxRotation: 45,
                                minRotation: 45,
                                autoSkip: false,
                                maxTicksLimit: Math.max(labels.length, 31),
                                font: { size: 8 }
                            }
                        }
                    }
                }
            });
        }

        document.getElementById('psl-toolbar').addEventListener('click', function(event) {
            const badge = event.target.closest('.psl-hist-badge');
            if (!badge) return;
            openHistory(badge.getAttribute('data-field'));
        });

        document.getElementById('pslHistoryRange').addEventListener('change', function() {
            const days = parseInt(this.value, 10);
            if (days === pslHistState.days) return;
            pslHistState.days = days;
            document.getElementById('pslHistoryTitle').textContent = pslHistTitle();
            loadHistory();
        });
    </script>
@endsection
