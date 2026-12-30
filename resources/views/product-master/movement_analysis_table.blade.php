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

        /* Row count sits to the left of the Dil slab badge; both follow the filters. */
        .mat-badge-row { display: flex; align-items: stretch; gap: 10px; margin: 0 0 14px; }
        .mat-rows-badge {
            flex: 0 0 92px; display: flex; flex-direction: column; align-items: center; justify-content: center;
            border: 1px solid #e2e8f0; border-radius: 8px; background: #eef2ff; color: #312e81; padding: 6px 8px;
        }
        .mat-rows-badge .lbl { font-size: 11px; font-weight: 600; color: #6366f1; text-transform: uppercase; letter-spacing: .03em; }
        .mat-rows-badge .num { font-size: 1.35rem; font-weight: 800; line-height: 1.15; }
        .mat-rows-badge .sub { font-size: 10px; color: #64748b; text-align: center; }
        .mat-badge-row.is-collapsed { display: none; }
        /* Fixed height: the Columns button copies the size of the last toolbar button before icons load. */
        #mat-badge-toggle { min-height: 31px; }
        /* Inventory / sales / margin % per Dil slab (same layout as the Inv@SP table on Active Channel). */
        .mat-sbadge { flex: 1 1 auto; min-width: 0; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; padding: 4px; margin: 0; overflow-x: auto; }
        .mat-stbl { width: 100%; border-collapse: collapse; background: #fff; color: #333; font-size: 12px; line-height: 1.3; }
        .mat-stbl th, .mat-stbl td { border: 1px solid #d5dbe3; text-align: center; vertical-align: middle; padding: 4px 2px; }
        .mat-stbl th { background: #dbeafe; color: #0f172a; font-weight: 700; white-space: normal; padding: 5px 2px; }
        .mat-stbl td span[style*="padding"] { padding-left: 3px !important; padding-right: 3px !important; }
        .mat-stbl th.mat-ghead { background: #bfdbfe; font-size: 13px; }
        .mat-stbl td { white-space: nowrap; }
        .mat-stbl td:first-child { text-align: left; font-weight: 700; padding-left: 6px; }
        .mat-stbl td .mat-sdot { width: 10px; height: 10px; margin-right: 4px; vertical-align: -1px; }
        .mat-stbl .mat-gstart { border-left: 2px solid #64748b; }
        .mat-stbl tbody tr:nth-child(even) td { background: #f5f7fa; }
        .mat-stbl tfoot td { background: #f8f9fa; font-weight: 700; border-top: 2px solid #94a3b8; }
        .mat-srow.is-filterable { cursor: pointer; }
        .mat-stbl tr.is-filterable:hover td { background: #eef2ff; }
        .mat-stbl tr.is-active td { background: #e0e7ff; }
        /* History dot next to Dil % 7D: the standard rolling-history dot (summary-trend-dot up / down / flat / none). */
        .mat-hist-dot { margin-left: 5px !important; margin-right: 0 !important; }
        /* Standard rolling-history graph (same look as Active Channel): full-width modal. */
        #matHistModal.modal { --tz-modal-width: 100%; --tz-modal-margin: 0.5rem 0; padding-left: 0 !important; padding-right: 0 !important; z-index: 10800; }
        #matHistModal .modal-dialog { width: 100% !important; max-width: none !important; margin: 0.5rem 0 0 0 !important; }
        #matHistModal .modal-content { border-radius: 0; width: 100%; max-width: 100%; }
        #matRangeModal.modal { z-index: 10800; }
        .mat-rtbl { width: 100%; font-size: 12px; }
        .mat-rtbl th { color: #64748b; font-weight: 600; font-size: 11px; text-align: right; padding: 4px 8px; border-bottom: 1px solid #e2e8f0; }
        .mat-rtbl td { text-align: right; padding: 4px 8px; }
        .mat-rtbl th:first-child, .mat-rtbl td:first-child { text-align: left; font-weight: 600; color: #334155; }
        .mat-rtbl tr.mat-rtot td { border-top: 1px dashed #cbd5e1; font-weight: 700; }
        .mat-rchip { cursor: pointer; }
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
                        <button type="button" id="mat-range-btn" class="btn btn-sm btn-outline-primary" title="Pick a 7-day units sold range (with stock) and see it slab by slab"><i class="fas fa-sliders-h me-1"></i><span id="mat-range-btn-text">Sold Range</span></button>
                        <select id="mat-growth-filter" class="form-select form-select-sm" aria-label="Growth" title="Filter by P Qty Growth %">
                            <option value="">Growth: All</option>
                            <option value="pos">Growth: Positive (+)</option>
                            <option value="neg">Growth: Negative (-)</option>
                        </select>
                        <select id="mat-days-filter" class="form-select form-select-sm" aria-label="Days" title="Show sales in the badges and table for this many days">
                            <option value="">Days: All</option>
                            <option value="30">Days: 30 Days</option>
                            <option value="15">Days: 15 Days</option>
                            <option value="7">Days: 7 Days</option>
                            <option value="3">Days: 3 Days</option>
                            <option value="yesterday">Days: Yesterday</option>
                            <option value="today">Days: Today</option>
                        </select>
                        <select id="mat-filter" class="form-select form-select-sm" aria-label="Filter" title="Filter by Dil range (per slab)">
                            <option value="">Filter: Dil Range (All Slabs)</option>
                        </select>
                        <button type="button" id="mat-clear-band" class="btn btn-sm btn-outline-secondary" style="display:none;">Clear Dil filter</button>
                        <span class="text-muted small ms-auto" id="mat-count"></span>
                        <button type="button" id="mat-badge-toggle" class="btn btn-sm btn-outline-dark" aria-controls="mat-badge-row" aria-expanded="true" title="Hide summary" aria-label="Hide summary"><i class="fas fa-chevron-up"></i></button>
                    </div>

                    <div class="mat-badge-row" id="mat-badge-row">
                        <div class="mat-rows-badge" id="mat-rows-badge" title="Rows in the table after the current filters">
                            <span class="lbl">Rows</span>
                            <span class="num" id="mat-rows-num">0</span>
                            <span class="sub" id="mat-rows-sub"></span>
                        </div>
                        <div class="mat-sbadge" id="mat-sales-badge"></div>
                    </div>

                    <div id="movement-analysis-table"></div>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="matRangeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2 px-3" style="background:#4f46e5;color:#fff;">
                    <h6 class="modal-title mb-0" style="font-size:13px;"><i class="fas fa-sliders-h me-1"></i> Items Sold Range with Stock &mdash; 7 Days, Dil slab wise</h6>
                    <button type="button" class="btn-close btn-close-white" style="font-size:10px;" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex flex-wrap align-items-end gap-3 mb-2">
                        <div>
                            <label class="form-label small mb-1 fw-semibold">7D Sold (units) from</label>
                            <input type="number" min="0" step="1" id="mat-r-min" class="form-control form-control-sm" style="width:110px;" placeholder="Min">
                        </div>
                        <div>
                            <label class="form-label small mb-1 fw-semibold">to</label>
                            <input type="number" min="0" step="1" id="mat-r-max" class="form-control form-control-sm" style="width:110px;" placeholder="Max">
                        </div>
                        <div>
                            <label class="form-label small mb-1 fw-semibold">Stock (INV) from</label>
                            <input type="number" min="0" step="1" id="mat-r-imin" class="form-control form-control-sm" style="width:110px;" placeholder="Min">
                        </div>
                        <div>
                            <label class="form-label small mb-1 fw-semibold">to</label>
                            <input type="number" min="0" step="1" id="mat-r-imax" class="form-control form-control-sm" style="width:110px;" placeholder="Max">
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-1 mb-3">
                        <span class="small text-muted me-1">Quick sold range:</span>
                        <span class="badge bg-light text-dark border mat-rchip" data-min="0" data-max="0">0 (no sale)</span>
                        <span class="badge bg-light text-dark border mat-rchip" data-min="1" data-max="5">1 &ndash; 5</span>
                        <span class="badge bg-light text-dark border mat-rchip" data-min="6" data-max="20">6 &ndash; 20</span>
                        <span class="badge bg-light text-dark border mat-rchip" data-min="21" data-max="50">21 &ndash; 50</span>
                        <span class="badge bg-light text-dark border mat-rchip" data-min="51" data-max="100">51 &ndash; 100</span>
                        <span class="badge bg-light text-dark border mat-rchip" data-min="101" data-max="">101+</span>
                        <span class="badge bg-light text-dark border mat-rchip" data-min="1" data-max="">Sold &ge; 1</span>
                    </div>
                    <div id="mat-r-note" class="small text-muted mb-1"></div>
                    <div style="overflow-x:auto;"><table class="mat-rtbl" id="mat-r-table"></table></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary me-auto" id="mat-r-reset">Reset</button>
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-sm btn-primary" id="mat-r-apply">Apply to table</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade p-0" id="matHistModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow:hidden;">
                <div class="modal-header py-1 px-3" style="background:#20c997;color:#fff;">
                    <h6 class="modal-title mb-0" style="font-size:13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="mat-hist-title">Dil % — Rolling History</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="mat-hist-range" class="form-select form-select-sm bg-white" style="width:110px;height:26px;font-size:11px;padding:1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size:10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="mat-hist-wrap" style="height:38vh;display:none;align-items:stretch;">
                        <div style="flex:1;min-width:0;position:relative;"><canvas id="mat-hist-canvas"></canvas></div>
                        <div style="width:100px;display:flex;flex-direction:column;justify-content:center;gap:8px;padding:6px 8px;border-left:1px solid #e9ecef;background:#f8f9fa;">
                            <div style="text-align:center;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;color:#dc3545;">Highest</div>
                                <div id="mat-hist-highest" style="font-size:13px;font-weight:700;color:#dc3545;">-</div>
                            </div>
                            <div style="text-align:center;border-top:1px dashed #adb5bd;border-bottom:1px dashed #adb5bd;padding:4px 0;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;color:#6c757d;">Median</div>
                                <div id="mat-hist-median" style="font-size:13px;font-weight:700;color:#6c757d;">-</div>
                            </div>
                            <div style="text-align:center;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;color:#198754;">Lowest</div>
                                <div id="mat-hist-lowest" style="font-size:13px;font-weight:700;color:#198754;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="mat-hist-loading" class="text-center py-3" style="display:none;">
                        <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                        <p class="mt-1 text-muted small mb-0">Loading history…</p>
                    </div>
                    <div id="mat-hist-nodata" class="text-center py-3" style="display:none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">No saved history for this SKU in this range.</p>
                    </div>
                    <div class="small text-muted px-2 pt-1" id="mat-hist-sub"></div>
                </div>
            </div>
        </div>
    </div>

@include('partials.lazy-chart-js')
@include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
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
            // Standard rolling-history dot: up (green) / down (red) / flat or none (gray), Dil % now vs 7 days ago.
            function dilDotClass(r) {
                if (r.dil_7d == null) return 'none';
                const d = Math.round((num(r.dil) - num(r.dil_7d)) * 100) / 100;
                return d > 0 ? 'up' : (d < 0 ? 'down' : 'flat');
            }
            function dilDotTitle(r) {
                if (r.dil_7d == null) return 'Click for rolling history (no Dil % for ' + (r.dil_7d_date || 'the history day') + ')';
                const cls = dilDotClass(r), word = cls === 'up' ? 'Up' : (cls === 'down' ? 'Down' : 'Same');
                return word + ' vs 7 days ago (' + num(r.dil_7d).toFixed(2) + '% → ' + num(r.dil).toFixed(2) + '%). Click for rolling history.';
            }
            const dilFmt = function (v) { return Number(v).toFixed(2) + '%'; };

            // ---- Standard rolling-history graph (same as Active Channel) for one SKU's Dil % ----
            let histChart = null, histReq = 0, histSku = '', histDays = 30;
            function histSet(state) {
                document.getElementById('mat-hist-loading').style.display = state === 'loading' ? '' : 'none';
                document.getElementById('mat-hist-nodata').style.display = state === 'nodata' ? '' : 'none';
                document.getElementById('mat-hist-wrap').style.display = state === 'chart' ? 'flex' : 'none';
            }
            function openDilHistory(sku) {
                histSku = sku;
                histDays = 30;
                document.getElementById('mat-hist-range').value = '30';
                document.getElementById('mat-hist-title').textContent = sku + ' — Dil % Rolling History';
                const modalEl = document.getElementById('matHistModal');
                if (modalEl.parentElement !== document.body) document.body.appendChild(modalEl);
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(modalEl).show();
                loadDilHistory();
            }
            function loadDilHistory() {
                const row = allRows.filter(function (r) { return r.sku === histSku; })[0] || {};
                const reqId = ++histReq;
                histSet('loading');
                document.getElementById('mat-hist-sub').textContent = '';
                const url = '/movement-analysis-sku-dil-history?days=' + histDays + '&sku=' + encodeURIComponent(histSku)
                    + (isFinite(parseFloat(row.dil)) ? '&current=' + encodeURIComponent(row.dil) : '');
                fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                    .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                    .then(function (res) { if (reqId === histReq) drawDilHistory(res.data || [], res.marker_date); })
                    .catch(function () { if (reqId === histReq) { histSet('nodata'); } });
            }
            function drawDilHistory(all, markerDate) {
                // Like the other standard graphs: only days that have a saved value are plotted (nothing is invented).
                const pts = all.filter(function (p) { return p.dil != null && isFinite(Number(p.dil)); });
                const sub = document.getElementById('mat-hist-sub');
                sub.textContent = pts.length + ' of ' + all.length + ' days have history (days with no snapshot are not plotted)'
                    + (markerDate ? ' · orange ring = Dil % 7D day (' + markerDate + ')' : '') + ' · last point = today\'s live Dil %';
                if (!pts.length) { histSet('nodata'); return; }
                histSet('chart');
                const run = function () {
                    const canvas = document.getElementById('mat-hist-canvas');
                    if (!canvas || typeof Chart === 'undefined') return;
                    if (histChart) { histChart.destroy(); histChart = null; }
                    const labels = pts.map(function (p) { return p.label; });
                    const values = pts.map(function (p) { return Number(p.dil); });
                    const dataMin = Math.min.apply(null, values), dataMax = Math.max.apply(null, values);
                    const sorted = values.slice().sort(function (a, b) { return a - b; });
                    const mid = Math.floor(sorted.length / 2);
                    const median = sorted.length % 2 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
                    document.getElementById('mat-hist-highest').textContent = dilFmt(dataMax);
                    document.getElementById('mat-hist-median').textContent = dilFmt(median);
                    document.getElementById('mat-hist-lowest').textContent = dilFmt(dataMin);
                    const range = dataMax - dataMin;
                    let yMin, yMax;
                    if (range < 1e-9) {
                        const pad = Math.max(Math.abs(dataMax) * 0.2, 0.5);
                        yMin = Math.max(0, dataMin - pad); yMax = dataMax + pad;
                    } else {
                        yMin = Math.max(0, dataMin - range * 0.12);
                        yMax = dataMax + Math.max(range * 0.28, Math.abs(dataMax) * 0.08, range * 0.1);
                    }
                    // Point colours follow the dot rule: up green, down red, same gray.
                    const colors = values.map(function (v, i) {
                        if (i === 0) return '#9ca3af';
                        const d = v - values[i - 1];
                        return d > 0.05 ? '#22c55e' : (d < -0.05 ? '#ef4444' : '#9ca3af');
                    });
                    const markIdx = pts.findIndex(function (p) { return p.date === markerDate; });
                    const medianLine = {
                        id: 'matHistMedian',
                        afterDraw: function (chart) {
                            const y = chart.scales.y.getPixelForValue(median), x = chart.scales.x, c = chart.ctx;
                            c.save(); c.setLineDash([6, 4]); c.strokeStyle = '#6c757d'; c.lineWidth = 1.2;
                            c.beginPath(); c.moveTo(x.left, y); c.lineTo(x.right, y); c.stroke(); c.restore();
                        },
                    };
                    const valueLabels = {
                        id: 'matHistLabels',
                        afterDraw: function (chart) {
                            const ds = chart.data.datasets[0], meta = chart.getDatasetMeta(0), c = chart.ctx;
                            if (!ds || !meta || !meta.data) return;
                            meta.data.forEach(function (pt, i) {
                                if (!pt || pt.skip) return;
                                c.save();
                                c.font = 'bold 13px Inter, system-ui, sans-serif';
                                c.textAlign = 'left'; c.textBaseline = 'middle'; c.lineJoin = 'round'; c.lineWidth = 3;
                                c.strokeStyle = 'rgba(255,255,255,0.95)'; c.fillStyle = colors[i];
                                c.translate(pt.x + 3, pt.y + ((i % 2 === 0) ? -14 : -32));
                                c.rotate(-35 * Math.PI / 180);
                                const txt = dilFmt(ds.data[i]);
                                c.strokeText(txt, 0, 0); c.fillText(txt, 0, 0);
                                c.restore();
                            });
                        },
                    };
                    histChart = new Chart(canvas.getContext('2d'), {
                        type: 'line',
                        data: {
                            labels: labels,
                            datasets: [{
                                label: 'Dil %', data: values,
                                borderColor: '#20c997', backgroundColor: 'rgba(32,201,151,0.08)', borderWidth: 1.5, fill: true, tension: 0.3,
                                pointRadius: values.map(function (v, i) { return i === markIdx ? 7 : 4; }),
                                pointHoverRadius: 6,
                                pointBackgroundColor: colors,
                                pointBorderColor: values.map(function (v, i) { return i === markIdx ? '#fd7e14' : colors[i]; }),
                                pointBorderWidth: values.map(function (v, i) { return i === markIdx ? 3 : 1.5; }),
                            }],
                        },
                        plugins: [medianLine, valueLabels],
                        options: {
                            responsive: true, maintainAspectRatio: false, clip: false,
                            layout: { padding: { top: 44, left: 8, right: 22, bottom: 28 } },
                            plugins: {
                                legend: { display: false },
                                tooltip: { callbacks: {
                                    label: function (ctx) {
                                        const p = pts[ctx.dataIndex];
                                        return ' Dil %: ' + dilFmt(ctx.parsed.y) + (p.source === 'live' ? ' (live)' : '');
                                    },
                                    afterLabel: function (ctx) {
                                        const p = pts[ctx.dataIndex];
                                        return p.inv == null ? '' : 'INV ' + p.inv + ' · L30 ' + p.l30;
                                    },
                                } },
                            },
                            scales: {
                                x: { ticks: { maxRotation: 90, minRotation: 90, autoSkip: false, font: { size: labels.length > 45 ? 9 : 10, weight: '600' } } },
                                y: { min: yMin, max: yMax, ticks: { callback: function (v) { return dilFmt(v); } } },
                            },
                        },
                    });
                };
                if (typeof Chart === 'undefined' && typeof window.loadChartJs === 'function') window.loadChartJs().then(run);
                else run();
            }
            document.getElementById('mat-hist-range').addEventListener('change', function (e) {
                histDays = parseInt(e.target.value, 10) || 0;
                loadDilHistory();
            });
            document.getElementById('matHistModal').addEventListener('hidden.bs.modal', function () {
                histReq++;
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

            // "Days" filter: sales for the chosen window (shown in the badges and as a table column).
            const DAYS = {
                '30': { label: '30 Days', field: 'l30_sales' },
                '15': { label: '15 Days', field: 'l15_sales' },
                '7': { label: '7 Days', field: 'l7_sales' },
                '3': { label: '3 Days', field: 'l3_sales' },
                'yesterday': { label: 'Yesterday', field: 'yesterday' },
                'today': { label: 'Today', field: 'today' },
            };
            let activeDays = '';
            function daysCfg() { return DAYS[activeDays] || null; }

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
                    r.l7_qty = s ? num(s.l7_qty) : null;
                    r.l15_qty = s ? num(s.l15_qty) : null;
                    // Projected 30-day units = (units sold in the window / days) x 30.
                    r.p_qty = s ? (r.l7_qty / 7) * 30 : null;
                    r.p_qty_15 = s ? (r.l15_qty / 15) * 30 : null;
                    // Growth of the projected units vs 30D Sold, in %. Blank when there were no sales in the last 30 days.
                    r.p_growth = (s && r.l30_qty > 0) ? (r.p_qty - r.l30_qty) / r.l30_qty * 100 : null;
                    r.p_growth_15 = (s && r.l30_qty > 0) ? (r.p_qty_15 - r.l30_qty) / r.l30_qty * 100 : null;
                    r.l15_sales = s ? num(s.l15_sales) : null;
                    r.l7_sales = s ? num(s.l7_sales) : null;
                    r.l3_sales = s ? num(s.l3_sales) : null;
                    r.p_sales = s ? num(s.projected) : null;
                    r.margins = (s && s.margins) ? s.margins : {};
                    const dc = daysCfg();
                    r.days_sales = (s && dc) ? num(r[dc.field]) : null;
                });
                rows.forEach(function (r) {
                    r.sp_pct = (num(r.INV) > 0 && totalSp > 0) ? r.inv_sp / totalSp * 100 : null;
                    r.y_pct = (r.yesterday != null && r.inv_sp > 0) ? r.yesterday / r.inv_sp * 100 : null;
                    r.t_pct = (r.today != null && r.inv_sp > 0) ? r.today / r.inv_sp * 100 : null;
                    r.days_pct = (r.days_sales != null && r.inv_sp > 0) ? r.days_sales / r.inv_sp * 100 : null;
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
            // Items-sold range (7D Sold units) with a stock (INV) range, set from the "Sold Range" modal.
            let soldRange = { min: null, max: null, invMin: null, invMax: null };
            function inRange(v, min, max) {
                if (min != null && v < min) return false;
                if (max != null && v > max) return false;
                return true;
            }
            function rangeActive(r) { return r.min != null || r.max != null || r.invMin != null || r.invMax != null; }
            function passesRange(d, r) {
                // Sold units only exist once the sales load has finished, so that part waits for it.
                if (salesLoaded && !inRange(num(d.l7_qty), r.min, r.max)) return false;
                return inRange(num(d.INV), r.invMin, r.invMax);
            }
            function passesToolbar(d) {
                return passesBase(d) && passesRange(d, soldRange);
            }
            function passesBase(d) {
                const q = String(document.getElementById('mat-search').value || '').toLowerCase().trim();
                const inv = document.getElementById('mat-inv-filter').value;
                if (inv === 'gt0' && num(d.INV) <= 0) return false;
                if (inv === '0' && num(d.INV) > 0) return false;
                const growth = document.getElementById('mat-growth-filter').value;
                if (growth) {
                    const g = d.p_growth == null ? null : Math.round(num(d.p_growth));
                    if (growth === 'pos' && !(g !== null && g > 0)) return false;
                    if (growth === 'neg' && !(g !== null && g < 0)) return false;
                }
                if (q && (String(d.parent || '') + ' ' + String(d.sku || '')).toLowerCase().indexOf(q) === -1) return false;
                return true;
            }
            function rowBand(d) { return num(d.INV) > 0 ? slabKey(d.dil) : null; }

            // Badge on top: one row per Dil slab, same columns as the Inv@SP table on Active Channel.
            // GPFT% / GROI% / NPFT% / NROI% = each SKU's Pricing Master %, weighted by that SKU's sales in the period.
            const MARGIN_KINDS = ['gpft', 'groi', 'npft', 'nroi'];
            const MARGIN_FIELDS = ['today', 'yesterday', 'p_sales', 'days_sales'];
            function drawSalesBadge() {
                const rows = allRows.filter(passesToolbar).filter(function (r) { return num(r.INV) > 0; });
                const zero = function () { return { n: 0, sell: 0, inv: 0, sp: 0, lp: 0, today: 0, yest: 0, l30: 0, days: 0, m: {} }; };
                const dc = daysCfg();
                const acc = {}, tot = zero();
                SLABS.forEach(function (s) { acc[s.key] = zero(); });
                rows.forEach(function (r) {
                    const a = acc[slabKey(r.dil)];
                    [a, tot].forEach(function (t) {
                        t.n += 1; t.sp += num(r.inv_sp); t.lp += num(r.inv_lp);
                        t.inv += num(r.INV);
                        if (num(r.l30_sales) > 0) t.sell += 1;
                        t.today += num(r.today); t.yest += num(r.yesterday); t.l30 += num(r.l30_sales); t.days += num(r.days_sales);
                        MARGIN_FIELDS.forEach(function (f) {
                            const w = num(r[f]);
                            if (w <= 0) return;
                            MARGIN_KINDS.forEach(function (k) {
                                if (r.margins[k] == null) return;
                                const m = t.m[f + k] || (t.m[f + k] = { sum: 0, w: 0 });
                                m.sum += num(r.margins[k]) * w; m.w += w;
                            });
                        });
                    });
                });
                const int = function (v) { return Math.round(v).toLocaleString('en-US'); };
                const sales = function (v) { return salesLoaded ? usd(v) : '…'; };
                const ratio = function (v, sp) { return (salesLoaded && sp > 0) ? (v / sp * 100).toFixed(2) + '%' : '—'; };
                const share = function (sp) { return tot.sp > 0 ? Math.round(sp / tot.sp * 100) + '%' : '—'; };
                const margin = function (a, f, k) {
                    if (!salesLoaded) return '…';
                    const m = a.m[f + k];
                    if (!m || m.w <= 0) return '—';
                    const v = m.sum / m.w;
                    return window.MetricPctColors ? MetricPctColors.htmlFor(k, v, { decimals: 1 }) : v.toFixed(1) + '%';
                };
                const col = function (title, cell, tip, cls) { return { title: title, cell: cell, tip: tip, cls: cls }; };
                const group = function (title, f, basis, lead) {
                    const cols = lead.concat(MARGIN_KINDS.map(function (k) {
                        const label = k.toUpperCase() + '%';
                        return col(label, function (a) { return margin(a, f, k); },
                            title + ' ' + label + ' = each SKU\'s Pricing Master ' + label + ', weighted by that SKU\'s ' + basis + '.');
                    }));
                    cols[0].cls = 'mat-gstart';
                    return { title: title, cols: cols, cls: 'mat-gstart mat-ghead' };
                };
                let columns = [
                    col('Dil slab', function (a, s) { return s ? '<span class="mat-sdot" style="background:' + s.color + ';"></span>' + esc(s.label) : 'Total'; }),
                    col('SKUs', function (a) { return int(a.n); }),
                    col('Selling SKUs', function (a) { return salesLoaded ? int(a.sell) : '…'; }, 'SKUs in this slab with marketplace sales in the last 30 days.'),
                    col('Inv', function (a) { return a.inv >= 10000 ? int(a.inv / 1000) + 'K' : int(a.inv); }),
                    col('Inv@SP $', function (a) { return money(a.sp); }, 'INV x Std Prc'),
                    col('Inv@LP $', function (a) { return money(a.lp); }, 'INV x LP'),
                    col('% of Total', function (a) { return share(a.sp); }),
                ];
                if (dc) {
                    // A Days option is chosen: the sales and margin columns follow that window only.
                    columns = columns.concat([
                        group(dc.label, 'days_sales', dc.label + ' sales', [col(dc.label + ' Sales', function (a) { return sales(a.days); }, 'Sales for the selected Days filter')]),
                        col(dc.label + ' Inv %', function (a) { return ratio(a.days, a.sp); }, 'Selected Days sales / Inv@SP $', 'mat-gstart'),
                    ]);
                } else {
                    columns = columns.concat([
                        group('Today', 'today', 'today sales', [col('Today Sales', function (a) { return sales(a.today); })]),
                        group('Yesterday', 'yesterday', 'yesterday sales', [col('Y Sales', function (a) { return sales(a.yest); })]),
                        group('Projected', 'p_sales', 'projected sales (L7 ÷ 7 × 30)', []),
                        col('L30 Sales', function (a) { return sales(a.l30); }, '', 'mat-gstart'),
                        col('Y Sales Inv %', function (a) { return ratio(a.yest, a.sp); }, 'Yesterday sales / Inv@SP $'),
                        col('T Sales Inv %', function (a) { return ratio(a.today, a.sp); }, 'Today sales / Inv@SP $'),
                    ]);
                }
                const cls = function (c) { return c.cls ? ' class="' + c.cls + '"' : ''; };
                const th = function (c, span) {
                    return '<th' + span + cls(c) + (c.tip ? ' title="' + esc(c.tip) + '"' : '') + '>' + esc(c.title).replace(/ ([$%])$/, '&nbsp;$1') + '</th>';
                };
                let head1 = '', head2 = '';
                const leaves = [];
                columns.forEach(function (c) {
                    if (!c.cols) { head1 += th(c, ' rowspan="2"'); leaves.push(c); return; }
                    head1 += th(c, ' colspan="' + c.cols.length + '"');
                    c.cols.forEach(function (sub) { head2 += th(sub, ''); leaves.push(sub); });
                });
                const line = function (a, s, attrs) {
                    return '<tr' + attrs + '>' + leaves.map(function (c) { return '<td' + cls(c) + '>' + c.cell(a, s) + '</td>'; }).join('') + '</tr>';
                };
                let html = '<table class="mat-stbl"><thead><tr>' + head1 + '</tr><tr>' + head2 + '</tr></thead><tbody>';
                SLABS.forEach(function (s) {
                    html += line(acc[s.key], s, ' class="mat-srow is-filterable' + (activeBand === s.key ? ' is-active' : '') + '" data-band="' + s.key + '"');
                });
                html += '</tbody><tfoot>' + line(tot, null, '') + '</tfoot></table>';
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
                        title: 'INV 7D', field: 'inv_7d', sorter: 'number',
                        headerTooltip: 'INV exactly 7 days ago (Pacific date), from the daily SKU history. Blank = no history for that day.',
                        formatter: function (cell) {
                            const v = cell.getValue();
                            const r = cell.getRow().getData();
                            return v == null ? '<span class="text-muted" title="' + esc(dil7Reason(r)) + '">—</span>' : Math.round(num(v)).toLocaleString('en-US');
                        },
                    },
                    {
                        title: 'L30 7D', field: 'l30_7d', sorter: 'number',
                        headerTooltip: 'L30 exactly 7 days ago (Pacific date), from the daily SKU history. Blank = no history for that day.',
                        formatter: function (cell) {
                            const v = cell.getValue();
                            const r = cell.getRow().getData();
                            return v == null ? '<span class="text-muted" title="' + esc(dil7Reason(r)) + '">—</span>' : Math.round(num(v)).toLocaleString('en-US');
                        },
                    },
                    {
                        title: 'Dil % 7D', field: 'dil_7d', sorter: 'number',
                        headerTooltip: 'Dil % exactly 7 days ago (Pacific date), from the daily SKU history. Blank = no history for that day.',
                        formatter: function (cell) {
                            const r = cell.getRow().getData();
                            const dot = '<span class="summary-trend-dot mat-hist-dot ' + dilDotClass(r) + '" data-sku="' + esc(r.sku) + '" title="' + esc(dilDotTitle(r)) + '"></span>';
                            if (r.dil_7d == null) {
                                return '<span class="text-muted" title="' + esc(dil7Reason(r)) + '">—</span>' + dot;
                            }
                            const v = num(r.dil_7d), diff = num(r.dil) - v;
                            const tip = 'Dil % on ' + (r.dil_7d_date || '') + ': ' + v.toFixed(2) + '% (INV ' + num(r.inv_7d) + ', L30 ' + num(r.l30_7d) + '). Now: '
                                + num(r.dil).toFixed(2) + '% (' + (diff >= 0 ? '+' : '') + diff.toFixed(2) + ' pts)';
                            return '<span title="' + esc(tip) + '" style="color:' + slabColor(v) + ';font-weight:700;">' + Math.round(v) + '%</span>' + dot;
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
                    {
                        title: '7D Sold', field: 'l7_qty', sorter: 'number',
                        headerTooltip: 'Units on actual order lines in the last 7 days (today and the 6 days before, Pacific time).',
                        formatter: function (c) { return c.getValue() == null ? '' : Math.round(num(c.getValue())).toLocaleString('en-US'); },
                    },
                    {
                        title: 'P Sales Qty', field: 'p_qty', sorter: 'number',
                        headerTooltip: 'Projected 30-day units = (7D Sold / 7) x 30. Arrow compares it with 30D Sold: up = selling faster than the last 30 days, down = slower.',
                        formatter: function (c) {
                            const v = c.getValue();
                            if (v == null) return '';
                            const p = Math.round(num(v)), r = c.getRow().getData(), base = Math.round(num(r.l30_qty));
                            let arrow = '<span class="text-muted" title="Same as 30D Sold">&#8211;</span>', color = '';
                            if (p > base) { arrow = '<span style="color:#16a34a;" title="Up vs 30D Sold (' + base + ')">&#9650;</span>'; color = 'color:#16a34a;'; }
                            else if (p < base) { arrow = '<span style="color:#dc2626;" title="Down vs 30D Sold (' + base + ')">&#9660;</span>'; color = 'color:#dc2626;'; }
                            return '<span style="font-weight:700;' + color + '">' + p.toLocaleString('en-US') + '</span> ' + arrow;
                        },
                    },
                    {
                        title: 'P Qty Growth %', field: 'p_growth', sorter: 'number',
                        headerTooltip: 'Growth of P Sales Qty vs 30D Sold = (P Sales Qty - 30D Sold) / 30D Sold x 100. Blank when 30D Sold is 0.',
                        formatter: function (c) {
                            const v = c.getValue();
                            if (v == null) return '<span class="text-muted" title="No sales in the last 30 days">—</span>';
                            const g = Math.round(num(v));
                            const color = g > 0 ? '#16a34a' : (g < 0 ? '#dc2626' : '#6b7280');
                            return '<span style="font-weight:700;color:' + color + ';">' + (g > 0 ? '+' : '') + g.toLocaleString('en-US') + '%</span>';
                        },
                    },
                    {
                        title: '15D Sold', field: 'l15_qty', sorter: 'number',
                        headerTooltip: 'Units on actual order lines in the last 15 days (today and the 14 days before, Pacific time).',
                        formatter: function (c) { return c.getValue() == null ? '' : Math.round(num(c.getValue())).toLocaleString('en-US'); },
                    },
                    {
                        title: 'P Sales Qty 15', field: 'p_qty_15', sorter: 'number',
                        headerTooltip: 'Projected 30-day units = (15D Sold / 15) x 30. Arrow compares it with 30D Sold: up = selling faster than the last 30 days, down = slower.',
                        formatter: function (c) {
                            const v = c.getValue();
                            if (v == null) return '';
                            const p = Math.round(num(v)), r = c.getRow().getData(), base = Math.round(num(r.l30_qty));
                            let arrow = '<span class="text-muted" title="Same as 30D Sold">&#8211;</span>', color = '';
                            if (p > base) { arrow = '<span style="color:#16a34a;" title="Up vs 30D Sold (' + base + ')">&#9650;</span>'; color = 'color:#16a34a;'; }
                            else if (p < base) { arrow = '<span style="color:#dc2626;" title="Down vs 30D Sold (' + base + ')">&#9660;</span>'; color = 'color:#dc2626;'; }
                            return '<span style="font-weight:700;' + color + '">' + p.toLocaleString('en-US') + '</span> ' + arrow;
                        },
                    },
                    {
                        title: 'P Qty Growth % 15', field: 'p_growth_15', sorter: 'number',
                        headerTooltip: 'Growth of P Sales Qty 15 vs 30D Sold = (P Sales Qty 15 - 30D Sold) / 30D Sold x 100. Blank when 30D Sold is 0.',
                        formatter: function (c) {
                            const v = c.getValue();
                            if (v == null) return '<span class="text-muted" title="No sales in the last 30 days">—</span>';
                            const g = Math.round(num(v));
                            const color = g > 0 ? '#16a34a' : (g < 0 ? '#dc2626' : '#6b7280');
                            return '<span style="font-weight:700;color:' + color + ';">' + (g > 0 ? '+' : '') + g.toLocaleString('en-US') + '%</span>';
                        },
                    },
                    { title: 'Y Sales Inv %', field: 'y_pct', sorter: 'number', headerTooltip: 'Yesterday sales / Inv@SP $', formatter: function (c) { return pctText(c.getValue()); } },
                    { title: 'T Sales Inv %', field: 't_pct', sorter: 'number', headerTooltip: 'Today sales / Inv@SP $', formatter: function (c) { return pctText(c.getValue()); } },
                    { title: 'Days Sales', field: 'days_sales', sorter: 'number', visible: false, headerTooltip: 'Sales for the selected Days filter', formatter: function (c) { return c.getValue() == null ? '' : usd(c.getValue()); } },
                    { title: 'Days Sales Inv %', field: 'days_pct', sorter: 'number', visible: false, headerTooltip: 'Selected Days sales / Inv@SP $', formatter: function (c) { return pctText(c.getValue()); } },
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
                updateRangeButton();
                document.getElementById('mat-clear-band').style.display = activeBand ? '' : 'none';
                document.getElementById('mat-filter').value = activeBand || '';
                const shown = table.getDataCount('active');
                document.getElementById('mat-count').textContent = shown + ' of ' + allRows.length + ' SKUs';
                document.getElementById('mat-rows-num').textContent = shown.toLocaleString('en-US');
                document.getElementById('mat-rows-sub').textContent = shown === allRows.length ? 'all SKUs' : 'of ' + allRows.length.toLocaleString('en-US');
            }
            function setBand(key) {
                activeBand = (key && activeBand === key) ? null : (key || null);
                applyFilters();
            }

            // ---- "Sold Range" modal: 7D Sold range + stock range, previewed slab by slab before it is applied ----
            function rangeLabel(lo, hi, unit) {
                if (lo != null && hi != null) return lo + '\u2013' + hi + unit;
                if (lo != null) return '\u2265 ' + lo + unit;
                if (hi != null) return '\u2264 ' + hi + unit;
                return '';
            }
            function updateRangeButton() {
                const btn = document.getElementById('mat-range-btn'), txt = document.getElementById('mat-range-btn-text');
                const parts = [];
                const sold = rangeLabel(soldRange.min, soldRange.max, ''), stock = rangeLabel(soldRange.invMin, soldRange.invMax, '');
                if (sold) parts.push('Sold ' + sold);
                if (stock) parts.push('INV ' + stock);
                txt.textContent = parts.length ? parts.join(' · ') : 'Sold Range';
                btn.className = 'btn btn-sm ' + (parts.length ? 'btn-primary' : 'btn-outline-primary');
            }
            function readRange() {
                const val = function (id) {
                    const v = document.getElementById(id).value;
                    if (v === '' || !isFinite(parseFloat(v))) return null;
                    return Math.max(0, parseFloat(v));
                };
                return { min: val('mat-r-min'), max: val('mat-r-max'), invMin: val('mat-r-imin'), invMax: val('mat-r-imax') };
            }
            function writeRange(r) {
                const set = function (id, v) { document.getElementById(id).value = v == null ? '' : v; };
                set('mat-r-min', r.min); set('mat-r-max', r.max); set('mat-r-imin', r.invMin); set('mat-r-imax', r.invMax);
            }
            // Live preview: in-stock SKUs per Dil slab that match the draft range (other toolbar filters still apply).
            function drawRangePreview() {
                const r = readRange();
                const zero = function () { return { n: 0, inv: 0, sold: 0, sp: 0, lp: 0 }; };
                const acc = {}, tot = zero();
                SLABS.forEach(function (s) { acc[s.key] = zero(); });
                allRows.forEach(function (d) {
                    if (num(d.INV) <= 0 || !passesBase(d) || !passesRange(d, r)) return;
                    const a = acc[slabKey(d.dil)];
                    [a, tot].forEach(function (t) {
                        t.n += 1; t.inv += num(d.INV); t.sold += num(d.l7_qty); t.sp += num(d.inv_sp); t.lp += num(d.inv_lp);
                    });
                });
                const fmt = function (v) { return Math.round(v).toLocaleString('en-US'); };
                const sold = function (v) { return salesLoaded ? fmt(v) : '\u2026'; };
                const share = function (sp) { return tot.sp > 0 ? Math.round(sp / tot.sp * 100) + '%' : '\u2014'; };
                const row = function (label, a, color, cls) {
                    return '<tr' + (cls ? ' class="' + cls + '"' : '') + '><td>'
                        + (color ? '<span class="mat-sdot me-1" style="background:' + color + ';vertical-align:middle;"></span>' : '') + esc(label) + '</td>'
                        + '<td>' + a.n.toLocaleString('en-US') + '</td><td>' + fmt(a.inv) + '</td><td>' + sold(a.sold) + '</td>'
                        + '<td>' + money(a.sp) + '</td><td>' + money(a.lp) + '</td><td>' + share(a.sp) + '</td></tr>';
                };
                let html = '<thead><tr><th>Dil slab</th><th>SKU</th><th>Stock (INV)</th><th>7D Sold</th><th>Inv@SP $</th><th>Inv@LP $</th><th>% of total</th></tr></thead><tbody>';
                SLABS.forEach(function (s) { html += row(s.label, acc[s.key], s.color, ''); });
                html += row('Total', tot, null, 'mat-rtot') + '</tbody>';
                document.getElementById('mat-r-table').innerHTML = html;
                document.getElementById('mat-r-note').textContent = salesLoaded
                    ? '7D Sold = units on real order lines, last 7 days (today + 6 days, Pacific). Leave a box empty for no limit.'
                    : 'Sales are still loading \u2013 the sold range is applied once they arrive. Leave a box empty for no limit.';
            }
            document.getElementById('mat-range-btn').addEventListener('click', function () {
                writeRange(soldRange);
                drawRangePreview();
                const modalEl = document.getElementById('matRangeModal');
                if (modalEl.parentElement !== document.body) document.body.appendChild(modalEl);
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(modalEl).show();
            });
            ['mat-r-min', 'mat-r-max', 'mat-r-imin', 'mat-r-imax'].forEach(function (id) {
                document.getElementById(id).addEventListener('input', drawRangePreview);
            });
            document.querySelectorAll('#matRangeModal .mat-rchip').forEach(function (chip) {
                chip.addEventListener('click', function () {
                    document.getElementById('mat-r-min').value = chip.getAttribute('data-min');
                    document.getElementById('mat-r-max').value = chip.getAttribute('data-max');
                    drawRangePreview();
                });
            });
            document.getElementById('mat-r-reset').addEventListener('click', function () {
                writeRange({ min: null, max: null, invMin: null, invMax: null });
                drawRangePreview();
            });
            document.getElementById('mat-r-apply').addEventListener('click', function () {
                soldRange = readRange();
                const modalEl = document.getElementById('matRangeModal');
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                applyFilters();
            });

            // Show / hide the summary section; the choice is remembered in this browser.
            (function () {
                const btn = document.getElementById('mat-badge-toggle'), box = document.getElementById('mat-badge-row');
                const key = 'matSummaryCollapsed';
                const apply = function (collapsed) {
                    const label = collapsed ? 'Show summary' : 'Hide summary';
                    box.classList.toggle('is-collapsed', collapsed);
                    btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                    btn.setAttribute('aria-label', label);
                    btn.title = label;
                    btn.querySelector('i').className = 'fas ' + (collapsed ? 'fa-chevron-down' : 'fa-chevron-up');
                };
                try { apply(localStorage.getItem(key) === '1'); } catch (e) {}
                btn.addEventListener('click', function () {
                    const collapsed = !box.classList.contains('is-collapsed');
                    apply(collapsed);
                    try { localStorage.setItem(key, collapsed ? '1' : '0'); } catch (e) {}
                });
            })();

            document.getElementById('mat-search').addEventListener('input', applyFilters);
            document.getElementById('mat-inv-filter').addEventListener('change', applyFilters);
            document.getElementById('mat-growth-filter').addEventListener('change', applyFilters);
            document.getElementById('mat-days-filter').addEventListener('change', function (e) {
                activeDays = e.target.value;
                const dc = daysCfg();
                allRows.forEach(function (r) {
                    r.days_sales = (salesLoaded && dc) ? num(r[dc.field]) : null;
                    r.days_pct = (r.days_sales != null && r.inv_sp > 0) ? r.days_sales / r.inv_sp * 100 : null;
                });
                ['days_sales', 'days_pct'].forEach(function (f) {
                    const col = table.getColumn(f);
                    if (!col) return;
                    if (dc) {
                        col.show();
                        col.updateDefinition({ title: dc.label + (f === 'days_pct' ? ' Inv %' : ' Sales') });
                    } else {
                        col.hide();
                    }
                });
                table.replaceData(allRows).then(applyFilters);
            });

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
