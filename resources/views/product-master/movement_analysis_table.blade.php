@extends('layouts.vertical', ['title' => 'Movement Analysis', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .tabulator .tabulator-header { background-color: #f8f9fa; border-bottom: 2px solid #dee2e6; }
        .tabulator .tabulator-header .tabulator-col { text-align: center; }
        .tabulator .tabulator-row .tabulator-cell { padding: 4px 8px; }
        .mat-toolbar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
        .mat-toolbar h4 { margin: 0; font-size: 1.05rem; font-weight: 700; }
        .mat-toolbar .form-control, .mat-toolbar .form-select { width: auto; min-width: 150px; }
        #movement-analysis-table .tabulator-cell, #movement-analysis-table .tabulator-col-title { font-size: 12px; }
        #movement-analysis-table .tabulator-row .tabulator-cell { padding: 4px 3px; }
        #movement-analysis-table .tabulator-col .tabulator-col-content { padding: 4px 3px; }
        .mat-img { width: 36px; height: 36px; object-fit: contain; border-radius: 4px; background: #f1f5f9; }

        /* Inventory / sales badge per Dil slab (Inv@SP, Inv@LP, sales and sales ÷ Inv@SP) */
        .mat-sbadge { border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; padding: 6px 10px; margin: 0 0 14px; overflow-x: auto; }
        .mat-srow { display: flex; align-items: center; gap: 6px; font-size: 12px; line-height: 1.3; padding: 2px 0; min-width: 960px; }
        .mat-srow.is-filterable { cursor: pointer; }
        .mat-srow.is-filterable:hover { background: #eef2ff; border-radius: 4px; }
        .mat-srow.is-active { background: #e0e7ff; border-radius: 4px; }
        .mat-srow.mat-shead { color: #94a3b8; font-size: 11px; font-weight: 600; }
        .mat-srow.mat-stotal { border-top: 1px dashed #cbd5e1; margin-top: 2px; padding-top: 3px; }
        .mat-sname { flex: 1 1 auto; min-width: 110px; font-weight: 600; color: #334155; }
        .mat-snum { min-width: 92px; text-align: right; font-weight: 700; }
        .mat-scnt { min-width: 50px; text-align: right; color: #64748b; }
        /* History dot next to Dil % 7D: click opens the 30-day Dil % line for that SKU. */
        .mat-hist-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; border: none; padding: 0; margin-left: 5px; vertical-align: middle; cursor: pointer; background: #9ca3af; box-shadow: 0 0 0 1px rgba(15, 23, 42, .12); }
        .mat-hist-dot:hover { transform: scale(1.4); }
        .mat-hist-dot--green { background: #22c55e; }
        .mat-hist-dot--red { background: #ef4444; }
        .mat-hist-dot--gray { background: #9ca3af; }
        #matHistModal .mat-hist-canvas-wrap { height: 280px; }
        .mat-sdot { display: inline-block; width: 14px; height: 14px; flex: 0 0 14px; border-radius: 50%; box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.12); }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', ['page_title' => 'Movement Analysis', 'sub_title' => 'Movement Analysis'])
    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="mat-toolbar" data-tcb-toolbar>
                        <h4>Movement Analysis</h4>
                        <input type="search" id="mat-search" class="form-control form-control-sm" placeholder="Search parent / SKU">
                        <select id="mat-inv-filter" class="form-select form-select-sm">
                            <option value="all">INV: All</option>
                            <option value="gt0">INV &gt; 0</option>
                            <option value="0">INV = 0</option>
                        </select>
                        <select id="mat-filter" class="form-select form-select-sm" aria-label="Filter" title="Filter by Dil range (per slab)">
                            <option value="">Filter: Dil Range (All Slabs)</option>
                        </select>
                        <button type="button" id="mat-clear-band" class="btn btn-sm btn-outline-secondary" style="display:none;">Clear Dil filter</button>
                        <span class="text-muted small ms-auto" id="mat-count"></span>
                    </div>

                    <div class="mat-sbadge" id="mat-sales-badge"></div>

                    <div id="movement-analysis-table"></div>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="matHistModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title" id="mat-hist-title">Dil % history</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="small text-muted mb-1" id="mat-hist-sub"></div>
                    <div class="mat-hist-canvas-wrap"><canvas id="mat-hist-canvas"></canvas></div>
                    <div class="small text-muted mt-2">Days with no saved history are gaps in the line (never filled in). The orange ring is the day used for Dil % 7D; the last point is today's live Dil %.</div>
                </div>
            </div>
        </div>
    </div>

@include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            const SLABS = [
                { key: '0', label: '0%', color: '#dc3545' },
                { key: '0.1-10', label: '0.1–10%', color: '#fd7e14' },
                { key: '10-25', label: '10–25%', color: '#ffc107' },
                { key: '25-50', label: '25–50%', color: '#28a745' },
                { key: '50-100', label: '50–100%', color: '#e83e8c' },
                { key: 'gt-100', label: '>100%', color: '#4e0dab' },
            ];
            function esc(v) {
                return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                });
            }
            function num(v) { const n = parseFloat(v); return isFinite(n) ? n : 0; }
            function money(n) {
                const v = Math.round(Number(n) || 0), abs = Math.abs(v);
                // Always in K (e.g. 2.1M shows as $2,100K).
                if (abs >= 1000) return '$' + Math.round(v / 1000).toLocaleString('en-US') + 'K';
                return '$' + v.toLocaleString('en-US');
            }
            // Full dollars (per SKU), e.g. $12,345.
            function usd(n) { return '$' + Math.round(Number(n) || 0).toLocaleString('en-US'); }
            function pctText(v) { return v == null ? '—' : v.toFixed(2) + '%'; }
            // Dot colour: Dil % now vs 7 days ago. Green up, red down, gray when equal or there is no 7D value.
            function dilDotClass(r) {
                if (r.dil_7d == null) return 'mat-hist-dot--gray';
                const d = Math.round((num(r.dil) - num(r.dil_7d)) * 100) / 100;
                return d > 0 ? 'mat-hist-dot--green' : (d < 0 ? 'mat-hist-dot--red' : 'mat-hist-dot--gray');
            }
            let histChart = null, histReq = 0;
            function openDilHistory(sku) {
                const row = allRows.filter(function (r) { return r.sku === sku; })[0] || {};
                const reqId = ++histReq;
                document.getElementById('mat-hist-title').textContent = 'Dil % history · ' + sku;
                document.getElementById('mat-hist-sub').textContent = 'Loading…';
                if (histChart) { histChart.destroy(); histChart = null; }
                const modalEl = document.getElementById('matHistModal');
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(modalEl).show();
                const url = '/movement-analysis-sku-dil-history?days=30&sku=' + encodeURIComponent(sku)
                    + (isFinite(parseFloat(row.dil)) ? '&current=' + encodeURIComponent(row.dil) : '');
                fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                    .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                    .then(function (res) {
                        if (reqId !== histReq) return;
                        drawDilHistory(res.data || [], res.marker_date, row);
                    })
                    .catch(function () {
                        if (reqId === histReq) document.getElementById('mat-hist-sub').textContent = 'Could not load history.';
                    });
            }
            function drawDilHistory(points, markerDate, row) {
                const have = points.filter(function (p) { return p.dil != null; }).length;
                document.getElementById('mat-hist-sub').textContent = have + ' of ' + points.length + ' days have history'
                    + (markerDate ? ' · Dil % 7D day: ' + markerDate : '');
                const canvas = document.getElementById('mat-hist-canvas');
                if (!canvas || typeof Chart === 'undefined') return;
                const color = '#4e73df';
                const markIdx = points.findIndex(function (p) { return p.date === markerDate; });
                const lastIdx = points.length - 1;
                if (histChart) histChart.destroy();
                histChart = new Chart(canvas.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: points.map(function (p) { return p.label; }),
                        datasets: [{
                            data: points.map(function (p) { return p.dil; }),
                            borderColor: color, backgroundColor: color + '22', fill: true, tension: 0.25, borderWidth: 1.5, spanGaps: false,
                            pointRadius: points.map(function (p, i) { return i === markIdx ? 6 : (i === lastIdx ? 5 : 3); }),
                            pointBackgroundColor: points.map(function (p, i) { return i === lastIdx ? '#22c55e' : color; }),
                            pointBorderColor: points.map(function (p, i) { return i === markIdx ? '#fd7e14' : (i === lastIdx ? '#22c55e' : color); }),
                            pointBorderWidth: points.map(function (p, i) { return i === markIdx ? 3 : 1; }),
                        }],
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: { callbacks: {
                                label: function (ctx) {
                                    const p = points[ctx.dataIndex];
                                    if (p.dil == null) return ' No history for this day';
                                    return ' Dil ' + p.dil.toFixed(2) + '%' + (p.source === 'live' ? ' (live)' : '');
                                },
                                afterLabel: function (ctx) {
                                    const p = points[ctx.dataIndex];
                                    return p.inv == null ? '' : 'INV ' + p.inv + ' · L30 ' + p.l30;
                                },
                            } },
                        },
                        scales: {
                            y: { beginAtZero: true, ticks: { font: { size: 10 }, callback: function (v) { return v + '%'; } } },
                            x: { ticks: { maxRotation: 90, minRotation: 90, autoSkip: false, font: { size: 9 } } },
                        },
                    },
                });
            }
            document.getElementById('matHistModal').addEventListener('hidden.bs.modal', function () {
                if (histChart) { histChart.destroy(); histChart = null; }
            });
            document.getElementById('movement-analysis-table').addEventListener('click', function (e) {
                const dot = e.target.closest('.mat-hist-dot');
                if (dot) { e.stopPropagation(); openDilHistory(dot.getAttribute('data-sku')); }
            });
            // Why a SKU has no Dil % for the history day (it is never replaced by today's Dil %).
            function dil7Reason(r) {
                const d = r.dil_7d_date || 'that day';
                switch (r.dil_7d_status) {
                    case 'no_snapshot': return 'No saved history for ' + d + ' (no snapshot for this SKU on that date)';
                    case 'no_inv': return 'No stock on ' + d + ', so no Dil %';
                    case 'unavailable': return 'History table is not available';
                    default: return 'No Dil % for ' + d;
                }
            }
            function skuKey(s) { return String(s || '').toUpperCase().replace(/[^A-Z0-9]+/g, ''); }
            let salesLoaded = false, salesFailed = false;

            // Per SKU: Inv@SP $ = INV x Std Prc, Inv@LP $ = INV x LP, share of total Inv@SP,
            // and Today / Yesterday sales as a % of the SKU's Inv@SP $ (same as All Marketplace Master).
            function enrichRows(rows, salesBySku) {
                let totalSp = 0;
                rows.forEach(function (r) {
                    const inv = Math.max(0, num(r.INV));
                    r.inv_sp = inv * num(r.std_price);
                    r.inv_lp = inv * num(r.lp);
                    if (inv > 0) totalSp += r.inv_sp;
                    // Before the sales load: blank. After: a SKU with no orders is 0.
                    const s = salesBySku ? (salesBySku[skuKey(r.sku)] || {}) : null;
                    r.today = s ? num(s.today) : null;
                    r.yesterday = s ? num(s.yesterday) : null;
                    r.l30_sales = s ? num(s.l30_sales) : null;
                    // Units on real order lines, last 30 Pacific days. A SKU with no orders is 0 once sales have loaded.
                    r.l30_qty = s ? num(s.l30_qty) : null;
                });
                rows.forEach(function (r) {
                    r.sp_pct = (num(r.INV) > 0 && totalSp > 0) ? r.inv_sp / totalSp * 100 : null;
                    r.y_pct = (r.yesterday != null && r.inv_sp > 0) ? r.yesterday / r.inv_sp * 100 : null;
                    r.t_pct = (r.today != null && r.inv_sp > 0) ? r.today / r.inv_sp * 100 : null;
                });
            }
            function slabKey(dil) {
                const n = Math.round(num(dil) * 100) / 100;
                if (n === 0) return '0';
                if (n > 100) return 'gt-100';
                if (n >= 50) return '50-100';
                if (n > 25) return '25-50';
                if (n > 10) return '10-25';
                return '0.1-10';
            }
            function slabColor(dil) {
                const k = slabKey(dil);
                return SLABS.filter(function (s) { return s.key === k; })[0].color;
            }
            function isParent(r) {
                if (!r) return false;
                if (r.is_parent === true || r.is_parent === 1 || r.is_parent === '1') return true;
                return String(r.sku || '').toUpperCase().indexOf('PARENT') !== -1;
            }
            let allRows = [];
            let activeBand = null;

            // Filters coming from the toolbar (search + INV). The Dil band is applied on top for the table only,
            // so the badges still show every band while one is selected.
            function passesToolbar(d) {
                const q = String(document.getElementById('mat-search').value || '').toLowerCase().trim();
                const inv = document.getElementById('mat-inv-filter').value;
                if (inv === 'gt0' && num(d.INV) <= 0) return false;
                if (inv === '0' && num(d.INV) > 0) return false;
                if (q && (String(d.parent || '') + ' ' + String(d.sku || '')).toLowerCase().indexOf(q) === -1) return false;
                return true;
            }
            function rowBand(d) { return num(d.INV) > 0 ? slabKey(d.dil) : null; }

            // Badge on top: one row per Dil slab with Inv@SP $, Inv@LP $, % of total, sales and sales ÷ Inv@SP $.
            function drawSalesBadge() {
                const rows = allRows.filter(passesToolbar).filter(function (r) { return num(r.INV) > 0; });
                const zero = function () { return { n: 0, sp: 0, lp: 0, today: 0, yest: 0, l30: 0 }; };
                const acc = {}, tot = zero();
                SLABS.forEach(function (s) { acc[s.key] = zero(); });
                rows.forEach(function (r) {
                    const a = acc[slabKey(r.dil)];
                    [a, tot].forEach(function (t) {
                        t.n += 1; t.sp += num(r.inv_sp); t.lp += num(r.inv_lp);
                        t.today += num(r.today); t.yest += num(r.yesterday); t.l30 += num(r.l30_sales);
                    });
                });
                const sales = function (v) { return salesLoaded ? usd(v) : '…'; };
                const ratio = function (v, sp) { return (salesLoaded && sp > 0) ? (v / sp * 100).toFixed(2) + '%' : '—'; };
                const share = function (sp) { return tot.sp > 0 ? Math.round(sp / tot.sp * 100) + '%' : '—'; };
                function line(label, a, cls, color, band) {
                    return '<div class="mat-srow ' + cls + '"' + (band ? ' data-band="' + band + '"' : '') + '>'
                        + '<span class="mat-sname">' + esc(label) + '</span>'
                        + '<span class="mat-scnt">' + a.n.toLocaleString('en-US') + '</span>'
                        + '<span class="mat-snum" title="INV x Std Prc">' + money(a.sp) + '</span>'
                        + '<span class="mat-snum" title="INV x LP">' + money(a.lp) + '</span>'
                        + '<span class="mat-snum">' + share(a.sp) + '</span>'
                        + '<span class="mat-snum">' + sales(a.today) + '</span>'
                        + '<span class="mat-snum">' + sales(a.yest) + '</span>'
                        + '<span class="mat-snum">' + sales(a.l30) + '</span>'
                        + '<span class="mat-snum">' + ratio(a.yest, a.sp) + '</span>'
                        + '<span class="mat-snum">' + ratio(a.today, a.sp) + '</span>'
                        + '<span class="mat-sdot" style="' + (color ? 'background:' + color + ';' : 'visibility:hidden;') + '"></span></div>';
                }
                let html = '<div class="mat-srow mat-shead">'
                    + '<span class="mat-sname">Dil slab</span><span class="mat-scnt">SKU</span>'
                    + '<span class="mat-snum">Inv@SP $</span><span class="mat-snum">Inv@LP $</span><span class="mat-snum">% of total</span>'
                    + '<span class="mat-snum">Today Sales</span><span class="mat-snum">Y Sales</span><span class="mat-snum">L30 Sales</span>'
                    + '<span class="mat-snum" title="Yesterday sales / Inv@SP $">Y Sales Inv %</span>'
                    + '<span class="mat-snum" title="Today sales / Inv@SP $">T Sales Inv %</span>'
                    + '<span class="mat-sdot" style="visibility:hidden;"></span></div>';
                SLABS.forEach(function (s) {
                    html += line(s.label, acc[s.key], 'is-filterable' + (activeBand === s.key ? ' is-active' : ''), s.color, s.key);
                });
                html += line('Total', tot, 'mat-stotal', null, null);
                if (salesFailed) html += '<div class="text-danger" style="font-size:11px;">Could not load sales data.</div>';
                else if (!salesLoaded) html += '<div class="text-muted" style="font-size:11px;">Loading sales from the marketplace order tables…</div>';
                document.getElementById('mat-sales-badge').innerHTML = html;
            }

            const table = new Tabulator('#movement-analysis-table', {
                layout: 'fitColumns',
                height: '75vh',
                placeholder: 'Loading…',
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [50, 100, 250, 500],
                // Every column is centered and shares the available width, so the whole table fits on one screen.
                columnDefaults: { hozAlign: 'center', headerHozAlign: 'center', headerWordWrap: true, widthGrow: 1, minWidth: 60 },
                initialSort: [{ column: 'parent', dir: 'asc' }],
                columns: [
                    {
                        title: 'Image', field: 'image', width: 56, widthGrow: 0, minWidth: 56, headerSort: false,
                        formatter: function (cell) {
                            const src = cell.getValue();
                            return src ? '<img class="mat-img" loading="lazy" src="' + esc(src) + '" alt="">' : '';
                        },
                    },
                    { title: 'Parent', field: 'parent', sorter: 'string', widthGrow: 2, minWidth: 80 },
                    { title: 'SKU', field: 'sku', sorter: 'string', widthGrow: 3, minWidth: 110 },
                    {
                        title: 'INV', field: 'INV', sorter: 'number',
                        formatter: function (cell) { return Math.round(num(cell.getValue())).toLocaleString('en-US'); },
                    },
                    {
                        title: 'L30', field: 'L30', sorter: 'number',
                        formatter: function (cell) { return Math.round(num(cell.getValue())).toLocaleString('en-US'); },
                    },
                    {
                        title: 'Dil %', field: 'dil', sorter: 'number',
                        formatter: function (cell) {
                            const v = num(cell.getValue());
                            return '<span style="color:' + slabColor(v) + ';font-weight:700;">' + v.toFixed(2) + '%</span>';
                        },
                    },
                    {
                        title: 'Dil % 7D', field: 'dil_7d', sorter: 'number',
                        headerTooltip: 'Dil % exactly 7 days ago (Pacific date), from the daily SKU history. Blank = no history for that day.',
                        formatter: function (cell) {
                            const r = cell.getRow().getData();
                            const dot = '<button type="button" class="mat-hist-dot ' + dilDotClass(r) + '" data-sku="' + esc(r.sku) + '" title="Dil % history (last 30 days)"></button>';
                            if (r.dil_7d == null) {
                                return '<span class="text-muted" title="' + esc(dil7Reason(r)) + '">—</span>' + dot;
                            }
                            const v = num(r.dil_7d), diff = num(r.dil) - v;
                            const tip = 'Dil % on ' + (r.dil_7d_date || '') + ': ' + v.toFixed(2) + '% (INV ' + num(r.inv_7d) + ', L30 ' + num(r.l30_7d) + '). Now: '
                                + num(r.dil).toFixed(2) + '% (' + (diff >= 0 ? '+' : '') + diff.toFixed(2) + ' pts)';
                            return '<span title="' + esc(tip) + '" style="color:' + slabColor(v) + ';font-weight:700;">' + v.toFixed(2) + '%</span>' + dot;
                        },
                    },
                    {
                        title: 'P Qty (7D Dil)', field: 'proj_qty_7d', sorter: 'number',
                        headerTooltip: 'Projected 30-day units = current INV x Dil % 7 days ago / 100',
                        formatter: function (cell) {
                            const v = cell.getValue();
                            return v == null ? '<span class="text-muted">—</span>' : Math.round(num(v)).toLocaleString('en-US');
                        },
                    },
                    {
                        title: 'P Sales $ (7D Dil)', field: 'proj_sales_7d', sorter: 'number',
                        headerTooltip: 'Projected 30-day sales $ = Inv@SP $ x Dil % 7 days ago / 100',
                        formatter: function (cell) {
                            const v = cell.getValue();
                            return v == null ? '<span class="text-muted">—</span>' : usd(v);
                        },
                    },
                    { title: 'Inv@SP $', field: 'inv_sp', sorter: 'number', headerTooltip: 'INV x Std Prc', formatter: function (c) { return usd(c.getValue()); } },
                    { title: 'Inv@LP $', field: 'inv_lp', sorter: 'number', headerTooltip: 'INV x LP', formatter: function (c) { return usd(c.getValue()); } },
                    { title: '% of total', field: 'sp_pct', sorter: 'number', headerTooltip: 'Share of total Inv@SP $', formatter: function (c) { return pctText(c.getValue()); } },
                    { title: 'Today Sales', field: 'today', sorter: 'number', formatter: function (c) { return c.getValue() == null ? '' : usd(c.getValue()); } },
                    { title: 'Y Sales', field: 'yesterday', sorter: 'number', formatter: function (c) { return c.getValue() == null ? '' : usd(c.getValue()); } },
                    { title: 'L30 Sales', field: 'l30_sales', sorter: 'number', formatter: function (c) { return c.getValue() == null ? '' : usd(c.getValue()); } },
                    {
                        title: '30D Sold', field: 'l30_qty', sorter: 'number',
                        headerTooltip: 'Units on actual order lines in the last 30 days (today and the 29 days before, Pacific time). Not inventory movement.',
                        formatter: function (c) { return c.getValue() == null ? '' : Math.round(num(c.getValue())).toLocaleString('en-US'); },
                    },
                    { title: 'Y Sales Inv %', field: 'y_pct', sorter: 'number', headerTooltip: 'Yesterday sales / Inv@SP $', formatter: function (c) { return pctText(c.getValue()); } },
                    { title: 'T Sales Inv %', field: 't_pct', sorter: 'number', headerTooltip: 'Today sales / Inv@SP $', formatter: function (c) { return pctText(c.getValue()); } },
                ],
            });

            // Table + badges both follow the toolbar; clicking a Dil band narrows the table only.
            function applyFilters() {
                table.setFilter(function (d) {
                    if (!passesToolbar(d)) return false;
                    if (activeBand && rowBand(d) !== activeBand) return false;
                    return true;
                });
                drawSalesBadge();
                document.getElementById('mat-clear-band').style.display = activeBand ? '' : 'none';
                document.getElementById('mat-filter').value = activeBand || '';
                document.getElementById('mat-count').textContent = table.getDataCount('active') + ' of ' + allRows.length + ' SKUs';
            }
            function setBand(key) {
                activeBand = (key && activeBand === key) ? null : (key || null);
                applyFilters();
            }

            document.getElementById('mat-search').addEventListener('input', applyFilters);
            document.getElementById('mat-inv-filter').addEventListener('change', applyFilters);

            // "Filter" dropdown: Dil range, one option per slab (stays in sync with the badge/bar clicks).
            const filterSelect = document.getElementById('mat-filter');
            SLABS.forEach(function (s) {
                const opt = document.createElement('option');
                opt.value = s.key;
                opt.textContent = 'Dil: ' + s.label;
                filterSelect.appendChild(opt);
            });
            filterSelect.addEventListener('change', function () {
                activeBand = filterSelect.value || null;
                applyFilters();
            });
            document.getElementById('mat-clear-band').addEventListener('click', function () { setBand(null); });
            document.getElementById('mat-sales-badge').addEventListener('click', function (e) {
                const row = e.target.closest('.mat-srow.is-filterable');
                if (row) setBand(row.getAttribute('data-band'));
            });

            fetch('/movement-analysis-data-view', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            }).then(function (r) { return r.json(); }).then(function (rows) {
                allRows = (Array.isArray(rows) ? rows : []).filter(function (r) { return !isParent(r); });
                enrichRows(allRows, null);
                table.setData(allRows).then(applyFilters);
                loadSales();
            }).catch(function () {
                table.alert('Failed to load data', 'error');
            });

            // Today / Yesterday / L30 sales per SKU (marketplace order tables, same source as Sales by Dil Slab).
            // Slower than the inventory data, so it is merged in once it arrives.
            function loadSales() {
                fetch('/sales-by-dil-slab-data', {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                }).then(function (r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                }).then(function (res) {
                    const bySku = {};
                    (res.rows || []).forEach(function (s) { bySku[skuKey(s.sku)] = s; });
                    salesLoaded = true;
                    enrichRows(allRows, bySku);
                    table.replaceData(allRows).then(applyFilters);
                }).catch(function () {
                    salesFailed = true;
                    drawSalesBadge();
                });
            }
        })();
    </script>
@endsection
