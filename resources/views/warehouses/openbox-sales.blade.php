@extends('layouts.vertical', ['title' => 'OB Sale Records', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        /* same Tabulator look as the OB Warehouse grid / /amazon-ads/all */
        #sales-wrap .tabulator { border: 1px solid #dee2e6; border-radius: 0 0 8px 8px; font-size: 13px; }
        #sales-wrap .tabulator .tabulator-header { background: #dbeafe; border-bottom: 1px solid #dee2e6; }
        #sales-wrap .tabulator .tabulator-header .tabulator-col {
            background: #00d5d5 !important; border-right: 1px solid #fff; color: #000 !important; font-weight: bold;
        }
        #sales-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content { padding: 9px 8px; }
        #sales-wrap .tabulator .tabulator-cell {
            border-right: 1px solid #dee2e6; border-bottom: 1px solid #dee2e6; color: #000; font-weight: 600; padding: 6px 8px;
        }
        #sales-wrap .tabulator-row { background-color: #fff !important; }
        #sales-wrap .tabulator-row:hover { background-color: #f1f5f9 !important; }
        #sales-wrap .tabulator .tabulator-footer { background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 10px 16px; }
        #sales-wrap .tabulator .tabulator-footer .tabulator-paginator { display: flex; align-items: center; justify-content: center; gap: 4px; flex-wrap: wrap; }
        #sales-wrap .tabulator .tabulator-footer .tabulator-page {
            font-size: 14px; font-weight: 500; min-width: 36px; height: 36px; line-height: 36px; padding: 0 10px; border-radius: 8px;
            border: 1px solid #e2e8f0; background: #fff; color: #475569; text-align: center;
        }
        #sales-wrap .tabulator .tabulator-footer .tabulator-page.active { background: #4361ee; border-color: #4361ee; color: #fff; font-weight: 600; }
        #sales-wrap .tabulator .tabulator-footer .tabulator-page[disabled] { opacity: .4; cursor: not-allowed; }
        .ob-sales-pill { display: inline-flex; align-items: center; height: 30px; padding: 0 12px; border-radius: 6px; font-size: .8rem; font-weight: 600; color: #fff; }
    </style>
@endsection

@section('content')
    @include('layouts.shared/page-title', [
        'page_title' => 'OB Sale Records',
        'sub_title' => 'OB Warehouse',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
                        <a href="{{ route('openbox.godown') }}" class="btn btn-sm btn-secondary text-nowrap">
                            <i class="fas fa-arrow-left me-1"></i> Back to OB Warehouse
                        </a>
                        <input type="text" id="salesSearch" class="form-control form-control-sm" style="width:260px"
                               placeholder="Search SKU / user / channel">
                        <div class="ms-auto d-flex align-items-center gap-2">
                            <span class="ob-sales-pill bg-info text-dark">Sales: <span id="salesCount" class="ms-1">0</span></span>
                            <span class="ob-sales-pill" style="background:#6f42c1">Total: <span id="salesTotal" class="ms-1">$0.00</span></span>
                            <span class="ob-sales-pill bg-success">Profit: <span id="salesProfit" class="ms-1">$0.00</span></span>
                        </div>
                    </div>

                    <div id="sales-wrap">
                        <div id="salesTable"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            function escapeHtml(str) {
                if (!str) return '';
                return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
            }

            // "2026-12-18 15:49:00" -> "18 Dec 26 15:49" (parsed from the string, no timezone shift, no seconds)
            function formatDateTime(value) {
                if (!value) return '-';
                const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2})(?::\d{2})?)?/);
                if (!m) return escapeHtml(value);
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                const date = `${parseInt(m[3], 10)} ${months[parseInt(m[2], 10) - 1]} ${m[1].slice(-2)}`;
                return m[4] ? `${date} ${m[4]}` : date;
            }

            function firstName(name) {
                const n = String(name || '').trim();
                return n ? n.split(/\s+/)[0] : '-';
            }

            const channelNames = { ebay: 'eBay', reverb: 'Reverb', vinted: 'Vinted', depop: 'Depop' };
            const money = v => (v < 0 ? '-$' : '$') + Math.abs(Number(v)).toFixed(2);
            const tone = v => v < 0 ? 'text-danger' : 'text-success';
            const pctCell = c => {
                const v = c.getValue();
                return v == null ? '-' : `<span class="${tone(v)} fw-semibold">${Number(v).toFixed(1)}%</span>`;
            };

            let table = null;

            function updateTotals() {
                if (!table) return;
                const rows = table.getData('active');
                const total = rows.reduce((s, r) => s + (Number(r.sale_value) || 0), 0);
                const profit = rows.reduce((s, r) => s + (Number(r.profit) || 0), 0);
                document.getElementById('salesCount').textContent = rows.length;
                document.getElementById('salesTotal').textContent = money(total);
                document.getElementById('salesProfit').textContent = money(profit);
            }

            function loadSales() {
                fetch('{{ route('openbox.godown.sales.list') }}', { headers: { 'Accept': 'application/json' } })
                    .then(r => r.json())
                    .then(res => table.setData(res.data || []).then(updateTotals))
                    .catch(() => alert('Failed to load sale records.'));
            }

            table = new Tabulator('#salesTable', {
                layout: 'fitColumns',
                placeholder: 'No sales recorded yet',
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [25, 50, 100, 250, 500],
                initialSort: [{ column: 'sold_at', dir: 'desc' }],
                columns: [
                    { title: 'DATE', field: 'sold_at', width: 160, formatter: c => escapeHtml(formatDateTime(c.getValue())) },
                    { title: 'USER', field: 'sold_by', width: 110, formatter: c => escapeHtml(firstName(c.getValue())) },
                    { title: 'SKU', field: 'sku', minWidth: 200, widthGrow: 2 },
                    {
                        title: 'CHANNEL', field: 'channel', width: 110,
                        formatter: c => { const v = c.getValue(); return v ? escapeHtml(channelNames[v] || v) : '-'; }
                    },
                    {
                        title: 'QTY', field: 'quantity', hozAlign: 'right', sorter: 'number', width: 80,
                        formatter: c => {
                            const v = c.getValue();
                            if (v == null) return '-';
                            return `<span class="${v < 0 ? 'text-danger' : (v > 0 ? 'text-success' : '')} fw-semibold">${v > 0 ? '+' : ''}${v}</span>`;
                        }
                    },
                    {
                        title: 'MARGIN', field: 'margin_pct', hozAlign: 'right', sorter: 'number', width: 100,
                        formatter: c => c.getValue() == null ? '-' : Number(c.getValue()).toFixed(1) + '%'
                    },
                    {
                        title: 'SALE VALUE', field: 'sale_value', hozAlign: 'right', sorter: 'number', width: 120,
                        formatter: c => '$' + Number(c.getValue() || 0).toFixed(2)
                    },
                    {
                        title: 'PROFIT', field: 'profit', hozAlign: 'right', sorter: 'number', width: 110,
                        formatter: c => {
                            const v = c.getValue();
                            return v == null ? '-' : `<span class="${tone(v)} fw-semibold">${money(v)}</span>`;
                        }
                    },
                    { title: 'GPFT', field: 'gpft', hozAlign: 'right', sorter: 'number', width: 96, formatter: pctCell },
                    { title: 'GROI', field: 'groi', hozAlign: 'right', sorter: 'number', width: 96, formatter: pctCell },
                ],
            });
            table.on('dataFiltered', updateTotals);
            table.on('tableBuilt', loadSales);

            document.getElementById('salesSearch').addEventListener('input', function () {
                const q = this.value.toLowerCase().trim();
                table.setFilter(q ? (row => [row.sku, row.sold_by, row.channel]
                    .some(v => String(v || '').toLowerCase().includes(q))) : []);
            });
        });
    </script>
@endsection
